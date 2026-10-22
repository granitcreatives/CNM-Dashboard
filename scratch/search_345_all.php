<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$tables = $wpdb->get_col("SHOW TABLES");
foreach ($tables as $table) {
    $cols = $wpdb->get_results("SHOW COLUMNS FROM `{$table}`", ARRAY_A);
    foreach ($cols as $c) {
        $name = $c['Field'];
        if (in_array($name, ['student_id', 'user_id', 'ID', 'post_author'], true)) {
            $cnt = (int)$wpdb->get_var("SELECT COUNT(*) FROM `{$table}` WHERE `{$name}` IN (3, 4, 5)");
            if ($cnt > 0) {
                echo "Table `{$table}` column `{$name}` has {$cnt} rows with values in (3, 4, 5)\n";
            }
        }
    }
}
