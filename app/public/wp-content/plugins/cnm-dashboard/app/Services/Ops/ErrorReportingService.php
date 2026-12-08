<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use Throwable;

/**
 * Sentry-Compatible Error Reporting & Breadcrumb Diagnostics Service.
 *
 * - Reads `CNM_SENTRY_DSN` (constant or env var) without ever leaking DSN keys/secrets.
 * - Maintains bounded per-request structured breadcrumbs and sanitizes all context payloads.
 * - Persists diagnostic snapshots locally to `wp_cnm_error_logs` when DB is available.
 * - Dispatches non-blocking Sentry Store payloads when a valid non-placeholder DSN is configured.
 */
class ErrorReportingService
{
    public const MAX_BREADCRUMBS = 40;

    protected const SENSITIVE_KEY_PATTERN = '/pass|secret|token|key|auth|cookie|nonce|dsn|signature|credential|pwd|authorization/i';

    /** @var array<int, array<string, mixed>> */
    protected static array $breadcrumbs = [];

    /** @var callable|null */
    protected $httpTransport;

    /** @var array<string, mixed>|null */
    protected ?array $configOverrides;

    /** @var object|null */
    protected $wpdb;

    protected static bool $hooksRegistered = false;

    /**
     * @param array<string, mixed>|null $configOverrides
     * @param callable|null             $httpTransport  Optional `fn(string $url, array $args): mixed` for testing
     * @param object|null               $wpdb
     */
    public function __construct(
        ?array $configOverrides = null,
        ?callable $httpTransport = null,
        $wpdb = null
    ) {
        $this->configOverrides = $configOverrides;
        $this->httpTransport   = $httpTransport;
        $this->wpdb            = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
    }

    /**
     * Register global error/breadcrumb hooks idempotently.
     */
    public static function registerHooks(): void
    {
        if (self::$hooksRegistered || !function_exists('add_action')) {
            return;
        }
        self::$hooksRegistered = true;

        add_action('cnm_server_exception', static function (Throwable $e, string $context = 'REST'): void {
            (new self())->captureException($e, ['subsystem' => $context]);
        }, 10, 2);

        add_action('wp_mail_failed', static function ($wpError): void {
            if ($wpError instanceof \WP_Error) {
                (new self())->captureMessage('wp_mail_failed: ' . $wpError->get_error_message(), [
                    'error_code' => $wpError->get_error_code(),
                ], 'warning');
            }
        });
    }

    /**
     * Record a structured breadcrumb in memory for subsequent error payloads.
     *
     * @param array<string, mixed> $data
     */
    public function addBreadcrumb(string $category, string $message, array $data = [], string $level = 'info'): void
    {
        self::$breadcrumbs[] = [
            'timestamp' => gmdate('c'),
            'category'  => substr(preg_replace('/[^a-zA-Z0-9_.-]/', '_', $category) ?: 'app', 0, 64),
            'message'   => substr($this->redactString($message), 0, 255),
            'level'     => in_array($level, ['debug', 'info', 'warning', 'error', 'fatal'], true) ? $level : 'info',
            'data'      => $this->sanitizeContext($data),
        ];

        if (count(self::$breadcrumbs) > self::MAX_BREADCRUMBS) {
            self::$breadcrumbs = array_slice(self::$breadcrumbs, -self::MAX_BREADCRUMBS);
        }
    }

    /**
     * Return current in-request breadcrumbs.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getBreadcrumbs(): array
    {
        return self::$breadcrumbs;
    }

    /**
     * Clear in-request breadcrumbs (primarily for isolated test runs).
     */
    public function clearBreadcrumbs(): void
    {
        self::$breadcrumbs = [];
    }

    /**
     * Capture an exception locally and (if configured) send to Sentry-compatible ingest.
     *
     * @param array<string, mixed> $context
     */
    public function captureException(Throwable $e, array $context = [], string $level = 'error'): string
    {
        $eventId = bin2hex(random_bytes(16));
        $payload = $this->buildSentryPayload(
            $eventId,
            $level,
            get_class($e) . ': ' . $this->redactString($e->getMessage()),
            $context,
            $e
        );

        $this->persistLocalErrorLog($e->getMessage(), get_class($e), $this->formatSafeTrace($e));
        $this->dispatchToSentry($payload);

        return $eventId;
    }

    /**
     * Capture a structured diagnostic message/alert event.
     *
     * @param array<string, mixed> $context
     */
    public function captureMessage(string $message, array $context = [], string $level = 'warning'): string
    {
        $eventId = bin2hex(random_bytes(16));
        $safeMsg = $this->redactString($message);
        $payload = $this->buildSentryPayload($eventId, $level, $safeMsg, $context, null);

        $this->persistLocalErrorLog($safeMsg, 'OPS_' . strtoupper($level), '');
        $this->dispatchToSentry($payload);

        return $eventId;
    }

    /**
     * Build a Sentry Store v7 compatible payload with strict secret & PII redaction.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function buildSentryPayload(
        string $eventId,
        string $level,
        string $message,
        array $context = [],
        ?Throwable $exception = null
    ): array {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $reqUri = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'CLI'));

        $payload = [
            'event_id'    => $eventId,
            'timestamp'   => gmdate('c'),
            'platform'    => 'php',
            'level'       => $level,
            'environment' => $this->resolveEnvironment(),
            'release'     => $this->resolveRelease(),
            'logger'      => 'cnm-dashboard',
            'message'     => [
                'formatted' => substr($this->redactString($message), 0, 500),
            ],
            'user'        => [
                'id' => $userId > 0 ? (string) $userId : 'anonymous',
            ],
            'request'     => [
                'method' => $method,
                'url'    => substr($reqUri, 0, 255),
            ],
            'breadcrumbs' => [
                'values' => self::$breadcrumbs,
            ],
            'extra'       => $this->sanitizeContext($context),
        ];

        if ($exception !== null) {
            $payload['exception'] = [
                'values' => [
                    [
                        'type'       => get_class($exception),
                        'value'      => substr($this->redactString($exception->getMessage()), 0, 500),
                        'stacktrace' => [
                            'frames' => $this->buildSafeFrames($exception),
                        ],
                    ],
                ],
            ];
        }

        return $payload;
    }

    /**
     * Recursively scrub sensitive keys and secret patterns from context arrays.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function sanitizeContext(array $data, int $depth = 0): array
    {
        if ($depth > 6) {
            return ['_truncated' => true];
        }

        $clean = [];
        foreach ($data as $key => $val) {
            $keyStr = (string) $key;
            if (preg_match(self::SENSITIVE_KEY_PATTERN, $keyStr)) {
                $clean[$keyStr] = '[REDACTED]';
                continue;
            }
            if (is_array($val)) {
                $clean[$keyStr] = $this->sanitizeContext($val, $depth + 1);
            } elseif (is_string($val)) {
                $clean[$keyStr] = substr($this->redactString($val), 0, 500);
            } elseif (is_scalar($val) || $val === null) {
                $clean[$keyStr] = $val;
            } else {
                $clean[$keyStr] = is_object($val) ? get_class($val) : gettype($val);
            }
        }
        return $clean;
    }

    /**
     * Return redacted Sentry configuration & recent error diagnostics (zero secret leakage).
     *
     * @return array<string, mixed>
     */
    public function getDiagnosticsSummary(int $recentLimit = 10): array
    {
        $parsed = $this->parseDsn();
        $recentErrors = [];
        $errorCount24h = 0;

        if ($this->wpdb && method_exists($this->wpdb, 'get_var')) {
            $table = $this->wpdb->prefix . 'cnm_error_logs';
            $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists === $table) {
                $since = gmdate('Y-m-d H:i:s', time() - 86400);
                $errorCount24h = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COUNT(*) FROM `{$table}` WHERE created_at >= %s",
                    $since
                ));
                $recentErrors = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT error_id, student_id, error_type, message, page_url, created_at
                     FROM `{$table}`
                     ORDER BY error_id DESC
                     LIMIT %d",
                    max(1, min(50, $recentLimit))
                ), ARRAY_A) ?: [];
            }
        }

        return [
            'sentry_configured' => $parsed['configured'],
            'sentry_mode'       => $parsed['configured'] ? 'active' : 'local_fallback',
            'sentry_host'       => $parsed['host'],
            'sentry_project'    => $parsed['project_id'],
            'environment'       => $this->resolveEnvironment(),
            'release'           => $this->resolveRelease(),
            'breadcrumbs_count' => count(self::$breadcrumbs),
            'error_count_24h'   => $errorCount24h,
            'recent_errors'     => $recentErrors,
        ];
    }

    /**
     * Parse CNM_SENTRY_DSN safely without ever returning the secret public key.
     *
     * @return array{configured: bool, store_url: string, public_key: string, host: string, project_id: string}
     */
    protected function parseDsn(): array
    {
        $raw = $this->getConfigValue('CNM_SENTRY_DSN');
        if ($raw === '' || str_contains(strtoupper($raw), 'REPLACE_')) {
            return ['configured' => false, 'store_url' => '', 'public_key' => '', 'host' => '', 'project_id' => ''];
        }

        $parts = parse_url($raw);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || empty($parts['user']) || empty($parts['path'])) {
            return ['configured' => false, 'store_url' => '', 'public_key' => '', 'host' => '', 'project_id' => ''];
        }

        $projectId = trim((string) $parts['path'], '/');
        if ($projectId === '' || !preg_match('/^[a-zA-Z0-9_-]+$/', $projectId)) {
            return ['configured' => false, 'store_url' => '', 'public_key' => '', 'host' => '', 'project_id' => ''];
        }

        $port = !empty($parts['port']) ? ':' . (int) $parts['port'] : '';
        $storeUrl = sprintf('%s://%s%s/api/%s/store/', $parts['scheme'], $parts['host'], $port, $projectId);

        return [
            'configured' => true,
            'store_url'  => $storeUrl,
            'public_key' => (string) $parts['user'],
            'host'       => (string) $parts['host'],
            'project_id' => $projectId,
        ];
    }

    /**
     * Dispatch sanitized payload to Sentry ingest (non-blocking) or injected test transport.
     *
     * @param array<string, mixed> $payload
     */
    protected function dispatchToSentry(array $payload): void
    {
        $dsn = $this->parseDsn();
        if (!$dsn['configured']) {
            return;
        }

        if ($this->getConfigValue('CNM_SENTRY_DISABLE_HTTP') === '1' && $this->httpTransport === null) {
            return;
        }

        $args = [
            'timeout'  => 2,
            'blocking' => false,
            'headers'  => [
                'Content-Type'  => 'application/json',
                'X-Sentry-Auth' => sprintf(
                    'Sentry sentry_version=7, sentry_client=cnm-dashboard/1.0, sentry_key=%s',
                    $dsn['public_key']
                ),
            ],
            'body'     => function_exists('wp_json_encode') ? wp_json_encode($payload) : json_encode($payload),
        ];

        if ($this->httpTransport !== null) {
            ($this->httpTransport)($dsn['store_url'], $args);
            return;
        }

        if (function_exists('wp_remote_post')) {
            wp_remote_post($dsn['store_url'], $args);
        }
    }

    protected function persistLocalErrorLog(string $message, string $errorType, string $trace): void
    {
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var') || !method_exists($this->wpdb, 'insert')) {
            return;
        }
        $prev = method_exists($this->wpdb, 'suppress_errors') ? $this->wpdb->suppress_errors(true) : false;
        try {
            $table = $this->wpdb->prefix . 'cnm_error_logs';
            $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return;
            }
            $uid = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            $url = isset($_SERVER['REQUEST_URI']) ? (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH) : '';
            $this->wpdb->insert($table, [
                'student_id'  => $uid,
                'error_type'  => substr(preg_replace('/[^A-Za-z0-9_]/', '_', $errorType) ?: 'PHP_EXCEPTION', 0, 64),
                'message'     => substr($this->redactString($message), 0, 2000),
                'stack_trace' => substr($this->redactString($trace), 0, 4000),
                'page_url'    => substr($url, 0, 255),
                'created_at'  => gmdate('Y-m-d H:i:s'),
            ]);
        } catch (Throwable $ignored) {
            // Never fail caller while recording diagnostic telemetry
        } finally {
            if (method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($prev);
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildSafeFrames(Throwable $e): array
    {
        $frames = [];
        foreach (array_slice($e->getTrace(), 0, 12) as $frame) {
            $frames[] = [
                'filename' => isset($frame['file']) ? basename((string) $frame['file']) : '[internal]',
                'lineno'   => isset($frame['line']) ? (int) $frame['line'] : 0,
                'function' => (string) ($frame['function'] ?? ''),
            ];
        }
        return array_reverse($frames);
    }

    protected function formatSafeTrace(Throwable $e): string
    {
        $lines = [];
        foreach (array_slice($e->getTrace(), 0, 8) as $i => $frame) {
            $lines[] = sprintf(
                '#%d %s(%d): %s%s%s()',
                $i,
                isset($frame['file']) ? basename((string) $frame['file']) : '[internal]',
                isset($frame['line']) ? (int) $frame['line'] : 0,
                (string) ($frame['class'] ?? ''),
                (string) ($frame['type'] ?? ''),
                (string) ($frame['function'] ?? '')
            );
        }
        return implode("\n", $lines);
    }

    protected function redactString(string $input): string
    {
        // Strip embedded credentials in URLs (e.g. https://key@sentry.io/123)
        $clean = (string) preg_replace('#(https?://)[^/@\s]+@#i', '$1[REDACTED]@', $input);
        // Strip Bearer tokens
        $clean = (string) preg_replace('/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i', 'Bearer [REDACTED]', $clean);
        return $clean;
    }

    protected function resolveEnvironment(): string
    {
        $env = $this->getConfigValue('CNM_SENTRY_ENV');
        if ($env !== '') {
            return $env;
        }
        if (function_exists('wp_get_environment_type')) {
            return (string) wp_get_environment_type();
        }
        return 'local';
    }

    protected function resolveRelease(): string
    {
        $rel = $this->getConfigValue('CNM_SENTRY_RELEASE');
        return $rel !== '' ? $rel : 'cnm-dashboard@8.34.6';
    }

    protected function getConfigValue(string $key): string
    {
        if ($this->configOverrides !== null && array_key_exists($key, $this->configOverrides)) {
            return trim((string) $this->configOverrides[$key]);
        }
        if (defined($key)) {
            return trim((string) constant($key));
        }
        $env = getenv($key);
        return $env !== false ? trim((string) $env) : '';
    }
}
