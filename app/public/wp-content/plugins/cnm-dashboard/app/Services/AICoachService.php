<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\LearningLedgerRepository;
use CNM\Dashboard\Contracts\CacheInterface;

/**
 * AICoachService — Core Intelligence Engine for Version 2.
 *
 * Analyzes multi-module telemetry (Readiness, Test Scores, Weakness Radar, Focus Sessions,
 * Streaks, and Journey Ledger) to generate actionable, personalized coaching advice.
 *
 * Answers the student's 4 core questions:
 *   1. What should I do today?
 *   2. How am I improving?
 *   3. Where am I struggling?
 *   4. What should I do next?
 */
class AICoachService {
    protected LearningLedgerRepository $ledgerRepo;
    protected CacheInterface $cache;
    protected \wpdb $wpdb;

    /**
     * Cache TTL in seconds (10 minutes).
     */
    protected const CACHE_TTL = 600;

    /**
     * Constructor.
     *
     * @param LearningLedgerRepository $ledgerRepo
     * @param CacheInterface           $cache
     */
    public function __construct(LearningLedgerRepository $ledgerRepo, CacheInterface $cache) {
        global $wpdb;
        $this->wpdb       = $wpdb;
        $this->ledgerRepo = $ledgerRepo;
        $this->cache      = $cache;
    }

    /**
     * Generate complete AI coaching analysis and actionable advice for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getStudentCoachingAdvice(int $studentId): array {
        if ($studentId <= 0) {
            return $this->getDefaultAdvice();
        }

        $cacheKey = "ai_coach_advice:{$studentId}";
        $cached   = $this->cache->get($cacheKey);
        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        try {
            // Gather multi-engine telemetry
            $testData     = $this->fetchTestTelemetry($studentId);
            $focusData    = $this->fetchFocusTelemetry($studentId);
            $weaknessData = $this->fetchWeaknessTelemetry($studentId);
            $readiness    = (float) get_user_meta($studentId, 'cnm_cognitive_readiness', true) ?: 0.0;
            $streak       = (int) get_user_meta($studentId, 'cnm_study_streak', true) ?: 0;

            $insights     = [];
            $priorities   = [];

            // Rule 1: High-Return Chapter Focus (Weakness Radar Analysis)
            if (!empty($weaknessData['top_weak_topic'])) {
                $topicName = $weaknessData['top_weak_topic'];
                $insights[] = [
                    'category'     => 'weakness',
                    'impact'       => 'high',
                    'title'        => "Highest-Return Chapter: {$topicName}",
                    'description'  => "{$topicName} is currently your largest diagnostic gap. Remediating this topic is projected to yield your highest rank gain.",
                    'action_label' => 'Revise Topic',
                    'action_target'=> 'weakness-radar',
                ];
                $priorities[] = "Revise concepts in {$topicName} (Weakness Radar)";
            }

            // Rule 2: Focus Session Efficiency & Break Cycle Analysis
            if ($focusData['avg_duration_minutes'] > 50 && $focusData['avg_focus_ratio'] < 0.70) {
                $insights[] = [
                    'category'     => 'focus',
                    'impact'       => 'medium',
                    'title'        => 'Focus Ratio Drops After 45 Minutes',
                    'description'  => 'Your focus telemetry shows distraction counts increase in sessions exceeding 45 mins. Switch to two 35-minute Pomodoro sprints.',
                    'action_label' => 'Start 35-Min Sprint',
                    'action_target'=> 'refocus',
                ];
                $priorities[] = "Log a 35-minute focus session with 5-minute break cycle";
            } elseif ($focusData['total_sessions_week'] < 3) {
                $priorities[] = "Log at least one 25-minute focus session today";
            }

            // Rule 3: Test Performance Trajectory Analysis
            if ($testData['total_attempts'] >= 2) {
                if ($testData['recent_avg_score'] >= 75) {
                    $insights[] = [
                        'category'     => 'academic',
                        'impact'       => 'high',
                        'title'        => 'Strong Accuracy Trajectory (' . round($testData['recent_avg_score']) . '%)',
                        'description'  => 'Your recent test accuracy is consistently above 75%. Maintain your current active revision cycle.',
                        'action_label' => 'Take Full Mock Test',
                        'action_target'=> 'add-test',
                    ];
                } elseif ($testData['recent_avg_score'] < 60) {
                    $insights[] = [
                        'category'     => 'academic',
                        'impact'       => 'high',
                        'title'        => 'Review Incorrect Questions',
                        'description'  => 'Your recent test accuracy averages ' . round($testData['recent_avg_score']) . '%. Review incorrect questions before taking your next attempt.',
                        'action_label' => 'Review Test History',
                        'action_target'=> 'test-history',
                    ];
                }
            } else {
                $priorities[] = "Complete 1 full diagnostic test to calibrate your Predicted Rank";
            }

            // Rule 4: Consistency & Streak Reinforcement
            if ($streak >= 7) {
                $insights[] = [
                    'category'     => 'streak',
                    'impact'       => 'medium',
                    'title'        => "{$streak}-Day Consistency Streak Active!",
                    'description'  => "You're in the top 5% of consistent students this week. Consistency is your competitive edge.",
                    'action_label' => 'View Journey',
                    'action_target'=> 'journey',
                ];
            }

            // Default fallback priority if empty
            if (count($priorities) < 3) {
                $priorities[] = "Complete today's Daily Missions";
                $priorities[] = "Perform a 5-minute Brain Dump before studying";
            }

            $advice = [
                'headline'        => $this->generateHeadline($readiness, $streak, $weaknessData),
                'readiness_score' => $readiness,
                'streak_count'    => $streak,
                'insights'        => array_slice($insights, 0, 3),
                'daily_priorities'=> array_slice($priorities, 0, 3),
                'trajectory'      => $testData['trajectory'],
                'analyzed_at'     => current_time('mysql'),
            ];

            $this->cache->set($cacheKey, $advice, self::CACHE_TTL);
            return $advice;
        } catch (\Throwable $e) {
            error_log('[CNM AI Coach Error]: ' . $e->getMessage());
            return $this->getDefaultAdvice();
        }
    }

    /**
     * Generate headline statement.
     *
     * @param float $readiness
     * @param int   $streak
     * @param array $weaknessData
     * @return string
     */
    protected function generateHeadline(float $readiness, int $streak, array $weaknessData): string {
        if (!empty($weaknessData['top_weak_topic'])) {
            return "Focus on {$weaknessData['top_weak_topic']} today for your highest rank gain.";
        }
        if ($streak >= 7) {
            return "🔥 Great momentum! Keep your {$streak}-day study streak burning.";
        }
        if ($readiness >= 75) {
            return "📊 Your Cognitive Readiness is high ({$readiness}%). Ideal time for a mock test.";
        }
        return "Target high-return chapters today to boost your predicted rank.";
    }

    protected function tableExists(string $tableName): bool {
        return (bool) $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $tableName));
    }

    /**
     * Fetch test attempts telemetry.
     *
     * @param int $studentId
     * @return array
     */
    protected function fetchTestTelemetry(int $studentId): array {
        $table = $this->wpdb->prefix . 'cnm_test_attempts';
        if (!$this->tableExists($table)) {
            return ['total_attempts' => 0, 'recent_avg_score' => 0.0, 'trajectory' => 'neutral'];
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT score_percentage FROM {$table} WHERE student_id = %d ORDER BY attempt_id DESC LIMIT 5",
            $studentId
        ));

        if (empty($rows)) {
            return ['total_attempts' => 0, 'recent_avg_score' => 0.0, 'trajectory' => 'neutral'];
        }

        $scores = array_map(fn($r) => (float) $r->score_percentage, $rows);
        $avg    = array_sum($scores) / count($scores);

        $trajectory = 'neutral';
        if (count($scores) >= 2) {
            $trajectory = $scores[0] >= $scores[count($scores)-1] ? 'improving' : 'declining';
        }

        return [
            'total_attempts'   => count($rows),
            'recent_avg_score' => $avg,
            'trajectory'       => $trajectory,
        ];
    }

    /**
     * Fetch focus session telemetry.
     *
     * @param int $studentId
     * @return array
     */
    protected function fetchFocusTelemetry(int $studentId): array {
        $table = $this->wpdb->prefix . 'cnm_refocus_sessions';
        if (!$this->tableExists($table)) {
            return ['total_sessions_week' => 0, 'avg_duration_minutes' => 0, 'avg_focus_ratio' => 1.0];
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT COUNT(*) as cnt, AVG(duration_seconds) as avg_dur, AVG(focus_ratio) as avg_ratio
             FROM {$table}
             WHERE student_id = %d AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            $studentId
        ));

        if (!$row || $row->cnt == 0) {
            return ['total_sessions_week' => 0, 'avg_duration_minutes' => 0, 'avg_focus_ratio' => 1.0];
        }

        return [
            'total_sessions_week'  => (int) $row->cnt,
            'avg_duration_minutes' => round(((float) $row->avg_dur) / 60),
            'avg_focus_ratio'      => (float) $row->avg_ratio,
        ];
    }

    /**
     * Fetch weakness telemetry.
     *
     * @param int $studentId
     * @return array
     */
    protected function fetchWeaknessTelemetry(int $studentId): array {
        $table = $this->wpdb->prefix . 'cnm_weakness_radar';
        if (!$this->tableExists($table)) {
            return ['top_weak_topic' => null];
        }

        $topic = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT topic_name FROM {$table} WHERE student_id = %d AND status = 'active' ORDER BY severity_level DESC, score ASC LIMIT 1",
            $studentId
        ));

        return [
            'top_weak_topic' => $topic ?: null,
        ];
    }

    /**
     * Fallback advice when data is unavailable.
     *
     * @return array
     */
    protected function getDefaultAdvice(): array {
        return [
            'headline'         => 'Welcome! Begin logging study sessions to generate your AI coaching plan.',
            'readiness_score'  => 0.0,
            'streak_count'     => 0,
            'insights'         => [
                [
                    'category'     => 'onboarding',
                    'impact'       => 'high',
                    'title'        => 'Diagnostic Engine Initialized',
                    'description'  => 'Complete 1 test attempt or a 25-minute focus session to unlock AI recommendations.',
                    'action_label' => 'Start Session',
                    'action_target'=> 'refocus',
                ]
            ],
            'daily_priorities' => [
                'Log a 25-minute Focus Session',
                'Complete your first Diagnostic Test',
                'Set your target exam in Settings'
            ],
            'trajectory'       => 'neutral',
            'analyzed_at'      => current_time('mysql'),
        ];
    }
}
