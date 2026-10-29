<?php
declare(strict_types=1);

/**
 * REFOCUS Rank Snapshot ("Topic readiness assessment") — Bounded Real Headless Chrome Browser Runner
 *
 * Also acts as a fast CLI helper when invoked with `--helper-action`:
 *   php RefocusRankSnapshotBrowserRunner.php --helper-action=arm_fail --student-id=123 --source=rate --count=1
 *   php RefocusRankSnapshotBrowserRunner.php --helper-action=concurrent_rate --student-id=123 --item-id=456 --rating=C
 */

define('WP_USE_THEMES', false);
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Database\IdentityRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\Onboarding\OnboardingJourneyService;
use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;

// -----------------------------------------------------------------------------
// Fast Helper Sub-Mode (invoked by Node during live browser failure/conflict steps)
// -----------------------------------------------------------------------------
$cliOpts = getopt('', ['helper-action::', 'student-id::', 'source::', 'count::', 'item-id::', 'rating::']);
if (!empty($cliOpts['helper-action'])) {
    $act = (string) $cliOpts['helper-action'];
    $sid = (int) ($cliOpts['student-id'] ?? 0);
    if ($sid <= 0) {
        fwrite(STDERR, "Invalid student-id\n");
        exit(1);
    }
    if ($act === 'arm_fail') {
        $src = (string) ($cliOpts['source'] ?? 'rate');
        $cnt = max(1, (int) ($cliOpts['count'] ?? 1));
        set_transient('cnm_test_rs_fail_' . $sid, [
            'source'    => $src,
            'remaining' => $cnt,
            'message'   => "Simulated temporary {$src} outage.",
        ], 120);
        echo wp_json_encode(['armed' => true, 'student_id' => $sid, 'source' => $src, 'remaining' => $cnt]);
        exit(0);
    }
    if ($act === 'concurrent_rate') {
        $itemId = (string) ($cliOpts['item-id'] ?? '');
        $rating = (string) ($cliOpts['rating'] ?? 'C');
        $rsSvc = new RankSnapshotService();
        $res = $rsSvc->rateItem($sid, [
            'action_id'              => 'helper_conc_' . uniqid('', true),
            'item_scope'             => 'subtopic',
            'item_id'                => $itemId,
            'rating'                 => $rating,
            'force_resolve_conflict' => true,
        ]);
        echo wp_json_encode(['updated' => true, 'item' => $res['item'] ?? null]);
        exit(0);
    }
    fwrite(STDERR, "Unknown helper-action: {$act}\n");
    exit(1);
}

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function rsbOk(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}" . PHP_EOL;
    } else {
        $failed++;
        echo "  [FAIL] {$msg}" . PHP_EOL;
    }
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  REFOCUS RANK SNAPSHOT REAL HEADLESS CHROME BROWSER VERIFICATION" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

// -----------------------------------------------------------------------------
// STEP 1: Pre-Test Protected Academic Invariants
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Step 1: Pre-Test Protected Academic Invariants ---" . PHP_EOL;
$s96ScoreBefore = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s96Row60Before = $wpdb->get_row("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96", ARRAY_A);
$s95Row24Before = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || (float) $s96ScoreBefore['score_obtained'] !== 175.00
    || $s96ToolsBefore !== 17
    || empty($s96Row60Before)
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-test database invariant check failed. Aborting." . PHP_EOL);
    exit(1);
}
rsbOk(true, 'Pre-test invariants verified (Student 96 score 167 = 175.00, 17 tool states & Row #60; Student 95 row 24; Founder review 336/337)');

$container    = Container::getInstance();
$courseRepo   = $container->make(CourseRepository::class);
$entRepo      = $container->make(EntitlementRepository::class);
$toolRepo     = $container->make(UniversalToolRepository::class);
$practiceRepo = new PracticeLoopRepository($wpdb);
$onbService   = $container->make(OnboardingJourneyService::class);
$rsService    = $container->make(RankSnapshotService::class);
$homeService  = $container->make(RefocusHomeService::class);

$suffix = substr(md5(uniqid('rsb_', true)), 0, 8);
$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];
$createdCheckpointIds = [];
$createdAttemptIds = [];
$createdTopicIds = [];
$createdSubTopicIds = [];
$exitCode = 0;

function rsbCreateUser(string $prefix, string $role, string $suffix, array &$registry): int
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

function rsbCleanupUser(wpdb $wpdb, string $p, int $uid): void
{
    if ($uid <= 0) {
        return;
    }
    delete_transient('cnm_test_rs_fail_' . $uid);
    delete_transient('cnm_test_rh_fail_' . $uid);
    foreach ([
        'cnm_rank_snapshot_actions',
        'cnm_practice_events',
        'cnm_checkpoint_attempts',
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
            $wpdb->delete($fullTbl, ['student_id' => $uid]);
        }
    }
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_identities')) === $p . 'cnm_identities') {
        $wpdb->delete($p . 'cnm_identities', ['wp_user_id' => $uid]);
    }
    wp_delete_user($uid);
}

$logDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scratch';
if (!is_dir($logDir)) {
    @mkdir($logDir, 0777, true);
}
$childStdoutFile = $logDir . DIRECTORY_SEPARATOR . "refocus_rs_browser_child_{$suffix}.stdout.log";
$childStderrFile = $logDir . DIRECTORY_SEPARATOR . "refocus_rs_browser_child_{$suffix}.stderr.log";
@unlink($childStdoutFile);
@unlink($childStderrFile);

try {
    // -------------------------------------------------------------------------
    // STEP 2: Seed Disposable Rank Snapshot Browser Fixtures
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 2: Seed Disposable Rank Snapshot Browser Fixtures ---" . PHP_EOL;
    $adminId    = rsbCreateUser('rsb_adm', 'administrator', $suffix, $createdUsers);
    $mentorId   = rsbCreateUser('rsb_men', 'mentor', $suffix, $createdUsers);
    $student1Id = rsbCreateUser('rsb_stu1', 'student', $suffix, $createdUsers);
    $student2Id = rsbCreateUser('rsb_stu2', 'student', $suffix, $createdUsers);

    wp_update_user(['ID' => $mentorId, 'display_name' => 'Dr. Vikram Sethi']);
    wp_update_user(['ID' => $student1Id, 'display_name' => 'Aarav Mehta']);
    wp_update_user(['ID' => $student2Id, 'display_name' => 'Rohan Deshmukh']);

    foreach ([$student1Id, $student2Id] as $sid) {
        update_user_meta($sid, 'cnm_target_exam', 'JEE Main');
        update_user_meta($sid, 'cnm_academic_class', '11');
        $entRepo->grantEntitlement($sid, 'refocus', ['source' => 'rsb_test', 'is_unlimited' => true]);
        $entRepo->grantEntitlement($sid, 'reconnect', ['source' => 'rsb_test', 'is_unlimited' => true]);
        $entRepo->grantEntitlement($sid, 'reinforce', ['source' => 'rsb_test', 'is_unlimited' => true]);
        update_user_meta($sid, 'cnm_student_entitlements', ['REFOCUS', 'RECONNECT', 'REINFORCE']);
    }

    $identityRepo = new IdentityRepository($wpdb);
    $identityRepo->createIdentity([
        'identity_type' => 'student',
        'status'        => 'enrolled',
        'wp_user_id'    => $student1Id,
        'full_name'     => 'Aarav Mehta',
        'email'         => "rsb_stu1_{$suffix}@test.local",
    ]);
    $onbService->assignMentor($student1Id, $mentorId, $adminId, 'RSB browser mentor assignment');

    // Canonical Class 11 Physics chapter keys
    $chapUnits = md5('Class 11_Physics_01 Units and Measurements, Basic Mathematics and Vectors');
    $chap2D    = md5('Class 11_Physics_03 Motion in a Plane and Relative Motion');
    $chapRot   = md5('Class 11_Physics_08 Rotational Motion');
    $chapGrav  = md5('Class 11_Physics_09 Gravitation');

    // Author disposable (`is_test_fixture = 1`) required subtopics for Rotational Motion (6 subtopics) & Gravitation (3 subtopics)
    $rotAuthored = $courseRepo->upsertChapterSubtopics(
        2, // Physics
        $chapRot,
        '08 Rotational Motion',
        [
            ['sub_topic_name' => 'Torque and angular acceleration', 'is_required' => 1, 'sort_order' => 1],
            ['sub_topic_name' => 'Moment of inertia and radius of gyration', 'is_required' => 1, 'sort_order' => 2],
            ['sub_topic_name' => 'Parallel-axis and perpendicular-axis theorems for rigid bodies', 'is_required' => 1, 'sort_order' => 3],
            ['sub_topic_name' => 'Angular momentum and conservation principles', 'is_required' => 1, 'sort_order' => 4],
            ['sub_topic_name' => 'Rolling motion without slipping on inclined planes', 'is_required' => 1, 'sort_order' => 5],
            ['sub_topic_name' => 'Rotational kinetic energy and work-energy theorem', 'is_required' => 1, 'sort_order' => 6],
        ],
        'Class 11',
        'BOTH',
        true
    );
    $rotTopicId = (int) $rotAuthored['topic_id'];
    $createdTopicIds[] = $rotTopicId;
    foreach ($rotAuthored['subtopics'] as $st) {
        $createdSubTopicIds[] = (int) $st['sub_topic_id'];
    }

    $gravAuthored = $courseRepo->upsertChapterSubtopics(
        2,
        $chapGrav,
        '09 Gravitation',
        [
            ['sub_topic_name' => 'Universal law of gravitation and gravitational field', 'is_required' => 1, 'sort_order' => 1],
            ['sub_topic_name' => 'Gravitational potential energy and escape velocity', 'is_required' => 1, 'sort_order' => 2],
            ['sub_topic_name' => 'Orbital motion of satellites and Kepler\'s laws', 'is_required' => 1, 'sort_order' => 3],
        ],
        'Class 11',
        'BOTH',
        true
    );
    $gravTopicId = (int) $gravAuthored['topic_id'];
    $createdTopicIds[] = $gravTopicId;
    foreach ($gravAuthored['subtopics'] as $st) {
        $createdSubTopicIds[] = (int) $st['sub_topic_id'];
    }

    $sub1Id = (string) $rotAuthored['subtopics'][0]['sub_topic_id'];
    $sub2Id = (string) $rotAuthored['subtopics'][1]['sub_topic_id'];
    $sub3Id = (string) $rotAuthored['subtopics'][2]['sub_topic_id'];
    $sub4Id = (string) $rotAuthored['subtopics'][3]['sub_topic_id'];
    $sub5Id = (string) $rotAuthored['subtopics'][4]['sub_topic_id'];
    $sub6Id = (string) $rotAuthored['subtopics'][5]['sub_topic_id'];

    // Seed initial ratings for Student 1:
    // - 2 fully rated legacy chapters (Units = A, Motion in a Plane = B)
    // - Rotational Motion partly rated (3 of 6 subtopics rated: Sub1 = B, Sub2 = C, Sub4 = N/A; Sub3, Sub5, Sub6 Unrated!)
    $ratedTs = wp_date('Y-m-d H:i:s', strtotime('-2 days'));
    $toolRepo->saveState($student1Id, 'rank_snapshot', 'default', [
        'revision'              => 3,
        'explicit_na_confirmed' => true,
        'total_assessed'        => 5,
        'grades'                => [
            $chapUnits => 'A',
            $chap2D    => 'B',
        ],
        'chapter_ratings'       => [
            $chapUnits => ['chap_id' => $chapUnits, 'rating' => 'A', 'rated_at' => $ratedTs, 'item_revision' => 1],
            $chap2D    => ['chap_id' => $chap2D,    'rating' => 'B', 'rated_at' => $ratedTs, 'item_revision' => 1],
        ],
        'subtopic_grades'       => [
            $sub1Id => 'B',
            $sub2Id => 'C',
            $sub4Id => 'N/A',
        ],
        'subtopic_ratings'      => [
            $sub1Id => ['sub_topic_id' => (int) $sub1Id, 'topic_id' => $rotTopicId, 'chap_id' => $chapRot, 'rating' => 'B',   'rated_at' => $ratedTs, 'item_revision' => 1],
            $sub2Id => ['sub_topic_id' => (int) $sub2Id, 'topic_id' => $rotTopicId, 'chap_id' => $chapRot, 'rating' => 'C',   'rated_at' => $ratedTs, 'item_revision' => 1],
            $sub4Id => ['sub_topic_id' => (int) $sub4Id, 'topic_id' => $rotTopicId, 'chap_id' => $chapRot, 'rating' => 'N/A', 'rated_at' => $ratedTs, 'item_revision' => 1],
        ],
    ]);

    // Seed published RECONNECT concept lesson + REINFORCE practice lesson & completed checkpoint attempt
    $nowSql = current_time('mysql');
    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'rsb-rec-phys-' . $suffix,
        'title'           => 'RECONNECT Rotational Mechanics',
        'product_code'    => 'reconnect',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_by'      => $adminId,
        'created_at'      => $nowSql,
        'updated_at'      => $nowSql,
    ]);
    $recCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $recCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $recCourseId,
        'slug'       => 'rsb-rot-concept-' . $suffix,
        'title'      => 'Torque & Rotational Dynamics Core Concepts',
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $conceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $conceptLessonId;
    $courseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => 2,
        'topic_id'     => $rotTopicId,
        'sub_topic_id' => (int) $sub1Id,
    ]);

    $wpdb->insert($p . 'cnm_courses', [
        'slug'            => 'rsb-rei-phys-' . $suffix,
        'title'           => 'REINFORCE Mechanics Practice',
        'product_code'    => 'reinforce',
        'status'          => 'published',
        'is_test_fixture' => 1,
        'created_by'      => $adminId,
        'created_at'      => $nowSql,
        'updated_at'      => $nowSql,
    ]);
    $reiCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $reiCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $reiCourseId,
        'slug'       => 'rsb-mech-prac-' . $suffix,
        'title'      => 'Mechanics practice',
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $practiceLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $practiceLessonId;
    $courseRepo->saveLessonMeta($practiceLessonId, [
        'subject_id'               => 2,
        'topic_id'                 => $rotTopicId,
        'sub_topic_id'             => (int) $sub1Id,
        'linked_concept_lesson_id' => $conceptLessonId,
    ]);

    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'  => $practiceLessonId,
        'title'      => 'Rotational Mechanics Checkpoint',
        'status'     => 'published',
        'created_by' => $adminId,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $chkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $chkId;

    $questionDefs = [
        ['sub' => (int) $sub1Id, 'text' => 'Net torque on a rigid pulley with unequal tensions T1 and T2', 'ans' => 'A', 'ok' => true],
        ['sub' => (int) $sub1Id, 'text' => 'Angular acceleration of a pivoted rod released from horizontal rest', 'ans' => 'B', 'ok' => false],
        ['sub' => (int) $sub1Id, 'text' => 'Couple acting on a uniform disc with tangential force pair', 'ans' => 'A', 'ok' => true], // hint viewed
        ['sub' => (int) $sub1Id, 'text' => 'Time-varying torque impulse and angular velocity change', 'ans' => 'A', 'ok' => true], // solution viewed
        ['sub' => (int) $sub2Id, 'text' => 'Moment of inertia of a thin uniform ring about a diameter', 'ans' => 'A', 'ok' => true],
        ['sub' => (int) $sub2Id, 'text' => 'Radius of gyration of a solid sphere about a tangent', 'ans' => 'B', 'ok' => false],
        ['sub' => (int) $sub2Id, 'text' => 'Moment of inertia of a hollow cylinder with inner radius R1 and outer R2', 'ans' => 'B', 'ok' => false],
    ];
    $qIds = [];
    $snapQs = [];
    $detRes = [];
    foreach ($questionDefs as $idx => $qd) {
        $ord = $idx + 1;
        $wpdb->insert($p . 'cnm_checkpoint_questions', [
            'checkpoint_id'     => $chkId,
            'question_text'     => $qd['text'],
            'choices'           => wp_json_encode(['A' => 'Option A', 'B' => 'Option B']),
            'correct_choice_id' => 'A',
            'explanation'       => "Worked explanation {$ord}",
            'subject_id'        => 2,
            'topic_id'          => $rotTopicId,
            'sub_topic_id'      => $qd['sub'],
            'sort_order'        => $ord,
            'created_at'        => $nowSql,
            'updated_at'        => $nowSql,
        ]);
        $qid = (int) $wpdb->insert_id;
        $qIds[$ord] = $qid;
        $snapQs[] = [
            'id'                => $qid,
            'question_text'     => $qd['text'],
            'correct_choice_id' => 'A',
            'explanation'       => "Worked explanation {$ord}",
            'subject_id'        => 2,
            'topic_id'          => $rotTopicId,
            'sub_topic_id'      => $qd['sub'],
            'sort_order'        => $ord,
        ];
        $detRes[] = [
            'question_id'    => $qid,
            'student_answer' => $qd['ans'],
            'is_correct'     => $qd['ok'],
        ];
    }

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'     => wp_generate_uuid4(),
        'action_id'        => 'rsb_att_' . $suffix,
        'checkpoint_id'    => $chkId,
        'lesson_id'        => $practiceLessonId,
        'student_id'       => $student1Id,
        'attempt_number'   => 1,
        'status'           => 'completed',
        'score_percentage' => 57.14,
        'snapshot_data'    => wp_json_encode(['questions' => $snapQs]),
        'detailed_results' => wp_json_encode($detRes),
        'created_at'       => $nowSql,
        'submitted_at'     => $nowSql,
        'updated_at'       => $nowSql,
    ]);
    $createdAttemptIds[] = (int) $wpdb->insert_id;

    // Q3 assisted (hint), Q4 solution_viewed -> Subtopic 1 shows "Independent answers: 1 of 2 correct" + "Separate assisted: 1 assisted · 1 solution viewed"
    $practiceRepo->recordEvent($student1Id, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_HINT, 'rsb_ev_h_' . $suffix);
    $practiceRepo->recordEvent($student1Id, $practiceLessonId, $chkId, 1, $qIds[4], PracticeLoopRepository::EVENT_SOLUTION, 'rsb_ev_s_' . $suffix);

    // Seed baseline power_planner state for Student 1 so we verify opening Review Priorities does NOT mutate it
    $liveToday = wp_date('Y-m-d');
    $futureExamDate = wp_date('Y-m-d', strtotime('+19 days'));
    $toolRepo->saveState($student1Id, 'power_planner', 'default', [
        'revision'    => 1,
        'assumptions' => [
            'weekly_availability_hours' => 15.0,
            'target_exam_date'          => $futureExamDate,
        ],
        'planner'     => [
            $liveToday => [
                'blocks' => [
                    [
                        'id'                   => 'rsb_existing_blk_1',
                        'title'                => 'Kinematics Graph Practice',
                        'subject'              => 'Physics',
                        'chapter'              => '02 Motion in a Straight Line',
                        'task_type'            => 'Practice',
                        'duration'             => 45,
                        'completion_criterion' => 'Complete 10 graph problems.',
                        'status'               => 'Not Started',
                    ],
                ],
            ],
        ],
    ]);
    $plannerBeforeBrowser = (string) ($toolRepo->getCurrentState($student1Id, 'power_planner', 'default')->data ?? '');

    rsbOk(true, "Seeded disposable Rank Snapshot browser fixtures (Student1 #{$student1Id}, Student2 #{$student2Id}, Rotational Motion #{$rotTopicId})");

    // -------------------------------------------------------------------------
    // STEP 3: Launch Bounded Headless Chrome Journey
    // -------------------------------------------------------------------------
    $student1Cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($student1Id, time() + 3600, 'logged_in');
    $student2Cookie = LOGGED_IN_COOKIE . '=' . wp_generate_auth_cookie($student2Id, time() + 3600, 'logged_in');

    $phpExe      = PHP_BINARY;
    $phpIni      = php_ini_loaded_file() ?: 'C:/Users/Preoator/AppData/Roaming/Local/run/uLJpiaxW1/conf/php/php.ini';
    $jsScript    = __DIR__ . '/RefocusRankSnapshotBrowserTest.js';
    $evidenceDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/founder_evidence';
    $artifactDir = 'C:/Users/Preoator/.gemini/antigravity/brain/96e37fc0-d16f-4998-8979-94943f45cac9/rank_snapshot_evidence';

    $cmd = 'node "' . $jsScript . '"'
        . ' --student1-cookie "' . $student1Cookie . '"'
        . ' --student2-cookie "' . $student2Cookie . '"'
        . ' --student1-id "' . $student1Id . '"'
        . ' --student2-id "' . $student2Id . '"'
        . ' --rot-chap-id "' . $chapRot . '"'
        . ' --grav-chap-id "' . $chapGrav . '"'
        . ' --sub1-id "' . $sub1Id . '"'
        . ' --sub2-id "' . $sub2Id . '"'
        . ' --sub3-id "' . $sub3Id . '"'
        . ' --sub4-id "' . $sub4Id . '"'
        . ' --sub5-id "' . $sub5Id . '"'
        . ' --sub6-id "' . $sub6Id . '"'
        . ' --php-exe "' . $phpExe . '"'
        . ' --php-ini "' . $phpIni . '"'
        . ' --helper-script "' . __FILE__ . '"'
        . ' --evidence-dir "' . $evidenceDir . '"'
        . ' --artifact-dir "' . $artifactDir . '"';

    echo PHP_EOL . "--- Step 3: Launching Bounded Headless Chrome Browser Journey ---" . PHP_EOL;

    $drainFileChunk = static function (string $filePath, &$reader, int &$offset, $targetStream): void {
        clearstatcache(true, $filePath);
        if (!is_file($filePath)) {
            return;
        }
        $sz = @filesize($filePath);
        if ($sz === false || $sz <= $offset) {
            return;
        }
        if (!is_resource($reader)) {
            $reader = @fopen($filePath, 'rb');
            if (!is_resource($reader)) {
                return;
            }
        }
        @fseek($reader, $offset);
        while ($offset < $sz) {
            $chunk = @fread($reader, min(65536, $sz - $offset));
            if ($chunk === false || $chunk === '') {
                break;
            }
            $offset += strlen($chunk);
            fwrite($targetStream, $chunk);
            fflush($targetStream);
        }
    };

    $nullDev = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDev, 'r'],
        1 => ['file', $childStdoutFile, 'wb'],
        2 => ['file', $childStderrFile, 'wb'],
    ];

    $process = @proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('FATAL: Failed to launch node RefocusRankSnapshotBrowserTest.js');
    }

    $startTime = microtime(true);
    $maxExecutionSeconds = 300;
    $timedOut = false;
    $outReader = null;
    $errReader = null;
    $outOffset = 0;
    $errOffset = 0;

    while (true) {
        $status = proc_get_status($process);
        $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
        $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);

        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }

        if ((microtime(true) - $startTime) > $maxExecutionSeconds) {
            $timedOut = true;
            $pid = (int) $status['pid'];
            fwrite(STDERR, PHP_EOL . "FATAL: RefocusRankSnapshotBrowserTest.js exceeded {$maxExecutionSeconds}s deadline. Killing PID {$pid} tree..." . PHP_EOL);
            if (PHP_OS_FAMILY === 'Windows' && $pid > 0) {
                @exec("taskkill /PID {$pid} /T /F 2>&1");
            } else {
                @proc_terminate($process, 9);
            }
            $exitCode = 124;
            break;
        }
        usleep(100000);
    }

    $drainFileChunk($childStdoutFile, $outReader, $outOffset, STDOUT);
    $drainFileChunk($childStderrFile, $errReader, $errOffset, STDERR);
    if (is_resource($outReader)) {
        @fclose($outReader);
    }
    if (is_resource($errReader)) {
        @fclose($errReader);
    }
    @proc_close($process);

    rsbOk(!$timedOut && $exitCode === 0, "Headless Chrome browser journey completed cleanly (exit_code={$exitCode})");

    // -------------------------------------------------------------------------
    // STEP 4: Post-Browser Persistence, Zero-Planner-Mutation & Screenshot Audit
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 4: Post-Browser Persistence, Read-Only Preview & Screenshot Audit ---" . PHP_EOL;

    $plannerAfterBrowser = (string) ($toolRepo->getCurrentState($student1Id, 'power_planner', 'default')->data ?? '');
    rsbOk(
        $plannerAfterBrowser === $plannerBeforeBrowser,
        'Opening Review priorities preview in real Chrome created ZERO mutations to power_planner'
    );

    // Student 2 must still have zero rank_snapshot rows
    $s2ToolRows = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = %d",
        $student2Id
    ));
    rsbOk($s2ToolRows === 0, 'Second student session had ZERO leaked writes or cross-account mutations');

    // Verify REFOCUS Home and Rank Snapshot agree 1:1 on Student 1's final persisted state
    $finalHomeVm = $homeService->getHomeViewModel($student1Id);
    $finalRsVm   = $rsService->getViewModel($student1Id, false);
    $hAssess     = $finalHomeVm['assessment_progress'] ?? [];
    $rTotals     = $finalRsVm['coverage_totals'] ?? [];
    rsbOk(
        ($hAssess['total_fully_rated_chapters'] ?? -1) === ($rTotals['fully_rated_chapters'] ?? -2)
        && ($hAssess['total_partially_rated_chapters'] ?? -1) === ($rTotals['partially_rated_chapters'] ?? -2)
        && ($rTotals['fully_rated_chapters'] ?? 0) === 3,
        'REFOCUS Home and Rank Snapshot agree 1:1 after live browser saves, retries, Clear+Undo, and conflict resolution (3 fully rated chapters)'
    );

    $requiredShots = [
        'rank_snapshot_main_desktop.png',
        'rank_snapshot_main_mobile.png',
        'rank_snapshot_guide_expanded_desktop.png',
        'rank_snapshot_guide_expanded_mobile.png',
        'rank_snapshot_evidence_drawer_desktop.png',
        'rank_snapshot_evidence_drawer_mobile.png',
        'rank_snapshot_failure_recovery_desktop.png',
        'rank_snapshot_failure_recovery_mobile.png',
        'rank_snapshot_clear_undo_desktop.png',
        'rank_snapshot_clear_undo_mobile.png',
        'rank_snapshot_priorities_preview_desktop.png',
        'rank_snapshot_priorities_preview_mobile.png',
    ];
    foreach ($requiredShots as $shotName) {
        $shotPath = $artifactDir . '/' . $shotName;
        $exists = is_file($shotPath) && filesize($shotPath) > 5000;
        rsbOk($exists, "Captured screenshot {$shotName} (" . ($exists ? filesize($shotPath) : 0) . " bytes)");
    }

} finally {
    // -------------------------------------------------------------------------
    // STEP 5: Guaranteed Disposable Fixture Cleanup
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Step 5: Guaranteed Fixture Cleanup & Invariant Re-Verification ---" . PHP_EOL;
    wp_set_current_user(0);

    foreach ($createdAttemptIds as $aid) {
        $wpdb->delete($p . 'cnm_checkpoint_attempts', ['id' => $aid]);
    }
    foreach ($createdCheckpointIds as $cid) {
        $wpdb->delete($p . 'cnm_practice_events', ['checkpoint_id' => $cid]);
        $wpdb->delete($p . 'cnm_checkpoint_questions', ['checkpoint_id' => $cid]);
        $wpdb->delete($p . 'cnm_checkpoints', ['id' => $cid]);
    }
    foreach ($createdLessonIds as $lid) {
        $oldMeta = get_option("cnm_lesson_meta_{$lid}", []);
        if (is_array($oldMeta) && !empty($oldMeta['sub_topic_id'])) {
            $courseRepo->removeLessonFromTaxonomyMap($lid, (int) $oldMeta['sub_topic_id']);
        }
        delete_option("cnm_lesson_meta_{$lid}");
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => $cid]);
    }
    foreach ($createdSubTopicIds as $stid) {
        $wpdb->delete($p . 'cnm_academic_sub_topics', ['sub_topic_id' => $stid]);
    }
    foreach ($createdTopicIds as $tid) {
        $wpdb->delete($p . 'cnm_academic_topics', ['topic_id' => $tid]);
    }
    $wpdb->query("DELETE FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
    $wpdb->query("DELETE FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");

    foreach ($createdUsers as $uid) {
        if ($uid > 0) {
            rsbCleanupUser($wpdb, $p, (int) $uid);
        }
    }
    @unlink($childStdoutFile);
    @unlink($childStderrFile);
}

$s96ScoreAfter = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s96Row60After = $wpdb->get_row("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96", ARRAY_A);
$s95Row24After = $wpdb->get_row("SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

rsbOk($s96ScoreAfter && (float) $s96ScoreAfter['score_obtained'] === 175.00, 'Student 96 score_id 167 = 175.00 preserved');
rsbOk($s96ToolsAfter === 17, 'Student 96 universal tool states count (17) preserved');
rsbOk(($s96Row60After['data'] ?? '') === ($s96Row60Before['data'] ?? ''), 'Student 96 Row #60 rank_snapshot preserved untouched');
rsbOk(($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Student 95 row 24 updated_at preserved untouched');
rsbOk($rev336After === 2, 'Founder review history rows 336 & 337 preserved untouched');

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  SUMMARY: {$passed} passed, {$failed} failed" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

exit(($failed > 0 || $exitCode !== 0) ? 1 : 0);
