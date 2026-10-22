<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

$entRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();

echo "Initial externalActive: " . var_export(\CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive(), true) . "\n";
$wpdb->query("START TRANSACTION");
echo "After raw START TRANSACTION: " . var_export(\CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive(), true) . "\n";
$wpdb->query("ROLLBACK");
echo "After raw ROLLBACK: " . var_export(\CNM\Dashboard\Database\EntitlementRepository::isExternalTransactionActive(), true) . "\n";
