<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

echo "=== ANY TEST SCORES IN DB ===" . PHP_EOL;
$scores = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_test_scores ORDER BY score_id DESC LIMIT 5");
echo "Count: " . count($scores) . PHP_EOL;
foreach ($scores as $s) {
    echo "score_id: {$s->score_id}, student_id: {$s->student_id}, test_name: {$s->test_name_custom}, date: {$s->attempt_date}, score: {$s->score_obtained}/{$s->max_marks}, type: {$s->test_type}, scope: {$s->test_scope}, correct: {$s->correct_count}, incorrect: {$s->incorrect_count}, unattempted: {$s->unattempted_count}" . PHP_EOL;
}
