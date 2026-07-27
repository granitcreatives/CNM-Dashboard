<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Contracts\CacheInterface;

/**
 * Service managing persistent student XP allocations, transaction auditing, and caching.
 */
class XPService {
    protected $wpdb;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }

    /**
     * Idempotently award XP points to a student.
     *
     * @param int    $studentId
     * @param int    $amount
     * @param string $sourceType
     * @param string $sourceId
     * @return bool True if successfully awarded; false if already awarded (duplicate transaction)
     */
    public function awardXP(int $studentId, int $amount, string $sourceType, string $sourceId): bool {
        if ($studentId <= 0 || $amount <= 0 || empty($sourceType) || empty($sourceId)) {
            return false;
        }

        $table = $this->wpdb->prefix . 'cnm_xp_transactions';

        // Check if transaction already exists first to handle custom error suppression in WPDB
        $exists = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT transaction_id FROM {$table} WHERE student_id = %d AND source_type = %s AND source_id = %s LIMIT 1",
            $studentId, $sourceType, $sourceId
        ));

        if ($exists) {
            return false;
        }

        // Insert new XP log record
        $inserted = $this->wpdb->insert($table, [
            'student_id'  => $studentId,
            'source_type' => $sourceType,
            'source_id'   => $sourceId,
            'xp_amount'   => $amount,
            'earned_at'   => current_time('mysql')
        ]);

        if (!$inserted) {
            return false;
        }

        // Update the cached lifetime XP user meta
        $current = $this->getTotalXP($studentId);
        update_user_meta($studentId, 'cnm_total_xp', $current + $amount);

        // Invalidate the transient dashboard cache
        $cache = cnm_app(CacheInterface::class);
        if ($cache) {
            $cache->delete("dashboard:{$studentId}");
        }

        return true;
    }

    /**
     * Retrieve a student's total lifetime XP points.
     *
     * @param int $studentId
     * @return int
     */
    public function getTotalXP(int $studentId): int {
        if ($studentId <= 0) {
            return 0;
        }
        return (int) get_user_meta($studentId, 'cnm_total_xp', true);
    }

    /**
     * Force rebuild the cached user meta value by summing transaction logs (idempotency check).
     *
     * @param int $studentId
     * @return int
     */
    public function rebuildTotalXP(int $studentId): int {
        if ($studentId <= 0) {
            return 0;
        }
        $table = $this->wpdb->prefix . 'cnm_xp_transactions';
        $total = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT SUM(xp_amount) FROM {$table} WHERE student_id = %d",
            $studentId
        ));

        update_user_meta($studentId, 'cnm_total_xp', $total);
        return $total;
    }
}
