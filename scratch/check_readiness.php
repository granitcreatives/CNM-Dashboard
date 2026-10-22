<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$rows = $wpdb->get_results("SELECT student_id, readiness_score, last_calculated_at FROM wp_cnm_readiness_states", ARRAY_A);
print_r($rows);
