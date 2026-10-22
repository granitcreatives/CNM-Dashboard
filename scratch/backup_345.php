<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$r = $wpdb->get_results("SELECT * FROM wp_cnm_readiness_states WHERE student_id IN (3, 4, 5)", ARRAY_A);
$k = $wpdb->get_results("SELECT * FROM wp_cnm_rank_states WHERE student_id IN (3, 4, 5)", ARRAY_A);
file_put_contents(__DIR__ . '/backup_readiness_rank_345.json', json_encode(['readiness' => $r, 'rank' => $k], JSON_PRETTY_PRINT));
echo "Backed up readiness (" . count($r) . ") and rank (" . count($k) . ") rows.\n";
