<?php
namespace CNM\Dashboard\Modules\StudyPlanner\Services;

use CNM\Dashboard\Modules\StudyPlanner\Database\StudyPlannerRepository;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Contracts\CacheInterface;
use Exception;

/**
 * Service orchestrating Study Planner execution tasks, calculations, and cache invalidation flows.
 */
class StudyPlannerService {
    protected StudyPlannerRepository $repository;
    protected ?EventDispatcherInterface $dispatcher;
    protected ?CacheInterface $cache;

    /**
     * Constructor.
     *
     * @param StudyPlannerRepository        $repository
     * @param EventDispatcherInterface|null $dispatcher
     * @param CacheInterface|null           $cache
     */
    public function __construct(
        StudyPlannerRepository $repository,
        ?EventDispatcherInterface $dispatcher = null,
        ?CacheInterface $cache = null
    ) {
        $this->repository = $repository;
        $this->dispatcher = $dispatcher;
        $this->cache = $cache;
    }

    /**
     * Create a new Study Planner task with validation checks.
     *
     * @param int   $studentId
     * @param array $params
     * @return int Task ID
     * @throws Exception
     */
    public function createTask(int $studentId, array $params): int {
        if (empty($params['task_title'])) {
            throw new Exception("Task title is required.");
        }
        if (strlen($params['task_title']) > 255) {
            throw new Exception("Task title cannot exceed 255 characters.");
        }
        if (empty($params['subject_tag'])) {
            throw new Exception("Subject category tag is required.");
        }
        if (empty($params['due_date'])) {
            throw new Exception("Due date/time is required.");
        }

        $dueDateTimestamp = strtotime($params['due_date']);
        if (!$dueDateTimestamp) {
            throw new Exception("Invalid due date format.");
        }

        $estimatedMinutes = isset($params['estimated_minutes']) ? (int) $params['estimated_minutes'] : 30;
        if ($estimatedMinutes < 10 || $estimatedMinutes > 480) {
            throw new Exception("Estimated minutes must be between 10 and 480.");
        }

        $data = [
            'student_id'           => $studentId,
            'task_title'           => sanitize_text_field($params['task_title']),
            'task_description'     => !empty($params['task_description']) ? sanitize_textarea_field($params['task_description']) : null,
            'subject_id'           => !empty($params['subject_id']) ? (int) $params['subject_id'] : null,
            'topic_id'             => !empty($params['topic_id']) ? (int) $params['topic_id'] : null,
            'sub_topic_id'         => !empty($params['sub_topic_id']) ? (int) $params['sub_topic_id'] : null,
            'subject_tag'          => sanitize_text_field($params['subject_tag']),
            'due_date'             => date('Y-m-d H:i:s', $dueDateTimestamp),
            'estimated_minutes'    => $estimatedMinutes,
            'actual_minutes'       => 0,
            'status'               => 'planned',
            'completion_percent'   => 0.0,
            'focus_sessions_count' => 0,
            'created_at'           => current_time('mysql'),
            'updated_at'           => current_time('mysql')
        ];

        $taskId = $this->repository->insert($data);
        if (!$taskId) {
            throw new Exception("Failed to insert task record into the database.");
        }

        $this->clearCache($studentId);

        return (int) $taskId;
    }

    /**
     * Update task status (e.g. Toggle complete, missed, rescheduled).
     *
     * @param int    $studentId
     * @param int    $taskId
     * @param string $status
     * @param float  $completionPercent
     * @return bool
     * @throws Exception
     */
    public function updateTaskStatus(int $studentId, int $taskId, string $status, float $completionPercent = 0.0): bool {
        $task = $this->repository->find($taskId);
        if (!$task || (int) $task->student_id !== $studentId) {
            throw new Exception("Task not found or access denied.");
        }

        $validStatuses = ['planned', 'in_progress', 'completed', 'missed', 'rescheduled'];
        if (!in_array($status, $validStatuses, true)) {
            throw new Exception("Invalid task status: [{$status}].");
        }

        $data = [
            'status'     => $status,
            'updated_at' => current_time('mysql')
        ];

        if ($status === 'completed') {
            $data['completion_percent'] = 100.0;
            $data['completed_at'] = current_time('mysql');
        } else {
            $data['completion_percent'] = min(100.0, max(0.0, $completionPercent));
            if ($status === 'planned' || $status === 'in_progress') {
                $data['completed_at'] = null; // Clear if reverted
            }
        }

        if ($status === 'rescheduled') {
            $data['reschedule_count'] = (int) ($task->reschedule_count ?? 0) + 1;
        }

        $updated = $this->repository->update($taskId, $data);
        if ($updated) {
            $this->clearCache($studentId);
            $this->triggerReadinessRecalculation($studentId);

            // Award persistent XP if completed
            if ($status === 'completed') {
                $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
                if ($xpService) {
                    $xpService->awardXP(
                        $studentId,
                        \CNM\Dashboard\Services\XPPolicy::STUDY_PLANNER,
                        'study_planner',
                        (string) $taskId
                    );
                }
            }
        }

        return $updated;
    }

    /**
     * Log distraction-free focus minutes into a task (Refocus Integration).
     *
     * @param int  $studentId
     * @param int  $taskId
     * @param int  $focusSeconds
     * @param bool $isCompleted
     * @return bool
     * @throws Exception
     */
    public function logFocusMinutes(int $studentId, int $taskId, int $focusSeconds, bool $isCompleted = false): bool {
        $task = $this->repository->find($taskId);
        if (!$task || (int) $task->student_id !== $studentId) {
            throw new Exception("Task not found or access denied.");
        }

        $addedMinutes = (int) round($focusSeconds / 60);
        $newActualMinutes = (int) $task->actual_minutes + $addedMinutes;
        $newSessionsCount = (int) $task->focus_sessions_count + 1;

        $data = [
            'actual_minutes'       => $newActualMinutes,
            'focus_sessions_count' => $newSessionsCount,
            'updated_at'           => current_time('mysql')
        ];

        if ($isCompleted) {
            $data['status'] = 'completed';
            $data['completion_percent'] = 100.0;
            $data['completed_at'] = current_time('mysql');
        } else {
            $data['status'] = 'in_progress';
            // Calculate progress based on actual focus vs estimated time
            $estimated = (int) $task->estimated_minutes;
            $progress = $estimated > 0 ? ($newActualMinutes / $estimated) * 100 : 0.0;
            $data['completion_percent'] = min(99.0, round($progress, 1)); // Cap at 99% until fully marked completed
        }

        $updated = $this->repository->update($taskId, $data);
        if ($updated) {
            $this->clearCache($studentId);
            $this->triggerReadinessRecalculation($studentId);
        }

        return $updated;
    }

    /**
     * Delete a task (hard wipe).
     *
     * @param int $studentId
     * @param int $taskId
     * @return bool
     * @throws Exception
     */
    public function deleteTask(int $studentId, int $taskId): bool {
        $task = $this->repository->find($taskId);
        if (!$task || (int) $task->student_id !== $studentId) {
            throw new Exception("Task not found or access denied.");
        }

        $deleted = $this->repository->delete($taskId);
        if ($deleted) {
            $this->clearCache($studentId);
            $this->triggerReadinessRecalculation($studentId);
        }

        return $deleted;
    }

    /**
     * Clean cache helper.
     *
     * @param int $studentId
     */
    protected function clearCache(int $studentId): void {
        if ($this->cache) {
            $this->cache->delete("dashboard:{$studentId}");
        } else {
            $cache = cnm_app(CacheInterface::class);
            if ($cache) {
                $cache->delete("dashboard:{$studentId}");
            }
        }
    }

    /**
     * Trigger readiness calculations recalculation.
     *
     * @param int $studentId
     */
    protected function triggerReadinessRecalculation(int $studentId): void {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class)) {
            try {
                $readinessService = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
                $readinessService->recalculateReadiness($studentId);
            } catch (Exception $e) {
                error_log("CNM Study Planner Service - Recalculate failed: " . $e->getMessage());
            }
        }
    }
}
