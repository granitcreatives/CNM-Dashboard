<?php
declare(strict_types=1);

/**
 * REFOCUS Home (Overview) — Backend Domain, Read-Model, Privacy & Zero-Mutation Acceptance Test
 *
 * Verifies against the active Local WordPress installation with disposable fixtures:
 *  1. Protected academic database invariants before and after execution.
 *  2. Zero side-effects on Home read (`GET /wp-json/cnm-dashboard/v1/refocus/home` never creates tasks,
 *     completes work, writes streaks/wins, or alters ratings).
 *  3. State B (First visit): exact Section 6 copy ("Welcome to REFOCUS.", "Set your starting point.",
 *     "Choose your first subject", "Save and return whenever you need.", "No plan yet."), zero invented
 *     hours, streaks, or wins, and legacy bulk untouched 'N/A' dump treated as unassessed.
 *  4. State C (Setup in progress):
 *     - Chapters with required subtopics counted as fully rated ONLY when every required subtopic has
 *       an explicit rating; partial subtopic ratings counted separately in partially rated chapters.
 *     - Explicit 'N/A' counted as an explicit rating, NEVER as learned/mastered ('A'/'B').
 *     - Unrated chapters remain unassessed (never inferred as 'N/A').
 *     - Availability and plan setup status reported independently; primary CTA resumes unfinished step.
 *  5. Existing plan usable despite partial topic assessment (student enters State A/D/E, not trapped in setup).
 *  6. State A (Today's incomplete mission):
 *     - Accessible lesson-backed mission: "Open lesson" (`return_to=refocus_home&task_id=...`) +
 *       "Study in a Focus Block" (`focus_task_id=...`), real title/program, duration & "Done means:"
 *       shown when present and omitted (never fabricated) when absent.
 *     - Unentitled/unpublished lesson mission never displays "Open lesson" or invents course access.
 *     - External study, revision queue, and Mock Autopsy missions use appropriate actions, never "Open lesson".
 *  7. State D (No mission scheduled today): states no missions scheduled today; overdue tasks NOT auto-moved.
 *  8. State E (All today's missions completed): acknowledges recorded self-reported completion; offers
 *     revision / weekly review / planner; never auto-adds work.
 *  9. Priority explanation: student self-rating, separate test-vs-rating disagreement notice without
 *     overwriting student rating, stored prerequisite / linked lesson, historical weightage with source
 *     model disclosure, plain manual ordering statement, and complete omission when unsupported.
 * 10. Weekly summary: "Time allocated" bar label, availability not set, zero availability, missing task
 *     duration disclosure, overloaded week showing clear excess (>100%), single-pass canonical ID
 *     deduplication, and 100% agreement with `daily-missions.php`.
 * 11. Guidance, Momentum & Server-Side Access/Isolation:
 *     - Authorised mentor feedback shown to student, excluded for linked parent, 403 for other student /
 *       unassigned mentor / unentitled student, 401 for anonymous caller.
 *     - Published REFOCUS strategy session shown without invented duration when none exists, or real duration when set.
 *     - Read-only streak matching `StudyActivityService::getMeaningfulStudyDays()`; Win Vault provenance
 *       classification (`Assessed` vs `Recorded focus session` vs `Self-reported`).
 * 12. Unavailable data source vs empty state: simulated outage returns HTTP 503 `state_unavailable` and
 *     never presents as "No plan yet", "Welcome to REFOCUS", or "0 study days".
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LiveSessionRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use CNM\Dashboard\Services\StudyActivityService;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function rhtOk(bool $cond, string $label): void
{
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
 * Dispatch through the live WordPress REST server (`routes/web.php` + `Router` + `RefocusHomeController`).
 *
 * @return array{status:int,data:mixed}
 */
function rhtRest(string $method, string $route, array $params = []): array
{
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
echo "  REFOCUS HOME (OVERVIEW) BACKEND INTEGRATION & PRIVACY TEST\n";
echo "====================================================================\n";

rest_get_server();

// ----------------------------------------------------------------------
// Section 1: Protected Academic Invariants (Before)
// ----------------------------------------------------------------------
echo "\n--- Section 1: Pre-Test Protected Academic Invariants ---\n";
$s96Before = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rhtOk($s96Before && (float) $s96Before['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 before test');
rhtOk($s96ToolsBefore === 17, 'Student 96 has 17 universal tool states before test');
rhtOk(!empty($s95Row24Before['updated_at']), 'Student 95 row 24 exists before test');
rhtOk($rev336Before === 2, 'Founder review history rows 336 & 337 exist before test');

$container      = Container::getInstance();
$courseRepo     = $container->make(CourseRepository::class);
$entRepo        = $container->make(EntitlementRepository::class);
$toolRepo       = $container->make(UniversalToolRepository::class);
$onbService     = $container->make(OnboardingJourneyService::class);
$mentorService  = $container->make(MentorWorkflowService::class);
$studyService   = $container->make(StudyActivityService::class);
$liveSessRepo   = new LiveSessionRepository();
$planService    = new PlanJourneyService();
$homeService    = new RefocusHomeService();

$suffix = substr(md5(uniqid('rht_', true)), 0, 8);
$createdUsers = [];
$createdCourses = [];
$createdLiveSessionIds = [];
$createdScoreIds = [];
$createdWinIds = [];
$createdFocusSessionIds = [];
$parentMappingCreated = false;

function rhtCreateFixtureUser(string $prefix, string $role, string $suffix, array &$registry): int
{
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

/**
 * Revision-aware helper for updating disposable `power_planner` states cleanly.
 *
 * @param array<string, mixed> $data
 */
function rhtSavePlanner(UniversalToolRepository $toolRepo, int $studentId, array $data): void
{
    $cur = $toolRepo->getCurrentState($studentId, 'power_planner', 'default');
    if ($cur !== null) {
        $curDecoded = is_array($cur->data_decoded ?? null) ? $cur->data_decoded : [];
        $expectedRev = (int) ($curDecoded['revision'] ?? 0);
        $data['revision'] = $expectedRev + 1;
        $toolRepo->saveState($studentId, 'power_planner', 'default', $data, 'active', 0.0, ['expected_revision' => $expectedRev]);
        return;
    }
    $data['revision'] = 1;
    $toolRepo->saveState($studentId, 'power_planner', 'default', $data);
}

/**
 * Clean up all rows belonging to a disposable `rht_` fixture user safely with table existence checks.
 */
function rhtCleanupUserArtifacts(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    delete_transient('cnm_test_rh_fail_' . $uid);
    foreach ([
        'cnm_mentor_review_feedback',
        'cnm_mentor_shared_reviews',
        'cnm_universal_tool_states',
        'cnm_universal_tool_history',
        'cnm_entitlements',
        'cnm_staff_tasks',
        'cnm_onboarding_checklists',
        'cnm_onboarding_events',
        'cnm_learning_ledger',
        'cnm_streaks',
        'cnm_daily_missions',
        'cnm_win_vault',
        'cnm_focus_sessions',
        'cnm_test_scores',
    ] as $tbl) {
        $fullTbl = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    foreach (['cnm_mentor_review_feedback', 'cnm_mentor_shared_reviews'] as $mtbl) {
        $fullTbl = $p . $mtbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullTbl)) === $fullTbl) {
            $wpdb->delete($fullTbl, ['mentor_id' => $uid]);
        }
    }
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_parent_student_mappings')) === $p . 'cnm_parent_student_mappings') {
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
    }
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_identities')) === $p . 'cnm_identities') {
        $wpdb->delete($p . 'cnm_identities', ['wp_user_id' => $uid]);
    }
    wp_delete_user($uid);
}

// Sweep any leftover `rht_` fixture users from interrupted runs
$staleRhtUsers = $wpdb->get_col("SELECT ID FROM {$wpdb->users} WHERE user_login LIKE 'rht_%'") ?: [];
foreach ($staleRhtUsers as $staleUid) {
    if ((int) get_user_meta((int) $staleUid, 'cnm_is_test_fixture', true) === 1) {
        rhtCleanupUserArtifacts($wpdb, $p, (int) $staleUid);
    }
}

try {
    // ----------------------------------------------------------------------
    // Section 2: Disposable Fixture Users & Courses
    // ----------------------------------------------------------------------
    echo "\n--- Section 2: Disposable Fixture Setup & Access Control ---\n";
    $adminId          = rhtCreateFixtureUser('rht_adm', 'administrator', $suffix, $createdUsers);
    $studentFirstId   = rhtCreateFixtureUser('rht_first', 'student', $suffix, $createdUsers);
    $studentSetupId   = rhtCreateFixtureUser('rht_setup', 'student', $suffix, $createdUsers);
    $studentActiveId  = rhtCreateFixtureUser('rht_active', 'student', $suffix, $createdUsers);
    $studentOtherId   = rhtCreateFixtureUser('rht_other', 'student', $suffix, $createdUsers);
    $studentUnentId   = rhtCreateFixtureUser('rht_unent', 'student', $suffix, $createdUsers);
    $mentorAssignedId = rhtCreateFixtureUser('rht_mena', 'mentor', $suffix, $createdUsers);
    $mentorOtherId    = rhtCreateFixtureUser('rht_meno', 'mentor', $suffix, $createdUsers);
    $parentLinkedId   = rhtCreateFixtureUser('rht_parl', 'parent', $suffix, $createdUsers);

    wp_update_user(['ID' => $studentActiveId, 'display_name' => "Rohan Mehta {$suffix}"]);
    wp_update_user(['ID' => $mentorAssignedId, 'display_name' => "Mentor Kavita {$suffix}"]);

    foreach ([$studentFirstId, $studentSetupId, $studentActiveId, $studentOtherId] as $sid) {
        update_user_meta($sid, 'cnm_target_exam', 'JEE Main');
        update_user_meta($sid, 'cnm_academic_class', '11');
        $entRepo->grantEntitlement($sid, 'refocus', ['source' => 'rht_test', 'is_unlimited' => true]);
        update_user_meta($sid, 'cnm_student_entitlements', ['REFOCUS']);
    }
    // Grant RECONNECT (but NOT REINFORCE) to $studentActiveId to test both accessible & unentitled lessons!
    $entRepo->grantEntitlement($studentActiveId, 'reconnect', ['source' => 'rht_test', 'is_unlimited' => true]);
    update_user_meta($studentActiveId, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT']);

    // $studentUnentId has RECONNECT only, NO REFOCUS
    $entRepo->grantEntitlement($studentUnentId, 'reconnect', ['source' => 'rht_test', 'is_unlimited' => true]);
    update_user_meta($studentUnentId, 'cnm_student_entitlements', ['RECONNECT']);

    // Link parent -> $studentActiveId
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentLinkedId,
        'student_id'        => $studentActiveId,
        'relationship_type' => 'parent',
        'share_token'       => "rht_tok_{$suffix}",
        'created_at'        => current_time('mysql'),
    ]);
    $parentMappingCreated = true;

    // Assign mentor to $studentActiveId
    $identityRepo = new IdentityRepository($wpdb);
    $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'enrolled',
        'wp_user_id'    => $studentActiveId,
        'full_name'     => "Rohan Mehta {$suffix}",
        'email'         => "rht_active_{$suffix}@test.local",
    ]);
    $onbService->assignMentor($studentActiveId, $mentorAssignedId, $adminId, 'RHT mentor assignment');

    // Anonymous caller -> 401
    wp_set_current_user(0);
    $anonRes = rhtRest('GET', '/refocus/home');
    rhtOk($anonRes['status'] === 401, 'Anonymous GET /refocus/home rejected with HTTP 401');

    // Unentitled student -> 403 entitlement_required
    wp_set_current_user($studentUnentId);
    $unentRes = rhtRest('GET', '/refocus/home');
    rhtOk(
        $unentRes['status'] === 403 && ($unentRes['data']['error_code'] ?? '') === 'entitlement_required',
        'Student without REFOCUS entitlement rejected with HTTP 403 entitlement_required'
    );

    // Other student attempting to read $studentActiveId -> 403
    wp_set_current_user($studentOtherId);
    $crossRes = rhtRest('GET', '/refocus/home', ['target_student_id' => $studentActiveId]);
    rhtOk($crossRes['status'] === 403, 'Student B attempting to read Student A REFOCUS Home rejected with HTTP 403');

    // Unassigned mentor attempting to read student Home -> 403
    wp_set_current_user($mentorOtherId);
    $unassignedMentorRes = rhtRest('GET', '/refocus/home', ['target_student_id' => $studentActiveId]);
    rhtOk($unassignedMentorRes['status'] === 403, 'Unassigned mentor attempting GET /refocus/home rejected with HTTP 403');

    // ----------------------------------------------------------------------
    // Section 3: State B (First Visit) & Zero Side-Effects on Load
    // ----------------------------------------------------------------------
    echo "\n--- Section 3: State B (First Visit) & Zero Mutations on Read ---\n";
    $toolsCountBeforeFirst = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
        $studentFirstId
    ));
    $streaksBeforeFirst = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_streaks WHERE student_id = %d",
        $studentFirstId
    ));
    $winsBeforeFirst = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d",
        $studentFirstId
    ));
    $dailyMissionsBeforeFirst = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_daily_missions WHERE student_id = %d",
        $studentFirstId
    ));

    wp_set_current_user($studentFirstId);
    $firstRes = rhtRest('GET', '/refocus/home');
    $firstVm = $firstRes['data'];

    rhtOk($firstRes['status'] === 200 && ($firstVm['home_state'] ?? '') === RefocusHomeService::STATE_B_FIRST_VISIT, 'Fresh student receives HTTP 200 State B (First visit)');
    rhtOk(($firstVm['hero']['heading'] ?? '') === 'Welcome to REFOCUS.', 'State B hero heading is exact: "Welcome to REFOCUS."');
    rhtOk(($firstVm['state_card']['heading'] ?? '') === 'Set your starting point.', 'State B card heading is exact: "Set your starting point."');
    rhtOk(
        ($firstVm['state_card']['copy'] ?? '') === 'Start with one subject. Rate a chapter at a time—you do not need to assess the whole syllabus now.',
        'State B card copy matches exact Section 6 specification'
    );
    $stepsB = array_column($firstVm['state_card']['steps'] ?? [], 'label');
    rhtOk(
        $stepsB === ['Rate your topics.', 'Set weekly availability.', 'Review your suggested plan.'],
        'State B lists exact 3 onboarding steps'
    );
    rhtOk(($firstVm['state_card']['primary_action']['label'] ?? '') === 'Choose your first subject', 'State B primary CTA is exact: "Choose your first subject"');
    rhtOk(($firstVm['state_card']['secondary_copy'] ?? '') === 'Save and return whenever you need.', 'State B secondary copy is exact: "Save and return whenever you need."');
    rhtOk(($firstVm['weekly_summary']['status_headline'] ?? '') === 'No plan yet.', 'State B weekly summary is exact: "No plan yet."');
    rhtOk($firstVm['next_mission'] === null && $firstVm['priority_explanation'] === null, 'State B never shows invented missions or priority reasons');
    rhtOk(
        empty($firstVm['momentum']['has_evidence'])
        && ($firstVm['momentum']['streak_days'] ?? -1) === 0
        && $firstVm['momentum']['recent_win'] === null
        && ($firstVm['momentum']['empty_copy'] ?? '') === 'Your wins and consistency will appear as you begin.',
        'State B momentum shows neutral encouraging copy with zero fabricated streaks or wins'
    );
    rhtOk(
        ($firstVm['guidance']['kind'] ?? '') === 'strategy_unavailable'
        && ($firstVm['guidance']['title'] ?? '') === "Strategy guidance isn't available yet."
        && ($firstVm['guidance']['description'] ?? '') === 'No published REFOCUS lessons or upcoming live sessions are available.'
        && array_key_exists('meta_line', $firstVm['guidance'] ?? [])
        && $firstVm['guidance']['meta_line'] === null
        && empty($firstVm['guidance']['has_playable_media'])
        && array_key_exists('duration_minutes', $firstVm['guidance'] ?? [])
        && $firstVm['guidance']['duration_minutes'] === null
        && array_key_exists('action', $firstVm['guidance'] ?? [])
        && $firstVm['guidance']['action'] === null,
        'When no REFOCUS taught lessons or live webinars exist, Guidance uses exact concise unavailable copy with zero metadata repetition, play controls, or fabricated durations'
    );

    // Verify ZERO DB writes occurred when loading Home!
    $toolsCountAfterFirst = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d", $studentFirstId));
    $streaksAfterFirst = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_streaks WHERE student_id = %d", $studentFirstId));
    $winsAfterFirst = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_win_vault WHERE student_id = %d", $studentFirstId));
    $dailyMissionsAfterFirst = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_daily_missions WHERE student_id = %d", $studentFirstId));

    rhtOk(
        $toolsCountAfterFirst === $toolsCountBeforeFirst
        && $streaksAfterFirst === $streaksBeforeFirst
        && $winsAfterFirst === $winsBeforeFirst
        && $dailyMissionsAfterFirst === $dailyMissionsBeforeFirst,
        'GET /refocus/home caused ZERO database mutations across tool_states, streaks, win_vault, and daily_missions'
    );

    // Verify legacy untouched bulk 'N/A' dump (total_assessed = 0, >=30 chapters all 'N/A') is NOT treated as assessed
    $bulkNaGrades = [];
    for ($i = 1; $i <= 35; $i++) {
        $bulkNaGrades['legacy_chap_' . $i] = 'N/A';
    }
    $toolRepo->saveState($studentFirstId, 'rank_snapshot', 'default', [
        'total_assessed' => 0,
        'grades'         => $bulkNaGrades,
    ]);
    $bulkCheckVm = $homeService->getHomeViewModel($studentFirstId);
    rhtOk(
        ($bulkCheckVm['home_state'] ?? '') === RefocusHomeService::STATE_B_FIRST_VISIT
        && (int) ($bulkCheckVm['assessment_progress']['total_fully_rated_chapters'] ?? -1) === 0,
        'Legacy untouched bulk N/A initialization (total_assessed=0) remains unassessed rather than inferring N/A'
    );

    // ----------------------------------------------------------------------
    // Section 4: State C (Setup in Progress — Required Subtopics, N/A vs Unrated, Independent Steps)
    // ----------------------------------------------------------------------
    echo "\n--- Section 4: State C (Setup in Progress & Required Subtopics Contract) ---\n";
    // Class 11 JEE Physics chapters in ChapterPriorityEngine::getMasterChaptersList():
    //   - '02 Motion in a Straight Line': 2 required subtopics where ONLY 1 is rated -> PARTIALLY rated (NOT fully rated)
    //   - '04 Laws of Motion and Friction': 2 required subtopics where BOTH are rated ('B' & 'C') -> FULLY rated
    //   - '08 Rotational Motion': explicit 'N/A' -> explicit rating ('N/A'), NOT learned/mastered ('A'/'B')
    //   - Remaining chapters unrated -> remain unassessed!
    $chapIdKinematics = md5('Class 11_Physics_02 Motion in a Straight Line');
    $chapIdLom        = md5('Class 11_Physics_04 Laws of Motion and Friction');
    $chapIdRotational = md5('Class 11_Physics_08 Rotational Motion');

    $toolRepo->saveState($studentSetupId, 'rank_snapshot', 'default', [
        'explicit_na_confirmed' => true,
        'total_assessed'        => 3,
        'required_subtopics'    => [
            $chapIdKinematics => [
                ['id' => 'kin_1d', 'name' => 'Uniform Acceleration in 1D'],
                ['id' => 'kin_graph', 'name' => 'Position-Velocity-Acceleration Graphs'],
            ],
            $chapIdLom => [
                ['id' => 'lom_fbd', 'name' => 'Free Body Diagrams'],
                ['id' => 'lom_fric', 'name' => 'Static and Kinetic Friction'],
            ],
        ],
        'subtopic_grades' => [
            $chapIdKinematics => [
                'kin_1d' => 'A', // kin_graph intentionally left unrated!
            ],
            $chapIdLom => [
                'lom_fbd'  => 'B',
                'lom_fric' => 'C',
            ],
        ],
        'grades' => [
            $chapIdRotational => 'N/A',
        ],
    ]);

    wp_set_current_user($studentSetupId);
    $setupVm1 = rhtRest('GET', '/refocus/home')['data'];
    $ap1 = $setupVm1['assessment_progress'];
    $phys1 = $ap1['subjects']['Physics'];

    rhtOk(($setupVm1['home_state'] ?? '') === RefocusHomeService::STATE_C_SETUP_IN_PROGRESS, 'Partial assessment without plan enters State C (Setup in progress)');
    rhtOk(
        (int) $phys1['fully_rated_chapters'] === 2 && (int) $phys1['partially_rated_chapters'] === 1,
        'Chapter with 1/2 required subtopics rated is counted in partially_rated_chapters (1), while 2/2 subtopics + direct N/A count as fully_rated_chapters (2)'
    );
    rhtOk(
        (int) $ap1['total_explicit_na_ratings'] === 1
        && (int) $ap1['learned_familiar_a_chapters'] === 0
        && (int) $ap1['needs_work_bc_chapters'] === 1,
        'Explicit N/A counts as an explicit rating (1) and NEVER as learned/mastered (learned_familiar_a = 0)'
    );
    rhtOk(
        (int) $phys1['unrated_chapters'] === ((int) $phys1['total_chapters'] - 3),
        'Remaining untouched chapters stay strictly unrated/unassessed'
    );
    rhtOk(
        ($setupVm1['state_card']['steps'][0]['status_label'] ?? '') === 'In progress'
        && ($setupVm1['state_card']['steps'][1]['status_label'] ?? '') === 'Not set'
        && ($setupVm1['state_card']['steps'][2]['status_label'] ?? '') === 'Not created'
        && ($setupVm1['state_card']['primary_action']['label'] ?? '') === 'Continue Physics ratings',
        'State C shows Topic ratings / Availability / Suggested plan status independently and resumes "Continue Physics ratings"'
    );
    rhtOk(
        ($setupVm1['state_card']['focus_subject_key'] ?? '') === 'physics'
        && str_ends_with((string) ($setupVm1['state_card']['coverage_summary_text'] ?? ''), 'chapters fully rated')
        && !str_contains(strtolower((string) ($setupVm1['state_card']['coverage_summary_text'] ?? '')), 'master')
        && ($setupVm1['state_card']['partial_summary_text'] ?? '') === '1 chapter partially rated'
        && ($setupVm1['state_card']['helper_note'] ?? '') === "Rate a chapter at a time. Continue whenever you're ready."
        && ($setupVm1['state_card']['rating_disclosure']['summary_label'] ?? '') === 'How ratings are counted'
        && str_contains(implode(' ', $setupVm1['state_card']['rating_disclosure']['items'] ?? []), 'explicit N/A'),
        'State C displays concise coverage, separate partial chapters, exact concise helper copy, and "How ratings are counted" disclosure (never labelled mastery)'
    );

    // Now save weekly availability (15h/wk) + blueprint draft without publishing plan -> CTA advances to "Review your suggested plan"
    $planService->saveAvailability($studentSetupId, 15.0, []);
    $toolRepo->saveState($studentSetupId, 'blueprint', 'default', [
        'assumptions'                => ['weekly_availability_hours' => 15.0],
        'proposed_tasks_next_7_days' => [
            ['id' => 'prop_1', 'title' => 'Laws of Motion Friction Drill', 'duration' => 60],
        ],
    ]);

    $setupVm2 = rhtRest('GET', '/refocus/home')['data'];
    rhtOk(
        ($setupVm2['state_card']['steps'][1]['status_label'] ?? '') === '15h / wk'
        && ($setupVm2['state_card']['steps'][2]['status_label'] ?? '') === 'Draft saved'
        && ($setupVm2['state_card']['primary_action']['label'] ?? '') === 'Review your suggested plan',
        'After saving 15h availability and draft plan, State C updates independent step badges and advances primary CTA to "Review your suggested plan"'
    );

    // 4b. Legacy chapter-only ratings (grades map without subtopic_grades) before & during future subtopic transition
    $studentLegacyId = rhtCreateFixtureUser('rht_legacy', 'student', $suffix, $createdUsers);
    update_user_meta($studentLegacyId, 'cnm_target_exam', 'JEE Main');
    update_user_meta($studentLegacyId, 'cnm_academic_class', '11');
    $entRepo->grantEntitlement($studentLegacyId, 'refocus', ['source' => 'rht_test', 'is_unlimited' => true]);
    update_user_meta($studentLegacyId, 'cnm_student_entitlements', ['REFOCUS']);

    $toolRepo->saveState($studentLegacyId, 'rank_snapshot', 'default', [
        'grades' => [
            $chapIdRotational => 'C',
            $chapIdKinematics => 'B',
        ],
    ]);

    wp_set_current_user($studentLegacyId);
    $legacyBeforeSubsVm = rhtRest('GET', '/refocus/home')['data'];
    rhtOk(
        ($legacyBeforeSubsVm['home_state'] ?? '') === RefocusHomeService::STATE_C_SETUP_IN_PROGRESS
        && ($legacyBeforeSubsVm['assessment_progress']['assessment_granularity'] ?? '') === 'chapter_legacy'
        && (int) ($legacyBeforeSubsVm['assessment_progress']['legacy_chapter_rated_chapters'] ?? -1) === 2
        && (int) ($legacyBeforeSubsVm['assessment_progress']['rated_subtopics_count'] ?? -1) === 0
        && ($legacyBeforeSubsVm['state_card']['focus_subject_label'] ?? '') === 'Physics chapters rated (chapter-level)'
        && str_contains((string) ($legacyBeforeSubsVm['state_card']['legacy_chapter_note'] ?? ''), '0 subtopics rated'),
        'Legacy chapter-only ratings are recognised as chapter-assessed (not unassessed State B) and explicitly report 0 subtopics rated'
    );

    // Transition: when required subtopics are introduced on those chapters while student still has only legacy chapter ratings
    $toolRepo->saveState($studentLegacyId, 'rank_snapshot', 'default', [
        'required_subtopics' => [
            $chapIdRotational => [
                ['id' => 'rot_moi', 'name' => 'Moment of Inertia'],
                ['id' => 'rot_ang', 'name' => 'Angular Momentum'],
            ],
        ],
        'grades' => [
            $chapIdRotational => 'C',
        ],
    ]);
    $legacyTransitionVm = rhtRest('GET', '/refocus/home')['data'];
    rhtOk(
        ($legacyTransitionVm['home_state'] ?? '') === RefocusHomeService::STATE_C_SETUP_IN_PROGRESS
        && (int) ($legacyTransitionVm['assessment_progress']['total_fully_rated_chapters'] ?? -1) === 0
        && (int) ($legacyTransitionVm['assessment_progress']['total_partially_rated_chapters'] ?? -1) === 1
        && (int) ($legacyTransitionVm['assessment_progress']['legacy_chapter_rated_chapters'] ?? -1) === 1
        && (int) ($legacyTransitionVm['assessment_progress']['rated_subtopics_count'] ?? -1) === 0
        && ($legacyTransitionVm['assessment_progress']['chapter_lookup_ratings']['rotational motion'] ?? '') === 'C',
        'During transition to required subtopics, legacy chapter-rated chapter becomes partially rated (0 subtopics rated, not unassessed, chapter rating preserved)'
    );

    // ----------------------------------------------------------------------
    // Section 5: Existing Plan Usable Despite Partial Assessment + States A, D, E
    // ----------------------------------------------------------------------
    echo "\n--- Section 5: Existing Plan Despite Partial Assessment & States A, D, E ---\n";
    $todayStr = '2026-10-29'; // Thursday (ISO week 2026-W44: Mon 2026-10-26 .. Sun 2026-11-01)
    $yesterdayStr = '2026-10-28';
    $tomorrowStr = '2026-10-30';

    // Seed partial ratings for $studentActiveId: '08 Rotational Motion' => 'C', '02 Motion in a Straight Line' => 'A'
    $toolRepo->saveState($studentActiveId, 'rank_snapshot', 'default', [
        'total_assessed' => 2,
        'grades'         => [
            $chapIdRotational => 'C',
            $chapIdKinematics => 'A',
        ],
    ]);

    // Seed an accessible RECONNECT lesson (linked to a practice lesson) AND an unentitled REINFORCE lesson
    $reconnectCourseId = $courseRepo->createCourse([
        'title'        => "RHT Reconnect Mechanics {$suffix}",
        'slug'         => "rht-reconnect-mech-{$suffix}",
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $reconnectCourseId;
    $recSecId = $courseRepo->createSection(['course_id' => $reconnectCourseId, 'title' => 'Rotation', 'sort_order' => 1]);

    $reinforceCourseId = $courseRepo->createCourse([
        'title'        => "RHT Reinforce Restricted {$suffix}",
        'slug'         => "rht-reinforce-rest-{$suffix}",
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
    ]);
    $createdCourses[] = (int) $reinforceCourseId;
    $reinfSecId = $courseRepo->createSection(['course_id' => $reinforceCourseId, 'title' => 'Practice', 'sort_order' => 1]);

    $practiceLessonId = $courseRepo->createLesson([
        'course_id'        => $reinforceCourseId,
        'section_id'       => $reinfSecId,
        'title'            => "Angular Momentum Practice Set {$suffix}",
        'media_reference'  => 'sample.mp4',
        'duration_seconds' => 1200,
        'status'           => 'published',
        'sort_order'       => 1,
    ]);

    $conceptLessonId = $courseRepo->createLesson([
        'course_id'                 => $reconnectCourseId,
        'section_id'                => $recSecId,
        'title'                     => "Moment of Inertia and Parallel-Axis Theorem Deep Dive {$suffix}",
        'media_reference'           => 'sample.mp4',
        'duration_seconds'          => 1500,
        'status'                    => 'published',
        'sort_order'                => 1,
        'linked_practice_lesson_id' => $practiceLessonId,
    ]);

    // 5a. State D: Overdue task yesterday + future task tomorrow, NOTHING scheduled today
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $yesterdayStr => [
                'blocks' => [
                    [
                        'id'       => 'tsk_overdue_1',
                        'title'    => 'Overdue Vectors Drill',
                        'subject'  => 'Physics',
                        'chapter'  => 'Vectors',
                        'duration' => 45,
                        'status'   => 'Not Started',
                    ],
                ],
            ],
            $tomorrowStr => [
                'blocks' => [
                    [
                        'id'       => 'tsk_future_1',
                        'title'    => 'Tomorrow Thermodynamics Reading',
                        'subject'  => 'Physics',
                        'chapter'  => 'Thermodynamics',
                        'duration' => 60,
                        'status'   => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);

    wp_set_current_user($studentActiveId);
    $stateDVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($stateDVm['home_state'] ?? '') === RefocusHomeService::STATE_D_NO_MISSION_TODAY,
        'Established student with partial ratings + existing plan enters State D (not forced back into State C setup)'
    );
    rhtOk(
        ($stateDVm['state_card']['heading'] ?? '') === 'No missions scheduled for today.'
        && $stateDVm['next_mission'] === null
        && (int) ($stateDVm['state_card']['overdue_count'] ?? 0) === 1,
        'State D states no missions scheduled today and does NOT manufacture a mission or auto-move overdue work'
    );

    // 5b. State A: Restricted REINFORCE lesson first in queue + Accessible RECONNECT lesson second in queue
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_restricted_reinf',
                        'title'     => "Restricted Reinforce Lesson {$suffix}",
                        'subject'   => 'Physics',
                        'chapter'   => 'Rotational Motion',
                        'task_type' => 'Practice',
                        'source'    => 'lesson',
                        'source_id' => $practiceLessonId, // Student lacks REINFORCE entitlement!
                        'duration'  => 30,
                        'status'    => 'Not Started',
                    ],
                    [
                        'id'                   => 'tsk_accessible_rec',
                        'title'                => "Moment of Inertia and Parallel-Axis Theorem Deep Dive {$suffix}",
                        'subject'              => 'Physics',
                        'chapter'              => 'Rotational Motion',
                        'task_type'            => 'Concept Lesson',
                        'source'               => 'lesson',
                        'source_id'            => $conceptLessonId, // Student has RECONNECT entitlement!
                        'duration'             => 35,
                        'completion_criterion' => 'Watch the derivation and complete the 5-question check.',
                        'status'               => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);

    $stateAVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    $nm = $stateAVm['next_mission'];
    $pe = $stateAVm['priority_explanation'];

    rhtOk(($stateAVm['home_state'] ?? '') === RefocusHomeService::STATE_A_TODAY_ACTIVE, 'Today with incomplete tasks enters State A');
    rhtOk(
        ($nm['task_id'] ?? '') === 'tsk_accessible_rec'
        && ($nm['primary_action']['label'] ?? '') === 'Open lesson'
        && str_contains((string) ($nm['primary_action']['url'] ?? ''), '/dashboard/courses/lesson/' . $conceptLessonId)
        && str_contains((string) ($nm['primary_action']['url'] ?? ''), 'return_to=refocus_home')
        && str_contains((string) ($nm['primary_action']['url'] ?? ''), 'task_id=tsk_accessible_rec'),
        'State A skips unentitled lesson, selects accessible RECONNECT lesson, and preserves return_to=refocus_home & task_id context'
    );
    rhtOk(
        ($nm['secondary_action']['label'] ?? '') === 'Study in a Focus Block'
        && str_contains((string) ($nm['secondary_action']['url'] ?? ''), 'focus_task_id=tsk_accessible_rec'),
        'Lesson-backed mission secondary action is "Study in a Focus Block" passing canonical focus_task_id'
    );
    rhtOk(
        ($nm['duration_label'] ?? '') === '35 min planned'
        && ($nm['completion_criterion'] ?? '') === 'Watch the derivation and complete the 5-question check.'
        && ($nm['view_today_missions']['label'] ?? '') === "View today's missions",
        'Next mission displays planned duration, explicit completion condition, and quiet "View today\'s missions" link'
    );
    rhtOk(
        ($pe['headline'] ?? '') === 'Concept needs work · Your rating: C'
        && count($pe['supporting_lines'] ?? []) === 1
        && str_contains((string) ($pe['supporting_lines'][0] ?? ''), 'Angular Momentum Practice Set')
        && !str_contains((string) ($pe['headline'] ?? ''), 'Historical')
        && !str_contains((string) ($pe['supporting_lines'][0] ?? ''), '6.00%')
        && !str_contains((string) ($pe['supporting_lines'][0] ?? ''), 'Historical')
        && ($pe['weightage_disclosure']['is_planning_assumption'] ?? false) === true
        && ($pe['weightage_disclosure']['is_historical_fact'] ?? true) === false
        && array_key_exists('covered_years', $pe['weightage_disclosure'] ?? [])
        && $pe['weightage_disclosure']['covered_years'] === null
        && array_key_exists('historical_source', $pe['weightage_disclosure'] ?? [])
        && $pe['weightage_disclosure']['historical_source'] === null
        && str_contains((string) ($pe['weightage_disclosure']['citation'] ?? ''), 'Planning model assumption')
        && ($nm['subject_key'] ?? '') === 'physics',
        'Priority explanation keeps 1 clear reason + 1 brief linked-lesson sentence, omits unsupported numeric weightage from Home summary, and labels v2025.1 as a planning model assumption in disclosure'
    );

    // 5b-2. Rating B exact copy ("Advanced practice needed · Your rating: B") + Weightage-only mission omission
    $chapIdLawsOfMotion = md5('Class 11_Physics_04 Laws of Motion and Friction');
    $toolRepo->saveState($studentActiveId, 'rank_snapshot', 'default', [
        'total_assessed' => 3,
        'grades'         => [
            $chapIdRotational   => 'C',
            $chapIdKinematics   => 'A',
            $chapIdLawsOfMotion => 'B',
        ],
    ]);
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_rating_b_lom',
                        'title'     => 'Laws of Motion & Friction Multi-Block Application Set',
                        'subject'   => 'Physics',
                        'chapter'   => 'Laws of Motion and Friction',
                        'task_type' => 'Practice',
                        'source'    => 'planner',
                        'duration'  => 45,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $ratingBVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($ratingBVm['priority_explanation']['headline'] ?? '') === 'Advanced practice needed · Your rating: B'
        && count($ratingBVm['priority_explanation']['supporting_lines'] ?? []) <= 1
        && !str_contains(implode(' ', $ratingBVm['priority_explanation']['supporting_lines'] ?? []), '%'),
        'Rating B mission uses exact headline "Advanced practice needed · Your rating: B" with at most 1 brief supporting sentence and no numeric weightage in summary'
    );

    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_weightage_only_unrated',
                        'title'     => 'Thermodynamics First Law Reading',
                        'subject'   => 'Physics',
                        'chapter'   => 'Thermodynamics', // Unrated chapter present in ChapterWeightageData
                        'task_type' => 'Study',
                        'source'    => 'planner',
                        'duration'  => 40,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $weightageOnlyVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        $weightageOnlyVm['priority_explanation'] === null,
        'Unrated chapter with only an internal ChapterWeightageData lookup does NOT manufacture a weightage-only Priority card'
    );

    // 5c. Only an unentitled lesson scheduled today -> must NOT label primary action "Open lesson"
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_only_restricted',
                        'title'     => "Restricted Reinforce Only {$suffix}",
                        'subject'   => 'Physics',
                        'chapter'   => 'Rotational Motion',
                        'source'    => 'lesson',
                        'source_id' => $practiceLessonId,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $restrictedOnlyVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($restrictedOnlyVm['next_mission']['primary_action']['label'] ?? '') !== 'Open lesson'
        && !empty($restrictedOnlyVm['next_mission']['access_notice'])
        && $restrictedOnlyVm['next_mission']['has_duration'] === false
        && $restrictedOnlyVm['next_mission']['has_completion_cond'] === false,
        'Inaccessible lesson never displays "Open lesson" or invents course access, and missing duration/criterion are omitted without fake defaults'
    );

    // 5d. External study task + separate test-vs-rating disagreement (student rated Motion in a Straight Line 'A', recorded test = 35%)
    $wpdb->insert("{$p}cnm_test_scores", [
        'student_id'       => $studentActiveId,
        'test_name_custom' => "Motion in a Straight Line Unit Test {$suffix}",
        'test_scope'       => 'Motion in a Straight Line',
        'score_obtained'   => 35.00,
        'max_marks'        => 100.00,
        'score_percentage' => 35.00,
        'attempt_date'     => $yesterdayStr,
    ]);
    $createdScoreIds[] = (int) $wpdb->insert_id;

    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_external_kin',
                        'title'     => 'HC Verma Straight-Line Motion Selected Problems 25-40',
                        'subject'   => 'Physics',
                        'chapter'   => 'Motion in a Straight Line',
                        'task_type' => 'External Study',
                        'source'    => 'external',
                        'duration'  => 50,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $extVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($extVm['next_mission']['primary_action']['label'] ?? '') === 'Study in a Focus Block'
        && ($extVm['next_mission']['primary_action']['label'] ?? '') !== 'Open lesson',
        'External-study task uses "Study in a Focus Block" and is NOT labeled "Open lesson"'
    );
    rhtOk(
        ($extVm['priority_explanation']['student_rating'] ?? '') === 'A'
        && str_contains((string) ($extVm['priority_explanation']['headline'] ?? ''), 'Your rating: A')
        && str_contains((string) ($extVm['priority_explanation']['disagreement_notice'] ?? ''), '35%'),
        'Test score disagreement (35% vs student rating A) is flagged as separate evidence without overwriting student rating A'
    );

    // 5e. Manually selected/ordered task states manual selection plainly
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'               => 'tsk_manual_sel',
                        'title'            => 'Solve Coaching Sheet Set B',
                        'subject'          => 'General',
                        'chapter'          => '',
                        'task_type'        => 'External Study',
                        'source'           => 'manual',
                        'manual_selection' => true,
                        'duration'         => 40,
                        'status'           => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $manualVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($manualVm['priority_explanation']['tag'] ?? '') === 'Your selection'
        && str_contains((string) ($manualVm['priority_explanation']['headline'] ?? ''), 'Manually scheduled by you'),
        'Manually selected mission plainly states manual selection in Priority Explanation'
    );

    // 5f. Unsupported priority reason -> omit priority_explanation card completely (null)
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'        => 'tsk_unrated_misc',
                        'title'     => 'Organize Formula Binder',
                        'subject'   => 'General',
                        'chapter'   => '',
                        'task_type' => 'Revision Notes',
                        'source'    => 'planner',
                        'duration'  => 20,
                        'status'    => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $noReasonVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        $noReasonVm['priority_explanation'] === null,
        'Priority explanation card is omitted completely (null) when no real data reason supports it'
    );

    // 5g. State E: All today's missions completed
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $todayStr => [
                'blocks' => [
                    [
                        'id'              => 'tsk_done_1',
                        'title'           => 'Completed Rotational Kinematics Block',
                        'subject'         => 'Physics',
                        'duration'        => 45,
                        'status'          => 'Completed',
                        'is_completed'    => true,
                        'completion_note' => 'Solved all 10 problems',
                    ],
                ],
            ],
        ],
    ]);
    $stateEVm = rhtRest('GET', '/refocus/home', ['date' => $todayStr])['data'];
    rhtOk(
        ($stateEVm['home_state'] ?? '') === RefocusHomeService::STATE_E_TODAY_COMPLETED
        && $stateEVm['next_mission'] === null
        && str_contains((string) ($stateEVm['state_card']['self_reported_note'] ?? ''), 'self-reported'),
        'State E acknowledges self-reported completion and does not auto-add extra work'
    );

    // ----------------------------------------------------------------------
    // Section 6: Weekly Summary Edge Cases & Daily Missions Agreement
    // ----------------------------------------------------------------------
    echo "\n--- Section 6: Weekly Summary (Missing Availability, Overload, Untimed Tasks & Daily Missions Parity) ---\n";
    // 6a. Availability NOT set + 1 timed task (75m) + 1 untimed task + 1 cancelled task + 1 duplicate ID
    $liveToday = wp_date('Y-m-d');
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'planner' => [
            $liveToday => [
                'blocks' => [
                    [
                        'id'       => 'tsk_parity_1',
                        'title'    => 'Electrostatics Gauss Law',
                        'subject'  => 'Physics',
                        'duration' => 75,
                        'status'   => 'Not Started',
                    ],
                    [
                        'id'       => 'tsk_parity_1', // Duplicate canonical ID must NOT be double-counted!
                        'title'    => 'Electrostatics Gauss Law Duplicate Ref',
                        'subject'  => 'Physics',
                        'duration' => 75,
                        'status'   => 'Not Started',
                    ],
                    [
                        'id'      => 'tsk_parity_untimed',
                        'title'   => 'Quick NCERT Diagram Check',
                        'subject' => 'Chemistry',
                        // duration intentionally omitted!
                        'status'  => 'Not Started',
                    ],
                    [
                        'id'       => 'tsk_parity_cancelled',
                        'title'    => 'Cancelled Evening Drill',
                        'subject'  => 'Mathematics',
                        'duration' => 90,
                        'status'   => 'Cancelled',
                    ],
                ],
            ],
        ],
    ]);

    $parityVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    $wsNoAvail = $parityVm['weekly_summary'];

    rhtOk(($wsNoAvail['bar_label'] ?? '') === 'Time allocated', 'Weekly summary capacity bar is labeled exact: "Time allocated"');
    rhtOk(
        ($wsNoAvail['mode'] ?? '') === 'availability_not_set'
        && $wsNoAvail['available_minutes'] === null
        && (int) $wsNoAvail['planned_minutes'] === 75
        && (int) $wsNoAvail['missing_duration_tasks'] === 1
        && (int) $wsNoAvail['today_missions_count'] === 2
        && (int) $wsNoAvail['today_planned_minutes'] === 75,
        'Weekly summary handles unset availability, excludes cancelled tasks, deduplicates canonical task IDs, and reports untimed tasks honestly'
    );

    // Render `templates/dashboard/refocus/daily-missions.php` in isolated buffer and verify Today count & minutes agree 100%!
    $dtoStub = (object) ['studentId' => $studentActiveId];
    ob_start();
    $dto = $dtoStub;
    include dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php';
    $dailyMissionsHtml = (string) ob_get_clean();

    rhtOk(
        $totalMissions === (int) $wsNoAvail['today_missions_count']
        && $todayPlannedMins === (int) $wsNoAvail['today_planned_minutes']
        && str_contains($dailyMissionsHtml, '0 / 2 Missions')
        && str_contains($dailyMissionsHtml, 'Duration not set'),
        'REFOCUS Home Today mission count (2) and planned minutes (75) agree 100% with Daily Missions template'
    );

    // 6b. Overloaded week (18h = 1080m planned vs 15h = 900m available -> +3h / 180m excess, 120% > 100%)
    $refDt = new DateTimeImmutable($liveToday, new DateTimeZone('Asia/Kolkata'));
    $monStr = $refDt->setISODate((int) $refDt->format('o'), (int) $refDt->format('W'), 1)->format('Y-m-d');
    $tueStr = $refDt->setISODate((int) $refDt->format('o'), (int) $refDt->format('W'), 2)->format('Y-m-d');
    $wedStr = $refDt->setISODate((int) $refDt->format('o'), (int) $refDt->format('W'), 3)->format('Y-m-d');

    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 15.0],
        'planner'     => [
            $monStr => ['blocks' => [['id' => 'ov_1', 'title' => 'Block 1', 'subject' => 'Physics', 'duration' => 360, 'status' => 'Completed', 'is_completed' => true]]],
            $tueStr => ['blocks' => [['id' => 'ov_2', 'title' => 'Block 2', 'subject' => 'Chemistry', 'duration' => 360, 'status' => 'Not Started']]],
            $wedStr => ['blocks' => [['id' => 'ov_3', 'title' => 'Block 3', 'subject' => 'Mathematics', 'duration' => 360, 'status' => 'Not Started']]],
        ],
    ]);

    $overloadVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    $wsOver = $overloadVm['weekly_summary'];
    rhtOk(
        !empty($wsOver['is_overloaded'])
        && (int) $wsOver['planned_minutes'] === 1080
        && (int) $wsOver['available_minutes'] === 900
        && (int) $wsOver['excess_minutes'] === 180
        && (float) $wsOver['allocation_pct'] === 120.0
        && (float) $wsOver['overflow_bar_pct'] > 0.0
        && str_contains((string) ($wsOver['excess_label'] ?? ''), '+3h'),
        'Overloaded week (18h planned / 15h available) reports +3h (180m) excess and 120% allocation without hiding excess at 100%'
    );

    // 6c. Zero available time (0h available with 60m planned)
    rhtSavePlanner($toolRepo, $studentActiveId, [
        'assumptions' => ['weekly_availability_hours' => 0],
        'planner'     => [
            $monStr => ['blocks' => [['id' => 'zero_1', 'title' => 'Zero Cap Task', 'subject' => 'Physics', 'duration' => 60, 'status' => 'Not Started']]],
        ],
    ]);
    $zeroAvailVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    rhtOk(
        (int) ($zeroAvailVm['weekly_summary']['available_minutes'] ?? -1) === 0
        && !empty($zeroAvailVm['weekly_summary']['is_overloaded'])
        && (int) ($zeroAvailVm['weekly_summary']['excess_minutes'] ?? 0) === 60,
        'Zero weekly availability (0h) with scheduled tasks is handled cleanly without division-by-zero'
    );

    // ----------------------------------------------------------------------
    // Section 7: Guidance (Strategy Session vs Mentor Feedback + Parent Privacy) & Momentum
    // ----------------------------------------------------------------------
    echo "\n--- Section 7: Guidance, Parent Privacy Isolation & Read-Only Momentum ---\n";
    // 7a. Seed a published REFOCUS live strategy session (`program_slug = 'refocus'`) with real 45-min duration
    $sessRow = $liveSessRepo->createSession([
        'title'           => "How to Plan Around Weak Physics Chapters {$suffix}",
        'description'     => 'Weekly capacity allocation and weak-topic sequencing.',
        'program_slug'    => 'refocus',
        'session_type'    => 'strategy',
        'tutor_id'        => $mentorAssignedId,
        'tutor_name'      => "Mentor Kavita {$suffix}",
        'start_time'      => gmdate('Y-m-d H:i:s', time() + 86400),
        'end_time'        => gmdate('Y-m-d H:i:s', time() + 86400 + 2700), // 45 mins
        'timezone'        => 'Asia/Kolkata',
        'status'          => 'scheduled',
        'meeting_link'    => 'https://zoom.example.test/secret-room-should-never-leak',
        'created_by'      => $adminId,
    ]);
    $createdLiveSessionIds[] = (int) ($sessRow['id'] ?? 0);

    wp_set_current_user($studentActiveId);
    $stratVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    $revImpItemsLiveOnly = $stratVm['navigation']['groups'][2]['items'] ?? [];
    $stratNavLiveOnly = null;
    foreach ($revImpItemsLiveOnly as $navIt) {
        if (($navIt['key'] ?? '') === 'strategy_sessions') {
            $stratNavLiveOnly = $navIt;
        }
    }
    rhtOk(
        ($stratVm['guidance']['kind'] ?? '') === 'live_strategy_session'
        && ($stratVm['guidance']['eyebrow'] ?? '') === 'LIVE STRATEGY WEBINAR'
        && ($stratVm['guidance']['title'] ?? '') === "How to Plan Around Weak Physics Chapters {$suffix}"
        && str_contains((string) ($stratVm['guidance']['meta_line'] ?? ''), 'Scheduled live webinar')
        && (int) ($stratVm['guidance']['duration_minutes'] ?? 0) === 45
        && ($stratVm['guidance']['action']['label'] ?? '') === 'View live webinar schedule'
        && ($stratNavLiveOnly['label'] ?? '') === 'Strategy Sessions'
        && ($stratNavLiveOnly['url'] ?? '') === site_url('/dashboard/refocus/strategy-sessions')
        && ($stratNavLiveOnly['accessible'] ?? false) === true
        && !str_contains(wp_json_encode($stratVm['guidance']), 'secret-room-should-never-leak'),
        'Scheduled REFOCUS live webinar is explicitly labeled as a live webinar (never a recorded lesson catalogue) with zero meeting-URL leakage while navigation links directly to Strategy Sessions tool'
    );

    // 7a-2. Seed a published taught REFOCUS strategy lesson (with duration_seconds = 0 to prove zero fabricated duration)
    //       and verify Guidance opens the taught lesson while Navigation preserves canonical Strategy Sessions!
    $refocusStrategyCourseId = $courseRepo->createCourse([
        'title'           => "RHT Refocus Strategy Foundations {$suffix}",
        'slug'            => "rht-refocus-strategy-{$suffix}",
        'product_code'    => 'refocus',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_by'      => $adminId,
    ]);
    $createdCourses[] = (int) $refocusStrategyCourseId;
    update_user_meta($studentActiveId, 'cnm_test_refocus_course_id', (int) $refocusStrategyCourseId);
    $refStratSecId = $courseRepo->createSection(['course_id' => $refocusStrategyCourseId, 'title' => 'Planning Frameworks', 'sort_order' => 1]);
    $refStratLessonId = $courseRepo->createLesson([
        'course_id'        => $refocusStrategyCourseId,
        'section_id'       => $refStratSecId,
        'title'            => "Sequencing Weak C-Rated Chapters Without Overloading Your Week {$suffix}",
        'description'      => 'Recorded strategy framework for weekly capacity allocation.',
        'media_reference'  => 'sample.mp4',
        'duration_seconds' => 0, // Intentionally 0 to verify duration is omitted rather than fabricated
        'status'           => 'published',
        'sort_order'       => 1,
    ]);

    $bothStratVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    $bothNavLabels = array_column($bothStratVm['navigation']['groups'][2]['items'] ?? [], 'label');
    rhtOk(
        ($bothStratVm['guidance']['kind'] ?? '') === 'strategy_lesson'
        && ($bothStratVm['guidance']['eyebrow'] ?? '') === 'STRATEGY LESSON'
        && array_key_exists('duration_minutes', $bothStratVm['guidance'] ?? [])
        && $bothStratVm['guidance']['duration_minutes'] === null
        && ($bothStratVm['guidance']['action']['label'] ?? '') === 'Open strategy lesson'
        && str_contains((string) ($bothStratVm['guidance']['action']['url'] ?? ''), '/dashboard/courses/lesson/' . $refStratLessonId)
        && in_array('Strategy Sessions', $bothNavLabels, true),
        'When both taught REFOCUS strategy lessons and live webinars exist, Home guidance opens the lesson without fabricating duration while navigation links directly to Strategy Sessions tool'
    );

    // 7a-3. Mock Autopsy & Underlying Test Evidence Access Policy (REFOCUS-only student WITHOUT RISE entitlement)
    $authzService = $container->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
    $prodMiddleware = $container->make(\CNM\Dashboard\Routing\Middleware\ProductAccessMiddleware::class);
    rhtOk(
        $authzService->hasStudentProductAccess($studentActiveId, 'refocus') === true
        && $authzService->hasStudentProductAccess($studentActiveId, 'rise') === false
        && $prodMiddleware->handle([], ['rise,refocus']) === true,
        'REFOCUS-only student has zero RISE entitlement yet passes ProductAccessMiddleware(:rise,refocus) for underlying test-evidence pages'
    );

    $otherScoreRes = $wpdb->insert("{$p}cnm_test_scores", [
        'student_id'       => $studentOtherId,
        'test_name_custom' => "Other Student Private Mock {$suffix}",
        'test_scope'       => 'Electrostatics',
        'score_obtained'   => 180.00,
        'max_marks'        => 300.00,
        'score_percentage' => 60.00,
        'attempt_date'     => $yesterdayStr,
    ]);
    $otherStudentScoreId = (int) $wpdb->insert_id;
    $createdScoreIds[] = $otherStudentScoreId;

    $ownScoreId = (int) ($createdScoreIds[0] ?? 0);
    $autopsyListRes = rhtRest('GET', '/mock-autopsy/tests');
    $autopsyOwnDetailRes = rhtRest('GET', '/mock-autopsy/detail', ['score_id' => $ownScoreId]);
    $autopsyOtherDetailRes = rhtRest('GET', '/mock-autopsy/detail', ['score_id' => $otherStudentScoreId]);
    $ownTestDetailRes = rhtRest('GET', '/tests/' . $ownScoreId);
    $otherTestDetailRes = rhtRest('GET', '/tests/' . $otherStudentScoreId);
    $riseReadinessRes = rhtRest('GET', '/tools/state', ['tool_type' => 'exam_readiness']);
    $riseBrainDumpRes = rhtRest('GET', '/tools/state', ['tool_type' => 'brain_dump']);

    rhtOk(
        $autopsyListRes['status'] === 200
        && $autopsyOwnDetailRes['status'] === 200
        && $ownTestDetailRes['status'] === 200,
        'REFOCUS-only student can access Mock Autopsy and their own underlying test evidence without purchasing RISE'
    );
    rhtOk(
        in_array($autopsyOtherDetailRes['status'], [403, 404], true)
        && $otherTestDetailRes['status'] === 403
        && $riseReadinessRes['status'] === 403
        && $riseBrainDumpRes['status'] === 403,
        'Mock Autopsy and TestController enforce strict student ownership over test evidence and keep genuinely RISE-specific features (exam_readiness, brain_dump) gated to RISE (403)'
    );

    // 7b. Share weekly review & submit authorised mentor feedback -> Guidance upgrades to mentor_feedback for student,
    //     but linked parent MUST NOT receive private mentor feedback!
    $activeWeekKey = sprintf('%04d-W%02d', (int) $refDt->format('o'), (int) $refDt->format('W'));
    $shareRes = $mentorService->shareWeeklyReview($studentActiveId, $activeWeekKey, [
        'what_worked'     => 'Morning Physics problem blocks worked well.',
        'what_got_in_way' => 'Late-evening fatigue.',
        'adjustments'     => ['Move rotational practice before 8 PM'],
        'mentor_question' => 'Should I prioritize MOI before torque problems?',
    ], "rht_share_{$suffix}");
    $sharedReviewId = (int) ($shareRes['shared_review']['id'] ?? 0);

    $mentorService->submitFeedback($mentorAssignedId, $sharedReviewId, [
        'feedback_text'    => "Private mentor note {$suffix}: Complete MOI parallel-axis examples before attempting mixed torque PYQs.",
        'suggested_action' => [
            'title'                => "MOI Parallel-Axis Focus Drill {$suffix}",
            'subject'              => 'Physics',
            'duration'             => 40,
            'completion_criterion' => 'Solve 6 parallel-axis theorem problems independently.',
        ],
    ], "rht_fb_{$suffix}");

    wp_set_current_user($studentActiveId);
    $mentorGuidVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    rhtOk(
        ($mentorGuidVm['guidance']['kind'] ?? '') === 'mentor_feedback'
        && str_contains((string) ($mentorGuidVm['guidance']['description'] ?? ''), "Private mentor note {$suffix}"),
        'Student receives authorised mentor feedback in Guidance card'
    );

    // Linked parent calling GET /refocus/home -> 200 OK, private mentor feedback & completion notes strictly excluded!
    wp_set_current_user($parentLinkedId);
    $parentRes = rhtRest('GET', '/refocus/home', ['target_student_id' => $studentActiveId, 'date' => $liveToday]);
    $parentJson = wp_json_encode($parentRes['data']);
    rhtOk(
        $parentRes['status'] === 200
        && !empty($parentRes['data']['student']['is_parent_view'])
        && ($parentRes['data']['guidance']['kind'] ?? '') !== 'mentor_feedback'
        && !str_contains($parentJson, "Private mentor note {$suffix}"),
        'Linked parent view strips private mentor feedback and mentor header completely'
    );

    // 7c. Momentum: Seed 2 consecutive meaningful study days ( >= 15 min Focus Blocks ) + Assessed vs Self-reported Win Vault rows
    $focusTable = $wpdb->prefix . 'cnm_focus_sessions';
    $yestForLive = (new DateTimeImmutable($liveToday, new DateTimeZone('Asia/Kolkata')))->modify('-1 day')->format('Y-m-d');
    foreach ([$yestForLive, $liveToday] as $fDate) {
        $wpdb->insert($focusTable, [
            'student_id'               => $studentActiveId,
            'planned_duration_seconds' => 1800,
            'duration_seconds'         => 1500, // 25 mins >= 15m threshold
            'completion_status'        => 'completed',
            'objective'                => 'Rotational Mechanics Deep Work',
            'started_at'               => $fDate . ' 09:00:00',
            'completed_at'             => $fDate . ' 09:25:00',
        ]);
        $createdFocusSessionIds[] = (int) $wpdb->insert_id;
    }

    // Seed an assessed win in wp_cnm_win_vault
    $wpdb->insert("{$p}cnm_win_vault", [
        'student_id'   => $studentActiveId,
        'event_key'    => "rht_win_assessed_{$suffix}",
        'source_tool'  => 'practice_mastery',
        'source_event' => 'checkpoint_passed',
        'win_type'     => 'checkpoint_mastery',
        'title'        => "Passed Rotational Equilibrium Checkpoint {$suffix}",
        'description'  => 'Independent score 80%',
        'category'     => 'Academic',
        'metric_value' => '80%',
        'created_at'   => $liveToday . ' 10:00:00',
    ]);
    $createdWinIds[] = (int) $wpdb->insert_id;

    $expectedDates = $studyService->getMeaningfulStudyDays($studentActiveId);
    wp_set_current_user($studentActiveId);
    $momVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];

    rhtOk(
        in_array($liveToday, $expectedDates, true)
        && in_array($yestForLive, $expectedDates, true)
        && (int) ($momVm['momentum']['streak_days'] ?? 0) === 2
        && ($momVm['momentum']['streak_label'] ?? '') === '2 meaningful study days in a row',
        'Momentum streak reuses StudyActivityService meaningful-study-day policy (2 meaningful study days in a row)'
    );
    rhtOk(
        ($momVm['momentum']['recent_win']['title'] ?? '') === "Passed Rotational Equilibrium Checkpoint {$suffix}"
        && ($momVm['momentum']['recent_win']['evidence_kind'] ?? '') === 'assessed'
        && ($momVm['momentum']['recent_win']['evidence_label'] ?? '') === 'Assessed',
        'Momentum displays recent Win Vault record and classifies checkpoint mastery as "Assessed"'
    );

    // Seed a newer self-reported manual win and verify provenance flips to "Self-reported"
    $wpdb->insert("{$p}cnm_win_vault", [
        'student_id'   => $studentActiveId,
        'event_key'    => "rht_win_self_{$suffix}",
        'source_tool'  => 'manual',
        'source_event' => 'student_logged',
        'win_type'     => 'custom_win',
        'title'        => "Finished Formula Notebook {$suffix}",
        'description'  => 'Student logged win',
        'category'     => 'Consistency',
        'metric_value' => '1',
        'created_at'   => $liveToday . ' 11:30:00',
    ]);
    $createdWinIds[] = (int) $wpdb->insert_id;

    $momSelfVm = rhtRest('GET', '/refocus/home', ['date' => $liveToday])['data'];
    rhtOk(
        ($momSelfVm['momentum']['recent_win']['title'] ?? '') === "Finished Formula Notebook {$suffix}"
        && ($momSelfVm['momentum']['recent_win']['evidence_kind'] ?? '') === 'self_reported'
        && ($momSelfVm['momentum']['recent_win']['evidence_label'] ?? '') === 'Self-reported',
        'Momentum distinguishes self-reported Win Vault entries ("Self-reported") from assessed achievements'
    );

    // ----------------------------------------------------------------------
    // Section 8: Unavailable Data Source vs Empty State & Bounded Recovery
    // ----------------------------------------------------------------------
    echo "\n--- Section 8: Data Request Failure & Recovery ---\n";
    set_transient('cnm_test_rh_fail_' . $studentActiveId, [
        'remaining' => 1,
        'source'    => 'power_planner',
        'message'   => 'Simulated temporary planner database read timeout.',
    ], 60);

    wp_set_current_user($studentActiveId);
    $failRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $failData = $failRes['data'];
    $failJson = wp_json_encode($failData);

    rhtOk(
        $failRes['status'] === 503
        && ($failData['status'] ?? '') === 'unavailable'
        && ($failData['home_state'] ?? '') === RefocusHomeService::STATE_UNAVAILABLE
        && !empty($failData['retryable']),
        'Simulated core source failure returns HTTP 503 with home_state = state_unavailable and retryable = true'
    );
    rhtOk(
        !str_contains($failJson, 'No plan yet')
        && !str_contains($failJson, 'Welcome to REFOCUS')
        && !str_contains($failJson, '0 meaningful study days'),
        'Failed request never masquerades as "No plan yet", "Welcome to REFOCUS", or "0 study days"'
    );

    /**
     * Genuine Query-Boundary Failure Injection Harness for REFOCUS Home.
     *
     * Intercepts targeted database queries at the query boundary via WordPress's authoritative `query` filter:
     * - Returns natural failure-shaped result (NULL for get_var/get_row, empty array for get_results).
     * - Populates $wpdb->last_error via native MySQL syntax error carrying a distinctive diagnostic token.
     * - Allows the real Home service query-checking code to detect the error.
     * - Records/asserts that the intended query was actually reached.
     */
    class CnmRefocusHomeQueryHarness
    {
        /** @var array<int, string> */
        public array $recordedQueries = [];

        /** @var array<string, array{matcher: callable, token: string, remaining: int, hit_count: int}> */
        public array $rules = [];

        public function __construct()
        {
            add_filter('query', [$this, 'filterQuery'], 9999);
        }

        public function arm(string $ruleName, callable $matcher, string $diagnosticToken, int $limit = 1): void
        {
            $this->rules[$ruleName] = [
                'matcher'   => $matcher,
                'token'     => $diagnosticToken,
                'remaining' => $limit,
                'hit_count' => 0,
            ];
        }

        public function filterQuery(string $query): string
        {
            $this->recordedQueries[] = $query;
            foreach ($this->rules as $name => &$rule) {
                if ($rule['remaining'] > 0 && ($rule['matcher'])($query)) {
                    $rule['remaining']--;
                    $rule['hit_count']++;
                    return "SELECT ***SYNTAX_ERROR_FAULT_INJECTED_{$rule['token']}***";
                }
            }
            unset($rule);
            return $query;
        }

        public function wasQueryReached(string $ruleName): bool
        {
            return ($this->rules[$ruleName]['hit_count'] ?? 0) > 0;
        }

        public function clear(): void
        {
            $this->rules = [];
            $this->recordedQueries = [];
        }

        public function teardown(): void
        {
            remove_filter('query', [$this, 'filterQuery'], 9999);
            $this->clear();
        }
    }

    $wpdb->suppress_errors(true);
    $queryHarness = new CnmRefocusHomeQueryHarness();

    // 1. Taxonomy/schema inspection failure (SHOW TABLES LIKE query boundary error)
    $schemaSecret = 'DIAG_FAULT_SCHEMA_SECRET_TOKEN_' . $suffix;
    $queryHarness->arm(
        'taxonomy_schema',
        static fn(string $q) => stripos($q, 'SHOW TABLES') !== false && stripos($q, 'academic') !== false,
        $schemaSecret,
        1
    );

    $taxSchemaFailRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $taxSchemaData = $taxSchemaFailRes['data'];
    $taxSchemaJson = wp_json_encode($taxSchemaData);
    $taxSchemaReached = $queryHarness->wasQueryReached('taxonomy_schema');
    $queryHarness->clear();

    rhtOk(
        $taxSchemaReached
        && $taxSchemaFailRes['status'] === 503
        && ($taxSchemaData['status'] ?? '') === 'unavailable'
        && ($taxSchemaData['home_state'] ?? '') === RefocusHomeService::STATE_UNAVAILABLE
        && !empty($taxSchemaData['retryable'])
        && ($taxSchemaData['source_status']['rank_snapshot']['status'] ?? '') === 'unavailable'
        && ($taxSchemaData['source_status']['rank_snapshot']['error'] ?? '') === 'Academic taxonomy is temporarily unavailable.'
        && ($taxSchemaData['failed_sources']['rank_snapshot'] ?? '') === 'Academic taxonomy is temporarily unavailable.'
        && !str_contains($taxSchemaJson, $schemaSecret),
        'Taxonomy/schema inspection query failure returns HTTP 503 STATE_UNAVAILABLE with sanitized generic error (secret diagnostic string suppressed from client response)'
    );

    // 2. Taxonomy SELECT failure with existing saved ratings (genuine SELECT query-boundary failure)
    $ratingsBeforeFail = $toolRepo->getCurrentState($studentActiveId, 'rank_snapshot', 'default');
    $selectSecret = 'DIAG_FAULT_SELECT_SECRET_TOKEN_' . $suffix;
    $queryHarness->arm(
        'taxonomy_select',
        static fn(string $q) => (stripos($q, 'cnm_academic_sub_topics') !== false || stripos($q, 'cnm_academic_topics') !== false)
            && stripos($q, 'SELECT') !== false
            && stripos($q, 'SHOW TABLES') === false
            && stripos($q, 'COLUMNS') === false,
        $selectSecret,
        1
    );

    $taxSelectFailRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $taxSelectData = $taxSelectFailRes['data'];
    $taxSelectJson = wp_json_encode($taxSelectData);
    $taxSelectReached = $queryHarness->wasQueryReached('taxonomy_select');
    $ratingsAfterFail = $toolRepo->getCurrentState($studentActiveId, 'rank_snapshot', 'default');
    $queryHarness->clear();

    rhtOk(
        $taxSelectReached
        && $taxSelectFailRes['status'] === 503
        && ($taxSelectData['status'] ?? '') === 'unavailable'
        && ($taxSelectData['home_state'] ?? '') === RefocusHomeService::STATE_UNAVAILABLE
        && !empty($taxSelectData['retryable'])
        && ($taxSelectData['source_status']['rank_snapshot']['status'] ?? '') === 'unavailable'
        && ($taxSelectData['source_status']['rank_snapshot']['error'] ?? '') === 'Academic taxonomy is temporarily unavailable.'
        && ($taxSelectData['failed_sources']['rank_snapshot'] ?? '') === 'Academic taxonomy is temporarily unavailable.'
        && $ratingsBeforeFail->data === $ratingsAfterFail->data
        && !str_contains($taxSelectJson, $selectSecret),
        'Taxonomy SELECT query failure with saved ratings returns HTTP 503 STATE_UNAVAILABLE without corrupting saved ratings (secret diagnostic string suppressed from client response)'
    );

    // 3. Guidance read failure (genuine query-boundary failure querying strategy courses/lessons)
    $guidanceSecret = 'DIAG_FAULT_GUIDANCE_SECRET_TOKEN_' . $suffix;
    $queryHarness->arm(
        'guidance',
        static fn(string $q) => (stripos($q, 'mentor_review_feedback') !== false || stripos($q, 'cnm_courses') !== false || stripos($q, 'cnm_course_lessons') !== false || stripos($q, 'cnm_live_sessions') !== false)
            && stripos($q, 'SELECT') !== false
            && stripos($q, 'SHOW TABLES') === false,
        $guidanceSecret,
        1
    );

    $guidanceFailRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $guidanceFailData = $guidanceFailRes['data'];
    $guidanceFailJson = wp_json_encode($guidanceFailData);
    $guidanceReached = $queryHarness->wasQueryReached('guidance');
    $queryHarness->clear();

    rhtOk(
        $guidanceReached
        && $guidanceFailRes['status'] === 200
        && ($guidanceFailData['status'] ?? '') === 'ok'
        && ($guidanceFailData['source_status']['guidance']['status'] ?? '') === 'unavailable'
        && ($guidanceFailData['guidance']['kind'] ?? '') === 'unavailable'
        && ($guidanceFailData['guidance']['title'] ?? '') === 'Guidance temporarily unavailable'
        && ($guidanceFailData['guidance']['title'] ?? '') !== "Strategy guidance isn't available yet."
        && !str_contains($guidanceFailJson, $guidanceSecret),
        'Guidance DB query failure returns HTTP 200 with guidance in unavailable state ("Guidance temporarily unavailable", NOT "Strategy guidance isn\'t available yet.")'
    );

    // 4. Win-history read failure (genuine query-boundary failure querying win_vault/streaks table)
    $winSecret = 'DIAG_FAULT_WIN_VAULT_SECRET_TOKEN_' . $suffix;
    $queryHarness->arm(
        'win_history',
        static fn(string $q) => (stripos($q, 'cnm_win_vault') !== false || stripos($q, 'cnm_streaks') !== false)
            && stripos($q, 'SELECT') !== false
            && stripos($q, 'SHOW TABLES') === false,
        $winSecret,
        1
    );

    $winFailRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $winFailData = $winFailRes['data'];
    $winFailJson = wp_json_encode($winFailData);
    $winReached = $queryHarness->wasQueryReached('win_history');
    $queryHarness->clear();

    rhtOk(
        $winReached
        && $winFailRes['status'] === 200
        && ($winFailData['status'] ?? '') === 'ok'
        && ($winFailData['source_status']['momentum']['status'] ?? '') === 'unavailable'
        && ($winFailData['momentum']['status'] ?? '') === 'unavailable'
        && ($winFailData['momentum']['empty_copy'] ?? '') === 'Consistency and win history are temporarily unavailable.'
        && ($winFailData['momentum']['empty_copy'] ?? '') !== 'Your wins and consistency will appear as you begin.'
        && !str_contains($winFailJson, $winSecret),
        'Win-history DB query failure returns HTTP 200 with momentum in unavailable state ("Consistency and win history are temporarily unavailable.", NOT "Your wins will appear")'
    );

    // 5. Successful empty results still behave normally
    // Cleanly remove disposable live session fixture so student has 0 guidance records and 0 wins/streaks
    if (!empty($createdLiveSessionIds)) {
        foreach ($createdLiveSessionIds as $lsid) {
            $wpdb->delete("{$p}cnm_live_sessions", ['id' => $lsid]);
        }
    }

    wp_set_current_user($studentFirstId);
    $emptyRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $emptyData = $emptyRes['data'];
    rhtOk(
        $emptyRes['status'] === 200
        && ($emptyData['status'] ?? '') === 'ok'
        && ($emptyData['source_status']['guidance']['status'] ?? '') === 'available'
        && ($emptyData['source_status']['momentum']['status'] ?? '') === 'available'
        && ($emptyData['guidance']['title'] ?? '') === "Strategy guidance isn't available yet."
        && ($emptyData['momentum']['empty_copy'] ?? '') === 'Your wins and consistency will appear as you begin.'
        && ($emptyData['momentum']['streak_days'] ?? null) === 0
        && ($emptyData['momentum']['recent_win'] ?? null) === null,
        'Successful empty results behave normally (guidance shows "Strategy guidance isn\'t available yet.", momentum shows "Your wins and consistency will appear as you begin.")'
    );

    // 6. Clean retry without writes or fabricated zeros
    wp_set_current_user($studentActiveId);
    $cleanRetryRes = rhtRest('GET', '/refocus/home', ['date' => $liveToday]);
    $cleanRetryData = $cleanRetryRes['data'];
    rhtOk(
        $cleanRetryRes['status'] === 200
        && ($cleanRetryData['status'] ?? '') === 'ok'
        && in_array($cleanRetryData['home_state'] ?? '', [RefocusHomeService::STATE_A_TODAY_ACTIVE, RefocusHomeService::STATE_D_NO_MISSION_TODAY], true)
        && (int) ($cleanRetryData['momentum']['streak_days'] ?? 0) === 2
        && ($cleanRetryData['momentum']['recent_win']['title'] ?? '') === "Finished Formula Notebook {$suffix}"
        && ($cleanRetryData['source_status']['power_planner']['status'] ?? '') === 'available'
        && ($cleanRetryData['source_status']['rank_snapshot']['status'] ?? '') === 'available'
        && ($cleanRetryData['source_status']['guidance']['status'] ?? '') === 'available'
        && ($cleanRetryData['source_status']['momentum']['status'] ?? '') === 'available',
        'Clean retry after failure recovers full active plan, 2-day streak, and Win Vault record without writes or fabricated zeros'
    );

} finally {
    if (isset($queryHarness)) {
        $queryHarness->teardown();
    }
    $wpdb->suppress_errors(false);

    // ----------------------------------------------------------------------
    // Section 9: Guaranteed Disposable Fixture Cleanup
    // ----------------------------------------------------------------------
    echo "\n--- Section 9: Disposable Fixture Cleanup & Post-Test Invariants ---\n";
    wp_set_current_user(0);

    foreach ($createdWinIds as $wid) {
        if ($wid > 0) {
            $wpdb->delete("{$p}cnm_win_vault", ['win_id' => $wid]);
        }
    }
    foreach ($createdFocusSessionIds as $fsid) {
        if ($fsid > 0) {
            $wpdb->delete("{$p}cnm_focus_sessions", ['session_id' => $fsid]);
        }
    }
    foreach ($createdScoreIds as $scid) {
        if ($scid > 0) {
            $wpdb->delete("{$p}cnm_test_scores", ['score_id' => $scid]);
        }
    }
    foreach ($createdLiveSessionIds as $lsid) {
        if ($lsid > 0) {
            foreach (['cnm_live_session_registrations', 'cnm_live_session_attendance'] as $ltbl) {
                $fullLtbl = $p . $ltbl;
                if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fullLtbl)) === $fullLtbl) {
                    $wpdb->delete($fullLtbl, ['session_id' => $lsid]);
                }
            }
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_live_sessions')) === $p . 'cnm_live_sessions') {
                $wpdb->delete($p . 'cnm_live_sessions', ['id' => $lsid]);
            }
        }
    }
    if ($parentMappingCreated && !empty($parentLinkedId)) {
        $wpdb->delete("{$p}cnm_parent_student_mappings", ['parent_id' => $parentLinkedId]);
    }
    foreach ($createdCourses as $cid) {
        if ($cid > 0) {
            $courseRepo->deleteCourse((int) $cid);
        }
    }
    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            rhtCleanupUserArtifacts($wpdb, $p, (int) $uid);
        }
    }
}

$s96After = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rhtOk($s96After && (float) $s96After['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved after cleanup');
rhtOk($s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved after cleanup');
rhtOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
rhtOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo "\n====================================================================\n";
echo "  SUMMARY: {$passed} passed, {$failed} failed\n";
echo "====================================================================\n";

exit($failed > 0 ? 1 : 0);
