<?php
declare(strict_types=1);

/**
 * Wave-1 P0 Security Hardening Integration Test Suite.
 *
 * Verifies all 6 P0 security requirements:
 * 1. AdminController::switchStudent audit logging & secure cookie flags (httponly, secure when SSL, samesite=Lax)
 * 2. Mandatory CSRF nonce & AuthRateLimiter throttling on POST /parent/link-child
 * 3. Unified parent role registration & checks ('parent' and 'cnm_parent' + cnm_view_parent_dashboard)
 * 4. Removal of legacy predictable CNM-{id}-SHARE code fallback in DashboardController
 * 5. Generic 500 JSON responses (zero $e->getMessage() leakage) in LiveSessionAdminController & sibling controllers
 * 6. Media session_token signature verification in CourseStudentController & 0 raw echo $var sinks in audited templates
 *
 * Strictly preserves all 4 protected academic DB invariants and cleans up disposable test fixtures.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

define('WP_USE_THEMES', false);
$_SERVER['HTTP_HOST'] = 'cnm-student-dashboard.local';
require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\App\Controllers\CourseStudentController;
use CNM\Dashboard\App\Controllers\DashboardController;
use CNM\Dashboard\App\Controllers\LiveSessionAdminController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceResourceController;
use CNM\Dashboard\App\Controllers\StudentAccountController;
use CNM\Dashboard\App\Controllers\StudentSettingsController;
use CNM\Dashboard\Services\Auth\AuthRateLimiter;
use CNM\Dashboard\Services\LiveSession\LiveSessionService;
use CNM\Dashboard\Services\Media\LocalFixtureMediaProvider;
use CNM\Dashboard\Services\Reinforce\ReinforceResourceService;

global $wpdb;
$p = $wpdb->prefix;

$passed = 0;
$failed = 0;

function assertSecP0(bool $cond, string $label): void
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

function auditProtectedInvariantsSec(string $phase): void
{
    global $wpdb, $p;

    $score167 = $wpdb->get_row(
        "SELECT score_obtained FROM {$p}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
        ARRAY_A
    );
    assertSecP0(
        !empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001,
        "{$phase}: Student 96 score row 167 = 175.00"
    );

    $uts96 = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$p}cnm_universal_tool_states WHERE student_id = 96"
    );
    assertSecP0($uts96 === 17, "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})");

    $s95Row24 = $wpdb->get_row(
        "SELECT updated_at FROM {$p}cnm_universal_tool_states WHERE student_id = 95 AND id = 24",
        ARRAY_A
    );
    assertSecP0(
        !empty($s95Row24) && ($s95Row24['updated_at'] ?? '') === '2026-10-24 01:36:31',
        "{$phase}: Student 95 row 24 intact"
    );

    $revCount = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$p}cnm_review_history WHERE id IN (336, 337)"
    );
    assertSecP0($revCount === 2, "{$phase}: Founder review rows 336 & 337 intact");
}

echo "=== CNM Wave-1 P0 Security Hardening Test Suite ===\n\n";
auditProtectedInvariantsSec('Pre-check');

$container = Container::getInstance();
$uid = bin2hex(random_bytes(4));
$createdUserIds = [];
$origAuditOption = get_option('cnm_admin_impersonation_audit_log', '__MISSING__');
$origRemoteAddr = $_SERVER['REMOTE_ADDR'] ?? null;
$origUserAgent = $_SERVER['HTTP_USER_AGENT'] ?? null;

try {
    // Provision disposable admin, student, and two parent accounts ('parent' and 'cnm_parent')
    $adminId = wp_create_user("sec_admin_{$uid}", 'SecPass!123', "sec_admin_{$uid}@cnm-local-test.internal");
    $studentId = wp_create_user("sec_stu_{$uid}", 'SecPass!123', "sec_stu_{$uid}@cnm-local-test.internal");
    $parentLegacyId = wp_create_user("sec_par_leg_{$uid}", 'SecPass!123', "sec_par_leg_{$uid}@cnm-local-test.internal");
    $parentCanonId = wp_create_user("sec_par_can_{$uid}", 'SecPass!123', "sec_par_can_{$uid}@cnm-local-test.internal");

    foreach ([$adminId, $studentId, $parentLegacyId, $parentCanonId] as $createdId) {
        assertSecP0(is_int($createdId) && $createdId > 0, "Created disposable user #{$createdId}");
        $createdUserIds[] = (int) $createdId;
    }

    (new WP_User($adminId))->set_role('administrator');
    (new WP_User($studentId))->set_role('student');
    (new WP_User($parentLegacyId))->set_role('cnm_parent');
    (new WP_User($parentCanonId))->set_role('parent');

    // -------------------------------------------------------------------------
    // 1. Admin impersonation audit log + secure switch cookie flags
    // -------------------------------------------------------------------------
    echo "\n--- 1. Admin Switch Student Audit Log & Cookie Flags ---\n";
    $adminCtrlSrc = (string) file_get_contents(
        dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/AdminController.php'
    );
    assertSecP0(
        str_contains($adminCtrlSrc, "'httponly' => true")
            && str_contains($adminCtrlSrc, "'samesite' => 'Lax'")
            && str_contains($adminCtrlSrc, "'secure'   => \$isSsl"),
        'AdminController::switchStudent sets httponly=true, samesite=Lax, and secure=$isSsl on switch cookie'
    );

    $_SERVER['REMOTE_ADDR'] = '198.51.100.42';
    $_SERVER['HTTP_USER_AGENT'] = 'CNM-Security-Audit-Agent/1.0';
    $adminCtrl = $container->make(AdminController::class);
    $refAudit = new ReflectionMethod(AdminController::class, 'recordImpersonationAuditLog');
    $refAudit->setAccessible(true);
    $refAudit->invoke($adminCtrl, $adminId, $studentId, 'switch_start');

    $auditLogs = get_option('cnm_admin_impersonation_audit_log', []);
    $lastLog = is_array($auditLogs) && !empty($auditLogs) ? end($auditLogs) : null;
    assertSecP0(
        is_array($lastLog)
            && (int) ($lastLog['actor_id'] ?? 0) === $adminId
            && (int) ($lastLog['target_student_id'] ?? 0) === $studentId
            && ($lastLog['event'] ?? '') === 'switch_start'
            && !empty($lastLog['timestamp'])
            && ($lastLog['ip_address'] ?? '') === '198.51.100.42'
            && ($lastLog['user_agent'] ?? '') === 'CNM-Security-Audit-Agent/1.0',
        'recordImpersonationAuditLog persists actor_id, target_student_id, timestamp, IP, and UA'
    );

    // -------------------------------------------------------------------------
    // 2. Mandatory link-child nonce & AuthRateLimiter throttling
    // -------------------------------------------------------------------------
    echo "\n--- 2. Parent link-child Mandatory Nonce & Rate Limiter ---\n";
    $dashCtrl = $container->make(DashboardController::class);
    $shareCode = 'CNM-SEC' . strtoupper(substr($uid, 0, 5));
    update_user_meta($studentId, 'cnm_parent_share_code', $shareCode);

    wp_set_current_user($parentCanonId);
    $rateLimiter = new AuthRateLimiter();
    $rateLimiter->clear(AuthRateLimiter::ACTION_PARENT_LINK_CHILD, 'parent_' . $parentCanonId);

    // Missing nonce -> 403
    $reqMissingNonce = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $reqMissingNonce->set_header('Content-Type', 'application/json');
    $reqMissingNonce->set_body((string) wp_json_encode(['parent_share_code' => $shareCode]));
    $respMissing = $dashCtrl->linkChild($reqMissingNonce);
    assertSecP0($respMissing->get_status() === 403, 'linkChild without nonce returns HTTP 403');

    // Bad nonce -> 403
    $reqBadNonce = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $reqBadNonce->set_header('Content-Type', 'application/json');
    $reqBadNonce->set_header('X-WP-Nonce', 'invalid_nonce_value');
    $reqBadNonce->set_body((string) wp_json_encode(['parent_share_code' => $shareCode]));
    $respBad = $dashCtrl->linkChild($reqBadNonce);
    assertSecP0($respBad->get_status() === 403, 'linkChild with invalid nonce returns HTTP 403');

    // Valid nonce -> 201
    $validNonce = wp_create_nonce('wp_rest');
    $reqValid = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
    $reqValid->set_header('Content-Type', 'application/json');
    $reqValid->set_header('X-WP-Nonce', $validNonce);
    $reqValid->set_body((string) wp_json_encode(['parent_share_code' => $shareCode]));
    $respValid = $dashCtrl->linkChild($reqValid);
    assertSecP0($respValid->get_status() === 201, 'linkChild with valid nonce links child (HTTP 201)');

    // Rate-limit after 8 attempts -> 429
    $got429 = false;
    for ($i = 0; $i < 10; $i++) {
        $reqProbe = new WP_REST_Request('POST', '/cnm-dashboard/v1/parent/link-child');
        $reqProbe->set_header('Content-Type', 'application/json');
        $reqProbe->set_header('X-WP-Nonce', $validNonce);
        $reqProbe->set_body((string) wp_json_encode(['parent_share_code' => 'CNM-PROBE' . $i]));
        $probeResp = $dashCtrl->linkChild($reqProbe);
        if ($probeResp->get_status() === 429) {
            $got429 = true;
            assertSecP0(($probeResp->get_data()['error'] ?? '') === 'rate_limited', 'linkChild rate-limit response returns error=rate_limited');
            assertSecP0(!empty($probeResp->get_headers()['Retry-After']), 'linkChild rate-limit response includes Retry-After header');
            break;
        }
    }
    assertSecP0($got429, 'linkChild enforces AuthRateLimiter sliding-window 429 throttle');
    $rateLimiter->clear(AuthRateLimiter::ACTION_PARENT_LINK_CHILD, 'parent_' . $parentCanonId);

    // -------------------------------------------------------------------------
    // 3. Unified parent role checks ('parent' & 'cnm_parent')
    // -------------------------------------------------------------------------
    echo "\n--- 3. Unified Parent Role Checks ---\n";
    assertSecP0(get_role('parent') !== null && get_role('cnm_parent') !== null, 'Both parent and cnm_parent roles are registered');
    assertSecP0(cnm_user_has_parent_role($parentCanonId) === true, "cnm_user_has_parent_role returns true for 'parent'");
    assertSecP0(cnm_user_has_parent_role($parentLegacyId) === true, "cnm_user_has_parent_role returns true for 'cnm_parent'");
    assertSecP0(cnm_user_has_parent_role($studentId) === false, "cnm_user_has_parent_role returns false for 'student'");
    assertSecP0(cnm_user_has_parent_role($adminId) === false, "cnm_user_has_parent_role returns false for 'administrator'");

    $wpdb->insert("{$p}cnm_parent_student_mappings", [
        'parent_id'         => $parentLegacyId,
        'student_id'        => $studentId,
        'relationship_type' => 'Parent',
        'share_token'       => 'tok_leg_' . $uid,
        'created_at'        => current_time('mysql'),
    ]);

    $accCtrl = $container->make(StudentAccountController::class);
    $setCtrl = $container->make(StudentSettingsController::class);

    foreach (['parent' => $parentCanonId, 'cnm_parent' => $parentLegacyId] as $roleLabel => $pid) {
        wp_set_current_user($pid);
        $nonce = wp_create_nonce('wp_rest');

        $accGet = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/account');
        $accGet->set_header('x_wp_nonce', $nonce);
        $accGet->set_param('student_id', $studentId);
        $accRes = $accCtrl->getAccount($accGet);
        assertSecP0(!is_wp_error($accRes) && $accRes->get_status() === 200, "StudentAccountController GET allows linked '{$roleLabel}' parent (200)");

        $setGet = new WP_REST_Request('GET', '/cnm-dashboard/v1/student/settings');
        $setGet->set_header('x_wp_nonce', $nonce);
        $setGet->set_param('student_id', $studentId);
        $setRes = $setCtrl->getSettings($setGet);
        assertSecP0(!is_wp_error($setRes) && $setRes->get_status() === 200, "StudentSettingsController GET allows linked '{$roleLabel}' parent (200)");
    }

    // -------------------------------------------------------------------------
    // 4. Legacy CNM-{id}-SHARE code fallback removed
    // -------------------------------------------------------------------------
    echo "\n--- 4. Legacy CNM-{id}-SHARE Fallback Removed ---\n";
    $legacyCode = "CNM-{$studentId}-SHARE";
    $resLegacyAdmin = $dashCtrl->resolveActiveChildForParent($parentCanonId, [], ['monitoring_code' => $legacyCode], true);
    assertSecP0(
        (int) ($resLegacyAdmin['student_id'] ?? -1) === 0,
        'resolveActiveChildForParent ignores synthetic CNM-{id}-SHARE fallback'
    );

    // -------------------------------------------------------------------------
    // 5. Generic 500 JSON responses (zero $e->getMessage() leakage)
    // -------------------------------------------------------------------------
    echo "\n--- 5. Generic 500 JSON Responses (No Exception Message Leak) ---\n";
    wp_set_current_user($adminId);

    $throwingLiveSvc = new class extends LiveSessionService {
        public function __construct() {}
        public function createSession(array $params, int $adminUserId): array {
            throw new \Exception('SECRET_INTERNAL_SQL_TOKEN_123');
        }
        public function updateSession(int $id, array $params, int $adminUserId): array {
            throw new \Exception('SECRET_INTERNAL_SQL_TOKEN_123');
        }
        public function cancelSession(int $id, string $reason, int $adminUserId): array {
            throw new \Exception('SECRET_INTERNAL_SQL_TOKEN_123');
        }
        public function markAttendance(int $sessionId, int $studentId, int $adminUserId, array $data = []): array {
            throw new \Exception('SECRET_INTERNAL_SQL_TOKEN_123');
        }
        public function updateRecordingAndResources(int $sessionId, ?string $recordingUrl, ?string $recordingPasscode, ?array $resources, int $adminUserId): array {
            throw new \Exception('SECRET_INTERNAL_SQL_TOKEN_123');
        }
    };
    $liveAdminCtrl = new LiveSessionAdminController($throwingLiveSvc);

    $liveReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/live-sessions');
    $liveReq->set_param('id', 1);
    $liveReq->set_header('Content-Type', 'application/json');
    $liveReq->set_body((string) wp_json_encode(['student_id' => $studentId, 'title' => 'x']));

    foreach (['createSession', 'updateSession', 'cancelSession', 'markAttendance', 'updateRecording'] as $method) {
        $resp = $liveAdminCtrl->$method($liveReq);
        $bodyJson = (string) wp_json_encode($resp->get_data());
        assertSecP0(
            $resp->get_status() === 500 && !str_contains($bodyJson, 'SECRET_INTERNAL_SQL_TOKEN_123'),
            "LiveSessionAdminController::{$method} returns 500 without leaking raw exception message"
        );
    }

    $throwingResSvc = new class extends ReinforceResourceService {
        public function __construct() {}
        public function getResourcesHubData(
            int $studentId,
            array $filters = [],
            bool $isParentView = false,
            ?string $returnTo = null,
            bool $includeFixtures = false
        ): array {
            throw new \Error('SECRET_INTERNAL_PATH_LEAK_XYZ');
        }
    };
    $resCtrl = new ReinforceResourceController($throwingResSvc);
    wp_set_current_user($adminId);
    $resReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/reinforce/resources');
    $resReq->set_param('student_id', $studentId);
    $resResp = $resCtrl->listResources($resReq);
    $resJson = (string) wp_json_encode($resResp->get_data());
    assertSecP0(
        $resResp->get_status() === 500 && !str_contains($resJson, 'SECRET_INTERNAL_PATH_LEAK_XYZ'),
        'ReinforceResourceController returns 500 without leaking raw exception message'
    );

    // Static multi-line scan across all controllers: 0 HTTP 500 (or unguarded dynamic $code) responses returning $e->getMessage()
    $ctrlRoot = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
    $ctrlFiles = array_merge(
        glob($ctrlRoot . '/app/Controllers/*.php') ?: [],
        glob($ctrlRoot . '/app/Controllers/*/*.php') ?: [],
        glob($ctrlRoot . '/modules/*/Controllers/*.php') ?: []
    );
    $leaking500Count = 0;
    foreach ($ctrlFiles as $cf) {
        $src = file_get_contents($cf) ?: '';
        if (preg_match_all('/return\s+new\s+\\\\?(?:WP_REST_Response|WP_Error)\s*\([^;]*?->getMessage\(\)[^;]*?\b500\b[^;]*?;/', $src, $ms)) {
            $leaking500Count += count($ms[0]);
        }
        // Also ensure dynamic-code blocks returning $e->getMessage() have a preceding >= 500 guard
        if (preg_match_all('/return\s+new\s+\\\\?(?:WP_REST_Response|WP_Error)\s*\([^;]*?->getMessage\(\)[^;]*?\$(code|status|statusCode)\b[^;]*?;/', $src, $dms, PREG_OFFSET_CAPTURE)) {
            foreach ($dms[0] as [$mText, $off]) {
                $ctx = substr($src, max(0, $off - 350), 350) . $mText;
                $isSafeGuard = str_contains($ctx, '>= 500')
                    || str_contains($ctx, '=== 409 ? 409 : 400')
                    || str_contains($ctx, '=== 409) ? 409 : 400')
                    || preg_match('/\$(code|status)\s*=\s*409\s*\?\s*409/', $ctx)
                    || str_contains($ctx, "=> 'conflict'")
                    || str_contains($ctx, "'conflict' : 'bad_request'");
                if (!$isSafeGuard) {
                    $leaking500Count++;
                }
            }
        }
    }
    assertSecP0($leaking500Count === 0, "Static multi-line scan: 0 controller 500 responses return ->getMessage() (found {$leaking500Count})");

    // -------------------------------------------------------------------------
    // 6. Media session_token signature validation & template echo audit
    // -------------------------------------------------------------------------
    echo "\n--- 6. Media session_token Validation & Template Echo Audit ---\n";
    $mediaProvider = new LocalFixtureMediaProvider('test_media_secret_key_for_sec_suite');
    $validSess = $mediaProvider->generatePlaybackSession($studentId, 9999, 'sample_lecture.mp4', 600);
    $tamperedToken = substr($validSess['token'], 0, -4) . '0000';

    assertSecP0($mediaProvider->validatePlaybackSession($validSess['token'], $studentId, 9999) === true, 'Valid HMAC media session_token passes signature validation');
    assertSecP0($mediaProvider->validatePlaybackSession($tamperedToken, $studentId, 9999) === false, 'Tampered HMAC media session_token fails signature validation');
    assertSecP0($mediaProvider->validatePlaybackSession($validSess['token'], $studentId + 1, 9999) === false, 'Cross-student media session_token fails validation');
    assertSecP0($mediaProvider->validatePlaybackSession($validSess['token'], $studentId, 9998) === false, 'Cross-lesson media session_token fails validation');

    $courseCtrl = $container->make(CourseStudentController::class);
    wp_set_current_user($studentId);
    $tamperedReq = new WP_REST_Request('GET', '/cnm-dashboard/v1/courses/lessons/9999/media');
    $tamperedReq->set_param('id', 9999);
    $tamperedReq->set_param('student_id', $studentId);
    $tamperedReq->set_param('session_token', $tamperedToken);
    $mediaResp = $courseCtrl->mediaStream($tamperedReq);
    assertSecP0($mediaResp->get_status() === 403, 'CourseStudentController::mediaStream rejects tampered session_token with HTTP 403');

    // Static scan of audited templates (excluding @student-honesty active templates)
    $tplRoot = str_replace('\\', '/', $ctrlRoot . '/templates');
    $skipHonesty = [
        'dashboard/refocus/rank-xp.php',
        'dashboard/refocus/streak-engine.php',
        'dashboard/refocus/confidence-dashboard.php',
        'dashboard/rewire/emergency-mode.php',
        'dashboard/rewire/reset-engine.php',
        'rewire/reset.php',
        'dashboard/overview.php',
        'rise/analytics.php',
        'arena/home.php',
        'components/chart-card.php',
    ];
    $rawEchoCount = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tplRoot));
    foreach ($it as $f) {
        if ($f->getExtension() !== 'php') continue;
        $rel = str_replace($tplRoot . '/', '', str_replace('\\', '/', $f->getPathname()));
        if (in_array($rel, $skipHonesty, true)) continue;
        foreach (file($f->getPathname()) ?: [] as $line) {
            if (str_contains($line, 'phpcs:ignore')) continue;
            if (preg_match_all('/\becho\s+(\$[a-zA-Z0-9_\x7f-\xff]+(?:\->[a-zA-Z0-9_]+|\[[^\]]+\])*)\s*(?:;|\?>)/', $line, $ms)) {
                foreach ($ms[1] as $v) {
                    if ($v === '$disabledAttr') continue;
                    $rawEchoCount++;
                }
            }
        }
    }
    assertSecP0($rawEchoCount === 0, "Static template audit: 0 unescaped raw echo \$var sinks in audited templates (found {$rawEchoCount})");

} finally {
    echo "\n--- Cleaning Up Disposable Fixtures ---\n";
    wp_set_current_user(0);

    if ($origRemoteAddr === null) {
        unset($_SERVER['REMOTE_ADDR']);
    } else {
        $_SERVER['REMOTE_ADDR'] = $origRemoteAddr;
    }
    if ($origUserAgent === null) {
        unset($_SERVER['HTTP_USER_AGENT']);
    } else {
        $_SERVER['HTTP_USER_AGENT'] = $origUserAgent;
    }

    if ($origAuditOption === '__MISSING__') {
        delete_option('cnm_admin_impersonation_audit_log');
    } else {
        update_option('cnm_admin_impersonation_audit_log', $origAuditOption, false);
    }

    if (!empty($createdUserIds)) {
        $idList = implode(',', array_map('intval', $createdUserIds));
        $wpdb->query("DELETE FROM {$p}cnm_parent_student_mappings WHERE parent_id IN ({$idList}) OR student_id IN ({$idList})");
        foreach ($createdUserIds as $uidDel) {
            wp_delete_user((int) $uidDel);
        }
    }
}

echo "\n--- Post-Run Database Invariants Audit ---\n";
auditProtectedInvariantsSec('Post-check');

echo "\n====================================================================\n";
echo "  RESULT: {$passed} PASSED / {$failed} FAILED\n";
echo "====================================================================\n";

exit($failed === 0 ? 0 : 1);
