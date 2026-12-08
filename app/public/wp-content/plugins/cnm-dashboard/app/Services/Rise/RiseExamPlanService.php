<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Rise;

use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\Rise\RiseExamPlanRepository;
use CNM\Dashboard\Database\Rise\RiseRehearsalRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Service for RISE Debrief, Strategy, Calm Routine & Exam-Day Plan (Slice 9).
 *
 * Enforces:
 * - Strict parent write protection (403 on parent write).
 * - Cross-student privacy isolation (403 on cross-student).
 * - Entitlement verification for RISE programme.
 * - Non-clinical calm protocols with accessible pause/exit.
 * - Real exam logistics verified against standard official policies.
 * - Explicit-denominator performance analytics and debrief insights.
 */
class RiseExamPlanService
{
    protected RiseExamPlanRepository $planRepo;
    protected RiseRehearsalRepository $rehearsalRepo;
    protected ?AuthorizationService $auth;
    protected EntitlementRepository $entRepo;

    public function __construct(
        ?RiseExamPlanRepository $planRepo = null,
        ?RiseRehearsalRepository $rehearsalRepo = null,
        ?AuthorizationService $auth = null,
        ?EntitlementRepository $entRepo = null
    ) {
        $this->planRepo = $planRepo ?? new RiseExamPlanRepository();
        $this->rehearsalRepo = $rehearsalRepo ?? new RiseRehearsalRepository();
        $this->auth = $auth ?? (function_exists('cnm_app') ? cnm_app(AuthorizationService::class) : null);
        $this->entRepo = $entRepo ?? (function_exists('cnm_app') ? cnm_app(EntitlementRepository::class) : new EntitlementRepository());
    }

    public function getPlanRepository(): RiseExamPlanRepository
    {
        return $this->planRepo;
    }

    public function getRehearsalRepository(): RiseRehearsalRepository
    {
        return $this->rehearsalRepo;
    }

    public function hasEntitlement(int $studentId): bool
    {
        if ($this->auth !== null && method_exists($this->auth, 'hasStudentProductAccess')) {
            return $this->auth->hasStudentProductAccess($studentId, 'rise');
        }
        return $this->entRepo->hasAccess($studentId, 'rise');
    }

    public function assertAccess(int $currentUserId, int $targetStudentId, string $action = 'read', string $subtoolKey = 'rise_exam_plan_preview'): void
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

        if ($action === 'write' && $isParent && !$isAdmin) {
            throw new RuntimeException('Parent accounts have read-only access.', 403);
        }

        if (!$isAdmin) {
            if ($isParent) {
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
                if ($currentUserId !== $targetStudentId) {
                    throw new RuntimeException('Access denied: Cross-student access is strictly forbidden.', 403);
                }
            }
        }

        if (!$this->hasEntitlement($targetStudentId) && !$isAdmin) {
            $subtoolAccess = function_exists('cnm_evaluate_subtool_access')
                ? cnm_evaluate_subtool_access($targetStudentId, 'rise', $subtoolKey, ($action === 'write'))
                : ['allowed' => false];
            if (empty($subtoolAccess['allowed'])) {
                $errCode = $subtoolAccess['error_code'] ?? 'rise_entitlement_required';
                $errMsg = ($errCode === 'trial_expired_upgrade_required')
                    ? 'Your 7-day free trial has expired. Upgrade to CNM Pro to make changes.'
                    : 'RISE programme entitlement required.';
                throw new RuntimeException($errMsg, 403);
            }
        }
    }

    public function getExamPlanPayload(int $currentUserId, int $targetStudentId, string $examType = 'JEE', bool $isParent = false): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_exam_plan_preview');
        $planRow = $this->planRepo->getPlanRow($targetStudentId, $examType);
        if (!$planRow) {
            $planRow = $this->planRepo->buildDefaultPlanInMemory($targetStudentId, $examType);
        }
        $planData = $this->planRepo->present($planRow, $isParent);

        return [
            'plan'           => $planData,
            'student_id'     => $targetStudentId,
            'exam_type'      => $examType,
            'is_parent_view' => $isParent,
        ];
    }

    public function getExamPlan(int $studentId, string $examType = 'JEE'): array
    {
        $payload = $this->getExamPlanPayload($studentId, $studentId, $examType);
        return $payload['plan'] ?? [];
    }

    public function saveTacticalState(int $studentId, string $examType, array $tacticalData, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        $res = $this->planRepo->saveTacticalState($studentId, $examType, $tacticalData, $actionId, $expectedRev);
        $res['success'] = true;
        return $res;
    }

    public function saveLogistics(int $studentId, string $examType, array $checklist, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        return $this->planRepo->saveLogistics($studentId, $examType, $checklist, $actionId, $expectedRev);
    }

    public function saveSectionStrategy(int $studentId, string $examType, array $strategy, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        return $this->planRepo->saveSectionStrategy($studentId, $examType, $strategy, $actionId, $expectedRev);
    }

    public function saveCalmProtocol(int $studentId, string $examType, array $calm, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        return $this->planRepo->saveCalmProtocol($studentId, $examType, $calm, $actionId, $expectedRev);
    }

    public function saveRecallExercises(int $studentId, string $examType, array $exercises, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        return $this->planRepo->saveRecallExercises($studentId, $examType, $exercises, $actionId, $expectedRev);
    }

    public function handoffToPlanner(int $studentId, string $examType, array $task, array $options): array
    {
        $actionId = $options['action_id'] ?? '';
        $expectedRev = $options['expected_revision'] ?? null;
        return $this->planRepo->handoffToPlanner($studentId, $examType, $task, $actionId, $expectedRev);
    }

    public function getDebriefAnalytics(int $currentUserId, int $targetStudentId, bool $isParent = false): array
    {
        $this->assertAccess($currentUserId, $targetStudentId, 'read', 'rise_analytics');
        $analytics = $this->rehearsalRepo->getDebriefAnalytics($targetStudentId, $isParent);

        return [
            'analytics'      => $analytics,
            'student_id'     => $targetStudentId,
            'is_parent_view' => $isParent,
        ];
    }
}
