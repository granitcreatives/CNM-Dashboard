<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$cols = $wpdb->get_results("DESCRIBE {$wpdb->prefix}cnm_test_scores", ARRAY_A);
echo "Columns in wp_cnm_test_scores:\n";
print_r($cols);

$scores = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id < 1000", ARRAY_A);
echo "\nScores with student_id < 1000 in wp_cnm_test_scores:\n";
print_r($scores);
