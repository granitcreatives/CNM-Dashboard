<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reinforce;

use CNM\Dashboard\Database\Reinforce\ReinforcePracticeRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use WP_User;

/**
 * REINFORCE Map Service
 *
 * Coordinates Topic & Practice Map querying, filtering, and prerequisite status.
 */
class ReinforceMapService {
    protected ReinforcePracticeRepository $practiceRepo;
    protected EntitlementRepository $entitlementRepo;

    public function __construct(
        ?ReinforcePracticeRepository $practiceRepo = null,
        ?EntitlementRepository $entitlementRepo = null
    ) {
        $this->practiceRepo = $practiceRepo ?? (function_exists('cnm_app') ? cnm_app(ReinforcePracticeRepository::class) : new ReinforcePracticeRepository());
        $this->entitlementRepo = $entitlementRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    /**
     * Build the Topic Map data payload.
     *
     * @param int $studentId
     * @param array $filters
     * @param bool $isParentView
     * @param string|null $returnTo
     * @return array
     */
    public function getMapPayload(int $studentId, array $filters = [], bool $isParentView = false, ?string $returnTo = null): array {
        $user = get_userdata($studentId);
        $displayName = $user instanceof WP_User ? $user->display_name : 'Student';
        $targetExam = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true))) ?: 'JEE';

        $hasAccess = $this->entitlementRepo->hasAccess($studentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');

        if (!$hasAccess) {
            return [
                'has_access'       => false,
                'student'          => [
                    'id'          => $studentId,
                    'name'        => $displayName,
                    'target_exam' => $targetExam,
                ],
                'subjects'         => [],
                'filter_options'   => $this->practiceRepo->getFilterOptions(),
                'active_filters'   => $filters,
                'total_sets'       => 0,
                'is_parent_view'   => $isParentView,
                'return_to'        => $returnTo,
                'message'          => 'Active REINFORCE entitlement required.',
            ];
        }

        $mapData = $this->practiceRepo->getTopicMapData($studentId, $filters, $returnTo, $isParentView);
        $filterOptions = $this->practiceRepo->getFilterOptions();

        return [
            'has_access'       => true,
            'student'          => [
                'id'          => $studentId,
                'name'        => $displayName,
                'target_exam' => $targetExam,
            ],
            'subjects'         => $mapData['subjects'],
            'total_sets'       => $mapData['total_sets'],
            'filter_options'   => $filterOptions,
            'active_filters'   => $filters,
            'is_parent_view'   => $isParentView,
            'return_to'        => $returnTo,
        ];
    }

    /**
     * Get filter options standalone.
     *
     * @return array
     */
    public function getFilterOptions(): array {
        return $this->practiceRepo->getFilterOptions();
    }

    /**
     * Get filtered sets flat list.
     *
     * @param int $studentId
     * @param array $filters
     * @param string|null $returnTo
     * @param bool $isParentView
     * @return array
     */
    public function getFilteredSets(int $studentId, array $filters = [], ?string $returnTo = null, bool $isParentView = false): array {
        return $this->practiceRepo->getPublishedPracticeSets($studentId, $filters, $returnTo, $isParentView);
    }
}
