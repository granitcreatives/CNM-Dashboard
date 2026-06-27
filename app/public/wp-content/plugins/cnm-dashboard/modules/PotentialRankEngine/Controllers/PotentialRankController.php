<?php
namespace CNM\Dashboard\Modules\PotentialRankEngine\Controllers;

use CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankService;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use WP_REST_Request;
use WP_REST_Response;
use Exception;

/**
 * REST Controller for Potential Rank operations.
 */
class PotentialRankController {
    protected PotentialRankService $service;
    protected AuthorizationService $authz;

    /**
     * Constructor.
     *
     * @param PotentialRankService $service
     * @param AuthorizationService $authz
     */
    public function __construct(
        PotentialRankService $service,
        AuthorizationService $authz
    ) {
        $this->service = $service;
        $this->authz = $authz;
    }

    /**
     * GET REST API: Expose achievable potential rank.
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response
     */
    public function getPotentialRank(WP_REST_Request $request): WP_REST_Response {
        $userId = get_current_user_id();
        $studentId = $request->get_param('student_id') ? (int) $request->get_param('student_id') : $userId;

        if (!$this->checkAccess($userId, $studentId)) {
            return new WP_REST_Response(['error' => 'Unauthorized access.'], 403);
        }

        try {
            // Checks capability through the AuthorizationService
            if (!$this->authz->can('cnm_view_student_dashboard')) {
                return new WP_REST_Response(['error' => 'Unauthorized capability.'], 403);
            }

            $dto = $this->service->getPotentialRank($studentId);
            if (!$dto) {
                $dto = $this->service->recalculatePotentialRank($studentId);
            }

            return new WP_REST_Response($dto->toArray(), 200);
        } catch (Exception $e) {
            return new WP_REST_Response(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Validate request access limits.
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
