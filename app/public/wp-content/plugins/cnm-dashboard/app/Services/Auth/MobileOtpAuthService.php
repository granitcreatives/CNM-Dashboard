<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Auth;

use WP_User;

/**
 * Mobile OTP Authentication Service (India 10-digit Mobile)
 *
 * Features:
 * - Indian 10-digit mobile normalization (+91 / 91 / 0 / 10-digit [6-9]\d{9}).
 * - Cryptographically random 6-digit OTP via random_int(100000, 999999).
 * - Salted HMAC-SHA256 hash stored in WordPress transient with 300s (5-min) TTL.
 * - Max 5 verification attempts per OTP and 60s resend cooldown.
 * - Sliding-window rate limiting via AuthRateLimiter (otp_send & otp_verify).
 * - Configurable SMS/WhatsApp provider (CNM_OTP_PROVIDER: msg91|twilio|whatsapp|staged),
 *   failing closed to staged mode locally and never exposing raw OTP in production responses.
 * - Account lookup across cnm_mobile_number / cnm_mobile / cnm_student_mobile / mobile
 *   with strict cnm_account_disabled fail-closed enforcement and role-based post-login redirect.
 */
class MobileOtpAuthService
{
    public const OTP_TTL_SECONDS         = 300;
    public const MAX_VERIFY_ATTEMPTS     = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;

    protected const SUPPORTED_PROVIDERS = ['msg91', 'twilio', 'whatsapp', 'staged'];

    protected const MOBILE_META_KEYS = [
        'cnm_mobile_number',
        'cnm_mobile',
        'cnm_student_mobile',
        'mobile',
    ];

    protected AuthRateLimiter $rateLimiter;

    /**
     * Injectable clock for deterministic unit testing.
     *
     * @var callable|null
     */
    protected $clock = null;

    /**
     * Last generated OTP captured ONLY in PHP CLI test environments (CNM_TESTING_ENV).
     * Never exposed over HTTP or in production.
     */
    protected ?string $lastCliTestOtp = null;

    public function __construct(?AuthRateLimiter $rateLimiter = null, ?callable $clock = null)
    {
        $this->rateLimiter = $rateLimiter ?? new AuthRateLimiter($clock);
        $this->clock = $clock;
    }

    /**
     * Normalize an Indian mobile input (+91, 91, 0091, leading 0, spaces/dashes) to 10 digits.
     * Returns null if invalid or placeholder.
     */
    public static function normalizeIndianMobile(string $raw): ?string
    {
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim($raw));
        if (!is_string($cleaned) || $cleaned === '') {
            return null;
        }

        if (str_starts_with($cleaned, '+91')) {
            $cleaned = substr($cleaned, 3);
        } elseif (str_starts_with($cleaned, '0091')) {
            $cleaned = substr($cleaned, 4);
        } elseif (strlen($cleaned) === 12 && str_starts_with($cleaned, '91')) {
            $cleaned = substr($cleaned, 2);
        } elseif (strlen($cleaned) === 11 && str_starts_with($cleaned, '0')) {
            $cleaned = substr($cleaned, 1);
        }

        if (!preg_match('/^[6-9]\d{9}$/', $cleaned)) {
            return null;
        }

        if (function_exists('cnm_is_valid_indian_mobile')) {
            if (!cnm_is_valid_indian_mobile($cleaned)) {
                return null;
            }
        } else {
            if (preg_match('/^(.)\1{9}$/', $cleaned)) {
                return null;
            }
            $placeholders = ['1234567890', '9876543210', '0987654321', '0123456789', '6789012345'];
            if (in_array($cleaned, $placeholders, true)) {
                return null;
            }
        }

        return $cleaned;
    }

    /**
     * Resolve configured OTP provider (msg91|twilio|whatsapp|staged), failing closed to staged.
     */
    public function getConfiguredProvider(): string
    {
        $raw = '';
        if (defined('CNM_OTP_PROVIDER') && is_string(CNM_OTP_PROVIDER)) {
            $raw = CNM_OTP_PROVIDER;
        } elseif (getenv('CNM_OTP_PROVIDER') !== false) {
            $raw = (string) getenv('CNM_OTP_PROVIDER');
        } elseif (function_exists('get_option')) {
            $raw = (string) get_option('cnm_otp_provider', 'staged');
        }

        $provider = strtolower(trim($raw));
        if (!in_array($provider, self::SUPPORTED_PROVIDERS, true)) {
            return 'staged';
        }

        if ($provider !== 'staged' && !$this->hasProviderCredentials($provider)) {
            return 'staged';
        }

        return $provider;
    }

    /**
     * Check whether the current runtime is a local or development environment.
     */
    public function isLocalOrDevEnvironment(): bool
    {
        if (defined('CNM_TESTING_ENV') && CNM_TESTING_ENV) {
            return true;
        }

        if (function_exists('wp_get_environment_type')) {
            $env = (string) wp_get_environment_type();
            if (in_array($env, ['local', 'development'], true)) {
                return true;
            }
        }

        $host = strtolower((string) (parse_url(home_url(), PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? '')));
        if ($host === 'localhost' || $host === '127.0.0.1' || str_ends_with($host, '.local')) {
            return true;
        }

        return false;
    }

    /**
     * CLI-test-only accessor for the last generated OTP (strictly null outside PHP CLI tests).
     */
    public function getLastTestOtp(): ?string
    {
        if (PHP_SAPI !== 'cli' || !defined('CNM_TESTING_ENV') || !CNM_TESTING_ENV) {
            return null;
        }
        return $this->lastCliTestOtp;
    }

    /**
     * Send a 6-digit OTP to a normalized Indian mobile number.
     *
     * @return array<string, mixed>
     */
    public function sendOtp(string $rawMobile, ?string $ip = null): array
    {
        $mobile = self::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_mobile',
                'message' => 'Please enter a valid 10-digit Indian mobile number (starting with 6–9).',
            ];
        }

        // Check resend cooldown BEFORE consuming a rate-limit token so accidental double-taps get clear guidance
        $cooldownRemaining = $this->getResendCooldownRemaining($mobile);
        if ($cooldownRemaining > 0) {
            return [
                'ok'               => false,
                'status'           => 429,
                'code'             => 'otp_cooldown',
                'retry_after'      => $cooldownRemaining,
                'cooldown_seconds' => $cooldownRemaining,
                'message'          => sprintf('Please wait %d seconds before requesting another OTP.', $cooldownRemaining),
            ];
        }

        // Sliding-window throttle on otp_send (5 / 15 min)
        $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_OTP_SEND, $mobile, $ip);
        if (!$rl['allowed']) {
            return [
                'ok'          => false,
                'status'      => 429,
                'code'        => 'rate_limited',
                'retry_after' => $rl['retry_after'],
                'message'     => sprintf('Too many OTP requests. Please wait %d seconds and try again.', $rl['retry_after']),
            ];
        }

        $provider = $this->getConfiguredProvider();
        $isLocal = $this->isLocalOrDevEnvironment();

        // Fail closed in non-local production if no live SMS/WhatsApp provider is configured
        if ($provider === 'staged' && !$isLocal) {
            error_log('CNM OTP: Production send blocked because CNM_OTP_PROVIDER is unconfigured (staged).');
            return [
                'ok'      => false,
                'status'  => 503,
                'code'    => 'otp_provider_unconfigured',
                'message' => 'Mobile OTP sign-in is temporarily unavailable. Please sign in with your email and password.',
            ];
        }

        $now = $this->now();
        $otp = sprintf('%06d', random_int(100000, 999999));

        if (PHP_SAPI === 'cli' && defined('CNM_TESTING_ENV') && CNM_TESTING_ENV) {
            $this->lastCliTestOtp = $otp;
        } else {
            $this->lastCliTestOtp = null;
        }

        $linkedUser = $this->findUserByMobile($mobile);

        // Store hashed OTP + cooldown regardless of whether account exists to prevent enumeration & replay
        $record = [
            'hash'       => $this->hashOtp($mobile, $otp),
            'created_at' => $now,
            'expires_at' => $now + self::OTP_TTL_SECONDS,
            'attempts'   => 0,
            'has_user'   => $linkedUser instanceof WP_User,
        ];

        set_transient($this->otpTransientKey($mobile), $record, self::OTP_TTL_SECONDS);
        set_transient($this->cooldownTransientKey($mobile), $now + self::RESEND_COOLDOWN_SECONDS, self::RESEND_COOLDOWN_SECONDS);

        $maskedMobile = '******' . substr($mobile, -4);

        if ($linkedUser instanceof WP_User) {
            $isDisabled = (bool) get_user_meta($linkedUser->ID, 'cnm_account_disabled', true);
            if (!$isDisabled) {
                $dispatch = $this->dispatchViaProvider($provider, $mobile, $otp, $maskedMobile);
                if (!$dispatch['ok']) {
                    // Clean up OTP so user can retry cleanly once provider recovers
                    delete_transient($this->otpTransientKey($mobile));
                    return [
                        'ok'      => false,
                        'status'  => 502,
                        'code'    => 'otp_delivery_failed',
                        'message' => 'We could not deliver your verification code right now. Please try again shortly or sign in with email.',
                    ];
                }
            } else {
                error_log("CNM OTP [{$provider}]: Suppressed external dispatch for disabled account ({$maskedMobile}).");
            }
        } else {
            error_log("CNM OTP [{$provider}]: No linked user for {$maskedMobile}; returning uniform anti-enumeration response.");
        }

        $response = [
            'ok'               => true,
            'status'           => 200,
            'message'          => 'If this mobile number is linked to a CNM account, a 6-digit OTP has been sent.',
            'expires_in'       => self::OTP_TTL_SECONDS,
            'cooldown_seconds' => self::RESEND_COOLDOWN_SECONDS,
            'masked_mobile'    => '+91 ' . $maskedMobile,
            'provider'         => $provider,
        ];

        if ($provider === 'staged' && $isLocal) {
            $response['staged'] = true;
        }

        return $response;
    }

    /**
     * Verify a 6-digit OTP for a normalized mobile without requiring an existing WP user
     * (reusable by Parent OTP signup flow). Single-use: deletes transient on match.
     *
     * @return array<string, mixed>
     */
    public function verifyOtpForSignup(string $rawMobile, string $rawOtp, ?string $ip = null): array
    {
        $mobile = self::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_mobile',
                'message' => 'Please enter a valid 10-digit Indian mobile number.',
            ];
        }

        $otp = preg_replace('/\s+/', '', trim($rawOtp));
        if (!is_string($otp) || !preg_match('/^\d{6}$/', $otp)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_otp_format',
                'message' => 'Please enter the 6-digit numeric OTP.',
            ];
        }

        $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_OTP_VERIFY, $mobile, $ip);
        if (!$rl['allowed']) {
            return [
                'ok'          => false,
                'status'      => 429,
                'code'        => 'rate_limited',
                'retry_after' => $rl['retry_after'],
                'message'     => sprintf('Too many verification attempts. Please wait %d seconds and try again.', $rl['retry_after']),
            ];
        }

        $key = $this->otpTransientKey($mobile);
        $record = get_transient($key);
        $now = $this->now();

        if (!is_array($record) || empty($record['hash']) || (int) ($record['expires_at'] ?? 0) < $now) {
            delete_transient($key);
            return [
                'ok'      => false,
                'status'  => 400,
                'code'    => 'otp_expired',
                'message' => 'Your OTP has expired or is invalid. Please request a new 6-digit code.',
            ];
        }

        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
            delete_transient($key);
            return [
                'ok'      => false,
                'status'  => 429,
                'code'    => 'otp_attempts_exceeded',
                'message' => 'Maximum OTP verification attempts reached. Please request a new code.',
            ];
        }

        if (!hash_equals((string) $record['hash'], $this->hashOtp($mobile, $otp))) {
            $attempts++;
            $remainingAttempts = max(0, self::MAX_VERIFY_ATTEMPTS - $attempts);
            if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
                delete_transient($key);
                return [
                    'ok'                 => false,
                    'status'             => 429,
                    'code'               => 'otp_attempts_exceeded',
                    'attempts_remaining' => 0,
                    'message'            => 'Maximum OTP verification attempts reached. Please request a new code.',
                ];
            }
            $record['attempts'] = $attempts;
            set_transient($key, $record, max(1, (int) $record['expires_at'] - $now));
            return [
                'ok'                 => false,
                'status'             => 401,
                'code'               => 'otp_invalid',
                'attempts_remaining' => $remainingAttempts,
                'message'            => sprintf('Incorrect OTP. You have %d attempt%s remaining.', $remainingAttempts, $remainingAttempts === 1 ? '' : 's'),
            ];
        }

        delete_transient($key);
        $this->rateLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $mobile, $ip);

        return [
            'ok'     => true,
            'status' => 200,
            'mobile' => $mobile,
        ];
    }

    /**
     * Verify a 6-digit OTP, check account status (fail-closed if disabled), sign in, and return redirect URL.
     *
     * @return array<string, mixed>
     */
    public function verifyOtp(string $rawMobile, string $rawOtp, string $redirectTo = '', ?string $ip = null): array
    {
        $mobile = self::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_mobile',
                'message' => 'Please enter a valid 10-digit Indian mobile number.',
            ];
        }

        $otp = preg_replace('/\s+/', '', trim($rawOtp));
        if (!is_string($otp) || !preg_match('/^\d{6}$/', $otp)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_otp_format',
                'message' => 'Please enter the 6-digit numeric OTP.',
            ];
        }

        // Sliding-window throttle on otp_verify (8 / 15 min)
        $rl = $this->rateLimiter->checkAndRecord(AuthRateLimiter::ACTION_OTP_VERIFY, $mobile, $ip);
        if (!$rl['allowed']) {
            return [
                'ok'          => false,
                'status'      => 429,
                'code'        => 'rate_limited',
                'retry_after' => $rl['retry_after'],
                'message'     => sprintf('Too many verification attempts. Please wait %d seconds and try again.', $rl['retry_after']),
            ];
        }

        $key = $this->otpTransientKey($mobile);
        $record = get_transient($key);
        $now = $this->now();

        if (!is_array($record) || empty($record['hash']) || (int) ($record['expires_at'] ?? 0) < $now) {
            delete_transient($key);
            return [
                'ok'      => false,
                'status'  => 400,
                'code'    => 'otp_expired',
                'message' => 'Your OTP has expired or is invalid. Please request a new 6-digit code.',
            ];
        }

        $attempts = (int) ($record['attempts'] ?? 0);
        if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
            delete_transient($key);
            return [
                'ok'      => false,
                'status'  => 429,
                'code'    => 'otp_attempts_exceeded',
                'message' => 'Maximum OTP verification attempts reached. Please request a new code.',
            ];
        }

        $expectedHash = (string) $record['hash'];
        $actualHash = $this->hashOtp($mobile, $otp);

        if (!hash_equals($expectedHash, $actualHash)) {
            $attempts++;
            $remainingAttempts = max(0, self::MAX_VERIFY_ATTEMPTS - $attempts);

            if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
                delete_transient($key);
                return [
                    'ok'                 => false,
                    'status'             => 429,
                    'code'               => 'otp_attempts_exceeded',
                    'attempts_remaining' => 0,
                    'message'            => 'Maximum OTP verification attempts reached. Please request a new code.',
                ];
            }

            $record['attempts'] = $attempts;
            $ttlRemaining = max(1, (int) $record['expires_at'] - $now);
            set_transient($key, $record, $ttlRemaining);

            return [
                'ok'                 => false,
                'status'             => 401,
                'code'               => 'otp_invalid',
                'attempts_remaining' => $remainingAttempts,
                'message'            => sprintf('Incorrect OTP. You have %d attempt%s remaining.', $remainingAttempts, $remainingAttempts === 1 ? '' : 's'),
            ];
        }

        // Single-use: invalidate OTP immediately upon match
        delete_transient($key);

        $user = $this->findUserByMobile($mobile);
        if (!$user instanceof WP_User) {
            return [
                'ok'      => false,
                'status'  => 401,
                'code'    => 'otp_account_not_found',
                'message' => 'We could not find an account linked to this mobile number. Please sign in with email or create an account.',
            ];
        }

        // Fail closed if account is disabled
        if (get_user_meta($user->ID, 'cnm_account_disabled', true)) {
            error_log('CNM OTP - Blocked login for disabled user ID: ' . $user->ID);
            return [
                'ok'      => false,
                'status'  => 403,
                'code'    => 'account_disabled',
                'message' => 'Your account has been disabled. Please contact the administrator.',
            ];
        }

        // Sign in user cleanly
        wp_set_current_user($user->ID);
        if (!headers_sent()) {
            wp_set_auth_cookie($user->ID, false, is_ssl());
        }
        do_action('wp_login', $user->user_login, $user);

        // Clear verification throttle on successful login
        $this->rateLimiter->clear(AuthRateLimiter::ACTION_OTP_VERIFY, $mobile, $ip);

        $redirectUrl = self::resolvePostLoginRedirect($user, $redirectTo);

        return [
            'ok'           => true,
            'status'       => 200,
            'user_id'      => (int) $user->ID,
            'redirect_url' => $redirectUrl,
            'message'      => 'Signed in successfully.',
        ];
    }

    /**
     * Find a WordPress user linked to the normalized 10-digit Indian mobile across canonical meta keys.
     */
    public function findUserByMobile(string $normalized10Digit): ?WP_User
    {
        $candidates = [
            $normalized10Digit,
            '+91' . $normalized10Digit,
            '91' . $normalized10Digit,
        ];

        foreach (self::MOBILE_META_KEYS as $metaKey) {
            $users = get_users([
                'meta_query' => [
                    [
                        'key'     => $metaKey,
                        'value'   => $candidates,
                        'compare' => 'IN',
                    ],
                ],
                'number' => 1,
            ]);

            if (!empty($users) && $users[0] instanceof WP_User) {
                return $users[0];
            }
        }

        return null;
    }

    /**
     * Resolve canonical role-based post-login destination URL.
     */
    public static function resolvePostLoginRedirect(WP_User $user, string $redirectTo = ''): string
    {
        $safeRedirect = $redirectTo !== '' ? wp_validate_redirect($redirectTo, '') : '';
        $roles = (array) $user->roles;

        if (in_array('administrator', $roles, true) || user_can($user, 'manage_options')) {
            return home_url('/admin');
        }
        if (in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true)) {
            return home_url('/parent');
        }
        if (!empty(array_intersect($roles, ['mentor', 'tutor', 'cnm_tutor', 'instructor']))) {
            return home_url('/admin/mentoring');
        }

        $completed = get_user_meta($user->ID, 'cnm_onboarding_completed', true);
        if (!$completed) {
            if ($safeRedirect !== '') {
                update_user_meta($user->ID, 'cnm_post_onboarding_redirect', $safeRedirect);
            }
            return home_url('/onboarding');
        }

        return $safeRedirect !== '' ? $safeRedirect : home_url('/dashboard');
    }

    /**
     * Clear OTP and resend cooldown transients for a mobile number (useful for tests/cleanup).
     */
    public function clearForMobile(string $rawMobile): void
    {
        $mobile = self::normalizeIndianMobile($rawMobile);
        if ($mobile === null) {
            return;
        }
        delete_transient($this->otpTransientKey($mobile));
        delete_transient($this->cooldownTransientKey($mobile));
    }

    /**
     * Return remaining resend cooldown seconds (0 if ready to send).
     */
    public function getResendCooldownRemaining(string $normalized10Digit): int
    {
        $until = (int) get_transient($this->cooldownTransientKey($normalized10Digit));
        if ($until <= 0) {
            return 0;
        }
        return max(0, $until - $this->now());
    }

    /**
     * Compute domain-bound salted HMAC-SHA256 hash of mobile + OTP.
     */
    protected function hashOtp(string $normalized10Digit, string $otp): string
    {
        $secret = function_exists('wp_salt') ? wp_salt('auth') : (defined('AUTH_KEY') ? (string) AUTH_KEY : 'cnm_otp_fallback_salt');
        return hash_hmac('sha256', 'cnm_otp_v1|' . $normalized10Digit . '|' . $otp, $secret);
    }

    /**
     * Check whether required credentials exist for a live SMS/WhatsApp provider.
     */
    protected function hasProviderCredentials(string $provider): bool
    {
        return match ($provider) {
            'msg91'    => $this->envOrConst('CNM_MSG91_AUTH_KEY') !== '' && $this->envOrConst('CNM_MSG91_TEMPLATE_ID') !== '',
            'twilio'   => $this->envOrConst('CNM_TWILIO_ACCOUNT_SID') !== '' && $this->envOrConst('CNM_TWILIO_AUTH_TOKEN') !== '' && $this->envOrConst('CNM_TWILIO_FROM') !== '',
            'whatsapp' => $this->envOrConst('CNM_WHATSAPP_ACCESS_TOKEN') !== '' && $this->envOrConst('CNM_WHATSAPP_PHONE_NUMBER_ID') !== '',
            default    => false,
        };
    }

    /**
     * Dispatch OTP via configured provider (never exposing raw OTP in error responses).
     *
     * @return array{ok: bool, provider: string}
     */
    protected function dispatchViaProvider(string $provider, string $mobile, string $otp, string $maskedMobile): array
    {
        if ($provider === 'staged') {
            error_log(sprintf('CNM OTP [staged]: Delivery metadata logged for %s (TTL=%ds).', $maskedMobile, self::OTP_TTL_SECONDS));
            return ['ok' => true, 'provider' => 'staged'];
        }

        try {
            if ($provider === 'msg91') {
                $response = wp_remote_post('https://control.msg91.com/api/v5/otp', [
                    'timeout' => 10,
                    'headers' => [
                        'authkey'      => $this->envOrConst('CNM_MSG91_AUTH_KEY'),
                        'Content-Type' => 'application/json',
                    ],
                    'body' => wp_json_encode([
                        'template_id' => $this->envOrConst('CNM_MSG91_TEMPLATE_ID'),
                        'mobile'      => '91' . $mobile,
                        'otp'         => $otp,
                    ]),
                ]);
                return $this->evaluateHttpDispatch($provider, $response, $maskedMobile);
            }

            if ($provider === 'twilio') {
                $sid = $this->envOrConst('CNM_TWILIO_ACCOUNT_SID');
                $token = $this->envOrConst('CNM_TWILIO_AUTH_TOKEN');
                $from = $this->envOrConst('CNM_TWILIO_FROM');
                $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
                $response = wp_remote_post($url, [
                    'timeout' => 10,
                    'headers' => [
                        'Authorization' => 'Basic ' . base64_encode($sid . ':' . $token),
                    ],
                    'body' => [
                        'From' => $from,
                        'To'   => '+91' . $mobile,
                        'Body' => "Your CNM Student Portal OTP is {$otp}. Valid for 5 minutes. Do not share this code.",
                    ],
                ]);
                return $this->evaluateHttpDispatch($provider, $response, $maskedMobile);
            }

            if ($provider === 'whatsapp') {
                $token = $this->envOrConst('CNM_WHATSAPP_ACCESS_TOKEN');
                $phoneNumberId = $this->envOrConst('CNM_WHATSAPP_PHONE_NUMBER_ID');
                $templateName = $this->envOrConst('CNM_WHATSAPP_OTP_TEMPLATE') ?: 'cnm_auth_otp';
                $url = 'https://graph.facebook.com/v20.0/' . rawurlencode($phoneNumberId) . '/messages';
                $response = wp_remote_post($url, [
                    'timeout' => 10,
                    'headers' => [
                        'Authorization' => 'Bearer ' . $token,
                        'Content-Type'  => 'application/json',
                    ],
                    'body' => wp_json_encode([
                        'messaging_product' => 'whatsapp',
                        'to'                => '91' . $mobile,
                        'type'              => 'template',
                        'template'          => [
                            'name'       => $templateName,
                            'language'   => ['code' => 'en'],
                            'components' => [
                                [
                                    'type'       => 'body',
                                    'parameters' => [
                                        ['type' => 'text', 'text' => $otp],
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ]);
                return $this->evaluateHttpDispatch($provider, $response, $maskedMobile);
            }
        } catch (\Throwable $e) {
            error_log(sprintf('CNM OTP [%s]: Exception dispatching to %s: %s', $provider, $maskedMobile, $e->getMessage()));
            return ['ok' => false, 'provider' => $provider];
        }

        return ['ok' => false, 'provider' => $provider];
    }

    /**
     * Evaluate WordPress HTTP API response without leaking credentials or OTP payloads.
     *
     * @param mixed $response
     * @return array{ok: bool, provider: string}
     */
    protected function evaluateHttpDispatch(string $provider, $response, string $maskedMobile): array
    {
        if (is_wp_error($response)) {
            error_log(sprintf('CNM OTP [%s]: HTTP error for %s (%s).', $provider, $maskedMobile, $response->get_error_code()));
            return ['ok' => false, 'provider' => $provider];
        }

        $statusCode = (int) wp_remote_retrieve_response_code($response);
        if ($statusCode < 200 || $statusCode >= 300) {
            error_log(sprintf('CNM OTP [%s]: Non-2xx status %d for %s.', $provider, $statusCode, $maskedMobile));
            return ['ok' => false, 'provider' => $provider];
        }

        error_log(sprintf('CNM OTP [%s]: Dispatched successfully to %s (HTTP %d).', $provider, $maskedMobile, $statusCode));
        return ['ok' => true, 'provider' => $provider];
    }

    protected function envOrConst(string $name): string
    {
        if (defined($name)) {
            $val = constant($name);
            return is_scalar($val) ? trim((string) $val) : '';
        }
        $env = getenv($name);
        return $env !== false ? trim((string) $env) : '';
    }

    protected function otpTransientKey(string $normalized10Digit): string
    {
        return 'cnm_otp_' . substr(hash('sha256', 'otp|' . $normalized10Digit), 0, 32);
    }

    protected function cooldownTransientKey(string $normalized10Digit): string
    {
        return 'cnm_otp_cd_' . substr(hash('sha256', 'cd|' . $normalized10Digit), 0, 29);
    }

    protected function now(): int
    {
        if (is_callable($this->clock)) {
            return (int) ($this->clock)();
        }
        return time();
    }
}
