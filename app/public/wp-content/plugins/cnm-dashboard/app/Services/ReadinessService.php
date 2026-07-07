<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\ReadinessServiceInterface;
use CNM\Dashboard\DTOs\ReadinessDTO;

/**
 * Real database-driven implementation for Readiness Service.
 */
class ReadinessService implements ReadinessServiceInterface {
    /**
     * Retrieve the readiness summary for a student.
     *
     * @param int $userId
     * @return ReadinessDTO
     */
    public function getReadinessSummary(int $userId): ReadinessDTO {
        $moduleService = cnm_app(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessService::class);
        $readiness = $moduleService->getReadiness($userId);

        global $wpdb;
        $table_tests = $wpdb->prefix . 'cnm_test_scores';
        $table_focus = $wpdb->prefix . 'cnm_focus_sessions';
        $table_missions = $wpdb->prefix . 'cnm_daily_missions';
        $table_dumps = $wpdb->prefix . 'cnm_brain_dump_logs';
        $table_rewire = $wpdb->prefix . 'cnm_rewire_logs';
        $table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';

        $testsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_tests} WHERE student_id = %d", $userId));
        $focusCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_focus} WHERE student_id = %d", $userId));
        $missionsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_missions} WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')", $userId));
        $dumpsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_dumps} WHERE student_id = %d", $userId));
        $rewiresCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_rewire} WHERE student_id = %d", $userId));
        $weaknessesCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table_weakness} WHERE student_id = %d", $userId));

        $telemetryExists = ($testsCount > 0 || $focusCount > 0 || $missionsCount > 0 || $dumpsCount > 0 || $rewiresCount > 0 || $weaknessesCount > 0);

        $isCalculated = $telemetryExists;
        $displayText = $telemetryExists ? null : 'Not Calculated Yet';
        $explanation = $telemetryExists ? null : 'Complete your first study activity to activate your RISE Score.';

        if ($readiness) {
            return new ReadinessDTO(
                (int) $readiness->readinessScore,
                (string) ($telemetryExists ? $readiness->readinessState : 'Getting Started'),
                (string) $readiness->lastCalculatedAt,
                $isCalculated,
                $displayText,
                $explanation
            );
        } else {
            // Trigger recalculation if no record exists to initialize it
            $recalculated = $moduleService->recalculateReadiness($userId);
            return new ReadinessDTO(
                (int) $recalculated->readinessScore,
                (string) ($telemetryExists ? $recalculated->readinessState : 'Getting Started'),
                (string) $recalculated->lastCalculatedAt,
                $isCalculated,
                $displayText,
                $explanation
            );
        }
    }
}
