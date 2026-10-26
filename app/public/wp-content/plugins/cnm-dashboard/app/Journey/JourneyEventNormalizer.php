<?php
namespace CNM\Dashboard\Journey;

use CNM\Dashboard\Contracts\EventInterface;

/**
 * JourneyEventNormalizer — Single responsibility: transform raw V1 EventInterface
 * payloads into standardized Journey event arrays ready for persistence.
 *
 * This class contains NO SQL, NO WordPress hooks, and NO presentation logic.
 * Pure transformation only.
 *
 * Visibility is stored as an integer bitmask:
 *   1  = student
 *   2  = parent
 *   4  = mentor
 *   8  = admin
 *   16 = ai
 * Default (all audiences): 1|2|4|8|16 = 31
 */
class JourneyEventNormalizer {
    // Visibility bitmask constants
    public const VIS_STUDENT = 1;
    public const VIS_PARENT  = 2;
    public const VIS_MENTOR  = 4;
    public const VIS_ADMIN   = 8;
    public const VIS_AI      = 16;
    public const VIS_ALL     = 31; // 1|2|4|8|16

    // Audience presets for common patterns
    public const VIS_STUDENT_AI_ONLY     = 17; // 1|16
    public const VIS_STUDENT_PARENT      = 3;  // 1|2
    public const VIS_STUDENT_PARENT_ADMIN = 11; // 1|2|8

    /**
     * Event type → category mapping.
     *
     * @var array<string, string>
     */
    protected const CATEGORY_MAP = [
        'LECTURE_COMPLETED'    => 'academic',
        'ADMISSION_COMPLETED'  => 'academic',
        'TEST_COMPLETED'       => 'academic',
        'CHECKPOINT_COMPLETED' => 'academic',
        'REVISION_ITEM_ADDED'  => 'academic',
        'FOCUS_SESSION_COMPLETED' => 'routine',
        'MISSION_COMPLETED'    => 'routine',
        'MISSION_STARTED'      => 'routine',
        'MISSION_GENERATED'    => 'routine',
        'READINESS_CHANGED'    => 'growth',
        'RANK_CHANGED'         => 'growth',
        'WEAKNESS_IDENTIFIED'  => 'warning',
        'WEAKNESS_IMPROVED'    => 'growth',
        'WEAKNESS_UPDATED'     => 'academic',
        'BRAIN_DUMP_WRITTEN'   => 'reflection',
        'REWIRE_SESSION_LOGGED'=> 'reflection',
        'RISE_ROUTINE_LOGGED'  => 'routine',
        'PLANNER_TASK_COMPLETED' => 'routine',
        'STREAK_INCREMENTED'   => 'growth',
        'SYSTEM_RECOMMENDATION'=> 'recommendation',
        'STATE_SAVED'          => 'routine',
        'DOUBT_SUBMITTED'      => 'academic',
        'DOUBT_ANSWERED'       => 'academic',
        'DOUBT_RESOLVED'       => 'academic',
        'DOUBT_REOPENED'       => 'academic',
    ];

    /**
     * Event type → importance mapping.
     *
     * @var array<string, string>
     */
    protected const IMPORTANCE_MAP = [
        'LECTURE_COMPLETED'      => 'medium',
        'ADMISSION_COMPLETED'    => 'high',
        'TEST_COMPLETED'         => 'high',
        'CHECKPOINT_COMPLETED'   => 'medium',
        'REVISION_ITEM_ADDED'    => 'medium',
        'FOCUS_SESSION_COMPLETED'=> 'medium',
        'MISSION_COMPLETED'      => 'medium',
        'MISSION_STARTED'        => 'low',
        'MISSION_GENERATED'      => 'low',
        'READINESS_CHANGED'      => 'high',
        'RANK_CHANGED'           => 'high',
        'WEAKNESS_IDENTIFIED'    => 'high',
        'WEAKNESS_IMPROVED'      => 'high',
        'WEAKNESS_UPDATED'       => 'medium',
        'BRAIN_DUMP_WRITTEN'     => 'medium',
        'REWIRE_SESSION_LOGGED'  => 'medium',
        'RISE_ROUTINE_LOGGED'    => 'medium',
        'PLANNER_TASK_COMPLETED' => 'low',
        'STREAK_INCREMENTED'     => 'medium',
        'SYSTEM_RECOMMENDATION'  => 'high',
        'STATE_SAVED'            => 'low',
        'DOUBT_SUBMITTED'        => 'medium',
        'DOUBT_ANSWERED'         => 'medium',
        'DOUBT_RESOLVED'         => 'medium',
        'DOUBT_REOPENED'         => 'medium',
    ];

    /**
     * Event type → visibility bitmask mapping.
     * Brain Dump / REWIRE are private to student + AI only.
     *
     * @var array<string, int>
     */
    protected const VISIBILITY_MAP = [
        'LECTURE_COMPLETED'     => self::VIS_ALL,               // 31
        'ADMISSION_COMPLETED'   => self::VIS_ALL,               // 31
        'CHECKPOINT_COMPLETED'  => self::VIS_ALL,               // 31
        'REVISION_ITEM_ADDED'   => self::VIS_ALL,               // 31
        'DOUBT_SUBMITTED'       => self::VIS_ALL,               // 31
        'DOUBT_ANSWERED'        => self::VIS_ALL,               // 31
        'DOUBT_RESOLVED'        => self::VIS_ALL,               // 31
        'DOUBT_REOPENED'        => self::VIS_ALL,               // 31
        'BRAIN_DUMP_WRITTEN'    => self::VIS_STUDENT_AI_ONLY,  // 17
        'REWIRE_SESSION_LOGGED' => self::VIS_STUDENT_AI_ONLY,  // 17
        'STATE_SAVED'           => self::VIS_STUDENT_AI_ONLY,  // 17
        'TEST_COMPLETED'        => self::VIS_ALL,               // 31
        'FOCUS_SESSION_COMPLETED'=> self::VIS_ALL,              // 31
        'MISSION_COMPLETED'     => self::VIS_ALL,               // 31
        'READINESS_CHANGED'     => self::VIS_ALL,               // 31
        'RANK_CHANGED'          => self::VIS_ALL,               // 31
        'WEAKNESS_IDENTIFIED'   => self::VIS_ALL,               // 31
        'WEAKNESS_IMPROVED'     => self::VIS_ALL,               // 31
    ];

    /**
     * Normalize a V1 EventInterface into a Journey-ready data array.
     *
     * @param EventInterface $event         The source domain event.
     * @param string         $journeyType   Canonical Journey event type (e.g. TEST_COMPLETED).
     * @param string         $correlationId UUID grouping related events.
     * @return array|null Normalized event array or null if event should be skipped.
     */
    public function normalize(EventInterface $event, string $journeyType, string $correlationId): ?array {
        $studentId = $event->getStudentId();

        if ($studentId <= 0) {
            return null;
        }

        $rawPayload = $event->getPayload();

        // Sanitize every string value in the payload
        $sanitizedPayload = $this->sanitizePayload($rawPayload);

        $category   = self::CATEGORY_MAP[$journeyType]    ?? 'growth';
        $importance = self::IMPORTANCE_MAP[$journeyType]  ?? 'low';
        $visibility = self::VISIBILITY_MAP[$journeyType]  ?? self::VIS_ALL;

        // Extract numeric score if present in the payload
        $score = $this->extractScore($sanitizedPayload, $journeyType);

        // Extract XP from payload if the V1 module embedded it
        $xpEarned = isset($sanitizedPayload['xp_earned']) ? (int) $sanitizedPayload['xp_earned'] : 0;

        return [
            'student_id'     => $studentId,
            'event_type'     => $journeyType,
            'event_version'  => 1,
            'correlation_id' => $correlationId,
            'category'       => $category,
            'importance'     => $importance,
            'title'          => null, // Intentionally null — presentation layer generates display text
            'subtitle'       => null, // Intentionally null — presentation layer generates display text
            'score'          => $score,
            'xp_earned'      => $xpEarned,
            'visibility'     => $visibility,
            'payload_json'   => wp_json_encode($sanitizedPayload),
            'metadata_json'  => wp_json_encode([
                'source_hook'    => $event->getName(),
                'source_version' => '1.0',
                'server_ts'      => time(),
            ]),
            'occurred_at'    => current_time('mysql'),
        ];
    }

    /**
     * Recursively sanitize all string values in a payload array.
     *
     * @param array $payload
     * @return array
     */
    public function sanitizePayload(array $payload): array {
        $clean = [];
        foreach ($payload as $key => $value) {
            $cleanKey = sanitize_key((string) $key);
            if (is_array($value)) {
                $clean[$cleanKey] = $this->sanitizePayload($value);
            } elseif (is_string($value)) {
                $clean[$cleanKey] = sanitize_textarea_field($value);
            } else {
                $clean[$cleanKey] = $value;
            }
        }
        return $clean;
    }

    /**
     * Extract a normalized numeric score from the payload based on event type.
     *
     * @param array  $payload
     * @param string $journeyType
     * @return float
     */
    protected function extractScore(array $payload, string $journeyType): float {
        switch ($journeyType) {
            case 'TEST_COMPLETED':
                return (float) ($payload['score_percentage'] ?? $payload['score_obtained'] ?? 0.00);
            case 'FOCUS_SESSION_COMPLETED':
                // focus_ratio is 0-1, store as 0-100
                $ratio = (float) ($payload['focus_ratio'] ?? 0.0);
                return round($ratio * 100, 2);
            case 'READINESS_CHANGED':
                return (float) ($payload['readiness_score'] ?? $payload['score'] ?? 0.00);
            case 'RANK_CHANGED':
                return (float) ($payload['predicted_rank'] ?? $payload['rank'] ?? 0.00);
            default:
                return (float) ($payload['score'] ?? 0.00);
        }
    }

    /**
     * Normalize a raw (studentId + data) payload from non-EventInterface modules.
     * Used for Brain Dump, REWIRE, RISE, Planner, and Streak hooks.
     *
     * @param int    $studentId
     * @param array  $data        Raw module payload.
     * @param string $journeyType Canonical Journey event type.
     * @param string $correlationId
     * @return array|null
     */
    public function normalizeRaw(int $studentId, array $data, string $journeyType, string $correlationId): ?array {
        if ($studentId <= 0) {
            return null;
        }

        $sanitizedPayload = $this->sanitizePayload($data);

        $category   = self::CATEGORY_MAP[$journeyType]   ?? 'growth';
        $importance = self::IMPORTANCE_MAP[$journeyType] ?? 'low';
        $visibility = self::VISIBILITY_MAP[$journeyType] ?? self::VIS_ALL;
        $score      = $this->extractScore($sanitizedPayload, $journeyType);
        $xpEarned   = isset($sanitizedPayload['xp_earned']) ? (int) $sanitizedPayload['xp_earned'] : 0;

        return [
            'student_id'     => $studentId,
            'event_type'     => $journeyType,
            'event_version'  => 1,
            'correlation_id' => $correlationId,
            'category'       => $category,
            'importance'     => $importance,
            'title'          => !empty($data['title']) ? sanitize_text_field($data['title']) : (!empty($data['lesson_title']) ? 'Lecture: ' . sanitize_text_field($data['lesson_title']) : null),
            'subtitle'       => !empty($data['subtitle']) ? sanitize_text_field($data['subtitle']) : (!empty($data['course_title']) ? 'Course: ' . sanitize_text_field($data['course_title']) : null),
            'score'          => $score,
            'xp_earned'      => $xpEarned,
            'visibility'     => $visibility,
            'payload_json'   => wp_json_encode($sanitizedPayload),
            'metadata_json'  => wp_json_encode([
                'source_hook'    => $journeyType,
                'source_version' => '1.0',
                'server_ts'      => time(),
            ]),
            'occurred_at'    => current_time('mysql'),
        ];
    }
}
