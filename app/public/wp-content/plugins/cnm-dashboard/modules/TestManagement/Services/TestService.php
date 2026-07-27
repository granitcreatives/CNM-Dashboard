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
use Exception;

/**
 * Service orchestrating core test business calculations and validations.
 */
class TestService {
    protected TestRepository $repository;
    protected EventDispatcherInterface $dispatcher;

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

        // Dispatch structural creation event
        $this->dispatcher->dispatch(new TestCreated($adminId, $dto->toArray()));

        return $dto;
    }

    /**
     * Submit and calculate a new test attempt.
     *
     * @param int   $studentId
     * @param array $data
     * @return TestAttemptDTO
     * @throws Exception
     */
    public function submitAttempt(int $studentId, array $data): TestAttemptDTO {
        $testId = (int) $data['test_id'];
        $test = $this->repository->find($testId);
        if (!$test) {
            throw new Exception("Target test definition not found.");
        }

        $correct = (int) $data['correct_count'];
        $incorrect = (int) $data['incorrect_count'];
        $unattempted = (int) $data['unattempted_count'];
        $timeTaken = (int) $data['time_taken_seconds'];
        $attemptDate = sanitize_text_field($data['attempt_date'] ?? date('Y-m-d'));

        if ($correct === 0 && $incorrect === 0 && $unattempted === 0) {
            throw new Exception("Validation Error: Accidental submission detected. All question counts cannot be zero.");
        }

        // Validation rule: sum of questions matches total
        if (($correct + $incorrect + $unattempted) !== (int) $test->total_questions) {
            throw new Exception("Validation Error: Sum of correct, incorrect, and unattempted questions ({$correct}+{$incorrect}+{$unattempted}) does not match total questions (" . $test->total_questions . ").");
        }

        $scoreObtained = (float) $data['score_obtained'];
        if ((float) $test->total_score <= 0) {
            throw new Exception("Validation Error: Maximum marks must be greater than zero.");
        }
        if ($scoreObtained < 0 || $scoreObtained > (float) $test->total_score) {
            throw new Exception("Validation Error: Score obtained must be between 0 and " . $test->total_score);
        }
        if ($scoreObtained == 0.0) {
            throw new Exception("Validation Error: Accidental submission detected. Obtained score cannot be zero.");
        }

        $percentage = ($scoreObtained / (float) $test->total_score) * 100;
        
        $incorrectSubTopics = is_array($data['incorrect_sub_topics'] ?? null) 
            ? $data['incorrect_sub_topics'] 
            : [];
        
        // Weakness Detection Support: If incorrect answers, flag main sub-topic as weak
        if ($incorrect > 0 && !in_array($test->sub_topic_id, $incorrectSubTopics)) {
            $incorrectSubTopics[] = (int) $test->sub_topic_id;
        }

        // Validate and filter Test Source input option
        $allowedSources = ['Coaching Test', 'School Test', 'Mock Test', 'PYQ Test', 'Self Practice Test', 'Custom'];
        $testSource = sanitize_text_field($data['test_source'] ?? 'Custom');
        if (!in_array($testSource, $allowedSources, true)) {
            $testSource = 'Custom';
        }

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
            'incorrect_sub_topics' => json_encode($incorrectSubTopics),
            'submitted_at' => current_time('mysql'),
        ];

        $insertedId = $this->repository->saveScoreAttempt($attemptData);
        if (!$insertedId) {
            throw new Exception("Failed to save score attempt.");
        }

        // Question Analysis Extension Hook Integration
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)) {
            try {
                $analysisService = $container->make(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class);
                $analysisService->analyzeAttempt($insertedId, $incorrectSubTopics);
            } catch (\Exception $e) {
                error_log("CNM Question Analysis Extension Hook Error: " . $e->getMessage());
            }
        }

        // Get complete joined row for detailed DTO mapping
        $completeRow = $this->repository->getAttemptDetail($insertedId);
        $dto = new TestAttemptDTO((array) $completeRow);

        // Dispatch domain event to update diagnostic engines
        $this->dispatcher->dispatch(new TestAttemptSubmitted($studentId, $dto->toArray()));

        // Award persistent XP
        $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
        if ($xpService) {
            $xpService->awardXP(
                $studentId,
                \CNM\Dashboard\Services\XPPolicy::TEST,
                'test',
                (string) $insertedId
            );
        }

        return $dto;
    }

    /**
     * Submit and calculate a manual test attempt.
     *
     * @param int   $studentId
     * @param array $data
     * @return TestAttemptDTO
     * @throws Exception
     */
    public function submitManualAttempt(int $studentId, array $data): TestAttemptDTO {
        $testName = sanitize_text_field($data['test_name'] ?? '');
        if (empty($testName)) {
            throw new Exception("Validation Error: Test name is required.");
        }

        $attemptDate = sanitize_text_field($data['attempt_date'] ?? date('Y-m-d'));
        $testScope = sanitize_text_field($data['test_scope'] ?? 'full_syllabus');
        $testSource = sanitize_text_field($data['test_source'] ?? 'Other');

        $allowedScopes = ['full_syllabus', 'subject_test', 'chapter_test'];
        if (!in_array($testScope, $allowedScopes, true)) {
            throw new Exception("Validation Error: Invalid test scope.");
        }

        $allowedSources = ['Allen', 'Aakash', 'PW', 'School', 'Self Practice', 'Other'];
        if (!in_array($testSource, $allowedSources, true)) {
            $testSource = 'Other';
        }

        $physics = null;
        $chemistry = null;
        $mathBio = null;
        $max = (float) ($data['max_marks'] ?? 300.0);
        $scoreObtained = 0.0;
        $subjectId = 0;
        $topicId = 0;
        $subTopicId = 0;

        if ($max <= 0) {
            throw new Exception("Validation Error: Maximum marks must be greater than zero.");
        }

        if ($testScope === 'full_syllabus') {
            $physics = (float) ($data['physics_marks'] ?? 0.0);
            $chemistry = (float) ($data['chemistry_marks'] ?? 0.0);
            $mathBio = (float) ($data['math_bio_marks'] ?? 0.0);
            $scoreObtained = $physics + $chemistry + $mathBio;

            if ($physics === 0.0 && $chemistry === 0.0 && $mathBio === 0.0) {
                throw new Exception("Validation Error: Accidental submission detected. All subject marks obtained cannot be zero.");
            }
            if ($physics < 0 || $chemistry < 0 || $mathBio < 0) {
                throw new Exception("Validation Error: Marks obtained cannot be negative.");
            }
        } else {
            $scoreObtained = (float) ($data['score_obtained'] ?? 0.0);
            if ($scoreObtained < 0) {
                throw new Exception("Validation Error: Score obtained cannot be negative.");
            }
            if ($scoreObtained === 0.0) {
                throw new Exception("Validation Error: Accidental submission detected. Obtained score cannot be zero.");
            }

            $subjectId = (int) ($data['subject_id'] ?? 0);
            if ($subjectId <= 0) {
                throw new Exception("Validation Error: Subject selection is required.");
            }

            if ($testScope === 'chapter_test') {
                $topicId = (int) ($data['topic_id'] ?? 0);
                $subTopicId = (int) ($data['sub_topic_id'] ?? 0);
                if ($topicId <= 0 || $subTopicId <= 0) {
                    throw new Exception("Validation Error: Topic and Subtopic selections are required.");
                }
            }
        }

        if ($scoreObtained > $max) {
            throw new Exception("Validation Error: Obtained score ({$scoreObtained}) must be less than or equal to maximum score ({$max}).");
        }

        $percentage = ($scoreObtained / $max) * 100;
        
        $incorrectSubTopics = isset($data['incorrect_sub_topics']) && is_array($data['incorrect_sub_topics']) 
            ? array_map('intval', $data['incorrect_sub_topics']) 
            : [];

        if ($testScope === 'chapter_test' && $subTopicId > 0) {
            $incorrectSubTopics = ($scoreObtained < $max) ? [(int) $subTopicId] : [];
        }

        $testType = sanitize_text_field($data['test_type'] ?? 'Mock Test');
        $subjectStream = sanitize_text_field($data['subject_stream'] ?? 'JEE');

        $attemptData = [
            'student_id' => $studentId,
            'test_id' => 0,
            'correct_count' => 0,
            'incorrect_count' => count($incorrectSubTopics),
            'unattempted_count' => 0,
            'score_obtained' => $scoreObtained,
            'score_percentage' => round($percentage, 2),
            'time_taken_seconds' => 0,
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
            'incorrect_sub_topics' => json_encode($incorrectSubTopics),
            'submitted_at' => current_time('mysql'),
            'subject_id' => $subjectId,
            'topic_id' => $topicId,
            'sub_topic_id' => $subTopicId,
            'test_scope' => $testScope
        ];

        $insertedId = $this->repository->saveScoreAttempt($attemptData);
        if (!$insertedId) {
            throw new Exception("Failed to save manual score attempt.");
        }

        // Trigger Weakness Radar evaluation for each flagged sub-topic and refresh active gaps
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($container->has(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)) {
            try {
                $weaknessService = $container->make(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);
                
                // 1. Evaluate sub-topics where mistakes were made
                foreach ($incorrectSubTopics as $subTopicId) {
                    $weaknessService->evaluateSubTopicGap($studentId, (int)$subTopicId);
                }

                // 2. Also evaluate any other active weaknesses to check for resolution
                global $wpdb;
                $table_weakness = $wpdb->prefix . 'cnm_weakness_nodes';
                $activeWeaknesses = $wpdb->get_col($wpdb->prepare(
                    "SELECT sub_topic_id FROM {$table_weakness} WHERE student_id = %d AND node_status = 'Active'",
                    $studentId
                )) ?: [];
                
                foreach ($activeWeaknesses as $subTopicId) {
                    if (!in_array((int)$subTopicId, $incorrectSubTopics, true)) {
                        $weaknessService->evaluateSubTopicGap($studentId, (int)$subTopicId);
                    }
                }
            } catch (\Exception $e) {
                error_log("CNM Weakness Radar Trigger Error: " . $e->getMessage());
            }
        }

        // Return complete DTO
        $completeRow = $this->repository->getAttemptDetail($insertedId);
        $dto = new TestAttemptDTO((array) $completeRow);

        $this->dispatcher->dispatch(new TestAttemptSubmitted($studentId, $dto->toArray()));

        // Award persistent XP
        $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
        if ($xpService) {
            $xpService->awardXP(
                $studentId,
                \CNM\Dashboard\Services\XPPolicy::TEST,
                'test',
                (string) $insertedId
            );
        }

        return $dto;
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
}
