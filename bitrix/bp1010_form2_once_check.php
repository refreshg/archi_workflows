<?php
// BP 1010 „RUN ON UPDATE“ — PHP Code ფორმა 2-ის ტოტში (pipeline 30), 1195 „Forma2“-ს გაშვებამდე (2026-12-17).
// f2_busy=1, თუ ამ დილზე 1195 უკვე მიმდინარეობს — მაშინ მეორე ასლი აღარ ეშვება.
// მიზეზი: ორი ასლი ცალ-ცალკე ქმნიდა დავალებებს და გადარიცხული ფორმა 2 უკან ბრუნდებოდა (დილი 1552393).
// შეცდომის შემთხვევაში f2_busy=0 რჩება, ანუ 1195 ძველებურად ეშვება.
// Designer-ში ჩასვით <?php-ის გარეშე.

$root = $this->GetRootActivity();
$root->SetVariable('f2_busy', 0);
try {
    global $DB;
    $doc = $root->GetDocumentId();
    $id = (int)str_replace('DEAL_', '', $doc[2]);
    $w = $DB->Query("SELECT COUNT(*) C FROM b_bp_workflow_instance i JOIN b_bp_workflow_state s ON s.ID = i.ID"
        . " WHERE s.DOCUMENT_ID = 'DEAL_" . $id . "' AND s.WORKFLOW_TEMPLATE_ID = 1195")->Fetch();
    if ((int)$w['C'] > 0) {
        $root->SetVariable('f2_busy', 1);
        $this->WriteToTrackingService('[forma2] 1195 ამ დილზე უკვე მიმდინარეობს (' . (int)$w['C'] . ') — მეორედ არ ეშვება');
    }
} catch (\Throwable $e) {
    $this->WriteToTrackingService('[forma2] შეცდომა: ' . $e->getMessage());
}
