<?php
namespace CNM\Dashboard\Services;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;
use CNM\Dashboard\Database\UniversalToolRepository;

/**
 * BlueprintReadModelService
 *
 * AUTHORITATIVE DECISION & PLANNING ENGINE FOR 90-DAY EXAM EXECUTION BLUEPRINT V1
 *
 * Core Capabilities:
 * 1. Evidence-Based Assumptions: Prefills verified exam, class, dated baseline tests, chapter grades,
 *    existing planner commitments, and recorded study telemetry with source & date provenance.
 * 2. Exact Calendar & Capacity Math: Asia/Kolkata timezone, 90 calendar days default, shortened exam horizons,
 *    day-specific declared availability, buffer deduction, existing commitment deduction, and over-capacity guards.
 * 3. 3-Phase Roadmap & Milestones: Foundation & Recovery, Practice & Integration, Revision & Exam Execution
 *    with exact dates across all days (Weeks 1-12 = 7 days, Week 13 = 6 days).
 * 4. Capacity-Bounded Proposal Engine: Generates concrete daily tasks for next 7 days respecting prerequisites,
 *    student gaps (Grades C/B), and diagnostic assessment tasks when baseline data is sparse.
 * 5. Planner Lifecycle & Publishing: Single-source-of-truth integration with power_planner and daily_missions.
 *    Deduplicates tasks, verifies DB persistence, preserves completed/manual tasks on recalculation.
 * 6. Honest Progress & Weekly Review: Separately evaluates calendar position, published task completion,
 *    recorded focus minutes, and assessment trajectory. No fake predictions or guaranteed ranks.
 */
class BlueprintReadModelService {

    protected ?UniversalToolRepository $repository;
    protected DateTimeZone $timezone;

    /**
     * Non-destructive simulated source failures for verification testing
     */
    protected array $simulatedFailures = [];

    public function __construct(?UniversalToolRepository $repository = null) {
        $this->repository = $repository ?: (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : null);
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Set a simulated source failure for non-destructive testing
     */
    public function setSimulatedFailure(string $sourceKey, string $errorMessage): void {
        $this->simulatedFailures[$sourceKey] = $errorMessage;
    }

    /**
     * Clear all simulated failures
     */
    public function clearSimulatedFailures(): void {
        $this->simulatedFailures = [];
    }

    /**
     * Execute a database callback while suppressing raw HTML error output and checking `$wpdb->last_error`.
     *
     * @template T
     * @param callable(\wpdb):T $callback
     * @param string            $context
     * @return T
     */
    protected function runCheckedDbCall(callable $callback, string $context) {
        global $wpdb;
        if (!isset($wpdb) || !($wpdb instanceof \wpdb)) {
            throw new \RuntimeException("{$context}: Database connection unavailable.");
        }
        $prevSuppress = $wpdb->suppress_errors(true);
        $wpdb->last_error = '';
        try {
            $result = $callback($wpdb);
            if ($wpdb->last_error !== '') {
                throw new \RuntimeException("{$context}: {$wpdb->last_error}");
            }
            return $result;
        } finally {
            $wpdb->suppress_errors($prevSuppress);
        }
    }

    /**
     * Count canonical syllabus chapters for the resolved exam and class scope so
     * explicit `N/A` ("Not started") is strictly separated from `Unrated` ("Unassessed").
     *
     * @param array<string, array<string, mixed>> $chapterProfiles
     */
    protected function countCanonicalSyllabusChapters(string $exam, string $classLevel, array $chapterProfiles = []): int {
        $examNorm = strtoupper(trim($exam)) === 'NEET' ? 'NEET' : 'JEE';
        $activeSubjects = ($examNorm === 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        $cleanClass = strtolower(trim($classLevel));
        $has11 = str_contains($cleanClass, '11');
        $has12 = str_contains($cleanClass, '12');
        if ($has11 && !$has12) {
            $classes = ['Class 11'];
        } elseif ($has12 && !$has11) {
            $classes = ['Class 12'];
        } else {
            $classes = ['Class 11', 'Class 12'];
        }

        $master = ChapterPriorityEngine::getMasterChaptersList();

        // If the student explicitly assessed chapters across both Class 11 and Class 12,
        // evaluate against the combined 11 & 12 syllabus so unassessed count never underflows.
        if (count($classes) === 1 && !empty($chapterProfiles)) {
            $otherClass = ($classes[0] === 'Class 11') ? 'Class 12' : 'Class 11';
            foreach ($activeSubjects as $subj) {
                foreach (($master[$otherClass][$subj] ?? []) as $cName) {
                    $otherId = md5("{$otherClass}_{$subj}_{$cName}");
                    if (isset($chapterProfiles[$otherId])) {
                        $classes = ['Class 11', 'Class 12'];
                        break 2;
                    }
                }
            }
        }

        $total = 0;
        foreach ($classes as $cls) {
            foreach ($activeSubjects as $subj) {
                $total += count($master[$cls][$subj] ?? []);
            }
        }
        return $total;
    }

    /**
     * Main Entrypoint: Build authoritative Blueprint read model
     *
     * @param int $studentId
     * @param array $overrides
     * @return array
     */
    public function buildBlueprint(int $studentId, array $overrides = []): array {
        global $wpdb;

        $tz = $this->timezone;
        $nowKolkata = new DateTimeImmutable('now', $tz);
        $todayStr = $nowKolkata->format('Y-m-d');

        // 1. Fetch saved Blueprint State from Universal Tool States
        $savedBlueprintState = $this->loadSavedBlueprintState($studentId);
        $savedAssumptions = $savedBlueprintState['assumptions'] ?? [];
        $savedTasks = $savedBlueprintState['proposed_tasks_next_7_days'] ?? [];
        $publishedInfo = $savedBlueprintState['published_info'] ?? [
            'published_at'           => null,
            'published_through_date' => null,
            'published_task_ids'     => []
        ];

        // 2. Gather Evidence Inputs (Exam, Class, Baseline Scores, Chapter Grades, Focus Time, Planner Commitments)
        $evidence = $this->gatherEvidenceInputs($studentId, $todayStr);

        // 3. Resolve Assumptions (merging Saved State -> Overrides -> Evidence Prefills)
        $assumptions = $this->resolveAssumptions($evidence, $savedAssumptions, $overrides, $todayStr);

        // 4. Validate Dates & Compute Horizon & Phases
        $horizon = $this->calculateHorizonAndPhases($assumptions['start_date'], $assumptions['exam_date']);

        // 5. Calculate Capacity for the next 7 days
        $capacitySummary = $this->calculateNext7DaysCapacity(
            $studentId,
            $assumptions['start_date'],
            $assumptions['weekly_availability_hours'],
            (float) $assumptions['buffer_pct'],
            $assumptions['unavailable_dates'] ?? []
        );

        // 6. Generate or Retain Proposed Tasks for Next 7 Days
        $tasksResult = $this->resolveProposedTasks(
            $studentId,
            $assumptions,
            $horizon,
            $capacitySummary,
            $savedTasks,
            !empty($overrides['regenerate_draft'])
        );
        $proposedTasks = $tasksResult['tasks'];
        $unscheduledTasks = $tasksResult['unscheduled_tasks'];
        $proposedWorkloadMinutes = $tasksResult['total_proposed_minutes'];

        // Update capacity summary with proposed workload
        $capacitySummary['proposed_workload_minutes'] = $proposedWorkloadMinutes;
        $capacitySummary['capacity_shortfall_minutes'] = max(0, $proposedWorkloadMinutes - $capacitySummary['net_capacity_minutes']);
        $capacitySummary['is_over_capacity'] = ($proposedWorkloadMinutes > $capacitySummary['net_capacity_minutes']) 
            || ($capacitySummary['net_capacity_minutes'] <= 0)
            || (count($unscheduledTasks) > 0);
        $capacitySummary['unscheduled_tasks'] = $unscheduledTasks;

        // 7. Build Full Horizon Weekly Milestones (13 weeks for full 90-day plan)
        $weeklyMilestones = $this->buildWeeklyMilestones($assumptions, $horizon);

        // 8. Calculate Honest Progress & Review Metrics
        $progress = $this->calculateProgressMetrics($studentId, $horizon, $publishedInfo, $evidence);

        // 9. Weekly Review Data
        $weeklyReview = $this->calculateWeeklyReview($studentId, $assumptions['start_date'], $publishedInfo, $evidence, $capacitySummary);

        return [
            'meta' => [
                'student_id'             => $studentId,
                'blueprint_id'           => $savedBlueprintState['blueprint_id'] ?? ('bp_' . $studentId . '_' . time()),
                'version'                => (int) ($savedBlueprintState['version'] ?? 1),
                'status'                 => $savedBlueprintState['status'] ?? 'draft',
                'generated_at'           => $nowKolkata->format('Y-m-d H:i:s'),
                'timezone'               => 'Asia/Kolkata',
                'today_date'             => $todayStr,
                'has_unavailable_sources'=> !empty($evidence['has_unavailable_sources']),
                'source_status'          => $evidence['source_status'],
            ],
            'assumptions'               => $assumptions,
            'evidence_inputs'           => $evidence['inputs'],
            'horizon'                   => $horizon,
            'capacity_summary'          => $capacitySummary,
            'progress'                  => $progress,
            'weekly_milestones'         => $weeklyMilestones,
            'proposed_tasks_next_7_days'=> $proposedTasks,
            'published_info'            => $publishedInfo,
            'revision_diff'             => $savedBlueprintState['revision_diff'] ?? null,
            'weekly_review'             => $weeklyReview,
            'evidence_ledger'           => $this->buildEvidenceLedger($evidence, $assumptions, $horizon),
        ];
    }

    /**
     * Gather Evidence Inputs from Authoritative Databases
     */
    protected function gatherEvidenceInputs(int $studentId, string $todayStr): array {
        global $wpdb;

        $sourceStatus = [
            'profile_meta'   => ['status' => 'available', 'error' => null],
            'test_scores'    => ['status' => 'available', 'error' => null],
            'rank_snapshot'  => ['status' => 'available', 'error' => null],
            'power_planner'  => ['status' => 'available', 'error' => null],
            'focus_sessions' => ['status' => 'available', 'error' => null],
        ];
        $hasUnavailable = false;

        // Check simulated failures
        foreach ($this->simulatedFailures as $k => $err) {
            if (isset($sourceStatus[$k])) {
                $sourceStatus[$k] = ['status' => 'source_unavailable', 'error' => $err];
                $hasUnavailable = true;
            }
        }

        // 1. Profile Meta (Exam, Class, Target Year)
        $savedExam = 'JEE';
        $savedClass = 'Class 12';
        $savedExamDate = null;
        if ($sourceStatus['profile_meta']['status'] === 'available') {
            $examMeta = get_user_meta($studentId, 'cnm_target_exam', true);
            if (!empty($examMeta)) {
                $savedExam = strtoupper(trim($examMeta));
            }
            $classMeta = get_user_meta($studentId, 'cnm_class', true);
            if (!empty($classMeta)) {
                $savedClass = trim($classMeta);
            }
            $dateMeta = get_user_meta($studentId, 'cnm_exam_date', true);
            if (!empty($dateMeta)) {
                $savedExamDate = trim($dateMeta);
            }
        }

        // 2. Dated Assessment Baseline (checked DB query: real query errors never masquerade as "No assessments recorded")
        $latestTest = null;
        if ($sourceStatus['test_scores']['status'] === 'available') {
            try {
                $row = $this->runCheckedDbCall(function (\wpdb $db) use ($studentId) {
                    return $db->get_row($db->prepare(
                        "SELECT score_id, test_name_custom, test_type, test_scope, attempt_date, score_obtained, max_marks, score_percentage, subject_id
                         FROM {$db->prefix}cnm_test_scores
                         WHERE student_id = %d
                         ORDER BY attempt_date DESC, score_id DESC
                         LIMIT 1",
                        $studentId
                    ), ARRAY_A);
                }, 'Failed reading test_scores baseline');
                if ($row) {
                    $latestTest = [
                        'score_id'         => (int) $row['score_id'],
                        'test_name'        => $row['test_name_custom'] ?: 'Diagnostic Assessment',
                        'test_type'        => $row['test_type'] ?: 'Mock Test',
                        'scope'            => $row['test_scope'] ?: 'Full Syllabus',
                        'attempt_date'     => $row['attempt_date'],
                        'score_obtained'   => (float) $row['score_obtained'],
                        'max_marks'        => (float) $row['max_marks'],
                        'score_percentage' => $row['score_percentage'] !== null ? (float) $row['score_percentage'] : null,
                        'subject_id'       => (int) $row['subject_id'],
                        'source'           => "Test Scores ({$row['attempt_date']})",
                    ];
                }
            } catch (Throwable $e) {
                $sourceStatus['test_scores'] = ['status' => 'source_unavailable', 'error' => $e->getMessage()];
                $hasUnavailable = true;
            }
        }

        // 3. Chapter Preparation Records (Rank Snapshot — unified subtopic & chapter reader)
        $chapterGrades = [];
        $chapterProfiles = [];
        $coverageCounts = ['fully_rated' => 0, 'partially_rated' => 0];
        $rankSnapshotUpdated = null;
        $chapterGradeOrigin = 'student-reported';
        if ($sourceStatus['rank_snapshot']['status'] === 'available') {
            try {
                $assessmentSnapshot = $this->readAuthoritativeChapterAssessments($studentId, true);
                $chapterGrades = $assessmentSnapshot['grades'];
                $chapterProfiles = $assessmentSnapshot['profiles'];
                $coverageCounts = $assessmentSnapshot['coverage_counts'];
                $rankSnapshotUpdated = $assessmentSnapshot['updated_at'];
                $chapterGradeOrigin = $assessmentSnapshot['origin'];
            } catch (Throwable $e) {
                $sourceStatus['rank_snapshot'] = ['status' => 'source_unavailable', 'error' => $e->getMessage()];
                $hasUnavailable = true;
            }
        }

        $originLabel = match($chapterGradeOrigin) {
            'mentor-entered'     => 'Mentor-Entered',
            'assessment-derived' => 'Assessment-Derived',
            default              => 'Student-Reported'
        };

        // Explicit Grade Counts (only explicitly assessed A/B/C/N/A items; Unrated chapters remain omitted/unassessed)
        $gradeCounts = ['A' => 0, 'B' => 0, 'C' => 0, 'N/A' => 0];
        foreach ($chapterGrades as $g) {
            $gNorm = strtoupper(trim((string)$g));
            if ($gNorm === 'NA') {
                $gNorm = 'N/A';
            }
            if (isset($gradeCounts[$gNorm])) {
                $gradeCounts[$gNorm]++;
            }
        }

        $totalSyllabusChapters = $this->countCanonicalSyllabusChapters($savedExam, $savedClass, $chapterProfiles);
        $totalAssessedChapters = (int) ($coverageCounts['fully_rated'] ?? 0) + (int) ($coverageCounts['partially_rated'] ?? 0);
        if ($totalAssessedChapters === 0 && count($chapterGrades) > 0) {
            $totalAssessedChapters = count($chapterGrades);
        }
        $unassessedChapters = max(0, $totalSyllabusChapters - $totalAssessedChapters);
        $coverageCounts['unassessed'] = $unassessedChapters;
        $coverageCounts['total_syllabus_chapters'] = $totalSyllabusChapters;

        $chapterDisplaySummary = ($sourceStatus['rank_snapshot']['status'] === 'available')
            ? sprintf(
                'A: %d | B: %d | C: %d | N/A (Not started): %d | Unrated: %d%s',
                $gradeCounts['A'],
                $gradeCounts['B'],
                $gradeCounts['C'],
                $gradeCounts['N/A'],
                $unassessedChapters,
                ((int) ($coverageCounts['partially_rated'] ?? 0) > 0)
                    ? sprintf(' (%d partly rated)', (int) $coverageCounts['partially_rated'])
                    : ''
            )
            : 'Rank Snapshot source temporarily unavailable';

        // 4. Existing Planner Commitments & Saved Planner Availability
        $plannerBlocksCountNext7Days = 0;
        $plannerMinutesNext7Days = 0;
        $untimedBlocksCountNext7Days = 0;
        $plannerLastUpdated = null;
        $plannerRevision = 0;
        $plannerSavedDailyAvailability = null;
        $plannerSavedWeeklyAvailability = null;
        if ($sourceStatus['power_planner']['status'] === 'available') {
            try {
                $pState = $this->runCheckedDbCall(function () use ($studentId) {
                    return $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
                }, 'Failed reading power_planner state');
                if ($pState && isset($pState->data_decoded)) {
                    $pData = $pState->data_decoded;
                    $plannerLastUpdated = $pState->updated_at;
                    $plannerRevision = isset($pData['revision']) ? (int) $pData['revision'] : 0;
                    $plannerMap = $pData['planner'] ?? [];

                    if (isset($pData['assumptions']) && is_array($pData['assumptions'])) {
                        $pAssump = $pData['assumptions'];
                        if (isset($pAssump['daily_availability_hours']) && is_array($pAssump['daily_availability_hours'])) {
                            $plannerSavedDailyAvailability = $pAssump['daily_availability_hours'];
                        }
                        if (
                            array_key_exists('weekly_availability_hours', $pAssump)
                            && $pAssump['weekly_availability_hours'] !== null
                            && $pAssump['weekly_availability_hours'] !== ''
                            && is_numeric($pAssump['weekly_availability_hours'])
                        ) {
                            $plannerSavedWeeklyAvailability = max(0.0, (float) $pAssump['weekly_availability_hours']);
                        }
                    }

                    $tz = $this->timezone;
                    $startObj = new DateTimeImmutable($todayStr, $tz);
                    for ($d = 0; $d < 7; $d++) {
                        $dateKey = $startObj->modify("+{$d} days")->format('Y-m-d');
                        $dayBlocks = $plannerMap[$dateKey]['blocks'] ?? [];
                        foreach ($dayBlocks as $b) {
                            // Filter out existing blueprint imported blocks
                            if (!empty($b['origin']) && $b['origin'] === 'blueprint') {
                                continue;
                            }
                            if (!empty($b['blueprint_task_id'])) {
                                continue;
                            }
                            $plannerBlocksCountNext7Days++;
                            $dur = isset($b['duration']) ? (int)$b['duration'] : 0;
                            if ($dur > 0) {
                                $plannerMinutesNext7Days += $dur;
                            } else {
                                $untimedBlocksCountNext7Days++;
                            }
                        }
                    }
                }
            } catch (Throwable $e) {
                $sourceStatus['power_planner'] = ['status' => 'source_unavailable', 'error' => $e->getMessage()];
                $hasUnavailable = true;
            }
        }

        // 5. Recent Recorded Study Time (last 7 complete days from wp_cnm_focus_sessions)
        $recordedTimerHoursLast7Days = 0.0;
        $focusSessionsCountLast7Days = 0;
        $recordedManualHoursLast7Days = 0.0;
        $manualSessionsCountLast7Days = 0;
        if ($sourceStatus['focus_sessions']['status'] === 'available') {
            try {
                $sevenDaysAgo = (new DateTimeImmutable($todayStr, $this->timezone))->modify('-7 days')->format('Y-m-d 00:00:00');
                $yesterdayEnd = (new DateTimeImmutable($todayStr, $this->timezone))->modify('-1 day')->format('Y-m-d 23:59:59');
                $sessions = $this->runCheckedDbCall(function (\wpdb $db) use ($studentId, $sevenDaysAgo, $yesterdayEnd) {
                    $rows = $db->get_results($db->prepare(
                        "SELECT session_id, duration_seconds, is_manual, completion_status, completed_at
                         FROM {$db->prefix}cnm_focus_sessions
                         WHERE student_id = %d AND completed_at >= %s AND completed_at <= %s AND completion_status != 'abandoned'",
                        $studentId,
                        $sevenDaysAgo,
                        $yesterdayEnd
                    ), ARRAY_A);
                    return is_array($rows) ? $rows : [];
                }, 'Failed reading focus_sessions telemetry');
                $timerSecs = 0;
                $manualSecs = 0;
                foreach ($sessions as $s) {
                    $dur = (int) ($s['duration_seconds'] ?? 0);
                    if (!empty($s['is_manual'])) {
                        $manualSecs += $dur;
                        $manualSessionsCountLast7Days++;
                    } else {
                        $timerSecs += $dur;
                        $focusSessionsCountLast7Days++;
                    }
                }
                $recordedTimerHoursLast7Days = round($timerSecs / 3600, 1);
                $recordedManualHoursLast7Days = round($manualSecs / 3600, 1);
            } catch (Throwable $e) {
                $sourceStatus['focus_sessions'] = ['status' => 'source_unavailable', 'error' => $e->getMessage()];
                $hasUnavailable = true;
            }
        }

        $testScoresAvailable = ($sourceStatus['test_scores']['status'] === 'available');
        $rankSnapshotAvailable = ($sourceStatus['rank_snapshot']['status'] === 'available');
        $plannerAvailable = ($sourceStatus['power_planner']['status'] === 'available');
        $focusSessionsAvailable = ($sourceStatus['focus_sessions']['status'] === 'available');

        return [
            'has_unavailable_sources' => $hasUnavailable,
            'source_status'           => $sourceStatus,
            'inputs' => [
                'target_exam' => [
                    'value'       => $savedExam,
                    'source'      => 'Student Profile',
                    'updated_at'  => null,
                    'is_verified' => true,
                ],
                'class_level' => [
                    'value'       => $savedClass,
                    'source'      => 'Student Profile',
                    'updated_at'  => null,
                    'is_verified' => true,
                ],
                'exam_date' => [
                    'value'       => $savedExamDate,
                    'source'      => $savedExamDate ? 'Saved Student Goal' : 'Unspecified',
                    'updated_at'  => null,
                    'is_verified' => !empty($savedExamDate),
                ],
                'latest_assessment' => [
                    'has_test'           => ($latestTest !== null),
                    'source_unavailable' => !$testScoresAvailable,
                    'test'               => $latestTest,
                    'source'             => !$testScoresAvailable
                        ? 'Source Unavailable'
                        : ($latestTest ? $latestTest['source'] : 'No assessments recorded'),
                    'updated_at'         => $latestTest['attempt_date'] ?? null,
                    'is_verified'        => $testScoresAvailable && ($latestTest !== null),
                ],
                'chapter_grades' => [
                    'has_records'             => (count($chapterGrades) > 0),
                    'source_unavailable'      => !$rankSnapshotAvailable,
                    'counts'                  => $gradeCounts,
                    'coverage_counts'         => $coverageCounts,
                    'unassessed_count'        => $unassessedChapters,
                    'total_syllabus_chapters' => $totalSyllabusChapters,
                    'display_summary'         => $chapterDisplaySummary,
                    'total_rated'             => count($chapterGrades),
                    'origin'                  => $chapterGradeOrigin,
                    'origin_label'            => $originLabel,
                    'mastery_notice'          => 'Grade A reflects reported preparation familiarity, not proven exam mastery. Explicit N/A denotes topics not started yet, distinct from Unrated.',
                    'source'                  => !$rankSnapshotAvailable
                        ? 'Source Unavailable'
                        : ($rankSnapshotUpdated ? "Rank Snapshot ({$originLabel}, {$rankSnapshotUpdated})" : 'Not assessed'),
                    'updated_at'              => $rankSnapshotUpdated,
                    'is_verified'             => $rankSnapshotAvailable && ($rankSnapshotUpdated !== null),
                ],
                'planner_commitments' => [
                    'existing_blocks_next_7_days'    => $plannerBlocksCountNext7Days,
                    'existing_minutes_next_7_days'   => $plannerMinutesNext7Days,
                    'existing_hours_next_7_days'     => round($plannerMinutesNext7Days / 60, 1),
                    'untimed_blocks_count'           => $untimedBlocksCountNext7Days,
                    'saved_daily_availability_hours' => $plannerSavedDailyAvailability,
                    'saved_weekly_availability_hours'=> $plannerSavedWeeklyAvailability,
                    'source_unavailable'             => !$plannerAvailable,
                    'source'                         => !$plannerAvailable
                        ? 'Source Unavailable'
                        : ($plannerLastUpdated ? "Power Planner ({$plannerLastUpdated})" : 'Power Planner'),
                    'updated_at'                     => $plannerLastUpdated,
                    'revision'                       => $plannerRevision,
                    'is_verified'                    => $plannerAvailable,
                ],
                'recorded_study' => [
                    'timer_hours_last_7_days'  => $recordedTimerHoursLast7Days,
                    'session_count'            => $focusSessionsCountLast7Days,
                    'manual_hours_last_7_days' => $recordedManualHoursLast7Days,
                    'manual_session_count'     => $manualSessionsCountLast7Days,
                    'total_observed_hours'     => round($recordedTimerHoursLast7Days + $recordedManualHoursLast7Days, 1),
                    'source_unavailable'       => !$focusSessionsAvailable,
                    'source_table'             => $wpdb->prefix . 'cnm_focus_sessions',
                    'fields_used'              => ['session_id', 'student_id', 'duration_seconds', 'is_manual', 'completion_status', 'completed_at'],
                    'timezone'                 => 'Asia/Kolkata',
                    'source'                   => $focusSessionsAvailable
                        ? 'Focus Sessions Telemetry (wp_cnm_focus_sessions)'
                        : 'Source Unavailable',
                    'is_verified'              => $focusSessionsAvailable,
                    'note'                     => 'Observed study history from wp_cnm_focus_sessions. Duration reflects net duration_seconds with pauses pre-subtracted by the Focus Block controller in Asia/Kolkata timestamps.',
                ]
            ]
        ];
    }

    /**
     * Resolve Assumptions from Evidence, Saved State, and Overrides
     */
    protected function resolveAssumptions(array $evidence, array $savedAssumptions, array $overrides, string $todayStr): array {
        $inputs = $evidence['inputs'];

        // Exam
        $exam = $overrides['target_exam'] ?? $savedAssumptions['target_exam'] ?? $inputs['target_exam']['value'] ?? 'JEE';
        $exam = in_array(strtoupper($exam), ['JEE', 'NEET'], true) ? strtoupper($exam) : 'JEE';

        // Class
        $classLevel = $overrides['class_level'] ?? $savedAssumptions['class_level'] ?? $inputs['class_level']['value'] ?? 'Class 12';

        // Start Date (Defaults strictly to today Asia/Kolkata)
        $startDate = $overrides['start_date'] ?? $savedAssumptions['start_date'] ?? $todayStr;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = $todayStr;
        }

        // Exam Date (Optional or prefilled)
        $examDate = $overrides['exam_date'] ?? $savedAssumptions['exam_date'] ?? $inputs['exam_date']['value'] ?? null;
        if ($examDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate)) {
            $examDate = null;
        }

        // Target Score & Maximum
        $maxScore = ($exam === 'NEET') ? 720 : 300;
        $defaultTarget = ($exam === 'NEET') ? 650 : 210;
        $targetScore = isset($overrides['target_score']) 
            ? min($maxScore, max(1, (int)$overrides['target_score'])) 
            : (isset($savedAssumptions['target_score']) ? (int)$savedAssumptions['target_score'] : $defaultTarget);

        // Weekly Availability by Day (Hours per day) — connected with Power Planner saved availability
        $defaultAvailability = [
            'Monday'    => 4.5,
            'Tuesday'   => 4.5,
            'Wednesday' => 4.5,
            'Thursday'  => 4.5,
            'Friday'    => 4.5,
            'Saturday'  => 6.0,
            'Sunday'    => 6.0,
        ];
        $weeklyAvailability = $defaultAvailability;
        $availabilitySource = 'Default Planning Assumption';

        $plannerDailyAvail = $inputs['planner_commitments']['saved_daily_availability_hours'] ?? null;
        $plannerWeeklyAvail = $inputs['planner_commitments']['saved_weekly_availability_hours'] ?? null;

        if (isset($overrides['weekly_availability_hours']) && is_array($overrides['weekly_availability_hours'])) {
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($overrides['weekly_availability_hours'][$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float)$overrides['weekly_availability_hours'][$day]));
                }
            }
            $availabilitySource = 'Blueprint Assumptions';
        } elseif (isset($savedAssumptions['weekly_availability_hours']) && is_array($savedAssumptions['weekly_availability_hours'])) {
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($savedAssumptions['weekly_availability_hours'][$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float)$savedAssumptions['weekly_availability_hours'][$day]));
                }
            }
            $availabilitySource = !empty($savedAssumptions['availability_source'])
                ? (string) $savedAssumptions['availability_source']
                : 'Blueprint Assumptions';
        } elseif (is_array($plannerDailyAvail) && !empty($plannerDailyAvail)) {
            $dailySum = 0.0;
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($plannerDailyAvail[$day]) && is_numeric($plannerDailyAvail[$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float) $plannerDailyAvail[$day]));
                }
                $dailySum += $weeklyAvailability[$day];
            }
            // If Power Planner saved a scalar weekly_availability_hours (via PlanJourneyService::saveAvailability)
            // without recalculating daily_availability_hours, scale daily slots proportionally so weekly totals match.
            if ($plannerWeeklyAvail !== null && abs($dailySum - (float) $plannerWeeklyAvail) > 0.1) {
                if ((float) $plannerWeeklyAvail <= 0.0) {
                    foreach ($defaultAvailability as $day => $defVal) {
                        $weeklyAvailability[$day] = 0.0;
                    }
                } elseif ($dailySum > 0.0) {
                    $ratio = (float) $plannerWeeklyAvail / $dailySum;
                    foreach ($defaultAvailability as $day => $defVal) {
                        $weeklyAvailability[$day] = round(max(0.0, min(16.0, $weeklyAvailability[$day] * $ratio)), 2);
                    }
                } else {
                    $perDay = round(max(0.0, min(16.0, (float) $plannerWeeklyAvail / 7.0)), 2);
                    foreach ($defaultAvailability as $day => $defVal) {
                        $weeklyAvailability[$day] = $perDay;
                    }
                }
            }
            $availabilitySource = 'Power Planner';
        } elseif ($plannerWeeklyAvail !== null) {
            $defaultSum = array_sum($defaultAvailability);
            if ((float) $plannerWeeklyAvail <= 0.0) {
                foreach ($defaultAvailability as $day => $defVal) {
                    $weeklyAvailability[$day] = 0.0;
                }
            } else {
                $ratio = (float) $plannerWeeklyAvail / $defaultSum;
                foreach ($defaultAvailability as $day => $defVal) {
                    $weeklyAvailability[$day] = round(max(0.0, min(16.0, $defVal * $ratio)), 2);
                }
            }
            $availabilitySource = 'Power Planner';
        }

        $weeklyAvailabilityTotalHours = round(array_sum($weeklyAvailability), 2);

        // Buffer Percentage (Editable 0% to 50%, default 15%)
        $bufferPct = 15.0;
        if (isset($overrides['buffer_pct'])) {
            $bufferPct = max(0.0, min(50.0, (float)$overrides['buffer_pct']));
        } elseif (isset($savedAssumptions['buffer_pct'])) {
            $bufferPct = max(0.0, min(50.0, (float)$savedAssumptions['buffer_pct']));
        }

        // Priority Topics / Gaps overrides
        $priorityTopics = $overrides['priority_topics'] ?? $savedAssumptions['priority_topics'] ?? [];

        // Unavailable Dates overrides (e.g. ['2026-10-18'])
        $rawUnavailable = $overrides['unavailable_dates'] ?? $savedAssumptions['unavailable_dates'] ?? [];
        $unavailableDates = [];
        if (is_array($rawUnavailable)) {
            foreach ($rawUnavailable as $ud) {
                if (is_string($ud) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ud)) {
                    $unavailableDates[] = $ud;
                }
            }
        }
        $unavailableDates = array_values(array_unique($unavailableDates));

        return [
            'target_exam'                     => $exam,
            'class_level'                     => $classLevel,
            'start_date'                      => $startDate,
            'exam_date'                       => $examDate,
            'target_score'                    => $targetScore,
            'max_score'                       => $maxScore,
            'target_score_label'              => "{$targetScore} / {$maxScore} (Student Goal)",
            'weekly_availability_hours'       => $weeklyAvailability,
            'weekly_availability_total_hours' => $weeklyAvailabilityTotalHours,
            'availability_source'             => $availabilitySource,
            'buffer_pct'                      => $bufferPct,
            'priority_topics'                 => $priorityTopics,
            'unavailable_dates'               => $unavailableDates,
        ];
    }

    /**
     * Calculate Exact Dates, Horizon, and 3 Phase Boundaries
     */
    public function calculateHorizonAndPhases(string $startDateStr, ?string $examDateStr): array {
        $tz = $this->timezone;
        $startObj = new DateTimeImmutable($startDateStr, $tz);

        // Standard 90-day horizon: start date + 89 days (90 calendar days total)
        $defaultEndObj = $startObj->modify('+89 days');
        $defaultEndDateStr = $defaultEndObj->format('Y-m-d');

        $isShortened = false;
        $shortenedReason = null;
        $endObj = $defaultEndObj;
        $endDateStr = $defaultEndDateStr;
        $totalDays = 90;

        if ($examDateStr) {
            $examObj = new DateTimeImmutable($examDateStr, $tz);
            // Validation: exam date must be strictly after start date
            if ($examObj <= $startObj) {
                throw new Exception("Exam date ({$examDateStr}) must be strictly after plan start date ({$startDateStr}).");
            }

            // If exam arrives before default 90-day end date:
            // End preparation on the day preceding the exam!
            $precedingDayObj = $examObj->modify('-1 day');
            if ($precedingDayObj < $defaultEndObj) {
                $endObj = $precedingDayObj;
                $endDateStr = $endObj->format('Y-m-d');
                $diff = $startObj->diff($endObj);
                $totalDays = $diff->days + 1;
                $isShortened = true;
                $shortenedReason = "Preparation concludes on {$endDateStr}, the day preceding your scheduled exam on {$examDateStr} ({$totalDays} calendar days total).";
            }
        }

        // Calculate 3 Phases
        // For full 90 days: 30 / 30 / 30
        // For shortened N days: proportional 1/3, 1/3, remainder
        $p1Days = (int) floor($totalDays / 3);
        $p2Days = (int) floor($totalDays / 3);
        $p3Days = $totalDays - ($p1Days + $p2Days);

        $p1StartObj = $startObj;
        $p1EndObj   = $p1StartObj->modify('+' . ($p1Days - 1) . ' days');

        $p2StartObj = $p1EndObj->modify('+1 day');
        $p2EndObj   = $p2StartObj->modify('+' . ($p2Days - 1) . ' days');

        $p3StartObj = $p2EndObj->modify('+1 day');
        $p3EndObj   = $endObj;

        $phases = [
            [
                'phase_num'    => 1,
                'name'         => 'Foundation & Recovery',
                'days_count'   => $p1Days,
                'start_date'   => $p1StartObj->format('Y-m-d'),
                'end_date'     => $p1EndObj->format('Y-m-d'),
                'description'  => 'Establish study cadence, address verified high-leverage foundational gaps, and calibrate baseline diagnostic assessments.',
                'heuristic_tag'=> 'Planning heuristic; actual recovery pace depends on student practice consistency.'
            ],
            [
                'phase_num'    => 2,
                'name'         => 'Practice & Integration',
                'days_count'   => $p2Days,
                'start_date'   => $p2StartObj->format('Y-m-d'),
                'end_date'     => $p2EndObj->format('Y-m-d'),
                'description'  => 'Elevate problem-solving volume, execute multi-concept PYQs, and integrate cross-chapter problem solving.',
                'heuristic_tag'=> 'Planning heuristic; does not guarantee linear score trajectory.'
            ],
            [
                'phase_num'    => 3,
                'name'         => 'Revision & Exam Execution',
                'days_count'   => $p3Days,
                'start_date'   => $p3StartObj->format('Y-m-d'),
                'end_date'     => $p3EndObj->format('Y-m-d'),
                'description'  => 'Full-length timed mock autopsies, formula recall reinforcement, speed calibration, and exam-day mental conditioning.',
                'heuristic_tag'=> 'Planning heuristic; focus on exam-condition fidelity and mistake elimination.'
            ],
        ];

        // Total weeks in horizon
        $totalWeeks = (int) ceil($totalDays / 7);

        return [
            'start_date'       => $startDateStr,
            'end_date'         => $endDateStr,
            'total_days'       => $totalDays,
            'total_weeks'      => $totalWeeks,
            'is_shortened'     => $isShortened,
            'shortened_reason' => $shortenedReason,
            'phases'           => $phases,
        ];
    }

    /**
     * Calculate 7-Day Net Capacity respecting Day Availability, Buffer %, and Existing Planner Commitments
     */
    public function calculateNext7DaysCapacity(
        int $studentId,
        string $startDateStr,
        array $weeklyAvailabilityHours,
        float $bufferPct,
        array $unavailableDates = []
    ): array {
        $tz = $this->timezone;
        $startObj = new DateTimeImmutable($startDateStr, $tz);

        // Fetch existing commitments from Power Planner
        $plannerMap = [];
        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded)) {
                $plannerMap = $pState->data_decoded['planner'] ?? [];
            }
        } catch (Exception $e) {}

        $dailyCapacityLedger = [];
        $totalDeclaredMinutes = 0;
        $totalBufferMinutes = 0;
        $totalExistingCommitmentMinutes = 0;
        $totalUntimedCount = 0;
        $totalNetCapacityMinutes = 0;

        for ($d = 0; $d < 7; $d++) {
            $dayObj = $startObj->modify("+{$d} days");
            $dateKey = $dayObj->format('Y-m-d');
            $dayName = $dayObj->format('l');

            $isUnavailable = in_array($dateKey, $unavailableDates, true);
            $declaredHrs = $isUnavailable ? 0.0 : (float) ($weeklyAvailabilityHours[$dayName] ?? 4.5);
            $declaredMin = (int) round($declaredHrs * 60);
            $totalDeclaredMinutes += $declaredMin;

            $bufMin = $isUnavailable ? 0 : (int) round($declaredMin * ($bufferPct / 100));
            $totalBufferMinutes += $bufMin;

            // Existing timed and untimed blocks in Planner on this date
            $existingMin = 0;
            $untimedCount = 0;
            $existingBlocks = $plannerMap[$dateKey]['blocks'] ?? [];

            foreach ($existingBlocks as $block) {
                // Ignore previously imported blueprint blocks during recalculation
                if (!empty($block['origin']) && $block['origin'] === 'blueprint') {
                    continue;
                }
                if (!empty($block['blueprint_task_id'])) {
                    continue;
                }

                $bDur = isset($block['duration']) ? (int) $block['duration'] : 0;
                if ($bDur > 0) {
                    $existingMin += $bDur;
                } else {
                    $untimedCount++;
                }
            }

            $totalExistingCommitmentMinutes += $existingMin;
            $totalUntimedCount += $untimedCount;

            // Day Net Capacity = max(0, (Declared - Buffer) - Existing Commitments)
            $availableAfterBuffer = max(0, $declaredMin - $bufMin);
            $dayNetCapacity = max(0, $availableAfterBuffer - $existingMin);
            $totalNetCapacityMinutes += $dayNetCapacity;

            $dailyCapacityLedger[] = [
                'date'                        => $dateKey,
                'day_name'                    => $dayName,
                'is_unavailable'              => $isUnavailable,
                'declared_minutes'            => $declaredMin,
                'declared_hours'              => round($declaredMin / 60, 1),
                'buffer_minutes'              => $bufMin,
                'existing_commitment_minutes' => $existingMin,
                'existing_commitment_hours'   => round($existingMin / 60, 1),
                'untimed_commitments_count'   => $untimedCount,
                'net_capacity_minutes'        => $dayNetCapacity,
                'net_capacity_hours'          => round($dayNetCapacity / 60, 1),
            ];
        }

        return [
            'declared_available_minutes'    => $totalDeclaredMinutes,
            'declared_available_hours'      => round($totalDeclaredMinutes / 60, 1),
            'buffer_percentage'             => $bufferPct,
            'buffer_minutes'                => $totalBufferMinutes,
            'buffer_hours'                  => round($totalBufferMinutes / 60, 1),
            'existing_commitments_minutes'  => $totalExistingCommitmentMinutes,
            'existing_commitments_hours'    => round($totalExistingCommitmentMinutes / 60, 1),
            'untimed_commitments_count'     => $totalUntimedCount,
            'net_capacity_minutes'          => $totalNetCapacityMinutes,
            'net_capacity_hours'            => round($totalNetCapacityMinutes / 60, 1),
            'daily_ledger'                  => $dailyCapacityLedger,
            'untimed_warning'               => ($totalUntimedCount > 0)
                ? "{$totalUntimedCount} untimed task(s) in Planner surfaced for review; not silently treated as zero workload."
                : null
        ];
    }

    /**
     * Resolve Proposed Tasks: If saved tasks exist and no regeneration requested, preserve them;
     * otherwise generate fresh capacity-bounded tasks.
     */
    protected function resolveProposedTasks(
        int $studentId,
        array $assumptions,
        array $horizon,
        array $capacitySummary,
        array $savedTasks,
        bool $forceRegenerate = false
    ): array {
        if (!empty($savedTasks) && !$forceRegenerate) {
            $totalProposed = 0;
            foreach ($savedTasks as $t) {
                $totalProposed += (int) ($t['estimated_minutes'] ?? 60);
            }
            return [
                'tasks'                  => $savedTasks,
                'unscheduled_tasks'      => [],
                'total_proposed_minutes' => $totalProposed
            ];
        }

        return $this->generateCapacityBoundedTasks($studentId, $assumptions, $capacitySummary);
    }

    /**
     * Generate Capacity-Bounded Task Proposals for Next 7 Days
     * Respects:
     * - Day net capacity (never schedules over day capacity)
     * - Prerequisite ordering
     * - Student gaps (Grades C/B) if available
     * - Sparse baseline data: produces Diagnostic Baseline Starter tasks rather than pretending to know weaknesses
     */
    public function generateCapacityBoundedTasks(int $studentId, array $assumptions, array $capacitySummary): array {
        $exam = $assumptions['target_exam'];
        $dailyLedger = $capacitySummary['daily_ledger'];

        // Fetch candidate chapters with priority from ChapterPriorityEngine
        $candidateChapters = $this->getCandidateChaptersWithPrerequisites($studentId, $exam);

        $proposedTasks = [];
        $unscheduledTasks = [];
        $totalScheduledMinutes = 0;
        $taskIndex = 1;

        $candidateIdx = 0;
        $totalCandidates = count($candidateChapters);

        foreach ($dailyLedger as $day) {
            $dayCapacityMin = $day['net_capacity_minutes'];
            $dayAllocatedMin = 0;
            $dateKey = $day['date'];
            $dayName = $day['day_name'];

            // If day has 0 capacity, no tasks can fit
            if ($dayCapacityMin <= 0) {
                continue;
            }

            // Schedule up to 2-3 tasks per day that fit inside $dayCapacityMin
            $slots = ['Morning', 'Afternoon', 'Evening'];
            $slotIdx = 0;

            while ($dayAllocatedMin + 60 <= $dayCapacityMin && $candidateIdx < $totalCandidates && $slotIdx < count($slots)) {
                $cand = $candidateChapters[$candidateIdx];
                $taskDur = 60; // 60m default, clearly editable

                $taskId = 'bp_task_' . str_replace('-', '', $dateKey) . '_' . str_pad((string)$taskIndex, 2, '0', STR_PAD_LEFT);

                $proposedTasks[] = [
                    'task_id'              => $taskId,
                    'planned_date'         => $dateKey,
                    'day_name'             => $dayName,
                    'slot'                 => $slots[$slotIdx],
                    'subject'              => $cand['subject'],
                    'chapter'              => $cand['chapter'],
                    'chapter_id'           => $cand['chap_id'] ?? md5($cand['chapter']),
                    'task_type'            => $cand['task_type'],
                    'objective'            => $cand['objective'],
                    'estimated_minutes'    => $taskDur,
                    'completion_criterion' => $cand['completion_criterion'],
                    'priority_reason'      => $cand['priority_reason'],
                    'origin'               => 'blueprint',
                    'status'               => 'proposed',
                    'is_selected'          => true,
                ];

                $dayAllocatedMin += $taskDur;
                $totalScheduledMinutes += $taskDur;
                $slotIdx++;
                $taskIndex++;
                $candidateIdx++;
            }
        }

        // Any remaining high-priority candidates that couldn't fit within capacity are marked unscheduled
        while ($candidateIdx < min($totalCandidates, $candidateIdx + 4)) {
            $unscheduled = $candidateChapters[$candidateIdx];
            $unscheduledTasks[] = [
                'subject'           => $unscheduled['subject'],
                'chapter'           => $unscheduled['chapter'],
                'task_type'         => $unscheduled['task_type'],
                'estimated_minutes' => 60,
                'reason_unscheduled'=> 'Capacity bounded: exceeds available study hours in 7-day window.'
            ];
            $candidateIdx++;
        }

        return [
            'tasks'                  => $proposedTasks,
            'unscheduled_tasks'      => $unscheduledTasks,
            'total_proposed_minutes' => $totalScheduledMinutes,
        ];
    }

    /**
     * Unified reader for `rank_snapshot` (subtopic + chapter ratings & separate coverage) shared
     * identically by `gatherEvidenceInputs()` and `getCandidateChaptersWithPrerequisites()`.
     *
     * @return array{
     *   grades:array<string,string>,
     *   profiles:array<string,array<string,mixed>>,
     *   coverage_counts:array{fully_rated:int,partially_rated:int},
     *   updated_at:?string,
     *   origin:string,
     *   origin_label:string
     * }
     */
    protected function readAuthoritativeChapterAssessments(int $studentId, bool $throwOnDbError = false): array {
        global $wpdb;

        $grades = [];
        $profiles = [];
        $updatedAt = null;
        $origin = 'student-reported';

        $prevSuppress = isset($wpdb) && $wpdb instanceof \wpdb ? $wpdb->suppress_errors(true) : false;
        try {
            if (isset($wpdb) && $wpdb instanceof \wpdb) {
                $wpdb->last_error = '';
            }
            $rankState = $this->repository ? $this->repository->getCurrentState($studentId, 'rank_snapshot', 'default') : null;
            if (isset($wpdb) && $wpdb instanceof \wpdb && $wpdb->last_error !== '') {
                if ($throwOnDbError) {
                    throw new \RuntimeException('Failed reading Rank Snapshot state: ' . $wpdb->last_error);
                }
                $rankState = null;
            }
        } finally {
            if (isset($wpdb) && $wpdb instanceof \wpdb) {
                $wpdb->suppress_errors($prevSuppress);
            }
        }

        if ($rankState && isset($rankState->data_decoded) && is_array($rankState->data_decoded)) {
            $decoded = $rankState->data_decoded;
            $profiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($decoded, $studentId, $throwOnDbError);
            foreach ($profiles as $chapKey => $prof) {
                if (!empty($prof['effective_grade'])) {
                    $grades[(string) $chapKey] = (string) $prof['effective_grade'];
                }
            }
            $updatedAt = $rankState->updated_at ?? null;
            if (!empty($decoded['origin'])) {
                $origin = sanitize_key((string) $decoded['origin']);
            } elseif (!empty($decoded['recorded_by']) && $decoded['recorded_by'] === 'mentor') {
                $origin = 'mentor-entered';
            } elseif (!empty($decoded['source']) && strpos(strtolower((string) $decoded['source']), 'assessment') !== false) {
                $origin = 'assessment-derived';
            }
        } else {
            $metaGrades = get_user_meta($studentId, 'cnm_chapter_grades_data', true);
            if (is_array($metaGrades)) {
                $profiles = ChapterPriorityEngine::extractChapterAssessmentProfiles($metaGrades, $studentId, $throwOnDbError);
                foreach ($profiles as $chapKey => $prof) {
                    if (!empty($prof['effective_grade'])) {
                        $grades[(string) $chapKey] = (string) $prof['effective_grade'];
                    }
                }
                if (!empty($metaGrades['origin'])) {
                    $origin = sanitize_key((string) $metaGrades['origin']);
                }
            }
        }

        $coverageCounts = ['fully_rated' => 0, 'partially_rated' => 0];
        foreach ($profiles as $prof) {
            $cov = $prof['coverage_state'] ?? 'fully_rated';
            if ($cov === 'partially_rated') {
                $coverageCounts['partially_rated']++;
            } else {
                $coverageCounts['fully_rated']++;
            }
        }

        $originLabel = match ($origin) {
            'mentor'             => 'Mentor-Entered',
            'mentor-entered'     => 'Mentor-Entered',
            'assessment'         => 'Assessment-Derived',
            'assessment-derived' => 'Assessment-Derived',
            default              => 'Student-Reported',
        };

        return [
            'grades'          => $grades,
            'profiles'        => $profiles,
            'coverage_counts' => $coverageCounts,
            'updated_at'      => $updatedAt,
            'origin'          => $origin,
            'origin_label'    => $originLabel,
        ];
    }

    /**
     * Get Candidate Chapters organized by Prerequisite Sequence & Assessment Diagnosis.
     *
     * Connects to the exact same subtopic + chapter assessment interpretation as `gatherEvidenceInputs()`:
     * - Subtopic-only `C` and `B` ratings drive task generation.
     * - Explicit `N/A` (including `A + N/A` chapters with untouched subtopics) remains "not started",
     *   distinct from `Unrated`, and generates foundational first-time study proposals without
     *   manufacturing a Grade `B` application diagnosis.
     * - Partly assessed `A`-only chapters (`A + Unrated`) never create a false `B` diagnosis;
     *   they recommend completing the remaining unrated subtopic assessment while keeping rated
     *   subtopics in maintenance.
     */
    protected function getCandidateChaptersWithPrerequisites(int $studentId, string $exam): array {
        $savedGrades = [];
        $chapterProfiles = [];
        $originLabel = 'Student-Reported';
        if (!isset($this->simulatedFailures['rank_snapshot'])) {
            try {
                $assessmentSnapshot = $this->readAuthoritativeChapterAssessments($studentId, false);
                $savedGrades = $assessmentSnapshot['grades'];
                $chapterProfiles = $assessmentSnapshot['profiles'];
                $originLabel = $assessmentSnapshot['origin_label'];
            } catch (Throwable $e) {}
        }

        $hasExplicitAssessment = false;
        foreach ($savedGrades as $g) {
            $gNorm = strtoupper(trim((string) $g));
            if ($gNorm === 'NA') {
                $gNorm = 'N/A';
            }
            if (in_array($gNorm, ['A', 'B', 'C', 'N/A'], true)) {
                $hasExplicitAssessment = true;
                break;
            }
        }

        // If completely unrated (zero explicit ratings): produce Diagnostic Starter Plan
        if (!$hasExplicitAssessment) {
            return $this->getDiagnosticStarterPlan($exam);
        }

        // Use ChapterPriorityEngine with structured subtopic/coverage profiles
        $priorities = ChapterPriorityEngine::calculateAllPriorities($studentId, $exam, 'all', $savedGrades, $chapterProfiles);

        $gapCandidates = [];
        $untouchedNaCandidates = [];
        $incompleteACandidates = [];
        $fullyRatedAChapterNorms = [];

        foreach ($priorities as $item) {
            $g = $item['grade'];
            $wLabel = !empty($item['weightage_available']) && !empty($item['weightage_label'])
                ? "~{$item['weightage_label']} planning weightage assumption; model " . ChapterWeightageData::DATASET_VERSION
                : 'weightage model unavailable';

            if ($g === 'C') {
                $cFocus = !empty($item['c_subtopics'])
                    ? ' (focus: ' . implode(', ', array_slice($item['c_subtopics'], 0, 3)) . ')'
                    : '';
                $gapCandidates[] = [
                    'chap_id'              => $item['chap_id'],
                    'subject'              => $item['subject'],
                    'chapter'              => $item['chapter'],
                    'grade'                => 'C',
                    'task_type'            => 'Theory',
                    'objective'            => "Establish conceptual clarity and core derivations for {$item['chapter']}{$cFocus}.",
                    'completion_criterion' => 'Summarize formula sheet and complete 15 foundational exercise questions.',
                    'priority_reason'      => !empty($item['c_subtopics'])
                        ? "Grade C concept gap from {$originLabel} subtopic assessment (" . implode(', ', array_slice($item['c_subtopics'], 0, 2)) . "; {$wLabel})."
                        : "Grade C gap from {$originLabel} records ({$wLabel}).",
                ];
            } elseif ($g === 'B') {
                $bFocus = !empty($item['b_subtopics'])
                    ? ' (focus: ' . implode(', ', array_slice($item['b_subtopics'], 0, 3)) . ')'
                    : '';
                $gapCandidates[] = [
                    'chap_id'              => $item['chap_id'],
                    'subject'              => $item['subject'],
                    'chapter'              => $item['chapter'],
                    'grade'                => 'B',
                    'task_type'            => 'Problem Solving',
                    'objective'            => "Execute 25 curated medium-difficulty problem sets for {$item['chapter']}{$bFocus}.",
                    'completion_criterion' => 'Complete 25 problem sets with self-scoring error audit.',
                    'priority_reason'      => !empty($item['b_subtopics'])
                        ? "Grade B application gap from {$originLabel} subtopic assessment (" . implode(', ', array_slice($item['b_subtopics'], 0, 2)) . "; {$wLabel})."
                        : "Grade B gap from {$originLabel} records ({$wLabel}).",
                ];
            } elseif ($g === 'N/A') {
                $naFocusList = !empty($item['na_subtopics']) ? array_slice($item['na_subtopics'], 0, 3) : [];
                $naFocusStr = !empty($naFocusList) ? implode(', ', $naFocusList) : '';
                $hasRatedASiblings = !empty($item['a_subtopics']);

                $untouchedNaCandidates[] = [
                    'chap_id'              => $item['chap_id'],
                    'subject'              => $item['subject'],
                    'chapter'              => $item['chapter'],
                    'grade'                => 'N/A',
                    'task_type'            => 'Theory',
                    'objective'            => $naFocusStr !== ''
                        ? "Begin first-time foundational concept study for untouched subtopics in {$item['chapter']} ({$naFocusStr})."
                        : "Begin first-time foundational concept study and core notes for {$item['chapter']}.",
                    'completion_criterion' => $naFocusStr !== ''
                        ? "Complete first-pass concept study, foundational notes, and 10 introductory check questions for {$naFocusStr}."
                        : 'Complete first-pass concept study, core notes, and 10 introductory check questions.',
                    'priority_reason'      => $hasRatedASiblings && $naFocusStr !== ''
                        ? "Explicit N/A (not started) subtopics remaining in {$item['chapter']} ({$naFocusStr}) alongside Grade A assessed subtopics ({$wLabel})."
                        : ($naFocusStr !== ''
                            ? "Explicit N/A (not started) subtopic assessment from {$originLabel} records ({$naFocusStr}; {$wLabel})."
                            : "Explicit N/A (not started) chapter from {$originLabel} records ({$wLabel})."),
                ];
            } elseif ($g === 'A') {
                if (!empty($item['needs_assessment_completion'])) {
                    $ratedCnt = (int) ($item['rated_subtopics_count'] ?? 0);
                    $reqCnt = (int) ($item['required_subtopics_count'] ?? 0);
                    $unratedFocus = !empty($item['unrated_subtopics'])
                        ? implode(', ', array_slice($item['unrated_subtopics'], 0, 3))
                        : 'remaining unrated subtopics';

                    $incompleteACandidates[] = [
                        'chap_id'              => $item['chap_id'],
                        'subject'              => $item['subject'],
                        'chapter'              => $item['chapter'],
                        'grade'                => 'A',
                        'task_type'            => 'Revision',
                        'objective'            => "Finish rating remaining subtopics in Rank Snapshot ({$unratedFocus}) and run a brief maintenance check for {$item['chapter']}.",
                        'completion_criterion' => ($reqCnt > 0)
                            ? "Complete remaining subtopic readiness ratings ({$ratedCnt} of {$reqCnt} rated A so far) and review 10 maintenance questions."
                            : 'Complete detailed subtopic readiness ratings in Rank Snapshot and review 10 maintenance questions.',
                        'priority_reason'      => ($reqCnt > 0)
                            ? "Partly assessed chapter ({$ratedCnt} of {$reqCnt} subtopics rated A; remaining unrated) — finish readiness assessment rather than assuming an application gap."
                            : 'Partly assessed chapter rated A — finish subtopic readiness assessment in Rank Snapshot.',
                    ];
                } else {
                    $fullyRatedAChapterNorms[ChapterPriorityEngine::normalizeChapterName($item['chapter'])] = true;
                }
            }
        }

        // Combine reported C/B gaps with reserved capacity for explicit untouched N/A content:
        // - C gaps precede comparable N/A topics.
        // - At least 1 untouched N/A topic is guaranteed within the top 4 candidates when explicit N/A exists.
        $candidates = [];
        if (empty($gapCandidates)) {
            $candidates = $untouchedNaCandidates;
        } elseif (empty($untouchedNaCandidates)) {
            $candidates = $gapCandidates;
        } else {
            // Merge following ChapterPriorityEngine's priority order while guaranteeing >= 1 reserved N/A slot in top 4
            $orderedActionIds = [];
            foreach ($priorities as $pItem) {
                if (in_array($pItem['grade'], ['C', 'B', 'N/A'], true)) {
                    $orderedActionIds[] = $pItem['chap_id'];
                }
            }
            $byChapId = [];
            foreach ($gapCandidates as $gc) {
                $byChapId[$gc['chap_id']] = $gc;
            }
            foreach ($untouchedNaCandidates as $nc) {
                $byChapId[$nc['chap_id']] = $nc;
            }
            $mergedAction = [];
            foreach ($orderedActionIds as $cid) {
                if (isset($byChapId[$cid])) {
                    $mergedAction[] = $byChapId[$cid];
                }
            }

            $hasNaInTop4 = false;
            foreach (array_slice($mergedAction, 0, 4) as $topItem) {
                if (($topItem['grade'] ?? '') === 'N/A') {
                    $hasNaInTop4 = true;
                    break;
                }
            }

            if (!$hasNaInTop4) {
                $reservedNa = $untouchedNaCandidates[0];
                $remaining = array_values(array_filter(
                    $mergedAction,
                    static fn($c) => ($c['chap_id'] ?? '') !== ($reservedNa['chap_id'] ?? '')
                ));
                $insertPos = min(2, count($remaining));
                $candidates = array_merge(
                    array_slice($remaining, 0, $insertPos),
                    [$reservedNa],
                    array_slice($remaining, $insertPos)
                );
            } else {
                $candidates = $mergedAction;
            }
        }

        // Append partly-assessed A-only chapters (finish assessment + maintenance, zero invented B)
        foreach ($incompleteACandidates as $incCand) {
            $candidates[] = $incCand;
        }

        // Fallback if not enough candidates: append foundational curriculum prerequisites without duplicating chapters
        if (count($candidates) < 14) {
            $seenNormChapters = $fullyRatedAChapterNorms;
            foreach ($candidates as $existingCand) {
                $seenNormChapters[ChapterPriorityEngine::normalizeChapterName((string) ($existingCand['chapter'] ?? ''))] = true;
            }
            $prereqList = $this->getPrerequisiteCurriculumList($exam);
            foreach ($prereqList as $p) {
                $pNorm = ChapterPriorityEngine::normalizeChapterName((string) ($p['chapter'] ?? ''));
                if ($pNorm !== '' && isset($seenNormChapters[$pNorm])) {
                    continue;
                }
                $seenNormChapters[$pNorm] = true;
                $candidates[] = $p;
                if (count($candidates) >= 20) break;
            }
        }

        return $candidates;
    }

    /**
     * Diagnostic Starter Plan for students with sparse assessment evidence
     */
    protected function getDiagnosticStarterPlan(string $exam): array {
        if ($exam === 'NEET') {
            return [
                [
                    'subject'              => 'Physics',
                    'chapter'              => '01 Units and Measurements, Basic Mathematics and Vectors',
                    'task_type'            => 'Mock Test',
                    'objective'            => 'Diagnostic Baseline Test: Evaluate vector algebra, unit dimensions, and trigonometry proficiency.',
                    'completion_criterion' => 'Complete 30 timed diagnostic questions and log score in Test Tracker.',
                    'priority_reason'      => 'Sparse assessment baseline recorded. Diagnostic test required to calibrate priority gaps.',
                ],
                [
                    'subject'              => 'Chemistry',
                    'chapter'              => '01 Some Basic Concepts of Chemistry',
                    'task_type'            => 'Theory',
                    'objective'            => 'Mole concept, stoichiometry, and concentration terms foundation review.',
                    'completion_criterion' => 'Review NCERT Chapter 1 summary and complete 15 stoichiometry drills.',
                    'priority_reason'      => 'Prerequisite foundation for Physical Chemistry.',
                ],
                [
                    'subject'              => 'Biology',
                    'chapter'              => '08 Cell: The Unit of Life',
                    'task_type'            => 'Mock Test',
                    'objective'            => 'Diagnostic Baseline Test: Cell structure, organelle functions, and membrane transport.',
                    'completion_criterion' => 'Complete 45 NCERT-based diagnostic MCQs and review incorrect attempts.',
                    'priority_reason'      => 'Sparse assessment baseline recorded. Fundamental foundation for Cytology and Genetics.',
                ],
                [
                    'subject'              => 'Physics',
                    'chapter'              => '02 Motion in a Straight Line',
                    'task_type'            => 'Problem Solving',
                    'objective'            => 'Kinematics 1D equations of motion, graph interpretation, and relative velocity.',
                    'completion_criterion' => 'Solve 20 standard problem sets and verify error analysis.',
                    'priority_reason'      => 'Prerequisite for Laws of Motion and Work-Energy-Power.',
                ],
                [
                    'subject'              => 'Chemistry',
                    'chapter'              => '02 Structure of Atom',
                    'task_type'            => 'Theory',
                    'objective'            => 'Bohr model, quantum numbers, and electronic configurations.',
                    'completion_criterion' => 'Summarize quantum numbers rules and complete 15 PYQs.',
                    'priority_reason'      => 'Prerequisite for Chemical Bonding and Periodic Properties.',
                ],
                [
                    'subject'              => 'Biology',
                    'chapter'              => '10 Cell Cycle and Cell Division',
                    'task_type'            => 'Theory',
                    'objective'            => 'Mitosis, meiosis stages, and checkpoints comprehension.',
                    'completion_criterion' => 'Diagram meiosis prophase 1 sub-stages and solve 20 PYQs.',
                    'priority_reason'      => 'Prerequisite for Genetics and Molecular Inheritance.',
                ],
                [
                    'subject'              => 'Physics',
                    'chapter'              => '04 Laws of Motion and Friction',
                    'task_type'            => 'Problem Solving',
                    'objective'            => 'Free body diagrams, equilibrium, friction, and pulley systems.',
                    'completion_criterion' => 'Solve 20 FBD problems with step-by-step force resolution.',
                    'priority_reason'      => 'Foundational prerequisite for Newtonian Mechanics.',
                ],
                [
                    'subject'              => 'Chemistry',
                    'chapter'              => '04 Chemical Bonding and Molecular Structure',
                    'task_type'            => 'Theory',
                    'objective'            => 'VSEPR theory, hybridization, dipole moment, and MOT.',
                    'completion_criterion' => 'Determine geometry and hybridization of 15 standard molecules.',
                    'priority_reason'      => 'Highest-weightage foundational chemistry concept.',
                ],
            ];
        }

        // JEE Main Default Diagnostic Plan
        return [
            [
                'subject'              => 'Physics',
                'chapter'              => '01 Units and Measurements, Basic Mathematics and Vectors',
                'task_type'            => 'Mock Test',
                'objective'            => 'Diagnostic Baseline Test: Vector operations, coordinate resolution, and dimensional analysis.',
                'completion_criterion' => 'Complete 25 timed diagnostic questions and record score in Test Tracker.',
                'priority_reason'      => 'Sparse assessment baseline recorded. Diagnostic test required to calibrate priority gaps.',
            ],
            [
                'subject'              => 'Mathematics',
                'chapter'              => '01 Sets, Relations and Functions',
                'task_type'            => 'Theory',
                'objective'            => 'Domain, range, function mapping, composite, and inverse functions.',
                'completion_criterion' => 'Complete 20 function domain/range drills.',
                'priority_reason'      => 'Universal prerequisite for Calculus and Advanced Algebra.',
            ],
            [
                'subject'              => 'Chemistry',
                'chapter'              => '01 Some Basic Concepts of Chemistry',
                'task_type'            => 'Mock Test',
                'objective'            => 'Diagnostic Baseline Test: Stoichiometry, limiting reagents, and redox stoichiometry.',
                'completion_criterion' => 'Complete 25 diagnostic chemistry questions.',
                'priority_reason'      => 'Sparse assessment baseline recorded. Fundamental prerequisite for Physical Chemistry.',
            ],
            [
                'subject'              => 'Physics',
                'chapter'              => '02 Motion in a Straight Line',
                'task_type'            => 'Problem Solving',
                'objective'            => 'Calculus-based kinematics, v-t and a-t graph conversions.',
                'completion_criterion' => 'Solve 20 calculus kinematics exercises.',
                'priority_reason'      => 'Prerequisite for Kinematics 2D and Newton Dynamics.',
            ],
            [
                'subject'              => 'Mathematics',
                'chapter'              => '03 Complex Numbers and Quadratic Equations',
                'task_type'            => 'Problem Solving',
                'objective'            => 'Root nature, common roots, modulus-argument form, and Euler relation.',
                'completion_criterion' => 'Solve 20 JEE Main PYQs from 2023-2026.',
                'priority_reason'      => 'High-yield prerequisite for Algebra.',
            ],
            [
                'subject'              => 'Chemistry',
                'chapter'              => '02 Structure of Atom',
                'task_type'            => 'Theory',
                'objective'            => 'Photoelectric effect, de Broglie wavelength, and radial probability distribution.',
                'completion_criterion' => 'Derive de Broglie relations and solve 15 problem sets.',
                'priority_reason'      => 'Prerequisite for Chemical Bonding and Modern Physics.',
            ],
            [
                'subject'              => 'Physics',
                'chapter'              => '04 Laws of Motion and Friction',
                'task_type'            => 'Problem Solving',
                'objective'            => 'Pseudo-forces, friction constraints, and inclined plane motion.',
                'completion_criterion' => 'Complete 20 advanced multi-body constraint problems.',
                'priority_reason'      => 'Foundational prerequisite for Work-Energy and Rotational Motion.',
            ],
            [
                'subject'              => 'Chemistry',
                'chapter'              => '04 Chemical Bonding and Molecular Structure',
                'task_type'            => 'Theory',
                'objective'            => 'Molecular Orbital Theory, bond order, and resonance structures.',
                'completion_criterion' => 'Construct MO energy diagrams for diatomic molecules up to Ne2.',
                'priority_reason'      => 'Highest-yield core inorganic/general chemistry concept.',
            ],
        ];
    }

    /**
     * Fallback Prerequisite Curriculum List for JEE/NEET
     */
    protected function getPrerequisiteCurriculumList(string $exam): array {
        return $this->getDiagnosticStarterPlan($exam);
    }

    /**
     * Build 13-Week Strategic Milestone Roadmap across All Horizon Days
     */
    public function buildWeeklyMilestones(array $assumptions, array $horizon): array {
        $exam = $assumptions['target_exam'];
        $totalDays = $horizon['total_days'];
        $startDateStr = $horizon['start_date'];
        $weeklyHours = array_sum($assumptions['weekly_availability_hours']);

        $tz = $this->timezone;
        $startObj = new DateTimeImmutable($startDateStr, $tz);

        // Milestone titles by phase and week
        $milestoneBlueprints = ($exam === 'NEET')
            ? $this->getNeetMilestoneBlueprints()
            : $this->getJeeMilestoneBlueprints();

        $milestones = [];
        $dayCursor = 0;
        $weekNum = 1;

        while ($dayCursor < $totalDays) {
            $wStartObj = $startObj->modify("+{$dayCursor} days");
            // Weeks 1-12 get 7 days, Week 13 gets remaining days (6 days for 90-day plan)
            $daysInThisWeek = min(7, $totalDays - $dayCursor);
            $wEndObj = $wStartObj->modify('+' . ($daysInThisWeek - 1) . ' days');

            // Phase attribution
            $phaseNum = ($dayCursor < 30) ? 1 : (($dayCursor < 60) ? 2 : 3);
            $phaseName = ($phaseNum === 1) ? 'Foundation & Recovery' : (($phaseNum === 2) ? 'Practice & Integration' : 'Revision & Exam Execution');

            $bp = $milestoneBlueprints[$weekNum] ?? [
                'title'       => "Week {$weekNum}: Comprehensive Synthesis & Milestone Review",
                'focus_areas' => ['Physics', 'Chemistry', ($exam === 'NEET' ? 'Biology' : 'Mathematics')],
                'outcome'     => 'Consolidate active weekly chapters with timed sectional drills.'
            ];

            $milestones[] = [
                'week_number'     => $weekNum,
                'phase_num'       => $phaseNum,
                'phase_name'      => $phaseName,
                'days_count'      => $daysInThisWeek,
                'start_date'      => $wStartObj->format('Y-m-d'),
                'end_date'        => $wEndObj->format('Y-m-d'),
                'milestone_title' => $bp['title'],
                'focus_areas'     => $bp['focus_areas'],
                'outcome'         => $bp['outcome'],
                'target_hours'    => round(($weeklyHours / 7) * $daysInThisWeek, 1),
                'status'          => ($weekNum === 1) ? 'active' : 'upcoming',
            ];

            $dayCursor += $daysInThisWeek;
            $weekNum++;
        }

        return $milestones;
    }

    protected function getJeeMilestoneBlueprints(): array {
        return [
            1  => ['title' => 'Mechanics Vectors, Mole Concept & Functions Basics', 'focus_areas' => ['Vectors & Kinematics 1D', 'Basic Chemistry Concepts', 'Sets & Functions'], 'outcome' => 'Complete baseline diagnostic test and calibrate foundational prerequisites.'],
            2  => ['title' => 'Newtonian Dynamics, Atomic Structure & Quadratic Equations', 'focus_areas' => ['Laws of Motion', 'Structure of Atom', 'Complex & Quadratics'], 'outcome' => 'Solve 60+ fundamental problem sets across core subjects.'],
            3  => ['title' => 'Work-Energy Dynamics, Chemical Bonding & Sequences', 'focus_areas' => ['Work, Energy & Power', 'Chemical Bonding', 'Sequences & Series'], 'outcome' => 'Master molecular orbital theory and work-energy theorem.'],
            4  => ['title' => 'Momentum, Equilibrium & Trigonometric Calibration', 'focus_areas' => ['Centre of Mass & Collisions', 'Chemical Equilibrium', 'Trigonometric Functions'], 'outcome' => 'Complete Phase 1 foundational milestone checkpoint assessment.'],
            5  => ['title' => 'Rotational Dynamics, Redox & Coordinate Geometry', 'focus_areas' => ['Rotational Motion', 'Redox Reactions', 'Straight Lines & Circles'], 'outcome' => 'Address torque, angular momentum, and linear locus problems.'],
            6  => ['title' => 'Fluids, Thermodynamics & Differential Calculus', 'focus_areas' => ['Fluid Mechanics', 'Thermodynamics', 'Limits & Derivatives'], 'outcome' => 'Complete multi-concept thermodynamics and calculus integration.'],
            7  => ['title' => 'SHM, Waves, GOC & Indefinite Integrals', 'focus_areas' => ['Oscillations & Waves', 'General Organic Chemistry', 'Integrals'], 'outcome' => 'Establish organic reaction mechanisms and integral reduction formulas.'],
            8  => ['title' => 'Electrostatics, Coordination Compounds & Definite Integrals', 'focus_areas' => ['Electrostatics & Capacitance', 'Coordination Chemistry', 'Definite Integrals & Areas'], 'outcome' => 'Complete Phase 2 integration milestone test.'],
            9  => ['title' => 'Current Electricity, Carbonyl Compounds & Vectors 3D', 'focus_areas' => ['Current Electricity', 'Aldehydes & Ketones', 'Vector Algebra & 3D Geometry'], 'outcome' => 'Solve 50+ 3D geometry and circuit network PYQs.'],
            10 => ['title' => 'Magnetism, EMI, AC & Nitrogen Organic Derivatives', 'focus_areas' => ['Magnetic Effects & EMI', 'Amines & Biomolecules', 'Differential Equations'], 'outcome' => 'Master electromagnetic induction and organic synthesis trees.'],
            11 => ['title' => 'Optics, Modern Physics & Probability Matrices', 'focus_areas' => ['Ray & Wave Optics', 'Modern Physics', 'Matrices & Probability'], 'outcome' => 'Achieve 90%+ recall on modern physics photoelectric and nuclear formulas.'],
            12 => ['title' => 'Comprehensive Mock Simulation & Diagnostic Autopsy 1', 'focus_areas' => ['Full Syllabus Physics', 'Full Syllabus Chemistry', 'Full Syllabus Mathematics'], 'outcome' => 'Complete 3-hour timed simulation with mistake ledger breakdown.'],
            13 => ['title' => 'High-Yield Formula Flashcards & Final Speed Calibration', 'focus_areas' => ['Formula Flashcards', 'Error Log Review', 'Final Sprint Mock 2'], 'outcome' => 'Execute final 6-day sprint with zero new concept additions.'],
        ];
    }

    protected function getNeetMilestoneBlueprints(): array {
        return [
            1  => ['title' => 'Kinematics, Stoichiometry & Cell Biology Foundations', 'focus_areas' => ['Units & Kinematics 1D', 'Basic Chemistry Concepts', 'Cell: Unit of Life & Cell Cycle'], 'outcome' => 'Complete baseline diagnostic test and calibrate foundational prerequisites.'],
            2  => ['title' => 'Laws of Motion, Atomic Structure & Plant Kingdom', 'focus_areas' => ['Laws of Motion & Friction', 'Structure of Atom', 'Plant Kingdom & Biological Classification'], 'outcome' => 'Solve 100+ NCERT-aligned MCQs across physics and biology.'],
            3  => ['title' => 'Work-Energy, Chemical Bonding & Plant Anatomy', 'focus_areas' => ['Work, Energy & Power', 'Chemical Bonding', 'Morphology & Anatomy of Plants'], 'outcome' => 'Master VSEPR geometry and plant tissue systems.'],
            4  => ['title' => 'Gravitation, Equilibrium & Animal Kingdom', 'focus_areas' => ['Gravitation & Solids', 'Chemical Equilibrium', 'Animal Kingdom Phyla'], 'outcome' => 'Complete Phase 1 foundational milestone checkpoint assessment.'],
            5  => ['title' => 'Thermal Physics, Redox & Human Digestion/Respiration', 'focus_areas' => ['Thermodynamics & KTG', 'Redox & Solutions', 'Digestion & Breathing Systems'], 'outcome' => 'Map human physiology feedback loops and gas exchange.'],
            6  => ['title' => 'SHM, Waves, GOC & Human Circulation/Excretion', 'focus_areas' => ['Oscillations & Waves', 'General Organic Chemistry', 'Circulation & Excretory Systems'], 'outcome' => 'Master organic electronic effects and renal physiology.'],
            7  => ['title' => 'Electrostatics, Hydrocarbons & Plant Physiology', 'focus_areas' => ['Electrostatics & Capacitance', 'Hydrocarbons', 'Photosynthesis & Respiration in Plants'], 'outcome' => 'Integrate C3/C4 pathways and electrostatic potential calculations.'],
            8  => ['title' => 'Current Electricity, Coordination Chemistry & Human Reproduction', 'focus_areas' => ['Current Electricity', 'Coordination Compounds', 'Reproduction & Reproductive Health'], 'outcome' => 'Complete Phase 2 integration milestone test.'],
            9  => ['title' => 'Magnetism, EMI, AC & Principles of Genetics', 'focus_areas' => ['Magnetic Effects & EMI', 'Haloalkanes & Carbonyls', 'Mendelian & Molecular Genetics'], 'outcome' => 'Solve 50+ pedigree analysis and genetic cross problems.'],
            10 => ['title' => 'Optics, Nitrogen Chemistry & Molecular Basis of Inheritance', 'focus_areas' => ['Ray Optics', 'Amines & Biomolecules', 'DNA Replication, Transcription & Translation'], 'outcome' => 'Master molecular biology central dogma enzymes and optics formulas.'],
            11 => ['title' => 'Modern Physics, Semiconductors & Biotechnology', 'focus_areas' => ['Modern Physics', 'Inorganic Chemistry Review', 'Biotechnology Principles & Applications'], 'outcome' => 'Achieve 95%+ recall on recombinant DNA protocols and nuclear decay.'],
            12 => ['title' => 'Comprehensive NEET Full Mock Simulation & Autopsy 1', 'focus_areas' => ['Physics Full Syllabus', 'Chemistry Full Syllabus', 'Biology Full Syllabus'], 'outcome' => 'Execute 200-minute full mock exam with question selection audit.'],
            13 => ['title' => 'High-Yield NCERT Line-by-Line & Formula Flashcards Sprint', 'focus_areas' => ['NCERT Biology Line-by-Line', 'Formula Flashcards', 'Final Sprint Mock 2'], 'outcome' => 'Execute final 6-day sprint with zero new concept additions.'],
        ];
    }

    /**
     * Calculate Honest Progress & Completion Metrics
     * Strictly separates:
     * 1. Calendar position
     * 2. Published task completion (never advances just because days passed)
     * 3. Recorded focus study time (from telemetry)
     * 4. Assessment evidence
     */
    public function calculateProgressMetrics(
        int $studentId,
        array $horizon,
        array $publishedInfo,
        array $evidence
    ): array {
        $tz = $this->timezone;
        $now = new DateTimeImmutable('now', $tz);
        $start = new DateTimeImmutable($horizon['start_date'], $tz);
        $end = new DateTimeImmutable($horizon['end_date'], $tz);

        // 1. Calendar Position
        $totalDays = $horizon['total_days'];
        $todayStr = $now->format('Y-m-d');
        $isFuture = ($todayStr < $horizon['start_date']);
        $isConcluded = ($todayStr > $horizon['end_date']);

        if ($isFuture) {
            $calendarDay = 0;
            $calendarPct = 0.0;
            $displayStr = "Starts on {$horizon['start_date']}";
            $statusStr = 'Scheduled';
        } elseif ($isConcluded) {
            $calendarDay = $totalDays;
            $calendarPct = 100.0;
            $displayStr = "Concluded ({$totalDays} / {$totalDays})";
            $statusStr = 'Concluded';
        } else {
            $diff = $start->diff($now);
            $elapsedDays = $diff->days + 1;
            $calendarDay = min($totalDays, max(1, $elapsedDays));
            $calendarPct = round(($calendarDay / $totalDays) * 100, 1);
            $displayStr = "Day {$calendarDay} / {$totalDays}";
            $statusStr = 'In Progress';
        }

        // 2. Published Task Completion (from power_planner)
        $publishedTaskIds = $publishedInfo['published_task_ids'] ?? [];
        $publishedCount = count($publishedTaskIds);
        $completedCount = 0;

        if ($publishedCount > 0) {
            try {
                $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
                if ($pState && isset($pState->data_decoded)) {
                    $plannerMap = $pState->data_decoded['planner'] ?? [];
                    foreach ($plannerMap as $dayObj) {
                        $blocks = $dayObj['blocks'] ?? [];
                        foreach ($blocks as $b) {
                            $bpId = $b['blueprint_task_id'] ?? null;
                            if (!$bpId && !empty($b['notes']) && preg_match('/\[Blueprint:\s*([^\]]+)\]/', $b['notes'], $m)) {
                                $bpId = trim($m[1]);
                            }
                            if ($bpId && in_array($bpId, $publishedTaskIds, true)) {
                                $isComp = !empty($b['is_completed']) || ($b['status'] ?? '') === 'Completed';
                                if ($isComp) {
                                    $completedCount++;
                                }
                            }
                        }
                    }
                }
            } catch (Exception $e) {}
        }

        $taskCompletionPct = ($publishedCount > 0) ? round(($completedCount / $publishedCount) * 100, 1) : null;
        $taskCompletionLabel = ($publishedCount > 0)
            ? "{$completedCount} of {$publishedCount} published tasks completed ({$taskCompletionPct}%)"
            : "No tasks published yet (0/0)";

        // 3. Recorded Focus Study Time
        $recordedTimerHours = $evidence['inputs']['recorded_study']['timer_hours_last_7_days'] ?? 0.0;

        // 4. Assessment Evidence
        $latestAssessment = $evidence['inputs']['latest_assessment'];

        return [
            'calendar_position' => [
                'current_day' => $calendarDay,
                'total_days'  => $totalDays,
                'percent'     => $calendarPct,
                'display'     => $displayStr,
                'status'      => $statusStr,
                'is_future'   => $isFuture,
            ],
            'task_completion' => [
                'published_tasks_count' => $publishedCount,
                'completed_tasks_count' => $completedCount,
                'completion_percentage' => $taskCompletionPct,
                'display_label'         => $taskCompletionLabel,
                'has_published_tasks'   => ($publishedCount > 0),
                'rule_note'             => 'Completion strictly reflects published planner tasks marked completed; days passing does not advance task progress.',
            ],
            'recorded_study' => [
                'timer_hours_last_7_days' => $recordedTimerHours,
                'display_label'           => "{$recordedTimerHours}h timer study logged (last 7 days)",
            ],
            'assessment_evidence' => [
                'has_assessment' => $latestAssessment['has_test'],
                'test_name'      => $latestAssessment['test']['test_name'] ?? 'None',
                'score_pct'      => $latestAssessment['test']['score_percentage'] ?? null,
                'display_label'  => $latestAssessment['has_test']
                    ? "Latest Score: {$latestAssessment['test']['score_percentage']}% ({$latestAssessment['test']['test_name']})"
                    : 'No assessment baseline recorded (Diagnostic tasks recommended)',
            ]
        ];
    }

    /**
     * Weekly Review Section
     * Shows planned vs recorded execution, outstanding work, new assessment evidence,
     * and capacity changes without silent workload inflation.
     */
    public function calculateWeeklyReview(
        int $studentId,
        string $startDateStr,
        array $publishedInfo,
        array $evidence,
        array $capacitySummary
    ): array {
        $publishedCount = count($publishedInfo['published_task_ids'] ?? []);
        $recordedHours = $evidence['inputs']['recorded_study']['timer_hours_last_7_days'] ?? 0.0;
        $declaredWeeklyHours = $capacitySummary['declared_available_hours'] ?? 0.0;

        $reviewStatus = 'calibration';
        if ($publishedCount === 0) {
            $reviewStatus = 'no_published_tasks';
        } elseif ($recordedHours >= ($declaredWeeklyHours * 0.75)) {
            $reviewStatus = 'on_track';
        } else {
            $reviewStatus = 'behind_target';
        }

        return [
            'status'                 => $reviewStatus,
            'planned_weekly_hours'   => $declaredWeeklyHours,
            'recorded_weekly_hours'  => $recordedHours,
            'execution_ratio'        => ($declaredWeeklyHours > 0) ? round(($recordedHours / $declaredWeeklyHours) * 100, 1) : 0,
            'published_tasks_count'  => $publishedCount,
            'untimed_commitments'    => $capacitySummary['untimed_commitments_count'] ?? 0,
            'actionable_advice'      => ($publishedCount === 0)
                ? 'Review proposed tasks for the next 7 days and click "Add Next 7 Days to Planner" to begin execution.'
                : 'Review outstanding tasks and calibrate next week availability without rolling unfinished hours forward.',
            'policy_note'            => 'Unfinished tasks are never automatically rolled forward or used to inflate next week capacity.'
        ];
    }

    /**
     * Build Evidence Ledger Disclosures
     */
    protected function buildEvidenceLedger(array $evidence, array $assumptions, array $horizon): array {
        $originLabel = $evidence['inputs']['chapter_grades']['origin_label'] ?? 'Student-Reported';
        $weightageCitation = ChapterWeightageData::DATASET_CITATION;
        $weightageStatus = ChapterWeightageData::IS_VERIFIED_EXAM_FACT ? 'Verified' : 'Internal Planning Model Assumption';
        $srcStatus = $evidence['source_status'] ?? [];

        $profileOk = ($srcStatus['profile_meta']['status'] ?? 'available') === 'available';
        $testOk = ($srcStatus['test_scores']['status'] ?? 'available') === 'available';
        $rankOk = ($srcStatus['rank_snapshot']['status'] ?? 'available') === 'available';
        $plannerOk = ($srcStatus['power_planner']['status'] ?? 'available') === 'available';
        $focusOk = ($srcStatus['focus_sessions']['status'] ?? 'available') === 'available';

        return [
            'source_citations' => [
                ['name' => 'Target Exam & Stream', 'source' => $profileOk ? $evidence['inputs']['target_exam']['source'] : 'Source Unavailable', 'status' => $profileOk ? 'Verified' : 'Source Unavailable'],
                ['name' => 'Class / Preparation Stage', 'source' => $profileOk ? $evidence['inputs']['class_level']['source'] : 'Source Unavailable', 'status' => $profileOk ? 'Verified' : 'Source Unavailable'],
                ['name' => 'Target Score Goal', 'source' => 'Student Declared Goal', 'status' => 'User Input'],
                ['name' => 'Diagnostic Baseline Test', 'source' => $evidence['inputs']['latest_assessment']['source'], 'status' => !$testOk ? 'Source Unavailable' : ($evidence['inputs']['latest_assessment']['has_test'] ? 'Verified' : 'Sparse Baseline')],
                ['name' => 'Chapter Preparation Ratings', 'source' => $rankOk ? "{$evidence['inputs']['chapter_grades']['source']} ({$originLabel})" : 'Source Unavailable', 'status' => !$rankOk ? 'Source Unavailable' : ($evidence['inputs']['chapter_grades']['has_records'] ? 'Self-Assessment Recorded' : 'Unassessed')],
                ['name' => 'Chapter Syllabus Weightages', 'source' => "{$weightageCitation} ({$weightageStatus})", 'status' => $weightageStatus],
                ['name' => 'Existing Planner Commitments', 'source' => $evidence['inputs']['planner_commitments']['source'], 'status' => $plannerOk ? 'Verified' : 'Source Unavailable'],
                ['name' => 'Recorded Study Telemetry', 'source' => $evidence['inputs']['recorded_study']['source'], 'status' => $focusOk ? 'Verified' : 'Source Unavailable'],
            ],
            'integrity_guarantees' => [
                'Capacity Bounded: Never schedules tasks exceeding net study capacity.',
                'Honest Mastery & Coverage: Grade A reflects reported preparation familiarity, not proven exam mastery. Explicit N/A denotes topics not started yet, distinct from Unrated.',
                'Weightage Transparency: Chapter weightages (model ' . ChapterWeightageData::DATASET_VERSION . ') are internal planning model assumptions, not measured archival exam facts or official guarantees.',
                'No Synthetic Trajectory: Phase distribution is a planning heuristic, not a guaranteed outcome.',
                'Zero Automatic Rollover: Incomplete work is never silently added to subsequent weeks.',
            ]
        ];
    }

    /**
     * Publish Next 7 Days Proposed Tasks to Power Planner (and Daily Missions)
     * Enforces:
     * - Atomic revision check and transactional locking (SELECT ... FOR UPDATE)
     * - Protection against silent overwrite of concurrent manual planner saves
     * - Deduplication protection on repeated / concurrent clicks
     * - Preservation of manual commitments and completed task states
     * - Verification of DB persistence
     */
    public function publishToPlanner(int $studentId, ?array $tasksToPublish = null, array $options = []): array {
        global $wpdb;

        if ($tasksToPublish === null) {
            // Build blueprint and use its proposed tasks
            $bp = $this->buildBlueprint($studentId);
            $tasksToPublish = $bp['proposed_tasks_next_7_days'] ?? [];
        }

        if (empty($tasksToPublish)) {
            return [
                'success'         => false,
                'message'         => 'No proposed tasks available to publish.',
                'published_count' => 0
            ];
        }

        $nowKolkata = new DateTimeImmutable('now', $this->timezone);
        $todayStr = $nowKolkata->format('Y-m-d');

        // Fetch student's resolved blueprint assumptions (honoring Power Planner availability prefill when Blueprint has no saved override)
        $savedBpState = $this->loadSavedBlueprintState($studentId) ?: [];
        if (!empty($savedBpState['assumptions']) && is_array($savedBpState['assumptions'])) {
            $assumptions = $savedBpState['assumptions'];
        } else {
            $evidenceForAssumptions = $this->gatherEvidenceInputs($studentId, $todayStr);
            $assumptions = $this->resolveAssumptions($evidenceForAssumptions, [], [], $todayStr);
        }

        // Group valid tasks to publish by date
        $tasksByDate = [];
        foreach ($tasksToPublish as $task) {
            $dateKey = $task['planned_date'] ?? null;
            $taskId = $task['task_id'] ?? null;
            if (!$dateKey || !$taskId) continue;

            // Past-start plans must not publish new tasks into elapsed dates:
            if ($dateKey < $todayStr) {
                continue;
            }

            if (!isset($tasksByDate[$dateKey])) {
                $tasksByDate[$dateKey] = [];
            }
            $tasksByDate[$dateKey][] = $task;
        }

        if (empty($tasksByDate)) {
            return [
                'success'         => false,
                'message'         => 'No valid future tasks available to publish.',
                'published_count' => 0
            ];
        }

        // Helper: Validate capacity against a given planner state array
        $validateCapacity = function(array $plannerData) use ($tasksByDate, $assumptions): ?array {
            foreach ($tasksByDate as $dateKey => $dateTasks) {
                $dayObj = new DateTimeImmutable($dateKey, $this->timezone);
                $dayName = $dayObj->format('l');

                $isUnavailable = in_array($dateKey, $assumptions['unavailable_dates'] ?? [], true);
                $declaredHrs = $isUnavailable ? 0.0 : (float) ($assumptions['weekly_availability_hours'][$dayName] ?? 4.5);
                $declaredMin = (int) round($declaredHrs * 60);
                $bufMin = $isUnavailable ? 0 : (int) round($declaredMin * (($assumptions['buffer_pct'] ?? 15.0) / 100));
                $netLimit = max(0, $declaredMin - $bufMin);

                // Calculate current manual (non-blueprint) commitments
                $existingManualMin = 0;
                $existingBlocks = $plannerData['planner'][$dateKey]['blocks'] ?? [];
                foreach ($existingBlocks as $eb) {
                    if (!empty($eb['origin']) && $eb['origin'] === 'blueprint') continue;
                    if (!empty($eb['blueprint_task_id'])) continue;
                    $existingManualMin += (int) ($eb['duration'] ?? 0);
                }

                $availableForBlueprint = max(0, $netLimit - $existingManualMin);

                $attemptedMinutes = 0;
                foreach ($dateTasks as $dt) {
                    $attemptedMinutes += (int) ($dt['estimated_minutes'] ?? 60);
                }

                if ($attemptedMinutes > $availableForBlueprint) {
                    return [
                        'dateKey'               => $dateKey,
                        'availableForBlueprint' => $availableForBlueprint,
                        'attemptedMinutes'      => $attemptedMinutes,
                        'existingManualMin'     => $existingManualMin,
                    ];
                }
            }
            return null;
        };

        // 1. Initial Read & Capacity Pre-validation
        $repo = $this->repository ?: (function_exists('cnm_app') ? cnm_app(UniversalToolRepository::class) : null);
        $pStateInitial = $repo ? $repo->getCurrentState($studentId, 'power_planner', 'default') : null;
        $initialData = ($pStateInitial && isset($pStateInitial->data_decoded)) ? $pStateInitial->data_decoded : [];
        if (!isset($initialData['planner']) || !is_array($initialData['planner'])) {
            $initialData['planner'] = [];
        }

        $baseRevision = (int) ($options['base_revision'] ?? ($initialData['revision'] ?? 0));
        $baseHash = md5($pStateInitial ? (is_string($pStateInitial->data) ? $pStateInitial->data : json_encode($pStateInitial->data)) : '');

        $initialConflict = $validateCapacity($initialData);
        if ($initialConflict !== null) {
            return [
                'success'                    => false,
                'conflict'                   => true,
                'error'                      => "Capacity conflict on {$initialConflict['dateKey']}: Manual planner commitments have reduced available study time ({$initialConflict['availableForBlueprint']}m available vs {$initialConflict['attemptedMinutes']}m proposed). Please re-preview to adjust.",
                'message'                    => "Capacity conflict on {$initialConflict['dateKey']}: Manual planner commitments have reduced available study time ({$initialConflict['availableForBlueprint']}m available vs {$initialConflict['attemptedMinutes']}m proposed). Please re-preview to adjust.",
                'conflicting_date'           => $initialConflict['dateKey'],
                'available_minutes'          => $initialConflict['availableForBlueprint'],
                'attempted_minutes'          => $initialConflict['attemptedMinutes'],
                'manual_commitments_minutes' => $initialConflict['existingManualMin'],
                'published_count'            => 0,
            ];
        }

        // --- TEST INTERLEAVING HOOK ---
        // For testing concurrency races: allows test suite to execute a concurrent write
        // (such as a manual planner save or a second publish) AFTER capacity is read & validated
        // but BEFORE the write transaction locks and commits!
        if (isset($options['test_interleave_hook']) && is_callable($options['test_interleave_hook'])) {
            call_user_func($options['test_interleave_hook']);
        }

        // 2. Atomic Advisory Locking & Transactional Revision Check
        $lockName = "cnm_planner_lock_{$studentId}";
        $lockAcquired = false;
        $lockTimeout = isset($options['lock_timeout']) ? (int)$options['lock_timeout'] : 5;
        $lockRes = $wpdb->get_var($wpdb->prepare("SELECT GET_LOCK(%s, %d)", $lockName, $lockTimeout));
        if ((int)$lockRes !== 1) {
            // If GET_LOCK returns anything other than 1, stop before reading/writing state.
            // Return a recoverable busy/error response; preserve the client's edits.
            return [
                'success'         => false,
                'busy'            => true,
                'conflict'        => true,
                'code'            => 409,
                'error'           => 'Planner is currently busy processing another update. Please retry. (Lock acquisition timed out)',
                'message'         => 'Planner is currently busy processing another update. Please retry. (Lock acquisition timed out)',
                'published_count' => 0
            ];
        }
        $lockAcquired = true;

        try {
            $resStart = $wpdb->query('START TRANSACTION');
            if ($resStart === false || !empty($wpdb->last_error)) {
                return [
                    'success'         => false,
                    'error'           => 'Failed to start database transaction: ' . ($wpdb->last_error ?: 'Unknown DB error'),
                    'message'         => 'Failed to start database transaction: ' . ($wpdb->last_error ?: 'Unknown DB error'),
                    'published_count' => 0
                ];
            }

            // Lock the power_planner row for update to ensure serialized execution
            $lockedRow = $wpdb->get_row($wpdb->prepare(
                "SELECT id, data, updated_at FROM {$wpdb->prefix}cnm_universal_tool_states 
                 WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' 
                 FOR UPDATE",
                $studentId
            ), ARRAY_A);

            $currentLockedData = [];
            if ($lockedRow && !empty($lockedRow['data'])) {
                $currentLockedData = json_decode($lockedRow['data'], true) ?: [];
            }
            if (!isset($currentLockedData['planner']) || !is_array($currentLockedData['planner'])) {
                $currentLockedData['planner'] = [];
            }

            $currentRevision = (int) ($currentLockedData['revision'] ?? 0);
            $currentHash = md5($lockedRow['data'] ?? '');

            // Detect concurrent modifications occurring between read and lock
            $hasConcurrentChange = ($currentRevision !== $baseRevision) || ($currentHash !== $baseHash);

            if ($hasConcurrentChange) {
                // ATOMIC RE-VALIDATION: Re-check capacity against the fresh locked planner data
                $freshConflict = $validateCapacity($currentLockedData);
                if ($freshConflict !== null) {
                    // Capacity conflict occurred due to concurrent manual changes!
                    // ROLLBACK immediately - do not overwrite manual changes!
                    $wpdb->query('ROLLBACK');
                    return [
                        'success'                    => false,
                        'conflict'                   => true,
                        'concurrent_race_detected'   => true,
                        'error'                      => "Capacity conflict on {$freshConflict['dateKey']}: A concurrent planner update reduced available study time ({$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed). Manual commitments were preserved.",
                        'message'                    => "Capacity conflict on {$freshConflict['dateKey']}: A concurrent planner update reduced available study time ({$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed). Manual commitments were preserved.",
                        'conflicting_date'           => $freshConflict['dateKey'],
                        'available_minutes'          => $freshConflict['availableForBlueprint'],
                        'attempted_minutes'          => $freshConflict['attemptedMinutes'],
                        'manual_commitments_minutes' => $freshConflict['existingManualMin'],
                        'published_count'            => 0,
                    ];
                }
            }

            // 3. Merge proposed tasks safely onto the fresh locked state
            // (Ensures manual blocks added concurrently are preserved and never overwritten)
            $pData = $currentLockedData;
            $blueprintId = 'bp_' . $studentId;
            $publishedTaskIds = [];
            $publishedCount = 0;

            foreach ($tasksToPublish as $task) {
                $dateKey = $task['planned_date'] ?? null;
                $taskId = $task['task_id'] ?? null;

                if (!$dateKey || !$taskId || $dateKey < $todayStr) continue;

                if (!isset($pData['planner'][$dateKey])) {
                    $pData['planner'][$dateKey] = ['blocks' => []];
                }
                if (!isset($pData['planner'][$dateKey]['blocks']) || !is_array($pData['planner'][$dateKey]['blocks'])) {
                    $pData['planner'][$dateKey]['blocks'] = [];
                }

                // In-place deduplication check:
                // Match by blueprint_task_id or [Blueprint: {id}] note tag
                $existingBlockIndex = -1;
                foreach ($pData['planner'][$dateKey]['blocks'] as $idx => $existingBlock) {
                    if (!empty($existingBlock['blueprint_task_id']) && $existingBlock['blueprint_task_id'] === $taskId) {
                        $existingBlockIndex = $idx;
                        break;
                    }
                    if (!empty($existingBlock['notes']) && strpos($existingBlock['notes'], "[Blueprint: {$taskId}]") !== false) {
                        $existingBlockIndex = $idx;
                        break;
                    }
                }

                $prevBlk = ($existingBlockIndex >= 0) ? $pData['planner'][$dateKey]['blocks'][$existingBlockIndex] : [];
                $chapterVal = $task['chapter'] ?? 'Core Concepts';
                $taskTypeVal = $task['task_type'] ?? 'Problem Solving';
                $titleVal = !empty($task['title']) ? $task['title'] : "{$chapterVal} — {$taskTypeVal}";
                $objectiveNotes = trim((string) ($task['objective'] ?? ''));

                $blockData = [
                    'id'                   => ($existingBlockIndex >= 0 && !empty($prevBlk['id']))
                        ? $prevBlk['id']
                        : ('blk_bp_' . substr(md5($taskId), 0, 12)),
                    'title'                => $titleVal,
                    'blueprint_task_id'    => $taskId,
                    'blueprint_id'         => $blueprintId,
                    'scheduled_date'       => $dateKey,
                    'day'                  => $task['day_name'] ?? (new DateTimeImmutable($dateKey, $this->timezone))->format('l'),
                    'slot'                 => $task['slot'] ?? 'Morning',
                    'subject'              => $task['subject'] ?? 'General',
                    'chapter'              => $chapterVal,
                    'task_type'            => $taskTypeVal,
                    'duration'             => (int) ($task['estimated_minutes'] ?? 60),
                    'priority'             => 'High',
                    'status'               => ($existingBlockIndex >= 0) ? ($prevBlk['status'] ?? 'Not Started') : 'Not Started',
                    'is_completed'         => ($existingBlockIndex >= 0) ? (!empty($prevBlk['is_completed'])) : false,
                    'completion_note'      => ($existingBlockIndex >= 0) ? ($prevBlk['completion_note'] ?? '') : '',
                    'completed_at'         => ($existingBlockIndex >= 0) ? ($prevBlk['completed_at'] ?? null) : null,
                    'completion_history'   => ($existingBlockIndex >= 0 && is_array($prevBlk['completion_history'] ?? null)) ? $prevBlk['completion_history'] : [],
                    'notes'                => $objectiveNotes,
                    'completion_criterion' => $task['completion_criterion'] ?? '',
                    'priority_reason'      => $task['priority_reason'] ?? '',
                    'source'               => 'blueprint',
                    'source_title'         => '90-Day Blueprint',
                    'origin'               => 'blueprint',
                ];

                if ($existingBlockIndex >= 0) {
                    // Update existing block in place (deduplication)
                    $pData['planner'][$dateKey]['blocks'][$existingBlockIndex] = $blockData;
                } else {
                    // Insert new block
                    $pData['planner'][$dateKey]['blocks'][] = $blockData;
                }

                $publishedTaskIds[] = $taskId;
                $publishedCount++;
            }

            // Monotonically increment revision
            $nextRevision = max($currentRevision, $baseRevision) + 1;
            $pData['revision'] = $nextRevision;
            $nowMysql = current_time('mysql');

            // 4. Persist updated planner state within transaction
            if ($lockedRow) {
                $updRes = $wpdb->update(
                    $wpdb->prefix . 'cnm_universal_tool_states',
                    [
                        'data'       => json_encode($pData),
                        'updated_at' => $nowMysql
                    ],
                    ['id' => (int) $lockedRow['id']],
                    ['%s', '%s'],
                    ['%d']
                );
                if ($updRes === false) {
                    throw new \Exception("Database update failed during blueprint publish: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
            } else {
                $insRes = $wpdb->insert(
                    $wpdb->prefix . 'cnm_universal_tool_states',
                    [
                        'student_id' => $studentId,
                        'tool_type'  => 'power_planner',
                        'tool_key'   => 'default',
                        'status'     => 'active',
                        'progress'   => 0.0,
                        'data'       => json_encode($pData),
                        'created_at' => $nowMysql,
                        'updated_at' => $nowMysql,
                    ],
                    ['%d', '%s', '%s', '%s', '%f', '%s', '%s', '%s']
                );
                if ($insRes === false) {
                    throw new \Exception("Database insert failed during blueprint publish: " . ($wpdb->last_error ?: 'Unknown DB error'));
                }
            }

            // Also record to history snapshot if table exists
            $table_history = $wpdb->prefix . 'cnm_universal_tool_history';
            $histRes = $wpdb->insert(
                $table_history,
                [
                    'student_id' => $studentId,
                    'tool_type'  => 'power_planner',
                    'tool_key'   => 'default',
                    'status'     => 'active',
                    'progress'   => 0.0,
                    'data'       => json_encode($pData),
                    'created_at' => $nowMysql
                ]
            );
            if ($histRes === false) {
                error_log('[BlueprintReadModelService] History snapshot insert failed: ' . $wpdb->last_error);
            }

            // 5. Update Blueprint State with published task metadata
            $savedBpState = $this->loadSavedBlueprintState($studentId) ?: [];
            $existingPublishedIds = $savedBpState['published_info']['published_task_ids'] ?? [];
            $allPublishedIds = array_values(array_unique(array_merge($existingPublishedIds, $publishedTaskIds)));

            $savedBpState['published_info'] = [
                'published_at'           => $nowMysql,
                'published_through_date' => end($tasksToPublish)['planned_date'] ?? null,
                'published_task_ids'     => $allPublishedIds,
            ];
            $savedBpState['status'] = 'active';

            if (!$this->saveRawBlueprintState($studentId, $savedBpState)) {
                throw new \Exception('Failed persisting updated Blueprint publication metadata: ' . ($wpdb->last_error ?: 'Database write failed'));
            }

            // Explicit database error check before COMMIT
            if (!empty($wpdb->last_error)) {
                throw new \Exception('Database error before commit: ' . $wpdb->last_error);
            }

            // Commit entire atomic transaction
            $resCommit = $wpdb->query('COMMIT');
            if ($resCommit === false || !empty($wpdb->last_error)) {
                throw new \Exception('Database error committing transaction: ' . ($wpdb->last_error ?: 'Unknown DB error'));
            }

            return [
                'success'                => true,
                'message'                => "{$publishedCount} proposed task(s) successfully added to Power Planner and Daily Missions.",
                'published_count'        => $publishedCount,
                'published_task_ids'     => $publishedTaskIds,
                'published_through_date' => $savedBpState['published_info']['published_through_date'],
                'planner'                => $pData['planner'],
                'revision'               => $nextRevision,
            ];

        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            return [
                'success'         => false,
                'error'           => 'Database error during publish: ' . $e->getMessage(),
                'message'         => 'Database error during publish: ' . $e->getMessage(),
                'published_count' => 0
            ];
        } finally {
            if ($lockAcquired) {
                $wpdb->get_var($wpdb->prepare("SELECT RELEASE_LOCK(%s)", $lockName));
            }
        }
    }

    /**
     * Recalculate Blueprint:
     * - Preserves completed tasks
     * - Preserves manual planner tasks
     * - Creates reviewable revision with additions/removals/moves
     */
    public function recalculate(int $studentId, array $assumptionsOverrides = []): array {
        $tz = $this->timezone;
        $nowKolkata = new DateTimeImmutable('now', $tz);
        $todayStr = $nowKolkata->format('Y-m-d');

        // 1. Fetch previous saved blueprint to compute diff
        $savedBp = $this->loadSavedBlueprintState($studentId) ?: [];
        $oldTasks = $savedBp['proposed_tasks_next_7_days'] ?? [];

        // 2. Fetch planner state to report on preserved tasks and detect unfinished past work
        $preservedCompleted = 0;
        $preservedManual = 0;
        $uncompletedPastTasks = [];

        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded)) {
                $plannerMap = $pState->data_decoded['planner'] ?? [];
                foreach ($plannerMap as $dateKey => $dayObj) {
                    $blocks = $dayObj['blocks'] ?? [];
                    foreach ($blocks as $b) {
                        $isComp = !empty($b['is_completed']) || ($b['status'] ?? '') === 'Completed';
                        $isBp = !empty($b['blueprint_task_id']) || (!empty($b['origin']) && $b['origin'] === 'blueprint');

                        if ($isComp) {
                            $preservedCompleted++;
                        } elseif (!$isBp) {
                            $preservedManual++;
                        } elseif ($isBp && !$isComp && $dateKey < $todayStr) {
                            // Unfinished work from past date: surfaced explicitly, never silently rolled forward!
                            $uncompletedPastTasks[] = [
                                'task_id'      => $b['blueprint_task_id'] ?? ($b['id'] ?? 'blk'),
                                'planned_date' => $dateKey,
                                'subject'      => $b['subject'] ?? 'General',
                                'chapter'      => $b['chapter'] ?? 'Core Concepts',
                                'duration'     => (int) ($b['duration'] ?? 60),
                                'status'       => 'Unfinished (Past Date)',
                            ];
                        }
                    }
                }
            }
        } catch (Exception $e) {}

        // 3. Generate newly recalculated blueprint
        $currentBp = $this->buildBlueprint($studentId, array_merge($assumptionsOverrides, ['regenerate_draft' => true]));
        $newTasks = $currentBp['proposed_tasks_next_7_days'] ?? [];

        // 4. Calculate additions, removals, and moves
        $additions = [];
        $removals = [];
        $moves = [];

        $oldMap = [];
        foreach ($oldTasks as $ot) {
            $key = ($ot['subject'] ?? '') . '::' . ($ot['chapter'] ?? '');
            $oldMap[$key] = $ot;
        }

        $newMap = [];
        foreach ($newTasks as $nt) {
            $key = ($nt['subject'] ?? '') . '::' . ($nt['chapter'] ?? '');
            $newMap[$key] = $nt;
        }

        foreach ($newTasks as $nt) {
            $key = ($nt['subject'] ?? '') . '::' . ($nt['chapter'] ?? '');
            if (!isset($oldMap[$key])) {
                $additions[] = $nt;
            } else {
                $ot = $oldMap[$key];
                if (($ot['planned_date'] ?? '') !== ($nt['planned_date'] ?? '') 
                    || ($ot['slot'] ?? '') !== ($nt['slot'] ?? '') 
                    || ($ot['estimated_minutes'] ?? 0) !== ($nt['estimated_minutes'] ?? 0)) {
                    $moves[] = [
                        'subject'    => $nt['subject'] ?? '',
                        'chapter'    => $nt['chapter'] ?? '',
                        'from_date'  => $ot['planned_date'] ?? '',
                        'to_date'    => $nt['planned_date'] ?? '',
                        'from_slot'  => $ot['slot'] ?? '',
                        'to_slot'    => $nt['slot'] ?? '',
                        'from_dur'   => $ot['estimated_minutes'] ?? 60,
                        'to_dur'     => $nt['estimated_minutes'] ?? 60,
                    ];
                }
            }
        }

        foreach ($oldTasks as $ot) {
            $key = ($ot['subject'] ?? '') . '::' . ($ot['chapter'] ?? '');
            if (!isset($newMap[$key])) {
                $removals[] = $ot;
            }
        }

        $revisionDiff = [
            'additions'                  => $additions,
            'removals'                   => $removals,
            'moves'                      => $moves,
            'uncompleted_past_tasks'     => $uncompletedPastTasks,
            'preserved_completed_count'  => $preservedCompleted,
            'preserved_manual_count'     => $preservedManual,
        ];

        // 5. Save new draft version with diff
        $newVersion = ($savedBp['version'] ?? 1) + 1;
        $currentBp['meta']['version'] = $newVersion;
        $currentBp['meta']['status'] = 'draft';
        $currentBp['revision_diff'] = $revisionDiff;

        $savedOk = $this->saveRawBlueprintState($studentId, [
            'blueprint_id'               => $currentBp['meta']['blueprint_id'],
            'version'                    => $newVersion,
            'status'                     => 'draft',
            'assumptions'                => $currentBp['assumptions'],
            'proposed_tasks_next_7_days' => $currentBp['proposed_tasks_next_7_days'],
            'published_info'             => $currentBp['published_info'],
            'revision_diff'              => $revisionDiff,
        ]);
        if (!$savedOk) {
            throw new \RuntimeException('Unable to persist recalculated Blueprint draft due to a database error. Please retry.');
        }

        return [
            'success'                   => true,
            'message'                   => 'Blueprint recalculated successfully into a new reviewable draft.',
            'version'                   => $newVersion,
            'revision_diff'             => $revisionDiff,
            'preserved_completed_tasks' => $preservedCompleted,
            'preserved_manual_tasks'    => $preservedManual,
            'blueprint'                 => $currentBp,
        ];
    }

    /**
     * Save Raw Blueprint State to Universal Tool States (checked DB write)
     */
    public function saveRawBlueprintState(int $studentId, array $stateData): bool {
        global $wpdb;

        if (!empty($this->simulatedFailures['blueprint_write'])) {
            return false;
        }

        $prevSuppress = isset($wpdb) && $wpdb instanceof \wpdb ? $wpdb->suppress_errors(true) : false;
        try {
            if (isset($wpdb) && $wpdb instanceof \wpdb) {
                $wpdb->last_error = '';
            }
            $runtime = function_exists('cnm_app') ? cnm_app(RuntimeEngine::class) : null;
            if ($runtime && !RuntimeEngine::isRawExternalTransactionActive()) {
                $res = $runtime->autosave($studentId, 'blueprint', 'default', $stateData, 0.0, null, 'active');
                if (isset($wpdb) && $wpdb instanceof \wpdb && $wpdb->last_error !== '') {
                    return false;
                }
                return !empty($res['success']);
            }

            if (!isset($wpdb) || !($wpdb instanceof \wpdb)) {
                return false;
            }

            $nowMysql = current_time('mysql');
            $encodedData = json_encode($stateData);

            $existingRow = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM {$wpdb->prefix}cnm_universal_tool_states WHERE student_id = %d AND tool_type = 'blueprint' AND tool_key = 'default'",
                $studentId
            ));
            if ($wpdb->last_error !== '') {
                return false;
            }

            if ($existingRow) {
                $updated = $wpdb->update(
                    $wpdb->prefix . 'cnm_universal_tool_states',
                    ['data' => $encodedData, 'updated_at' => $nowMysql],
                    ['id' => $existingRow->id]
                );
                if ($updated === false || $wpdb->last_error !== '') {
                    return false;
                }
            } else {
                $inserted = $wpdb->insert(
                    $wpdb->prefix . 'cnm_universal_tool_states',
                    [
                        'student_id' => $studentId,
                        'tool_type'  => 'blueprint',
                        'tool_key'   => 'default',
                        'status'     => 'active',
                        'progress'   => 0.0,
                        'data'       => $encodedData,
                        'created_at' => $nowMysql,
                        'updated_at' => $nowMysql,
                    ]
                );
                if ($inserted === false || $wpdb->last_error !== '') {
                    return false;
                }
            }

            $wpdb->insert(
                $wpdb->prefix . 'cnm_universal_tool_history',
                [
                    'student_id' => $studentId,
                    'tool_type'  => 'blueprint',
                    'tool_key'   => 'default',
                    'status'     => 'active',
                    'progress'   => 0.0,
                    'data'       => $encodedData,
                    'created_at' => $nowMysql,
                ]
            );
            return ($wpdb->last_error === '');
        } catch (Throwable $e) {
            return false;
        } finally {
            if (isset($wpdb) && $wpdb instanceof \wpdb) {
                $wpdb->suppress_errors($prevSuppress);
            }
        }
    }

    /**
     * Load Saved Blueprint State from DB (checked DB read)
     */
    public function loadSavedBlueprintState(int $studentId): ?array {
        try {
            $row = $this->runCheckedDbCall(function (\wpdb $db) use ($studentId) {
                return $db->get_row($db->prepare(
                    "SELECT id, data FROM {$db->prefix}cnm_universal_tool_states
                     WHERE student_id = %d AND tool_type = 'blueprint' AND tool_key = 'default'",
                    $studentId
                ), ARRAY_A);
            }, 'Failed loading saved blueprint state');

            if ($row && !empty($row['data'])) {
                $decoded = json_decode($row['data'], true);
                return is_array($decoded) ? $decoded : null;
            }
        } catch (Throwable $e) {}

        return null;
    }
}
