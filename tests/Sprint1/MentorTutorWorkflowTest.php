<?php
declare(strict_types=1);

/**
 * Connected Mentor / Tutor Workflows — Backend Integration & Privacy Acceptance Test
 *
 * Verifies against the active Local WordPress database with disposable fixtures:
 *  1. Missing mentor assignment handling (honest 409 no_mentor_assigned; draft remains private).
 *  2. Private draft isolation (Save Review Draft never exposes unshared reflections to assigned mentor).
 *  3. Deliberate review sharing with post-commit mentor retrievability check + action_id retry/conflict safety.
 *  4. Immutability of shared snapshot across later private draft edits, plus deliberate v2 re-share.
 *  5. Clearly separated learning evidence (independent practice vs assisted/solution-viewed vs self-reported planner tasks)
 *     and connected contextual lesson doubts (/admin/doubts deep-link, no duplicate doubt inbox).
 *  6. Strict server-side assignment & privacy enforcement (anonymous 401, unassigned mentor 403, other student 403,
 *     linked parent 403 on mentoring endpoints + zero leakage on /plan/full, /tools/state, /tools/history).
 *  7. Mentor feedback + concrete suggested next action + student deliberate scheduling into canonical power_planner
 *     without duplicate tasks across retries, conflicts, reloads, or new action IDs.
 *  8. Reassignment immediately revokes prior mentor access and grants assigned tutor (cnm_tutor) access.
 *  9. Protected database invariants preserved before and after cleanup.
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\PracticeLoopController;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\DoubtRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function mtwOk(bool $cond, string $label): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

/**
 * Dispatch through the live WordPress REST server (routes/web.php + Router::checkPermissions + Controller).
 *
 * @return array{status:int,data:mixed}
 */
function mtwRest(string $method, string $route, array $params = []): array {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    if ($method === 'GET') {
        $req->set_query_params($params);
    } else {
        $req->set_header('Content-Type', 'application/json');
        $req->set_body(wp_json_encode($params));
        foreach ($params as $k => $v) {
            $req->set_param($k, $v);
        }
    }
    $res = rest_do_request($req);
    return [
        'status' => $res->get_status(),
        'data'   => $res->get_data(),
    ];
}

echo "\n====================================================================\n";
echo "  CONNECTED MENTOR / TUTOR WORKFLOWS BACKEND ACCEPTANCE TEST\n";
echo "====================================================================\n";

// Ensure REST routes are initialized
rest_get_server();

// ----------------------------------------------------------------------
// Section 1: Protected Invariants (Before)
// ----------------------------------------------------------------------
echo "\n--- Section 1: Pre-Test Protected Academic Invariants ---\n";
$s96Before = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

mtwOk($s96Before && (float) $s96Before['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 before test');
mtwOk($s96ToolsBefore === 17, 'Student 96 has 17 universal tool states before test');
mtwOk(!empty($s95Row24Before['updated_at']), 'Student 95 row 24 exists before test');
mtwOk($rev336Before === 2, 'Founder review history rows 336 & 337 exist before test');

// ----------------------------------------------------------------------
// Section 2: Schema (8.19.0) & Disposable Fixtures
// ----------------------------------------------------------------------
echo "\n--- Section 2: Schema 8.19.0 & Disposable Fixture Setup ---\n";
TableInstaller::install();
mtwOk(version_compare((string) get_option('_cnm_db_version'), '8.19.0', '>='), 'Schema version >= 8.19.0 via TableInstaller');
mtwOk($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_mentor_shared_reviews'") === "{$p}cnm_mentor_shared_reviews", 'Table wp_cnm_mentor_shared_reviews exists');
mtwOk($wpdb->get_var("SHOW TABLES LIKE '{$p}cnm_mentor_review_feedback'") === "{$p}cnm_mentor_review_feedback", 'Table wp_cnm_mentor_review_feedback exists');

$container   = Container::getInstance();
$courseRepo  = $container->make(CourseRepository::class);
$entRepo     = $container->make(EntitlementRepository::class);
$chkRepo     = $container->make(CheckpointRepository::class);
$doubtRepo   = $container->make(DoubtRepository::class);
$onbService  = $container->make(OnboardingJourneyService::class);
$practiceCtl = cnm_app(PracticeLoopController::class);

$suffix = substr(md5(uniqid('mtw_', true)), 0, 8);
$createdUsers = [];
$createdCourses = [];
$createdCheckpoints = [];
$createdDoubtIds = [];
$parentMappingId = 0;

function mtwCreateFixtureUser(string $prefix, string $role, string $suffix, array &$registry): int {
    if (!get_role($role)) {
        add_role($role, ucfirst(str_replace('_', ' ', $role)), ['read' => true]);
    }
    $uid = wp_create_user("{$prefix}_{$suffix}", 'TestPass123!', "{$prefix}_{$suffix}@test.local");
    $u = new WP_User($uid);
    $u->set_role($role);
    update_user_meta($uid, 'cnm_onboarding_completed', 1);
    update_user_meta($uid, 'cnm_is_test_fixture', 1);
    $registry[] = (int) $uid;
    return (int) $uid;
}

try {
    $adminId          = mtwCreateFixtureUser('mtw_adm', 'administrator', $suffix, $createdUsers);
    $studentA         = mtwCreateFixtureUser('mtw_stua', 'student', $suffix, $createdUsers);
    $studentB         = mtwCreateFixtureUser('mtw_stub', 'student', $suffix, $createdUsers);
    $mentorA          = mtwCreateFixtureUser('mtw_mena', 'mentor', $suffix, $createdUsers);
    $tutorA           = mtwCreateFixtureUser('mtw_tuta', 'cnm_tutor', $suffix, $createdUsers);
    $mentorUnassigned = mtwCreateFixtureUser('mtw_menu', 'mentor', $suffix, $createdUsers);
    $parentLinked     = mtwCreateFixtureUser('mtw_parl', 'parent', $suffix, $createdUsers);

    wp_update_user(['ID' => $mentorA, 'display_name' => 'Mentor Priya ' . $suffix]);
    wp_update_user(['ID' => $tutorA, 'display_name' => 'Tutor Vikram ' . $suffix]);

    $entRepo->grantEntitlement($studentA, 'refocus', ['source' => 'mtw_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reinforce', ['source' => 'mtw_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentA, 'reconnect', ['source' => 'mtw_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($studentB, 'refocus', ['source' => 'mtw_test', 'is_unlimited' => true]);
    update_user_meta($studentA, 'cnm_student_entitlements', ['REFOCUS', 'REINFORCE', 'RECONNECT']);
    update_user_meta($studentB, 'cnm_student_entitlements', ['REFOCUS']);

    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentLinked,
        'student_id'        => $studentA,
        'relationship_type' => 'parent',
        'share_token'       => "mtw_tok_{$suffix}",
        'created_at'        => current_time('mysql'),
    ]);
    $parentMappingId = (int) $wpdb->insert_id;

    $identityRepo = new \CNM\Dashboard\App\Database\IdentityRepository($wpdb);
    $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'enrolled',
        'wp_user_id'    => $studentA,
        'full_name'     => "MTW Student A {$suffix}",
        'email'         => "mtw_stua_{$suffix}@test.local",
    ]);

    mtwOk($studentA > 0 && $mentorA > 0 && $tutorA > 0 && $parentMappingId > 0, 'Disposable student, mentors, tutor, and linked parent fixtures created');
    mtwOk(OnboardingJourneyService::isEligibleMentor(get_user_by('id', $mentorA)), 'Existing mentor role recognized as eligible mentor');
    mtwOk(OnboardingJourneyService::isEligibleMentor(get_user_by('id', $tutorA)), 'Existing cnm_tutor role recognized as eligible mentor');

    $todayStr = wp_date('Y-m-d');
    $weekKey  = wp_date('o-\WW');

    // ----------------------------------------------------------------------
    // Section 3: Missing Mentor Assignment Handling
    // ----------------------------------------------------------------------
    echo "\n--- Section 3: Missing Mentor Assignment Handling ---\n";
    wp_set_current_user($studentA);

    $draftSave1 = mtwRest('POST', '/plan/review/save', [
        'week_key'        => $weekKey,
        'what_worked'     => "PRIVATE_DRAFT_V1_WORKED_{$suffix}",
        'what_got_in_way' => "PRIVATE_DRAFT_V1_BLOCKER_{$suffix}",
        'adjustments'     => ["ADJ_V1_MORNING_PHYSICS_{$suffix}"],
        'mentor_question' => "PRIVATE_DRAFT_V1_QUESTION_{$suffix}",
    ]);
    mtwOk($draftSave1['status'] === 200 && ($draftSave1['data']['review']['status'] ?? '') === 'draft', 'Unassigned student saves private weekly review draft (status=draft)');

    $planUnassigned = mtwRest('GET', '/plan/full', ['week_key' => $weekKey]);
    mtwOk(
        $planUnassigned['status'] === 200
        && ($planUnassigned['data']['mentoring']['has_assigned_mentor'] ?? null) === false
        && ($planUnassigned['data']['mentoring']['is_shared'] ?? null) === false,
        'GET /plan/full reports has_assigned_mentor=false and is_shared=false when unassigned'
    );

    $shareWithoutMentor = mtwRest('POST', '/mentoring/reviews/share', [
        'week_key'        => $weekKey,
        'what_worked'     => "PRIVATE_DRAFT_V1_WORKED_{$suffix}",
        'what_got_in_way' => "PRIVATE_DRAFT_V1_BLOCKER_{$suffix}",
        'adjustments'     => ["ADJ_V1_MORNING_PHYSICS_{$suffix}"],
        'mentor_question' => "PRIVATE_DRAFT_V1_QUESTION_{$suffix}",
        'action_id'       => "share_no_mentor_{$suffix}",
    ]);
    mtwOk(
        $shareWithoutMentor['status'] === 409 && ($shareWithoutMentor['data']['error'] ?? '') === 'no_mentor_assigned',
        'Sharing without an assigned mentor fails honestly with 409 no_mentor_assigned'
    );
    $shareCountAfterNoMentor = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_mentor_shared_reviews WHERE student_id = %d",
        $studentA
    ));
    mtwOk($shareCountAfterNoMentor === 0, 'No shared review row persisted when mentor is unassigned');

    // ----------------------------------------------------------------------
    // Section 4: Assign Mentor & Verify Private Draft Isolation Before Share
    // ----------------------------------------------------------------------
    echo "\n--- Section 4: Private Draft Isolation Before Deliberate Share ---\n";
    $assignRes = $onbService->assignMentor($studentA, $mentorA, $adminId, 'Initial mentor assignment');
    mtwOk(!empty($assignRes['success']) && (int) get_user_meta($studentA, 'cnm_assigned_mentor_id', true) === $mentorA, 'Reused OnboardingJourneyService::assignMentor (cnm_assigned_mentor_id)');

    wp_set_current_user($mentorA);
    $mentorListBeforeShare = mtwRest('GET', '/mentoring/mentor/students');
    mtwOk($mentorListBeforeShare['status'] === 200, 'Assigned mentor lists assigned students (200)');
    $stuEntryBefore = null;
    foreach (($mentorListBeforeShare['data']['students'] ?? []) as $row) {
        if ((int) ($row['student_id'] ?? 0) === $studentA) {
            $stuEntryBefore = $row;
        }
    }
    mtwOk($stuEntryBefore !== null && ($stuEntryBefore['has_shared_review'] ?? true) === false, 'Assigned student appears with has_shared_review=false while review is only a private draft');

    $mentorDetailBeforeShare = mtwRest('GET', '/mentoring/mentor/students/' . $studentA, ['week_key' => $weekKey]);
    $rawBeforeShareJson = (string) wp_json_encode($mentorDetailBeforeShare['data']);
    mtwOk(
        $mentorDetailBeforeShare['status'] === 200
        && is_array($mentorDetailBeforeShare['data'])
        && array_key_exists('shared_review', $mentorDetailBeforeShare['data'])
        && $mentorDetailBeforeShare['data']['shared_review'] === null
        && strpos($rawBeforeShareJson, "PRIVATE_DRAFT_V1_WORKED_{$suffix}") === false
        && strpos($rawBeforeShareJson, "PRIVATE_DRAFT_V1_BLOCKER_{$suffix}") === false
        && strpos($rawBeforeShareJson, "PRIVATE_DRAFT_V1_QUESTION_{$suffix}") === false,
        'Assigned mentor receives NO private draft content before student deliberately shares'
    );

    // ----------------------------------------------------------------------
    // Section 5: Deliberate Share, Retrievability Proof & Retry/Conflict Safety
    // ----------------------------------------------------------------------
    echo "\n--- Section 5: Deliberate Share, Retrievability & Retry Semantics ---\n";
    wp_set_current_user($studentA);
    $sharePayloadV1 = [
        'week_key'        => $weekKey,
        'what_worked'     => "PRIVATE_DRAFT_V1_WORKED_{$suffix}",
        'what_got_in_way' => "PRIVATE_DRAFT_V1_BLOCKER_{$suffix}",
        'adjustments'     => ["ADJ_V1_MORNING_PHYSICS_{$suffix}"],
        'mentor_question' => "PRIVATE_DRAFT_V1_QUESTION_{$suffix}",
        'action_id'       => "share_v1_{$suffix}",
    ];
    $shareRes1 = mtwRest('POST', '/mentoring/reviews/share', $sharePayloadV1);
    mtwOk(
        $shareRes1['status'] === 200
        && ($shareRes1['data']['status'] ?? '') === 'shared'
        && ($shareRes1['data']['retrievable_by_mentor'] ?? false) === true
        && (int) ($shareRes1['data']['share_version'] ?? 0) === 1
        && ($shareRes1['data']['replayed'] ?? true) === false,
        'Deliberate share returns status=shared ONLY after persistence and mentor retrievability verification (v1)'
    );
    $shareV1Id = (int) ($shareRes1['data']['shared_review']['id'] ?? 0);
    mtwOk($shareV1Id > 0, 'Shared review v1 has valid database ID');

    // Exact retry with same action_id and same payload (simulates lost response retry)
    $shareReplay = mtwRest('POST', '/mentoring/reviews/share', $sharePayloadV1);
    mtwOk(
        $shareReplay['status'] === 200
        && ($shareReplay['data']['replayed'] ?? false) === true
        && (int) ($shareReplay['data']['share_version'] ?? 0) === 1
        && (int) ($shareReplay['data']['shared_review']['id'] ?? 0) === $shareV1Id,
        'Lost-response retry with identical action_id + payload returns original v1 snapshot idempotently'
    );

    // Mutated payload replay with same action_id must reject 409
    $mutatedSharePayload = $sharePayloadV1;
    $mutatedSharePayload['what_worked'] = 'TAMPERED_PAYLOAD_ON_SAME_ACTION_ID';
    $shareConflict = mtwRest('POST', '/mentoring/reviews/share', $mutatedSharePayload);
    mtwOk($shareConflict['status'] === 409, 'Changed payload under existing share action_id rejected with 409 conflict');

    // Reload check via GET /plan/full
    $planAfterShare1 = mtwRest('GET', '/plan/full', ['week_key' => $weekKey]);
    mtwOk(
        ($planAfterShare1['data']['mentoring']['is_shared'] ?? false) === true
        && ($planAfterShare1['data']['mentoring']['has_unshared_draft_changes'] ?? true) === false
        && (int) ($planAfterShare1['data']['mentoring']['shared_review']['share_version'] ?? 0) === 1,
        'GET /plan/full reload preserves Shared v1 state with has_unshared_draft_changes=false'
    );

    // ----------------------------------------------------------------------
    // Section 6: Later Draft Edits Must Not Silently Change Already-Shared Review
    // ----------------------------------------------------------------------
    echo "\n--- Section 6: Later Draft Edit Immutability ---\n";
    $draftEditLater = mtwRest('POST', '/plan/review/save', [
        'week_key'        => $weekKey,
        'what_worked'     => "LATER_PRIVATE_DRAFT_EDIT_{$suffix}",
        'what_got_in_way' => "LATER_PRIVATE_BLOCKER_EDIT_{$suffix}",
        'adjustments'     => ["ADJ_V1_MORNING_PHYSICS_{$suffix}", "LATER_UNSHARED_ADJ_{$suffix}"],
        'mentor_question' => "LATER_PRIVATE_QUESTION_EDIT_{$suffix}",
    ]);
    mtwOk($draftEditLater['status'] === 200, 'Student saves later edits to private working draft');

    $planAfterDraftEdit = mtwRest('GET', '/plan/full', ['week_key' => $weekKey]);
    mtwOk(
        ($planAfterDraftEdit['data']['weekly_review']['what_worked'] ?? '') === "LATER_PRIVATE_DRAFT_EDIT_{$suffix}"
        && ($planAfterDraftEdit['data']['mentoring']['has_unshared_draft_changes'] ?? false) === true
        && ($planAfterDraftEdit['data']['mentoring']['shared_review']['snapshot']['what_worked'] ?? '') === "PRIVATE_DRAFT_V1_WORKED_{$suffix}",
        'Student workspace preserves private draft edits while flagging has_unshared_draft_changes=true'
    );

    // Assigned mentor retrieves shared review -> MUST still see v1, NOT later draft edits
    wp_set_current_user($mentorA);
    $mentorAfterDraftEdit = mtwRest('GET', '/mentoring/mentor/students/' . $studentA, ['week_key' => $weekKey]);
    $rawMentorAfterEditJson = (string) wp_json_encode($mentorAfterDraftEdit['data']);
    mtwOk(
        $mentorAfterDraftEdit['status'] === 200
        && (int) ($mentorAfterDraftEdit['data']['shared_review']['share_version'] ?? 0) === 1
        && ($mentorAfterDraftEdit['data']['shared_review']['snapshot']['what_worked'] ?? '') === "PRIVATE_DRAFT_V1_WORKED_{$suffix}"
        && strpos($rawMentorAfterEditJson, "LATER_PRIVATE_DRAFT_EDIT_{$suffix}") === false
        && strpos($rawMentorAfterEditJson, "LATER_PRIVATE_QUESTION_EDIT_{$suffix}") === false,
        'Later private draft edits DO NOT silently mutate the already-shared review seen by the mentor'
    );

    // Student deliberately shares updated snapshot -> creates v2
    wp_set_current_user($studentA);
    $shareRes2 = mtwRest('POST', '/mentoring/reviews/share', [
        'week_key'        => $weekKey,
        'what_worked'     => "LATER_PRIVATE_DRAFT_EDIT_{$suffix}",
        'what_got_in_way' => "LATER_PRIVATE_BLOCKER_EDIT_{$suffix}",
        'adjustments'     => ["ADJ_V1_MORNING_PHYSICS_{$suffix}", "LATER_UNSHARED_ADJ_{$suffix}"],
        'mentor_question' => "LATER_PRIVATE_QUESTION_EDIT_{$suffix}",
        'action_id'       => "share_v2_{$suffix}",
    ]);
    $shareV2Id = (int) ($shareRes2['data']['shared_review']['id'] ?? 0);
    mtwOk(
        $shareRes2['status'] === 200
        && (int) ($shareRes2['data']['share_version'] ?? 0) === 2
        && $shareV2Id > $shareV1Id,
        'Explicit second share creates immutable Share Version #2'
    );

    // ----------------------------------------------------------------------
    // Section 7: Separated Learning Evidence & Connected Contextual Doubts
    // ----------------------------------------------------------------------
    echo "\n--- Section 7: Separated Learning Evidence & Connected Contextual Doubts ---\n";
    $pCourse = $courseRepo->createCourse([
        'title'        => 'MTW Reinforce Physics ' . $suffix,
        'slug'         => 'mtw-reinforce-' . $suffix,
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $pCourse;
    $pSec = $courseRepo->createSection(['course_id' => $pCourse, 'title' => 'Rotational Mechanics', 'sort_order' => 1]);
    $lessonId = $courseRepo->createLesson([
        'course_id'        => $pCourse,
        'section_id'       => $pSec,
        'title'            => 'Rotational Torque Walkthrough ' . $suffix,
        'media_reference'  => 'sample_lecture.mp4',
        'duration_seconds' => 900,
        'status'           => 'published',
        'sort_order'       => 1,
        'subject_id'       => 3,
        'topic_id'         => 3,
        'sub_topic_id'     => 5,
    ]);

    $cp = $chkRepo->createOrUpdateCheckpoint($lessonId, [
        'title'              => 'Torque Practice Set ' . $suffix,
        'description'        => 'Independent vs assisted separation check',
        'passing_percentage' => 60.00,
    ], $adminId);
    $checkpointId = (int) $cp['id'];
    $createdCheckpoints[] = $checkpointId;

    $mkQ = fn(string $text, string $correct, string $expl, string $hint, int $n): array => [
        'question_text'     => $text,
        'choices'           => [
            ['id' => 'A', 'text' => 'Option A'],
            ['id' => 'B', 'text' => 'Option B'],
            ['id' => 'C', 'text' => 'Option C'],
            ['id' => 'D', 'text' => 'Option D'],
        ],
        'correct_choice_id' => $correct,
        'explanation'       => $expl,
        'hint'              => $hint,
        'sort_order'        => $n,
        'subject_id'        => 3,
        'topic_id'          => 3,
        'sub_topic_id'      => 5,
    ];
    $chkRepo->saveQuestions($checkpointId, [
        $mkQ('Q1 Independent Torque', 'B', 'SOL-Q1', 'HINT-Q1', 1),
        $mkQ('Q2 Hint-Assisted Angular Impulse', 'C', 'SOL-Q2', 'HINT-Q2', 2),
        $mkQ('Q3 Solution-Viewed Moment of Inertia', 'A', 'SOL-Q3', 'HINT-Q3', 3),
        $mkQ('Q4 Missed Rolling Friction', 'D', 'SOL-Q4', 'HINT-Q4', 4),
    ]);
    $chkRepo->publishCheckpoint($checkpointId);
    $qs = $chkRepo->getQuestions($checkpointId);
    $qids = array_column($qs, 'id');

    wp_set_current_user($studentA);
    // Q1: Independent correct solve
    $rQ1 = new WP_REST_Request('POST', '/cnm-dashboard/v1/practice/answer');
    foreach (['checkpoint_id' => $checkpointId, 'question_id' => $qids[0], 'choice_id' => 'B', 'action_id' => "mtw_q1_{$suffix}"] as $k => $v) {
        $rQ1->set_param($k, $v);
    }
    $practiceCtl->recordAnswer($rQ1);

    // Q2: Wrong initial attempt -> reveal hint -> answer right (must classify as hint-assisted, NOT independent)
    foreach ([
        ['POST', 'recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'choice_id' => 'A', 'action_id' => "mtw_q2a_{$suffix}"]],
        ['POST', 'reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'kind' => 'hint', 'action_id' => "mtw_q2h_{$suffix}"]],
        ['POST', 'recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[1], 'choice_id' => 'C', 'action_id' => "mtw_q2b_{$suffix}"]],
    ] as [, $fn, $prms]) {
        $rq = new WP_REST_Request('POST', '/cnm-dashboard/v1/practice/' . ($fn === 'reveal' ? 'reveal' : 'answer'));
        foreach ($prms as $k => $v) {
            $rq->set_param($k, $v);
        }
        $practiceCtl->$fn($rq);
    }

    // Q3: Skip attempt and reveal solution -> then answer right (must classify as solution-viewed, NEVER independent!)
    foreach ([
        ['reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[2], 'kind' => 'solution', 'skip_attempt' => true, 'action_id' => "mtw_q3s_{$suffix}"]],
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[2], 'choice_id' => 'A', 'action_id' => "mtw_q3a_{$suffix}"]],
    ] as [$fn, $prms]) {
        $rq = new WP_REST_Request('POST', '/cnm-dashboard/v1/practice/' . ($fn === 'reveal' ? 'reveal' : 'answer'));
        foreach ($prms as $k => $v) {
            $rq->set_param($k, $v);
        }
        $practiceCtl->$fn($rq);
    }

    // Q4: Wrong attempt + reveal feedback -> schedules spaced reassessment
    foreach ([
        ['recordAnswer', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[3], 'choice_id' => 'B', 'action_id' => "mtw_q4a_{$suffix}"]],
        ['reveal', ['checkpoint_id' => $checkpointId, 'question_id' => $qids[3], 'kind' => 'feedback', 'action_id' => "mtw_q4f_{$suffix}"]],
    ] as [$fn, $prms]) {
        $rq = new WP_REST_Request('POST', '/cnm-dashboard/v1/practice/' . ($fn === 'reveal' ? 'reveal' : 'answer'));
        foreach ($prms as $k => $v) {
            $rq->set_param($k, $v);
        }
        $practiceCtl->$fn($rq);
    }

    // Submit checkpoint attempt so server-verified checkpoint summary + spaced reassessment are recorded
    $subReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/checkpoints/' . $checkpointId . '/submit');
    $subReq->set_param('id', $checkpointId);
    $subReq->set_param('action_id', "mtw_sub_{$suffix}");
    $subReq->set_param('attempt_number', 1);
    $subReq->set_param('answers', [
        (string) $qids[0] => 'B',
        (string) $qids[1] => 'C',
        (string) $qids[2] => 'A',
        (string) $qids[3] => 'B',
    ]);
    $subOut = $practiceCtl->submitCheckpoint($subReq);
    mtwOk($subOut->get_status() === 200, 'REINFORCE practice set submitted via PracticeLoopController::submitCheckpoint');

    // Seed 1 self-reported completed canonical planner task + 1 planned uncompleted task
    $taskCreate1 = mtwRest('POST', '/plan/task/create', [
        'title'                => "Self-Reported HCV Torque Set {$suffix}",
        'subject'              => 'Physics',
        'date'                 => $todayStr,
        'duration'             => 45,
        'completion_criterion' => 'Done means 10 rotational equilibrium problems written out.',
    ]);
    $selfTaskId = (string) ($taskCreate1['data']['task']['id'] ?? '');
    mtwRest('POST', '/plan/task/complete', [
        'task_id'             => $selfTaskId,
        'date'                => $todayStr,
        'confirmed_condition' => true,
        'completion_note'     => 'Finished all 10 in notebook.',
    ]);
    mtwRest('POST', '/plan/task/create', [
        'title'                => "Pending Electro Revision {$suffix}",
        'subject'              => 'Physics',
        'date'                 => $todayStr,
        'duration'             => 30,
        'completion_criterion' => 'Done means Gauss law summary sheet reviewed.',
    ]);

    // Seed 1 contextual lesson doubt in existing wp_cnm_doubts
    $createdDoubt = $doubtRepo->createDoubt([
        'action_id'               => "mtw_dbt_{$suffix}",
        'student_id'              => $studentA,
        'course_id'               => $pCourse,
        'lesson_id'               => $lessonId,
        'reference_type'          => 'video_timestamp',
        'video_timestamp_seconds' => 145, // 02:25
        'subject_name'            => 'Physics',
        'title'                   => "CONTEXTUAL_DOUBT_TORQUE_AXIS_{$suffix}",
        'content'                 => 'Why can we take torque about instantaneous center of rotation without pseudo-forces?',
    ]);
    $doubtId = (int) ($createdDoubt['id'] ?? 0);
    $createdDoubtIds[] = $doubtId;
    mtwOk($doubtId > 0, 'Contextual lesson doubt created in existing wp_cnm_doubts workflow');

    // Verify Mentor A receives clearly separated evidence + connected contextual doubt
    wp_set_current_user($mentorA);
    $evidenceRes = mtwRest('GET', '/mentoring/mentor/students/' . $studentA, ['week_key' => $weekKey]);
    $ev = $evidenceRes['data']['learning_evidence'] ?? [];

    mtwOk(
        $evidenceRes['status'] === 200
        && (int) ($ev['independent_practice']['independently_solved_questions'] ?? -1) === 1,
        'Independent practice counts ONLY the 1 genuinely independent solve (hint/solution-viewed excluded)'
    );
    mtwOk(
        (int) ($ev['assisted_activity']['hint_assisted_questions'] ?? -1) === 1
        && (int) ($ev['assisted_activity']['solution_viewed_questions'] ?? -1) === 1
        && ($ev['assisted_activity']['counts_as_independent_solve'] ?? true) === false,
        'Assisted activity separately reports 1 hint-assisted and 1 solution-viewed question with counts_as_independent_solve=false'
    );
    mtwOk(
        (int) ($ev['independent_practice']['reassessments_pending_or_scheduled'] ?? 0) >= 1,
        'Independent practice includes spaced reassessment status from REINFORCE'
    );
    mtwOk(
        ($ev['self_reported_execution']['self_reported'] ?? false) === true
        && (int) ($ev['self_reported_execution']['self_reported_completed_tasks'] ?? -1) === 1
        && (int) ($ev['self_reported_execution']['scheduled_tasks'] ?? -1) === 2,
        'Self-reported planner completion (1/2) is explicitly separated from server-assessed practice'
    );
    $ctxDoubts = $ev['contextual_doubts']['items'] ?? [];
    mtwOk(
        (int) ($ev['contextual_doubts']['total_count'] ?? 0) === 1
        && !empty($ctxDoubts[0]['doubt_desk_url'])
        && strpos((string) $ctxDoubts[0]['doubt_desk_url'], '/admin/doubts') !== false
        && ($ctxDoubts[0]['reference_label'] ?? '') === 'Video 02:25',
        'Contextual lesson doubt is connected with Video 02:25 reference and deep-link to existing /admin/doubts'
    );

    // ----------------------------------------------------------------------
    // Section 8: Strict Server-Side Access Denial & Parent Privacy
    // ----------------------------------------------------------------------
    echo "\n--- Section 8: Server-Side Access Denial & Parent Privacy ---\n";

    // 8a. Anonymous caller -> 401 across all endpoints
    wp_set_current_user(0);
    mtwOk(mtwRest('POST', '/mentoring/reviews/share', ['week_key' => $weekKey, 'action_id' => 'anon1'])['status'] === 401, 'Anonymous POST /mentoring/reviews/share -> 401');
    mtwOk(mtwRest('GET', '/mentoring/mentor/students')['status'] === 401, 'Anonymous GET /mentoring/mentor/students -> 401');
    mtwOk(mtwRest('GET', '/mentoring/mentor/students/' . $studentA)['status'] === 401, 'Anonymous GET /mentoring/mentor/students/{id} -> 401');
    mtwOk(mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', ['action_id' => 'anon2'])['status'] === 401, 'Anonymous POST feedback -> 401');
    mtwOk(mtwRest('POST', '/mentoring/suggestions/1/add-to-plan', ['action_id' => 'anon3'])['status'] === 401, 'Anonymous POST add-to-plan -> 401');

    // 8b. Unassigned Mentor -> excluded from list & 403 on student workspace and feedback
    wp_set_current_user($mentorUnassigned);
    $unassignedList = mtwRest('GET', '/mentoring/mentor/students');
    $unassignedIds = array_map(fn($r) => (int) ($r['student_id'] ?? 0), $unassignedList['data']['students'] ?? []);
    mtwOk($unassignedList['status'] === 200 && !in_array($studentA, $unassignedIds, true), 'Unassigned mentor list excludes Student A');

    $unassignedDetail = mtwRest('GET', '/mentoring/mentor/students/' . $studentA, ['week_key' => $weekKey]);
    mtwOk(
        $unassignedDetail['status'] === 403
        && strpos((string) wp_json_encode($unassignedDetail['data']), "LATER_PRIVATE_DRAFT_EDIT_{$suffix}") === false,
        'Unassigned mentor GET /mentoring/mentor/students/{id} denied 403 with zero review leakage'
    );
    $unassignedFb = mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', [
        'feedback_text'    => 'Unassigned mentor intrusion attempt',
        'suggested_action' => [
            'title'                => 'Intrusion task',
            'completion_criterion' => 'Done means intrusion.',
        ],
        'action_id'        => "intrude_fb_{$suffix}",
    ]);
    mtwOk($unassignedFb['status'] === 403, 'Unassigned mentor POST feedback denied 403');

    // 8c. Other Student (Student B) -> 403 everywhere against Student A or mentor routes
    wp_set_current_user($studentB);
    mtwOk(mtwRest('GET', '/mentoring/mentor/students')['status'] === 403, 'Other student GET /mentoring/mentor/students -> 403');
    mtwOk(mtwRest('GET', '/mentoring/mentor/students/' . $studentA)['status'] === 403, 'Other student GET /mentoring/mentor/students/{studentA} -> 403');
    mtwOk(mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', ['action_id' => 'sb1'])['status'] === 403, 'Other student POST feedback -> 403');
    mtwOk(mtwRest('POST', '/mentoring/reviews/share', ['student_id' => $studentA, 'week_key' => $weekKey, 'action_id' => 'sb2'])['status'] === 403, 'Other student cannot share on behalf of Student A (403)');

    // ----------------------------------------------------------------------
    // Section 9: Mentor Feedback + Suggested Next Action & Student Planner Add
    // ----------------------------------------------------------------------
    echo "\n--- Section 9: Mentor Feedback, Suggested Action & Idempotent Planner Scheduling ---\n";
    wp_set_current_user($mentorA);
    $fbPayload = [
        'feedback_text'    => "MENTOR_STRATEGY_FEEDBACK_{$suffix}: Your independent solve on Q1 was solid, but Q2/Q3 needed hints/solutions. Do an unaided rotational torque drill tomorrow.",
        'suggested_action' => [
            'title'                => "Mentor Action: Unaided Torque Drill {$suffix}",
            'subject'              => 'Physics',
            'task_type'            => 'reinforce',
            'duration_minutes'     => 40,
            'completion_criterion' => "Done means 5 torque problems solved independently without opening hints or solutions ({$suffix}).",
            'target_date'          => $todayStr,
            'lesson_id'            => $lessonId,
        ],
        'action_id'        => "fb_v2_{$suffix}",
    ];
    $fbRes = mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', $fbPayload);
    $feedbackId = (int) ($fbRes['data']['feedback']['id'] ?? 0);
    mtwOk(
        $fbRes['status'] === 200
        && $feedbackId > 0
        && ($fbRes['data']['replayed'] ?? true) === false,
        'Assigned mentor submits feedback + concrete suggested next action (200)'
    );

    // Retry with identical action_id + payload -> 200 replayed
    $fbReplay = mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', $fbPayload);
    mtwOk(
        $fbReplay['status'] === 200
        && ($fbReplay['data']['replayed'] ?? false) === true
        && (int) ($fbReplay['data']['feedback']['id'] ?? 0) === $feedbackId,
        'Mentor feedback retry with identical action_id + payload is idempotent'
    );

    // Changed payload with same action_id -> 409
    $fbTampered = $fbPayload;
    $fbTampered['feedback_text'] = 'CHANGED_FEEDBACK_ON_SAME_ACTION_ID';
    $fbConflict = mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', $fbTampered);
    mtwOk($fbConflict['status'] === 409, 'Changed mentor feedback payload on existing action_id rejected with 409');

    // Other student cannot add Student A's suggestion to planner
    wp_set_current_user($studentB);
    mtwOk(
        mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', ['action_id' => "sb_steal_{$suffix}"])['status'] === 403,
        'Other student cannot read or schedule Student A mentor suggestion (403)'
    );

    // Linked Parent privacy verification AFTER both shared review AND mentor feedback exist!
    wp_set_current_user($parentLinked);
    mtwOk(mtwRest('POST', '/mentoring/reviews/share', ['week_key' => $weekKey, 'action_id' => 'par1'])['status'] === 403, 'Linked parent POST /mentoring/reviews/share -> 403');
    mtwOk(mtwRest('GET', '/mentoring/mentor/students')['status'] === 403, 'Linked parent GET /mentoring/mentor/students -> 403');
    mtwOk(mtwRest('GET', '/mentoring/mentor/students/' . $studentA)['status'] === 403, 'Linked parent GET /mentoring/mentor/students/{id} -> 403');
    mtwOk(mtwRest('POST', '/mentoring/mentor/reviews/' . $shareV2Id . '/feedback', ['action_id' => 'par2'])['status'] === 403, 'Linked parent POST feedback -> 403');
    mtwOk(mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', ['action_id' => 'par3'])['status'] === 403, 'Linked parent POST add-to-plan -> 403');

    $parPlan    = mtwRest('GET', '/plan/full', ['target_student_id' => $studentA, 'week_key' => $weekKey]);
    $parState   = mtwRest('GET', '/tools/state', ['tool_type' => 'power_planner', 'target_student_id' => $studentA]);
    $parHistory = mtwRest('GET', '/tools/history', ['tool_type' => 'power_planner', 'target_student_id' => $studentA]);
    $combinedParentPayload = wp_json_encode([$parPlan['data'], $parState['data'], $parHistory['data']]);
    mtwOk(
        $parPlan['status'] === 200
        && !array_key_exists('mentoring', (array) $parPlan['data'])
        && strpos((string) $combinedParentPayload, "PRIVATE_DRAFT_V1_WORKED_{$suffix}") === false
        && strpos((string) $combinedParentPayload, "LATER_PRIVATE_DRAFT_EDIT_{$suffix}") === false
        && strpos((string) $combinedParentPayload, "MENTOR_STRATEGY_FEEDBACK_{$suffix}") === false,
        'Linked parent receives ZERO private draft, shared review, or mentor feedback content across /plan/full, /tools/state, and /tools/history'
    );

    // Student A reads mentor feedback via GET /plan/full
    wp_set_current_user($studentA);
    $stuPlanWithFb = mtwRest('GET', '/plan/full', ['week_key' => $weekKey]);
    $latestFb = $stuPlanWithFb['data']['mentoring']['latest_feedback'] ?? null;
    mtwOk(
        $latestFb !== null
        && (int) ($latestFb['id'] ?? 0) === $feedbackId
        && strpos((string) ($latestFb['feedback_text'] ?? ''), "MENTOR_STRATEGY_FEEDBACK_{$suffix}") !== false
        && ($latestFb['added_to_planner'] ?? true) === false,
        'Student A reads mentor feedback and concrete suggested next action in GET /plan/full'
    );

    // Student A deliberately adds suggested action to canonical planner
    $addRes1 = mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', [
        'action_id'   => "add_plan_1_{$suffix}",
        'target_date' => $todayStr,
    ]);
    $addedTaskId = (string) ($addRes1['data']['task_id'] ?? '');
    mtwOk(
        $addRes1['status'] === 200
        && $addedTaskId !== ''
        && ($addRes1['data']['already_existed'] ?? true) === false
        && (int) ($addRes1['data']['task']['mentor_feedback_id'] ?? 0) === $feedbackId,
        'Student deliberately schedules mentor suggested action into canonical power_planner'
    );

    // Retry with same action_id + same target_date -> idempotent replay
    $addReplay = mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', [
        'action_id'   => "add_plan_1_{$suffix}",
        'target_date' => $todayStr,
    ]);
    mtwOk(
        $addReplay['status'] === 200
        && ($addReplay['data']['already_existed'] ?? false) === true
        && ($addReplay['data']['replayed'] ?? false) === true
        && (string) ($addReplay['data']['task_id'] ?? '') === $addedTaskId,
        'Lost-response retry on add-to-plan returns identical task without duplication'
    );

    // Replay with same action_id + different target_date -> 409 conflict
    $tomorrowStr = wp_date('Y-m-d', strtotime($todayStr . ' +1 day'));
    $addConflict = mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', [
        'action_id'   => "add_plan_1_{$suffix}",
        'target_date' => $tomorrowStr,
    ]);
    mtwOk($addConflict['status'] === 409, 'Changed target_date on existing add-to-plan action_id rejected with 409');

    // Second click with a brand-new action_id (e.g. after reload or second tab) -> still zero duplicate tasks!
    $addSecondAction = mtwRest('POST', '/mentoring/suggestions/' . $feedbackId . '/add-to-plan', [
        'action_id'   => "add_plan_2_{$suffix}",
        'target_date' => $todayStr,
    ]);
    mtwOk(
        $addSecondAction['status'] === 200
        && ($addSecondAction['data']['already_existed'] ?? false) === true
        && (string) ($addSecondAction['data']['task_id'] ?? '') === $addedTaskId,
        'Repeat add-to-plan with a brand-new action_id returns existing task_id without creating duplicates'
    );

    // Verify canonical power_planner has EXACTLY ONE task with the mentor suggestion title
    $stuPlanAfterAdd = mtwRest('GET', '/plan/full', ['week_key' => $weekKey, 'date' => $todayStr]);
    $matchingTodayTasks = array_values(array_filter(
        $stuPlanAfterAdd['data']['today_tasks'] ?? [],
        fn($t) => ($t['title'] ?? '') === "Mentor Action: Unaided Torque Drill {$suffix}"
    ));
    mtwOk(
        count($matchingTodayTasks) === 1
        && ($stuPlanAfterAdd['data']['mentoring']['latest_feedback']['added_to_planner'] ?? false) === true,
        'Canonical planner Today view contains exactly 1 scheduled mentor task and marks latest_feedback.added_to_planner=true'
    );

    // ----------------------------------------------------------------------
    // Section 10: Reassignment Immediately Revokes Previous Mentor & Grants Tutor
    // ----------------------------------------------------------------------
    echo "\n--- Section 10: Reassignment Enforcement & Tutor Role Compatibility ---\n";
    update_user_meta($studentA, 'cnm_assigned_mentor_id', $tutorA);
    update_user_meta($studentA, 'cnm_assigned_mentor_name', 'Tutor Vikram ' . $suffix);
    clean_user_cache($studentA);
    mtwOk((int) get_user_meta($studentA, 'cnm_assigned_mentor_id', true) === $tutorA, 'Student A reassigned from Mentor A to Tutor A (cnm_tutor)');

    wp_set_current_user($mentorA);
    mtwOk(
        mtwRest('GET', '/mentoring/mentor/students/' . $studentA)['status'] === 403,
        'Former Mentor A immediately denied 403 after reassignment'
    );

    wp_set_current_user($tutorA);
    $tutorWorkspace = mtwRest('GET', '/mentoring/mentor/students/' . $studentA, ['week_key' => $weekKey]);
    mtwOk(
        $tutorWorkspace['status'] === 200
        && (int) ($tutorWorkspace['data']['shared_review']['share_version'] ?? 0) === 2,
        'Newly assigned Tutor A (cnm_tutor) retrieves shared review and learning evidence (200)'
    );

} finally {
    echo "\n--- Section 11: Guaranteed Fixture Cleanup & Invariant Audit ---\n";
    wp_set_current_user(0);

    foreach ([$studentA ?? 0, $studentB ?? 0] as $uid) {
        if ($uid > 0) {
            foreach ([
                'cnm_mentor_review_feedback',
                'cnm_mentor_shared_reviews',
                'cnm_universal_tool_states',
                'cnm_universal_tool_history',
                'cnm_practice_reassessment_attempts',
                'cnm_practice_reassessments',
                'cnm_practice_events',
                'cnm_review_items',
                'cnm_review_history',
                'cnm_checkpoint_attempts',
                'cnm_outbox_events',
                'cnm_transactional_outbox',
                'cnm_learning_ledger',
                'cnm_entitlements',
                'cnm_staff_tasks',
                'cnm_onboarding_checklists',
                'cnm_onboarding_events',
            ] as $tbl) {
                $fullTbl = $p . $tbl;
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
                    $wpdb->delete($fullTbl, ['student_id' => $uid]);
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_identities')) === $p . 'cnm_identities') {
                $wpdb->delete($p . 'cnm_identities', ['wp_user_id' => $uid]);
            }
        }
    }

    foreach ($createdDoubtIds as $did) {
        if ($did > 0) {
            foreach (['cnm_doubt_action_receipts', 'cnm_doubt_replies', 'cnm_doubt_messages'] as $dtbl) {
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . $dtbl)) === $p . $dtbl) {
                    $wpdb->delete($p . $dtbl, ['doubt_id' => $did]);
                }
            }
            $wpdb->delete("{$p}cnm_doubts", ['id' => $did]);
        }
    }

    foreach ($createdCheckpoints as $cid) {
        if ($cid > 0) {
            $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => $cid]);
            $wpdb->delete("{$p}cnm_checkpoints", ['id' => $cid]);
        }
    }

    foreach ($createdCourses as $courseId) {
        if ($courseId > 0) {
            $courseRepo->deleteCourse($courseId);
        }
    }

    if ($parentMappingId > 0) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $parentLinked ?? 0]);
    }

    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            wp_delete_user($uid);
        }
    }
}

$leftoverShares = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$p}cnm_mentor_shared_reviews WHERE action_id LIKE %s",
    '%' . $wpdb->esc_like($suffix) . '%'
));
$leftoverFb = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$p}cnm_mentor_review_feedback WHERE action_id LIKE %s",
    '%' . $wpdb->esc_like($suffix) . '%'
));
mtwOk($leftoverShares === 0 && $leftoverFb === 0, 'Zero disposable mentoring fixture rows remain after cleanup');

$s96After = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

mtwOk($s96After && (float) $s96After['score_obtained'] === 175.00, 'Invariant preserved: Student 96 score_id 167 = 175.00');
mtwOk($s96ToolsAfter === 17, 'Invariant preserved: Student 96 has 17 universal tool states');
mtwOk($s95Row24After && $s95Row24After['updated_at'] === $s95Row24Before['updated_at'], 'Invariant preserved: Student 95 row 24 updated_at unchanged');
mtwOk($rev336After === 2, 'Invariant preserved: Founder review history 336/337 intact');

echo "\n====================================================================\n";
echo "  MENTOR / TUTOR WORKFLOWS BACKEND TEST: {$passed} PASSED, {$failed} FAILED\n";
echo "====================================================================\n";
exit($failed > 0 ? 1 : 0);
