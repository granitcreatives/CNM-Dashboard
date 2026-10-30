<?php
namespace CNM\Dashboard\Services;

/**
 * Service orchestrating Meaningful Active Study Day evaluations.
 * Consolidates all criteria to prevent system gaming.
 */
class StudyActivityService {
    protected $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Get all unique meaningful active study days (dates) for a student.
     * A day counts as an active study day if:
     * A) At least 1 Focus Session with duration >= 25 minutes (1500 seconds)
     * OR
     * B) At least 1 Test Submitted
     * OR
     * C) At least 2 Missions Completed on that day
     * OR
     * D) Full RISE Routine Completed (morning, study, and evening routines all complete)
     *
     * @param int $studentId
     * @param int|null $days Limit search window to last X days
     * @return array Unique date strings (Y-m-d)
     */
    public function getMeaningfulStudyDays(int $studentId, ?int $days = null): array {
        if ($studentId <= 0) {
            return [];
        }

        $table_tests = $this->wpdb->prefix . 'cnm_test_scores';
        $table_focus = $this->wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $this->wpdb->prefix . 'cnm_daily_missions';
        $table_rise = $this->wpdb->prefix . 'cnm_rise_logs';

        $meaningfulDays = [];

        // A) Focus sessions >= 25 minutes (1500 seconds)
        $qFocus = "SELECT DISTINCT DATE(completed_at) as date_val FROM {$table_focus} WHERE student_id = %d AND duration_seconds >= 1500";
        if ($days !== null) {
            $qFocus .= $this->wpdb->prepare(" AND completed_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
        }
        $focusResults = $this->wpdb->get_results($this->wpdb->prepare($qFocus, $studentId));
        if (!empty($focusResults)) {
            foreach ($focusResults as $row) {
                $date = $row->date_val ?? (isset($row->completed_at) ? date('Y-m-d', strtotime($row->completed_at)) : null);
                if ($date) {
                    $meaningfulDays[$date] = true;
                }
            }
        }

        // B) Tests submitted
        $qTests = "SELECT DISTINCT DATE(submitted_at) as date_val FROM {$table_tests} WHERE student_id = %d";
        if ($days !== null) {
            $qTests .= $this->wpdb->prepare(" AND submitted_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
        }
        $testResults = $this->wpdb->get_results($this->wpdb->prepare($qTests, $studentId));
        if (!empty($testResults)) {
            foreach ($testResults as $row) {
                $date = $row->date_val ?? (isset($row->submitted_at) ? date('Y-m-d', strtotime($row->submitted_at)) : null);
                if ($date) {
                    $meaningfulDays[$date] = true;
                }
            }
        }

        // C) Combined: At least 2 missions completed AND full RISE routines completed on same day
        // 1. Get dates with >= 2 completed missions (from legacy cnm_daily_missions OR canonical power_planner/default)
        $qMissions = "SELECT DATE(assigned_date) as date_val 
                      FROM {$table_missions} 
                      WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')";
        if ($days !== null) {
            $qMissions .= $this->wpdb->prepare(" AND assigned_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
        }
        $qMissions .= " GROUP BY DATE(assigned_date) HAVING COUNT(*) >= 2";
        $missionDates = $this->wpdb->get_col($this->wpdb->prepare($qMissions, $studentId)) ?: [];

        $tableTools = $this->wpdb->prefix . 'cnm_universal_tool_states';
        $plannerJson = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT data FROM {$tableTools} WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' LIMIT 1",
            $studentId
        ));
        if (is_string($plannerJson) && $plannerJson !== '') {
            $plannerDecoded = json_decode($plannerJson, true);
            if (is_array($plannerDecoded['planner'] ?? null)) {
                $cutoffDate = ($days !== null) ? date('Y-m-d', strtotime("-{$days} days")) : null;
                foreach ($plannerDecoded['planner'] as $dKey => $dObj) {
                    $dStr = (string) $dKey;
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dStr)) {
                        continue;
                    }
                    if ($cutoffDate !== null && $dStr < $cutoffDate) {
                        continue;
                    }
                    if (empty($dObj['blocks']) || !is_array($dObj['blocks'])) {
                        continue;
                    }
                    $completedOnDay = 0;
                    foreach ($dObj['blocks'] as $blk) {
                        if (!is_array($blk)) {
                            continue;
                        }
                        $st = strtolower((string) ($blk['status'] ?? ''));
                        if ($st === 'cancelled') {
                            continue;
                        }
                        if (!empty($blk['is_completed']) || in_array($st, ['completed', 'done', 'complete'], true)) {
                            $completedOnDay++;
                        }
                    }
                    if ($completedOnDay >= 2 && !in_array($dStr, $missionDates, true)) {
                        $missionDates[] = $dStr;
                    }
                }
            }
        }

        // 2. Get dates with full RISE routines (Morning + Study + Evening all = 1)
        $qRise = "SELECT logged_date as date_val 
                  FROM {$table_rise} 
                  WHERE student_id = %d AND morning_routine_completed = 1 AND study_routine_completed = 1 AND evening_routine_completed = 1";
        if ($days !== null) {
            $qRise .= $this->wpdb->prepare(" AND logged_date >= DATE_SUB(CURDATE(), INTERVAL %d DAY)", $days);
        }
        $riseDates = $this->wpdb->get_col($this->wpdb->prepare($qRise, $studentId)) ?: [];

        // Find intersection of mission dates and RISE routine dates
        $combinedDates = array_intersect($missionDates, $riseDates);
        foreach ($combinedDates as $date) {
            if ($date) {
                $meaningfulDays[$date] = true;
            }
        }

        return array_keys($meaningfulDays);
    }

    /**
     * Check if a specific date is a meaningful study day.
     *
     * @param int $studentId
     * @param string $date (Y-m-d)
     * @return bool
     */
    public function isMeaningfulStudyDay(int $studentId, string $date): bool {
        $days = $this->getMeaningfulStudyDays($studentId);
        return in_array($date, $days);
    }
}
