<?php
namespace CNM\Dashboard\Modules\MissionEngine\Services;

/**
 * Service mapping daily metrics and status counters to compilation figures.
 */
class MissionAggregator {
    /**
     * Compile daily completion progress ratio (0-100).
     *
     * @param array $missions Array of MissionDTOs or raw mission arrays.
     * @return int
     */
    public function calculateProgress(array $missions): int {
        if (empty($missions)) {
            return 0;
        }

        $completedCount = 0;
        $total = count($missions);

        foreach ($missions as $m) {
            $isCompleted = false;
            if (is_array($m)) {
                $isCompleted = (bool) ($m['is_completed'] ?? false);
            } elseif (is_object($m)) {
                $isCompleted = (bool) ($m->isCompleted ?? ($m->is_completed ?? false));
            }

            if ($isCompleted) {
                $completedCount++;
            }
        }

        return (int) round(($completedCount / $total) * 100);
    }
}
