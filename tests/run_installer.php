<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

\CNM\Dashboard\Database\TableInstaller::install();

$t1 = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_review_items'");
$t2 = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_review_history'");
$t3 = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsies'");
$t4 = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsy_items'");
$t5 = $wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mock_autopsy_followups'");
$version = get_option('_cnm_db_version');

echo "Review Items table: " . ($t1 ?: 'MISSING') . PHP_EOL;
echo "Review History table: " . ($t2 ?: 'MISSING') . PHP_EOL;
echo "Mock Autopsies table: " . ($t3 ?: 'MISSING') . PHP_EOL;
echo "Mock Autopsy Items table: " . ($t4 ?: 'MISSING') . PHP_EOL;
echo "Mock Autopsy Followups table: " . ($t5 ?: 'MISSING') . PHP_EOL;
echo "DB Version: " . $version . PHP_EOL;
