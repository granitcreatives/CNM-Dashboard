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
        $eventType = $event['event_type'] ?? 'UNKNOWN';
        $category  = $event['category']   ?? 'growth';
        $payload   = $this->decodePayload($event['payload_json'] ?? '{}');
        $score     = (float) ($event['score'] ?? 0);
        $xp        = (int)   ($event['xp_earned'] ?? 0);

        $visual = self::CATEGORY_VISUAL[$category] ?? self::CATEGORY_VISUAL['growth'];

        [$title, $subtitle, $badge, $actionNext] = $this->buildPresentation($eventType, $payload, $score, $xp);

        return [
            'event_id'             => (int) ($event['event_id'] ?? 0),
            'event_type'           => $eventType,
            'category'             => $category,
            'importance'           => $event['importance'] ?? 'low',
            'icon'                 => $visual['icon'],
            'color'                => $visual['color'],
            'title'                => $title,
            'subtitle'             => $subtitle,
            'badge'                => $badge,
            'action_recommendation'=> $actionNext,
            'formatted_score'      => $score > 0 ? number_format($score, 1) . '%' : null,
            'formatted_date'       => $this->formatDate($event['occurred_at'] ?? ''),
            'occurred_at'          => $event['occurred_at'] ?? '',
            'correlation_id'       => $event['correlation_id'] ?? null,
            'xp_earned'            => $xp > 0 ? "+{$xp} XP" : null,
        ];
    }

    /**
     * Format a collection of raw events.
     *
     * @param array $events
     * @return array
     */
    public function formatMany(array $events): array {
        return array_map(fn($e) => $this->format($e), $events);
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
                $message = $payload['message'] ?? 'Smart AI Insight';
                $title   = "💡 AI Coach Insight: {$message}";
                $subtitle= $payload['reason'] ?? 'Generated from your recent readiness and score telemetry.';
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
