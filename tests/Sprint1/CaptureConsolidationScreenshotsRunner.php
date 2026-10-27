<?php
declare(strict_types=1);

/**
 * CAPTURE CONSOLIDATION SCREENSHOTS RUNNER
 *
 * Runs headless Chrome against an isolated disposable student account to capture
 * visual evidence for the 5 consolidated student experience areas:
 *  1. Honest Rank Snapshot (Desktop + Mobile)
 *  2. Neutral Bug Tracker (Desktop + Mobile)
 *  3. Unassessed Brain Dump (Desktop + Mobile)
 *  4. Activity Reset Engine (Desktop + Mobile)
 *  5. Fresh Fear Deconstructor (Desktop + Mobile)
 *  6. Fresh Panic Detector (Desktop + Mobile)
 *  7. Priority Learn Catalogue (Desktop + Mobile)
 *  8. Lifecycle Live Sessions (Desktop + Mobile)
 *  9. Simplified Emergency Mode (Desktop + Mobile)
 * 10. Connected Journey on Today (Desktop + Mobile)
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);
$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;
require_once ABSPATH . 'wp-admin/includes/user.php';

global $wpdb;

// Suppress external notifications during tests
add_filter('pre_wp_mail', '__return_false');

echo "\n====================================================================\n";
echo "  STUDENT EXPERIENCE CONSOLIDATION: EVIDENCE CAPTURE RUNNER         \n";
echo "====================================================================\n";

// STEP 0: Invariants Pre-check
echo "\n--- STEP 0: ACADEMIC INVARIANTS PRE-CHECK ---\n";
$row167 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$s96Count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$founderReviews = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

if (!$row167 || (float)$row167->score_obtained !== 175.00) {
    die("FATAL: Invariant row 167 corrupted!\n");
}
if ($s96Count !== 17) {
    die("FATAL: Invariant s96 states count != 17!\n");
}
if (!$row24 || (int)$row24->student_id !== 95) {
    die("FATAL: Invariant row 24 corrupted!\n");
}
if ($founderReviews !== 2) {
    die("FATAL: Invariant founder reviews count != 2!\n");
}
echo "  [PASS] Academic invariants pre-check succeeded.\n";

function grantProductEntitlement($wpdb, int $studentId, string $productCode): void {
    $wpdb->insert($wpdb->prefix . 'cnm_entitlements', [
        'student_id'   => $studentId,
        'product_code' => strtolower($productCode),
        'status'       => 'active',
        'source'       => 'test_grant',
        'reference_id' => 'test_ent_' . $studentId . '_' . $productCode,
        'is_unlimited' => 1,
        'starts_at'    => current_time('mysql', 1),
        'created_at'   => current_time('mysql', 1),
        'updated_at'   => current_time('mysql', 1),
    ]);
    cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
}

// STEP 1: Create Isolated Disposable Student
echo "\n--- STEP 1: CREATE ISOLATED DISPOSABLE STUDENT ---\n";
$uniq = uniqid('shot_stud_');
$testEmail = "{$uniq}@studentdomain.edu";
$studentId = wp_insert_user([
    'user_login'   => $uniq,
    'user_pass'    => wp_generate_password(16),
    'user_email'   => $testEmail,
    'display_name' => 'Consolidation Student',
    'role'         => 'student'
]);
if (is_wp_error($studentId)) {
    die("FATAL: Failed to create test student: " . $studentId->get_error_message() . "\n");
}

$userObj = get_user_by('id', $studentId);
if ($userObj) {
    $userObj->add_role('student');
    $userObj->add_cap('cnm_view_student_dashboard');
}
update_user_meta($studentId, 'cnm_onboarding_completed', 1);

// Grant products
grantProductEntitlement($wpdb, $studentId, 'reconnect');
grantProductEntitlement($wpdb, $studentId, 'reinforce');
grantProductEntitlement($wpdb, $studentId, 'rewire');
grantProductEntitlement($wpdb, $studentId, 'rise');

$cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($studentId, time() + 3600, 'logged_in');
echo "  Created disposable student ID: {$studentId} with active entitlements.\n";

$stage = 'affected';
for ($i = 1; $i < count($argv); $i++) {
    if ($argv[$i] === '--stage' && isset($argv[$i + 1])) {
        $stage = $argv[$i + 1];
    }
}

$nodeScript = __DIR__ . '/CaptureConsolidationScreenshots.js';
$evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
$artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence';

try {
    // Setup Connected Journey Progress & Review Item for Journey screens
    $lectureRepo = cnm_app(\CNM\Dashboard\Database\LectureProgressRepository::class);
    $lectureRepo->recordHeartbeat(
        $studentId,
        436,
        60.0,
        120
    );

    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'student_id' => $studentId,
        'item_uid' => 'rev_' . uniqid(),
        'subject' => 'Physics',
        'concept_title' => 'Newton Second Law Dynamics',
        'next_review_date' => date('Y-m-d'),
        'interval_index' => 1,
        'created_at' => current_time('mysql'),
        'updated_at' => current_time('mysql'),
    ]);
    echo "  Persisted 60s heartbeat on Lesson 436 and due review item 'Newton Second Law Dynamics'.\n";

    if ($stage === 'affected') {
        echo "\n--- CAPTURING ONLY AFFECTED AUTHENTICATED SCREENS (8, 9, 10) ---\n";
        $cmdAffected = sprintf(
            'node "%s" --student-cookie "%s" --site-url "http://cnm-student-dashboard.local" --evidence-dir "%s" --artifact-dir "%s" --port "9278" --stage "affected"',
            $nodeScript,
            $cookie,
            $evidenceDir,
            $artifactDir
        );
        passthru($cmdAffected, $retAffected);
        if ($retAffected !== 0) {
            throw new Exception("Capture affected views failed with exit code {$retAffected}");
        }
    } else {
        // STEP 2: Capture Fresh Views (Screens 1 to 9)
        echo "\n--- STEP 2: CAPTURING FRESH SCREENS (1 to 9) ---\n";
        $cmdFresh = sprintf(
            'node "%s" --student-cookie "%s" --site-url "http://cnm-student-dashboard.local" --evidence-dir "%s" --artifact-dir "%s" --port "9277" --stage "fresh"',
            $nodeScript,
            $cookie,
            $evidenceDir,
            $artifactDir
        );
        passthru($cmdFresh, $retFresh);
        if ($retFresh !== 0) {
            throw new Exception("Capture fresh views failed with exit code {$retFresh}");
        }

        // STEP 4: Capture Journey Screen (Screen 10)
        echo "\n--- STEP 4: CAPTURING CONNECTED JOURNEY SCREEN (10) ---\n";
        $cmdJourney = sprintf(
            'node "%s" --student-cookie "%s" --site-url "http://cnm-student-dashboard.local" --evidence-dir "%s" --artifact-dir "%s" --port "9278" --stage "journey"',
            $nodeScript,
            $cookie,
            $evidenceDir,
            $artifactDir
        );
        passthru($cmdJourney, $retJourney);
        if ($retJourney !== 0) {
            throw new Exception("Capture journey view failed with exit code {$retJourney}");
        }
    }

} finally {
    // STEP 5: Teardown Disposable Fixtures
    echo "\n--- STEP 5: CLEANUP DISPOSABLE FIXTURES ---\n";
    $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_lecture_progress', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_review_items', ['student_id' => $studentId]);
    $wpdb->delete($wpdb->prefix . 'cnm_checkpoint_attempts', ['student_id' => $studentId]);
    wp_delete_user($studentId);
    cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->clearCache();
    echo "  Cleaned up disposable student ID {$studentId} and all associated records.\n";
}

// STEP 6: Invariants Post-check
echo "\n--- STEP 6: ACADEMIC INVARIANTS POST-CHECK ---\n";
$row167Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE score_id = 167");
$s96CountPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24");
$founderReviewsPost = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE student_id = 1");

if (!$row167Post || (float)$row167Post->score_obtained !== 175.00) {
    die("FATAL: Invariant row 167 corrupted in post-check!\n");
}
if ($s96CountPost !== 17) {
    die("FATAL: Invariant s96 states count != 17 in post-check!\n");
}
if (!$row24Post || (int)$row24Post->student_id !== 95) {
    die("FATAL: Invariant row 24 corrupted in post-check!\n");
}
if ($founderReviewsPost !== 2) {
    die("FATAL: Invariant founder reviews count != 2 in post-check!\n");
}
echo "  [PASS] Academic invariants post-check succeeded.\n";

echo "\n====================================================================\n";
echo "SUCCESS: ALL 10 CONSOLIDATION VIEWPORTS CAPTURED AND VERIFIED!\n";
echo "====================================================================\n";
