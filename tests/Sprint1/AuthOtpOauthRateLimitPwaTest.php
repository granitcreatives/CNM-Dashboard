<?php
declare(strict_types=1);

/**
 * CNM LMS Sprint 1 — Auth Security Hardening, Sliding-Window Rate Limiter,
 * Mobile OTP, Google OAuth 2.0 (PKCE S256) & Offline PWA Integration Test Suite.
 *
 * Strictly preserves all 4 protected academic database invariants and cleans up
 * every disposable user and transient created during execution.
 */

if (!defined('CNM_TESTING_ENV')) {
    define('CNM_TESTING_ENV', true);
}

require_once dirname(__DIR__, 2) . '/app/public/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\App\Controllers\AuthController;
use CNM\Dashboard\App\Controllers\PwaController;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Routing\Router;
use CNM\Dashboard\Services\Auth\AuthenticationManager;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Auth\AuthRateLimiter;
use CNM\Dashboard\Services\Auth\GoogleOAuthService;
use CNM\Dashboard\Services\Auth\MobileOtpAuthService;

global $wpdb;

$passed = 0;
$failed = 0;

function assertAuthPwa(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}\n";
    }
}

function auditProtectedAcademicInvariants(string $phase): void
{
    global $wpdb;

    $score167 = $wpdb->get_row(
        "SELECT score_obtained FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = 96 AND score_id = 167",
        ARRAY_A
    );
    assertAuthPwa(
        !empty($score167) && abs((float) $score167['score_obtained'] - 175.00) < 0.001,
        "{$phase}: Student 96 score row 167 = 175.00"
    );

    $uts96 = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = 96"
    );
    assertAuthPwa(
        $uts96 === 17,
        "{$phase}: Student 96 universal tool states count = 17 (got {$uts96})"
    );

    $row24 = $wpdb->get_row(
        "SELECT student_id, tool_type FROM {$wpdb->prefix}cnm_universal_tool_states WHERE id = 24",
        ARRAY_A
    );
    assertAuthPwa(
        !empty($row24) && (int) $row24['student_id'] === 95 && $row24['tool_type'] === 'power_planner',
        "{$phase}: Student 95 row 24 power_planner untouched"
    );

    $founderReviews = (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->prefix}cnm_review_history WHERE id IN (336, 337)"
    );
    assertAuthPwa(
        $founderReviews === 2,
        "{$phase}: Founder review_history rows 336 & 337 intact"
    );
}

$createdUserIds = [];
$pluginDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard';
$testIp = '198.51.100.' . random_int(10, 240);
$suffix = (string) time() . '_' . random_int(100, 999);
$studentMobile = '98765' . sprintf('%05d', random_int(10000, 89999));
$parentMobile  = '87654' . sprintf('%05d', random_int(10000, 89999));
$disabledMobile = '76543' . sprintf('%05d', random_int(10000, 89999));
$unregMobile   = '65432' . sprintf('%05d', random_int(10000, 89999));

echo "\n========================================================================\n";
echo "  CNM SPRINT 1: AUTH RATE LIMIT, MOBILE OTP, GOOGLE OAUTH & PWA SUITE\n";
echo "========================================================================\n\n";

try {
    // ------------------------------------------------------------------
    // SECTION 1: Pre-Test Academic DB Invariants
    // ------------------------------------------------------------------
    echo "--- Section 1: Pre-Test Academic Invariants ---\n";
    auditProtectedAcademicInvariants('Pre-Test');

    // ------------------------------------------------------------------
    // SECTION 2: Sliding-Window AuthRateLimiter
    // ------------------------------------------------------------------
    echo "\n--- Section 2: Sliding-Window AuthRateLimiter ---\n";
    AuthRateLimiter::setTestBypass(false);

    $mockNow = 1760000000;
    $clock = static function () use (&$mockNow): int {
        return $mockNow;
    };
    $limiter = new AuthRateLimiter($clock);

    $pLogin = $limiter->getPolicy(AuthRateLimiter::ACTION_LOGIN);
    $pForgot = $limiter->getPolicy(AuthRateLimiter::ACTION_FORGOT_PASSWORD);
    $pOtpSend = $limiter->getPolicy(AuthRateLimiter::ACTION_OTP_SEND);
    $pOtpVerify = $limiter->getPolicy(AuthRateLimiter::ACTION_OTP_VERIFY);
    $pSignup = $limiter->getPolicy(AuthRateLimiter::ACTION_SIGNUP);

    assertAuthPwa($pLogin['max'] === 10 && $pLogin['window'] === 900, 'Policy: login = 10 / 15min');
    assertAuthPwa($pForgot['max'] === 5 && $pForgot['window'] === 900, 'Policy: forgot_password = 5 / 15min');
    assertAuthPwa($pOtpSend['max'] === 5 && $pOtpSend['window'] === 900, 'Policy: otp_send = 5 / 15min');
    assertAuthPwa($pOtpVerify['max'] === 8 && $pOtpVerify['window'] === 900, 'Policy: otp_verify = 8 / 15min');
    assertAuthPwa($pSignup['max'] === 8 && $pSignup['window'] === 900, 'Policy: signup = 8 / 15min');

    $rlId = "rl_user_{$suffix}@example.test";
    $limiter->clear(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp);

    $all5Allowed = true;
    for ($i = 1; $i <= 5; $i++) {
        $mockNow += 10;
        $res = $limiter->checkAndRecord(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp);
        if (!$res['allowed'] || $res['remaining'] !== (5 - $i)) {
            $all5Allowed = false;
        }
    }
    assertAuthPwa($all5Allowed, 'Sliding window: 5 consecutive forgot_password attempts allowed with accurate remaining counts');
    assertAuthPwa($limiter->remainingAttempts(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp) === 0, 'Sliding window: remainingAttempts is 0 at limit');

    $blocked = $limiter->checkAndRecord(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp);
    assertAuthPwa($blocked['allowed'] === false && $blocked['retry_after'] > 0, 'Sliding window: 6th attempt blocked with positive retry_after');
    assertAuthPwa($limiter->retryAfterSeconds(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp) === $blocked['retry_after'], 'Sliding window: retryAfterSeconds matches blocked retry_after');

    // Advance clock past first hit's 900s window -> oldest hit slides out!
    $mockNow = 1760000010 + 901;
    $slid = $limiter->checkAndRecord(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp);
    assertAuthPwa($slid['allowed'] === true, 'Sliding window: advancing clock past oldest hit allows next request');

    $limiter->clear(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp);
    assertAuthPwa($limiter->remainingAttempts(AuthRateLimiter::ACTION_FORGOT_PASSWORD, $rlId, $testIp) === 5, 'clear(): restores full 5 attempts');

    // Explicit CLI bypass toggle
    AuthRateLimiter::setTestBypass(true);
    assertAuthPwa(AuthRateLimiter::isTestBypassed() === true, 'CLI bypass: setTestBypass(true) activates in CLI');
    AuthRateLimiter::setTestBypass(false);
    assertAuthPwa(AuthRateLimiter::isTestBypassed() === false, 'CLI bypass: setTestBypass(false) restores enforcement');

    // ------------------------------------------------------------------
    // SECTION 3: MobileOtpAuthService (Normalization, Cooldown, Attempts, Fail-Closed)
    // ------------------------------------------------------------------
    echo "\n--- Section 3: MobileOtpAuthService ---\n";

    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile($studentMobile) === $studentMobile, 'Mobile normalize: raw 10-digit Indian mobile accepted');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('+91 ' . substr($studentMobile, 0, 5) . '-' . substr($studentMobile, 5)) === $studentMobile, 'Mobile normalize: +91 with space/dash normalized to 10 digits');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('91' . $studentMobile) === $studentMobile, 'Mobile normalize: 91-prefixed 12-digit normalized');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('0' . $studentMobile) === $studentMobile, 'Mobile normalize: 0-prefixed 11-digit normalized');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('5876543210') === null, 'Mobile normalize: rejects number starting with 5');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('9999999999') === null, 'Mobile normalize: rejects repeated placeholder 9999999999');
    assertAuthPwa(MobileOtpAuthService::normalizeIndianMobile('1234567890') === null, 'Mobile normalize: rejects sequence placeholder 1234567890');

    // Provision disposable student, parent, and disabled user
    $studentEmail = "otp_student_{$suffix}@example.test";
    $studentId = wp_create_user("otp_stu_{$suffix}", 'StrongPass#2027!', $studentEmail);
    assertAuthPwa(!is_wp_error($studentId) && $studentId > 0, "Setup: Created disposable student (ID {$studentId})");
    $createdUserIds[] = (int) $studentId;
    (new WP_User($studentId))->set_role('student');
    update_user_meta($studentId, 'cnm_mobile_number', $studentMobile);
    update_user_meta($studentId, 'cnm_onboarding_completed', 1);

    $parentEmail = "otp_parent_{$suffix}@example.test";
    $parentId = wp_create_user("otp_par_{$suffix}", 'StrongPass#2027!', $parentEmail);
    assertAuthPwa(!is_wp_error($parentId) && $parentId > 0, "Setup: Created disposable parent (ID {$parentId})");
    $createdUserIds[] = (int) $parentId;
    (new WP_User($parentId))->set_role('parent');
    update_user_meta($parentId, 'cnm_student_mobile', '+91' . $parentMobile);

    $disabledEmail = "otp_disabled_{$suffix}@example.test";
    $disabledId = wp_create_user("otp_dis_{$suffix}", 'StrongPass#2027!', $disabledEmail);
    assertAuthPwa(!is_wp_error($disabledId) && $disabledId > 0, "Setup: Created disposable disabled user (ID {$disabledId})");
    $createdUserIds[] = (int) $disabledId;
    (new WP_User($disabledId))->set_role('student');
    update_user_meta($disabledId, 'cnm_mobile', $disabledMobile);
    update_user_meta($disabledId, 'cnm_account_disabled', 1);

    $otpNow = 1761000000;
    $otpClock = static function () use (&$otpNow): int {
        return $otpNow;
    };
    $otpLimiter = new AuthRateLimiter($otpClock);
    $otpService = new MobileOtpAuthService($otpLimiter, $otpClock);

    assertAuthPwa($otpService->getConfiguredProvider() === 'staged', 'OTP provider: defaults/fails closed to staged locally');

    // Send OTP to student
    $sendRes = $otpService->sendOtp('+91 ' . $studentMobile, $testIp);
    assertAuthPwa(!empty($sendRes['ok']) && $sendRes['status'] === 200, 'OTP send: returns ok=true, HTTP 200');
    assertAuthPwa(!empty($sendRes['staged']) && $sendRes['provider'] === 'staged', 'OTP send: flags staged=true in local/dev');
    assertAuthPwa(!isset($sendRes['otp']) && !isset($sendRes['code']), 'OTP send: never leaks raw OTP in response payload');
    $cliOtp = $otpService->getLastTestOtp();
    assertAuthPwa(is_string($cliOtp) && preg_match('/^\d{6}$/', $cliOtp) === 1, 'OTP generation: cryptographically random 6-digit code generated');

    // 60s resend cooldown enforced
    $cooldownRes = $otpService->sendOtp($studentMobile, $testIp);
    assertAuthPwa($cooldownRes['ok'] === false && $cooldownRes['status'] === 429 && $cooldownRes['code'] === 'otp_cooldown', 'OTP resend: 60s cooldown blocks immediate repeat with 429');

    // Wrong OTP attempt counter & 5-attempt lockout
    $wrongCode = ($cliOtp === '111111') ? '222222' : '111111';
    $wrong1 = $otpService->verifyOtp($studentMobile, $wrongCode, '', $testIp);
    assertAuthPwa($wrong1['ok'] === false && $wrong1['status'] === 401 && $wrong1['attempts_remaining'] === 4, 'OTP verify: 1st wrong code returns 401 with 4 attempts remaining');

    $lockedOut = false;
    for ($a = 2; $a <= 5; $a++) {
        $wr = $otpService->verifyOtp($studentMobile, $wrongCode, '', $testIp);
        if ($a === 5 && $wr['status'] === 429 && $wr['code'] === 'otp_attempts_exceeded') {
            $lockedOut = true;
        }
    }
    assertAuthPwa($lockedOut, 'OTP verify: 5th wrong attempt invalidates OTP and returns 429 otp_attempts_exceeded');

    // Advance past 60s cooldown & test TTL expiration (300s)
    $otpNow += 65;
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $studentMobile, $testIp);
    $sendRes2 = $otpService->sendOtp($studentMobile, $testIp);
    $cliOtp2 = $otpService->getLastTestOtp();
    assertAuthPwa(!empty($sendRes2['ok']) && is_string($cliOtp2), 'OTP resend: succeeds after 60s cooldown');

    $otpNow += 305;
    $expRes = $otpService->verifyOtp($studentMobile, (string) $cliOtp2, '', $testIp);
    assertAuthPwa($expRes['ok'] === false && $expRes['status'] === 400 && $expRes['code'] === 'otp_expired', 'OTP expiry: rejects code after 300s TTL');

    // Fresh OTP send + valid verification signs in student & redirects to /dashboard
    $sendRes3 = $otpService->sendOtp($studentMobile, $testIp);
    $cliOtp3 = (string) $otpService->getLastTestOtp();
    $verifyOk = $otpService->verifyOtp($studentMobile, $cliOtp3, '', $testIp);
    assertAuthPwa(!empty($verifyOk['ok']) && (int) $verifyOk['user_id'] === (int) $studentId, 'OTP verify: valid 6-digit OTP authenticates linked student');
    assertAuthPwa(str_ends_with((string) ($verifyOk['redirect_url'] ?? ''), '/dashboard'), 'OTP verify: onboarded student redirects to /dashboard');

    // Replay of same single-use OTP must fail
    $replayRes = $otpService->verifyOtp($studentMobile, $cliOtp3, '', $testIp);
    assertAuthPwa($replayRes['ok'] === false && $replayRes['code'] === 'otp_expired', 'OTP replay protection: used OTP cannot be replayed');

    // Parent user matched via cnm_student_mobile redirects to /parent
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $parentMobile, $testIp);
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $parentMobile, $testIp);
    $sendParent = $otpService->sendOtp($parentMobile, $testIp);
    $parentOtp = (string) $otpService->getLastTestOtp();
    $verifyParent = $otpService->verifyOtp($parentMobile, $parentOtp, '', $testIp);
    assertAuthPwa(!empty($verifyParent['ok']) && (int) $verifyParent['user_id'] === (int) $parentId && str_ends_with((string) $verifyParent['redirect_url'], '/parent'), 'OTP verify: parent user matched via cnm_student_mobile redirects to /parent');

    // Disabled user MUST fail closed with 403 even with valid OTP
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $disabledMobile, $testIp);
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $disabledMobile, $testIp);
    $sendDis = $otpService->sendOtp($disabledMobile, $testIp);
    $disOtp = (string) $otpService->getLastTestOtp();
    $verifyDis = $otpService->verifyOtp($disabledMobile, $disOtp, '', $testIp);
    assertAuthPwa($verifyDis['ok'] === false && $verifyDis['status'] === 403 && $verifyDis['code'] === 'account_disabled', 'OTP fail-closed: disabled account blocked with HTTP 403');

    // Anti-enumeration on unregistered mobile
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $unregMobile, $testIp);
    $unregRes = $otpService->sendOtp($unregMobile, $testIp);
    assertAuthPwa(!empty($unregRes['ok']) && $unregRes['message'] === $sendRes['message'], 'OTP anti-enumeration: unregistered mobile receives identical uniform message');

    wp_set_current_user(0);

    // ------------------------------------------------------------------
    // SECTION 4: GoogleOAuthService (PKCE S256, State Nonce, Fail-Closed)
    // ------------------------------------------------------------------
    echo "\n--- Section 4: GoogleOAuthService (PKCE S256) ---\n";

    $unconfGoogle = new GoogleOAuthService('', '');
    assertAuthPwa($unconfGoogle->isConfigured() === false, 'Google OAuth: unconfigured instance reports isConfigured() === false');
    $unconfUrl = $unconfGoogle->buildAuthorizationUrl();
    assertAuthPwa($unconfUrl['ok'] === false && $unconfUrl['code'] === 'google_oauth_unconfigured', 'Google OAuth: unconfigured buildAuthorizationUrl fails closed');
    $unconfCb = $unconfGoogle->handleCallback('abc', 'xyz');
    assertAuthPwa($unconfCb['ok'] === false && $unconfCb['code'] === 'google_oauth_unconfigured', 'Google OAuth: unconfigured handleCallback fails closed');

    $confGoogle = new GoogleOAuthService('test-client-id.apps.googleusercontent.com', 'test-client-secret', home_url('/auth/google/callback'));
    assertAuthPwa($confGoogle->isConfigured() === true, 'Google OAuth: configured instance reports isConfigured() === true');

    $authStart = $confGoogle->buildAuthorizationUrl(home_url('/dashboard#today'));
    assertAuthPwa(!empty($authStart['ok']) && !empty($authStart['url']) && !empty($authStart['state']), 'Google OAuth: buildAuthorizationUrl generates URL + cryptographic state');
    $authUrlStr = (string) $authStart['url'];
    assertAuthPwa(
        strpos($authUrlStr, 'code_challenge_method=S256') !== false
        && strpos($authUrlStr, 'code_challenge=') !== false
        && strpos($authUrlStr, 'response_type=code') !== false,
        'Google OAuth: Authorization URL contains RFC 7636 PKCE S256 challenge & response_type=code'
    );

    // Invalid state rejected
    $badState = $confGoogle->handleCallback('fake_code', 'tampered_state_nonce');
    assertAuthPwa($badState['ok'] === false && $badState['code'] === 'google_oauth_invalid_state', 'Google OAuth: tampered/unknown state nonce rejected');

    // Denial error rejected
    $denied = $confGoogle->handleCallback('', '', 'access_denied');
    assertAuthPwa($denied['ok'] === false && $denied['code'] === 'google_oauth_denied', 'Google OAuth: error=access_denied handled cleanly');

    // Mock HTTP client verifying PKCE code_verifier is transmitted in token exchange
    $capturedVerifier = '';
    $makeMockClient = static function (string $email, bool $verified) use (&$capturedVerifier): callable {
        return static function (string $method, string $url, array $args) use ($email, $verified, &$capturedVerifier): array {
            if (strpos($url, 'oauth2.googleapis.com/token') !== false) {
                $capturedVerifier = (string) ($args['body']['code_verifier'] ?? '');
                return ['status' => 200, 'body' => ['access_token' => 'mock_google_access_token_xyz']];
            }
            if (strpos($url, 'openidconnect.googleapis.com/v1/userinfo') !== false) {
                return ['status' => 200, 'body' => [
                    'sub'            => 'google-sub-123456',
                    'email'          => $email,
                    'email_verified' => $verified,
                ]];
            }
            return ['status' => 404, 'body' => []];
        };
    };

    // Unverified Google email rejected
    $startUnverified = $confGoogle->buildAuthorizationUrl();
    $resUnverified = $confGoogle->handleCallback('auth_code_1', (string) $startUnverified['state'], '', $makeMockClient($studentEmail, false));
    assertAuthPwa($resUnverified['ok'] === false && $resUnverified['code'] === 'google_email_unverified', 'Google OAuth: unverified Google email fails closed');

    // Disabled user rejected fail-closed
    $startDisabled = $confGoogle->buildAuthorizationUrl();
    $resDisabled = $confGoogle->handleCallback('auth_code_2', (string) $startDisabled['state'], '', $makeMockClient($disabledEmail, true));
    assertAuthPwa($resDisabled['ok'] === false && $resDisabled['code'] === 'account_disabled', 'Google OAuth: disabled account blocked fail-closed');

    // Valid verified Google callback signs in student & verifies PKCE S256 match
    $resValid = $confGoogle->handleCallback('auth_code_3', (string) $authStart['state'], '', $makeMockClient($studentEmail, true));
    assertAuthPwa(!empty($resValid['ok']) && (int) $resValid['user_id'] === (int) $studentId, 'Google OAuth: verified email signs in linked student');
    assertAuthPwa(
        $capturedVerifier !== '' && GoogleOAuthService::deriveCodeChallenge($capturedVerifier) === (string) $authStart['code_challenge'],
        'Google OAuth: PKCE S256 code_verifier matches initial code_challenge'
    );
    assertAuthPwa(get_user_meta($studentId, 'cnm_google_sub', true) === 'google-sub-123456', 'Google OAuth: persists cnm_google_sub metadata');

    // Replay of consumed state rejected
    $resReplay = $confGoogle->handleCallback('auth_code_3', (string) $authStart['state'], '', $makeMockClient($studentEmail, true));
    assertAuthPwa($resReplay['ok'] === false && $resReplay['code'] === 'google_oauth_invalid_state', 'Google OAuth: single-use state nonce prevents replay');

    wp_set_current_user(0);

    // ------------------------------------------------------------------
    // SECTION 5: Hardened AuthController (Passwords, Anti-Enum, REST CSRF, Sessions)
    // ------------------------------------------------------------------
    echo "\n--- Section 5: Hardened AuthController ---\n";

    assertAuthPwa(AuthController::validatePasswordStrength('') !== null, 'Password validation: rejects empty string');
    assertAuthPwa(AuthController::validatePasswordStrength('        ') !== null, 'Password validation: rejects whitespace-only string');
    assertAuthPwa(AuthController::validatePasswordStrength('Short1!') !== null, 'Password validation: rejects < 8 chars');
    assertAuthPwa(AuthController::validatePasswordStrength(str_repeat('A', 129)) !== null, 'Password validation: rejects > 128 chars');
    assertAuthPwa(AuthController::validatePasswordStrength('12345678') !== null, 'Password validation: rejects weak password 12345678');
    assertAuthPwa(AuthController::validatePasswordStrength('password') !== null, 'Password validation: rejects weak password "password"');
    assertAuthPwa(AuthController::validatePasswordStrength('aaaaaaaa') !== null, 'Password validation: rejects single-character repeat');
    assertAuthPwa(AuthController::validatePasswordStrength('CnmPrep#2027!') === null, 'Password validation: accepts strong password');

    assertAuthPwa(AuthController::UNIFORM_LOGIN_ERROR === 'Invalid email or password. Please try again.', 'Anti-enumeration: exact uniform login error copy');
    assertAuthPwa(AuthController::UNIFORM_FORGOT_PASSWORD_SUCCESS === 'If an account exists for that email, a password reset link has been sent.', 'Anti-enumeration: exact uniform forgot-password copy');

    $assetsMgr = new AssetManager(plugins_url('assets', $pluginDir . '/cnm-dashboard.php'));
    $authMgr = new AuthenticationManager();
    $authzSvc = new AuthorizationService($authMgr);
    $authCtl = new AuthController(new View($pluginDir . '/templates'), $assetsMgr, $authMgr, $authzSvc, $otpLimiter, $otpService, $confGoogle);

    // OTP REST CSRF enforcement
    $badNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/auth/otp/send');
    $badNonceReq->set_param('mobile', $studentMobile);
    $badNonceRes = $authCtl->sendOtpRest($badNonceReq);
    assertAuthPwa(is_wp_error($badNonceRes) && (int) ($badNonceRes->get_error_data()['status'] ?? 0) === 403, 'OTP REST CSRF: missing nonce rejected with 403');

    $prevSecFetch = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    $crossSiteReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/auth/otp/send');
    $crossSiteReq->set_param('mobile', $studentMobile);
    $crossSiteReq->set_param('nonce', wp_create_nonce('cnm_otp_auth'));
    $crossSiteRes = $authCtl->sendOtpRest($crossSiteReq);
    assertAuthPwa(is_wp_error($crossSiteRes) && (int) ($crossSiteRes->get_error_data()['status'] ?? 0) === 403, 'OTP REST CSRF: Sec-Fetch-Site: cross-site rejected with 403');
    if ($prevSecFetch === null) {
        unset($_SERVER['HTTP_SEC_FETCH_SITE']);
    } else {
        $_SERVER['HTTP_SEC_FETCH_SITE'] = $prevSecFetch;
    }

    // Valid OTP REST send with nonce
    $otpService->clearForMobile($studentMobile);
    $otpLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $studentMobile);
    $goodNonceReq = new WP_REST_Request('POST', '/cnm-dashboard/v1/auth/otp/send');
    $goodNonceReq->set_param('mobile', $studentMobile);
    $goodNonceReq->set_header('X-CNM-OTP-Nonce', wp_create_nonce('cnm_otp_auth'));
    $goodNonceRes = $authCtl->sendOtpRest($goodNonceReq);
    assertAuthPwa($goodNonceRes instanceof WP_REST_Response && $goodNonceRes->get_status() === 200, 'OTP REST: valid nonce send succeeds with HTTP 200');

    // Session revocation check on WP_Session_Tokens::destroy_others()
    $sessionMgr = WP_Session_Tokens::get_instance((int) $studentId);
    $tokA = $sessionMgr->create(time() + 3600);
    $tokB = $sessionMgr->create(time() + 3600);
    assertAuthPwa(count($sessionMgr->get_all()) >= 2, 'Session revocation setup: created 2 active sessions');
    $sessionMgr->destroy_others($tokA);
    assertAuthPwa($sessionMgr->verify($tokA) === true && $sessionMgr->verify($tokB) === false, 'Session revocation: destroy_others() keeps current session and revokes others');
    $sessionMgr->destroy_all();

    // Unsigned GET /logout renders confirmation form instead of silently logging out
    wp_set_current_user($studentId);
    $_SERVER['REQUEST_METHOD'] = 'GET';
    unset($_GET['_wpnonce'], $_GET['cnm_logout_nonce']);
    ob_start();
    $authCtl->logout();
    $logoutConfirmHtml = (string) ob_get_clean();
    assertAuthPwa(strpos($logoutConfirmHtml, 'name="cnm_logout_nonce"') !== false && strpos($logoutConfirmHtml, 'method="POST"') !== false, 'Logout CSRF: unsigned GET /logout renders POST confirmation form with nonce');
    assertAuthPwa(get_current_user_id() === (int) $studentId, 'Logout CSRF: unsigned GET /logout does NOT silently terminate session');
    wp_set_current_user(0);

    // ------------------------------------------------------------------
    // SECTION 6: Login Template Accessibility, Light Mode & Zero Native Dialogs
    // ------------------------------------------------------------------
    echo "\n--- Section 6: Login Template Accessibility & Guardrails ---\n";

    $loginTpl = (string) file_get_contents($pluginDir . '/templates/auth/login.php');
    assertAuthPwa(strpos($loginTpl, 'role="tablist"') !== false && strpos($loginTpl, 'id="tab-auth-password"') !== false && strpos($loginTpl, 'id="tab-auth-otp"') !== false, 'Login UI: accessible Password | Mobile OTP segmented tablist present');
    assertAuthPwa(strpos($loginTpl, '<label for="otp-mobile"') !== false && strpos($loginTpl, 'autocomplete="tel"') !== false, 'Login UI: labeled #otp-mobile input with autocomplete="tel"');
    assertAuthPwa(strpos($loginTpl, '<label for="otp-code"') !== false && strpos($loginTpl, 'autocomplete="one-time-code"') !== false, 'Login UI: labeled #otp-code input with autocomplete="one-time-code"');
    assertAuthPwa(strpos($loginTpl, 'Continue with Google') !== false && strpos($loginTpl, 'Google Sign-In coming soon in production') !== false, 'Login UI: Continue with Google button + honest unconfigured badge');
    assertAuthPwa(strpos($loginTpl, 'html[data-cnm-theme="light"]') !== false, 'Login UI: Daylight Light Mode high-contrast overrides included');
    assertAuthPwa(!preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $loginTpl), 'Login UI: zero native alert/confirm/prompt dialogs');

    // ------------------------------------------------------------------
    // SECTION 7: PWA Manifest, Service Worker, Icons, Offline JS & Shells
    // ------------------------------------------------------------------
    echo "\n--- Section 7: PWA Manifest, Service Worker, Offline Banner & Shells ---\n";

    $icon192Path = $pluginDir . '/assets/icons/cnm-icon-192.svg';
    $icon512Path = $pluginDir . '/assets/icons/cnm-icon-512.svg';
    assertAuthPwa(is_file($icon192Path) && strpos((string) file_get_contents($icon192Path), '<svg') !== false, 'PWA icon: bundled cnm-icon-192.svg exists and is valid SVG');
    assertAuthPwa(is_file($icon512Path) && strpos((string) file_get_contents($icon512Path), '<svg') !== false, 'PWA icon: bundled cnm-icon-512.svg exists and is valid SVG');

    $pwaCtl = new PwaController($pluginDir . '/cnm-dashboard.php', '1.0.0');
    $manifest = $pwaCtl->buildManifestPayload();
    assertAuthPwa(($manifest['name'] ?? '') === 'CNM Exam Prep', 'PWA manifest: name = "CNM Exam Prep"');
    assertAuthPwa(($manifest['display'] ?? '') === 'standalone', 'PWA manifest: display = "standalone"');
    assertAuthPwa(($manifest['theme_color'] ?? '') === '#070E1B' && ($manifest['background_color'] ?? '') === '#070E1B', 'PWA manifest: theme_color & background_color = "#070E1B"');
    assertAuthPwa(($manifest['start_url'] ?? '') === '/dashboard', 'PWA manifest: start_url = "/dashboard"');
    assertAuthPwa(is_array($manifest['icons'] ?? null) && count($manifest['icons']) === 2, 'PWA manifest: declares both 192x192 & 512x512 icons');

    $swScript = $pwaCtl->buildServiceWorkerScript();
    assertAuthPwa(strpos($swScript, "'/wp-json/'") !== false && strpos($swScript, "'/checkout'") !== false && strpos($swScript, "'/login'") !== false && strpos($swScript, "'/admin'") !== false, 'PWA SW: strictly excludes /wp-json/, /checkout, /login, and /admin from cache');
    assertAuthPwa(strpos($swScript, 'caches.open') !== false && strpos($swScript, "request.mode === 'navigate'") !== false && strpos($swScript, 'You are currently offline') !== false, 'PWA SW: implements stale-while-revalidate for static assets & offline navigation fallback');

    $offlineJs = (string) file_get_contents($pluginDir . '/assets/js/cnm-offline-pwa.js');
    assertAuthPwa(strpos($offlineJs, '/cnm-sw.js') !== false && strpos($offlineJs, 'cnmOfflineStatusBanner') !== false, 'Offline JS: registers /cnm-sw.js and renders #cnmOfflineStatusBanner');
    assertAuthPwa(strpos($offlineJs, "addEventListener('offline'") !== false && strpos($offlineJs, "addEventListener('online'") !== false, 'Offline JS: listens to window offline & online events');
    assertAuthPwa(strpos($offlineJs, "setAttribute('role', 'status')") !== false && strpos($offlineJs, "setAttribute('aria-live', 'polite')") !== false, 'Offline JS: sets role="status" and aria-live="polite"');
    assertAuthPwa(strpos($offlineJs, 'innerHTML') === false && !preg_match('/\b(?:alert|confirm|prompt)\s*\(/', $offlineJs), 'Offline JS: zero innerHTML sinks & zero native dialogs');

    foreach ([
        'templates/layouts/dashboard.php',
        'templates/layouts/student-shell.php',
        'templates/components/refocus-sidebar.php',
    ] as $shellRel) {
        $shellContent = (string) file_get_contents($pluginDir . '/' . $shellRel);
        assertAuthPwa(
            strpos($shellContent, '/manifest.webmanifest') !== false
            && strpos($shellContent, 'name="theme-color" content="#070E1B"') !== false
            && strpos($shellContent, 'cnm-offline-pwa.js') !== false,
            "Shell wiring: {$shellRel} includes manifest, theme-color & cnm-offline-pwa.js"
        );
    }

    // Verify routes/auth-pwa.php registers all 6 expected routes on Router
    $probeRouter = new class extends Router {
        public array $capturedWeb = [];
        public array $capturedPost = [];
        public function web(string $uri, $action, array $middleware = []): void {
            $this->capturedWeb[$uri] = $action;
        }
        public function post(string $uri, $action): void {
            $this->capturedPost[$uri] = $action;
        }
    };
    $router = $probeRouter;
    include $pluginDir . '/routes/auth-pwa.php';
    assertAuthPwa(isset($probeRouter->capturedWeb['/manifest.webmanifest']), 'Route: GET /manifest.webmanifest registered');
    assertAuthPwa(isset($probeRouter->capturedWeb['/cnm-sw.js']), 'Route: GET /cnm-sw.js registered');
    assertAuthPwa(isset($probeRouter->capturedWeb['/auth/google/start']), 'Route: GET /auth/google/start registered');
    assertAuthPwa(isset($probeRouter->capturedWeb['/auth/google/callback']), 'Route: GET /auth/google/callback registered');
    assertAuthPwa(isset($probeRouter->capturedPost['/auth/otp/send']), 'Route: POST /auth/otp/send registered');
    assertAuthPwa(isset($probeRouter->capturedPost['/auth/otp/verify']), 'Route: POST /auth/otp/verify registered');

} finally {
    // ------------------------------------------------------------------
    // SECTION 8: Cleanup All Disposable Users & Transients
    // ------------------------------------------------------------------
    echo "\n--- Section 8: Cleanup & Post-Test Academic Invariants ---\n";
    wp_set_current_user(0);
    AuthRateLimiter::setTestBypass(false);

    $cleanupLimiter = new AuthRateLimiter();
    $cleanupOtp = new MobileOtpAuthService($cleanupLimiter);
    foreach ([$studentMobile, $parentMobile, $disabledMobile, $unregMobile] as $m) {
        $cleanupOtp->clearForMobile($m);
        $cleanupLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $m, $testIp);
        $cleanupLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $m, $testIp);
        $cleanupLimiter->clear(AuthRateLimiter::ACTION_OTP_SEND, $m);
        $cleanupLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $m);
    }

    foreach ($createdUserIds as $uid) {
        if ($uid > 0 && get_userdata($uid)) {
            wp_delete_user($uid);
        }
    }

    auditProtectedAcademicInvariants('Post-Test');
}

echo "\n========================================================================\n";
echo "SUMMARY: Passed={$passed}, Failed={$failed}\n";
echo "========================================================================\n";

exit($failed === 0 ? 0 : 1);
