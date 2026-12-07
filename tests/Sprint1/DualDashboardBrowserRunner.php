<?php
declare(strict_types=1);

/**
 * Runner for DualDashboardBrowserTest.js (Real Headless Chrome CDP Verification)
 * Creates an isolated disposable student with active 7-day trial, runs all browser checks
 * and screenshot captures, removes all test rows, and verifies all 4 academic invariants.
 */

define('CNM_TESTING_ENV', true);
require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\Services\Commerce\StudentTrialService;
use CNM\Dashboard\Services\Gamification\UnifiedXPEngine;

global $wpdb;

$suffix = time() . '_' . wp_rand(100, 999);
$username = "dual_e2e_{$suffix}";
$password = 'DualTest!2026';
$email = "{$username}@cnm-local-test.internal";

$studentId = wp_create_user($username, $password, $email);
if (is_wp_error($studentId)) {
    fwrite(STDERR, "Failed to create disposable user: " . $studentId->get_error_message() . "\n");
    exit(1);
}
$studentId = (int) $studentId;

$exitCode = 1;
try {
    $u = new WP_User($studentId);
    $u->set_role('student');
    $u->add_role('subscriber');
    wp_update_user(['ID' => $studentId, 'display_name' => 'Aarav Sharma']);
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);
    update_user_meta($studentId, 'cnm_target_exam', 'JEE Advanced');
    update_user_meta($studentId, 'cnm_target_year', 2027);
    update_user_meta($studentId, 'cnm_academic_class', 'Class 12');
    update_user_meta($studentId, 'cnm_arena_callsign', 'Quantum_Aarav');
    update_user_meta($studentId, 'cnm_test_allow_leaderboard', 1);

    // Activate 7-day trial AND grant disposable REWIRE entitlement via sanctioned EntitlementRepository
    StudentTrialService::startSevenDayTrial($studentId, 'e2e_browser_runner');
    (new \CNM\Dashboard\Database\EntitlementRepository())->grantEntitlement($studentId, 'rewire', [
        'is_unlimited' => true,
        'source'       => 'admin_manual',
        'notes'        => 'Disposable E2E dual-dashboard verification',
    ]);

    // Seed 2 verified XP actions so Arena Leaderboard, Level Ring & Quests display rich real data
    $xpEngine = new UnifiedXPEngine($wpdb);
    $xpEngine->recordAction($studentId, 'focus_block', 'e2e_fb_1', [
        'duration_seconds'         => 1800,
        'planned_duration_seconds' => 1800,
        'distraction_count'        => 0,
        'tab_switch_count'         => 0,
        'window_blur_count'        => 0,
    ]);
    $xpEngine->recordAction($studentId, 'bug_squashed', 'e2e_bug_1', [
        'age_hours'         => 26.0,
        'zero_repeat_bonus' => true,
    ]);
    $xpEngine->recordAction($studentId, 'lesson_complete', 'e2e_les_1', [
        'watch_coverage_pct'      => 90.0,
        'concept_check_submitted' => true,
        'first_try_perfect'       => true,
    ]);

    // Ensure student starts in Simple Mode so browser test verifies Simple -> Gamified live toggle
    if (function_exists('cnm_get_student_preferences')) {
        $prefs = cnm_get_student_preferences($studentId);
        $prefs['appearance']['dashboard_mode'] = 'simple';
        update_user_meta($studentId, 'cnm_student_preferences', $prefs);
    }

    $shotDir = getenv('CNM_SHOT_DIR') ?: 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\e2724cfe-8e5f-4042-8ada-6367539953cf';
    putenv('CNM_BASE_URL=http://cnm-student-dashboard.local');
    putenv("CNM_TEST_USER={$email}");
    putenv("CNM_TEST_PASS={$password}");
    putenv("CNM_SHOT_DIR={$shotDir}");

    $jsPath = __DIR__ . DIRECTORY_SEPARATOR . 'DualDashboardBrowserTest.js';
    $cmd = 'node ' . escapeshellarg($jsPath);
    passthru($cmd, $exitCode);

    // Verify protected invariants
    $s96Score = (float) $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT id, student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    $revCnt = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

    if ($s96Score !== 175.0 || $s96Tools !== 17 || !is_array($s95Row24) || (int) $s95Row24['student_id'] !== 95 || $s95Row24['tool_type'] !== 'power_planner' || $revCnt !== 2) {
        fwrite(STDERR, "ERROR: Academic DB invariant violation detected!\n");
        $exitCode = 1;
    } else {
        echo "  [PASS] All 4 protected academic DB invariants verified untouched.\n";
    }
} finally {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_xp_transactions', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_leaderboard_entries', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_student_badges', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_quests', ['student_id' => $studentId]);
    wp_delete_user($studentId);
}

exit((int) $exitCode);
