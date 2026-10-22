<?php
namespace CNM\Dashboard\Modules\WeaknessRadar\Database;

use CNM\Dashboard\Database\BaseRepository;

/**
 * Repository for reading and writing academic weakness nodes and history logs.
 */
class WeaknessRepository extends BaseRepository {
    protected string $tableName = 'cnm_weakness_nodes';

    protected function getPrimaryKey(): string {
        return 'node_id';
    }

    /**
     * Find a student's weakness node by sub_topic_id.
     *
     * @param int $studentId
     * @param int $subTopicId
     * @return object|null
     */
    public function findBySubTopic(int $studentId, int $subTopicId): ?object {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $query = $this->db->prepare(
            "SELECT n.*, s.sub_topic_name, t.topic_id, t.topic_name, sub.subject_id, sub.subject_name
             FROM {$table} n
             JOIN {$table_sub} s ON n.sub_topic_id = s.sub_topic_id
             JOIN {$table_topics} t ON s.topic_id = t.topic_id
             JOIN {$table_subjects} sub ON t.subject_id = sub.subject_id
             WHERE n.student_id = %d AND n.sub_topic_id = %d LIMIT 1",
            $studentId,
            $subTopicId
        );

        return $this->db->get_row($query) ?: null;
    }

    /**
     * Get a student's list of weaknesses, deriving subject and topic dynamically.
     *
     * @param int   $studentId
     * @param array $filters
     * @return array
     */
    public function getStudentWeaknesses(int $studentId, array $filters = []): array {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        $where = ["n.student_id = %d"];
        $params = [$studentId];

        if (!empty($filters['status'])) {
            if (is_array($filters['status'])) {
                $placeholders = implode(',', array_fill(0, count($filters['status']), '%s'));
                $where[] = "n.node_status IN ($placeholders)";
                foreach ($filters['status'] as $s) {
                    $params[] = sanitize_text_field($s);
                }
            } else {
                $where[] = "n.node_status = %s";
                $params[] = sanitize_text_field($filters['status']);
            }
        }
        if (!empty($filters['subject_id'])) {
            $where[] = "t.subject_id = %d";
            $params[] = (int) $filters['subject_id'];
        }

        $whereClause = implode(' AND ', $where);
        $query = "SELECT n.*, s.sub_topic_name, t.topic_id, t.topic_name, sub.subject_id, sub.subject_name
                  FROM {$table} n
                  JOIN {$table_sub} s ON n.sub_topic_id = s.sub_topic_id
                  JOIN {$table_topics} t ON s.topic_id = t.topic_id
                  JOIN {$table_subjects} sub ON t.subject_id = sub.subject_id
                  WHERE {$whereClause}
                  ORDER BY n.gravity DESC, n.last_incorrect_at DESC";

        $prepared = $this->db->prepare($query, ...$params);
        return $this->db->get_results($prepared) ?: [];
    }

    /**
     * Save a resolution history record.
     *
     * @param array $historyData
     * @return int|bool
     */
    public function saveHistoryRecord(array $historyData): int|bool {
        $table = $this->db->prefix . 'cnm_weakness_history';
        $formats = ['%d', '%d', '%d', '%s'];
        $result = $this->db->insert($table, $historyData, $formats);
        return $result !== false ? $this->db->insert_id : false;
    }

    /**
     * Get summary analytics metrics for student's weaknesses.
     *
     * @param int $studentId
     * @return array
     */
    public function getSummaryStats(int $studentId): array {
        $table = $this->getTableName();
        $table_sub = $this->db->prefix . 'cnm_academic_sub_topics';
        $table_topics = $this->db->prefix . 'cnm_academic_topics';
        $table_subjects = $this->db->prefix . 'cnm_academic_subjects';

        // Basic status counts
        $query = $this->db->prepare(
            "SELECT 
                SUM(CASE WHEN node_status = 'Active' THEN 1 ELSE 0 END) as total_active,
                SUM(CASE WHEN node_status = 'Improving' THEN 1 ELSE 0 END) as total_improving,
                SUM(CASE WHEN node_status = 'Resolved' THEN 1 ELSE 0 END) as total_resolved
             FROM {$table} WHERE student_id = %d",
            $studentId
        );
        $counts = $this->db->get_row($query, ARRAY_A) ?: [];

        // Subject breakdown
        $subQuery = $this->db->prepare(
            "SELECT sub.subject_name,
                    SUM(CASE WHEN n.node_status = 'Active' THEN 1 ELSE 0 END) as active_count,
                    SUM(CASE WHEN n.node_status = 'Improving' THEN 1 ELSE 0 END) as improving_count
             FROM {$table} n
             JOIN {$table_sub} s ON n.sub_topic_id = s.sub_topic_id
             JOIN {$table_topics} t ON s.topic_id = t.topic_id
             JOIN {$table_subjects} sub ON t.subject_id = sub.subject_id
             WHERE n.student_id = %d
             GROUP BY sub.subject_id",
            $studentId
        );
        $counts['subject_breakdown'] = $this->db->get_results($subQuery, ARRAY_A) ?: [];

        return $counts;
    }

    /**
     * Fetch attempts history for a sub_topic to display inside details page.
     *
     * @param int $studentId
     * @param int $subTopicId
     * @param int $limit
     * @return array
     */
    public function getSubTopicAttempts(int $studentId, int $subTopicId, int $limit = 5): array {
        $table_scores = $this->db->prefix . 'cnm_test_scores';
        $table_records = $this->db->prefix . 'cnm_test_records';

        $query = $this->db->prepare(
            "SELECT s.score_percentage, s.correct_count, s.incorrect_count, s.attempt_date, s.is_manual, s.test_name_custom, s.incorrect_sub_topics, s.test_scope, s.sub_topic_id as manual_sub_topic_id, r.sub_topic_id as online_sub_topic_id, r.test_name as online_test_name
             FROM {$table_scores} s
             LEFT JOIN {$table_records} r ON s.test_id = r.test_id
             WHERE s.student_id = %d
             ORDER BY s.attempt_date DESC, s.submitted_at DESC",
            $studentId
        );

        $results = $this->db->get_results($query) ?: [];
        $attempts = [];

        foreach ($results as $row) {
            $match = false;
            $effectiveSubTopicId = !empty($row->online_sub_topic_id) 
                ? (int) $row->online_sub_topic_id 
                : (int) ($row->manual_sub_topic_id ?? 0);
            $testName = !empty($row->online_test_name) 
                ? (string) $row->online_test_name 
                : (!empty($row->test_name_custom) ? (string) $row->test_name_custom : 'Test Attempt');

            if ($effectiveSubTopicId === $subTopicId) {
                $match = true;
            } else {
                $incorrectList = json_decode($row->incorrect_sub_topics ?? '[]', true) ?: [];
                if (isset($incorrectList['sub_topics']) && is_array($incorrectList['sub_topics'])) {
                    $incorrectList = $incorrectList['sub_topics'];
                }
                if (in_array((int) $subTopicId, array_map('intval', (array) $incorrectList), true)) {
                    $match = true;
                }
            }

            if ($match) {
                $attempts[] = (object) [
                    'score_percentage' => (float) $row->score_percentage,
                    'correct_count' => (int) $row->correct_count,
                    'incorrect_count' => (int) $row->incorrect_count,
                    'attempt_date' => $row->attempt_date,
                    'test_name' => $testName
                ];
                if (count($attempts) >= $limit) {
                    break;
                }
            }
        }

        return $attempts;
    }
}
