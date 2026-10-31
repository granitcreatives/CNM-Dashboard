<?php
declare(strict_types=1);

/**
 * REFOCUS Rank Snapshot ("Topic readiness assessment") — Backend Domain, Schema 8.20.0,
 * Data Contract, Concurrency/Idempotency, Evidence & Read-Only Priority Acceptance Test
 */

define('WP_USE_THEMES', false);
require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Services\Refocus\RankSnapshotService;
use CNM\Dashboard\App\Services\Refocus\RefocusHomeService;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\TableInstaller;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\BlueprintReadModelService;
use CNM\Dashboard\Services\ChapterPriorityEngine;

global $wpdb;
$p = $wpdb->prefix;
$passed = 0;
$failed = 0;

function rstOk(bool $cond, string $label): void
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
 * Dispatch through the live WordPress REST server (`routes/web.php` + `Router` + Controllers).
 *
 * @param array<string, mixed> $params
 * @return array{status:int,data:mixed}
 */
function rstRest(string $method, string $route, array $params = [], string $ns = '/cnm-dashboard/v1'): array
{
    $req = new WP_REST_Request($method, $ns . $route);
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

/**
 * Verify all 4 protected historical DB invariants.
 */
function rstVerifyProtectedInvariants(string $stage): void
{
    global $wpdb, $p;

    $score167 = $wpdb->get_var("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167");
    rstOk($score167 !== null && abs((float) $score167 - 175.0) < 0.01, "[{$stage}] Protected invariant: student 96 score_id=167 == 175.00");

    $states96 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    rstOk($states96 === 17, "[{$stage}] Protected invariant: student 96 tool_states count == 17 (actual={$states96})");

    $row60Json = (string) $wpdb->get_var("SELECT data FROM {$p}cnm_universal_tool_states WHERE id = 60 AND student_id = 96 AND tool_type = 'rank_snapshot'");
    $row60 = json_decode($row60Json, true);
    rstOk(
        is_array($row60) && (($row60['grades']['db911cab1a368af1317bd2453ecdfa42'] ?? '') === 'C'),
        "[{$stage}] Protected invariant: student 96 rank_snapshot Row #60 preserved"
    );

    $row24 = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    rstOk($row24 === 1, "[{$stage}] Protected invariant: student 95 tool_state id=24 intact");

    $revRows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");
    rstOk($revRows === 2, "[{$stage}] Protected invariant: review_history rows (336, 337) intact");
}

echo "=================================================================\n";
echo "REFOCUS RANK SNAPSHOT — BACKEND & DATA CONTRACT ACCEPTANCE SUITE\n";
echo "=================================================================\n\n";

rest_get_server();
rstVerifyProtectedInvariants('PRE-MIGRATION');

echo "\n--- 1. Forward Migration 8.20.0 Execution & Schema Postconditions ---\n";
TableInstaller::install();

$dbVer = (string) get_option('_cnm_db_version', '');
rstOk(version_compare($dbVer, '8.20.0', '>='), "Schema upgraded cleanly to >= 8.20.0 (actual={$dbVer})");

$topicCols = $wpdb->get_col("SHOW COLUMNS FROM {$p}cnm_academic_topics", 0) ?: [];
foreach (['chapter_key', 'class_level', 'exam_scope', 'sort_order', 'is_test_fixture'] as $col) {
    rstOk(in_array($col, $topicCols, true), "wp_cnm_academic_topics has additive column `{$col}`");
}

$subCols = $wpdb->get_col("SHOW COLUMNS FROM {$p}cnm_academic_sub_topics", 0) ?: [];
foreach (['is_required', 'sort_order', 'is_test_fixture'] as $col) {
    rstOk(in_array($col, $subCols, true), "wp_cnm_academic_sub_topics has additive column `{$col}`");
}

$actionsTableExists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $p . 'cnm_rank_snapshot_actions'));
rstOk($actionsTableExists === ($p . 'cnm_rank_snapshot_actions'), "Idempotent ledger table `{$p}cnm_rank_snapshot_actions` exists");

$createdUsers = [];
$createdCourseIds = [];
$createdLessonIds = [];
$createdCheckpointIds = [];
$createdQuestionIds = [];
$createdAttemptIds = [];
$createdTopicIds = [];
$createdSubTopicIds = [];
$createdScoreIds = [];
$runTag = 'rs_' . time() . '_' . wp_rand(1000, 9999);

$makeUser = static function (string $role, string $label, string $exam = 'JEE', string $class = 'Class 11') use (&$createdUsers, $runTag): int {
    $login = $label . '_' . $runTag;
    $uid = wp_insert_user([
        'user_login'   => $login,
        'user_pass'    => wp_generate_password(20, true),
        'user_email'   => $login . '@example.local',
        'display_name' => ucfirst($label) . ' RS Fixture',
        'role'         => $role,
    ]);
    if (is_wp_error($uid)) {
        throw new RuntimeException('Failed to create fixture user: ' . $uid->get_error_message());
    }
    $uid = (int) $uid;
    $createdUsers[] = $uid;
    update_user_meta($uid, 'cnm_is_test_fixture', '1');
    update_user_meta($uid, 'cnm_onboarding_completed', '1');
    if ($role === 'student') {
        update_user_meta($uid, 'cnm_target_exam', $exam);
        update_user_meta($uid, 'cnm_class', $class);
        update_user_meta($uid, 'cnm_academic_class', str_contains($class, '12') ? '12' : '11');
    }
    return $uid;
};

try {
    $entRepo = new EntitlementRepository($wpdb);
    $toolRepo = new UniversalToolRepository();
    $practiceRepo = new PracticeLoopRepository($wpdb);
    $homeService = new RefocusHomeService();
    $rsService = new RankSnapshotService();

    $adminId         = $makeUser('administrator', 'admin');
    $jeeStudentId    = $makeUser('student', 'jee_stu', 'JEE', 'Class 11');
    $neetStudentId   = $makeUser('student', 'neet_stu', 'NEET', 'Class 12');
    $otherStudentId  = $makeUser('student', 'other_stu', 'JEE', 'Class 11');
    $unentitledStuId = $makeUser('student', 'no_ent_stu', 'JEE', 'Class 11');
    $linkedParentId  = $makeUser('parent', 'linked_par');
    $unlinkedParId   = $makeUser('parent', 'unlinked_par');

    // Grant REFOCUS + REINFORCE + RECONNECT entitlements to primary JEE student, REFOCUS to NEET & otherStudent
    $entRepo->grantEntitlement($jeeStudentId, 'refocus', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($jeeStudentId, 'reinforce', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($jeeStudentId, 'reconnect', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($neetStudentId, 'refocus', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($otherStudentId, 'refocus', ['source' => 'rst_test', 'is_unlimited' => true]);

    // Link parent -> jeeStudentId
    $wpdb->insert($p . 'cnm_parent_student_mappings', [
        'parent_id'  => $linkedParentId,
        'student_id' => $jeeStudentId,
    ]);

    echo "\n--- 2. Authentication, Entitlement, Foreign-Student & Parent Read-Only Policy ---\n";
    wp_set_current_user(0);
    $anonRead = rstRest('GET', '/refocus/rank-snapshot');
    $anonWrite = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id' => 'anon_1', 'item_scope' => 'chapter', 'item_id' => 'abc', 'rating' => 'C',
    ]);
    rstOk($anonRead['status'] === 401, 'Anonymous GET /refocus/rank-snapshot rejected with 401');
    rstOk($anonWrite['status'] === 401, 'Anonymous POST /refocus/rank-snapshot/rate rejected with 401');

    wp_set_current_user($unentitledStuId);
    $noEntRead = rstRest('GET', '/refocus/rank-snapshot');
    $noEntWrite = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id' => 'noent_1', 'item_scope' => 'chapter', 'item_id' => 'abc', 'rating' => 'C',
    ]);
    rstOk($noEntRead['status'] === 403 && (($noEntRead['data']['error_code'] ?? '') === 'entitlement_required'), 'Unentitled student GET rejected with 403 entitlement_required');
    rstOk($noEntWrite['status'] === 403, 'Unentitled student POST /rate rejected with 403');

    wp_set_current_user($otherStudentId);
    $foreignRead = rstRest('GET', '/refocus/rank-snapshot', ['target_student_id' => $jeeStudentId]);
    $foreignWrite = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'target_student_id' => $jeeStudentId,
        'action_id'         => 'for_1',
        'item_scope'        => 'chapter',
        'item_id'           => 'abc',
        'rating'            => 'C',
    ]);
    rstOk($foreignRead['status'] === 403, 'Foreign student cannot read another student Rank Snapshot (403)');
    rstOk($foreignWrite['status'] === 403, 'Foreign student cannot mutate another student Rank Snapshot (403)');

    wp_set_current_user($unlinkedParId);
    $unlinkedParRead = rstRest('GET', '/refocus/rank-snapshot', ['target_student_id' => $jeeStudentId]);
    rstOk($unlinkedParRead['status'] === 403, 'Unlinked parent rejected with 403');

    wp_set_current_user($linkedParentId);
    $linkedParRead = rstRest('GET', '/refocus/rank-snapshot', ['target_student_id' => $jeeStudentId]);
    rstOk(
        $linkedParRead['status'] === 200 && (($linkedParRead['data']['can_edit'] ?? true) === false),
        'Verified linked parent allowed read-only view (200, can_edit=false)'
    );
    $linkedParRate = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'target_student_id' => $jeeStudentId,
        'action_id'         => 'par_rate_1',
        'item_scope'        => 'chapter',
        'item_id'           => 'abc',
        'rating'            => 'A',
    ]);
    $linkedParClear = rstRest('POST', '/refocus/rank-snapshot/clear', [
        'target_student_id' => $jeeStudentId,
        'action_id'         => 'par_clr_1',
        'item_scope'        => 'chapter',
        'item_id'           => 'abc',
    ]);
    $linkedParUndo = rstRest('POST', '/refocus/rank-snapshot/undo', [
        'target_student_id' => $jeeStudentId,
        'action_id'         => 'par_undo_1',
        'item_scope'        => 'chapter',
        'item_id'           => 'abc',
        'restore_rating'    => 'A',
    ]);
    rstOk($linkedParRate['status'] === 403 && (($linkedParRate['data']['error_code'] ?? '') === 'parent_write_forbidden'), 'Parent POST /rate strictly refused with 403 parent_write_forbidden');
    rstOk($linkedParClear['status'] === 403, 'Parent POST /clear strictly refused with 403');
    rstOk($linkedParUndo['status'] === 403, 'Parent POST /undo strictly refused with 403');

    echo "\n--- 3. Syllabus Configuration (JEE vs NEET) & Honest Missing-Subtopic Fallback ---\n";
    wp_set_current_user($neetStudentId);
    $neetRes = rstRest('GET', '/refocus/rank-snapshot');
    $neetSubjects = array_column($neetRes['data']['subjects'] ?? [], 'subject_name');
    rstOk($neetSubjects === ['Physics', 'Chemistry', 'Biology'], 'NEET student sees Physics, Chemistry, Biology (Mathematics NOT hardcoded)');

    wp_set_current_user($jeeStudentId);
    $jeeRes = rstRest('GET', '/refocus/rank-snapshot');
    $jeeSubjects = array_column($jeeRes['data']['subjects'] ?? [], 'subject_name');
    rstOk($jeeSubjects === ['Physics', 'Chemistry', 'Mathematics'], 'JEE Class 11 student sees Physics, Chemistry, Mathematics');
    rstOk(($jeeRes['data']['rating_guide']['expanded_by_default'] ?? false) === true, 'First-time student has Rating Guide expanded by default');

    $physSubject = $jeeRes['data']['subjects'][0];
    $firstPhysChap = $physSubject['chapters'][0]; // Units & Measurements (unconfigured subtopics)
    $rotChap = null;
    $gravChap = null;
    foreach ($physSubject['chapters'] as $ch) {
        if (stripos($ch['display_title'], 'Rotational Motion') !== false) {
            $rotChap = $ch;
        } elseif (stripos($ch['display_title'], 'Gravitation') !== false) {
            $gravChap = $ch;
        }
    }
    rstOk($firstPhysChap['subtopics_configured'] === false && empty($firstPhysChap['subtopics']), 'Unauthored chapter honestly reports subtopics_configured=false with zero fabricated subtopics');
    rstOk($firstPhysChap['chapter_item']['rating'] === null && $firstPhysChap['chapter_item']['is_rated'] === false, 'Unrated chapter starts with rating=null (never preselected as N/A)');
    rstOk($rotChap !== null && $gravChap !== null, 'Located canonical Rotational Motion and Gravitation chapters');

    // Verify chapter-level assessment works cleanly when subtopics are not configured
    $chapRateRes = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'chap_rate_' . $runTag,
        'item_scope'             => 'chapter',
        'item_id'                => $firstPhysChap['chap_id'],
        'rating'                 => 'B',
        'expected_item_revision' => 0,
    ]);
    rstOk(
        $chapRateRes['status'] === 200
        && (($chapRateRes['data']['item']['rating'] ?? '') === 'B')
        && (($chapRateRes['data']['chapter']['coverage_state'] ?? '') === 'fully_rated'),
        'Unconfigured chapter preserves working chapter-level readiness rating (B)'
    );

    echo "\n--- 4. Legacy Chapter Grade Preservation & Canonical Subtopic Authoring ---\n";
    // Save a legacy chapter grade on Rotational Motion BEFORE subtopics are authored
    $legacySave = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'legacy_rot_' . $runTag,
        'item_scope'             => 'chapter',
        'item_id'                => $rotChap['chap_id'],
        'rating'                 => 'B',
        'expected_item_revision' => 0,
    ]);
    rstOk($legacySave['status'] === 200, 'Saved legacy chapter-level rating B on Rotational Motion');

    // Non-admin cannot author curriculum subtopics
    $stuTaxAttempt = rstRest('POST', '/courses/admin/taxonomy/chapter-subtopics', [
        'subject_id'  => 2,
        'chapter_key' => $rotChap['chap_id'],
        'topic_name'  => 'Rotational Motion',
        'subtopics'   => [['sub_topic_name' => 'Torque']],
    ]);
    rstOk($stuTaxAttempt['status'] === 403, 'Non-admin denied curriculum subtopic authoring (403)');

    // Admin authors 4 required disposable fixture subtopics for Rotational Motion + 2 for Gravitation
    wp_set_current_user($adminId);
    $rotTaxRes = rstRest('POST', '/courses/admin/taxonomy/chapter-subtopics', [
        'subject_id'      => 2,
        'chapter_key'     => $rotChap['chap_id'],
        'topic_name'      => 'Rotational Motion',
        'class_level'     => 'Class 11',
        'exam_scope'      => 'JEE',
        'is_test_fixture' => true,
        'subtopics'       => [
            ['sub_topic_name' => 'Torque and angular acceleration', 'sort_order' => 1, 'is_required' => true],
            ['sub_topic_name' => 'Moment of inertia',               'sort_order' => 2, 'is_required' => true],
            ['sub_topic_name' => 'Parallel-axis theorem',           'sort_order' => 3, 'is_required' => true],
            ['sub_topic_name' => 'Conservation of angular momentum','sort_order' => 4, 'is_required' => true],
        ],
    ]);
    $rotChapterObj = $rotTaxRes['data']['chapter'] ?? [];
    rstOk($rotTaxRes['status'] === 200 && count($rotChapterObj['subtopics'] ?? []) === 4, 'Admin authored 4 required subtopics on Rotational Motion via canonical chapter_key');
    $rotTopicId = (int) ($rotChapterObj['topic_id'] ?? 0);
    $createdTopicIds[] = $rotTopicId;
    $rotSubs = $rotChapterObj['subtopics'] ?? [];
    foreach ($rotSubs as $s) {
        $createdSubTopicIds[] = (int) $s['sub_topic_id'];
    }

    $gravTaxRes = rstRest('POST', '/courses/admin/taxonomy/chapter-subtopics', [
        'subject_id'      => 2,
        'chapter_key'     => $gravChap['chap_id'],
        'topic_name'      => 'Gravitation',
        'class_level'     => 'Class 11',
        'exam_scope'      => 'JEE',
        'is_test_fixture' => true,
        'subtopics'       => [
            ['sub_topic_name' => 'Universal law of gravitation', 'sort_order' => 1, 'is_required' => true],
            ['sub_topic_name' => 'Orbital velocity & satellites', 'sort_order' => 2, 'is_required' => true],
        ],
    ]);
    $gravChapterObj = $gravTaxRes['data']['chapter'] ?? [];
    rstOk($gravTaxRes['status'] === 200 && count($gravChapterObj['subtopics'] ?? []) === 2, 'Admin authored 2 required subtopics on Gravitation');
    $gravTopicId = (int) ($gravChapterObj['topic_id'] ?? 0);
    $createdTopicIds[] = $gravTopicId;
    $gravSubs = $gravChapterObj['subtopics'] ?? [];
    foreach ($gravSubs as $s) {
        $createdSubTopicIds[] = (int) $s['sub_topic_id'];
    }

    // Verify non-fixture student NEVER sees `is_test_fixture = 1` taxonomy rows
    $nonFixtureCourseRepo = new CourseRepository($entRepo, $wpdb);
    $pubTaxonomy = $nonFixtureCourseRepo->getAllAcademicTaxonomy();
    $leakedFixtureTopic = false;
    foreach (($pubTaxonomy['topics'] ?? []) as $tRow) {
        if (in_array((int) ($tRow['topic_id'] ?? 0), $createdTopicIds, true)) {
            $leakedFixtureTopic = true;
        }
    }
    rstOk(!$leakedFixtureTopic, 'Disposable is_test_fixture=1 subtopic taxonomy is completely invisible to non-fixture queries');

    // Re-read Rank Snapshot for JEE fixture student and verify legacy grade preservation without subtopic copying
    wp_set_current_user($jeeStudentId);
    $afterTaxRead = rstRest('GET', '/refocus/rank-snapshot', ['subject' => 'physics', 'chapter' => $rotChap['chap_id']]);
    $rotAfter = null;
    foreach ($afterTaxRead['data']['subjects'][0]['chapters'] as $cObj) {
        if ($cObj['chap_id'] === $rotChap['chap_id']) {
            $rotAfter = $cObj;
            break;
        }
    }
    rstOk($rotAfter !== null && $rotAfter['subtopics_configured'] === true && count($rotAfter['subtopics']) === 4, 'Rotational Motion now renders 4 authored subtopics');
    $anyCopied = false;
    foreach ($rotAfter['subtopics'] as $stItem) {
        if ($stItem['rating'] !== null) {
            $anyCopied = true;
        }
    }
    rstOk(!$anyCopied, 'Legacy chapter grade B was NOT copied onto any subtopic (all 4 subtopics remain Unrated/null)');
    rstOk(
        $rotAfter['legacy_chapter_rating'] === 'B'
        && $rotAfter['coverage_state'] === 'partially_rated'
        && !empty($rotAfter['legacy_notice']),
        'Legacy chapter grade B is preserved and honestly disclosed as partially_rated (0 of 4 subtopics rated)'
    );

    echo "\n--- 5. Rating Validation, N/A->C->B->A Saves, Idempotency, 409 Concurrency & Clear + Undo ---\n";
    $sub1Id = (string) $rotSubs[0]['sub_topic_id'];
    $sub2Id = (string) $rotSubs[1]['sub_topic_id'];
    $sub3Id = (string) $rotSubs[2]['sub_topic_id'];
    $sub4Id = (string) $rotSubs[3]['sub_topic_id'];

    foreach (['D', 'E', '', 'unrated', 'MASTERED'] as $badRating) {
        $badRes = rstRest('POST', '/refocus/rank-snapshot/rate', [
            'action_id'  => 'bad_' . md5((string) $badRating) . '_' . $runTag,
            'item_scope' => 'subtopic',
            'item_id'    => $sub1Id,
            'rating'     => $badRating,
        ]);
        rstOk($badRes['status'] === 400, "Invalid rating value '{$badRating}' rejected server-side with 400");
    }

    $xpBefore = (int) get_user_meta($jeeStudentId, 'cnm_student_xp', true);

    // Rate Subtopic 1 -> B, Subtopic 2 -> C, Subtopic 4 -> N/A (leaving Subtopic 3 Unrated!)
    $rateSub1ActionId = 'rate_s1_' . $runTag;
    $r1 = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => $rateSub1ActionId,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub1Id,
        'rating'                 => 'B',
        'expected_item_revision' => 0,
    ]);
    rstOk(
        $r1['status'] === 200
        && (($r1['data']['item']['rating'] ?? '') === 'B')
        && (($r1['data']['item']['item_revision'] ?? 0) === 1)
        && !empty($r1['data']['item']['rated_date_label']),
        'Subtopic 1 rated B with confirmed date label and item_revision=1'
    );

    // Count history snapshots before idempotent replay
    $histBeforeReplay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'rank_snapshot'",
        $jeeStudentId
    ));

    // Replay exact same action_id + payload
    $r1Replay = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => $rateSub1ActionId,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub1Id,
        'rating'                 => 'B',
        'expected_item_revision' => 0,
    ]);
    $histAfterReplay = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_history WHERE student_id = %d AND tool_type = 'rank_snapshot'",
        $jeeStudentId
    ));
    rstOk(
        $r1Replay['status'] === 200
        && !empty($r1Replay['data']['replayed'])
        && (($r1Replay['data']['item']['item_revision'] ?? 0) === 1)
        && $histAfterReplay === $histBeforeReplay,
        'Idempotent action_id replay returns deterministic response with zero duplicate history rows or revision bumps'
    );

    // Mutated payload under same action_id -> 409 replay_payload_mismatch
    $r1Mismatch = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => $rateSub1ActionId,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub1Id,
        'rating'                 => 'A',
        'expected_item_revision' => 0,
    ]);
    rstOk(
        $r1Mismatch['status'] === 409 && (($r1Mismatch['data']['error_code'] ?? '') === 'replay_payload_mismatch'),
        'Reusing action_id with mutated rating payload rejected with 409 replay_payload_mismatch'
    );

    // Rate Subtopic 2 -> C and Subtopic 4 -> N/A (per-item atomic merge preserves Subtopic 1 = B)
    $r2 = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rate_s2_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub2Id,
        'rating'                 => 'C',
        'expected_item_revision' => 0,
    ]);
    $r4 = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rate_s4_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub4Id,
        'rating'                 => 'N/A',
        'expected_item_revision' => 0,
    ]);
    rstOk($r2['status'] === 200 && $r4['status'] === 200, 'Subtopic 2 rated C and Subtopic 4 rated explicit N/A');
    rstOk(
        (($r4['data']['chapter']['rated_subtopics_count'] ?? 0) === 3)
        && (($r4['data']['chapter']['coverage_state'] ?? '') === 'partially_rated')
        && (($r4['data']['chapter']['status_label'] ?? '') === '3 of 4 subtopics rated'),
        'Chapter with 3 of 4 subtopics rated (including N/A) is counted as partially_rated (3 of 4 subtopics rated)'
    );

    // Rate Subtopic 3 -> A -> chapter becomes fully_rated!
    $r3 = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rate_s3_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'rating'                 => 'A',
        'expected_item_revision' => 0,
    ]);
    rstOk(
        $r3['status'] === 200
        && (($r3['data']['chapter']['coverage_state'] ?? '') === 'fully_rated')
        && (($r3['data']['chapter']['status_label'] ?? '') === 'All 4 subtopics rated'),
        'Once all 4 required subtopics have explicit ratings (B, C, A, N/A), chapter transitions to fully_rated'
    );

    $xpAfter = (int) get_user_meta($jeeStudentId, 'cnm_student_xp', true);
    rstOk($xpAfter === $xpBefore, 'Zero XP awarded for rating topics');

    // Two-tab stale expected_item_revision conflict on Subtopic 1 (currently at item_revision = 1)
    $staleTabConflict = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'stale_tab_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub1Id,
        'rating'                 => 'A',
        'expected_item_revision' => 0,
    ]);
    rstOk(
        $staleTabConflict['status'] === 409
        && (($staleTabConflict['data']['error_code'] ?? '') === 'item_revision_conflict')
        && (($staleTabConflict['data']['server_item']['rating'] ?? '') === 'B')
        && (($staleTabConflict['data']['server_item']['item_revision'] ?? 0) === 1),
        'Stale two-tab update rejected with 409 item_revision_conflict and returns authoritative server_item (B, rev 1)'
    );

    // Clear Subtopic 3 -> returns to Unrated (null, NEVER N/A!) and drops chapter back to partially_rated
    $clr3 = rstRest('POST', '/refocus/rank-snapshot/clear', [
        'action_id'              => 'clr_s3_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'expected_item_revision' => 1,
    ]);
    rstOk(
        $clr3['status'] === 200
        && ($clr3['data']['item']['rating'] === null)
        && ($clr3['data']['cleared_rating'] === 'A')
        && (($clr3['data']['chapter']['coverage_state'] ?? '') === 'partially_rated'),
        'Clear rating removes subtopic rating back to Unrated (null != N/A) and updates chapter coverage immediately'
    );

    // Undo restores Subtopic 3 back to A
    $undo3 = rstRest('POST', '/refocus/rank-snapshot/undo', [
        'action_id'              => 'undo_s3_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'expected_item_revision' => (int) $clr3['data']['undo_expected_revision'],
        'restore_rating'         => 'A',
    ]);
    rstOk(
        $undo3['status'] === 200
        && (($undo3['data']['item']['rating'] ?? '') === 'A')
        && (($undo3['data']['chapter']['coverage_state'] ?? '') === 'fully_rated'),
        'Undo restores cleared rating A and returns chapter to fully_rated'
    );

    // Superseded Undo protection: Clear Subtopic 3 (rev 3 -> 4), then another tab saves 'B' (rev 4 -> 5), then stale Undo tries rev 4 -> 409 undo_superseded!
    $clr3Again = rstRest('POST', '/refocus/rank-snapshot/clear', [
        'action_id'              => 'clr_s3_again_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'expected_item_revision' => (int) $undo3['data']['item']['item_revision'],
    ]);
    $staleUndoRev = (int) $clr3Again['data']['undo_expected_revision'];
    $newerRate3 = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'newer_s3_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'rating'                 => 'B',
        'expected_item_revision' => $staleUndoRev,
    ]);
    rstOk($newerRate3['status'] === 200, 'Saved newer rating B on Subtopic 3 from another tab');

    $supersededUndo = rstRest('POST', '/refocus/rank-snapshot/undo', [
        'action_id'              => 'stale_undo_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'expected_item_revision' => $staleUndoRev,
        'restore_rating'         => 'A',
    ]);
    rstOk(
        $supersededUndo['status'] === 409 && (($supersededUndo['data']['error_code'] ?? '') === 'undo_superseded'),
        'Stale Undo after newer rating rejected with 409 undo_superseded without clobbering B'
    );

    // Clear Subtopic 3 once more so Rotational Motion has: Sub1=B, Sub2=C, Sub3=Unrated, Sub4=N/A, and rate Gravitation Sub1=A
    rstRest('POST', '/refocus/rank-snapshot/clear', [
        'action_id'              => 'clr_s3_final_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub3Id,
        'expected_item_revision' => (int) $newerRate3['data']['item']['item_revision'],
    ]);
    $gravSub1Id = (string) $gravSubs[0]['sub_topic_id'];
    rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rate_g1_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $gravSub1Id,
        'rating'                 => 'A',
        'expected_item_revision' => 0,
    ]);

    echo "\n--- 6. Separate REINFORCE Question Evidence, Access Control, Unfinished Redaction & Discrepancy ---\n";
    $nowSql = current_time('mysql');
    // Create disposable RECONNECT concept lesson + REINFORCE practice lesson linked via linked_concept_lesson_id
    $wpdb->insert($p . 'cnm_courses', [
        'slug'         => 'reconnect-phys-' . $runTag,
        'title'        => 'RECONNECT Mechanics Fixture',
        'product_code' => 'reconnect',
        'status'       => 'published',
        'created_by'   => $adminId,
        'created_at'   => $nowSql,
        'updated_at'   => $nowSql,
    ]);
    $recCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $recCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $recCourseId,
        'slug'       => 'rot-concepts-' . $runTag,
        'title'      => 'Rotational Dynamics Core Concepts',
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $conceptLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $conceptLessonId;
    $nonFixtureCourseRepo->saveLessonMeta($conceptLessonId, [
        'subject_id'   => 2,
        'topic_id'     => $rotTopicId,
        'sub_topic_id' => (int) $sub1Id,
    ]);

    $wpdb->insert($p . 'cnm_courses', [
        'slug'         => 'reinforce-phys-' . $runTag,
        'title'        => 'REINFORCE Mechanics Practice',
        'product_code' => 'reinforce',
        'status'       => 'published',
        'created_by'   => $adminId,
        'created_at'   => $nowSql,
        'updated_at'   => $nowSql,
    ]);
    $reiCourseId = (int) $wpdb->insert_id;
    $createdCourseIds[] = $reiCourseId;

    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $reiCourseId,
        'slug'       => 'mechanics-practice-' . $runTag,
        'title'      => 'Mechanics practice',
        'status'     => 'published',
        'sort_order' => 1,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $practiceLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $practiceLessonId;
    $nonFixtureCourseRepo->saveLessonMeta($practiceLessonId, [
        'subject_id'               => 2,
        'topic_id'                 => $rotTopicId,
        'sub_topic_id'             => (int) $sub1Id,
        'linked_concept_lesson_id' => $conceptLessonId,
    ]);

    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'  => $practiceLessonId,
        'title'      => 'Moment of Inertia Drill',
        'status'     => 'published',
        'created_by' => $adminId,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $chkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $chkId;

    // 4 questions mapped to Subtopic 2 (Moment of inertia) + 1 chapter-only question (sub_topic_id = NULL)
    $qIds = [];
    for ($qi = 1; $qi <= 5; $qi++) {
        $mappedSub = ($qi <= 4) ? (int) $sub2Id : null;
        $wpdb->insert($p . 'cnm_checkpoint_questions', [
            'checkpoint_id'     => $chkId,
            'question_text'     => "Fixture Question {$qi} on Rotational Motion",
            'choices'           => wp_json_encode(['A' => 'Opt A', 'B' => 'Opt B']),
            'correct_choice_id' => 'A',
            'explanation'       => "Secret worked explanation {$qi}",
            'subject_id'        => 2,
            'topic_id'          => $rotTopicId,
            'sub_topic_id'      => $mappedSub,
            'sort_order'        => $qi,
            'created_at'        => $nowSql,
            'updated_at'        => $nowSql,
        ]);
        $qIds[$qi] = (int) $wpdb->insert_id;
        $createdQuestionIds[] = $qIds[$qi];
    }

    $snapQuestions = [];
    for ($qi = 1; $qi <= 5; $qi++) {
        $snapQuestions[] = [
            'id'                => $qIds[$qi],
            'question_text'     => "Fixture Question {$qi} on Rotational Motion",
            'correct_choice_id' => 'A',
            'explanation'       => "Secret worked explanation {$qi}",
            'subject_id'        => 2,
            'topic_id'          => $rotTopicId,
            'sub_topic_id'      => ($qi <= 4) ? (int) $sub2Id : null,
            'sort_order'        => $qi,
        ];
    }

    // Completed attempt on chkId:
    // Q1: Independent + Correct
    // Q2: Independent + Incorrect
    // Q3: Assisted (hint_viewed) + Correct
    // Q4: Solution viewed + Correct
    // Q5: Chapter-only (sub_topic_id=null) + Independent Correct -> MUST NOT inflate Subtopic 2!
    $detailedResults = [
        ['question_id' => $qIds[1], 'student_answer' => 'A', 'is_correct' => true],
        ['question_id' => $qIds[2], 'student_answer' => 'B', 'is_correct' => false],
        ['question_id' => $qIds[3], 'student_answer' => 'A', 'is_correct' => true],
        ['question_id' => $qIds[4], 'student_answer' => 'A', 'is_correct' => true],
        ['question_id' => $qIds[5], 'student_answer' => 'A', 'is_correct' => true],
    ];
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'     => wp_generate_uuid4(),
        'action_id'        => 'att_c1_' . $runTag,
        'checkpoint_id'    => $chkId,
        'lesson_id'        => $practiceLessonId,
        'student_id'       => $jeeStudentId,
        'attempt_number'   => 1,
        'status'           => 'completed',
        'score_percentage' => 80.0,
        'snapshot_data'    => wp_json_encode(['questions' => $snapQuestions]),
        'detailed_results' => wp_json_encode($detailedResults),
        'created_at'       => $nowSql,
        'submitted_at'     => $nowSql,
        'updated_at'       => $nowSql,
    ]);
    $createdAttemptIds[] = (int) $wpdb->insert_id;

    // Record engagement modes: Q3 assisted (hint), Q4 solution_viewed
    $practiceRepo->recordEvent($jeeStudentId, $practiceLessonId, $chkId, 1, $qIds[3], PracticeLoopRepository::EVENT_HINT, 'ev_h_' . $runTag);
    $practiceRepo->recordEvent($jeeStudentId, $practiceLessonId, $chkId, 1, $qIds[4], PracticeLoopRepository::EVENT_SOLUTION, 'ev_s_' . $runTag);

    // Also insert a manual aggregate test score row to confirm it never fabricates subtopic evidence on Subtopic 3
    $wpdb->insert($p . 'cnm_test_scores', [
        'student_id'       => $jeeStudentId,
        'test_id'          => 0,
        'score_percentage' => 70.00,
        'score_obtained'   => 210,
        'subject_id'       => 2,
        'topic_id'         => $rotTopicId,
        'sub_topic_id'     => null,
        'test_scope'       => 'chapter',
        'test_source'      => 'manual',
        'submitted_at'     => $nowSql,
    ]);
    $createdScoreIds[] = (int) $wpdb->insert_id;

    // Also create a second checkpoint on Gravitation Subtopic 1 (rated A!) with 0 of 3 independent correct (to verify gentle discrepancy prompt)
    // AND a third checkpoint on Subtopic 4 with an IN-PROGRESS attempt (to verify unfinished answer-key protection!)
    $wpdb->insert($p . 'cnm_course_lessons', [
        'course_id'  => $reiCourseId,
        'slug'       => 'grav-practice-' . $runTag,
        'title'      => 'Gravitation advanced drill',
        'status'     => 'published',
        'sort_order' => 2,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $gravLessonId = (int) $wpdb->insert_id;
    $createdLessonIds[] = $gravLessonId;
    $nonFixtureCourseRepo->saveLessonMeta($gravLessonId, [
        'subject_id'   => 2,
        'topic_id'     => $gravTopicId,
        'sub_topic_id' => (int) $gravSub1Id,
    ]);

    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'  => $gravLessonId,
        'title'      => 'Gravitation Tough Drill',
        'status'     => 'published',
        'created_by' => $adminId,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $gravChkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $gravChkId;

    $gravSnapQs = [];
    $gravResRows = [];
    for ($gi = 1; $gi <= 3; $gi++) {
        $wpdb->insert($p . 'cnm_checkpoint_questions', [
            'checkpoint_id'     => $gravChkId,
            'question_text'     => "Gravitation Q{$gi}",
            'choices'           => wp_json_encode(['A' => '1', 'B' => '2']),
            'correct_choice_id' => 'A',
            'explanation'       => "Gravitation explanation {$gi}",
            'subject_id'        => 2,
            'topic_id'          => $gravTopicId,
            'sub_topic_id'      => (int) $gravSub1Id,
            'sort_order'        => $gi,
            'created_at'        => $nowSql,
            'updated_at'        => $nowSql,
        ]);
        $gqid = (int) $wpdb->insert_id;
        $createdQuestionIds[] = $gqid;
        $gravSnapQs[] = ['id' => $gqid, 'question_text' => "Gravitation Q{$gi}", 'topic_id' => $gravTopicId, 'sub_topic_id' => (int) $gravSub1Id, 'sort_order' => $gi];
        $gravResRows[] = ['question_id' => $gqid, 'student_answer' => 'B', 'is_correct' => false];
    }
    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'     => wp_generate_uuid4(),
        'action_id'        => 'att_grav_' . $runTag,
        'checkpoint_id'    => $gravChkId,
        'lesson_id'        => $gravLessonId,
        'student_id'       => $jeeStudentId,
        'attempt_number'   => 1,
        'status'           => 'completed',
        'score_percentage' => 0.0,
        'snapshot_data'    => wp_json_encode(['questions' => $gravSnapQs]),
        'detailed_results' => wp_json_encode($gravResRows),
        'created_at'       => $nowSql,
        'submitted_at'     => $nowSql,
        'updated_at'       => $nowSql,
    ]);
    $createdAttemptIds[] = (int) $wpdb->insert_id;

    // Unfinished in_progress attempt on Subtopic 4
    $wpdb->insert($p . 'cnm_checkpoints', [
        'lesson_id'  => $practiceLessonId,
        'title'      => 'Angular Momentum In-Progress Check',
        'status'     => 'published',
        'created_by' => $adminId,
        'created_at' => $nowSql,
        'updated_at' => $nowSql,
    ]);
    $inProgChkId = (int) $wpdb->insert_id;
    $createdCheckpointIds[] = $inProgChkId;

    $wpdb->insert($p . 'cnm_checkpoint_questions', [
        'checkpoint_id'     => $inProgChkId,
        'question_text'     => 'Unfinished angular momentum question',
        'choices'           => wp_json_encode(['A' => 'Yes', 'B' => 'No']),
        'correct_choice_id' => 'A',
        'explanation'       => 'TOP_SECRET_UNFINISHED_EXPLANATION',
        'subject_id'        => 2,
        'topic_id'          => $rotTopicId,
        'sub_topic_id'      => (int) $sub4Id,
        'sort_order'        => 1,
        'created_at'        => $nowSql,
        'updated_at'        => $nowSql,
    ]);
    $inProgQid = (int) $wpdb->insert_id;
    $createdQuestionIds[] = $inProgQid;

    $wpdb->insert($p . 'cnm_checkpoint_attempts', [
        'attempt_uuid'  => wp_generate_uuid4(),
        'action_id'     => 'att_inp_' . $runTag,
        'checkpoint_id' => $inProgChkId,
        'lesson_id'     => $practiceLessonId,
        'student_id'    => $jeeStudentId,
        'attempt_number'=> 1,
        'status'        => 'in_progress',
        'snapshot_data' => wp_json_encode(['questions' => [[
            'id'                => $inProgQid,
            'question_text'     => 'Unfinished angular momentum question',
            'correct_choice_id' => 'A',
            'explanation'       => 'TOP_SECRET_UNFINISHED_EXPLANATION',
            'topic_id'          => $rotTopicId,
            'sub_topic_id'      => (int) $sub4Id,
            'sort_order'        => 1,
        ]]]),
        'saved_answers' => wp_json_encode([$inProgQid => 'B']),
        'created_at'    => $nowSql,
        'updated_at'    => $nowSql,
    ]);
    $createdAttemptIds[] = (int) $wpdb->insert_id;

    // Fetch Rank Snapshot & Evidence Drawer and verify all evidence rules
    $evSnap = rstRest('GET', '/refocus/rank-snapshot', ['subject' => 'physics', 'chapter' => $rotChap['chap_id']]);
    $rotEvChap = null;
    $gravEvChap = null;
    foreach ($evSnap['data']['subjects'][0]['chapters'] as $ch) {
        if ($ch['chap_id'] === $rotChap['chap_id']) {
            $rotEvChap = $ch;
        } elseif ($ch['chap_id'] === $gravChap['chap_id']) {
            $gravEvChap = $ch;
        }
    }
    $sub2Row = $rotEvChap['subtopics'][1]; // Moment of inertia
    $sub3Row = $rotEvChap['subtopics'][2]; // Parallel-axis theorem (no mapped questions)
    rstOk(
        ($sub2Row['evidence']['primary_line'] ?? '') === 'Independent answers: 1 of 2 correct'
        && ($sub2Row['evidence']['assisted_line'] ?? '') === '1 assisted · 1 solution viewed',
        'Subtopic 2 separates independent solves (1 of 2 correct) from assisted/solution-viewed (1 assisted · 1 solution viewed) and excludes chapter-only Q5'
    );
    rstOk(
        $sub3Row['evidence']['has_evidence'] === false
        && ($sub3Row['evidence']['empty_label'] ?? '') === 'No recorded evidence yet',
        'Unmapped Subtopic 3 honestly displays "No recorded evidence yet" despite manual aggregate test scores & chapter-only questions'
    );

    // Discrepancy prompt on Gravitation Subtopic 1 (rated A, independent 0 of 3 correct) without silently changing rating A!
    $gravSub1Row = $gravEvChap['subtopics'][0];
    rstOk(
        $gravSub1Row['rating'] === 'A' && !empty($gravSub1Row['discrepancy_prompt']),
        'Rating A with 0/3 independent correct surfaces gentle discrepancy prompt WITHOUT silently changing student rating A'
    );

    // Evidence drawer endpoint for Subtopic 2
    $evDrawer2 = rstRest('GET', '/refocus/rank-snapshot/evidence', [
        'item_scope' => 'subtopic',
        'item_id'    => $sub2Id,
    ]);
    rstOk(
        $evDrawer2['status'] === 200
        && count($evDrawer2['data']['questions'] ?? []) === 4
        && str_contains((string) ($evDrawer2['data']['questions'][0]['view_url'] ?? ''), 'return_to=rank_snapshot#checkpoint-q-'),
        'Evidence drawer returns 4 mapped question records with return_to=rank_snapshot deep-link anchors'
    );

    // Unfinished attempt protection on Subtopic 4
    $evDrawer4 = rstRest('GET', '/refocus/rank-snapshot/evidence', [
        'item_scope' => 'subtopic',
        'item_id'    => $sub4Id,
    ]);
    $ev4Json = wp_json_encode($evDrawer4['data']);
    rstOk(
        $evDrawer4['status'] === 200
        && ($evDrawer4['data']['questions'][0]['is_correct'] === null)
        && ($evDrawer4['data']['questions'][0]['attempt_status'] === 'in_progress')
        && !str_contains($ev4Json, 'TOP_SECRET_UNFINISHED_EXPLANATION'),
        'Unfinished checkpoint attempt hides correctness (is_correct=null) and leaks zero answer-key/explanation data'
    );

    // Simulated evidence outage returns HTTP 503 distinct from "No recorded evidence yet"
    set_transient('cnm_test_rs_fail_' . $jeeStudentId, ['source' => 'evidence', 'remaining' => 1], 60);
    $evOutage = rstRest('GET', '/refocus/rank-snapshot/evidence', [
        'item_scope' => 'subtopic',
        'item_id'    => $sub2Id,
    ]);
    rstOk($evOutage['status'] === 503 && (($evOutage['data']['status'] ?? '') === 'unavailable'), 'Failed evidence request returns HTTP 503 unavailable (never "No recorded evidence yet")');

    echo "\n--- 7. Read-Only Suggested Priorities Preview, Reserved N/A Capacity & Deliberate Planner Add ---\n";
    // Seed an existing planned task in power_planner + upcoming exam date to verify zero mutation on preview & preservation on deliberate add
    $todayPlanDate = wp_date('Y-m-d');
    $existingTask = [
        'id'                   => 'existing_task_' . $runTag,
        'title'                => 'Existing Kinematics Block',
        'subject'              => 'Physics',
        'chapter'              => 'Kinematics',
        'task_type'            => 'Study',
        'scheduled_date'       => $todayPlanDate,
        'duration'             => 60,
        'status'               => 'Not Started',
        'completion_criterion' => 'Finish kinematics notes',
    ];
    $futureExamDate = wp_date('Y-m-d', strtotime('+18 days'));
    $toolRepo->saveState($jeeStudentId, 'power_planner', 'default', [
        'revision'    => 1,
        'planner'     => [
            $todayPlanDate => [
                'blocks' => [$existingTask],
            ],
        ],
        'assumptions' => [
            'weekly_availability_hours' => 14,
            'target_exam_date'          => $futureExamDate,
        ],
    ]);
    $plannerBeforeRow = $toolRepo->getCurrentState($jeeStudentId, 'power_planner', 'default');
    $plannerBeforeRaw = (string) ($plannerBeforeRow->data ?? '');

    $prioRes = rstRest('GET', '/refocus/rank-snapshot/priorities-preview');
    $plannerAfterPreviewRow = $toolRepo->getCurrentState($jeeStudentId, 'power_planner', 'default');
    $plannerAfterPreviewRaw = (string) ($plannerAfterPreviewRow->data ?? '');

    rstOk($prioRes['status'] === 200 && ($prioRes['data']['read_only_preview'] ?? false) === true, 'GET /priorities-preview returns 200 read_only_preview=true');
    rstOk($plannerAfterPreviewRaw === $plannerBeforeRaw, 'Opening Review priorities preview performs ZERO writes/mutations to power_planner');

    $recFocus = $prioRes['data']['recommended_focus'] ?? [];
    $maintFocus = $prioRes['data']['maintenance_reassessment'] ?? [];
    $recRatings = array_column($recFocus, 'rating');
    $recIds = array_column($recFocus, 'item_id');

    rstOk(!in_array($sub3Id, $recIds, true), 'Unrated Subtopic 3 is excluded from suggested priorities (Unrated != N/A)');
    rstOk(($recFocus[0]['rating'] ?? '') === 'C', 'Concept gap (C) ranks ahead of comparable N/A and B topics');
    rstOk(in_array('N/A', $recRatings, true), 'Explicit N/A topic receives reserved recommendation capacity so untouched content is not indefinitely postponed');
    rstOk(in_array('B', $recRatings, true), 'Application gap (B) topic included with advanced practice guidance');
    rstOk(!empty($maintFocus) && ($maintFocus[0]['rating'] ?? '') === 'A', 'Rated A topic separated into Maintenance & reassessment');
    rstOk(
        str_contains((string) ($prioRes['data']['weightage_model_note'] ?? ''), 'internal planning weightage model'),
        'v2025.1 weightage honestly labelled as internal planning weightage model (not verified historical exam analysis)'
    );
    rstOk(!empty($prioRes['data']['deadline_context_note']), 'Real upcoming target exam date surfaced in deadline context');

    // Verify authored prerequisite note on Subtopic 1 (rated B -> linked_concept_lesson_id) or Subtopic 2 (rated C)
    $foundPrereqNote = false;
    foreach ($recFocus as $rf) {
        if (!empty($rf['prerequisite_note'])) {
            $foundPrereqNote = true;
            break;
        }
    }
    rstOk($foundPrereqNote, 'Real authored lesson prerequisite surfaced in priority card');

    // Deliberate user action: schedule top priority via canonical POST /plan/task/create
    $topCand = $recFocus[0];
    $addTaskRes = rstRest('POST', '/plan/task/create', [
        'action_id'            => 'delib_plan_' . $runTag,
        'title'                => $topCand['topic_title'] . ' (' . $topCand['chapter_title'] . ')',
        'subject'              => $topCand['subject_name'],
        'chapter'              => $topCand['raw_chapter'],
        'task_type'            => $topCand['task_type'],
        'date'                 => $todayPlanDate,
        'scheduled_date'       => $todayPlanDate,
        'duration'             => 45,
        'completion_criterion' => $topCand['completion_criterion'],
        'source'               => 'rank_snapshot_priority',
    ]);
    $plannerAfterDelib = json_decode((string) ($toolRepo->getCurrentState($jeeStudentId, 'power_planner', 'default')->data ?? '{}'), true);
    $tasksAfter = $plannerAfterDelib['planner'][$todayPlanDate]['blocks'] ?? [];
    $preservedExisting = false;
    foreach ($tasksAfter as $t) {
        if (($t['id'] ?? '') === $existingTask['id']) {
            $preservedExisting = true;
        }
    }
    rstOk($addTaskRes['status'] === 200 || $addTaskRes['status'] === 201, 'Deliberate POST /plan/task/create succeeds');
    rstOk(count($tasksAfter) === 2 && $preservedExisting, 'Deliberate priority scheduling adds new task while preserving existing planned blocks untouched');

    echo "\n--- 8. Downstream Sync: REFOCUS Home, ChapterPriorityEngine & BlueprintReadModelService ---\n";
    $homeVm = $homeService->getHomeViewModel($jeeStudentId);
    $rsVm = $rsService->getViewModel($jeeStudentId, false);
    $rsTotals = $rsVm['coverage_totals'];

    // Compare coverage counts directly via RefocusHomeService + RankSnapshotService
    $rawRankRow = $toolRepo->getCurrentState($jeeStudentId, 'rank_snapshot', 'default');
    $rawRankDecoded = json_decode((string) ($rawRankRow->data ?? '{}'), true);
    $effectiveProfiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($rawRankDecoded, $jeeStudentId);
    $effectiveGrades = ChapterPriorityEngine::extractEffectiveChapterGrades($rawRankDecoded, $jeeStudentId);

    rstOk(
        ($effectiveGrades[$rotChap['chap_id']] ?? '') === 'C'
        && ($effectiveGrades[$firstPhysChap['chap_id']] ?? '') === 'B'
        && ($effectiveGrades[$gravChap['chap_id']] ?? '') === 'A'
        && (($effectiveProfiles[$gravChap['chap_id']]['coverage_state'] ?? '') === 'partially_rated')
        && !empty($effectiveProfiles[$gravChap['chap_id']]['needs_assessment_completion']),
        'ChapterPriorityEngine derives worst-gap C for Rotational Motion, B for direct chapter rating, and preserves actual A (zero invented B) with separate partially_rated coverage for Gravitation'
    );

    $blueprintSvc = new BlueprintReadModelService($toolRepo);
    $bpModel = $blueprintSvc->buildBlueprint($jeeStudentId);
    rstOk(is_array($bpModel) && !empty($bpModel), 'BlueprintReadModelService consumes updated Rank Snapshot state cleanly');
    $homeAssess = $homeVm['assessment_progress'] ?? [];
    rstOk(
        ($homeVm['status'] ?? '') === 'ok'
        && (($rsTotals['fully_rated_chapters'] ?? -1) === 1)
        && (($rsTotals['partially_rated_chapters'] ?? -1) === 2)
        && (($homeAssess['total_fully_rated_chapters'] ?? -2) === ($rsTotals['fully_rated_chapters'] ?? -1))
        && (($homeAssess['total_partially_rated_chapters'] ?? -2) === ($rsTotals['partially_rated_chapters'] ?? -1)),
        'REFOCUS Home and Rank Snapshot agree 1:1 on 1 fully rated chapter (Units & Measurements) and 2 partly rated chapters (Rotational Motion, Gravitation)'
    );

    echo "\n--- 8B. Focused Source-Review Validation Cases (Blueprint Subtopic Tasks, No False B, A + N/A, & Real SQL Failures) ---\n";
    $jeePlannerSavedRaw = (string) ($toolRepo->getCurrentState($jeeStudentId, 'power_planner', 'default')->data ?? '');

    $reviewStudentId = $makeUser('student', 'review_stu', 'JEE', 'Class 11');
    $entRepo->grantEntitlement($reviewStudentId, 'refocus', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($reviewStudentId, 'reinforce', ['source' => 'rst_test', 'is_unlimited' => true]);
    $entRepo->grantEntitlement($reviewStudentId, 'reconnect', ['source' => 'rst_test', 'is_unlimited' => true]);

    // Seed a saved weekly plan on reviewStudentId to verify Blueprint reads & preview checks never clobber saved plans
    $reviewSavedPlan = [
        'revision'    => 1,
        'planner'     => [
            $todayPlanDate => [
                'blocks' => [[
                    'id'                   => 'rev_saved_blk_' . $runTag,
                    'title'                => 'Preserved Chemistry Revision',
                    'subject'              => 'Chemistry',
                    'chapter'              => '04 Chemical Bonding and Molecular Structure',
                    'task_type'            => 'Revision',
                    'scheduled_date'       => $todayPlanDate,
                    'duration'             => 45,
                    'status'               => 'Not Started',
                    'completion_criterion' => 'Review hybridization notes',
                ]],
            ],
        ],
        'assumptions' => [
            'weekly_availability_hours' => 16,
            'target_exam_date'          => $futureExamDate,
        ],
    ];
    $toolRepo->saveState($reviewStudentId, 'power_planner', 'default', $reviewSavedPlan);
    $reviewPlannerBeforeRaw = (string) ($toolRepo->getCurrentState($reviewStudentId, 'power_planner', 'default')->data ?? '');

    // CASE 1: Subtopic-only C affects Blueprint proposals (legacy `grades` map completely empty)
    wp_set_current_user($reviewStudentId);
    $subOnlyCRes = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rev_sub_only_c_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub2Id, // Rotational Motion -> Moment of inertia
        'rating'                 => 'C',
        'expected_item_revision' => 0,
    ]);
    $subOnlyRow = json_decode((string) ($toolRepo->getCurrentState($reviewStudentId, 'rank_snapshot', 'default')->data ?? '{}'), true);
    rstOk(
        $subOnlyCRes['status'] === 200 && empty($subOnlyRow['grades']),
        'Subtopic-only C fixture has empty legacy chapter `grades` map'
    );

    $bpSubOnlyC = $blueprintSvc->buildBlueprint($reviewStudentId, ['regenerate_draft' => true]);
    $bpSubOnlyCounts = $bpSubOnlyC['evidence_inputs']['chapter_grades']['counts'] ?? [];
    $foundRotationalCTask = false;
    foreach (($bpSubOnlyC['proposed_tasks_next_7_days'] ?? []) as $pTask) {
        if (
            stripos((string) ($pTask['chapter'] ?? ''), 'Rotational Motion') !== false
            && ($pTask['task_type'] ?? '') === 'Theory'
            && stripos((string) ($pTask['priority_reason'] ?? ''), 'Moment of inertia') !== false
        ) {
            $foundRotationalCTask = true;
            break;
        }
    }
    rstOk(
        $bpSubOnlyCounts === ['A' => 0, 'B' => 0, 'C' => 1, 'N/A' => 0] && $foundRotationalCTask,
        'Subtopic-only C rating appears in Blueprint evidence_inputs (C=1, Unrated omitted) AND drives Blueprint proposed_tasks_next_7_days Theory task for Rotational Motion'
    );

    // CASE 2: Partial A (A + Unrated) creates NO false B and recommends finishing assessment
    $clrSubOnlyC = rstRest('POST', '/refocus/rank-snapshot/clear', [
        'action_id'              => 'rev_clr_sub_c_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $sub2Id,
        'expected_item_revision' => 1,
    ]);
    rstOk($clrSubOnlyC['status'] === 200, 'Cleared Rotational Motion subtopic C cleanly');

    $gravSub2Id = (string) $gravSubs[1]['sub_topic_id'];
    $ratePartialA = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rev_part_a_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $gravSub1Id, // Universal law of gravitation = A; Orbital velocity & satellites = Unrated
        'rating'                 => 'A',
        'expected_item_revision' => 0,
    ]);
    rstOk($ratePartialA['status'] === 200, 'Rated Gravitation Subtopic 1 = A while leaving Subtopic 2 Unrated');

    $partARaw = json_decode((string) ($toolRepo->getCurrentState($reviewStudentId, 'rank_snapshot', 'default')->data ?? '{}'), true);
    $partAProfiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($partARaw, $reviewStudentId);
    $partAGrades = ChapterPriorityEngine::extractEffectiveChapterGrades($partARaw, $reviewStudentId);
    $partAEngineList = ChapterPriorityEngine::calculateAllPriorities($reviewStudentId, 'JEE', '11', $partAGrades, $partAProfiles);
    $gravEngineRow = null;
    foreach ($partAEngineList as $pItem) {
        if ($pItem['chap_id'] === $gravChap['chap_id']) {
            $gravEngineRow = $pItem;
            break;
        }
    }
    rstOk(
        ($partAGrades[$gravChap['chap_id']] ?? '') === 'A'
        && !in_array('B', $partAGrades, true)
        && (($partAProfiles[$gravChap['chap_id']]['coverage_state'] ?? '') === 'partially_rated')
        && (($gravEngineRow['priority_level'] ?? '') === 'INCOMPLETE_ASSESSMENT')
        && str_contains((string) ($gravEngineRow['reason'] ?? ''), 'Finish rating the remaining subtopics'),
        'Partial A (A + Unrated) produces zero false B in ChapterPriorityEngine, keeps grade A + partially_rated coverage, and marks INCOMPLETE_ASSESSMENT'
    );

    $partAPreview = rstRest('GET', '/refocus/rank-snapshot/priorities-preview');
    $partAPreviewRatings = array_column($partAPreview['data']['recommended_focus'] ?? [], 'rating');
    $partAIncomplete = $partAPreview['data']['incomplete_assessments'] ?? [];
    rstOk(
        $partAPreview['status'] === 200
        && !in_array('B', $partAPreviewRatings, true)
        && count($partAIncomplete) === 1
        && ($partAIncomplete[0]['chap_id'] ?? '') === $gravChap['chap_id']
        && str_contains((string) ($partAIncomplete[0]['recommended_action'] ?? ''), 'Orbital velocity & satellites'),
        'Priorities preview for partial A invents zero B items and recommends finishing rating the unrated subtopic (Orbital velocity & satellites)'
    );

    $bpPartA = $blueprintSvc->buildBlueprint($reviewStudentId, ['regenerate_draft' => true]);
    $bpPartACounts = $bpPartA['evidence_inputs']['chapter_grades']['counts'] ?? [];
    $bpPartACov = $bpPartA['evidence_inputs']['chapter_grades']['coverage_counts'] ?? [];
    $hasFalseBOnGrav = false;
    $foundFinishAssessTask = false;
    foreach (($bpPartA['proposed_tasks_next_7_days'] ?? []) as $pTask) {
        if (stripos((string) ($pTask['chapter'] ?? ''), 'Gravitation') !== false) {
            if (stripos((string) ($pTask['priority_reason'] ?? ''), 'Grade B') !== false) {
                $hasFalseBOnGrav = true;
            }
            if (
                ($pTask['task_type'] ?? '') === 'Revision'
                && stripos((string) ($pTask['objective'] ?? ''), 'Finish rating remaining subtopics') !== false
            ) {
                $foundFinishAssessTask = true;
            }
        }
    }
    $homePartA = $homeService->getHomeViewModel($reviewStudentId);
    rstOk(
        $bpPartACounts === ['A' => 1, 'B' => 0, 'C' => 0, 'N/A' => 0]
        && ($bpPartACov['partially_rated'] ?? 0) === 1
        && !$hasFalseBOnGrav
        && $foundFinishAssessTask
        && (($homePartA['assessment_progress']['needs_work_bc_chapters'] ?? -1) === 0),
        'Blueprint & REFOCUS Home report B=0 for partial A, preserve partially_rated=1, and recommend finishing subtopic assessment without diagnosing an application gap'
    );

    // CASE 3: A plus explicit N/A retains untouched-content needs (distinct from Unrated, no false B)
    $rateExplicitNa = rstRest('POST', '/refocus/rank-snapshot/rate', [
        'action_id'              => 'rev_a_plus_na_' . $runTag,
        'item_scope'             => 'subtopic',
        'item_id'                => $gravSub2Id, // Orbital velocity & satellites = N/A alongside Subtopic 1 = A
        'rating'                 => 'N/A',
        'expected_item_revision' => 0,
    ]);
    rstOk($rateExplicitNa['status'] === 200, 'Rated Gravitation Subtopic 2 = N/A alongside Subtopic 1 = A');

    $aPlusNaRaw = json_decode((string) ($toolRepo->getCurrentState($reviewStudentId, 'rank_snapshot', 'default')->data ?? '{}'), true);
    $aPlusNaProfiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($aPlusNaRaw, $reviewStudentId);
    $aPlusNaGrades = ChapterPriorityEngine::extractEffectiveChapterGrades($aPlusNaRaw, $reviewStudentId);
    rstOk(
        ($aPlusNaGrades[$gravChap['chap_id']] ?? '') === 'N/A'
        && count($aPlusNaGrades) === 1
        && !in_array('B', $aPlusNaGrades, true)
        && (($aPlusNaProfiles[$gravChap['chap_id']]['coverage_state'] ?? '') === 'fully_rated')
        && !empty($aPlusNaProfiles[$gravChap['chap_id']]['has_untouched_na']),
        'A + explicit N/A yields effective N/A (untouched content retained, zero false B, and 30+ Unrated chapters remain strictly omitted)'
    );

    $aPlusNaPreview = rstRest('GET', '/refocus/rank-snapshot/priorities-preview');
    $aPlusNaRec = $aPlusNaPreview['data']['recommended_focus'] ?? [];
    $aPlusNaMaint = $aPlusNaPreview['data']['maintenance_reassessment'] ?? [];
    rstOk(
        count($aPlusNaRec) === 1
        && ($aPlusNaRec[0]['item_id'] ?? '') === $gravSub2Id
        && ($aPlusNaRec[0]['rating'] ?? '') === 'N/A'
        && count($aPlusNaMaint) === 1
        && ($aPlusNaMaint[0]['item_id'] ?? '') === $gravSub1Id
        && ($aPlusNaMaint[0]['rating'] ?? '') === 'A',
        'Priorities preview for A + N/A recommends first-time study for N/A subtopic and keeps A subtopic in maintenance (zero B)'
    );

    $bpAPlusNa = $blueprintSvc->buildBlueprint($reviewStudentId, ['regenerate_draft' => true]);
    $bpAPlusNaCounts = $bpAPlusNa['evidence_inputs']['chapter_grades']['counts'] ?? [];
    $foundUntouchedGravTask = false;
    $hasFalseBOnAPlusNa = false;
    foreach (($bpAPlusNa['proposed_tasks_next_7_days'] ?? []) as $pTask) {
        if (stripos((string) ($pTask['chapter'] ?? ''), 'Gravitation') !== false) {
            if (stripos((string) ($pTask['priority_reason'] ?? ''), 'Grade B') !== false) {
                $hasFalseBOnAPlusNa = true;
            }
            if (
                ($pTask['task_type'] ?? '') === 'Theory'
                && stripos((string) ($pTask['objective'] ?? ''), 'Orbital velocity & satellites') !== false
            ) {
                $foundUntouchedGravTask = true;
            }
        }
    }
    rstOk(
        $bpAPlusNaCounts === ['A' => 0, 'B' => 0, 'C' => 0, 'N/A' => 1]
        && !$hasFalseBOnAPlusNa
        && $foundUntouchedGravTask,
        'Blueprint for A + N/A counts N/A=1 (B=0, Unrated=0) and proposes first-time Theory study for untouched Orbital velocity & satellites'
    );

    // CASE 4: Actual MySQL query failures vs empty evidence ("No recorded evidence yet") / unconfigured subtopics
    wp_set_current_user($jeeStudentId);

    // 4a. Real SQL error on `cnm_checkpoint_attempts` during GET /rank-snapshot and GET /rank-snapshot/evidence
    $failAttemptsQueryFilter = static function (string $sql) use ($p): string {
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_checkpoint_attempts')) {
            return "SELECT __BROKEN_EVIDENCE_ATTEMPTS_COLUMN__ FROM {$p}cnm_checkpoint_attempts";
        }
        return $sql;
    };
    add_filter('query', $failAttemptsQueryFilter, 9999);
    try {
        $vmSqlEvFail = rstRest('GET', '/refocus/rank-snapshot', ['subject' => 'physics', 'chapter' => $rotChap['chap_id']]);
        $drawerSqlEvFail = rstRest('GET', '/refocus/rank-snapshot/evidence', [
            'item_scope' => 'subtopic',
            'item_id'    => $sub3Id, // Subtopic 3 has 0 mapped questions, so an unchecked `?: []` would falsely say "No recorded evidence yet"!
        ]);
    } finally {
        remove_filter('query', $failAttemptsQueryFilter, 9999);
        $wpdb->last_error = '';
    }

    $rotChapOnEvFail = null;
    foreach (($vmSqlEvFail['data']['subjects'][0]['chapters'] ?? []) as $ch) {
        if ($ch['chap_id'] === $rotChap['chap_id']) {
            $rotChapOnEvFail = $ch;
            break;
        }
    }
    $sub3EvOnFail = $rotChapOnEvFail['subtopics'][2]['evidence'] ?? [];
    rstOk(
        $vmSqlEvFail['status'] === 200
        && (($vmSqlEvFail['data']['evidence_unavailable'] ?? false) === true)
        && (($sub3EvOnFail['unavailable'] ?? false) === true)
        && (($sub3EvOnFail['error_message'] ?? '') === 'Test evidence unavailable')
        && !isset($sub3EvOnFail['empty_label']),
        'Actual SQL failure on cnm_checkpoint_attempts marks evidence_unavailable=true ("Test evidence unavailable") and NEVER displays "No recorded evidence yet"'
    );
    rstOk(
        $drawerSqlEvFail['status'] === 503
        && (($drawerSqlEvFail['data']['status'] ?? '') === 'unavailable')
        && (($drawerSqlEvFail['data']['error_code'] ?? '') === 'evidence_unavailable')
        && !str_contains(wp_json_encode($drawerSqlEvFail['data']), 'No recorded evidence yet'),
        'Actual SQL failure on cnm_checkpoint_attempts in GET /evidence returns HTTP 503 evidence_unavailable (never 200 "No recorded evidence yet")'
    );

    // 4b. Real SQL error on `cnm_practice_events` inside PracticeLoopRepository::getEventsByQuestion
    $failEventsQueryFilter = static function (string $sql) use ($p): string {
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_practice_events')) {
            return "SELECT __BROKEN_PRACTICE_EVENTS_COLUMN__ FROM {$p}cnm_practice_events";
        }
        return $sql;
    };
    add_filter('query', $failEventsQueryFilter, 9999);
    try {
        $drawerEventsSqlFail = rstRest('GET', '/refocus/rank-snapshot/evidence', [
            'item_scope' => 'subtopic',
            'item_id'    => $sub2Id,
        ]);
    } finally {
        remove_filter('query', $failEventsQueryFilter, 9999);
        $wpdb->last_error = '';
    }
    rstOk(
        $drawerEventsSqlFail['status'] === 503
        && (($drawerEventsSqlFail['data']['error_code'] ?? '') === 'evidence_unavailable'),
        'Actual SQL failure on cnm_practice_events returns HTTP 503 evidence_unavailable rather than silently misclassifying assisted attempts as independent'
    );

    // 4c. Real SQL error on `cnm_academic_sub_topics` taxonomy query never displays "Subtopics not configured"
    $failTaxonomyQueryFilter = static function (string $sql) use ($p): string {
        if (stripos($sql, 'SELECT ') !== false && str_contains($sql, $p . 'cnm_academic_sub_topics')) {
            return "SELECT __BROKEN_TAXONOMY_COLUMN__ FROM {$p}cnm_academic_sub_topics";
        }
        return $sql;
    };
    add_filter('query', $failTaxonomyQueryFilter, 9999);
    try {
        $vmSqlTaxFail = rstRest('GET', '/refocus/rank-snapshot');
        $prioSqlTaxFail = rstRest('GET', '/refocus/rank-snapshot/priorities-preview');
    } finally {
        remove_filter('query', $failTaxonomyQueryFilter, 9999);
        $wpdb->last_error = '';
    }
    rstOk(
        $vmSqlTaxFail['status'] === 503
        && (($vmSqlTaxFail['data']['status'] ?? '') === 'unavailable')
        && (($vmSqlTaxFail['data']['error_code'] ?? '') === 'rank_snapshot_unavailable')
        && !str_contains(wp_json_encode($vmSqlTaxFail['data']), 'Subtopics not configured')
        && $prioSqlTaxFail['status'] === 503
        && (($prioSqlTaxFail['data']['error_code'] ?? '') === 'priorities_unavailable'),
        'Actual SQL failure on cnm_academic_sub_topics returns HTTP 503 unavailable/retry and NEVER displays "Subtopics not configured"'
    );

    // Verify saved weekly plans remained 100% preserved across all Blueprint & failure checks
    $jeePlannerAfterAllRaw = (string) ($toolRepo->getCurrentState($jeeStudentId, 'power_planner', 'default')->data ?? '');
    $reviewPlannerAfterAllRaw = (string) ($toolRepo->getCurrentState($reviewStudentId, 'power_planner', 'default')->data ?? '');
    rstOk(
        $jeePlannerAfterAllRaw === $jeePlannerSavedRaw && $reviewPlannerAfterAllRaw === $reviewPlannerBeforeRaw,
        'Saved power_planner plans remain 100% preserved byte-for-byte across all review validation checks'
    );

} finally {
    echo "\n--- 9. Fixture Cleanup & Post-Run Invariant Verification ---\n";
    wp_set_current_user(0);

    foreach ($createdAttemptIds as $aid) {
        $wpdb->delete($p . 'cnm_checkpoint_attempts', ['id' => $aid]);
    }
    if (!empty($createdCheckpointIds)) {
        foreach ($createdCheckpointIds as $cid) {
            $wpdb->delete($p . 'cnm_practice_events', ['checkpoint_id' => $cid]);
            $wpdb->delete($p . 'cnm_checkpoint_questions', ['checkpoint_id' => $cid]);
            $wpdb->delete($p . 'cnm_checkpoints', ['id' => $cid]);
        }
    }
    foreach ($createdLessonIds as $lid) {
        $oldMeta = get_option("cnm_lesson_meta_{$lid}", []);
        if (is_array($oldMeta) && !empty($oldMeta['sub_topic_id']) && isset($nonFixtureCourseRepo)) {
            $nonFixtureCourseRepo->removeLessonFromTaxonomyMap($lid, (int) $oldMeta['sub_topic_id']);
        }
        delete_option("cnm_lesson_meta_{$lid}");
        $wpdb->delete($p . 'cnm_course_lessons', ['id' => $lid]);
    }
    foreach ($createdCourseIds as $cid) {
        $wpdb->delete($p . 'cnm_courses', ['id' => $cid]);
    }
    foreach ($createdSubTopicIds as $sid) {
        $wpdb->delete($p . 'cnm_academic_sub_topics', ['sub_topic_id' => $sid]);
    }
    foreach ($createdTopicIds as $tid) {
        $wpdb->delete($p . 'cnm_academic_topics', ['topic_id' => $tid]);
    }
    $wpdb->query("DELETE FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
    $wpdb->query("DELETE FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");

    foreach ($createdScoreIds as $scId) {
        $wpdb->delete($p . 'cnm_test_scores', ['score_id' => $scId]);
    }

    foreach ($createdUsers as $uid) {
        delete_transient('cnm_test_rs_fail_' . $uid);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['parent_id' => $uid]);
        $wpdb->delete($p . 'cnm_parent_student_mappings', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_entitlements', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_states', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_universal_tool_history', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_rank_snapshot_actions', ['student_id' => $uid]);
        $wpdb->delete($p . 'cnm_practice_events', ['student_id' => $uid]);
        wp_delete_user($uid);
    }
    $wpdb->query("DELETE FROM {$p}cnm_rank_snapshot_actions WHERE is_test_fixture = 1");
}

rstVerifyProtectedInvariants('POST-CLEANUP');

$leftoverTopicFixtures = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_academic_topics WHERE is_test_fixture = 1");
$leftoverSubFixtures = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_academic_sub_topics WHERE is_test_fixture = 1");
rstOk($leftoverTopicFixtures === 0 && $leftoverSubFixtures === 0, 'Zero disposable taxonomy fixtures remain in production academic tables');

echo "\n=================================================================\n";
echo "SUMMARY: {$passed} passed, {$failed} failed\n";
echo "=================================================================\n";

exit($failed > 0 ? 1 : 0);
