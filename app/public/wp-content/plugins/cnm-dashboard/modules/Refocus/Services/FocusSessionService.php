<?php
namespace CNM\Dashboard\Modules\Refocus\Services;

use CNM\Dashboard\Modules\Refocus\Database\FocusSessionRepository;
use CNM\Dashboard\Modules\Refocus\DTOs\FocusSessionDTO;
use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\ReadinessEngine\Events\FocusSessionCompleted;
use Exception;

/**
 * Service managing focus session logic and score computations.
 */
class FocusSessionService {
    protected FocusSessionRepository $repository;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param FocusSessionRepository   $repository
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(FocusSessionRepository $repository, EventDispatcherInterface $dispatcher) {
        $this->repository = $repository;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Start/Complete and save a focus session.
     *
     * @param int   $studentId
     * @param array $data Telemetry payload.
     * @return FocusSessionDTO
     * @throws Exception
     */
    public function saveSession(int $studentId, array $data): FocusSessionDTO {
        $subjectId = (int) ($data['subject_id'] ?? 0);
        $topicId = (int) ($data['topic_id'] ?? 0);
        $subTopicId = (int) ($data['sub_topic_id'] ?? 0);

        if ($subjectId <= 0) {
            throw new Exception("Validation Error: Subject selection is required.");
        }
        if ($topicId <= 0) {
            throw new Exception("Validation Error: Topic selection is required.");
        }
        if ($subTopicId <= 0) {
            throw new Exception("Validation Error: Sub-topic selection is required.");
        }

        $durationSeconds = (int) ($data['duration_seconds'] ?? 0);
        if ($durationSeconds <= 0) {
            throw new Exception("Validation Error: Duration must be greater than zero.");
        }

        $pauseCount = (int) ($data['pause_count'] ?? 0);
        $distractionCount = (int) ($data['distraction_count'] ?? 0);
        $selfRating = (int) ($data['self_rating'] ?? 5);
        $notes = sanitize_textarea_field($data['notes'] ?? '');
        $isManual = (bool) ($data['is_manual'] ?? false);

        if ($selfRating < 1 || $selfRating > 5) {
            throw new Exception("Validation Error: Self rating must be between 1 and 5.");
        }

        // Compute Focus Score (Pause = -3, Distraction = -5, Base = 100)
        $base = 100;
        $score = $base + ($pauseCount * -3) + ($distractionCount * -5);
        $scoreClamped = max(0, min(100, $score));
        $focusRatio = (float) ($scoreClamped / 100.0);

        $plannedDurationSeconds = (int) ($data['planned_duration_seconds'] ?? 0);

        $sessionData = [
            'student_id' => $studentId,
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'duration_seconds' => $durationSeconds,
            'planned_duration_seconds' => $plannedDurationSeconds,
            'pause_count' => $pauseCount,
            'distraction_count' => $distractionCount,
            'focus_ratio' => $focusRatio,
            'self_rating' => $selfRating,
            'completed_at' => current_time('mysql'),
            'is_manual' => $isManual ? 1 : 0,
            'notes' => $notes
        ];

        $insertedId = $this->repository->insert($sessionData);
        if (!$insertedId) {
            throw new Exception("Database Error: Failed to save focus session record.");
        }

        // Fetch completed record with joined metadata
        $row = $this->repository->findWithMetadata($insertedId);
        $dto = new FocusSessionDTO((array) $row);

        // Dispatch completed event to trigger Readiness Engine updates
        $this->dispatcher->dispatch(new FocusSessionCompleted($studentId, $dto->toArray()));

        // Award persistent XP if completed session is >= 25 minutes (1500 seconds)
        if ($durationSeconds >= 1500) {
            $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
            if ($xpService) {
                $xpService->awardXP(
                    $studentId,
                    \CNM\Dashboard\Services\XPPolicy::FOCUS_SESSION,
                    'focus_session',
                    (string) $insertedId
                );
            }
        }

        return $dto;
    }

    /**
     * Get student focus session history list.
     *
     * @param int $studentId
     * @param int $limit
     * @return array Array of FocusSessionDTOs
     */
    public function getStudentHistory(int $studentId, int $limit = 20): array {
        $rows = $this->repository->getHistory($studentId, 1000); // Fetch all to handle limit after filtering
        $deleted = get_user_meta($studentId, '_cnm_deleted_focus_sessions', true) ?: [];
        $history = [];
        foreach ($rows as $row) {
            if (!in_array((int) $row->session_id, $deleted, true)) {
                $history[] = new FocusSessionDTO((array) $row);
            }
        }
        return array_slice($history, 0, $limit);
    }

    /**
     * Get student focus session insights, streaks, grades, and parent summaries.
     *
     * @param int $studentId
     * @return array
     */
    public function getFocusInsights(int $studentId): array {
        $rawRows = $this->repository->getAllWithMetadata($studentId);
        $deleted = get_user_meta($studentId, '_cnm_deleted_focus_sessions', true) ?: [];
        $rows = [];
        foreach ($rawRows as $row) {
            if (!in_array((int) $row->session_id, $deleted, true)) {
                $rows[] = $row;
            }
        }
        
        $totalSessions = count($rows);
        $totalDurationSeconds = 0;
        $deepWorkSeconds = 0;
        $bestFocusScore = 0;
        $sumFocusScore = 0;
        $perfectSessions = 0;

        $subjectMap = []; // subject_id => [name, total_seconds, total_sessions, total_focus_ratio, total_distractions]
        $dates = [];

        // Weekly Trends Containers
        $last7DaysSeconds = 0;
        $last7DaysSessions = 0;
        $last7DaysFocusSum = 0;

        $last30DaysSeconds = 0;
        $last30DaysSessions = 0;
        $last30DaysFocusSum = 0;

        $nowTime = current_time('timestamp');
        $sevenDaysAgo = $nowTime - (7 * 86400);
        $thirtyDaysAgo = $nowTime - (30 * 86400);

        foreach ($rows as $r) {
            $totalDurationSeconds += $r->duration_seconds;
            $focusScore = (float)$r->focus_ratio * 100.0;
            $sumFocusScore += $focusScore;
            $bestFocusScore = max($bestFocusScore, $focusScore);

            if ($r->focus_ratio >= 0.80) {
                $deepWorkSeconds += $r->duration_seconds;
            }
            if ($r->focus_ratio >= 1.00) {
                $perfectSessions++;
            }

            // Streaks Date Collection
            $dates[] = date('Y-m-d', strtotime($r->completed_at));

            // Weekly Trends Calculations
            $completedTimestamp = strtotime($r->completed_at);
            if ($completedTimestamp >= $sevenDaysAgo) {
                $last7DaysSeconds += $r->duration_seconds;
                $last7DaysSessions++;
                $last7DaysFocusSum += $focusScore;
            }
            if ($completedTimestamp >= $thirtyDaysAgo) {
                $last30DaysSeconds += $r->duration_seconds;
                $last30DaysSessions++;
                $last30DaysFocusSum += $focusScore;
            }

            // Subject level mapping
            $subjectId = (int)$r->subject_id;
            if ($subjectId > 0) {
                if (!isset($subjectMap[$subjectId])) {
                    $subjectMap[$subjectId] = [
                        'name' => $r->subject_name ?: 'Subject ' . $subjectId,
                        'total_seconds' => 0,
                        'sessions' => 0,
                        'focus_sum' => 0.0,
                        'distractions' => 0
                    ];
                }
                $subjectMap[$subjectId]['total_seconds'] += $r->duration_seconds;
                $subjectMap[$subjectId]['sessions']++;
                $subjectMap[$subjectId]['focus_sum'] += $focusScore;
                $subjectMap[$subjectId]['distractions'] += (int)$r->distraction_count;
            }
        }

        // 1. Averages
        $avgFocusScore = $totalSessions > 0 ? ($sumFocusScore / $totalSessions) : 0.0;
        $deepWorkHours = round($deepWorkSeconds / 3600.0, 1);

        // 2. Streaks calculation
        $dates = array_values(array_unique($dates)); // Unique sorted desc (due to SQL ORDER BY DESC)
        $currentStreak = 0;
        $longestStreak = 0;

        if (!empty($dates)) {
            $today = date('Y-m-d');
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            
            // Current Streak
            if ($dates[0] === $today || $dates[0] === $yesterday) {
                $currentStreak = 1;
                for ($i = 0; $i < count($dates) - 1; $i++) {
                    $d1 = new \DateTime($dates[$i]);
                    $d2 = new \DateTime($dates[$i+1]);
                    $diff = $d1->diff($d2)->days;
                    if ($diff === 1) {
                        $currentStreak++;
                    } else {
                        break;
                    }
                }
            } else {
                $currentStreak = 0;
            }
            
            // Longest Streak
            $tempStreak = 1;
            for ($i = 0; $i < count($dates) - 1; $i++) {
                $d1 = new \DateTime($dates[$i]);
                $d2 = new \DateTime($dates[$i+1]);
                $diff = $d1->diff($d2)->days;
                if ($diff === 1) {
                    $tempStreak++;
                } else {
                    $longestStreak = max($longestStreak, $tempStreak);
                    $tempStreak = 1;
                }
            }
            $longestStreak = max($longestStreak, $tempStreak);
        }

        // 3. Focus Grade Mapping
        $focusGrade = 'D';
        if ($avgFocusScore >= 90) $focusGrade = 'A+';
        elseif ($avgFocusScore >= 80) $focusGrade = 'A';
        elseif ($avgFocusScore >= 70) $focusGrade = 'B';
        elseif ($avgFocusScore >= 60) $focusGrade = 'C';

        // 4. Most Distracting Subject
        $mostDistractingSubject = 'None';
        $maxAvgDistractions = -1.0;
        foreach ($subjectMap as $subId => $data) {
            $avgDist = (float)$data['distractions'] / $data['sessions'];
            if ($avgDist > $maxAvgDistractions) {
                $maxAvgDistractions = $avgDist;
                $mostDistractingSubject = $data['name'];
            }
        }
        if ($maxAvgDistractions <= 0) {
            $mostDistractingSubject = 'None';
        }

        // 5. Subject Ranking
        $subjectRankings = [];
        foreach ($subjectMap as $subId => $data) {
            $subjectRankings[] = [
                'name' => $data['name'],
                'sessions' => $data['sessions'],
                'hours' => round($data['total_seconds'] / 3600.0, 1),
                'avg_score' => round($data['focus_sum'] / $data['sessions'], 1)
            ];
        }
        usort($subjectRankings, function($a, $b) {
            return $b['avg_score'] <=> $a['avg_score'];
        });

        // 6. Focus Milestones
        $milestones = [
            [
                'title' => 'Focused Novice',
                'unlocked' => $totalSessions >= 1,
                'desc' => 'Logged your first focus session to kickstart your deep work routine.'
            ],
            [
                'title' => 'Consistency Catalyst',
                'unlocked' => $currentStreak >= 3,
                'desc' => 'Achieved a current focus streak of 3+ consecutive days.'
            ],
            [
                'title' => 'Deep Work Master',
                'unlocked' => $deepWorkHours >= 10,
                'desc' => 'Logged 10+ cumulative hours of focused study.'
            ],
            [
                'title' => 'Unstoppable Mind',
                'unlocked' => $perfectSessions >= 5,
                'desc' => 'Completed 5+ focus sessions with a perfect 100% score.'
            ]
        ];

        // 7. Parent Summary Translation
        $studentUser = get_userdata($studentId);
        $studentName = $studentUser ? $studentUser->display_name : 'The student';
        $parentSummary = "";
        if ($totalSessions === 0) {
            $parentSummary = "No focus study sessions have been recorded yet. Encourage your child to start a Pomodoro session in the Focus Timer tab to track their progress.";
        } else {
            $strongestSubjectText = !empty($subjectRankings) ? " Her strongest focus area is {$subjectRankings[0]['name']} (averaging {$subjectRankings[0]['avg_score']}% focus accuracy)." : "";
            $parentSummary = "{$studentName} has logged a total of {$totalSessions} study sessions, translating to {$deepWorkHours} hours of distraction-free Deep Work. Her overall Focus Grade is {$focusGrade} with an average focus score of " . round($avgFocusScore, 1) . "%." . $strongestSubjectText;
        }

        // 8. Weekly trends arrays
        $trends = [
            'last_7_days' => [
                'sessions' => $last7DaysSessions,
                'study_hours' => round($last7DaysSeconds / 3600.0, 1),
                'avg_score' => $last7DaysSessions > 0 ? round($last7DaysFocusSum / $last7DaysSessions, 1) : 0.0
            ],
            'last_30_days' => [
                'sessions' => $last30DaysSessions,
                'study_hours' => round($last30DaysSeconds / 3600.0, 1),
                'avg_score' => $last30DaysSessions > 0 ? round($last30DaysFocusSum / $last30DaysSessions, 1) : 0.0
            ]
        ];

        return [
            'total_sessions' => $totalSessions,
            'deep_work_hours' => $deepWorkHours,
            'avg_focus_score' => round($avgFocusScore, 1),
            'best_focus_score' => round($bestFocusScore, 1),
            'current_streak' => $currentStreak,
            'longest_streak' => $longestStreak,
            'focus_grade' => $focusGrade,
            'most_distracting_subject' => $mostDistractingSubject,
            'subject_rankings' => $subjectRankings,
            'milestones' => $milestones,
            'parent_summary' => $parentSummary,
            'trends' => $trends,
            'history' => array_map(function($r) {
                return new FocusSessionDTO((array)$r);
            }, array_slice($rows, 0, 50)) // Return last 50 for history display
        ];
    }

    /**
     * Save active session recovery state.
     *
     * @param int   $studentId
     * @param array $state
     * @return bool
     */
    public function saveActiveState(int $studentId, array $state): bool {
        return $this->repository->saveActiveState($studentId, $state);
    }

    /**
     * Get active session recovery state.
     *
     * @param int $studentId
     * @return object|null
     */
    public function getActiveState(int $studentId): ?object {
        return $this->repository->getActiveState($studentId);
    }

    /**
     * Delete active session recovery state.
     *
     * @param int $studentId
     * @return bool
     */
    public function deleteActiveState(int $studentId): bool {
        return $this->repository->deleteActiveState($studentId);
    }

    /**
     * Persist completed session data to the final cnm_focus_sessions table.
     * Includes dynamic calculations for focus quality score and dispatches event.
     *
     * @param int   $studentId
     * @param array $data
     * @return int Completed session ID
     * @throws Exception
     */
    public function persistSessionRecord(int $studentId, array $data): int {
        $subjectId = (int) ($data['subject_id'] ?? 0);
        $topicId = (int) ($data['topic_id'] ?? 0);
        $subTopicId = (int) ($data['sub_topic_id'] ?? 0);
        $durationSeconds = (int) ($data['duration_seconds'] ?? 0);
        $plannedDurationSeconds = (int) ($data['planned_duration_seconds'] ?? 0);
        $pauseCount = (int) ($data['pause_count'] ?? 0);
        $totalPauseDuration = (int) ($data['total_pause_duration'] ?? 0);
        $distractionCount = (int) ($data['distraction_count'] ?? 0);
        $selfRating = (int) ($data['self_rating'] ?? 5);
        $notes = sanitize_textarea_field($data['notes'] ?? '');
        $isManual = (bool) ($data['is_manual'] ?? false);
        $tabSwitchCount = (int) ($data['tab_switch_count'] ?? 0);
        $windowBlurCount = (int) ($data['window_blur_count'] ?? 0);

        if ($subjectId <= 0) {
            throw new Exception("Validation Error: Subject selection is required.");
        }

        // Calculate Focus Quality Score
        // 1. Duration Completed (40%)
        $target = $plannedDurationSeconds > 0 ? $plannedDurationSeconds : $durationSeconds;
        $durationWeight = $target > 0 ? min(40.0, ($durationSeconds / $target) * 40.0) : 40.0;

        // 2. Interruptions (25%)
        $interruptions = $distractionCount + $tabSwitchCount + $windowBlurCount;
        $interruptionWeight = max(0.0, 25.0 - ($interruptions * 5.0));

        // 3. Pause Behaviour (20%)
        $pauseWeight = max(0.0, 20.0 - ($pauseCount * 5.0));

        // 4. Completion Percentage (15%)
        $completionPct = $target > 0 ? ($durationSeconds / $target) : 1.0;
        $completionWeight = min(15.0, $completionPct * 15.0);

        $focusQualityScore = (int) round($durationWeight + $interruptionWeight + $pauseWeight + $completionWeight);
        $focusQualityScore = max(0, min(100, $focusQualityScore));

        // focus_ratio = focus_quality_score / 100
        $focusRatio = (float) ($focusQualityScore / 100.0);

        $sessionData = [
            'student_id' => $studentId,
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'duration_seconds' => $durationSeconds,
            'planned_duration_seconds' => $plannedDurationSeconds,
            'pause_count' => $pauseCount,
            'distraction_count' => $distractionCount,
            'focus_ratio' => $focusRatio,
            'self_rating' => $selfRating,
            'completed_at' => current_time('mysql'),
            'is_manual' => $isManual ? 1 : 0,
            'notes' => $notes
        ];

        $insertedId = $this->repository->insert($sessionData);
        if (!$insertedId) {
            throw new Exception("Database Error: Failed to save focus session record.");
        }

        // Dispatch completed event to trigger Readiness Engine updates
        $row = $this->repository->findWithMetadata($insertedId);
        $dto = new FocusSessionDTO((array) $row);
        
        $this->dispatcher->dispatch(new FocusSessionCompleted($studentId, $dto->toArray()));

        // Clean up active session recovery state
        $this->repository->deleteActiveState($studentId);

        return $insertedId;
    }
}
