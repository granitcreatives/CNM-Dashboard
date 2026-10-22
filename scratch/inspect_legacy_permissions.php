<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

echo "=== USERMETA cnm_access_* INVENTORY ===\n";
$rows = $wpdb->get_results("
    SELECT meta_key, meta_value, COUNT(*) as cnt 
    FROM {$wpdb->usermeta} 
    WHERE meta_key LIKE 'cnm_access_%' 
    GROUP BY meta_key, meta_value 
    ORDER BY meta_key, meta_value
");
echo json_encode($rows, JSON_PRETTY_PRINT) . "\n\n";

$userGrants = $wpdb->get_results("
    SELECT user_id, meta_key, meta_value 
    FROM {$wpdb->usermeta} 
    WHERE meta_key LIKE 'cnm_access_%' AND meta_value = '1'
    ORDER BY user_id, meta_key
");
echo "=== EXPLICIT GRANTS (value = 1) ===\n";
echo json_encode($userGrants, JSON_PRETTY_PRINT) . "\n";


