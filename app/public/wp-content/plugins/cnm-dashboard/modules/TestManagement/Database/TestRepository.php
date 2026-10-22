<?php
namespace CNM\Dashboard\Modules\TestManagement\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for reading and writing Test records and Attempt scores.
 */
class TestRepository extends BaseRepository {
    protected string $tableName = 'cnm_test_records';

    protected function getPrimaryKey(): string {
        return 'test_id';
    }

    /**
     * Save a student test score attempt.
     *
     * @param array $scoreData
     * @return int|bool
     */
    public function saveScoreAttempt(array $scoreData): int|bool {
        $table = $this->db->prefix . 'cnm_test_scores';
        $formats = [];
        foreach ($scoreData as $value) {
            if (is_int($value)) {
                $formats[] = '%d';
            } elseif (is_float($value)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }
        $result = $this->db->insert($table, $scoreData, $formats);
        return $result !== false ? $this->db->insert_id : false;
    }

    /**
     * Find attempt by student and action ID for idempotent replay / retry safety.
     *
     * @param int    $studentId
     * @param string $actionId
     * @return object|null
     */
    public function findByActionId(int $studentId, string $actionId): ?object {
        $table = $this->db->prefix . 'cnm_test_scores';
        $pattern = '%"action_id":"' . $this->db->esc_like($actionId) . '"%';
        $scoreId = $this->db->get_var($this->db->prepare(
            "SELECT score_id FROM {$table} WHERE student_id = %d AND incorrect_sub_topics LIKE %s LIMIT 1",
            $studentId,
            $pattern
        ));

        if ($scoreId) {
            return $this->getAttemptDetail((int) $scoreId);
        }

        return null;
    }

    /**
     * Get a test record with its associated taxonomy names.
     *
     * @param int $testId
     * @return object|null
     */
    public function findWithTaxonomy(int $testId): ?object {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT r.*, s.sub_topic_name, t.topic_name, sub.subject_name 
             FROM {$table} r
             LEFT JOIN {$table_sub} s ON r.sub_topic_id = s.sub_topic_id
             LEFT JOIN {$table_topics} t ON r.topic_id = t.topic_id
             LEFT JOIN {$table_subjects} sub ON r.subject_id = sub.subject_id
             WHERE r.test_id = %d LIMIT 1",
            $testId
        );

        return $this->db->get_row($query) ?: null;
    }

    /**
     * Get a student's attempt score with joined test metadata.
     *
     * @param int $scoreId
     * @return object|null
     */
    public function getAttemptDetail(int $scoreId): ?object {
        $table_scores = $this->db->prefix . 'cnm_test_scores';
        $table_records = $this->db->prefix . 'cnm_test_records';
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT s.*, 
                    COALESCE(r.test_name, s.test_name_custom) as test_name, 
                    COALESCE(r.test_type, s.test_type) as test_type, 
                    COALESCE(NULLIF(s.subject_id, 0), r.subject_id) as subject_id,
                    COALESCE(NULLIF(s.topic_id, 0), r.topic_id) as topic_id,
                    COALESCE(NULLIF(s.sub_topic_id, 0), r.sub_topic_id) as sub_topic_id,
                    COALESCE(NULLIF(s.test_scope, ''), CASE WHEN r.sub_topic_id > 0 THEN 'chapter_test' WHEN r.subject_id > 0 THEN 'subject_test' ELSE 'full_syllabus' END) as test_scope,
                    r.exam_type, r.total_questions, r.total_score,
                    sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table_scores} s
             LEFT JOIN {$table_records} r ON s.test_id = r.test_id
             LEFT JOIN {$table_sub} sub ON COALESCE(NULLIF(s.sub_topic_id, 0), r.sub_topic_id) = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON COALESCE(NULLIF(s.topic_id, 0), r.topic_id) = t.topic_id
             LEFT JOIN {$table_subjects} subj ON COALESCE(NULLIF(s.subject_id, 0), r.subject_id) = subj.subject_id
             WHERE s.score_id = %d LIMIT 1",
            $scoreId
        );

        return $this->db->get_row($query) ?: null;
    }

    /**
     * Get a student's attempt history.
     *
     * @param int   $studentId
     * @param array $filters Filters such as subject_id, topic_id.
     * @return array
     */
    public function getHistory(int $studentId, array $filters = []): array {
        $table_scores = $this->db->prefix . 'cnm_test_scores';
        $table_records = $this->db->prefix . 'cnm_test_records';
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $where = ["s.student_id = %d"];
        $params = [$studentId];

        if (!empty($filters['subject_id'])) {
            $where[] = "COALESCE(r.subject_id, s.subject_id) = %d";
            $params[] = (int) $filters['subject_id'];
        }
        if (!empty($filters['topic_id'])) {
            $where[] = "COALESCE(r.topic_id, s.topic_id) = %d";
            $params[] = (int) $filters['topic_id'];
        }

        $whereClause = implode(' AND ', $where);
        
        $query = "SELECT s.*, COALESCE(r.test_name, s.test_name_custom) as test_name, 
                          COALESCE(r.test_type, s.test_type) as test_type, 
                          r.exam_type, r.total_questions, r.total_score,
                          sub.sub_topic_name, t.topic_name, subj.subject_name
                  FROM {$table_scores} s
                  LEFT JOIN {$table_records} r ON s.test_id = r.test_id
                  LEFT JOIN {$table_sub} sub ON COALESCE(r.sub_topic_id, s.sub_topic_id) = sub.sub_topic_id
                  LEFT JOIN {$table_topics} t ON COALESCE(r.topic_id, s.topic_id) = t.topic_id
                  LEFT JOIN {$table_subjects} subj ON COALESCE(r.subject_id, s.subject_id) = subj.subject_id
                  WHERE {$whereClause}
                  ORDER BY s.submitted_at DESC";

        $prepared = $this->db->prepare($query, ...$params);
        return $this->db->get_results($prepared) ?: [];
    }

    /**
     * Get basic statistics summary for a student.
     *
     * @param int $studentId
     * @return array
     */
    public function getStatsSummary(int $studentId): array {
        $table_scores = $this->db->prefix . 'cnm_test_scores';
        $table_records = $this->db->prefix . 'cnm_test_records';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT COUNT(s.score_id) as total_tests,
                    AVG(s.score_percentage) as avg_percentage,
                    MAX(s.score_percentage) as highest_score,
                    MAX(s.attempt_date) as latest_test_date,
                    SUM(s.correct_count) as total_correct,
                    SUM(s.incorrect_count) as total_incorrect,
                    SUM(s.time_taken_seconds) as total_time
             FROM {$table_scores} s
             WHERE s.student_id = %d",
            $studentId
        );

        $mainStats = $this->db->get_row($query, ARRAY_A) ?: [
            'total_tests' => 0,
            'avg_percentage' => 0.0,
            'highest_score' => 0.0,
            'latest_test_date' => 'N/A',
            'total_correct' => 0,
            'total_incorrect' => 0,
            'total_time' => 0
        ];
        
        $mainStats['total_tests'] = (int) ($mainStats['total_tests'] ?? 0);
        $mainStats['avg_percentage'] = (float) ($mainStats['avg_percentage'] ?? 0.0);
        $mainStats['highest_score'] = (float) ($mainStats['highest_score'] ?? 0.0);
        $mainStats['latest_test_date'] = (string) ($mainStats['latest_test_date'] ?? 'N/A');
        $mainStats['total_correct'] = (int) ($mainStats['total_correct'] ?? 0);
        $mainStats['total_incorrect'] = (int) ($mainStats['total_incorrect'] ?? 0);
        $mainStats['total_time'] = (int) ($mainStats['total_time'] ?? 0);

        // Subject breakdown
        $subjectsList = $this->db->get_results("SELECT * FROM {$table_subjects}", ARRAY_A) ?: [];
        $breakdown = [];
        foreach ($subjectsList as $sub) {
            $breakdown[strtolower(trim($sub['subject_name']))] = [
                'subject_name' => $sub['subject_name'],
                'test_count' => 0,
                'total_percentage' => 0.0
            ];
        }

        // Fetch all student score attempts with joined test definition metadata
        $scoresQuery = $this->db->prepare(
            "SELECT s.score_id, s.test_id, s.is_manual, s.score_percentage, s.physics_marks, s.chemistry_marks, s.math_bio_marks, s.max_marks,
                    COALESCE(NULLIF(s.subject_id, 0), r.subject_id) as effective_subject_id,
                    COALESCE(NULLIF(s.test_scope, ''), CASE WHEN r.sub_topic_id > 0 THEN 'chapter_test' WHEN r.subject_id > 0 THEN 'subject_test' ELSE 'full_syllabus' END) as effective_scope
             FROM {$table_scores} s
             LEFT JOIN {$table_records} r ON s.test_id = r.test_id
             WHERE s.student_id = %d",
            $studentId
        );
        $allScores = $this->db->get_results($scoresQuery, ARRAY_A) ?: [];

        $subjectIdMap = [];
        foreach ($subjectsList as $sub) {
            $subjectIdMap[(int)$sub['subject_id']] = strtolower(trim($sub['subject_name']));
        }

        foreach ($allScores as $score) {
            $testId = (int) ($score['test_id'] ?? 0);
            $effectiveSubId = (int) ($score['effective_subject_id'] ?? 0);
            $scope = $score['effective_scope'] ?? 'full_syllabus';

            // If linked to a test definition OR single-subject test:
            if ($testId > 0 || $scope === 'subject_test' || $scope === 'chapter_test') {
                $key = $subjectIdMap[$effectiveSubId] ?? null;
                if ($key && isset($breakdown[$key])) {
                    $breakdown[$key]['test_count']++;
                    $breakdown[$key]['total_percentage'] += (float) ($score['score_percentage'] ?? 0.0);
                }
            } else {
                // Unlinked manual full_syllabus
                $max = (float) $score['max_marks'];
                if ($max <= 0) {
                    continue;
                }
                $subjectMax = $max / 3.0;

                if (isset($breakdown['physics'])) {
                    $breakdown['physics']['test_count']++;
                    $breakdown['physics']['total_percentage'] += ((float)$score['physics_marks'] / $subjectMax) * 100.0;
                }
                if (isset($breakdown['chemistry'])) {
                    $breakdown['chemistry']['test_count']++;
                    $breakdown['chemistry']['total_percentage'] += ((float)$score['chemistry_marks'] / $subjectMax) * 100.0;
                }
                foreach ($breakdown as $nameKey => $data) {
                    if ($nameKey !== 'physics' && $nameKey !== 'chemistry' && (str_contains($nameKey, 'math') || str_contains($nameKey, 'biol') || str_contains($nameKey, 'bio'))) {
                        $breakdown[$nameKey]['test_count']++;
                        $breakdown[$nameKey]['total_percentage'] += ((float)$score['math_bio_marks'] / $subjectMax) * 100.0;
                    }
                }
            }
        }

        $finalBreakdown = [];
        foreach ($breakdown as $data) {
            $count = $data['test_count'];
            $finalBreakdown[] = [
                'subject_name' => $data['subject_name'],
                'test_count' => $count,
                'avg_percentage' => $count > 0 ? ($data['total_percentage'] / $count) : 0.0
            ];
        }

        $mainStats['subject_breakdown'] = $finalBreakdown;
        return $mainStats;
    }
}
