<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services;

/**
 * RewireRiseWidgetReadService
 *
 * Read-only query helper extracted from REWIRE, RISE, and Arena templates so
 * presentation templates contain zero direct `$wpdb` queries.
 */
class RewireRiseWidgetReadService
{
    /**
     * Hydrate read-only Arena visual telemetry from UnifiedXPEngine.
     *
     * @param int  $studentId
     * @param bool $isNeet
     * @return array<string, mixed>
     */
    public function getArenaVisualTelemetry(int $studentId, bool $isNeet): array
    {
        try {
            $arenaXpEngineClass = '\\CNM\\Dashboard\\Services\\Gamification\\UnifiedXPEngine';
            if (class_exists($arenaXpEngineClass)) {
                global $wpdb;
                $arenaXpEngine = new $arenaXpEngineClass($wpdb);
                if (method_exists($arenaXpEngine, 'getVisualTelemetry')) {
                    return (array) $arenaXpEngine->getVisualTelemetry($studentId, $isNeet);
                }
            }
        } catch (\Throwable $e) {
            return [];
        }

        return [];
    }

    /**
     * Fetch bug tracker history rows with decoded JSON payloads.
     *
     * @param int $studentId
     * @param int $limit
     * @return array<int, object>
     */
    public function getBugTrackerHistory(int $studentId, int $limit = 500): array
    {
        global $wpdb;
        $historyTable = $wpdb->prefix . 'cnm_universal_tool_history';

        $history = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$historyTable}
             WHERE student_id = %d AND tool_type = %s
             ORDER BY id DESC LIMIT %d",
            $studentId,
            'bug_tracker',
            max(1, $limit)
        )) ?: [];

        foreach ($history as $row) {
            if (isset($row->data)) {
                $row->data_decoded = json_decode((string) $row->data, true) ?: [];
            } else {
                $row->data_decoded = [];
            }
        }

        return $history;
    }

    /**
     * Fetch Identity Audit history rows with decoded `related_tools`.
     *
     * @param int $studentId
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getIdentityAuditHistory(int $studentId, int $limit = 50): array
    {
        global $wpdb;
        $tableAudits = $wpdb->prefix . 'cnm_identity_audits';

        $historyRecords = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$tableAudits} WHERE student_id = %d ORDER BY audit_id DESC LIMIT %d",
            $studentId,
            max(1, $limit)
        ), ARRAY_A) ?: [];

        foreach ($historyRecords as &$rec) {
            $rec['related_tools'] = json_decode((string) ($rec['related_tools'] ?? '[]'), true) ?: [];
        }
        unset($rec);

        return $historyRecords;
    }

    /**
     * Resolve the student's current daily mission goal cycle state.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    public function resolveDailyGoal(int $studentId): array
    {
        $target = (int) get_user_meta($studentId, 'cnm_daily_goal_target', true);
        if ($target < 1 || $target > 10) {
            $target = 3;
            update_user_meta($studentId, 'cnm_daily_goal_target', $target);
        }

        $cycleStart  = (string) get_user_meta($studentId, 'cnm_daily_goal_cycle_start', true);
        $completedAt = (string) get_user_meta($studentId, 'cnm_daily_goal_completed_at', true);

        if ($cycleStart === '') {
            $cycleStart = wp_date('Y-m-d') . ' 00:00:00';
            update_user_meta($studentId, 'cnm_daily_goal_cycle_start', $cycleStart);
        }

        $rawCount = $this->countCompletedMissionLaunchesSince($studentId, $cycleStart);

        if ($rawCount >= $target && $completedAt === '') {
            $completedAt = current_time('mysql');
            update_user_meta($studentId, 'cnm_daily_goal_completed_at', $completedAt);
        }

        if ($completedAt !== '') {
            $completedDateLocal = wp_date('Y-m-d', strtotime($completedAt));
            $todayLocal         = wp_date('Y-m-d');

            if ($completedDateLocal < $todayLocal) {
                $cycleStart  = $todayLocal . ' 00:00:00';
                $completedAt = '';
                update_user_meta($studentId, 'cnm_daily_goal_cycle_start', $cycleStart);
                update_user_meta($studentId, 'cnm_daily_goal_completed_at', '');

                $rawCount = $this->countCompletedMissionLaunchesSince($studentId, $cycleStart);
            }
        }

        return [
            'target'       => $target,
            'actual'       => $rawCount,
            'done'         => min($rawCount, $target),
            'completed'    => $rawCount >= $target,
            'cycle_start'  => $cycleStart,
            'completed_at' => $completedAt,
        ];
    }

    /**
     * Count distinct completed mission_launch entries since `$cycleStart`.
     */
    private function countCompletedMissionLaunchesSince(int $studentId, string $cycleStart): int
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_universal_tool_history';

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')))
               FROM {$table}
              WHERE student_id = %d
                AND tool_type  = 'mission_launch'
                AND status     = 'completed'
                AND created_at >= %s
                AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) IS NOT NULL
                AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')) != ''",
            $studentId,
            $cycleStart
        ));
    }

    /**
     * Fetch recent brain dump entries for a student.
     *
     * @param int $studentId
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getBrainDumps(int $studentId, int $limit = 50): array
    {
        global $wpdb;
        $tableDumps = $wpdb->prefix . 'cnm_brain_dumps';

        try {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableDumps} WHERE student_id = %d ORDER BY logged_at DESC LIMIT %d",
                $studentId,
                max(1, $limit)
            ), ARRAY_A) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetch recent exam readiness records for a student.
     *
     * @param int $studentId
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getExamReadinessRecords(int $studentId, int $limit = 50): array
    {
        global $wpdb;
        $tableReadiness = $wpdb->prefix . 'cnm_exam_readiness';

        try {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableReadiness} WHERE student_id = %d ORDER BY created_at DESC LIMIT %d",
                $studentId,
                max(1, $limit)
            ), ARRAY_A) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetch Fear Deconstructor assessment history for a student.
     *
     * @param int $studentId
     * @param int $limit
     * @return array<int, array<string, mixed>>
     */
    public function getFearDeconstructorHistory(int $studentId, int $limit = 30): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_fear_deconstructor';

        try {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC LIMIT %d",
                $studentId,
                max(1, $limit)
            ), ARRAY_A) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fetch Panic Detector assessment history for a student.
     *
     * @param int $studentId
     * @return array<int, array<string, mixed>>
     */
    public function getPanicDetectorHistory(int $studentId): array
    {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_panic_detector';

        try {
            return $wpdb->get_results(
                $wpdb->prepare("SELECT * FROM {$table} WHERE student_id = %d ORDER BY created_at DESC", $studentId),
                ARRAY_A
            ) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
