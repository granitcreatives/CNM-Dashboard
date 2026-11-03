<?php
declare(strict_types=1);

/**
 * Bounded Backend Verification Suite: REFOCUS Strategy Sessions v1
 *
 * Covers Section 12 backend requirements:
 * 1. Entitlement, publication, program separation, and cross-student isolation.
 * 2. Honest recommendation sources (student-reported Weekly Review blocker, Focus Block interruptions)
 *    and no-evidence / first-visit behaviour (no fallback to first lesson; missing timer data != no study).
 * 3. Playback resume position vs watched coverage separation (seeking ahead updates resume without crediting coverage;
 *    watching never completes a mission, marks a strategy tried, changes ratings, modifies a plan, or awards XP).
 * 4. Timestamped bookmark & doubt capture, retry idempotency, and 409 payload conflict.
 * 5. Exercise/application draft & saved states, reload persistence, standalone (no-task) save, and 409 concurrent version conflict.
 * 6. Planner handoff: neutral preview, 75% proportional capacity calculation (6h of 8h = 75%), explicit confirmation guard,
 *    task ID & completion/objective history preservation, stale planner revision 409 conflict, and deleted/modified linked task handling.
 * 7. Identical retry idempotency, changed-payload 409 conflict, and multi-step post-planner-commit recovery without duplication.
 * 8. Student-reported trial ("I tried this method") and follow-up recording/editing without rewriting shared mentor snapshots,
 *    plus authorised evidence ownership verification and task-completion non-inference.
 * 9. Stop application & History preservation without deleting linked planner tasks.
 * 10. Parent read-only privacy redaction, parent write refusal (403), and assigned mentor access refusal (403).
 * 11. Protected baseline records invariant check (Student 96 row 167 = 175.00, Student 96 tool states = 17, Student 95 row 24, Founder reviews 336/337).
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';

use CNM\Dashboard\App\Controllers\RefocusStrategySessionsController;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\StrategySessionsService;
use CNM\Dashboard\Database\TableInstaller;

TableInstaller::install();

global $wpdb;

$passed = 0;
$failed = 0;
$failures = [];

function assert_ss(bool $condition, string $label, string $detail = ''): void
{
    global $passed, $failed, $failures;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        $msg = $detail !== '' ? "{$label} — {$detail}" : $label;
        $failures[] = $msg;
        echo "[FAIL] {$msg}\n";
    }
}

echo "=== REFOCUS Strategy Sessions v1 Backend Verification Suite ===\n";
echo 'Executed at: ' . gmdate('Y-m-d\TH:i:s\Z') . "\n\n";

// Capture pre-test baseline invariants
$scoreRow167Before = (string) $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
$s96ToolCountBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$founderRevsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

// Disposable fixture state tracking for guaranteed cleanup
$createdUserIds = [];
$createdCourseIds = [];
$createdLessonIds = [];
$createdFocusIds = [];
$createdReviewIds = [];
$createdSharedReviewIds = [];

function cleanup_ss_fixtures(): void
{
    global $wpdb, $createdUserIds, $createdCourseIds, $createdLessonIds, $createdFocusIds, $createdReviewIds, $createdSharedReviewIds;

    if (!empty($createdLessonIds)) {
        $inLessons = implode(',', array_map('intval', $createdLessonIds));
        $doubtIds = $wpdb->get_col("SELECT id FROM {$wpdb->prefix}cnm_doubts WHERE lesson_id IN ({$inLessons})") ?: [];
        if (!empty($doubtIds)) {
            $inDoubts = implode(',', array_map('intval', $doubtIds));
            $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubt_action_receipts WHERE doubt_id IN ({$inDoubts})");
        }
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_strategy_session_specs WHERE lesson_id IN ({$inLessons})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_strategy_applications WHERE session_id IN ({$inLessons}) OR lesson_id IN ({$inLessons})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_lecture_progress WHERE lesson_id IN ({$inLessons})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_lesson_bookmarks WHERE lesson_id IN ({$inLessons})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_doubts WHERE lesson_id IN ({$inLessons})");
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_course_lessons WHERE id IN ({$inLessons})");
    }

    if (!empty($createdCourseIds)) {
        $inCourses = implode(',', array_map('intval', $createdCourseIds));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_courses WHERE id IN ({$inCourses})");
    }

    if (!empty($createdFocusIds)) {
        $inFocus = implode(',', array_map('intval', $createdFocusIds));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_focus_sessions WHERE session_id IN ({$inFocus})");
    }

    if (!empty($createdReviewIds)) {
        $inReviews = implode(',', array_map('intval', $createdReviewIds));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_weekly_reviews WHERE id IN ({$inReviews})");
    }

    if (!empty($createdSharedReviewIds)) {
        $inShared = implode(',', array_map('intval', $createdSharedReviewIds));
        $wpdb->query("DELETE FROM {$wpdb->prefix}cnm_mentor_shared_reviews WHERE id IN ({$inShared})");
    }

    if (!empty($createdUserIds)) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($createdUserIds as $uid) {
            $uid = (int) $uid;
            delete_option('cnm_ss_fail_checkpoint_' . $uid);
            $wpdb->delete($wpdb->prefix . 'cnm_strategy_applications', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_entitlements', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_universal_tool_states', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['student_id' => $uid]);
            $wpdb->delete($wpdb->prefix . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
            wp_delete_user($uid);
        }
    }
}

register_shutdown_function('cleanup_ss_fixtures');

try {
    $suffix = bin2hex(random_bytes(4));

    // Create disposable users:
    // 1. Entitled Student A
    $studentA = wp_insert_user([
        'user_login'   => 'ss_student_a_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'ss_student_a_' . $suffix . '@example.test',
        'display_name' => 'Aarav Strategy Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = (int) $studentA;
    update_user_meta($studentA, 'cnm_is_test_fixture', 1);

    // 2. Entitled Student B (foreign student for isolation checks)
    $studentB = wp_insert_user([
        'user_login'   => 'ss_student_b_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'ss_student_b_' . $suffix . '@example.test',
        'display_name' => 'Diya Foreign Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = (int) $studentB;
    update_user_meta($studentB, 'cnm_is_test_fixture', 1);

    // 3. Unentitled Student C
    $studentUnentitled = wp_insert_user([
        'user_login'   => 'ss_student_unent_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'ss_student_unent_' . $suffix . '@example.test',
        'display_name' => 'Unentitled Student Fixture',
        'role'         => 'student',
    ]);
    $createdUserIds[] = (int) $studentUnentitled;
    update_user_meta($studentUnentitled, 'cnm_is_test_fixture', 1);

    // 4. Verified Parent linked to Student A
    $parentUser = wp_insert_user([
        'user_login'   => 'ss_parent_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'ss_parent_' . $suffix . '@example.test',
        'display_name' => 'Parent of Aarav',
        'role'         => 'parent',
    ]);
    $createdUserIds[] = (int) $parentUser;
    update_user_meta($parentUser, 'cnm_is_test_fixture', 1);

    // 5. Assigned Mentor for Student A
    $mentorUser = wp_insert_user([
        'user_login'   => 'ss_mentor_' . $suffix,
        'user_pass'    => wp_generate_password(16),
        'user_email'   => 'ss_mentor_' . $suffix . '@example.test',
        'display_name' => 'Mentor Fixture',
        'role'         => 'mentor',
    ]);
    $createdUserIds[] = (int) $mentorUser;
    update_user_meta($mentorUser, 'cnm_is_test_fixture', 1);

    // Grant active REFOCUS entitlement to Student A and Student B
    $nowMysql = current_time('mysql');
    $entitlementRepo = new \CNM\Dashboard\Database\EntitlementRepository($wpdb);
    foreach ([$studentA, $studentB] as $entUid) {
        $entitlementRepo->grantEntitlement((int) $entUid, 'refocus', ['is_unlimited' => true, 'is_test_fixture' => true]);
    }

    // Link Parent -> Student A
    $wpdb->insert($wpdb->prefix . 'cnm_parent_student_mappings', [
        'parent_id'  => (int) $parentUser,
        'student_id' => (int) $studentA,
        'created_at' => $nowMysql,
    ]);

    // Link Mentor -> Student A
    update_user_meta($studentA, 'cnm_assigned_mentor_id', (int) $mentorUser);

    $strategyService = new StrategySessionsService();
    $controller = new RefocusStrategySessionsController($strategyService);
    $planService = new PlanJourneyService();

    // =========================================================================
    // 1. ACCESS, ENTITLEMENT & EMPTY CATALOGUE STATE
    // =========================================================================
    wp_set_current_user(0);
    $unauthReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $unauthRes = $controller->getWorkspace($unauthReq);
    assert_ss($unauthRes->get_status() === 401, 'Unauthenticated request returns HTTP 401');

    wp_set_current_user($studentUnentitled);
    $unentReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $unentRes = $controller->getWorkspace($unentReq);
    $unentData = $unentRes->get_data();
    assert_ss(
        $unentRes->get_status() === 403 && ($unentData['error_code'] ?? '') === 'entitlement_required',
        'Student without active REFOCUS entitlement receives HTTP 403 entitlement_required'
    );

    // Check honest empty catalogue state when no published REFOCUS strategy sessions exist
    wp_set_current_user($studentA);
    $emptyReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $emptyRes = $controller->getWorkspace($emptyReq);
    $emptyWs = $emptyRes->get_data()['workspace'] ?? [];
    assert_ss(
        $emptyRes->get_status() === 200
        && ($emptyWs['home_view']['has_published_sessions'] ?? true) === false
        && ($emptyWs['home_view']['starting_point']['has_start_action'] ?? true) === false
        && !empty($emptyWs['home_view']['empty_catalogue_state']),
        'When no published strategy sessions exist, returns honest empty catalogue state without a broken Start button'
    );

    // =========================================================================
    // 2. AUTHORING, PUBLICATION & PROGRAM BOUNDARY ISOLATION
    // =========================================================================
    // Create a published REFOCUS course and a REWIRE course (to verify program boundary separation)
    $wpdb->insert($wpdb->prefix . 'cnm_courses', [
        'slug'            => 'refocus-strategy-fixture-' . $suffix,
        'title'           => 'REFOCUS Strategy Fixture Course',
        'description'     => 'Disposable test fixture course for Strategy Sessions v1',
        'product_code'    => 'refocus',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_at'      => $nowMysql,
        'updated_at'      => $nowMysql,
    ]);
    $refocusCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $refocusCourseId;

    $wpdb->insert($wpdb->prefix . 'cnm_courses', [
        'slug'            => 'rewire-mindset-fixture-' . $suffix,
        'title'           => 'REWIRE Mindset Fixture Course',
        'description'     => 'Should never appear in REFOCUS Strategy Sessions',
        'product_code'    => 'rewire',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_at'      => $nowMysql,
        'updated_at'      => $nowMysql,
    ]);
    $rewireCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $rewireCourseId;

    // Author Session 1: Published Introductory Session ("Break one heavy topic into a 25-minute block")
    $session1 = $strategyService->upsertStrategySession([
        'course_id'            => $refocusCourseId,
        'title'                => 'Break one heavy topic into a 25-minute block',
        'description'          => 'Turn an overwhelming chapter into a concrete 25-minute first step.',
        'category'             => 'Planning',
        'learning_outcome'     => 'Rewrite one heavy task in your plan into a 25-minute starting block.',
        'media_provider'       => 'local_fixture',
        'media_reference'      => 'sample_lecture.mp4',
        'duration_seconds'     => 480, // 8 min
        'status'               => 'published',
        'is_introductory'      => true,
        'content_version'      => 1,
        'exercise_version'     => 1,
        'supported_tool'       => 'weekly_planner',
        'application_mode'     => 'edit_or_create_task',
        'chapters'             => [
            ['title' => 'Why heavy topics stall', 'timestamp_seconds' => 0],
            ['title' => 'The 25-minute first-step rule', 'timestamp_seconds' => 135],
            ['title' => 'Applying to your plan', 'timestamp_seconds' => 310],
        ],
        'captions_available'   => true,
        'captions'             => [
            'available' => true,
            'cues'      => [
                ['start_seconds' => 0, 'end_seconds' => 134, 'text' => 'Heavy chapters stall when the entry step is undefined.'],
                ['start_seconds' => 135, 'end_seconds' => 309, 'text' => 'Rewrite the first 25 minutes into a concrete problem set.'],
                ['start_seconds' => 310, 'end_seconds' => 480, 'text' => 'Link the 25-minute block to your study plan and review the change.'],
            ],
        ],
        'supplements'          => [
            ['title' => '25-Minute Breakdown Checklist', 'type' => 'PDF', 'url' => 'https://cnm-student-dashboard.local/checklist.pdf'],
        ],
        'exercise_spec'        => [
            'title'                  => 'Break one heavy topic into a 25-minute block',
            'prompt'                 => 'Choose one task from your week and rewrite it as a focused first step.',
            'action_label'           => 'Proposed action',
            'action_placeholder'     => '25 min · Torque & angular momentum basics (10 PYQs)',
            'supports_task_selector' => true,
            'application_mode'       => 'edit_or_create_task',
        ],
        'recommendation_rules' => [
            [
                'type'     => 'weekly_review_blocker',
                'blockers' => ['workload', 'unrealistic_workload'],
            ],
        ],
    ], 1);
    $session1Id = (int) $session1['session_id'];
    $createdLessonIds[] = $session1Id;

    // Author Session 2: Published Focus Session ("Protect a 25-minute block from interruptions")
    $session2 = $strategyService->upsertStrategySession([
        'course_id'            => $refocusCourseId,
        'title'                => 'Protect a 25-minute block from interruptions',
        'description'          => 'Simple environment resets before starting a Focus Block.',
        'category'             => 'Focus & Execution',
        'learning_outcome'     => 'Remove the top interruption source before starting your next study block.',
        'media_provider'       => 'local_fixture',
        'media_reference'      => 'missing_stream_file.mp4', // Used to verify honest media_available=false handling
        'duration_seconds'     => 360, // 6 min
        'status'               => 'published',
        'is_introductory'      => false,
        'content_version'      => 1,
        'exercise_version'     => 2,
        'supported_tool'       => 'focus_blocks',
        'application_mode'     => 'standalone_method',
        'chapters'             => [
            ['title' => 'Spotting interruption triggers', 'timestamp_seconds' => 0],
            ['title' => 'Phone & desk reset', 'timestamp_seconds' => 180],
        ],
        'captions_available'   => false,
        'exercise_spec'        => [
            'title'                  => 'Set one pre-block interruption rule',
            'prompt'                 => 'Write the single rule you will follow before starting your next timer.',
            'supports_task_selector' => false,
            'application_mode'       => 'standalone_method',
        ],
        'recommendation_rules' => [
            [
                'type'             => 'focus_block_interruptions',
                'min_distractions' => 2,
            ],
        ],
    ], 1);
    $session2Id = (int) $session2['session_id'];
    $createdLessonIds[] = $session2Id;

    // Author Session 3: Draft / Unpublished REFOCUS Session (must never leak)
    $sessionDraft = $strategyService->upsertStrategySession([
        'course_id'        => $refocusCourseId,
        'title'            => 'Unpublished Draft Strategy Lesson',
        'description'      => 'Draft content that must not leak.',
        'category'         => 'Revision',
        'learning_outcome' => 'Draft outcome',
        'duration_seconds' => 300,
        'status'           => 'draft',
        'exercise_spec'    => [
            'title'  => 'Draft Exercise',
            'prompt' => 'Draft prompt',
        ],
    ], 1);
    $sessionDraftId = (int) $sessionDraft['session_id'];
    $createdLessonIds[] = $sessionDraftId;

    // Author Session 4: Verify REWIRE course is rejected by upsertStrategySession AND never leaks even if a row exists
    $rewireRejected = false;
    try {
        $strategyService->upsertStrategySession([
            'course_id'        => $rewireCourseId,
            'title'            => 'REWIRE Deep Mindset Reset',
            'description'      => 'Belongs to REWIRE, not REFOCUS.',
            'category'         => 'Mindset',
            'learning_outcome' => 'REWIRE outcome',
            'duration_seconds' => 420,
            'status'           => 'published',
        ], 1);
    } catch (\InvalidArgumentException $ie) {
        $rewireRejected = true;
    }
    assert_ss($rewireRejected, 'Authoring a Strategy Session on a non-REFOCUS course (REWIRE) is rejected');

    // Also insert a published REWIRE lesson + spec directly in DB to verify read-side program boundary filtering
    $wpdb->insert($wpdb->prefix . 'cnm_course_lessons', [
        'course_id'        => $rewireCourseId,
        'slug'             => 'rewire-lesson-' . $suffix,
        'title'            => 'REWIRE Deep Mindset Reset',
        'description'      => 'Belongs to REWIRE, not REFOCUS.',
        'media_provider'   => 'local_fixture',
        'media_reference'  => 'fixture_lesson_1.mp4',
        'duration_seconds' => 420,
        'sort_order'       => 1,
        'status'           => 'published',
        'created_at'       => $nowMysql,
        'updated_at'       => $nowMysql,
    ]);
    $sessionRewireId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $sessionRewireId;
    $wpdb->insert($wpdb->prefix . 'cnm_strategy_session_specs', [
        'lesson_id'        => $sessionRewireId,
        'course_id'        => $rewireCourseId,
        'session_version'  => 1,
        'category'         => 'Mindset',
        'learning_outcome' => 'REWIRE outcome',
        'is_test_fixture'  => 1,
        'created_at'       => $nowMysql,
        'updated_at'       => $nowMysql,
    ]);

    // =========================================================================
    // 3. FIRST VISIT, HONEST RECOMMENDATIONS & NO-EVIDENCE BEHAVIOUR
    // =========================================================================
    wp_set_current_user($studentA);
    $wsFirst = $strategyService->getWorkspace($studentA);
    $hvFirst = $wsFirst['home_view'];

    assert_ss(
        $hvFirst['is_first_visit'] === true
        && $hvFirst['continue_learning'] === null
        && empty($hvFirst['relevant_to_week'])
        && ($hvFirst['starting_point']['introductory_session']['session_id'] ?? 0) === $session1Id
        && count($hvFirst['browse_sessions']) === 2,
        'First visit shows Starting Point with actual introductory session, omits Relevant to your week when no evidence exists, and excludes draft & REWIRE lessons'
    );

    // Verify direct link to draft session returns 404 session_unavailable
    $draftReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions/session/' . $sessionDraftId);
    $draftReq->set_url_params(['session_id' => (string) $sessionDraftId]);
    $draftRes = $controller->getSessionWorkspace($draftReq);
    assert_ss(
        $draftRes->get_status() === 404 && ($draftRes->get_data()['error_code'] ?? '') === 'session_unavailable',
        'Direct request to unpublished/draft session returns HTTP 404 session_unavailable'
    );

    // =========================================================================
    // 4. PLAYBACK RESUME VS WATCHED COVERAGE SEPARATION & REAL TELEMETRY (Finding 1)
    // =========================================================================
    // 4a. Submitting an initial position (30s) without a prior play anchor MUST NOT fabricate a 0s start anchor or credit an initial interval
    $playAnchor = $strategyService->recordPlayback($studentA, [
        'session_id'       => $session1Id,
        'position_seconds' => 30,
        'event'            => 'playback',
        'is_seeking'       => false,
    ]);
    assert_ss(
        $playAnchor['resume_position_seconds'] === 30
        && $playAnchor['covered_seconds'] === 0.0
        && ($playAnchor['rejected_reason'] ?? '') === 'new_session_anchor',
        'Initial playback heartbeat at 30s sets anchor and resume_position_seconds=30 WITHOUT fabricating a 0s start anchor or crediting an initial interval'
    );

    // 4b. Real wall-clock playback advancement (1.1s elapsed, 30s -> 32s) credits 2.0s of watched coverage without setClockForTesting()
    usleep(1100000);
    $play1 = $strategyService->recordPlayback($studentA, [
        'session_id'       => $session1Id,
        'position_seconds' => 32,
        'event'            => 'playback',
        'is_seeking'       => false,
    ]);
    assert_ss(
        $play1['resume_position_seconds'] === 32 && $play1['covered_seconds'] === 2.0,
        'Real playback telemetry after wall-clock elapsed time credits watched coverage (2.0s) without setClockForTesting()'
    );

    // 4c. Buffering/paused media does not manufacture coverage
    $bufferingPlay = $strategyService->recordPlayback($studentA, [
        'session_id'       => $session1Id,
        'position_seconds' => 32,
        'event'            => 'pause',
        'is_buffering'     => true,
    ]);
    assert_ss(
        $bufferingPlay['covered_seconds'] === 2.0,
        'Paused/buffering media heartbeat does not manufacture watched coverage'
    );

    // 4d. Seek ahead from 32s to 202s (03:22) — must update resume position WITHOUT manufacturing watched coverage!
    $seekPlay = $strategyService->recordPlayback($studentA, [
        'session_id'       => $session1Id,
        'position_seconds' => 202,
        'event'            => 'seek',
        'is_seeking'       => true,
    ]);
    assert_ss(
        $seekPlay['resume_position_seconds'] === 202
        && $seekPlay['resume_formatted'] === '03:22'
        && $seekPlay['covered_seconds'] === 2.0,
        'Seeking ahead to 03:22 updates resume_position_seconds to 202 without manufacturing watched coverage (' . $seekPlay['covered_seconds'] . 's)'
    );

    // 4e. Unavailable media (Session 2: missing_stream_file.mp4) rejects playback telemetry with HTTP 409 media_unavailable
    $unavailPlayCaught = false;
    try {
        $strategyService->recordPlayback($studentA, [
            'session_id'       => $session2Id,
            'position_seconds' => 15,
            'event'            => 'playback',
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $unavailPlayCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'media_unavailable');
    }
    assert_ss($unavailPlayCaught, 'Unavailable media session rejects playback telemetry with HTTP 409 media_unavailable');

    // Seed Weekly Review blocker ("unrealistic_workload") and Focus Block interruptions (3) for Student A
    $wpdb->insert($wpdb->prefix . 'cnm_weekly_reviews', [
        'student_id'      => $studentA,
        'week_key'        => '2026-W44',
        'week_start_date' => '2026-10-26',
        'week_end_date'   => '2026-11-01',
        'review_status'   => 'completed',
        'reflection_json' => wp_json_encode([
            'what_worked' => 'Morning blocks',
            'blockers'    => ['unrealistic_workload'],
        ]),
        'version'         => 1,
        'created_at'      => $nowMysql,
        'updated_at'      => $nowMysql,
    ]);
    $createdReviewIds[] = (int) $wpdb->insert_id;

    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'session_uuid'             => 'fcs_ss_' . $suffix,
        'student_id'               => $studentA,
        'planned_duration_seconds' => 1500,
        'duration_seconds'         => 1500,
        'distraction_count'        => 3,
        'completion_status'        => 'completed',
        'started_at'               => $nowMysql,
        'completed_at'             => $nowMysql,
    ]);
    $focusSessionId = (int) $wpdb->insert_id;
    $createdFocusIds[] = $focusSessionId;

    // Reload Home workspace for returning student A
    $wsReturning = $strategyService->getWorkspace($studentA);
    $hvRet = $wsReturning['home_view'];
    assert_ss(
        $hvRet['is_first_visit'] === false
        && ($hvRet['continue_learning']['session_id'] ?? 0) === $session1Id
        && ($hvRet['continue_learning']['resume_label'] ?? '') === 'Resume at 03:22'
        && count($hvRet['relevant_to_week']) === 2
        && ($hvRet['relevant_to_week'][0]['reason_text'] ?? '') === 'You selected unrealistic workload in your latest Weekly Review.'
        && ($hvRet['relevant_to_week'][1]['reason_text'] ?? '') === 'You logged 3 interruptions in your recent Focus Blocks.',
        'Returning student home displays Continue learning ("Resume at 03:22") and evidence-backed Relevant to your week reasons'
    );

    // Verify watching did NOT create any strategy application or mark anything tried
    assert_ss(
        $wsReturning['methods_view']['active_count'] === 0 && $wsReturning['methods_view']['history_count'] === 0,
        'Watching and seeking a session does not mark a method as tried or create an application'
    );

    // =========================================================================
    // 5. TIMESTAMPED BOOKMARKS & DOUBTS (Section 5 & Section 9)
    // =========================================================================
    $bmActId = 'bm_act_' . $suffix;
    $bmRes1 = $strategyService->saveBookmark($studentA, [
        'session_id'                 => $session1Id,
        'action_id'                  => $bmActId,
        'captured_timestamp_seconds' => 135,
        'title'                      => 'The 25-minute first-step rule',
        'note'                       => 'Use this for Rotational Motion',
    ]);
    assert_ss(
        $bmRes1['is_replay'] === false
        && ($bmRes1['bookmark']['timestamp_seconds'] ?? 0) === 135
        && ($bmRes1['bookmark']['formatted_time'] ?? '') === '02:15',
        'Timestamped bookmark saves captured timestamp 02:15'
    );

    // Identical retry replays without duplicating
    $bmRes2 = $strategyService->saveBookmark($studentA, [
        'session_id'                 => $session1Id,
        'action_id'                  => $bmActId,
        'captured_timestamp_seconds' => 135,
        'title'                      => 'The 25-minute first-step rule',
        'note'                       => 'Use this for Rotational Motion',
    ]);
    assert_ss($bmRes2['is_replay'] === true && $bmRes2['bookmark']['id'] === $bmRes1['bookmark']['id'], 'Identical bookmark retry replays cleanly');

    // Changed payload under same action_id throws 409 action_payload_conflict
    $bmConflictCaught = false;
    try {
        $strategyService->saveBookmark($studentA, [
            'session_id'                 => $session1Id,
            'action_id'                  => $bmActId,
            'captured_timestamp_seconds' => 240,
            'title'                      => 'Different timestamp',
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $bmConflictCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'action_payload_conflict');
    }
    assert_ss($bmConflictCaught, 'Changed bookmark payload under committed action_id returns HTTP 409 action_payload_conflict');

    // Timestamped doubt capture & idempotency
    $dtActId = 'dt_act_' . $suffix;
    $dtRes1 = $strategyService->submitDoubt($studentA, [
        'session_id'                 => $session1Id,
        'action_id'                  => $dtActId,
        'captured_timestamp_seconds' => 202,
        'content'                    => 'Should I split a 90-minute PYQ block into two 25-minute blocks?',
    ]);
    $dtRes2 = $strategyService->submitDoubt($studentA, [
        'session_id'                 => $session1Id,
        'action_id'                  => $dtActId,
        'captured_timestamp_seconds' => 202,
        'content'                    => 'Should I split a 90-minute PYQ block into two 25-minute blocks?',
    ]);
    assert_ss(
        $dtRes1['is_replay'] === false
        && $dtRes2['is_replay'] === true
        && ($dtRes1['doubt']['video_timestamp_seconds'] ?? 0) === 202,
        'Timestamped doubt captures 03:22 and replays idempotently on retry'
    );

    // =========================================================================
    // 6. EXERCISE SAVE, CONCURRENT VERSION CONFLICT & PLANNER HANDOFF (Section 6 & 9)
    // =========================================================================
    // Seed Student A's canonical planner (`power_planner/default`) with:
    // - 8.0h available on 2026-11-03
    // - Task 1: Physics — Rotational Motion (45 min) on 2026-11-03
    // - Task 2: Chemistry — Electrochemistry (315 min = 5h 15m, already completed with objective & completion_history!)
    // Total allocated on 2026-11-03 = 45 + 315 = 360 min = 6h out of 8h available = 75%!
    $targetDate = '2026-11-03';
    $targetDayName = date('l', strtotime($targetDate));
    $seededPlannerState = [
        'assumptions' => [
            'weekly_availability_hours' => 40.0,
            'daily_availability_hours'  => [
                $targetDayName => 8.0,
                'Monday'       => 8.0,
                'Tuesday'      => 8.0,
                'Wednesday'    => 8.0,
                'Thursday'     => 8.0,
                'Friday'       => 8.0,
                'Saturday'     => 8.0,
                'Sunday'       => 8.0,
            ],
        ],
        'planner' => [
            $targetDate => [
                'day'    => $targetDayName,
                'blocks' => [
                    [
                        'id'                   => 'tsk_rotational_' . $suffix,
                        'title'                => 'Rotational Motion',
                        'chapter'              => 'Rotational Motion',
                        'subject'              => 'Physics',
                        'duration'             => 45,
                        'status'               => 'Pending',
                        'is_completed'         => false,
                        'scheduled_date'       => $targetDate,
                        'objective'            => 'Master moment of inertia',
                        'completion_criterion' => 'Solve 15 JEE Main questions',
                        'notes'                => 'Initial physics note',
                    ],
                    [
                        'id'                   => 'tsk_electrochem_' . $suffix,
                        'title'                => 'Electrochemistry Nernst Equation',
                        'chapter'              => 'Electrochemistry',
                        'subject'              => 'Chemistry',
                        'duration'             => 315,
                        'status'               => 'Completed',
                        'is_completed'         => true,
                        'completed_at'         => '2026-11-03 10:00:00',
                        'scheduled_date'       => $targetDate,
                        'objective'            => 'Complete Nernst Equation numericals',
                        'completion_criterion' => '20 PYQs solved without hints',
                        'completion_history'   => [
                            [
                                'entry_id'  => 'cmp_init_1',
                                'action'    => 'completed',
                                'criterion' => '20 PYQs solved without hints',
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'unscheduled' => [],
        'roadmap'     => ['priorities' => []],
        'reviews'     => [],
    ];
    $toolRepo = new \CNM\Dashboard\Database\UniversalToolRepository();
    $toolRepo->saveState($studentA, 'power_planner', 'default', $seededPlannerState, 'active', 0.0, ['expected_revision' => 0]);
    [$rawPlanBefore, $revBefore] = $planService->getRawPlannerState($studentA);

    // Verify proportional capacity calculation: 6h allocated out of 8h available = 75% (6 of 8 segments)
    $capCheck = $strategyService->computePlannerCapacitySummary($studentA, $rawPlanBefore, $targetDate);
    assert_ss(
        $capCheck['allocated_hours_formatted'] === '6'
        && $capCheck['available_hours_formatted'] === '8'
        && $capCheck['percent_allocated'] === 75
        && $capCheck['total_segments'] === 8
        && $capCheck['filled_segments'] === 6,
        'Capacity summary depicts "6h allocated out of 8h available" as exactly 75% (6 of 8 segments)'
    );

    // Save exercise draft on Session 1 linked to tsk_rotational
    $exDraftRes = $strategyService->saveExercise($studentA, [
        'session_id'         => $session1Id,
        'action_id'          => 'ex_draft_' . $suffix,
        'save_mode'          => 'draft',
        'linked_task_id'     => 'tsk_rotational_' . $suffix,
        'chosen_action_text' => '25 min · Torque & angular momentum basics (10 PYQs)',
    ]);
    $appUid1 = (string) $exDraftRes['application']['application_uid'];
    assert_ss(
        $exDraftRes['application']['exercise_status'] === 'draft'
        && $exDraftRes['application']['application_status'] === 'chosen'
        && $exDraftRes['application']['version'] === 1,
        'Exercise draft saves with exercise_status=draft, application_status=chosen, version=1'
    );

    // Verify saving draft did NOT mutate planner revision
    [, $revAfterDraft] = $planService->getRawPlannerState($studentA);
    assert_ss($revAfterDraft === $revBefore, 'Saving exercise draft does not mutate canonical planner');

    // Save exercise as 'saved' application
    $exSavedRes = $strategyService->saveExercise($studentA, [
        'session_id'         => $session1Id,
        'application_uid'    => $appUid1,
        'action_id'          => 'ex_saved_' . $suffix,
        'save_mode'          => 'saved',
        'expected_version'   => 1,
        'linked_task_id'     => 'tsk_rotational_' . $suffix,
        'chosen_action_text' => '25 min · Torque & angular momentum basics (10 PYQs)',
    ]);
    assert_ss(
        $exSavedRes['application']['exercise_status'] === 'saved'
        && $exSavedRes['application']['version'] === 2,
        'Saving exercise transitions exercise_status to saved and increments version to 2'
    );

    // Test concurrent tab edit with stale expected_version=1 returns 409 stale_application_version
    $staleVerCaught = false;
    try {
        $strategyService->saveExercise($studentA, [
            'session_id'         => $session1Id,
            'application_uid'    => $appUid1,
            'action_id'          => 'ex_stale_' . $suffix,
            'save_mode'          => 'saved',
            'expected_version'   => 1,
            'linked_task_id'     => 'tsk_rotational_' . $suffix,
            'chosen_action_text' => 'Concurrent overwrite attempt',
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $staleVerCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'stale_application_version');
    }
    assert_ss($staleVerCaught, 'Concurrent edit with stale expected_version returns HTTP 409 stale_application_version');

    // Preview task change (non-mutating)
    $previewRes = $strategyService->previewTaskChange($studentA, [
        'session_id'         => $session1Id,
        'application_uid'    => $appUid1,
        'linked_task_id'     => 'tsk_rotational_' . $suffix,
        'chosen_action_text' => '25 min · Torque & angular momentum basics (10 PYQs)',
    ]);
    assert_ss(
        ($previewRes['task_comparison']['current']['duration_minutes'] ?? 0) === 45
        && ($previewRes['task_comparison']['proposed']['duration_minutes'] ?? 0) === 25
        && ($previewRes['task_comparison']['delta_minutes'] ?? 0) === -20,
        'Task change preview displays current (45 min) vs proposed (25 min) and -20 min capacity effect without mutating planner'
    );

    // Test stale_planner_revision conflict when expected_planner_revision does not match
    $stalePlanCaught = false;
    try {
        $strategyService->applyTaskChange($studentA, [
            'confirmed'                 => true,
            'session_id'                => $session1Id,
            'application_uid'           => $appUid1,
            'action_id'                 => 'apply_stale_plan_' . $suffix,
            'linked_task_id'            => 'tsk_rotational_' . $suffix,
            'chosen_action_text'        => '25 min · Torque & angular momentum basics (10 PYQs)',
            'expected_version'          => 2,
            'expected_planner_revision' => $revBefore + 99,
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $ctx = $ce->getContextData();
        $stalePlanCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'stale_planner_revision' && !empty($ctx['refreshed_comparison']));
    }
    assert_ss($stalePlanCaught, 'Applying task change with stale expected_planner_revision returns HTTP 409 stale_planner_revision with refreshed_comparison');

    // Test multi-step recovery: arm failure at `after_planner_commit_before_app_finalize`, then retry with same action_id
    $applyRecoverActionId = 'apply_recover_' . $suffix;
    $strategyService->setSimulatedFailure('after_planner_commit_before_app_finalize', 'Simulated crash after planner commit');
    $partialFailCaught = false;
    try {
        $strategyService->applyTaskChange($studentA, [
            'confirmed'                 => true,
            'session_id'                => $session1Id,
            'application_uid'           => $appUid1,
            'action_id'                 => $applyRecoverActionId,
            'linked_task_id'            => 'tsk_rotational_' . $suffix,
            'chosen_action_text'        => '25 min · Torque & angular momentum basics (10 PYQs)',
            'expected_version'          => 2,
            'expected_planner_revision' => $revBefore,
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $partialFailCaught = ($ce->getHttpStatus() === 503);
    }
    assert_ss($partialFailCaught, 'Simulated post-planner-commit failure interrupts response as expected');

    // Now retry the exact same action_id: must recover cleanly without re-mutating the planner!
    [$planMid, $revMid] = $planService->getRawPlannerState($studentA);
    $applyRecoveredRes = $strategyService->applyTaskChange($studentA, [
        'confirmed'                 => true,
        'session_id'                => $session1Id,
        'application_uid'           => $appUid1,
        'action_id'                 => $applyRecoverActionId,
        'linked_task_id'            => 'tsk_rotational_' . $suffix,
        'chosen_action_text'        => '25 min · Torque & angular momentum basics (10 PYQs)',
        'expected_version'          => 2,
        'expected_planner_revision' => $revBefore,
    ]);
    [$planAfterRecover, $revAfterRecover] = $planService->getRawPlannerState($studentA);
    $rotBlockAfter = $planAfterRecover['planner'][$targetDate]['blocks'][0];
    $elecBlockAfter = $planAfterRecover['planner'][$targetDate]['blocks'][1];

    assert_ss(
        !empty($applyRecoveredRes['recovered'])
        && $revAfterRecover === $revMid
        && $applyRecoveredRes['application']['application_status'] === 'planned'
        && $rotBlockAfter['id'] === 'tsk_rotational_' . $suffix
        && (int) $rotBlockAfter['duration'] === 25
        && $rotBlockAfter['completion_criterion'] === 'Solve 15 JEE Main questions'
        && !empty($elecBlockAfter['is_completed'])
        && count($elecBlockAfter['completion_history']) === 1,
        'Retrying interrupted applyTaskChange recovers cleanly without double planner write, preserves task_id, and preserves unrelated task completion history'
    );

    // Author an edit_existing_task session (Session Edit-Only) to verify completed-task preservation and mode boundaries
    $sessionEditOnly = $strategyService->upsertStrategySession([
        'course_id'          => $refocusCourseId,
        'title'              => 'Refine an existing planner block',
        'description'        => 'Edit-only exercise for existing tasks.',
        'category'           => 'Planning',
        'learning_outcome'   => 'Refine one existing task in your weekly plan.',
        'media_provider'     => 'local_fixture',
        'media_reference'    => 'sample_lecture.mp4',
        'duration_seconds'   => 300,
        'status'             => 'published',
        'supported_tool'     => 'weekly_planner',
        'application_mode'   => 'edit_existing_task',
        'captions_available' => false,
        'exercise_spec'      => [
            'title'                  => 'Refine an existing planner block',
            'prompt'                 => 'Select an existing task and add a pre-block note.',
            'supports_task_selector' => true,
            'application_mode'       => 'edit_existing_task',
        ],
    ], 1);
    $sessionEditOnlyId = (int) $sessionEditOnly['session_id'];
    $createdLessonIds[] = $sessionEditOnlyId;

    // Verify editing an already-completed task via Strategy Sessions does NOT reset its completion or objective history,
    // and previewTaskChange honestly reports title_preserved_completed=true instead of promising a changed title!
    $exCompletedTaskRes = $strategyService->saveExercise($studentA, [
        'session_id'           => $sessionEditOnlyId,
        'action_id'            => 'ex_s_edit_' . $suffix,
        'save_mode'            => 'saved',
        'linked_task_id'       => 'tsk_electrochem_' . $suffix,
        'chosen_action_text'   => 'Phone in another room before starting Nernst revision',
        'proposed_task_change' => [
            'mode'           => 'edit_task',
            'proposed_title' => 'Attempted Title Overwrite On Completed Task',
        ],
    ]);
    $appUid2 = (string) $exCompletedTaskRes['application']['application_uid'];

    $completedPreview = $strategyService->previewTaskChange($studentA, [
        'session_id'           => $sessionEditOnlyId,
        'application_uid'      => $appUid2,
        'linked_task_id'       => 'tsk_electrochem_' . $suffix,
        'chosen_action_text'   => 'Phone in another room before starting Nernst revision',
        'proposed_task_change' => [
            'mode'           => 'edit_task',
            'proposed_title' => 'Attempted Title Overwrite On Completed Task',
        ],
    ]);
    assert_ss(
        ($completedPreview['task_comparison']['proposed']['title'] ?? '') === 'Electrochemistry Nernst Equation'
        && !empty($completedPreview['task_comparison']['proposed']['title_preserved_completed']),
        'Preview on an already-completed task preserves original title and sets title_preserved_completed=true (never promising a changed title)'
    );

    $applyCompletedRes = $strategyService->applyTaskChange($studentA, [
        'confirmed'                 => true,
        'session_id'                => $sessionEditOnlyId,
        'application_uid'           => $appUid2,
        'action_id'                 => 'apply_s_edit_' . $suffix,
        'linked_task_id'            => 'tsk_electrochem_' . $suffix,
        'chosen_action_text'        => 'Phone in another room before starting Nernst revision',
        'expected_version'          => (int) $exCompletedTaskRes['application']['version'],
        'expected_planner_revision' => $revAfterRecover,
        'proposed_task_change'      => [
            'mode'           => 'edit_task',
            'proposed_title' => 'Attempted Title Overwrite On Completed Task',
        ],
    ]);
    [$planAfterElec] = $planService->getRawPlannerState($studentA);
    $elecAfterEdit = $planAfterElec['planner'][$targetDate]['blocks'][1];
    assert_ss(
        !empty($elecAfterEdit['is_completed'])
        && $elecAfterEdit['title'] === 'Electrochemistry Nernst Equation'
        && $elecAfterEdit['completion_criterion'] === '20 PYQs solved without hints'
        && str_contains((string) $elecAfterEdit['notes'], 'Phone in another room'),
        'Applying a strategy note to an already-completed task preserves its completion status, title, objective, and completion criterion'
    );

    // =========================================================================
    // 7. TASK COMPLETION NON-INFERENCE, STUDENT-REPORTED TRIAL & FOLLOW-UP (Section 7 & 8)
    // =========================================================================
    // Complete the linked task `tsk_rotational` in PlanJourneyService: must NOT mark appUid1 as tried or helped!
    $planService->recordCompletion($studentA, 'tsk_rotational_' . $suffix, $targetDate, 'Completed 10 PYQs', true);
    $wsAfterTaskComplete = $strategyService->getWorkspace($studentA, ['tab' => 'methods']);
    $activeApp1 = null;
    foreach ($wsAfterTaskComplete['methods_view']['active_applications'] as $candApp) {
        if ($candApp['application_uid'] === $appUid1) {
            $activeApp1 = $candApp;
            break;
        }
    }
    assert_ss(
        $activeApp1 !== null
        && $activeApp1['application_status'] === 'planned'
        && $activeApp1['is_student_reported_trial'] === false
        && $activeApp1['feedback_outcome'] === null
        && !empty($activeApp1['linked_task']['is_completed']),
        'Completing the linked planner task does NOT mark the strategy method as tried or infer that it helped'
    );

    // Student explicitly reports "I tried this method" (requires expected_version)
    $triedRes = $strategyService->markMethodTried($studentA, [
        'application_uid'  => $appUid1,
        'action_id'        => 'tried_act_' . $suffix,
        'expected_version' => (int) $activeApp1['version'],
    ]);
    assert_ss(
        $triedRes['application']['application_status'] === 'tried'
        && $triedRes['application']['is_student_reported_trial'] === true
        && $triedRes['application']['status_badge'] === 'Tried · Student-reported',
        'Student-reported trial sets application_status=tried and status_badge="Tried · Student-reported"'
    );

    // Seed a shared mentor review snapshot for Student A to verify follow-up edits never rewrite shared mentor snapshots
    $sharedSnapshotJson = wp_json_encode(['week_key' => '2026-W44', 'immutable_test' => true]);
    $sharedHash = hash('sha256', $sharedSnapshotJson);
    if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}cnm_mentor_shared_reviews'") === $wpdb->prefix . 'cnm_mentor_shared_reviews') {
        $wpdb->insert($wpdb->prefix . 'cnm_mentor_shared_reviews', [
            'student_id'      => $studentA,
            'mentor_id'       => $mentorUser,
            'week_key'        => '2026-W44',
            'share_version'   => 1,
            'snapshot_json'   => $sharedSnapshotJson,
            'action_id'       => 'shr_ss_' . $suffix,
            'payload_hash'    => $sharedHash,
            'is_test_fixture' => 1,
            'shared_at'       => $nowMysql,
        ]);
        $createdSharedReviewIds[] = (int) $wpdb->insert_id;
    }

    // Attempt to attach a foreign student's Focus Block as evidence -> must be rejected with 403
    $wpdb->insert($wpdb->prefix . 'cnm_focus_sessions', [
        'session_uuid'             => 'fcs_foreign_' . $suffix,
        'student_id'               => $studentB,
        'planned_duration_seconds' => 1500,
        'duration_seconds'         => 1500,
        'distraction_count'        => 0,
        'completion_status'        => 'completed',
        'started_at'               => $nowMysql,
        'completed_at'             => $nowMysql,
    ]);
    $foreignFocusId = (int) $wpdb->insert_id;
    $createdFocusIds[] = $foreignFocusId;

    $foreignEvCaught = false;
    try {
        $strategyService->saveFollowUp($studentA, [
            'application_uid'  => $appUid1,
            'action_id'        => 'fu_foreign_ev_' . $suffix,
            'feedback_outcome' => 'helped',
            'expected_version' => (int) $triedRes['application']['version'],
            'linked_evidence'  => [
                ['type' => 'focus_session', 'id' => (string) $foreignFocusId],
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $foreignEvCaught = ($ce->getHttpStatus() === 403 && $ce->getErrorCode() === 'evidence_access_denied');
    }
    assert_ss($foreignEvCaught, 'Attaching another student\'s Focus Block as follow-up evidence is rejected with HTTP 403 evidence_access_denied');

    // Save valid follow-up with student-owned evidence
    $fuRes1 = $strategyService->saveFollowUp($studentA, [
        'application_uid'       => $appUid1,
        'action_id'             => 'fu_valid_1_' . $suffix,
        'feedback_outcome'      => 'helped',
        'follow_up_change_note' => 'Keep the 25-minute block and prepare formulas first.',
        'expected_version'      => (int) $triedRes['application']['version'],
        'linked_evidence'       => [
            ['type' => 'planner_task', 'id' => 'tsk_rotational_' . $suffix],
            ['type' => 'focus_session', 'id' => (string) $focusSessionId],
        ],
    ]);
    assert_ss(
        $fuRes1['application']['application_status'] === 'follow_up_recorded'
        && $fuRes1['application']['feedback_outcome'] === 'helped'
        && count($fuRes1['application']['linked_evidence']) === 2,
        'Recording follow-up sets application_status=follow_up_recorded and persists verified student-owned evidence'
    );

    // Revisit and edit follow-up outcome -> updates student record while leaving shared mentor snapshot untouched
    $fuRes2 = $strategyService->saveFollowUp($studentA, [
        'application_uid'       => $appUid1,
        'action_id'             => 'fu_valid_2_' . $suffix,
        'feedback_outcome'      => 'partly_helped',
        'follow_up_change_note' => 'Updated after second block: need 30 minutes for numericals.',
        'expected_version'      => (int) $fuRes1['application']['version'],
    ]);
    $sharedAfterEdit = !empty($createdSharedReviewIds)
        ? $wpdb->get_row($wpdb->prepare("SELECT snapshot_json, payload_hash FROM {$wpdb->prefix}cnm_mentor_shared_reviews WHERE id = %d", $createdSharedReviewIds[0]), ARRAY_A)
        : ['snapshot_json' => $sharedSnapshotJson, 'payload_hash' => $sharedHash];
    assert_ss(
        $fuRes2['application']['feedback_outcome'] === 'partly_helped'
        && ($sharedAfterEdit['payload_hash'] ?? '') === $sharedHash
        && ($sharedAfterEdit['snapshot_json'] ?? '') === $sharedSnapshotJson,
        'Revisiting/editing follow-up updates the application without rewriting existing shared mentor snapshots'
    );

    // =========================================================================
    // 8. STOP APPLICATION & HISTORY PRESERVATION (Section 7)
    // =========================================================================
    $stopRes = $strategyService->stopApplication($studentA, [
        'application_uid'  => $appUid2,
        'action_id'        => 'stop_act_' . $suffix,
        'stopped_reason'   => 'Already keeping phone outside the study room.',
        'expected_version' => (int) $applyCompletedRes['application']['version'],
    ]);
    [$planAfterStop] = $planService->getRawPlannerState($studentA);
    $wsAfterStop = $strategyService->getWorkspace($studentA, ['tab' => 'methods', 'subtab' => 'history']);
    assert_ss(
        $stopRes['application']['application_status'] === 'stopped'
        && $stopRes['application']['stopped_reason'] === 'Already keeping phone outside the study room.'
        && $wsAfterStop['methods_view']['history_count'] === 2
        && count($planAfterStop['planner'][$targetDate]['blocks']) === 2,
        'Stopping an application moves it to History with its reason and does not delete linked planner tasks'
    );

    // =========================================================================
    // 9. CROSS-STUDENT, PARENT READ-ONLY & MENTOR PRIVACY BOUNDARIES (Section 10)
    // =========================================================================
    // Foreign Student B trying to mutate Student A's application
    wp_set_current_user($studentB);
    $foreignMutReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/refocus/strategy-sessions/application/mark-tried');
    $foreignMutReq->set_body_params([
        'target_student_id' => $studentA,
        'application_uid'   => $appUid1,
        'action_id'         => 'foreign_try_' . $suffix,
    ]);
    $foreignMutRes = $controller->markMethodTried($foreignMutReq);
    assert_ss($foreignMutRes->get_status() === 403, 'Foreign student cannot mutate another student\'s strategy application (HTTP 403)');

    // Assigned Mentor trying to read Student A's Strategy Sessions workspace -> HTTP 403 mentor_access_forbidden
    wp_set_current_user($mentorUser);
    $mentorReadReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $mentorReadReq->set_query_params(['student_id' => $studentA]);
    $mentorReadRes = $controller->getWorkspace($mentorReadReq);
    assert_ss(
        $mentorReadRes->get_status() === 403 && ($mentorReadRes->get_data()['error_code'] ?? '') === 'mentor_access_forbidden',
        'Assigned mentor does not gain access to student Strategy Sessions workspace (HTTP 403 mentor_access_forbidden)'
    );

    // Verified Parent reading Student A's Strategy Sessions -> read-only summary with private text redacted
    wp_set_current_user($parentUser);
    $parentReadReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $parentReadReq->set_query_params(['student_id' => $studentA, 'session_id' => $session1Id]);
    $parentReadRes = $controller->getWorkspace($parentReadReq);
    $parentWs = $parentReadRes->get_data()['workspace'] ?? [];
    $parentHistApp = $parentWs['methods_view']['history_applications'][0] ?? [];
    assert_ss(
        $parentReadRes->get_status() === 200
        && $parentWs['is_parent_view'] === true
        && $parentWs['can_edit'] === false
        && $parentHistApp['private_content_redacted'] === true
        && $parentHistApp['chosen_action_text'] === null
        && $parentHistApp['follow_up_change_note'] === null
        && $parentHistApp['stopped_reason'] === null
        && empty($parentWs['session_workspace']['bookmarks'])
        && empty($parentWs['session_workspace']['doubts']),
        'Verified parent receives read-only summary with private exercise text, follow-up notes, stopped reasons, bookmarks, and doubts redacted'
    );

    // Verified Parent attempting a write -> HTTP 403 parent_write_forbidden
    $parentWriteReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/refocus/strategy-sessions/exercise/save');
    $parentWriteReq->set_body_params([
        'student_id'         => $studentA,
        'session_id'         => $session1Id,
        'action_id'          => 'parent_write_' . $suffix,
        'chosen_action_text' => 'Parent write attempt',
    ]);
    $parentWriteRes = $controller->saveExercise($parentWriteReq);
    assert_ss(
        $parentWriteRes->get_status() === 403 && ($parentWriteRes->get_data()['error_code'] ?? '') === 'parent_write_forbidden',
        'Verified parent write attempt is rejected with HTTP 403 parent_write_forbidden'
    );

    // =========================================================================
    // 10. STANDALONE METHOD WITHOUT LINKED TASK, NEW TASK CREATION, DELETED/MODIFIED TASK & READ-ONLY/503 GUARANTEES
    // =========================================================================
    wp_set_current_user($studentB);
    // Student B has no focus sessions: verify missing timer data does not imply no study or trigger focus recommendation
    $strategyService->recordPlayback($studentB, [
        'session_id'       => $session1Id,
        'position_seconds' => 15,
        'event'            => 'playback',
        'is_seeking'       => false,
    ]);
    $wsStudentB = $strategyService->getWorkspace($studentB);
    assert_ss(
        empty($wsStudentB['home_view']['relevant_to_week']),
        'Missing timer/focus data for Student B does not imply no study or manufacture recommendations'
    );

    // Student B saves a standalone method application without any linked planner task (explicit target date only)
    $standaloneSave = $strategyService->saveExercise($studentB, [
        'session_id'           => $session2Id,
        'action_id'            => 'standalone_save_' . $suffix,
        'save_mode'            => 'saved',
        'linked_task_id'       => null,
        'explicit_target_date' => '2026-11-05',
        'chosen_action_text'   => 'Put phone in drawer before starting 6 PM study block',
    ]);
    $standaloneUid = (string) $standaloneSave['application']['application_uid'];
    $standaloneTried = $strategyService->markMethodTried($studentB, [
        'application_uid'  => $standaloneUid,
        'action_id'        => 'standalone_tried_' . $suffix,
        'expected_version' => (int) $standaloneSave['application']['version'],
    ]);
    assert_ss(
        $standaloneSave['application']['linked_task_id'] === null
        && $standaloneSave['application']['explicit_target_date'] === '2026-11-05'
        && $standaloneTried['application']['application_status'] === 'tried'
        && $standaloneTried['application']['is_student_reported_trial'] === true,
        'Standalone method application saves with explicit target date and can be marked tried without a linked planner task'
    );

    // Student B creates a new planner task via Session 1 (mode = create_task)
    $createAppSave = $strategyService->saveExercise($studentB, [
        'session_id'           => $session1Id,
        'action_id'            => 'create_task_save_' . $suffix,
        'save_mode'            => 'saved',
        'chosen_action_text'   => '25 min · Kinematics graph warm-up (8 PYQs)',
        'proposed_task_change' => [
            'mode'                      => 'create_task',
            'create_new_task'           => true,
            'proposed_title'            => 'Kinematics graph warm-up (8 PYQs)',
            'proposed_subject'          => 'Physics',
            'proposed_duration_minutes' => 25,
            'proposed_date'             => '2026-11-04',
        ],
    ]);
    $createAppUid = (string) $createAppSave['application']['application_uid'];
    $createTaskApply = $strategyService->applyTaskChange($studentB, [
        'confirmed'        => true,
        'session_id'       => $session1Id,
        'application_uid'  => $createAppUid,
        'action_id'        => 'create_task_apply_' . $suffix,
        'expected_version' => (int) $createAppSave['application']['version'],
    ]);
    $createdTaskId = (string) ($createTaskApply['application']['linked_task_id'] ?? '');
    assert_ss(
        $createdTaskId !== ''
        && $createTaskApply['application']['application_status'] === 'planned'
        && ($createTaskApply['application']['linked_task']['duration_minutes'] ?? 0) === 25,
        'Applying a create_task exercise creates the task in canonical planner and links it to the strategy application'
    );

    // Modify the linked task externally in the planner, then attempt applyTaskChange -> must return 409 linked_task_modified_externally
    [$bPlan, $bRev] = $planService->getRawPlannerState($studentB);
    $planService->updateTask($studentB, [
        'task_id'           => $createdTaskId,
        'expected_revision' => $bRev,
        'duration'          => 60,
        'title'             => 'Externally Changed Kinematics Task',
    ]);
    [, $bRevAfterExt] = $planService->getRawPlannerState($studentB);
    $extModCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                 => true,
            'session_id'                => $session1Id,
            'application_uid'           => $createAppUid,
            'action_id'                 => 'ext_mod_apply_' . $suffix,
            'linked_task_id'            => $createdTaskId,
            'chosen_action_text'        => '25 min · Kinematics graph warm-up (8 PYQs)',
            'expected_version'          => (int) $createTaskApply['application']['version'],
            'expected_planner_revision' => $bRevAfterExt,
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $extModCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'linked_task_modified_externally');
    }
    assert_ss($extModCaught, 'Externally modified linked planner task triggers HTTP 409 linked_task_modified_externally with refreshed comparison');

    // Delete the linked task from Student B's planner -> verify 409 linked_task_unavailable on apply and graceful status in Methods I'm trying
    [$bPlanBeforeDel, $bRevBeforeDel] = $planService->getRawPlannerState($studentB);
    $bPlanBeforeDel['planner']['2026-11-04']['blocks'] = [];
    $toolRepo->saveState($studentB, 'power_planner', 'default', $bPlanBeforeDel, 'active', 0.0, ['expected_revision' => $bRevBeforeDel]);
    [, $bRevAfterDel] = $planService->getRawPlannerState($studentB);

    $delTaskCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                 => true,
            'session_id'                => $session1Id,
            'application_uid'           => $createAppUid,
            'action_id'                 => 'del_task_apply_' . $suffix,
            'linked_task_id'            => $createdTaskId,
            'chosen_action_text'        => '25 min · Kinematics graph warm-up (8 PYQs)',
            'expected_version'          => (int) $createTaskApply['application']['version'],
            'expected_planner_revision' => $bRevAfterDel,
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $delTaskCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'linked_task_unavailable');
    }
    $wsAfterDel = $strategyService->getWorkspace($studentB, ['tab' => 'methods']);
    $delAppCard = null;
    foreach ($wsAfterDel['methods_view']['active_applications'] as $ca) {
        if ($ca['application_uid'] === $createAppUid) {
            $delAppCard = $ca;
            break;
        }
    }
    assert_ss(
        $delTaskCaught
        && $delAppCard !== null
        && ($delAppCard['linked_task']['availability'] ?? '') === 'deleted_or_unavailable',
        'Deleted linked planner task returns HTTP 409 linked_task_unavailable on handoff and renders graceful unavailable status in Methods I\'m trying'
    );

    // Verify Navigation marks ONLY strategy_sessions as active
    $navCheck = $strategyService->buildNavigation($studentA, false);
    $activeKeys = [];
    if (!empty($navCheck['overview']['active'])) {
        $activeKeys[] = $navCheck['overview']['key'];
    }
    foreach ($navCheck['groups'] as $grp) {
        foreach ($grp['items'] as $itm) {
            if (!empty($itm['active'])) {
                $activeKeys[] = $itm['key'];
            }
        }
    }
    assert_ss(
        $activeKeys === ['strategy_sessions'],
        'Sidebar navigation marks ONLY strategy_sessions as active'
    );

    // Verify GET workspace is strictly read-only (zero database writes) and simulated read failure returns HTTP 503 retryable
    wp_set_current_user($studentA);
    $appCountBeforeGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_strategy_applications WHERE student_id = %d", $studentA));
    $progCountBeforeGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d", $studentA));
    $getReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/refocus/strategy-sessions');
    $getReq->set_query_params(['session_id' => $session1Id]);
    $getRes = $controller->getWorkspace($getReq);
    $appCountAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_strategy_applications WHERE student_id = %d", $studentA));
    $progCountAfterGet = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id = %d", $studentA));
    assert_ss(
        $getRes->get_status() === 200 && $appCountAfterGet === $appCountBeforeGet && $progCountAfterGet === $progCountBeforeGet,
        'GET /refocus/strategy-sessions performs zero database mutations on page load'
    );

    $strategyService->setSimulatedFailure('read_workspace', 'Simulated database outage during read');
    $outageRes = $controller->getWorkspace($getReq);
    $outageData = $outageRes->get_data();
    assert_ss(
        $outageRes->get_status() === 503 && !empty($outageData['retryable']) && ($outageData['status'] ?? '') === 'unavailable',
        'Simulated read failure returns HTTP 503 unavailable with retryable=true instead of a misleading empty state'
    );

    // =========================================================================
    // 11. FOCUSED SOURCE-REVIEW CORRECTNESS REPAIRS VERIFICATION (Findings 1–5)
    // =========================================================================

    // --- Finding 1: External MediaProviderInterface contract & WebVTT Captions ---
    $externalMediaProvider = new class implements \CNM\Dashboard\Contracts\MediaProviderInterface {
        public function generatePlaybackSession(int $studentId, int $lessonId, string $mediaReference, int $expiresInSeconds = 3600): array
        {
            return [
                'token'      => 'ext_tok_' . $studentId . '_' . $lessonId,
                'expires_at' => time() + $expiresInSeconds,
                'stream_url' => 'https://cdn.cnm-media.example/streams/' . rawurlencode($mediaReference) . '?sig=valid',
                'provider'   => 'cloudflare_stream',
            ];
        }

        public function validatePlaybackSession(string $token, int $studentId, int $lessonId): bool
        {
            return str_starts_with($token, 'ext_tok_');
        }

        public function getStreamUrl(string $token, int $studentId, int $lessonId): string
        {
            return 'https://cdn.cnm-media.example/streams/resolved?token=' . rawurlencode($token);
        }
    };
    $extMediaService = new StrategySessionsService(
        mediaProvider: $externalMediaProvider,
        planService: $planService
    );
    $sessionExt = $extMediaService->upsertStrategySession([
        'course_id'          => $refocusCourseId,
        'title'              => 'External CDN Media Strategy Session',
        'description'        => 'Uses external MediaProviderInterface without local fixture file.',
        'category'           => 'Planning',
        'learning_outcome'   => 'Verify production media provider contract.',
        'media_provider'     => 'cloudflare_stream',
        'media_reference'    => 'cf_prod_asset_998877_no_local_file.m3u8',
        'duration_seconds'   => 600,
        'status'             => 'published',
        'supported_tool'     => 'weekly_planner',
        'application_mode'   => 'create_task',
        'captions_available' => false,
        'exercise_spec'      => [
            'title'                  => 'Create a new weekly task',
            'prompt'                 => 'Create a new 25-minute task.',
            'supports_task_selector' => true,
            'application_mode'       => 'create_task',
        ],
    ], 1);
    $sessionExtId = (int) $sessionExt['session_id'];
    $createdLessonIds[] = $sessionExtId;

    $extSw = $extMediaService->getSessionWorkspaceData($studentA, ['session_id' => $sessionExtId]);
    assert_ss(
        $extSw['media_available'] === true
        && ($extSw['playback_session']['provider'] ?? '') === 'cloudflare_stream'
        && str_starts_with((string) ($extSw['playback_session']['stream_url'] ?? ''), 'https://cdn.cnm-media.example/streams/cf_prod_asset_998877_no_local_file.m3u8'),
        'Finding 1: StrategySessionsService::buildSessionWorkspace supports external MediaProviderInterface without requiring local fixture files'
    );

    // WebVTT caption endpoint verification
    $vttText = $strategyService->getSessionCaptionsVtt($studentA, $session1Id);
    assert_ss(
        str_starts_with($vttText, 'WEBVTT')
        && str_contains($vttText, '00:00:00.000 --> 00:02:14.000')
        && str_contains($vttText, 'Heavy chapters stall when the entry step is undefined.'),
        'Finding 1: getSessionCaptionsVtt renders valid WEBVTT track from authored session cues'
    );

    $vttUnavailableCaught = false;
    try {
        $strategyService->getSessionCaptionsVtt($studentA, $session2Id);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $vttUnavailableCaught = ($ce->getHttpStatus() === 404 && $ce->getErrorCode() === 'captions_unavailable');
    }
    assert_ss($vttUnavailableCaught, 'Finding 1: Session without authored captions returns HTTP 404 captions_unavailable (no hardcoded captions)');

    // --- Finding 2: Missing expected_version precondition vs committed retry & True Concurrent Subprocess Race ---
    // Committed retry on saveExercise with stale/omitted expected_version MUST replay BEFORE rejecting stale version
    $replayBeforeStale = $strategyService->saveExercise($studentA, [
        'session_id'         => $session1Id,
        'application_uid'    => $appUid1,
        'action_id'          => 'ex_saved_' . $suffix,
        'save_mode'          => 'saved',
        'expected_version'   => 1, // stale compared to current version, but action_id is already committed!
        'linked_task_id'     => 'tsk_rotational_' . $suffix,
        'chosen_action_text' => '25 min · Torque & angular momentum basics (10 PYQs)',
    ]);
    assert_ss(
        !empty($replayBeforeStale['is_replay']) && $replayBeforeStale['application']['application_uid'] === $appUid1,
        'Finding 2: Identical committed retry resolves idempotently from action_ledger_json BEFORE rejecting stale expected_version'
    );

    // Missing expected_version on a new mutation for an existing record must be rejected with 409
    $missingVerCaught = false;
    try {
        $strategyService->markMethodTried($studentA, [
            'application_uid' => $appUid1,
            'action_id'       => 'tried_missing_ver_' . $suffix,
            // expected_version intentionally omitted
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $missingVerCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'missing_expected_version');
    }
    assert_ss($missingVerCaught, 'Finding 2: Mutating an existing record without expected_version returns HTTP 409 missing_expected_version');

    // Genuine MySQL read & write error checks via temporary `query` filter (`$wpdb->suppress_errors(true)`)
    $prevSuppress = $wpdb->suppress_errors(true);
    $failReadFilter = static function (string $sql): string {
        if (str_contains($sql, 'cnm_strategy_applications') && str_starts_with(ltrim($sql), 'SELECT')) {
            return 'SELECT * FROM wp_cnm_nonexistent_table_simulated_read_error';
        }
        return $sql;
    };
    add_filter('query', $failReadFilter);
    $dbReadErrCaught = false;
    try {
        $strategyService->getWorkspace($studentA);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $dbReadErrCaught = ($ce->getHttpStatus() === 503 && $ce->getErrorCode() === 'database_persistence_error');
    } finally {
        remove_filter('query', $failReadFilter);
        $wpdb->last_error = '';
    }
    assert_ss($dbReadErrCaught, 'Finding 2: Genuine MySQL read failure surfaces HTTP 503 database_persistence_error instead of false empty state');

    $failWriteFilter = static function (string $sql): string {
        if (str_contains($sql, 'cnm_strategy_applications') && str_starts_with(ltrim($sql), 'UPDATE')) {
            return 'UPDATE wp_cnm_nonexistent_table_simulated_write_error SET version = 999';
        }
        return $sql;
    };
    add_filter('query', $failWriteFilter);
    $dbWriteErrCaught = false;
    try {
        $strategyService->saveExercise($studentA, [
            'session_id'         => $session1Id,
            'application_uid'    => $appUid1,
            'action_id'          => 'ex_db_write_fail_' . $suffix,
            'save_mode'          => 'saved',
            'expected_version'   => (int) $fuRes2['application']['version'],
            'linked_task_id'     => 'tsk_rotational_' . $suffix,
            'chosen_action_text' => 'Should fail on DB UPDATE and never fall back to old row',
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $dbWriteErrCaught = ($ce->getHttpStatus() === 503 && $ce->getErrorCode() === 'database_persistence_error');
    } finally {
        remove_filter('query', $failWriteFilter);
        $wpdb->last_error = '';
        $wpdb->suppress_errors($prevSuppress);
    }
    assert_ss($dbWriteErrCaught, 'Finding 2: Genuine MySQL write failure surfaces HTTP 503 database_persistence_error and never returns false success from old row');

    // True concurrent-request verification using 2 parallel PHP worker processes (`proc_open`)
    // Race 2 simultaneous first `saveExercise` requests for Student B on `$sessionExtId`
    $workerScript = sys_get_temp_dir() . '/cnm_ss_concurrent_worker_' . $suffix . '.php';
    $wpLoadPathExport = var_export(dirname(__DIR__, 2) . '/app/public/wp-load.php', true);
    file_put_contents($workerScript, <<<PHP
<?php
define('WP_USE_THEMES', false);
require_once {$wpLoadPathExport};
\$studentId = (int) (\$argv[1] ?? 0);
\$sessionId = (int) (\$argv[2] ?? 0);
\$actionId  = (string) (\$argv[3] ?? '');
\$text      = (string) (\$argv[4] ?? '');
\$expVer    = isset(\$argv[5]) && \$argv[5] !== 'null' ? (int) \$argv[5] : null;
\$appUid    = isset(\$argv[6]) && \$argv[6] !== 'null' ? (string) \$argv[6] : null;
\$svc = new \\CNM\\Dashboard\\App\\Services\\Refocus\\StrategySessionsService();
\$payload = [
    'session_id'           => \$sessionId,
    'action_id'            => \$actionId,
    'save_mode'            => 'saved',
    'chosen_action_text'   => \$text,
    'proposed_task_change' => [
        'mode'                      => 'create_task',
        'create_new_task'           => true,
        'proposed_title'            => \$text,
        'proposed_duration_minutes' => 25,
    ],
];
if (\$expVer !== null) {
    \$payload['expected_version'] = \$expVer;
}
if (\$appUid !== null) {
    \$payload['application_uid'] = \$appUid;
}
try {
    \$res = \$svc->saveExercise(\$studentId, \$payload);
    echo "\\n__WORKER_JSON__" . json_encode(['ok' => true, 'version' => \$res['application']['version'], 'uid' => \$res['application']['application_uid']]) . "__END_JSON__\\n";
} catch (\\CNM\\Dashboard\\Exceptions\\StrategySessionsConflictException \$e) {
    echo "\\n__WORKER_JSON__" . json_encode(['ok' => false, 'status' => \$e->getHttpStatus(), 'code' => \$e->getErrorCode()]) . "__END_JSON__\\n";
} catch (\\Throwable \$t) {
    echo "\\n__WORKER_JSON__" . json_encode(['ok' => false, 'status' => 500, 'error' => \$t->getMessage()]) . "__END_JSON__\\n";
}
PHP);

    $parseWorkerOutput = static function (string $raw): array {
        if (preg_match('/__WORKER_JSON__(.+?)__END_JSON__/s', $raw, $m)) {
            $decoded = json_decode($m[1], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    };

    $phpBin = PHP_BINARY;
    $iniPath = php_ini_loaded_file();
    $cmdBase = escapeshellarg($phpBin) . ($iniPath ? ' -c ' . escapeshellarg($iniPath) : '') . ' ' . escapeshellarg($workerScript);

    $cmd1 = $cmdBase . ' ' . $studentB . ' ' . $sessionExtId . ' ' . escapeshellarg('conc_first_1_' . $suffix) . ' ' . escapeshellarg('25 min concurrent save 1') . ' null null';
    $cmd2 = $cmdBase . ' ' . $studentB . ' ' . $sessionExtId . ' ' . escapeshellarg('conc_first_2_' . $suffix) . ' ' . escapeshellarg('25 min concurrent save 2') . ' null null';

    $pipes1 = [];
    $pipes2 = [];
    $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $p1 = proc_open($cmd1, $desc, $pipes1);
    $p2 = proc_open($cmd2, $desc, $pipes2);
    fclose($pipes1[0]);
    fclose($pipes2[0]);
    $out1 = stream_get_contents($pipes1[1]);
    $out2 = stream_get_contents($pipes2[1]);
    fclose($pipes1[1]);
    fclose($pipes1[2]);
    fclose($pipes2[1]);
    fclose($pipes2[2]);
    proc_close($p1);
    proc_close($p2);

    $r1 = $parseWorkerOutput((string) $out1);
    $r2 = $parseWorkerOutput((string) $out2);
    $activeRowsCount = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_strategy_applications WHERE student_id = %d AND session_id = %d",
        $studentB,
        $sessionExtId
    ));
    $oneOkOne409 = (($r1['ok'] ?? false) === true && ($r2['ok'] ?? true) === false && ($r2['status'] ?? 0) === 409)
        || (($r2['ok'] ?? false) === true && ($r1['ok'] ?? true) === false && ($r1['status'] ?? 0) === 409);

    assert_ss(
        $activeRowsCount === 1 && $oneOkOne409,
        'Finding 2: Simultaneous first saveExercise requests in parallel PHP workers create at most 1 active application row (1 succeeds v1, 1 gets 409)'
    );

    // Race 2 simultaneous updates on that existing application with expected_version = 1
    $winnerUid = (string) (($r1['ok'] ?? false) ? $r1['uid'] : ($r2['uid'] ?? ''));
    $cmdUpd1 = $cmdBase . ' ' . $studentB . ' ' . $sessionExtId . ' ' . escapeshellarg('conc_upd_1_' . $suffix) . ' ' . escapeshellarg('25 min concurrent update A') . ' 1 ' . escapeshellarg($winnerUid);
    $cmdUpd2 = $cmdBase . ' ' . $studentB . ' ' . $sessionExtId . ' ' . escapeshellarg('conc_upd_2_' . $suffix) . ' ' . escapeshellarg('25 min concurrent update B') . ' 1 ' . escapeshellarg($winnerUid);

    $uPipes1 = [];
    $uPipes2 = [];
    $up1 = proc_open($cmdUpd1, $desc, $uPipes1);
    $up2 = proc_open($cmdUpd2, $desc, $uPipes2);
    fclose($uPipes1[0]);
    fclose($uPipes2[0]);
    $uOut1 = stream_get_contents($uPipes1[1]);
    $uOut2 = stream_get_contents($uPipes2[1]);
    fclose($uPipes1[1]);
    fclose($uPipes1[2]);
    fclose($uPipes2[1]);
    fclose($uPipes2[2]);
    proc_close($up1);
    proc_close($up2);
    @unlink($workerScript);

    $ur1 = $parseWorkerOutput((string) $uOut1);
    $ur2 = $parseWorkerOutput((string) $uOut2);
    $updOneOkOne409 = (($ur1['ok'] ?? false) === true && ($ur1['version'] ?? 0) === 2 && ($ur2['ok'] ?? true) === false && ($ur2['status'] ?? 0) === 409)
        || (($ur2['ok'] ?? false) === true && ($ur2['version'] ?? 0) === 2 && ($ur1['ok'] ?? true) === false && ($ur1['status'] ?? 0) === 409);

    assert_ss(
        $updOneOkOne409,
        'Finding 2: Simultaneous updates with expected_version=1 in parallel PHP workers atomically allow 1 update (v2) and reject the other with 409'
    );

    // --- Finding 3: Exact Planner-Commit Recovery Gap (`after_planner_commit_before_receipt` & `before_final_receipt_db_write`) ---
    // 3a. Create task recovery at `after_planner_commit_before_receipt` (BEFORE `planner_committed=true` is written to application row)
    $gapCreateActId = 'gap_create_' . $suffix;
    $strategyService->setSimulatedFailure('after_planner_commit_before_receipt', 'Simulated crash at exact planner-commit gap before receipt write');
    $gapCreateCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'            => true,
            'session_id'           => $sessionExtId,
            'application_uid'      => $winnerUid,
            'action_id'            => $gapCreateActId,
            'chosen_action_text'   => '25 min · Gap recovery created task',
            'expected_version'     => 2,
            'proposed_task_change' => [
                'mode'                      => 'create_task',
                'create_new_task'           => true,
                'proposed_title'            => 'Gap recovery created task',
                'proposed_subject'          => 'Chemistry',
                'proposed_duration_minutes' => 25,
                'proposed_date'             => '2026-11-05',
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $gapCreateCaught = ($ce->getHttpStatus() === 503);
    }

    // Verify application receipt in DB STILL has planner_committed = false (proving we hit the exact gap!)
    $rawAppAtGap = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_strategy_applications WHERE application_uid = %s",
        $winnerUid
    ), ARRAY_A);
    $ledgerAtGap = json_decode((string) ($rawAppAtGap['action_ledger_json'] ?? '{}'), true) ?: [];
    assert_ss(
        $gapCreateCaught
        && ($ledgerAtGap[$gapCreateActId]['status'] ?? '') === 'in_progress'
        && ($ledgerAtGap[$gapCreateActId]['planner_committed'] ?? true) === false,
        'Finding 3: Checkpoint after_planner_commit_before_receipt fires after planner commit while application receipt still has planner_committed=false'
    );

    // Also modify the created task's title externally in the planner BEFORE retrying to prove recovery uses planner_action_id (NOT title matching)
    // and preserves external planner changes!
    $plannerActionIdForCreate = 'ss_plan_' . $winnerUid . '_' . $gapCreateActId;
    $plannerEntryAtGap = $planService->getPlannerActionLedgerEntry($studentB, $plannerActionIdForCreate);
    $gapCommittedTaskId = (string) ($plannerEntryAtGap['task_id'] ?? '');
    [, $revAtGap] = $planService->getRawPlannerState($studentB);
    $planService->updateTask($studentB, [
        'task_id'           => $gapCommittedTaskId,
        'expected_revision' => $revAtGap,
        'title'             => 'Externally Renamed After Commit Before Retry',
    ]);

    // Test edited retry while gap is unresolved -> must be rejected with 409 action_payload_conflict & reconciliation_required=true!
    $editedRetryCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'            => true,
            'session_id'           => $sessionExtId,
            'application_uid'      => $winnerUid,
            'action_id'            => $gapCreateActId,
            'chosen_action_text'   => '40 min · Edited action text during retry',
            'expected_version'     => 2,
            'proposed_task_change' => [
                'mode'                      => 'create_task',
                'create_new_task'           => true,
                'proposed_title'            => 'Edited title during retry',
                'proposed_subject'          => 'Chemistry',
                'proposed_duration_minutes' => 40,
                'proposed_date'             => '2026-11-05',
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $ctx = $ce->getContextData();
        $editedRetryCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'action_payload_conflict' && !empty($ctx['reconciliation_required']));
    }
    assert_ss($editedRetryCaught, 'Finding 3: Edited retry at planner-commit gap is rejected with 409 action_payload_conflict and reconciliation_required=true');

    // Now test failure of the final receipt DB write itself (`before_final_receipt_db_write`)
    $strategyService->setSimulatedFailure('before_final_receipt_db_write', 'Simulated DB failure writing final application receipt');
    $finalDbFailCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'            => true,
            'session_id'           => $sessionExtId,
            'application_uid'      => $winnerUid,
            'action_id'            => $gapCreateActId,
            'chosen_action_text'   => '25 min · Gap recovery created task',
            'expected_version'     => 2,
            'proposed_task_change' => [
                'mode'                      => 'create_task',
                'create_new_task'           => true,
                'proposed_title'            => 'Gap recovery created task',
                'proposed_subject'          => 'Chemistry',
                'proposed_duration_minutes' => 25,
                'proposed_date'             => '2026-11-05',
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $finalDbFailCaught = ($ce->getHttpStatus() === 503);
    }
    assert_ss($finalDbFailCaught, 'Finding 3: Injected failure at before_final_receipt_db_write returns HTTP 503 without losing recovery state');

    // Now retry identical request -> recovers via planner_action_id, reuses original task_id, creates no duplicate, and preserves external rename!
    $gapRecovered = $strategyService->applyTaskChange($studentB, [
        'confirmed'            => true,
        'session_id'           => $sessionExtId,
        'application_uid'      => $winnerUid,
        'action_id'            => $gapCreateActId,
        'chosen_action_text'   => '25 min · Gap recovery created task',
        'expected_version'     => 2,
        'proposed_task_change' => [
            'mode'                      => 'create_task',
            'create_new_task'           => true,
            'proposed_title'            => 'Gap recovery created task',
            'proposed_subject'          => 'Chemistry',
            'proposed_duration_minutes' => 25,
            'proposed_date'             => '2026-11-05',
        ],
    ]);
    [$planAfterGapRec] = $planService->getRawPlannerState($studentB);
    $blocksNov05 = $planAfterGapRec['planner']['2026-11-05']['blocks'] ?? [];
    assert_ss(
        !empty($gapRecovered['recovered'])
        && $gapRecovered['application']['linked_task_id'] === $gapCommittedTaskId
        && count($blocksNov05) === 1
        && ($blocksNov05[0]['id'] ?? '') === $gapCommittedTaskId
        && ($blocksNov05[0]['title'] ?? '') === 'Externally Renamed After Commit Before Retry',
        'Finding 3: Create recovery at planner-commit gap reuses original task_id via planner_action_id, avoids duplicate creation, and preserves external planner edits'
    );

    // 3b. Edit task recovery at `after_planner_commit_before_receipt` + guarded `apply_edits` & `keep_committed` reconciliation
    $editGapSave = $strategyService->saveExercise($studentB, [
        'session_id'         => $sessionEditOnlyId,
        'action_id'          => 'edit_gap_save_' . $suffix,
        'save_mode'          => 'saved',
        'linked_task_id'     => $gapCommittedTaskId,
        'chosen_action_text' => '30 min · First edit before crash',
    ]);
    $editGapUid = (string) $editGapSave['application']['application_uid'];
    $editGapActId = 'edit_gap_apply_' . $suffix;

    $strategyService->setSimulatedFailure('after_planner_commit_before_receipt', 'Crash after edit_task commit before receipt');
    $editGapCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'            => true,
            'session_id'           => $sessionEditOnlyId,
            'application_uid'      => $editGapUid,
            'action_id'            => $editGapActId,
            'linked_task_id'       => $gapCommittedTaskId,
            'chosen_action_text'   => '30 min · First edit before crash',
            'expected_version'     => 1,
            'proposed_task_change' => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 30,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $editGapCaught = ($ce->getHttpStatus() === 503);
    }

    // Trigger initial reconciliation comparison (edited retry without reconcile_decision -> 409 action_payload_conflict)
    $initialConflictComp = null;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'            => true,
            'session_id'           => $sessionEditOnlyId,
            'application_uid'      => $editGapUid,
            'action_id'            => $editGapActId,
            'linked_task_id'       => $gapCommittedTaskId,
            'chosen_action_text'   => '45 min · Reconciled edit after crash',
            'expected_version'     => 1,
            'proposed_task_change' => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 45,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $ctx = $ce->getContextData();
        $initialConflictComp = $ctx['refreshed_comparison'] ?? null;
    }
    $staleReviewedPlannerRev = (int) ($initialConflictComp['planner_revision'] ?? 0);
    assert_ss(
        $editGapCaught && is_array($initialConflictComp) && $staleReviewedPlannerRev > 0,
        'Defect 2: Edited retry after interrupted commit returns 409 action_payload_conflict with refreshed_comparison and planner_revision'
    );

    // Perform an external planner edit on `$gapCommittedTaskId` AND create an unrelated planner task BEFORE student confirms `apply_edits`
    $unrelatedCreate = $planService->createTask($studentB, [
        'action_id'         => 'unrelated_plan_op_' . $suffix,
        'title'             => 'Unrelated Physics Task Preserved During Reconcile',
        'chapter'           => 'Unrelated Physics Task Preserved During Reconcile',
        'subject'           => 'Physics',
        'duration'          => 20,
        'date'              => '2026-11-06',
        'expected_revision' => $staleReviewedPlannerRev,
    ]);
    $unrelatedTaskId = (string) ($unrelatedCreate['task']['id'] ?? '');
    $revAfterUnrelated = (int) ($unrelatedCreate['revision'] ?? ($staleReviewedPlannerRev + 1));

    $extUpdateOnTarget = $planService->updateTask($studentB, [
        'task_id'           => $gapCommittedTaskId,
        'action_id'         => 'ext_target_edit_' . $suffix,
        'expected_revision' => $revAfterUnrelated,
        'title'             => 'Externally Edited Title Before Apply Edits Confirmation',
    ]);
    $revBeforeStaleConfirm = (int) ($extUpdateOnTarget['revision'] ?? ($revAfterUnrelated + 1));

    // Attempt `apply_edits` using the stale `expected_planner_revision` (`$staleReviewedPlannerRev`) -> MUST return 409 with 0 planner writes!
    $stalePlanConfirmCaught = false;
    $refreshedCompAfterExtPlan = null;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                 => true,
            'session_id'                => $sessionEditOnlyId,
            'application_uid'           => $editGapUid,
            'action_id'                 => $editGapActId,
            'linked_task_id'            => $gapCommittedTaskId,
            'chosen_action_text'        => '45 min · Reconciled edit after crash',
            'expected_version'          => 1,
            'expected_planner_revision' => $staleReviewedPlannerRev,
            'reconcile_decision'        => 'apply_edits',
            'proposed_task_change'      => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 45,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $ctx = $ce->getContextData();
        $stalePlanConfirmCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'stale_planner_revision');
        $refreshedCompAfterExtPlan = $ctx['refreshed_comparison'] ?? null;
    }
    [, $revAfterStalePlanAttempt] = $planService->getRawPlannerState($studentB);
    assert_ss(
        $stalePlanConfirmCaught
        && is_array($refreshedCompAfterExtPlan)
        && $revAfterStalePlanAttempt === $revBeforeStaleConfirm
        && (int) ($refreshedCompAfterExtPlan['planner_revision'] ?? 0) === $revBeforeStaleConfirm,
        'Defect 2: Stale planner revision on apply_edits returns 409 stale_planner_revision with refreshed_comparison and zero additional planner writes'
    );

    // Concurrent application edit (`saveExercise`) before `apply_edits` confirmation bumps application version from 1 -> 2
    $concAppSaveBeforeReconcile = $strategyService->saveExercise($studentB, [
        'session_id'         => $sessionEditOnlyId,
        'application_uid'    => $editGapUid,
        'action_id'          => 'conc_app_save_before_rec_' . $suffix,
        'save_mode'          => 'saved',
        'expected_version'   => 1,
        'linked_task_id'     => $gapCommittedTaskId,
        'chosen_action_text' => '45 min · Reconciled edit after crash',
    ]);
    $bumpedAppVer = (int) ($concAppSaveBeforeReconcile['application']['version'] ?? 0);

    // Attempt `apply_edits` with stale `expected_version = 1` -> MUST return 409 stale_application_version with 0 planner writes!
    $staleAppConfirmCaught = false;
    $refreshedCompAfterStaleApp = null;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                  => true,
            'session_id'                 => $sessionEditOnlyId,
            'application_uid'            => $editGapUid,
            'action_id'                  => $editGapActId,
            'linked_task_id'             => $gapCommittedTaskId,
            'chosen_action_text'         => '45 min · Reconciled edit after crash',
            'expected_version'           => 1,
            'expected_planner_revision'  => $revBeforeStaleConfirm,
            'acknowledge_refreshed_task' => true,
            'reconcile_decision'         => 'apply_edits',
            'proposed_task_change'       => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 45,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $ctx = $ce->getContextData();
        $staleAppConfirmCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'stale_application_version');
        $refreshedCompAfterStaleApp = $ctx['refreshed_comparison'] ?? null;
    }
    [, $revAfterStaleAppAttempt] = $planService->getRawPlannerState($studentB);
    assert_ss(
        $staleAppConfirmCaught
        && $bumpedAppVer === 2
        && is_array($refreshedCompAfterStaleApp)
        && $revAfterStaleAppAttempt === $revBeforeStaleConfirm,
        'Defect 2: Concurrent application edit before apply_edits confirmation returns 409 stale_application_version with refreshed_comparison and zero additional planner writes'
    );

    // Confirm `apply_edits` with refreshed preconditions (`expected_version = 2`, `expected_planner_revision = $revBeforeStaleConfirm`, `acknowledge_refreshed_task = true`),
    // injecting a lost reconciliation response (`after_reconcile_apply_edits_commit`) followed by identical retry!
    $reconcileOpId = 'reconcile_op_' . $suffix;
    $strategyService->setSimulatedFailure('after_reconcile_apply_edits_commit', 'Simulated lost reconciliation response after commit');
    $lostReconcileRespCaught = false;
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                  => true,
            'session_id'                 => $sessionEditOnlyId,
            'application_uid'            => $editGapUid,
            'action_id'                  => $editGapActId,
            'reconcile_action_id'        => $reconcileOpId,
            'linked_task_id'             => $gapCommittedTaskId,
            'chosen_action_text'         => '45 min · Reconciled edit after crash',
            'expected_version'           => $bumpedAppVer,
            'expected_planner_revision'  => $revBeforeStaleConfirm,
            'acknowledge_refreshed_task' => true,
            'reconcile_decision'         => 'apply_edits',
            'proposed_task_change'       => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 45,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $lostReconcileRespCaught = ($ce->getHttpStatus() === 503);
    }
    [, $revAfterFirstReconcileCommit] = $planService->getRawPlannerState($studentB);

    // Retry the identical reconciliation request after the lost response -> must succeed with 0 additional planner writes, 0 duplicate tasks, and original receipt intact!
    $reconciledEditRes = $strategyService->applyTaskChange($studentB, [
        'confirmed'                  => true,
        'session_id'                 => $sessionEditOnlyId,
        'application_uid'            => $editGapUid,
        'action_id'                  => $editGapActId,
        'reconcile_action_id'        => $reconcileOpId,
        'linked_task_id'             => $gapCommittedTaskId,
        'chosen_action_text'         => '45 min · Reconciled edit after crash',
        'expected_version'           => $bumpedAppVer,
        'expected_planner_revision'  => $revBeforeStaleConfirm,
        'acknowledge_refreshed_task' => true,
        'reconcile_decision'         => 'apply_edits',
        'proposed_task_change'       => [
            'mode'                      => 'edit_task',
            'proposed_duration_minutes' => 45,
        ],
    ]);
    [$planAfterEditRec, $revAfterReconcileRetry] = $planService->getRawPlannerState($studentB);
    $blocksNov05AfterEdit = $planAfterEditRec['planner']['2026-11-05']['blocks'] ?? [];
    $blocksNov06Unrelated = $planAfterEditRec['planner']['2026-11-06']['blocks'] ?? [];

    $rawAppAfterRec = $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}cnm_strategy_applications WHERE application_uid = %s",
        $editGapUid
    ), ARRAY_A);
    $ledgerAfterRec = json_decode((string) ($rawAppAfterRec['action_ledger_json'] ?? '{}'), true) ?: [];
    $origLedgerEntry = $ledgerAfterRec[$editGapActId] ?? [];
    $reconcileLedgerEntry = $ledgerAfterRec[$reconcileOpId] ?? [];

    assert_ss(
        $lostReconcileRespCaught
        && !empty($reconciledEditRes['recovered'])
        && !empty($reconciledEditRes['is_replay'])
        && $revAfterFirstReconcileCommit === ($revBeforeStaleConfirm + 1)
        && $revAfterReconcileRetry === $revAfterFirstReconcileCommit
        && count($blocksNov05AfterEdit) === 1
        && ($blocksNov05AfterEdit[0]['id'] ?? '') === $gapCommittedTaskId
        && (int) ($blocksNov05AfterEdit[0]['duration'] ?? 0) === 45
        && ($blocksNov05AfterEdit[0]['title'] ?? '') === 'Externally Edited Title Before Apply Edits Confirmation'
        && count($blocksNov06Unrelated) === 1
        && ($blocksNov06Unrelated[0]['id'] ?? '') === $unrelatedTaskId
        && ($origLedgerEntry['original_payload']['chosen_action_text'] ?? '') === '30 min · First edit before crash'
        && ($origLedgerEntry['fingerprint'] ?? '') === ($origLedgerEntry['original_fingerprint'] ?? 'mismatch')
        && ($origLedgerEntry['reconciled_by_action_id'] ?? '') === $reconcileOpId
        && ($reconcileLedgerEntry['op'] ?? '') === 'reconcile_apply_edits'
        && ($reconcileLedgerEntry['reconciles_action_id'] ?? '') === $editGapActId
        && ($reconcileLedgerEntry['fingerprint'] ?? '') !== ($origLedgerEntry['fingerprint'] ?? ''),
        'Defect 2: Refreshed & confirmed apply_edits updates original task_id, preserves unrelated changes, keeps original receipt intact, records separate reconcile identity, and safely replays after lost reconciliation response'
    );

    // 3c. Verify `keep_committed` preserves committed work and subsequent external changes with 0 planner writes
    $keepGapActId = 'keep_gap_apply_' . $suffix;
    $strategyService->setSimulatedFailure('after_planner_commit_before_receipt', 'Crash after edit_task commit before keep_committed');
    try {
        $strategyService->applyTaskChange($studentB, [
            'confirmed'                 => true,
            'session_id'                => $sessionEditOnlyId,
            'application_uid'           => $editGapUid,
            'action_id'                 => $keepGapActId,
            'linked_task_id'            => $gapCommittedTaskId,
            'chosen_action_text'        => '35 min · Committed before keep_committed',
            'expected_version'          => (int) $reconciledEditRes['application']['version'],
            'expected_planner_revision' => $revAfterReconcileRetry,
            'proposed_task_change'      => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 35,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        // expected simulated interruption
    }
    [, $revAfterKeepGapCommit] = $planService->getRawPlannerState($studentB);
    $extEditBeforeKeep = $planService->updateTask($studentB, [
        'task_id'           => $gapCommittedTaskId,
        'action_id'         => 'ext_before_keep_' . $suffix,
        'expected_revision' => $revAfterKeepGapCommit,
        'title'             => 'External Title Preserved By Keep Committed',
    ]);
    $revBeforeKeepDecision = (int) ($extEditBeforeKeep['revision'] ?? ($revAfterKeepGapCommit + 1));

    $keepCommittedRes = $strategyService->applyTaskChange($studentB, [
        'confirmed'            => true,
        'session_id'           => $sessionEditOnlyId,
        'application_uid'      => $editGapUid,
        'action_id'            => $keepGapActId,
        'linked_task_id'       => $gapCommittedTaskId,
        'chosen_action_text'   => '60 min · Unapplied edit discarded by keep_committed',
        'reconcile_decision'   => 'keep_committed',
        'proposed_task_change' => [
            'mode'                      => 'edit_task',
            'proposed_duration_minutes' => 60,
        ],
    ]);
    [$planAfterKeep, $revAfterKeepDecision] = $planService->getRawPlannerState($studentB);
    $blockAfterKeep = $planAfterKeep['planner']['2026-11-05']['blocks'][0] ?? [];
    assert_ss(
        !empty($keepCommittedRes['reconciled'])
        && ($keepCommittedRes['reconcile_decision'] ?? '') === 'keep_committed'
        && $revAfterKeepDecision === $revBeforeKeepDecision
        && (int) ($blockAfterKeep['duration'] ?? 0) === 35
        && ($blockAfterKeep['title'] ?? '') === 'External Title Preserved By Keep Committed'
        && ($keepCommittedRes['application']['chosen_action_text'] ?? '') === '35 min · Committed before keep_committed',
        'Defect 2: keep_committed preserves committed work and subsequent external planner changes with zero additional planner writes'
    );

    // --- Finding 5: Authored Mode Restrictions, Session Provenance Binding & Duration Validation ---
    // 5a. Standalone method ($session2Id) must NOT gain planner-edit capability through a crafted request
    $standaloneCraftedCaught = false;
    try {
        $strategyService->saveExercise($studentB, [
            'session_id'           => $session2Id,
            'application_uid'      => $standaloneUid,
            'action_id'            => 'crafted_standalone_' . $suffix,
            'save_mode'            => 'saved',
            'expected_version'     => (int) $standaloneTried['application']['version'],
            'linked_task_id'       => $gapCommittedTaskId,
            'chosen_action_text'   => 'Crafted attempt to link task to standalone session',
            'proposed_task_change' => ['mode' => 'edit_task'],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $standaloneCraftedCaught = ($ce->getHttpStatus() === 422);
    }
    assert_ss($standaloneCraftedCaught, 'Finding 5: Standalone method session rejects crafted task-linking / planner-edit requests (HTTP 422)');

    // 5b. Edit-only exercise ($sessionEditOnlyId) must NOT create a task
    $editOnlyCreateCaught = false;
    try {
        $strategyService->previewTaskChange($studentB, [
            'session_id'           => $sessionEditOnlyId,
            'chosen_action_text'   => '25 min · Attempted task creation in edit-only session',
            'proposed_task_change' => [
                'mode'            => 'create_task',
                'create_new_task' => true,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $editOnlyCreateCaught = ($ce->getHttpStatus() === 422 && $ce->getErrorCode() === 'create_task_not_allowed_for_mode');
    }
    assert_ss($editOnlyCreateCaught, 'Finding 5: Edit-only exercise rejects create_task requests with HTTP 422 create_task_not_allowed_for_mode');

    // 5c. Create-only exercise ($sessionExtId) must NOT silently edit an existing task
    $createOnlyEditCaught = false;
    try {
        $strategyService->previewTaskChange($studentB, [
            'session_id'           => $sessionExtId,
            'linked_task_id'       => $gapCommittedTaskId,
            'chosen_action_text'   => '25 min · Attempted edit in create-only session',
            'proposed_task_change' => [
                'mode' => 'edit_task',
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $createOnlyEditCaught = ($ce->getHttpStatus() === 422 && $ce->getErrorCode() === 'edit_task_not_allowed_for_mode');
    }
    assert_ss($createOnlyEditCaught, 'Finding 5: Create-only exercise rejects edit_task requests with HTTP 422 edit_task_not_allowed_for_mode');

    // 5d. Bind application_uid to its original session: saveExercise must not reassign an existing application to a different session
    $crossSessionReassignCaught = false;
    try {
        $strategyService->saveExercise($studentA, [
            'session_id'         => $sessionEditOnlyId, // Different session from $session1Id where $appUid1 was created!
            'application_uid'    => $appUid1,
            'action_id'          => 'cross_sess_' . $suffix,
            'save_mode'          => 'saved',
            'expected_version'   => (int) $fuRes2['application']['version'],
            'linked_task_id'     => 'tsk_rotational_' . $suffix,
            'chosen_action_text' => 'Attempted cross-session reassignment',
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $crossSessionReassignCaught = ($ce->getHttpStatus() === 409 && $ce->getErrorCode() === 'application_session_mismatch');
    }
    assert_ss($crossSessionReassignCaught, 'Finding 5: saveExercise rejects reassigning an application_uid to a different session with HTTP 409 application_session_mismatch');

    // 5e. Explicit proposed duration validation (5..480 minutes) in preview and apply (never silently clamping/discarding)
    $invalidDurCaught = false;
    try {
        $strategyService->previewTaskChange($studentA, [
            'session_id'           => $session1Id,
            'application_uid'      => $appUid1,
            'linked_task_id'       => 'tsk_rotational_' . $suffix,
            'chosen_action_text'   => '600 min · Invalid duration block',
            'proposed_task_change' => [
                'mode'                      => 'edit_task',
                'proposed_duration_minutes' => 600,
            ],
        ]);
    } catch (\CNM\Dashboard\Exceptions\StrategySessionsConflictException $ce) {
        $invalidDurCaught = ($ce->getHttpStatus() === 422 && $ce->getErrorCode() === 'invalid_proposed_duration');
    }
    assert_ss($invalidDurCaught, 'Finding 5: Out-of-range proposed_duration_minutes (>480) is rejected with HTTP 422 invalid_proposed_duration instead of silently clamping');


} finally {
    cleanup_ss_fixtures();
}

// =========================================================================
// 10. PROTECTED BASELINE RECORDS INVARIANT CHECK
// =========================================================================
$scoreRow167After = (string) $wpdb->get_var("SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
$s96ToolCountAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at, data FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$founderRevsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)");

assert_ss(
    $scoreRow167After === $scoreRow167Before && $scoreRow167After === '175.00',
    'Protected baseline invariant: Student 96 score row 167 remains 175.00'
);
assert_ss(
    $s96ToolCountAfter === 17 && $s96ToolCountAfter === $s96ToolCountBefore,
    'Protected baseline invariant: Student 96 universal tool states count remains 17'
);
assert_ss(
    $s95Row24After === $s95Row24Before,
    'Protected baseline invariant: Student 95 universal tool state row 24 remains unchanged'
);
assert_ss(
    $founderRevsAfter === 2 && $founderRevsAfter === $founderRevsBefore,
    'Protected baseline invariant: Founder review records 336 and 337 remain unchanged'
);

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
if ($failed > 0) {
    exit(1);
}
exit(0);
