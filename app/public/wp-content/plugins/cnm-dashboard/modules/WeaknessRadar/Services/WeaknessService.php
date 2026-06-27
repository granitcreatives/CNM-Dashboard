<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\Services;

use CNM\Dashboard\Contracts\EventDispatcherInterface;
use CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface;
use CNM\Dashboard\Modules\WeaknessRadar\Database\WeaknessRepository;
use CNM\Dashboard\Modules\WeaknessRadar\DTOs\WeaknessDTO;
use CNM\Dashboard\Modules\WeaknessRadar\Events\WeaknessDetected;
use CNM\Dashboard\Modules\WeaknessRadar\Events\WeaknessUpdated;
use CNM\Dashboard\Modules\WeaknessRadar\Events\WeaknessResolved;
use Exception;

/**
 * Service orchestrating weakness calculations, history updates, and events dispatching.
 */
class WeaknessService implements QuestionAnalysisInterface {
    protected WeaknessRepository $repository;
    protected WeaknessAnalyzer $analyzer;
    protected EventDispatcherInterface $dispatcher;

    /**
     * Constructor.
     *
     * @param WeaknessRepository       $repository
     * @param WeaknessAnalyzer         $analyzer
     * @param EventDispatcherInterface $dispatcher
     */
    public function __construct(
        WeaknessRepository $repository,
        WeaknessAnalyzer $analyzer,
        EventDispatcherInterface $dispatcher
    ) {
        $this->repository = $repository;
        $this->analyzer = $analyzer;
        $this->dispatcher = $dispatcher;
    }

    /**
     * Interface contract: Analyze individual attempts on submission.
     *
     * @param int   $scoreId
     * @param array $questionsData
     * @return void
     */
    public function analyzeAttempt(int $scoreId, array $questionsData): void {
        global $wpdb;
        $table_scores = $wpdb->prefix . 'cnm_test_scores';
        $table_records = $wpdb->prefix . 'cnm_test_records';

        $attemptInfo = $wpdb->get_row($wpdb->prepare(
            "SELECT s.student_id, r.sub_topic_id
             FROM {$table_scores} s
             JOIN {$table_records} r ON s.test_id = r.test_id
             WHERE s.score_id = %d LIMIT 1",
            $scoreId
        ));

        if (!$attemptInfo) {
            return;
        }

        $studentId = (int) $attemptInfo->student_id;
        $subTopicId = (int) $attemptInfo->sub_topic_id;

        $this->evaluateSubTopicGap($studentId, $subTopicId);
    }

    /**
     * Evaluate performance history on a specific sub-topic and update weakness node state.
     *
     * @param int $studentId
     * @param int $subTopicId
     * @return void
     */
    public function evaluateSubTopicGap(int $studentId, int $subTopicId): void {
        $config = [
            'accuracy_threshold' => (float) get_option('cnm_weakness_accuracy_threshold', 75.0),
            'high_severity_limit' => (float) get_option('cnm_weakness_high_severity_limit', 50.0),
            'analysis_window_size' => (int) get_option('cnm_weakness_analysis_window_size', 3),
        ];

        $attempts = $this->repository->getSubTopicAttempts($studentId, $subTopicId, $config['analysis_window_size']);
        if (empty($attempts)) {
            return;
        }

        $analysis = $this->analyzer->analyze($attempts, $config);
        $existing = $this->repository->findBySubTopic($studentId, $subTopicId);

        if (!$existing) {
            if ($analysis['status'] !== 'Resolved') {
                $nodeId = $this->repository->insert([
                    'student_id' => $studentId,
                    'sub_topic_id' => $subTopicId,
                    'gravity' => $analysis['gravity'],
                    'accuracy' => $analysis['accuracy'],
                    'severity' => $analysis['severity'],
                    'confidence_score' => $analysis['confidence_score'],
                    'node_status' => $analysis['status'],
                    'last_incorrect_at' => $analysis['last_incorrect_at'],
                    'last_seen_date' => date('Y-m-d'),
                ]);

                if ($nodeId) {
                    $node = $this->repository->findBySubTopic($studentId, $subTopicId);
                    $dto = new WeaknessDTO((array) $node);
                    $this->dispatcher->dispatch(new WeaknessDetected($studentId, $dto->toArray()));
                }
            }
        } else {
            $statusChanged = ($existing->node_status !== $analysis['status']);
            $accuracyChanged = ((float) $existing->accuracy !== (float) $analysis['accuracy']);
            $severityChanged = ($existing->severity !== $analysis['severity']);

            if ($statusChanged || $accuracyChanged || $severityChanged) {
                $updateData = [
                    'gravity' => $analysis['gravity'],
                    'accuracy' => $analysis['accuracy'],
                    'severity' => $analysis['severity'],
                    'confidence_score' => $analysis['confidence_score'],
                    'node_status' => $analysis['status'],
                    'last_seen_date' => date('Y-m-d'),
                ];
                
                if ($analysis['status'] !== 'Resolved') {
                    $updateData['last_incorrect_at'] = $analysis['last_incorrect_at'];
                }

                $this->repository->update((int) $existing->node_id, $updateData);
                $updatedNode = $this->repository->findBySubTopic($studentId, $subTopicId);
                $dto = new WeaknessDTO((array) $updatedNode);

                if ($statusChanged && $analysis['status'] === 'Resolved') {
                    $incorrectTime = strtotime($existing->last_incorrect_at ?: $existing->last_seen_date);
                    $daysToResolve = max(1, ceil((time() - $incorrectTime) / 86400));
                    
                    $this->repository->saveHistoryRecord([
                        'student_id' => $studentId,
                        'sub_topic_id' => $subTopicId,
                        'duration_days_to_resolve' => $daysToResolve,
                        'resolved_at' => current_time('mysql'),
                    ]);

                    $this->dispatcher->dispatch(new WeaknessResolved($studentId, $dto->toArray()));
                } else {
                    $this->dispatcher->dispatch(new WeaknessUpdated($studentId, $dto->toArray()));
                }
            }
        }
    }

    /**
     * Retrieve student weaknesses list.
     *
     * @param int   $studentId
     * @param array $filters
     * @return array
     */
    public function getStudentWeaknesses(int $studentId, array $filters = []): array {
        $results = $this->repository->getStudentWeaknesses($studentId, $filters);
        $dtos = [];
        foreach ($results as $row) {
            $dtos[] = new WeaknessDTO((array) $row);
        }
        return $dtos;
    }

    /**
     * Get a specific weakness node's details.
     *
     * @param int $studentId
     * @param int $subTopicId
     * @return WeaknessDTO|null
     */
    public function getWeaknessDetail(int $studentId, int $subTopicId): ?WeaknessDTO {
        $row = $this->repository->findBySubTopic($studentId, $subTopicId);
        return $row ? new WeaknessDTO((array) $row) : null;
    }

    /**
     * Get attempt history logs for a specific sub-topic.
     *
     * @param int $studentId
     * @param int $subTopicId
     * @param int $limit
     * @return array
     */
    public function getWeaknessAttemptsList(int $studentId, int $subTopicId, int $limit = 5): array {
        return $this->repository->getSubTopicAttempts($studentId, $subTopicId, $limit);
    }
}
