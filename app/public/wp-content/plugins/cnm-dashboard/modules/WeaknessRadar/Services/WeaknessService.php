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

        // Weakness Radar 2.0 Integration: Academic & Execution Signals
        global $wpdb;

        // 1. Execution Signal: Avoidance Rate Check (Planner reschedules >= 3)
        $reschedules = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT SUM(reschedule_count) FROM {$wpdb->prefix}cnm_study_planners 
             WHERE student_id = %d AND sub_topic_id = %d",
            $studentId, $subTopicId
        ));
        if ($reschedules >= 3 && $analysis['status'] !== 'Resolved') {
            $analysis['severity'] = 'High';
            $analysis['gravity'] = min(100, $analysis['gravity'] + 20);
        }

        // 2. Academic Signal: Chapter Accuracy Gap Check (Topic Avg < 65% on >= 3 attempts)
        $topicInfo = $wpdb->get_row($wpdb->prepare(
            "SELECT topic_id FROM {$wpdb->prefix}cnm_academic_sub_topics WHERE sub_topic_id = %d LIMIT 1",
            $subTopicId
        ));
        if ($topicInfo && $analysis['status'] !== 'Resolved') {
            $topicId = (int) $topicInfo->topic_id;
            $chapterAttempts = $wpdb->get_results($wpdb->prepare(
                "SELECT score_percentage FROM {$wpdb->prefix}cnm_test_scores 
                 WHERE student_id = %d AND topic_id = %d",
                $studentId, $topicId
            ));
            if (count($chapterAttempts) >= 3) {
                $chapterSum = 0.0;
                foreach ($chapterAttempts as $ca) {
                    $chapterSum += (float) $ca->score_percentage;
                }
                $chapterAvg = $chapterSum / count($chapterAttempts);
                if ($chapterAvg < 65.0) {
                    $analysis['severity'] = 'High';
                    $analysis['gravity'] = min(100, $analysis['gravity'] + 30);
                }
            }
        }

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

            $validationApproved = false;
            $awaitingVal = isset($existing->resolved_awaiting_validation) ? (int)$existing->resolved_awaiting_validation : 0;

            if ($existing->node_status === 'Resolved' && $awaitingVal === 1) {
                if ($analysis['status'] === 'Resolved') {
                    $validationApproved = true;
                }
            }

            if ($statusChanged || $accuracyChanged || $severityChanged || $validationApproved) {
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
                    $updateData['resolved_awaiting_validation'] = 0;
                }

                if ($statusChanged && $analysis['status'] === 'Resolved') {
                    $updateData['resolved_awaiting_validation'] = 1;
                }

                if ($validationApproved) {
                    $updateData['resolved_awaiting_validation'] = 0;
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
                } elseif ($validationApproved) {
                    // Award persistent XP only after validation is complete
                    $xpService = cnm_app(\CNM\Dashboard\Services\XPService::class);
                    if ($xpService) {
                        $xpService->awardXP(
                            $studentId,
                            \CNM\Dashboard\Services\XPPolicy::WEAKNESS_RESOLUTION,
                            'weakness_resolution',
                            (string) $existing->node_id
                        );
                    }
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
