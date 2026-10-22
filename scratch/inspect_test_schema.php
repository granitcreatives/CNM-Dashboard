<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
global $wpdb;

$s96Scores = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96");
echo "Count for student 96: " . count($s96Scores) . "\n";
foreach ($s96Scores as $s) {
    echo "score_id: {$s->score_id} | name: {$s->test_name_custom} | score: {$s->score_obtained} | date: {$s->attempt_date} | manual: {$s->is_manual}\n";
}
