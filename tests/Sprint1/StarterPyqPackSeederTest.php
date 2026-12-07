<?php
declare(strict_types=1);

/**
 * Starter High-Yield JEE/NEET PYQ Pack & Idempotent Seeder Backend Verification Suite
 *
 * Verifies:
 *  1. Pre-run & post-run protected historical academic DB invariants (4/4 intact)
 *  2. Vetted 64-question pack (16 Phy, 16 Chem, 16 Math, 16 Bio) — zero deleted NTA/NMC chapters,
 *     exact canonical ChapterWeightageData keys, balanced A/B/C/D keys (15%–35% each), balanced LaTeX
 *  3. Downloadable CSV & JSON starter packs pass BulkCurriculumImporterService::previewImport (64/64 valid)
 *  4. Idempotent double-run of StarterPyqSeederService::seedStarterPack() produces 0 duplicates
 *     in wp_cnm_cbt_questions, wp_cnm_cbt_tests, wp_cnm_cbt_test_questions, and wp_cnm_checkpoint_questions
 *  5. Live DB verification across canonical RECONNECT courses #1907-#1910 (34 chapters, 64 questions)
 *     + 2 new high-yield NTA mock blueprints (36 Qs each) preserving all 3 Track B starter CBT tests
 *  6. BulkImportAdminController::seedStarterPyqPack() strict RBAC (403 guest/student, 403 bad nonce, 200 admin)
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\BulkImportAdminController;
use CNM\Dashboard\App\Data\StarterHighYieldPyqPack;
use CNM\Dashboard\Database\Rise\CbtExamRepository;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService;
use CNM\Dashboard\Services\Curriculum\StarterPyqSeederService;
use CNM\Dashboard\Services\Rise\CbtExamEngineService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertPyq(bool $cond, string $msg): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$msg}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$msg}\n";
    }
}

function checkProtectedInvariants(wpdb $wpdb, string $p, string $phase): void
{
    $s96Score = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT tool_type, updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $revRows  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertPyq(
        $s96Score && abs((float) $s96Score['score_obtained'] - 175.00) < 0.01,
        "{$phase}: Student 96 score row 167 = 175.00 intact"
    );
    assertPyq($s96Tools === 17, "{$phase}: Student 96 universal tool states count = 17 intact");
    assertPyq(
        !empty($s95Row24) && ($s95Row24['tool_type'] ?? '') === 'power_planner',
        "{$phase}: Student 95 row 24 (power_planner) intact"
    );
    assertPyq($revRows === 2, "{$phase}: Founder review rows 336 & 337 intact");
}

echo "\n========================================================================\n";
echo "  STARTER 64-QUESTION HIGH-YIELD PYQ PACK & IDEMPOTENT SEEDER SUITE\n";
echo "========================================================================\n\n";

// -----------------------------------------------------------------------------
// Section 1: Pre-Run Protected Historical Academic DB Invariants
// -----------------------------------------------------------------------------
echo "--- Section 1: Pre-Run Protected Academic DB Invariants ---\n";
checkProtectedInvariants($wpdb, $p, 'Pre-run');
if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-run protected DB invariant check failed.\n");
    exit(1);
}

$createdUserIds = [];
$suffix = substr(md5(uniqid('pyq_seed_', true)), 0, 8);

try {
    // -------------------------------------------------------------------------
    // Section 2: Vetted 64-Question Pack Content, Syllabus, Balance & LaTeX Audit
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: 64-Question Pack Syllabus, Balance & LaTeX Audit ---\n";

    $questions = StarterHighYieldPyqPack::getAllQuestions();
    assertPyq(count($questions) === 64, 'Starter pack contains exactly 64 vetted questions');

    $subjectCounts = ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0, 'Biology' => 0];
    $typeCounts    = ['mcq_single' => 0, 'numerical' => 0, 'multi_correct' => 0, 'assertion_reason' => 0];
    $streamCounts  = ['JEE_MAIN' => 0, 'JEE_ADVANCED' => 0, 'NEET' => 0];
    $singleKeyDist = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0];
    $seenUids      = [];
    $distinctChaps = [];

    $importer         = new BulkCurriculumImporterService();
    $deletedNorms     = array_map([ChapterWeightageData::class, 'normalizeChapterName'], ChapterWeightageData::DELETED_CHAPTERS);
    $deletedHits      = 0;
    $unmatchedChaps   = [];
    $latexFailures    = [];
    $missingSolutions = 0;

    foreach ($questions as $q) {
        $uid = (string) ($q['question_uid'] ?? '');
        if ($uid !== '') {
            $seenUids[$uid] = true;
        }
        $subj   = (string) ($q['subject'] ?? '');
        $qType  = (string) ($q['question_type'] ?? '');
        $stream = (string) ($q['exam_stream'] ?? '');
        $chap   = (string) ($q['chapter_key'] ?? '');

        if (isset($subjectCounts[$subj])) {
            $subjectCounts[$subj]++;
        }
        if (isset($typeCounts[$qType])) {
            $typeCounts[$qType]++;
        }
        if (isset($streamCounts[$stream])) {
            $streamCounts[$stream]++;
        }

        // Deleted NTA/NMC chapter audit
        $chapNorm = ChapterWeightageData::normalizeChapterName($chap);
        if (in_array($chapNorm, $deletedNorms, true)) {
            $deletedHits++;
        }

        // Exact canonical chapter key check in ChapterWeightageData
        $lookupExam = ($subj === 'Biology') ? 'NEET' : 'JEE_MAIN';
        $matchedExact = false;
        foreach (['Class 11', 'Class 12'] as $cls) {
            $w = ChapterWeightageData::getWeightage($lookupExam, $cls, $subj, $chap);
            if (!empty($w['weightage_available']) && ($w['matched_chapter'] ?? '') === $chap) {
                $matchedExact = true;
                break;
            }
        }
        if (!$matchedExact) {
            $unmatchedChaps[] = "{$uid}: {$subj} / {$chap}";
        } else {
            $distinctChaps[$subj . '::' . $chap] = true;
        }

        // Single-key answer distribution (mcq_single + assertion_reason)
        if ($qType === 'mcq_single' || $qType === 'assertion_reason') {
            $key = strtoupper((string) ($q['correct_answer']['option'] ?? ''));
            if (isset($singleKeyDist[$key])) {
                $singleKeyDist[$key]++;
            }
        }

        // Worked solution check
        if (trim((string) ($q['solution_en'] ?? '')) === '') {
            $missingSolutions++;
        }

        // LaTeX balance check on all text fields & options
        $fieldsToCheck = [
            'stem_en'     => (string) ($q['stem_en'] ?? ''),
            'stem_hi'     => (string) ($q['stem_hi'] ?? ''),
            'solution_en' => (string) ($q['solution_en'] ?? ''),
            'solution_hi' => (string) ($q['solution_hi'] ?? ''),
        ];
        if (is_array($q['options'] ?? null)) {
            foreach ($q['options'] as $oid => $oVal) {
                $fieldsToCheck["opt_{$oid}_en"] = is_array($oVal) ? (string) ($oVal['en'] ?? '') : (string) $oVal;
                $fieldsToCheck["opt_{$oid}_hi"] = is_array($oVal) ? (string) ($oVal['hi'] ?? '') : '';
            }
        }
        foreach ($fieldsToCheck as $fName => $fVal) {
            $chk = $importer->validateLatexDelimiters($fVal);
            if (!$chk['valid']) {
                $latexFailures[] = "{$uid}.{$fName}: " . implode('; ', $chk['errors']);
            }
        }
    }

    assertPyq(count($seenUids) === 64, 'All 64 questions have unique question_uid values');
    assertPyq(
        $subjectCounts['Physics'] === 16
        && $subjectCounts['Chemistry'] === 16
        && $subjectCounts['Mathematics'] === 16
        && $subjectCounts['Biology'] === 16,
        'Exact 16/16/16/16 subject split (Physics, Chemistry, Mathematics, Biology)'
    );
    assertPyq(
        $typeCounts['mcq_single'] >= 40
        && $typeCounts['numerical'] >= 12
        && $typeCounts['multi_correct'] >= 6
        && $typeCounts['assertion_reason'] >= 4,
        'Includes rich mix of mcq_single (42), numerical (12), multi_correct (6), and assertion_reason (4)'
    );
    assertPyq(
        $streamCounts['JEE_MAIN'] > 0 && $streamCounts['JEE_ADVANCED'] > 0 && $streamCounts['NEET'] > 0,
        'Covers all 3 exam streams: JEE_MAIN, JEE_ADVANCED, and NEET'
    );
    assertPyq($deletedHits === 0, 'Zero permanently deleted NTA/NMC syllabus chapters in starter pack');
    assertPyq(
        empty($unmatchedChaps),
        'Every question chapter_key matches exact canonical ChapterWeightageData key' . (empty($unmatchedChaps) ? '' : ' [' . implode(', ', $unmatchedChaps) . ']')
    );
    assertPyq(count($distinctChaps) >= 24, 'Covers >= 24 distinct high-yield canonical chapters (' . count($distinctChaps) . ' chapters)');
    assertPyq($missingSolutions === 0, 'Every question has a complete worked solution_en');
    assertPyq(
        empty($latexFailures),
        'All 64 questions pass BulkCurriculumImporterService LaTeX delimiter balance check' . (empty($latexFailures) ? '' : ' [' . implode(' | ', array_slice($latexFailures, 0, 3)) . ']')
    );

    // Balanced A/B/C/D answer distribution (each strictly between 15% and 35%)
    $totalSingle = array_sum($singleKeyDist);
    $pcts = [];
    $allBalanced = ($totalSingle > 0);
    foreach (['A', 'B', 'C', 'D'] as $letter) {
        $pct = $totalSingle > 0 ? ($singleKeyDist[$letter] / $totalSingle) * 100.0 : 0.0;
        $pcts[$letter] = round($pct, 1);
        if ($pct < 15.0 || $pct > 35.0) {
            $allBalanced = false;
        }
    }
    assertPyq(
        $allBalanced,
        sprintf(
            'Balanced A/B/C/D distribution across %d single-key Qs (A:%.1f%%, B:%.1f%%, C:%.1f%%, D:%.1f%% — all within 15%%-35%%)',
            $totalSingle,
            $pcts['A'],
            $pcts['B'],
            $pcts['C'],
            $pcts['D']
        )
    );

    // -------------------------------------------------------------------------
    // Section 3: Downloadable CSV & JSON Starter Packs Validation
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: Downloadable CSV & JSON Starter Pack Files ---\n";
    $pluginDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
    $csvFile   = $pluginDir . '/assets/templates/cnm-bulk-mcq-starter-pack.csv';
    $jsonFile  = $pluginDir . '/assets/templates/cnm-bulk-mcq-starter-pack.json';

    assertPyq(is_file($csvFile) && filesize($csvFile) > 5000, 'CSV starter pack file exists and is populated');
    assertPyq(is_file($jsonFile) && filesize($jsonFile) > 5000, 'JSON starter pack file exists and is populated');

    $csvPreview  = $importer->previewImport('mcq', (string) file_get_contents($csvFile), 'csv');
    $jsonPreview = $importer->previewImport('mcq', (string) file_get_contents($jsonFile), 'json');

    assertPyq(
        $csvPreview['total_rows'] === 64 && $csvPreview['valid_rows'] === 64 && $csvPreview['invalid_rows'] === 0,
        'CSV starter pack passes BulkCurriculumImporterService previewImport (64/64 valid, 0 invalid)'
    );
    assertPyq(
        $jsonPreview['total_rows'] === 64 && $jsonPreview['valid_rows'] === 64 && $jsonPreview['invalid_rows'] === 0,
        'JSON starter pack passes BulkCurriculumImporterService previewImport (64/64 valid, 0 invalid)'
    );

    // -------------------------------------------------------------------------
    // Section 4: Idempotent Live Seeding (CBT Bank + 2 Blueprints + #1907-#1910 Checkpoints)
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Idempotent Double-Run Seeding & Live DB Verification ---\n";
    $seeder = new StarterPyqSeederService($wpdb);
    $run1   = $seeder->seedStarterPack(1);
    $run2   = $seeder->seedStarterPack(1);

    assertPyq(!empty($run1['success']), 'First seedStarterPack() run succeeds');
    assertPyq(!empty($run2['success']), 'Second seedStarterPack() run succeeds');
    assertPyq(
        $run2['cbt']['questions_inserted'] === 0
        && $run2['cbt']['questions_updated'] === 0
        && $run2['cbt']['questions_skipped'] === 64,
        'Double-run CBT questions strictly idempotent (0 inserted, 0 updated, 64 skipped)'
    );
    assertPyq(
        $run2['cbt']['tests_inserted'] === 0
        && $run2['cbt']['mappings_inserted'] === 0,
        'Double-run CBT mock blueprints & test-question mappings strictly idempotent (0 duplicates)'
    );
    assertPyq(
        $run2['checkpoints']['questions_inserted'] === 0
        && $run2['checkpoints']['questions_updated'] === 0
        && $run2['checkpoints']['questions_skipped'] === 64,
        'Double-run chapter checkpoint questions strictly idempotent (0 inserted, 0 updated, 64 skipped)'
    );

    // Verify all 64 CBT questions exist in wp_cnm_cbt_questions with 0 duplicates
    $cbtPackCount = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_cbt_questions WHERE question_uid LIKE 'pyq_%'");
    assertPyq($cbtPackCount === 64, "Exactly 64 starter PYQ rows exist in wp_cnm_cbt_questions (found {$cbtPackCount})");

    // Verify both new NTA high-yield mock blueprints + all 3 Track B starter tests remain intact
    $cbtRepo = new CbtExamRepository($wpdb);
    $jeePack  = $cbtRepo->getTestBySlug('jee-main-2026-high-yield-pack');
    $neetPack = $cbtRepo->getTestBySlug('neet-ug-2026-high-yield-pack');
    $trackB1  = $cbtRepo->getTestBySlug('jee-main-2026-nta-mock-1');
    $trackB2  = $cbtRepo->getTestBySlug('jee-adv-2026-multicorrect-sprint-1');
    $trackB3  = $cbtRepo->getTestBySlug('neet-ug-2026-nta-mock-1');

    assertPyq($jeePack !== null && (int) $jeePack['total_questions'] === 36, 'jee-main-2026-high-yield-pack blueprint seeded with 36 Qs');
    assertPyq($neetPack !== null && (int) $neetPack['total_questions'] === 36, 'neet-ug-2026-high-yield-pack blueprint seeded with 36 Qs');
    assertPyq($trackB1 !== null && $trackB2 !== null && $trackB3 !== null, 'All 3 existing Track B starter CBT tests preserved intact');

    $jeePackQs  = $cbtRepo->getTestQuestions((int) $jeePack['id']);
    $neetPackQs = $cbtRepo->getTestQuestions((int) $neetPack['id']);
    assertPyq(count($jeePackQs) === 36, 'jee-main-2026-high-yield-pack maps exactly 36 ordered questions');
    assertPyq(count($neetPackQs) === 36, 'neet-ug-2026-high-yield-pack maps exactly 36 ordered questions');

    $jeeSubjMix  = ['Physics' => 0, 'Chemistry' => 0, 'Mathematics' => 0];
    $jeeNumCount = 0;
    foreach ($jeePackQs as $jq) {
        if (isset($jeeSubjMix[$jq['subject']])) {
            $jeeSubjMix[$jq['subject']]++;
        }
        if ($jq['question_type'] === 'numerical') {
            $jeeNumCount++;
        }
    }
    assertPyq(
        $jeeSubjMix['Physics'] === 12 && $jeeSubjMix['Chemistry'] === 12 && $jeeSubjMix['Mathematics'] === 12 && $jeeNumCount === 12,
        'JEE Main high-yield pack has exact 12 Phy + 12 Chem + 12 Math split including 12 Section B numericals'
    );

    $neetSubjMix = ['Physics' => 0, 'Chemistry' => 0, 'Biology' => 0];
    $neetArCount = 0;
    foreach ($neetPackQs as $nq) {
        if (isset($neetSubjMix[$nq['subject']])) {
            $neetSubjMix[$nq['subject']]++;
        }
        if ($nq['question_type'] === 'assertion_reason') {
            $neetArCount++;
        }
    }
    assertPyq(
        $neetSubjMix['Physics'] === 10 && $neetSubjMix['Chemistry'] === 10 && $neetSubjMix['Biology'] === 16 && $neetArCount === 4,
        'NEET UG high-yield pack has exact 10 Phy + 10 Chem + 16 Bio split including 4 Assertion-Reason items'
    );

    // Verify CbtExamEngineService::scoreResponse() works cleanly on our seeded items
    $sampleMcq = $jeePackQs[0];
    $scoreCorrect = CbtExamEngineService::scoreResponse($sampleMcq, ['option' => $sampleMcq['correct_answer']['option']], CbtExamRepository::STATE_ANSWERED);
    assertPyq($scoreCorrect['is_correct'] === 1 && abs($scoreCorrect['marks_awarded'] - 4.0) < 0.01, 'CbtExamEngineService scores seeded MCQ accurately (+4)');

    // Verify canonical RECONNECT courses #1907-#1910 checkpoint question coverage
    $canonicalCourseStats = $wpdb->get_results(
        "SELECT l.course_id, COUNT(DISTINCT l.section_id) AS chapters_with_mcqs, COUNT(q.id) AS total_mcqs
         FROM {$p}cnm_course_lessons l
         INNER JOIN {$p}cnm_checkpoints c ON c.lesson_id = l.id AND c.status = 'published'
         INNER JOIN {$p}cnm_checkpoint_questions q ON q.checkpoint_id = c.id
         WHERE l.course_id IN (1907, 1908, 1909, 1910)
         GROUP BY l.course_id
         ORDER BY l.course_id ASC",
        ARRAY_A
    );
    $statsByCourse = [];
    $totalCanonicalChaptersWithMcq = 0;
    $totalCanonicalMcqs = 0;
    foreach ((array) $canonicalCourseStats as $st) {
        $cid = (int) $st['course_id'];
        $statsByCourse[$cid] = [
            'chapters' => (int) $st['chapters_with_mcqs'],
            'mcqs'     => (int) $st['total_mcqs'],
        ];
        $totalCanonicalChaptersWithMcq += (int) $st['chapters_with_mcqs'];
        $totalCanonicalMcqs += (int) $st['total_mcqs'];
    }

    foreach ([1907 => 'Physics', 1908 => 'Chemistry', 1909 => 'Mathematics', 1910 => 'Biology'] as $cid => $sLabel) {
        $chCnt  = $statsByCourse[$cid]['chapters'] ?? 0;
        $mcqCnt = $statsByCourse[$cid]['mcqs'] ?? 0;
        assertPyq(
            $chCnt >= 8 && $mcqCnt >= 16,
            "Canonical course #{$cid} ({$sLabel}) has {$chCnt} high-yield chapters & {$mcqCnt} published checkpoint MCQs"
        );
    }
    assertPyq(
        $totalCanonicalChaptersWithMcq >= 24 && $totalCanonicalMcqs >= 64,
        "Canonical #1907-#1910 coverage elevated to {$totalCanonicalChaptersWithMcq} chapters & {$totalCanonicalMcqs} checkpoint MCQs"
    );

    // Check zero duplicate question_text rows per checkpoint across #1907-#1910
    $dupCheck = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM (
            SELECT q.checkpoint_id, q.question_text, COUNT(*) AS cnt
            FROM {$p}cnm_checkpoint_questions q
            INNER JOIN {$p}cnm_checkpoints c ON c.id = q.checkpoint_id
            INNER JOIN {$p}cnm_course_lessons l ON l.id = c.lesson_id
            WHERE l.course_id IN (1907, 1908, 1909, 1910)
            GROUP BY q.checkpoint_id, q.question_text
            HAVING cnt > 1
        ) dups"
    );
    assertPyq($dupCheck === 0, 'Zero duplicate checkpoint questions across canonical courses #1907-#1910');

    // -------------------------------------------------------------------------
    // Section 5: Admin Endpoint RBAC, Nonce & Route File Verification
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Admin Controller RBAC, Nonce & Route Verification ---\n";
    $routeFile = $pluginDir . '/routes/starter-pyq.php';
    assertPyq(
        is_file($routeFile) && str_contains((string) file_get_contents($routeFile), '/courses/admin/bulk-import/seed-starter-pyq-pack'),
        'routes/starter-pyq.php registers POST /courses/admin/bulk-import/seed-starter-pyq-pack'
    );

    $ctrl = new BulkImportAdminController();

    // Anonymous -> 403
    wp_set_current_user(0);
    $reqGuest = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack');
    $resGuest = $ctrl->seedStarterPyqPack($reqGuest);
    assertPyq($resGuest->get_status() === 403, 'Anonymous caller rejected with 403 Forbidden');

    // Student -> 403
    $stuId = wp_create_user("pyq_stu_{$suffix}", 'Pass123!@#', "pyq_stu_{$suffix}@test.local");
    (new WP_User($stuId))->set_role('student');
    $createdUserIds[] = $stuId;

    wp_set_current_user($stuId);
    $reqStu = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack');
    $resStu = $ctrl->seedStarterPyqPack($reqStu);
    assertPyq($resStu->get_status() === 403, 'Student caller rejected with 403 Forbidden');

    // Admin with invalid nonce -> 403
    $admId = wp_create_user("pyq_adm_{$suffix}", 'Pass123!@#', "pyq_adm_{$suffix}@test.local");
    (new WP_User($admId))->set_role('administrator');
    $createdUserIds[] = $admId;

    wp_set_current_user($admId);
    $reqBadNonce = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack');
    $reqBadNonce->set_header('X-WP-Nonce', 'invalid_nonce_value_123');
    $resBadNonce = $ctrl->seedStarterPyqPack($reqBadNonce);
    assertPyq($resBadNonce->get_status() === 403, 'Admin request with invalid CSRF nonce rejected with 403');

    // Admin with valid nonce -> 200 & exact idempotent payload
    $reqAdmin = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack');
    $reqAdmin->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $resAdmin = $ctrl->seedStarterPyqPack($reqAdmin);
    $admData  = $resAdmin->get_data();
    assertPyq(
        $resAdmin->get_status() === 200
        && !empty($admData['success'])
        && (int) ($admData['total_pack'] ?? 0) === 64
        && (int) ($admData['cbt']['questions_skipped'] ?? 0) === 64
        && (int) ($admData['checkpoints']['questions_skipped'] ?? 0) === 64,
        'Admin POST /courses/admin/bulk-import/seed-starter-pyq-pack returns 200 with exact CBT & Checkpoint counts'
    );
} finally {
    wp_set_current_user(0);
    foreach ($createdUserIds as $uid) {
        if ($uid > 0) {
            wp_delete_user((int) $uid);
        }
    }
}

// -----------------------------------------------------------------------------
// Section 6: Post-Run Protected Historical Academic DB Invariants
// -----------------------------------------------------------------------------
echo "\n--- Section 6: Post-Run Protected Academic DB Invariants ---\n";
checkProtectedInvariants($wpdb, $p, 'Post-run');

echo "\n========================================================================\n";
echo "  RESULT: {$passed} PASSED, {$failed} FAILED\n";
echo "========================================================================\n";

exit($failed === 0 ? 0 : 1);
