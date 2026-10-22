<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$r = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_readiness_states WHERE student_id IN (3, 4, 5)", ARRAY_A);
$k = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_rank_states WHERE student_id IN (3, 4, 5)", ARRAY_A);
echo "Current wp_cnm_readiness_states for (3, 4, 5): count = " . count($r) . "\n";
print_r($r);
echo "Current wp_cnm_rank_states for (3, 4, 5): count = " . count($k) . "\n";
print_r($k);
