<?php
namespace CNM\Dashboard\Modules\TestManagement\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\TestManagement\Database\TestRepository;
use CNM\Dashboard\Modules\TestManagement\DTOs\TestDTO;
use CNM\Dashboard\Modules\TestManagement\DTOs\TestAttemptDTO;
use CNM\Dashboard\Modules\TestManagement\DTOs\TestSummaryDTO;
use CNM\Dashboard\Modules\TestManagement\Events\TestCreated;
use CNM\Dashboard\Modules\TestManagement\Events\TestAttemptSubmitted;
use CNM\Dashboard\Modules\TestManagement\Events\TestDeleted;
use CNM\Dashboard\Exceptions\ActionConflictException;
use Exception;
use InvalidArgumentException;
use Throwable;

/**
 * Service orchestrating core test business calculations, validations, and lifecycle operations.
 *
 * Enforces:
 * - Concurrency-safe attempt identity scoped to the student with canonical request fingerprinting
 * - Atomic persistence of attempt acceptance and durable downstream side-effect intent via outbox foundation
 * - Idempotent retries returning original attempts while recovering unfinished XP, analysis, and event work
 * - Conflicting retries detection (cross-student, cross-test/type, or payload mismatch returning HTTP 409)
 * - Strict validation: fractional count rejection, native key length & score consistency
 * - Configured negative marking bounds vs basic range validation for external papers with unknown rules
 * - Downstream compatibility: preservation of taxonomy, scope, and test definitions across summaries & weaknesses
 * - Accurate description of in-memory/test-fixture marking registry, keeping native marking unavailable
 *   when no authoritative production key provider exists.
 */
class TestService {
    protected TestRepository $repository;
    protected EventDispatcherInterface $dispatcher;

    /**
     * In-memory / test-fixture registry for native server-marking verification.
     * Note: In production, native marking is unavailable because no persistent question bank
     * or authoritative production key provider exists. This registry allows registering
     * authoritative test answer keys and marking rules within test suites and harnesses.
     * Maps testId => ['answer_key' => [...], 'rules' => [...]]
     */
    protected static array $markingSchemes = [];

    /**
     * Constructor.
     *
     * @param TestRepository           $repository
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(TestRepository $repository, EventDispatcherInterface $dispatcher) {
        $this->repository = $repository;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Register authoritative marking scheme and answer key for a test definition.
     * Used by test harnesses to test authoritative scoring rules and algorithmic calculations.
     *
     * @param int   $testId
     * @param array $answerKey Map of question index => correct answer
     * @param array $rules     Marking rules (correct_marks, negative_marks, unattempted_marks)
     * @return void
     */
    public static function registerTestMarkingScheme(int $testId, array $answerKey, array $rules = []): void {
        self::$markingSchemes[$testId] = [
            'answer_key' => $answerKey,
            'rules' => array_merge([
                'correct_marks' => 4.0,
                'negative_marks' => 1.0,
                'unattempted_marks' => 0.0,
            ], $rules),
        ];
    }

    /**
     * Alias for registerTestMarkingScheme.
     */
    public static function registerMarkingScheme(int $testId, array $answerKey, array $rules = []): void {
        self::registerTestMarkingScheme($testId, $answerKey, $rules);
    }

    /**
     * Check if an authoritative marking scheme is registered for a test.
     *
     * @param int $testId
     * @return bool
     */
    public static function hasMarkingScheme(int $testId): bool {
        return isset(self::$markingSchemes[$testId]);
    }

    /**
     * Clear all registered marking schemes (used for test teardown / isolation).
     *
     * @return void
     */
    public static function clearMarkingSchemes(): void {
        self::$markingSchemes = [];
    }

    /**
     * Compute a deterministic SHA-256 canonical request fingerprint.
     *
     * @param array $payload
     * @return string
     */
    public function computePayloadHash(array $payload): string {
        $normalized = $this->normalizeArrayRecursive($payload);
        return hash('sha256', (string) json_encode($normalized));
    }

    /**
     * Recursively sort array keys to produce canonical JSON serialization.
     *
     * @param array $data
     * @return array
     */
    protected function normalizeArrayRecursive(array $data): array {
        ksort($data);
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                $data[$k] = $this->normalizeArrayRecursive($v);
            }
        }
        return $data;
    }

    /**
     * Check attempt action identity against outbox records.
     * Enforces strict scoping to student, test, and submission type.
     * Detects conflicting payload and returns original attempt on identical retry.
     *
     * @param string $actionId
     * @param int    $studentId
     * @param int    $testId
     * @param string $submissionType 'native' | 'standard' | 'manual'
     * @param string $payloadHash
     * @return TestAttemptDTO|null Returns original DTO if identical retry, null if fresh.
     * @throws ActionConflictException
     */
    protected function checkAttemptIdentity(
        string $actionId,
        int $studentId,
        int $testId,
        string $submissionType,
        string $payloadHash
    ): ?TestAttemptDTO {
        global $wpdb;
        $outboxTable = $wpdb->prefix . 'cnm_outbox_events';

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id, action_id, student_id, tool_type, tool_key, payload, payload_hash, status, consumer_receipts
             FROM {$outboxTable}
             WHERE action_id = %s
             LIMIT 1",
            $actionId
        ), ARRAY_A);

        if (!$row) {
            return null; // Fresh action identity
        }

        $existingStudentId = (int) $row['student_id'];
        $existingPayload = json_decode((string) $row['payload'], true) ?: [];
        $existingTestId = (int) ($existingPayload['test_id'] ?? 0);
        $existingSubmissionType = (string) ($existingPayload['submission_type'] ?? '');
        $existingPayloadHash = (string) $row['payload_hash'];

        // 1. Cross-student identity reuse
        if ($existingStudentId !== $studentId) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different students.",
                $actionId,
                [
                    'conflict_type' => 'student_mismatch',
                    'requested_student' => $studentId,
                    'existing_student' => $existingStudentId
                ],
                409
            );
        }

        // 2. Cross-test or cross-submission-type identity reuse
        if ($existingTestId !== $testId || $existingSubmissionType !== $submissionType) {
            throw new ActionConflictException(
                "Action identity '{$actionId}' cannot be reused across different tests or submission types.",
                $actionId,
                [
                    'conflict_type' => 'test_or_type_mismatch',
                    'requested' => "test:{$testId}:{$submissionType}",
                    'existing' => "test:{$existingTestId}:{$existingSubmissionType}"
                ],
                409
            );
        }

        // 3. Conflicting payload
        if ($existingPayloadHash !== $payloadHash) {
            throw new ActionConflictException(
                "Conflicting payload for previously submitted action identity '{$actionId}'.",
                $actionId,
                [
                    'conflict_type' => 'payload_mismatch',
                    'requested_hash' => $payloadHash,
                    'existing_hash' => $existingPayloadHash
                ],
                409
            );
        }

        // Identical retry!
        $scoreId = (int) ($existingPayload['score_id'] ?? 0);
        $attemptRow = $this->repository->getAttemptDetail($scoreId);
        if (!$attemptRow) {
            return null;
        }

        $dto = new TestAttemptDTO((array) $attemptRow);

        // Check if downstream work was unfinished from a previous crash; recover via OutboxWorkerService
        if ($row['status'] !== 'completed') {
            $jobId = (int) $row['id'];
            if (!empty($existingPayload['test_inject_during_downstream'])) {
                unset($existingPayload['test_inject_during_downstream']);
                $wpdb->update($outboxTable, ['payload' => json_encode($existingPayload)], ['id' => $jobId]);
            }
            $recoverKick = function() use ($jobId) {
                $outboxWorker = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class) : new \CNM\Dashboard\Services\OutboxWorkerService();
                if ($outboxWorker) {
                    $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$jobId]]);
                }
            };
            $outerActive = (
                \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() > 0 ||
                (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0)
            );
            if ($outerActive) {
                \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback($recoverKick);
            } else {
                $recoverKick();
            }
        }

        return $dto;
    }

    /**
     * Validate that a question count is a strictly non-negative integer.
     * Rejects fractional counts (e.g. 2.5, "3.5") rather than casting them.
     *
     * @param mixed  $val
     * @param string $field
     * @return int
     * @throws InvalidArgumentException
     */
    protected function validateIntegerCount($val, string $field): int {
        if (!is_numeric($val)) {
            throw new InvalidArgumentException("Validation Error: Question count [{$field}] must be numeric.");
        }
        if (is_float($val) || (is_string($val) && str_contains($val, '.')) || ((float) $val != (int) $val)) {
            throw new InvalidArgumentException("Validation Error: Question count [{$field}] cannot be fractional ({$val}). Fractional counts are rejected.");
        }
        $intVal = (int) $val;
        if ($intVal < 0) {
            throw new InvalidArgumentException("Validation Error: Question count [{$field}] cannot be negative ({$intVal}).");
        }
        return $intVal;
    }

    /**
     * Atomically persist attempt score and durable outbox intent inside a coordinated database transaction.
     * Uses MySQL advisory locks to guarantee concurrency safety for parallel submissions with the same action_id.
     * Coordinates with RuntimeEngine transaction coordinator and separates acceptance from downstream work.
     *
     * @param int    $studentId
     * @param int    $testId
     * @param string $submissionType
     * @param string $actionId
     * @param string $payloadHash
     * @param array  $attemptData
     * @param array  $incorrectSubTopics
     * @param array  $requestData
     * @return TestAttemptDTO
     * @throws Throwable
     */
    protected function persistAttemptAndOutboxAtomically(
        int $studentId,
        int $testId,
        string $submissionType,
        string $actionId,
        string $payloadHash,
        array $attemptData,
        array $incorrectSubTopics,
        array $requestData
    ): TestAttemptDTO {
        global $wpdb;
        $outboxTable = $wpdb->prefix . 'cnm_outbox_events';

        $lockTimeout = isset($requestData['lock_timeout']) ? max(0, (int) $requestData['lock_timeout']) : 10;
        $lockName = "test_attempt_action_{$studentId}_" . md5($actionId);
        $acquired = (int) $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockName, $lockTimeout));
        if ($acquired !== 1) {
            throw new \RuntimeException("Failed to acquire attempt lock '{$lockName}' within timeout.");
        }

        $insertedId = 0;
        $outboxId = 0;
        $outerTransactionActive = (
            \CNM\Dashboard\Services\RuntimeEngine::getTransactionDepth() > 0 ||
            (class_exists(\CNM\Dashboard\Database\EntitlementRepository::class) && \CNM\Dashboard\Database\EntitlementRepository::getTransactionDepth() > 0)
        );

        try {
            // Recheck inside lock before inserting
            $existingDTO = $this->checkAttemptIdentity($actionId, $studentId, $testId, $submissionType, $payloadHash);
            if ($existingDTO) {
                return $existingDTO;
            }

            // Supported transaction coordinator (RuntimeEngine)
            \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();

            try {
                // 1. Insert attempt into wp_cnm_test_scores
                $insertedId = $this->repository->saveScoreAttempt($attemptData);
                if (!$insertedId) {
                    throw new Exception("Failed to save score attempt: " . $wpdb->last_error);
                }

                // FAULT INJECTION POINT 1: After attempt insertion, before commit
                if (!empty($requestData['test_inject_after_attempt_insert'])) {
                    throw new Exception("Simulated crash after attempt insertion before commit.");
                }

                // 2. Persist durable side-effect intent into wp_cnm_outbox_events
                $prov = 'external:' . ($attemptData['test_source'] ?? 'manual');
                if (!empty($attemptData['incorrect_sub_topics'])) {
                    $decodedMeta = is_string($attemptData['incorrect_sub_topics']) ? json_decode($attemptData['incorrect_sub_topics'], true) : $attemptData['incorrect_sub_topics'];
                    if (!empty($decodedMeta['provenance'])) {
                        $prov = $decodedMeta['provenance'];
                    }
                }
                if ($submissionType === 'native') {
                    $prov = 'native:server_marked';
                }

                $outboxPayload = [
                    'score_id' => $insertedId,
                    'student_id' => $studentId,
                    'test_id' => $testId,
                    'submission_type' => $submissionType,
                    'entry_type' => $submissionType === 'native' ? 'native_server_marked' : ($submissionType === 'manual' ? 'manual' : 'external_logged'),
                    'provenance' => $prov,
                    'action_id' => $actionId,
                    'incorrect_sub_topics' => $incorrectSubTopics,
                    'attempt_data' => array_merge($attemptData, [
                        'score_id' => $insertedId,
                        'student_id' => $studentId,
                        'provenance' => $prov,
                        'entry_type' => $submissionType === 'native' ? 'native_server_marked' : ($submissionType === 'manual' ? 'manual' : 'external_logged'),
                    ]),
                ];
                if (!empty($requestData['test_inject_during_downstream'])) {
                    $outboxPayload['test_inject_during_downstream'] = true;
                }

                $resOutbox = $wpdb->insert($outboxTable, [
                    'event_uuid' => wp_generate_uuid4(),
                    'action_id' => $actionId,
                    'student_id' => $studentId,
                    'tool_type' => 'test_attempt',
                    'tool_key' => $testId > 0 ? (string)$testId : ('manual_' . ($attemptData['test_scope'] ?? 'full_syllabus')),
                    'event_type' => 'test_attempt_submitted',
                    'payload' => json_encode($outboxPayload),
                    'payload_hash' => $payloadHash,
                    'consumer_receipts' => json_encode([]),
                    'status' => 'pending',
                    'scheduled_at' => current_time('mysql'),
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ]);

                if ($resOutbox === false || !empty($wpdb->last_error)) {
                    throw new Exception("Failed to persist durable outbox event: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }

                $outboxId = (int) $wpdb->insert_id;

                // Defer worker execution until the actual outer transaction commits!
                // Register post-commit callback with the supported coordinator
                if ($outboxId > 0) {
                    $kickWorker = function() use ($outboxId) {
                        $outboxWorker = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\OutboxWorkerService::class) : new \CNM\Dashboard\Services\OutboxWorkerService();
                        if ($outboxWorker) {
                            try {
                                $outboxWorker->processBatch(1, 300, null, ['job_ids' => [$outboxId]]);
                            } catch (\Throwable $e) {
                                error_log("CNM Test Attempt Downstream Processing Error: " . $e->getMessage());
                            }
                        }
                    };
                    \CNM\Dashboard\Services\RuntimeEngine::registerPostCommitCallback($kickWorker);
                }

                \CNM\Dashboard\Services\RuntimeEngine::commit();
            } catch (Throwable $e) {
                \CNM\Dashboard\Services\RuntimeEngine::rollback();
                throw $e;
            }
        } finally {
            $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
        }

        // Fetch DTO of committed attempt
        $completeRow = $this->repository->getAttemptDetail($insertedId);
        $dto = new TestAttemptDTO((array) $completeRow);

        // Standalone fault injection: if simulated crash requested during downstream processing
        // and no outer transaction is active, simulate downstream failure after atomic commitment.
        if (!$outerTransactionActive && !empty($requestData['test_inject_during_downstream'])) {
            throw new Exception("Simulated crash during downstream processing.");
        }

        return $dto;
    }

    /**
     * Create a new Test definition.
     *
     * @param int   $adminId
     * @param array $data
     * @return TestDTO
     * @throws Exception
     */
    public function createTest(int $adminId, array $data): TestDTO {
        $testData = [
            'test_name' => sanitize_text_field($data['test_name']),
            'test_type' => sanitize_text_field($data['test_type']),
            'exam_type' => sanitize_text_field($data['exam_type']),
            'subject_id' => (int) $data['subject_id'],
            'topic_id' => (int) $data['topic_id'],
            'sub_topic_id' => (int) $data['sub_topic_id'],
            'total_questions' => (int) $data['total_questions'],
            'total_score' => (int) $data['total_score'],
        ];

        $insertedId = $this->repository->insert($testData);
        if (!$insertedId) {
            throw new Exception("Failed to insert test definition.");
        }

        $testData['test_id'] = $insertedId;
        $dto = new TestDTO($testData);

        $this->dispatcher->dispatch(new TestCreated($adminId, $dto->toArray()));

        return $dto;
    }

    /**
     * Submit a native, server-marked test attempt.
     * Evaluates student submitted answers against authoritative marking rules.
     * Rejects any client-provided score or count overrides.
     *
     * Note on Native Marking Availability:
     * In production, native marking is unavailable because no persistent question bank
     * or authoritative production key provider exists.
     * The static registry self::$markingSchemes is an in-memory/test-fixture registry
     * used for verifying scoring rules and algorithmic calculations in test harnesses.
     *
     * @param int   $studentId
     * @param array $data
     * @return TestAttemptDTO
     * @throws ActionConflictException|InvalidArgumentException|Exception
     */
    public function submitNativeAttempt(int $studentId, array $data): TestAttemptDTO {
        $actionId = !empty($data['action_id']) ? sanitize_text_field($data['action_id']) : (!empty($data['idempotency_key']) ? sanitize_text_field($data['idempotency_key']) : '');
        if (empty($actionId)) {
            throw new InvalidArgumentException("Validation Error: Retry-stable action identity ('action_id') is required.");
        }

        $testId = (int) ($data['test_id'] ?? 0);
        if ($testId <= 0) {
            throw new InvalidArgumentException("Validation Error: Valid test ID required for native marking.");
        }

        // Production Key Provider Gap Check
        if (!isset(self::$markingSchemes[$testId])) {
            throw new InvalidArgumentException("Native server-side marking is unavailable: No authoritative production key provider exists for test ID {$testId}. Authoritative answer keys and question definitions are not configured; cannot produce false server-verified claims.");
        }

        $test = $this->repository->find($testId);
        if (!$test) {
            throw new InvalidArgumentException("Target test definition not found.");
        }

        $scheme = self::$markingSchemes[$testId];
        $answerKey = $scheme['answer_key'];
        $rules = $scheme['rules'] ?? [];
        $correctMarks = (float) ($rules['correct_marks'] ?? 4.0);
        $negativeMarks = (float) ($rules['negative_marks'] ?? 1.0);
        $unattemptedMarks = (float) ($rules['unattempted_marks'] ?? 0.0);

        // Validate native key length, marking rules, and maximum-score consistency
        if ($correctMarks <= 0) {
            throw new InvalidArgumentException("Validation Error: Correct marks rule must be greater than zero.");
        }
        if ($negativeMarks < 0) {
            throw new InvalidArgumentException("Validation Error: Negative marks rule cannot be negative.");
        }
        if (count($answerKey) !== (int) $test->total_questions) {
            throw new InvalidArgumentException("Validation Error: Answer key length (" . count($answerKey) . ") does not match test total questions (" . $test->total_questions . ").");
        }
        $maxAchievableTotal = count($answerKey) * $correctMarks;
        if ((float) $test->total_score > 0 && abs((float) $test->total_score - $maxAchievableTotal) > 0.01) {
            throw new InvalidArgumentException("Validation Error: Test definition total score ({$test->total_score}) is inconsistent with marking rules maximum achievable score ({$maxAchievableTotal}).");
        }

        $answers = $data['answers'] ?? null;
        if (!is_array($answers)) {
            throw new InvalidArgumentException("Validation Error: Native marking requires submitted 'answers' map.");
        }

        $correct = 0;
        $incorrect = 0;
        $unattempted = 0;
        $incorrectSubTopics = [];

        foreach ($answerKey as $qNum => $expectedAns) {
            $userAns = $answers[$qNum] ?? null;
            if ($userAns === null || $userAns === '') {
                $unattempted++;
            } elseif (strtoupper(trim((string) $userAns)) === strtoupper(trim((string) $expectedAns))) {
                $correct++;
            } else {
                $incorrect++;
                if (!empty($test->sub_topic_id) && !in_array((int) $test->sub_topic_id, $incorrectSubTopics, true)) {
                    $incorrectSubTopics[] = (int) $test->sub_topic_id;
                }
            }
        }

        $totalQuestions = count($answerKey);
        $calculatedScore = ($correct * $correctMarks) - ($incorrect * $negativeMarks) + ($unattempted * $unattemptedMarks);
        $totalMaxMarks = (float) ($test->total_score > 0 ? $test->total_score : ($totalQuestions * $correctMarks));
        $percentage = $totalMaxMarks > 0 ? ($calculatedScore / $totalMaxMarks) * 100 : 0.0;

        // Reject client score and count overrides
        if (isset($data['score_obtained']) && is_numeric($data['score_obtained'])) {
            $clientScore = (float) $data['score_obtained'];
            if (abs($clientScore - $calculatedScore) > 0.001) {
                throw new InvalidArgumentException("Validation Error: Client score override rejected. Native score ({$calculatedScore}) must be authoritatively calculated server-side.");
            }
        }
        if (isset($data['correct_count']) && is_numeric($data['correct_count'])) {
            $clientCorrect = $this->validateIntegerCount($data['correct_count'], 'correct_count');
            if ($clientCorrect !== $correct) {
                throw new InvalidArgumentException("Validation Error: Client correct count override rejected. Native correct count ({$correct}) must be authoritatively calculated server-side.");
            }
        }
        if (isset($data['incorrect_count']) && is_numeric($data['incorrect_count'])) {
            $clientIncorrect = $this->validateIntegerCount($data['incorrect_count'], 'incorrect_count');
            if ($clientIncorrect !== $incorrect) {
                throw new InvalidArgumentException("Validation Error: Client incorrect count override rejected. Native incorrect count ({$incorrect}) must be authoritatively calculated server-side.");
            }
        }
        if (isset($data['unattempted_count']) && is_numeric($data['unattempted_count'])) {
            $clientUnattempted = $this->validateIntegerCount($data['unattempted_count'], 'unattempted_count');
            if ($clientUnattempted !== $unattempted) {
                throw new InvalidArgumentException("Validation Error: Client unattempted count override rejected. Native unattempted count ({$unattempted}) must be authoritatively calculated server-side.");
            }
        }

        $timeTaken = isset($data['time_taken_seconds']) && is_numeric($data['time_taken_seconds']) ? (int) $data['time_taken_seconds'] : 0;
        $attemptDate = sanitize_text_field($data['attempt_date'] ?? date('Y-m-d'));
        $testSource = 'Native Platform';
        $testScope = !empty($test->sub_topic_id) ? 'chapter_test' : (!empty($test->subject_id) ? 'subject_test' : 'full_syllabus');
        $subjectStream = sanitize_text_field($data['subject_stream'] ?? 'JEE');

        $sortedIncorrect = $incorrectSubTopics;
        sort($sortedIncorrect);

        // Canonical request fingerprint covering every meaningful persisted field
        $fingerprint = [
            'student_id' => $studentId,
            'test_id' => $testId,
            'submission_type' => 'native',
            'answers' => $answers,
            'attempt_date' => $attemptDate,
            'time_taken_seconds' => $timeTaken,
            'test_scope' => $testScope,
            'subject_id' => (int) $test->subject_id,
            'topic_id' => (int) $test->topic_id,
            'sub_topic_id' => (int) $test->sub_topic_id,
            'subject_stream' => $subjectStream,
            'incorrect_sub_topics' => $sortedIncorrect,
        ];
        $payloadHash = $this->computePayloadHash($fingerprint);

        // Concurrency-safe attempt identity check
        $existingDTO = $this->checkAttemptIdentity($actionId, $studentId, $testId, 'native', $payloadHash);
        if ($existingDTO) {
            return $existingDTO;
        }

        $metaPayload = [
            'sub_topics' => $incorrectSubTopics,
            'action_id' => $actionId,
            'entry_type' => 'native_server_marked',
            'is_verified' => true,
            'provenance' => 'native:server_marked',
            'validation_mode' => 'trusted_scheme',
        ];

        $attemptData = [
            'student_id' => $studentId,
            'test_id' => $testId,
            'correct_count' => $correct,
            'incorrect_count' => $incorrect,
            'unattempted_count' => $unattempted,
            'score_obtained' => $calculatedScore,
            'score_percentage' => round($percentage, 2),
            'time_taken_seconds' => $timeTaken,
            'attempt_date' => $attemptDate,
            'test_source' => $testSource,
            'is_manual' => 0,
            'max_marks' => $totalMaxMarks,
            'incorrect_sub_topics' => json_encode($metaPayload),
            'submitted_at' => current_time('mysql'),
            'subject_id' => (int) $test->subject_id,
            'topic_id' => (int) $test->topic_id,
            'sub_topic_id' => (int) $test->sub_topic_id,
            'test_name_custom' => (string) $test->test_name,
            'test_type' => (string) $test->test_type,
            'test_scope' => $testScope,
        ];

        return $this->persistAttemptAndOutboxAtomically(
            $studentId,
            $testId,
            'native',
            $actionId,
            $payloadHash,
            $attemptData,
            $incorrectSubTopics,
            $data
        );
    }

    /**
     * Submit and calculate a test attempt.
     * Routes native requests to authoritative server marking.
     * Enforces provenance, bounds, count consistency, and valid zero/negative scores on external results.
     *
     * @param int   $studentId
     * @param array $data
     * @return TestAttemptDTO
     * @throws ActionConflictException|InvalidArgumentException|Exception
     */
    public function submitAttempt(int $studentId, array $data): TestAttemptDTO {
        $actionId = !empty($data['action_id']) ? sanitize_text_field($data['action_id']) : (!empty($data['idempotency_key']) ? sanitize_text_field($data['idempotency_key']) : '');
        if (empty($actionId)) {
            throw new InvalidArgumentException("Validation Error: Retry-stable action identity ('action_id') is required.");
        }

        $isNative = !empty($data['is_native']) || (!empty($data['entry_type']) && $data['entry_type'] === 'native_server_marked' && isset($data['answers']));
        if ($isNative) {
            return $this->submitNativeAttempt($studentId, $data);
        }

        // Masquerade protection: external results cannot masquerade as native or verified
        if (isset($data['is_verified']) && (bool) $data['is_verified'] === true) {
            throw new InvalidArgumentException("Validation Error: External test results cannot claim server verification or masquerade as native attempts.");
        }
        if (isset($data['entry_type']) && $data['entry_type'] === 'native_server_marked') {
            throw new InvalidArgumentException("Validation Error: External test results cannot claim server verification or masquerade as native attempts.");
        }

        $testId = (int) ($data['test_id'] ?? 0);
        if ($testId <= 0) {
            throw new InvalidArgumentException("Validation Error: Valid test ID required.");
        }
        $test = $this->repository->find($testId);
        if (!$test) {
            throw new InvalidArgumentException("Target test definition not found.");
        }

        // Question count integer validation (reject fractional counts!)
        if (!isset($data['correct_count']) || !isset($data['incorrect_count']) || !isset($data['unattempted_count'])) {
            throw new InvalidArgumentException("Validation Error: Missing question counts.");
        }
        $correct = $this->validateIntegerCount($data['correct_count'], 'correct_count');
        $incorrect = $this->validateIntegerCount($data['incorrect_count'], 'incorrect_count');
        $unattempted = $this->validateIntegerCount($data['unattempted_count'], 'unattempted_count');

        $totalQuestions = (int) $test->total_questions;
        if (($correct + $incorrect + $unattempted) !== $totalQuestions) {
            throw new InvalidArgumentException("Validation Error: Sum of correct, incorrect, and unattempted questions ({$correct}+{$incorrect}+{$unattempted}) does not match total questions ({$totalQuestions}).");
        }

        // Numeric score validation
        if (!isset($data['score_obtained']) || !is_numeric($data['score_obtained'])) {
            throw new InvalidArgumentException("Validation Error: Score obtained must be numeric.");
        }
        $scoreObtained = (float) $data['score_obtained'];
        $totalScore = (float) $test->total_score;
        if ($totalScore <= 0) {
            throw new InvalidArgumentException("Validation Error: Maximum marks must be greater than zero.");
        }

        // Paper's absolute maximum: Always enforce the paper's absolute maximum!
        if ($scoreObtained > $totalScore) {
            throw new InvalidArgumentException("Validation Error: Score obtained ({$scoreObtained}) cannot exceed total score ({$totalScore}).");
        }

        // Marking rules & score validation:
        // Request-supplied marking rules must not override authoritative rules!
        $authoritativeRules = self::$markingSchemes[$testId]['rules'] ?? null;
        $hasAuthoritative = !empty($authoritativeRules) && is_array($authoritativeRules) && isset($authoritativeRules['correct_marks']);

        if ($hasAuthoritative) {
            // Reject client overrides to authoritative marking rules
            if (isset($data['marking_rules']) && is_array($data['marking_rules'])) {
                $clientCorrect = (float) ($data['marking_rules']['correct_marks'] ?? 0);
                if (abs($clientCorrect - (float) $authoritativeRules['correct_marks']) > 0.001) {
                    throw new InvalidArgumentException("Validation Error: Request-supplied marking rules cannot override authoritative marking rules for test ID {$testId}.");
                }
            }

            $rules = $authoritativeRules;
            $correctMarks = (float) $rules['correct_marks'];
            $negativeMarks = (float) ($rules['negative_marks'] ?? 1.0);
            $unattemptedMarks = (float) ($rules['unattempted_marks'] ?? 0.0);

            // For a known uniform scheme, validate score against actual calculation
            $expectedScore = ($correct * $correctMarks) - ($incorrect * $negativeMarks) + ($unattempted * $unattemptedMarks);
            if (abs($scoreObtained - $expectedScore) > 0.001) {
                throw new InvalidArgumentException("Validation Error: Submitted score ({$scoreObtained}) does not match authoritative scheme calculation ({$expectedScore}).");
            }
            $validationMode = 'trusted_scheme';
        } elseif (isset($data['marking_rules']) && is_array($data['marking_rules']) && isset($data['marking_rules']['correct_marks'])) {
            $rules = $data['marking_rules'];
            $correctMarks = (float) $rules['correct_marks'];
            $negativeMarks = (float) ($rules['negative_marks'] ?? 0.0);
            $unattemptedMarks = (float) ($rules['unattempted_marks'] ?? 0.0);

            if ($correctMarks <= 0) {
                throw new InvalidArgumentException("Validation Error: Configured correct_marks must be greater than zero.");
            }
            if ($negativeMarks < 0) {
                throw new InvalidArgumentException("Validation Error: Configured negative_marks cannot be negative.");
            }

            // For known uniform scheme, validate score against actual calculation
            $expectedScore = ($correct * $correctMarks) - ($incorrect * $negativeMarks) + ($unattempted * $unattemptedMarks);
            if (abs($scoreObtained - $expectedScore) > 0.001) {
                throw new InvalidArgumentException("Validation Error: Submitted score ({$scoreObtained}) does not match scheme calculation ({$expectedScore}).");
            }
            // Client-reported external rules must remain explicitly unverified!
            $validationMode = 'unverified_client_rules';
        } else {
            // Basic range validation for external papers with unknown rules:
            if ($scoreObtained < -$totalScore) {
                throw new InvalidArgumentException("Validation Error: Score obtained ({$scoreObtained}) is below absolute negative score bound (-{$totalScore}).");
            }
            $validationMode = 'basic_bounds';
        }

        if ($correct === 0 && $incorrect === 0 && $unattempted === $totalQuestions && $scoreObtained != 0.0) {
            throw new InvalidArgumentException("Validation Error: All questions unattempted must result in a score of zero.");
        }

        $percentage = ($scoreObtained / $totalScore) * 100;
        $timeTaken = isset($data['time_taken_seconds']) && is_numeric($data['time_taken_seconds']) ? (int) $data['time_taken_seconds'] : 0;
        $attemptDate = sanitize_text_field($data['attempt_date'] ?? date('Y-m-d'));
        $testScope = !empty($test->sub_topic_id) ? 'chapter_test' : (!empty($test->subject_id) ? 'subject_test' : 'full_syllabus');
        $stream = sanitize_text_field($data['subject_stream'] ?? 'JEE');

        $incorrectSubTopics = is_array($data['incorrect_sub_topics'] ?? null)
            ? array_map('intval', $data['incorrect_sub_topics'])
            : [];

        if ($incorrect > 0 && !empty($test->sub_topic_id) && !in_array((int) $test->sub_topic_id, $incorrectSubTopics, true)) {
            $incorrectSubTopics[] = (int) $test->sub_topic_id;
        }

        $sortedIncorrect = $incorrectSubTopics;
        sort($sortedIncorrect);

        $allowedSources = ['Coaching Test', 'School Test', 'Mock Test', 'PYQ Test', 'Self Practice Test', 'Custom'];
        $testSource = sanitize_text_field($data['test_source'] ?? 'Custom');
        if (!in_array($testSource, $allowedSources, true)) {
            $testSource = 'Custom';
        }

        // Canonical request fingerprint covering every meaningful persisted field
        $fingerprint = [
            'student_id' => $studentId,
            'test_id' => $testId,
            'submission_type' => 'standard',
            'correct_count' => $correct,
            'incorrect_count' => $incorrect,
            'unattempted_count' => $unattempted,
            'score_obtained' => $scoreObtained,
            'test_source' => $testSource,
            'attempt_date' => $attemptDate,
            'time_taken_seconds' => $timeTaken,
            'test_scope' => $testScope,
            'subject_id' => (int) $test->subject_id,
            'topic_id' => (int) $test->topic_id,
            'sub_topic_id' => (int) $test->sub_topic_id,
            'subject_stream' => $stream,
            'incorrect_sub_topics' => $sortedIncorrect,
        ];
        $payloadHash = $this->computePayloadHash($fingerprint);

        // Concurrency-safe attempt identity check
        $existingDTO = $this->checkAttemptIdentity($actionId, $studentId, $testId, 'standard', $payloadHash);
        if ($existingDTO) {
            return $existingDTO;
        }

        // Metadata payload
        $metaPayload = [
            'sub_topics' => $incorrectSubTopics,
            'action_id' => $actionId,
            'entry_type' => 'external_logged',
            'is_verified' => false,
            'provenance' => 'external:' . $testSource,
            'validation_mode' => $validationMode,
        ];

        // Preserve definition taxonomy & metadata
        $attemptData = [
            'student_id' => $studentId,
            'test_id' => $testId,
            'correct_count' => $correct,
            'incorrect_count' => $incorrect,
            'unattempted_count' => $unattempted,
            'score_obtained' => $scoreObtained,
            'score_percentage' => round($percentage, 2),
            'time_taken_seconds' => $timeTaken,
            'attempt_date' => $attemptDate,
            'test_source' => $testSource,
            'is_manual' => 1,
            'max_marks' => $totalScore,
            'incorrect_sub_topics' => json_encode($metaPayload),
            'submitted_at' => current_time('mysql'),
            'subject_id' => (int) $test->subject_id,
            'topic_id' => (int) $test->topic_id,
            'sub_topic_id' => (int) $test->sub_topic_id,
            'test_name_custom' => (string) $test->test_name,
            'test_type' => (string) $test->test_type,
            'test_scope' => !empty($test->sub_topic_id) ? 'chapter_test' : (!empty($test->subject_id) ? 'subject_test' : 'full_syllabus'),
        ];

        return $this->persistAttemptAndOutboxAtomically(
            $studentId,
            $testId,
            'standard',
            $actionId,
            $payloadHash,
            $attemptData,
            $incorrectSubTopics,
            $data
        );
    }

    /**
     * Submit and calculate a manual test attempt.
     * Accepts valid zero scores and valid negative scores within bounds.
     * Enforces external provenance and prevents masquerading.
     *
     * @param int   $studentId
     * @param array $data
     * @return TestAttemptDTO
     * @throws ActionConflictException|InvalidArgumentException|Exception
     */
    public function submitManualAttempt(int $studentId, array $data): TestAttemptDTO {
        $actionId = !empty($data['action_id']) ? sanitize_text_field($data['action_id']) : (!empty($data['idempotency_key']) ? sanitize_text_field($data['idempotency_key']) : '');
        if (empty($actionId)) {
            throw new InvalidArgumentException("Validation Error: Retry-stable action identity ('action_id') is required.");
        }

        // Masquerade protection: external manual test results cannot claim server verification or native entry type
        if (isset($data['is_verified']) && (bool) $data['is_verified'] === true) {
            throw new InvalidArgumentException("Validation Error: External manual test results cannot claim server verification or masquerade as native attempts.");
        }
        if (isset($data['entry_type']) && $data['entry_type'] === 'native_server_marked') {
            throw new InvalidArgumentException("Validation Error: External manual test results cannot claim server verification or masquerade as native attempts.");
        }

        $testName = sanitize_text_field($data['test_name'] ?? '');
        if (empty($testName)) {
            throw new InvalidArgumentException("Validation Error: Test name is required.");
        }

        $attemptDate = sanitize_text_field($data['attempt_date'] ?? date('Y-m-d'));
        $testScope = sanitize_text_field($data['test_scope'] ?? 'full_syllabus');
        $testSource = sanitize_text_field($data['test_source'] ?? 'Other');

        $allowedScopes = ['full_syllabus', 'subject_test', 'chapter_test'];
        if (!in_array($testScope, $allowedScopes, true)) {
            throw new InvalidArgumentException("Validation Error: Invalid test scope.");
        }

        $allowedSources = ['Allen', 'Aakash', 'PW', 'School', 'Self Practice', 'Other'];
        if (!in_array($testSource, $allowedSources, true)) {
            $testSource = 'Other';
        }

        if (!isset($data['max_marks']) || !is_numeric($data['max_marks'])) {
            throw new InvalidArgumentException("Validation Error: Maximum marks must be numeric.");
        }
        $max = (float) $data['max_marks'];
        if ($max <= 0) {
            throw new InvalidArgumentException("Validation Error: Maximum marks must be greater than zero.");
        }

        $physics = null;
        $chemistry = null;
        $mathBio = null;
        $scoreObtained = 0.0;
        $subjectId = 0;
        $topicId = 0;
        $subTopicId = 0;

        $validationMode = 'basic_bounds';
        if ($testScope === 'full_syllabus') {
            if (!isset($data['physics_marks']) || !is_numeric($data['physics_marks']) ||
                !isset($data['chemistry_marks']) || !is_numeric($data['chemistry_marks']) ||
                !isset($data['math_bio_marks']) || !is_numeric($data['math_bio_marks'])) {
                throw new InvalidArgumentException("Validation Error: Subject marks must be numeric.");
            }
            $physics = (float) $data['physics_marks'];
            $chemistry = (float) $data['chemistry_marks'];
            $mathBio = (float) $data['math_bio_marks'];
            $scoreObtained = $physics + $chemistry + $mathBio;

            // Enforce configured section maxima where available
            $sectionMaxima = $data['section_maxima'] ?? null;
            $sectionMax = isset($data['section_max']) && is_numeric($data['section_max']) ? (float) $data['section_max'] : null;

            if (is_array($sectionMaxima)) {
                $pMax = isset($sectionMaxima['physics']) && is_numeric($sectionMaxima['physics']) ? (float) $sectionMaxima['physics'] : $max;
                $cMax = isset($sectionMaxima['chemistry']) && is_numeric($sectionMaxima['chemistry']) ? (float) $sectionMaxima['chemistry'] : $max;
                $mbMax = isset($sectionMaxima['math_bio']) && is_numeric($sectionMaxima['math_bio']) ? (float) $sectionMaxima['math_bio'] : $max;

                if ($physics > $pMax) {
                    throw new InvalidArgumentException("Validation Error: Physics marks ({$physics}) exceed configured section maximum ({$pMax}).");
                }
                if ($chemistry > $cMax) {
                    throw new InvalidArgumentException("Validation Error: Chemistry marks ({$chemistry}) exceed configured section maximum ({$cMax}).");
                }
                if ($mathBio > $mbMax) {
                    throw new InvalidArgumentException("Validation Error: Mathematics/Biology marks ({$mathBio}) exceed configured section maximum ({$mbMax}).");
                }
                $validationMode = 'unverified_section_bounds';
            } elseif ($sectionMax !== null && $sectionMax > 0) {
                if ($physics > $sectionMax) {
                    throw new InvalidArgumentException("Validation Error: Physics marks ({$physics}) exceed configured section maximum ({$sectionMax}).");
                }
                if ($chemistry > $sectionMax) {
                    throw new InvalidArgumentException("Validation Error: Chemistry marks ({$chemistry}) exceed configured section maximum ({$sectionMax}).");
                }
                if ($mathBio > $sectionMax) {
                    throw new InvalidArgumentException("Validation Error: Mathematics/Biology marks ({$mathBio}) exceed configured section maximum ({$sectionMax}).");
                }
                $validationMode = 'unverified_section_bounds';
            } else {
                $validationMode = 'basic_bounds';
            }

            // Subject marks bounds
            if ($physics > $max || $chemistry > $max || $mathBio > $max) {
                throw new InvalidArgumentException("Validation Error: Individual subject marks cannot exceed maximum marks ({$max}).");
            }
            if ($physics < -$max || $chemistry < -$max || $mathBio < -$max) {
                throw new InvalidArgumentException("Validation Error: Individual subject marks are below minimum allowed negative bound (-{$max}).");
            }

            if ($scoreObtained > $max) {
                throw new InvalidArgumentException("Validation Error: Total marks obtained ({$scoreObtained}) exceeds maximum marks ({$max}).");
            }
            if ($scoreObtained < -$max) {
                throw new InvalidArgumentException("Validation Error: Total marks obtained ({$scoreObtained}) is below minimum allowed negative bound (-{$max}).");
            }

            // Consistency with explicit score_obtained if passed
            if (isset($data['score_obtained']) && is_numeric($data['score_obtained'])) {
                $clientScore = (float) $data['score_obtained'];
                if (abs($clientScore - $scoreObtained) > 0.001) {
                    throw new InvalidArgumentException("Validation Error: Total score obtained ({$clientScore}) does not match sum of subject marks ({$scoreObtained}).");
                }
            }
        } else {
            if (!isset($data['score_obtained']) || !is_numeric($data['score_obtained'])) {
                throw new InvalidArgumentException("Validation Error: Score obtained must be numeric.");
            }
            $scoreObtained = (float) $data['score_obtained'];
            if ($scoreObtained > $max) {
                throw new InvalidArgumentException("Validation Error: Obtained score ({$scoreObtained}) must be less than or equal to maximum score ({$max}).");
            }
            if ($scoreObtained < -$max) {
                throw new InvalidArgumentException("Validation Error: Obtained score ({$scoreObtained}) is below minimum allowed negative bound (-{$max}).");
            }

            $subjectId = (int) ($data['subject_id'] ?? 0);
            if ($subjectId <= 0) {
                throw new InvalidArgumentException("Validation Error: Subject selection is required.");
            }

            if ($testScope === 'chapter_test') {
                $topicId = (int) ($data['topic_id'] ?? 0);
                $subTopicId = (int) ($data['sub_topic_id'] ?? 0);
                if ($topicId <= 0 || $subTopicId <= 0) {
                    throw new InvalidArgumentException("Validation Error: Topic and Subtopic selections are required.");
                }
            }
        }

        $percentage = ($scoreObtained / $max) * 100;
        $timeTaken = isset($data['time_taken_seconds']) && is_numeric($data['time_taken_seconds']) ? (int) $data['time_taken_seconds'] : 0;
        $testType = sanitize_text_field($data['test_type'] ?? 'Mock Test');
        $subjectStream = sanitize_text_field($data['subject_stream'] ?? 'JEE');

        $incorrectSubTopics = isset($data['incorrect_sub_topics']) && is_array($data['incorrect_sub_topics'])
            ? array_map('intval', $data['incorrect_sub_topics'])
            : [];

        if ($testScope === 'chapter_test' && $subTopicId > 0 && empty($incorrectSubTopics)) {
            $incorrectSubTopics = ($scoreObtained < $max) ? [(int) $subTopicId] : [];
        }

        $sortedIncorrect = $incorrectSubTopics;
        sort($sortedIncorrect);

        // Canonical request fingerprint covering every meaningful persisted field
        $fingerprint = [
            'student_id' => $studentId,
            'test_id' => 0,
            'submission_type' => 'manual',
            'test_scope' => $testScope,
            'test_name' => $testName,
            'max_marks' => $max,
            'score_obtained' => $scoreObtained,
            'physics_marks' => $physics,
            'chemistry_marks' => $chemistry,
            'math_bio_marks' => $mathBio,
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'test_source' => $testSource,
            'attempt_date' => $attemptDate,
            'time_taken_seconds' => $timeTaken,
            'subject_stream' => $subjectStream,
            'incorrect_sub_topics' => $sortedIncorrect,
        ];
        $payloadHash = $this->computePayloadHash($fingerprint);

        // Concurrency-safe attempt identity check
        $existingDTO = $this->checkAttemptIdentity($actionId, $studentId, 0, 'manual', $payloadHash);
        if ($existingDTO) {
            return $existingDTO;
        }

        $metaPayload = [
            'sub_topics' => $incorrectSubTopics,
            'action_id' => $actionId,
            'entry_type' => 'external_logged',
            'is_verified' => false,
            'provenance' => 'external:' . $testSource,
            'validation_mode' => $validationMode,
        ];

        $attemptData = [
            'student_id' => $studentId,
            'test_id' => 0,
            'correct_count' => 0,
            'incorrect_count' => count($incorrectSubTopics),
            'unattempted_count' => 0,
            'score_obtained' => $scoreObtained,
            'score_percentage' => round($percentage, 2),
            'time_taken_seconds' => $timeTaken,
            'attempt_date' => $attemptDate,
            'test_source' => $testSource,
            'is_manual' => 1,
            'test_name_custom' => $testName,
            'test_type' => $testType,
            'subject_stream' => $subjectStream,
            'physics_marks' => $physics,
            'chemistry_marks' => $chemistry,
            'math_bio_marks' => $mathBio,
            'max_marks' => $max,
            'incorrect_sub_topics' => json_encode($metaPayload),
            'submitted_at' => current_time('mysql'),
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'test_scope' => $testScope
        ];

        return $this->persistAttemptAndOutboxAtomically(
            $studentId,
            0,
            'manual',
            $actionId,
            $payloadHash,
            $attemptData,
            $incorrectSubTopics,
            $data
        );
    }

    /**
     * Get student test history.
     *
     * @param int   $studentId
     * @param array $filters
     * @return array Array of TestAttemptDTOs
     */
    public function getStudentHistory(int $studentId, array $filters = []): array {
        $results = $this->repository->getHistory($studentId, $filters);
        $dtos = [];
        foreach ($results as $row) {
            $dtos[] = new TestAttemptDTO((array) $row);
        }
        return $dtos;
    }

    /**
     * Get student performance summary.
     *
     * @param int $studentId
     * @return TestSummaryDTO
     */
    public function getStudentSummary(int $studentId): TestSummaryDTO {
        $summary = $this->repository->getStatsSummary($studentId);
        return new TestSummaryDTO($summary);
    }

    /**
     * Get a specific attempt's details.
     *
     * @param int $scoreId
     * @return TestAttemptDTO|null
     */
    public function getAttemptDetail(int $scoreId): ?TestAttemptDTO {
        $row = $this->repository->getAttemptDetail($scoreId);
        return $row ? new TestAttemptDTO((array) $row) : null;
    }

    /**
     * Delete a test record.
     *
     * @param int $adminId
     * @param int $testId
     * @return bool
     * @throws Exception
     */
    public function deleteTest(int $adminId, int $testId): bool {
        $test = $this->repository->find($testId);
        if (!$test) {
            throw new Exception("Test definition not found.");
        }

        $result = $this->repository->delete($testId);
        if ($result) {
            $this->dispatcher->dispatch(new TestDeleted($adminId, ['test_id' => $testId]));
        }
        return $result;
    }

    /**
     * Helper: Dispatch to Question Analysis extension hook if configured.
     *
     * @param int   $insertedId
     * @param array $incorrectSubTopics
     * @return void
     */
    protected function triggerAnalysisHook(int $insertedId, array $incorrectSubTopics): void {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)) {
            try {
                $analysisService = $container->make(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class);
                $analysisService->analyzeAttempt($insertedId, $incorrectSubTopics);
            } catch (Exception $e) {
                error_log("CNM Question Analysis Extension Hook Error: " . $e->getMessage());
            }
        }
    }

    /**
     * Helper: Trigger Weakness Radar analysis for flagged sub-topics.
     *
     * @param int   $studentId
     * @param array $incorrectSubTopics
     * @return void
     */
    protected function triggerWeaknessRadar(int $studentId, array $incorrectSubTopics): void {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)) {
            try {
                $weaknessService = $container->make(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);
                foreach ($incorrectSubTopics as $subTopicId) {
                    $weaknessService->evaluateSubTopicGap($studentId, (int) $subTopicId);
                }

                global $wpdb;
                $table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';
                $activeWeaknesses = $wpdb->get_col($wpdb->prepare(
                    "SELECT sub_topic_id FROM {$table_weakness} WHERE student_id = %d AND node_status = 'Active'",
                    $studentId
                )) ?: [];

                foreach ($activeWeaknesses as $subTopicId) {
                    if (!in_array((int) $subTopicId, $incorrectSubTopics, true)) {
                        $weaknessService->evaluateSubTopicGap($studentId, (int) $subTopicId);
                    }
                }
            } catch (Exception $e) {
                error_log("CNM Weakness Radar Trigger Error: " . $e->getMessage());
            }
        }
    }

    /**
     * Helper: Award XP for completed test attempt.
     *
     * @param int $studentId
     * @param int $insertedId
     * @return void
     */
    protected function awardAttemptXP(int $studentId, int $insertedId): void {
        $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
        if ($xpService) {
            try {
                $xpService->awardXP(
                    $studentId,
                    \CNM\Dashboard\Services\XPPolicy::TEST,
                    'test',
                    (string) $insertedId
                );
            } catch (\Throwable $e) {
                // If already awarded due to concurrent race or duplicate key, treat as idempotent success
                if (!str_contains($e->getMessage(), 'Duplicate entry') && !str_contains($e->getMessage(), 'unique_student_source')) {
                    throw $e;
                }
            }
        }
    }
}
