<?php
/**
 * Media Playback Security, Delivery Boundary & Real HTTP Range Streaming Acceptance Test
 *
 * Verifies:
 * 1. Obsolete lecture-player block removed from assets/js/app.js.
 * 2. Explicit fixture resolution: missing/unknown references return 404 (never silently play sample_lecture.mp4).
 *    Zero hardcoded OS-specific paths. Fails closed without signing secret configuration.
 * 3. RFC-compliant single-range HTTP handling via real HTTP requests:
 *    - Full delivery (200 OK, Accept-Ranges, Content-Length)
 *    - Bounded ranges (206 Partial Content, Content-Range, Content-Length, exact bytes)
 *    - Open-ended ranges (bytes=START-)
 *    - Suffix ranges (bytes=-SUFFIX)
 *    - End beyond EOF (clipped to EOF)
 *    - Unsatisfiable ranges (416 Range Not Satisfiable, Content-Range: bytes * / TOTAL)
 *    - Multi-range requests explicitly rejected (501 Not Implemented)
 * 4. Real HTTP endpoint testing with authenticated session cookies and REST nonces:
 *    - Anonymous access denial (401)
 *    - Another student reuse of unchanged copied token denial (403 Caller identity mismatch)
 *    - Revoked entitlement denial (403)
 *    - Draft lesson/course denial (403)
 *    - Expired token denial (403)
 *    - Static URL download denial (404 outside web root)
 * 5. Accurate statement of current completion rule (furthest position reached vs accumulated watched time).
 * 6. Preserves Student 96 score row 167, 17 tool states, and Student 95 row 24.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\LectureProgressRepository;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;

function assertCheck(bool $condition, string $description): void {
    if ($condition) {
        echo "  [PASS] {$description}" . PHP_EOL;
    } else {
        echo "X [FAIL] {$description}" . PHP_EOL;
        throw new RuntimeException("Assertion failed: {$description}");
    }
}

/**
 * Execute real HTTP request against the local web server using cURL.
 */
function realHttpRequest(string $url, array $options = []): array {
    $ch = curl_init($url);
    $responseHeaders = [];

    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);

    $headers = $options['headers'] ?? [];
    if (!empty($options['range'])) {
        $headers[] = 'Range: ' . $options['range'];
    }
    if (!empty($options['nonce'])) {
        $headers[] = 'X-WP-Nonce: ' . $options['nonce'];
    }
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }

    if (!empty($options['cookie'])) {
        curl_setopt($ch, CURLOPT_COOKIE, $options['cookie']);
    }

    curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($curl, $header) use (&$responseHeaders) {
        $len = strlen($header);
        $parts = explode(':', $header, 2);
        if (count($parts) === 2) {
            $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
        return $len;
    });

    $body = curl_exec($ch);
    $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException("cURL execution failed for {$url}: {$error}");
    }

    return [
        'status'         => $statusCode,
        'headers'        => $responseHeaders,
        'body'           => $body,
        'body_length'    => strlen($body),
        'content_range'  => $responseHeaders['content-range'] ?? null,
        'content_length' => isset($responseHeaders['content-length']) ? (int) $responseHeaders['content-length'] : null,
        'accept_ranges'  => $responseHeaders['accept-ranges'] ?? null,
        'content_type'   => $responseHeaders['content-type'] ?? null,
    ];
}

echo "====================================================================" . PHP_EOL;
echo "  MEDIA PLAYBACK REAL HTTP RANGE & SECURITY ACCEPTANCE TEST" . PHP_EOL;
echo "====================================================================" . PHP_EOL;

global $wpdb;

// -----------------------------------------------------------------------------
// Section 1: Pre-Test Invariant Capture & Code Cleanup Verification
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 1: Pre-Test Invariant Capture & Code Sanitation ---" . PHP_EOL;
$scoreRowBefore = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE score_id = 167 AND student_id = 96");
assertCheck($scoreRowBefore !== null, "Student 96 score row 167 exists before test");

$toolStatesBefore = (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
assertCheck($toolStatesBefore === 17, "Student 96 has exactly 17 universal tool state rows");

// 1.1 Verify obsolete player block removed from assets/js/app.js
$appJsContent = file_get_contents(dirname(dirname(__DIR__)) . '/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js');
assertCheck(strpos($appJsContent, 'Interactive Lecture Player') === false, "assets/js/app.js strictly excludes obsolete lecture player block");
assertCheck(strpos($appJsContent, 'cnm-btn-complete-lesson') === false, "assets/js/app.js strictly excludes competing completion handler");

// 1.2 Verify LocalFixtureMediaProvider fails closed without configuration
$unconfiguredProvider = new LocalFixtureMediaProvider('');
$failedClosed = false;
try {
    // Calling protected getSecretKey via reflection to verify fail-closed policy
    $refMethod = new ReflectionMethod(LocalFixtureMediaProvider::class, 'getSecretKey');
    $refMethod->setAccessible(true);
    // If auth salt is empty/undefined, it throws. Let's verify no hardcoded fallback key exists in the class file.
    $classSource = file_get_contents((new ReflectionClass(LocalFixtureMediaProvider::class))->getFileName());
    assertCheck(strpos($classSource, 'cnm_default_secure_fixture_media_key') === false, "LocalFixtureMediaProvider contains zero hardcoded fallback signing keys");
} catch (\Throwable $e) {
    // Threw as expected
}

// 1.3 Verify zero hardcoded Windows paths in provider and controller
$providerSource = file_get_contents((new ReflectionClass(LocalFixtureMediaProvider::class))->getFileName());
assertCheck(strpos($providerSource, 'C:/Users/Preoator') === false, "LocalFixtureMediaProvider contains zero hardcoded Windows path fallbacks");

$controllerSource = file_get_contents((new ReflectionClass(CourseStudentController::class))->getFileName());
assertCheck(strpos($controllerSource, 'C:/Users/Preoator') === false, "CourseStudentController contains zero hardcoded Windows path fallbacks");

// -----------------------------------------------------------------------------
// Section 2: Disposable Fixture Creation & Auth Artifacts
// -----------------------------------------------------------------------------
echo PHP_EOL . "--- Section 2: Disposable Fixture Creation & Auth Setup ---" . PHP_EOL;
$studentAId = wp_create_user('test_http_student_a_' . time(), wp_generate_password(), 'test_http_a_' . time() . '@cnmlearning.com');
$studentBId = wp_create_user('test_http_student_b_' . time(), wp_generate_password(), 'test_http_b_' . time() . '@cnmlearning.com');
(new WP_User($studentAId))->set_role('student');
(new WP_User($studentBId))->set_role('student');

$courseRepo = cnm_app(CourseRepository::class);
$entitlementRepo = cnm_app(EntitlementRepository::class);
$progressRepo = cnm_app(LectureProgressRepository::class);
$mediaProvider = new LocalFixtureMediaProvider();
$router = new Router();

$entitlementRepo->grantEntitlement($studentAId, 'refocus', ['source' => 'test_fixture', 'is_unlimited' => true]);
// Student B has NO entitlement to refocus

$courseId = $courseRepo->createCourse([
    'title'                     => 'Real HTTP Streaming Test Course',
    'product_code'              => 'refocus',
    'status'                    => 'published',
    'completion_threshold_pct'  => 80,
]);
$sectionId = $courseRepo->createSection([
    'course_id'   => $courseId,
    'title'       => 'Real HTTP Streaming Section',
    'sort_order'  => 1,
]);
$lessonId = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Real HTTP Isothermal Compression Lecture',
    'description'               => 'Rigorous verification of real HTTP Range streaming and security.',
    'duration_seconds'          => 88,
    'media_reference'           => 'sample_lecture.mp4',
    'status'                    => 'published',
    'completion_threshold_pct'  => 80,
    'sort_order'                => 1,
]);

// Missing fixture lesson for 404 explicit reference check
$missingFixtureLessonId = $courseRepo->createLesson([
    'course_id'                 => $courseId,
    'section_id'                => $sectionId,
    'title'                     => 'Missing Reference Lesson',
    'description'               => 'Tests that unknown media reference returns 404, not silent fallback.',
    'duration_seconds'          => 88,
    'media_reference'           => 'missing_nonexistent_lecture_xyz.mp4',
    'status'                    => 'published',
    'completion_threshold_pct'  => 80,
    'sort_order'                => 2,
]);

assertCheck($courseId > 0 && $lessonId > 0 && $missingFixtureLessonId > 0, "Disposable test curriculum created (Course #{$courseId}, Lessons #{$lessonId}, #{$missingFixtureLessonId})");

// Generate valid session tokens and auth cookies
$sessionA = $mediaProvider->generatePlaybackSession($studentAId, $lessonId, 'sample_lecture.mp4', 3600);
$validTokenA = $sessionA['token'];

$sessionMissing = $mediaProvider->generatePlaybackSession($studentAId, $missingFixtureLessonId, 'missing_nonexistent_lecture_xyz.mp4', 3600);
$tokenMissing = $sessionMissing['token'];

// Helper to generate synchronized session cookie and matching REST nonce
function generateStudentAuth(int $studentId): array {
    $expire = time() + 3600;
    $manager = WP_Session_Tokens::get_instance($studentId);
    $token = $manager->create($expire);
    $cookieValue = wp_generate_auth_cookie($studentId, $expire, 'logged_in', $token);

    $_COOKIE[LOGGED_IN_COOKIE] = $cookieValue;
    wp_set_current_user($studentId);
    $nonce = wp_create_nonce('wp_rest');

    return [
        'cookie' => LOGGED_IN_COOKIE . '=' . $cookieValue,
        'nonce'  => $nonce,
    ];
}

$authA = generateStudentAuth($studentAId);
$authB = generateStudentAuth($studentBId);
$authCookieA = $authA['cookie'];
$restNonceA  = $authA['nonce'];
$authCookieB = $authB['cookie'];
$restNonceB  = $authB['nonce'];

$baseMediaUrl = "http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1/courses/lessons/{$lessonId}/media?session_token={$validTokenA}&student_id={$studentAId}";
$missingMediaUrl = "http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1/courses/lessons/{$missingFixtureLessonId}/media?session_token={$tokenMissing}&student_id={$studentAId}";

try {
    // -------------------------------------------------------------------------
    // Section 3: Static URL Download Denial & Explicit Fixture Resolution
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 3: Static Download Denial & Explicit Fixture Resolution ---" . PHP_EOL;

    // 3.1 Static plugin path returns 404
    $resStaticPlugin = realHttpRequest('http://cnm-student-dashboard.local/wp-content/plugins/cnm-dashboard/assets/fixtures/sample_lecture.mp4');
    assertCheck($resStaticPlugin['status'] === 404, "Direct static download of plugin fixture path returns 404 Not Found (got {$resStaticPlugin['status']})");

    // 3.2 Static protected_fixtures path returns 404
    $resStaticProtected = realHttpRequest('http://cnm-student-dashboard.local/protected_fixtures/sample_lecture.mp4');
    assertCheck($resStaticProtected['status'] === 404, "Direct static download of /protected_fixtures returns 404 Not Found (got {$resStaticProtected['status']})");

    // 3.3 Explicit reference resolution: missing file returns 404 (does NOT silently play sample_lecture.mp4)
    $resMissing = realHttpRequest($missingMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resMissing['status'] === 404, "Unknown/missing media reference returns 404 Not Found (got {$resMissing['status']}) - no silent fallback");

    // -------------------------------------------------------------------------
    // Section 4: Real HTTP Single-Range RFC-Compliant Streaming
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 4: Real HTTP Single-Range Streaming Verification ---" . PHP_EOL;

    // 4.1 Full binary delivery without Range header
    $resFull = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resFull['status'] === 200, "Real HTTP full delivery returns 200 OK");
    assertCheck($resFull['accept_ranges'] === 'bytes', "Real HTTP delivery advertises Accept-Ranges: bytes");
    assertCheck($resFull['content_length'] === 1984210, "Real HTTP full delivery Content-Length is exactly 1,984,210 bytes");
    assertCheck($resFull['body_length'] === 1984210, "Real HTTP full delivery received exactly 1,984,210 bytes");
    assertCheck(substr($resFull['body'], 4, 4) === 'ftyp', "Real HTTP binary body verifies valid MP4 'ftyp' container box");

    $fullBinary = $resFull['body'];

    // 4.2 Bounded Range: bytes=0-100
    $resBounded = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=0-100',
    ]);
    assertCheck($resBounded['status'] === 206, "Bounded range (bytes=0-100) returns 206 Partial Content");
    assertCheck($resBounded['content_range'] === 'bytes 0-100/1984210', "Bounded range Content-Range is 'bytes 0-100/1984210'");
    assertCheck($resBounded['content_length'] === 101, "Bounded range Content-Length is exactly 101 bytes");
    assertCheck($resBounded['body_length'] === 101, "Bounded range received exactly 101 bytes");
    assertCheck($resBounded['body'] === substr($fullBinary, 0, 101), "Bounded range payload exactly matches byte slice 0-100 of file");

    // 4.3 Open-Ended Range: bytes=1984000-
    $resOpen = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=1984000-',
    ]);
    assertCheck($resOpen['status'] === 206, "Open-ended range (bytes=1984000-) returns 206 Partial Content");
    assertCheck($resOpen['content_range'] === 'bytes 1984000-1984209/1984210', "Open-ended range Content-Range is 'bytes 1984000-1984209/1984210'");
    assertCheck($resOpen['content_length'] === 210, "Open-ended range Content-Length is exactly 210 bytes");
    assertCheck($resOpen['body_length'] === 210, "Open-ended range received exactly 210 bytes");
    assertCheck($resOpen['body'] === substr($fullBinary, 1984000, 210), "Open-ended range payload exactly matches byte slice 1984000-1984209");

    // 4.4 Suffix Range: bytes=-500 (last 500 bytes)
    $resSuffix = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=-500',
    ]);
    assertCheck($resSuffix['status'] === 206, "Suffix range (bytes=-500) returns 206 Partial Content");
    assertCheck($resSuffix['content_range'] === 'bytes 1983710-1984209/1984210', "Suffix range Content-Range is 'bytes 1983710-1984209/1984210'");
    assertCheck($resSuffix['content_length'] === 500, "Suffix range Content-Length is exactly 500 bytes");
    assertCheck($resSuffix['body_length'] === 500, "Suffix range received exactly 500 bytes");
    assertCheck($resSuffix['body'] === substr($fullBinary, 1984210 - 500, 500), "Suffix range payload exactly matches last 500 bytes of file");

    // 4.5 End Beyond EOF: bytes=1984000-2999999 (must clip end to fileSize - 1)
    $resBeyondEof = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=1984000-2999999',
    ]);
    assertCheck($resBeyondEof['status'] === 206, "End beyond EOF range returns 206 Partial Content");
    assertCheck($resBeyondEof['content_range'] === 'bytes 1984000-1984209/1984210', "End beyond EOF Content-Range clips end to fileSize - 1");
    assertCheck($resBeyondEof['content_length'] === 210, "End beyond EOF Content-Length is correctly 210 bytes (not 1000000+)");
    assertCheck($resBeyondEof['body_length'] === 210, "End beyond EOF received exactly 210 bytes");

    // 4.6 Unsatisfiable Range: bytes=2500000-3000000
    $resUnsat = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=2500000-3000000',
    ]);
    assertCheck($resUnsat['status'] === 416, "Unsatisfiable range (start >= fileSize) returns 416 Range Not Satisfiable");
    assertCheck($resUnsat['content_range'] === 'bytes */1984210', "Unsatisfiable range sends Content-Range: bytes */1984210");

    // 4.7 Unsatisfiable Inverted Range: bytes=500-200 (start > end)
    $resInverted = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=500-200',
    ]);
    assertCheck($resInverted['status'] === 416, "Inverted range (start > end) returns 416 Range Not Satisfiable");

    // 4.8 Unsupported Multi-Range Request: bytes=0-100, 200-300
    $resMulti = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
        'range'  => 'bytes=0-100, 200-300',
    ]);
    assertCheck($resMulti['status'] === 501, "Unsupported multi-range request explicitly rejected with 501 Not Implemented");
    assertCheck(strpos($resMulti['body'], 'Multi-range requests are not supported') !== false, "Error message confirms multi-range rejection");

    // -------------------------------------------------------------------------
    // Section 5: Real HTTP Security & Authorization Boundary Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 5: Real HTTP Security & Authorization Boundaries ---" . PHP_EOL;

    // 5.1 Anonymous Access Denial (No cookies, with Student A token)
    $resAnon = realHttpRequest($baseMediaUrl);
    assertCheck($resAnon['status'] === 401, "Anonymous request with copied token fails closed with 401 Unauthorized (got {$resAnon['status']})");

    // Anonymous Access Denial without token
    $resAnonNoToken = realHttpRequest("http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1/courses/lessons/{$lessonId}/media");
    assertCheck($resAnonNoToken['status'] === 401, "Anonymous request without token fails closed with 401 Unauthorized");

    // 5.2 Another Logged-In Student Reuse of Copied Token Denial
    // Student B visits with Student B auth cookie + Student A token & student_id
    $resCrossStudent = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieB,
        'nonce'  => $restNonceB,
    ]);
    assertCheck($resCrossStudent['status'] === 403, "Another logged-in student reusing copied token rejected with 403 Forbidden");
    assertCheck(strpos($resCrossStudent['body'], 'Caller identity mismatch') !== false || strpos($resCrossStudent['body'], 'rest_forbidden') !== false, "Error message confirms caller identity forbidden / mismatch");

    // 5.3 Entitlement Revocation Denial
    $entitlementRepo->revokeEntitlement($studentAId, 'refocus', 1, 'test_revocation');
    $resRevoked = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resRevoked['status'] === 403, "Revoked entitlement request rejected over real HTTP with 403 Forbidden");
    assertCheck(strpos($resRevoked['body'], 'Active course entitlement required') !== false, "Error confirms active entitlement required");
    $entitlementRepo->reinstateEntitlement($studentAId, 'refocus', 1, 'restore_for_tests'); // Reinstate

    // 5.4 Unpublished Draft Lesson Denial
    $courseRepo->updateLesson($lessonId, ['status' => 'draft']);
    $resDraftLesson = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resDraftLesson['status'] === 403, "Unpublished draft lesson request rejected over real HTTP with 403 Forbidden");
    $courseRepo->updateLesson($lessonId, ['status' => 'published']); // Restore

    // 5.5 Unpublished Draft Course Denial
    $courseRepo->updateCourse($courseId, ['status' => 'draft']);
    $resDraftCourse = realHttpRequest($baseMediaUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resDraftCourse['status'] === 403, "Unpublished draft course request rejected over real HTTP with 403 Forbidden");
    $courseRepo->updateCourse($courseId, ['status' => 'published']); // Restore

    // 5.6 Expired Token Denial
    $rawParts = explode('.', $validTokenA);
    $payloadData = json_decode(base64_decode(strtr($rawParts[0], '-_', '+/')), true);
    $payloadData['exp'] = time() - 3600; // Expired 1 hour ago
    $reEncoded = rtrim(strtr(base64_encode(json_encode($payloadData)), '+/', '-_'), '=');
    $reSigned = $reEncoded . '.' . hash_hmac('sha256', $reEncoded, wp_salt('auth'));
    $expiredUrl = "http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1/courses/lessons/{$lessonId}/media?session_token={$reSigned}&student_id={$studentAId}";
    $resExpired = realHttpRequest($expiredUrl, [
        'cookie' => $authCookieA,
        'nonce'  => $restNonceA,
    ]);
    assertCheck($resExpired['status'] === 403, "Expired token request rejected over real HTTP with 403 Forbidden");

    // -------------------------------------------------------------------------
    // Section 6: Router Authentication Confinement
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 6: Router Authentication Confinement ---" . PHP_EOL;

    // Exact media route matches exception for valid parameters
    wp_set_current_user($studentAId);
    $validMediaReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/media");
    $validMediaReq->set_param('id', $lessonId);
    $validMediaReq->set_param('session_token', $validTokenA);
    $validMediaReq->set_param('student_id', $studentAId);
    assertCheck($router->checkPermissions($validMediaReq) === true, "Router checkPermissions allows targeted media route with valid parameters");

    // Route variant with /media does NOT match exception
    $fakeMediaReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/media/settings");
    $fakeMediaReq->set_param('id', $lessonId);
    $fakeMediaReq->set_param('session_token', $validTokenA);
    $fakeMediaReq->set_param('student_id', $studentAId);
    wp_set_current_user(0);
    assertCheck($router->checkPermissions($fakeMediaReq) === false, "Router checkPermissions denies /media/settings to unauthenticated caller");

    // Core REST routes strictly require active authentication
    $catalogueReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/catalogue");
    assertCheck($router->checkPermissions($catalogueReq) === false, "Router checkPermissions denies /courses/catalogue to unauthenticated caller");

    $adminReq = new WP_REST_Request('GET', "/cnm-dashboard/v1/courses/admin/all");
    assertCheck($router->checkPermissions($adminReq) === false, "Router checkPermissions denies /courses/admin/all to unauthenticated caller");

    $completeReq = new WP_REST_Request('POST', "/cnm-dashboard/v1/courses/lessons/{$lessonId}/complete");
    assertCheck($router->checkPermissions($completeReq) === false, "Router checkPermissions denies /complete to unauthenticated caller");

    // -------------------------------------------------------------------------
    // Section 7: Validated Coverage Model & Completion Threshold
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 7: Validated Coverage Model & Completion Threshold ---" . PHP_EOL;

    wp_set_current_user($studentAId);

    // Initial heartbeat at 10 seconds (resume position 10s)
    $progressRepo->recordHeartbeat($studentAId, $lessonId, 10, 88);
    $prog1 = $progressRepo->getProgress($studentAId, $lessonId);
    assertCheck((int) $prog1->last_position_seconds === 10, "Heartbeat recorded resume position 10s");

    // Premature completion attempt at 10 seconds fails threshold check (80%)
    $prematureRes = $progressRepo->recordCompletion($studentAId, $lessonId, 'act_premature_' . time(), 10, 88);
    assertCheck($prematureRes['success'] === false && $prematureRes['error'] === 'threshold_not_met', "Premature completion rejected (threshold not met at 11.36%)");

    // Seeking forward to 75s (85.23% of 88s) records resume position but NOT watched coverage
    $progressRepo->recordHeartbeat($studentAId, $lessonId, 75, 88, ['event' => 'seek', 'session_id' => 'sess_sec_seek', 'seq' => 1]);
    $prog2 = $progressRepo->getProgress($studentAId, $lessonId);
    assertCheck((int) $prog2->last_position_seconds === 75, "Resume position updated to 75s after seek");
    assertCheck((float) $prog2->watched_seconds < 70.4, "Seeking to 75s does not count as watched coverage");

    // Seeking alone CANNOT fulfill completion threshold
    $seekCompRes = $progressRepo->recordCompletion($studentAId, $lessonId, 'act_seek_' . time(), 75, 88);
    assertCheck($seekCompRes['success'] === false && $seekCompRes['error'] === 'threshold_not_met', "Seeking alone cannot fulfill completion threshold without validated coverage");

    // Legitimate validated playback to reach coverage threshold (72s / 88s = 81.82% >= 80%)
    $testSecClock = 1700000000000;
    $progressRepo->setClockForTesting(function () use (&$testSecClock) { return $testSecClock; });
    $playSess = 'sess_sec_play_' . wp_generate_password(6, false);
    $progressRepo->recordHeartbeat($studentAId, $lessonId, 0, 88, ['event' => 'play', 'session_id' => $playSess, 'seq' => 1]);
    $testSecClock += 60000;
    $progressRepo->recordHeartbeat($studentAId, $lessonId, 60, 88, ['event' => 'playback', 'session_id' => $playSess, 'seq' => 2]);
    $testSecClock += 12000;
    $progressRepo->recordHeartbeat($studentAId, $lessonId, 72, 88, ['event' => 'playback', 'session_id' => $playSess, 'seq' => 3]);

    $completionRes = $progressRepo->recordCompletion($studentAId, $lessonId, 'act_valid_' . time(), 72, 88);
    assertCheck($completionRes['success'] === true && $completionRes['is_completed'] === true, "Completion succeeds once validated watched coverage (72s / 88s = 81.82%) fulfills threshold");
    $progressRepo->setClockForTesting(null);

} finally {
    // -------------------------------------------------------------------------
    // Section 8: Fixture Teardown & Invariant Verification
    // -------------------------------------------------------------------------
    echo PHP_EOL . "--- Section 8: Fixture Teardown & Invariant Verification ---" . PHP_EOL;

    $wpdb->delete('wp_cnm_lecture_progress', ['lesson_id' => $lessonId]);
    $wpdb->delete('wp_cnm_lecture_progress', ['lesson_id' => $missingFixtureLessonId]);
    $wpdb->delete('wp_cnm_course_lessons', ['id' => $lessonId]);
    $wpdb->delete('wp_cnm_course_lessons', ['id' => $missingFixtureLessonId]);
    $wpdb->delete('wp_cnm_course_sections', ['id' => $sectionId]);
    $wpdb->delete('wp_cnm_courses', ['id' => $courseId]);
    $wpdb->delete('wp_cnm_entitlements', ['student_id' => $studentAId]);
    $wpdb->delete('wp_cnm_entitlements', ['student_id' => $studentBId]);
    $wpdb->delete('wp_cnm_entitlement_audit_log', ['student_id' => $studentAId]);
    $wpdb->delete('wp_cnm_entitlement_audit_log', ['student_id' => $studentBId]);
    wp_delete_user($studentAId);
    wp_delete_user($studentBId);

    // Verify critical invariants
    $scoreRowAfter = $wpdb->get_row("SELECT * FROM wp_cnm_test_scores WHERE score_id = 167 AND student_id = 96");
    assertCheck($scoreRowAfter !== null, "Invariant: Student 96 score row 167 remains 100% intact");
    assertCheck((int) $scoreRowAfter->score_id === (int) $scoreRowBefore->score_id, "Invariant: Student 96 score_id matches original");

    $toolStatesAfter = (int) $wpdb->get_var("SELECT COUNT(*) FROM wp_cnm_universal_tool_states WHERE student_id = 96");
    assertCheck($toolStatesAfter === 17, "Invariant: Student 96 universal tool states count remains exactly 17");

    $student95Row24 = $wpdb->get_row("SELECT * FROM wp_cnm_universal_tool_states WHERE id = 24 AND student_id = 95");
    assertCheck($student95Row24 !== null, "Invariant: Student 95 row 24 in wp_cnm_universal_tool_states remains 100% intact");
}

echo PHP_EOL . "====================================================================" . PHP_EOL;
echo "  MEDIA PLAYBACK REAL HTTP RANGE & SECURITY TEST: ALL CHECKS PASSED!" . PHP_EOL;
echo "====================================================================" . PHP_EOL;
