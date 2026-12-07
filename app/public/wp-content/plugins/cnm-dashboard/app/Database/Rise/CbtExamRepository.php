<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Rise;

use InvalidArgumentException;
use RuntimeException;
use wpdb;

/**
 * DB-backed NTA CBT Exam Engine Repository.
 *
 * Manages:
 *  - `wp_cnm_cbt_questions`
 *  - `wp_cnm_cbt_tests`
 *  - `wp_cnm_cbt_test_questions`
 *  - `wp_cnm_cbt_attempts`
 *  - `wp_cnm_cbt_responses`
 *
 * Includes idempotent starter question bank & blueprint seeding (`ensureStarterBankSeeded()`)
 * with balanced answer keys across A/B/C/D, numerical value items, JEE Advanced multi-correct
 * items, and NEET assertion-reason items.
 */
class CbtExamRepository
{
    public const STATE_NOT_VISITED         = 'not_visited';
    public const STATE_NOT_ANSWERED        = 'not_answered';
    public const STATE_ANSWERED            = 'answered';
    public const STATE_MARKED_REVIEW       = 'marked_review';
    public const STATE_ANSWERED_AND_MARKED = 'answered_and_marked';

    public const VALID_NTA_STATES = [
        self::STATE_NOT_VISITED,
        self::STATE_NOT_ANSWERED,
        self::STATE_ANSWERED,
        self::STATE_MARKED_REVIEW,
        self::STATE_ANSWERED_AND_MARKED,
    ];

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED   = 'submitted';
    public const STATUS_ABANDONED   = 'abandoned';

    protected wpdb $wpdb;
    protected string $questionsTable;
    protected string $testsTable;
    protected string $testQuestionsTable;
    protected string $attemptsTable;
    protected string $responsesTable;

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb               = $wpdb ?? $GLOBALS['wpdb'];
        $this->questionsTable     = $this->wpdb->prefix . 'cnm_cbt_questions';
        $this->testsTable         = $this->wpdb->prefix . 'cnm_cbt_tests';
        $this->testQuestionsTable = $this->wpdb->prefix . 'cnm_cbt_test_questions';
        $this->attemptsTable      = $this->wpdb->prefix . 'cnm_cbt_attempts';
        $this->responsesTable     = $this->wpdb->prefix . 'cnm_cbt_responses';
    }

    public function isSchemaInstalled(): bool
    {
        $tables = [
            $this->questionsTable,
            $this->testsTable,
            $this->testQuestionsTable,
            $this->attemptsTable,
            $this->responsesTable,
        ];
        foreach ($tables as $t) {
            if ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $t)) !== $t) {
                return false;
            }
        }
        return true;
    }

    public function assertSchema(): void
    {
        if (!$this->isSchemaInstalled()) {
            throw new RuntimeException('CBT exam engine is unavailable: schema 8.29.0 is not installed.', 503);
        }
    }

    /**
     * Idempotently seed the starter NTA-pattern question bank and 3 canonical mock test blueprints:
     *  1. JEE Main 2026 Full-Pattern Mock (Physics/Chemistry/Mathematics · Section A MCQ + Section B Numerical)
     *  2. JEE Advanced 2026 Multi-Correct & Numerical Sprint (+4/+3/+2/+1/-2 partial marking)
     *  3. NEET UG 2026 Full-Pattern Mock (Physics/Chemistry/Biology + Assertion-Reason)
     *
     * @return array{questions_inserted:int, tests_inserted:int, mappings_inserted:int}
     */
    public function ensureStarterBankSeeded(): array
    {
        $this->assertSchema();

        $questionsInserted = 0;
        $testsInserted     = 0;
        $mappingsInserted  = 0;

        $starterQuestions = $this->getStarterQuestionsBlueprint();
        $uidToId = [];

        foreach ($starterQuestions as $q) {
            $existingId = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$this->questionsTable} WHERE question_uid = %s LIMIT 1",
                $q['question_uid']
            ));

            if ($existingId) {
                $uidToId[$q['question_uid']] = (int) $existingId;
                continue;
            }

            $inserted = $this->wpdb->insert(
                $this->questionsTable,
                [
                    'question_uid'        => $q['question_uid'],
                    'exam_stream'         => $q['exam_stream'],
                    'subject'             => $q['subject'],
                    'chapter_key'         => $q['chapter_key'],
                    'question_type'       => $q['question_type'],
                    'section_code'        => $q['section_code'],
                    'difficulty'          => $q['difficulty'],
                    'pyq_year'            => $q['pyq_year'],
                    'stem_en'             => $q['stem_en'],
                    'stem_hi'             => $q['stem_hi'],
                    'options_json'        => $q['options'] !== null ? wp_json_encode($q['options']) : null,
                    'correct_answer_json' => wp_json_encode($q['correct_answer']),
                    'solution_en'         => $q['solution_en'],
                    'solution_hi'         => $q['solution_hi'],
                    'diagram_url'         => $q['diagram_url'] ?? null,
                    'marks_correct'       => $q['marks_correct'],
                    'marks_negative'      => $q['marks_negative'],
                    'partial_marking'     => $q['partial_marking'],
                    'is_published'        => 1,
                ],
                [
                    '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d',
                    '%s', '%s', '%s', '%s', '%s', '%s', '%s',
                    '%f', '%f', '%d', '%d',
                ]
            );

            if ($inserted !== false) {
                $uidToId[$q['question_uid']] = (int) $this->wpdb->insert_id;
                $questionsInserted++;
            }
        }

        $starterTests = $this->getStarterTestsBlueprint();
        foreach ($starterTests as $t) {
            $existingTestId = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$this->testsTable} WHERE test_slug = %s LIMIT 1",
                $t['test_slug']
            ));

            if ($existingTestId) {
                $testId = (int) $existingTestId;
            } else {
                $ok = $this->wpdb->insert(
                    $this->testsTable,
                    [
                        'test_slug'           => $t['test_slug'],
                        'title'               => $t['title'],
                        'exam_stream'         => $t['exam_stream'],
                        'blueprint_type'      => $t['blueprint_type'],
                        'duration_minutes'    => $t['duration_minutes'],
                        'total_questions'     => count($t['question_uids']),
                        'max_marks'           => $t['max_marks'],
                        'subject_order_json'  => wp_json_encode($t['subject_order']),
                        'marking_scheme_json' => wp_json_encode($t['marking_scheme']),
                        'is_published'        => 1,
                    ],
                    ['%s', '%s', '%s', '%s', '%d', '%d', '%f', '%s', '%s', '%d']
                );
                if ($ok === false) {
                    continue;
                }
                $testId = (int) $this->wpdb->insert_id;
                $testsInserted++;
            }

            // Ensure test-question mappings exist idempotently
            $qMetaByUid = [];
            foreach ($starterQuestions as $sq) {
                $qMetaByUid[$sq['question_uid']] = $sq;
            }

            $order = 1;
            foreach ($t['question_uids'] as $qUid) {
                $questionId = $uidToId[$qUid] ?? 0;
                if ($questionId <= 0) {
                    continue;
                }
                $existsMap = $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT id FROM {$this->testQuestionsTable} WHERE test_id = %d AND question_order = %d LIMIT 1",
                    $testId,
                    $order
                ));
                if (!$existsMap) {
                    $meta = $qMetaByUid[$qUid];
                    $insMap = $this->wpdb->insert(
                        $this->testQuestionsTable,
                        [
                            'test_id'        => $testId,
                            'question_id'    => $questionId,
                            'subject'        => $meta['subject'],
                            'section_code'   => $meta['section_code'],
                            'question_order' => $order,
                        ],
                        ['%d', '%d', '%s', '%s', '%d']
                    );
                    if ($insMap !== false) {
                        $mappingsInserted++;
                    }
                }
                $order++;
            }
        }

        return [
            'questions_inserted' => $questionsInserted,
            'tests_inserted'     => $testsInserted,
            'mappings_inserted'  => $mappingsInserted,
        ];
    }

    /**
     * List all published CBT mock tests, optionally filtered by exam_stream.
     */
    public function listPublishedTests(?string $examStream = null): array
    {
        $this->assertSchema();
        if ($examStream !== null && $examStream !== '') {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT * FROM {$this->testsTable} WHERE is_published = 1 AND exam_stream = %s ORDER BY id ASC",
                strtoupper(trim($examStream))
            ), ARRAY_A);
        } else {
            $rows = $this->wpdb->get_results(
                "SELECT * FROM {$this->testsTable} WHERE is_published = 1 ORDER BY id ASC",
                ARRAY_A
            );
        }

        return array_map([$this, 'hydrateTestRow'], is_array($rows) ? $rows : []);
    }

    public function getTestById(int $testId): ?array
    {
        $this->assertSchema();
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->testsTable} WHERE id = %d LIMIT 1",
            $testId
        ), ARRAY_A);
        return $row ? $this->hydrateTestRow($row) : null;
    }

    public function getTestBySlug(string $slug): ?array
    {
        $this->assertSchema();
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->testsTable} WHERE test_slug = %s LIMIT 1",
            $slug
        ), ARRAY_A);
        return $row ? $this->hydrateTestRow($row) : null;
    }

    /**
     * Fetch ordered questions for a test.
     */
    public function getTestQuestions(int $testId): array
    {
        $this->assertSchema();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT tq.question_order, tq.section_code AS mapped_section_code, tq.subject AS mapped_subject, q.*
             FROM {$this->testQuestionsTable} tq
             INNER JOIN {$this->questionsTable} q ON q.id = tq.question_id
             WHERE tq.test_id = %d
             ORDER BY tq.question_order ASC",
            $testId
        ), ARRAY_A);

        if (!is_array($rows)) {
            return [];
        }

        return array_map(static function (array $r): array {
            $r['id']             = (int) $r['id'];
            $r['question_order'] = (int) $r['question_order'];
            $r['pyq_year']       = $r['pyq_year'] !== null ? (int) $r['pyq_year'] : null;
            $r['marks_correct']  = (float) $r['marks_correct'];
            $r['marks_negative'] = (float) $r['marks_negative'];
            $r['partial_marking'] = (int) $r['partial_marking'];
            $r['options']        = !empty($r['options_json']) ? (json_decode((string) $r['options_json'], true) ?: []) : [];
            $r['correct_answer'] = json_decode((string) $r['correct_answer_json'], true);
            $r['subject']        = (string) ($r['mapped_subject'] ?: $r['subject']);
            $r['section_code']   = (string) ($r['mapped_section_code'] ?: $r['section_code']);
            return $r;
        }, $rows);
    }

    /**
     * Create a new CBT attempt and initialize all question response rows as `not_visited`.
     */
    public function createAttempt(int $testId, int $studentId, float $maxMarks, array $questionIds): array
    {
        $this->assertSchema();
        $uid = 'cbt_' . substr(hash('sha256', $studentId . '|' . $testId . '|' . microtime(true) . '|' . wp_generate_uuid4()), 0, 28);
        $nowUtc = gmdate('Y-m-d H:i:s');

        $ok = $this->wpdb->insert(
            $this->attemptsTable,
            [
                'attempt_uid'            => $uid,
                'test_id'                => $testId,
                'student_id'             => $studentId,
                'status'                 => self::STATUS_IN_PROGRESS,
                'started_at'             => $nowUtc,
                'submitted_at'           => null,
                'elapsed_seconds'        => 0,
                'total_marks'            => 0.00,
                'max_marks'              => $maxMarks,
                'accuracy_pct'           => 0.00,
                'estimated_percentile'   => null,
                'subject_breakdown_json' => null,
            ],
            ['%s', '%d', '%d', '%s', '%s', '%s', '%d', '%f', '%f', '%f', '%f', '%s']
        );

        if ($ok === false) {
            throw new RuntimeException('Failed to create CBT attempt: ' . ($this->wpdb->last_error ?: 'DB error'), 500);
        }

        $attemptId = (int) $this->wpdb->insert_id;

        foreach ($questionIds as $idx => $qid) {
            $initialState = ($idx === 0) ? self::STATE_NOT_ANSWERED : self::STATE_NOT_VISITED;
            $this->wpdb->insert(
                $this->responsesTable,
                [
                    'attempt_id'         => $attemptId,
                    'question_id'        => (int) $qid,
                    'nta_state'          => $initialState,
                    'response_json'      => null,
                    'time_spent_seconds' => 0,
                    'is_correct'         => null,
                    'marks_awarded'      => 0.00,
                ],
                ['%d', '%d', '%s', '%s', '%d', '%d', '%f']
            );
        }

        return $this->getAttemptById($attemptId);
    }

    public function getAttemptById(int $attemptId): ?array
    {
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->attemptsTable} WHERE id = %d LIMIT 1",
            $attemptId
        ), ARRAY_A);
        return $row ? $this->hydrateAttemptRow($row) : null;
    }

    public function getAttemptByUid(string $attemptUid, ?int $studentId = null): ?array
    {
        $this->assertSchema();
        if ($studentId !== null) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->attemptsTable} WHERE attempt_uid = %s AND student_id = %d LIMIT 1",
                $attemptUid,
                $studentId
            ), ARRAY_A);
        } else {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->attemptsTable} WHERE attempt_uid = %s LIMIT 1",
                $attemptUid
            ), ARRAY_A);
        }
        return $row ? $this->hydrateAttemptRow($row) : null;
    }

    public function findActiveAttemptForStudent(int $studentId, ?int $testId = null): ?array
    {
        $this->assertSchema();
        if ($testId !== null && $testId > 0) {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->attemptsTable} WHERE student_id = %d AND test_id = %d AND status = %s ORDER BY id DESC LIMIT 1",
                $studentId,
                $testId,
                self::STATUS_IN_PROGRESS
            ), ARRAY_A);
        } else {
            $row = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$this->attemptsTable} WHERE student_id = %d AND status = %s ORDER BY id DESC LIMIT 1",
                $studentId,
                self::STATUS_IN_PROGRESS
            ), ARRAY_A);
        }
        return $row ? $this->hydrateAttemptRow($row) : null;
    }

    public function listAttemptsForStudent(int $studentId, int $limit = 20): array
    {
        $this->assertSchema();
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT a.*, t.title AS test_title, t.test_slug, t.exam_stream, t.blueprint_type, t.duration_minutes
             FROM {$this->attemptsTable} a
             LEFT JOIN {$this->testsTable} t ON t.id = a.test_id
             WHERE a.student_id = %d
             ORDER BY a.id DESC
             LIMIT %d",
            $studentId,
            $limit
        ), ARRAY_A);

        return array_map([$this, 'hydrateAttemptRow'], is_array($rows) ? $rows : []);
    }

    /**
     * Fetch all responses for an attempt, keyed by question_id.
     */
    public function getResponsesForAttempt(int $attemptId): array
    {
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT * FROM {$this->responsesTable} WHERE attempt_id = %d ORDER BY id ASC",
            $attemptId
        ), ARRAY_A);

        $map = [];
        if (is_array($rows)) {
            foreach ($rows as $r) {
                $qid = (int) $r['question_id'];
                $r['id']                 = (int) $r['id'];
                $r['attempt_id']         = (int) $r['attempt_id'];
                $r['question_id']        = $qid;
                $r['time_spent_seconds'] = (int) $r['time_spent_seconds'];
                $r['is_correct']         = $r['is_correct'] !== null ? (int) $r['is_correct'] : null;
                $r['marks_awarded']      = (float) $r['marks_awarded'];
                $r['response']           = !empty($r['response_json']) ? json_decode((string) $r['response_json'], true) : null;
                $map[$qid]               = $r;
            }
        }
        return $map;
    }

    /**
     * Upsert a student's question response and 5-state NTA palette state.
     */
    public function upsertResponse(
        int $attemptId,
        int $questionId,
        string $ntaState,
        mixed $responsePayload,
        int $timeSpentDeltaSeconds = 0
    ): array {
        if (!in_array($ntaState, self::VALID_NTA_STATES, true)) {
            throw new InvalidArgumentException("Invalid NTA palette state: {$ntaState}");
        }

        $existing = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->responsesTable} WHERE attempt_id = %d AND question_id = %d LIMIT 1",
            $attemptId,
            $questionId
        ), ARRAY_A);

        $responseJson = $responsePayload !== null ? wp_json_encode($responsePayload) : null;
        $delta = max(0, min(3600, $timeSpentDeltaSeconds));

        if ($existing) {
            $newTime = (int) $existing['time_spent_seconds'] + $delta;
            $this->wpdb->update(
                $this->responsesTable,
                [
                    'nta_state'          => $ntaState,
                    'response_json'      => $responseJson,
                    'time_spent_seconds' => $newTime,
                ],
                ['id' => (int) $existing['id']],
                ['%s', '%s', '%d'],
                ['%d']
            );
        } else {
            $this->wpdb->insert(
                $this->responsesTable,
                [
                    'attempt_id'         => $attemptId,
                    'question_id'        => $questionId,
                    'nta_state'          => $ntaState,
                    'response_json'      => $responseJson,
                    'time_spent_seconds' => $delta,
                    'is_correct'         => null,
                    'marks_awarded'      => 0.00,
                ],
                ['%d', '%d', '%s', '%s', '%d', '%d', '%f']
            );
        }

        $fresh = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT * FROM {$this->responsesTable} WHERE attempt_id = %d AND question_id = %d LIMIT 1",
            $attemptId,
            $questionId
        ), ARRAY_A);
        if ($fresh) {
            $fresh['response'] = !empty($fresh['response_json']) ? json_decode((string) $fresh['response_json'], true) : null;
        }
        return $fresh ?: [];
    }

    /**
     * Persist graded response marks and seal the CBT attempt.
     */
    public function finalizeAttempt(
        int $attemptId,
        array $gradedResponses,
        array $totals
    ): array {
        foreach ($gradedResponses as $qid => $grade) {
            $this->wpdb->update(
                $this->responsesTable,
                [
                    'is_correct'    => $grade['is_correct'],
                    'marks_awarded' => (float) $grade['marks_awarded'],
                ],
                [
                    'attempt_id'  => $attemptId,
                    'question_id' => (int) $qid,
                ],
                ['%d', '%f'],
                ['%d', '%d']
            );
        }

        $nowUtc = gmdate('Y-m-d H:i:s');
        $this->wpdb->update(
            $this->attemptsTable,
            [
                'status'                 => self::STATUS_SUBMITTED,
                'submitted_at'           => $nowUtc,
                'elapsed_seconds'        => (int) ($totals['elapsed_seconds'] ?? 0),
                'total_marks'            => (float) ($totals['total_marks'] ?? 0.0),
                'max_marks'              => (float) ($totals['max_marks'] ?? 0.0),
                'accuracy_pct'           => (float) ($totals['accuracy_pct'] ?? 0.0),
                'estimated_percentile'   => (float) ($totals['estimated_percentile'] ?? 0.0),
                'subject_breakdown_json' => wp_json_encode($totals['subject_breakdown'] ?? []),
            ],
            ['id' => $attemptId],
            ['%s', '%s', '%d', '%f', '%f', '%f', '%f', '%s'],
            ['%d']
        );

        return $this->getAttemptById($attemptId);
    }

    /**
     * Return all submitted total_marks for a given test (used for cohort percentile blending when >= 10).
     *
     * @return array<int, float>
     */
    public function getSubmittedScoresForTest(int $testId): array
    {
        $this->assertSchema();
        $cols = $this->wpdb->get_col($this->wpdb->prepare(
            "SELECT total_marks FROM {$this->attemptsTable} WHERE test_id = %d AND status = %s",
            $testId,
            self::STATUS_SUBMITTED
        ));
        if (!is_array($cols)) {
            return [];
        }
        return array_map('floatval', $cols);
    }

    /**
     * Get per-chapter CBT accuracy map for a student (used by ChapterPriorityEngine).
     *
     * @return array<string, array{attempted:int, correct:int, accuracy_pct:float}>
     */
    public function getChapterAccuracyForStudent(int $studentId): array
    {
        if (!$this->isSchemaInstalled()) {
            return [];
        }
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT q.chapter_key,
                    COUNT(*) AS attempted_cnt,
                    SUM(CASE WHEN r.is_correct = 1 THEN 1 ELSE 0 END) AS correct_cnt
             FROM {$this->responsesTable} r
             INNER JOIN {$this->attemptsTable} a ON a.id = r.attempt_id
             INNER JOIN {$this->questionsTable} q ON q.id = r.question_id
             WHERE a.student_id = %d
               AND a.status = %s
               AND r.nta_state IN (%s, %s)
             GROUP BY q.chapter_key",
            $studentId,
            self::STATUS_SUBMITTED,
            self::STATE_ANSWERED,
            self::STATE_ANSWERED_AND_MARKED
        ), ARRAY_A);

        $out = [];
        if (is_array($rows)) {
            foreach ($rows as $row) {
                $att = (int) $row['attempted_cnt'];
                $cor = (int) $row['correct_cnt'];
                if ($att > 0) {
                    $out[(string) $row['chapter_key']] = [
                        'attempted'    => $att,
                        'correct'      => $cor,
                        'accuracy_pct' => round(($cor / $att) * 100.0, 1),
                    ];
                }
            }
        }
        return $out;
    }

    protected function hydrateTestRow(array $row): array
    {
        $row['id']               = (int) $row['id'];
        $row['duration_minutes'] = (int) $row['duration_minutes'];
        $row['total_questions']  = (int) $row['total_questions'];
        $row['max_marks']        = (float) $row['max_marks'];
        $row['is_published']     = (int) $row['is_published'];
        $row['subject_order']    = json_decode((string) ($row['subject_order_json'] ?? '[]'), true) ?: [];
        $row['marking_scheme']   = json_decode((string) ($row['marking_scheme_json'] ?? '{}'), true) ?: [];
        return $row;
    }

    protected function hydrateAttemptRow(array $row): array
    {
        $row['id']                   = (int) $row['id'];
        $row['test_id']              = (int) $row['test_id'];
        $row['student_id']           = (int) $row['student_id'];
        $row['elapsed_seconds']      = (int) $row['elapsed_seconds'];
        $row['total_marks']          = (float) $row['total_marks'];
        $row['max_marks']            = (float) $row['max_marks'];
        $row['accuracy_pct']         = (float) $row['accuracy_pct'];
        $row['estimated_percentile'] = $row['estimated_percentile'] !== null ? (float) $row['estimated_percentile'] : null;
        $row['subject_breakdown']    = !empty($row['subject_breakdown_json'])
            ? (json_decode((string) $row['subject_breakdown_json'], true) ?: [])
            : [];
        return $row;
    }

    /**
     * Starter NTA-pattern test blueprints.
     */
    protected function getStarterTestsBlueprint(): array
    {
        return [
            [
                'test_slug'        => 'jee-main-2026-nta-mock-1',
                'title'            => 'JEE Main 2026 · NTA Full-Pattern CBT Mock #1',
                'exam_stream'      => 'JEE_MAIN',
                'blueprint_type'   => 'full_180min',
                'duration_minutes' => 180,
                'max_marks'        => 72.00,
                'subject_order'    => ['Physics', 'Chemistry', 'Mathematics'],
                'marking_scheme'   => [
                    'section_a' => ['correct' => 4.0, 'negative' => -1.0, 'unattempted' => 0.0],
                    'section_b' => ['correct' => 4.0, 'negative' => -1.0, 'unattempted' => 0.0, 'type' => 'numerical'],
                ],
                'question_uids'    => [
                    'jm26_phy_a1', 'jm26_phy_a2', 'jm26_phy_a3', 'jm26_phy_a4', 'jm26_phy_b1', 'jm26_phy_b2',
                    'jm26_che_a1', 'jm26_che_a2', 'jm26_che_a3', 'jm26_che_a4', 'jm26_che_b1', 'jm26_che_b2',
                    'jm26_mat_a1', 'jm26_mat_a2', 'jm26_mat_a3', 'jm26_mat_a4', 'jm26_mat_b1', 'jm26_mat_b2',
                ],
            ],
            [
                'test_slug'        => 'jee-adv-2026-multicorrect-sprint-1',
                'title'            => 'JEE Advanced 2026 · Multi-Correct & Numerical Sprint',
                'exam_stream'      => 'JEE_ADVANCED',
                'blueprint_type'   => 'sectional',
                'duration_minutes' => 60,
                'max_marks'        => 36.00,
                'subject_order'    => ['Physics', 'Chemistry', 'Mathematics'],
                'marking_scheme'   => [
                    'multi_correct' => ['full' => 4.0, 'partial_per_correct' => 1.0, 'negative' => -2.0, 'unattempted' => 0.0],
                    'numerical'     => ['correct' => 4.0, 'negative' => 0.0, 'unattempted' => 0.0],
                ],
                'question_uids'    => [
                    'ja26_phy_mc1', 'ja26_phy_mc2', 'ja26_phy_num1',
                    'ja26_che_mc1', 'ja26_che_mc2', 'ja26_che_num1',
                    'ja26_mat_mc1', 'ja26_mat_mc2', 'ja26_mat_num1',
                ],
            ],
            [
                'test_slug'        => 'neet-ug-2026-nta-mock-1',
                'title'            => 'NEET UG 2026 · NTA Full-Pattern CBT Mock #1',
                'exam_stream'      => 'NEET',
                'blueprint_type'   => 'full_180min',
                'duration_minutes' => 180,
                'max_marks'        => 56.00,
                'subject_order'    => ['Physics', 'Chemistry', 'Biology'],
                'marking_scheme'   => [
                    'section_a' => ['correct' => 4.0, 'negative' => -1.0, 'unattempted' => 0.0],
                ],
                'question_uids'    => [
                    'nt26_phy_1', 'nt26_phy_2', 'nt26_phy_3', 'nt26_phy_4',
                    'nt26_che_1', 'nt26_che_2', 'nt26_che_3', 'nt26_che_4',
                    'nt26_bio_1', 'nt26_bio_2', 'nt26_bio_3', 'nt26_bio_4', 'nt26_bio_ar1', 'nt26_bio_ar2',
                ],
            ],
        ];
    }

    /**
     * Scientifically verified starter questions with balanced A/B/C/D keys,
     * LaTeX expressions, numerical tolerances, JEE Adv multi-correct keys, and NEET A/R items.
     */
    protected function getStarterQuestionsBlueprint(): array
    {
        return [
            // =================================================================
            // JEE MAIN 2026 — PHYSICS (Section A: B, D, C, A | Section B: 2 numericals)
            // =================================================================
            [
                'question_uid'    => 'jm26_phy_a1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Current Electricity',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'A uniform wire of resistance $R = 36\\,\\Omega$ is bent into an equilateral triangle $ABC$. What is the equivalent resistance between any two vertices?',
                'stem_hi'         => 'प्रतिरोध $R = 36\\,\\Omega$ के एकसमान तार को समबाहु त्रिभुज $ABC$ के रूप में मोड़ा गया है। किन्हीं दो शीर्षों के बीच तुल्य प्रतिरोध क्या होगा?',
                'options'         => [
                    'A' => ['en' => '$12\\,\\Omega$', 'hi' => '$12\\,\\Omega$'],
                    'B' => ['en' => '$8\\,\\Omega$',  'hi' => '$8\\,\\Omega$'],
                    'C' => ['en' => '$6\\,\\Omega$',  'hi' => '$6\\,\\Omega$'],
                    'D' => ['en' => '$18\\,\\Omega$', 'hi' => '$18\\,\\Omega$'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => 'Each side has resistance $36/3 = 12\\,\\Omega$. Between two vertices, one side ($12\\,\\Omega$) is in parallel with two sides in series ($24\\,\\Omega$): $R_{eq} = \\frac{12 \\times 24}{12 + 24} = 8\\,\\Omega$.',
                'solution_hi'     => 'प्रत्येक भुजा का प्रतिरोध $12\\,\\Omega$ है। दो शीर्षों के बीच $12\\,\\Omega$ तथा $24\\,\\Omega$ समानांतर में हैं: $R_{eq} = \\frac{12 \\times 24}{36} = 8\\,\\Omega$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_phy_a2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Modern Physics',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'The de Broglie wavelength of an electron accelerated from rest through a potential difference $V = 100\\text{ V}$ is closest to:',
                'stem_hi'         => 'विरामावस्था से $V = 100\\text{ V}$ विभवांतर द्वारा त्वरित इलेक्ट्रॉन की डी-ब्रोग्ली तरंगदैर्ध्य किसके सबसे निकट है?',
                'options'         => [
                    'A' => ['en' => '$0.123\\text{ \\AA}$', 'hi' => '$0.123\\text{ \\AA}$'],
                    'B' => ['en' => '$12.27\\text{ \\AA}$', 'hi' => '$12.27\\text{ \\AA}$'],
                    'C' => ['en' => '$2.45\\text{ \\AA}$',  'hi' => '$2.45\\text{ \\AA}$'],
                    'D' => ['en' => '$1.227\\text{ \\AA}$', 'hi' => '$1.227\\text{ \\AA}$'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => 'For an electron, $\\lambda = \\frac{12.27}{\\sqrt{V}}\\,\\text{\\AA} = \\frac{12.27}{\\sqrt{100}} = 1.227\\,\\text{\\AA}$.',
                'solution_hi'     => 'इलेक्ट्रॉन के लिए $\\lambda = \\frac{12.27}{\\sqrt{100}} = 1.227\\,\\text{\\AA}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_phy_a3',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Electrostatics',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'An electric dipole of moment $\\vec{p}$ is placed in a uniform electric field $\\vec{E}$. The work done in rotating the dipole from stable equilibrium ($\\theta = 0^\\circ$) to unstable equilibrium ($\\theta = 180^\\circ$) is:',
                'stem_hi'         => 'एक विद्युत द्विध्रुव आघूर्ण $\\vec{p}$ को एकसमान विद्युत क्षेत्र $\\vec{E}$ में रखा गया है। इसे स्थायी संतुलन ($0^\\circ$) से अस्थायी संतुलन ($180^\\circ$) तक घुमाने में किया गया कार्य है:',
                'options'         => [
                    'A' => ['en' => '$0$',   'hi' => '$0$'],
                    'B' => ['en' => '$pE$',  'hi' => '$pE$'],
                    'C' => ['en' => '$2pE$', 'hi' => '$2pE$'],
                    'D' => ['en' => '$-2pE$','hi' => '$-2pE$'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => '$W = U(180^\\circ) - U(0^\\circ) = (-pE\\cos 180^\\circ) - (-pE\\cos 0^\\circ) = pE - (-pE) = 2pE$.',
                'solution_hi'     => '$W = pE(\\cos 0^\\circ - \\cos 180^\\circ) = 2pE$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_phy_a4',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Rotational Motion',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2025,
                'stem_en'         => 'A solid sphere rolls without slipping down an inclined plane of inclination $\\theta$. Its linear acceleration along the incline is:',
                'stem_hi'         => 'एक ठोस गोला $\\theta$ झुकाव वाले आनत तल पर बिना फिसले लुढ़कता है। आनत तल के अनुदिश इसका रेखीय त्वरण है:',
                'options'         => [
                    'A' => ['en' => '$\\frac{5}{7}g\\sin\\theta$', 'hi' => '$\\frac{5}{7}g\\sin\\theta$'],
                    'B' => ['en' => '$\\frac{2}{3}g\\sin\\theta$', 'hi' => '$\\frac{2}{3}g\\sin\\theta$'],
                    'C' => ['en' => '$\\frac{1}{2}g\\sin\\theta$', 'hi' => '$\\frac{1}{2}g\\sin\\theta$'],
                    'D' => ['en' => '$\\frac{3}{5}g\\sin\\theta$', 'hi' => '$\\frac{3}{5}g\\sin\\theta$'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'For a solid sphere, $I = \\frac{2}{5}MR^2 \\implies k^2/R^2 = 2/5$. Acceleration $a = \\frac{g\\sin\\theta}{1 + k^2/R^2} = \\frac{5}{7}g\\sin\\theta$.',
                'solution_hi'     => 'ठोस गोले के लिए $k^2/R^2 = 2/5$, अतः $a = \\frac{g\\sin\\theta}{1 + 2/5} = \\frac{5}{7}g\\sin\\theta$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_phy_b1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Kinetic Theory of Gases and Thermodynamics',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'A Carnot engine operates between a source at $T_1 = 600\\text{ K}$ and a sink at $T_2 = 300\\text{ K}$. If it absorbs $800\\text{ J}$ of heat from the source per cycle, find the work output (in $\\text{J}$) per cycle.',
                'stem_hi'         => 'एक कार्नोट इंजन $600\\text{ K}$ स्रोत और $300\\text{ K}$ सिंक के बीच कार्य करता है। यदि यह प्रति चक्र $800\\text{ J}$ ऊष्मा अवशोषित करता है, तो प्रति चक्र किया गया कार्य ($\\text{J}$ में) ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 400.0, 'tolerance' => 0.1, 'unit' => 'J'],
                'solution_en'     => 'Efficiency $\\eta = 1 - \\frac{T_2}{T_1} = 1 - \\frac{300}{600} = 0.5$. Work $W = \\eta Q_1 = 0.5 \\times 800 = 400\\text{ J}$.',
                'solution_hi'     => 'दक्षता $\\eta = 1 - 300/600 = 0.5$, अतः $W = 0.5 \\times 800 = 400\\text{ J}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_phy_b2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Physics',
                'chapter_key'     => 'Ray Optics and Optical Instruments',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'Two thin convex lenses of focal lengths $f_1 = 20\\text{ cm}$ and $f_2 = 60\\text{ cm}$ are placed coaxially in contact. Find the equivalent focal length (in $\\text{cm}$) of the combination.',
                'stem_hi'         => '$20\\text{ cm}$ और $60\\text{ cm}$ फोकस दूरी के दो पतले उत्तल लेंस संपर्क में रखे गए हैं। संयोजन की तुल्य फोकस दूरी ($\\text{cm}$ में) ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 15.0, 'tolerance' => 0.05, 'unit' => 'cm'],
                'solution_en'     => '$\\frac{1}{F} = \\frac{1}{20} + \\frac{1}{60} = \\frac{4}{60} = \\frac{1}{15} \\implies F = 15\\text{ cm}$.',
                'solution_hi'     => '$\\frac{1}{F} = \\frac{1}{20} + \\frac{1}{60} = \\frac{1}{15} \\implies F = 15\\text{ cm}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],

            // =================================================================
            // JEE MAIN 2026 — CHEMISTRY (Section A: C, A, D, B | Section B: 2 numericals)
            // =================================================================
            [
                'question_uid'    => 'jm26_che_a1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Coordination Compounds',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'The spin-only magnetic moment of $[\\text{Fe(CN)}_6]^{4-}$ (atomic number of $\\text{Fe} = 26$) in Bohr Magnetons ($\\text{BM}$) is:',
                'stem_hi'         => '$[\\text{Fe(CN)}_6]^{4-}$ का केवल-प्रचक्रण चुंबकीय आघूर्ण ($\text{BM}$ में) है:',
                'options'         => [
                    'A' => ['en' => '$4.90\\text{ BM}$', 'hi' => '$4.90\\text{ BM}$'],
                    'B' => ['en' => '$1.73\\text{ BM}$', 'hi' => '$1.73\\text{ BM}$'],
                    'C' => ['en' => '$0.00\\text{ BM}$', 'hi' => '$0.00\\text{ BM}$'],
                    'D' => ['en' => '$5.92\\text{ BM}$', 'hi' => '$5.92\\text{ BM}$'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => '$\text{Fe}^{2+}$ is $d^6$. $\text{CN}^-$ is a strong-field ligand causing pairing into $t_{2g}^6 e_g^0$ with $n = 0$ unpaired electrons, so $\\mu = 0\\text{ BM}$.',
                'solution_hi'     => '$\text{Fe}^{2+}$ ($d^6$) में प्रबल क्षेत्र लिगैंड $\text{CN}^-$ के कारण सभी इलेक्ट्रॉन युग्मित ($t_{2g}^6 e_g^0$) होते हैं, अतः $\\mu = 0\\text{ BM}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_che_a2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Chemical Bonding and Molecular Structure',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2024,
                'stem_en'         => 'According to VSEPR theory, the geometry (molecular shape) of $\\text{XeF}_4$ is:',
                'stem_hi'         => 'VSEPR सिद्धांत के अनुसार $\\text{XeF}_4$ की आणविक आकृति है:',
                'options'         => [
                    'A' => ['en' => 'Square planar', 'hi' => 'वर्ग समतलीय'],
                    'B' => ['en' => 'Tetrahedral',   'hi' => 'चतुष्फलकीय'],
                    'C' => ['en' => 'See-saw',       'hi' => 'ढेंकली (सी-सॉ)'],
                    'D' => ['en' => 'Trigonal bipyramidal', 'hi' => 'त्रिकोणीय द्विपिरामिडी'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => '$\text{Xe}$ has 8 valence electrons: 4 bond pairs with F and 2 lone pairs ($sp^3d^2$, octahedral electron geometry) giving a square planar molecular shape.',
                'solution_hi'     => '$\text{XeF}_4$ में 4 बंध युग्म और 2 एकाकी युग्म ($sp^3d^2$) होने से वर्ग समतलीय आकृति बनती है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_che_a3',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Aldehydes, Ketones and Carboxylic Acids',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'Which of the following aldehydes does NOT undergo the Cannizzaro reaction with concentrated $\\text{NaOH}$?',
                'stem_hi'         => 'निम्नलिखित में से कौन सा एल्डिहाइड सांद्र $\\text{NaOH}$ के साथ कैनिज़ारो अभिक्रिया नहीं देता है?',
                'options'         => [
                    'A' => ['en' => 'Formaldehyde ($\\text{HCHO}$)',             'hi' => 'फॉर्मेल्डिहाइड ($\\text{HCHO}$)'],
                    'B' => ['en' => 'Benzaldehyde ($\\text{C}_6\\text{H}_5\\text{CHO}$)', 'hi' => 'बेंजेल्डिहाइड ($\\text{C}_6\\text{H}_5\\text{CHO}$)'],
                    'C' => ['en' => '2,2-Dimethylpropanal ($(\\text{CH}_3)_3\\text{CCHO}$)', 'hi' => '2,2-डाइमेथिलप्रोपेनल'],
                    'D' => ['en' => 'Acetaldehyde ($\\text{CH}_3\\text{CHO}$)', 'hi' => 'एसिटेल्डिहाइड ($\\text{CH}_3\\text{CHO}$)'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => 'Cannizzaro reaction requires aldehydes lacking $\\alpha$-hydrogen. Acetaldehyde ($\\text{CH}_3\\text{CHO}$) has 3 $\\alpha$-H atoms and undergoes aldol condensation instead.',
                'solution_hi'     => 'एसिटेल्डिहाइड में $\\alpha$-हाइड्रोजन उपस्थित है, अतः यह एल्डोल संघनन देता है, कैनिज़ारो नहीं।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_che_a4',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Chemical Thermodynamics',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'For a process at constant temperature and pressure, spontaneity is guaranteed whenever:',
                'stem_hi'         => 'स्थिर ताप और दाब पर किसी प्रक्रम के स्वतः प्रवर्तित होने की शर्त है:',
                'options'         => [
                    'A' => ['en' => '$\\Delta H < 0$ and $\\Delta S < 0$ at all $T$', 'hi' => 'सभी $T$ पर $\\Delta H < 0$ और $\\Delta S < 0$'],
                    'B' => ['en' => '$\\Delta G = \\Delta H - T\\Delta S < 0$', 'hi' => '$\\Delta G = \\Delta H - T\\Delta S < 0$'],
                    'C' => ['en' => '$\\Delta G > 0$', 'hi' => '$\\Delta G > 0$'],
                    'D' => ['en' => '$\\Delta S_{\\text{sys}} = 0$', 'hi' => '$\\Delta S_{\\text{sys}} = 0$'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => 'At constant $T$ and $P$, the Gibbs free energy criterion for a spontaneous process is $\\Delta G = \\Delta H - T\\Delta S < 0$.',
                'solution_hi'     => 'स्थिर $T$ और $P$ पर स्वतः प्रवर्तित प्रक्रम के लिए $\\Delta G < 0$ होना आवश्यक है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_che_b1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Ionic Equilibrium',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'Calculate the $\\text{pH}$ of a $0.01\\text{ M}$ aqueous solution of $\\text{HCl}$ at $298\\text{ K}$ assuming complete dissociation.',
                'stem_hi'         => '$298\\text{ K}$ पर पूर्ण वियोजन मानते हुए $0.01\\text{ M}$ जलीय $\\text{HCl}$ विलयन का $\\text{pH}$ ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 2.0, 'tolerance' => 0.01, 'unit' => 'pH'],
                'solution_en'     => '$[\\text{H}^+] = 10^{-2}\\text{ M} \\implies \\text{pH} = -\\log_{10}(10^{-2}) = 2$.',
                'solution_hi'     => '$[\\text{H}^+] = 10^{-2}\\text{ M} \\implies \\text{pH} = 2$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_che_b2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Electrochemistry',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'How many Faradays of electricity are required to deposit $2\\text{ moles}$ of $\\text{Cu}$ from an aqueous $\\text{CuSO}_4$ solution?',
                'stem_hi'         => 'जलीय $\\text{CuSO}_4$ विलयन से $2\\text{ मोल}$ $\\text{Cu}$ निक्षेपित करने के लिए कितने फैराडे विद्युत की आवश्यकता होगी?',
                'options'         => null,
                'correct_answer'  => ['value' => 4.0, 'tolerance' => 0.01, 'unit' => 'F'],
                'solution_en'     => '$\\text{Cu}^{2+} + 2e^- \\to \\text{Cu}$. Depositing $1\\text{ mol}$ needs $2\\text{ F}$, so $2\\text{ mol}$ requires $4\\text{ F}$.',
                'solution_hi'     => '1 मोल $\\text{Cu}$ के लिए $2\\text{ F}$ चाहिए, अतः 2 मोल के लिए $4\\text{ F}$ आवश्यक हैं।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],

            // =================================================================
            // JEE MAIN 2026 — MATHEMATICS (Section A: D, B, A, C | Section B: 2 numericals)
            // =================================================================
            [
                'question_uid'    => 'jm26_mat_a1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Determinants and Matrices',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'If $A$ is a $3 \\times 3$ non-singular matrix with $|A| = 5$, then the value of $|\\text{adj}(A)|$ is:',
                'stem_hi'         => 'यदि $A$ एक $3 \\times 3$ व्युत्क्रमणीय आव्यूह है जिसका $|A| = 5$ है, तो $|\\text{adj}(A)|$ का मान है:',
                'options'         => [
                    'A' => ['en' => '$5$',   'hi' => '$5$'],
                    'B' => ['en' => '$15$',  'hi' => '$15$'],
                    'C' => ['en' => '$125$', 'hi' => '$125$'],
                    'D' => ['en' => '$25$',  'hi' => '$25$'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => 'For an $n \\times n$ matrix, $|\\text{adj}(A)| = |A|^{n-1} = 5^{3-1} = 25$.',
                'solution_hi'     => '$|\\text{adj}(A)| = |A|^{n-1} = 5^2 = 25$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_mat_a2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Integrals',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'The value of the definite integral $\\int_{-\\pi/2}^{\\pi/2} \\sin^7 x \\, dx$ is:',
                'stem_hi'         => 'निश्चित समाकल $\\int_{-\\pi/2}^{\\pi/2} \\sin^7 x \\, dx$ का मान है:',
                'options'         => [
                    'A' => ['en' => '$\\frac{16}{35}$', 'hi' => '$\\frac{16}{35}$'],
                    'B' => ['en' => '$0$',             'hi' => '$0$'],
                    'C' => ['en' => '$1$',             'hi' => '$1$'],
                    'D' => ['en' => '$\\frac{\\pi}{2}$','hi' => '$\\frac{\\pi}{2}$'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => '$f(x) = \\sin^7 x$ is an odd function ($f(-x) = -f(x)$). Over symmetric limits $[-a, a]$, the integral of an odd function is $0$.',
                'solution_hi'     => '$\\sin^7 x$ एक विषम फलन है, अतः सममित सीमाओं में इसका समाकल $0$ होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_mat_a3',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Three Dimensional Geometry',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'The direction cosines of a line equally inclined to the positive $x, y, z$ coordinate axes are:',
                'stem_hi'         => 'धनात्मक $x, y, z$ अक्षों से समान कोण बनाने वाली रेखा की दिक्-कोज्याएँ हैं:',
                'options'         => [
                    'A' => ['en' => '$\\left(\\frac{1}{\\sqrt{3}}, \\frac{1}{\\sqrt{3}}, \\frac{1}{\\sqrt{3}}\\right)$', 'hi' => '$\\left(\\frac{1}{\\sqrt{3}}, \\frac{1}{\\sqrt{3}}, \\frac{1}{\\sqrt{3}}\\right)$'],
                    'B' => ['en' => '$\\left(\\frac{1}{3}, \\frac{1}{3}, \\frac{1}{3}\\right)$', 'hi' => '$\\left(\\frac{1}{3}, \\frac{1}{3}, \\frac{1}{3}\\right)$'],
                    'C' => ['en' => '$(1, 1, 1)$', 'hi' => '$(1, 1, 1)$'],
                    'D' => ['en' => '$\\left(\\frac{1}{\\sqrt{2}}, \\frac{1}{\\sqrt{2}}, 0\\right)$', 'hi' => '$\\left(\\frac{1}{\\sqrt{2}}, \\frac{1}{\\sqrt{2}}, 0\\right)$'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'Since $l = m = n > 0$ and $l^2 + m^2 + n^2 = 1$, we get $3l^2 = 1 \\implies l = m = n = \\frac{1}{\\sqrt{3}}$.',
                'solution_hi'     => '$l^2 + m^2 + n^2 = 1$ तथा $l = m = n > 0 \\implies l = \\frac{1}{\\sqrt{3}}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_mat_a4',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Probability',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'Two fair dice are thrown simultaneously. What is the probability that the sum of the numbers appearing on top is $9$?',
                'stem_hi'         => 'दो निष्पक्ष पासे एक साथ फेंके जाते हैं। ऊपर आने वाली संख्याओं का योग $9$ होने की प्रायिकता क्या है?',
                'options'         => [
                    'A' => ['en' => '$\\frac{1}{6}$',  'hi' => '$\\frac{1}{6}$'],
                    'B' => ['en' => '$\\frac{1}{12}$', 'hi' => '$\\frac{1}{12}$'],
                    'C' => ['en' => '$\\frac{1}{9}$',  'hi' => '$\\frac{1}{9}$'],
                    'D' => ['en' => '$\\frac{5}{36}$', 'hi' => '$\\frac{5}{36}$'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => 'Favourable pairs: $(3,6),(4,5),(5,4),(6,3)$ — 4 out of 36 outcomes $\\implies P = \\frac{4}{36} = \\frac{1}{9}$.',
                'solution_hi'     => 'अनुकूल परिणाम 4 हैं: $(3,6),(4,5),(5,4),(6,3)$। प्रायिकता $= 4/36 = 1/9$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_mat_b1',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Sequences and Series',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'Find the sum of the infinite geometric progression $4 + 2 + 1 + \\frac{1}{2} + \\cdots$.',
                'stem_hi'         => 'अनंत गुणोत्तर श्रेणी $4 + 2 + 1 + \\frac{1}{2} + \\cdots$ का योग ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 8.0, 'tolerance' => 0.01],
                'solution_en'     => '$S_\\infty = \\frac{a}{1 - r} = \\frac{4}{1 - 1/2} = 8$.',
                'solution_hi'     => '$S_\\infty = \\frac{4}{1 - 1/2} = 8$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'jm26_mat_b2',
                'exam_stream'     => 'JEE_MAIN',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Vector Algebra',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'If $\\vec{a} = 2\\hat{i} + \\lambda\\hat{j} - \\hat{k}$ and $\\vec{b} = 3\\hat{i} - 2\\hat{j} + 0\\hat{k}$ are perpendicular, find the value of $\\lambda$.',
                'stem_hi'         => 'यदि सदिश $\\vec{a} = 2\\hat{i} + \\lambda\\hat{j} - \\hat{k}$ और $\\vec{b} = 3\\hat{i} - 2\\hat{j}$ लंबवत हैं, तो $\\lambda$ का मान ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 3.0, 'tolerance' => 0.01],
                'solution_en'     => '$\\vec{a}\\cdot\\vec{b} = 0 \\implies 6 - 2\\lambda = 0 \\implies \\lambda = 3$.',
                'solution_hi'     => '$\\vec{a}\\cdot\\vec{b} = 6 - 2\\lambda = 0 \\implies \\lambda = 3$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],

            // =================================================================
            // JEE ADVANCED 2026 — MULTI-CORRECT (+4/+3/+2/+1/-2) & NUMERICAL
            // =================================================================
            [
                'question_uid'    => 'ja26_phy_mc1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Physics',
                'chapter_key'     => 'Simple Harmonic Motion',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2024,
                'stem_en'         => 'A particle executes SHM with amplitude $A$ and angular frequency $\\omega$. Which of the following statements are CORRECT? (One or more than one correct)',
                'stem_hi'         => 'एक कण आयाम $A$ और कोणीय आवृत्ति $\\omega$ के साथ सरल आवर्त गति करता है। निम्नलिखित में से कौन-से कथन सही हैं?',
                'options'         => [
                    'A' => ['en' => 'Maximum speed occurs at mean position and equals $\\omega A$', 'hi' => 'अधिकतम वेग माध्य स्थिति पर $\\omega A$ होता है'],
                    'B' => ['en' => 'Total mechanical energy is independent of displacement $x$', 'hi' => 'कुल यांत्रिक ऊर्जा विस्थापन $x$ से स्वतंत्र है'],
                    'C' => ['en' => 'Acceleration is maximum at the mean position', 'hi' => 'त्वरण माध्य स्थिति पर अधिकतम होता है'],
                    'D' => ['en' => 'Potential energy equals kinetic energy at $x = \\pm A/\\sqrt{2}$', 'hi' => '$x = \\pm A/\\sqrt{2}$ पर स्थितिज और गतिज ऊर्जा समान होती हैं'],
                ],
                'correct_answer'  => ['options' => ['A', 'B', 'D']],
                'solution_en'     => 'A, B, and D are correct. Acceleration is $a = -\\omega^2 x$, which is zero (not maximum) at the mean position.',
                'solution_hi'     => 'A, B और D सही हैं। माध्य स्थिति पर त्वरण शून्य होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_phy_mc2',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Physics',
                'chapter_key'     => 'Electromagnetic Induction',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2025,
                'stem_en'         => 'Which of the following statements about Faraday\'s and Lenz\'s laws of electromagnetic induction are CORRECT?',
                'stem_hi'         => 'फैराडे और लेंज़ के विद्युत-चुंबकीय प्रेरण नियमों के बारे में कौन-से कथन सही हैं?',
                'options'         => [
                    'A' => ['en' => 'Lenz\'s law is a direct consequence of conservation of energy', 'hi' => 'लेंज़ का नियम ऊर्जा संरक्षण का परिणाम है'],
                    'B' => ['en' => 'Induced emf equals $-d\\Phi_B/dt$', 'hi' => 'प्रेरित विद्युत वाहक बल $-d\\Phi_B/dt$ के बराबर होता है'],
                    'C' => ['en' => 'Induced electric field lines form closed loops', 'hi' => 'प्रेरित विद्युत क्षेत्र रेखाएँ बंद लूप बनाती हैं'],
                    'D' => ['en' => 'A steady uniform magnetic flux always induces a constant current', 'hi' => 'स्थिर एकसमान चुंबकीय फ्लक्स सदैव नियत धारा प्रेरित करता है'],
                ],
                'correct_answer'  => ['options' => ['A', 'B', 'C']],
                'solution_en'     => 'A, B, C are correct. A steady flux has $d\\Phi/dt = 0$, hence zero induced emf.',
                'solution_hi'     => 'A, B, C सही हैं। स्थिर फ्लक्स में $d\\Phi/dt = 0$ होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_phy_num1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Physics',
                'chapter_key'     => 'Capacitance',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'A parallel-plate capacitor of capacitance $C = 4\\,\\mu\\text{F}$ is charged to $100\\text{ V}$. Find the electrostatic energy stored in millijoules ($\\text{mJ}$).',
                'stem_hi'         => '$4\\,\\mu\\text{F}$ धारिता के संधारित्र को $100\\text{ V}$ तक आवेशित किया गया है। संचित ऊर्जा ($\text{mJ}$ में) ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 20.0, 'tolerance' => 0.05, 'unit' => 'mJ'],
                'solution_en'     => '$U = \\frac{1}{2}CV^2 = 0.5 \\times 4 \\times 10^{-6} \\times 10^4 = 0.02\\text{ J} = 20\\text{ mJ}$.',
                'solution_hi'     => '$U = \\frac{1}{2}CV^2 = 20\\text{ mJ}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => 0.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'ja26_che_mc1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Chemical Kinetics',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2025,
                'stem_en'         => 'For a first-order reaction $A \\to B$ with rate constant $k$, which statements are TRUE?',
                'stem_hi'         => 'प्रथम कोटि अभिक्रिया $A \\to B$ (वेग स्थिरांक $k$) के लिए कौन-से कथन सत्य हैं?',
                'options'         => [
                    'A' => ['en' => 'Half-life $t_{1/2} = \\frac{\\ln 2}{k}$ is independent of initial concentration $[A]_0$', 'hi' => 'अर्ध-आयु $t_{1/2}$ प्रारंभिक सांद्रता से स्वतंत्र होती है'],
                    'B' => ['en' => 'Plot of $\\ln[A]$ vs $t$ is a straight line with slope $-k$', 'hi' => '$\\ln[A]$ बनाम $t$ का ग्राफ ढाल $-k$ वाली सीधी रेखा है'],
                    'C' => ['en' => 'Units of $k$ are $\\text{mol}\\,\\text{L}^{-1}\\,\\text{s}^{-1}$', 'hi' => '$k$ की इकाई $\\text{mol}\\,\\text{L}^{-1}\\,\\text{s}^{-1}$ है'],
                    'D' => ['en' => 'Time for 99.9% completion is approximately $10\\,t_{1/2}$', 'hi' => '99.9% पूर्णता का समय लगभग $10\\,t_{1/2}$ है'],
                ],
                'correct_answer'  => ['options' => ['A', 'B', 'D']],
                'solution_en'     => 'A, B, and D are correct; the unit of $k$ for a first-order reaction is $\\text{s}^{-1}$ (not zero-order units).',
                'solution_hi'     => 'A, B और D सही हैं; प्रथम कोटि के लिए $k$ की इकाई $\\text{s}^{-1}$ है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_che_mc2',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Organic Chemistry: Some Basic Principles and Techniques',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2024,
                'stem_en'         => 'Which of the following species are aromatic according to Hückel\'s $(4n + 2)\\pi$ rule?',
                'stem_hi'         => 'हकल के $(4n + 2)\\pi$ नियम के अनुसार निम्नलिखित में से कौन-सी प्रजातियाँ ऐरोमैटिक हैं?',
                'options'         => [
                    'A' => ['en' => 'Cyclopropenyl cation ($\\text{C}_3\\text{H}_3^+$)', 'hi' => 'साइक्लोप्रोपेनिल धनायन'],
                    'B' => ['en' => 'Cyclobutadiene ($\\text{C}_4\\text{H}_4$)', 'hi' => 'साइक्लोब्यूटाडाइईन'],
                    'C' => ['en' => 'Cyclopentadienyl anion ($\\text{C}_5\\text{H}_5^-$)', 'hi' => 'साइक्लोपेंटाडाइएनिल ऋणायन'],
                    'D' => ['en' => 'Tropylium cation ($\\text{C}_7\\text{H}_7^+$)', 'hi' => 'ट्रोपिलियम धनायन'],
                ],
                'correct_answer'  => ['options' => ['A', 'C', 'D']],
                'solution_en'     => '$\text{C}_3\text{H}_3^+$ ($2\\pi$), $\text{C}_5\text{H}_5^-$ ($6\\pi$), and $\text{C}_7\text{H}_7^+$ ($6\\pi$) are planar, cyclic, fully conjugated $(4n+2)\\pi$ aromatic ions. Cyclobutadiene ($4\\pi$) is anti-aromatic.',
                'solution_hi'     => 'A ($2\\pi$), C ($6\\pi$), और D ($6\\pi$) ऐरोमैटिक हैं।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_che_num1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Structure of Atom',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'Find the total number of radial nodes in a $4p$ atomic orbital.',
                'stem_hi'         => '$4p$ परमाणु कक्षक में त्रिज्यीय नोड्स (radial nodes) की कुल संख्या ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 2.0, 'tolerance' => 0.01],
                'solution_en'     => 'Radial nodes $= n - l - 1 = 4 - 1 - 1 = 2$.',
                'solution_hi'     => 'त्रिज्यीय नोड्स $= n - l - 1 = 4 - 1 - 1 = 2$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => 0.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'ja26_mat_mc1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Application of Derivatives',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2024,
                'stem_en'         => 'Consider $f(x) = x^3 - 3x$ for $x \\in \\mathbb{R}$. Which of the following statements are CORRECT?',
                'stem_hi'         => '$x \\in \\mathbb{R}$ के लिए $f(x) = x^3 - 3x$ पर विचार करें। कौन-से कथन सही हैं?',
                'options'         => [
                    'A' => ['en' => '$f(x)$ has a local maximum at $x = -1$', 'hi' => '$x = -1$ पर स्थानीय उच्चिष्ठ है'],
                    'B' => ['en' => '$f(x)$ has a local minimum at $x = 1$',  'hi' => '$x = 1$ पर स्थानीय निम्निष्ठ है'],
                    'C' => ['en' => '$f(x)$ is strictly increasing on $(-1, 1)$', 'hi' => '$(-1, 1)$ पर निरंतर वर्धमान है'],
                    'D' => ['en' => '$x = 0$ is a point of inflection', 'hi' => '$x = 0$ नति परिवर्तन बिंदु है'],
                ],
                'correct_answer'  => ['options' => ['A', 'B', 'D']],
                'solution_en'     => '$f\'(x) = 3(x^2-1)$ is negative on $(-1,1)$, so $f$ is strictly decreasing there. $f\'\'(x) = 6x$ gives local max at $-1$, local min at $+1$, and inflection at $0$.',
                'solution_hi'     => 'A, B और D सही हैं। $(-1,1)$ में $f\'(x) < 0$ होने से फलन ह्रासमान है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_mat_mc2',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Complex Numbers and Quadratic Equations',
                'question_type'   => 'multi_correct',
                'section_code'    => 'A',
                'difficulty'      => 'hard',
                'pyq_year'        => 2025,
                'stem_en'         => 'If $\\omega \\ne 1$ is a complex cube root of unity, which of the following identities hold TRUE?',
                'stem_hi'         => 'यदि $\\omega \\ne 1$ इकाई का सम्मिश्र घनमूल है, तो कौन-सी सर्वसमिकाएँ सत्य हैं?',
                'options'         => [
                    'A' => ['en' => '$1 + \\omega + \\omega^2 = 0$', 'hi' => '$1 + \\omega + \\omega^2 = 0$'],
                    'B' => ['en' => '$\\omega^3 = 1$',              'hi' => '$\\omega^3 = 1$'],
                    'C' => ['en' => '$|\\omega| = 1$',              'hi' => '$|\\omega| = 1$'],
                    'D' => ['en' => '$\\bar{\\omega} = \\omega^2$', 'hi' => '$\\bar{\\omega} = \\omega^2$'],
                ],
                'correct_answer'  => ['options' => ['A', 'B', 'C', 'D']],
                'solution_en'     => 'All four properties A, B, C, and D are fundamental identities of the non-real cube root of unity $\\omega = e^{i2\\pi/3}$.',
                'solution_hi'     => 'सभी चारों गुण A, B, C और D सत्य हैं।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -2.00,
                'partial_marking' => 1,
            ],
            [
                'question_uid'    => 'ja26_mat_num1',
                'exam_stream'     => 'JEE_ADVANCED',
                'subject'         => 'Mathematics',
                'chapter_key'     => 'Conic Sections',
                'question_type'   => 'numerical',
                'section_code'    => 'B',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'Find the eccentricity of the ellipse $\\frac{x^2}{25} + \\frac{y^2}{16} = 1$.',
                'stem_hi'         => 'दीर्घवृत्त $\\frac{x^2}{25} + \\frac{y^2}{16} = 1$ की उत्केंद्रता ज्ञात करें।',
                'options'         => null,
                'correct_answer'  => ['value' => 0.6, 'tolerance' => 0.01],
                'solution_en'     => '$e = \\sqrt{1 - \\frac{b^2}{a^2}} = \\sqrt{1 - \\frac{16}{25}} = \\frac{3}{5} = 0.6$.',
                'solution_hi'     => '$e = \\sqrt{1 - 16/25} = 0.6$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => 0.00,
                'partial_marking' => 0,
            ],

            // =================================================================
            // NEET UG 2026 — PHYSICS, CHEMISTRY, BIOLOGY + ASSERTION-REASON
            // Balanced keys across A, B, C, D!
            // =================================================================
            [
                'question_uid'    => 'nt26_phy_1',
                'exam_stream'     => 'NEET',
                'subject'         => 'Physics',
                'chapter_key'     => 'Semiconductor Electronics',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2024,
                'stem_en'         => 'In a pure (intrinsic) silicon semiconductor doped with pentavalent phosphorus atoms, the majority charge carriers are:',
                'stem_hi'         => 'शुद्ध सिलिकॉन अर्धचालक को पंचसंयोजी फॉस्फोरस से डोप करने पर बहुसंख्यक आवेश वाहक होते हैं:',
                'options'         => [
                    'A' => ['en' => 'Holes',     'hi' => 'होल (कोटर)'],
                    'B' => ['en' => 'Electrons', 'hi' => 'इलेक्ट्रॉन'],
                    'C' => ['en' => 'Protons',   'hi' => 'प्रोटॉन'],
                    'D' => ['en' => 'Neutrons',  'hi' => 'न्यूट्रॉन'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => 'Pentavalent doping produces an $n$-type semiconductor where electrons are majority carriers.',
                'solution_hi'     => 'पंचसंयोजी अशुद्धि से $n$-प्रकार का अर्धचालक बनता है जिसमें इलेक्ट्रॉन बहुसंख्यक होते हैं।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_phy_2',
                'exam_stream'     => 'NEET',
                'subject'         => 'Physics',
                'chapter_key'     => 'Gravitation',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'The escape velocity from the surface of Earth is $v_e$. If a planet has twice the mass and twice the radius of Earth, its escape velocity is:',
                'stem_hi'         => 'पृथ्वी की सतह से पलायन वेग $v_e$ है। यदि किसी ग्रह का द्रव्यमान और त्रिज्या पृथ्वी से दोगुनी हो, तो उसका पलायन वेग होगा:',
                'options'         => [
                    'A' => ['en' => '$2v_e$',           'hi' => '$2v_e$'],
                    'B' => ['en' => '$\\sqrt{2}\\,v_e$','hi' => '$\\sqrt{2}\\,v_e$'],
                    'C' => ['en' => '$v_e / 2$',        'hi' => '$v_e / 2$'],
                    'D' => ['en' => '$v_e$',            'hi' => '$v_e$'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => '$v_e = \\sqrt{\\frac{2GM}{R}}$. Replacing $M \\to 2M$ and $R \\to 2R$ leaves $M/R$ unchanged, so $v_e\' = v_e$.',
                'solution_hi'     => '$M/R$ का अनुपात समान रहने से पलायन वेग $v_e$ अपरिवर्तित रहता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_phy_3',
                'exam_stream'     => 'NEET',
                'subject'         => 'Physics',
                'chapter_key'     => 'Wave Optics',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'In Young\'s double-slit experiment, if the separation between the two slits is halved and the distance to the screen is doubled, the fringe width becomes:',
                'stem_hi'         => 'यंग के द्वि-झिरी प्रयोग में यदि झिरियों की दूरी आधी और पर्दे की दूरी दोगुनी कर दी जाए, तो फ्रिंज चौड़ाई हो जाएगी:',
                'options'         => [
                    'A' => ['en' => 'Four times', 'hi' => 'चार गुना'],
                    'B' => ['en' => 'Double',     'hi' => 'दोगुनी'],
                    'C' => ['en' => 'Half',       'hi' => 'आधी'],
                    'D' => ['en' => 'Unchanged',  'hi' => 'अपरिवर्तित'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'Fringe width $\\beta = \\frac{\\lambda D}{d}$. With $D\' = 2D$ and $d\' = d/2$, $\\beta\' = 4\\beta$.',
                'solution_hi'     => '$\\beta = \\frac{\\lambda D}{d}$ से $D$ दोगुना व $d$ आधा करने पर फ्रिंज चौड़ाई 4 गुना हो जाती है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_phy_4',
                'exam_stream'     => 'NEET',
                'subject'         => 'Physics',
                'chapter_key'     => 'Units and Measurements, Basic Mathematics and Vectors',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'Which pair of physical quantities has the SAME dimensional formula?',
                'stem_hi'         => 'भौतिक राशियों के किस युग्म का विमीय सूत्र समान है?',
                'options'         => [
                    'A' => ['en' => 'Force and Power',          'hi' => 'बल और शक्ति'],
                    'B' => ['en' => 'Impulse and Energy',       'hi' => 'आवेग और ऊर्जा'],
                    'C' => ['en' => 'Planck\'s constant and Angular momentum', 'hi' => 'प्लांक नियतांक और कोणीय संवेग'],
                    'D' => ['en' => 'Pressure and Surface tension', 'hi' => 'दाब और पृष्ठ तनाव'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => 'Both Planck\'s constant $h = E/\\nu$ and angular momentum $L = mvr$ have dimensions $[ML^2T^{-1}]$.',
                'solution_hi'     => 'प्लांक नियतांक और कोणीय संवेग दोनों की विमा $[ML^2T^{-1}]$ है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_che_1',
                'exam_stream'     => 'NEET',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Chemical Equilibrium',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'For the gaseous equilibrium $\\text{N}_2(g) + 3\\text{H}_2(g) \\rightleftharpoons 2\\text{NH}_3(g)$, the relation between $K_p$ and $K_c$ is:',
                'stem_hi'         => 'गैसीय साम्य $\\text{N}_2 + 3\\text{H}_2 \\rightleftharpoons 2\\text{NH}_3$ के लिए $K_p$ और $K_c$ में संबंध है:',
                'options'         => [
                    'A' => ['en' => '$K_p = K_c(RT)^2$',  'hi' => '$K_p = K_c(RT)^2$'],
                    'B' => ['en' => '$K_p = K_c$',        'hi' => '$K_p = K_c$'],
                    'C' => ['en' => '$K_p = K_c(RT)^{-2}$','hi' => '$K_p = K_c(RT)^{-2}$'],
                    'D' => ['en' => '$K_p = K_c(RT)^{-1}$','hi' => '$K_p = K_c(RT)^{-1}$'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => '$\\Delta n_g = 2 - (1 + 3) = -2$, so $K_p = K_c(RT)^{-2}$.',
                'solution_hi'     => '$\\Delta n_g = 2 - 4 = -2 \\implies K_p = K_c(RT)^{-2}$।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_che_2',
                'exam_stream'     => 'NEET',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Solutions',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'Which concentration term is independent of temperature?',
                'stem_hi'         => 'कौन-सा सांद्रता पद तापमान से स्वतंत्र होता है?',
                'options'         => [
                    'A' => ['en' => 'Molarity',  'hi' => 'मोलरता'],
                    'B' => ['en' => 'Molality',  'hi' => 'मोललता'],
                    'C' => ['en' => 'Normality', 'hi' => 'नॉर्मलता'],
                    'D' => ['en' => 'Formality', 'hi' => 'फॉर्मलता'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => 'Molality ($\\text{mol/kg}$ solvent) depends purely on mass, which does not vary with temperature.',
                'solution_hi'     => 'मोललता केवल द्रव्यमान पर निर्भर करती है, अतः यह तापमान से स्वतंत्र है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_che_3',
                'exam_stream'     => 'NEET',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'Biomolecules',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2024,
                'stem_en'         => 'Which nitrogenous base is found in RNA but NOT in DNA?',
                'stem_hi'         => 'कौन-सा नाइट्रोजनी क्षारक RNA में पाया जाता है पर DNA में नहीं?',
                'options'         => [
                    'A' => ['en' => 'Adenine',  'hi' => 'एडेनीन'],
                    'B' => ['en' => 'Guanine',  'hi' => 'ग्वानीन'],
                    'C' => ['en' => 'Cytosine', 'hi' => 'साइटोसीन'],
                    'D' => ['en' => 'Uracil',   'hi' => 'यूरेसिल'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => 'RNA contains Uracil in place of Thymine found in DNA.',
                'solution_hi'     => 'DNA के थायमीन के स्थान पर RNA में यूरेसिल होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_che_4',
                'exam_stream'     => 'NEET',
                'subject'         => 'Chemistry',
                'chapter_key'     => 'The d and f-Block Elements',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'Lanthanoid contraction is primarily caused by the poor shielding effect of:',
                'stem_hi'         => 'लैंथेनॉइड आकुंचन मुख्यतः किस कक्षक के दुर्बल परिरक्षण प्रभाव के कारण होता है?',
                'options'         => [
                    'A' => ['en' => '$4f$ electrons', 'hi' => '$4f$ इलेक्ट्रॉन'],
                    'B' => ['en' => '$5d$ electrons', 'hi' => '$5d$ इलेक्ट्रॉन'],
                    'C' => ['en' => '$6s$ electrons', 'hi' => '$6s$ इलेक्ट्रॉन'],
                    'D' => ['en' => '$5p$ electrons', 'hi' => '$5p$ इलेक्ट्रॉन'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'Imperfect shielding of one $4f$ electron by another increases effective nuclear charge across the lanthanoid series.',
                'solution_hi'     => '$4f$ इलेक्ट्रॉनों के दुर्बल परिरक्षण प्रभाव से प्रभावी नाभिकीय आवेश बढ़ता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_1',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Molecular Basis of Inheritance',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2025,
                'stem_en'         => 'During DNA replication in prokaryotes, the enzyme that catalyzes polymerization strictly in the $5\' \\to 3\'$ direction is:',
                'stem_hi'         => 'प्रोकैरियोट्स में डीएनए प्रतिकृति के दौरान $5\' \\to 3\'$ दिशा में बहुलकीकरण करने वाला एंजाइम है:',
                'options'         => [
                    'A' => ['en' => 'DNA ligase',                 'hi' => 'डीएनए लाइगेज़'],
                    'B' => ['en' => 'DNA-dependent DNA polymerase','hi' => 'डीएनए-निर्भर डीएनए पॉलीमरेज़'],
                    'C' => ['en' => 'RNA primase',                'hi' => 'आरएनए प्राइमेज़'],
                    'D' => ['en' => 'Helicase',                   'hi' => 'हेलिकेज़'],
                ],
                'correct_answer'  => ['option' => 'B'],
                'solution_en'     => 'DNA-dependent DNA polymerase adds deoxyribonucleotides exclusively in the $5\' \\to 3\'$ direction.',
                'solution_hi'     => 'डीएनए-निर्भर डीएनए पॉलीमरेज़ केवल $5\' \\to 3\'$ दिशा में बहुलकीकरण करता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_2',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Biotechnology: Principles and Processes',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'In agarose gel electrophoresis, DNA fragments separate according to their size and migrate towards the:',
                'stem_hi'         => 'एगारोज़ जेल इलेक्ट्रोफोरेसिस में डीएनए खंड अपने आकार के अनुसार पृथक होकर किस इलेक्ट्रोड की ओर गति करते हैं?',
                'options'         => [
                    'A' => ['en' => 'Cathode, because DNA is positively charged', 'hi' => 'कैथोड की ओर (धनावेशित)'],
                    'B' => ['en' => 'Cathode, because DNA is neutral', 'hi' => 'कैथोड की ओर (उदासीन)'],
                    'C' => ['en' => 'Anode, because DNA is negatively charged', 'hi' => 'एनोड की ओर, क्योंकि डीएनए ऋणावेशित है'],
                    'D' => ['en' => 'Neither electrode without ethidium bromide', 'hi' => 'किसी भी इलेक्ट्रोड की ओर नहीं'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => 'Phosphate backbone makes DNA negatively charged; under an electric field it migrates toward the positively charged anode.',
                'solution_hi'     => 'फॉस्फेट समूह के कारण डीएनए ऋणावेशित होता है और एनोड की ओर गति करता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_3',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Cell Cycle and Cell Division',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'Crossing over between non-sister chromatids of homologous chromosomes takes place during which substage of Prophase I?',
                'stem_hi'         => 'समजात गुणसूत्रों के नॉन-सिस्टर क्रोमैटिड्स के बीच जीन विनिमय (Crossing over) प्रोफ़ेज़ I की किस उप-अवस्था में होता है?',
                'options'         => [
                    'A' => ['en' => 'Leptotene', 'hi' => 'लेप्टोटीन'],
                    'B' => ['en' => 'Zygotene',  'hi' => 'ज़ाइगोटीन'],
                    'C' => ['en' => 'Diplotene', 'hi' => 'डिप्लोटीन'],
                    'D' => ['en' => 'Pachytene', 'hi' => 'पैकीटीन'],
                ],
                'correct_answer'  => ['option' => 'D'],
                'solution_en'     => 'Recombinase-mediated crossing over occurs at recombination nodules during Pachytene.',
                'solution_hi'     => 'पैकीटीन अवस्था में रीकॉम्बिनेज़ एंजाइम की सहायता से क्रॉसिंग ओवर होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_4',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Principles of Inheritance and Variation',
                'question_type'   => 'mcq_single',
                'section_code'    => 'A',
                'difficulty'      => 'easy',
                'pyq_year'        => 2024,
                'stem_en'         => 'In a dihybrid cross between two heterozygotes ($RrYy \\times RrYy$) showing independent assortment, the phenotypic ratio obtained in the $F_2$ generation is:',
                'stem_hi'         => 'स्वतंत्र अपव्यूहन दर्शाने वाले द्विसंकर क्रॉस ($RrYy \\times RrYy$) की $F_2$ पीढ़ी में फीनोटाइपिक अनुपात होता है:',
                'options'         => [
                    'A' => ['en' => '$9:3:3:1$', 'hi' => '$9:3:3:1$'],
                    'B' => ['en' => '$3:1$',     'hi' => '$3:1$'],
                    'C' => ['en' => '$1:2:1$',   'hi' => '$1:2:1$'],
                    'D' => ['en' => '$1:1:1:1$', 'hi' => '$1:1:1:1$'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'Mendel\'s Law of Independent Assortment yields a classic $9:3:3:1$ phenotypic ratio in $F_2$.',
                'solution_hi'     => 'मेंडल के स्वतंत्र अपव्यूहन नियम से $9:3:3:1$ अनुपात प्राप्त होता है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_ar1',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Photosynthesis in Higher Plants',
                'question_type'   => 'assertion_reason',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2025,
                'stem_en'         => 'Assertion (A): $C_4$ plants show higher photosynthetic productivity than $C_3$ plants at high temperatures. Reason (R): $C_4$ plants possess Kranz anatomy that concentrates $\\text{CO}_2$ around RuBisCO and minimizes photorespiration.',
                'stem_hi'         => 'अभिकथन (A): उच्च तापमान पर $C_4$ पौधों की प्रकाश संश्लेषण उत्पादकता $C_3$ पौधों से अधिक होती है। कारण (R): $C_4$ पौधों में क्रांज़ शारीरिकी होती है जो RuBisCO के पास $\\text{CO}_2$ सांद्रता बढ़ाकर प्रकाश-श्वसन को न्यूनतम करती है।',
                'options'         => [
                    'A' => ['en' => 'Both A and R are true, and R is the correct explanation of A',     'hi' => 'A और R दोनों सत्य हैं, तथा R, A की सही व्याख्या है'],
                    'B' => ['en' => 'Both A and R are true, but R is NOT the correct explanation of A', 'hi' => 'A और R दोनों सत्य हैं, पर R, A की सही व्याख्या नहीं है'],
                    'C' => ['en' => 'A is true, but R is false', 'hi' => 'A सत्य है, परंतु R असत्य है'],
                    'D' => ['en' => 'A is false, but R is true', 'hi' => 'A असत्य है, परंतु R सत्य है'],
                ],
                'correct_answer'  => ['option' => 'A'],
                'solution_en'     => 'Bundle sheath cells in Kranz anatomy maintain high local $\\text{CO}_2$, ensuring RuBisCO operates predominantly as a carboxylase rather than oxygenase.',
                'solution_hi'     => 'क्रांज़ शारीरिकी के कारण RuBisCO के पास उच्च $\\text{CO}_2$ बनी रहती है जिससे प्रकाश-श्वसन नहीं होता।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
            [
                'question_uid'    => 'nt26_bio_ar2',
                'exam_stream'     => 'NEET',
                'subject'         => 'Biology',
                'chapter_key'     => 'Human Reproduction',
                'question_type'   => 'assertion_reason',
                'section_code'    => 'A',
                'difficulty'      => 'medium',
                'pyq_year'        => 2024,
                'stem_en'         => 'Assertion (A): Corpus luteum secretes large amounts of progesterone essential for maintaining the endometrium. Reason (R): In the absence of fertilization, the corpus luteum grows indefinitely throughout life.',
                'stem_hi'         => 'अभिकथन (A): कॉर्पस ल्यूटियम एंडोमेट्रियम के रखरखाव हेतु अत्यधिक प्रोजेस्टेरोन स्रावित करता है। कारण (R): निषेचन न होने पर कॉर्पस ल्यूटियम जीवन भर बढ़ता रहता है।',
                'options'         => [
                    'A' => ['en' => 'Both A and R are true, and R is the correct explanation of A',     'hi' => 'A और R दोनों सत्य हैं, तथा R, A की सही व्याख्या है'],
                    'B' => ['en' => 'Both A and R are true, but R is NOT the correct explanation of A', 'hi' => 'A और R दोनों सत्य हैं, पर R, A की सही व्याख्या नहीं है'],
                    'C' => ['en' => 'A is true, but R is false', 'hi' => 'A सत्य है, परंतु R असत्य है'],
                    'D' => ['en' => 'A is false, but R is true', 'hi' => 'A असत्य है, परंतु R सत्य है'],
                ],
                'correct_answer'  => ['option' => 'C'],
                'solution_en'     => 'Assertion A is true (NCERT Class 12 Ch 3), while Reason R is false because without fertilization the corpus luteum degenerates into corpus albicans.',
                'solution_hi'     => 'अभिकथन A सत्य है परंतु निषेचन न होने पर कॉर्पस ल्यूटियम नष्ट हो जाता है, अतः कारण R असत्य है।',
                'marks_correct'   => 4.00,
                'marks_negative'  => -1.00,
                'partial_marking' => 0,
            ],
        ];
    }
}
