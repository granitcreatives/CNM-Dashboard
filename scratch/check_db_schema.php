<?php
require_once dirname(__DIR__) . '/app/public/wp-load.php';
global $wpdb;
$tables = [
    'cnm_brain_dump_aggregates',
    'cnm_brain_dump_logs',
    'cnm_daily_missions',
    'cnm_daily_missions_history',
    'cnm_focus_session_tracking',
    'cnm_focus_sessions',
    'cnm_goals',
    'cnm_mission_completions',
    'cnm_notifications',
    'cnm_potential_rank_history',
    'cnm_rank_history',
    'cnm_rank_states',
    'cnm_readiness_history',
    'cnm_readiness_snapshots',
    'cnm_readiness_states',
    'cnm_rewire_logs',
    'cnm_rise_logs',
    'cnm_streaks',
    'cnm_telemetry_logs',
    'cnm_weakness_history',
    'cnm_weakness_nodes',
    'cnm_learning_ledger',
    'cnm_entitlements',
    'cnm_entitlement_audit_log',
];
foreach ($tables as $t) {
    $cols = $wpdb->get_col("DESCRIBE {$wpdb->prefix}{$t}");
    if (!is_array($cols)) {
        echo "Table {$t} does not exist!\n";
        continue;
    }
    if (!in_array('student_id', $cols)) {
        echo "Table {$t} MISSING student_id, columns: " . implode(', ', $cols) . "\n";
    }
}
