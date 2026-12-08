<?php
declare(strict_types=1);

/**
 * Track C Integration Suite — Cloud HLS, Bulk CSV/JSON/LaTeX Importer, Live Multi-Channel Notifications & Multi-Child Parent Portal
 *
 * Verifies:
 * 1. Pre-run & post-run protected historical database invariants
 * 2. Schema Migration 8.30.0 (AddNotificationLogAndParentTablesMigration) + 6 M2 secondary indexes + repeat-safe idempotency
 * 3. CloudHlsMediaProvider (Cloudflare Stream JWT, Bunny Stream SHA-256 + IP binding, S3/CloudFront HLS, presigned upload, local fallback) + MediaProviderFactory
 * 4. lesson-player.php HLS .m3u8 source, Dynamic Moving Watermark (#cnmVideoWatermark), & Honest Placeholder Video Notice
 * 5. BulkCurriculumImporterService (CSV/JSON MCQs + LaTeX delimiter error detection + idempotent commit + multi-lecture playlist) + BulkImportAdminController RBAC
 * 6. CourseAdminController::saveSectionQuickContent formula_cards preservation & real uploaded video reference preservation
 * 7. LiveNotificationDispatcher (in-app DB write, @cnm-local-test.internal email suppression, WhatsApp fail-closed staged + logs),
 *    StagedWhatsAppNotificationService phone meta lookup fix, NotificationService/NotificationController ownership, & MentorWorkflowService hooks
 * 8. Rebuilt Parent Portal (multi-child resolution, ?child_id switching, unauthorized child blocking, POST /parent/link-child via cnm_parent_share_code, rendered shell UI)
 * 9. routes/media-parent-ops.php route declarations
 */

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\BulkImportAdminController;
use CNM\Dashboard\App\Controllers\CourseAdminController;
use CNM\Dashboard\App\Controllers\DashboardController;
use CNM\Dashboard\App\Controllers\NotificationController;
use CNM\Dashboard\Contracts\VerifiedMigrationInterface;
use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\Migrations\AddNotificationLogAndParentTablesMigration;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Services\Curriculum\BulkCurriculumImporterService;
use CNM\Dashboard\Services\Media\CloudHlsMediaProvider;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;
use CNM\Dashboard\Services\Media\MediaProviderFactory;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use CNM\Dashboard\Services\Notification\LiveNotificationDispatcher;
use CNM\Dashboard\Services\Notification\StagedWhatsAppNotificationService;
use CNM\Dashboard\Services\NotificationService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertTrackC(bool $cond, string $msg): void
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

echo "\n====================================================================\n";
echo "  TRACK C: CLOUD HLS, BULK IMPORTER, NOTIFICATIONS & PARENT PORTAL\n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. Pre-Run Protected Database Invariants
// -----------------------------------------------------------------------------
echo "--- 1. Pre-Run Database Invariants ---\n";
$s96ScoreBefore = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24Before = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336Before   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertTrackC($s96ScoreBefore && abs((float) $s96ScoreBefore['score_obtained'] - 175.00) < 0.01, 'Pre-check: Student 96 score row 167 = 175.00');
assertTrackC($s96ToolsBefore === 17, 'Pre-check: Student 96 universal tool states count = 17');
assertTrackC(!empty($s95Row24Before) && ($s95Row24Before['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Pre-check: Student 95 row 24 intact');
assertTrackC($rev336Before === 2, 'Pre-check: Founder review rows 336 and 337 intact');

if ($failed > 0) {
    fwrite(STDERR, "FATAL: Pre-run invariants failed. Aborting.\n");
    exit(1);
}

$uid = substr(md5(uniqid('track_c_', true)), 0, 8);
$container = Container::getInstance();
$courseRepo = $container->make(CourseRepository::class);
$checkpointRepo = $container->make(CheckpointRepository::class);

$createdUserIds   = [];
$createdCourseIds = [];
$createdOptionKeys = [];

try {
    // -------------------------------------------------------------------------
    // 2. Migration 8.30.0 + 6 Secondary Indexes + Idempotency
    // -------------------------------------------------------------------------
    echo "\n--- 2. Migration 8.30.0 & Secondary Indexes ---\n";
    $migration = new AddNotificationLogAndParentTablesMigration($wpdb);
    assertTrackC($migration instanceof VerifiedMigrationInterface, 'Migration implements VerifiedMigrationInterface');
    assertTrackC($migration->getVersion() === '8.30.0', 'Migration version is 8.30.0');

    $migration->up();
    $migration->up(); // Repeat-safe idempotency test
    $migration->assertPostconditions();
    assertTrackC(true, 'Migration 8.30.0 up() executed twice idempotently & assertPostconditions() passed');

    $inspector = $migration->getSchemaInspector();
    assertTrackC($inspector->tableExists('cnm_notification_logs'), 'Table wp_cnm_notification_logs exists');
    assertTrackC($inspector->tableExists('cnm_parent_digests'), 'Table wp_cnm_parent_digests exists');
    assertTrackC($inspector->indexExists('cnm_notification_logs', 'idx_user_created'), 'wp_cnm_notification_logs has idx_user_created');
    assertTrackC($inspector->indexExists('cnm_notification_logs', 'idx_channel_status'), 'wp_cnm_notification_logs has idx_channel_status');
    assertTrackC($inspector->indexExists('cnm_parent_digests', 'uq_parent_student_week'), 'wp_cnm_parent_digests has uq_parent_student_week');

    $expectedSecondary = [
        ['cnm_notifications',          'idx_recipient_id'],
        ['cnm_goals',                  'idx_student_id'],
        ['cnm_brain_dump_logs',        'idx_student_id'],
        ['cnm_brain_dump_aggregates',  'idx_student_id'],
        ['cnm_daily_missions_history', 'idx_student_id'],
        ['cnm_weakness_history',       'idx_student_id'],
    ];
    foreach ($expectedSecondary as [$tbl, $idx]) {
        assertTrackC($inspector->indexExists($tbl, $idx), "Secondary index {$idx} exists on {$p}{$tbl}");
    }

    // -------------------------------------------------------------------------
    // 3. CloudHlsMediaProvider & MediaProviderFactory
    // -------------------------------------------------------------------------
    echo "\n--- 3. CloudHlsMediaProvider & MediaProviderFactory ---\n";
    $localFactoryProvider = MediaProviderFactory::create('local_fixture');
    assertTrackC($localFactoryProvider instanceof LocalFixtureMediaProvider, 'MediaProviderFactory resolves local_fixture to LocalFixtureMediaProvider');

    // Cloudflare Stream HS256 signed HLS
    $cfProvider = new CloudHlsMediaProvider(CloudHlsMediaProvider::DRIVER_CLOUDFLARE, [
        'cloudflare_account_id'    => 'acct_test_123',
        'cloudflare_signing_key_id'=> 'kid_test_01',
        'cloudflare_signing_key'   => 'super-secret-cf-hs256-key-for-test-only',
        'cloudflare_customer_host' => 'customer-demo.cloudflarestream.com',
    ]);
    $cfSession = $cfProvider->generatePlaybackSession(101, 501, 'cloudflare://vid_phy_ch01', 1800);
    assertTrackC($cfSession['provider'] === 'cloudflare_stream', 'Cloudflare provider returns cloudflare_stream');
    assertTrackC(str_contains($cfSession['stream_url'], 'https://customer-demo.cloudflarestream.com/') && str_ends_with($cfSession['stream_url'], '/manifest/video.m3u8'), 'Cloudflare stream_url is signed HLS .m3u8 manifest');
    assertTrackC($cfProvider->validatePlaybackSession($cfSession['token'], 101, 501), 'Cloudflare JWT validates for bound student + lesson');
    assertTrackC(!$cfProvider->validatePlaybackSession($cfSession['token'], 999, 501), 'Cloudflare JWT rejects mismatched student ID');
    assertTrackC(!$cfProvider->validatePlaybackSession($cfSession['token'], 101, 999), 'Cloudflare JWT rejects mismatched lesson ID');

    $cfUpload = $cfProvider->createDirectUploadTarget(501, ['filename' => 'ch01_kinematics.mp4']);
    assertTrackC(!empty($cfUpload['is_live_cloud']) && $cfUpload['provider'] === 'cloudflare_stream' && str_contains($cfUpload['upload_url'], 'upload.videodelivery.net'), 'Cloudflare direct upload target generated');

    // Bunny Stream SHA-256 token + IP binding
    $bunnyProvider = new CloudHlsMediaProvider(CloudHlsMediaProvider::DRIVER_BUNNY, [
        'bunny_library_id' => '245001',
        'bunny_api_key'    => 'bunny-api-secret',
        'bunny_cdn_host'   => 'vz-demo123.b-cdn.net',
        'bunny_token_key'  => 'bunny-token-signing-secret',
        'bunny_bind_ip'    => true,
        'client_ip'        => '192.0.2.44',
    ]);
    $bunnySession = $bunnyProvider->generatePlaybackSession(102, 502, 'bunny://a1b2c3d4-guid', 1800);
    assertTrackC($bunnySession['provider'] === 'bunny_stream', 'Bunny provider returns bunny_stream');
    assertTrackC(str_contains($bunnySession['stream_url'], 'https://vz-demo123.b-cdn.net/a1b2c3d4-guid/playlist.m3u8') && str_contains($bunnySession['stream_url'], 'token='), 'Bunny stream_url is SHA-256 signed HLS playlist.m3u8');
    assertTrackC(!empty($bunnySession['ip_bound']), 'Bunny session binds client IP when configured');
    assertTrackC($bunnyProvider->validatePlaybackSession($bunnySession['token'], 102, 502), 'Bunny token validates for bound student + lesson');
    assertTrackC(!$bunnyProvider->validatePlaybackSession($bunnySession['token'] . 'tamper', 102, 502), 'Bunny token rejects tampered signature');

    $bunnyUpload = $bunnyProvider->createDirectUploadTarget(502, ['filename' => 'ch02.mp4']);
    assertTrackC(!empty($bunnyUpload['is_live_cloud']) && !empty($bunnyUpload['headers']['AuthorizationSignature']), 'Bunny direct upload target includes SHA-256 AuthorizationSignature');

    // AWS S3 / CloudFront HLS
    $s3Provider = new CloudHlsMediaProvider(CloudHlsMediaProvider::DRIVER_S3_HLS, [
        's3_bucket'              => 'cnm-hls-bucket',
        's3_region'              => 'ap-south-1',
        'cloudfront_domain'      => 'd12345.cloudfront.net',
        'cloudfront_key_pair_id' => 'K2CNMKEYPAIR',
        'cloudfront_signing_key' => 's3-cf-signing-secret-key',
    ]);
    $s3Session = $s3Provider->generatePlaybackSession(103, 503, 's3://physics/rotational', 1800);
    assertTrackC($s3Session['provider'] === 's3_hls' && str_contains($s3Session['stream_url'], 'master.m3u8') && str_contains($s3Session['stream_url'], 'Signature='), 'S3/CloudFront HLS generates signed master.m3u8 URL');
    assertTrackC($s3Provider->validatePlaybackSession($s3Session['token'], 103, 503), 'S3/CloudFront token validates for bound student + lesson');

    // Fail-safe local fallback when cloud keys are absent or sample_lecture.mp4
    $unconfiguredCloud = new CloudHlsMediaProvider(CloudHlsMediaProvider::DRIVER_CLOUDFLARE, []);
    $fbSession = $unconfiguredCloud->generatePlaybackSession(104, 504, 'cloudflare://vid_fallback', 900);
    assertTrackC($fbSession['provider'] === 'local_fixture' && !empty($fbSession['fallback']), 'Unconfigured CloudHlsMediaProvider safely falls back to LocalFixtureMediaProvider');
    assertTrackC($unconfiguredCloud->validatePlaybackSession($fbSession['token'], 104, 504), 'Local fallback token validates cleanly through CloudHlsMediaProvider');
    $placeholderFb = $cfProvider->generatePlaybackSession(104, 504, 'sample_lecture.mp4', 900);
    assertTrackC($placeholderFb['provider'] === 'local_fixture', 'sample_lecture.mp4 always delegates to local_fixture even when cloud configured');

    // -------------------------------------------------------------------------
    // 4. Create Disposable Test Accounts (Admin, Mentor, Parent, 3 Students)
    // -------------------------------------------------------------------------
    $adminId = wp_create_user('tc_adm_' . $uid, 'AdminPass123!', 'tc_adm_' . $uid . '@cnm-local-test.internal');
    (new WP_User($adminId))->set_role('administrator');
    $createdUserIds[] = $adminId;

    $mentorId = wp_create_user('tc_mnt_' . $uid, 'MentorPass123!', 'tc_mnt_' . $uid . '@cnm-local-test.internal');
    (new WP_User($mentorId))->set_role('mentor');
    $createdUserIds[] = $mentorId;

    $parentId = wp_create_user('tc_par_' . $uid, 'ParentPass123!', 'tc_par_' . $uid . '@cnm-local-test.internal');
    (new WP_User($parentId))->set_role('parent');
    $createdUserIds[] = $parentId;

    $student1Id = wp_create_user('tc_stu1_' . $uid, 'StuPass123!', 'tc_stu1_' . $uid . '@cnm-local-test.internal');
    (new WP_User($student1Id))->set_role('student');
    $createdUserIds[] = $student1Id;

    $student2Id = wp_create_user('tc_stu2_' . $uid, 'StuPass123!', 'tc_stu2_' . $uid . '@cnm-local-test.internal');
    (new WP_User($student2Id))->set_role('student');
    $createdUserIds[] = $student2Id;

    $student3Id = wp_create_user('tc_stu3_' . $uid, 'StuPass123!', 'tc_stu3_' . $uid . '@cnm-local-test.internal');
    (new WP_User($student3Id))->set_role('student');
    $createdUserIds[] = $student3Id;

    // -------------------------------------------------------------------------
    // 5. lesson-player.php HLS + Moving Watermark + Placeholder Notice
    // -------------------------------------------------------------------------
    echo "\n--- 4. lesson-player.php Watermark, HLS & Placeholder Notice ---\n";
    $lpTemplatePath = WP_PLUGIN_DIR . '/cnm-dashboard/templates/courses/lesson-player.php';
    $lpRender = static function (array $vars) use ($lpTemplatePath): string {
        extract($vars, EXTR_SKIP);
        ob_start();
        include $lpTemplatePath;
        return (string) ob_get_clean();
    };
    $baseLpVars = [
        'lesson' => [
            'id'              => 99991,
            'course_id'       => 1907,
            'title'           => 'Test Lesson',
            'course_title'    => 'Physics XI',
            'product_code'    => 'RECONNECT',
            'subject_name'    => 'Physics',
            'media_reference' => 'sample_lecture.mp4',
            'duration_seconds'=> 600,
            'progress'        => [],
        ],
        'courseOutline' => ['sections' => [], 'unsectioned_lessons' => []],
        'savedNote'     => '',
        'studentId'     => $student1Id,
        'stream_url'    => 'https://customer-demo.cloudflarestream.com/jwt/manifest/video.m3u8',
        'rest_nonce'    => 'testnonce',
        'checkpoint'    => [],
        'doubts'        => [],
        'bookmarks'     => [],
        'nextAction'    => [],
        'existing_review_prompts' => [],
        'existing_review_uids'    => [],
    ];
    $lpHtml = $lpRender($baseLpVars);
    assertTrackC(str_contains($lpHtml, 'id="cnmVideoWatermark"'), 'lesson-player.php renders #cnmVideoWatermark overlay');
    assertTrackC(str_contains($lpHtml, 'CNM · ID #' . $student1Id . ' · tc***@cnm-local-test.internal'), 'lesson-player.php watermark includes student ID and masked email');
    assertTrackC(str_contains($lpHtml, 'id="cnm-placeholder-video-notice"') && str_contains($lpHtml, 'Preview Placeholder'), 'lesson-player.php shows honest Preview Placeholder notice for sample_lecture.mp4');
    assertTrackC(str_contains($lpHtml, 'application/vnd.apple.mpegurl') && str_contains($lpHtml, 'attachCnmVideoSource'), 'lesson-player.php supports HLS .m3u8 playback');

    // -------------------------------------------------------------------------
    // 6. BulkCurriculumImporterService + BulkImportAdminController + CourseAdminController Fix
    // -------------------------------------------------------------------------
    echo "\n--- 5. Bulk Importer & CourseAdminController Fix ---\n";
    wp_set_current_user($adminId);

    $courseId = $courseRepo->createCourse([
        'title'           => 'Track C Bulk Test Course ' . $uid,
        'slug'            => 'track-c-course-' . $uid,
        'product_code'    => 'reconnect',
        'status'          => 'published',
        'is_test_fixture' => 1,
    ]);
    $createdCourseIds[] = $courseId;

    $sectionId = $courseRepo->createSection([
        'course_id'  => $courseId,
        'title'      => 'Ch 01: Rotational Mechanics ' . $uid,
        'sort_order' => 1,
    ]);

    $lessonId = $courseRepo->createLesson([
        'course_id'        => $courseId,
        'section_id'       => $sectionId,
        'title'            => 'Torque & Angular Momentum',
        'media_provider'   => 'local_fixture',
        'media_reference'  => 'real_rotational_hd.mp4',
        'duration_seconds' => 1200,
        'sort_order'       => 1,
        'status'           => 'published',
    ]);

    // 6A. CourseAdminController::saveSectionQuickContent formula_cards & video preservation
    $courseRepo->saveLessonMeta($lessonId, [
        'formula_cards' => [
            ['id' => 'formula_1', 'label' => 'Torque', 'name' => 'Torque', 'expression' => '$\\tau = r \\times F$', 'conditions' => 'Rigid body'],
            ['id' => 'formula_2', 'label' => 'Angular Momentum', 'name' => 'Angular Momentum', 'expression' => '$L = I\\omega$', 'conditions' => 'Principal axis'],
        ],
    ]);

    $courseAdminCtrl = $container->make(CourseAdminController::class);
    $qcReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/admin/sections/{$sectionId}/quick-content");
    $qcReq->set_header('Content-Type', 'application/json');
    $qcReq->set_body((string) wp_json_encode([
        'section_id'         => $sectionId,
        'lesson_id'          => $lessonId,
        'video_reference'    => '', // Empty: MUST NOT overwrite real_rotational_hd.mp4
        'handbook_summary'   => 'Quick summary note update.',
        'formula_expression' => '$\\tau = I\\alpha$',
        'formula_conditions' => 'Constant moment of inertia',
        'status'             => 'published',
    ]));
    $qcResp = $courseAdminCtrl->saveSectionQuickContent($qcReq);
    assertTrackC($qcResp->get_status() === 200, 'saveSectionQuickContent returns HTTP 200');

    $updatedLessonRow = $courseRepo->getLessonById($lessonId);
    $updatedLessonMeta = $courseRepo->getLessonMeta($lessonId);
    assertTrackC($updatedLessonRow && $updatedLessonRow->media_reference === 'real_rotational_hd.mp4', 'saveSectionQuickContent preserves real uploaded video reference when video_reference is empty');
    assertTrackC(count($updatedLessonMeta['formula_cards'] ?? []) === 3, 'saveSectionQuickContent preserves existing 2 formula_cards and appends 3rd (count = 3)');

    // Also ensure passing sample_lecture.mp4 does NOT downgrade real_rotational_hd.mp4
    $qcReq2 = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/admin/sections/{$sectionId}/quick-content");
    $qcReq2->set_header('Content-Type', 'application/json');
    $qcReq2->set_body((string) wp_json_encode([
        'section_id'      => $sectionId,
        'lesson_id'       => $lessonId,
        'video_reference' => 'sample_lecture.mp4',
        'status'          => 'published',
    ]));
    $courseAdminCtrl->saveSectionQuickContent($qcReq2);
    $updatedLessonRow2 = $courseRepo->getLessonById($lessonId);
    assertTrackC($updatedLessonRow2 && $updatedLessonRow2->media_reference === 'real_rotational_hd.mp4', 'saveSectionQuickContent refuses to downgrade real uploaded video to sample_lecture.mp4');

    // 6B. BulkCurriculumImporterService: CSV + JSON MCQ dry-run + LaTeX error detection + idempotent commit
    $importer = new BulkCurriculumImporterService($courseRepo, $checkpointRepo, $wpdb);

    $csvWithBadLatex = implode("\n", [
        'question_type,stem_en,stem_hi,options,correct_answer,solution_en,chapter_key,pyq_year,difficulty',
        'mcq_single,"Find torque for $r=2$ and $F=5$","बल आघूर्ण ज्ञात करें","A:$5$|B:$10$|C:$15$|D:$20$",B,"Use $\\tau = rF = 10$",rotational,2023,easy',
        'numerical,"Broken LaTeX $E = mc^2","गलत लेटेक्स","",42,"Unbalanced $F = ma",rotational,2024,hard',
        'multi_correct,"Select true statements about $$L = I\\omega$$","सही कथन चुनें","A:Conserved when $\\tau_{ext}=0$|B:Vector quantity|C:Scalar|D:Always zero","A,B","Both A and B hold.",rotational,2022,medium',
    ]);

    $previewCsv = $importer->previewImport('mcq', $csvWithBadLatex, 'csv', ['lesson_id' => $lessonId]);
    assertTrackC($previewCsv['total_rows'] === 3, 'CSV dry-run parsed all 3 MCQ rows');
    assertTrackC($previewCsv['valid_rows'] === 2 && $previewCsv['invalid_rows'] === 1, 'CSV dry-run detected 2 valid rows and 1 LaTeX error row');
    assertTrackC(str_contains((string) ($previewCsv['rows'][1]['errors'][0] ?? ''), 'Unbalanced inline LaTeX'), 'Row 2 reports exact unbalanced inline LaTeX delimiter error');

    // Commit blocked when invalid rows exist and skip_invalid is false
    $blockedCommit = $importer->commitImport('mcq', $csvWithBadLatex, 'csv', ['lesson_id' => $lessonId, 'skip_invalid' => false]);
    assertTrackC(empty($blockedCommit['committed']), 'Commit blocks payload containing LaTeX errors when skip_invalid=false');

    // Commit valid rows with skip_invalid=true -> inserts 2
    $firstCommit = $importer->commitImport('mcq', $csvWithBadLatex, 'csv', ['lesson_id' => $lessonId, 'skip_invalid' => true, 'user_id' => $adminId]);
    assertTrackC(!empty($firstCommit['committed']) && $firstCommit['inserted'] === 2 && $firstCommit['updated'] === 0, 'First MCQ commit inserted 2 valid questions into wp_cnm_checkpoint_questions');
    foreach ($firstCommit['question_ids'] as $qid) {
        $createdOptionKeys[] = "cnm_checkpoint_question_meta_{$qid}";
    }

    // Second identical commit -> idempotently updates 2, inserts 0
    $secondCommit = $importer->commitImport('mcq', $csvWithBadLatex, 'csv', ['lesson_id' => $lessonId, 'skip_invalid' => true, 'user_id' => $adminId]);
    assertTrackC(!empty($secondCommit['committed']) && $secondCommit['inserted'] === 0 && $secondCommit['updated'] === 2, 'Second MCQ commit is 100% idempotent (0 inserted, 2 updated)');

    // 6C. Bulk Multi-Lecture Chapter Playlist JSON import
    $lecturesJson = wp_json_encode([
        [
            'course_id'        => $courseId,
            'section_id'       => $sectionId,
            'title'            => 'Playlist Lec 02: Moment of Inertia ' . $uid,
            'video_reference'  => 'cloudflare://vid_moi_02',
            'duration_seconds' => 1500,
            'pdf_url'          => 'moi_notes.pdf',
            'pdf_title'        => 'MOI Standard Shapes PDF',
            'sort_order'       => 2,
            'status'           => 'published',
        ],
        [
            'course_id'        => $courseId,
            'section_id'       => $sectionId,
            'title'            => 'Playlist Lec 03: Rolling Motion ' . $uid,
            'video_reference'  => 'bunny://guid_rolling_03',
            'duration_seconds' => 1800,
            'pdf_url'          => 'rolling_notes.pdf',
            'sort_order'       => 3,
            'status'           => 'published',
        ],
    ]);
    $lecCommit1 = $importer->commitImport('lectures', (string) $lecturesJson, 'json', ['course_id' => $courseId, 'section_id' => $sectionId]);
    assertTrackC(!empty($lecCommit1['committed']) && $lecCommit1['inserted'] === 2, 'Bulk multi-lecture import inserted 2 sequenced chapter lectures');
    $lecCommit2 = $importer->commitImport('lectures', (string) $lecturesJson, 'json', ['course_id' => $courseId, 'section_id' => $sectionId]);
    assertTrackC(!empty($lecCommit2['committed']) && $lecCommit2['inserted'] === 0 && $lecCommit2['updated'] === 2, 'Bulk multi-lecture re-commit is 100% idempotent');

    // 6D. BulkImportAdminController RBAC & Presigned Upload Endpoint
    $bulkCtrl = new BulkImportAdminController($importer);
    wp_set_current_user($student1Id);
    $stuTplReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/bulk-import/template');
    assertTrackC($bulkCtrl->template($stuTplReq)->get_status() === 403, 'BulkImportAdminController strictly denies student access (HTTP 403)');

    wp_set_current_user($adminId);
    $admTplReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/admin/bulk-import/template');
    $admTplReq->set_param('import_type', 'mcq');
    $admTplReq->set_param('format', 'csv');
    $admTplResp = $bulkCtrl->template($admTplReq);
    assertTrackC($admTplResp->get_status() === 200 && str_contains((string) ($admTplResp->get_data()['content'] ?? ''), 'question_type'), 'BulkImportAdminController serves CSV template to admin (HTTP 200)');

    $presignReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/courses/admin/media/presigned-upload');
    $presignReq->set_header('Content-Type', 'application/json');
    $presignReq->set_body((string) wp_json_encode(['lesson_id' => $lessonId, 'filename' => 'lec_hd.mp4']));
    $presignResp = $bulkCtrl->presignedUpload($presignReq);
    assertTrackC($presignResp->get_status() === 200 && !empty($presignResp->get_data()['target']['upload_url']), 'BulkImportAdminController presigned-upload returns valid upload target');

    // -------------------------------------------------------------------------
    // 7. Live Multi-Channel Notifications & MentorWorkflowService Hooks
    // -------------------------------------------------------------------------
    echo "\n--- 6. Live Notification Pipeline & Mentor Hooks ---\n";
    update_user_meta($student1Id, 'cnm_mobile', '+919876543210');
    update_user_meta($student2Id, 'cnm_student_mobile', '+919123456780');

    // StagedWhatsAppNotificationService phone lookup fix + wp_cnm_notification_logs write
    $stagedWa = new StagedWhatsAppNotificationService();
    $contract1 = $stagedWa->stageNotificationContract('mentor_feedback_submitted', $student1Id, ['summary' => 'Great week!']);
    assertTrackC($contract1['recipient_phone'] === '+919876543210', 'StagedWhatsAppNotificationService resolves cnm_mobile phone number');
    assertTrackC(!empty($contract1['log_id']) && (int) $contract1['log_id'] > 0, 'StagedWhatsAppNotificationService writes staged record into wp_cnm_notification_logs');

    $contract2 = $stagedWa->stageNotificationContract('streak_milestone', $student2Id, ['days' => 7]);
    assertTrackC($contract2['recipient_phone'] === '+919123456780', 'StagedWhatsAppNotificationService resolves cnm_student_mobile phone number');

    // LiveNotificationDispatcher across in_app + email + whatsapp
    $dispatcher = new LiveNotificationDispatcher([], $wpdb);
    $dispResult = $dispatcher->dispatch($student1Id, 'mentor_feedback_submitted', [
        'title'      => 'Mentor Feedback Posted ' . $uid,
        'message'    => 'Review your next week rotational drill.',
        'action_url' => home_url('/dashboard/refocus/weekly-review'),
    ], ['in_app', 'email', 'whatsapp']);

    $inAppId = (int) ($dispResult['channels']['in_app']['notification_id'] ?? 0);
    assertTrackC($inAppId > 0 && ($dispResult['channels']['in_app']['status'] ?? '') === 'sent', 'LiveNotificationDispatcher writes real row to wp_cnm_notifications');
    assertTrackC(($dispResult['channels']['email']['status'] ?? '') === 'suppressed', 'LiveNotificationDispatcher suppresses @cnm-local-test.internal email cleanly');
    assertTrackC(($dispResult['channels']['whatsapp']['status'] ?? '') === 'staged' && ($dispResult['channels']['whatsapp']['recipient'] ?? '') === '+919876543210', 'LiveNotificationDispatcher WhatsApp fails closed to staged with resolved phone');

    $logCountForStu1 = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}cnm_notification_logs WHERE user_id = %d",
        $student1Id
    ));
    assertTrackC($logCountForStu1 >= 4, "wp_cnm_notification_logs persisted {$logCountForStu1} delivery rows for student1");

    // NotificationService & NotificationController strict recipient_id ownership
    $notifSvc = new NotificationService($wpdb);
    $notifCtrl = new NotificationController($notifSvc);

    wp_set_current_user($student1Id);
    $unreadResp = $notifCtrl->unreadCount(new WP_REST_Request('GET', '/cnm-dashboard/v1/notifications/unread-count'));
    assertTrackC($unreadResp->get_status() === 200 && (int) $unreadResp->get_data()['unread_count'] === 1, 'Student1 unread-count returns 1');

    // Cross-user read attempt by Student2 MUST fail (404)
    wp_set_current_user($student2Id);
    $hijackReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/notifications/{$inAppId}/read");
    $hijackReq->set_param('id', $inAppId);
    assertTrackC($notifCtrl->markRead($hijackReq)->get_status() === 404, 'Student2 cannot mark Student1 notification read (HTTP 404)');

    // Legitimate Student1 marks read
    wp_set_current_user($student1Id);
    $readReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/notifications/{$inAppId}/read");
    $readReq->set_param('id', $inAppId);
    $readResp = $notifCtrl->markRead($readReq);
    assertTrackC($readResp->get_status() === 200 && (int) $readResp->get_data()['unread_count'] === 0, 'Student1 marks notification read; unread_count drops to 0');

    // Add 2 more unread notifications and test read-all
    $dispatcher->dispatchInApp($student1Id, 'doubt_answered', ['title' => 'Doubt #1 Answered', 'message' => 'Check reply.']);
    $dispatcher->dispatchInApp($student1Id, 'doubt_answered', ['title' => 'Doubt #2 Answered', 'message' => 'Check reply.']);
    $readAllResp = $notifCtrl->markAllRead(new WP_REST_Request('POST', '/cnm-dashboard/v1/notifications/read-all'));
    assertTrackC($readAllResp->get_status() === 200 && (int) $readAllResp->get_data()['marked_count'] === 2 && (int) $readAllResp->get_data()['unread_count'] === 0, 'POST /notifications/read-all marks all remaining unread notifications read');

    // MentorWorkflowService notification hooks (shareWeeklyReview + submitFeedback)
    update_user_meta($student1Id, 'cnm_assigned_mentor_id', $mentorId);
    update_user_meta($student1Id, 'cnm_mentor_assigned_at', current_time('mysql'));
    update_user_meta($student1Id, 'cnm_is_test_fixture', 1);

    $mentorSvc = new MentorWorkflowService(null, null, null, null, null, $wpdb);
    $weekKey = date('o-\WW');
    $shareRes = $mentorSvc->shareWeeklyReview($student1Id, $weekKey, [
        'what_worked'     => 'Completed 5 physics blocks.',
        'what_got_in_way' => 'Late night revision fatigue.',
        'mentor_question' => 'Should I prioritize rotational inertia next?',
    ], 'act_share_' . $uid);
    assertTrackC(!empty($shareRes['success']) && !empty($shareRes['shared_review']['id']), 'MentorWorkflowService::shareWeeklyReview succeeded');

    $mentorUnreadAfterShare = $notifSvc->getUnreadCount($mentorId);
    assertTrackC($mentorUnreadAfterShare >= 1, 'shareWeeklyReview dispatched live in-app notification to assigned mentor');

    $fbRes = $mentorSvc->submitFeedback($mentorId, (int) $shareRes['shared_review']['id'], [
        'feedback_text' => 'Solid effort! Focus on rotational inertia drills first.',
        'suggested_action' => [
            'title'                => 'Solve 12 Rotational Inertia PYQs',
            'subject'              => 'Physics',
            'task_type'            => 'Practice',
            'duration_minutes'     => 45,
            'completion_criterion' => 'Attempt all 12 questions independently and log error tags',
        ],
    ], 'act_fb_' . $uid);
    assertTrackC(!empty($fbRes['success']), 'MentorWorkflowService::submitFeedback succeeded');

    $stuUnreadAfterFb = $notifSvc->getUnreadCount($student1Id);
    assertTrackC($stuUnreadAfterFb >= 1, 'submitFeedback dispatched live in-app notification to student');

    // -------------------------------------------------------------------------
    // 8. Rebuilt Multi-Child Parent Portal + Share-Code Linking
    // -------------------------------------------------------------------------
    echo "\n--- 7. Multi-Child Parent Portal & Share-Code Linking ---\n";
    $shareToken1 = 'tok_' . $uid . '_1';
    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentId,
        'student_id'        => $student1Id,
        'relationship_type' => 'Parent',
        'share_token'       => $shareToken1,
        'created_at'        => current_time('mysql'),
    ]);

    $child2ShareCode = 'CNM-' . strtoupper(substr($uid, 0, 6));
    update_user_meta($student2Id, 'cnm_parent_share_code', $child2ShareCode);
    update_user_meta($student2Id, 'cnm_target_exam', 'NEET 2027');

    // Add a live focus session for student2 to verify live weekly summary
    $wpdb->insert("{$p}cnm_focus_sessions", [
        'student_id'                 => $student2Id,
        'sub_topic_id'               => 0,
        'duration_seconds'           => 2700,
        'confirmed_duration_seconds' => 2700,
        'pause_count'                => 0,
        'distraction_count'          => 0,
        'focus_ratio'                => 100.00,
        'completed_at'               => current_time('mysql'),
        'started_at'                 => current_time('mysql'),
        'is_manual'                  => 0,
    ]);

    $dashCtrl = $container->make(DashboardController::class);

    // Student cannot call linkChild -> 403
    wp_set_current_user($student1Id);
    $stuLinkReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $stuLinkReq->set_header('Content-Type', 'application/json');
    $stuLinkReq->set_header('X-WP-Nonce', wp_create_nonce('wp_rest'));
    $stuLinkReq->set_body((string) wp_json_encode(['parent_share_code' => $child2ShareCode]));
    assertTrackC($dashCtrl->linkChild($stuLinkReq)->get_status() === 403, 'Student cannot call POST /parent/link-child (HTTP 403)');

    // Parent missing nonce -> 403
    wp_set_current_user($parentId);
    $noNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $noNonceReq->set_header('Content-Type', 'application/json');
    $noNonceReq->set_body((string) wp_json_encode(['parent_share_code' => $child2ShareCode]));
    assertTrackC($dashCtrl->linkChild($noNonceReq)->get_status() === 403, 'Parent POST /parent/link-child without CSRF nonce is rejected (HTTP 403)');

    // Parent links child2 via verified cnm_parent_share_code -> 201
    $parNonce = wp_create_nonce('wp_rest');
    $parLinkReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $parLinkReq->set_header('Content-Type', 'application/json');
    $parLinkReq->set_header('X-WP-Nonce', $parNonce);
    $parLinkReq->set_body((string) wp_json_encode(['parent_share_code' => $child2ShareCode]));
    $parLinkResp = $dashCtrl->linkChild($parLinkReq);
    assertTrackC($parLinkResp->get_status() === 201 && (int) $parLinkResp->get_data()['student_id'] === $student2Id, 'Parent successfully links 2nd child via cnm_parent_share_code (HTTP 201)');

    // Re-linking same child is idempotent -> 200
    $parLinkReplay = $dashCtrl->linkChild($parLinkReq);
    assertTrackC($parLinkReplay->get_status() === 200 && !empty($parLinkReplay->get_data()['already_linked']), 'Re-linking same child returns idempotent HTTP 200');

    // Unknown share code -> 404
    $badCodeReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $badCodeReq->set_header('Content-Type', 'application/json');
    $badCodeReq->set_header('X-WP-Nonce', $parNonce);
    $badCodeReq->set_body((string) wp_json_encode(['parent_share_code' => 'CNM-NOPE99']));
    assertTrackC($dashCtrl->linkChild($badCodeReq)->get_status() === 404, 'Unknown parent_share_code returns HTTP 404');

    // Multi-child resolution (ALL linked children, no LIMIT 1)
    $children = $dashCtrl->getLinkedChildrenForParent($parentId);
    assertTrackC(count($children) === 2, 'getLinkedChildrenForParent returns ALL 2 linked children (no LIMIT 1)');

    $resChild2 = $dashCtrl->resolveActiveChildForParent($parentId, $children, ['child_id' => (string) $student2Id], false);
    assertTrackC($resChild2['student_id'] === $student2Id && !$resChild2['unauthorized'], 'resolveActiveChildForParent switches to linked child_id #2');

    $resUnlinked = $dashCtrl->resolveActiveChildForParent($parentId, $children, ['child_id' => (string) $student3Id], false);
    assertTrackC($resUnlinked['unauthorized'] === true && $resUnlinked['student_id'] === 0, 'resolveActiveChildForParent strictly blocks unlinked child_id #3');

    // Render parentIndex() for child2 and inspect rebuilt UI
    $origGet = $_GET;
    $_GET = ['child_id' => (string) $student2Id];
    ob_start();
    $dashCtrl->parentIndex();
    $parentHtml = (string) ob_get_clean();
    $_GET = $origGet;

    assertTrackC(str_contains($parentHtml, 'id="cnmParentChildSwitcher"') && str_contains($parentHtml, 'value="' . $student1Id . '"') && str_contains($parentHtml, 'value="' . $student2Id . '"'), 'Parent Portal renders Multi-Child Switcher containing BOTH linked children');
    assertTrackC(str_contains($parentHtml, 'id="cnmLinkChildModal"') && str_contains($parentHtml, 'role="dialog"') && str_contains($parentHtml, 'aria-modal="true"'), 'Parent Portal renders accessible Link Another Child modal');
    assertTrackC(str_contains($parentHtml, 'cnm-lang-toggle') && str_contains($parentHtml, 'id="cnmParentThemeToggle"'), 'Parent Portal renders EN|हिंदी toggle and Daylight Light Mode toggle');
    assertTrackC(str_contains($parentHtml, '45 min') && str_contains($parentHtml, 'id="cnmBtnPrintParentDigest"'), 'Parent Portal renders live 45 min weekly focus time and Print Weekly Digest control');
    assertTrackC(str_contains($parentHtml, '/checkout?student_id=' . $student2Id), 'Parent Portal renders direct Renew / Upgrade CTA linking to /checkout?student_id={activeChildId}');
    assertTrackC(str_contains($parentHtml, '/dashboard/refocus/weekly-planner?student_id=' . $student2Id) && str_contains($parentHtml, '/dashboard/refocus/progress-wins?student_id=' . $student2Id) && str_contains($parentHtml, '/dashboard/refocus/mock-autopsy?student_id=' . $student2Id), 'Parent Portal renders direct read-only jump links to Weekly Planner, Progress & Wins, and Mock Autopsy');
    assertTrackC(str_contains($parentHtml, 'id="cnmParentMinorPrivacyCard"') && str_contains($parentHtml, 'REWIRE'), 'Parent Portal renders explicit Minor Privacy Card affirming REWIRE privacy');
    assertTrackC(!preg_match('/\b(alert|confirm|prompt)\s*\(/', $parentHtml), 'Parent Portal contains zero native alert/confirm/prompt dialogs');

    // -------------------------------------------------------------------------
    // 9. routes/media-parent-ops.php Route Registration Verification
    // -------------------------------------------------------------------------
    echo "\n--- 8. routes/media-parent-ops.php Registration ---\n";
    $testRouter = new Router();
    $router = $testRouter;
    include WP_PLUGIN_DIR . '/cnm-dashboard/routes/media-parent-ops.php';
    $refProp = new ReflectionProperty(Router::class, 'routes');
    $refProp->setAccessible(true);
    $registeredRoutes = $refProp->getValue($testRouter);
    $registeredUris = array_map(static fn($r) => $r['method'] . ' ' . $r['uri'], $registeredRoutes);

    $expectedRoutes = [
        'POST /courses/admin/bulk-import/preview',
        'POST /courses/admin/bulk-import/commit',
        'GET /courses/admin/bulk-import/template',
        'POST /courses/admin/media/presigned-upload',
        'GET /notifications',
        'GET /notifications/unread-count',
        'POST /notifications/read-all',
        'POST /notifications/{id}/read',
        'POST /parent/link-child',
    ];
    foreach ($expectedRoutes as $expRoute) {
        assertTrackC(in_array($expRoute, $registeredUris, true), "Route registered: {$expRoute}");
    }

} finally {
    echo "\n--- Cleaning Up Disposable Fixtures ---\n";
    wp_set_current_user(0);

    foreach ($createdOptionKeys as $optKey) {
        delete_option($optKey);
    }

    foreach ($createdCourseIds as $cid) {
        $lessonIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_course_lessons WHERE course_id = %d", $cid)) ?: [];
        foreach ($lessonIds as $lid) {
            $chkIds = $wpdb->get_col($wpdb->prepare("SELECT id FROM {$p}cnm_checkpoints WHERE lesson_id = %d", (int) $lid)) ?: [];
            foreach ($chkIds as $chkId) {
                $wpdb->delete("{$p}cnm_checkpoint_questions", ['checkpoint_id' => (int) $chkId]);
                $wpdb->delete("{$p}cnm_checkpoints", ['id' => (int) $chkId]);
            }
        }
        $courseRepo->deleteCourse((int) $cid);
    }

    if (!empty($createdUserIds)) {
        $idList = implode(',', array_map('intval', $createdUserIds));
        $wpdb->query("DELETE FROM {$p}cnm_notifications WHERE recipient_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_notification_logs WHERE user_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_focus_sessions WHERE student_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_mentor_review_feedback WHERE student_id IN ({$idList}) OR mentor_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_mentor_shared_reviews WHERE student_id IN ({$idList}) OR mentor_id IN ({$idList})");
        $wpdb->query("DELETE FROM {$p}cnm_universal_tool_states WHERE student_id IN ({$idList})");

        foreach ($createdUserIds as $uidDel) {
            wp_delete_user((int) $uidDel);
        }
    }
}

// -----------------------------------------------------------------------------
// 10. Post-Run Protected Database Invariants Audit
// -----------------------------------------------------------------------------
echo "\n--- 9. Post-Run Database Invariants Audit ---\n";
$s96ScoreAfter = $wpdb->get_row("SELECT * FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
$s96ToolsAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
$s95Row24After = $wpdb->get_row("SELECT * FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
$rev336After   = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

assertTrackC($s96ScoreAfter && abs((float) $s96ScoreAfter['score_obtained'] - 175.00) < 0.01, 'Post-check: Student 96 score row 167 = 175.00');
assertTrackC($s96ToolsAfter === 17, 'Post-check: Student 96 universal tool states count = 17');
assertTrackC(!empty($s95Row24After) && ($s95Row24After['updated_at'] ?? '') === '2026-10-24 01:36:31', 'Post-check: Student 95 row 24 intact');
assertTrackC($rev336After === 2, 'Post-check: Founder review rows 336 and 337 intact');

echo "\n====================================================================\n";
echo "  RESULT: {$passed} PASSED / {$failed} FAILED\n";
echo "====================================================================\n";

exit($failed === 0 ? 0 : 1);
