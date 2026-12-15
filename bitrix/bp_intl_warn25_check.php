<?php
// BP „International: 25 დღე → გაფრთხილება“ — PHP Code „შემოწმება“ (2026-12-15).
// ეშვება RUN ON CREATE (1009) International შტოდან, დილის შექმნიდან 25 კალენდარული დღის პაუზის შემდეგ.
// warn25=1 მხოლოდ თუ: დილი ისევ pipeline 40-შია, მიმდინარე (in progress, semantic P) ეტაპზეა
// და მასზე 35-დღიანი პროცესი (1310) ელოდება — ანუ დილი მართლა გადავა „Not updated 35+ days“-ზე.
// ცვლადები წერილისთვის: stage_name (ეტაპი), junk_date (როდის დაიჯანქება), days_left (რამდენ დღეში).
// Designer-ში ჩასვით <?php-ის გარეშე.

$root = $this->GetRootActivity();
$root->SetVariable('warn25', 0);
try {
    \Bitrix\Main\Loader::includeModule('crm');
    global $DB;
    $doc = $root->GetDocumentId();
    $id = (int)str_replace('DEAL_', '', $doc[2]);
    $deal = CCrmDeal::GetListEx(array(), array('ID' => $id, 'CHECK_PERMISSIONS' => 'N'), false, false,
        array('ID', 'CATEGORY_ID', 'STAGE_ID', 'STAGE_SEMANTIC_ID', 'DATE_CREATE'))->Fetch();
    if (!$deal) {
        $this->WriteToTrackingService('[warn25] დილი ვერ მოიძებნა');
        return;
    }
    $stages = \Bitrix\Crm\Category\DealCategory::getStageList(40);
    $stageName = isset($stages[$deal['STAGE_ID']]) ? $stages[$deal['STAGE_ID']] : $deal['STAGE_ID'];
    if ((int)$deal['CATEGORY_ID'] !== 40 || $deal['STAGE_SEMANTIC_ID'] !== 'P') {
        $this->WriteToTrackingService('[warn25] არ იგზავნება: pipeline ' . $deal['CATEGORY_ID'] . ', ეტაპი „' . $stageName . '“ (' . $deal['STAGE_SEMANTIC_ID'] . ')');
        return;
    }
    $w = $DB->Query("SELECT COUNT(*) C FROM b_bp_workflow_instance i JOIN b_bp_workflow_state s ON s.ID = i.ID"
        . " WHERE s.DOCUMENT_ID = 'DEAL_" . $id . "' AND s.WORKFLOW_TEMPLATE_ID = 1310")->Fetch();
    if ((int)$w['C'] <= 0) {
        $this->WriteToTrackingService('[warn25] არ იგზავნება: ამ დილზე 35-დღიანი პროცესი (1310) არ ელოდება');
        return;
    }
    $junkTs = MakeTimeStamp($deal['DATE_CREATE']) + 35 * 86400;
    $left = (int)ceil(($junkTs - (time() + \CTimeZone::GetOffset())) / 86400);
    if ($left <= 0) {
        $this->WriteToTrackingService('[warn25] არ იგზავნება: 35 დღე უკვე გასულია');
        return;
    }
    $root->SetVariable('warn25', 1);
    $root->SetVariable('stage_name', $stageName);
    $root->SetVariable('junk_date', FormatDate('d.m.Y', $junkTs));
    $root->SetVariable('days_left', $left);
    $this->WriteToTrackingService('[warn25] გაფრთხილება: ეტაპი „' . $stageName . '“, დაიჯანქება ' . FormatDate('d.m.Y', $junkTs) . ' (' . $left . ' დღეში)');
} catch (\Throwable $e) {
    $this->WriteToTrackingService('[warn25] შეცდომა: ' . $e->getMessage());
}
