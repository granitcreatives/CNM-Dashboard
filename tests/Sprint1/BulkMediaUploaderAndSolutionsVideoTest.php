<?php
declare(strict_types=1);

/**
 * Bulk Pilot Media Uploader, WP-CLI `cnm media upload-pilot-folder`, and Chemistry Solutions 4K Video Suite
 *
 * Verifies:
 *  1. Protected academic DB invariants BEFORE and AFTER test execution (4/4 intact)
 *  2. Lesson #3061 (Chemistry - Solutions, Course #1908) has real non-fixture 4K video attached
 *     on disk (`pilot_3061_solutions.mp4`, > 30 MB, valid MP4 ftyp header, `media_provider = local_uploaded`),
 *     duration probed (~249s), `is_sample_placeholder_video === false` in student payload, and signed
 *     HTTP 206 Byte-Range stream works cleanly via `http://cnm-student-dashboard.local`.
 *  3. `PilotReadinessService` honestly reports 1/35 real HD videos (Chemistry 1/8, others 0).
 *  4. `BulkPilotMediaUploaderService` deterministically matches files by:
 *     - `manifest.json`
 *     - explicit pilot `lesson_id` filename
 *     - normalized chapter title tokens (`Solutions II_video_4k.mp4` -> lesson 3061!)
 *     while rejecting placeholders (`sample_lecture.mp4`), tiny stubs, and non-MP4 fake files,
 *     flagging ambiguous matches, respecting `dry_run = true`, and failing closed in `cloud` mode
 *     when Cloud HLS secrets are unconfigured.
 *  5. `CnmCliCommands::media_upload_pilot_folder()` works in dry-run & single-file validation cleanly
 *     without modifying DB during dry-run or leaving any test artifacts behind.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\CLI\CnmCliCommands;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Curriculum\PilotReadinessService;
use CNM\Dashboard\Services\Media\BulkPilotMediaUploaderService;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertBulkMedia(bool $cond, string $label): void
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

function checkProtectedInvariantsBulkMedia(wpdb $wpdb, string $p, string $phase): void
{
    $s96Score = $wpdb->get_row("SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167", ARRAY_A);
    $s96Tools = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96");
    $s95Row24 = $wpdb->get_row("SELECT tool_type FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24", ARRAY_A);
    $revRows  = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)");

    assertBulkMedia($s96Score && abs((float) $s96Score['score_obtained'] - 175.00) < 0.01, "{$phase}: Student 96 score row 167 = 175.00");
    assertBulkMedia($s96Tools === 17, "{$phase}: Student 96 UTS count = 17");
    assertBulkMedia(!empty($s95Row24) && ($s95Row24['tool_type'] ?? '') === 'power_planner', "{$phase}: Student 95 row 24 power_planner untouched");
    assertBulkMedia($revRows === 2, "{$phase}: Founder review rows 336 & 337 intact");
}

echo "\n========================================================================\n";
echo "  CNM BULK PILOT MEDIA UPLOADER & SOLUTIONS 4K LECTURE SUITE\n";
echo "========================================================================\n\n";

echo "--- Section 1: Pre-Run Protected DB Invariants ---\n";
checkProtectedInvariantsBulkMedia($wpdb, $p, 'Pre-run');

$tempBase = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/storage';
if (!is_dir($tempBase)) {
    $tempBase = getenv('TEMP') ?: sys_get_temp_dir();
}
$tempDir = rtrim(str_replace('\\', '/', $tempBase), '/') . '/cnm_bulk_media_test_' . substr(md5(uniqid('', true)), 0, 8);
@mkdir($tempDir, 0755, true);
$createdUserIds = [];

try {
    // -------------------------------------------------------------------------
    // Section 2: Lesson 3061 (Solutions) Real 4K Lecture Verification
    // -------------------------------------------------------------------------
    echo "\n--- Section 2: Chemistry Solutions (#3061) 4K Lecture & Streaming ---\n";
    $lesson3061 = $wpdb->get_row("SELECT id, course_id, title, media_provider, media_reference, duration_seconds, status FROM {$p}cnm_course_lessons WHERE id = 3061", ARRAY_A);
    $courseRepo = new CourseRepository();
    $baseDir = rtrim(str_replace('\\', '/', $courseRepo->getProtectedResourcesBaseDir()), '/');
    $expectedPath = $baseDir . '/videos/pilot_3061_solutions.mp4';

    assertBulkMedia(!empty($lesson3061), 'Lesson #3061 (Chemistry - Solutions) exists');
    assertBulkMedia(($lesson3061['media_provider'] ?? '') === 'local_uploaded', 'Lesson #3061 media_provider === local_uploaded');
    assertBulkMedia(($lesson3061['media_reference'] ?? '') === 'pilot_3061_solutions.mp4', 'Lesson #3061 media_reference === pilot_3061_solutions.mp4');
    assertBulkMedia((int) ($lesson3061['duration_seconds'] ?? 0) >= 240, 'Lesson #3061 duration probed >= 240s (' . (int) ($lesson3061['duration_seconds'] ?? 0) . 's)');
    assertBulkMedia(file_exists($expectedPath) && filesize($expectedPath) > 30000000, 'pilot_3061_solutions.mp4 exists in protected_resources/videos (> 30 MB)');

    $mediaProvider = new LocalFixtureMediaProvider();
    $resolvedFixture = $mediaProvider->resolveFixturePath('pilot_3061_solutions.mp4');
    assertBulkMedia($resolvedFixture !== null && realpath($resolvedFixture) === realpath($expectedPath), 'LocalFixtureMediaProvider::resolveFixturePath resolves pilot_3061_solutions.mp4');

    // Verify Student Payload classifies #3061 as NOT placeholder and #3026 AS placeholder
    $suffix = substr(md5(uniqid('', true)), 0, 8);
    $stuId = wp_insert_user([
        'user_login' => "media_stu_{$suffix}",
        'user_pass'  => wp_generate_password(16, true),
        'user_email' => "media_stu_{$suffix}@example.test",
        'role'       => 'subscriber',
    ]);
    if (!is_wp_error($stuId)) {
        $createdUserIds[] = (int) $stuId;
        $entRepo = new \CNM\Dashboard\Database\EntitlementRepository($wpdb);
        $entRepo->grantEntitlement((int) $stuId, 'reconnect', [
            'source'       => 'automated_test',
            'reference_id' => "media_test_{$suffix}",
            'is_unlimited' => true,
        ]);

        $payload3061 = $courseRepo->getLessonForStudent(3061, (int) $stuId, false);
        $payload3026 = $courseRepo->getLessonForStudent(3026, (int) $stuId, false);
        assertBulkMedia(!empty($payload3061['media_available']) && empty($payload3061['is_sample_placeholder_video']), 'Lesson #3061 student payload has media_available=true & is_sample_placeholder_video=false');
        assertBulkMedia(!empty($payload3026['media_available']) && !empty($payload3026['is_sample_placeholder_video']), 'Lesson #3026 still truthfully marks is_sample_placeholder_video=true');

        // Live HTTP 206 Byte-Range streaming check for #3061 using real WP session token
        $session = $mediaProvider->generatePlaybackSession((int) $stuId, 3061, 'pilot_3061_solutions.mp4', 600);
        $exp = time() + 600;
        $sessMgr = \WP_Session_Tokens::get_instance((int) $stuId);
        $sessToken = $sessMgr->create($exp);
        $authCookieVal = wp_generate_auth_cookie((int) $stuId, $exp, 'logged_in', $sessToken);
        $_COOKIE[LOGGED_IN_COOKIE] = $authCookieVal;
        wp_set_current_user((int) $stuId);
        $streamUrl = add_query_arg('_wpnonce', wp_create_nonce('wp_rest'), $session['stream_url']);

        $cookies = [
            new \WP_Http_Cookie(['name' => LOGGED_IN_COOKIE, 'value' => $authCookieVal]),
        ];
        $rangeRes = wp_remote_get($streamUrl, [
            'headers' => ['Range' => 'bytes=0-1023'],
            'cookies' => $cookies,
            'timeout' => 10,
        ]);
        $httpCode = is_wp_error($rangeRes) ? 0 : (int) wp_remote_retrieve_response_code($rangeRes);
        $body     = is_wp_error($rangeRes) ? '' : (string) wp_remote_retrieve_body($rangeRes);
        $ctype    = is_wp_error($rangeRes) ? '' : (string) wp_remote_retrieve_header($rangeRes, 'content-type');
        assertBulkMedia($httpCode === 206 && strlen($body) === 1024 && str_contains($body, 'ftyp') && str_contains($ctype, 'video/mp4'), "Live HTTP 206 Range probe returns 1024 valid MP4 ftyp bytes (HTTP {$httpCode}, {$ctype})");
    }

    // -------------------------------------------------------------------------
    // Section 3: Honest PilotReadinessService Counts (1/35 Real HD Video)
    // -------------------------------------------------------------------------
    echo "\n--- Section 3: PilotReadinessService Honesty Audit ---\n";
    $readiness = (new PilotReadinessService())->getReadinessReport();
    assertBulkMedia((int) ($readiness['pilot_chapters'] ?? 0) === 35, 'Pilot chapters === 35');
    assertBulkMedia((int) ($readiness['real_hd_videos'] ?? -1) === 1, 'PilotReadinessService reports real_hd_videos === 1 (Chemistry Solutions only)');
    $chemBucket = null;
    foreach (($readiness['by_subject'] ?? []) as $sub) {
        if (($sub['subject'] ?? '') === 'Chemistry') {
            $chemBucket = $sub;
        }
    }
    assertBulkMedia($chemBucket && (int) ($chemBucket['real_hd_videos'] ?? -1) === 1, 'Chemistry (#1908) subject bucket reports real_hd_videos === 1/8');

    // -------------------------------------------------------------------------
    // Section 4: BulkPilotMediaUploaderService Matching & Security Guards
    // -------------------------------------------------------------------------
    echo "\n--- Section 4: BulkPilotMediaUploaderService Matching & Safety ---\n";
    $uploader = new BulkPilotMediaUploaderService();
    $pilots   = $uploader->getPilotChaptersById();
    assertBulkMedia(count($pilots) === 35, 'Uploader loaded 35 pilot chapters');

    // Matching strategies
    $mFuzzy = $uploader->matchFileToPilotLesson('Solutions II_video_4k.mp4', $pilots, []);
    assertBulkMedia(($mFuzzy['status'] ?? '') === 'matched' && (int) ($mFuzzy['lesson_id'] ?? 0) === 3061, 'Fuzzy title matcher maps Solutions II_video_4k.mp4 -> lesson #3061');

    $mId = $uploader->matchFileToPilotLesson('lesson_3026_electrostatics_gauss_1080p.mp4', $pilots, []);
    assertBulkMedia(($mId['status'] ?? '') === 'matched' && (int) ($mId['lesson_id'] ?? 0) === 3026 && ($mId['strategy'] ?? '') === 'explicit_id', 'Explicit ID matcher maps lesson_3026_* -> #3026');

    $mManifest = $uploader->matchFileToPilotLesson('raw_clip_01.mp4', $pilots, ['raw_clip_01.mp4' => 3062]);
    assertBulkMedia(($mManifest['status'] ?? '') === 'matched' && (int) ($mManifest['lesson_id'] ?? 0) === 3062 && ($mManifest['strategy'] ?? '') === 'manifest', 'manifest.json override maps arbitrary filename -> #3062');

    // Reject placeholder, tiny stub, and non-MP4 header in temp folder
    $fakeHeaderFile = $tempDir . '/Electrochemistry.mp4';
    file_put_contents($fakeHeaderFile, str_repeat('NOT_A_REAL_VIDEO_MP4_', 6000)); // > 100 KB, no ftyp
    $vFake = $uploader->validateVideoFile($fakeHeaderFile);
    assertBulkMedia(!$vFake['valid'] && str_contains($vFake['reason'], 'ftyp'), 'Rejects bogus text file renamed to .mp4 (missing ftyp box)');

    $tinyStub = $tempDir . '/lesson_3063.mp4';
    file_put_contents($tinyStub, "\x00\x00\x00\x18ftypisom" . str_repeat('a', 1000));
    $vTiny = $uploader->validateVideoFile($tinyStub);
    assertBulkMedia(!$vTiny['valid'] && str_contains($vTiny['reason'], 'too small'), 'Rejects tiny < 100 KB video stub');

    $sampleTrap = $tempDir . '/sample_lecture.mp4';
    copy($expectedPath, $sampleTrap); // valid MP4 bytes, forbidden placeholder filename
    $vSample = $uploader->validateVideoFile($sampleTrap);
    assertBulkMedia(!$vSample['valid'] && str_contains($vSample['reason'], 'placeholder'), 'Rejects sample_lecture.mp4 even with valid MP4 container bytes');

    // Cloud mode fail-closed check when unconfigured
    $cloudFail = $uploader->processFolder($tempDir, ['mode' => 'cloud', 'dry_run' => true]);
    assertBulkMedia(empty($cloudFail['success']) && !empty($cloudFail['missing_constants']), 'Cloud mode fails closed with missing_constants list when Cloud HLS keys are unconfigured');

    // Valid synthetic MP4 (> 120 KB with ftyp header) for dry-run verification
    $validTempMp4 = $tempDir . '/Electrostatics_1080p.mp4';
    file_put_contents($validTempMp4, "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2avc1" . str_repeat("\x00", 131072));
    $dryReport = $uploader->processFolder($tempDir, ['mode' => 'local', 'dry_run' => true]);
    assertBulkMedia(!empty($dryReport['success']) && (int) ($dryReport['matched_count'] ?? 0) === 1 && (int) ($dryReport['rejected_count'] ?? 0) === 3, 'Dry-run matched 1 valid file and rejected 3 invalid files (fake ftyp, tiny stub, sample_lecture)');

    // Ensure dry-run made ZERO DB changes to Electrostatics
    $eleCheck = $wpdb->get_row("SELECT media_provider, media_reference FROM {$p}cnm_course_lessons WHERE id = " . (int) $dryReport['matched'][0]['lesson_id'], ARRAY_A);
    assertBulkMedia(($eleCheck['media_reference'] ?? '') === 'sample_lecture.mp4', 'Dry-run made ZERO DB modifications');

    // -------------------------------------------------------------------------
    // Section 5: WP-CLI Command Handler Verification
    // -------------------------------------------------------------------------
    echo "\n--- Section 5: CnmCliCommands::media_upload_pilot_folder ---\n";
    $cliSrc = (string) file_get_contents(dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/app/Cli/CnmCliCommands.php');
    assertBulkMedia(str_contains($cliSrc, "add_command('cnm media upload-pilot-folder'"), 'CnmCliCommands registers `cnm media upload-pilot-folder`');

    $cli = new CnmCliCommands();
    $cliRes = $cli->media_upload_pilot_folder([$tempDir], ['mode' => 'local', 'dry-run' => 'true']);
    assertBulkMedia(!empty($cliRes['success']) && !empty($cliRes['dry_run']) && (int) ($cliRes['matched_count'] ?? 0) === 1, 'CnmCliCommands::media_upload_pilot_folder executes dry-run cleanly');
} finally {
    wp_set_current_user(0);
    foreach ($createdUserIds as $uid) {
        if ($uid > 0) {
            $wpdb->delete("{$p}cnm_entitlements", ['student_id' => $uid], ['%d']);
            wp_delete_user($uid);
        }
    }
    if (is_dir($tempDir)) {
        foreach (glob($tempDir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($tempDir);
    }
}

echo "\n--- Section 6: Post-Run Protected DB Invariants ---\n";
checkProtectedInvariantsBulkMedia($wpdb, $p, 'Post-run');

echo "\n========================================================================\n";
echo sprintf("  RESULT: %d PASSED, %d FAILED (TOTAL: %d)\n", $passed, $failed, $passed + $failed);
echo "========================================================================\n\n";

exit($failed > 0 ? 1 : 0);
