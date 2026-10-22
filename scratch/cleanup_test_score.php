<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 178 AND test_name_custom LIKE 'Sprint 0 Concurrency Test Exam%'");
echo "Deleted test artifact score 178. Rows affected: " . $wpdb->rows_affected . "\n";
