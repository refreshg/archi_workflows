<?php
// ARCHI — „მომართვის ტიპი“ თიქეთებზე (ფაიფლაინი Tickets, 9). 2026-11-25.
//
// ველები (დილის UF): UF_CRM_TK_REQ_TYPE „მომართვის ტიპი“, UF_CRM_TK_TYPE_WHY „მომართვის ტიპის შეცვლის მიზეზი“.
// „მომართვის ტიპი“ შექმნის ეტაპზე („შემოსული მოთხოვნა“) სავალდებულოა Bitrix-ის სტანდარტული პარამეტრით.
// ეს მოდული ამატებს იმას, რაც სტანდარტულად არ არის:
//   1) ბარათიდან ახალი თიქეთი ტიპის გარეშე ვერ შეიქმნება არც სხვა ეტაპზე (მაგ. პირდაპირ „ახალი ბილეთი“);
//   2) უკვე შევსებული ტიპის შეცვლა (გადაკვალიფიცირება) იწერება დილის ტაიმლაინში (ვინ, რიდან რაზე).
//      მიზეზი აღარ არის სავალდებულო (1.2.0, 2026-12-17: ველი ბარათიდან მოიხსნა); თუ შევსებულია, ისიც ჩაიწერება.
//   3) (v1.1.0, 2026-12-14) ტიპი „ინციდენტი“ → სავალდებულოა „ინციდენტის სიმძიმე“ (კრიტიკული / სტანდარტული);
//   4) (v1.1.0) „ესკალაცია“ ველის არჩევისას/შეცვლისას „ესკალაციის თარიღი“ ავტომატურად ივსება, გასუფთავებისას სუფთავდება
//      (ეს ერთი წესი მოქმედებს ნებისმიერი წყაროდან შენახვაზე).
//   5) (v1.3.0, 2026-12-18) Tickets-ის დილის ბარათზე „მომართვის ტიპის“ სათაურთან ჩანს წითელი ფიფქი (*) — რომ ჩანდეს, სავალდებულოა
//      (main:OnProlog, მხოლოდ /crm/deal/details/ID/ გვერდზე და მხოლოდ ფაიფლაინ 9-ში; მხოლოდ CSS).
// წესები მოქმედებს მხოლოდ ბარათის ფორმიდან შენახვაზე (crm.deal.details/ajax.php) — REST, იმპორტი,
// ბიზნეს-პროცესები და აგენტები არ იბლოკება. შეცდომისას არაფერს ბლოკავს (fail open), წერს error_log-ში.
// სხვა ფაიფლაინებს და სხვის კოდს არ ვეხებით. Uninstall აბრუნებს ყველაფერს (ველები რჩება).

namespace Archi\TicketType;

class Handler
{
    const CATEGORY_ID = 9;
    const F_TYPE = 'UF_CRM_TK_REQ_TYPE';
    const F_WHY = 'UF_CRM_TK_TYPE_WHY';
    const F_SEV = 'UF_CRM_TK_INC_SEV';
    const F_ESCAL = 'UF_CRM_TK_ESCAL';
    const F_ESCAL_DT = 'UF_CRM_TK_ESCAL_DT';
    const TYPE_INCIDENT = 12745;         // „ინციდენტი“
    const MSG_SEV = 'ტიპი „ინციდენტი“: აირჩიეთ „ინციდენტის სიმძიმე“ — კრიტიკული ან სტანდარტული.';

    private static $pending = array();   // dealId => [old, new, reason]

    private static function fromCard()
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        return strpos($script, '/crm.deal.details/ajax.php') !== false;
    }

    private static function typeNames()
    {
        static $names = null;
        if ($names === null) {
            $names = array();
            $field = \CUserTypeEntity::GetList(array(), array('ENTITY_ID' => 'CRM_DEAL', 'FIELD_NAME' => self::F_TYPE))->Fetch();
            if ($field) {
                $res = \CUserFieldEnum::GetList(array(), array('USER_FIELD_ID' => $field['ID']));
                while ($e = $res->Fetch()) {
                    $names[(int)$e['ID']] = $e['VALUE'];
                }
            }
        }
        return $names;
    }

    private static function now()
    {
        return \ConvertTimeStamp(time() + \CTimeZone::GetOffset(), 'FULL');
    }

    private static function fail(&$fields, $message)
    {
        global $APPLICATION;
        $fields['RESULT_MESSAGE'] = $message;
        if (is_object($APPLICATION)) {
            $APPLICATION->ThrowException($message);
        }
        return false;
    }

    public static function onBeforeAdd(&$fields)
    {
        try {
            if ((int)($fields['CATEGORY_ID'] ?? -1) !== self::CATEGORY_ID) {
                return true;
            }
            if ((int)($fields[self::F_ESCAL] ?? 0) > 0 && empty($fields[self::F_ESCAL_DT])) {
                $fields[self::F_ESCAL_DT] = self::now();
            }
            if (!self::fromCard()) {
                return true;
            }
            if ((int)($fields[self::F_TYPE] ?? 0) <= 0) {
                return self::fail($fields, 'აირჩიეთ „მომართვის ტიპი“ — თიქეთის გაფორმებისას სავალდებულოა.');
            }
            if ((int)$fields[self::F_TYPE] === self::TYPE_INCIDENT && (int)($fields[self::F_SEV] ?? 0) <= 0) {
                return self::fail($fields, self::MSG_SEV);
            }
        } catch (\Throwable $e) {
            error_log('[archi.tickettype] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
        return true;
    }

    public static function onBeforeUpdate(&$fields)
    {
        try {
            $id = (int)($fields['ID'] ?? 0);
            $hasType = array_key_exists(self::F_TYPE, $fields);
            $hasSev = array_key_exists(self::F_SEV, $fields);
            $hasEscal = array_key_exists(self::F_ESCAL, $fields);
            if ($id <= 0 || (!$hasType && !$hasSev && !$hasEscal)) {
                return true;
            }
            $deal = \CCrmDeal::GetListEx(array(), array('ID' => $id, 'CHECK_PERMISSIONS' => 'N'), false, false,
                array('ID', 'CATEGORY_ID', self::F_TYPE, self::F_SEV, self::F_ESCAL))->Fetch();
            if (!$deal || (int)$deal['CATEGORY_ID'] !== self::CATEGORY_ID) {
                return true;
            }
            // ესკალაციის თარიღი — ნებისმიერი წყაროდან
            if ($hasEscal) {
                $oldEscal = (int)$deal[self::F_ESCAL];
                $newEscal = (int)$fields[self::F_ESCAL];
                if ($newEscal > 0 && $newEscal !== $oldEscal) {
                    $fields[self::F_ESCAL_DT] = self::now();
                } elseif ($newEscal <= 0 && $oldEscal > 0) {
                    $fields[self::F_ESCAL_DT] = '';
                }
            }
            if (!self::fromCard() || (!$hasType && !$hasSev)) {
                return true;
            }
            // ინციდენტი → სიმძიმე სავალდებულოა
            $effType = $hasType ? (int)$fields[self::F_TYPE] : (int)$deal[self::F_TYPE];
            $effSev = $hasSev ? (int)$fields[self::F_SEV] : (int)$deal[self::F_SEV];
            if ($effType === self::TYPE_INCIDENT && $effSev <= 0) {
                return self::fail($fields, self::MSG_SEV);
            }
            if (!$hasType) {
                return true;
            }
            $old = (int)$deal[self::F_TYPE];
            $new = (int)$fields[self::F_TYPE];
            if ($old <= 0 || $old === $new) {
                return true;    // first fill or no change: nothing to log
            }
            $reason = trim((string)($fields[self::F_WHY] ?? ''));
            self::$pending[$id] = array($old, $new, $reason);
        } catch (\Throwable $e) {
            error_log('[archi.tickettype] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
        return true;
    }

    public static function onAfterUpdate(&$fields)
    {
        try {
            $id = (int)($fields['ID'] ?? 0);
            if ($id <= 0 || !isset(self::$pending[$id])) {
                return;
            }
            list($old, $new, $reason) = self::$pending[$id];
            unset(self::$pending[$id]);

            global $USER, $USER_FIELD_MANAGER;
            $userId = is_object($USER) ? (int)$USER->GetID() : 0;
            $names = self::typeNames();
            $text = "მომართვის ტიპი შეიცვალა: " . ($names[$old] ?? $old) . " → " . ($new > 0 ? ($names[$new] ?? $new) : '(ცარიელი)')
                . ($reason !== '' ? "\nმიზეზი: " . $reason : '');

            $cid = \Bitrix\Crm\Timeline\CommentEntry::create(array(
                'TEXT' => $text,
                'AUTHOR_ID' => $userId > 0 ? $userId : 1,
                'SETTINGS' => array('HAS_FILES' => 'N'),
                'BINDINGS' => array(array('ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id)),
            ));
            if ($cid > 0) {
                \Bitrix\Crm\Timeline\CommentController::getInstance()->onCreate($cid, array(
                    'ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id, 'AUTHOR_ID' => $userId > 0 ? $userId : 1,
                ));
            }
            // the reason is kept in the timeline; clear the field so the next change needs a new one
            if ($reason !== '') {
                $USER_FIELD_MANAGER->Update('CRM_DEAL', $id, array(self::F_WHY => ''));
            }
        } catch (\Throwable $e) {
            error_log('[archi.tickettype] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }
    // წითელი ფიფქი „მომართვის ტიპის“ სათაურთან — მხოლოდ Tickets-ის (9) დილის ბარათზე. მხოლოდ CSS, სხვას არაფერს ეხება.
    public static function onProlog()
    {
        try {
            if (defined('ADMIN_SECTION') && ADMIN_SECTION === true) {
                return;
            }
            global $USER;
            if (!is_object($USER) || !$USER->IsAuthorized()) {
                return;
            }
            $request = \Bitrix\Main\Context::getCurrent()->getRequest();
            if (!preg_match('#^/crm/deal/details/(\d+)/#', (string)$request->getRequestedPage(), $m)) {
                return;
            }
            $dealId = (int)$m[1];
            if ($dealId > 0) {
                if (!\Bitrix\Main\Loader::includeModule('crm')) {
                    return;
                }
                $category = (int)\CCrmDeal::GetCategoryID($dealId);
            } else {
                $category = (string)$request->get('category_id') === '' ? -1 : (int)$request->get('category_id');
            }
            if ($category !== self::CATEGORY_ID) {
                return;
            }
            \Bitrix\Main\Page\Asset::getInstance()->addString('<style>[data-cid="' . self::F_TYPE . '"] .ui-entity-editor-block-title-text::after{content:" *";color:#ff0000;font-weight:bold;font-size:17px;line-height:1}</style>');
        } catch (\Throwable $e) {
            error_log('[archi.tickettype] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
    }
}
