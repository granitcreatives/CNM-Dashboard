<?php
require_once dirname(dirname(dirname(dirname(__DIR__)))) . '/wp-load.php';
global $wpdb;

echo "--- Subjects ---" . PHP_EOL;
$subs = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_academic_subjects LIMIT 10");
print_r($subs);

echo "--- Topics count & sample ---" . PHP_EOL;
$topCount = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_academic_topics");
echo "Topics count: " . $topCount . PHP_EOL;
$topics = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}cnm_academic_topics LIMIT 5");
print_r($topics);
