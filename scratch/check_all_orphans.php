<?php
require_once __DIR__ . '/../app/public/wp-load.php';
use CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration;

global $wpdb;
$usersTable = $wpdb->users;

echo "Checking all 17 tables for student_id < 1000 not in wp_users:\n";
foreach (ShiftSeedDataMigration::MODIFIED_TABLES as $t) {
    $table = $wpdb->prefix . $t;
    $tableExists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table;
    if (!$tableExists) continue;

    $colExists = $wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'student_id'");
    if (empty($colExists)) continue;

    $orphans = $wpdb->get_results(
        "SELECT * FROM `{$table}` WHERE student_id < 1000 AND student_id NOT IN (SELECT ID FROM `{$usersTable}`)",
        ARRAY_A
    );
    if (!empty($orphans)) {
        echo "Table {$table} has " . count($orphans) . " unshifted/orphan records:\n";
        print_r($orphans);
    } else {
        echo "Table {$table}: clean (0 orphans)\n";
    }
}
