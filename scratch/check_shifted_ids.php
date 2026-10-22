<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
use CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration;

foreach (ShiftSeedDataMigration::MODIFIED_TABLES as $t) {
    $tbl = $wpdb->prefix . $t;
    if ($wpdb->get_var("SHOW TABLES LIKE '{$tbl}'") !== $tbl) continue;
    $cols = $wpdb->get_results("SHOW COLUMNS FROM `{$tbl}` LIKE 'student_id'");
    if (empty($cols)) continue;

    $shiftedIds = $wpdb->get_col("SELECT DISTINCT student_id FROM `{$tbl}` WHERE student_id >= 999000 AND student_id < 1000000 ORDER BY student_id ASC");
    if (!empty($shiftedIds)) {
        echo "Table `{$tbl}` shifted IDs: " . implode(', ', $shiftedIds) . "\n";
    }
}
