<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Reporting\AdminReportingService;
use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Admin Reporting, Formula-Safe CSV Exports, Cohort Analytics & Scheduled Reports Controller (A08).
 */
class AdminReportingController
{
    protected AdminReportingService $reporting;

    public function __construct(?AdminReportingService $reporting = null)
    {
        $this->reporting = $reporting ?? new AdminReportingService();
    }

    protected function authorize(): bool
    {
        if (method_exists(AuthorizationService::class, 'canManageReports')) {
            return AuthorizationService::canManageReports();
        }
        return current_user_can('manage_options')
            || current_user_can('manage_cnm_reports')
            || current_user_can('manage_cnm_commerce');
    }

    protected function extractParams(WP_REST_Request $request): array
    {
        $json = $request->get_json_params();
        $body = $request->get_body_params();
        return array_merge(
            is_array($body) ? $body : [],
            is_array($json) ? $json : [],
            $request->get_query_params(),
            $request->get_url_params()
        );
    }

    public function showAdminReportsWeb(array $params = []): void
    {
        if (!$this->authorize()) {
            wp_die('Unauthorized: Administrator access required.', 'Forbidden', ['response' => 403]);
        }

        echo cnm_view('admin/reports-centre', [
            'title'           => 'Reports, Exports & Cohort Analytics - CNM Admin',
            'cohortAnalytics' => $this->reporting->getCohortAnalytics(),
            'schedules'       => $this->reporting->listSchedules(),
            'exportTypes'     => AdminReportingService::EXPORT_TYPES,
            'restNonce'       => wp_create_nonce('wp_rest'),
        ]);
    }

    public function exportReport(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }

        $type = sanitize_key((string) ($request->get_param('type') ?: 'students'));
        $format = strtolower(sanitize_key((string) ($request->get_param('format') ?: 'csv')));
        $limit = max(1, min(5000, (int) ($request->get_param('limit') ?: 1000)));
        $offset = max(0, (int) ($request->get_param('offset') ?: 0));

        try {
            $export = $this->reporting->exportDataset($type, [], $limit, $offset);
            if ($format === 'json') {
                return new WP_REST_Response([
                    'success'  => true,
                    'type'     => $export['type'],
                    'headers'  => $export['headers'],
                    'rows'     => $export['rows'],
                    'count'    => $export['count'],
                ], 200);
            }

            return new WP_REST_Response([
                'success'  => true,
                'format'   => 'csv',
                'type'     => $export['type'],
                'filename' => $export['filename'],
                'count'    => $export['count'],
                'csv'      => $export['csv'],
            ], 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }

    public function getCohortAnalytics(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        return new WP_REST_Response([
            'success'   => true,
            'analytics' => $this->reporting->getCohortAnalytics(),
        ], 200);
    }

    public function listSchedules(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        return new WP_REST_Response([
            'success'   => true,
            'schedules' => $this->reporting->listSchedules(),
        ], 200);
    }

    public function saveSchedule(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $params = $this->extractParams($request);
        try {
            $sched = $this->reporting->saveSchedule($params, (int) get_current_user_id());
            return new WP_REST_Response(['success' => true, 'schedule' => $sched], 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function runSchedule(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $id = (int) $request->get_param('id');
        try {
            return new WP_REST_Response($this->reporting->runSchedule($id), 200);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 404);
        }
    }

    public function deleteSchedule(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $id = (int) $request->get_param('id');
        $ok = $this->reporting->deleteSchedule($id);
        return new WP_REST_Response(['success' => $ok], $ok ? 200 : 404);
    }
}
