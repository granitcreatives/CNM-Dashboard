<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\Services;

/**
 * Pure analyzer class executing weakness detection algorithms based on test attempts.
 */
class WeaknessAnalyzer {
    /**
     * Run calculations to determine weakness details.
     *
     * @param array $attempts Array of attempt records, sorted recent-first.
     *                        Each attempt must contain: score_percentage, correct_count, incorrect_count, attempt_date
     * @param array $config   Configurable parameters.
     * @return array {
     *     accuracy: float,
     *     severity: string (High, Medium, Low),
     *     confidence_score: float (0-100),
     *     gravity: int,
     *     status: string (Active, Improving, Resolved),
     *     last_incorrect_at: string
     * }
     */
    public function analyze(array $attempts, array $config): array {
        if (empty($attempts)) {
            return [
                'accuracy' => 0.0,
                'severity' => 'Medium',
                'confidence_score' => 0.0,
                'gravity' => 0,
                'status' => 'Resolved',
                'last_incorrect_at' => current_time('mysql'),
            ];
        }

        $threshold = (float) ($config['accuracy_threshold'] ?? 75.0);
        $highLimit = (float) ($config['high_severity_limit'] ?? 50.0);
        $windowSize = (int) ($config['analysis_window_size'] ?? 3);

        // Slice window attempts
        $window = array_slice($attempts, 0, $windowSize);
        $attemptsCount = count($window);

        // 1. Calculate average accuracy
        $sumPercentages = 0.0;
        $totalQuestions = 0;
        foreach ($window as $attempt) {
            $sumPercentages += (float) $attempt->score_percentage;
            $totalQuestions += ((int) $attempt->correct_count + (int) $attempt->incorrect_count);
        }
        $accuracy = round($sumPercentages / $attemptsCount, 2);

        // 2. Determine Severity
        if ($accuracy < $highLimit) {
            $severity = 'High';
        } elseif ($accuracy < $threshold) {
            $severity = 'Medium';
        } else {
            $severity = 'Low';
        }

        // 3. Dynamic Confidence Score
        // Base confidence: combinations of attempt count and total question counts
        $baseConfidence = min(100.0, ($attemptsCount * 20.0) + ($totalQuestions * 2.0));
        
        // Recency decay: days since most recent attempt
        $mostRecent = $window[0];
        $attemptDate = $mostRecent->attempt_date;
        $daysSince = 0;
        if (!empty($attemptDate)) {
            $diff = time() - strtotime($attemptDate);
            $daysSince = max(0, floor($diff / 86400));
        }
        $decay = 1.0 - min(0.5, $daysSince * 0.02); // 2% loss per day, max 50% decay
        $confidence = round($baseConfidence * $decay, 2);

        // 4. Gravity Score
        // Priority weight multiplier: High = 1.5, Medium = 1.0, Low/Resolved = 0.5
        $severityWeight = ($severity === 'High') ? 1.5 : (($severity === 'Medium') ? 1.0 : 0.5);
        $gravity = (int) (max(0.0, 100.0 - $accuracy) * $severityWeight);

        // 5. Weakness Status
        if ($accuracy >= $threshold) {
            $status = 'Resolved';
        } else {
            // Check trend: is current/recent attempt accuracy higher than previous attempt in the window?
            $status = 'Active';
            if (count($attempts) >= 2) {
                $prev = $attempts[1];
                if ((float) $mostRecent->score_percentage > (float) $prev->score_percentage) {
                    $status = 'Improving';
                }
            }
        }

        return [
            'accuracy' => $accuracy,
            'severity' => $severity,
            'confidence_score' => $confidence,
            'gravity' => $gravity,
            'status' => $status,
            'last_incorrect_at' => current_time('mysql'),
        ];
    }
}
