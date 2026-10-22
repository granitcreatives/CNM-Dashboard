<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
echo "Indexes on wp_cnm_readiness_states:\n";
print_r($wpdb->get_results("SHOW INDEX FROM wp_cnm_readiness_states", ARRAY_A));
echo "\nIndexes on wp_cnm_rank_states:\n";
print_r($wpdb->get_results("SHOW INDEX FROM wp_cnm_rank_states", ARRAY_A));
