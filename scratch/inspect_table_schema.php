<?php
require_once "C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php";
global $wpdb;
$tables = ["wp_cnm_review_items", "wp_cnm_review_history", "wp_cnm_mock_autopsies", "wp_cnm_mock_autopsy_items", "wp_cnm_mock_autopsy_followups"];
foreach ($tables as $table) {
    echo "\n=== $table ===\n";
    echo "-- COLUMNS --\n";
    $cols = $wpdb->get_results("DESCRIBE $table", ARRAY_A);
    foreach ($cols as $c) {
        $defVal = $c['Default'] ?? 'NULL';
        echo "{$c['Field']} | {$c['Type']} | Null:{$c['Null']} | Default:{$defVal}\n";
    }
    echo "-- INDEXES --\n";
    $idxs = $wpdb->get_results("SHOW INDEX FROM $table", ARRAY_A);
    $idxMap = [];
    foreach ($idxs as $i) {
        $name = $i['Key_name'];
        $idxMap[$name]['unique'] = ((int)$i['Non_unique'] === 0);
        $idxMap[$name]['columns'][] = $i['Column_name'];
    }
    foreach ($idxMap as $name => $info) {
        $u = $info['unique'] ? 'true' : 'false';
        $colsStr = implode(', ', $info['columns']);
        echo "$name: unique=$u, cols=[$colsStr]\n";
    }
}
