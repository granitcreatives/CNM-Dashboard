<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Rise;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use WP_User;

/**
 * Service for RISE Timed Rehearsal Engine (Slice 8).
 *
 * Enforces:
 * - Strict student privacy & cross-student access isolation (403 on cross-student).
 * - Parent read-only access (403 parent_write_forbidden on write operations).
 * - Entitlement gating for the RISE programme (403 rise_entitlement_required).
 * - Server-authoritative timer and concurrency validation.
 * - Clean separation between scored outcomes and self-reflection debriefs.
 */
class RiseRehearsalService
{
    protected RiseRehearsalRepository $repo;
    protected ?AuthorizationService $auth;
    protected EntitlementRepository $entRepo;

    public function __construct(
        ?RiseRehearsalRepository $repo = null,
        ?AuthorizationService $auth = null,
        ?EntitlementRepository $entRepo = null
    ) {
        $this->repo = $repo ?? new RiseRehearsalRepository();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->entRepo = $entRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    public function getRepository(): RiseRehearsalRepository
    {
        return $this->repo;
    }

    /**
     * Check if student has active access to RISE.
     */
    public function hasEntitlement(int $studentId): bool
    {
        if ($this->auth !== null && method_exists($this->auth, 'hasStudentProductAccess')) {
            return $this->auth->hasStudentProductAccess($studentId, 'rise');
        }
        return $this->entRepo->hasAccess($studentId, 'rise');
    }

    /**
     * Assert access permissions for caller and target student.
     *
     * @param int $currentUserId
     * @param int $targetStudentId
     * @param string $action 'read' | 'write'
     * @throws RuntimeException
     */
    public function assertAccess(int $currentUserId, int $targetStudentId, string $action = 'read', string $subtoolKey = 'rise_cockpit'): void
    {
        if ($currentUserId <= 0) {
            throw new RuntimeException('Authentication required.', 401);
        }

        $user = get_userdata($currentUserId);
        $roles = $user ? (array)$user->roles : [];
        $isAdmin = user_can($currentUserId, 'manage_options') || in_array('administrator', $roles, true);
        $isParent = function_exists('cnm_user_has_parent_role')
            ? cnm_user_has_parent_role($user)
            : (in_array('parent', $roles, true) || in_array('cnm_parent', $roles, true));

        // Strict parent write protection
        if ($action === 'write' && $isParent && !$isAdmin) {
            throw new RuntimeException('Parent accounts have read-only access.', 403);
        }

        // Cross-student privacy protection
        if (!$isAdmin) {
            if ($isParent) {
                // Verify linked mapping
                global $wpdb;
                $mapTable = $wpdb->prefix . 'cnm_parent_student_mappings';
                $isLinked = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$mapTable} WHERE parent_id = %d AND student_id = %d",
                    $currentUserId,
                    $targetStudentId
                ));
                if ($isLinked <= 0) {
                    throw new RuntimeException('Access denied: You are not authorized to view this student.', 403);
                }
            } else {
                // Student role: strictly self-only
                if ($currentUserId !== $targetStudentId) {
                    throw new RuntimeException('Access denied: Cross-student access is strictly forbidden.', 403);
                }
            }
        }

        // Entitlement check
        if (!$this->hasEntitlement($targetStudentId) && !$isAdmin) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'rise', $subtoolKey, ($action === 'write'))
                : ['allowed' => false];
            if (empty($subtoolAccess['allowed'])) {
                $errCode = $subtoolAccess['error_code'] ?? 'rise_entitlement_required';
                $errMsg = ($errCode === 'trial_expired_upgrade_required')
                    ? 'Your 7-day free trial has expired. Upgrade to CNM Pro to make changes.'
                    : 'RISE programme entitlement required to access timed rehearsals.';
                throw new RuntimeException($errMsg, 403);
            }
        }
    }

    /**
     * Load Performance Home data.
     * Contains next/active rehearsal and historical evidence.
     * Strictly avoids unsupported diagnostic readiness claims!
     */
    public function getHomePayload(int $currentUserId, int $targetStudentId, bool $isParentView = false): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_home_preview');

        $activeRow = $this->repo->findActiveForStudent($targetStudentId);
        $activeRehearsal = $activeRow ? $this->repo->present($activeRow, $isParentView) : null;

        $historyRows = $this->repo->listForStudent($targetStudentId, 30);
        $history = array_map(fn($r) => $this->repo->present($r, $isParentView), $historyRows);

        $completedAttempts = array_filter($history, fn($h) => in_array($h['status'], [
            RiseRehearsalRepository::STATUS_SUBMITTED,
            RiseRehearsalRepository::STATUS_EXPIRED,
        ], true));

        $totalCompleted = count($completedAttempts);
        $totalTimeSeconds = 0;
        $totalScores = 0.0;
        $totalMaxScores = 0.0;

        foreach ($completedAttempts as $a) {
            $totalTimeSeconds += (int)($a['elapsed_seconds'] ?? 0);
            $totalScores += (float)($a['score_obtained'] ?? 0.0);
            $totalMaxScores += (float)($a['max_score'] ?? 0.0);
        }

        $overallAccuracy = $totalMaxScores > 0 ? round(($totalScores / $totalMaxScores) * 100, 1) : 0.0;

        return [
            'has_access'          => true,
            'is_parent_view'      => $isParentView,
            'student_id'          => $targetStudentId,
            'active_rehearsal'    => $activeRehearsal,
            'history'             => $history,
            'available_templates' => $this->repo->getCuratedTemplates(),
            'evidence_summary'    => [
                'total_completed_rehearsals' => $totalCompleted,
                'total_time_seconds'         => $totalTimeSeconds,
                'total_time_formatted'       => $this->formatDuration($totalTimeSeconds),
                'total_score_obtained'       => $totalScores,
                'total_max_score'            => $totalMaxScores,
                'overall_score_percentage'   => $overallAccuracy,
                'notice'                     => 'All statistics reflect actual completed examination attempts with explicit denominators.',
            ],
        ];
    }

    /**
     * Start a new rehearsal attempt.
     */
    public function startRehearsal(int $studentId, array $data, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        $isFixture = !empty($options['is_fixture']);

        return $this->repo->start($studentId, $data, $actionId, $expectedRev, $isFixture);
    }

    /**
     * Fetch a rehearsal attempt with student privacy check.
     */
    public function getRehearsal(string $uid, int $studentId, bool $isParentView = false): array
    {
        $row = $this->repo->getRowByUid($uid, $studentId);
        if (!$row) {
            // Check if UID belongs to another student for privacy violation diagnosis
            $anyRow = $this->repo->getRowByUidAnyStudent($uid);
            if ($anyRow && (int)$anyRow['student_id'] !== $studentId) {
                throw new RuntimeException('Access denied: You do not own this rehearsal attempt.', 403);
            }
            throw new RuntimeException('Rehearsal attempt not found.', 404);
        }

        $row = $this->repo->settleTimeoutIfExpired($row);
        return $this->repo->present($row, $isParentView);
    }

    /**
     * Record student response choice.
     */
    public function saveAnswer(int $studentId, string $uid, int $questionId, string $choiceId, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;

        return $this->repo->recordAnswer($studentId, $uid, $questionId, $choiceId, $actionId, $expectedRev);
    }

    /**
     * Toggle flag on question.
     */
    public function toggleFlag(int $studentId, string $uid, int $questionId, bool $flagged, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;

        return $this->repo->toggleFlag($studentId, $uid, $questionId, $flagged, $actionId, $expectedRev);
    }

    /**
     * Finalize and submit rehearsal.
     */
    public function submitRehearsal(int $studentId, string $uid, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;

        return $this->repo->submit($studentId, $uid, $actionId, $expectedRev);
    }

    /**
     * Save student debrief self-reflection.
     */
    public function saveDebrief(int $studentId, string $uid, array $reflection, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;

        return $this->repo->recordDebrief($studentId, $uid, $reflection, $actionId, $expectedRev);
    }

    public function formatDuration(int $seconds): string
    {
        $h = (int)floor($seconds / 3600);
        $m = (int)floor(($seconds % 3600) / 60);
        $s = $seconds % 60;
        if ($h > 0) {
            return sprintf('%dh %02dm', $h, $m);
        }
        return sprintf('%dm %02ds', $m, $s);
    }
}
