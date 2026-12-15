<?php
// BP 1212 (International, ეტაპი Contacting) — PHP Code „ზარი არ გაქვს განხორციელებული“ (2026-12-15).
// ეშვება Contacting-ზე შესვლისას, „Modify element“-ის (პასუხისმგებელი = ვინც გადაიტანა) შემდეგ.
// თუ დილი New lead-იდან (C40:NEW) გადმოვიდა და დილზე ზარის ჩანაწერი (CRM activity, ტიპი „ზარი“) არ არის:
//   1) პასუხისმგებელს მიდის პორტალის შეტყობინება;
//   2) დილის ტაიმლაინში იწერება კომენტარი.
// არაფერს ბლოკავს და ეტაპს არ ცვლის. შეცდომისას მხოლოდ tracking-ში წერს.
// Designer-ში ჩასვით <?php-ის გარეშე.

$root = $this->GetRootActivity();
try {
    \Bitrix\Main\Loader::includeModule('crm');
    global $DB;
    $doc = $root->GetDocumentId();
    $id = (int)str_replace('DEAL_', '', $doc[2]);
    $deal = CCrmDeal::GetListEx(array(), array('ID' => $id, 'CHECK_PERMISSIONS' => 'N'), false, false,
        array('ID', 'TITLE', 'CATEGORY_ID', 'ASSIGNED_BY_ID'))->Fetch();
    if (!$deal || (int)$deal['CATEGORY_ID'] !== 40) {
        return;
    }
    // წინა ეტაპი: ისტორიის ბოლო ორი ჩანაწერი (ბოლო = Contacting, მის წინ = საიდან მოვიდა)
    $h = $DB->Query('SELECT STAGE_ID FROM b_crm_deal_stage_history WHERE OWNER_ID = ' . $id . ' ORDER BY ID DESC LIMIT 2');
    $cur = $h->Fetch();
    $prev = $h->Fetch();
    if (!$cur || $cur['STAGE_ID'] !== 'C40:UC_UZUO0O' || !$prev || $prev['STAGE_ID'] !== 'C40:NEW') {
        $this->WriteToTrackingService('[nocall] არ მოწმდება: წინა ეტაპი ' . ($prev ? $prev['STAGE_ID'] : '-'));
        return;
    }
    $c = $DB->Query('SELECT COUNT(*) C FROM b_crm_act_bind b JOIN b_crm_act a ON a.ID = b.ACTIVITY_ID'
        . ' WHERE b.OWNER_TYPE_ID = 2 AND b.OWNER_ID = ' . $id . ' AND a.TYPE_ID = 2')->Fetch();
    if ((int)$c['C'] > 0) {
        $this->WriteToTrackingService('[nocall] ზარი ფიქსირდება (' . (int)$c['C'] . ')');
        return;
    }

    $userId = (int)$deal['ASSIGNED_BY_ID'];
    $userName = '';
    if ($userId > 0) {
        $u = \CUser::GetByID($userId)->Fetch();
        $userName = $u ? trim($u['NAME'] . ' ' . $u['LAST_NAME']) : '';
    }
    $url = 'https://crm.archi.ge/crm/deal/details/' . $id . '/';

    $text = "⚠ ზარი არ გაქვს განხორციელებული.\n"
        . "ლიდი გადავიდა New lead-იდან Contacting-ზე, მაგრამ ლიდზე ზარის ჩანაწერი არ ფიქსირდება.\n"
        . 'შეტყობინება გაეგზავნა: ' . ($userName !== '' ? $userName : 'პასუხისმგებელს');
    $cid = \Bitrix\Crm\Timeline\CommentEntry::create(array(
        'TEXT' => $text,
        'AUTHOR_ID' => 1,
        'SETTINGS' => array('HAS_FILES' => 'N'),
        'BINDINGS' => array(array('ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id)),
    ));
    if ($cid > 0) {
        \Bitrix\Crm\Timeline\CommentController::getInstance()->onCreate($cid, array(
            'ENTITY_TYPE_ID' => \CCrmOwnerType::Deal, 'ENTITY_ID' => $id, 'AUTHOR_ID' => 1,
        ));
    }
    if ($userId > 0 && \Bitrix\Main\Loader::includeModule('im')) {
        \CIMNotify::Add(array(
            'TO_USER_ID' => $userId,
            'FROM_USER_ID' => 0,
            'NOTIFY_TYPE' => IM_NOTIFY_SYSTEM,
            'NOTIFY_MODULE' => 'bizproc',
            'NOTIFY_EVENT' => 'activity',
            'NOTIFY_MESSAGE' => '[B]⚠ ზარი არ გაქვს განხორციელებული[/B][BR]ლიდი „' . $deal['TITLE'] . '“ გადაიყვანე New lead-იდან Contacting-ზე, '
                . 'მაგრამ ლიდზე ზარის ჩანაწერი არ ფიქსირდება.[BR][URL=' . $url . ']ლიდის გახსნა[/URL]',
        ));
    }
    $this->WriteToTrackingService('[nocall] ზარი არ ფიქსირდება -> შეტყობინება user ' . $userId . ' + კომენტარი');
} catch (\Throwable $e) {
    $this->WriteToTrackingService('[nocall] შეცდომა: ' . $e->getMessage());
}
