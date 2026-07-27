<?php
/**
 * CNM Student Dashboard - Scoring Overhaul Verification Script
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

// Seeding Mock Data
$table_tests = $wpdb->prefix . 'cnm_test_scores';
$table_focus = $wpdb->prefix . 'cnm_focus_sessions';
$table_missions = $wpdb->prefix . 'cnm_daily_missions';
$table_rise = $wpdb->prefix . 'cnm_rise_logs';
$table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';

if (isset($_GET['mock_unlock'])) {
    $mockId = 999111;
    $wpdb->query($wpdb->prepare("DELETE FROM {$table_tests} WHERE student_id = %d", $mockId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$table_focus} WHERE student_id = %d", $mockId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$table_rise} WHERE student_id = %d", $mockId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$table_missions} WHERE student_id = %d", $mockId));
    $wpdb->query($wpdb->prepare("DELETE FROM {$table_weakness} WHERE student_id = %d", $mockId));

    // Insert 12 tests using correct schema: subject_id = 2 (Physics), topic_id = 2, sub_topic_id = 3 (Kinematics)
    for ($i = 1; $i <= 12; $i++) {
        $wpdb->insert($table_tests, [
            'student_id' => $mockId,
            'subject_id' => 2,
            'topic_id' => 2,
            'sub_topic_id' => 3,
            'score_obtained' => 85.00,
            'max_marks' => 100.00,
            'score_percentage' => 85.00,
            'correct_count' => 17,
            'incorrect_count' => 3,
            'unattempted_count' => 0,
            'time_taken_seconds' => 1200,
            'attempt_date' => date('Y-m-d', strtotime("-{$i} days")),
            'is_manual' => 1,
            'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days")),
        ]);
    }

    // Insert 22 focus sessions using correct schema: sub_topic_id = 3 (Kinematics)
    for ($i = 1; $i <= 22; $i++) {
        $wpdb->insert($table_focus, [
            'student_id' => $mockId,
            'sub_topic_id' => 3,
            'duration_seconds' => 1800,
            'pause_count' => 0,
            'distraction_count' => 0,
            'focus_ratio' => 0.90,
            'completed_at' => date('Y-m-d H:i:s', strtotime("-{$i} days")),
        ]);
    }

    // Insert 15 RISE logs using correct schema
    for ($i = 1; $i <= 15; $i++) {
        $wpdb->insert($table_rise, [
            'student_id' => $mockId,
            'confidence_score' => 85,
            'self_reported_readiness' => 80,
            'exam_state' => 'Optimal',
            'study_performance_rating' => 4,
            'focus_hours_manual' => 2.50,
            'morning_routine_completed' => 1,
            'study_routine_completed' => 1,
            'evening_routine_completed' => 1,
            'logged_date' => date('Y-m-d', strtotime("-{$i} days")),
        ]);
    }

    // Insert 15 completed missions using correct schema
    for ($i = 1; $i <= 15; $i++) {
        $wpdb->insert($table_missions, [
            'student_id' => $mockId,
            'mission_slot' => ($i % 3) + 1,
            'mission_title' => 'Daily Mission ' . $i,
            'mission_category' => 'Practice',
            'xp_reward' => 150,
            'mission_status' => 'Completed',
            'is_completed' => 1,
            'assigned_date' => date('Y-m-d', strtotime("-{$i} days")),
            'description' => 'Verify mission tracking',
        ]);
    }

    // Insert 12 weaknesses using correct schema: sub_topic_id = 3 (Kinematics)
    for ($i = 1; $i <= 12; $i++) {
        $wpdb->insert($table_weakness, [
            'student_id' => $mockId,
            'sub_topic_id' => 3,
            'gravity' => 3,
            'node_status' => 'Active',
            'last_incorrect_at' => date('Y-m-d H:i:s', strtotime("-{$i} days")),
        ]);
    }

    wp_safe_redirect(home_url("/verify-scoring.php?student_id=999111"));
    exit;
}

echo "<h1>Scoring Overhaul Calculation Verification</h1>";

$studentId = (int) ($wpdb->get_var("SELECT ID FROM {$wpdb->users} ORDER BY ID DESC LIMIT 1") ?? 1);
if (isset($_GET['student_id'])) {
    $studentId = (int) $_GET['student_id'];
}

echo "<p>Verifying calculations for <strong>Student ID: {$studentId}</strong></p>";
echo "<p><a href='" . home_url('/verify-scoring.php?mock_unlock=1') . "'>Click here to Seed and Unlock Mock Student 999111</a></p>";

try {
    // Instantiate calculators
    $readinessRepo = new \CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository();
    $readinessCalc = new \CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessCalculator($readinessRepo);
    
    $rankRepo = new \CNM\Dashboard\Modules\PredictedRankEngine\Database\PredictedRankRepository();
    $predictedCalc = new \CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankCalculator($rankRepo);
    
    $potentialRepo = new \CNM\Dashboard\Modules\PotentialRankEngine\Database\PotentialRankRepository();
    $potentialCalc = new \CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankCalculator($potentialRepo);

    $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_tests} WHERE student_id = %d", $studentId));
    $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $studentId));
    $riseCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_rise} WHERE student_id = %d", $studentId));
    $weaknessCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_weakness} WHERE student_id = %d", $studentId));
    $missionActiveDays = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(DISTINCT assigned_date) FROM {$table_missions} WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')",
        $studentId
    ));
    $activeStudyDays = (int) $wpdb->get_var($wpdb->prepare("
        SELECT COUNT(DISTINCT activity_date) FROM (
            SELECT DATE(submitted_at) as activity_date FROM {$table_tests} WHERE student_id = %d
            UNION
            SELECT DATE(completed_at) as activity_date FROM {$table_focus} WHERE student_id = %d
            UNION
            SELECT DATE(assigned_date) as activity_date FROM {$table_missions} WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')
            UNION
            SELECT logged_date as activity_date FROM {$table_rise} WHERE student_id = %d
            UNION
            SELECT DATE(logged_at) as activity_date FROM {$wpdb->prefix}cnm_brain_dump_logs WHERE student_id = %d
            UNION
            SELECT DATE(logged_at) as activity_date FROM {$wpdb->prefix}cnm_rewire_logs WHERE student_id = %d
        ) as activities
    ", $studentId, $studentId, $studentId, $studentId, $studentId, $studentId));

    echo "<h3>Telemetry Counts</h3>";
    echo "<ul>";
    echo "<li>Test Scores: {$testsCount}</li>";
    echo "<li>Focus Sessions: {$focusCount}</li>";
    echo "<li>RISE Logs: {$riseCount}</li>";
    echo "<li>Weakness Nodes: {$weaknessCount}</li>";
    echo "<li>Missions Active Days: {$missionActiveDays}</li>";
    echo "<li>Active Study Days: {$activeStudyDays}</li>";
    echo "</ul>";

    // A. Verify Readiness Engine
    echo "<h3>A. Readiness Engine Recalculation Output</h3>";
    $readinessData = $readinessCalc->calculate($studentId);
    echo "<pre>" . print_r($readinessData, true) . "</pre>";

    $readinessRepo->saveReadinessState($readinessData);
    echo "<p style='color:green;'>✔ Saved Readiness State.</p>";

    // B. Verify Predicted Rank Engine
    echo "<h3>B. Predicted Rank Engine Output</h3>";
    $predictedData = $predictedCalc->calculate($studentId);
    echo "<pre>" . print_r($predictedData, true) . "</pre>";
    $rankRepo->saveRankState($predictedData);
    echo "<p style='color:green;'>✔ Saved Predicted Rank State.</p>";

    // C. Verify Potential Rank Engine
    echo "<h3>C. Potential Rank Engine Output</h3>";
    $potentialData = $potentialCalc->calculate($studentId);
    echo "<pre>" . print_r($potentialData, true) . "</pre>";
    $potentialRepo->savePotentialRankState($studentId, $potentialData);
    echo "<p style='color:green;'>✔ Saved Potential Rank State.</p>";

} catch (\Throwable $e) {
    echo "<h3 style='color:red;'>❌ Calculation Fail: " . esc_html($e->getMessage()) . "</h3>";
    echo "<pre>" . print_r($e->getTraceAsString(), true) . "</pre>";
}
