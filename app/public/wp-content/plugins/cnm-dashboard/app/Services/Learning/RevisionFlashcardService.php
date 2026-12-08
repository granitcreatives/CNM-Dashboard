<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Learning;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\App\Database\Learning\StudentNotesRepository;
use CNM\Dashboard\Database\ReviewQueueRepository;
use InvalidArgumentException;
use wpdb;

/**
 * Domain service orchestrating the Student Revision Scheduler,
 * SM-2/FSRS Active-Recall Flashcards, Notes Vault, Connected Learning Loop telemetry,
 * and Offline Study Pack manifests.
 */
class RevisionFlashcardService
{
    protected ReviewQueueRepository $reviewRepo;
    protected StudentNotesRepository $notesRepo;
    protected CourseRepository $courseRepo;
    protected EntitlementRepository $entitlementRepo;
    protected wpdb $db;

    /** @var array<string, string> */
    private const RATING_MAP = [
        'again'                  => 'could_not_recall',
        'could_not_recall'       => 'could_not_recall',
        'hard'                   => 'partly_recalled',
        'partly_recalled'        => 'partly_recalled',
        'good'                   => 'recalled_independently',
        'easy'                   => 'recalled_independently',
        'recalled_independently' => 'recalled_independently',
    ];

    public function __construct(
        ?ReviewQueueRepository $reviewRepo = null,
        ?StudentNotesRepository $notesRepo = null,
        ?CourseRepository $courseRepo = null,
        ?EntitlementRepository $entitlementRepo = null,
        ?wpdb $db = null
    ) {
        $this->reviewRepo = $reviewRepo ?? new ReviewQueueRepository();
        $this->notesRepo = $notesRepo ?? new StudentNotesRepository();
        $this->courseRepo = $courseRepo ?? new CourseRepository();
        $this->entitlementRepo = $entitlementRepo ?? new EntitlementRepository();
        if ($db !== null) {
            $this->db = $db;
        } else {
            global $wpdb;
            $this->db = $wpdb;
        }
    }

    /**
     * Build the full Revision Scheduler + Active-Recall Flashcards + Notes Vault workspace payload.
     */
    public function getWorkspaceData(int $studentId): array
    {
        $deck = $this->reviewRepo->getFlashcardDeckSummary($studentId);
        $notes = $this->notesRepo->getNotesForStudent($studentId, null, '', 100);
        $loopTelemetry = $this->getConnectedLoopTelemetry($studentId);
        $offlinePacks = $this->getOfflinePacksForStudent($studentId);

        $hoursDecimal = round(($loopTelemetry['watch_seconds_total'] ?? 0) / 3600, 1);

        return [
            'deck'           => $deck,
            'notes'          => $notes,
            'loop_telemetry' => $loopTelemetry,
            'offline_packs'  => $offlinePacks,
            'stats'          => [
                'study_hours'    => $hoursDecimal > 0 ? number_format($hoursDecimal, 1) . 'h' : '0h',
                'due_cards'      => (int) ($deck['counts']['due_now'] ?? 0),
                'total_cards'    => (int) ($deck['counts']['total_active'] ?? 0),
                'mastered_cards' => (int) ($deck['counts']['mastered'] ?? 0),
                'notes_count'    => count($notes),
                'drills_count'   => (int) ($loopTelemetry['checkpoint_attempts'] ?? 0),
                'streak'         => (int) ($loopTelemetry['streak_days'] ?? 0),
            ],
        ];
    }

    /**
     * Create a manual flashcard or spaced-repetition item.
     */
    public function createFlashcard(int $studentId, array $payload): array
    {
        $cardType = sanitize_key((string) ($payload['card_type'] ?? 'flashcard'));
        if (!in_array($cardType, ['flashcard', 'revision', 'mistake_flashcard'], true)) {
            $cardType = 'flashcard';
        }

        $todayStr = (new \DateTimeImmutable('now', $this->reviewRepo->getTimezone()))->format('Y-m-d');
        $nextDate = !empty($payload['next_review_date'])
            ? trim(sanitize_text_field((string) $payload['next_review_date']))
            : $todayStr;

        return $this->reviewRepo->createItem($studentId, [
            'concept_title'       => (string) ($payload['concept_title'] ?? ''),
            'subject'             => (string) ($payload['subject'] ?? 'General'),
            'curriculum_topic_id' => $payload['curriculum_topic_id'] ?? null,
            'chapter_link'        => (string) ($payload['chapter_link'] ?? ''),
            'recall_prompt'       => (string) ($payload['recall_prompt'] ?? ''),
            'short_note'          => (string) ($payload['short_note'] ?? ''),
            'source_key'          => (string) ($payload['source_key'] ?? ''),
            'card_type'           => $cardType,
            'next_review_date'    => $nextDate,
        ]);
    }

    /**
     * Rate a flashcard (Again / Hard / Good / Easy or canonical recall strings) through SM-2/FSRS.
     */
    public function rateFlashcard(
        int $studentId,
        string $itemUid,
        string $rating,
        string $submissionId,
        ?string $customNextDate = null
    ): array {
        $normalized = self::RATING_MAP[strtolower(trim($rating))] ?? '';
        if ($normalized === '') {
            throw new InvalidArgumentException('Invalid recall rating. Expected again, hard, good, easy, or canonical recall result.', 422);
        }

        $cleanUid = trim(sanitize_text_field($itemUid));
        $cleanSub = trim(sanitize_text_field($submissionId));
        if ($cleanUid === '' || $cleanSub === '') {
            throw new InvalidArgumentException('Item UID and submission ID are required.', 422);
        }

        $result = $this->reviewRepo->recordReview($cleanSub, $cleanUid, $studentId, $normalized, $customNextDate);
        $result['rating'] = strtolower(trim($rating));
        $result['deck_counts'] = $this->reviewRepo->getFlashcardDeckSummary($studentId)['counts'];
        return $result;
    }

    /**
     * Save or update a student study note in the Notes Vault.
     */
    public function saveNote(int $studentId, array $payload): array
    {
        return $this->notesRepo->saveNote($studentId, $payload);
    }

    public function listNotes(int $studentId, ?string $subject = null, string $search = ''): array
    {
        return $this->notesRepo->getNotesForStudent($studentId, $subject, $search, 100);
    }

    public function togglePinNote(int $studentId, string $noteUid): ?array
    {
        return $this->notesRepo->togglePin($studentId, $noteUid);
    }

    public function deleteNote(int $studentId, string $noteUid): bool
    {
        return $this->notesRepo->deleteNote($studentId, $noteUid);
    }

    /**
     * Compute real Connected Learning Loop counts for a student (honest zeros when absent).
     */
    public function getConnectedLoopTelemetry(int $studentId): array
    {
        $lessonsCompleted = 0;
        $watchSecondsTotal = 0;
        $checkpointAttempts = 0;
        $mistakesCaptured = 0;
        $reviewCompletedCount = 0;

        $progTable = $this->db->prefix . 'cnm_lecture_progress';
        if ($this->tableExists($progTable)) {
            $row = $this->db->get_row($this->db->prepare(
                "SELECT
                    SUM(CASE WHEN is_completed = 1 OR progress_percent >= 90 THEN 1 ELSE 0 END) AS completed_cnt,
                    COALESCE(SUM(watched_seconds), 0) AS watched_sum
                 FROM `{$progTable}`
                 WHERE student_id = %d",
                $studentId
            ), ARRAY_A);
            $lessonsCompleted = (int) ($row['completed_cnt'] ?? 0);
            $watchSecondsTotal = (int) ($row['watched_sum'] ?? 0);
        }

        $ckptTable = $this->db->prefix . 'cnm_checkpoint_attempts';
        if ($this->tableExists($ckptTable)) {
            $checkpointAttempts = (int) $this->db->get_var($this->db->prepare(
                "SELECT COUNT(*) FROM `{$ckptTable}` WHERE student_id = %d AND status = 'submitted'",
                $studentId
            ));
        }

        $practiceEventsTable = $this->db->prefix . 'cnm_practice_events';
        if ($this->tableExists($practiceEventsTable)) {
            $mistakesCaptured = (int) $this->db->get_var($this->db->prepare(
                "SELECT COUNT(*) FROM `{$practiceEventsTable}` WHERE student_id = %d AND event_type = 'mistake_captured'",
                $studentId
            ));
        }

        $histTable = $this->db->prefix . 'cnm_review_history';
        if ($this->tableExists($histTable)) {
            $reviewCompletedCount = (int) $this->db->get_var($this->db->prepare(
                "SELECT COUNT(*) FROM `{$histTable}` WHERE student_id = %d",
                $studentId
            ));
        }

        $streakDays = 0;
        if (function_exists('get_user_meta')) {
            $streakDays = (int) get_user_meta($studentId, 'cnm_study_streak_days', true);
        }

        return [
            'lessons_completed'   => $lessonsCompleted,
            'watch_seconds_total' => $watchSecondsTotal,
            'checkpoint_attempts' => $checkpointAttempts,
            'mistakes_captured'   => $mistakesCaptured,
            'reviews_completed'   => $reviewCompletedCount,
            'streak_days'         => $streakDays,
        ];
    }

    /**
     * List downloadable offline study packs (PDFs, formula sheets, chapter bundles)
     * across enrolled / trial-accessible published courses.
     */
    public function getOfflinePacksForStudent(int $studentId): array
    {
        if ($studentId <= 0) {
            return [];
        }

        $lessonsTable = $this->db->prefix . 'cnm_course_lessons';
        $coursesTable = $this->db->prefix . 'cnm_courses';
        if (!$this->tableExists($lessonsTable) || !$this->tableExists($coursesTable)) {
            return [];
        }

        $rows = $this->db->get_results(
            "SELECT l.id AS lesson_id, l.course_id, l.title AS lesson_title, l.duration_seconds,
                    c.title AS course_title, c.slug AS course_slug, c.product_code
             FROM `{$lessonsTable}` l
             INNER JOIN `{$coursesTable}` c ON c.id = l.course_id
             WHERE l.status = 'published'
               AND c.status = 'published'
             ORDER BY c.id ASC, l.sort_order ASC, l.id ASC
             LIMIT 160",
            ARRAY_A
        );

        if (!is_array($rows) || empty($rows)) {
            return [];
        }

        $lessonIds = array_map(static fn($r) => (int) ($r['lesson_id'] ?? 0), $rows);
        $metaMap = $this->courseRepo->getLessonMetaMany($lessonIds);

        $packs = [];
        foreach ($rows as $row) {
            $lessonId = (int) ($row['lesson_id'] ?? 0);
            $courseId = (int) ($row['course_id'] ?? 0);
            $productCode = (string) ($row['product_code'] ?? 'reconnect');
            $meta = $metaMap[$lessonId] ?? [];
            $resPath = trim((string) ($meta['resource_path'] ?? ''));
            if ($lessonId <= 0 || $courseId <= 0 || $resPath === '') {
                continue;
            }
            $isPreview = !empty($meta['is_free_preview']);
            if (!$this->entitlementRepo->hasAccess($studentId, $productCode) && !$isPreview) {
                continue;
            }

            $tax = $this->courseRepo->resolveAcademicTaxonomy(
                !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null,
                !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null,
                !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null
            );

            $pdfUrl = home_url('/dashboard/courses/lesson/' . $lessonId . '/resource');
            $bundleUrl = home_url('/dashboard/learning/offline-pack/' . $lessonId);

            $packs[] = [
                'pack_id'           => 'lesson_' . $lessonId,
                'lesson_id'         => $lessonId,
                'course_id'         => $courseId,
                'title'             => (string) ($row['lesson_title'] ?? ''),
                'course_title'      => (string) ($row['course_title'] ?? ''),
                'subject'           => (string) ($tax['subject_name'] ?? 'General'),
                'estimated_minutes' => max(1, (int) round(((int) ($row['duration_seconds'] ?? 0)) / 60)),
                'pdf_url'           => $pdfUrl,
                'bundle_url'        => $bundleUrl,
                'urls'              => [$pdfUrl, $bundleUrl],
            ];
            if (count($packs) >= 60) {
                break;
            }
        }

        return $packs;
    }

    /**
     * Build an offline study-pack JSON bundle (formula card + DPP summary + lesson flashcards)
     * for a single accessible lesson.
     */
    public function getOfflinePackBundle(int $studentId, int $lessonId): ?array
    {
        $lesson = $this->courseRepo->getLessonById($lessonId);
        if (!$lesson || ($lesson->status ?? '') !== 'published') {
            return null;
        }
        $courseId = (int) ($lesson->course_id ?? 0);
        $course = $courseId > 0 ? $this->courseRepo->getCourseById($courseId) : null;
        $productCode = $course ? (string) ($course->product_code ?? 'reconnect') : 'reconnect';
        $meta = $this->courseRepo->getLessonMeta($lessonId);
        $hasAccess = $this->entitlementRepo->hasAccess($studentId, $productCode) || !empty($meta['is_free_preview']);
        if (!$hasAccess && !current_user_can('manage_options')) {
            return null;
        }

        $tax = $this->courseRepo->resolveAcademicTaxonomy(
            !empty($meta['sub_topic_id']) ? (int) $meta['sub_topic_id'] : null,
            !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null,
            !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null
        );
        $notes = $this->notesRepo->getNotesForStudent($studentId, null, '', 30);
        $lessonNotes = array_values(array_filter($notes, static function ($n) use ($lessonId) {
            return (int) ($n['lesson_id'] ?? 0) === $lessonId;
        }));

        return [
            'pack_id'        => 'lesson_' . $lessonId,
            'lesson_id'      => $lessonId,
            'course_id'      => $courseId,
            'title'          => (string) ($lesson->title ?? ''),
            'subject'        => (string) ($tax['subject_name'] ?? 'General'),
            'formula_sheet'  => (string) ($meta['formula_sheet'] ?? ''),
            'handbook_notes' => (string) ($meta['handbook_notes'] ?? ($meta['study_summary'] ?? '')),
            'dpp_summary'    => (string) ($meta['dpp_summary'] ?? ''),
            'pdf_url'        => !empty($meta['resource_path']) ? home_url('/dashboard/courses/lesson/' . $lessonId . '/resource') : null,
            'student_notes'  => $lessonNotes,
            'cached_at_utc'  => gmdate('c'),
        ];
    }

    protected function tableExists(string $tableName): bool
    {
        return $this->db->get_var($this->db->prepare('SHOW TABLES LIKE %s', $tableName)) === $tableName;
    }
}
