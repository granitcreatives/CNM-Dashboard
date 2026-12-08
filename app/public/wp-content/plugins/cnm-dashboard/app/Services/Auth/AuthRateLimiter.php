<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Auth;

/**
 * Sliding-Window Auth Rate Limiter
 *
 * Transient-backed sliding-window throttle keyed by action + SHA-256(IP) and/or
 * normalized identifier (email / mobile). Protects auth flows against credential
 * stuffing, account enumeration bursts, and SMS/email flooding.
 */
class AuthRateLimiter
{
    public const ACTION_LOGIN              = 'login';
    public const ACTION_FORGOT_PASSWORD    = 'forgot_password';
    public const ACTION_OTP_SEND           = 'otp_send';
    public const ACTION_OTP_VERIFY         = 'otp_verify';
    public const ACTION_SIGNUP             = 'signup';
    public const ACTION_PARENT_LINK_CHILD  = 'parent_link_child';

    /**
     * Default action throttle policies (max attempts per rolling window in seconds).
     *
     * @var array<string, array{max: int, window: int}>
     */
    protected const DEFAULT_POLICIES = [
        self::ACTION_LOGIN             => ['max' => 10, 'window' => 900],
        self::ACTION_FORGOT_PASSWORD   => ['max' => 5,  'window' => 900],
        self::ACTION_OTP_SEND          => ['max' => 5,  'window' => 900],
        self::ACTION_OTP_VERIFY        => ['max' => 8,  'window' => 900],
        self::ACTION_SIGNUP            => ['max' => 8,  'window' => 900],
        self::ACTION_PARENT_LINK_CHILD => ['max' => 8,  'window' => 900],
    ];

    /**
     * Explicit opt-in CLI-only test bypass flag. NEVER honored on live HTTP requests.
     */
    private static bool $cliTestBypass = false;

    /**
     * Injectable clock for deterministic unit testing.
     *
     * @var callable|null
     */
    protected $clock = null;

    /**
     * @param callable|null $clock Optional callable returning current Unix timestamp (int).
     */
    public function __construct(?callable $clock = null)
    {
        $this->clock = $clock;
    }

    /**
     * Enable or disable rate-limit bypass exclusively for automated PHP CLI tests.
     * Has zero effect on live web/HTTP requests (PHP_SAPI !== 'cli').
     */
    public static function setTestBypass(bool $bypass): void
    {
        if (PHP_SAPI !== 'cli') {
            self::$cliTestBypass = false;
            return;
        }
        self::$cliTestBypass = $bypass;
    }

    /**
     * Check whether CLI test bypass is actively enabled.
     */
    public static function isTestBypassed(): bool
    {
        return PHP_SAPI === 'cli' && self::$cliTestBypass === true;
    }

    /**
     * Resolve policy [max, window] for an auth action.
     *
     * @return array{max: int, window: int}
     */
    public function getPolicy(string $action, ?int $maxAttempts = null, ?int $windowSeconds = null): array
    {
        $normalized = strtolower(trim($action));
        $base = self::DEFAULT_POLICIES[$normalized] ?? ['max' => 10, 'window' => 900];

        return [
            'max'    => $maxAttempts !== null ? max(1, $maxAttempts) : $base['max'],
            'window' => $windowSeconds !== null ? max(1, $windowSeconds) : $base['window'],
        ];
    }

    /**
     * Check whether the action is allowed and record this attempt if permitted.
     *
     * Evaluates both the IP bucket and (when provided) the identifier bucket so neither
     * IP-rotation against a single target nor multi-target spraying from one IP can bypass limits.
     *
     * @return array{
     *     allowed: bool,
     *     remaining: int,
     *     retry_after: int,
     *     limit: int,
     *     window: int,
     *     count: int
     * }
     */
    public function checkAndRecord(
        string $action,
        string $identifier = '',
        ?string $ip = null,
        ?int $maxAttempts = null,
        ?int $windowSeconds = null
    ): array {
        $policy = $this->getPolicy($action, $maxAttempts, $windowSeconds);
        $max = $policy['max'];
        $window = $policy['window'];

        if (self::isTestBypassed()) {
            return [
                'allowed'     => true,
                'remaining'   => $max,
                'retry_after' => 0,
                'limit'       => $max,
                'window'      => $window,
                'count'       => 0,
            ];
        }

        $now = $this->now();
        $keys = $this->resolveBucketKeys($action, $identifier, $ip);

        $bucketStates = [];
        $blockedRetryAfter = 0;
        $highestCount = 0;

        foreach ($keys as $bucketKey) {
            $timestamps = $this->readPrunedWindow($bucketKey, $now, $window);
            $count = count($timestamps);
            $highestCount = max($highestCount, $count);
            $bucketStates[$bucketKey] = $timestamps;

            if ($count >= $max) {
                $oldest = (int) $timestamps[0];
                $retry = max(1, ($oldest + $window) - $now);
                $blockedRetryAfter = max($blockedRetryAfter, $retry);
            }
        }

        if ($blockedRetryAfter > 0) {
            return [
                'allowed'     => false,
                'remaining'   => 0,
                'retry_after' => $blockedRetryAfter,
                'limit'       => $max,
                'window'      => $window,
                'count'       => $highestCount,
            ];
        }

        $minRemaining = $max;
        $newHighestCount = 0;

        foreach ($bucketStates as $bucketKey => $timestamps) {
            $timestamps[] = $now;
            $this->writeWindow($bucketKey, $timestamps, $window);
            $newCount = count($timestamps);
            $newHighestCount = max($newHighestCount, $newCount);
            $minRemaining = min($minRemaining, max(0, $max - $newCount));
        }

        return [
            'allowed'     => true,
            'remaining'   => $minRemaining,
            'retry_after' => 0,
            'limit'       => $max,
            'window'      => $window,
            'count'       => $newHighestCount,
        ];
    }

    /**
     * Return remaining attempts without recording a new hit.
     */
    public function remainingAttempts(
        string $action,
        string $identifier = '',
        ?string $ip = null,
        ?int $maxAttempts = null,
        ?int $windowSeconds = null
    ): int {
        $policy = $this->getPolicy($action, $maxAttempts, $windowSeconds);
        if (self::isTestBypassed()) {
            return $policy['max'];
        }

        $now = $this->now();
        $keys = $this->resolveBucketKeys($action, $identifier, $ip);
        $minRemaining = $policy['max'];

        foreach ($keys as $bucketKey) {
            $timestamps = $this->readPrunedWindow($bucketKey, $now, $policy['window']);
            $minRemaining = min($minRemaining, max(0, $policy['max'] - count($timestamps)));
        }

        return $minRemaining;
    }

    /**
     * Return seconds until the next attempt will be allowed (0 if currently permitted).
     */
    public function retryAfterSeconds(
        string $action,
        string $identifier = '',
        ?string $ip = null,
        ?int $maxAttempts = null,
        ?int $windowSeconds = null
    ): int {
        $policy = $this->getPolicy($action, $maxAttempts, $windowSeconds);
        if (self::isTestBypassed()) {
            return 0;
        }

        $now = $this->now();
        $keys = $this->resolveBucketKeys($action, $identifier, $ip);
        $retryAfter = 0;

        foreach ($keys as $bucketKey) {
            $timestamps = $this->readPrunedWindow($bucketKey, $now, $policy['window']);
            if (count($timestamps) >= $policy['max']) {
                $oldest = (int) $timestamps[0];
                $retryAfter = max($retryAfter, max(1, ($oldest + $policy['window']) - $now));
            }
        }

        return $retryAfter;
    }

    /**
     * Clear stored sliding-window buckets for an action (+ optional identifier / IP).
     */
    public function clear(string $action, string $identifier = '', ?string $ip = null): void
    {
        $keys = $this->resolveBucketKeys($action, $identifier, $ip);
        foreach ($keys as $bucketKey) {
            delete_transient($bucketKey);
        }
    }

    /**
     * Resolve the client IP address safely without trusting spoofable headers unless explicitly configured.
     */
    public function getClientIp(): string
    {
        $candidate = '';

        if (defined('CNM_TRUST_PROXY_HEADERS') && CNM_TRUST_PROXY_HEADERS) {
            foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $header) {
                if (!empty($_SERVER[$header]) && is_string($_SERVER[$header])) {
                    $first = trim(explode(',', $_SERVER[$header])[0]);
                    if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                        $candidate = $first;
                        break;
                    }
                }
            }
        }

        if ($candidate === '' && !empty($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) {
            $rawRemote = trim($_SERVER['REMOTE_ADDR']);
            if (filter_var($rawRemote, FILTER_VALIDATE_IP) !== false) {
                $candidate = $rawRemote;
            }
        }

        return $candidate !== '' ? $candidate : '127.0.0.1';
    }

    /**
     * Build transient keys for IP and optional normalized identifier.
     *
     * @return string[]
     */
    protected function resolveBucketKeys(string $action, string $identifier, ?string $ip): array
    {
        $normAction = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim($action))) ?: 'auth';
        $resolvedIp = ($ip !== null && trim($ip) !== '') ? trim($ip) : $this->getClientIp();

        $keys = [
            $this->buildTransientKey($normAction, 'ip', $resolvedIp),
        ];

        $normId = strtolower(trim($identifier));
        if ($normId !== '') {
            $keys[] = $this->buildTransientKey($normAction, 'id', $normId);
        }

        return $keys;
    }

    /**
     * Produce a bounded-length WordPress transient key using SHA-256 hashing.
     */
    protected function buildTransientKey(string $action, string $scope, string $subject): string
    {
        $subjectHash = hash('sha256', $scope . '|' . $subject);
        return 'cnm_rl_' . substr(hash('sha256', $action . '|' . $subjectHash), 0, 32);
    }

    /**
     * Read and prune timestamps falling outside the sliding window.
     *
     * @return int[]
     */
    protected function readPrunedWindow(string $bucketKey, int $now, int $window): array
    {
        $raw = get_transient($bucketKey);
        if (!is_array($raw)) {
            return [];
        }

        $cutoff = $now - $window;
        $pruned = [];
        foreach ($raw as $ts) {
            $tsInt = (int) $ts;
            if ($tsInt > $cutoff && $tsInt <= ($now + 5)) {
                $pruned[] = $tsInt;
            }
        }

        sort($pruned, SORT_NUMERIC);
        return $pruned;
    }

    /**
     * Persist sliding-window timestamps into a WordPress transient.
     *
     * @param int[] $timestamps
     */
    protected function writeWindow(string $bucketKey, array $timestamps, int $window): void
    {
        set_transient($bucketKey, array_values($timestamps), $window + 60);
    }

    /**
     * Return current Unix timestamp.
     */
    protected function now(): int
    {
        if (is_callable($this->clock)) {
            return (int) ($this->clock)();
        }
        return time();
    }
}
