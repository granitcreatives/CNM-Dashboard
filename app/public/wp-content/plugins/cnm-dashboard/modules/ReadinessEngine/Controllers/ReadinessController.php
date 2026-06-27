<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\Controllers;

use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService;
use CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessAggregator;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * Controller coordinating routing and REST endpoints for student readiness.
 */
class ReadinessController {
    protected ReadinessService $service;
    protected ReadinessAggregator $aggregator;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param ReadinessService    $service
     * @param ReadinessAggregator $aggregator
     * @param AuthorizationService $authz
     */
    public function __construct(
        ReadinessService $service,
        ReadinessAggregator $aggregator,
        AuthorizationService $authz
    ) {
        $this->service = $service;
        $this->aggregator = $aggregator;
        $this->authz = $authz;
    }

    /**
     * REST GET API: Get student readiness state.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getReadiness(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        try {
            // Checks capability
            if (!$this->authz->can('cnm_view_student_dashboard')) {
                return new WP_REST_Response(['error' => 'Unauthorized capability.'], 403);
            }

            $dto = $this->service->getReadiness($studentId);
            if (!$dto) {
                // If it doesn't exist yet, run a calculation to boot the read model
                $dto = $this->service->recalculateReadiness($studentId);
            }

            $trend = $this->aggregator->calculateTrend($studentId, 7);
            
            $responseArray = $dto->toArray();
            $responseArray['trend'] = $trend;

            return new WP_REST_Response($responseArray, 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Access validations rules.
     *
     * @param int $userId
     * @param int $studentId
     * @return bool
     */
    protected function checkAccess(int $userId, int $studentId): bool {
        if ($this->authz->hasRole('administrator')) {
            return true;
        }
        if ($userId === $studentId && $this->authz->hasRole('student')) {
            return true;
        }
        if ($this->authz->hasRole('parent')) {
            return $this->isParentOf($userId, $studentId);
        }
        return false;
    }

    /**
     * Parent mapping validation.
     *
     * @param int $parentId
     * @param int $studentId
     * @return bool
     */
    protected function isParentOf(int $parentId, int $studentId): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mapping = $wpdb->get_row($wpdb->prepare(
            "SELECT mapping_id FROM {$table} WHERE parent_id = %d AND student_id = %d LIMIT 1",
            $parentId,
            $studentId
        ));
        return !empty($mapping);
    }
}
