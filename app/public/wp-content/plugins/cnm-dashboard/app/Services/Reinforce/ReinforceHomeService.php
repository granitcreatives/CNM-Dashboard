<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Reinforce;

use CNM\Dashboard\Database\Reinforce\ReinforcePracticeRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use WP_User;

/**
 * REINFORCE Home Service
 *
 * Coordinates data assembly for the REINFORCE Home view:
 * practice stats, suggested next action, continue practice, and published sets.
 */
class ReinforceHomeService {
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
     * Build the complete data payload for REINFORCE Home.
     *
     * @param int $studentId
     * @param bool $isParentView
     * @param string|null $returnTo
     * @return array
     */
    public function getHomePayload(int $studentId, bool $isParentView = false, ?string $returnTo = null): array {
        $user = get_userdata($studentId);
        $displayName = $user instanceof WP_User ? $user->display_name : 'Student';
        $targetExam = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true))) ?: 'JEE';

        $hasAccess = $this->entitlementRepo->hasAccess($studentId, 'reinforce')
            || $this->entitlementRepo->hasAccess($studentId, 'full_cnm');

        if (!$hasAccess) {
            return [
                'has_access'       => false,
                'student'          => [
                    'id'           => $studentId,
                    'name'         => $displayName,
                    'target_exam'  => $targetExam,
                ],
                'stats'            => [
                    'total_sets_available'  => 0,
                    'sets_attempted'        => 0,
                    'sets_completed'        => 0,
                    'questions_attempted'   => 0,
                    'questions_correct'     => 0,
                    'accuracy_percentage'   => 0.0,
                    'reassessments_pending' => 0,
                ],
                'suggested_action' => null,
                'continue_sets'    => [],
                'published_sets'   => [],
                'is_parent_view'   => $isParentView,
                'return_to'        => $returnTo,
                'message'          => 'Active REINFORCE entitlement required.',
            ];
        }

        $stats = $this->practiceRepo->getStudentPracticeStats($studentId);
        $suggestedAction = $this->practiceRepo->getSuggestedNextAction($studentId, $returnTo, $isParentView);
        $continueSets = $this->practiceRepo->getContinuePracticeSets($studentId, 6, $returnTo, $isParentView);
        $publishedSets = $this->practiceRepo->getPublishedPracticeSets($studentId, [], $returnTo, $isParentView);

        // Group published sets by subject
        $setsBySubject = [];
        foreach ($publishedSets as $set) {
            $sKey = $set['subject_key'] ?: 'general';
            if (!isset($setsBySubject[$sKey])) {
                $setsBySubject[$sKey] = [
                    'subject_name' => $set['subject_name'],
                    'subject_key'  => $sKey,
                    'sets'         => [],
                ];
            }
            $setsBySubject[$sKey]['sets'][] = $set;
        }

        $battleground = [
            'subjects' => array_values($setsBySubject),
            'stats'    => $stats,
        ];

        return [
            'has_access'       => true,
            'student'          => [
                'id'           => $studentId,
                'name'         => $displayName,
                'target_exam'  => $targetExam,
            ],
            'stats'            => $stats,
            'suggested_action' => $suggestedAction,
            'continue_sets'    => $continueSets,
            'published_sets'   => $publishedSets,
            'sets_by_subject'  => array_values($setsBySubject),
            'battleground'     => $battleground,
            'is_parent_view'   => $isParentView,
            'return_to'        => $returnTo,
        ];
    }
}
