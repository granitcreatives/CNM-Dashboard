<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\BrainDumpServiceInterface;
use CNM\Dashboard\DTOs\BrainDumpDTO;

/**
 * Real database-driven implementation for Brain Dump Service.
 */
class BrainDumpService implements BrainDumpServiceInterface {
    /**
     * Retrieve the daily brain dump summary logs for a student.
     *
     * @param int $userId
     * @return BrainDumpDTO
     */
    public function getDumpSummary(int $userId): BrainDumpDTO {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_brain_dump_logs';
        $today = date('Y-m-d');

        // Get count of reflections logged today
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$table} WHERE student_id = %d AND DATE(logged_at) = %s",
            $userId,
            $today
        ));

        // Get the latest dump completion datetime
        $lastCompletedAt = $wpdb->get_var($wpdb->prepare(
            "SELECT logged_at FROM {$table} WHERE student_id = %d ORDER BY logged_at DESC LIMIT 1",
            $userId
        ));

        if (!$lastCompletedAt) {
            $lastCompletedAt = 'Never';
        }

        return new BrainDumpDTO($lastCompletedAt, $count);
    }
}
