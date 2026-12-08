<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\App\View;
use CNM\Dashboard\Services\Assets\AssetManifest;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Ops\AdminAuditService;
use CNM\Dashboard\Services\Ops\ErrorReportingService;
use CNM\Dashboard\Services\Ops\OpsAlertService;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;
use CNM\Dashboard\Services\Ops\QueueHealthService;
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
    protected AdminAuditService $auditService;
    protected QueueHealthService $queueService;
    protected ErrorReportingService $errorService;
    protected OpsAlertService $alertService;

    public function __construct(
        ?ProductionPreflightService $preflightService = null,
        ?AdminAuditService $auditService = null,
        ?QueueHealthService $queueService = null,
        ?ErrorReportingService $errorService = null,
        ?OpsAlertService $alertService = null
    ) {
        $this->preflightService = $preflightService ?? new ProductionPreflightService();
        $this->errorService     = $errorService ?? new ErrorReportingService();
        $this->auditService     = $auditService ?? new AdminAuditService(null, $this->errorService);
        $this->queueService     = $queueService ?? new QueueHealthService(null, $this->auditService);
        $this->alertService     = $alertService ?? new OpsAlertService();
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
            $opsAlerts = $this->alertService->evaluateAlerts();
            $errorMonitor = $this->errorService->getDiagnosticsSummary(5);
            return new WP_REST_Response(
                array_merge([
                    'success'       => true,
                    'ops_alerts'    => $opsAlerts,
                    'error_monitor' => $errorMonitor,
                ], $scorecard),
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
        $opsAlerts = $this->alertService->evaluateAlerts();
        $errorMonitor = $this->errorService->getDiagnosticsSummary(5);
        $assetStats = class_exists(AssetManifest::class) ? AssetManifest::getStats() : null;
        $missingConfigSnippet = self::buildMissingWpConfigSnippet($scorecard);

        $view = function_exists('cnm_app') ? cnm_app(View::class) : null;
        $assets = function_exists('cnm_app') ? cnm_app(AssetManager::class) : null;

        if ($view instanceof View) {
            echo $view->render('admin/production-preflight', [
                'title'                => 'CNM Admin OS — Production Launch Preflight',
                'activeTab'            => 'preflight',
                'scorecard'            => $scorecard,
                'opsAlerts'            => $opsAlerts,
                'errorMonitor'         => $errorMonitor,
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
     * Web Console: GET /admin/audit
     * Searchable immutable Admin/Staff Action Audit Trail Viewer.
     */
    public function auditLogAdminWeb(array $params = []): void
    {
        $userId = $this->requireAuthenticatedWebUser();
        if ($userId <= 0) {
            return;
        }
        if (!AuthorizationService::canViewAuditLog()) {
            if (function_exists('wp_die')) {
                wp_die('Unauthorized access to Admin Audit Trail.', 'Forbidden', ['response' => 403]);
            }
            return;
        }

        $filters = [
            'q'         => isset($_GET['q']) ? sanitize_text_field(wp_unslash((string) $_GET['q'])) : '',
            'category'  => isset($_GET['category']) ? sanitize_key(wp_unslash((string) $_GET['category'])) : '',
            'action'    => isset($_GET['action']) ? sanitize_text_field(wp_unslash((string) $_GET['action'])) : '',
            'date_from' => isset($_GET['date_from']) ? sanitize_text_field(wp_unslash((string) $_GET['date_from'])) : '',
            'date_to'   => isset($_GET['date_to']) ? sanitize_text_field(wp_unslash((string) $_GET['date_to'])) : '',
        ];
        $page = max(1, (int) ($_GET['paged'] ?? 1));
        $limit = 30;
        $offset = ($page - 1) * $limit;

        $auditData = $this->auditService->search($filters, $limit, $offset);
        $facets    = $this->auditService->getFacets();

        $this->renderAdminTemplate('admin/audit-log', 'CNM Admin OS — Governance Audit Trail', [
            'activeTab'      => 'audit',
            'filters'        => $filters,
            'page'           => $page,
            'auditData'      => $auditData,
            'facets'         => $facets,
            'auditRestUrl'   => function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/audit') : '/wp-json/cnm-dashboard/v1/ops/audit',
            'auditExportUrl' => function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/audit/export') : '/wp-json/cnm-dashboard/v1/ops/audit/export',
            'restNonce'      => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
        ]);
    }

    /**
     * Web Console: GET /admin/queues
     * Live Outbox, WP-Cron, Commerce Reconciliation & Error Diagnostics Console.
     */
    public function queuesAdminWeb(array $params = []): void
    {
        $userId = $this->requireAuthenticatedWebUser();
        if ($userId <= 0) {
            return;
        }
        if (!AuthorizationService::canManageQueues()) {
            if (function_exists('wp_die')) {
                wp_die('Unauthorized access to Queue & Ops Monitor.', 'Forbidden', ['response' => 403]);
            }
            return;
        }

        $queueSnapshot = $this->queueService->getQueueSnapshot(30);
        $opsAlerts     = $this->alertService->evaluateAlerts(true);
        $errorMonitor  = $this->errorService->getDiagnosticsSummary(15);

        $this->renderAdminTemplate('admin/queues-monitor', 'CNM Admin OS — Queues, Cron & Ops Alerts', [
            'activeTab'     => 'queues',
            'queueSnapshot' => $queueSnapshot,
            'opsAlerts'     => $opsAlerts,
            'errorMonitor'  => $errorMonitor,
            'queuesRestUrl' => function_exists('rest_url') ? rest_url('cnm-dashboard/v1/ops/queues') : '/wp-json/cnm-dashboard/v1/ops/queues',
            'restNonce'     => function_exists('wp_create_nonce') ? wp_create_nonce('wp_rest') : '',
        ]);
    }

    /**
     * REST GET /ops/audit — Search & paginate immutable admin/staff audit log.
     */
    public function getAuditLogRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'unauthorized', 'message' => 'Authentication required.'], 401);
        }
        if (!AuthorizationService::canViewAuditLog()) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Audit log view privileges required.'], 403);
        }

        $filters = [
            'q'           => sanitize_text_field((string) ($request->get_param('q') ?? '')),
            'category'    => sanitize_key((string) ($request->get_param('category') ?? '')),
            'action'      => sanitize_text_field((string) ($request->get_param('action') ?? '')),
            'actor_id'    => (int) ($request->get_param('actor_id') ?? 0),
            'target_type' => sanitize_key((string) ($request->get_param('target_type') ?? '')),
            'target_id'   => (int) ($request->get_param('target_id') ?? 0),
            'date_from'   => sanitize_text_field((string) ($request->get_param('date_from') ?? '')),
            'date_to'     => sanitize_text_field((string) ($request->get_param('date_to') ?? '')),
        ];
        $limit  = max(1, min(200, (int) ($request->get_param('limit') ?: 30)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        $result = $this->auditService->search($filters, $limit, $offset);
        $facets = $this->auditService->getFacets();

        return new WP_REST_Response(array_merge(['success' => true, 'facets' => $facets], $result), 200);
    }

    /**
     * REST GET /ops/audit/export — Export filtered audit log as formula-safe CSV.
     */
    public function exportAuditLogCsvRest(WP_REST_Request $request): WP_REST_Response
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'unauthorized', 'message' => 'Authentication required.'], 401);
        }
        if (!AuthorizationService::canViewAuditLog()) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Audit log export privileges required.'], 403);
        }

        $filters = [
            'q'         => sanitize_text_field((string) ($request->get_param('q') ?? '')),
            'category'  => sanitize_key((string) ($request->get_param('category') ?? '')),
            'action'    => sanitize_text_field((string) ($request->get_param('action') ?? '')),
            'date_from' => sanitize_text_field((string) ($request->get_param('date_from') ?? '')),
            'date_to'   => sanitize_text_field((string) ($request->get_param('date_to') ?? '')),
        ];

        $csv = $this->auditService->exportCsv($filters, 2000);
        $filename = 'cnm-admin-audit-' . gmdate('Ymd-His') . '.csv';

        if ((string) $request->get_param('format') === 'json' || defined('CNM_TESTING_ENV')) {
            return new WP_REST_Response([
                'success'  => true,
                'filename' => $filename,
                'csv'      => $csv,
            ], 200);
        }

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('X-Content-Type-Options: nosniff');
        }
        echo $csv;
        exit;
    }

    /**
     * REST GET /ops/queues — Live snapshot of outbox, cron, reconciliation, alerts, and error monitor.
     */
    public function getQueuesRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, false);
        if ($authErr !== null) {
            return $authErr;
        }

        $limit = max(5, min(100, (int) ($request->get_param('limit') ?: 30)));
        return new WP_REST_Response([
            'success'       => true,
            'snapshot'      => $this->queueService->getQueueSnapshot($limit),
            'ops_alerts'    => $this->alertService->evaluateAlerts(true),
            'error_monitor' => $this->errorService->getDiagnosticsSummary(15),
        ], 200);
    }

    /**
     * REST POST /ops/queues/replay — Safely replay failed/dead-letter outbox event(s).
     */
    public function replayQueueRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, true);
        if ($authErr !== null) {
            return $authErr;
        }

        $params    = $request->get_json_params() ?: $request->get_body_params();
        $eventId   = isset($params['event_id']) && (int) $params['event_id'] > 0 ? (int) $params['event_id'] : null;
        $eventType = isset($params['event_type']) && is_string($params['event_type']) && trim($params['event_type']) !== ''
            ? sanitize_text_field($params['event_type'])
            : null;
        $limit     = max(1, min(200, (int) ($params['limit'] ?? 25)));

        $result = $this->queueService->replayFailedOutbox($eventId, $eventType, $limit);
        return new WP_REST_Response($result, !empty($result['success']) ? 200 : 500);
    }

    /**
     * REST POST /ops/queues/run-worker — Trigger one bounded OutboxWorkerService batch.
     */
    public function runQueueWorkerRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, true);
        if ($authErr !== null) {
            return $authErr;
        }

        $params    = $request->get_json_params() ?: $request->get_body_params();
        $batchSize = max(1, min(100, (int) ($params['batch_size'] ?? 25)));
        $result    = $this->queueService->runOutboxWorkerBatch($batchSize);
        return new WP_REST_Response($result, 200);
    }

    /**
     * REST POST /ops/queues/release-leases — Recover expired processing leases safely.
     */
    public function releaseStaleLeasesRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, true);
        if ($authErr !== null) {
            return $authErr;
        }

        $released = $this->queueService->releaseStaleLeases();
        return new WP_REST_Response([
            'success'        => true,
            'released_count' => $released,
            'message'        => sprintf('Released %d stale processing lease(s).', $released),
        ], 200);
    }

    /**
     * REST GET /ops/errors — Redacted Sentry & recent error telemetry summary.
     */
    public function getErrorMonitorRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, false);
        if ($authErr !== null) {
            return $authErr;
        }
        return new WP_REST_Response([
            'success'       => true,
            'error_monitor' => $this->errorService->getDiagnosticsSummary(20),
        ], 200);
    }

    /**
     * REST GET /ops/alerts — Evaluate automated operational threshold alerts.
     */
    public function getOpsAlertsRest(WP_REST_Request $request): WP_REST_Response
    {
        $authErr = $this->requireQueuePermission($request, false);
        if ($authErr !== null) {
            return $authErr;
        }
        return new WP_REST_Response([
            'success'    => true,
            'ops_alerts' => $this->alertService->evaluateAlerts(true),
        ], 200);
    }

    protected function requireAuthenticatedWebUser(): int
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
            return 0;
        }
        return $userId;
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function renderAdminTemplate(string $template, string $title, array $data): void
    {
        $view   = function_exists('cnm_app') ? cnm_app(View::class) : null;
        $assets = function_exists('cnm_app') ? cnm_app(AssetManager::class) : null;

        if ($view instanceof View) {
            echo $view->render($template, array_merge([
                'title'       => $title,
                'app_css_url' => $assets ? $assets->getStyleUrl('css/app.css') : '',
                'app_js_url'  => $assets ? $assets->getScriptUrl('js/app.js') : '',
            ], $data), 'layouts/dashboard');
            return;
        }

        extract($data, EXTR_SKIP);
        include dirname(__DIR__, 2) . '/templates/' . $template . '.php';
    }

    protected function requireQueuePermission(WP_REST_Request $request, bool $requireCsrfNonce): ?WP_REST_Response
    {
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($userId <= 0) {
            return new WP_REST_Response(['success' => false, 'error' => 'unauthorized', 'message' => 'Authentication required.'], 401);
        }
        if (!AuthorizationService::canManageQueues()) {
            return new WP_REST_Response(['success' => false, 'error' => 'forbidden', 'message' => 'Ops queue privileges required.'], 403);
        }
        if ($requireCsrfNonce) {
            $nonce = $request->get_header('x-wp-nonce')
                ?: $request->get_header('x_wp_nonce')
                ?: $request->get_param('_wpnonce');
            if (empty($nonce) || !function_exists('wp_verify_nonce') || !wp_verify_nonce((string) $nonce, 'wp_rest')) {
                return new WP_REST_Response(['success' => false, 'error' => 'invalid_nonce', 'message' => 'Valid wp_rest CSRF nonce required.'], 403);
            }
        }
        return null;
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
