<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database;

use CNM\Dashboard\Services\OutboxWorkerService;
use CNM\Dashboard\Services\RuntimeEngine;
use CNM\Dashboard\Journey\JourneyEventNormalizer;
use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * Checkpoint Repository
 *
 * Manages lesson-attached learning checkpoints, questions, student answer persistence,
 * server-side marking, version snapshots, idempotent submission/retry, and transactional
 * outbox & learning ledger coordination.
 */
class CheckpointRepository {
    protected wpdb $wpdb;
    protected CourseRepository $courseRepo;
    protected OutboxWorkerService $outboxService;
    protected LearningLedgerRepository $ledgerRepo;
    protected EntitlementRepository $entRepo;

    protected string $tableCheckpoints;
    protected string $tableQuestions;
    protected string $tableAttempts;
    protected string $tableLessons;
    protected string $tableCourses;

    public function __construct(
        ?CourseRepository $courseRepo = null,
        ?OutboxWorkerService $outboxService = null,
        ?LearningLedgerRepository $ledgerRepo = null,
        ?EntitlementRepository $entRepo = null,
        ?wpdb $wpdb = null
    ) {
        global $wpdb;
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $container = \CNM\Dashboard\App\Container::getInstance();

        $this->courseRepo = $courseRepo ?? $container->make(CourseRepository::class);
        $this->outboxService = $outboxService ?? $container->make(OutboxWorkerService::class);
        $this->ledgerRepo = $ledgerRepo ?? $container->make(LearningLedgerRepository::class);
        $this->entRepo = $entRepo ?? $container->make(EntitlementRepository::class);

        $this->tableCheckpoints = $this->wpdb->prefix . 'cnm_checkpoints';
        $this->tableQuestions   = $this->wpdb->prefix . 'cnm_checkpoint_questions';
        $this->tableAttempts    = $this->wpdb->prefix . 'cnm_checkpoint_attempts';
        $this->tableLessons     = $this->wpdb->prefix . 'cnm_course_lessons';
        $this->tableCourses     = $this->wpdb->prefix . 'cnm_courses';
    }

    /**
     * Coordinate operations under a student-and-checkpoint scoped named lock.
     *
     * @param int      $studentId
     * @param int      $checkpointId
     * @param callable $callback
     * @param int      $timeoutSeconds
     * @return mixed
     */
    protected function withLock(int $studentId, int $checkpointId, callable $callback, int $timeoutSeconds = 5) {
        $lockKey = "cnm_chk_lock_{$studentId}_{$checkpointId}";
        $acquired = $this->wpdb->get_var($this->wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockKey, $timeoutSeconds));
        if ($acquired !== '1' && $acquired !== 1) {
            throw new RuntimeException("Lock timeout acquiring checkpoint lock for student #{$studentId} on checkpoint #{$checkpointId}.");
        }
        try {
            return $callback();
        } finally {
            $this->wpdb->query($this->wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockKey));
        }
    }

    /**
     * Determine whether a checkpoint is chapter-scoped ('chapter') or lesson-scoped ('lesson').
     */
    public function getCheckpointScope(int $checkpointId, int $lessonId = 0): string {
        if ($checkpointId <= 0) {
            return 'lesson';
        }
        $meta = EntityMetaRepository::get('checkpoint', $checkpointId, []);
        if (is_array($meta) && (($meta['scope'] ?? '') === 'chapter')) {
            return 'chapter';
        }
        if ($lessonId > 0 && $this->courseRepo) {
            $lessonMeta = $this->courseRepo->getLessonMeta($lessonId);
            if (!empty($lessonMeta['is_chapter_check'])) {
                return 'chapter';
            }
            $lesson = $this->courseRepo->getLessonById($lessonId);
            if ($lesson && (int) ($lesson->section_id ?? 0) > 0) {
                $secMeta = $this->courseRepo->getSectionMeta((int) $lesson->section_id);
                if (!empty($secMeta['chapter_checkpoint_id']) && (int) $secMeta['chapter_checkpoint_id'] === $checkpointId) {
                    return 'chapter';
                }
                if (empty($secMeta['chapter_checkpoint_id']) && !empty($secMeta['chapter_check_lesson_id']) && (int) $secMeta['chapter_check_lesson_id'] === $lessonId) {
                    return 'chapter';
                }
            }
        }
        return 'lesson';
    }

    /**
     * Get Checkpoint by Lesson ID, optionally filtered by scope ('lesson', 'chapter', or null).
     */
    public function getCheckpointByLesson(int $lessonId, bool $publishedOnly = false, ?string $scope = null): ?array {
        if ($lessonId <= 0) {
            return null;
        }

        $sql = "SELECT * FROM {$this->tableCheckpoints} WHERE lesson_id = %d";
        $params = [$lessonId];
        if ($publishedOnly) {
            $sql .= " AND status = 'published'";
        }
        $sql .= " ORDER BY id DESC";

        $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, ...$params), ARRAY_A) ?: [];
        if (empty($rows)) {
            return null;
        }

        $selected = null;
        if ($scope === 'chapter') {
            foreach ($rows as $candidate) {
                if ($this->getCheckpointScope((int) $candidate['id'], $lessonId) === 'chapter') {
                    $selected = $candidate;
                    break;
                }
            }
        } elseif ($scope === 'lesson') {
            foreach ($rows as $candidate) {
                if ($this->getCheckpointScope((int) $candidate['id'], $lessonId) === 'lesson') {
                    $selected = $candidate;
                    break;
                }
            }
        } else {
            // Default: prefer lesson-scoped checkpoint; fall back to chapter-scoped if lesson only hosts a chapter check
            foreach ($rows as $candidate) {
                if ($this->getCheckpointScope((int) $candidate['id'], $lessonId) === 'lesson') {
                    $selected = $candidate;
                    break;
                }
            }
            if (!$selected) {
                $selected = $rows[0];
            }
        }

        if (!$selected) {
            return null;
        }

        $chkId = (int) $selected['id'];
        $selected['scope'] = $this->getCheckpointScope($chkId, $lessonId);
        $selected['questions'] = $this->getQuestions($chkId, (int) ($selected['version'] ?? 1));
        return $selected;
    }

    /**
     * Get Checkpoint by Checkpoint ID.
     */
    public function getCheckpoint(int $checkpointId): ?array {
        if ($checkpointId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableCheckpoints} WHERE id = %d LIMIT 1",
            $checkpointId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $row['scope'] = $this->getCheckpointScope($checkpointId, (int) ($row['lesson_id'] ?? 0));
        $row['questions'] = $this->getQuestions($checkpointId, (int) ($row['version'] ?? 1));
        return $row;
    }

    /**
     * Get Questions for a Checkpoint.
     */
    public function getQuestions(int $checkpointId, int $checkpointVersion = 1): array {
        if ($checkpointId <= 0) {
            return [];
        }

        if ($checkpointVersion <= 1) {
            $verRow = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT version FROM {$this->tableCheckpoints} WHERE id = %d LIMIT 1",
                $checkpointId
            ));
            if ($verRow !== null) {
                $checkpointVersion = max(1, (int) $verRow);
            }
        }

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableQuestions} WHERE checkpoint_id = %d ORDER BY sort_order ASC, id ASC",
            $checkpointId
        ), ARRAY_A) ?: [];

        foreach ($rows as &$q) {
            $q['id'] = (int) $q['id'];
            $q['checkpoint_id'] = (int) $q['checkpoint_id'];
            $q['question_version'] = (int) ($q['question_version'] ?? $checkpointVersion);
            $q['sort_order'] = (int) $q['sort_order'];
            $q['subject_id'] = $q['subject_id'] !== null ? (int) $q['subject_id'] : null;
            $q['topic_id'] = $q['topic_id'] !== null ? (int) $q['topic_id'] : null;
            $q['sub_topic_id'] = $q['sub_topic_id'] !== null ? (int) $q['sub_topic_id'] : null;
            $decoded = json_decode($q['choices'], true);
            $q['choices'] = is_array($decoded) ? $decoded : [];
            $expTs = self::extractExplanationTimestamp(
                $q['explanation'] ?? '',
                $q['explanation_timestamp_seconds'] ?? ($q['video_timestamp_seconds'] ?? null)
            );
            $q['explanation_timestamp_seconds'] = $expTs;
            $q['video_timestamp_seconds'] = $expTs;
        }
        unset($q);

        return $rows;
    }

    /**
     * Extract or resolve authored video timestamp for explanation return.
     * Supports explicit integer timestamp or parsed timestamp from text formatted as:
     * [mm:ss], (mm:ss), at mm:ss, [timestamp: 120], etc.
     */
    public static function extractExplanationTimestamp(?string $explanation, $explicit = null): ?int {
        if ($explicit !== null && is_numeric($explicit) && (int) $explicit >= 0) {
            return (int) $explicit;
        }
        if (empty($explanation) || !is_string($explanation)) {
            return null;
        }
        if (preg_match('/\[(?:timestamp|ts|time):\s*(\d+)\]/i', $explanation, $matches)) {
            return (int) $matches[1];
        }
        if (preg_match('/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i', $explanation, $matches)) {
            return ((int) $matches[1]) * 60 + ((int) $matches[2]);
        }
        return null;
    }

    /**
     * Create or update a Checkpoint definition for a lesson (or chapter assessment when scope='chapter').
     */
    public function createOrUpdateCheckpoint(int $lessonId, array $data, int $userId = 0): array {
        if ($lessonId <= 0) {
            throw new InvalidArgumentException('Invalid lesson ID for checkpoint.');
        }

        // Verify lesson exists
        $lesson = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableLessons} WHERE id = %d LIMIT 1",
            $lessonId
        ), ARRAY_A);
        if (!$lesson) {
            throw new InvalidArgumentException("Lesson #{$lessonId} does not exist.");
        }

        $lessonMeta = $this->courseRepo ? $this->courseRepo->getLessonMeta($lessonId) : [];
        $effectiveScope = ((!empty($data['scope']) && $data['scope'] === 'chapter') || !empty($data['is_chapter_check']) || !empty($lessonMeta['is_chapter_check']))
            ? 'chapter'
            : 'lesson';

        $title = trim($data['title'] ?? '');
        if ($title === '') {
            $title = ($effectiveScope === 'chapter' ? 'Chapter Check: ' : 'Checkpoint: ') . $lesson['title'];
        }

        $description = trim($data['description'] ?? '');
        $passingPercentage = isset($data['passing_percentage']) ? (float) $data['passing_percentage'] : 70.00;
        if ($passingPercentage < 0 || $passingPercentage > 100) {
            $passingPercentage = 70.00;
        }

        $existing = $this->getCheckpointByLesson($lessonId, false, $effectiveScope);
        $now = current_time('mysql');

        if ($existing) {
            $updateData = [
                'title'              => $title,
                'description'        => $description,
                'passing_percentage' => $passingPercentage,
                'updated_at'         => $now,
            ];
            if (isset($data['status']) && in_array($data['status'], ['draft', 'published'], true)) {
                $updateData['status'] = $data['status'];
            }

            $updated = $this->wpdb->update($this->tableCheckpoints, $updateData, ['id' => $existing['id']]);
            if ($updated === false) {
                throw new RuntimeException("Failed to update checkpoint for lesson #{$lessonId}.");
            }
            $checkpointId = (int) $existing['id'];
        } else {
            $insertData = [
                'lesson_id'          => $lessonId,
                'title'              => $title,
                'description'        => $description,
                'status'             => 'draft',
                'passing_percentage' => $passingPercentage,
                'version'            => 1,
                'created_by'         => $userId,
                'created_at'         => $now,
                'updated_at'         => $now,
            ];
            $inserted = $this->wpdb->insert($this->tableCheckpoints, $insertData);
            if ($inserted === false || $this->wpdb->insert_id <= 0) {
                throw new RuntimeException("Failed to insert new checkpoint for lesson #{$lessonId}.");
            }
            $checkpointId = (int) $this->wpdb->insert_id;
        }

        $sectionId = isset($data['section_id']) ? (int) $data['section_id'] : (int) ($lesson['section_id'] ?? 0);
        EntityMetaRepository::set('checkpoint', $checkpointId, [
            'scope'      => $effectiveScope,
            'lesson_id'  => $lessonId,
            'section_id' => $sectionId,
        ]);

        if ($effectiveScope === 'chapter' && $sectionId > 0 && $this->courseRepo) {
            $this->courseRepo->saveSectionChapterCheck($sectionId, $lessonId, $checkpointId);
        }

        // If questions were passed in, save them
        if (isset($data['questions']) && is_array($data['questions'])) {
            $this->saveQuestions($checkpointId, $data['questions']);
        }

        return $this->getCheckpoint($checkpointId);
    }

    /**
     * Save questions for a Checkpoint atomically, incrementing version on changes.
     */
    public function saveQuestions(int $checkpointId, array $questions): void {
        if ($checkpointId <= 0) {
            throw new InvalidArgumentException('Invalid checkpoint ID.');
        }

        $checkpoint = $this->getCheckpoint($checkpointId);
        if (!$checkpoint) {
            throw new InvalidArgumentException("Checkpoint #{$checkpointId} not found.");
        }

        $now = current_time('mysql');
        $existingQuestions = $this->getQuestions($checkpointId);
        $existingMap = [];
        foreach ($existingQuestions as $eq) {
            $existingMap[$eq['id']] = $eq;
        }

        $submittedIds = [];
        $order = 1;

        RuntimeEngine::beginTransaction();
        try {
            foreach ($questions as $q) {
                $qText = trim($q['question_text'] ?? '');
                if ($qText === '') {
                    throw new InvalidArgumentException('Question prompt text cannot be empty.');
                }

                $choices = $q['choices'] ?? [];
                if (is_string($choices)) {
                    $choices = json_decode($choices, true) ?: [];
                }
                if (!is_array($choices) || count($choices) < 2) {
                    throw new InvalidArgumentException('Each question must have at least 2 choices.');
                }

                // Normalize choices
                $choiceIds = [];
                $normalizedChoices = [];
                foreach ($choices as $ch) {
                    $cid = trim((string) ($ch['id'] ?? ''));
                    $ctxt = trim((string) ($ch['text'] ?? ''));
                    if ($cid === '' || $ctxt === '') {
                        throw new InvalidArgumentException('Choice ID and text must not be empty.');
                    }
                    $choiceIds[] = $cid;
                    $normalizedChoices[] = ['id' => $cid, 'text' => $ctxt];
                }

                $correctChoiceId = trim((string) ($q['correct_choice_id'] ?? ''));
                if ($correctChoiceId === '' || !in_array($correctChoiceId, $choiceIds, true)) {
                    throw new InvalidArgumentException("Correct choice ID '{$correctChoiceId}' must match one of the available choices.");
                }

                $explanation = trim((string) ($q['explanation'] ?? ''));
                if ($explanation === '') {
                    throw new InvalidArgumentException('Question explanation cannot be empty.');
                }

                $sortOrder = isset($q['sort_order']) ? (int) $q['sort_order'] : $order;
                $subjectId = !empty($q['subject_id']) ? (int) $q['subject_id'] : null;
                $topicId = !empty($q['topic_id']) ? (int) $q['topic_id'] : null;
                $subTopicId = !empty($q['sub_topic_id']) ? (int) $q['sub_topic_id'] : null;

                $qId = !empty($q['id']) ? (int) $q['id'] : 0;

                // Optional REINFORCE hint. Omitted key preserves the existing hint on update.
                $hasHintKey = array_key_exists('hint', $q);
                $hintValue = $hasHintKey ? (trim((string) $q['hint']) !== '' ? trim((string) $q['hint']) : null) : null;

                if ($qId > 0 && isset($existingMap[$qId])) {
                    $updateFields = [
                        'question_text'     => $qText,
                        'choices'           => json_encode($normalizedChoices),
                        'correct_choice_id' => $correctChoiceId,
                        'explanation'       => $explanation,
                        'sort_order'        => $sortOrder,
                        'subject_id'        => $subjectId,
                        'topic_id'          => $topicId,
                        'sub_topic_id'      => $subTopicId,
                        'updated_at'        => $now,
                    ];
                    if ($hasHintKey) {
                        $updateFields['hint'] = $hintValue;
                    }
                    $res = $this->wpdb->update($this->tableQuestions, $updateFields, ['id' => $qId]);
                    if ($res === false) {
                        throw new RuntimeException("Failed to update question #{$qId}.");
                    }
                    $submittedIds[] = $qId;
                } else {
                    $res = $this->wpdb->insert($this->tableQuestions, [
                        'checkpoint_id'     => $checkpointId,
                        'question_text'     => $qText,
                        'choices'           => json_encode($normalizedChoices),
                        'correct_choice_id' => $correctChoiceId,
                        'explanation'       => $explanation,
                        'hint'              => $hintValue,
                        'sort_order'        => $sortOrder,
                        'subject_id'        => $subjectId,
                        'topic_id'          => $topicId,
                        'sub_topic_id'      => $subTopicId,
                        'created_at'        => $now,
                        'updated_at'        => $now,
                    ]);
                    if ($res === false || $this->wpdb->insert_id <= 0) {
                        throw new RuntimeException("Failed to insert question for checkpoint #{$checkpointId}.");
                    }
                    $submittedIds[] = (int) $this->wpdb->insert_id;
                }
                $order++;
            }

            // Delete any questions removed by admin
            foreach ($existingQuestions as $eq) {
                if (!in_array($eq['id'], $submittedIds, true)) {
                    $del = $this->wpdb->delete($this->tableQuestions, ['id' => $eq['id']]);
                    if ($del === false) {
                        throw new RuntimeException("Failed to delete removed question #{$eq['id']}.");
                    }
                }
            }

            // Increment version on checkpoint to snapshot subsequent modifications
            if (!empty($existingQuestions)) {
                $verUpdate = $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE {$this->tableCheckpoints} SET version = version + 1, updated_at = %s WHERE id = %d",
                    $now,
                    $checkpointId
                ));
                if ($verUpdate === false) {
                    throw new RuntimeException("Failed to increment checkpoint version for #{$checkpointId}.");
                }
            }

            RuntimeEngine::commit();
        } catch (\Throwable $e) {
            RuntimeEngine::rollback();
            throw $e;
        }
    }

    /**
     * Publish Checkpoint after strict content validation.
     */
    public function publishCheckpoint(int $checkpointId): array {
        $checkpoint = $this->getCheckpoint($checkpointId);
        if (!$checkpoint) {
            throw new InvalidArgumentException("Checkpoint #{$checkpointId} not found.");
        }

        $questions = $checkpoint['questions'] ?? [];
        if (empty($questions)) {
            throw new InvalidArgumentException('Cannot publish checkpoint without at least one question.');
        }

        foreach ($questions as $idx => $q) {
            $num = $idx + 1;
            if (empty(trim($q['question_text'] ?? ''))) {
                throw new InvalidArgumentException("Question #{$num} prompt text cannot be empty.");
            }
            $choices = $q['choices'] ?? [];
            if (!is_array($choices) || count($choices) < 2) {
                throw new InvalidArgumentException("Question #{$num} must have at least 2 choices.");
            }
            $choiceIds = array_column($choices, 'id');
            $correctChoice = $q['correct_choice_id'] ?? '';
            if ($correctChoice === '' || !in_array($correctChoice, $choiceIds, true)) {
                throw new InvalidArgumentException("Question #{$num} has an invalid or missing correct answer choice.");
            }
            if (empty(trim($q['explanation'] ?? ''))) {
                throw new InvalidArgumentException("Question #{$num} must have an explanation.");
            }
        }

        $now = current_time('mysql');
        $updated = $this->wpdb->update($this->tableCheckpoints, [
            'status'     => 'published',
            'updated_at' => $now,
        ], ['id' => $checkpointId]);

        if ($updated === false) {
            throw new RuntimeException("Failed to publish checkpoint #{$checkpointId}.");
        }

        return $this->getCheckpoint($checkpointId);
    }

    /**
     * Unpublish Checkpoint to draft.
     */
    public function unpublishCheckpoint(int $checkpointId): array {
        $now = current_time('mysql');
        $updated = $this->wpdb->update($this->tableCheckpoints, [
            'status'     => 'draft',
            'updated_at' => $now,
        ], ['id' => $checkpointId]);

        if ($updated === false) {
            throw new RuntimeException("Failed to unpublish checkpoint #{$checkpointId}.");
        }

        return $this->getCheckpoint($checkpointId);
    }

    /**
     * Deliver student checkpoint payload (NEVER exposes answer keys or explanations pre-submission).
     * Questions and passing threshold are served directly from the active attempt's frozen snapshot.
     * Supports viewing a specific past attempt when requested, leaving completed attempts immutable.
     */
    public function getStudentCheckpointPayload(int $checkpointId, int $studentId, ?int $viewAttemptNumber = null, bool $allowAdminPreview = false): ?array {
        $checkpoint = $this->getCheckpoint($checkpointId);
        if (!$checkpoint || ($checkpoint['status'] !== 'published' && !$allowAdminPreview)) {
            return null;
        }

        $allAttempts = $this->getAttemptsForStudent($studentId, $checkpointId);

        // 1. Retrieve the RAW selected attempt directly to read frozen snapshot internally
        $rawSelectedAttempt = null;
        if ($viewAttemptNumber !== null && $viewAttemptNumber > 0) {
            $rawRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableAttempts}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d
                 LIMIT 1",
                $studentId,
                $checkpointId,
                $viewAttemptNumber
            ), ARRAY_A);
            if ($rawRow) {
                $rawSelectedAttempt = $this->formatAttemptRow($rawRow);
            }
        }

        if (!$rawSelectedAttempt && ($checkpoint['status'] === 'published' || $allowAdminPreview)) {
            if ($checkpoint['status'] === 'published') {
                // Retrieve or start the active in-progress/latest attempt
                $rawActive = $this->getOrCreateAttempt($studentId, $checkpointId, false);
                $rawSelectedAttempt = (!isset($rawActive['snapshot_data']) || is_string($rawActive['snapshot_data']))
                    ? $this->formatAttemptRow($rawActive)
                    : $rawActive;
            } else {
                // Draft preview mode for admin: synthetic preview attempt without writing to DB
                $rawSelectedAttempt = [
                    'id'                 => 0,
                    'attempt_uuid'       => 'admin-preview',
                    'action_id'          => '',
                    'checkpoint_id'      => (int) $checkpoint['id'],
                    'lesson_id'          => (int) $checkpoint['lesson_id'],
                    'student_id'         => $studentId,
                    'attempt_number'     => 1,
                    'status'             => 'in_progress',
                    'checkpoint_version' => (int) ($checkpoint['version'] ?? 1),
                    'total_questions'    => count($checkpoint['questions'] ?? []),
                    'saved_answers'      => [],
                    'snapshot_data'      => [
                        'questions'          => $checkpoint['questions'] ?? [],
                        'passing_percentage' => (float) ($checkpoint['passing_percentage'] ?? 70.0),
                        'checkpoint_version' => (int) ($checkpoint['version'] ?? 1),
                    ],
                ];
            }
        }

        // 2. Read questions and passing threshold directly from the frozen snapshot of the attempt
        $snapshot = $rawSelectedAttempt['snapshot_data'] ?? null;
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true) ?: [];
        }
        $snapshotQuestions = !empty($snapshot['questions']) ? $snapshot['questions'] : ($checkpoint['questions'] ?? []);
        $passingPercentage = isset($snapshot['passing_percentage']) ? (float) $snapshot['passing_percentage'] : (float) $checkpoint['passing_percentage'];
        $version = isset($snapshot['checkpoint_version']) ? (int) $snapshot['checkpoint_version'] : (int) $checkpoint['version'];

        // 3. Build redacted safe questions from snapshot: NEVER expose answer keys or explanations pre-completion
        $safeQuestions = [];
        foreach ($snapshotQuestions as $q) {
            $safeChoices = [];
            $choices = $q['choices'] ?? [];
            if (is_string($choices)) {
                $choices = json_decode($choices, true) ?: [];
            }
            foreach ($choices as $ch) {
                $safeChoices[] = [
                    'id'   => $ch['id'],
                    'text' => $ch['text'],
                ];
            }
            $safeQuestions[] = [
                'id'               => (int) $q['id'],
                'question_version' => (int) ($q['question_version'] ?? $version),
                'question_text'    => $q['question_text'],
                'choices'          => $safeChoices,
                'sort_order'       => (int) ($q['sort_order'] ?? 1),
                'subject_id'       => !empty($q['subject_id']) ? (int) $q['subject_id'] : null,
                'topic_id'         => !empty($q['topic_id']) ? (int) $q['topic_id'] : null,
                'sub_topic_id'     => !empty($q['sub_topic_id']) ? (int) $q['sub_topic_id'] : null,
                // Flag only: the hint text itself is never exposed until the student reveals it (REINFORCE loop).
                'has_hint'         => isset($q['hint']) && trim((string) $q['hint']) !== '',
            ];
        }

        // 4. Now serialize the attempt for student response (never exposes snapshot_data itself)
        $serializedAttempt = $this->serializeAttemptForStudent($rawSelectedAttempt);

        $overallRecommendation = null;
        if ($serializedAttempt && ($serializedAttempt['status'] ?? '') === 'completed') {
            $chkLessonId = (int) $checkpoint['lesson_id'];
            $canonicalHandoff = $this->courseRepo
                ? $this->courseRepo->resolveCanonicalLinkedPracticeForStudent($chkLessonId, $studentId, $allowAdminPreview)
                : ['status' => 'not_published', 'lesson' => null, 'is_entitled' => false];

            if (($canonicalHandoff['status'] ?? '') === 'available' && !empty($canonicalHandoff['lesson'])) {
                $targetPracticeLesson = $canonicalHandoff['lesson'];
                $overallRecommendation = [
                    'type'        => 'practice_problem',
                    'lesson_id'   => (int) $targetPracticeLesson['id'],
                    'title'       => (string) $targetPracticeLesson['title'],
                    'message'     => 'Proceed to linked problem solving practice to reinforce this topic.',
                    'action_url'  => site_url("/dashboard/courses/lesson/{$targetPracticeLesson['id']}"),
                    'is_entitled' => true,
                    'link_source' => $canonicalHandoff['link_source'] ?? 'linked_practice_lesson_id',
                ];
                $serializedAttempt['recommendation'] = $overallRecommendation;
            } elseif (($canonicalHandoff['status'] ?? '') === 'unentitled') {
                $overallRecommendation = [
                    'type'        => 'practice_problem',
                    'lesson_id'   => 0,
                    'title'       => 'REINFORCE Practice',
                    'message'     => 'Practice problem available in REINFORCE (Enrollment required).',
                    'action_url'  => site_url('/dashboard/courses'),
                    'is_entitled' => false,
                    'link_source' => $canonicalHandoff['link_source'] ?? 'linked_practice_lesson_id',
                ];
                $serializedAttempt['recommendation'] = $overallRecommendation;
            }
        }

        $firstAttemptCompleted = null;
        $practiceAttemptsCount = 0;
        foreach ($allAttempts as $att) {
            if (($att['status'] ?? '') === 'completed') {
                if ((int) ($att['attempt_number'] ?? 0) === 1 && $firstAttemptCompleted === null) {
                    $firstAttemptCompleted = $att;
                } elseif ((int) ($att['attempt_number'] ?? 0) > 1) {
                    $practiceAttemptsCount++;
                }
            }
        }

        $firstAttemptEvidence = $firstAttemptCompleted ? ($firstAttemptCompleted['evidence'] ?? null) : null;

        return [
            'checkpoint_id'         => (int) $checkpoint['id'],
            'lesson_id'             => (int) $checkpoint['lesson_id'],
            'scope'                 => $checkpoint['scope'] ?? $this->getCheckpointScope((int) $checkpoint['id'], (int) $checkpoint['lesson_id']),
            'title'                 => $checkpoint['title'],
            'description'           => $checkpoint['description'],
            'status'                => $checkpoint['status'],
            'passing_percentage'    => $passingPercentage,
            'version'               => $version,
            'total_questions'       => count($safeQuestions),
            'questions'             => $safeQuestions,
            'active_attempt'        => $serializedAttempt,
            'all_attempts'          => $allAttempts,
            'recommendation'        => $overallRecommendation,
            'first_attempt_summary' => [
                'attempted'                    => $firstAttemptCompleted !== null,
                'correct_count'                => $firstAttemptCompleted ? (int) ($firstAttemptCompleted['correct_count'] ?? 0) : 0,
                'total_questions'              => $firstAttemptCompleted ? (int) ($firstAttemptCompleted['total_questions'] ?? count($safeQuestions)) : count($safeQuestions),
                'score_percentage'             => $firstAttemptCompleted ? (float) ($firstAttemptCompleted['score_percentage'] ?? 0.0) : 0.0,
                'practice_attempts_count'      => $practiceAttemptsCount,
                'evidence_status'              => $firstAttemptEvidence ? ($firstAttemptEvidence['status'] ?? 'unrecorded_historical') : 'unrecorded_historical',
                'is_independent_first_attempt' => $firstAttemptEvidence ? ($firstAttemptEvidence['is_independent_first_attempt'] ?? null) : null,
                'counts_as_independent_first'  => $firstAttemptEvidence ? ($firstAttemptEvidence['is_independent_first_attempt'] ?? null) : null,
                'prior_feedback_exposed'       => $firstAttemptEvidence ? ($firstAttemptEvidence['prior_feedback_exposed'] ?? null) : null,
                'evidence'                     => $firstAttemptEvidence,
            ],
        ];
    }

    /**
     * Get all attempts for a student on a checkpoint in chronological order.
     */
    public function getAttemptsForStudent(int $studentId, int $checkpointId): array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            return [];
        }
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->tableAttempts}
             WHERE student_id = %d AND checkpoint_id = %d
             ORDER BY attempt_number ASC, id ASC",
            $studentId,
            $checkpointId
        ), ARRAY_A) ?: [];

        $results = [];
        foreach ($rows as $row) {
            $formatted = $this->formatAttemptRow($row);
            $results[] = $this->serializeAttemptForStudent($formatted);
        }
        return $results;
    }

    /**
     * Get latest attempt for student and checkpoint.
     */
    public function getLatestAttempt(int $studentId, int $checkpointId): ?array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableAttempts} WHERE student_id = %d AND checkpoint_id = %d ORDER BY attempt_number DESC, id DESC LIMIT 1",
            $studentId,
            $checkpointId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        return $this->formatAttemptRow($row);
    }

    /**
     * Get specific attempt by ID.
     */
    public function getAttemptById(int $attemptId): ?array {
        if ($attemptId <= 0) {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableAttempts} WHERE id = %d LIMIT 1",
            $attemptId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        return $this->formatAttemptRow($row);
    }

    /**
     * Get attempt by Action ID.
     */
    public function getAttemptByActionId(string $actionId): ?array {
        if (trim($actionId) === '') {
            return null;
        }

        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->tableAttempts} WHERE action_id = %s LIMIT 1",
            $actionId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        return $this->formatAttemptRow($row);
    }

    /**
     * Format raw attempt row.
     */
    public function formatAttemptRow(array $row): array {
        $row['id'] = (int) $row['id'];
        $row['checkpoint_id'] = (int) $row['checkpoint_id'];
        $row['lesson_id'] = (int) $row['lesson_id'];
        $row['student_id'] = (int) $row['student_id'];
        $row['attempt_number'] = (int) $row['attempt_number'];
        $row['checkpoint_version'] = (int) $row['checkpoint_version'];
        $row['total_questions'] = (int) $row['total_questions'];
        $row['correct_count'] = (int) $row['correct_count'];
        $row['incorrect_count'] = (int) $row['incorrect_count'];
        $row['unattempted_count'] = (int) $row['unattempted_count'];
        $row['score_percentage'] = (float) $row['score_percentage'];
        $row['score_obtained'] = (float) $row['score_obtained'];
        $row['saved_answers'] = !empty($row['saved_answers']) ? json_decode($row['saved_answers'], true) : [];
        $row['submitted_answers'] = !empty($row['submitted_answers']) ? json_decode($row['submitted_answers'], true) : [];
        $row['snapshot_data'] = !empty($row['snapshot_data']) ? json_decode($row['snapshot_data'], true) : null;
        $row['detailed_results'] = !empty($row['detailed_results']) ? json_decode($row['detailed_results'], true) : [];
        return $row;
    }

    /**
     * Explicit student-facing attempt serializer with strict allowlisted fields.
     * Keeps internal marking snapshots strictly server-side.
     * Reveals permitted explanations and detailed results only after completion.
     *
     * @param array|null $attempt
     * @return array|null
     */
    public function serializeAttemptForStudent(?array $attempt): ?array {
        if ($attempt === null) {
            return null;
        }

        $status = $attempt['status'] ?? 'in_progress';
        $isCompleted = ($status === 'completed');

        $serialized = [
            'id'                 => (int) ($attempt['id'] ?? 0),
            'attempt_uuid'       => (string) ($attempt['attempt_uuid'] ?? ''),
            'action_id'          => (string) ($attempt['action_id'] ?? ''),
            'checkpoint_id'      => (int) ($attempt['checkpoint_id'] ?? 0),
            'lesson_id'          => (int) ($attempt['lesson_id'] ?? 0),
            'student_id'         => (int) ($attempt['student_id'] ?? 0),
            'attempt_number'     => (int) ($attempt['attempt_number'] ?? 1),
            'status'             => $status,
            'checkpoint_version' => (int) ($attempt['checkpoint_version'] ?? 1),
            'saved_answers'      => is_array($attempt['saved_answers'] ?? null) ? $attempt['saved_answers'] : [],
            'created_at'         => $attempt['created_at'] ?? null,
            'updated_at'         => $attempt['updated_at'] ?? null,
        ];

        if ($isCompleted) {
            $serialized['submitted_at']     = $attempt['submitted_at'] ?? null;
            $serialized['total_questions']  = (int) ($attempt['total_questions'] ?? 0);
            $serialized['correct_count']    = (int) ($attempt['correct_count'] ?? 0);
            $serialized['incorrect_count']  = (int) ($attempt['incorrect_count'] ?? 0);
            $serialized['unattempted_count'] = (int) ($attempt['unattempted_count'] ?? 0);
            $serialized['score_percentage'] = (float) ($attempt['score_percentage'] ?? 0.00);
            $serialized['score_obtained']   = (float) ($attempt['score_obtained'] ?? 0.00);
            $serialized['submitted_answers'] = is_array($attempt['submitted_answers'] ?? null) ? $attempt['submitted_answers'] : [];
            $serialized['detailed_results'] = is_array($attempt['detailed_results'] ?? null) ? $attempt['detailed_results'] : [];
        } else {
            // In-progress: strictly allowlisted, zeroed grading fields, NO snapshot_data, NO answer keys, NO explanations
            $serialized['total_questions']   = (int) ($attempt['total_questions'] ?? 0);
            $serialized['score_percentage']  = 0.00;
            $serialized['correct_count']     = 0;
            $serialized['incorrect_count']   = 0;
            $serialized['unattempted_count'] = 0;
        }

        $serialized['evidence'] = $this->resolveAttemptEvidence($attempt);

        // NOTE: snapshot_data is strictly SERVER-SIDE ONLY and is NEVER attached here!

        return $serialized;
    }

    /**
     * Resolve server-owned attempt evidence distinguishing independent first attempts,
     * practice retries, assistance (hint_viewed), and solution exposure (solution_viewed / prior feedback).
     * Never infers independence from attempt_number alone or invents exposure for historical records.
     */
    public function resolveAttemptEvidence(?array $attempt): array {
        $unrecorded = [
            'status'                       => 'unrecorded_historical',
            'evidence_recorded'            => false,
            'attempt_kind'                 => null,
            'is_independent_first_attempt' => null,
            'counts_as_independent_first'  => null,
            'prior_feedback_exposed'       => null,
            'assistance_used'              => null,
            'hint_viewed'                  => null,
            'solution_viewed'              => null,
            'independently_solved_count'   => null,
        ];

        if ($attempt === null) {
            return $unrecorded;
        }

        $snapshot = $attempt['snapshot_data'] ?? null;
        if (is_string($snapshot)) {
            $snapshot = json_decode($snapshot, true) ?: [];
        }

        // 1. If frozen submitted_evidence was recorded at completion time, return it directly (immutable)
        if (is_array($snapshot) && !empty($snapshot['submitted_evidence']) && is_array($snapshot['submitted_evidence'])) {
            return $snapshot['submitted_evidence'];
        }

        $studentId = (int) ($attempt['student_id'] ?? 0);
        $checkpointId = (int) ($attempt['checkpoint_id'] ?? 0);
        $attemptNumber = (int) ($attempt['attempt_number'] ?? 0);
        $eventsByQ = $this->queryPracticeEventsByQuestion($studentId, $checkpointId, $attemptNumber);

        $hasAttemptEvidence = is_array($snapshot) && !empty($snapshot['attempt_evidence']) && is_array($snapshot['attempt_evidence']);
        if (!$hasAttemptEvidence && empty($eventsByQ)) {
            return $unrecorded;
        }

        $anyHint = false;
        $anySolution = false;
        foreach ($eventsByQ as $qEvents) {
            foreach ($qEvents as $ev) {
                if (($ev['event_type'] ?? '') === 'hint_viewed') {
                    $anyHint = true;
                } elseif (($ev['event_type'] ?? '') === 'solution_viewed') {
                    $anySolution = true;
                }
            }
        }

        $priorFeedbackExposed = $hasAttemptEvidence
            ? (bool) ($snapshot['attempt_evidence']['prior_feedback_exposed'] ?? false)
            : null;
        $attemptKind = $hasAttemptEvidence
            ? (string) ($snapshot['attempt_evidence']['attempt_kind'] ?? ($priorFeedbackExposed ? 'practice_retry' : 'first_attempt'))
            : null;

        $isIndependentFirst = null;
        if ($priorFeedbackExposed !== null) {
            $isIndependentFirst = (!$priorFeedbackExposed && !$anyHint && !$anySolution);
        } elseif ($anyHint || $anySolution) {
            $isIndependentFirst = false;
        }

        return [
            'status'                       => 'recorded',
            'evidence_recorded'            => true,
            'attempt_kind'                 => $attemptKind,
            'is_independent_first_attempt' => $isIndependentFirst,
            'counts_as_independent_first'  => $isIndependentFirst,
            'prior_feedback_exposed'       => $priorFeedbackExposed,
            'assistance_used'              => $anyHint,
            'hint_viewed'                  => $anyHint,
            'solution_viewed'              => $anySolution,
            'independently_solved_count'   => null,
        ];
    }

    /**
     * Query practice engagement events grouped by question_id for a given student+checkpoint+attempt.
     */
    protected function queryPracticeEventsByQuestion(int $studentId, int $checkpointId, int $attemptNumber): array {
        if ($studentId <= 0 || $checkpointId <= 0 || $attemptNumber <= 0) {
            return [];
        }
        $eventsTable = $this->wpdb->prefix . 'cnm_practice_events';
        $found = $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $eventsTable));
        if (!is_string($found) || strcasecmp($found, $eventsTable) !== 0) {
            return [];
        }
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$eventsTable}
             WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d
             ORDER BY id ASC",
            $studentId,
            $checkpointId,
            $attemptNumber
        ), ARRAY_A) ?: [];
        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r['question_id']][] = $r;
        }
        return $grouped;
    }

    /**
     * Get or create in-progress attempt for save/resume.
     * Serialized under student+checkpoint lock.
     * Freezes questions, choices, keys, taxonomy, and passing threshold at attempt start.
     *
     * @param int         $studentId
     * @param int         $checkpointId
     * @param bool        $forceNewAttempt
     * @param string|null $actionId Optional action ID for idempotent retake replay.
     * @return array
     */
    public function getOrCreateAttempt(int $studentId, int $checkpointId, bool $forceNewAttempt = false, ?string $actionId = null): array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            throw new InvalidArgumentException('Invalid student or checkpoint ID.');
        }

        return $this->withLock($studentId, $checkpointId, function() use ($studentId, $checkpointId, $forceNewAttempt, $actionId) {
            $checkpoint = $this->getCheckpoint($checkpointId);
            if (!$checkpoint || $checkpoint['status'] !== 'published') {
                throw new InvalidArgumentException("Checkpoint #{$checkpointId} is not published.");
            }

            // Check if an attempt already exists under this action_id
            if (!empty($actionId)) {
                $existing = $this->getAttemptByActionId($actionId);
                if ($existing) {
                    if ((int) $existing['student_id'] !== $studentId || (int) $existing['checkpoint_id'] !== $checkpointId) {
                        throw new RuntimeException("Replay security violation: Action ID '{$actionId}' belongs to another context.");
                    }
                    return $existing;
                }
            }

            $latest = $this->getLatestAttempt($studentId, $checkpointId);

            if ($latest && $latest['status'] === 'in_progress' && !$forceNewAttempt) {
                return $latest;
            }

            if ($latest && $latest['status'] === 'in_progress' && $forceNewAttempt) {
                // Lost-response retake retry: if latest attempt is already in_progress and was allocated for retake,
                // return the same newly allocated attempt rather than creating another or failing
                if (!empty($actionId) && $latest['action_id'] === $actionId) {
                    return $latest;
                }
                if (empty($latest['submitted_answers'])) {
                    return $latest;
                }
                throw new RuntimeException("Cannot start a retake while attempt #{$latest['attempt_number']} is still in progress.");
            }

            if ($latest && $latest['status'] === 'completed' && !$forceNewAttempt) {
                return $latest;
            }

            $nextAttemptNumber = $latest ? ((int) $latest['attempt_number'] + 1) : 1;
            $attemptUuid = wp_generate_uuid4();
            $effectiveActionId = (!empty($actionId))
                ? trim($actionId)
                : "chk_att_{$checkpointId}_s{$studentId}_a{$nextAttemptNumber}_" . substr(md5(uniqid('', true)), 0, 8);
            $now = current_time('mysql');

            $priorCompletedCount = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableAttempts} WHERE student_id = %d AND checkpoint_id = %d AND status = 'completed'",
                $studentId,
                $checkpointId
            ));
            $hasPriorCompleted = ($priorCompletedCount > 0);
            $chkVersion = (int) ($checkpoint['version'] ?? 1);

            // Freeze full snapshot at attempt start
            $snapshotQuestions = [];
            foreach ($checkpoint['questions'] as $q) {
                $expTs = self::extractExplanationTimestamp(
                    $q['explanation'] ?? '',
                    $q['explanation_timestamp_seconds'] ?? ($q['video_timestamp_seconds'] ?? null)
                );
                $snapshotQuestions[] = [
                    'id'                            => (int) $q['id'],
                    'question_version'              => (int) ($q['question_version'] ?? $chkVersion),
                    'question_text'                 => $q['question_text'],
                    'choices'                       => $q['choices'],
                    'correct_choice_id'             => $q['correct_choice_id'],
                    'explanation'                   => $q['explanation'],
                    'explanation_timestamp_seconds' => $expTs,
                    'video_timestamp_seconds'       => $expTs,
                    'hint'                          => isset($q['hint']) && trim((string) $q['hint']) !== '' ? (string) $q['hint'] : null,
                    'sort_order'                    => (int) $q['sort_order'],
                    'subject_id'                    => $q['subject_id'],
                    'topic_id'                      => $q['topic_id'],
                    'sub_topic_id'                  => $q['sub_topic_id'],
                ];
            }

            $snapshotData = [
                'checkpoint_id'      => $checkpointId,
                'checkpoint_version' => $chkVersion,
                'passing_percentage' => (float) $checkpoint['passing_percentage'],
                'snapshotted_at'     => $now,
                'attempt_evidence'   => [
                    'evidence_recorded'        => true,
                    'attempt_kind'             => $hasPriorCompleted ? 'practice_retry' : 'first_attempt',
                    'prior_feedback_exposed'   => $hasPriorCompleted,
                    'prior_completed_attempts' => $priorCompletedCount,
                    'recorded_at'              => $now,
                ],
                'questions'          => $snapshotQuestions,
            ];

            RuntimeEngine::beginTransaction();
            try {
                $inserted = $this->wpdb->insert($this->tableAttempts, [
                    'attempt_uuid'       => $attemptUuid,
                    'action_id'          => $effectiveActionId,
                    'checkpoint_id'      => $checkpointId,
                    'lesson_id'          => (int) $checkpoint['lesson_id'],
                    'student_id'         => $studentId,
                    'attempt_number'     => $nextAttemptNumber,
                    'status'             => 'in_progress',
                    'checkpoint_version' => (int) $checkpoint['version'],
                    'saved_answers'      => json_encode([]),
                    'snapshot_data'      => json_encode($snapshotData),
                    'total_questions'    => count($snapshotQuestions),
                    'created_at'         => $now,
                    'updated_at'         => $now,
                ]);

                if ($inserted === false || $this->wpdb->insert_id <= 0) {
                    throw new RuntimeException("Failed to initialize checkpoint attempt #{$nextAttemptNumber}.");
                }

                $attemptId = (int) $this->wpdb->insert_id;
                RuntimeEngine::commit();
            } catch (\Throwable $e) {
                RuntimeEngine::rollback();
                throw $e;
            }

            return $this->getAttemptById($attemptId);
        });
    }

    /**
     * Save answers for resume (student in-progress save).
     * Serialized under student+checkpoint lock.
     * Rejects attempts that do not exist or are already completed.
     */
    public function saveProgress(int $studentId, int $checkpointId, array $savedAnswers, int $attemptNumber = 1): array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            throw new InvalidArgumentException('Invalid student or checkpoint ID.');
        }

        return $this->withLock($studentId, $checkpointId, function() use ($studentId, $checkpointId, $savedAnswers, $attemptNumber) {
            $attempt = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableAttempts}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d
                 LIMIT 1",
                $studentId,
                $checkpointId,
                $attemptNumber
            ), ARRAY_A);

            if (!$attempt) {
                throw new RuntimeException("Cannot save progress: Attempt #{$attemptNumber} does not exist. Clients cannot manufacture arbitrary attempt numbers.");
            }

            if ($attempt['status'] === 'completed') {
                throw new RuntimeException("Cannot save progress: Attempt #{$attemptNumber} is already completed.");
            }

            if ($attempt['status'] !== 'in_progress') {
                throw new RuntimeException("Cannot save progress: Attempt #{$attemptNumber} is in status '{$attempt['status']}'.");
            }

            $now = current_time('mysql');
            $updated = $this->wpdb->update($this->tableAttempts, [
                'saved_answers' => json_encode($savedAnswers),
                'updated_at'    => $now,
            ], [
                'id'     => (int) $attempt['id'],
                'status' => 'in_progress',
            ]);

            if ($updated === false) {
                throw new RuntimeException("Failed to update saved progress for attempt #{$attempt['id']}.");
            }

            return [
                'success'        => true,
                'attempt_number' => (int) $attempt['attempt_number'],
                'saved_count'    => count($savedAnswers),
                'updated_at'     => $now,
            ];
        });
    }

    /**
     * Helper to determine whether two answer sets are identical.
     */
    protected function areAnswersIdentical(array $a, array $b): bool {
        $normA = [];
        foreach ($a as $k => $v) {
            $normA[(string) $k] = trim((string) $v);
        }
        $normB = [];
        foreach ($b as $k => $v) {
            $normB[(string) $k] = trim((string) $v);
        }
        ksort($normA);
        ksort($normB);
        return $normA === $normB;
    }

    /**
     * Submit Checkpoint for Server-Side Marking.
     *
     * Invariants enforced:
     * 1. Replay lookup scoped strictly to student, checkpoint, and attempt.
     *    Foreign action IDs rejected without returning attempt data.
     *    Identical replay returns original result; changed payload conflicts.
     * 2. Completed attempts are immutable. New action_id cannot overwrite completed attempt.
     *    Clients cannot manufacture arbitrary attempt numbers.
     * 3. Serialized under student+checkpoint lock with atomic transaction boundary.
     * 4. Marked strictly against the attempt's frozen snapshot, not live editable questions.
     * 5. Historical pass/fail derived from snapshot threshold; recommendations filtered by student entitlement.
     */
    public function submitAttempt(
        int $studentId,
        int $checkpointId,
        array $answers,
        string $actionId,
        int $attemptNumber = 1,
        array $telemetry = []
    ): array {
        if ($studentId <= 0 || $checkpointId <= 0) {
            throw new InvalidArgumentException('Invalid student or checkpoint ID.');
        }

        $actionId = trim($actionId);
        if ($actionId === '') {
            throw new InvalidArgumentException('Submission requires a non-empty action_id for idempotency.');
        }

        return $this->withLock($studentId, $checkpointId, function() use ($studentId, $checkpointId, $answers, $actionId, $attemptNumber, $telemetry) {
            // 1. Scoped Replay Lookup & Foreign Action ID Rejection
            $existingByAction = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableAttempts} WHERE action_id = %s LIMIT 1",
                $actionId
            ), ARRAY_A);

            if ($existingByAction) {
                // Must belong strictly to the calling student, checkpoint, and attempt number
                if (
                    (int) $existingByAction['student_id'] !== $studentId ||
                    (int) $existingByAction['checkpoint_id'] !== $checkpointId ||
                    (int) $existingByAction['attempt_number'] !== $attemptNumber
                ) {
                    throw new RuntimeException("Replay security violation: Action ID '{$actionId}' does not belong to student #{$studentId}, checkpoint #{$checkpointId}, attempt #{$attemptNumber}. Foreign action reuse rejected.");
                }

                if ($existingByAction['status'] === 'completed') {
                    $prevAnswers = json_decode($existingByAction['submitted_answers'] ?? '[]', true) ?: [];
                    if ($this->areAnswersIdentical($answers, $prevAnswers)) {
                        // Identical replay returns original result
                        $formatted = $this->formatAttemptRow($existingByAction);
                        $snapshot = $formatted['snapshot_data'] ?? [];
                        $historicalThreshold = isset($snapshot['passing_percentage']) ? (float) $snapshot['passing_percentage'] : 70.00;
                        $isPassed = (float) $formatted['score_percentage'] >= $historicalThreshold;

                        return [
                            'success'            => true,
                            'idempotent_replay'  => true,
                            'is_passed'          => $isPassed,
                            'score_percentage'   => $formatted['score_percentage'],
                            'correct_count'      => $formatted['correct_count'],
                            'total_questions'    => $formatted['total_questions'],
                            'incorrect_count'    => $formatted['incorrect_count'],
                            'unattempted_count'  => $formatted['unattempted_count'],
                            'results'            => $formatted['detailed_results'] ?? [],
                            'submitted_evidence' => $snapshot['submitted_evidence'] ?? $this->resolveAttemptEvidence($formatted),
                            'attempt'            => $this->serializeAttemptForStudent($formatted),
                        ];
                    } else {
                        // Changed payload under same action_id
                        throw new RuntimeException("Idempotent replay conflict: Submitted answers do not match original submission for action ID '{$actionId}'.");
                    }
                }
            }

            // 2. Validate Target Attempt State (Immutability & Existence)
            $attempt = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->tableAttempts}
                 WHERE student_id = %d AND checkpoint_id = %d AND attempt_number = %d
                 LIMIT 1",
                $studentId,
                $checkpointId,
                $attemptNumber
            ), ARRAY_A);

            if (!$attempt) {
                throw new RuntimeException("Attempt #{$attemptNumber} does not exist. Clients cannot manufacture arbitrary attempt numbers.");
            }

            if ($attempt['status'] === 'completed') {
                throw new RuntimeException("Attempt #{$attemptNumber} is already completed and immutable. New action ID '{$actionId}' cannot overwrite a completed attempt. Start an intentional retake.");
            }

            if ($attempt['status'] !== 'in_progress') {
                throw new RuntimeException("Attempt #{$attemptNumber} is not in a submittable status ('{$attempt['status']}').");
            }

            // 3. Mark Against the Frozen Attempt Snapshot
            $snapshotData = !empty($attempt['snapshot_data']) ? json_decode($attempt['snapshot_data'], true) : null;
            if (!$snapshotData || empty($snapshotData['questions'])) {
                throw new RuntimeException("Attempt #{$attemptNumber} has no valid frozen snapshot data.");
            }

            $questions = $snapshotData['questions'];
            $passingPercentage = (float) ($snapshotData['passing_percentage'] ?? 70.00);

            $totalQuestions = count($questions);
            $correctCount = 0;
            $incorrectCount = 0;
            $unattemptedCount = 0;

            $detailedResults = [];
            $incorrectTopics = [];

            // Context for recommendation linking and shared academic taxonomy
            $checkpoint = $this->getCheckpoint($checkpointId);
            $lessonId = (int) ($checkpoint['lesson_id'] ?? $attempt['lesson_id']);
            $lesson = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT l.*, c.product_code FROM {$this->tableLessons} l
                 JOIN {$this->tableCourses} c ON l.course_id = c.id
                 WHERE l.id = %d LIMIT 1",
                $lessonId
            ), ARRAY_A);

            $lessonMeta = $this->courseRepo ? $this->courseRepo->getLessonMeta($lessonId) : EntityMetaRepository::get('lesson', $lessonId, []);
            $linkedConceptId = !empty($lessonMeta['linked_concept_lesson_id'])
                ? (int) $lessonMeta['linked_concept_lesson_id']
                : (!empty($lesson['linked_concept_lesson_id']) ? (int) $lesson['linked_concept_lesson_id'] : null);

            // Canonical linkage & entitlement gate for related practice
            $canonicalHandoff = $this->courseRepo
                ? $this->courseRepo->resolveCanonicalLinkedPracticeForStudent($lessonId, $studentId, false)
                : ['status' => 'not_published', 'lesson' => null, 'is_entitled' => false];

            $linkedPracticeId = null;
            $hasPracticeEntitlement = false;
            $practiceLessonObj = null;

            if (($canonicalHandoff['status'] ?? '') === 'available' && !empty($canonicalHandoff['lesson'])) {
                $linkedPracticeId = (int) $canonicalHandoff['lesson']['id'];
                $hasPracticeEntitlement = true;
                $practiceLessonObj = (object) [
                    'id'    => $linkedPracticeId,
                    'title' => (string) $canonicalHandoff['lesson']['title'],
                ];
            } elseif (($canonicalHandoff['status'] ?? '') === 'unentitled') {
                $hasPracticeEntitlement = false;
            }

            $hasConceptEntitlement = false;
            $conceptLessonObj = null;
            if ($linkedConceptId) {
                $conceptLessonObj = $this->courseRepo ? $this->courseRepo->getLessonById($linkedConceptId) : null;
                $conceptProductCode = 'reconnect';
                if ($conceptLessonObj) {
                    $conceptCourse = $this->courseRepo->getCourseById((int) $conceptLessonObj->course_id);
                    if ($conceptCourse && !empty($conceptCourse->product_code)) {
                        $conceptProductCode = $conceptCourse->product_code;
                    }
                }
                $hasConceptEntitlement = $this->entRepo->hasAccess($studentId, $conceptProductCode)
                    || $this->entRepo->hasAccess($studentId, 'reconnect');
            }

            $eventsByQuestion = $this->queryPracticeEventsByQuestion($studentId, $checkpointId, $attemptNumber);
            $attemptEvidence = is_array($snapshotData['attempt_evidence'] ?? null) ? $snapshotData['attempt_evidence'] : null;
            $priorCompletedBefore = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$this->tableAttempts} WHERE student_id = %d AND checkpoint_id = %d AND status = 'completed' AND id <> %d",
                $studentId,
                $checkpointId,
                (int) $attempt['id']
            ));
            $priorFeedbackExposed = $attemptEvidence !== null
                ? !empty($attemptEvidence['prior_feedback_exposed'])
                : ($priorCompletedBefore > 0);

            $anyHintViewed = false;
            $anySolutionViewed = false;
            $independentCorrectCount = 0;
            $assistedCount = 0;
            $solutionExposedCount = 0;
            $chkSnapVersion = (int) ($snapshotData['checkpoint_version'] ?? 1);

            foreach ($questions as $q) {
                $qId = (int) $q['id'];
                $qVer = (int) ($q['question_version'] ?? $chkSnapVersion);
                $userChoice = isset($answers[$qId]) ? trim((string) $answers[$qId]) : null;
                $correctChoice = (string) $q['correct_choice_id'];

                $isUnattempted = ($userChoice === null || $userChoice === '');
                $isCorrect = (!$isUnattempted && $userChoice === $correctChoice);

                $qEvents = $eventsByQuestion[$qId] ?? [];
                $qEventTypes = array_column($qEvents, 'event_type');
                $qHintViewed = in_array('hint_viewed', $qEventTypes, true);
                $qSolutionViewed = in_array('solution_viewed', $qEventTypes, true);
                if ($qHintViewed) {
                    $anyHintViewed = true;
                }
                if ($qSolutionViewed) {
                    $anySolutionViewed = true;
                }

                if ($isUnattempted) {
                    $engagementMode = 'unanswered';
                } elseif ($qSolutionViewed) {
                    $engagementMode = 'solution_viewed';
                    $solutionExposedCount++;
                } elseif ($priorFeedbackExposed) {
                    $engagementMode = 'practice_retry';
                    $solutionExposedCount++;
                } elseif ($qHintViewed) {
                    $engagementMode = 'assisted';
                    $assistedCount++;
                } else {
                    $engagementMode = 'independent';
                    if ($isCorrect) {
                        $independentCorrectCount++;
                    }
                }

                $countsAsIndependentFirst = (!$isUnattempted && !$priorFeedbackExposed && !$qSolutionViewed && !$qHintViewed && ((int) $attempt['attempt_number'] === 1));

                if ($isUnattempted) {
                    $unattemptedCount++;
                } elseif ($isCorrect) {
                    $correctCount++;
                } else {
                    $incorrectCount++;
                    if (!empty($q['topic_id'])) {
                        $incorrectTopics[] = (int) $q['topic_id'];
                    }
                }

                // Follow-up recommendation with entitlement verification
                $recommendation = null;
                if (!$isCorrect) {
                    if ($linkedConceptId) {
                        $recommendation = [
                            'type'        => 'concept_review',
                            'lesson_id'   => $linkedConceptId,
                            'message'     => $hasConceptEntitlement
                                ? 'Review the core concept lesson to solidify understanding.'
                                : 'Concept review available in RECONNECT (Enrollment required).',
                            'action_url'  => $hasConceptEntitlement
                                ? site_url("/dashboard/courses/lesson/{$linkedConceptId}")
                                : site_url("/dashboard/courses"),
                            'is_entitled' => $hasConceptEntitlement,
                        ];
                    } elseif ($linkedPracticeId && $hasPracticeEntitlement) {
                        $recommendation = [
                            'type'        => 'practice_problem',
                            'lesson_id'   => $linkedPracticeId,
                            'message'     => 'Attempt linked problem solving practice to reinforce this topic.',
                            'action_url'  => site_url("/dashboard/courses/lesson/{$linkedPracticeId}"),
                            'is_entitled' => true,
                        ];
                    } elseif (($canonicalHandoff['status'] ?? '') === 'unentitled') {
                        $recommendation = [
                            'type'        => 'practice_problem',
                            'lesson_id'   => 0,
                            'message'     => 'Practice problem available in REINFORCE (Enrollment required).',
                            'action_url'  => site_url('/dashboard/courses'),
                            'is_entitled' => false,
                        ];
                    }
                }

                $choices = $q['choices'] ?? [];
                if (is_string($choices)) {
                    $choices = json_decode($choices, true) ?: [];
                }

                $expTs = self::extractExplanationTimestamp(
                    $q['explanation'] ?? '',
                    $q['explanation_timestamp_seconds'] ?? ($q['video_timestamp_seconds'] ?? null)
                );

                $qTiming = isset($telemetry['timing_by_q'][$qId]) ? (int) $telemetry['timing_by_q'][$qId] : (isset($telemetry['timing_by_q'][(string)$qId]) ? (int) $telemetry['timing_by_q'][(string)$qId] : null);
                $hasTiming = ($qTiming !== null);

                $detailedResults[] = [
                    'question_id'                   => $qId,
                    'question_version'              => $qVer,
                    'question_text'                 => $q['question_text'],
                    'choices'                       => $choices,
                    'user_choice'                   => $userChoice,
                    'correct_choice'                => $correctChoice,
                    'is_correct'                    => $isCorrect,
                    'is_unattempted'                => $isUnattempted,
                    'time_spent_seconds'            => $qTiming,
                    'has_timing'                    => $hasTiming,
                    'explanation'                   => $q['explanation'],
                    'explanation_timestamp_seconds' => $expTs,
                    'video_timestamp_seconds'       => $expTs,
                    'subject_id'                    => $q['subject_id'] ?? null,
                    'topic_id'                      => $q['topic_id'] ?? null,
                    'sub_topic_id'                  => $q['sub_topic_id'] ?? null,
                    'engagement_mode'               => $engagementMode,
                    'hint_viewed'                   => $qHintViewed,
                    'solution_viewed'               => $qSolutionViewed,
                    'prior_feedback_exposed'        => $priorFeedbackExposed,
                    'counts_as_independent_first'   => $countsAsIndependentFirst,
                    'recommendation'                => $recommendation,
                ];
            }

            $scorePercentage = $totalQuestions > 0 ? round(($correctCount / $totalQuestions) * 100, 2) : 0.00;
            $isPassed = $scorePercentage >= $passingPercentage;
            $now = current_time('mysql');

            $isIndependentFirst = (!$priorFeedbackExposed && !$anyHintViewed && !$anySolutionViewed && ((int) $attempt['attempt_number'] === 1));
            $snapshotData['submitted_evidence'] = [
                'status'                       => 'recorded',
                'evidence_recorded'            => true,
                'attempt_kind'                 => $priorFeedbackExposed ? 'practice_retry' : 'first_attempt',
                'is_independent_first_attempt' => $isIndependentFirst,
                'counts_as_independent_first'  => $isIndependentFirst,
                'prior_feedback_exposed'       => $priorFeedbackExposed,
                'assistance_used'              => $anyHintViewed,
                'hint_viewed'                  => $anyHintViewed,
                'solution_viewed'              => $anySolutionViewed,
                'independently_solved_count'   => $independentCorrectCount,
                'assisted_count'               => $assistedCount,
                'solution_exposed_count'       => $solutionExposedCount,
                'recorded_at'                  => $now,
            ];
            if (!empty($telemetry['timing_by_q']) && is_array($telemetry['timing_by_q'])) {
                $snapshotData['submitted_evidence']['timing_by_q'] = $telemetry['timing_by_q'];
            }

            // 4. Atomic Transaction: Attempt Completion + Outbox Event + Learning Ledger
            RuntimeEngine::beginTransaction();
            try {
                $updateSuccess = $this->wpdb->update($this->tableAttempts, [
                    'action_id'          => $actionId,
                    'status'             => 'completed',
                    'submitted_answers'  => json_encode($answers),
                    'score_percentage'   => $scorePercentage,
                    'score_obtained'     => (float) $correctCount,
                    'total_questions'    => $totalQuestions,
                    'correct_count'      => $correctCount,
                    'incorrect_count'    => $incorrectCount,
                    'unattempted_count'  => $unattemptedCount,
                    'snapshot_data'      => json_encode($snapshotData),
                    'detailed_results'   => json_encode($detailedResults),
                    'updated_at'         => $now,
                    'submitted_at'       => $now,
                ], [
                    'id'     => (int) $attempt['id'],
                    'status' => 'in_progress', // Concurrency guard
                ]);

                if ($updateSuccess === false || $updateSuccess === 0) {
                    throw new RuntimeException("Failed to update checkpoint attempt #{$attempt['id']} or state was modified concurrently.");
                }

                // Test simulation hooks
                if (isset($telemetry['test_force_rollback']) && $telemetry['test_force_rollback']) {
                    throw new RuntimeException("Simulated failure for atomic rollback verification.");
                }

                // Resolve shared academic taxonomy for learning ledger & outbox
                $tax = $this->courseRepo ? $this->courseRepo->resolveAcademicTaxonomy(
                    isset($lessonMeta['sub_topic_id']) ? (int) $lessonMeta['sub_topic_id'] : null,
                    isset($lessonMeta['topic_id']) ? (int) $lessonMeta['topic_id'] : null,
                    isset($lessonMeta['subject_id']) ? (int) $lessonMeta['subject_id'] : null
                ) : [];

                $subjectId   = $tax['subject_id'] ?? ($lessonMeta['subject_id'] ?? null);
                $subjectName = $tax['subject_name'] ?? null;
                $topicId     = $tax['topic_id'] ?? ($lessonMeta['topic_id'] ?? null);
                $topicName   = $tax['topic_name'] ?? null;
                $subTopicId  = $tax['sub_topic_id'] ?? ($lessonMeta['sub_topic_id'] ?? null);
                $subTopicName= $tax['sub_topic_name'] ?? null;

                if (!$subjectId && !empty($questions[0]['subject_id'])) {
                    $subjectId = (int) $questions[0]['subject_id'];
                    $qTax = $this->courseRepo ? $this->courseRepo->resolveAcademicTaxonomy(
                        !empty($questions[0]['sub_topic_id']) ? (int) $questions[0]['sub_topic_id'] : null,
                        !empty($questions[0]['topic_id']) ? (int) $questions[0]['topic_id'] : null,
                        $subjectId
                    ) : [];
                    $subjectName  = $qTax['subject_name'] ?? null;
                    $topicId      = $qTax['topic_id'] ?? (!empty($questions[0]['topic_id']) ? (int) $questions[0]['topic_id'] : null);
                    $topicName    = $qTax['topic_name'] ?? null;
                    $subTopicId   = $qTax['sub_topic_id'] ?? (!empty($questions[0]['sub_topic_id']) ? (int) $questions[0]['sub_topic_id'] : null);
                    $subTopicName = $qTax['sub_topic_name'] ?? null;
                }

                // Enqueue Outbox Event
                $outboxPayload = [
                    'correlation_id'   => $actionId,
                    'checkpoint_id'    => $checkpointId,
                    'checkpoint_title' => $checkpoint['title'] ?? 'Checkpoint',
                    'title'            => "Checkpoint: " . ($checkpoint['title'] ?? 'Checkpoint'),
                    'subtitle'         => "Score: {$scorePercentage}% ({$correctCount}/{$totalQuestions} correct)",
                    'score'            => $scorePercentage,
                    'lesson_id'        => $lessonId,
                    'student_id'       => $studentId,
                    'attempt_number'   => (int) $attempt['attempt_number'],
                    'score_percentage' => $scorePercentage,
                    'is_passed'        => $isPassed,
                    'correct_count'    => $correctCount,
                    'total_questions'  => $totalQuestions,
                    'incorrect_topics' => array_values(array_unique($incorrectTopics)),
                    'subject_id'       => $subjectId,
                    'subject_name'     => $subjectName,
                    'topic_id'         => $topicId,
                    'topic_name'       => $topicName,
                    'sub_topic_id'     => $subTopicId,
                    'sub_topic_name'   => $subTopicName,
                    'submitted_at'     => $now,
                ];

                if (isset($telemetry['test_force_outbox_failure']) && $telemetry['test_force_outbox_failure']) {
                    $outboxPayload['test_force_outbox_failure'] = true;
                }

                $toolKey = "checkpoint_{$checkpointId}_attempt_{$attempt['attempt_number']}";
                $this->outboxService->enqueue(
                    $studentId,
                    'checkpoint',
                    $toolKey,
                    $actionId,
                    'checkpoint_completed',
                    $outboxPayload
                );

                // Record into Learning Ledger atomically
                $ledgerEvent = [
                    'student_id'     => $studentId,
                    'event_type'     => 'CHECKPOINT_COMPLETED',
                    'event_version'  => 1,
                    'correlation_id' => $actionId,
                    'category'       => 'academic',
                    'importance'     => 'medium',
                    'title'          => "Checkpoint: " . ($checkpoint['title'] ?? 'Checkpoint'),
                    'subtitle'       => "Score: {$scorePercentage}% ({$correctCount}/{$totalQuestions} correct)",
                    'score'          => $scorePercentage,
                    'xp_earned'      => 0,
                    'visibility'     => JourneyEventNormalizer::VIS_ALL,
                    'payload_json'   => json_encode($outboxPayload),
                    'occurred_at'    => $now,
                ];
                $this->ledgerRepo->recordEvent($ledgerEvent);

                RuntimeEngine::commit();
            } catch (\Throwable $txEx) {
                RuntimeEngine::rollback();
                throw $txEx;
            }

            $completedAttempt = $this->getAttemptById((int) $attempt['id']);

            $overallRecommendation = null;
            if ($linkedPracticeId && $hasPracticeEntitlement) {
                $overallRecommendation = [
                    'type'        => 'practice_problem',
                    'lesson_id'   => $linkedPracticeId,
                    'title'       => $practiceLessonObj ? (string) $practiceLessonObj->title : 'Practice Lesson',
                    'message'     => 'Proceed to linked problem solving practice to reinforce this topic.',
                    'action_url'  => site_url("/dashboard/courses/lesson/{$linkedPracticeId}"),
                    'is_entitled' => true,
                ];
            } elseif (($canonicalHandoff['status'] ?? '') === 'unentitled') {
                $overallRecommendation = [
                    'type'        => 'practice_problem',
                    'lesson_id'   => 0,
                    'title'       => 'REINFORCE Practice',
                    'message'     => 'Practice problem available in REINFORCE (Enrollment required).',
                    'action_url'  => site_url('/dashboard/courses'),
                    'is_entitled' => false,
                ];
            }

            return [
                'success'            => true,
                'idempotent_replay'  => false,
                'is_passed'          => $isPassed,
                'score_percentage'   => $scorePercentage,
                'correct_count'      => $correctCount,
                'total_questions'    => $totalQuestions,
                'incorrect_count'    => $incorrectCount,
                'unattempted_count'  => $unattemptedCount,
                'results'            => $detailedResults,
                'submitted_evidence' => $snapshotData['submitted_evidence'],
                'attempt'            => $this->serializeAttemptForStudent($completedAttempt),
                'recommendation'     => $overallRecommendation,
            ];
        });
    }

    /**
     * Get student checkpoint performance summary for dashboard read models.
     * Evaluates pass/fail strictly against each attempt's frozen snapshot threshold.
     */
    public function getStudentCheckpointSummary(int $studentId): array {
        if ($studentId <= 0) {
            return [
                'total_attempts'        => 0,
                'completed_checkpoints' => 0,
                'average_score'         => 0.00,
                'passed_checkpoints'    => 0,
                'recent_checkpoint'     => null,
            ];
        }

        $stats = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT COUNT(*) as total_attempts,
                    COUNT(DISTINCT checkpoint_id) as unique_checkpoints,
                    AVG(score_percentage) as avg_score
             FROM {$this->tableAttempts}
             WHERE student_id = %d AND status = 'completed'",
            $studentId
        ), ARRAY_A);

        $recentRow = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT a.*, c.title as checkpoint_title, c.passing_percentage as live_passing_percentage
             FROM {$this->tableAttempts} a
             JOIN {$this->tableCheckpoints} c ON a.checkpoint_id = c.id
             WHERE a.student_id = %d AND a.status = 'completed'
             ORDER BY a.submitted_at DESC, a.id DESC LIMIT 1",
            $studentId
        ), ARRAY_A);

        $recent = null;
        if ($recentRow) {
            $snap = !empty($recentRow['snapshot_data']) ? json_decode($recentRow['snapshot_data'], true) : [];
            $historicalThreshold = isset($snap['passing_percentage']) ? (float) $snap['passing_percentage'] : (float) $recentRow['live_passing_percentage'];

            $recent = [
                'checkpoint_id'    => (int) $recentRow['checkpoint_id'],
                'lesson_id'        => (int) $recentRow['lesson_id'],
                'checkpoint_title' => $recentRow['checkpoint_title'],
                'score_percentage' => (float) $recentRow['score_percentage'],
                'is_passed'        => (float) $recentRow['score_percentage'] >= $historicalThreshold,
                'submitted_at'     => $recentRow['submitted_at'],
            ];
        }

        return [
            'total_attempts'        => (int) ($stats['total_attempts'] ?? 0),
            'completed_checkpoints' => (int) ($stats['unique_checkpoints'] ?? 0),
            'average_score'         => round((float) ($stats['avg_score'] ?? 0.00), 2),
            'recent_checkpoint'     => $recent,
        ];
    }

    /**
     * Retrieve completed RECONNECT checkpoint attempts grouped by checkpoint for a student's My Revisit List.
     *
     * Keeps first-attempt independent results strictly separate from subsequent practice-after-feedback retries,
     * and preserves student records even if a lesson, course, or checkpoint was later unpublished.
     *
     * @param int $studentId
     * @return array<int, array<string, mixed>>
     * @throws RuntimeException
     */
    public function getCompletedReconnectCheckpointsForRevisit(int $studentId): array {
        if ($studentId <= 0) {
            return [];
        }

        $sectionsTable = $this->wpdb->prefix . 'cnm_course_sections';

        $this->wpdb->last_error = '';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT a.*,
                    chk.title AS checkpoint_title,
                    chk.status AS checkpoint_status,
                    chk.passing_percentage AS live_passing_percentage,
                    chk.lesson_id AS checkpoint_lesson_id,
                    l.id AS joined_lesson_id,
                    l.title AS lesson_title,
                    l.status AS lesson_status,
                    l.section_id AS lesson_section_id,
                    l.course_id AS lesson_course_id,
                    s.title AS section_title,
                    c.id AS joined_course_id,
                    c.title AS course_title,
                    c.status AS course_status,
                    c.product_code
             FROM {$this->tableAttempts} a
             LEFT JOIN {$this->tableCheckpoints} chk ON a.checkpoint_id = chk.id
             LEFT JOIN {$this->tableLessons} l ON COALESCE(chk.lesson_id, a.lesson_id) = l.id
             LEFT JOIN {$sectionsTable} s ON l.section_id = s.id
             LEFT JOIN {$this->tableCourses} c ON l.course_id = c.id
             WHERE a.student_id = %d
               AND a.status = 'completed'
             ORDER BY a.checkpoint_id ASC, a.attempt_number ASC, a.id ASC",
            $studentId
        ), ARRAY_A);

        if ($rows === null || !empty($this->wpdb->last_error)) {
            throw new RuntimeException(
                'Database error loading completed checkpoints for revisit: ' . ($this->wpdb->last_error ?: 'Query failed')
            );
        }

        if (empty($rows)) {
            return [];
        }

        $byCheckpoint = [];
        foreach ($rows as $row) {
            $prodCode = strtolower(trim((string) ($row['product_code'] ?? '')));
            if ($prodCode !== '' && $prodCode !== 'reconnect') {
                continue;
            }
            $chkId = (int) ($row['checkpoint_id'] ?? 0);
            if ($chkId <= 0) {
                continue;
            }
            if (!isset($byCheckpoint[$chkId])) {
                $byCheckpoint[$chkId] = [];
            }
            $byCheckpoint[$chkId][] = $row;
        }

        $groups = [];
        foreach ($byCheckpoint as $chkId => $attempts) {
            $firstRow = null;
            $retryRows = [];
            foreach ($attempts as $att) {
                $attNum = (int) ($att['attempt_number'] ?? 1);
                $snap = !empty($att['snapshot_data']) ? (json_decode((string) $att['snapshot_data'], true) ?: []) : [];
                $ev = is_array($snap['submitted_evidence'] ?? null) ? $snap['submitted_evidence'] : [];
                $isPracticeRetry = ($attNum > 1)
                    || !empty($ev['prior_feedback_exposed'])
                    || (($ev['attempt_kind'] ?? '') === 'practice_retry');

                if ($firstRow === null && !$isPracticeRetry) {
                    $firstRow = $att;
                } elseif ($firstRow === null && count($attempts) === 1) {
                    $firstRow = $att;
                } else {
                    $retryRows[] = $att;
                }
            }
            if ($firstRow === null) {
                $firstRow = $attempts[0];
                $retryRows = array_slice($attempts, 1);
            }

            $lessonId = (int) ($firstRow['joined_lesson_id'] ?? ($firstRow['checkpoint_lesson_id'] ?? ($firstRow['lesson_id'] ?? 0)));
            $courseId = (int) ($firstRow['joined_course_id'] ?? ($firstRow['lesson_course_id'] ?? 0));
            $sectionId = (int) ($firstRow['lesson_section_id'] ?? 0);

            $firstSnap = !empty($firstRow['snapshot_data']) ? (json_decode((string) $firstRow['snapshot_data'], true) ?: []) : [];
            $firstEv = is_array($firstSnap['submitted_evidence'] ?? null) ? $firstSnap['submitted_evidence'] : [];
            $threshold = isset($firstSnap['passing_percentage'])
                ? (float) $firstSnap['passing_percentage']
                : (isset($firstRow['live_passing_percentage']) ? (float) $firstRow['live_passing_percentage'] : 70.00);

            $firstScorePct = round((float) ($firstRow['score_percentage'] ?? 0.00), 2);
            $firstPassed = $firstScorePct >= $threshold;
            $firstCorrect = (int) ($firstRow['correct_count'] ?? 0);
            $firstIncorrect = (int) ($firstRow['incorrect_count'] ?? 0);
            $firstUnattempted = (int) ($firstRow['unattempted_count'] ?? 0);
            $firstTotal = (int) ($firstRow['total_questions'] ?? ($firstCorrect + $firstIncorrect + $firstUnattempted));

            $detailed = !empty($firstRow['detailed_results']) ? (json_decode((string) $firstRow['detailed_results'], true) ?: []) : [];
            $missedQuestions = [];
            $firstMissedQuestionId = null;
            if (is_array($detailed)) {
                foreach ($detailed as $qIdx => $qr) {
                    $isQCorrect = !empty($qr['is_correct']);
                    if (!$isQCorrect) {
                        $qid = (int) ($qr['question_id'] ?? 0);
                        if ($firstMissedQuestionId === null && $qid > 0) {
                            $firstMissedQuestionId = $qid;
                        }
                        $missedQuestions[] = [
                            'question_id'                   => $qid,
                            'order_index'                   => $qIdx + 1,
                            'question_text'                 => (string) ($qr['question_text'] ?? ''),
                            'is_unattempted'                => !empty($qr['is_unattempted']),
                            'explanation_timestamp_seconds' => isset($qr['explanation_timestamp_seconds']) && $qr['explanation_timestamp_seconds'] !== null
                                ? (int) $qr['explanation_timestamp_seconds']
                                : null,
                        ];
                    }
                }
            }

            $latestRetrySummary = null;
            if (!empty($retryRows)) {
                $lastRetry = $retryRows[count($retryRows) - 1];
                $latestRetrySummary = [
                    'attempt_id'       => (int) ($lastRetry['id'] ?? 0),
                    'attempt_number'   => (int) ($lastRetry['attempt_number'] ?? 2),
                    'correct_count'    => (int) ($lastRetry['correct_count'] ?? 0),
                    'incorrect_count'  => (int) ($lastRetry['incorrect_count'] ?? 0),
                    'unattempted_count'=> (int) ($lastRetry['unattempted_count'] ?? 0),
                    'total_questions'  => (int) ($lastRetry['total_questions'] ?? 0),
                    'score_percentage' => round((float) ($lastRetry['score_percentage'] ?? 0.00), 2),
                    'submitted_at'     => (string) ($lastRetry['submitted_at'] ?? ''),
                ];
            }

            $scope = $this->getCheckpointScope($chkId, $lessonId);

            $groups[] = [
                'checkpoint_id'            => $chkId,
                'scope'                    => $scope,
                'checkpoint_title'         => (string) ($firstRow['checkpoint_title'] ?? ($firstSnap['title'] ?? ('Checkpoint #' . $chkId))),
                'checkpoint_status'        => (string) ($firstRow['checkpoint_status'] ?? ''),
                'lesson_id'                => $lessonId,
                'lesson_title'             => (string) ($firstRow['lesson_title'] ?? ('Lesson #' . $lessonId)),
                'lesson_status'            => (string) ($firstRow['lesson_status'] ?? ''),
                'section_id'               => $sectionId,
                'section_title'            => (string) ($firstRow['section_title'] ?? ''),
                'course_id'                => $courseId,
                'course_title'             => (string) ($firstRow['course_title'] ?? ''),
                'course_status'            => (string) ($firstRow['course_status'] ?? ''),
                'product_code'             => strtolower(trim((string) ($firstRow['product_code'] ?? 'reconnect'))),
                'first_attempt'            => [
                    'attempt_id'                   => (int) ($firstRow['id'] ?? 0),
                    'attempt_number'               => (int) ($firstRow['attempt_number'] ?? 1),
                    'correct_count'                => $firstCorrect,
                    'incorrect_count'              => $firstIncorrect,
                    'unattempted_count'            => $firstUnattempted,
                    'total_questions'              => $firstTotal,
                    'score_percentage'             => $firstScorePct,
                    'passing_percentage'           => $threshold,
                    'is_passed'                    => $firstPassed,
                    'is_independent_first_attempt' => array_key_exists('is_independent_first_attempt', $firstEv)
                        ? (bool) $firstEv['is_independent_first_attempt']
                        : ((int) ($firstRow['attempt_number'] ?? 1) === 1),
                    'assistance_used'              => !empty($firstEv['assistance_used']),
                    'submitted_at'                 => (string) ($firstRow['submitted_at'] ?? ($firstRow['updated_at'] ?? '')),
                ],
                'missed_questions'         => $missedQuestions,
                'first_missed_question_id' => $firstMissedQuestionId,
                'practice_retries_count'   => count($retryRows),
                'latest_practice_retry'    => $latestRetrySummary,
                'updated_at'               => (string) ($firstRow['submitted_at'] ?? ($firstRow['updated_at'] ?? '')),
            ];
        }

        return $groups;
    }
}
