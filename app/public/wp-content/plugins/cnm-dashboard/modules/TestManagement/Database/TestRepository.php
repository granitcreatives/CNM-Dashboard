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
            "SELECT s.*, r.test_name, r.test_type, r.exam_type, r.total_questions, r.total_score,
                    sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table_scores} s
             JOIN {$table_records} r ON s.test_id = r.test_id
             LEFT JOIN {$table_sub} sub ON r.sub_topic_id = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON r.topic_id = t.topic_id
             LEFT JOIN {$table_subjects} subj ON r.subject_id = subj.subject_id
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
            $where[] = "r.subject_id = %d";
            $params[] = (int) $filters['subject_id'];
        }
        if (!empty($filters['topic_id'])) {
            $where[] = "r.topic_id = %d";
            $params[] = (int) $filters['topic_id'];
        }

        $whereClause = implode(' AND ', $where);
        
        $query = "SELECT s.*, r.test_name, r.test_type, r.exam_type, r.total_questions, r.total_score,
                         sub.sub_topic_name, t.topic_name, subj.subject_name
                  FROM {$table_scores} s
                  JOIN {$table_records} r ON s.test_id = r.test_id
                  LEFT JOIN {$table_sub} sub ON r.sub_topic_id = sub.sub_topic_id
                  LEFT JOIN {$table_topics} t ON r.topic_id = t.topic_id
                  LEFT JOIN {$table_subjects} subj ON r.subject_id = subj.subject_id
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

        $query = $this->db->prepare(
            "SELECT COUNT(s.score_id) as total_tests,
                    AVG(s.score_percentage) as avg_percentage,
                    SUM(s.correct_count) as total_correct,
                    SUM(s.incorrect_count) as total_incorrect,
                    SUM(s.time_taken_seconds) as total_time
             FROM {$table_scores} s
             WHERE s.student_id = %d",
            $studentId
        );

        $mainStats = $this->db->get_row($query, ARRAY_A) ?: [];
        
        // Subject breakdown
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';
        $subQuery = $this->db->prepare(
            "SELECT subj.subject_name, COUNT(s.score_id) as test_count, AVG(s.score_percentage) as avg_percentage
             FROM {$table_scores} s
             JOIN {$table_records} r ON s.test_id = r.test_id
             JOIN {$table_subjects} subj ON r.subject_id = subj.subject_id
             WHERE s.student_id = %d
             GROUP BY r.subject_id",
            $studentId
        );
        
        $mainStats['subject_breakdown'] = $this->db->get_results($subQuery, ARRAY_A) ?: [];
        
        return $mainStats;
    }
}
