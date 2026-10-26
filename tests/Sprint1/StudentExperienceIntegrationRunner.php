<?php
declare(strict_types=1);

/**
 * STUDENT EXPERIENCE INTEGRATION PASS RUNNER
 *
 * Exercises all 5 required student journeys via actual controls:
 * 1. Learn catalogue:
 *    - Catalogue browsing vs enrolled learning distinction
 *    - Empty course card and empty outline state without invented lessons (Course 192)
 *    - Course outline and lesson player return navigation (Course 292 / Lesson 436)
 * 2. Plan and revision destinations:
 *    - Visual gateway navigation from #plan to Weekly Power Planner (#power-planner)
 *    - Visual gateway navigation from #plan to Learning Ledger (#journey / #refocus-ledger)
 *    - Spacing, hierarchy, and "← Back to Plan & Revise" return links
 *    - Power planner reload persistence
 * 3. Revision due item & remaining queue:
 *    - Due review item display and recall execution
 *    - Real-time remaining queue decrement and persistence
 * 4. Live Sessions shared interface:
 *    - Shell and token adoption (--bg, --panel, --line, --gold, --text)
 *    - Session card display and details modal
 * 5. My Doubts modal dialog & submission:
 *    - Auto-populated course & lesson dropdowns
 *    - Title auto-focus, responsive positioning, backdrop blur, mobile scroll containment
 *    - Rest submission and persisted doubt card rendering
 * 6. Mobile layout (390x844):
 *    - Responsive verification across all journeys
 * 7. Invariant Verification:
 *    - Student 96 score row 167 = 175.00
 *    - Student 96 tool states count = 17
 *    - Student 95 row 24 = 2026-10-24 01:36:31
 */

if (!defined('DISABLE_WP_CRON')) {
    define('DISABLE_WP_CRON', true);
}
define('WP_USE_THEMES', false);
$wpLoad = file_exists(dirname(__DIR__, 2) . '/app/public/wp-load.php')
    ? dirname(__DIR__, 2) . '/app/public/wp-load.php'
    : 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
require_once $wpLoad;

global $wpdb;

$assertions = 0;
$passes = 0;

function assertRunner(bool $condition, string $description, int &$assertions, int &$passes): void {
    $assertions++;
    if ($condition) {
        $passes++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n====================================================================\n";
echo "  CNM STUDENT EXPERIENCE INTEGRATION PASS RUNNER                    \n";
echo "  [FOUNDER ACCOUNT REAL CONTROLS + REVISION QUEUE + INVARIANTS]      \n";
echo "====================================================================\n";

// -------------------------------------------------------------
echo "\n--- Section 1: Pre-Test Invariant Verification ---\n";
// -------------------------------------------------------------

$s96Score = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
assertRunner($s96Score !== null && (float)$s96Score['score_obtained'] === 175.00, "Student 96 score row 167 exists and is 175.00", $assertions, $passes);

$s96ToolStates = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
    96
));
assertRunner($s96ToolStates === 17, "Student 96 has exactly 17 tool states", $assertions, $passes);

$s95Row24 = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
assertRunner($s95Row24 !== null && (int)$s95Row24['student_id'] === 95 && $s95Row24['updated_at'] === '2026-10-24 01:36:31', "Student 95 invariant row 24 intact (2026-10-24 01:36:31)", $assertions, $passes);

$adminId = 1;
$adminUser = get_user_by('id', $adminId);
assertRunner($adminUser !== false && in_array('administrator', $adminUser->roles, true), "User 1 is valid Administrator (Founder)", $assertions, $passes);

// -------------------------------------------------------------
echo "\n--- Section 2: Setup Review Queue Fixture for Founder ---\n";
// -------------------------------------------------------------

$uidPrefix = 'se_rev_' . substr(md5(uniqid('se_int', true)), 0, 8);
$nowStr = current_time('mysql');
$todayDate = current_time('Y-m-d');

$cleanupReviewItems = [];
$cleanupDoubts = [];

try {
    // Insert 2 review items for Founder (User 1) to test the Revision Journey
    $item1Uid = $uidPrefix . '_item1';
    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'item_uid' => $item1Uid,
        'student_id' => $adminId,
        'concept_title' => "Mechanics: Newton's Laws & Impulse Momentum [SE Verification]",
        'subject' => 'Physics',
        'curriculum_topic_id' => 99,
        'chapter_link' => 'mechanics',
        'recall_prompt' => 'State the impulse-momentum theorem and apply it to a 2D elastic collision.',
        'short_note' => 'Integral of F dt equals change in linear momentum: J = Delta p. Momentum is conserved in absence of net external forces.',
        'interval_index' => 0,
        'next_review_date' => $todayDate,
        'latest_recall_result' => null,
        'latest_reviewed_at' => null,
        'total_reviews_count' => 0,
        'is_archived' => 0,
        'version' => 1,
        'created_at' => $nowStr,
        'updated_at' => $nowStr
    ]);
    $item1Id = (int)$wpdb->insert_id;
    $cleanupReviewItems[] = $item1Id;

    $item2Uid = $uidPrefix . '_item2';
    $wpdb->insert("{$wpdb->prefix}cnm_review_items", [
        'item_uid' => $item2Uid,
        'student_id' => $adminId,
        'concept_title' => "Thermodynamics: Heat Transfer & Carnot Efficiency [SE Verification]",
        'subject' => 'Physics',
        'curriculum_topic_id' => 99,
        'chapter_link' => 'thermodynamics',
        'recall_prompt' => 'Derive maximum thermal efficiency of a Carnot cycle operating between Th and Tc.',
        'short_note' => 'eta = 1 - Tc / Th. Reversible processes only; no cycle can be more efficient between given reservoirs.',
        'interval_index' => 1,
        'next_review_date' => $todayDate,
        'latest_recall_result' => null,
        'latest_reviewed_at' => null,
        'total_reviews_count' => 0,
        'is_archived' => 0,
        'version' => 1,
        'created_at' => $nowStr,
        'updated_at' => $nowStr
    ]);
    $item2Id = (int)$wpdb->insert_id;
    $cleanupReviewItems[] = $item2Id;

    assertRunner($item1Id > 0 && $item2Id > 0, "Created 2 review items for User 1 (ID {$item1Id}, {$item2Id})", $assertions, $passes);

    // -------------------------------------------------------------
    echo "\n--- Section 3: Executing Headless Chrome Browser Journeys ---\n";
    // -------------------------------------------------------------

    $adminCookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($adminId, time() + 3600, 'logged_in');
    assertRunner(!empty($adminCookie), "Founder auth cookie generated successfully", $assertions, $passes);

    $evidenceDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\student_experience_evidence';
    $jsScript = __DIR__ . '/StudentExperienceIntegrationBrowserTest.js';

    $cmd = 'node "' . $jsScript . '"'
        . ' --admin-cookie "' . $adminCookie . '"'
        . ' --site-url "http://cnm-student-dashboard.local"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --port 9288';

    echo "Running browser automation command: {$cmd}\n";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open($cmd, $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]); fclose($pipes[1]); fclose($pipes[2]);
    $exitCode = proc_close($process);

    echo $stdout . "\n";
    if (!empty($stderr)) {
        echo "STDERR:\n" . $stderr . "\n";
    }

    assertRunner($exitCode === 0, "Student Experience Integration Browser Journey exited with code 0", $assertions, $passes);

} finally {
    // -------------------------------------------------------------
    echo "\n--- Section 4: Tear Down Disposable Test Fixtures ---\n";
    // -------------------------------------------------------------

    // Clean up created review items
    if (!empty($cleanupReviewItems)) {
        $idsStr = implode(',', array_map('intval', $cleanupReviewItems));
        $deleted = $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_review_items WHERE id IN ({$idsStr})");
        echo "  [CLEANUP] Deleted {$deleted} test review items.\n";
    }

    // Clean up created test doubts
    $deletedDoubts = $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubts WHERE title LIKE '%[SE Test]%' OR content LIKE '%[SE Test]%'");
    echo "  [CLEANUP] Deleted {$deletedDoubts} test doubts.\n";

    // -------------------------------------------------------------
    echo "\n--- Section 5: Post-Test Invariant Verification ---\n";
    // -------------------------------------------------------------

    $s96ScorePost = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    assertRunner($s96ScorePost !== null && (float)$s96ScorePost['score_obtained'] === 175.00, "Student 96 score row 167 remains 175.00", $assertions, $passes);

    $s96ToolStatesPost = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d",
        96
    ));
    assertRunner($s96ToolStatesPost === 17, "Student 96 universal tool states count remains exactly 17", $assertions, $passes);

    $s95Row24Post = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    assertRunner($s95Row24Post !== null && (int)$s95Row24Post['student_id'] === 95 && $s95Row24Post['updated_at'] === '2026-10-24 01:36:31', "Student 95 invariant row 24 remains untouched at 2026-10-24 01:36:31", $assertions, $passes);
}

echo "\n====================================================================\n";
echo "  TEST SUMMARY: {$passes} / {$assertions} ASSERTIONS PASSED        \n";
echo "====================================================================\n";

if ($passes !== $assertions) {
    exit(1);
}
exit(0);
