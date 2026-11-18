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
        'IDENTITY_AUDIT_SAVED'      => 'reflection',
        'FEAR_DECONSTRUCTOR_LOGGED' => 'reflection',
        'PANIC_DETECTOR_LOGGED'     => 'reflection',
        'RESET_ENGINE_LOGGED'       => 'reflection',
        'BUG_TRACKER_LOGGED'        => 'reflection',
        'OPERATOR_PROFILE_SAVED'    => 'reflection',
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
        'IDENTITY_AUDIT_SAVED'      => 'medium',
        'FEAR_DECONSTRUCTOR_LOGGED' => 'medium',
        'PANIC_DETECTOR_LOGGED'     => 'medium',
        'RESET_ENGINE_LOGGED'       => 'medium',
        'BUG_TRACKER_LOGGED'        => 'medium',
        'OPERATOR_PROFILE_SAVED'    => 'medium',
        'DOUBT_SUBMITTED'        => 'medium',
        'DOUBT_ANSWERED'         => 'medium',
        'DOUBT_RESOLVED'         => 'medium',
        'DOUBT_REOPENED'         => 'medium',
    ];

    /**
     * Event types that are strictly private to the student + AI only (never visible to parent or mentor).
     *
     * @var array<int, string>
     */
    public const PRIVATE_EVENT_TYPES = [
        'BRAIN_DUMP_WRITTEN',
        'REWIRE_SESSION_LOGGED',
        'STATE_SAVED',
        'IDENTITY_AUDIT_SAVED',
        'FEAR_DECONSTRUCTOR_LOGGED',
        'PANIC_DETECTOR_LOGGED',
        'RESET_ENGINE_LOGGED',
        'BUG_TRACKER_LOGGED',
        'OPERATOR_PROFILE_SAVED',
    ];

    /**
     * Tool identifiers excluded from parent/mentor visibility per AccessPolicy.
     *
     * @var array<int, string>
     */
    public const PRIVATE_TOOL_TYPES = [
        'identity_audit',
        'brain_dump',
        'rise_brain_dump',
        'fear_deconstructor',
        'rise_fear',
        'panic_detector',
        'rise_panic',
        'reset_engine',
        'rewire_reset',
        'emergency_mode',
        'rewire_emergency',
        'bug_tracker',
        'operator_profile',
        'rewire',
    ];

    /**
     * Sensitive payload keys that must never be persisted or exposed in timeline presentation.
     *
     * @var array<int, string>
     */
    public const SENSITIVE_PAYLOAD_KEYS = [
        'brain_dump',
        'brain_dump_text',
        'thought_dump',
        'raw_thoughts',
        'limiting_belief',
        'student_empowering_belief',
        'disempowering_belief',
        'fear_description',
        'fear_text',
        'worry_text',
        'anxiety_notes',
        'panic_trigger',
        'panic_notes',
        'trigger_name',
        'anchor_breath',
        'recovery_plan',
        'private_note',
        'private_notes',
        'personal_note',
        'reflection',
        'reflection_text',
        'reflection_notes',
        'student_reflection',
        'autopsy_reflection',
        'mistake_reflection',
        'root_cause',
        'journal_text',
        'journal_entry',
        'mental_dump',
        'free_write',
        'entry_text',
        'prompt_response',
        'identity_statement',
        'operator_notes',
        'what_worked',
        'what_got_in_way',
        'adjustments',
        'mentor_question',
        'outcome_note',
        'completion_note',
        'note',
        'notes',
        'content',
        'raw_content',
        'body',
        'text',
        'raw_text',
        'transcript',
        'user_email',
        'email',
        'phone',
        'password',
        'token',
        'share_token',
        'secret',
    ];

    /**
     * Normalize a payload key identifier (converting camelCase and hyphens to snake_case)
     * so sensitive key matching catches camelCase/hyphenated variants.
     *
     * @param string $rawKey
     * @return string
     */
    public static function normalizeKeyIdentifier(string $rawKey): string {
        $trimmed = trim($rawKey);
        if ($trimmed === '') {
            return '';
        }
        $snake = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $trimmed);
        $snake = strtolower((string) $snake);
        $snake = preg_replace('/[^a-z0-9_]+/', '_', $snake);
        return trim((string) $snake, '_');
    }

    /**
     * Determine whether a payload key is sensitive and must be stripped.
     *
     * @param string $rawKey
     * @return bool
     */
    public static function isSensitivePayloadKey(string $rawKey): bool {
        $norm = self::normalizeKeyIdentifier($rawKey);
        if ($norm === '') {
            return false;
        }
        if (in_array($norm, self::SENSITIVE_PAYLOAD_KEYS, true)) {
            return true;
        }
        $lower = strtolower(trim($rawKey));
        return in_array($lower, self::SENSITIVE_PAYLOAD_KEYS, true);
    }

    /**
     * Extract all candidate tool identifiers from a payload (including nested data/meta objects).
     *
     * @param array $payload
     * @return array<int, string>
     */
    public static function extractToolCandidates(array $payload): array {
        $candidates = [];
        $topKeys = ['tool_type', 'source_tool', 'tool'];
        foreach ($topKeys as $k) {
            if (isset($payload[$k]) && (is_string($payload[$k]) || is_numeric($payload[$k]))) {
                $val = strtolower(trim((string) $payload[$k]));
                if ($val !== '') {
                    $candidates[] = $val;
                }
            }
        }
        foreach (['data', 'meta', 'context'] as $nestedKey) {
            if (isset($payload[$nestedKey]) && is_array($payload[$nestedKey])) {
                foreach ($topKeys as $k) {
                    if (isset($payload[$nestedKey][$k]) && (is_string($payload[$nestedKey][$k]) || is_numeric($payload[$nestedKey][$k]))) {
                        $val = strtolower(trim((string) $payload[$nestedKey][$k]));
                        if ($val !== '') {
                            $candidates[] = $val;
                        }
                    }
                }
            }
        }
        return array_values(array_unique($candidates));
    }

    /**
     * Determine whether a tool identifier belongs to a private student-only tool.
     *
     * @param string $toolCandidate
     * @return bool
     */
    public static function isPrivateToolIdentifier(string $toolCandidate): bool {
        $norm = strtolower(trim($toolCandidate));
        if ($norm === '') {
            return false;
        }
        if (in_array($norm, self::PRIVATE_TOOL_TYPES, true)) {
            return true;
        }
        return str_starts_with($norm, 'rewire_') || str_starts_with($norm, 'rise_brain');
    }

    /**
     * Resolve the canonical Journey event type for legacy/raw events where private tools
     * were logged under generic RISE_ROUTINE_LOGGED.
     *
     * @param string $journeyType
     * @param array  $payload
     * @return string
     */
    public static function resolveCanonicalEventType(string $journeyType, array $payload = []): string {
        $normalizedType = strtoupper(trim($journeyType));
        if ($normalizedType === 'RISE_ROUTINE_LOGGED') {
            foreach (self::extractToolCandidates($payload) as $toolCandidate) {
                if (in_array($toolCandidate, ['brain_dump', 'rise_brain_dump'], true) || str_starts_with($toolCandidate, 'rise_brain')) {
                    return 'BRAIN_DUMP_WRITTEN';
                }
                if (self::isPrivateToolIdentifier($toolCandidate)) {
                    return 'REWIRE_SESSION_LOGGED';
                }
            }
        }
        return $normalizedType !== '' ? $normalizedType : 'UNKNOWN';
    }

    /**
     * Event type → visibility bitmask mapping.
     * Brain Dump / REWIRE / State saves are private to student + AI only.
     * Unknown event types fail closed to VIS_STUDENT_AI_ONLY (17).
     *
     * @var array<string, int>
     */
    protected const VISIBILITY_MAP = [
        'LECTURE_COMPLETED'       => self::VIS_ALL,               // 31
        'ADMISSION_COMPLETED'     => self::VIS_ALL,               // 31
        'CHECKPOINT_COMPLETED'    => self::VIS_ALL,               // 31
        'REVISION_ITEM_ADDED'     => self::VIS_ALL,               // 31
        'DOUBT_SUBMITTED'         => self::VIS_ALL,               // 31
        'DOUBT_ANSWERED'          => self::VIS_ALL,               // 31
        'DOUBT_RESOLVED'          => self::VIS_ALL,               // 31
        'DOUBT_REOPENED'          => self::VIS_ALL,               // 31
        'BRAIN_DUMP_WRITTEN'      => self::VIS_STUDENT_AI_ONLY,   // 17
        'REWIRE_SESSION_LOGGED'   => self::VIS_STUDENT_AI_ONLY,   // 17
        'STATE_SAVED'             => self::VIS_STUDENT_AI_ONLY,   // 17
        'IDENTITY_AUDIT_SAVED'      => self::VIS_STUDENT_AI_ONLY, // 17
        'FEAR_DECONSTRUCTOR_LOGGED' => self::VIS_STUDENT_AI_ONLY, // 17
        'PANIC_DETECTOR_LOGGED'     => self::VIS_STUDENT_AI_ONLY, // 17
        'RESET_ENGINE_LOGGED'       => self::VIS_STUDENT_AI_ONLY, // 17
        'BUG_TRACKER_LOGGED'        => self::VIS_STUDENT_AI_ONLY, // 17
        'OPERATOR_PROFILE_SAVED'    => self::VIS_STUDENT_AI_ONLY, // 17
        'TEST_COMPLETED'          => self::VIS_ALL,               // 31
        'FOCUS_SESSION_COMPLETED' => self::VIS_ALL,               // 31
        'MISSION_COMPLETED'       => self::VIS_ALL,               // 31
        'MISSION_STARTED'         => self::VIS_ALL,               // 31
        'MISSION_GENERATED'       => self::VIS_ALL,               // 31
        'READINESS_CHANGED'       => self::VIS_ALL,               // 31
        'RANK_CHANGED'            => self::VIS_ALL,               // 31
        'WEAKNESS_IDENTIFIED'     => self::VIS_ALL,               // 31
        'WEAKNESS_IMPROVED'       => self::VIS_ALL,               // 31
        'WEAKNESS_UPDATED'        => self::VIS_ALL,               // 31
        'RISE_ROUTINE_LOGGED'     => self::VIS_ALL,               // 31
        'PLANNER_TASK_COMPLETED'  => self::VIS_ALL,               // 31
        'STREAK_INCREMENTED'      => self::VIS_ALL,               // 31
        'SYSTEM_RECOMMENDATION'   => self::VIS_ALL,               // 31
    ];

    /**
     * Resolve the canonical visibility bitmask for an event type and payload.
     * Fails closed to VIS_STUDENT_AI_ONLY (17) for private tools or unknown event types.
     *
     * @param string $journeyType
     * @param array  $payload
     * @return int
     */
    public static function getVisibilityForEventType(string $journeyType, array $payload = []): int {
        $canonicalType = self::resolveCanonicalEventType($journeyType, $payload);
        if (in_array($canonicalType, self::PRIVATE_EVENT_TYPES, true)) {
            return self::VIS_STUDENT_AI_ONLY;
        }
        foreach (self::extractToolCandidates($payload) as $toolCandidate) {
            if (self::isPrivateToolIdentifier($toolCandidate)) {
                return self::VIS_STUDENT_AI_ONLY;
            }
        }
        return self::VISIBILITY_MAP[$canonicalType] ?? self::VIS_STUDENT_AI_ONLY;
    }

    /**
     * Resolve the effective caller visibility bitmask when an audience mask is omitted (null).
     * Fails closed against private reflection exposure: only an authenticated student viewing
     * their own timeline receives VIS_STUDENT (1). Unauthenticated or omitted contexts default
     * to (VIS_PARENT | VIS_MENTOR) = 6, excluding VIS_STUDENT_AI_ONLY (17) events.
     *
     * @param int $targetStudentId
     * @return int
     */
    public static function resolveCallerVisibilityMask(int $targetStudentId = 0): int {
        $currentUserId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        if ($currentUserId <= 0 || !function_exists('wp_get_current_user')) {
            return self::VIS_PARENT | self::VIS_MENTOR;
        }

        $user  = wp_get_current_user();
        $roles = (array) ($user ? ($user->roles ?? []) : []);
        $isAdmin = in_array('administrator', $roles, true)
            || (function_exists('current_user_can') && current_user_can('manage_options'));

        if (!$isAdmin && in_array('parent', $roles, true)) {
            return self::VIS_PARENT;
        }

        if (!$isAdmin && class_exists('\\CNM\\Dashboard\\Services\\Onboarding\\OnboardingJourneyService')
            && \CNM\Dashboard\Services\Onboarding\OnboardingJourneyService::isEligibleMentor($user)
            && ($targetStudentId <= 0 || $currentUserId !== $targetStudentId)
        ) {
            return self::VIS_MENTOR;
        }

        if ($isAdmin) {
            return ($targetStudentId > 0 && $targetStudentId === $currentUserId)
                ? self::VIS_STUDENT
                : self::VIS_ADMIN;
        }

        $isStudent = in_array('student', $roles, true)
            || (function_exists('current_user_can') && current_user_can('cnm_view_student_dashboard'));
        if ($isStudent && ($targetStudentId <= 0 || $currentUserId === $targetStudentId)) {
            return self::VIS_STUDENT;
        }

        return self::VIS_PARENT | self::VIS_MENTOR;
    }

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
        $canonicalType = self::resolveCanonicalEventType($journeyType, $rawPayload);
        $visibility = self::getVisibilityForEventType($canonicalType, $rawPayload);

        // Sanitize every string value in the payload and strip sensitive fields
        $sanitizedPayload = $this->sanitizePayload($rawPayload);

        $category   = self::CATEGORY_MAP[$canonicalType]    ?? 'growth';
        $importance = self::IMPORTANCE_MAP[$canonicalType]  ?? 'low';

        // Extract numeric score if present in the payload
        $score = $this->extractScore($sanitizedPayload, $canonicalType);

        // Extract XP from payload if the V1 module embedded it
        $xpEarned = isset($sanitizedPayload['xp_earned']) ? (int) $sanitizedPayload['xp_earned'] : 0;

        return [
            'student_id'     => $studentId,
            'event_type'     => $canonicalType,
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
     * Recursively sanitize all string values in a payload array and strip sensitive reflection/PII keys.
     * Supports both associative maps and sequential arrays of objects.
     *
     * @param array $payload
     * @return array
     */
    public function sanitizePayload(array $payload): array {
        if (array_is_list($payload)) {
            $cleanList = [];
            foreach ($payload as $item) {
                if (is_array($item)) {
                    $cleanList[] = $this->sanitizePayload($item);
                } elseif (is_string($item)) {
                    $cleanList[] = function_exists('sanitize_textarea_field')
                        ? sanitize_textarea_field($item)
                        : trim(strip_tags($item));
                } else {
                    $cleanList[] = $item;
                }
            }
            return $cleanList;
        }

        $clean = [];
        foreach ($payload as $key => $value) {
            $rawKey = (string) $key;
            if (self::isSensitivePayloadKey($rawKey)) {
                continue;
            }
            $cleanKey = function_exists('sanitize_key')
                ? sanitize_key($rawKey)
                : self::normalizeKeyIdentifier($rawKey);
            if ($cleanKey === '' || self::isSensitivePayloadKey($cleanKey)) {
                continue;
            }
            if (is_array($value)) {
                $clean[$cleanKey] = $this->sanitizePayload($value);
            } elseif (is_string($value)) {
                $clean[$cleanKey] = function_exists('sanitize_textarea_field')
                    ? sanitize_textarea_field($value)
                    : trim(strip_tags($value));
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

        $canonicalType    = self::resolveCanonicalEventType($journeyType, $data);
        $visibility       = self::getVisibilityForEventType($canonicalType, $data);
        $sanitizedPayload = $this->sanitizePayload($data);

        $category   = self::CATEGORY_MAP[$canonicalType]   ?? 'growth';
        $importance = self::IMPORTANCE_MAP[$canonicalType] ?? 'low';
        $score      = $this->extractScore($sanitizedPayload, $canonicalType);
        $xpEarned   = isset($sanitizedPayload['xp_earned']) ? (int) $sanitizedPayload['xp_earned'] : 0;

        $isPrivate = ($visibility === self::VIS_STUDENT_AI_ONLY);
        $title = (!$isPrivate && !empty($sanitizedPayload['title']))
            ? sanitize_text_field((string) $sanitizedPayload['title'])
            : ((!$isPrivate && !empty($sanitizedPayload['lesson_title'])) ? 'Lecture: ' . sanitize_text_field((string) $sanitizedPayload['lesson_title']) : null);
        $subtitle = (!$isPrivate && !empty($sanitizedPayload['subtitle']))
            ? sanitize_text_field((string) $sanitizedPayload['subtitle'])
            : ((!$isPrivate && !empty($sanitizedPayload['course_title'])) ? 'Course: ' . sanitize_text_field((string) $sanitizedPayload['course_title']) : null);

        return [
            'student_id'     => $studentId,
            'event_type'     => $canonicalType,
            'event_version'  => 1,
            'correlation_id' => $correlationId,
            'category'       => $category,
            'importance'     => $importance,
            'title'          => $title,
            'subtitle'       => $subtitle,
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
