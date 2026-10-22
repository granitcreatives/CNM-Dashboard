<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\OutboxWorkerService;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Lecture Progress Repository
 *
 * Manages authoritative student lecture playback progress, resume positions,
 * explicit completion threshold verification, replay idempotency via stable action IDs,
 * and downstream outbox event emission.
 */
class LectureProgressRepository {
    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected OutboxWorkerService $outboxService;

    protected string $tableProgress;
    protected string $tableLessons;
    protected string $tableCourses;

    public function __construct(
        CourseRepository $courseRepo,
        OutboxWorkerService $outboxService,
        ?wpdb $wpdb = null
    ) {
        $this->courseRepo = $courseRepo;
        $this->outboxService = $outboxService;

        if ($wpdb !== null) {
            $this->wpdb = $wpdb;
        } else {
            global $wpdb;
            $this->wpdb = $wpdb;
        }

        $this->tableProgress = $this->wpdb->prefix . 'cnm_lecture_progress';
        $this->tableLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $this->tableCourses  = $this->wpdb->prefix . 'cnm_courses';
    }

    /**
     * Get existing progress record for a student and lesson.
     */
    public function getProgress(int $studentId, int $lessonId): ?object {
        if ($studentId <= 0 || $lessonId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableProgress} WHERE student_id = %d AND lesson_id = %d LIMIT 1",
            $studentId,
            $lessonId
        ));

        return $row ?: null;
    }

    /**
     * Record playback heartbeat / resume position.
     * Note: Telemetry is explicitly treated as client-reported playback activity.
     *
     * @param int        $studentId
     * @param int        $lessonId
     * @param int        $positionSeconds
     * @param int        $durationSeconds
     * @param array|null $clientTelemetry
     * @return array Updated progress data.
     */
    public function recordHeartbeat(
        int $studentId,
        int $lessonId,
        int $positionSeconds,
        int $durationSeconds,
        ?array $clientTelemetry = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Heartbeat requires positive student ID and lesson ID.");
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new RuntimeException("Lesson {$lessonId} not found.");
        }

        $courseId = (int) $lesson->course_id;
        $now = current_time('mysql');

        // Advisory lock per student-lesson to serialize concurrent heartbeats/playback tabs
        $lockKey = "cnm_prog_{$studentId}_{$lessonId}";
        $lockAcquired = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockKey));

        try {
            $existing = $this->getProgress($studentId, $lessonId);

            $pos = max(0, $positionSeconds);
            $dur = ($durationSeconds > 0) ? $durationSeconds : (int) $lesson->duration_seconds;
            if ($dur <= 0) {
                $dur = max(1, $pos);
            }

            $furthest = $existing ? max((int) $existing->furthest_position_seconds, $pos) : $pos;
            $progressPct = min(100.0, round(($furthest / $dur) * 100, 2));

            // Format client telemetry payload with explicit attribution
            $telemetryRecord = [
                'type'        => 'client_reported_heartbeat',
                'reported_at' => $now,
                'client_data' => $clientTelemetry ?: [],
            ];
            $telemetryJson = json_encode($telemetryRecord);

            if (!$existing) {
                $this->wpdb->insert($this->tableProgress, [
                    'student_id'                => $studentId,
                    'course_id'                 => $courseId,
                    'lesson_id'                 => $lessonId,
                    'last_position_seconds'     => $pos,
                    'furthest_position_seconds' => $furthest,
                    'duration_seconds'          => $dur,
                    'progress_percent'          => $progressPct,
                    'is_completed'              => 0,
                    'completed_at'              => null,
                    'completion_action_id'      => null,
                    'play_count'                => 1,
                    'last_played_at'            => $now,
                    'client_telemetry'          => $telemetryJson,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ], ['%d', '%d', '%d', '%d', '%d', '%d', '%f', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s']);
            } else {
                // Reopening / resuming: preserve existing completion status and completed_at
                $this->wpdb->update($this->tableProgress, [
                    'last_position_seconds'     => $pos,
                    'furthest_position_seconds' => $furthest,
                    'duration_seconds'          => $dur,
                    'progress_percent'          => max((float) $existing->progress_percent, $progressPct),
                    'play_count'                => (int) $existing->play_count + 1,
                    'last_played_at'            => $now,
                    'client_telemetry'          => $telemetryJson,
                    'updated_at'                => $now,
                ], ['id' => $existing->id], ['%d', '%d', '%d', '%f', '%d', '%s', '%s', '%s'], ['%d']);
            }

            $updated = $this->getProgress($studentId, $lessonId);

            return [
                'student_id'                => $studentId,
                'course_id'                 => $courseId,
                'lesson_id'                 => $lessonId,
                'last_position_seconds'     => (int) $updated->last_position_seconds,
                'furthest_position_seconds' => (int) $updated->furthest_position_seconds,
                'duration_seconds'          => (int) $updated->duration_seconds,
                'progress_percent'          => (float) $updated->progress_percent,
                'is_completed'              => (bool) $updated->is_completed,
                'completed_at'              => $updated->completed_at,
                'last_played_at'            => $updated->last_played_at,
            ];
        } finally {
            if ($lockAcquired === 1) {
                $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
            }
        }
    }

    /**
     * Record lesson completion with explicit threshold verification and stable action idempotency.
     * Replaying the same completion request or reopening an already completed lesson
     * will never duplicate completion effects or re-emit outbox events.
     *
     * @param int        $studentId
     * @param int        $lessonId
     * @param string     $actionId
     * @param int        $positionSeconds
     * @param int        $durationSeconds
     * @param array|null $clientTelemetry
     * @return array
     */
    public function recordCompletion(
        int $studentId,
        int $lessonId,
        string $actionId,
        int $positionSeconds,
        int $durationSeconds,
        ?array $clientTelemetry = null
    ): array {
        if ($studentId <= 0 || $lessonId <= 0) {
            throw new InvalidArgumentException("Completion requires positive student ID and lesson ID.");
        }

        $actionId = trim($actionId);
        if ($actionId === '') {
            throw new InvalidArgumentException("Completion requires a non-empty stable action ID.");
        }

        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson) {
            throw new RuntimeException("Lesson {$lessonId} not found.");
        }

        $course = $this->courseRepo->getCourseById((int) $lesson->course_id);
        if (!$course) {
            throw new RuntimeException("Course for lesson {$lessonId} not found.");
        }

        $courseId = (int) $lesson->course_id;
        $now = current_time('mysql');

        // Advisory lock per student-lesson to serialize concurrent completions
        $lockKey = "cnm_prog_{$studentId}_{$lessonId}";
        $lockAcquired = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, 5)", $lockKey));

        try {
            // Resolve effective completion threshold percentage
            $effectiveThreshold = ($lesson->completion_threshold_pct > 0)
                ? (int) $lesson->completion_threshold_pct
                : (int) $course->completion_threshold_pct;

            $existing = $this->getProgress($studentId, $lessonId);

            // 1. Idempotency Check: Already completed
            if ($existing && (int) $existing->is_completed === 1) {
                // Already completed! Return existing record without re-emitting events
                return [
                    'success'                   => true,
                    'idempotent'                => true,
                    'student_id'                => $studentId,
                    'course_id'                 => $courseId,
                    'lesson_id'                 => $lessonId,
                    'last_position_seconds'     => (int) $existing->last_position_seconds,
                    'progress_percent'          => (float) $existing->progress_percent,
                    'is_completed'              => true,
                    'completed_at'              => $existing->completed_at,
                    'completion_action_id'      => $existing->completion_action_id,
                    'effective_threshold_pct'   => $effectiveThreshold,
                ];
            }

            // 2. Calculate progress percent
            $pos = max(0, $positionSeconds);
            $dur = ($durationSeconds > 0) ? $durationSeconds : (int) $lesson->duration_seconds;
            if ($dur <= 0) {
                $dur = max(1, $pos);
            }

            $furthest = $existing ? max((int) $existing->furthest_position_seconds, $pos) : $pos;
            $progressPct = min(100.0, round(($furthest / $dur) * 100, 2));

            // 3. Threshold Check
            if ($progressPct < $effectiveThreshold) {
                return [
                    'success'                 => false,
                    'error'                   => 'threshold_not_met',
                    'message'                 => "Completion threshold of {$effectiveThreshold}% not met (current: {$progressPct}%).",
                    'progress_percent'        => $progressPct,
                    'effective_threshold_pct' => $effectiveThreshold,
                ];
            }

            // 4. Mark Completed Authoritatively within Database Transaction
            $this->wpdb->query('START TRANSACTION');
            try {
                $telemetryRecord = [
                    'type'        => 'client_reported_completion',
                    'action_id'   => $actionId,
                    'reported_at' => $now,
                    'client_data' => $clientTelemetry ?: [],
                ];
                $telemetryJson = json_encode($telemetryRecord);

                if (!$existing) {
                    $this->wpdb->insert($this->tableProgress, [
                        'student_id'                => $studentId,
                        'course_id'                 => $courseId,
                        'lesson_id'                 => $lessonId,
                        'last_position_seconds'     => $pos,
                        'furthest_position_seconds' => $furthest,
                        'duration_seconds'          => $dur,
                        'progress_percent'          => $progressPct,
                        'is_completed'              => 1,
                        'completed_at'              => $now,
                        'completion_action_id'      => $actionId,
                        'play_count'                => 1,
                        'last_played_at'            => $now,
                        'client_telemetry'          => $telemetryJson,
                        'created_at'                => $now,
                        'updated_at'                => $now,
                    ], ['%d', '%d', '%d', '%d', '%d', '%d', '%f', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s']);
                } else {
                    $this->wpdb->update($this->tableProgress, [
                        'last_position_seconds'     => $pos,
                        'furthest_position_seconds' => $furthest,
                        'duration_seconds'          => $dur,
                        'progress_percent'          => $progressPct,
                        'is_completed'              => 1,
                        'completed_at'              => $now,
                        'completion_action_id'      => $actionId,
                        'last_played_at'            => $now,
                        'client_telemetry'          => $telemetryJson,
                        'updated_at'                => $now,
                    ], ['id' => $existing->id], ['%d', '%d', '%d', '%f', '%d', '%s', '%s', '%s', '%s'], ['%d']);
                }

                // 5. Emit Downstream Event via Transactional Outbox
                $outboxPayload = [
                    'student_id'       => $studentId,
                    'course_id'        => $courseId,
                    'lesson_id'        => $lessonId,
                    'course_title'     => $course->title,
                    'lesson_title'     => $lesson->title,
                    'progress_percent' => $progressPct,
                    'position_seconds' => $pos,
                    'duration_seconds' => $dur,
                    'completed_at'     => $now,
                ];

                $toolKey = "course_{$courseId}_lesson_{$lessonId}";
                $this->outboxService->enqueue(
                    $studentId,
                    'course_lecture',
                    $toolKey,
                    $actionId,
                    'lecture_completed',
                    $outboxPayload
                );

                $this->wpdb->query('COMMIT');
            } catch (\Throwable $txEx) {
                $this->wpdb->query('ROLLBACK');
                throw $txEx;
            }

            return [
                'success'                   => true,
                'idempotent'                => false,
                'student_id'                => $studentId,
                'course_id'                 => $courseId,
                'lesson_id'                 => $lessonId,
                'last_position_seconds'     => $pos,
                'progress_percent'          => $progressPct,
                'is_completed'              => true,
                'completed_at'              => $now,
                'completion_action_id'      => $actionId,
                'effective_threshold_pct'   => $effectiveThreshold,
            ];
        } finally {
            if ($lockAcquired === 1) {
                $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
            }
        }
    }

    /**
     * Get aggregate course progress for a student.
     */
    public function getCourseProgress(int $studentId, int $courseId): array {
        if ($studentId <= 0 || $courseId <= 0) {
            return [
                'total_lessons'     => 0,
                'completed_lessons' => 0,
                'progress_percent'  => 0.0,
            ];
        }

        $totalPublished = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableLessons} WHERE course_id = %d AND status = 'published'",
            $courseId
        ));

        $completedCount = 0;
        if ($totalPublished > 0) {
            $completedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableProgress} p
                 JOIN {$this->tableLessons} l ON p.lesson_id = l.id
                 WHERE p.student_id = %d AND p.course_id = %d AND p.is_completed = 1 AND l.status = 'published'",
                $studentId,
                $courseId
            ));
        }

        $pct = ($totalPublished > 0) ? round(($completedCount / $totalPublished) * 100, 1) : 0.0;

        return [
            'total_lessons'     => $totalPublished,
            'completed_lessons' => $completedCount,
            'progress_percent'  => $pct,
        ];
    }

    /**
     * Get student overall curriculum summary for dashboard read models.
     */
    public function getStudentSummary(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'enrolled_courses_count'   => 0,
                'completed_lectures_count' => 0,
                'active_courses'           => [],
                'recent_lesson'            => null,
            ];
        }

        $accessibleCourses = $this->courseRepo->getAccessibleCourses($studentId);

        $completedLectures = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableProgress} p
             JOIN {$this->tableLessons} l ON p.lesson_id = l.id
             WHERE p.student_id = %d AND p.is_completed = 1 AND l.status = 'published'",
            $studentId
        ));

        $recentRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT p.lesson_id, p.course_id, p.last_position_seconds, p.progress_percent, p.last_played_at,
                    l.title as lesson_title, c.title as course_title
             FROM {$this->tableProgress} p
             JOIN {$this->tableLessons} l ON p.lesson_id = l.id
             JOIN {$this->tableCourses} c ON p.course_id = c.id
             WHERE p.student_id = %d AND l.status = 'published' AND c.status = 'published'
             ORDER BY p.last_played_at DESC LIMIT 1",
            $studentId
        ));

        $recentLesson = null;
        if ($recentRow) {
            $recentLesson = [
                'lesson_id'             => (int) $recentRow->lesson_id,
                'course_id'             => (int) $recentRow->course_id,
                'lesson_title'          => $recentRow->lesson_title,
                'course_title'          => $recentRow->course_title,
                'last_position_seconds' => (int) $recentRow->last_position_seconds,
                'progress_percent'      => (float) $recentRow->progress_percent,
                'last_played_at'        => $recentRow->last_played_at,
            ];
        }

        return [
            'enrolled_courses_count'   => count($accessibleCourses),
            'completed_lectures_count' => $completedLectures,
            'active_courses'           => array_slice($accessibleCourses, 0, 5),
            'recent_lesson'            => $recentLesson,
        ];
    }
}
