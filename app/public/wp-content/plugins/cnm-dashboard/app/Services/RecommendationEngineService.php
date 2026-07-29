<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;

/**
 * RecommendationEngineService / CNMRecommendationEngine
 *
 * Centralised recommendation layer for CNM Student OS REWIRE & REFOCUS modules.
 * Determines the student's next best action dynamically from database history
 * and behavioural state.
 *
 * Possible outputs:
 * - 'mission-launch'
 * - 'power-zone'
 * - 'focus-block'
 * - 'reset-engine'
 * - 'bug-tracker'
 */
class RecommendationEngineService {

    /**
     * Get next best action for a student based on real DB state.
     *
     * @param int $studentId
     * @return string
     */
    public static function getNextBestAction(int $studentId): string {
        global $wpdb;
        $historyTable = $wpdb->prefix . 'cnm_universal_tool_history';
        $todayLocal   = wp_date('Y-m-d');
        $thirtyMinAgo = wp_date('Y-m-d H:i:s', time() - 1800);

        // 1. Check if there is an active in-progress recovery timer in reset_engine
        $activeReset = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'in_progress'
              ORDER BY created_at DESC LIMIT 1",
            $studentId
        ));
        if ($activeReset) {
            return 'reset-engine';
        }

        // 2. Check recent reset_engine completed entry (last 30 mins)
        $recentReset = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'
                AND created_at >= %s
              ORDER BY created_at DESC LIMIT 1",
            $studentId, $thirtyMinAgo
        ));
        if ($recentReset) {
            // Check if student has launched/completed a focus session since this reset
            $focusAfterReset = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$historyTable}
                  WHERE student_id = %d AND tool_type IN ('refocus', 'focus_session')
                    AND created_at >= %s",
                $studentId, $recentReset->created_at
            ));
            if (!$focusAfterReset) {
                return 'focus-block';
            }
        }

        // 3. Check recent bug_tracker entry (last 30 mins)
        $recentBug = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'bug_tracker'
                AND created_at >= %s
              ORDER BY created_at DESC LIMIT 1",
            $studentId, $thirtyMinAgo
        ));
        if ($recentBug) {
            $data = json_decode($recentBug->data ?? '{}', true) ?: [];
            $severity = strtolower($data['severity'] ?? '');
            $behaviors = is_array($data['behaviors'] ?? null) ? implode(' ', $data['behaviors']) : ($data['behaviors'] ?? '');
            $stoppedStudy = strtolower($data['stopped_study'] ?? '');

            // Severe cognitive distress or stopped study -> reset engine
            if ($severity === 'critical' || $severity === 'high' || $stoppedStudy === 'yes' || preg_match('/anxiety|overwhelmed|burnt out|tired/i', $behaviors)) {
                return 'reset-engine';
            }
            // Otherwise, direct to power-zone to fix academic leverage target
            return 'power-zone';
        }

        // 4. Check today's power_zone saved state
        $todayPz = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'power_zone'
                AND DATE(created_at) = %s
              ORDER BY created_at DESC LIMIT 1",
            $studentId, $todayLocal
        ));
        if ($todayPz) {
            // Check if focus block was launched since power_zone entry today
            $focusCount = $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$historyTable}
                  WHERE student_id = %d AND tool_type IN ('refocus', 'focus_session')
                    AND created_at >= %s",
                $studentId, $todayPz->created_at
            ));
            if (!$focusCount) {
                return 'focus-block';
            }
        }

        // 5. Check today's mission_launch plan
        $todayPlan = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'mission_launch'
                AND DATE(created_at) = %s
              ORDER BY created_at DESC LIMIT 1",
            $studentId, $todayLocal
        ));
        if (!$todayPlan) {
            return 'mission-launch';
        }

        // Check if focus blocks completed today
        $todayFocusDone = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data, '$.entry_uuid')))
               FROM {$historyTable}
              WHERE student_id = %d AND tool_type = 'mission_launch' AND status = 'completed'
                AND DATE(created_at) = %s",
            $studentId, $todayLocal
        ));

        if ($todayFocusDone === 0) {
            return 'focus-block';
        }

        if ($todayFocusDone < 3) {
            return 'power-zone';
        }

        return 'mission-launch';
    }

    /**
     * Map recommendation action to SPA route hash tag.
     *
     * @param string $action
     * @return string
     */
    public static function getNextBestRoute(string $action): string {
        switch ($action) {
            case 'mission-launch':
                return 'rewire';
            case 'power-zone':
                return 'rewire-power-zone';
            case 'focus-block':
                return 'refocus';
            case 'reset-engine':
                return 'rewire-reset';
            case 'bug-tracker':
                return 'rewire-bugs';
            default:
                return 'rewire';
        }
    }
}

// Class alias for static call CNMRecommendationEngine::getNextBestAction($studentId)
if (!class_exists('CNMRecommendationEngine')) {
    class_alias('CNM\Dashboard\Services\RecommendationEngineService', 'CNMRecommendationEngine');
}
