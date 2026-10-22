<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
global $wpdb;

$s96 = $wpdb->get_row("SELECT score_id, student_id, score_obtained, is_manual FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 ORDER BY score_id DESC LIMIT 1", ARRAY_A);
$s96_tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95 = $wpdb->get_row("SELECT id, student_id, tool_type, tool_key, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);

echo "INVARIANT AUDIT:\n";
echo "Student 96 score: " . json_encode($s96) . "\n";
echo "Student 96 tool states: " . $s96_tools . "\n";
echo "Student 95 row 24: " . json_encode($s95) . "\n";

$pass = true;
if ((int)$s96['score_id'] !== 167 || (float)$s96['score_obtained'] !== 175.0) {
    echo "FAIL: Student 96 score row mismatch!\n";
    $pass = false;
}
if ($s96_tools !== 17) {
    echo "FAIL: Student 96 tool count mismatch!\n";
    $pass = false;
}
if ((int)$s95['id'] !== 24 || (int)$s95['student_id'] !== 95 || $s95['tool_type'] !== 'power_planner' || $s95['updated_at'] !== '2026-10-16 13:44:05') {
    echo "FAIL: Student 95 row 24 mismatch!\n";
    $pass = false;
}

if ($pass) {
    echo "ALL PRE-EXISTING STUDENT INVARIANTS 100% VERIFIED INTACT.\n";
} else {
    echo "INVARIANT VERIFICATION FAILED.\n";
    exit(1);
}
