<?php
namespace CNM\Dashboard\Database;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use Throwable;

/**
 * Repository for REFOCUS Mock Autopsy V1:
 * - Test attempt integration with wp_cnm_test_scores
 * - Mistakes logging, primary & contributing causes, what happened & corrective actions
 * - Exact non-double-counting marks accounting (unearned marks vs penalty marks)
 * - Partial coverage metrics, honest scope labeling, and reconciliation conflict warnings
 * - Deterministic observations with transparent minimum sample product rule
 * - Concurrency-safe corrective task publishing to Weekly Power Planner
 * - 1-click addition to Review Queue for recall/concept gaps
 * - Follow-up practice logging decoupled from original test score
 * - Strict student ownership enforcement on every operation
 */
class MockAutopsyRepository extends BaseRepository {
    protected string $tableName = 'cnm_mock_autopsies';

    public const VALID_OUTCOMES = [
        'incorrect',
        'unattempted',
        'correct',
        'partially_correct',
        'unknown'
    ];

    public const VALID_UNATTEMPTED_REASONS = [
        'skipped',
        'not_reached',
        'attempted_incorrect',
        'time_out',
        'other'
    ];

    public const PRIMARY_CAUSES = [
        'Concept gap',
        'Recall gap',
        'Method or application',
        'Calculation or algebra',
        'Misread question',
        'Time allocation',
        'Guessing or selection',
        'Not studied yet',
        'Other',
        'Not sure'
    ];

    protected function getPrimaryKey(): string {
        return 'id';
    }

    /**
     * Get Asia/Kolkata timezone object.
     */
    public function getTimezone(): DateTimeZone {
        return new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Get all test attempts logged by student in wp_cnm_test_scores.
     * Includes autopsy progress summary if an autopsy exists.
     */
    public function getStudentTests(int $studentId): array {
        $scoresTable = $this->db->prefix . 'cnm_test_scores';
        $autopsiesTable = $this->db->prefix . 'cnm_mock_autopsies';
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';

        $query = $this->db->prepare(
            "SELECT 
                ts.score_id,
                ts.student_id,
                ts.test_name_custom,
                ts.attempt_date,
                ts.score_obtained,
                ts.max_marks,
                ts.score_percentage,
                ts.test_type,
                ts.test_scope,
                ts.correct_count,
                ts.incorrect_count,
                ts.unattempted_count,
                ts.time_taken_seconds,
                ts.physics_marks,
                ts.chemistry_marks,
                ts.math_bio_marks,
                ts.test_source,
                a.autopsy_uid,
                a.status AS autopsy_status,
                (SELECT COUNT(*) FROM {$itemsTable} i WHERE i.score_id = ts.score_id AND i.student_id = ts.student_id) AS reviewed_items_count
             FROM {$scoresTable} ts
             LEFT JOIN {$autopsiesTable} a ON (a.score_id = ts.score_id AND a.student_id = ts.student_id)
             WHERE ts.student_id = %d
             ORDER BY ts.attempt_date DESC, ts.score_id DESC",
            $studentId
        );

        $rows = $this->db->get_results($query, ARRAY_A) ?: [];

        foreach ($rows as &$row) {
            $row['score_id'] = (int) $row['score_id'];
            $row['student_id'] = (int) $row['student_id'];
            $row['score_obtained'] = (float) $row['score_obtained'];
            $row['max_marks'] = (float) $row['max_marks'];
            $row['score_percentage'] = (float) $row['score_percentage'];
            $row['correct_count'] = (int) $row['correct_count'];
            $row['incorrect_count'] = (int) $row['incorrect_count'];
            $row['unattempted_count'] = (int) $row['unattempted_count'];
            $row['total_paper_questions'] = $row['correct_count'] + $row['incorrect_count'] + $row['unattempted_count'];
            $row['reviewed_items_count'] = (int) ($row['reviewed_items_count'] ?? 0);
            $row['has_autopsy'] = !empty($row['autopsy_uid']);
            $row['display_name'] = !empty($row['test_name_custom']) ? $row['test_name_custom'] : ("Test Attempt #" . $row['score_id']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Get a specific test score attempt with student ownership verification.
     */
    public function getTestScore(int $scoreId, int $studentId): ?array {
        $scoresTable = $this->db->prefix . 'cnm_test_scores';
        $row = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$scoresTable} WHERE score_id = %d AND student_id = %d",
            $scoreId,
            $studentId
        ), ARRAY_A);

        if (!$row) {
            return null;
        }

        $row['score_id'] = (int) $row['score_id'];
        $row['student_id'] = (int) $row['student_id'];
        $row['score_obtained'] = (float) $row['score_obtained'];
        $row['max_marks'] = (float) $row['max_marks'];
        $row['score_percentage'] = (float) $row['score_percentage'];
        $row['correct_count'] = (int) $row['correct_count'];
        $row['incorrect_count'] = (int) $row['incorrect_count'];
        $row['unattempted_count'] = (int) $row['unattempted_count'];
        $row['total_paper_questions'] = $row['correct_count'] + $row['incorrect_count'] + $row['unattempted_count'];
        $row['display_name'] = !empty($row['test_name_custom']) ? $row['test_name_custom'] : ("Test Attempt #" . $row['score_id']);

        return $row;
    }

    /**
     * Get or create an autopsy record linked to a verified test score.
     */
    public function getOrCreateAutopsy(int $scoreId, int $studentId): array {
        $test = $this->getTestScore($scoreId, $studentId);
        if (!$test) {
            throw new Exception("Unauthorized: Test attempt #{$scoreId} not found or does not belong to student.", 403);
        }

        $autopsiesTable = $this->db->prefix . 'cnm_mock_autopsies';
        $existing = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$autopsiesTable} WHERE score_id = %d AND student_id = %d",
            $scoreId,
            $studentId
        ), ARRAY_A);

        if ($existing) {
            return $existing;
        }

        $autopsyUid = 'aut_' . wp_generate_uuid4();
        $now = current_time('mysql');

        $inserted = $this->db->insert($autopsiesTable, [
            'autopsy_uid' => $autopsyUid,
            'student_id'  => $studentId,
            'score_id'    => $scoreId,
            'status'      => 'in_progress',
            'version'     => 1,
            'notes'       => '',
            'created_at'  => $now,
            'updated_at'  => $now
        ], ['%s', '%d', '%d', '%s', '%d', '%s', '%s', '%s']);

        if (!$inserted) {
            throw new Exception("Failed to initialize Mock Autopsy record: " . $this->db->last_error);
        }

        return $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$autopsiesTable} WHERE autopsy_uid = %s AND student_id = %d",
            $autopsyUid,
            $studentId
        ), ARRAY_A);
    }

    /**
     * Read-only lookup for an existing autopsy without inserting.
     */
    public function getAutopsy(int $scoreId, int $studentId): ?array {
        $autopsiesTable = $this->db->prefix . 'cnm_mock_autopsies';
        $row = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$autopsiesTable} WHERE score_id = %d AND student_id = %d",
            $scoreId,
            $studentId
        ), ARRAY_A);
        return $row ?: null;
    }

    /**
     * Fetch complete autopsy details, question items, marks arithmetic,
     * deterministic observations, reconciliation status and followups.
     * Strictly read-only by default (zero DB writes on GET).
     */
    public function getAutopsyDetail(int $scoreId, int $studentId, bool $readOnly = true): array {
        $test = $this->getTestScore($scoreId, $studentId);
        if (!$test) {
            throw new Exception("Unauthorized: Test attempt #{$scoreId} does not belong to student.", 403);
        }

        $autopsy = $readOnly ? $this->getAutopsy($scoreId, $studentId) : $this->getOrCreateAutopsy($scoreId, $studentId);
        if (!$autopsy) {
            $autopsy = [
                'autopsy_uid' => '',
                'student_id'  => $studentId,
                'score_id'    => $scoreId,
                'status'      => 'not_started',
                'version'     => 0,
                'notes'       => '',
                'created_at'  => null,
                'updated_at'  => null,
            ];
        }
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';
        $followupsTable = $this->db->prefix . 'cnm_mock_autopsy_followups';

        // Load question entries
        $items = (!empty($autopsy['autopsy_uid'])) ? ($this->db->get_results($this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE autopsy_uid = %s AND student_id = %d ORDER BY id ASC",
            $autopsy['autopsy_uid'],
            $studentId
        ), ARRAY_A) ?: []) : [];

        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['student_id'] = (int) $item['student_id'];
            $item['score_id'] = (int) $item['score_id'];
            $item['time_spent_seconds'] = (int) $item['time_spent_seconds'];
            $item['has_marking_data'] = (bool) $item['has_marking_data'];
            $item['max_marks'] = (float) $item['max_marks'];
            $item['awarded_marks'] = (float) $item['awarded_marks'];
            $item['marks_unearned'] = (float) $item['marks_unearned'];
            $item['marks_penalty'] = (float) $item['marks_penalty'];
            $item['marks_difference'] = (float) $item['marks_difference'];
            $item['action_task_published'] = (bool) $item['action_task_published'];
            $item['contributing_causes_list'] = !empty($item['contributing_causes']) 
                ? (json_decode($item['contributing_causes'], true) ?: array_filter(array_map('trim', explode(',', $item['contributing_causes']))))
                : [];
        }
        unset($item);

        // Load follow-up practice records
        $followups = (!empty($autopsy['autopsy_uid'])) ? ($this->db->get_results($this->db->prepare(
            "SELECT * FROM {$followupsTable} WHERE autopsy_uid = %s AND student_id = %d ORDER BY practice_date DESC, id DESC",
            $autopsy['autopsy_uid'],
            $studentId
        ), ARRAY_A) ?: []) : [];

        foreach ($followups as &$f) {
            $f['id'] = (int) $f['id'];
            $f['questions_attempted'] = (int) $f['questions_attempted'];
            $f['questions_correct'] = (int) $f['questions_correct'];
            $f['is_repeat_of_original'] = (bool) $f['is_repeat_of_original'];
        }
        unset($f);

        // Compute metrics and marks breakdown
        $computed = $this->computeAutopsyMetrics($test, $items);

        return [
            'test'           => $test,
            'autopsy'        => $autopsy,
            'items'          => $items,
            'followups'      => $followups,
            'metrics'        => $computed['metrics'],
            'marks'          => $computed['marks'],
            'reconciliation' => $computed['reconciliation'],
            'observations'   => $computed['observations'],
            'suggested'      => $computed['suggested_actions']
        ];
    }

    /**
     * Explicit read-only helper for Mock Autopsy detail.
     */
    public function getAutopsyDetailReadOnly(int $scoreId, int $studentId): array {
        return $this->getAutopsyDetail($scoreId, $studentId, true);
    }

    /**
     * Compute honest partial coverage metrics, reconciled marks accounting,
     * reconciliation warnings, and deterministic observations.
     */
    public function computeAutopsyMetrics(array $test, array $items): array {
        $totalPaperQuestions = (int) ($test['total_paper_questions'] ?? 0);
        $savedCorrect = (int) ($test['correct_count'] ?? 0);
        $savedIncorrect = (int) ($test['incorrect_count'] ?? 0);
        $savedUnattempted = (int) ($test['unattempted_count'] ?? 0);
        $savedScore = (float) ($test['score_obtained'] ?? 0.0);
        $savedMaxMarks = (float) ($test['max_marks'] ?? 0.0);

        $reviewedCount = count($items);
        $coveragePct = ($totalPaperQuestions > 0) ? round(($reviewedCount / $totalPaperQuestions) * 100, 1) : null;

        $reviewedIncorrect = 0;
        $reviewedUnattempted = 0;
        $reviewedCorrect = 0;
        $reviewedPartiallyCorrect = 0;
        $reviewedUnknown = 0;
        $reviewedAttempted = 0;

        // Marks totals (strictly non-double-counting)
        $totalMarksDifference = 0.0;
        $totalUnearnedMarks = 0.0;
        $totalPenaltyMarks = 0.0;
        $entriesWithMarking = 0;
        $entriesWithoutMarking = 0;
        $partialCreditCreditSum = 0.0;

        // Causes map: exactly 1 primary cause per question so cause totals reconcile
        $causeCounts = [];
        $causeMarks = [];
        foreach (self::PRIMARY_CAUSES as $cName) {
            $causeCounts[$cName] = 0;
            $causeMarks[$cName] = [
                'count'            => 0,
                'marks_difference' => 0.0,
                'marks_unearned'   => 0.0,
                'marks_penalty'    => 0.0,
            ];
        }

        // Subject map
        $subjectStats = [];

        // Tasks status
        $publishedTasksCount = 0;
        $linkedReviewQueueCount = 0;

        foreach ($items as $item) {
            $outcome = $item['outcome'] ?? 'incorrect';
            $pCause = $item['primary_cause'] ?? 'Other';
            if (!isset($causeCounts[$pCause])) {
                $causeCounts[$pCause] = 0;
                $causeMarks[$pCause] = ['count' => 0, 'marks_difference' => 0.0, 'marks_unearned' => 0.0, 'marks_penalty' => 0.0];
            }
            $causeCounts[$pCause]++;
            $causeMarks[$pCause]['count']++;

            if ($outcome === 'incorrect') {
                $reviewedIncorrect++;
                $reviewedAttempted++;
            } elseif ($outcome === 'unattempted') {
                $reviewedUnattempted++;
            } elseif ($outcome === 'correct') {
                $reviewedCorrect++;
                $reviewedAttempted++;
            } elseif ($outcome === 'partially_correct') {
                $reviewedPartiallyCorrect++;
                $reviewedAttempted++;
            } else {
                $reviewedUnknown++;
            }

            if (!empty($item['action_task_published'])) {
                $publishedTasksCount++;
            }
            if (!empty($item['review_item_uid'])) {
                $linkedReviewQueueCount++;
            }

            $subj = !empty($item['subject']) ? $item['subject'] : 'General';
            if (!isset($subjectStats[$subj])) {
                $subjectStats[$subj] = [
                    'reviewed_count'   => 0,
                    'mistakes_count'   => 0,
                    'marks_difference' => 0.0,
                    'marks_unearned'   => 0.0,
                    'marks_penalty'    => 0.0,
                    'causes'           => []
                ];
            }
            $subjectStats[$subj]['reviewed_count']++;

            $isMistake = in_array($outcome, ['incorrect', 'unattempted', 'partially_correct'], true);
            if ($isMistake) {
                $subjectStats[$subj]['mistakes_count']++;
                if (!isset($subjectStats[$subj]['causes'][$pCause])) {
                    $subjectStats[$subj]['causes'][$pCause] = 0;
                }
                $subjectStats[$subj]['causes'][$pCause]++;
            }

            // Marks aggregation (only when valid marking data exists)
            if (!empty($item['has_marking_data'])) {
                $entriesWithMarking++;
                $mDiff = (float) $item['marks_difference'];
                $mUnearned = (float) $item['marks_unearned'];
                $mPenalty = (float) $item['marks_penalty'];

                $totalMarksDifference += $mDiff;
                $totalUnearnedMarks += $mUnearned;
                $totalPenaltyMarks += $mPenalty;

                $causeMarks[$pCause]['marks_difference'] += $mDiff;
                $causeMarks[$pCause]['marks_unearned'] += $mUnearned;
                $causeMarks[$pCause]['marks_penalty'] += $mPenalty;

                $subjectStats[$subj]['marks_difference'] += $mDiff;
                $subjectStats[$subj]['marks_unearned'] += $mUnearned;
                $subjectStats[$subj]['marks_penalty'] += $mPenalty;
            } else {
                $entriesWithoutMarking++;
            }
        }

        // Format subject stats
        foreach ($subjectStats as $sKey => &$sVal) {
            arsort($sVal['causes']);
            $sVal['top_cause'] = !empty($sVal['causes']) ? array_key_first($sVal['causes']) : 'None recorded';
            $sVal['marks_difference'] = round($sVal['marks_difference'], 2);
            $sVal['marks_unearned'] = round($sVal['marks_unearned'], 2);
            $sVal['marks_penalty'] = round($sVal['marks_penalty'], 2);
        }
        unset($sVal);

        // Fully correct rate = fully correct / reviewed attempted questions.
        // Unknown outcomes and unattempted questions never inflate the attempted denominator.
        // If 0 reviewed attempts, rate is null (unavailable), never misleadingly zero.
        $fullyCorrectRate = ($reviewedAttempted > 0)
            ? round(($reviewedCorrect / $reviewedAttempted) * 100, 1)
            : null;
        $reviewedAccuracy = $fullyCorrectRate;

        // Credit earned on reviewed attempts:
        // Calculated strictly from summed awarded marks / summed maximum marks for attempted questions with known marking data.
        $attemptedMarkedAwardedSum = 0.0;
        $attemptedMarkedMaxSum = 0.0;
        $attemptedMarkedCount = 0;

        foreach ($items as $item) {
            $outcome = $item['outcome'] ?? 'incorrect';
            $isAttempted = in_array($outcome, ['correct', 'partially_correct', 'incorrect'], true);
            if ($isAttempted && !empty($item['has_marking_data']) && !empty($item['max_marks']) && (float)$item['max_marks'] > 0) {
                $attemptedMarkedAwardedSum += (float) $item['awarded_marks'];
                $attemptedMarkedMaxSum += (float) $item['max_marks'];
                $attemptedMarkedCount++;
            }
        }

        $creditEarnedOnReviewedAttempts = ($attemptedMarkedMaxSum > 0)
            ? round(($attemptedMarkedAwardedSum / $attemptedMarkedMaxSum) * 100, 1)
            : null;

        // Primary cause analysis across student-reported mistakes (incorrect, unattempted, partially_correct)
        $mistakesCount = $reviewedIncorrect + $reviewedUnattempted + $reviewedPartiallyCorrect;
        $mistakeCauseCounts = [];
        foreach ($items as $item) {
            $outcome = $item['outcome'] ?? 'incorrect';
            if (in_array($outcome, ['incorrect', 'unattempted', 'partially_correct'], true)) {
                $cName = $item['primary_cause'] ?? 'Other';
                if (!isset($mistakeCauseCounts[$cName])) {
                    $mistakeCauseCounts[$cName] = 0;
                }
                $mistakeCauseCounts[$cName]++;
            }
        }

        arsort($mistakeCauseCounts);
        $topCause = null;
        $topCauseCount = 0;
        $tiedCauses = [];
        $isCauseTied = false;
        $topCauseDisplay = 'None recorded';

        if ($mistakesCount > 0 && !empty($mistakeCauseCounts) && reset($mistakeCauseCounts) > 0) {
            $maxCount = reset($mistakeCauseCounts);
            $topCauseCount = $maxCount;
            foreach ($mistakeCauseCounts as $cName => $cnt) {
                if ($cnt === $maxCount) {
                    $tiedCauses[] = $cName;
                }
            }
            $topCause = $tiedCauses[0];
            if (count($tiedCauses) > 1) {
                $isCauseTied = true;
                $topCauseDisplay = "Tied: " . implode(', ', $tiedCauses) . " ({$maxCount} each)";
            } else {
                $isCauseTied = false;
                $topCauseDisplay = $topCause;
            }
        }

        // Reconciliation Conflicts Detection
        $conflicts = [];
        if ($savedIncorrect > 0 && $reviewedIncorrect > $savedIncorrect) {
            $conflicts[] = "Reviewed incorrect questions ({$reviewedIncorrect}) exceed recorded test attempt count ({$savedIncorrect}).";
        }
        if ($savedUnattempted > 0 && $reviewedUnattempted > $savedUnattempted) {
            $conflicts[] = "Reviewed unattempted questions ({$reviewedUnattempted}) exceed recorded test attempt count ({$savedUnattempted}).";
        }
        if ($savedCorrect > 0 && $reviewedCorrect > $savedCorrect) {
            $conflicts[] = "Reviewed correct questions ({$reviewedCorrect}) exceed recorded test attempt count ({$savedCorrect}).";
        }
        if ($totalPaperQuestions > 0 && $reviewedCount > $totalPaperQuestions) {
            $conflicts[] = "Total reviewed questions ({$reviewedCount}) exceed total paper questions ({$totalPaperQuestions}).";
        }

        $reconciliation = [
            'has_conflict'       => !empty($conflicts),
            'conflict_messages'  => $conflicts,
            'saved_paper_totals' => [
                'total_questions'   => $totalPaperQuestions,
                'correct_count'     => $savedCorrect,
                'incorrect_count'   => $savedIncorrect,
                'unattempted_count' => $savedUnattempted,
                'score_obtained'    => $savedScore,
                'max_marks'         => $savedMaxMarks
            ],
            'reviewed_subset_totals' => [
                'reviewed_count'             => $reviewedCount,
                'reviewed_correct'           => $reviewedCorrect,
                'reviewed_incorrect'         => $reviewedIncorrect,
                'reviewed_partially_correct' => $reviewedPartiallyCorrect,
                'reviewed_unattempted'       => $reviewedUnattempted,
                'reviewed_unknown'           => $reviewedUnknown,
                'reviewed_attempted'         => $reviewedAttempted
            ]
        ];

        // Deterministic Observations (Up to 3, Product Rule: minimum 3 reviewed mistakes with causes)
        $observations = [];
        $isSampleSparse = ($mistakesCount < 3);

        if (!$isSampleSparse) {
            // Observation 1: Dominant Primary Cause (descriptive student-reported wording)
            if ($isCauseTied && $topCauseCount >= 1) {
                $observations[] = [
                    'id'       => 'obs_dominant_cause',
                    'category' => 'Primary Leakage',
                    'title'    => "Tied: " . implode(', ', $tiedCauses) . " ({$topCauseCount} each).",
                    'detail'   => "Student-reported causes share equal frequency across reviewed mistakes. Target foundational remediation across these tied areas.",
                    'count'    => $topCauseCount,
                    'scope'    => "{$mistakesCount} reviewed mistakes"
                ];
            } elseif ($topCause && $topCauseCount >= 2 && !$isCauseTied) {
                $causePct = round(($topCauseCount / $mistakesCount) * 100);
                $observations[] = [
                    'id'       => 'obs_dominant_cause',
                    'category' => 'Primary Leakage',
                    'title'    => "{$topCause} was reported as the primary cause in {$topCauseCount} of {$mistakesCount} student-reported mistakes ({$causePct}%).",
                    'detail'   => "Addressing this single pattern would target " . round($causeMarks[$topCause]['marks_difference'], 1) . " difference marks in reviewed questions.",
                    'count'    => $topCauseCount,
                    'scope'    => "{$mistakesCount} reviewed mistakes"
                ];
            }

            // Observation 2: Subject Leakage Concentration
            $topSubj = null;
            $topSubjMistakes = 0;
            foreach ($subjectStats as $sName => $sInfo) {
                if ($sInfo['mistakes_count'] > $topSubjMistakes) {
                    $topSubjMistakes = $sInfo['mistakes_count'];
                    $topSubj = $sName;
                }
            }
            if ($topSubj && $topSubjMistakes >= 2) {
                $subjPct = round(($topSubjMistakes / $mistakesCount) * 100);
                $subjDiff = $subjectStats[$topSubj]['marks_difference'];
                $observations[] = [
                    'id'       => 'obs_subject_concentration',
                    'category' => 'Subject Concentration',
                    'title'    => "{$topSubj} accounts for {$topSubjMistakes} of {$mistakesCount} reviewed mistakes ({$subjPct}%).",
                    'detail'   => "Most frequent cause in {$topSubj}: {$subjectStats[$topSubj]['top_cause']} with {$subjDiff} marks difference.",
                    'count'    => $topSubjMistakes,
                    'scope'    => "{$mistakesCount} reviewed mistakes in {$topSubj}"
                ];
            }

            // Observation 3: Marking Penalty vs Unearned Credit
            if ($totalPenaltyMarks > 0) {
                $observations[] = [
                    'id'       => 'obs_negative_marking',
                    'category' => 'Marking Discipline',
                    'title'    => "Negative marking penalty deducted " . round($totalPenaltyMarks, 1) . " marks across {$reviewedIncorrect} incorrect attempts.",
                    'detail'   => "Unearned positive credit accounts for " . round($totalUnearnedMarks, 1) . " marks. Total difference from full credit is " . round($totalMarksDifference, 1) . " marks.",
                    'count'    => $reviewedIncorrect,
                    'scope'    => "Reviewed incorrect questions"
                ];
            } elseif ($reviewedUnattempted > 0) {
                $observations[] = [
                    'id'       => 'obs_unattempted_loss',
                    'category' => 'Paper Strategy',
                    'title'    => "{$reviewedUnattempted} unattempted questions led to " . round($totalUnearnedMarks, 1) . " unearned marks without penalty deduction.",
                    'detail'   => "Review unattempted reasons (skipped vs not reached) to optimize time allocation pacing.",
                    'count'    => $reviewedUnattempted,
                    'scope'    => "Reviewed unattempted questions"
                ];
            }
        }

        // Actionable Recommendations mapped to top cause
        $suggestedActions = [];
        if ($topCause) {
            $actionTemplates = [
                'Calculation or algebra' => [
                    'title'        => "Calculation Speed & Scratchpad Discipline Drill",
                    'task_type'    => "Practice",
                    'slot'         => "Morning",
                    'duration'     => 45,
                    'criterion'    => "Solve 10 numerical problems step-by-step without rough-sheet skipping."
                ],
                'Concept gap' => [
                    'title'        => "Deep Core Concept Rebuild & Foundational Notes",
                    'task_type'    => "Revision",
                    'slot'         => "Morning",
                    'duration'     => 60,
                    'criterion'    => "Re-read theory derivation, write concise 1-page summary, solve 5 foundational problems."
                ],
                'Recall gap' => [
                    'title'        => "Active Formula & Identity Recall Session",
                    'task_type'    => "Revision",
                    'slot'         => "Morning",
                    'duration'     => 30,
                    'criterion'    => "Perform closed-book formula recall sheet and add weak items to Review Queue."
                ],
                'Method or application' => [
                    'title'        => "Standard Problem Template & Application Practice",
                    'task_type'    => "Practice",
                    'slot'         => "Afternoon",
                    'duration'     => 60,
                    'criterion'    => "Classify 8 varied question types into standard solution frameworks."
                ],
                'Misread question' => [
                    'title'        => "Question Reading Discipline & Constraint Underlining",
                    'task_type'    => "Practice",
                    'slot'         => "Evening",
                    'duration'     => 30,
                    'criterion'    => "Practice highlighting keywords (INCORRECT, AT CONSTANT T, MAGNITUDE) on 10 PYQs."
                ],
                'Time allocation' => [
                    'title'        => "Timed Speed Block & 2-Minute Cutoff Drill",
                    'task_type'    => "Practice",
                    'slot'         => "Afternoon",
                    'duration'     => 45,
                    'criterion'    => "Solve 15 questions in 40 minutes strictly abandoning questions exceeding 2 minutes."
                ],
                'Guessing or selection' => [
                    'title'        => "Negative Marking Elimination & Question Selection Filter",
                    'task_type'    => "Revision",
                    'slot'         => "Evening",
                    'duration'     => 30,
                    'criterion'    => "Audit 10 borderline questions: only attempt when confidence >= 80%."
                ]
            ];

            $tmpl = $actionTemplates[$topCause] ?? [
                'title'     => "Targeted Error Remediation: {$topCause}",
                'task_type' => "Revision",
                'slot'      => "Morning",
                'duration'  => 45,
                'criterion' => "Review mistaken questions, document correct approaches and re-solve cleanly."
            ];

            $suggestedActions[] = array_merge($tmpl, [
                'primary_cause' => $topCause,
                'count'         => $topCauseCount,
                'marks_impact'  => round($causeMarks[$topCause]['marks_difference'], 1)
            ]);
        }

        return [
            'metrics' => [
                'total_paper_questions'              => $totalPaperQuestions,
                'reviewed_count'                     => $reviewedCount,
                'coverage_percentage'                => $coveragePct,
                'reviewed_correct'                   => $reviewedCorrect,
                'reviewed_incorrect'                 => $reviewedIncorrect,
                'reviewed_partially_correct'         => $reviewedPartiallyCorrect,
                'reviewed_unattempted'               => $reviewedUnattempted,
                'reviewed_unknown'                   => $reviewedUnknown,
                'reviewed_attempted'                 => $reviewedAttempted,
                'fully_correct_rate'                 => $fullyCorrectRate,
                'reviewed_accuracy'                  => $reviewedAccuracy,
                'credit_earned_on_reviewed_attempts' => $creditEarnedOnReviewedAttempts,
                'attempted_awarded_marks_sum'        => round($attemptedMarkedAwardedSum, 2),
                'attempted_max_marks_sum'            => round($attemptedMarkedMaxSum, 2),
                'attempted_marked_count'             => $attemptedMarkedCount,
                'reviewed_accuracy_definition'       => 'Fully correct rate: fully correct / reviewed attempted questions. Excludes unattempted and unknown outcomes.',
                'credit_earned_definition'           => 'Credit earned on reviewed attempts: summed awarded marks / summed maximum marks for attempted questions with known marking data. Reduced by negative marking.',
                'mistakes_count'                     => $mistakesCount,
                'top_primary_cause'                  => $topCause,
                'top_primary_cause_count'            => $topCauseCount,
                'top_primary_cause_display'          => $topCauseDisplay,
                'is_cause_tied'                      => $isCauseTied,
                'tied_causes'                        => $tiedCauses,
                'published_tasks_count'              => $publishedTasksCount,
                'linked_review_queue_count'          => $linkedReviewQueueCount
            ],
            'marks' => [
                'total_marks_difference'    => round($totalMarksDifference, 2),
                'total_unearned_marks'      => round($totalUnearnedMarks, 2),
                'total_penalty_marks'       => round($totalPenaltyMarks, 2),
                'entries_with_marking'      => $entriesWithMarking,
                'entries_without_marking'   => $entriesWithoutMarking,
                'cause_breakdown'           => $causeMarks,
                'subject_breakdown'         => $subjectStats
            ],
            'reconciliation' => $reconciliation,
            'observations'   => [
                'is_sample_sparse'          => $isSampleSparse,
                'min_required_sample'       => 3,
                'current_mistakes_count'    => $mistakesCount,
                'sparse_message'            => $isSampleSparse 
                    ? "Sample size limited (3 mistakes required, {$mistakesCount} recorded). Add at least 3 reviewed mistakes with causes to view descriptive student-reported patterns."
                    : null,
                'items'                     => $observations
            ],
            'suggested_actions' => $suggestedActions
        ];
    }

    /**
     * Save or update a single question review entry with verified ownership and exact marks math.
     */
    public function saveMistakeEntry(int $studentId, array $data): array {
        $scoreId = (int) ($data['score_id'] ?? 0);
        $test = $this->getTestScore($scoreId, $studentId);
        if (!$test) {
            throw new Exception("Unauthorized: Test attempt #{$scoreId} not found or does not belong to student.", 403);
        }

        $autopsy = $this->getOrCreateAutopsy($scoreId, $studentId);
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';

        $entryUid = !empty($data['entry_uid']) ? sanitize_text_field($data['entry_uid']) : null;
        $isEdit = false;

        if ($entryUid) {
            $existing = $this->db->get_row($this->db->prepare(
                "SELECT * FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d",
                $entryUid,
                $studentId
            ), ARRAY_A);
            if (!$existing) {
                throw new Exception("Unauthorized: Entry {$entryUid} not found or does not belong to student.", 403);
            }
            $isEdit = true;
        } else {
            $entryUid = 'ent_' . wp_generate_uuid4();
        }

        $questionRef = sanitize_text_field($data['question_ref'] ?? 'Q1');
        if (empty($questionRef)) {
            $questionRef = 'Q1';
        }
        $subject = sanitize_text_field($data['subject'] ?? 'General');
        $chapterLink = !empty($data['chapter_link']) ? sanitize_text_field($data['chapter_link']) : null;
        $questionType = sanitize_text_field($data['question_type'] ?? 'MCQ Single');
        
        $outcome = sanitize_text_field($data['outcome'] ?? 'incorrect');
        if (!in_array($outcome, self::VALID_OUTCOMES, true)) {
            $outcome = 'incorrect';
        }

        $unattemptedReason = null;
        if ($outcome === 'unattempted') {
            $unattemptedReason = sanitize_text_field($data['unattempted_reason'] ?? 'skipped');
            if (!in_array($unattemptedReason, self::VALID_UNATTEMPTED_REASONS, true)) {
                $unattemptedReason = 'skipped';
            }
        }

        $primaryCause = sanitize_text_field($data['primary_cause'] ?? 'Other');
        if (!in_array($primaryCause, self::PRIMARY_CAUSES, true)) {
            $primaryCause = 'Other';
        }

        $contributingCauses = '';
        if (isset($data['contributing_causes'])) {
            if (is_array($data['contributing_causes'])) {
                $sanitizedList = array_map('sanitize_text_field', $data['contributing_causes']);
                $contributingCauses = json_encode(array_values(array_filter($sanitizedList)));
            } else {
                $contributingCauses = sanitize_text_field($data['contributing_causes']);
            }
        }

        $whatHappened = sanitize_textarea_field($data['what_happened'] ?? '');
        $correctiveAction = sanitize_textarea_field($data['corrective_action'] ?? '');
        $correctiveActionType = sanitize_text_field($data['corrective_action_type'] ?? 'Revision');
        $timeSpentSeconds = max(0, (int) ($data['time_spent_seconds'] ?? 0));

        // Exact Non-Double-Counting Marks Math & Validation
        $hasMarkingData = isset($data['has_marking_data']) ? (bool) $data['has_marking_data'] : true;
        $maxMarks = (float) ($data['max_marks'] ?? 4.00);
        $awardedMarks = (float) ($data['awarded_marks'] ?? ($outcome === 'incorrect' ? -1.00 : 0.00));

        if ($hasMarkingData) {
            if ($maxMarks <= 0.0) {
                throw new InvalidArgumentException("Maximum marks must be greater than zero.");
            }
            if ($awardedMarks > $maxMarks) {
                throw new InvalidArgumentException("Awarded marks ({$awardedMarks}) cannot exceed maximum marks ({$maxMarks}).");
            }
            // Unearned = positive credit lost: max(0, max_marks - max(0, awarded_marks))
            $marksUnearned = max(0.0, $maxMarks - max(0.0, $awardedMarks));
            // Penalty = negative marking: max(0, -awarded_marks)
            $marksPenalty = max(0.0, -$awardedMarks);
            // Difference from full credit = max_marks - awarded_marks = unearned + penalty
            $marksDifference = $maxMarks - $awardedMarks;
        } else {
            $marksUnearned = 0.0;
            $marksPenalty = 0.0;
            $marksDifference = 0.0;
        }

        // Check for duplicate question reference / idempotent retry protection
        $existingByRef = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE autopsy_uid = %s AND question_ref = %s AND student_id = %d",
            $autopsy['autopsy_uid'],
            $questionRef,
            $studentId
        ), ARRAY_A);

        if ($existingByRef) {
            if ($isEdit) {
                // If editing, cannot rename to a question_ref belonging to a different entry
                if ($existingByRef['entry_uid'] !== $entryUid) {
                    throw new InvalidArgumentException("Question reference '{$questionRef}' already exists in this mock autopsy.");
                }
            } else {
                // Creation mode: check if this is an idempotent retry of an identical submission
                $isIdenticalRetry = (
                    $existingByRef['subject'] === $subject &&
                    $existingByRef['outcome'] === $outcome &&
                    $existingByRef['primary_cause'] === $primaryCause &&
                    (float)$existingByRef['awarded_marks'] === (float)$awardedMarks &&
                    (float)$existingByRef['max_marks'] === (float)$maxMarks
                );

                if ($isIdenticalRetry) {
                    $existingByRef['has_marking_data'] = (bool) $existingByRef['has_marking_data'];
                    $existingByRef['max_marks'] = (float) $existingByRef['max_marks'];
                    $existingByRef['awarded_marks'] = (float) $existingByRef['awarded_marks'];
                    $existingByRef['marks_unearned'] = (float) $existingByRef['marks_unearned'];
                    $existingByRef['marks_penalty'] = (float) $existingByRef['marks_penalty'];
                    $existingByRef['marks_difference'] = (float) $existingByRef['marks_difference'];
                    return $existingByRef;
                } else {
                    throw new InvalidArgumentException("Question reference '{$questionRef}' already exists in this mock autopsy. Please edit the existing question or use a unique reference.");
                }
            }
        }

        $now = current_time('mysql');

        $record = [
            'entry_uid'              => $entryUid,
            'autopsy_uid'            => $autopsy['autopsy_uid'],
            'student_id'             => $studentId,
            'score_id'               => $scoreId,
            'question_ref'           => $questionRef,
            'subject'                => $subject,
            'chapter_link'           => $chapterLink,
            'question_type'          => $questionType,
            'outcome'                => $outcome,
            'unattempted_reason'     => $unattemptedReason,
            'primary_cause'          => $primaryCause,
            'contributing_causes'    => $contributingCauses,
            'what_happened'          => $whatHappened,
            'corrective_action'      => $correctiveAction,
            'corrective_action_type' => $correctiveActionType,
            'time_spent_seconds'     => $timeSpentSeconds,
            'has_marking_data'       => $hasMarkingData ? 1 : 0,
            'max_marks'              => $maxMarks,
            'awarded_marks'          => $awardedMarks,
            'marks_unearned'         => $marksUnearned,
            'marks_penalty'          => $marksPenalty,
            'marks_difference'       => $marksDifference,
            'updated_at'             => $now
        ];

        $formats = [
            '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s',
            '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f',
            '%f', '%f', '%s'
        ];

        if ($isEdit) {
            $this->db->update(
                $itemsTable,
                $record,
                ['entry_uid' => $entryUid, 'student_id' => $studentId],
                $formats,
                ['%s', '%d']
            );
        } else {
            $record['created_at'] = $now;
            $formats[] = '%s';
            $this->db->insert($itemsTable, $record, $formats);
        }

        if (!empty($this->db->last_error)) {
            throw new Exception("Database error saving mistake entry: " . $this->db->last_error);
        }

        // Return refreshed entry
        $saved = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d",
            $entryUid,
            $studentId
        ), ARRAY_A);

        return $saved ?: $record;
    }

    /**
     * Delete a question mistake entry and its followups with verified ownership.
     */
    public function deleteMistakeEntry(string $entryUid, int $studentId): bool {
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';
        $followupsTable = $this->db->prefix . 'cnm_mock_autopsy_followups';

        $entry = $this->db->get_row($this->db->prepare(
            "SELECT id, autopsy_uid, score_id FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d",
            $entryUid,
            $studentId
        ), ARRAY_A);

        if (!$entry) {
            throw new Exception("Unauthorized: Entry {$entryUid} does not belong to student.", 403);
        }

        $this->db->delete($followupsTable, ['entry_uid' => $entryUid, 'student_id' => $studentId]);
        $deleted = $this->db->delete($itemsTable, ['entry_uid' => $entryUid, 'student_id' => $studentId]);

        return ($deleted !== false);
    }

    /**
     * Update autopsy status ('in_progress', 'completed', 'archived')
     */
    public function updateAutopsyStatus(int $scoreId, int $studentId, string $status, ?string $notes = null): array {
        $autopsy = $this->getOrCreateAutopsy($scoreId, $studentId);
        $validStatuses = ['in_progress', 'completed', 'archived'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'in_progress';
        }

        $autopsiesTable = $this->db->prefix . 'cnm_mock_autopsies';
        $updateData = [
            'status'     => $status,
            'updated_at' => current_time('mysql')
        ];
        $formats = ['%s', '%s'];

        if ($notes !== null) {
            $updateData['notes'] = sanitize_textarea_field($notes);
            $formats[] = '%s';
        }

        $this->db->update(
            $autopsiesTable,
            $updateData,
            ['autopsy_uid' => $autopsy['autopsy_uid'], 'student_id' => $studentId],
            $formats,
            ['%s', '%d']
        );

        return $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$autopsiesTable} WHERE autopsy_uid = %s AND student_id = %d",
            $autopsy['autopsy_uid'],
            $studentId
        ), ARRAY_A);
    }

    /**
     * Log a follow-up practice attempt linked to a mistake entry.
     * Distinguishes re-solving the original mistake vs new practice.
     */
    public function saveFollowup(int $studentId, array $data): array {
        $entryUid = sanitize_text_field($data['entry_uid'] ?? '');
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';

        $entry = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d",
            $entryUid,
            $studentId
        ), ARRAY_A);

        if (!$entry) {
            throw new Exception("Unauthorized: Question entry not found or does not belong to student.", 403);
        }

        $practiceDate = sanitize_text_field($data['practice_date'] ?? current_time('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $practiceDate)) {
            $practiceDate = current_time('Y-m-d');
        }

        $topic = sanitize_text_field($data['topic'] ?? ($entry['chapter_link'] ?: $entry['subject']));
        $isRepeat = !empty($data['is_repeat_of_original']) ? 1 : 0;
        $attempted = max(1, (int) ($data['questions_attempted'] ?? 1));
        $correct = max(0, min($attempted, (int) ($data['questions_correct'] ?? 1)));
        $notes = sanitize_textarea_field($data['notes'] ?? '');

        $followupUid = 'fol_' . wp_generate_uuid4();
        $now = current_time('mysql');

        $followupsTable = $this->db->prefix . 'cnm_mock_autopsy_followups';

        // Duplicate retry protection
        $existingFollowup = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$followupsTable} 
             WHERE entry_uid = %s AND student_id = %d AND practice_date = %s 
               AND is_repeat_of_original = %d AND questions_attempted = %d AND questions_correct = %d",
            $entryUid,
            $studentId,
            $practiceDate,
            $isRepeat,
            $attempted,
            $correct
        ), ARRAY_A);

        if ($existingFollowup) {
            $existingFollowup['questions_attempted'] = (int) $existingFollowup['questions_attempted'];
            $existingFollowup['questions_correct'] = (int) $existingFollowup['questions_correct'];
            $existingFollowup['is_repeat_of_original'] = (bool) $existingFollowup['is_repeat_of_original'];
            return $existingFollowup;
        }

        $inserted = $this->db->insert($followupsTable, [
            'followup_uid'          => $followupUid,
            'entry_uid'             => $entryUid,
            'autopsy_uid'           => $entry['autopsy_uid'],
            'student_id'            => $studentId,
            'practice_date'         => $practiceDate,
            'topic'                 => $topic,
            'is_repeat_of_original' => $isRepeat,
            'questions_attempted'   => $attempted,
            'questions_correct'     => $correct,
            'notes'                 => $notes,
            'created_at'            => $now
        ], ['%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d', '%s', '%s']);

        if (!$inserted) {
            throw new Exception("Failed to record follow-up practice: " . $this->db->last_error);
        }

        $row = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$followupsTable} WHERE followup_uid = %s AND student_id = %d",
            $followupUid,
            $studentId
        ), ARRAY_A);

        if ($row) {
            $row['questions_attempted'] = (int) $row['questions_attempted'];
            $row['questions_correct'] = (int) $row['questions_correct'];
            $row['is_repeat_of_original'] = (bool) $row['is_repeat_of_original'];
        }

        return $row ?: [];
    }

    /**
     * Schedule a corrective task into Weekly Power Planner:
     * - Revision comparison & advisory lock
     * - Duplicate check on target date for the same entry_uid
     * - Appends task with full provenance (score_id, entry_uid, primary_cause)
     * - Completing this task records "Corrective task completed" (not "Mistake resolved")
     */
    public function schedulePlannerTask(
        string $entryUid,
        int $studentId,
        string $date,
        string $slot,
        int $duration,
        ?string $objective = null,
        ?string $clientTaskId = null
    ): array {
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';
        $entry = $this->db->get_row($this->db->prepare(
            "SELECT * FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d",
            $entryUid,
            $studentId
        ), ARRAY_A);

        if (!$entry) {
            throw new Exception("Unauthorized: Question entry not found or does not belong to student.", 403);
        }

        $date = trim(sanitize_text_field($date));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new InvalidArgumentException("Invalid target date format: {$date}");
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

            // Durable Duplicate Prevention: Search across ALL dates in planner for stable provenance (autopsy_entry_uid)
            foreach ($pData['planner'] as $planDate => $dayPlan) {
                if (!empty($dayPlan['blocks']) && is_array($dayPlan['blocks'])) {
                    foreach ($dayPlan['blocks'] as $existingBlock) {
                        if (($existingBlock['autopsy_entry_uid'] ?? '') === $entryUid) {
                            $this->db->query('ROLLBACK');
                            return [
                                'success'   => false,
                                'code'      => 409,
                                'duplicate' => true,
                                'message'   => "A corrective task for Q{$entry['question_ref']} ({$entry['subject']}) is already scheduled on {$planDate}.",
                                'task'      => $existingBlock,
                                'date'      => $planDate
                            ];
                        }
                    }
                }
            }

            $taskId = $clientTaskId ?: ('blk_aut_' . substr(md5($entryUid . $date), 0, 10));
            $defaultNotes = $objective 
                ?: ("Mock Autopsy Corrective Task: Q{$entry['question_ref']} ({$entry['primary_cause']})" . 
                   (!empty($entry['corrective_action']) ? " — {$entry['corrective_action']}" : ""));

            $chapterTitle = !empty($entry['chapter_link']) ? $entry['chapter_link'] : ($entry['subject'] . ' - Q' . $entry['question_ref']);

            $newTask = [
                'id'                 => $taskId,
                'day'                => $dayName,
                'slot'               => $slot,
                'subject'            => $entry['subject'],
                'chapter'            => $chapterTitle,
                'task_type'          => !empty($entry['corrective_action_type']) ? $entry['corrective_action_type'] : 'Revision',
                'duration'           => $duration,
                'priority'           => 'High',
                'status'             => 'Not Started',
                'is_completed'       => false,
                'notes'              => $defaultNotes,
                'autopsy_entry_uid'  => $entryUid,
                'score_id'           => (int) $entry['score_id'],
                'is_autopsy_task'    => true,
            ];

            $pData['planner'][$date]['blocks'][] = $newTask;

            $currentRev = (int) ($pData['revision'] ?? 0);
            $nextRev = $currentRev + 1;
            $pData['revision'] = $nextRev;
            $pData['updated_at'] = current_time('mysql');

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
                throw new Exception("Database error saving planner: " . $this->db->last_error);
            }

            // Update item row with task published provenance
            $this->db->update(
                $itemsTable,
                [
                    'action_task_published' => 1,
                    'planner_task_id'       => $taskId,
                    'updated_at'            => current_time('mysql')
                ],
                ['entry_uid' => $entryUid, 'student_id' => $studentId],
                ['%d', '%s', '%s'],
                ['%s', '%d']
            );

            $resCommit = $this->db->query('COMMIT');
            if ($resCommit === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to commit transaction: " . $this->db->last_error);
            }

            return [
                'success'   => true,
                'message'   => "Corrective task scheduled in Power Planner for {$date} ({$slot}).",
                'task'      => $newTask,
                'date'      => $date,
                'revision'  => $nextRev,
                'entry_uid' => $entryUid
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
     * 1-Click Add to Review Queue for recall/concept gaps.
     * Hardened for retries and concurrency:
     * - Reuses existing valid linked review item
     * - Validates ownership of linked item
     * - Explicitly unarchives archived linked items without duplicate creation
     * - Serializes competing requests with advisory lock
     * - Atomic transaction protects review item creation and autopsy linking
     */
    public function addToReviewQueue(
        string $entryUid,
        int $studentId,
        ?string $customPrompt = null,
        ?string $customNote = null,
        array $options = []
    ): array {
        $itemsTable = $this->db->prefix . 'cnm_mock_autopsy_items';
        $reviewRepo = cnm_app(ReviewQueueRepository::class);

        // 1. Advisory Lock: serialize competing requests for this student and autopsy entry
        $lockName = "cnm_autopsy_rq_{$studentId}_{$entryUid}";
        $lockAcquired = false;
        $lockTimeout = isset($options['lock_timeout']) ? max(1, (int) $options['lock_timeout']) : 5;
        $lockRes = $this->db->get_var($this->db->prepare("SELECT GET_LOCK(%s, %d)", $lockName, $lockTimeout));
        if ((int) $lockRes !== 1) {
            return [
                'success' => false,
                'code'    => 409,
                'busy'    => true,
                'message' => 'Review queue linking is currently busy. Please retry.'
            ];
        }
        $lockAcquired = true;

        try {
            $resStart = $this->db->query('START TRANSACTION');
            if ($resStart === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to start database transaction: " . $this->db->last_error);
            }

            // 2. Fetch and row-lock the autopsy entry
            $entry = $this->db->get_row($this->db->prepare(
                "SELECT * FROM {$itemsTable} WHERE entry_uid = %s AND student_id = %d FOR UPDATE",
                $entryUid,
                $studentId
            ), ARRAY_A);

            if (!$entry) {
                throw new Exception("Unauthorized: Question entry not found or does not belong to student.", 403);
            }

            $tz = $this->getTimezone();
            $tomorrowStr = (new DateTimeImmutable('now', $tz))->modify('+1 day')->format('Y-m-d');

            // 3. Reuse an existing valid linked review item
            if (!empty($entry['review_item_uid'])) {
                $linkedUid = $entry['review_item_uid'];
                // Global lookup without student constraint to detect foreign ownership vs truly missing
                $rawReviewItem = $reviewRepo->getItemByUid($linkedUid, null);

                if ($rawReviewItem) {
                    // Validate that the linked item belongs to the same student
                    if ((int) $rawReviewItem['student_id'] !== $studentId) {
                        throw new Exception("Security violation: Linked review item does not belong to the target student.", 403);
                    }

                    // If active, reuse immediately without creating duplicates
                    if (empty($rawReviewItem['is_archived'])) {
                        $this->db->query('ROLLBACK'); // Read-only path, release lock safely
                        return [
                            'success'        => true,
                            'already_linked' => true,
                            'message'        => "Concept is already in your Review Queue for active recall.",
                            'review_item'    => $rawReviewItem,
                            'entry_uid'      => $entryUid
                        ];
                    }

                    // If archived, unarchive and reschedule for tomorrow explicitly
                    $reviewRepo->archiveItem($linkedUid, $studentId, false);
                    $reviewRepo->updateItem($linkedUid, $studentId, [
                        'next_review_date' => $tomorrowStr
                    ], (int) $rawReviewItem['version']);

                    $updatedReviewItem = $reviewRepo->getItemByUid($linkedUid, $studentId);

                    $resCommit = $this->db->query('COMMIT');
                    if ($resCommit === false || !empty($this->db->last_error)) {
                        throw new Exception("Failed to commit review queue unarchive: " . $this->db->last_error);
                    }

                    return [
                        'success'        => true,
                        'already_linked' => true,
                        'unarchived'     => true,
                        'message'        => "Archived concept was unarchived and restored to your Review Queue for tomorrow.",
                        'review_item'    => $updatedReviewItem,
                        'entry_uid'      => $entryUid
                    ];
                } else {
                    // Stale link: linked item was missing/deleted from review table
                    error_log("CNM Mock Autopsy: Entry {$entryUid} had missing linked review item {$linkedUid}. Re-creating link.");
                }
            }

            // 4. Create new review item atomically inside the same transaction
            $conceptTitle = !empty($entry['chapter_link'])
                ? "{$entry['chapter_link']} (Q{$entry['question_ref']})"
                : "{$entry['subject']} Q{$entry['question_ref']}: {$entry['primary_cause']}";

            $prompt = $customPrompt 
                ?: ("What caused the error in Q{$entry['question_ref']} ({$entry['primary_cause']}), and what is the exact formula/principle?");

            $note = $customNote 
                ?: ("Test Q{$entry['question_ref']}: " . ($entry['what_happened'] ?: 'Error recorded during mock autopsy.') . 
                   "\nCorrective Action: " . ($entry['corrective_action'] ?: 'Review core concept and re-solve.'));

            $reviewItem = $reviewRepo->createItem($studentId, [
                'concept_title'    => $conceptTitle,
                'subject'          => $entry['subject'],
                'chapter_link'     => $entry['chapter_link'],
                'recall_prompt'    => $prompt,
                'short_note'       => $note,
                'next_review_date' => $tomorrowStr
            ]);

            if (empty($reviewItem) || empty($reviewItem['item_uid'])) {
                throw new Exception("Failed to create review item in queue.");
            }

            // Controlled test seam for failure path verification (assert rollback & zero orphans)
            if (!empty($options['test_force_failure_after_create'])) {
                throw new Exception("Controlled test seam failure: Simulated error after review item creation but before autopsy linking.");
            }

            // 5. Link review_item_uid to entry and check write result
            $updRes = $this->db->update(
                $itemsTable,
                [
                    'review_item_uid' => $reviewItem['item_uid'],
                    'updated_at'      => current_time('mysql')
                ],
                ['entry_uid' => $entryUid, 'student_id' => $studentId],
                ['%s', '%s'],
                ['%s', '%d']
            );

            if ($updRes === false) {
                throw new Exception("Failed to link review item to autopsy entry: " . $this->db->last_error);
            }

            if (!empty($this->db->last_error)) {
                throw new Exception("Database error linking review item: " . $this->db->last_error);
            }

            $resCommit = $this->db->query('COMMIT');
            if ($resCommit === false || !empty($this->db->last_error)) {
                throw new Exception("Failed to commit review queue linking: " . $this->db->last_error);
            }

            return [
                'success'     => true,
                'message'     => "Concept added to Review Queue for tomorrow's active recall.",
                'review_item' => $reviewItem,
                'entry_uid'   => $entryUid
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
}
