<?php
/**
 * Run migrations script (detailed error reporting)
 */
require_once 'wp-load.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Prevent unauthorized external access
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if ($ip !== '127.0.0.1' && $ip !== '::1' && !str_starts_with($ip, '172.')) {
    wp_die('Unauthorized local access only.');
}

global $wpdb;

echo "<h1>Running Migrations Manually</h1>";

$migrations = [
    new \CNM\Dashboard\Database\Migrations\CreateCoreTablesMigration(),
    new \CNM\Dashboard\Database\Migrations\AddTestAttemptDetailsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddTestSourceColumnMigration(),
    new \CNM\Dashboard\Database\Migrations\AddWeaknessRadarFieldsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddMissionFieldsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddReadinessFieldsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddPredictedRankFieldsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddPotentialRankFieldsMigration(),
    new \CNM\Dashboard\Database\Migrations\AddV3RealAnalyticsTablesMigration(),
    new \CNM\Dashboard\Database\Migrations\AddV4AuthOnboardingMigration(),
    new \CNM\Dashboard\Database\Migrations\AddV5ShareTokenMigration(),
    new \CNM\Dashboard\Database\Migrations\AddPhase6AManualDataEntryMigration(),
    new \CNM\Dashboard\Database\Migrations\AddPhase6BStudySessionNotesMigration(),
    new \CNM\Dashboard\Database\Migrations\ShiftSeedDataMigration(),
    new \CNM\Dashboard\Database\Migrations\AddDataConfidenceAndUnlockFieldsMigration(),
];

foreach ($migrations as $migration) {
    $version = $migration->getVersion();
    echo "<p>Migrating to version {$version} (" . get_class($migration) . ")... ";
    try {
        $migration->up();
        echo "<span style='color:green;'>✔ Success</span></p>";
    } catch (\Throwable $e) {
        echo "<span style='color:red;'>❌ Failed: " . esc_html($e->getMessage()) . "</span></p>";
    }
}

// Update DB version option
update_option('_cnm_db_version', '5.3.0');

// Verify created tables
$tables = $wpdb->get_col("SHOW TABLES LIKE '%cnm%'");

echo "<h2>Created Tables Status</h2>";
echo "<ul>";

$expectedTables = [
    'cnm_academic_subjects',
    'cnm_academic_topics',
    'cnm_academic_sub_topics',
    'cnm_parent_student_mappings',
    'cnm_test_records',
    'cnm_test_scores',
    'cnm_focus_sessions',
    'cnm_telemetry_logs',
    'cnm_brain_dump_logs',
    'cnm_brain_dump_aggregates',
    'cnm_readiness_states',
    'cnm_rank_states',
    'cnm_weakness_nodes',
    'cnm_daily_missions',
    'cnm_streaks',
    'cnm_readiness_history',
    'cnm_rank_history',
    'cnm_weakness_history',
    'cnm_daily_missions_history',
    'cnm_goals',
    'cnm_notifications',
    'cnm_mission_completions',
    'cnm_focus_session_tracking',
    'cnm_readiness_snapshots',
    'cnm_rewire_logs',
    'cnm_rise_logs'
];

foreach ($expectedTables as $tblName) {
    $fullTblName = $wpdb->prefix . $tblName;
    $exists = in_array($fullTblName, $tables, true) ? 'Yes' : 'No';
    $count = 0;
    if ($exists === 'Yes') {
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$fullTblName}");
    }
    echo "<li><strong>{$fullTblName}</strong>: Exists: {$exists}, Row Count: {$count}</li>";
}
echo "</ul>";
