<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Gamification;

use CNM\Dashboard\Services\XPService;

/**
 * Idempotent Retroactive XP Calibrator for Existing Students.
 *
 * When a student who studied in Simple Mode (or prior to Gamified Mode launch) switches into
 * Gamified Mode for the first time, computes a fair one-time career calibration credit from
 * verified canonical records without modifying any test score or universal tool state row.
 */
class RetroactiveXPCalibrator
{
    protected \wpdb $wpdb;
    protected XPService $xpService;

    public function __construct(?\wpdb $wpdb = null, ?XPService $xpService = null)
    {
        if ($wpdb === null) {
            global $wpdb;
        }
        $this->wpdb = $wpdb;
        $this->xpService = $xpService ?? new XPService();
    }

    /**
     * Calibrate career XP once per student (POST-only trigger; never call during GET).
     *
     * @return array<string, mixed>
     */
    public function calibrate(int $studentId): array
    {
        if ($studentId <= 0) {
            return ['calibrated' => false, 'xp_credited' => 0];
        }

        if (get_user_meta($studentId, 'cnm_retro_xp_calibrated', true)) {
            $total = $this->xpService->getTotalXP($studentId);
            return [
                'calibrated'    => false,
                'already_done'  => true,
                'xp_credited'   => 0,
                'level_profile' => UnifiedXPEngine::computeLevelProfile($total),
            ];
        }

        $p = $this->wpdb->prefix;
        $existingXp = $this->xpService->getTotalXP($studentId);

        $focusCount = 0;
        if ($this->tableExists('cnm_focus_sessions')) {
            $focusCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_focus_sessions WHERE student_id = %d AND duration_seconds >= 1500",
                $studentId
            ));
        }

        $missionCount = 0;
        if ($this->tableExists('cnm_daily_missions')) {
            $missionCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_daily_missions WHERE student_id = %d AND (is_completed = 1 OR mission_status = 'Completed')",
                $studentId
            ));
        }

        $testCount = 0;
        if ($this->tableExists('cnm_test_scores')) {
            $testCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
                $studentId
            ));
        }

        $estimatedCareerXp = ($focusCount * 100) + ($missionCount * 75) + ($testCount * 150);
        $delta = max(0, min(15000, $estimatedCareerXp - $existingXp));

        if ($delta > 0) {
            $this->xpService->awardXP($studentId, $delta, 'retro_calibration', 'career_v1_' . $studentId);
        }

        update_user_meta($studentId, 'cnm_retro_xp_calibrated', current_time('mysql'));
        $finalTotal = $this->xpService->getTotalXP($studentId);

        return [
            'calibrated'    => true,
            'xp_credited'   => $delta,
            'total_xp'      => $finalTotal,
            'level_profile' => UnifiedXPEngine::computeLevelProfile($finalTotal),
        ];
    }

    protected function tableExists(string $suffix): bool
    {
        $table = $this->wpdb->prefix . $suffix;
        return $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
