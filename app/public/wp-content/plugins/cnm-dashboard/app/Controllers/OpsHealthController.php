<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Assets\AssetManifest;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Operational Health, Readiness & Production Preflight Controller.
 *
 * Exposes:
 * - GET /healthz         (public lightweight liveness probe, HTTP 200 JSON, zero secrets/PII)
 * - GET /readyz          (public readiness probe checking DB ping + schema parity, HTTP 200/503 JSON, zero secrets/PII)
 * - GET /ops/preflight   (admin-only `manage_options` REST endpoint returning ProductionPreflightService scorecard)
 */
class OpsHealthController
{
    public const SERVICE_NAME = 'cnm-dashboard';

    protected ProductionPreflightService $preflightService;

    public function __construct(?ProductionPreflightService $preflightService = null)
    {
        $this->preflightService = $preflightService ?? new ProductionPreflightService();
    }

    /**
     * Build lightweight liveness payload (zero DB queries, zero secrets, zero PII).
     *
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public function healthz(): array
    {
        return [
            'status_code' => 200,
            'body'        => [
                'status'    => 'ok',
                'service'   => self::SERVICE_NAME,
                'timestamp' => gmdate('c'),
            ],
        ];
    }

    /**
     * Build readiness payload checking DB ping + schema version parity (zero secrets, zero PII).
     *
     * @return array{status_code: int, body: array<string, mixed>}
     */
    public function readyz(): array
    {
        try {
            $probe = $this->preflightService->checkReadinessProbe();
            $ready = !empty($probe['ready']);

            return [
                'status_code' => $ready ? 200 : 503,
                'body'        => [
                    'status'    => $ready ? 'ready' : 'unhealthy',
                    'service'   => self::SERVICE_NAME,
                    'checks'    => [
                        'database' => $probe['database'] ?? 'fail',
                        'schema'   => $probe['schema'] ?? 'fail',
                    ],
                    'timestamp' => $probe['timestamp'] ?? gmdate('c'),
                ],
            ];
        } catch (Throwable $e) {
            error_log('CNM OpsHealthController::readyz error: ' . $e->getMessage());
            return [
                'status_code' => 503,
                'body'        => [
                    'status'    => 'unhealthy',
                    'service'   => self::SERVICE_NAME,
                    'checks'    => [
                        'database' => 'fail',
                        'schema'   => 'fail',
                    ],
                    'timestamp' => gmdate('c'),
                ],
            ];
        }
    }

    /**
     * Web route handler: GET /healthz
     *
     * @param array<string, mixed> $params
     */
    public function healthzWeb(array $params = []): void
    {
        $result = $this->healthz();
        $this->emitJsonResponse($result['status_code'], $result['body']);
    }

    /**
     * Web route handler: GET /readyz
     *
     * @param array<string, mixed> $params
     */
    public function readyzWeb(array $params = []): void
    {
        $result = $this->readyz();
        $this->emitJsonResponse($result['status_code'], $result['body']);
    }

    /**
     * REST helper wrapper for liveness probe.
     */
    public function healthzRest(?WP_REST_Request $request = null): WP_REST_Response
    {
        $result = $this->healthz();
        return new WP_REST_Response($result['body'], $result['status_code']);
    }

    /**
     * REST helper wrapper for readiness probe.
     */
    public function readyzRest(?WP_REST_Request $request = null): WP_REST_Response
    {
        $result = $this->readyz();
        return new WP_REST_Response($result['body'], $result['status_code']);
    }

    /**
     * Admin-only REST endpoint: GET /wp-json/cnm-dashboard/v1/ops/preflight
     * Strictly requires authenticated administrator (`manage_options`).
     */
    public function getPreflightRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($userId <= 0) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'unauthorized',
                'message' => 'Authentication required.',
            ], 401);
        }

        if (!$this->authorizeAdmin($userId)) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'forbidden',
                'message' => 'Administrator privileges (manage_options) are required to inspect production preflight.',
            ], 403);
        }

        $csrfFailure = $this->verifyRestCsrfIfPresent($request);
        if ($csrfFailure !== null) {
            return $csrfFailure;
        }

        try {
            $scorecard = $this->preflightService->evaluatePreflight();
            return new WP_REST_Response(
                array_merge(['success' => true], $scorecard),
                200
            );
        } catch (Throwable $e) {
            error_log('CNM OpsHealthController::getPreflightRest error: ' . $e->getMessage());
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'preflight_evaluation_failed',
                'message' => 'Unable to evaluate production preflight checks.',
            ], 500);
        }
    }

    /**
     * Admin-only Web Console: GET /admin/preflight
     * Renders the interactive 28-check Production Launch Preflight Console.
     *
     * @param array<string, mixed> $params
     */
    public function preflightAdminWeb(array $params = []): void
    {
        $loggedIn = function_exists('is_user_logged_in') && is_user_logged_in();
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;

        if (!$loggedIn || $userId <= 0) {
            if (function_exists('wp_safe_redirect') && function_exists('home_url') && !headers_sent()) {
                wp_safe_redirect(home_url('/login'));
                exit;
            }
            if (function_exists('wp_die')) {
                wp_die('Authentication required.', 'Unauthorized', ['response' => 401]);
            }
            return;
        }

        if (!$this->authorizeAdmin($userId)) {
            if (function_exists('wp_die')) {
                wp_die('Unauthorized access to Production Launch Preflight Console.', 'Forbidden', ['response' => 403]);
            }
            return;
        }

        $scorecard = $this->preflightService->evaluatePreflight();
        $assetStats = class_exists(AssetManifest::class) ? AssetManifest::getStats() : null;
        $missingConfigSnippet = self::buildMissingWpConfigSnippet($scorecard);

        $view = function_exists('cnm_app') ? cnm_app(View::class) : null;
        $assets = function_exists('cnm_app') ? cnm_app(AssetManager::class) : null;

        if ($view instanceof View) {
            echo $view->render('admin/production-preflight', [
                'title'                => 'CNM Admin OS — Production Launch Preflight',
                'activeTab'            => 'preflight',
                'scorecard'            => $scorecard,
                'assetStats'           => $assetStats,
                'missingConfigSnippet' => $missingConfigSnippet,
                'preflightRestUrl'     => function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/preflight') : '/wp-json/cnm-dashboard/v1/ops/preflight',
                'restNonce'            => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
                'app_css_url'          => $assets ? $assets->getStyleUrl('css/app.css') : '',
                'app_js_url'           => $assets ? $assets->getScriptUrl('js/app.js') : '',
            ], 'layouts/dashboard');
            return;
        }

        $activeTab = 'preflight';
        $preflightRestUrl = function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/preflight') : '/wp-json/cnm-dashboard/v1/ops/preflight';
        $restNonce = function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '';
        include dirname(__DIR__, 2) . '/templates/admin/production-preflight.php';
    }

    /**
     * Build a safe placeholder-only `wp-config.php` snippet containing ONLY constants
     * currently failing or missing in the provided preflight scorecard.
     * NEVER outputs or stores real secrets.
     *
     * @param array<string, mixed> $scorecard
     */
    public static function buildMissingWpConfigSnippet(array $scorecard): string
    {
        $templates = [
            'commerce_gateway_mode' => [
                'comment' => '// Commerce gateway mode ("live" in production, "test" in staging)',
                'lines'   => [
                    "define('CNM_COMMERCE_GATEWAY_MODE', 'live');",
                ],
            ],
            'commerce_key_id' => [
                'comment' => '// Razorpay live Key ID',
                'lines'   => [
                    "define('CNM_COMMERCE_KEY_ID', 'rzp_live_REPLACE_WITH_KEY_ID');",
                ],
            ],
            'commerce_key_secret' => [
                'comment' => '// Razorpay live Key Secret',
                'lines'   => [
                    "define('CNM_COMMERCE_KEY_SECRET', 'REPLACE_WITH_RAZORPAY_KEY_SECRET');",
                ],
            ],
            'commerce_webhook_secret' => [
                'comment' => '// Razorpay Webhook HMAC Secret',
                'lines'   => [
                    "define('CNM_COMMERCE_WEBHOOK_SECRET', 'REPLACE_WITH_RAZORPAY_WEBHOOK_SECRET');",
                ],
            ],
            'gst_supplier_state' => [
                'comment' => '// Registered Indian GST supplier state (CGST/SGST vs IGST)',
                'lines'   => [
                    "define('CNM_SUPPLIER_STATE', 'Maharashtra');",
                ],
            ],
            'gst_supplier_gstin' => [
                'comment' => '// 15-character registered Indian GSTIN',
                'lines'   => [
                    "define('CNM_SUPPLIER_GSTIN', 'REPLACE_WITH_15_CHAR_GSTIN');",
                ],
            ],
            'gst_supplier_legal_name' => [
                'comment' => '// Registered legal entity name for GST tax invoices',
                'lines'   => [
                    "define('CNM_SUPPLIER_LEGAL_NAME', 'REPLACE_WITH_REGISTERED_LEGAL_NAME');",
                ],
            ],
            'media_provider' => [
                'comment' => '// Cloud HLS streaming provider ("cloudflare_stream", "bunny_stream", or "s3_hls")',
                'lines'   => [
                    "define('CNM_MEDIA_PROVIDER', 'cloudflare_stream');",
                ],
            ],
            'media_provider_credentials' => [
                'comment' => '// Cloud HLS signing credentials (Cloudflare Stream example)',
                'lines'   => [
                    "define('CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN', 'customer-REPLACE_ME.cloudflarestream.com');",
                    "define('CNM_CLOUDFLARE_SIGNING_KEY_ID', 'REPLACE_WITH_CF_SIGNING_KEY_ID');",
                    "define('CNM_CLOUDFLARE_SIGNING_KEY', 'REPLACE_WITH_CF_SIGNING_PRIVATE_KEY');",
                ],
            ],
            'whatsapp_provider' => [
                'comment' => '// WhatsApp provider ("meta_cloud", "interakt", or "wati")',
                'lines'   => [
                    "define('CNM_WHATSAPP_PROVIDER', 'meta_cloud');",
                ],
            ],
            'whatsapp_api_key' => [
                'comment' => '// WhatsApp Business API token',
                'lines'   => [
                    "define('CNM_WHATSAPP_API_KEY', 'REPLACE_WITH_WHATSAPP_API_KEY');",
                ],
            ],
            'whatsapp_phone_id' => [
                'comment' => '// WhatsApp sender Phone Number ID',
                'lines'   => [
                    "define('CNM_WHATSAPP_PHONE_ID', 'REPLACE_WITH_WHATSAPP_PHONE_ID');",
                ],
            ],
            'otp_provider' => [
                'comment' => '// Mobile OTP SMS provider ("msg91", "twilio", or "whatsapp")',
                'lines'   => [
                    "define('CNM_OTP_PROVIDER', 'msg91');",
                ],
            ],
            'otp_api_key' => [
                'comment' => '// Mobile OTP API key',
                'lines'   => [
                    "define('CNM_OTP_API_KEY', 'REPLACE_WITH_OTP_API_KEY');",
                ],
            ],
            'crypto_encryption_key' => [
                'comment' => '// Dedicated 32+ byte AES-256-GCM key (`openssl rand -base64 32`)',
                'lines'   => [
                    "define('CNM_ENCRYPTION_KEY', 'REPLACE_WITH_32_BYTE_RANDOM_KEY');",
                ],
            ],
            'oauth_google_client_id' => [
                'comment' => '// Google OAuth 2.0 Client ID',
                'lines'   => [
                    "define('CNM_GOOGLE_OAUTH_CLIENT_ID', 'REPLACE_WITH_GOOGLE_CLIENT_ID.apps.googleusercontent.com');",
                ],
            ],
            'oauth_google_client_secret' => [
                'comment' => '// Google OAuth 2.0 Client Secret',
                'lines'   => [
                    "define('CNM_GOOGLE_OAUTH_CLIENT_SECRET', 'REPLACE_WITH_GOOGLE_CLIENT_SECRET');",
                ],
            ],
            'wp_debug_display' => [
                'comment' => '// Disable frontend PHP warning disclosure',
                'lines'   => [
                    "define('WP_DEBUG_DISPLAY', false);",
                ],
            ],
            'wp_disable_cron' => [
                'comment' => '// Offload WP-Cron to Linux OS crontab / systemd',
                'lines'   => [
                    "define('DISABLE_WP_CRON', true);",
                ],
            ],
        ];

        $blocks = [];
        foreach (($scorecard['checks'] ?? []) as $chk) {
            if (!is_array($chk) || !empty($chk['passed'])) {
                continue;
            }
            $id = (string) ($chk['id'] ?? '');
            if (!isset($templates[$id])) {
                continue;
            }
            $tpl = $templates[$id];
            $blocks[] = $tpl['comment'] . "\n" . implode("\n", $tpl['lines']);
        }

        if (empty($blocks)) {
            return "// All wp-config.php production constants are configured and passing.\n";
        }

        return "/* CNM Student Dashboard — Missing wp-config.php Constants (Placeholders Only) */\n"
            . "/* Paste above: That's all, stop editing! Happy publishing. */\n\n"
            . implode("\n\n", $blocks) . "\n";
    }

    /**
     * Enforce strict administrator capability check (`manage_options`).
     */
    protected function authorizeAdmin(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $canViaUser = function_exists('user_can') && user_can($userId, 'manage_options');
        $canCurrent = function_exists('current_user_can') && current_user_can('manage_options');
        return $canViaUser || $canCurrent;
    }

    /**
     * Verify wp_rest CSRF nonce when provided by browser clients.
     */
    protected function verifyRestCsrfIfPresent(WP_REST_Request $request): ?WP_REST_Response
    {
        $nonce = $request->get_header('x-wp-nonce')
            ?: $request->get_header('x_wp_nonce')
            ?: $request->get_param('_wpnonce');

        if (!empty($nonce) && function_exists('wp_verify_nonce') && !wp_verify_nonce((string) $nonce, 'wp_rest')) {
            return new WP_REST_Response([
                'success' => false,
                'error'   => 'invalid_nonce',
                'message' => 'CSRF nonce verification failed.',
            ], 403);
        }

        return null;
    }

    /**
     * Emit hardened non-cached JSON response for web probe endpoints.
     *
     * @param int                  $statusCode
     * @param array<string, mixed> $body
     */
    protected function emitJsonResponse(int $statusCode, array $body): void
    {
        if (function_exists('status_header') && !headers_sent()) {
            status_header($statusCode);
        } elseif (!headers_sent()) {
            http_response_code($statusCode);
        }

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('X-Content-Type-Options: nosniff');
        }

        $json = function_exists('wp_json_encode')
            ? wp_json_encode($body)
            : json_encode($body);

        echo is_string($json) ? $json : '{"status":"error"}';
    }
}
