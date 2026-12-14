<?php
// ARCHI — ბილინგში ავტომატური გადაგზავნა.
//
// როცა Service Leads-ის (pipeline 1) დილი გადადის ეტაპზე „Key Handover“ (C1:4), ერთი წუთის შემდეგ
// ფონურად (cron-აგენტით) ეშვება ბიზნეს-პროცესი 678 „billing bina Salele Add 678“.
// გაშვებამდე მოწმდება იგივე პირობები, რასაც თავად 678 ითხოვს; თუ რომელიმე არ სრულდება,
// პროცესი არ ეშვება (678 ასეთ დროს „ბინა ვერ გადავიდა ბილინგში“ წერილებს აგზავნის — ამას ვერიდებით).
//
// რატომ handler და არა ეტაპის რობოტი: ამ ეტაპზე გადასვლების უმეტესობა რობოტს არ რთავს,
// crm-ის OnAfterCrmDealUpdate კი ყველა გზაზე ირთვება.
// რატომ აგენტი: 678 ბილინგის სერვისს ~35 წამი ელაპარაკება — მომხმარებელი ამას არ უნდა ელოდოს.
//
// ოფცია archi.billingauto / mode:  on  — უშვებს 678-ს;  log — მხოლოდ ჟურნალში წერს (არაფერს უშვებს);  off — გამორთულია.
// ჟურნალი: Settings → Tools → Event log, ტიპი ARCHI_BILLINGAUTO.

namespace Archi\BillingAuto;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;

class Handler
{
    const MODULE_ID = 'archi.billingauto';
    const CATEGORY_ID = 1;                 // Service Leads
    const STAGE_ID = 'C1:4';               // Key Handover
    const TEMPLATE_ID = 678;               // billing bina Salele Add 678
    const DELAY = 60;                      // წამი ეტაპის ცვლილებიდან გაშვებამდე

    const PRODUCT_IBLOCK = 26;             // CRM Product Catalog
    const FLATS_SECTION = 102;             // „ბინები“ — პროდუქტის სექციის მშობელი უნდა იყოს ეს
    const UF_PROJECT = 'UF_CRM_5E1EECDB0571C';
    const UF_DEAL_PN = 'UF_CRM_PROPERTY_PIRADOBA';
    const UF_RESALE_STATUS = 'UF_CRM_1711345771110';
    const UF_RESALE_CLIENT = 'UF_CRM_1711345822';
    const UF_OWNERS = 'UF_CRM_1620388316';
    const UF_CONTACT_PN = 'UF_CRM_1585637624945';

    private static $pending = array();

    public static function mode()
    {
        return (string)Option::get(self::MODULE_ID, 'mode', 'log');
    }

    // crm:OnBeforeCrmDealUpdate — ვიმახსოვრებთ მხოლოდ იმ დილს, რომელიც ახლა გადადის C1:4-ზე სხვა ეტაპიდან
    public static function onBeforeUpdate(&$arFields)
    {
        try {
            if (!is_array($arFields) || !isset($arFields['STAGE_ID']) || $arFields['STAGE_ID'] !== self::STAGE_ID) {
                return true;
            }
            $id = isset($arFields['ID']) ? (int)$arFields['ID'] : 0;
            if ($id <= 0 || self::mode() === 'off') {
                return true;
            }
            $row = self::dealRow($id);
            if ($row && (int)$row['CATEGORY_ID'] === self::CATEGORY_ID && $row['STAGE_ID'] !== self::STAGE_ID) {
                self::$pending[$id] = true;
            }
        } catch (\Throwable $e) {
            error_log('[archi.billingauto] before: ' . $e->getMessage());
        }
        return true;
    }

    // crm:OnAfterCrmDealUpdate — ეტაპი მართლა შეიცვალა → ერთჯერადი აგენტი რიგში
    public static function onAfterUpdate(&$arFields)
    {
        try {
            $id = is_array($arFields) && isset($arFields['ID']) ? (int)$arFields['ID'] : 0;
            if ($id <= 0 || empty(self::$pending[$id])) {
                return true;
            }
            unset(self::$pending[$id]);
            $row = self::dealRow($id);
            if (!$row || (int)$row['CATEGORY_ID'] !== self::CATEGORY_ID || $row['STAGE_ID'] !== self::STAGE_ID) {
                return true;
            }
            $userId = (isset($GLOBALS['USER']) && is_object($GLOBALS['USER'])) ? (int)$GLOBALS['USER']->GetID() : 0;
            \CAgent::AddAgent(
                self::agentName($id, $userId),
                self::MODULE_ID,
                'N',
                self::DELAY,
                '',
                'Y',
                \ConvertTimeStamp(time() + \CTimeZone::GetOffset() + self::DELAY, 'FULL')
            );
        } catch (\Throwable $e) {
            error_log('[archi.billingauto] after: ' . $e->getMessage());
        }
        return true;
    }

    public static function agentName($id, $userId)
    {
        return '\\Archi\\BillingAuto\\Handler::agent(' . (int)$id . ', ' . (int)$userId . ');';
    }

    // ერთჯერადი აგენტი: ამოწმებს პირობებს და უშვებს 678-ს. ყოველთვის აბრუნებს '' (აგენტი იშლება).
    public static function agent($id, $userId = 0)
    {
        $id = (int)$id;
        $userId = (int)$userId;
        try {
            $mode = self::mode();
            if ($mode === 'off') {
                return '';
            }
            $res = self::check($id);
            if (!$res['ok']) {
                self::log($id, 'SKIP: ' . $res['reason']);
                return '';
            }
            if ($mode !== 'on') {
                self::log($id, 'LOG-ONLY: პირობები სრულდება, 678 გაეშვებოდა (mode=' . $mode . ')');
                return '';
            }
            $params = array();
            if ($userId > 0) {
                $params['TargetUser'] = 'user_' . $userId;
            }
            $errors = array();
            $wfId = \CBPDocument::StartWorkflow(
                self::TEMPLATE_ID,
                array('crm', 'CCrmDocumentDeal', 'DEAL_' . $id),
                $params,
                $errors
            );
            if ($wfId && empty($errors)) {
                self::log($id, 'START: 678 გაეშვა, workflow ' . $wfId . ', user ' . $userId);
            } else {
                $msg = array();
                foreach ((array)$errors as $e) {
                    $msg[] = is_array($e) && isset($e['message']) ? $e['message'] : (string)$e;
                }
                self::log($id, 'ERROR: 678 ვერ გაეშვა: ' . implode('; ', $msg), 'ERROR');
            }
        } catch (\Throwable $e) {
            self::log($id, 'ERROR: ' . $e->getMessage(), 'ERROR');
        }
        return '';
    }

    // იგივე პირობები, რასაც 678 ამოწმებს, + „უკვე გადასულია/ეშვება“ დაცვა.
    // აბრუნებს array('ok' => bool, 'reason' => string). $ignoreHistory — მხოლოდ ტესტისთვის.
    public static function check($id, $ignoreHistory = false)
    {
        $id = (int)$id;
        if ($id <= 0 || !Loader::includeModule('crm') || !Loader::includeModule('bizproc') || !Loader::includeModule('iblock')) {
            return self::no('მოდულები ვერ ჩაიტვირთა');
        }
        $tpl = \CBPWorkflowTemplateLoader::GetList(array(), array('ID' => self::TEMPLATE_ID), false, false, array('ID', 'ACTIVE'))->Fetch();
        if (!$tpl || $tpl['ACTIVE'] !== 'Y') {
            return self::no('შაბლონი 678 არ არის აქტიური');
        }

        $deal = \CCrmDeal::GetList(
            array('ID' => 'ASC'),
            array('ID' => $id, 'CHECK_PERMISSIONS' => 'N'),
            array('ID', 'CONTACT_ID', self::UF_PROJECT, self::UF_DEAL_PN, self::UF_RESALE_STATUS, self::UF_RESALE_CLIENT, self::UF_OWNERS)
        )->Fetch();
        if (!$deal) {
            return self::no('დილი ვერ მოიძებნა');
        }
        // კატეგორია/ეტაპი პირდაპირ ცხრილიდან (ძველი GetList CATEGORY_ID-ს არ აბრუნებს)
        $row = self::dealRow($id);
        if (!$row || (int)$row['CATEGORY_ID'] !== self::CATEGORY_ID || $row['STAGE_ID'] !== self::STAGE_ID) {
            return self::no('დილი არ არის Service Leads / Key Handover ეტაპზე (' . ($row ? $row['STAGE_ID'] : '-') . ')');
        }

        // 1. პროექტი
        if (empty($deal[self::UF_PROJECT])) {
            return self::no('პროექტი არ არის არჩეული');
        }

        // 2. პროდუქტი: პირველი პროდუქტი უნდა იყოს კატალოგ 26-ში და მისი სექციის მშობელი — „ბინები“ (102)
        $rows = \CCrmDeal::LoadProductRows($id);
        if (empty($rows) || empty($rows[0]['PRODUCT_ID'])) {
            return self::no('პროდუქტი არ არის არჩეული');
        }
        $el = \CIBlockElement::GetList(
            array('ID' => 'DESC'),
            array('IBLOCK_ID' => self::PRODUCT_IBLOCK, 'ID' => (int)$rows[0]['PRODUCT_ID']),
            false,
            array('nTopCount' => 1),
            array('ID', 'IBLOCK_ID', 'IBLOCK_SECTION_ID')
        )->Fetch();
        if (!$el) {
            return self::no('პროდუქტი ' . (int)$rows[0]['PRODUCT_ID'] . ' კატალოგში ვერ მოიძებნა');
        }
        $parentId = 0;
        if (!empty($el['IBLOCK_SECTION_ID'])) {
            $sec = \CIBlockSection::GetByID((int)$el['IBLOCK_SECTION_ID'])->Fetch();
            $parentId = $sec ? (int)$sec['IBLOCK_SECTION_ID'] : 0;
        }
        if ($parentId !== self::FLATS_SECTION) {
            return self::no('პროდუქტი არასწორადაა მიმაგრებული (არ არის „ბინები“-ს სექციაში)');
        }

        // 3. კლიენტი: Resale Current Client → „მესაკუთრეები“-ს პირველი კონტაქტი → დილის კონტაქტი (როგორც 678-ში)
        $owners = array();
        foreach ((array)$deal[self::UF_OWNERS] as $o) {
            $o = (int)preg_replace('/\D/', '', (string)$o);
            if ($o > 0) {
                $owners[] = $o;
            }
        }
        if ($deal[self::UF_RESALE_STATUS] == 1 && !empty($deal[self::UF_RESALE_CLIENT])) {
            $ownerId = $deal[self::UF_RESALE_CLIENT];
        } elseif (!empty($owners)) {
            $ownerId = $owners[0];
        } else {
            $ownerId = $deal['CONTACT_ID'];
        }
        if (empty($ownerId)) {
            return self::no('კლიენტი (კონტაქტი) არ არის მითითებული');
        }
        $contact = \CCrmContact::GetList(
            array('ID' => 'ASC'),
            array('ID' => $ownerId, 'CHECK_PERMISSIONS' => 'N'),
            array('ID', self::UF_CONTACT_PN)
        )->Fetch();
        if (!$contact || empty($contact['ID'])) {
            return self::no('კლიენტის კონტაქტი ' . $ownerId . ' ვერ მოიძებნა');
        }

        // 4. პირადი ნომერი: კონტაქტზე ან დილზე
        if (empty($contact[self::UF_CONTACT_PN]) && empty($deal[self::UF_DEAL_PN])) {
            return self::no('პირადი ნომერი არ არის შევსებული');
        }

        if (!$ignoreHistory) {
            // 5. 678 ამ დილზე ახლა უკვე ეშვება
            if (self::scalar("SELECT COUNT(*) C FROM b_bp_workflow_instance i JOIN b_bp_workflow_state s ON s.ID = i.ID"
                . " WHERE s.DOCUMENT_ID = 'DEAL_" . $id . "' AND s.WORKFLOW_TEMPLATE_ID = " . self::TEMPLATE_ID) > 0) {
                return self::no('678 ამ დილზე უკვე ეშვება');
            }
            // 6. ბინა ბილინგში უკვე გადასულია (678-ის წარმატებული შედეგი დილის ისტორიაში) — მეორედ არ ვაგზავნით
            $sent = self::alreadySent($id);
            if ($sent !== '') {
                return self::no('ბილინგში უკვე გადასულია (' . $sent . ')');
            }
        }

        return array('ok' => true, 'reason' => '');
    }

    // 678-ის წარმატებული კვალი: timeline-კომენტარი „BinaSaleleAddResult: N“ ან პროცესის ჟურნალი „binaSale log: N“ (N > 0)
    public static function alreadySent($id)
    {
        global $DB;
        $id = (int)$id;
        $r = $DB->Query("SELECT t.COMMENT V, t.CREATED D FROM b_crm_timeline_bind b JOIN b_crm_timeline t ON t.ID = b.OWNER_ID"
            . " WHERE b.ENTITY_TYPE_ID = 2 AND b.ENTITY_ID = " . $id . " AND t.TYPE_ID = 7 AND t.COMMENT LIKE 'BinaSaleleAddResult:%'");
        while ($a = $r->Fetch()) {
            if (preg_match('/BinaSaleleAddResult:\s*(\d+)/', (string)$a['V'], $m) && (int)$m[1] > 0) {
                return 'res ' . $m[1];
            }
        }
        $r = $DB->Query("SELECT t.ACTION_NOTE V FROM b_bp_workflow_state s JOIN b_bp_tracking t ON t.WORKFLOW_ID = s.ID"
            . " WHERE s.DOCUMENT_ID = 'DEAL_" . $id . "' AND s.WORKFLOW_TEMPLATE_ID = " . self::TEMPLATE_ID . " AND t.ACTION_NOTE LIKE 'binaSale log:%'");
        while ($a = $r->Fetch()) {
            if (preg_match('/binaSale log:\s*(\d+)/', (string)$a['V'], $m) && (int)$m[1] > 0) {
                return 'res ' . $m[1];
            }
        }
        return '';
    }

    private static function no($reason)
    {
        return array('ok' => false, 'reason' => $reason);
    }

    private static function dealRow($id)
    {
        global $DB;
        $r = $DB->Query('SELECT STAGE_ID, CATEGORY_ID FROM b_crm_deal WHERE ID = ' . (int)$id);
        return $r ? $r->Fetch() : false;
    }

    private static function scalar($sql)
    {
        global $DB;
        $a = $DB->Query($sql)->Fetch();
        return $a ? (int)$a['C'] : 0;
    }

    private static function log($id, $text, $severity = 'INFO')
    {
        \CEventLog::Add(array(
            'SEVERITY' => $severity,
            'AUDIT_TYPE_ID' => 'ARCHI_BILLINGAUTO',
            'MODULE_ID' => self::MODULE_ID,
            'ITEM_ID' => 'DEAL_' . (int)$id,
            'DESCRIPTION' => $text,
        ));
    }
}
