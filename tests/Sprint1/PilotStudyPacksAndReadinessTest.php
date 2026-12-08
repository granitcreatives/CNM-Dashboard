<?php
declare(strict_types=1);

/**
 * Pilot 35-Chapter Study Packs (PDF-1.4, Formula Cards, Handbooks) & Honest Readiness Suite
 *
 * Verifies:
 *  1. Pre-run & post-run protected historical academic DB invariants (4/4 intact)
 *  2. Pure-PHP PdfGeneratorHelper produces valid multi-page %PDF-1.4 (> 2 KB, xref, %%EOF)
 *  3. PilotStudyPackProvisioner::provisionAll() provisions all 35 High-Yield pilot chapters
 *     across canonical courses #1907-#1910 with real > 2 KB PDFs on disk, 4 formula cards
 *     (with explicit validity conditions), and 3 structured handbook sections each
 *  4. Strict Video Honesty: media_provider & media_reference remain untouched (`sample_lecture.mp4`)
 *     and PilotReadinessService honestly reports real_hd_videos === 0
 *  5. Idempotent double-run produces 0 duplicate PDF files and 0 duplicate metadata entries
 *  6. BulkImportAdminController::pilotReadiness() & provisionPilotStudyPacks() enforce
 *     strict admin RBAC (403 guest/student, 403 invalid nonce, 200 admin)
 *  7. Admin template #cnmPilotReadinessCard and routes/starter-pyq.php wiring checks (0 native dialogs)
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Controllers\BulkImportAdminController;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Curriculum\PdfGeneratorHelper;
use CNM\Dashboard\Services\Curriculum\PilotReadinessService;
use CNM\Dashboard\Services\Curriculum\PilotStudyPackProvisioner;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertPilot(bool $cond, string $msg): void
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

function checkPilotProtectedInvariants(wpdb $wpdb, string $p, string $phase): void
{
    $s96Score = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT tool_type FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $revRows  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertPilot(
        $s96Score && abs((float) $s96Score['score_obtained'] - 175.00) < 0.01,
        "{$phase}: Student 96 score row 167 = 175.00 intact"
    );
    assertPilot($s96Tools === 17, "{$phase}: Student 96 universal tool states count = 17 intact");
    assertPilot(
        !empty($s95Row24) && ($s95Row24['tool_type'] ?? '') === 'power_planner',
        "{$phase}: Student 95 row 24 (power_planner) intact"
    );
    assertPilot($revRows === 2, "{$phase}: Founder review rows 336 & 337 intact");
}

echo "\n========================================================================\n";
echo "  PILOT 35-CHAPTER STUDY PACKS & HONEST READINESS VERIFICATION SUITE\n";
echo "========================================================================\n\n";

echo "--- Section 1: Pre-Run Protected Academic DB Invariants ---\n";
checkPilotProtectedInvariants($wpdb, $p, 'Pre-run');
if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-run protected DB invariant check failed.\n");
    exit(1);
}

$createdUserIds = [];
$suffix = substr(md5(uniqid('pilot_pdf_', true)), 0, 8);

try {
    // -------------------------------------------------------------------------
    // Section 2: Pure-PHP PdfGeneratorHelper Unit Verification
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Pure-PHP PDF-1.4 Generator Verification ---\n";
    $samplePdf = PdfGeneratorHelper::generateStudyNotesPdf([
        'chapter_title'   => 'Electrostatics — Gauss Law & Dipoles',
        'subject'         => 'Physics',
        'class_level'     => 'Class 12',
        'exam_stream'     => 'JEE Main & NEET UG',
        'weightage_label' => '5.5%',
        'yield_label'     => 'High-Yield',
        'overview'        => 'Authoritative test overview with Greek symbols α, β, Δ, Ω and LaTeX $\\frac{q}{\\varepsilon_0}$.',
        'formula_cards'   => [
            [
                'name'       => 'Gauss Law',
                'expression' => 'Integral(E . dA) = q_in / epsilon_0',
                'units'      => 'N m^2/C',
                'conditions' => 'Valid for any closed Gaussian surface.',
            ],
        ],
        'handbook_sections' => [
            [
                'heading'      => 'Key Concepts',
                'body'         => '<p>Electric flux depends strictly on enclosed charge.</p>',
                'key_takeaway' => 'Always exploit spherical, cylindrical, or planar symmetry.',
            ],
        ],
        'exam_traps'         => ['Thinking E = 0 inside a non-conducting uniformly charged sphere.'],
        'revision_checklist' => ['Verify Gauss Law cube corner flux = q / (8 epsilon_0).'],
        'worked_examples'    => [
            [
                'exam_stream' => 'JEE_MAIN',
                'pyq_year'    => 2024,
                'difficulty'  => 'medium',
                'stem'        => 'A point charge q sits at one corner of a cube. Find flux through the cube.',
                'options'     => ['A' => 'q/(8 epsilon_0)', 'B' => 'q/(6 epsilon_0)', 'C' => 'q/(2 epsilon_0)', 'D' => 'q/epsilon_0'],
                'answer'      => 'A',
                'solution'    => 'By symmetry 8 cubes surround the corner charge, so each cube encloses q/8.',
            ],
        ],
    ]);
    $sampleCheck = PdfGeneratorHelper::validatePdfBytes($samplePdf);
    assertPilot($sampleCheck['valid'], "PdfGeneratorHelper produces valid %PDF-1.4 ({$sampleCheck['bytes']} bytes, {$sampleCheck['page_count']} page(s))");
    assertPilot($sampleCheck['has_header'] && $sampleCheck['has_xref'] && $sampleCheck['has_eof'], 'Generated PDF contains %PDF-1.4 header, xref table, and %%EOF trailer');
    assertPilot($sampleCheck['bytes'] > 2048, "Generated PDF exceeds 2 KB threshold ({$sampleCheck['bytes']} bytes)");

    // -------------------------------------------------------------------------
    // Section 3: Snapshot Video References Before Provisioning (Honesty Guard)
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: Live Provisioning of 35 Pilot Chapters ---\n";
    $provisioner = new PilotStudyPackProvisioner();
    $beforeChapters = $provisioner->fetchPilotChapters();
    assertPilot(count($beforeChapters) === 35, 'Live DB contains exactly 35 High-Yield pilot chapters across #1907-#1910 (found ' . count($beforeChapters) . ')');

    $videoSnapBefore = [];
    foreach ($beforeChapters as $row) {
        $videoSnapBefore[(int) $row['lesson_id']] = [
            'provider'  => (string) $row['media_provider'],
            'reference' => (string) $row['media_reference'],
        ];
    }

    $run1 = PilotStudyPackProvisioner::provisionAll(1);
    assertPilot(!empty($run1['success']), 'PilotStudyPackProvisioner::provisionAll() Run #1 succeeded');
    assertPilot((int) ($run1['provisioned_count'] ?? 0) === 35, 'Run #1 provisioned all 35/35 pilot chapters');
    assertPilot((int) ($run1['by_subject']['Physics'] ?? 0) === 10, 'Physics (#1907): 10 pilot chapters provisioned');
    assertPilot((int) ($run1['by_subject']['Chemistry'] ?? 0) === 8, 'Chemistry (#1908): 8 pilot chapters provisioned');
    assertPilot((int) ($run1['by_subject']['Mathematics'] ?? 0) === 9, 'Mathematics (#1909): 9 pilot chapters provisioned');
    assertPilot((int) ($run1['by_subject']['Biology'] ?? 0) === 8, 'Biology (#1910): 8 pilot chapters provisioned');
    assertPilot((float) ($run1['total_pdf_kb'] ?? 0) > 100.0, 'Total generated PDF corpus exceeds 100 KB on disk (' . ($run1['total_pdf_kb'] ?? 0) . ' KB)');

    // -------------------------------------------------------------------------
    // Section 4: Verify Every Single One of the 35 PDFs, Formula Cards & Handbooks
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: Disk, PDF-1.4 Header, Formula & Handbook Audit (35/35) ---\n";
    $courseRepo = new CourseRepository();
    $baseDir    = rtrim(str_replace('\\', '/', $courseRepo->getProtectedResourcesBaseDir()), '/');

    $validPrimaryPdfs   = 0;
    $validArchivePdfs   = 0;
    $validFormulaSheets = 0;
    $validHandbooks     = 0;
    $allConditionsOk    = true;
    $videoRefsIntact    = true;
    $minPdfBytes        = PHP_INT_MAX;

    foreach ($beforeChapters as $row) {
        $lessonId = (int) $row['lesson_id'];
        $meta = $courseRepo->getLessonMeta($lessonId);
        if (!is_array($meta)) {
            continue;
        }

        // 1. Primary downloadable PDF check (expected by CourseStudentController)
        $fname = (string) ($meta['resource_filename'] ?? '');
        $primaryPath = $baseDir . '/' . basename($fname);
        $archivePath = $baseDir . '/pdfs/' . basename($fname);

        if ($fname !== '' && $courseRepo->checkProtectedResourceExists($fname) && file_exists($primaryPath)) {
            $bytes = (string) file_get_contents($primaryPath);
            $chk   = PdfGeneratorHelper::validatePdfBytes($bytes);
            if ($chk['valid'] && $chk['bytes'] > 2048) {
                $validPrimaryPdfs++;
                if ($chk['bytes'] < $minPdfBytes) {
                    $minPdfBytes = $chk['bytes'];
                }
            }
        }
        if ($fname !== '' && file_exists($archivePath)) {
            $aBytes = (string) file_get_contents($archivePath);
            $aChk   = PdfGeneratorHelper::validatePdfBytes($aBytes);
            if ($aChk['valid'] && $aChk['bytes'] > 2048) {
                $validArchivePdfs++;
            }
        }

        // 2. Formula cards + formula chart + explicit validity conditions
        $cards = is_array($meta['formula_cards'] ?? null) ? $meta['formula_cards'] : [];
        $chartEntries = is_array($meta['formula_chart']['entries'] ?? null) ? $meta['formula_chart']['entries'] : [];
        if (count($cards) >= 3 && count($chartEntries) >= 3) {
            $validFormulaSheets++;
            foreach ($cards as $fc) {
                if (trim((string) ($fc['conditions'] ?? '')) === '') {
                    $allConditionsOk = false;
                }
            }
        }

        // 3. Structured handbook + handbook_sections
        $hbSecs = is_array($meta['handbook']['sections'] ?? null) ? $meta['handbook']['sections'] : [];
        $hbMirror = is_array($meta['handbook_sections'] ?? null) ? $meta['handbook_sections'] : [];
        if (count($hbSecs) >= 3 && count($hbMirror) >= 3) {
            $validHandbooks++;
        }

        // 4. Verify DB media_provider & media_reference untouched
        $liveLesson = $wpdb->get_row($wpdb->prepare(
            "SELECT media_provider, media_reference FROM {$p}cnm_course_lessons WHERE id = %d",
            $lessonId
        ), ARRAY_A);
        if (
            !$liveLesson
            || (string) $liveLesson['media_provider'] !== $videoSnapBefore[$lessonId]['provider']
            || (string) $liveLesson['media_reference'] !== $videoSnapBefore[$lessonId]['reference']
        ) {
            $videoRefsIntact = false;
        }
    }

    assertPilot($validPrimaryPdfs === 35, "35/35 primary downloadable PDFs exist on disk, valid %PDF-1.4, > 2 KB (min={$minPdfBytes} bytes)");
    assertPilot($validArchivePdfs === 35, '35/35 organized archive PDFs exist in app/protected_resources/pdfs/ (valid %PDF-1.4, > 2 KB)');
    assertPilot($validFormulaSheets === 35, '35/35 pilot lessons have structured formula_cards + formula_chart entries persisted');
    assertPilot($allConditionsOk, 'All provisioned formula cards include non-empty validity conditions (Gate 3 compliant)');
    assertPilot($validHandbooks === 35, '35/35 pilot lessons have 3 structured handbook & handbook_sections entries persisted');
    assertPilot($videoRefsIntact, '100% Video Honesty Guard: all 35 media_provider & media_reference rows untouched (zero fabrication)');

    // -------------------------------------------------------------------------
    // Section 5: Idempotent Double-Run Verification (0 Duplicates)
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: Idempotent Double-Run Verification ---\n";
    $rootFilesBefore    = glob($baseDir . '/pilot_ch_*.pdf') ?: [];
    $archiveFilesBefore = glob($baseDir . '/pdfs/pilot_ch_*.pdf') ?: [];

    $run2 = PilotStudyPackProvisioner::provisionAll(1);
    $rootFilesAfter     = glob($baseDir . '/pilot_ch_*.pdf') ?: [];
    $archiveFilesAfter  = glob($baseDir . '/pdfs/pilot_ch_*.pdf') ?: [];

    assertPilot(!empty($run2['success']), 'PilotStudyPackProvisioner::provisionAll() Run #2 succeeded');
    assertPilot((int) ($run2['updated_existing'] ?? 0) === 35, 'Run #2 recognized all 35/35 chapters as existing packs (idempotent update)');
    assertPilot(count($rootFilesBefore) === 35 && count($rootFilesAfter) === 35, 'Zero duplicate files in app/protected_resources/ (35 before === 35 after)');
    assertPilot(count($archiveFilesBefore) === 35 && count($archiveFilesAfter) === 35, 'Zero duplicate files in app/protected_resources/pdfs/ (35 before === 35 after)');

    $sampleMetaAfter = $courseRepo->getLessonMeta(3041);
    assertPilot(count($sampleMetaAfter['resources'] ?? []) === 1, 'Zero duplicate entries in lesson resources metadata (count === 1)');
    assertPilot(count($sampleMetaAfter['formula_cards'] ?? []) === 4, 'Zero duplicate entries in lesson formula_cards (count === 4)');
    assertPilot(count($sampleMetaAfter['handbook_sections'] ?? []) === 3, 'Zero duplicate entries in lesson handbook_sections (count === 3)');

    // -------------------------------------------------------------------------
    // Section 6: Honest PilotReadinessService Audit
    // -------------------------------------------------------------------------
    echo "\n--- Section 6: Honest PilotReadinessService Audit ---\n";
    $readinessSvc = new PilotReadinessService();
    $report       = $readinessSvc->getReadinessReport();

    assertPilot(!empty($report['success']), 'PilotReadinessService::getReadinessReport() returned success=true');
    assertPilot((int) ($report['total_canonical_chapters'] ?? 0) >= 116, 'Total canonical chapters >= 116 (' . ($report['total_canonical_chapters'] ?? 0) . ')');
    assertPilot((int) ($report['pilot_chapters'] ?? 0) === 35, 'Pilot chapters count === 35');
    $expectedNonFixtureHdCount = 0;
    foreach ($beforeChapters as $row) {
        $ref = trim((string) ($row['media_reference'] ?? ''));
        $prov = strtolower(trim((string) ($row['media_provider'] ?? '')));
        if ($ref === '' || str_contains(strtolower($ref), 'sample_lecture') || str_contains(strtolower($ref), 'placeholder') || str_contains(strtolower($ref), 'fixture')) {
            continue;
        }
        if ($prov === 'local_fixture') {
            continue;
        }
        $vidPath = $baseDir . '/videos/' . basename($ref);
        if (file_exists($vidPath) && filesize($vidPath) > 102400) {
            $expectedNonFixtureHdCount++;
        }
    }
    assertPilot((int) ($report['real_hd_videos'] ?? -1) === $expectedNonFixtureHdCount, "HONESTY CHECK: real_hd_videos === {$expectedNonFixtureHdCount} (excludes all sample_lecture.mp4 fixtures)");
    assertPilot((int) ($report['study_pdfs_on_disk'] ?? 0) === 35, 'study_pdfs_on_disk === 35/35 verified on disk');
    assertPilot((int) ($report['formula_sheets_ready'] ?? 0) === 35, 'formula_sheets_ready === 35/35');
    assertPilot((int) ($report['handbook_notes_ready'] ?? 0) === 35, 'handbook_notes_ready === 35/35');
    assertPilot((int) ($report['checkpoint_mcqs_ready'] ?? 0) === 35, 'checkpoint_mcqs_ready === 35/35 chapters');
    assertPilot((int) ($report['checkpoint_mcqs_total'] ?? 0) === 65, 'checkpoint_mcqs_total === 65 published MCQs');
    assertPilot((int) ($report['cbt_questions_ready'] ?? 0) >= 64, 'cbt_questions_ready >= 64 (' . ($report['cbt_questions_ready'] ?? 0) . ')');
    assertPilot(is_array($report['cloud_hls_provider_status'] ?? null) && isset($report['cloud_hls_provider_status']['driver']), 'cloud_hls_provider_status populated via MediaProviderFactory');

    // -------------------------------------------------------------------------
    // Section 7: Controller RBAC & CSRF Security Audit
    // -------------------------------------------------------------------------
    echo "\n--- Section 7: Admin REST Endpoint RBAC & CSRF Security Audit ---\n";
    $studentId = wp_insert_user([
        'user_login' => "pilot_stu_{$suffix}",
        'user_pass'  => wp_generate_password(16, true),
        'user_email' => "pilot_stu_{$suffix}@example.test",
        'role'       => 'subscriber',
    ]);
    $adminId = wp_insert_user([
        'user_login' => "pilot_adm_{$suffix}",
        'user_pass'  => wp_generate_password(16, true),
        'user_email' => "pilot_adm_{$suffix}@example.test",
        'role'       => 'administrator',
    ]);
    if (!is_wp_error($studentId)) $createdUserIds[] = (int) $studentId;
    if (!is_wp_error($adminId))   $createdUserIds[] = (int) $adminId;

    $controller = new BulkImportAdminController();

    // Guest -> 403
    wp_set_current_user(0);
    $resGuestGet  = $controller->pilotReadiness(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/pilot-readiness'));
    $resGuestPost = $controller->provisionPilotStudyPacks(new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs'));
    assertPilot($resGuestGet->get_status() === 403, 'GET /courses/admin/pilot-readiness rejects guest with 403');
    assertPilot($resGuestPost->get_status() === 403, 'POST /courses/admin/provision-pilot-study-packs rejects guest with 403');

    // Student -> 403
    wp_set_current_user((int) $studentId);
    $resStuGet  = $controller->pilotReadiness(new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/pilot-readiness'));
    $resStuPost = $controller->provisionPilotStudyPacks(new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs'));
    assertPilot($resStuGet->get_status() === 403, 'GET /courses/admin/pilot-readiness rejects non-admin student with 403');
    assertPilot($resStuPost->get_status() === 403, 'POST /courses/admin/provision-pilot-study-packs rejects non-admin student with 403');

    // Admin with invalid CSRF nonce -> 403
    wp_set_current_user((int) $adminId);
    $badReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs');
    $badReq->set_header('x-wp-nonce', 'invalid_nonce_value');
    $resBadNonce = $controller->provisionPilotStudyPacks($badReq);
    assertPilot($resBadNonce->get_status() === 403, 'POST /courses/admin/provision-pilot-study-packs rejects invalid CSRF nonce with 403');

    // Admin with valid nonce -> 200
    $validNonce = wp_create_nonce('wp_rest');
    $okGetReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/pilot-readiness');
    $okGetReq->set_header('x-wp-nonce', $validNonce);
    $resAdminGet = $controller->pilotReadiness($okGetReq);
    $getData = $resAdminGet->get_data();
    assertPilot($resAdminGet->get_status() === 200 && !empty($getData['success']) && (int) ($getData['study_pdfs_on_disk'] ?? 0) === 35 && (int) ($getData['real_hd_videos'] ?? -1) === $expectedNonFixtureHdCount, "GET /courses/admin/pilot-readiness returns 200 with 35/35 PDFs & {$expectedNonFixtureHdCount}/35 honest HD videos");

    $okPostReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs');
    $okPostReq->set_header('x-wp-nonce', $validNonce);
    $resAdminPost = $controller->provisionPilotStudyPacks($okPostReq);
    $postData = $resAdminPost->get_data();
    assertPilot($resAdminPost->get_status() === 200 && !empty($postData['success']) && (int) ($postData['readiness']['real_hd_videos'] ?? -1) === $expectedNonFixtureHdCount, 'POST /courses/admin/provision-pilot-study-packs returns 200 with refreshed honest readiness');

    // -------------------------------------------------------------------------
    // Section 8: Template & Route Static Wiring Audit (Zero Native Dialogs)
    // -------------------------------------------------------------------------
    echo "\n--- Section 8: Admin Template & Route Wiring Checks ---\n";
    $pluginDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
    $tplSrc    = (string) file_get_contents($pluginDir . '/templates/admin/curriculum-manager.php');
    foreach (glob($pluginDir . '/templates/admin/partials/curriculum-*.php') ?: [] as $partialPath) {
        $tplSrc .= "\n" . (string) file_get_contents($partialPath);
    }
    $tplSrc   .= "\n" . (string) file_get_contents($pluginDir . '/assets/js/admin-curriculum.js');
    $routeSrc  = (string) file_get_contents($pluginDir . '/routes/starter-pyq.php');

    assertPilot(str_contains($tplSrc, 'id="cnmPilotReadinessCard"'), 'curriculum-manager.php renders #cnmPilotReadinessCard');
    assertPilot(str_contains($tplSrc, 'Provision 35 Pilot Study PDFs'), 'curriculum-manager.php includes 1-click Provision 35 Pilot Study PDFs button');
    assertPilot(str_contains($tplSrc, '/courses/admin/media/presigned-upload'), 'curriculum-manager.php wires Direct Cloud HLS Upload trigger');
    assertPilot(
        str_contains($routeSrc, '/courses/admin/pilot-readiness') && str_contains($routeSrc, '/courses/admin/provision-pilot-study-packs'),
        'routes/starter-pyq.php registers both pilot readiness & provisioning endpoints'
    );
    assertPilot(
        !preg_match('/(?<![.\w])(?:window\.)?(?:alert|confirm|prompt)\s*\(/', $tplSrc),
        'curriculum-manager.php has 0 native browser alert/confirm/prompt dialogs'
    );
} finally {
    wp_set_current_user(0);
    foreach ($createdUserIds as $uid) {
        if ($uid > 0) {
            wp_delete_user($uid);
        }
    }
}

echo "\n--- Section 9: Post-Run Protected Academic DB Invariants ---\n";
checkPilotProtectedInvariants($wpdb, $p, 'Post-run');

echo "\n========================================================================\n";
echo sprintf("  RESULT: %d PASSED, %d FAILED (TOTAL: %d)\n", $passed, $failed, $passed + $failed);
echo "========================================================================\n\n";

exit($failed > 0 ? 1 : 0);
