<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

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
