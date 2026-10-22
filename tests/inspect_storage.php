<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;

echo "--- Tables with cnm in name ---" . PHP_EOL;
$tables = $wpdb->get_col("SHOW TABLES LIKE '%cnm%'");
foreach ($tables as $t) {
    echo $t . PHP_EOL;
}

echo PHP_EOL . "--- Distinct tool_types in cnm_universal_tool_states ---" . PHP_EOL;
$tools = $wpdb->get_col("SELECT DISTINCT tool_type FROM {$wpdb->prefix}cnm_universal_tool_states");
foreach ($tools as $tool) {
    echo $tool . PHP_EOL;
}
