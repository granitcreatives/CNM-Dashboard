<?php
namespace CNM\Dashboard\Database;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;

/**
 * Repository for Review Queue items, review recall attempts, and optional planner task integration.
 * Enforces:
 * - Asia/Kolkata timezone consistency
 * - Decoupled persistence: completely independent of full power_planner state snapshots
 * - Idempotency: unique submission_id guarantees retries/double-clicks create 1 history entry
 * - Concurrency: version-based conflict detection for item edits
 * - Transparent interval scheduling default: [1, 3, 7, 14, 30] calendar days with student override
 * - Duplicate prevention when scheduling planner revision tasks
 */
class ReviewQueueRepository extends BaseRepository {
    protected string $tableName = 'cnm_review_items';

    public const INTERVALS = [1, 3, 7, 14, 30];

    public const DEFAULT_EASE_FACTOR = 2.50;
    public const MIN_EASE_FACTOR     = 1.30;
    public const MAX_EASE_FACTOR     = 3.00;
    public const MAX_INTERVAL_DAYS   = 60;
    public const EXAM_COMPRESSION_WINDOW_DAYS = 90;

    /**
     * SM-2 / FSRS-inspired deterministic adaptive spaced repetition scheduler.
     *
     * Replays an item's chronological recall history (`could_not_recall`, `partly_recalled`,
     * `recalled_independently`) plus the incoming outcome to compute adaptive `ease_factor`,
     * `stability_days`, `lapse_count`, `consecutive_recalls`, and `interval_days` —
     * with automatic exam-countdown interval compression when target exam is < 90 days away.
     *
     * @param array<int, string> $priorOutcomes  Chronological list of previous recall_result strings.
     * @param string             $incomingOutcome Current recall_result being recorded.
     * @param int|null           $daysToExam      Optional positive days remaining until target exam.
     * @return array{
     *   scheduler:string,
     *   ease_factor:float,
     *   stability_days:float,
     *   lapse_count:int,
     *   consecutive_recalls:int,
     *   raw_interval_days:int,
     *   interval_days:int,
     *   interval_index:int,
     *   exam_compressed:bool,
     *   days_to_exam:?int
     * }
     */
    public static function computeAdaptiveSchedule(
        array $priorOutcomes,
        string $incomingOutcome,
        ?int $daysToExam = null
    ): array {
        $ease      = self::DEFAULT_EASE_FACTOR;
        $stability = 1.0;
        $reps      = 0;
        $lapses    = 0;
        $interval  = 1;

        $sequence = array_merge($priorOutcomes, [$incomingOutcome]);
        foreach ($sequence as $outcome) {
            if ($outcome === 'could_not_recall') {
                // Quality = 1 (Lapse / Again): drop ease, reset streak, compress stability
                $lapses++;
                $reps      = 0;
                $ease      = max(self::MIN_EASE_FACTOR, round($ease - 0.30, 2));
                $stability = max(1.0, round($stability * 0.25, 2));
                $interval  = 1;
            } elseif ($outcome === 'partly_recalled') {
                // Quality = 3 (Hard): gently reduce ease, keep streak, modest stability growth (1.15x)
                $ease      = max(self::MIN_EASE_FACTOR, round($ease - 0.15, 2));
                $stability = ($reps === 0)
                    ? max(1.0, round($stability, 2))
                    : max(1.0, round($stability * 1.15, 2));
                $interval  = max(1, min(self::MAX_INTERVAL_DAYS, (int) round($stability)));
            } else {
                // 'recalled_independently' — Quality = 5 (Good/Easy): boost ease & grow by ease factor
                $reps++;
                $ease = min(self::MAX_EASE_FACTOR, round($ease + 0.10, 2));
                if ($reps === 1) {
                    // First successful recall graduates to 3d cleanly, or damped (2.5d / 2.0d) after prior lapses
                    $stability = max(2.0, round(3.0 - (0.5 * min(2, $lapses)), 2));
                } elseif ($reps === 2) {
                    $stability = round(max(2.0, $stability) * $ease, 2);
                } else {
                    // Slight FSRS-style damping on high reps while scaling by personal ease
                    $stability = round($stability * ($ease * 0.95), 2);
                }
                $interval = max(1, min(self::MAX_INTERVAL_DAYS, (int) round($stability)));
            }
        }

        $rawInterval    = $interval;
        $examCompressed = false;

        // Exam-countdown compression when student's target exam is within 90 days
        if ($daysToExam !== null && $daysToExam > 0 && $daysToExam < self::EXAM_COMPRESSION_WINDOW_DAYS) {
            $compressionScale = max(0.25, $daysToExam / (float) self::EXAM_COMPRESSION_WINDOW_DAYS);
            $maxPreExamGap    = max(1, (int) floor($daysToExam * 0.35));
            $compressed       = max(1, min($maxPreExamGap, (int) round($rawInterval * $compressionScale)));
            if ($compressed < $rawInterval) {
                $examCompressed = true;
            }
            $interval = $compressed;
        }

        // Map adaptive interval days back to 0..4 bracket for backwards-compatible interval_index column
        if ($interval <= 1) {
            $bracketIndex = 0;
        } elseif ($interval <= 4) {
            $bracketIndex = 1;
        } elseif ($interval <= 10) {
            $bracketIndex = 2;
        } elseif ($interval <= 21) {
            $bracketIndex = 3;
        } else {
            $bracketIndex = 4;
        }

        return [
            'scheduler'           => 'sm2_fsrs_v1',
            'ease_factor'         => $ease,
            'stability_days'      => round($stability, 2),
            'lapse_count'         => $lapses,
            'consecutive_recalls' => $reps,
            'raw_interval_days'   => $rawInterval,
            'interval_days'       => $interval,
            'interval_index'      => $bracketIndex,
            'exam_compressed'     => $examCompressed,
            'days_to_exam'        => $daysToExam,
        ];
    }

    /**
     * Resolve days remaining until student's target exam date (null if unset or in the past).
     */
    public function getDaysUntilTargetExam(int $studentId, ?DateTimeImmutable $referenceDate = null): ?int {
        if ($studentId <= 0) {
            return null;
        }
        $rawDate = '';
        if (function_exists('get_user_meta')) {
            foreach (['cnm_target_exam_date', 'cnm_exam_date', 'target_exam_date'] as $metaKey) {
                $val = trim((string) get_user_meta($studentId, $metaKey, true));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                    $rawDate = $val;
                    break;
                }
            }
        }
        if ($rawDate === '') {
            return null;
        }
        try {
            $tz   = $this->getTimezone();
            $ref  = $referenceDate ?? new DateTimeImmutable('now', $tz);
            $exam = new DateTimeImmutable($rawDate, $tz);
            $diff = (int) $ref->diff($exam)->format('%r%a');
            return $diff > 0 ? $diff : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    protected function getPrimaryKey(): string {
        return 'id';
    }

    /**
     * Get timezone object for Asia/Kolkata
     */
    public function getTimezone(): DateTimeZone {
        return new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Get items partitioned into Overdue, Due Today, Upcoming (next 7 days), and Archived
     */
    public function getItemsForStudent(int $studentId, bool $includeArchived = false): array {
        $tz = $this->getTimezone();
        $now = new DateTimeImmutable('now', $tz);
        $todayStr = $now->format('Y-m-d');
        $upcomingEndStr = $now->modify('+7 days')->format('Y-m-d');

        $itemsTable = $this->getTableName();
        $historyTable = $this->db->prefix . 'cnm_review_history';

        $query = $this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE student_id = %d " .
            ($includeArchived ? "" : "AND is_archived = 0 ") .
            "ORDER BY next_review_date ASC, created_at DESC",
            $studentId
        );

        $rows = $this->db->get_results($query, ARRAY_A) ?: [];

        $overdue = [];
        $today = [];
        $upcoming = [];
        $future = [];
        $archived = [];

        foreach ($rows as &$item) {
            $isArchived = !empty($item['is_archived']);
            $nextDate = $item['next_review_date'];

            // Calculate human-friendly relative label
            $item['relative_label'] = $this->calculateRelativeLabel($nextDate, $todayStr);
            $item['is_archived'] = (bool) $isArchived;
            $item['is_overdue'] = false;
            $item['is_today'] = false;
            $item['is_upcoming_7d'] = false;
            $item['interval_days'] = self::INTERVALS[(int)$item['interval_index']] ?? 1;

            if ($isArchived) {
                $archived[] = $item;
                continue;
            }

            if ($nextDate < $todayStr) {
                $item['is_overdue'] = true;
                $overdue[] = $item;
            } elseif ($nextDate === $todayStr) {
                $item['is_today'] = true;
                $today[] = $item;
            } elseif ($nextDate <= $upcomingEndStr) {
                $item['is_upcoming_7d'] = true;
                $upcoming[] = $item;
            } else {
                $future[] = $item;
            }
        }
        unset($item);

        return [
            'items'          => $rows,
            'overdue'        => $overdue,
            'today'          => $today,
            'upcoming'       => $upcoming,
            'future'         => $future,
            'archived'       => $archived,
            'counts'         => [
                'overdue'      => count($overdue),
                'today'        => count($today),
                'upcoming'     => count($upcoming),
                'future'       => count($future),
                'total_active' => count($overdue) + count($today) + count($upcoming) + count($future),
                'archived'     => count($archived),
            ],
            'today_date'     => $todayStr,
            'intervals_info' => self::INTERVALS,
            'timezone'       => 'Asia/Kolkata',
        ];
    }

    /**
     * Compute human-readable relative label for next review date
     */
    protected function calculateRelativeLabel(string $nextDate, string $todayStr): string {
        $tz = $this->getTimezone();
        $dNext = new DateTimeImmutable($nextDate, $tz);
        $dToday = new DateTimeImmutable($todayStr, $tz);
        $diffDays = (int) $dToday->diff($dNext)->format('%r%a');

        if ($diffDays < 0) {
            $daysAgo = abs($diffDays);
            return $daysAgo === 1 ? 'Overdue by 1 day' : "Overdue by {$daysAgo} days";
        } elseif ($diffDays === 0) {
            return 'Due Today';
        } elseif ($diffDays === 1) {
            return 'Due Tomorrow';
        } else {
            return "Due in {$diffDays} days";
        }
    }

    /**
     * Fetch a single item by UID
     */
    public function getItemByUid(string $itemUid, ?int $studentId = null): ?array {
        $table = $this->getTableName();
        if ($studentId !== null) {
            $query = $this->db->prepare(
                "SELECT * FROM {$table} WHERE item_uid = %s AND student_id = %d LIMIT 1",
                $itemUid,
                $studentId
            );
        } else {
            $query = $this->db->prepare(
                "SELECT * FROM {$table} WHERE item_uid = %s LIMIT 1",
                $itemUid
            );
        }
        $row = $this->db->get_row($query, ARRAY_A);
        return $row ?: null;
    }

    /** @var array<string, bool> */
    private static array $enhancedColumnsCache = [];

    /**
     * Detect whether migration 8.33.0 additive flashcard/SM-2 columns exist on wp_cnm_review_items.
     */
    public function hasEnhancedLearningColumns(): bool {
        $table = $this->getTableName();
        if (isset(self::$enhancedColumnsCache[$table])) {
            return self::$enhancedColumnsCache[$table];
        }
        $col = $this->db->get_var("SHOW COLUMNS FROM `{$table}` LIKE 'card_type'");
        self::$enhancedColumnsCache[$table] = !empty($col);
        return self::$enhancedColumnsCache[$table];
    }

    /**
     * Create a new Review Item
     */
    public function createItem(int $studentId, array $data): array {
        $tz = $this->getTimezone();
        $now = new DateTimeImmutable('now', $tz);
        $nowMysql = current_time('mysql');

        $conceptTitle = trim(sanitize_text_field($data['concept_title'] ?? ''));
        if (empty($conceptTitle)) {
            throw new \InvalidArgumentException('Concept title is required.');
        }

        $subject = trim(sanitize_text_field($data['subject'] ?? 'General'));
        if (empty($subject)) {
            $subject = 'General';
        }

        $curriculumTopicId = !empty($data['curriculum_topic_id']) ? (int) $data['curriculum_topic_id'] : null;
        $chapterLink = trim(sanitize_text_field($data['chapter_link'] ?? ''));
        $recallPrompt = trim(sanitize_textarea_field($data['recall_prompt'] ?? ''));
        $shortNote = trim(sanitize_textarea_field($data['short_note'] ?? ''));
        $sourceKey = trim(sanitize_text_field((string) ($data['source_key'] ?? ($data['action_id'] ?? ''))));
        $rawCardType = trim(sanitize_key((string) ($data['card_type'] ?? 'revision')));
        $cardType = in_array($rawCardType, ['revision', 'flashcard', 'mistake_flashcard'], true)
            ? $rawCardType
            : 'revision';
        $hasEnhanced = $this->hasEnhancedLearningColumns();

        $table = $this->getTableName();

        // Idempotent deduplication: avoid duplicate rows on repeated "Review Again" clicks
        if ($sourceKey !== '') {
            if ($hasEnhanced) {
                $existingRow = $this->db->get_row($this->db->prepare(
                    "SELECT * FROM {$table} WHERE student_id = %d AND source_key = %s ORDER BY id DESC LIMIT 1",
                    $studentId,
                    $sourceKey
                ), ARRAY_A);
            } else {
                $existingRow = $this->db->get_row($this->db->prepare(
                    "SELECT * FROM {$table} WHERE student_id = %d AND (chapter_link = %s OR chapter_link LIKE %s OR (concept_title = %s AND subject = %s)) ORDER BY id DESC LIMIT 1",
                    $studentId,
                    $sourceKey,
                    '%' . $this->db->esc_like($sourceKey) . '%',
                    $conceptTitle,
                    $subject
                ), ARRAY_A);
            }

            if ($existingRow) {
                if (!empty($existingRow['is_archived'])) {
                    $this->db->update($table, [
                        'is_archived'      => 0,
                        'next_review_date' => $now->modify('+1 day')->format('Y-m-d'),
                        'updated_at'       => $nowMysql,
                    ], ['id' => (int) $existingRow['id']]);
                }
                return $this->getItemByUid((string) $existingRow['item_uid'], $studentId);
            }
            if ($chapterLink === '') {
                $chapterLink = $sourceKey;
            }
        }

        // Next review date: default tomorrow in Asia/Kolkata
        $nextDate = $now->modify('+1 day')->format('Y-m-d');
        if (!empty($data['next_review_date'])) {
            $candidate = trim(sanitize_text_field($data['next_review_date']));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate)) {
                $nextDate = $candidate;
            }
        }

        $itemUid = !empty($data['item_uid']) ? trim(sanitize_text_field((string)$data['item_uid'])) : ('rq_item_' . wp_generate_uuid4());

        $table = $this->getTableName();
        $insertData = [
            'item_uid'            => $itemUid,
            'student_id'          => $studentId,
            'concept_title'       => $conceptTitle,
            'subject'             => $subject,
            'curriculum_topic_id' => $curriculumTopicId,
            'chapter_link'        => $chapterLink,
            'recall_prompt'       => $recallPrompt,
            'short_note'          => $shortNote,
            'interval_index'      => 0,
            'next_review_date'    => $nextDate,
            'latest_recall_result'=> null,
            'latest_reviewed_at'  => null,
            'total_reviews_count' => 0,
            'is_archived'         => 0,
            'version'             => 1,
            'created_at'          => $nowMysql,
            'updated_at'          => $nowMysql,
        ];
        $insertFormats = ['%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s'];

        if ($hasEnhanced) {
            $insertData['card_type'] = $cardType;
            $insertData['source_key'] = $sourceKey !== '' ? $sourceKey : null;
            $insertData['ease_factor'] = self::DEFAULT_EASE_FACTOR;
            $insertData['stability_days'] = 1.00;
            $insertData['lapse_count'] = 0;
            $insertData['consecutive_recalls'] = 0;
            $insertFormats = array_merge($insertFormats, ['%s', '%s', '%f', '%f', '%d', '%d']);
        }

        $res = $this->db->insert(
            $table,
            $insertData,
            $insertFormats
        );

        if ($res === false) {
            throw new Exception("Failed to insert review item: " . ($this->db->last_error ?: 'Unknown DB error'));
        }

        return $this->getItemByUid($itemUid, $studentId);
    }

    /**
     * Update an existing Review Item with optimistic concurrency protection
     */
    public function updateItem(string $itemUid, int $studentId, array $data, int $expectedVersion): array {
        $existing = $this->getItemByUid($itemUid, $studentId);
        if (!$existing) {
            throw new Exception("Review item not found or unauthorized.");
        }

        $currentVersion = (int) $existing['version'];
        if ($currentVersion !== $expectedVersion) {
            return [
                'success'          => false,
                'conflict'         => true,
                'code'             => 409,
                'message'          => "Conflict: Review item was modified by another action. Your unsaved edits have been preserved.",
                'current_version'  => $currentVersion,
                'expected_version' => $expectedVersion,
                'current_item'     => $existing,
                'unsaved_data'     => $data
            ];
        }

        $conceptTitle = isset($data['concept_title']) ? trim(sanitize_text_field($data['concept_title'])) : $existing['concept_title'];
        $subject = isset($data['subject']) ? trim(sanitize_text_field($data['subject'])) : $existing['subject'];
        $chapterLink = isset($data['chapter_link']) ? trim(sanitize_text_field($data['chapter_link'])) : $existing['chapter_link'];
        $recallPrompt = isset($data['recall_prompt']) ? trim(sanitize_textarea_field($data['recall_prompt'])) : $existing['recall_prompt'];
        $shortNote = isset($data['short_note']) ? trim(sanitize_textarea_field($data['short_note'])) : $existing['short_note'];
        
        $nextDate = $existing['next_review_date'];
        if (!empty($data['next_review_date'])) {
            $candidate = trim(sanitize_text_field($data['next_review_date']));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate)) {
                $nextDate = $candidate;
            }
        }

        $table = $this->getTableName();
        $nowMysql = current_time('mysql');
        $newVersion = $currentVersion + 1;

        $updRes = $this->db->update(
            $table,
            [
                'concept_title'    => $conceptTitle,
                'subject'          => $subject,
                'chapter_link'     => $chapterLink,
                'recall_prompt'    => $recallPrompt,
                'short_note'       => $shortNote,
                'next_review_date' => $nextDate,
                'version'          => $newVersion,
                'updated_at'       => $nowMysql,
            ],
            [
                'item_uid'   => $itemUid,
                'student_id' => $studentId,
                'version'    => $currentVersion
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s'],
            ['%s', '%d', '%d']
        );

        if ($updRes === false || $updRes === 0) {
            // Concurrent race condition during update
            $fresh = $this->getItemByUid($itemUid, $studentId);
            return [
                'success'          => false,
                'conflict'         => true,
                'code'             => 409,
                'message'          => "Conflict: Review item was modified by another action. Your unsaved edits have been preserved.",
                'current_version'  => (int) ($fresh['version'] ?? 0),
                'expected_version' => $expectedVersion,
                'current_item'     => $fresh,
                'unsaved_data'     => $data
            ];
        }

        return [
            'success' => true,
            'item'    => $this->getItemByUid($itemUid, $studentId)
        ];
    }

    /**
     * Archive or unarchive a Review Item
     */
    public function archiveItem(string $itemUid, int $studentId, bool $isArchived): bool {
        $table = $this->getTableName();
        $res = $this->db->update(
            $table,
            [
                'is_archived' => $isArchived ? 1 : 0,
                'updated_at'  => current_time('mysql')
            ],
            ['item_uid' => $itemUid, 'student_id' => $studentId],
            ['%d', '%s'],
            ['%s', '%d']
        );
        return $res !== false;
    }

    /**
     * Record a student-reported active recall review attempt.
     * Enforces:
     * - Idempotency via unique submission_id
     * - Transparent scheduling default: [1, 3, 7, 14, 30] calendar days
     * - Student override of next date before saving
     * - Transactional atomicity: history snapshot and item schedule update committed together
     * - Zero mastery/rank/XP inflation
     */
    public function recordReview(
        string $submissionId,
        string $itemUid,
        int $studentId,
        string $recallResult,
        ?string $customNextDate = null
    ): array {
        $allowedOutcomes = ['could_not_recall', 'partly_recalled', 'recalled_independently'];
        if (!in_array($recallResult, $allowedOutcomes, true)) {
            throw new \InvalidArgumentException("Invalid recall result: {$recallResult}");
        }

        $submissionId = trim(sanitize_text_field($submissionId));
        if (empty($submissionId)) {
            throw new \InvalidArgumentException("Missing required unique submission_id.");
        }

        $itemUid = trim(sanitize_text_field($itemUid));
        if (empty($itemUid)) {
            throw new \InvalidArgumentException("Missing required item_uid.");
        }

        $studentId = (int) $studentId;
        if ($studentId <= 0) {
            throw new \InvalidArgumentException("Invalid student_id.");
        }

        $historyTable = $this->db->prefix . 'cnm_review_history';
        $itemsTable = $this->getTableName();

        // 1. Validate that the requested item exists and belongs to the target student BEFORE checking history
        $currentItem = $this->getItemByUid($itemUid, $studentId);
        if (!$currentItem) {
            throw new Exception("Review item not found or does not belong to student.", 403);
        }

        // 2. Initial Idempotency Check: check if submission_id exists
        $existingHistory = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$historyTable} WHERE submission_id = %s LIMIT 1",
            $submissionId
        ), ARRAY_A);

        if ($existingHistory) {
            // Check ownership and item identity before returning any existing submission history!
            // A submission ID associated with another student or item must return a conflict/denial without exposing that history.
            if ((int) $existingHistory['student_id'] !== $studentId || $existingHistory['item_uid'] !== $itemUid) {
                throw new Exception("Submission ID conflict: This submission ID is already associated with another student or item.", 409);
            }

            // Reusing a submission ID with materially different input must not silently succeed!
            $candidateDate = !empty($customNextDate) ? trim(sanitize_text_field($customNextDate)) : null;
            $expectedDefaultDate = (new DateTimeImmutable($existingHistory['actual_review_date'], $this->getTimezone()))
                ->modify("+{$existingHistory['interval_days']} days")->format('Y-m-d');
            $incomingRequestedDate = !empty($candidateDate) ? $candidateDate : $expectedDefaultDate;

            if ($existingHistory['recall_result'] !== $recallResult || 
                $existingHistory['scheduled_next_date'] !== $incomingRequestedDate) {
                throw new Exception("Submission ID conflict: Reusing submission ID with materially different input is not permitted.", 409);
            }

            // Identical retry: return the original result without changing the schedule or creating history again
            return [
                'success'               => true,
                'duplicate_submission'  => true,
                'recovery_path'         => 'initial_idempotency_lookup',
                'message'               => 'Review attempt was already recorded (idempotent submission).',
                'history'               => $existingHistory,
                'item'                  => $currentItem,
                'next_review_date'      => $existingHistory['scheduled_next_date'],
                'interval_days'         => (int) $existingHistory['interval_days'],
                'interval_index'        => (int) $existingHistory['interval_index'],
            ];
        }

        $tz = $this->getTimezone();
        $nowKolkata = new DateTimeImmutable('now', $tz);
        $todayStr = $nowKolkata->format('Y-m-d');
        $nowMysql = current_time('mysql');

        // Start Transaction
        $resStart = $this->db->query('START TRANSACTION');
        if ($resStart === false || !empty($this->db->last_error)) {
            throw new Exception("Failed to start transaction: " . $this->db->last_error);
        }

        try {
            // Lock the item row for update
            $item = $this->db->get_row($this->db->prepare(
                "SELECT * FROM {$itemsTable} WHERE item_uid = %s AND student_id = %d FOR UPDATE",
                $itemUid,
                $studentId
            ), ARRAY_A);

            if (!$item) {
                throw new Exception("Review item not found or unauthorized.", 403);
            }

            // Fetch prior review outcomes chronologically for deterministic SM-2/FSRS adaptive state
            $priorOutcomes = $this->db->get_col($this->db->prepare(
                "SELECT recall_result FROM {$historyTable} WHERE item_uid = %s AND student_id = %d ORDER BY id ASC",
                $itemUid,
                $studentId
            ));
            $priorOutcomes = is_array($priorOutcomes) ? array_map('strval', $priorOutcomes) : [];

            $daysToExam = $this->getDaysUntilTargetExam($studentId, $nowKolkata);
            $adaptive   = self::computeAdaptiveSchedule($priorOutcomes, $recallResult, $daysToExam);

            $newIndex     = (int) $adaptive['interval_index'];
            $intervalDays = (int) $adaptive['interval_days'];

            // Proposed next date = actual local review date + adaptive interval
            $proposedNextDate = $nowKolkata->modify("+{$intervalDays} days")->format('Y-m-d');

            // Allow the student to override the proposed next date before saving
            $scheduledNextDate = $proposedNextDate;
            if (!empty($customNextDate)) {
                $candidate = trim(sanitize_text_field($customNextDate));
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate) && $candidate >= $todayStr) {
                    $scheduledNextDate = $candidate;
                }
            }

            // Insert into Review History (protected by UNIQUE KEY on submission_id)
            $historyInsert = [
                'submission_id'       => $submissionId,
                'item_uid'            => $itemUid,
                'student_id'          => $studentId,
                'recall_result'       => $recallResult,
                'interval_index'      => $newIndex,
                'interval_days'       => $intervalDays,
                'scheduled_next_date' => $scheduledNextDate,
                'actual_review_date'  => $todayStr,
                'reviewed_at'         => $nowMysql,
                'created_at'          => $nowMysql,
            ];

            $histRes = $this->db->insert(
                $historyTable,
                $historyInsert,
                ['%s', '%s', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s']
            );

            if ($histRes === false) {
                // If insertion failed due to duplicate submission_id in a concurrent race:
                if ($this->db->last_error && strpos(strtolower($this->db->last_error), 'duplicate') !== false) {
                    $this->db->query('ROLLBACK');
                    $existingHistory = $this->db->get_row($this->db->prepare(
                        "SELECT * FROM {$historyTable} WHERE submission_id = %s LIMIT 1",
                        $submissionId
                    ), ARRAY_A);

                    if ($existingHistory) {
                        // Validate ownership and item identity in race recovery path too!
                        if ((int) $existingHistory['student_id'] !== $studentId || $existingHistory['item_uid'] !== $itemUid) {
                            throw new Exception("Submission ID conflict: This submission ID is already associated with another student or item.", 409);
                        }

                        // Reusing submission ID with materially different input in race path
                        $candidateDate = !empty($customNextDate) ? trim(sanitize_text_field($customNextDate)) : null;
                        $expectedDefaultDate = (new DateTimeImmutable($existingHistory['actual_review_date'], $this->getTimezone()))
                            ->modify("+{$existingHistory['interval_days']} days")->format('Y-m-d');
                        $incomingRequestedDate = !empty($candidateDate) ? $candidateDate : $expectedDefaultDate;

                        if ($existingHistory['recall_result'] !== $recallResult || 
                            $existingHistory['scheduled_next_date'] !== $incomingRequestedDate) {
                            throw new Exception("Submission ID conflict: Reusing submission ID with materially different input is not permitted.", 409);
                        }

                        return [
                            'success'              => true,
                            'duplicate_submission' => true,
                            'recovery_path'        => 'duplicate_insert_race',
                            'message'              => 'Review attempt was already recorded (duplicate race).',
                            'history'              => $existingHistory,
                            'item'                 => $this->getItemByUid($itemUid, $studentId),
                            'next_review_date'     => $existingHistory['scheduled_next_date'],
                            'interval_days'        => (int) $existingHistory['interval_days'],
                            'interval_index'       => (int) $existingHistory['interval_index'],
                        ];
                    }
                }
                throw new Exception("Failed to insert review history snapshot: " . $this->db->last_error);
            }

            // Update Review Item
            $newVersion = ((int) $item['version']) + 1;
            $newTotalReviews = ((int) $item['total_reviews_count']) + 1;

            $itemUpdate = [
                'interval_index'       => $newIndex,
                'next_review_date'     => $scheduledNextDate,
                'latest_recall_result' => $recallResult,
                'latest_reviewed_at'   => $nowMysql,
                'total_reviews_count'  => $newTotalReviews,
                'version'              => $newVersion,
                'updated_at'           => $nowMysql,
            ];
            $itemUpdateFormats = ['%d', '%s', '%s', '%s', '%d', '%d', '%s'];

            if ($this->hasEnhancedLearningColumns()) {
                $itemUpdate['ease_factor'] = (float) ($adaptive['ease_factor'] ?? self::DEFAULT_EASE_FACTOR);
                $itemUpdate['stability_days'] = (float) ($adaptive['stability_days'] ?? 1.0);
                $itemUpdate['lapse_count'] = (int) ($adaptive['lapse_count'] ?? 0);
                $itemUpdate['consecutive_recalls'] = (int) ($adaptive['consecutive_recalls'] ?? 0);
                $itemUpdateFormats = array_merge($itemUpdateFormats, ['%f', '%f', '%d', '%d']);
            }

            $updRes = $this->db->update(
                $itemsTable,
                $itemUpdate,
                ['item_uid' => $itemUid, 'student_id' => $studentId],
                $itemUpdateFormats,
                ['%s', '%d']
            );

            if ($updRes === false) {
                throw new Exception("Failed to update review item: " . $this->db->last_error);
            }

            if (!empty($this->db->last_error)) {
                throw new Exception("Database error before commit: " . $this->db->last_error);
            }

            $resCommit = $this->db->query('COMMIT');
            if ($resCommit === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to commit review transaction: " . $this->db->last_error);
            }

            $updatedItem = $this->getItemByUid($itemUid, $studentId);

            return [
                'success'              => true,
                'duplicate_submission' => false,
                'recovery_path'        => 'none',
                'message'              => 'Recall result recorded successfully.',
                'item'                 => $updatedItem,
                'history'              => $historyInsert,
                'recall_result'        => $recallResult,
                'interval_index'       => $newIndex,
                'interval_days'        => $intervalDays,
                'next_review_date'     => $scheduledNextDate,
                'proposed_date'        => $proposedNextDate,
                'is_date_overridden'   => ($scheduledNextDate !== $proposedNextDate),
                'srs_metrics'          => $adaptive,
            ];
        } catch (Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        }
    }

    /**
     * Schedule an optional Revision Task into Weekly Power Planner.
     * Enforces:
     * - Atomic advisory lock & transaction matching planner protection
     * - Duplicate prevention: checks if review_item_uid already exists on target date
     * - Preserves existing planner commitments and revision counter
     */
    public function schedulePlannerTask(
        string $itemUid,
        int $studentId,
        string $date,
        string $slot,
        int $duration,
        ?string $notes = null,
        ?string $clientTaskId = null
    ): array {
        $item = $this->getItemByUid($itemUid, $studentId);
        if (!$item) {
            throw new Exception("Review item not found.");
        }

        $date = trim(sanitize_text_field($date));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new \InvalidArgumentException("Invalid date format: {$date}");
        }

        $slot = trim(sanitize_text_field($slot));
        $validSlots = ['Morning', 'Late Morning', 'Afternoon', 'Evening', 'Night'];
        if (!in_array($slot, $validSlots, true)) {
            $slot = 'Morning';
        }

        $duration = max(15, min(240, (int) $duration));

        $tz = $this->getTimezone();
        $dateObj = new DateTimeImmutable($date, $tz);
        $dayName = $dateObj->format('l');

        $repo = cnm_app(UniversalToolRepository::class);

        // Advisory Lock
        $lockName = "cnm_planner_lock_{$studentId}";
        $lockAcquired = false;
        $lockRes = $this->db->get_var($this->db->prepare("SELECT GET_LOCK(%s, 5)", $lockName));
        if ((int)$lockRes !== 1) {
            return [
                'success' => false,
                'busy'    => true,
                'code'    => 409,
                'message' => 'Planner is currently busy. Please retry.'
            ];
        }
        $lockAcquired = true;

        try {
            $resStart = $this->db->query('START TRANSACTION');
            if ($resStart === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to start database transaction: " . $this->db->last_error);
            }

            // Fetch current power_planner state
            $pState = $repo->getCurrentState($studentId, 'power_planner', 'default');
            $pData = ($pState && isset($pState->data_decoded) && is_array($pState->data_decoded))
                ? $pState->data_decoded
                : ['planner' => [], 'revision' => 0];

            if (!isset($pData['planner']) || !is_array($pData['planner'])) {
                $pData['planner'] = [];
            }
            if (!isset($pData['planner'][$date])) {
                $pData['planner'][$date] = ['day' => $dayName, 'blocks' => []];
            }
            if (!isset($pData['planner'][$date]['blocks']) || !is_array($pData['planner'][$date]['blocks'])) {
                $pData['planner'][$date]['blocks'] = [];
            }

            // Duplicate Prevention: Check if task linked to this item on this date already exists!
            foreach ($pData['planner'][$date]['blocks'] as $existingBlock) {
                if (($existingBlock['review_item_uid'] ?? '') === $itemUid) {
                    $this->db->query('ROLLBACK');
                    return [
                        'success'   => false,
                        'code'      => 409,
                        'duplicate' => true,
                        'message'   => "A revision task for '{$item['concept_title']}' is already scheduled on {$date}.",
                        'task'      => $existingBlock,
                        'date'      => $date
                    ];
                }
            }

            $taskId = $clientTaskId ?: ('blk_rev_' . substr(md5($itemUid . $date), 0, 10));
            $defaultNotes = "Active recall review: {$item['concept_title']}" .
                (!empty($item['recall_prompt']) ? " — Prompt: {$item['recall_prompt']}" : "");
            $finalNotes = $notes !== null ? trim(sanitize_textarea_field($notes)) : $defaultNotes;

            $newTask = [
                'id'              => $taskId,
                'day'             => $dayName,
                'slot'            => $slot,
                'subject'         => $item['subject'],
                'chapter'         => !empty($item['chapter_link']) ? $item['chapter_link'] : $item['concept_title'],
                'task_type'       => 'Revision',
                'duration'        => $duration,
                'priority'        => 'Medium',
                'status'          => 'Not Started',
                'is_completed'    => false,
                'notes'           => $finalNotes,
                'review_item_uid' => $itemUid,
                'is_review_task'  => true,
            ];

            $pData['planner'][$date]['blocks'][] = $newTask;

            $currentRev = (int) ($pData['revision'] ?? 0);
            $nextRev = $currentRev + 1;
            $pData['revision'] = $nextRev;
            $pData['updated_at'] = current_time('mysql');

            // Save state
            $repo->saveState(
                $studentId,
                'power_planner',
                'default',
                $pData,
                'active',
                0.0,
                [
                    'expected_revision' => $currentRev,
                    'in_transaction'    => true
                ]
            );

            if (!empty($this->db->last_error)) {
                throw new Exception("Database error before commit: " . $this->db->last_error);
            }

            $resCommit = $this->db->query('COMMIT');
            if ($resCommit === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to commit transaction: " . $this->db->last_error);
            }

            return [
                'success'  => true,
                'message'  => "Revision task scheduled in Power Planner for {$date} ({$slot}).",
                'task'     => $newTask,
                'date'     => $date,
                'revision' => $nextRev
            ];
        } catch (Throwable $e) {
            $this->db->query('ROLLBACK');
            throw $e;
        } finally {
            if ($lockAcquired) {
                $this->db->get_var($this->db->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Get review history for an item
     */
    public function getReviewHistoryForItem(string $itemUid, int $studentId): array {
        $historyTable = $this->db->prefix . 'cnm_review_history';
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT * FROM {$historyTable} WHERE item_uid = %s AND student_id = %d ORDER BY reviewed_at DESC",
            $itemUid,
            $studentId
        ), ARRAY_A);
        return $rows ?: [];
    }

    /**
     * Idempotently auto-queue a missed question or concept into the student's
     * active-recall flashcard deck (due today by default).
     */
    public function autoQueueMistakeFlashcard(int $studentId, array $data): array {
        if ($studentId <= 0) {
            throw new \InvalidArgumentException('Valid student ID is required.');
        }

        $todayStr = (new DateTimeImmutable('now', $this->getTimezone()))->format('Y-m-d');
        $payload = array_merge([
            'card_type'        => 'mistake_flashcard',
            'next_review_date' => $todayStr,
        ], $data);

        return $this->createItem($studentId, $payload);
    }

    /**
     * Return an honest active-recall flashcard deck summary and due queue for a student.
     */
    public function getFlashcardDeckSummary(int $studentId): array {
        $queue = $this->getItemsForStudent($studentId, false);
        $dueCards = array_merge($queue['overdue'], $queue['today']);
        $allActive = array_merge($dueCards, $queue['upcoming'], $queue['future']);

        $flashcardCount = 0;
        $mistakeCardsCount = 0;
        $masteredCount = 0;

        foreach ($allActive as &$card) {
            $cardType = (string) ($card['card_type'] ?? 'revision');
            if ($cardType === 'flashcard') {
                $flashcardCount++;
            } elseif ($cardType === 'mistake_flashcard') {
                $mistakeCardsCount++;
            }
            $consecutive = (int) ($card['consecutive_recalls'] ?? 0);
            $intervalIdx = (int) ($card['interval_index'] ?? 0);
            if ($consecutive >= 3 || $intervalIdx >= 3) {
                $masteredCount++;
            }
            $card['ease_factor'] = isset($card['ease_factor']) ? (float) $card['ease_factor'] : self::DEFAULT_EASE_FACTOR;
            $card['stability_days'] = isset($card['stability_days']) ? (float) $card['stability_days'] : 1.0;
            $card['lapse_count'] = (int) ($card['lapse_count'] ?? 0);
            $card['consecutive_recalls'] = $consecutive;
        }
        unset($card);

        return [
            'due_cards'     => $dueCards,
            'all_cards'     => $allActive,
            'upcoming'      => $queue['upcoming'],
            'future'        => $queue['future'],
            'counts'        => [
                'due_now'            => count($dueCards),
                'overdue'            => (int) ($queue['counts']['overdue'] ?? 0),
                'due_today'          => (int) ($queue['counts']['today'] ?? 0),
                'upcoming_7d'        => (int) ($queue['counts']['upcoming'] ?? 0),
                'total_active'       => count($allActive),
                'flashcards'         => $flashcardCount,
                'mistake_flashcards' => $mistakeCardsCount,
                'mastered'           => $masteredCount,
            ],
            'today_date'    => $queue['today_date'],
            'timezone'      => $queue['timezone'],
        ];
    }
}
