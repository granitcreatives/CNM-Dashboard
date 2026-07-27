<?php
namespace CNM\Dashboard\Modules\StudyPlanner\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for handling cnm_study_planners CRUD operations and metrics calculations.
 */
class StudyPlannerRepository extends BaseRepository {
    protected string $tableName = 'cnm_study_planners';

    /**
     * Get active task listings for a student with optional filters.
     *
     * @param int    $studentId
     * @param array  $filters
     * @return array
     */
    public function getTasks(int $studentId, array $filters = []): array {
        $table = $this->getTableName();
        $conditions = ["student_id = %d"];
        $values = [$studentId];

        if (!empty($filters['subject_tag'])) {
            $conditions[] = "subject_tag = %s";
            $values[] = sanitize_text_field($filters['subject_tag']);
        }

        if (!empty($filters['status'])) {
            $conditions[] = "status = %s";
            $values[] = sanitize_text_field($filters['status']);
        }

        if (!empty($filters['date_start']) && !empty($filters['date_end'])) {
            $conditions[] = "due_date BETWEEN %s AND %s";
            $values[] = sanitize_text_field($filters['date_start']);
            $values[] = sanitize_text_field($filters['date_end']);
        }

        $where = implode(' AND ', $conditions);
        $query = $this->db->prepare(
            "SELECT * FROM {$table} WHERE {$where} ORDER BY due_date ASC",
            ...$values
        );

        return $this->db->get_results($query) ?: [];
    }

    /**
     * Get summary metrics for a student's study activities for the current day.
     *
     * @param int    $studentId
     * @param string $dateStr (Y-m-d format)
     * @return array
     */
    public function getDailyMetricsSummary(int $studentId, string $dateStr): array {
        $table = $this->getTableName();

        // 1. Fetch Today's Planned & Completed Minutes
        // Today is bounded by 00:00:00 to 23:59:59
        $start = $dateStr . ' 00:00:00';
        $end   = $dateStr . ' 23:59:59';

        $queryTimes = $this->db->prepare(
            "SELECT 
                SUM(estimated_minutes) as planned_min, 
                SUM(actual_minutes) as completed_min,
                COUNT(id) as total_tasks,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks
             FROM {$table} 
             WHERE student_id = %d AND due_date BETWEEN %s AND %s",
            $studentId,
            $start,
            $end
        );

        $times = $this->db->get_row($queryTimes);

        // 2. Fetch Overdue Tasks Count
        // Overdue tasks are tasks where due_date < start of today, and status is NOT 'completed'
        $queryOverdue = $this->db->prepare(
            "SELECT COUNT(id) FROM {$table} 
             WHERE student_id = %d AND due_date < %s AND status != 'completed'",
            $studentId,
            $start
        );
        $overdueCount = (int) $this->db->get_var($queryOverdue);

        // 3. Fetch Total Pending Tasks Count (For all time)
        $queryPending = $this->db->prepare(
            "SELECT COUNT(id) FROM {$table} 
             WHERE student_id = %d AND status NOT IN ('completed', 'missed')",
            $studentId
        );
        $pendingCount = (int) $this->db->get_var($queryPending);

        $planned = (int) ($times->planned_min ?? 0);
        $completed = (int) ($times->completed_min ?? 0);
        $totalTodayTasks = (int) ($times->total_tasks ?? 0);
        $completedTodayTasks = (int) ($times->completed_tasks ?? 0);

        // Calculate Execution % based on tasks completed vs planned today
        $executionPercent = 0.0;
        if ($totalTodayTasks > 0) {
            $executionPercent = round(($completedTodayTasks / $totalTodayTasks) * 100, 1);
        }

        return [
            'today_planned_minutes'   => $planned,
            'today_completed_minutes' => $completed,
            'pending_tasks_count'     => $pendingCount,
            'overdue_tasks_count'     => $overdueCount,
            'today_execution_percent' => $executionPercent
        ];
    }
}
