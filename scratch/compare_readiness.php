<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$r = $wpdb->get_results("SELECT * FROM wp_cnm_readiness_states WHERE student_id IN (3, 4, 5, 999003, 999004, 999005)", ARRAY_A);
print_r($r);
