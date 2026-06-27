<?php
namespace CNM\Dashboard\Modules\ReadinessEngine\Services;

use CNM\Dashboard\Modules\ReadinessEngine\Database\ReadinessRepository;

/**
 * Aggregator for summarizing readiness trends and analytics.
 */
class ReadinessAggregator {
    protected ReadinessRepository $repository;

    /**
     * Constructor.
     *
     * @param ReadinessRepository $repository
     */
    public function __construct(ReadinessRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Determine readiness trend direction over the last X days.
     *
     * @param int $studentId
     * @param int $days
     * @return string 'Improving'|'Declining'|'Stable'
     */
    public function calculateTrend(int $studentId, int $days = 7): string {
        global $wpdb;
        $table = $wpdb->prefix . 'cnm_readiness_history';
        
        $query = $wpdb->prepare(
            "SELECT readiness_score, logged_at 
             FROM {$table} 
             WHERE student_id = %d AND logged_at >= DATE_SUB(NOW(), INTERVAL %d DAY)
             ORDER BY logged_at ASC",
            $studentId,
            $days
        );

        $results = $wpdb->get_results($query);
        if (count($results) < 2) {
            return 'Stable';
        }

        $firstScore = (int) $results[0]->readiness_score;
        $lastScore = (int) $results[count($results) - 1]->readiness_score;
        $diff = $lastScore - $firstScore;

        if ($diff > 3) {
            return 'Improving';
        } elseif ($diff < -3) {
            return 'Declining';
        } else {
            return 'Stable';
        }
    }
}
