<?php
declare(strict_types=1);

/**
 * Track B Sprint 1 Backend Verification Suite:
 *  - Schema Migration 8.29.0 (AddCbtQuestionBankAndTestsMigration)
 *  - DB-Backed NTA CBT Exam Engine (5-state palette, MCQ, Numerical tolerance, JEE Adv Partial Marking, Empirical + Cohort Percentile)
 *  - Balanced Rehearsal Question Bank (zero 89% Option-A bias)
 *  - Official 2025/2026 NTA/NMC Syllabus Normalization (100.0% per subject, 0 deleted chapters, 90 NEET Bio Qs, distinct JEE_MAIN/JEE_ADV/NEET)
 *  - Exam-Calibrated Rank Prediction, Honest Readiness (0-weakness = null, <2 test stability = 0), Honest AI Coach (zero "top 5%")
 *  - SM-2 / FSRS Spaced Repetition & <90-Day Exam-Countdown Compression
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\Rise\CbtExamController;
use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Database\Migrations\AddCbtQuestionBankAndTestsMigration;
use CNM\Dashboard\Database\ReviewQueueRepository;
use CNM\Dashboard\Database\Rise\CbtExamRepository;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankCalculator;
use CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository;
use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessCalculator;
use CNM\Dashboard\Services\AICoachService;
use CNM\Dashboard\Services\ChapterPriorityEngine;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\Rise\CbtExamEngineService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertTrackB(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function cbtReq(string $method, string $route, array $params = []): WP_REST_Request {
    $req = new WP_REST_Request($method, '/cnm-dashboard/v1' . $route);
    foreach ($params as $k => $v) {
        $req->set_param($k, $v);
    }
    return $req;
}

function purgeTrackBUsers(array $userIds): void {
    global $wpdb, $p;
    foreach ($userIds as $uid) {
        $uid = (int) $uid;
        if ($uid <= 0) {
            continue;
        }
        $attemptIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_cbt_attempts WHERE student_id = %d", $uid)) ?: [];
        foreach ($attemptIds as $aid) {
            $wpdb->delete("{$p}cnm_cbt_responses", ['attempt_id' => (int) $aid], ['%d']);
        }
        $wpdb->delete("{$p}cnm_cbt_attempts", ['student_id' => $uid], ['%d']);
        $wpdb->delete("{$p}cnm_review_history", ['student_id' => $uid], ['%d']);
        $wpdb->delete("{$p}cnm_review_items", ['student_id' => $uid], ['%d']);
        $wpdb->delete("{$p}cnm_streaks", ['student_id' => $uid], ['%d']);
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id = %d OR student_id = %d", $uid, $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlements WHERE student_id = %d", $uid));
        $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_entitlement_audit_log WHERE student_id = %d OR actor_id = %d", $uid, $uid));
        wp_delete_user($uid);
    }
}

echo "\n========================================================================\n";
echo "  TRACK B SPRINT 1 — CBT, 2025/26 SYLLABUS, RANK, COACH & FSRS/SM-2 SUITE\n";
echo "========================================================================\n\n";

// -----------------------------------------------------------------------------
// Section 1: Pre-Run Protected Historical DB Invariants
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Run Protected DB Invariants ---\n";
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

if (
    !$s96ScoreBefore
    || abs((float) $s96ScoreBefore['score_obtained'] - 175.00) >= 0.01
    || $s96ToolsBefore !== 17
    || empty($s95Row24Before)
    || $rev336Before !== 2
) {
    fwrite(STDERR, "FATAL: Pre-run protected academic DB invariant check failed.\n");
    exit(1);
}
assertTrackB(true, 'Pre-run protected historical DB invariants verified intact');

$orphanUsers = $wpdb->get_col("SELECT ID FROM {$p}users WHERE user_login LIKE 'trackb_%'") ?: [];
purgeTrackBUsers($orphanUsers);

$suffix         = substr(md5(uniqid('trackb_', true)), 0, 8);
$createdUserIds = [];

try {
    // -------------------------------------------------------------------------
    // Section 2: Migration 8.29.0 & Idempotent Starter Bank Seeding
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Migration 8.29.0 & Starter Bank Seeding ---\n";
    $migration = new AddCbtQuestionBankAndTestsMigration();
    assertTrackB($migration instanceof VerifiedMigrationInterface, 'AddCbtQuestionBankAndTestsMigration implements VerifiedMigrationInterface');
    assertTrackB($migration->getVersion() === '8.29.0', 'Migration version is exactly 8.29.0');

    $migration->up();
    $migration->assertPostconditions();
    assertTrackB($migration->isInstalled(), 'Migration 8.29.0 tables & indexes installed and verified via assertPostconditions()');

    $cbtRepo = new CbtExamRepository();
    $seed1   = $cbtRepo->ensureStarterBankSeeded();
    $seed2   = $cbtRepo->ensureStarterBankSeeded();
    assertTrackB($seed2['questions_inserted'] === 0 && $seed2['tests_inserted'] === 0 && $seed2['mappings_inserted'] === 0, 'ensureStarterBankSeeded() is strictly idempotent on repeated calls');

    $publishedTests = $cbtRepo->listPublishedTests();
    assertTrackB(count($publishedTests) >= 3, 'At least 3 starter NTA CBT mock blueprints seeded (JEE Main, JEE Adv, NEET)');

    $streams = array_column($publishedTests, 'exam_stream');
    assertTrackB(in_array('JEE_MAIN', $streams, true) && in_array('JEE_ADVANCED', $streams, true) && in_array('NEET', $streams, true), 'Starter bank covers JEE_MAIN, JEE_ADVANCED, and NEET streams');

    // Verify balanced A/B/C/D keys in starter CBT bank (zero Option-A bias!)
    $jeeTest = $cbtRepo->getTestBySlug('jee-main-2026-nta-mock-1');
    $jeeQs   = $cbtRepo->getTestQuestions((int) $jeeTest['id']);
    $mcqKeyCounts = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
    $numCount = 0;
    foreach ($jeeQs as $q) {
        if ($q['question_type'] === 'mcq_single') {
            $opt = (string) ($q['correct_answer']['option'] ?? '');
            if (isset($mcqKeyCounts[$opt])) {
                $mcqKeyCounts[$opt]++;
            }
        } elseif ($q['question_type'] === 'numerical') {
            $numCount++;
        }
    }
    assertTrackB($mcqKeyCounts['A'] === 3 && $mcqKeyCounts['B'] === 3 && $mcqKeyCounts['C'] === 3 && $mcqKeyCounts['D'] === 3, 'JEE Main CBT Section A MCQs have exact 25/25/25/25 balance across A/B/C/D');
    assertTrackB($numCount === 6, 'JEE Main CBT blueprint includes 6 Section B numerical value questions (2 per subject)');

    // Verify RiseRehearsalRepository Option-A bias is fixed
    $rehRepo = new RiseRehearsalRepository();
    $rehKeyCounts = ['a' => 0, 'b' => 0, 'c' => 0, 'd' => 0];
    $rehTotal = 0;
    foreach ($rehRepo->getCuratedTemplates() as $tpl) {
        foreach ($tpl['questions'] as $rq) {
            $k = strtolower((string) $rq['correct_choice_id']);
            if (isset($rehKeyCounts[$k])) {
                $rehKeyCounts[$k]++;
            }
            $rehTotal++;
        }
    }
    $optionAPct = $rehTotal > 0 ? ($rehKeyCounts['a'] / $rehTotal) * 100.0 : 100.0;
    assertTrackB($optionAPct <= 35.0 && $rehKeyCounts['b'] >= 3 && $rehKeyCounts['c'] >= 3 && $rehKeyCounts['d'] >= 3, sprintf('RiseRehearsalRepository Option-A bias eliminated (A=%.1f%%, B=%d, C=%d, D=%d)', $optionAPct, $rehKeyCounts['b'], $rehKeyCounts['c'], $rehKeyCounts['d']));

    // -------------------------------------------------------------------------
    // Section 3: Exact CBT Scoring Engine (MCQ, Numerical, JEE Adv Multi-Correct, 5-State NTA)
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: CBT Scoring Engine & 5-State NTA Rules ---\n";
    $mcqQ = ['question_type' => 'mcq_single', 'correct_answer' => ['option' => 'B'], 'marks_correct' => 4.0, 'marks_negative' => -1.0];
    assertTrackB(CbtExamEngineService::scoreResponse($mcqQ, ['option' => 'B'], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 4.0, 'MCQ correct answered = +4.0');
    assertTrackB(CbtExamEngineService::scoreResponse($mcqQ, ['option' => 'C'], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === -1.0, 'MCQ incorrect answered = -1.0');
    assertTrackB(CbtExamEngineService::scoreResponse($mcqQ, ['option' => 'B'], CbtExamRepository::STATE_ANSWERED_AND_MARKED)['marks_awarded'] === 4.0, 'NTA rule: answered_and_marked IS evaluated (+4.0)');
    assertTrackB(CbtExamEngineService::scoreResponse($mcqQ, ['option' => 'B'], CbtExamRepository::STATE_MARKED_REVIEW)['marks_awarded'] === 0.0, 'NTA rule: marked_review without answered state is NOT evaluated (0.0)');
    assertTrackB(CbtExamEngineService::scoreResponse($mcqQ, null, CbtExamRepository::STATE_NOT_VISITED)['marks_awarded'] === 0.0, 'NTA rule: not_visited = 0.0');

    // Numerical tolerance & schemes
    $numJeeAdv = ['question_type' => 'numerical', 'section_code' => 'B', 'correct_answer' => ['value' => 0.6, 'tolerance' => 0.01], 'marks_correct' => 4.0, 'marks_negative' => 0.0];
    assertTrackB(CbtExamEngineService::scoreResponse($numJeeAdv, ['value' => '0.605'], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 4.0, 'Numerical within tolerance (0.605 vs 0.6±0.01) = +4.0');
    assertTrackB(CbtExamEngineService::scoreResponse($numJeeAdv, ['value' => '0.75'], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 0.0, 'Numerical wrong in JEE Adv (no negative) = 0.0');
    assertTrackB(CbtExamEngineService::scoreResponse($numJeeAdv, ['value' => '0.75'], CbtExamRepository::STATE_ANSWERED, ['section_b' => ['negative' => -1.0]])['marks_awarded'] === -1.0, 'Numerical wrong under JEE Main Section B scheme = -1.0');

    // JEE Advanced Multi-Correct (+4 / +3 / +2 / +1 / -2 / 0)
    $mcQ4 = ['question_type' => 'multi_correct', 'correct_answer' => ['options' => ['A', 'B', 'C', 'D']], 'marks_correct' => 4.0, 'marks_negative' => -2.0, 'partial_marking' => 1];
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ4, ['options' => ['A', 'B', 'C', 'D']], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 4.0, 'JEE Adv Multi-Correct: all 4 correct = +4.0');
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ4, ['options' => ['A', 'B', 'C']], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 3.0, 'JEE Adv Multi-Correct: 3/4 correct & 0 wrong = +3.0 partial');
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ4, ['options' => ['A', 'D']], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 2.0, 'JEE Adv Multi-Correct: 2/4 correct & 0 wrong = +2.0 partial');
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ4, ['options' => ['B']], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === 1.0, 'JEE Adv Multi-Correct: 1/4 correct & 0 wrong = +1.0 partial');

    $mcQ3 = ['question_type' => 'multi_correct', 'correct_answer' => ['options' => ['A', 'B', 'D']], 'marks_correct' => 4.0, 'marks_negative' => -2.0, 'partial_marking' => 1];
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ3, ['options' => ['A', 'C']], CbtExamRepository::STATE_ANSWERED)['marks_awarded'] === -2.0, 'JEE Adv Multi-Correct: any wrong option chosen = -2.0');
    assertTrackB(CbtExamEngineService::scoreResponse($mcQ3, ['options' => []], CbtExamRepository::STATE_NOT_ANSWERED)['marks_awarded'] === 0.0, 'JEE Adv Multi-Correct: unattempted = 0.0');

    // -------------------------------------------------------------------------
    // Section 4: Live DB CBT Attempt Flow, Security & Empirical + Cohort Percentile
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Live CBT Attempt Lifecycle & Cohort Percentile ---\n";
    $entRepo    = new EntitlementRepository();
    $cbtService = new CbtExamEngineService($cbtRepo, null, $entRepo);
    $cbtCtl     = new CbtExamController($cbtService);

    $stuA = wp_create_user("trackb_stua_{$suffix}", 'TestPass123!@#', "trackb_stua_{$suffix}@test.local");
    (new WP_User($stuA))->set_role('student');
    $entRepo->grantEntitlement($stuA, 'rise', ['source' => 'trackb_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuA;

    $stuB = wp_create_user("trackb_stub_{$suffix}", 'TestPass123!@#', "trackb_stub_{$suffix}@test.local");
    (new WP_User($stuB))->set_role('student');
    $entRepo->grantEntitlement($stuB, 'rise', ['source' => 'trackb_test', 'is_unlimited' => true]);
    $createdUserIds[] = $stuB;

    wp_set_current_user($stuA);
    $startRes = $cbtCtl->startAttempt(cbtReq('POST', '/rise/cbt/attempts/start', ['test_slug' => 'jee-main-2026-nta-mock-1']));
    assertTrackB($startRes->get_status() === 201, 'POST /rise/cbt/attempts/start creates CBT attempt (HTTP 201)');

    $attemptPayload = $startRes->get_data()['data']['attempt'];
    $attemptUid     = (string) $attemptPayload['attempt_uid'];
    assertTrackB(!isset($attemptPayload['questions'][0]['correct_answer']), 'Security Guard: in-progress CBT attempt never leaks correct_answer');
    assertTrackB(!isset($attemptPayload['questions'][0]['solution_en']), 'Security Guard: in-progress CBT attempt never leaks solution_en');

    // Cross-student isolation
    wp_set_current_user($stuB);
    $crossRes = $cbtCtl->getAttempt(cbtReq('GET', "/rise/cbt/attempts/{$attemptUid}", ['uid' => $attemptUid]));
    assertTrackB($crossRes->get_status() === 403, 'Cross-student CBT attempt access returns HTTP 403');

    wp_set_current_user($stuA);
    $q1Id = (int) $attemptPayload['questions'][0]['id']; // jm26_phy_a1 -> B
    $q5Id = (int) $attemptPayload['questions'][4]['id']; // jm26_phy_b1 -> 400
    $q2Id = (int) $attemptPayload['questions'][1]['id']; // jm26_phy_a2 -> D

    $cbtCtl->saveResponse(cbtReq('POST', "/rise/cbt/attempts/{$attemptUid}/response", [
        'uid' => $attemptUid, 'question_id' => $q1Id, 'action' => 'save', 'response' => ['option' => 'B'], 'time_spent_delta' => 45,
    ]));
    $cbtCtl->saveResponse(cbtReq('POST', "/rise/cbt/attempts/{$attemptUid}/response", [
        'uid' => $attemptUid, 'question_id' => $q5Id, 'action' => 'mark_review', 'response' => ['value' => '400'], 'time_spent_delta' => 60,
    ]));
    $saveRes = $cbtCtl->saveResponse(cbtReq('POST', "/rise/cbt/attempts/{$attemptUid}/response", [
        'uid' => $attemptUid, 'question_id' => $q2Id, 'action' => 'mark_review', 'response' => null, 'time_spent_delta' => 15,
    ]));
    $pal = $saveRes->get_data()['data']['palette_counts'];
    assertTrackB(
        (int) $pal[CbtExamRepository::STATE_ANSWERED] === 1
        && (int) $pal[CbtExamRepository::STATE_ANSWERED_AND_MARKED] === 1
        && (int) $pal[CbtExamRepository::STATE_MARKED_REVIEW] === 1
        && (int) $pal[CbtExamRepository::STATE_NOT_VISITED] === 15,
        '5-state NTA palette counts tracked accurately in DB (1 answered, 1 answered_and_marked, 1 marked_review, 15 not_visited)'
    );

    $subRes = $cbtCtl->submitAttempt(cbtReq('POST', "/rise/cbt/attempts/{$attemptUid}/submit", ['uid' => $attemptUid]));
    assertTrackB($subRes->get_status() === 200, 'POST /rise/cbt/attempts/{uid}/submit grades and seals attempt (HTTP 200)');
    $graded = $subRes->get_data()['data']['attempt'];
    assertTrackB(abs((float) $graded['total_marks'] - 8.0) < 0.01, 'Submitted CBT grades answered (+4) + answered_and_marked numerical (+4) = 8.00 marks');
    assertTrackB(isset($graded['questions'][0]['correct_answer']) && !empty($graded['questions'][0]['solution_en']), 'Sealed CBT attempt reveals correct_answer and solution_en for review');

    // Empirical percentile calibration differentiation
    $pJeeMain60 = CbtExamEngineService::estimateEmpiricalPercentile('JEE_MAIN', 180.0, 300.0);
    $pJeeAdv60  = CbtExamEngineService::estimateEmpiricalPercentile('JEE_ADVANCED', 216.0, 360.0);
    $pNeet60    = CbtExamEngineService::estimateEmpiricalPercentile('NEET', 432.0, 720.0);
    assertTrackB($pJeeMain60['estimated_percentile'] >= 98.5 && $pJeeMain60['estimated_percentile'] <= 99.1, sprintf('JEE Main 180/300 (60%%) maps to empirical ~98.75%%ile (got %.2f)', $pJeeMain60['estimated_percentile']));
    assertTrackB($pJeeAdv60['estimated_percentile'] >= 98.8 && $pJeeAdv60['estimated_percentile'] <= 99.6, sprintf('JEE Advanced 216/360 (60%%) maps to empirical ~99.2%%ile (got %.2f)', $pJeeAdv60['estimated_percentile']));
    assertTrackB($pNeet60['estimated_percentile'] >= 84.0 && $pNeet60['estimated_percentile'] <= 89.0, sprintf('NEET 432/720 (60%%) maps distinctly to empirical ~86.5%%ile (got %.2f)', $pNeet60['estimated_percentile']));

    // Cohort blending when >= 10 submitted attempts exist
    $cohortTestId = (int) $jeeTest['id'];
    for ($ci = 0; $ci < 10; $ci++) {
        $wpdb->insert("{$p}cnm_cbt_attempts", [
            'attempt_uid'   => "cbt_cohort_{$suffix}_{$ci}",
            'test_id'       => $cohortTestId,
            'student_id'    => $stuB,
            'status'        => 'submitted',
            'started_at'    => gmdate('Y-m-d H:i:s', time() - 3600),
            'submitted_at'  => gmdate('Y-m-d H:i:s'),
            'total_marks'   => (float) (20 + ($ci * 4)),
            'max_marks'     => 72.0,
            'accuracy_pct'  => 65.0,
        ]);
    }
    $blendedPct = $cbtService->estimatePercentileWithCohort('JEE_MAIN', 56.0, 72.0, $cohortTestId);
    assertTrackB($blendedPct['cohort_blended'] === true && (int) $blendedPct['cohort_size'] >= 10, sprintf('Cohort percentile blending activates at >=10 submitted attempts (cohort_size=%d)', (int) $blendedPct['cohort_size']));

    // -------------------------------------------------------------------------
    // Section 5: Official 2025/2026 NTA/NMC Syllabus Normalization
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: 2025/2026 NTA/NMC Syllabus Weightage Normalization ---\n";
    assertTrackB(ChapterWeightageData::normalizeExamKey('JEE') === 'JEE_MAIN', "normalizeExamKey('JEE') defaults to 'JEE_MAIN'");
    assertTrackB(ChapterWeightageData::normalizeExamKey('JEE Advanced') === 'JEE_ADVANCED', "normalizeExamKey('JEE Advanced') returns distinct 'JEE_ADVANCED'");
    assertTrackB(ChapterWeightageData::normalizeExamKey('NEET UG') === 'NEET', "normalizeExamKey('NEET UG') returns 'NEET'");
    assertTrackB(ChapterWeightageData::NEET_BIO_COMBINED_TOTAL_QUESTIONS === 90, 'NEET_BIO_COMBINED_TOTAL_QUESTIONS === 90 (not 114)');

    $examSubjects = [
        'JEE_MAIN'     => ['Physics', 'Chemistry', 'Mathematics'],
        'JEE_ADVANCED' => ['Physics', 'Chemistry', 'Mathematics'],
        'NEET'         => ['Physics', 'Chemistry', 'Biology'],
    ];
    foreach ($examSubjects as $exKey => $subjs) {
        foreach ($subjs as $subj) {
            $tot = ChapterWeightageData::getSubjectTotals($exKey, $subj);
            $diff = abs($tot['total_weightage_pct'] - 100.0);
            assertTrackB($diff < 0.05, sprintf('%s %s weightage sum = %.3f%% (exact 100.0%% within <0.05)', $exKey, $subj, $tot['total_weightage_pct']));
            if ($exKey === 'NEET' && $subj === 'Biology') {
                assertTrackB($tot['total_questions'] === 90, sprintf('NEET Biology total question count = %d (exact 90)', (int) $tot['total_questions']));
            }
        }
    }

    // Distinct weights across JEE_MAIN, JEE_ADVANCED, and NEET for Physics & Chemistry
    $jmRot = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 11', 'Physics', 'Rotational Motion')['normalized_weightage'];
    $jaRot = ChapterWeightageData::getWeightage('JEE_ADVANCED', 'Class 11', 'Physics', 'Rotational Motion')['normalized_weightage'];
    $ntRot = ChapterWeightageData::getWeightage('NEET', 'Class 11', 'Physics', 'Rotational Motion')['normalized_weightage'];
    assertTrackB($jmRot !== $jaRot && $jmRot !== $ntRot && $jaRot !== $ntRot, sprintf('Distinct Rotational Motion weights: JEE_MAIN=%.1f%%, JEE_ADV=%.1f%%, NEET=%.1f%%', $jmRot, $jaRot, $ntRot));

    $jmBond = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 11', 'Chemistry', 'Chemical Bonding and Molecular Structure')['normalized_weightage'];
    $jaBond = ChapterWeightageData::getWeightage('JEE_ADVANCED', 'Class 11', 'Chemistry', 'Chemical Bonding and Molecular Structure')['normalized_weightage'];
    $ntBond = ChapterWeightageData::getWeightage('NEET', 'Class 11', 'Chemistry', 'Chemical Bonding and Molecular Structure')['normalized_weightage'];
    assertTrackB($jmBond !== $jaBond && $jmBond !== $ntBond && $jaBond !== $ntBond, sprintf('Distinct Chemical Bonding weights: JEE_MAIN=%.1f%%, JEE_ADV=%.1f%%, NEET=%.1f%%', $jmBond, $jaBond, $ntBond));

    // Zero deleted chapters present in dataset OR master chapters list
    $masterList = ChapterPriorityEngine::getMasterChaptersList();
    $allMasterNames = [];
    foreach ($masterList as $cls => $subjMap) {
        foreach ($subjMap as $sName => $cList) {
            foreach ($cList as $cn) {
                $allMasterNames[] = ChapterWeightageData::normalizeChapterName($cn);
            }
        }
    }
    $deletedFoundInMaster = [];
    $deletedReturnedWeight = [];
    foreach (ChapterWeightageData::DELETED_CHAPTERS as $delChap) {
        $normDel = ChapterWeightageData::normalizeChapterName($delChap);
        foreach ($allMasterNames as $mn) {
            if ($mn === $normDel || ($normDel === 'communication systems' && str_contains($mn, 'communication systems'))) {
                $deletedFoundInMaster[] = $delChap;
            }
        }
        foreach (['JEE_MAIN' => ['Physics', 'Chemistry', 'Mathematics'], 'NEET' => ['Physics', 'Chemistry', 'Biology']] as $ex => $ss) {
            foreach ($ss as $s) {
                $w = ChapterWeightageData::getWeightageAcrossClasses($ex, $s, $delChap);
                if (!empty($w['weightage_available'])) {
                    $deletedReturnedWeight[] = "{$ex}/{$s}/{$delChap}";
                }
            }
        }
    }
    assertTrackB(empty($deletedFoundInMaster), 'Zero permanently deleted NTA/NMC chapters remain in ChapterPriorityEngine::getMasterChaptersList()');
    assertTrackB(empty($deletedReturnedWeight), 'All 15 deleted NTA/NMC chapters + Communication Systems return weightage_available=false');

    // Typos fixed + Chemical Thermodynamics added + legacy typo aliases still work
    $wChemThermo = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 11', 'Chemistry', 'Chemical Thermodynamics');
    $wTypoAlias1 = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 11', 'Chemistry', 'Chemical Equillibrium');
    $wTypoAlias2 = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 11', 'Chemistry', 'Ionic Equillibrium');
    $wSemiAlias  = ChapterWeightageData::getWeightage('JEE_MAIN', 'Class 12', 'Physics', 'Semiconductor and Communication Systems');
    assertTrackB(!empty($wChemThermo['weightage_available']), 'Chemical Thermodynamics present with valid weightage');
    assertTrackB($wTypoAlias1['matched_chapter'] === 'Chemical Equilibrium' && $wTypoAlias2['matched_chapter'] === 'Ionic Equilibrium', 'Legacy typo strings cleanly map to fixed Chemical/Ionic Equilibrium via $normalizedAliases');
    assertTrackB($wSemiAlias['matched_chapter'] === 'Semiconductor Electronics', 'Legacy Semiconductor and Communication Systems alias maps to Semiconductor Electronics');

    // Objective CBT/REINFORCE accuracy blending in ChapterPriorityEngine
    $rotId = md5('Class 11_Physics_08 Rotational Motion');
    $basePrio = ChapterPriorityEngine::calculateAllPriorities($stuA, 'JEE_MAIN', 'Class 11', [$rotId => 'B'], [], []);
    $blendedPrio = ChapterPriorityEngine::calculateAllPriorities($stuA, 'JEE_MAIN', 'Class 11', [$rotId => 'B'], [], [
        'Rotational Motion' => ['attempted' => 6, 'correct' => 1, 'accuracy_pct' => 16.7],
    ]);
    $baseRot = array_values(array_filter($basePrio, static fn($r) => $r['chap_id'] === $rotId))[0];
    $blendRot = array_values(array_filter($blendedPrio, static fn($r) => $r['chap_id'] === $rotId))[0];
    assertTrackB($blendRot['priority_score'] > $baseRot['priority_score'] && $blendRot['objective_accuracy_pct'] === 16.7, 'ChapterPriorityEngine blends low objective CBT accuracy to elevate chapter priority');

    // -------------------------------------------------------------------------
    // Section 6: Calibrated Rank Curves, Honest Readiness & Honest AI Coach
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Calibrated Rank, Honest Readiness & Honest AI Coach ---\n";
    $bandJM   = PredictedRankCalculator::predictExamBandFromPercentage('JEE_MAIN', 60.0);
    $bandJA   = PredictedRankCalculator::predictExamBandFromPercentage('JEE_ADVANCED', 60.0);
    $bandNEET = PredictedRankCalculator::predictExamBandFromPercentage('NEET', 60.0);
    assertTrackB(
        $bandJM['estimated_percentile'] !== $bandNEET['estimated_percentile']
        && $bandJM['preparation_tier'] !== $bandNEET['preparation_tier'],
        sprintf('Calibrated Rank curves differentiate JEE_MAIN (%.2f%%ile %s) vs NEET (%.2f%%ile %s) at identical 60%% score', $bandJM['estimated_percentile'], $bandJM['preparation_tier'], $bandNEET['estimated_percentile'], $bandNEET['preparation_tier'])
    );
    assertTrackB($bandJA['canonical_max_marks'] === 360.0 && $bandNEET['canonical_max_marks'] === 720.0 && $bandJM['canonical_max_marks'] === 300.0, 'Canonical exam scales verified: JEE_MAIN=300, JEE_ADVANCED=360, NEET=720');
    assertTrackB(PredictedRankCalculator::computeTestStabilityPoints([72.0]) === 0, 'Stability confidence points = 0 for <2 verified exams (fixed 25/25 bug)');
    assertTrackB(PredictedRankCalculator::computeTestStabilityPoints([70.0, 74.0]) === 25, 'Stability confidence points = 25 for consistent >=2 verified exams');

    $readinessCalc = new ReadinessCalculator(new ReadinessRepository());
    assertTrackB($readinessCalc->calculateWeaknessComponent([]) === null, 'ReadinessCalculator returns NULL (neutral) for 0 weaknesses instead of 100/100 inflation');
    assertTrackB($readinessCalc->calculateWeaknessComponent([(object) ['severity' => 'High']]) === 85, 'ReadinessCalculator computes 85 for 1 High active weakness');

    // AI Coach honesty check: zero "top 5%" in file or live output
    $coachSource = (string) file_get_contents(CNM_DASHBOARD_DIR . 'app/Services/AICoachService.php');
    assertTrackB(stripos($coachSource, 'top 5%') === false, 'AICoachService contains ZERO fabricated "top 5%" claims');

    // Live AI Coach streak check using canonical wp_cnm_streaks
    $wpdb->insert("{$p}cnm_streaks", [
        'student_id'      => $stuA,
        'current_streak'  => 9,
        'freeze_tokens'   => 0,
        'is_frozen'       => 0,
        'last_active_date'=> date('Y-m-d'),
    ]);
    $coachSvc = new AICoachService(new LearningLedgerRepository(), new \CNM\Dashboard\App\Cache\TransientCache());
    $coachOut = $coachSvc->getStudentCoachingAdvice($stuA);
    $coachJson = (string) wp_json_encode($coachOut);
    assertTrackB((int) $coachOut['streak_count'] === 9 && stripos($coachJson, 'top 5%') === false && stripos($coachJson, 'Personal Consistency Milestone') !== false, 'AICoachService reads canonical wp_cnm_streaks (9 days) and emits honest personal milestone copy');

    // -------------------------------------------------------------------------
    // Section 7: SM-2 / FSRS Adaptive Spaced Repetition & Exam-Countdown Compression
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: FSRS/SM-2 Adaptive Scheduling & Exam Compression ---\n";
    $s1 = ReviewQueueRepository::computeAdaptiveSchedule([], 'recalled_independently', null);
    $s2 = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently'], 'recalled_independently', null);
    $s3 = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently', 'recalled_independently'], 'recalled_independently', null);
    assertTrackB($s1['ease_factor'] > ReviewQueueRepository::DEFAULT_EASE_FACTOR, sprintf('Independent recall increases ease factor (%.2f > 2.50)', $s1['ease_factor']));
    assertTrackB($s2['interval_days'] > $s1['interval_days'] && $s3['interval_days'] > $s2['interval_days'], sprintf('Consecutive recalls grow intervals adaptively (%dd -> %dd -> %dd)', $s1['interval_days'], $s2['interval_days'], $s3['interval_days']));

    // Lapse drops ease and reduces subsequent interval compared to clean streak
    $sLapse = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently', 'recalled_independently'], 'could_not_recall', null);
    $sAfterLapse = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently', 'could_not_recall', 'recalled_independently'], 'recalled_independently', null);
    assertTrackB($sLapse['interval_days'] === 1 && $sLapse['lapse_count'] === 1 && $sLapse['ease_factor'] < $s2['ease_factor'], 'Lapse resets interval to 1d, increments lapse_count, and decreases ease_factor');
    assertTrackB($sAfterLapse['interval_days'] < $s2['interval_days'], sprintf('Card with prior lapse gets shorter adaptive interval (%dd < clean %dd)', $sAfterLapse['interval_days'], $s2['interval_days']));

    // Exam-countdown compression when target exam is < 90 days away (e.g. 25 days)
    $sUncompressed = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently', 'recalled_independently'], 'recalled_independently', 150);
    $sCompressed   = ReviewQueueRepository::computeAdaptiveSchedule(['recalled_independently', 'recalled_independently'], 'recalled_independently', 25);
    assertTrackB($sUncompressed['exam_compressed'] === false, 'Exam >90 days away (150d) does not compress review interval');
    assertTrackB(
        $sCompressed['exam_compressed'] === true && $sCompressed['interval_days'] < $sUncompressed['interval_days'] && $sCompressed['interval_days'] <= 8,
        sprintf('Exam <90 days away (25d) compresses interval cleanly (%dd -> %dd)', $sUncompressed['interval_days'], $sCompressed['interval_days'])
    );

    // Live DB ReviewQueueRepository round-trip with target exam date usermeta
    $rqRepo = new ReviewQueueRepository();
    update_user_meta($stuA, 'cnm_target_exam_date', date('Y-m-d', strtotime('+30 days')));
    $item = $rqRepo->createItem($stuA, [
        'concept_title' => 'Gauss Law Spherical Shell Field',
        'subject'       => 'Physics',
        'chapter_link'  => 'Electrostatics',
    ]);
    $r1 = $rqRepo->recordReview('sub_tb_1_' . $suffix, $item['item_uid'], $stuA, 'recalled_independently');
    $r2 = $rqRepo->recordReview('sub_tb_2_' . $suffix, $item['item_uid'], $stuA, 'recalled_independently');
    assertTrackB(
        !empty($r2['success'])
        && ($r2['srs_metrics']['scheduler'] ?? '') === 'sm2_fsrs_v1'
        && ($r2['srs_metrics']['exam_compressed'] ?? false) === true,
        sprintf('Live DB ReviewQueueRepository applies sm2_fsrs_v1 + 30d exam compression (interval=%dd vs raw=%dd)', (int) $r2['interval_days'], (int) $r2['srs_metrics']['raw_interval_days'])
    );

} catch (Throwable $e) {
    echo "  [ERROR] Uncaught exception: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
    $failed++;
} finally {
    echo "\n--- Section 8: Teardown & Post-Run Protected DB Invariants ---\n";
    purgeTrackBUsers($createdUserIds);
    $remUsers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}users WHERE user_login LIKE 'trackb_%'");
    assertTrackB($remUsers === 0, 'Teardown: zero leftover trackb_% test users');

    $s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertTrackB($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
    assertTrackB($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states = 17');
    assertTrackB(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === ($s95Row24Before['updated_at'] ?? ''), 'Post-check: Student 95 row 24 untouched');
    assertTrackB($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');
}

echo "\n========================================================================\n";
echo "  TRACK B SPRINT 1 SUITE SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n\n";

exit($failed > 0 ? 1 : 0);
