<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$meta3 = $wpdb->get_results("SELECT * FROM {$wpdb->usermeta} WHERE user_id IN (3, 4, 5, 98)", ARRAY_A);
echo "Usermeta for 3, 4, 5, 98:\n";
print_r($meta3);

$ent = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_entitlements WHERE student_id IN (3, 4, 5, 98)", ARRAY_A);
echo "Entitlements for 3, 4, 5, 98:\n";
print_r($ent);

$logs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_telemetry_logs WHERE student_id IN (3, 4, 5, 98)", ARRAY_A);
echo "Telemetry logs for 3, 4, 5, 98:\n";
print_r($logs);
