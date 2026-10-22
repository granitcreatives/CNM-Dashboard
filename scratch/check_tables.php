<?php
define('WP_USE_THEMES', false);
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';

global $wpdb;
foreach (['wp_cnm_academic_subjects', 'wp_cnm_academic_topics', 'wp_cnm_academic_sub_topics'] as $tbl) {
    echo "=== {$tbl} ===" . PHP_EOL;
    $cols = $wpdb->get_results("DESCRIBE {$tbl}", ARRAY_A);
    foreach ($cols as $c) {
        echo "  {$c['Field']} ({$c['Type']})" . PHP_EOL;
    }
    $rows = $wpdb->get_results("SELECT * FROM {$tbl} LIMIT 3", ARRAY_A);
    print_r($rows);
}
