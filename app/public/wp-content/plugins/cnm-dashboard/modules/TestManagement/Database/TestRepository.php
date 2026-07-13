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
            "SELECT s.*, COALESCE(r.test_name, s.test_name_custom) as test_name, 
                    COALESCE(r.test_type, s.test_type) as test_type, 
                    r.exam_type, r.total_questions, r.total_score,
                    sub.sub_topic_name, t.topic_name, subj.subject_name
             FROM {$table_scores} s
             LEFT JOIN {$table_records} r ON s.test_id = r.test_id
             LEFT JOIN {$table_sub} sub ON COALESCE(r.sub_topic_id, s.sub_topic_id) = sub.sub_topic_id
             LEFT JOIN {$table_topics} t ON COALESCE(r.topic_id, s.topic_id) = t.topic_id
             LEFT JOIN {$table_subjects} subj ON COALESCE(r.subject_id, s.subject_id) = subj.subject_id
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
                    SUM(CASE WHEN s.is_manual = 0 THEN s.correct_count ELSE 0 END) as total_correct,
                    SUM(CASE WHEN s.is_manual = 0 THEN s.incorrect_count ELSE 0 END) as total_incorrect,
                    SUM(CASE WHEN s.is_manual = 0 THEN s.time_taken_seconds ELSE 0 END) as total_time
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

        // Fetch system breakdown
        $systemQuery = $this->db->prepare(
            "SELECT subj.subject_name, COUNT(s.score_id) as test_count, SUM(s.score_percentage) as total_percentage
             FROM {$table_scores} s
             JOIN {$table_records} r ON s.test_id = r.test_id
             JOIN {$table_subjects} subj ON r.subject_id = subj.subject_id
             WHERE s.student_id = %d AND s.is_manual = 0
             GROUP BY r.subject_id",
            $studentId
        );
        $systemBreakdown = $this->db->get_results($systemQuery, ARRAY_A) ?: [];
        foreach ($systemBreakdown as $row) {
            $key = strtolower(trim($row['subject_name']));
            if (isset($breakdown[$key])) {
                $breakdown[$key]['test_count'] += (int) $row['test_count'];
                $breakdown[$key]['total_percentage'] += (float) $row['total_percentage'];
            }
        }

        // Process manual breakdown (handling full syllabus vs. subject vs. chapter tests)
        $manualQuery = $this->db->prepare(
            "SELECT test_scope, subject_id, score_percentage, physics_marks, chemistry_marks, math_bio_marks, max_marks
             FROM {$table_scores}
             WHERE student_id = %d AND is_manual = 1",
            $studentId
        );
        $manualScores = $this->db->get_results($manualQuery, ARRAY_A) ?: [];
        
        $subjectIdMap = [];
        foreach ($subjectsList as $sub) {
            $subjectIdMap[(int)$sub['subject_id']] = strtolower(trim($sub['subject_name']));
        }

        foreach ($manualScores as $score) {
            $scope = $score['test_scope'] ?? 'full_syllabus';
            $max = (float) $score['max_marks'];
            if ($max <= 0) {
                continue;
            }

            if ($scope === 'subject_test' || $scope === 'chapter_test') {
                $subId = (int) ($score['subject_id'] ?? 0);
                $key = $subjectIdMap[$subId] ?? null;
                if ($key && isset($breakdown[$key])) {
                    $breakdown[$key]['test_count']++;
                    $breakdown[$key]['total_percentage'] += (float) ($score['score_percentage'] ?? 0.0);
                }
            } else {
                // full_syllabus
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
