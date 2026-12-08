<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Batch\BatchManagementService;
use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Admin Batch / Cohort, Timetable Slots & Faculty Allocation Controller (A04).
 */
class BatchAdminController
{
    protected BatchManagementService $batches;

    public function __construct(?BatchManagementService $batches = null)
    {
        $this->batches = $batches ?? new BatchManagementService();
    }

    protected function authorize(): bool
    {
        if (method_exists(AuthorizationService::class, 'canManageBatches')) {
            return AuthorizationService::canManageBatches();
        }
        return current_user_can('manage_options')
            || current_user_can('manage_cnm_batches')
            || current_user_can('manage_cnm_curriculum');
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

    public function showAdminBatchesWeb(array $params = []): void
    {
        if (!$this->authorize()) {
            wp_die('Unauthorized: Administrator access required.', 'Forbidden', ['response' => 403]);
        }

        echo cnm_view('admin/batches-manager', [
            'title'     => 'Batches, Cohorts & Timetable - CNM Admin',
            'batches'   => $this->batches->listBatches(),
            'faculty'   => $this->batches->getFacultyList(),
            'restNonce' => wp_create_nonce('wp_rest'),
        ]);
    }

    public function listBatches(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $filters = [
            'status'       => sanitize_key((string) ($request->get_param('status') ?: '')),
            'program_slug' => sanitize_key((string) ($request->get_param('program_slug') ?: '')),
        ];
        return new WP_REST_Response([
            'success' => true,
            'batches' => $this->batches->listBatches($filters),
        ], 200);
    }

    public function saveBatch(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $params = $this->extractParams($request);
        try {
            $batch = $this->batches->saveBatch($params, (int) get_current_user_id());
            if (function_exists('do_action')) {
                do_action('cnm_admin_audit', 'batch_saved', [
                    'batch_id'   => $batch['id'] ?? 0,
                    'batch_code' => $batch['batch_code'] ?? '',
                    'actor_id'   => (int) get_current_user_id(),
                ]);
            }
            return new WP_REST_Response(['success' => true, 'batch' => $batch], 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function getBatchDetail(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $batchId = (int) $request->get_param('id');
        return new WP_REST_Response([
            'success'     => true,
            'enrollments' => $this->batches->listEnrollments($batchId),
            'timetable'   => $this->batches->listTimetableSlots($batchId),
        ], 200);
    }

    public function enrollStudent(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $batchId = (int) $request->get_param('id');
        $params = $this->extractParams($request);
        $studentId = (int) ($params['student_id'] ?? 0);
        try {
            $res = $this->batches->enrollStudent($batchId, $studentId, (int) get_current_user_id());
            return new WP_REST_Response($res, 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function saveTimetableSlot(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $params = $this->extractParams($request);
        $params['batch_id'] = (int) $request->get_param('id');
        try {
            $slot = $this->batches->saveTimetableSlot($params);
            return new WP_REST_Response(['success' => true, 'slot' => $slot], 201);
        } catch (InvalidArgumentException $e) {
            return new WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    public function deleteTimetableSlot(WP_REST_Request $request): WP_REST_Response
    {
        if (!$this->authorize()) {
            return new WP_REST_Response(['success' => false, 'error' => 'Forbidden'], 403);
        }
        $slotId = (int) $request->get_param('slot_id');
        $ok = $this->batches->deleteTimetableSlot($slotId);
        return new WP_REST_Response(['success' => $ok], $ok ? 200 : 404);
    }
}
