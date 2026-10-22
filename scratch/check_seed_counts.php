<?php
require_once dirname(__DIR__) . '/app/public/wp-load.php';
global $wpdb;

$users = $wpdb->get_col("SELECT ID FROM {$wpdb->users}");
echo "Existing WP user IDs: " . implode(', ', $users) . PHP_EOL;

$studentIdsScores = $wpdb->get_col("SELECT DISTINCT student_id FROM {$wpdb->prefix}cnm_test_scores WHERE student_id < 1000");
echo "Distinct student_id < 1000 in test_scores: " . implode(', ', $studentIdsScores) . PHP_EOL;

$studentIdsFocus = $wpdb->get_col("SELECT DISTINCT student_id FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id < 1000");
echo "Distinct student_id < 1000 in focus_sessions: " . implode(', ', $studentIdsFocus) . PHP_EOL;

$studentIdsMissions = $wpdb->get_col("SELECT DISTINCT student_id FROM {$wpdb->prefix}cnm_daily_missions WHERE student_id < 1000");
echo "Distinct student_id < 1000 in daily_missions: " . implode(', ', $studentIdsMissions) . PHP_EOL;
