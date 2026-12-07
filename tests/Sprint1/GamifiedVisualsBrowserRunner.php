<?php
declare(strict_types=1);

/**
 * Runner for GamifiedVisualsBrowserTest.js (Real Headless Chrome CDP Verification)
 *
 * Creates an isolated disposable student with active 7-day trial + temporary entitlements
 * across all 5 programs (reconnect, reinforce, refocus, rewire, rise), seeds realistic
 * multi-day XP, focus sessions, bug ledger, and mock score data, executes the full CDP
 * browser verification suite across all 9 Gamified routes + Simple Mode + Dark/Daylight
 * + Hindi + Mobile 390px/320px, removes 100% of test rows in finally, and verifies all 4
 * protected academic DB invariants + Local site HTTP 200.
 */

define('CNM_TESTING_ENV', true);
require_once __DIR__ . '/../../app/public/wp-load.php';

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Services\Commerce\StudentTrialService;
use CNM\Dashboard\Services\Gamification\UnifiedXPEngine;

global $wpdb;

function gv_check_academic_invariants(wpdb $wpdb, string $phase): bool
{
    $p = $wpdb->prefix;
    $s96Score = (float) $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT id, student_id, tool_type FROM {$p}cnm_universal_tool_states WHERE id = 24", ARRAY_A);
    $revCnt   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    $ok = (
        abs($s96Score - 175.0) < 0.001
        && $s96Tools === 17
        && is_array($s95Row24)
        && (int) ($s95Row24['student_id'] ?? 0) === 95
        && ($s95Row24['tool_type'] ?? '') === 'power_planner'
        && $revCnt === 2
    );

    if (!$ok) {
        fwrite(
            STDERR,
            sprintf(
                "ERROR [%s]: Academic DB invariant violation! s96Score=%.2f, s96Tools=%d, s95Row24=%s, revCnt=%d\n",
                $phase,
                $s96Score,
                $s96Tools,
                json_encode($s95Row24),
                $revCnt
            )
        );
        return false;
    }

    echo "  [PASS] {$phase}: All 4 protected academic DB invariants verified untouched (S96 score 167=175.00, S96 UTS=17, S95 row 24=power_planner, reviews 336/337 intact).\n";
    return true;
}

if (!gv_check_academic_invariants($wpdb, 'Pre-Test Audit')) {
    exit(1);
}

$suffix   = time() . '_' . wp_rand(100, 999);
$username = "gv_e2e_{$suffix}";
$password = 'GamifiedViz!2026';
$email    = "{$username}@cnm-local-test.internal";

$studentId = wp_create_user($username, $password, $email);
if (is_wp_error($studentId)) {
    fwrite(STDERR, 'Failed to create disposable user: ' . $studentId->get_error_message() . "\n");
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

    // 1. Activate 7-day trial AND grant temporary 5R entitlements via EntitlementRepository
    StudentTrialService::startSevenDayTrial($studentId, 'gv_browser_runner');
    $entRepo = new EntitlementRepository();
    foreach (['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'] as $programCode) {
        $entRepo->grantEntitlement($studentId, $programCode, [
            'is_unlimited' => true,
            'source'       => 'admin_manual',
            'notes'        => 'Disposable Gamified Visuals CDP verification',
        ]);
    }

    // 2. Seed live XP actions via UnifiedXPEngine so Arena, Quests, and Badges hydrate cleanly
    $xpEngine = new UnifiedXPEngine($wpdb);
    $xpEngine->recordAction($studentId, 'focus_block', 'gv_fb_today_1', [
        'duration_seconds'         => 2700,
        'planned_duration_seconds' => 2700,
        'distraction_count'        => 0,
        'tab_switch_count'         => 0,
        'window_blur_count'        => 0,
    ]);
    $xpEngine->recordAction($studentId, 'bug_squashed', 'gv_bug_today_1', [
        'age_hours'         => 28.0,
        'zero_repeat_bonus' => true,
    ]);
    $xpEngine->recordAction($studentId, 'lesson_complete', 'gv_les_today_1', [
        'watch_coverage_pct'      => 92.0,
        'concept_check_submitted' => true,
        'first_try_perfect'       => true,
    ]);

    // 3. Seed historical 28-day multi-pillar XP transactions for vivid 14d Sparkline, 7d Bars, 4-Pillar Radar/Donut, and 56d Heatmap
    $p = $wpdb->prefix;
    $todayTs = (int) current_time('timestamp');
    $historicalXpSeed = [
        [1,  'reinforce_drill', 135],
        [1,  'focus_block',     95],
        [2,  'lesson_complete', 120],
        [2,  'bug_squashed',    80],
        [3,  'reinforce_drill', 160],
        [3,  'focus_block',     110],
        [4,  'lesson_complete', 140],
        [5,  'focus_block',     180],
        [5,  'bug_squashed',    100],
        [6,  'reinforce_drill', 150],
        [7,  'lesson_complete', 130],
        [8,  'focus_block',     145],
        [9,  'reinforce_drill', 175],
        [10, 'bug_squashed',    90],
        [11, 'lesson_complete', 110],
        [12, 'focus_block',     160],
        [13, 'reinforce_drill', 125],
        [16, 'focus_block',     210],
        [19, 'lesson_complete', 180],
        [22, 'bug_squashed',    140],
        [25, 'reinforce_drill', 220],
        [29, 'focus_block',     190],
        [34, 'lesson_complete', 170],
        [41, 'focus_block',     240],
    ];
    foreach ($historicalXpSeed as $idx => [$daysAgo, $srcType, $amount]) {
        $dt = gmdate('Y-m-d H:i:s', $todayTs - ($daysAgo * 86400) - 3600);
        $wpdb->insert($p . 'cnm_xp_transactions', [
            'student_id'      => $studentId,
            'source_type'     => $srcType,
            'source_id'       => 'gv_hist_' . $idx,
            'xp_amount'       => $amount,
            'earned_at'       => $dt,
            'is_reversed'     => 0,
            'is_test_fixture' => 1,
        ]);
    }

    // 4. Seed 7-day focus sessions so Focus Reactor 7-day bars + Today's Reactor Charge bar render rich real minutes
    $focusSeed = [
        [0, 2700, 'Physics',     'Electrostatics'],
        [0, 1800, 'Mathematics', 'Definite Integration'],
        [1, 5400, 'Chemistry',   'Chemical Thermodynamics'],
        [2, 4200, 'Physics',     'Rotational Motion'],
        [3, 6000, 'Mathematics', 'Matrices & Determinants'],
        [4, 3600, 'Chemistry',   'Coordination Compounds'],
        [5, 4800, 'Physics',     'Current Electricity'],
        [6, 3000, 'Mathematics', 'Differential Equations'],
    ];
    foreach ($focusSeed as $fIdx => [$daysAgo, $durSec, $subj, $chap]) {
        $endTs   = $todayTs - ($daysAgo * 86400) - ($fIdx * 300);
        $startTs = $endTs - $durSec;
        $wpdb->insert($p . 'cnm_focus_sessions', [
            'student_id'                 => $studentId,
            'duration_seconds'           => $durSec,
            'confirmed_duration_seconds' => $durSec,
            'planned_duration_seconds'   => $durSec,
            'pause_count'                => 0,
            'distraction_count'          => 0,
            'focus_ratio'                => 1.0,
            'started_at'                 => gmdate('Y-m-d H:i:s', $startTs),
            'completed_at'               => gmdate('Y-m-d H:i:s', $endTs),
            'started_at_utc'             => gmdate('Y-m-d H:i:s', $startTs),
            'completed_at_utc'           => gmdate('Y-m-d H:i:s', $endTs),
            'is_manual'                  => 0,
            'subject_label'              => $subj,
            'chapter_label'              => $chap,
            'completion_status'          => 'completed',
            'completion_level'           => 'completed',
            'session_uuid'               => 'gv-focus-' . $studentId . '-' . $fIdx,
            'xp_earned'                  => (int) round($durSec / 30),
        ]);
    }

    // 5. Seed disposable REWIRE workspace + learning ledger (strictly for $studentId, removed in finally)
    $todayYmd = current_time('Y-m-d');
    $rewirePayload = [
        'revision' => 2,
        'mvd' => [
            'date'   => $todayYmd,
            'blocks' => [
                ['id' => 'mvd1', 'label' => '15-min formula recall', 'done' => true],
                ['id' => 'mvd2', 'label' => '10 Physics PYQs',       'done' => true],
                ['id' => 'mvd3', 'label' => 'Evening bug review',    'done' => false],
            ],
        ],
        'inner_script' => [
            'prompt_1' => 'Focus on process execution, not rank anxiety.',
            'prompt_2' => 'Every error logged protects +4 marks on exam day.',
            'prompt_3' => 'Start with a 5-minute easy problem to build rhythm.',
            'prompt_4' => 'Check sign and units before locking numericals.',
            'prompt_5' => '',
        ],
        'self_definition' => [
            'pillar_1' => 'Calm analytical solver under timed pressure',
            'pillar_2' => 'Consistent daily executor',
            'pillar_3' => '',
        ],
        'learning_ledger' => [
            ['id' => 'b1', 'subject' => 'Physics',     'chapter' => 'Electrostatics',          'error_type' => 'A', 'note' => 'Missed negative sign in potential difference', 'status' => 'reviewed', 'review_date' => $todayYmd],
            ['id' => 'b2', 'subject' => 'Physics',     'chapter' => 'Rotational Motion',       'error_type' => 'B', 'note' => 'Confused moment of inertia axis theorem',      'status' => 'reviewed', 'review_date' => $todayYmd],
            ['id' => 'b3', 'subject' => 'Chemistry',   'chapter' => 'Chemical Thermodynamics', 'error_type' => 'A', 'note' => 'Used J instead of kJ in delta G',              'status' => 'reviewed', 'review_date' => $todayYmd],
            ['id' => 'b4', 'subject' => 'Mathematics', 'chapter' => 'Definite Integration',    'error_type' => 'C', 'note' => 'Misread upper limit pi/2 as pi',               'status' => 'reviewed', 'review_date' => $todayYmd],
            ['id' => 'b5', 'subject' => 'Chemistry',   'chapter' => 'Coordination Compounds',  'error_type' => 'B', 'note' => 'Strong vs weak field ligand pairing',          'status' => 'reviewed', 'review_date' => $todayYmd],
            ['id' => 'b6', 'subject' => 'Physics',     'chapter' => 'Current Electricity',     'error_type' => 'A', 'note' => 'Dropped internal resistance in loop eq',       'status' => 'pending',  'review_date' => $todayYmd],
            ['id' => 'b7', 'subject' => 'Mathematics', 'chapter' => 'Matrices & Determinants', 'error_type' => 'C', 'note' => 'Skipped non-singular condition check',         'status' => 'pending',  'review_date' => $todayYmd],
            ['id' => 'b8', 'subject' => 'Physics',     'chapter' => 'Ray Optics',              'error_type' => 'D', 'note' => 'Ran out of time on lens combination Q',        'status' => 'pending',  'review_date' => $todayYmd],
        ],
    ];
    $nowSql = current_time('mysql');
    $wpdb->insert($p . 'cnm_universal_tool_states', [
        'student_id' => $studentId,
        'tool_type'  => 'rewire_workspace',
        'tool_key'   => 'default',
        'status'     => 'active',
        'progress'   => 65,
        'data'       => wp_json_encode($rewirePayload),
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);

    // 6. Seed 4 ascending disposable mock test scores for Boss Arena Ascension Curve & Accuracy Donut
    $scoreSeed = [
        [21, 'JEE Full Mock #1', 148.0, 300.0, 41, 16, 18],
        [14, 'JEE Full Mock #2', 172.0, 300.0, 46, 12, 17],
        [7,  'JEE Full Mock #3', 194.0, 300.0, 51, 10, 14],
        [2,  'JEE Full Mock #4', 218.0, 300.0, 56, 6,  13],
    ];
    foreach ($scoreSeed as [$daysAgo, $name, $obt, $maxM, $cor, $inc, $unatt]) {
        $dtYmd = gmdate('Y-m-d', $todayTs - ($daysAgo * 86400));
        $dtSql = gmdate('Y-m-d H:i:s', $todayTs - ($daysAgo * 86400));
        $wpdb->insert($p . 'cnm_test_scores', [
            'student_id'         => $studentId,
            'test_id'            => 0,
            'score_percentage'   => round(($obt / $maxM) * 100, 2),
            'submitted_at'       => $dtSql,
            'correct_count'      => $cor,
            'incorrect_count'    => $inc,
            'unattempted_count'  => $unatt,
            'score_obtained'     => $obt,
            'max_marks'          => $maxM,
            'time_taken_seconds' => 10200,
            'attempt_date'       => $dtYmd,
            'test_source'        => 'manual',
            'is_manual'          => 1,
            'test_name_custom'   => $name,
            'test_type'          => 'full_mock',
            'subject_stream'     => 'JEE',
            'test_scope'         => 'full',
        ]);
    }

    // 7. Start disposable student in Gamified Mode so all 9 screens render Gamified charts immediately
    if (function_exists('cnm_get_student_preferences')) {
        $prefs = cnm_get_student_preferences($studentId);
        $prefs['appearance']['dashboard_mode'] = 'gamified';
        $prefs['appearance']['theme'] = 'dark';
        update_user_meta($studentId, 'cnm_student_preferences', $prefs);
    }

    $ownShotDir  = getenv('CNM_SHOT_DIR') ?: 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\910adcea-2272-4fa2-9fe6-65cc55dc74f5';
    $copyShotDir = getenv('CNM_COPY_SHOT_DIR') ?: 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\e2724cfe-8e5f-4042-8ada-6367539953cf';

    putenv('CNM_BASE_URL=http://cnm-student-dashboard.local');
    putenv("CNM_TEST_USER={$email}");
    putenv("CNM_TEST_PASS={$password}");
    putenv("CNM_SHOT_DIR={$ownShotDir}");
    putenv("CNM_COPY_SHOT_DIR={$copyShotDir}");

    $jsPath = __DIR__ . DIRECTORY_SEPARATOR . 'GamifiedVisualsBrowserTest.js';
    $cmd = 'node ' . escapeshellarg($jsPath);
    passthru($cmd, $exitCode);

    // Verify local site returns HTTP 200
    $resp = wp_remote_get('http://cnm-student-dashboard.local', ['timeout' => 10, 'sslverify' => false]);
    $httpCode = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
    if ($httpCode !== 200) {
        fwrite(STDERR, "ERROR: Local site http://cnm-student-dashboard.local returned HTTP {$httpCode}\n");
        $exitCode = 1;
    } else {
        echo "  [PASS] Local site http://cnm-student-dashboard.local returned HTTP 200.\n";
    }
} finally {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $p = $wpdb->prefix;
    $cleanupTables = [
        'cnm_entitlements',
        'cnm_entitlement_audit_log',
        'cnm_xp_transactions',
        'cnm_leaderboard_entries',
        'cnm_student_badges',
        'cnm_quests',
        'cnm_focus_sessions',
        'cnm_focus_sessions_active',
        'cnm_universal_tool_states',
        'cnm_test_scores',
        'cnm_streaks',
    ];
    foreach ($cleanupTables as $tbl) {
        $full = $p . $tbl;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full)) === $full) {
            $wpdb->delete($full, ['student_id' => $studentId]);
        }
    }
    wp_delete_user($studentId);
    echo "  [PASS] Disposable student #{$studentId} and all seeded test rows completely cleaned up.\n";
}

if (!gv_check_academic_invariants($wpdb, 'Post-Test Audit')) {
    $exitCode = 1;
}

exit((int) $exitCode);
