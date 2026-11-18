<?php
namespace CNM\Dashboard\Journey;

/**
 * JourneyEventFormatter — Presentation layer converting canonical Journey event
 * payloads into rich, encouraging coaching narratives for JEE & NEET aspirants.
 *
 * Answers three questions for every event:
 *   1. What happened?
 *   2. Why does it matter?
 *   3. What should I do next?
 *
 * Input:  event_type + payload_json (canonical source of truth)
 * Output: icon, title, subtitle, badge, color, formatted_score, formatted_date, action_recommendation
 */
class JourneyEventFormatter {
    /**
     * Category → visual language definition.
     *
     * @var array<string, array{icon: string, color: string}>
     */
    protected const CATEGORY_VISUAL = [
        'academic'       => ['icon' => '📘', 'color' => '#3B82F6'],  // Blue
        'routine'        => ['icon' => '⏰', 'color' => '#8B5CF6'],  // Purple
        'reflection'     => ['icon' => '✍️',  'color' => '#F97316'],  // Orange
        'growth'         => ['icon' => '📈', 'color' => '#10B981'],  // Green
        'warning'        => ['icon' => '⚠️',  'color' => '#EF4444'],  // Red
        'recommendation' => ['icon' => '💡', 'color' => '#F59E0B'],  // Gold
    ];

    /**
     * Format a raw Journey event row into a UI-ready presentation object.
     *
     * @param array $event Raw event array from the database.
     * @return array UI-ready formatted event.
     */
    public function format(array $event): array {
        $eventType = (string) ($event['event_type'] ?? 'UNKNOWN');
        $category  = (string) ($event['category']   ?? 'growth');
        $rawPayload = $this->decodePayload((string) ($event['payload_json'] ?? '{}'));
        $payload   = $this->sanitizePresentationPayload($rawPayload);
        $score     = (float) ($event['score'] ?? 0);
        $xp        = (int)   ($event['xp_earned'] ?? 0);

        $visual = self::CATEGORY_VISUAL[$category] ?? self::CATEGORY_VISUAL['growth'];

        [$title, $subtitle, $badge, $actionNext] = $this->buildPresentation($eventType, $payload, $score, $xp);

        return [
            'event_id'              => (int) ($event['event_id'] ?? 0),
            'event_type'            => $eventType,
            'category'              => $category,
            'importance'            => (string) ($event['importance'] ?? 'low'),
            'icon'                  => $visual['icon'],
            'color'                 => $visual['color'],
            'title'                 => $title,
            'subtitle'              => $subtitle,
            'badge'                 => $badge,
            'action_recommendation' => $actionNext,
            'formatted_score'       => $score > 0 ? number_format($score, 1) . '%' : null,
            'formatted_date'        => $this->formatDate((string) ($event['occurred_at'] ?? '')),
            'occurred_at'           => (string) ($event['occurred_at'] ?? ''),
            'correlation_id'        => $event['correlation_id'] ?? null,
            'xp_earned'             => $xp > 0 ? "+{$xp} XP" : null,
        ];
    }

    /**
     * Format a collection of raw events filtered by audience visibility bitmask
     * and scoped to a single target student.
     *
     * When `$audienceMask` is null or omitted, resolves the caller's visibility bitmask via
     * `JourneyEventNormalizer::resolveCallerVisibilityMask()`, which fails closed against
     * private reflection (`VIS_STUDENT_AI_ONLY = 17`) exposure on parent, mentor, or
     * unauthenticated endpoints.
     *
     * Cross-student isolation invariant:
     * - When `$expectedStudentId` is provided (`!== null`), any event row with `$expectedStudentId <= 0`
     *   or `(int) ($event['student_id'] ?? 0) !== $expectedStudentId` is strictly rejected.
     * - When `$expectedStudentId` is omitted (`=== null`), locks onto the first valid positive
     *   `student_id` in the batch and rejects any row belonging to a different `student_id`.
     *
     * @param array    $events
     * @param int|null $audienceMask      Optional visibility bitmask to filter by audience.
     * @param int|null $expectedStudentId Optional authorized student_id to enforce single-student isolation.
     * @return array
     */
    public function formatMany(array $events, ?int $audienceMask = null, ?int $expectedStudentId = null): array {
        if (empty($events)) {
            return [];
        }

        if ($expectedStudentId !== null && $expectedStudentId <= 0) {
            return [];
        }

        $targetStudentId = $expectedStudentId !== null ? $expectedStudentId : 0;
        if ($targetStudentId <= 0) {
            foreach ($events as $candidate) {
                if (is_array($candidate) && isset($candidate['student_id']) && (int) $candidate['student_id'] > 0) {
                    $targetStudentId = (int) $candidate['student_id'];
                    break;
                }
            }
        }

        if ($audienceMask === null) {
            $effectiveMask = JourneyEventNormalizer::resolveCallerVisibilityMask($targetStudentId);
        } else {
            $effectiveMask = $audienceMask;
        }

        $filtered = array_filter(
            $events,
            function ($e) use ($effectiveMask, $expectedStudentId, $targetStudentId): bool {
                if (!is_array($e)) {
                    return false;
                }
                if ($expectedStudentId !== null) {
                    if (!isset($e['student_id']) || (int) $e['student_id'] !== $expectedStudentId) {
                        return false;
                    }
                } elseif ($targetStudentId > 0 && isset($e['student_id']) && (int) $e['student_id'] !== $targetStudentId) {
                    return false;
                }
                return $this->isVisibleToAudience($e, $effectiveMask);
            }
        );
        return array_values(array_map(fn(array $e): array => $this->format($e), $filtered));
    }

    /**
     * Resolve the effective visibility bitmask of an event row.
     *
     * Enforces two fail-closed invariants:
     * 1. Private event types (`BRAIN_DUMP_WRITTEN`, `REWIRE_SESSION_LOGGED`, `STATE_SAVED`, etc.)
     *    and events referencing private excluded tools (`identity_audit`, `brain_dump`,
     *    `fear_deconstructor`, `panic_detector`, `reset_engine`, `bug_tracker`, `operator_profile`)
     *    are always clamped to `VIS_STUDENT_AI_ONLY` (17), even if the row's `visibility` field
     *    was corrupted or set to `VIS_ALL` (31).
     * 2. If `visibility` is missing, null, or non-numeric on an event row, it fails closed to
     *    `VIS_STUDENT_AI_ONLY` (17), never `VIS_ALL` (31).
     *
     * @param array $event
     * @return int
     */
    public function resolveEventVisibility(array $event): int {
        $eventType = (string) ($event['event_type'] ?? 'UNKNOWN');
        $rawPayload = $this->decodePayload((string) ($event['payload_json'] ?? '{}'));
        $canonicalTypeVis = JourneyEventNormalizer::getVisibilityForEventType($eventType, $rawPayload);

        if (!array_key_exists('visibility', $event) || $event['visibility'] === null || $event['visibility'] === '' || !is_numeric($event['visibility'])) {
            return JourneyEventNormalizer::VIS_STUDENT_AI_ONLY;
        }

        $rowVis = (int) $event['visibility'];
        if ($rowVis <= 0) {
            return 0;
        }

        // Clamp row visibility by canonical type visibility so private events can never gain parent/mentor bits
        return $rowVis & $canonicalTypeVis;
    }

    /**
     * Check if an event is visible to the specified audience bitmask.
     *
     * Requires all bits in `$audienceMask` to be permitted by the event's effective visibility
     * (`($effectiveVisibility & $audienceMask) === $audienceMask`) and rejects non-positive or
     * out-of-range masks.
     *
     * @param array $event
     * @param int   $audienceMask
     * @return bool
     */
    public function isVisibleToAudience(array $event, int $audienceMask): bool {
        if ($audienceMask <= 0 || ($audienceMask & ~JourneyEventNormalizer::VIS_ALL) !== 0) {
            return false;
        }
        $effectiveVisibility = $this->resolveEventVisibility($event);
        return (($effectiveVisibility & $audienceMask) === $audienceMask);
    }

    /**
     * Strip sensitive reflection, note, or PII keys from decoded payload before presentation.
     *
     * @param array $payload
     * @return array
     */
    protected function sanitizePresentationPayload(array $payload): array {
        if (array_is_list($payload)) {
            $cleanList = [];
            foreach ($payload as $item) {
                if (is_array($item)) {
                    $cleanList[] = $this->sanitizePresentationPayload($item);
                } elseif (is_string($item)) {
                    $cleanList[] = $this->safeLabel($item, '');
                } else {
                    $cleanList[] = $item;
                }
            }
            return $cleanList;
        }

        $clean = [];
        foreach ($payload as $k => $v) {
            if (JourneyEventNormalizer::isSensitivePayloadKey((string) $k)) {
                continue;
            }
            if (is_array($v)) {
                $clean[$k] = $this->sanitizePresentationPayload($v);
            } elseif (is_string($v)) {
                $clean[$k] = $this->safeLabel($v, '');
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    /**
     * Sanitize and bound a display label extracted from event payload.
     *
     * @param mixed  $value
     * @param string $fallback
     * @param int    $maxLen
     * @return string
     */
    protected function safeLabel(mixed $value, string $fallback, int $maxLen = 120): string {
        if (!is_string($value) && !is_numeric($value)) {
            return $fallback;
        }
        $clean = function_exists('sanitize_text_field')
            ? sanitize_text_field((string) $value)
            : trim(strip_tags((string) $value));
        if ($clean === '') {
            return $fallback;
        }
        if (strlen($clean) > $maxLen) {
            return substr($clean, 0, $maxLen);
        }
        return $clean;
    }

    /**
     * Build title, subtitle, badge, and action recommendation from canonical event payload.
     *
     * @param string $eventType
     * @param array  $payload
     * @param float  $score
     * @param int    $xp
     * @return array [title, subtitle, badge, action_recommendation]
     */
    protected function buildPresentation(string $eventType, array $payload, float $score, int $xp): array {
        switch ($eventType) {
            case 'LECTURE_COMPLETED': {
                $lessonTitle = $payload['lesson_title'] ?? ($payload['title'] ?? 'Lecture');
                $courseTitle = $payload['course_title'] ?? '';
                $title    = "🎥 Lecture Completed: {$lessonTitle}";
                $subtitle = $courseTitle ? "Finished lecture in {$courseTitle}." : "Completed syllabus lecture video and exercises.";
                $badge    = 'Lecture Done';
                $next     = "Continue to the next lesson or test your retention with an active recall session.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'CHECKPOINT_COMPLETED': {
                $chkTitle = $payload['checkpoint_title'] ?? ($payload['title'] ?? 'Checkpoint');
                $scorePct = isset($payload['score_percentage']) ? (float) $payload['score_percentage'] : $score;
                $passed   = !empty($payload['is_passed']);
                $correct  = (int) ($payload['correct_count'] ?? 0);
                $total    = (int) ($payload['total_questions'] ?? 0);
                $topicStr = !empty($payload['topic_name']) ? " in {$payload['topic_name']}" : "";

                if ($passed) {
                    $title    = "✅ Checkpoint Passed: {$chkTitle}";
                    $subtitle = "Scored " . number_format($scorePct, 1) . "% ({$correct}/{$total} correct){$topicStr}. Ready for practice problems.";
                    $badge    = 'Checkpoint Passed';
                    $next     = "Proceed to the linked REINFORCE practice lesson to apply these concepts.";
                } else {
                    $title    = "📝 Checkpoint Completed: {$chkTitle}";
                    $subtitle = "Scored " . number_format($scorePct, 1) . "% ({$correct}/{$total} correct){$topicStr}. Review recommended.";
                    $badge    = 'Checkpoint Completed';
                    $next     = "Review the concept lesson or add missed questions to your Revision Queue.";
                }
                return [$title, $subtitle, $badge, $next];
            }

            case 'REVISION_ITEM_ADDED': {
                $concept = $payload['concept_title'] ?? ($payload['topic_name'] ?? 'Concept');
                $subject = $payload['subject_name'] ?? ($payload['subject'] ?? '');
                $title    = "📝 Added to Revision Queue: {$concept}";
                $subtitle = "Checkpoint mistake queued for spaced active recall" . ($subject ? " in {$subject}" : "") . ".";
                $badge    = 'Revision Queued';
                $next     = "Review this concept in your Refocus Review Queue when due.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'DOUBT_SUBMITTED': {
                $subj = $payload['subject_name'] ?? 'Academic';
                $topic = $payload['topic_name'] ?? 'Lesson';
                $lesson = $payload['lesson_title'] ?? '';
                $title    = "❓ Academic Doubt Raised: {$subj}";
                $subtitle = "Question submitted regarding {$topic}" . ($lesson ? " in {$lesson}" : "") . ". Pending tutor response.";
                $badge    = 'Doubt Open';
                $next     = "Our academic tutors will review and reply with conceptual explanations.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'DOUBT_ANSWERED': {
                $subj = $payload['subject_name'] ?? 'Academic';
                $topic = $payload['topic_name'] ?? 'Lesson';
                $title    = "💬 Doubt Answered: {$subj}";
                $subtitle = "Tutor provided an explanation for {$topic}. Review response in lesson player.";
                $badge    = 'Doubt Answered';
                $next     = "Check the tutor's reply and mark resolved if your question is answered.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'DOUBT_RESOLVED': {
                $subj = $payload['subject_name'] ?? 'Academic';
                $topic = $payload['topic_name'] ?? 'Lesson';
                $title    = "✅ Doubt Resolved: {$subj}";
                $subtitle = "Conceptual discussion resolved for {$topic}.";
                $badge    = 'Doubt Resolved';
                $next     = "Great work clarifying this concept! Continue with your next study milestone.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'DOUBT_REOPENED': {
                $subj = $payload['subject_name'] ?? 'Academic';
                $topic = $payload['topic_name'] ?? 'Lesson';
                $title    = "🔄 Doubt Reopened: {$subj}";
                $subtitle = "Follow-up question reopened on {$topic}.";
                $badge    = 'Doubt Reopened';
                $next     = "Tutor will provide further clarification on this concept.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'TEST_COMPLETED': {
                $testName = $payload['test_name'] ?? ($payload['name'] ?? 'Test');
                $correct  = (int) ($payload['correct_count'] ?? 0);
                $total    = (int) ($payload['total_questions'] ?? 0);

                if ($score >= 80) {
                    $title    = "🏆 Outstanding work on {$testName}!";
                    $subtitle = "You scored " . number_format($score, 1) . "% (" . ($correct ? "{$correct}/{$total} correct" : "High Accuracy") . "). Your conceptual mastery is strengthening.";
                    $badge    = '🏆 Personal Best';
                    $next     = "Review remaining missed questions today to target 90%+ mastery.";
                } elseif ($score >= 60) {
                    $title    = "📘 Solid progress on {$testName}";
                    $subtitle = "You scored " . number_format($score, 1) . "%. Good core foundation — minor diagnostic gaps remaining.";
                    $badge    = 'Solid Effort';
                    $next     = "Focus revision on incorrect sub-topics to move past 80%.";
                } else {
                    $title    = "🎯 {$testName} Completed — Valuable Data Collected";
                    $subtitle = "Score: " . number_format($score, 1) . "%. Every test highlights exact areas for high-return improvement.";
                    $badge    = 'Diagnostic Data';
                    $next     = "Use Weakness Radar to remediate flagged topics before your next test.";
                }
                return [$title, $subtitle, $badge, $next];
            }

            case 'FOCUS_SESSION_COMPLETED': {
                $minutes = isset($payload['duration_seconds']) ? round((int) $payload['duration_seconds'] / 60) : 25;
                $subject = $payload['subject_name'] ?? 'Study Subject';

                if ($minutes >= 60) {
                    $title    = "⏰ Deep Work Unlocked! ({$minutes} mins)";
                    $subtitle = "Completed a high-intensity focus session in {$subject}. Your stamina is building.";
                    $badge    = 'Deep Work';
                    $next     = "Take a 10-minute break before starting your next session.";
                } elseif ($minutes >= 25) {
                    $title    = "🔥 Productive Focus Session ({$minutes} mins)";
                    $subtitle = "Logged distraction-free study time in {$subject}. Consistency compounds over time.";
                    $badge    = 'Focused';
                    $next     = "Keep your momentum going by tackling your next daily mission.";
                } else {
                    $title    = "⏱️ Quick Study Session Logged ({$minutes} mins)";
                    $subtitle = "Short study sprint completed in {$subject}. Small steps add up daily.";
                    $badge    = 'Quick Session';
                    $next     = "Aim for a 25-minute Pomodoro session next.";
                }
                return [$title, $subtitle, $badge, $next];
            }

            case 'MISSION_COMPLETED': {
                $titleText = $payload['mission_title'] ?? ($payload['title'] ?? 'Daily Mission');
                $title    = "🎯 Mission Accomplished: {$titleText}";
                $subtitle = "Daily targets completed. Building unstoppable consistency day by day.";
                $badge    = $xp > 0 ? "+{$xp} XP" : 'Mission Complete';
                $next     = "Check your remaining daily missions to keep your streak active.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'READINESS_CHANGED': {
                $newScore  = number_format($score, 1);
                $prevScore = isset($payload['previous_score']) ? number_format((float) $payload['previous_score'], 1) : null;
                $delta     = $prevScore !== null ? ($score - (float) $payload['previous_score']) : 0;

                if ($delta > 0) {
                    $title    = "📈 Readiness Score Improved to {$newScore}%!";
                    $subtitle = "Your Readiness increased by +" . number_format($delta, 1) . "%. Your consistent revision is paying off.";
                    $badge    = '▲ Improving';
                    $next     = "Maintain your active study streak to lock in this readiness boost.";
                } elseif ($delta < 0) {
                    $title    = "📊 Readiness Recalibrated to {$newScore}%";
                    $subtitle = "Recent diagnostic trends show minor dip (" . number_format(abs($delta), 1) . "%).";
                    $badge    = '▼ Attention Needed';
                    $next     = "Log a 25-minute focus session or review weak topics to recover momentum.";
                } else {
                    $title    = "📊 Readiness Score Stable at {$newScore}%";
                    $subtitle = "Cognitive telemetry shows steady performance across test attempts.";
                    $badge    = 'Stable';
                    $next     = "Take a full-length mock test to challenge your score higher.";
                }
                return [$title, $subtitle, $badge, $next];
            }

            case 'RANK_CHANGED': {
                $rank = (int) ($payload['predicted_rank'] ?? $payload['rank'] ?? 0);
                if ($rank > 0 && $rank <= 500) {
                    $title    = "🏆 Target Rank Estimate: Top {$rank}!";
                    $subtitle = "Your recent performance projects you into the elite competitive bracket.";
                    $badge    = "Top {$rank}";
                    $next     = "Focus on high-weightage weak chapters to push towards Top 100.";
                } elseif ($rank > 0) {
                    $title    = "🏆 Rank Estimate Updated: Rank {$rank}";
                    $subtitle = "Calculated from your accuracy, difficulty weighting, and consistency.";
                    $badge    = "Rank {$rank}";
                    $next     = "Eliminate 2 weak sub-topics this week to boost your predicted rank.";
                } else {
                    $title    = "🏆 Potential Rank Recalibrated";
                    $subtitle = "Rank engine updated based on latest test diagnostics.";
                    $badge    = 'Rank Engine';
                    $next     = "Complete more test attempts to refine rank precision.";
                }
                return [$title, $subtitle, $badge, $next];
            }

            case 'WEAKNESS_IDENTIFIED': {
                $topic = $payload['sub_topic_name'] ?? ($payload['topic_name'] ?? 'a topic');
                $title = "⚠️ High-Return Focus Area Identified: {$topic}";
                $subtitle = "Diagnostic gap detected in recent test attempts. Flagged on Weakness Radar.";
                $badge = 'Priority Target';
                $next  = "Spend your next 25-minute session revising concepts in {$topic}.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'WEAKNESS_IMPROVED': {
                $topic = $payload['sub_topic_name'] ?? ($payload['topic_name'] ?? 'a topic');
                $title = "✅ Diagnostic Gap Resolved: {$topic}";
                $subtitle = "{$topic} is no longer a weak chapter! Your accuracy has surpassed mastery threshold.";
                $badge = '✅ Mastery';
                $next  = "Great progress! Move to the next flagged topic on your Weakness Radar.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'BRAIN_DUMP_WRITTEN': {
                $title    = "✍️ Mind Cleared & Focused";
                $subtitle = "Freeform thought reflection recorded. Reduces cognitive load before deep study.";
                $badge    = 'Cognitive Reset';
                $next     = "Now enter a 45-minute Focus Session with maximum mental clarity.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'REWIRE_SESSION_LOGGED': {
                $title    = "🧠 Mindset & Stress Audit Complete";
                $subtitle = "REWIRE audit logged. Mental toughness and resilience are key for exam day.";
                $badge    = 'Mental Toughness';
                $next     = "Review your weekly stress indicators in the REWIRE panel.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'STREAK_INCREMENTED': {
                $count = (int) ($payload['streak_count'] ?? 1);
                $title = "🔥 {$count}-Day Study Streak Active!";
                $subtitle = "Consistency is your greatest advantage over competition. You're building daily habits.";
                $badge = $count >= 30 ? '👑 30-Day Legend' : ($count >= 7 ? '🔥 Weekly Streak' : 'Streak Active');
                $next  = "Log at least one focus session tomorrow to keep your streak burning.";
                return [$title, $subtitle, $badge, $next];
            }

            case 'SYSTEM_RECOMMENDATION': {
                $message = $this->safeLabel($payload['message'] ?? null, 'Smart AI Insight');
                $title   = "💡 AI Coach Insight: {$message}";
                $subtitle= $this->safeLabel($payload['reason'] ?? null, 'Generated from your recent readiness and score telemetry.');
                $badge   = 'AI Recommendation';
                $next    = "Execute this action today for maximum rank improvement.";
                return [$title, $subtitle, $badge, $next];
            }

            default: {
                $title    = "📌 " . ucwords(strtolower(str_replace('_', ' ', $eventType)));
                $subtitle = "Activity successfully recorded in your Learning Ledger.";
                $badge    = 'Activity';
                $next     = "Keep progressing through your daily study plan.";
                return [$title, $subtitle, $badge, $next];
            }
        }
    }

    /**
     * Decode a JSON payload string safely.
     *
     * @param string $json
     * @return array
     */
    protected function decodePayload(string $json): array {
        if (empty($json)) {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Format a MySQL datetime string into a human-readable label.
     *
     * @param string $datetime MySQL DATETIME string.
     * @return string
     */
    protected function formatDate(string $datetime): string {
        if (empty($datetime)) {
            return '';
        }
        try {
            $ts   = strtotime($datetime);
            $now  = time();
            $diff = $now - $ts;

            if ($diff < 60) {
                return 'Just now';
            } elseif ($diff < 3600) {
                $mins = (int) floor($diff / 60);
                return "{$mins} min ago";
            } elseif ($diff < 86400) {
                $hours = (int) floor($diff / 3600);
                return "{$hours} hr ago";
            } elseif ($diff < 172800) {
                return 'Yesterday';
            } else {
                return date('D, M j', $ts);
            }
        } catch (\Throwable $e) {
            return $datetime;
        }
    }
}
