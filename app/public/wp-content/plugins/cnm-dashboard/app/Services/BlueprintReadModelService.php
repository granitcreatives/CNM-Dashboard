<?php
namespace CNM\Dashboard\Services;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Database\EntitlementRepository;
use CNM\Dashboard\Database\MentorWorkflowRepository;
use CNM\Dashboard\Database\PracticeLoopRepository;
use CNM\Dashboard\Database\UniversalToolRepository;
use CNM\Dashboard\Services\Mentoring\MentorWorkflowService;
use CNM\Dashboard\App\Services\Refocus\PlanJourneyService;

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
     * Resolve student timezone from overrides, saved assumptions, or profile metadata, defaulting to Asia/Kolkata.
     */
    protected function resolveStudentTimezone(int $studentId, array $savedAssumptions = [], array $overrides = []): DateTimeZone {
        $candidates = [
            $overrides['timezone'] ?? null,
            $savedAssumptions['timezone'] ?? null,
            ($studentId > 0 && function_exists('get_user_meta')) ? get_user_meta($studentId, 'cnm_timezone', true) : null,
        ];
        $validZones = DateTimeZone::listIdentifiers();
        foreach ($candidates as $cand) {
            if (is_string($cand)) {
                $trimmed = trim($cand);
                if ($trimmed !== '' && in_array($trimmed, $validZones, true)) {
                    return new DateTimeZone($trimmed);
                }
            }
        }
        return $this->timezone;
    }

    /**
     * Format a YYYY-MM-DD date string cleanly in the active timezone without hardcoded dates.
     */
    protected function formatHumanDate(?string $dateStr, bool $includeYear = false, ?DateTimeZone $tz = null): ?string {
        if (!is_string($dateStr) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
            return null;
        }
        try {
            $dt = new DateTimeImmutable($dateStr, $tz ?? $this->timezone);
            return $dt->format($includeYear ? 'j M Y' : 'j M');
        } catch (Throwable $e) {
            return $dateStr;
        }
    }

    /**
     * Strip leading numeric syllabus index (e.g. "08 Rotational Motion" -> "Rotational Motion") for clean human display.
     */
    public static function cleanDisplayTopicName(string $rawChapter): string {
        $cleaned = preg_replace('/^\s*\d+\s*[\.\-\:]?\s*/', '', trim($rawChapter));
        return ($cleaned !== null && $cleaned !== '') ? $cleaned : trim($rawChapter);
    }

    /**
     * Resolve subject accent token ('physics' | 'chemistry' | 'mathematics' | 'biology' | 'general').
     */
    public static function resolveSubjectKey(string $subject): string {
        $norm = strtolower(trim($subject));
        if (str_contains($norm, 'phys')) {
            return 'physics';
        }
        if (str_contains($norm, 'chem')) {
            return 'chemistry';
        }
        if (str_contains($norm, 'math')) {
            return 'mathematics';
        }
        if (str_contains($norm, 'bio') || str_contains($norm, 'bot') || str_contains($norm, 'zoo')) {
            return 'biology';
        }
        return 'general';
    }

    /**
     * Main Entrypoint: Build authoritative Blueprint read model (strictly zero DB mutations on read).
     *
     * @param int   $studentId
     * @param array $overrides
     * @return array
     */
    public function buildBlueprint(int $studentId, array $overrides = []): array {
        global $wpdb;

        if (!empty($this->simulatedFailures['blueprint_state'])) {
            throw new \RuntimeException((string) $this->simulatedFailures['blueprint_state']);
        }

        $isParentViewer = !empty($overrides['is_parent_viewer']);

        // 1. Fetch saved Blueprint State from Universal Tool States (throw on real DB error when requested)
        $savedBlueprintState = $this->loadSavedBlueprintState($studentId, !empty($overrides['throw_on_state_error']));
        $isSavedBlueprint = is_array($savedBlueprintState) && !empty($savedBlueprintState);
        $savedAssumptions = $savedBlueprintState['assumptions'] ?? [];
        $savedTasks = $savedBlueprintState['proposed_tasks_next_7_days'] ?? [];
        $savedPhasePlans = is_array($savedBlueprintState['phase_plans'] ?? null) ? $savedBlueprintState['phase_plans'] : [];
        $publishedInfo = $savedBlueprintState['published_info'] ?? [
            'published_at'           => null,
            'published_through_date' => null,
            'published_task_ids'     => []
        ];

        $tz = $this->resolveStudentTimezone($studentId, $savedAssumptions, $overrides);
        $this->timezone = $tz;
        $nowTz = new DateTimeImmutable('now', $tz);
        $todayStr = !empty($overrides['reference_today']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $overrides['reference_today'])
            ? (string) $overrides['reference_today']
            : $nowTz->format('Y-m-d');

        // 2. Gather Evidence Inputs (Exam, Class, Baseline Scores, Chapter Grades, Focus Time, Planner Commitments)
        $evidence = $this->gatherEvidenceInputs($studentId, $todayStr);

        // 3. Resolve Assumptions (merging Saved State -> Overrides -> Evidence Prefills)
        $assumptions = $this->resolveAssumptions($evidence, $savedAssumptions, $overrides, $todayStr, $tz->getName());

        // 4. Validate Dates & Compute Horizon & Phases
        $horizon = $this->calculateHorizonAndPhases($assumptions['start_date'], $assumptions['exam_date'], $tz);

        // 5. Calculate Capacity for the upcoming 7-day planning window
        $capacityWindowStart = max($todayStr, $assumptions['start_date']);
        $capacitySummary = $this->calculateNext7DaysCapacity(
            $studentId,
            $capacityWindowStart,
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
        $proposedTasks = $this->annotateProposedTasksWithPlannerStatus($studentId, $tasksResult['tasks']);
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
        $progress = $this->calculateProgressMetrics($studentId, $horizon, $publishedInfo, $evidence, $todayStr);

        // 9. Weekly Review Data
        $weeklyReview = $this->calculateWeeklyReview($studentId, $assumptions['start_date'], $publishedInfo, $evidence, $capacitySummary);

        // 10. Build v1 3-Phase Plans (Editable Priorities + Honest Milestone Criteria & Learning Links)
        $overridePhasePlans = is_array($overrides['phase_plans'] ?? null)
            ? $this->stampCriteriaChangeLineage($studentId, $overrides['phase_plans'], $savedPhasePlans)
            : null;
        $phasePlans = $this->buildPhasePlans(
            $studentId,
            $assumptions,
            $horizon,
            $evidence,
            $overridePhasePlans ?? $savedPhasePlans,
            $todayStr,
            !empty($overrides['regenerate_draft']) && empty($overrides['preserve_custom_phases_off']),
            !empty($overrides['reset_custom_phases'])
        );
        $proposedTasks = $this->mergeActivePhasePrioritiesIntoProposedTasks($studentId, $phasePlans, $proposedTasks, $capacitySummary);

        // 11. Build Goal & Horizon Header, Plan Status, Review Schedule, Capacity vs Completed Card, Mentor Guidance & Upstream Diff Flag
        $goalAndHorizon = $this->buildGoalAndHorizonModel($assumptions, $horizon, $todayStr, $tz, $evidence, $phasePlans);
        $planStatus = $this->evaluatePlanStatus($isSavedBlueprint, $assumptions, $horizon, $evidence, $progress, $todayStr);
        $reviewSchedule = $this->buildReviewSchedule($savedBlueprintState, $assumptions, $horizon, $todayStr, $tz, $isParentViewer);
        $capacityCard = $this->buildCapacityCard($studentId, $assumptions, $capacitySummary, $evidence, $capacityWindowStart);
        $mentorGuidance = $this->buildMentorGuidanceSection($studentId, $isParentViewer);
        $upstreamChanges = $this->detectUpstreamChanges($savedBlueprintState, $evidence, $assumptions, $isSavedBlueprint);
        $syllabusCatalog = $this->buildAssessedTopicCatalog($studentId, $assumptions['target_exam']);

        return [
            'meta' => [
                'student_id'             => $studentId,
                'blueprint_id'           => $savedBlueprintState['blueprint_id'] ?? ('bp_' . $studentId),
                'version'                => $isSavedBlueprint ? (int) ($savedBlueprintState['version'] ?? 1) : 0,
                'is_saved'               => $isSavedBlueprint,
                'status'                 => $savedBlueprintState['status'] ?? 'draft',
                'generated_at'           => $nowTz->format('Y-m-d H:i:s'),
                'last_saved_at'          => $savedBlueprintState['last_reviewed_at'] ?? ($savedBlueprintState['updated_at'] ?? null),
                'timezone'               => $tz->getName(),
                'today_date'             => $todayStr,
                'has_unavailable_sources'=> !empty($evidence['has_unavailable_sources']),
                'source_status'          => $evidence['source_status'],
            ],
            'goal_and_horizon'          => $goalAndHorizon,
            'plan_status'               => $planStatus,
            'review_schedule'           => $reviewSchedule,
            'phase_plans'               => $phasePlans,
            'capacity_card'             => $capacityCard,
            'mentor_guidance'           => $mentorGuidance,
            'upstream_changes'          => $upstreamChanges,
            'topic_catalog'             => $syllabusCatalog,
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
            'profile_meta'    => ['status' => 'available', 'error' => null],
            'test_scores'     => ['status' => 'available', 'error' => null],
            'rank_snapshot'   => ['status' => 'available', 'error' => null],
            'power_planner'   => ['status' => 'available', 'error' => null],
            'focus_sessions'  => ['status' => 'available', 'error' => null],
            'practice_events' => ['status' => 'available', 'error' => null],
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
    protected function resolveAssumptions(
        array $evidence,
        array $savedAssumptions,
        array $overrides,
        string $todayStr,
        string $tzName = 'Asia/Kolkata'
    ): array {
        $inputs = $evidence['inputs'];

        // Exam
        $exam = $overrides['target_exam'] ?? $savedAssumptions['target_exam'] ?? $inputs['target_exam']['value'] ?? 'JEE';
        $exam = in_array(strtoupper((string) $exam), ['JEE', 'NEET'], true) ? strtoupper((string) $exam) : 'JEE';

        // Class
        $classLevel = $overrides['class_level'] ?? $savedAssumptions['class_level'] ?? $inputs['class_level']['value'] ?? 'Class 12';

        // Start Date (Defaults strictly to student's active timezone today)
        $startDate = $overrides['start_date'] ?? $savedAssumptions['start_date'] ?? $todayStr;
        if (!is_string($startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            $startDate = $todayStr;
        }

        // Exam Date (Optional or prefilled; allow explicit clearing via empty string)
        if (array_key_exists('exam_date', $overrides)) {
            $rawExamDate = $overrides['exam_date'];
            $examDate = (is_string($rawExamDate) && trim($rawExamDate) !== '') ? trim($rawExamDate) : null;
        } elseif (array_key_exists('exam_date', $savedAssumptions)) {
            $rawExamDate = $savedAssumptions['exam_date'];
            $examDate = (is_string($rawExamDate) && trim($rawExamDate) !== '') ? trim($rawExamDate) : null;
        } else {
            $examDate = $inputs['exam_date']['value'] ?? null;
        }
        if ($examDate && !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $examDate)) {
            $examDate = null;
        }

        // Goal Statement & Next Review Date
        $goalStatement = '';
        if (array_key_exists('goal_statement', $overrides) && is_string($overrides['goal_statement'])) {
            $goalStatement = trim(sanitize_text_field($overrides['goal_statement']));
        } elseif (!empty($savedAssumptions['goal_statement']) && is_string($savedAssumptions['goal_statement'])) {
            $goalStatement = trim(sanitize_text_field($savedAssumptions['goal_statement']));
        }

        $nextReviewDate = null;
        $candReviewDate = $overrides['next_review_date'] ?? ($savedAssumptions['next_review_date'] ?? null);
        if (is_string($candReviewDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($candReviewDate))) {
            $nextReviewDate = trim($candReviewDate);
        }

        // Target Score & Maximum
        $maxScore = ($exam === 'NEET') ? 720 : 300;
        $defaultTarget = ($exam === 'NEET') ? 650 : 210;
        $targetScore = isset($overrides['target_score'])
            ? min($maxScore, max(1, (int) $overrides['target_score']))
            : (isset($savedAssumptions['target_score']) ? (int) $savedAssumptions['target_score'] : $defaultTarget);

        // Weekly Availability by Day (Hours per day) — connected 1:1 with RefocusHomeService::evaluateAvailability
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
        $hasExplicitAvailability = false;

        $plannerDailyAvail = $inputs['planner_commitments']['saved_daily_availability_hours'] ?? null;
        $plannerWeeklyAvail = $inputs['planner_commitments']['saved_weekly_availability_hours'] ?? null;

        $scaleAvailabilityFromTotal = static function (float $totalWeeklyHours) use ($defaultAvailability): array {
            $clampedTotal = max(0.0, min(112.0, $totalWeeklyHours));
            if ($clampedTotal <= 0.0) {
                return array_fill_keys(array_keys($defaultAvailability), 0.0);
            }
            $defaultSum = array_sum($defaultAvailability);
            $ratio = $clampedTotal / $defaultSum;
            $scaled = [];
            $running = 0.0;
            $days = array_keys($defaultAvailability);
            foreach ($days as $i => $dName) {
                if ($i === count($days) - 1) {
                    $scaled[$dName] = round(max(0.0, min(16.0, $clampedTotal - $running)), 2);
                } else {
                    $val = round(max(0.0, min(16.0, $defaultAvailability[$dName] * $ratio)), 2);
                    $scaled[$dName] = $val;
                    $running += $val;
                }
            }
            return $scaled;
        };

        if (isset($overrides['weekly_availability_hours']) && is_array($overrides['weekly_availability_hours'])) {
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($overrides['weekly_availability_hours'][$day]) && is_numeric($overrides['weekly_availability_hours'][$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float) $overrides['weekly_availability_hours'][$day]));
                    $hasExplicitAvailability = true;
                }
            }
            $availabilitySource = 'Blueprint Assumptions';
        } elseif (isset($overrides['weekly_availability_hours']) && is_numeric($overrides['weekly_availability_hours'])) {
            $weeklyAvailability = $scaleAvailabilityFromTotal((float) $overrides['weekly_availability_hours']);
            $availabilitySource = 'Blueprint Assumptions';
            $hasExplicitAvailability = true;
        } elseif (isset($overrides['weekly_availability_total_hours']) && is_numeric($overrides['weekly_availability_total_hours'])) {
            $weeklyAvailability = $scaleAvailabilityFromTotal((float) $overrides['weekly_availability_total_hours']);
            $availabilitySource = 'Blueprint Assumptions';
            $hasExplicitAvailability = true;
        } elseif (isset($savedAssumptions['weekly_availability_hours']) && is_array($savedAssumptions['weekly_availability_hours'])) {
            $hasSavedExplicitFlag = array_key_exists('has_explicit_availability', $savedAssumptions)
                ? !empty($savedAssumptions['has_explicit_availability'])
                : (($savedAssumptions['availability_source'] ?? '') !== 'Default Planning Assumption');
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($savedAssumptions['weekly_availability_hours'][$day]) && is_numeric($savedAssumptions['weekly_availability_hours'][$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float) $savedAssumptions['weekly_availability_hours'][$day]));
                }
            }
            $availabilitySource = !empty($savedAssumptions['availability_source'])
                ? (string) $savedAssumptions['availability_source']
                : 'Blueprint Assumptions';
            $hasExplicitAvailability = $hasSavedExplicitFlag;
        } elseif (isset($savedAssumptions['weekly_availability_total_hours']) && is_numeric($savedAssumptions['weekly_availability_total_hours'])) {
            $weeklyAvailability = $scaleAvailabilityFromTotal((float) $savedAssumptions['weekly_availability_total_hours']);
            $availabilitySource = 'Blueprint Assumptions';
            $hasExplicitAvailability = true;
        } elseif ($plannerWeeklyAvail !== null) {
            if (is_array($plannerDailyAvail) && !empty($plannerDailyAvail)) {
                $dailySum = 0.0;
                foreach ($defaultAvailability as $day => $defVal) {
                    if (isset($plannerDailyAvail[$day]) && is_numeric($plannerDailyAvail[$day])) {
                        $weeklyAvailability[$day] = max(0.0, min(16.0, (float) $plannerDailyAvail[$day]));
                    }
                    $dailySum += $weeklyAvailability[$day];
                }
                if (abs($dailySum - (float) $plannerWeeklyAvail) > 0.1) {
                    $weeklyAvailability = $scaleAvailabilityFromTotal((float) $plannerWeeklyAvail);
                }
            } else {
                $weeklyAvailability = $scaleAvailabilityFromTotal((float) $plannerWeeklyAvail);
            }
            $availabilitySource = 'Power Planner';
            $hasExplicitAvailability = true;
        } elseif (is_array($plannerDailyAvail) && !empty($plannerDailyAvail)) {
            foreach ($defaultAvailability as $day => $defVal) {
                if (isset($plannerDailyAvail[$day]) && is_numeric($plannerDailyAvail[$day])) {
                    $weeklyAvailability[$day] = max(0.0, min(16.0, (float) $plannerDailyAvail[$day]));
                }
            }
            // Legacy daily_availability_hours without explicit weekly_availability_hours scalar is kept as a preview prefill,
            // matching RefocusHomeService::evaluateAvailability() so unconfigured availability is never misreported as saved.
            $availabilitySource = 'Power Planner (Default Prefill)';
            $hasExplicitAvailability = false;
        }

        $weeklyAvailabilityTotalHours = round(array_sum($weeklyAvailability), 2);

        // Buffer Percentage (Editable 0% to 50%, default 15%)
        $bufferPct = 15.0;
        if (isset($overrides['buffer_pct']) && is_numeric($overrides['buffer_pct'])) {
            $bufferPct = max(0.0, min(50.0, (float) $overrides['buffer_pct']));
        } elseif (isset($savedAssumptions['buffer_pct']) && is_numeric($savedAssumptions['buffer_pct'])) {
            $bufferPct = max(0.0, min(50.0, (float) $savedAssumptions['buffer_pct']));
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
            'goal_statement'                  => $goalStatement,
            'start_date'                      => $startDate,
            'exam_date'                       => $examDate,
            'next_review_date'                => $nextReviewDate,
            'timezone'                        => $tzName,
            'target_score'                    => $targetScore,
            'max_score'                       => $maxScore,
            'target_score_label'              => "{$targetScore} / {$maxScore} (Student Goal)",
            'weekly_availability_hours'       => $weeklyAvailability,
            'weekly_availability_total_hours' => $weeklyAvailabilityTotalHours,
            'has_explicit_availability'       => $hasExplicitAvailability,
            'explicit_weekly_hours'           => $hasExplicitAvailability ? $weeklyAvailabilityTotalHours : null,
            'availability_source'             => $availabilitySource,
            'buffer_pct'                      => $bufferPct,
            'priority_topics'                 => $priorityTopics,
            'unavailable_dates'               => $unavailableDates,
        ];
    }

    /**
     * Calculate Exact Dates, Horizon, and 3 Phase Boundaries
     * - Day 1 is start_date.
     * - Day 90 is start_date + 89 days.
     * - Phase boundaries strictly match their day numbers.
     * - If the exam is sooner, produces a visibly shortened plan without suggesting 90 days remain.
     */
    public function calculateHorizonAndPhases(string $startDateStr, ?string $examDateStr, ?DateTimeZone $tz = null): array {
        $tz = $tz ?? $this->timezone;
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

            // If exam arrives before or on default 90-day end date:
            // End preparation on the day preceding the exam (minimum 1 day when exam is tomorrow).
            $precedingDayObj = $examObj->modify('-1 day');
            if ($precedingDayObj < $defaultEndObj) {
                $endObj = ($precedingDayObj < $startObj) ? $startObj : $precedingDayObj;
                $endDateStr = $endObj->format('Y-m-d');
                $diff = $startObj->diff($endObj);
                $totalDays = (int) $diff->days + 1;
                $isShortened = ($totalDays < 90);
                if ($isShortened) {
                    $shortenedReason = "Shortened {$totalDays}-day horizon: preparation concludes on "
                        . ($this->formatHumanDate($endDateStr, true, $tz) ?? $endDateStr)
                        . ", the day before your exam on "
                        . ($this->formatHumanDate($examDateStr, true, $tz) ?? $examDateStr) . ".";
                }
            }
        }

        // Calculate 3 Phase Windows across exact day numbers 1..$totalDays
        // For full 90 days: Days 1-30 (30d), Days 31-60 (30d), Days 61-90 (30d).
        // For shortened N days: proportional windows with safe handling even when totalDays < 3.
        if ($totalDays >= 3) {
            $p1Days = (int) floor($totalDays / 3);
            $p2Days = (int) floor($totalDays / 3);
            $p3Days = $totalDays - ($p1Days + $p2Days);
        } elseif ($totalDays === 2) {
            $p1Days = 1;
            $p2Days = 1;
            $p3Days = 0;
        } else {
            $p1Days = 1;
            $p2Days = 0;
            $p3Days = 0;
        }

        $phaseSpecs = [
            1 => [
                'badge_num'    => '01',
                'v1_title'     => 'Build foundations',
                'legacy_name'  => 'Foundation & Recovery',
                'days_count'   => $p1Days,
                'summary'      => 'Repair blocking concepts. Start essential topics.',
                'description'  => 'Establish study cadence, address verified high-leverage foundational gaps, and calibrate baseline diagnostic assessments.',
                'heuristic_tag'=> 'Editable planning window; actual pace depends on practice and reassessment outcomes.',
            ],
            2 => [
                'badge_num'    => '02',
                'v1_title'     => 'Strengthen application',
                'legacy_name'  => 'Practice & Integration',
                'days_count'   => $p2Days,
                'summary'      => 'Build independent practice and correct recurring errors.',
                'description'  => 'Elevate problem-solving volume, execute multi-concept PYQs, and integrate cross-chapter problem solving.',
                'heuristic_tag'=> 'Editable planning window; does not assume automatic completion from Phase 1.',
            ],
            3 => [
                'badge_num'    => '03',
                'v1_title'     => 'Consolidate & rehearse',
                'legacy_name'  => 'Revision & Exam Execution',
                'days_count'   => $p3Days,
                'summary'      => 'Revisit weak areas and practise mixed assessments.',
                'description'  => 'Full-length timed mock autopsies, formula recall reinforcement, speed calibration, and exam-day mental conditioning.',
                'heuristic_tag'=> 'Editable planning window; focus on exam-condition fidelity and mistake elimination.',
            ],
        ];

        $phases = [];
        $cursorDay = 1;
        foreach ($phaseSpecs as $pNum => $spec) {
            $dCount = $spec['days_count'];
            if ($dCount > 0) {
                $dayStart = $cursorDay;
                $dayEnd = $cursorDay + $dCount - 1;
                $pStartObj = $startObj->modify('+' . ($dayStart - 1) . ' days');
                $pEndObj = $startObj->modify('+' . ($dayEnd - 1) . ' days');
                $pStartStr = $pStartObj->format('Y-m-d');
                $pEndStr = $pEndObj->format('Y-m-d');
                $daysLabel = ($dayStart === $dayEnd)
                    ? "Day {$dayStart}"
                    : "Days {$dayStart} – {$dayEnd}";
                $dateRangeShort = ($pStartStr === $pEndStr)
                    ? ($this->formatHumanDate($pStartStr, false, $tz) ?? $pStartStr)
                    : (($this->formatHumanDate($pStartStr, false, $tz) ?? $pStartStr) . ' – ' . ($this->formatHumanDate($pEndStr, false, $tz) ?? $pEndStr));
                $cursorDay = $dayEnd + 1;
            } else {
                // Compressed ultra-short (<3 days) horizon fallback
                $dayStart = $totalDays;
                $dayEnd = $totalDays;
                $pStartStr = $endDateStr;
                $pEndStr = $endDateStr;
                $daysLabel = "Compressed ({$totalDays}d horizon)";
                $dateRangeShort = $this->formatHumanDate($endDateStr, false, $tz) ?? $endDateStr;
            }

            $phases[] = [
                'phase_num'        => $pNum,
                'badge_num'        => $spec['badge_num'],
                'title'            => $spec['v1_title'],
                'name'             => $spec['legacy_name'],
                'days_count'       => $dCount,
                'day_start'        => $dayStart,
                'day_end'          => $dayEnd,
                'days_label'       => $daysLabel,
                'start_date'       => $pStartStr,
                'end_date'         => $pEndStr,
                'date_range_short' => $dateRangeShort,
                'summary'          => $spec['summary'],
                'description'      => $spec['description'],
                'heuristic_tag'    => $spec['heuristic_tag'],
            ];
        }

        // Total weeks in horizon
        $totalWeeks = (int) ceil($totalDays / 7);

        return [
            'start_date'       => $startDateStr,
            'end_date'         => $endDateStr,
            'exam_date'        => $examDateStr,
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

                $chapSeed = (string) ($cand['chap_id'] ?? ChapterPriorityEngine::normalizeChapterName((string) ($cand['chapter'] ?? '')));
                $typeSeed = strtolower(trim((string) ($cand['task_type'] ?? 'study')));
                $taskId = 'bp_task_' . str_replace('-', '', $dateKey) . '_' . substr(md5($chapSeed . '_' . $typeSeed . '_' . $slotIdx), 0, 10);

                $proposedTasks[] = [
                    'task_id'              => $taskId,
                    'planned_date'         => $dateKey,
                    'day_name'             => $dayName,
                    'slot'                 => $slots[$slotIdx],
                    'subject'              => $cand['subject'],
                    'subject_key'          => self::resolveSubjectKey((string) ($cand['subject'] ?? '')),
                    'chapter'              => $cand['chapter'],
                    'display_topic'        => self::cleanDisplayTopicName((string) ($cand['chapter'] ?? '')),
                    'chapter_id'           => $cand['chap_id'] ?? md5((string) $cand['chapter']),
                    'grade'                => $cand['grade'] ?? null,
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
        array $evidence,
        ?string $todayOverride = null
    ): array {
        $tz = $this->timezone;
        $now = ($todayOverride && preg_match('/^\d{4}-\d{2}-\d{2}$/', $todayOverride))
            ? new DateTimeImmutable($todayOverride, $tz)
            : new DateTimeImmutable('now', $tz);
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

        if (!empty($this->simulatedFailures['blueprint_write']) || !empty($this->simulatedFailures['planner_write'])) {
            $errMsg = (string) ($this->simulatedFailures['planner_write'] ?? $this->simulatedFailures['blueprint_write']);
            return [
                'success'         => false,
                'code'            => 503,
                'retryable'       => true,
                'error'           => $errMsg,
                'message'         => $errMsg,
                'published_count' => 0,
            ];
        }

        if ($tasksToPublish === null) {
            // Build blueprint and use its proposed tasks
            $bp = $this->buildBlueprint($studentId);
            $tasksToPublish = $bp['proposed_tasks_next_7_days'] ?? [];
        }

        if (array_key_exists('selected_task_ids', $options) && is_array($options['selected_task_ids'])) {
            $selectedIds = array_values(array_filter(
                array_map(static fn($v) => trim((string) $v), $options['selected_task_ids']),
                static fn($v) => $v !== ''
            ));
            if (empty($selectedIds)) {
                return [
                    'success'         => false,
                    'code'            => 400,
                    'error'           => 'Select at least one suggested item before applying to Weekly Planner.',
                    'message'         => 'Select at least one suggested item before applying to Weekly Planner.',
                    'published_count' => 0,
                ];
            }
            $selectedSet = array_fill_keys($selectedIds, true);
            $tasksToPublish = array_values(array_filter(
                $tasksToPublish,
                static fn($t) => !empty($t['task_id']) && isset($selectedSet[(string) $t['task_id']])
            ));
            if (empty($tasksToPublish)) {
                return [
                    'success'         => false,
                    'code'            => 400,
                    'error'           => 'None of the selected items matched current Blueprint proposals. Refresh your selection and retry.',
                    'message'         => 'None of the selected items matched current Blueprint proposals. Refresh your selection and retry.',
                    'published_count' => 0,
                ];
            }
        }

        if (empty($tasksToPublish)) {
            return [
                'success'         => false,
                'message'         => 'No proposed tasks available to publish.',
                'published_count' => 0
            ];
        }

        $simIso = !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true))
            ? (string) get_user_meta($studentId, 'cnm_test_simulated_now_iso', true)
            : '';
        $nowKolkata = new DateTimeImmutable($simIso ?: 'now', $this->timezone);
        $todayStr = $nowKolkata->format('Y-m-d');

        // Fetch student's resolved blueprint assumptions (honoring Power Planner availability prefill when Blueprint has no saved override)
        $savedBpState = $this->loadSavedBlueprintState($studentId) ?: [];
        if (!empty($savedBpState['assumptions']) && is_array($savedBpState['assumptions'])) {
            $assumptions = $savedBpState['assumptions'];
        } else {
            $evidenceForAssumptions = $this->gatherEvidenceInputs($studentId, $todayStr);
            $assumptions = $this->resolveAssumptions($evidenceForAssumptions, [], [], $todayStr);
        }

        // Deduplicate incoming tasks by task_id (or date + semantic topic/type) and group future tasks by date
        $tasksByDate = [];
        $dedupedTasksToPublish = [];
        $seenIncomingKeys = [];
        foreach ($tasksToPublish as $task) {
            if (!is_array($task)) {
                continue;
            }
            $dateKey = isset($task['planned_date']) ? trim((string) $task['planned_date']) : '';
            $taskId = isset($task['task_id']) ? trim((string) $task['task_id']) : '';
            if ($dateKey === '' || $taskId === '') {
                continue;
            }

            // Past-start plans must not publish new tasks into elapsed dates:
            if ($dateKey < $todayStr) {
                continue;
            }

            if (isset($seenIncomingKeys[$taskId])) {
                continue;
            }
            $seenIncomingKeys[$taskId] = true;

            if (!isset($tasksByDate[$dateKey])) {
                $tasksByDate[$dateKey] = [];
            }
            $tasksByDate[$dateKey][] = $task;
            $dedupedTasksToPublish[] = $task;
        }
        $tasksToPublish = $dedupedTasksToPublish;

        if (empty($tasksByDate)) {
            return [
                'success'         => false,
                'message'         => 'No valid future tasks available to publish.',
                'published_count' => 0
            ];
        }

        // Helper: Validate capacity against a given planner state array.
        // Counts ALL non-cancelled existing blocks on each target day (both manual commitments
        // AND previously published Blueprint blocks), while counting any matched existing block
        // being retried/updated at most ONCE at its preserved duration.
        $validateCapacity = function(array $plannerData) use ($tasksByDate, $assumptions): ?array {
            $plannerMap = (isset($plannerData['planner']) && is_array($plannerData['planner']))
                ? $plannerData['planner']
                : [];
            $claimedBlockKeys = [];

            foreach ($tasksByDate as $dateKey => $dateTasks) {
                $dayObj = new DateTimeImmutable($dateKey, $this->timezone);
                $dayName = $dayObj->format('l');

                $isUnavailable = in_array($dateKey, $assumptions['unavailable_dates'] ?? [], true);
                $declaredHrs = $isUnavailable ? 0.0 : (float) ($assumptions['weekly_availability_hours'][$dayName] ?? 4.5);
                $declaredMin = (int) round($declaredHrs * 60);
                $bufMin = $isUnavailable ? 0 : (int) round($declaredMin * (($assumptions['buffer_pct'] ?? 15.0) / 100));
                $netLimit = max(0, $declaredMin - $bufMin);

                $matchedSameDateIndices = [];
                $newAttemptedMin = 0;

                foreach ($dateTasks as $dt) {
                    $match = $this->findMatchingPublishedBlueprintBlock($plannerMap, $dt, $dateKey, $claimedBlockKeys);
                    if ($match !== null) {
                        $claimKey = $match['date'] . '::' . $match['index'];
                        $claimedBlockKeys[$claimKey] = true;
                        if ($match['date'] === $dateKey) {
                            $matchedSameDateIndices[$match['index']] = true;
                        }
                    } else {
                        $newAttemptedMin += max(0, (int) ($dt['estimated_minutes'] ?? 60));
                    }
                }

                $unmatchedExistingMin = 0;
                $matchedOnSameDateMin = 0;
                $existingManualMin = 0;
                $existingBlocks = $plannerMap[$dateKey]['blocks'] ?? [];
                if (is_array($existingBlocks)) {
                    foreach ($existingBlocks as $idx => $eb) {
                        if (!is_array($eb) || strtolower((string) ($eb['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        $ebDur = max(0, (int) ($eb['duration'] ?? 0));
                        $isBpBlock = (($eb['origin'] ?? '') === 'blueprint')
                            || (($eb['source'] ?? '') === 'blueprint')
                            || !empty($eb['blueprint_task_id']);
                        if (!$isBpBlock) {
                            $existingManualMin += $ebDur;
                        }
                        if (isset($matchedSameDateIndices[$idx])) {
                            $matchedOnSameDateMin += $ebDur;
                        } else {
                            $unmatchedExistingMin += $ebDur;
                        }
                    }
                }

                $availableForIncoming = max(0, $netLimit - $unmatchedExistingMin);
                $effectiveIncomingMin = $matchedOnSameDateMin + $newAttemptedMin;
                $totalCommittedOnDate = $unmatchedExistingMin + $effectiveIncomingMin;

                if ($effectiveIncomingMin > 0 && $totalCommittedOnDate > $netLimit) {
                    $attemptedDisplay = ($newAttemptedMin > 0) ? $newAttemptedMin : $effectiveIncomingMin;
                    $availableDisplay = ($newAttemptedMin > 0)
                        ? max(0, $netLimit - ($unmatchedExistingMin + $matchedOnSameDateMin))
                        : $availableForIncoming;
                    return [
                        'dateKey'               => $dateKey,
                        'availableForBlueprint' => $availableDisplay,
                        'attemptedMinutes'      => $attemptedDisplay,
                        'existingManualMin'     => $existingManualMin,
                        'existingTotalMin'      => $unmatchedExistingMin + $matchedOnSameDateMin,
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
                'code'                       => 409,
                'error'                      => "Capacity conflict on {$initialConflict['dateKey']}: Scheduled planner commitments leave {$initialConflict['availableForBlueprint']}m available vs {$initialConflict['attemptedMinutes']}m proposed. Please adjust selection or capacity.",
                'message'                    => "Capacity conflict on {$initialConflict['dateKey']}: Scheduled planner commitments leave {$initialConflict['availableForBlueprint']}m available vs {$initialConflict['attemptedMinutes']}m proposed. Please adjust selection or capacity.",
                'conflicting_date'           => $initialConflict['dateKey'],
                'available_minutes'          => $initialConflict['availableForBlueprint'],
                'attempted_minutes'          => $initialConflict['attemptedMinutes'],
                'manual_commitments_minutes' => $initialConflict['existingManualMin'],
                'existing_committed_minutes' => $initialConflict['existingTotalMin'],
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

            // ATOMIC RE-VALIDATION: Always re-check capacity against the fresh locked planner data
            $freshConflict = $validateCapacity($currentLockedData);
            if ($freshConflict !== null) {
                $wpdb->query('ROLLBACK');
                return [
                    'success'                    => false,
                    'conflict'                   => true,
                    'code'                       => 409,
                    'concurrent_race_detected'   => $hasConcurrentChange,
                    'error'                      => $hasConcurrentChange
                        ? "Capacity conflict on {$freshConflict['dateKey']}: A concurrent planner update reduced available study time ({$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed). Manual commitments were preserved."
                        : "Capacity conflict on {$freshConflict['dateKey']}: Scheduled planner commitments leave {$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed.",
                    'message'                    => $hasConcurrentChange
                        ? "Capacity conflict on {$freshConflict['dateKey']}: A concurrent planner update reduced available study time ({$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed). Manual commitments were preserved."
                        : "Capacity conflict on {$freshConflict['dateKey']}: Scheduled planner commitments leave {$freshConflict['availableForBlueprint']}m available vs {$freshConflict['attemptedMinutes']}m proposed.",
                    'conflicting_date'           => $freshConflict['dateKey'],
                    'available_minutes'          => $freshConflict['availableForBlueprint'],
                    'attempted_minutes'          => $freshConflict['attemptedMinutes'],
                    'manual_commitments_minutes' => $freshConflict['existingManualMin'],
                    'existing_committed_minutes' => $freshConflict['existingTotalMin'],
                    'published_count'            => 0,
                ];
            }

            // 3. Merge proposed tasks safely onto the fresh locked state
            // Preserves manual blocks, preserves student edits on retry, and resets completion
            // via PlanJourneyService::applyCriterionChangeReset if a Blueprint completion_criterion changed.
            $pData = $currentLockedData;
            $blueprintId = 'bp_' . $studentId;
            $publishedTaskIds = [];
            $publishedCount = 0;
            $newlyInsertedCount = 0;
            $skippedDuplicatesCount = 0;
            $criterionResetCount = 0;
            $claimedMergeKeys = [];
            $nowMysql = current_time('mysql');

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

                $match = $this->findMatchingPublishedBlueprintBlock($pData['planner'], $task, (string) $dateKey, $claimedMergeKeys);

                $chapterVal = (string) ($task['chapter'] ?? 'Core Concepts');
                $taskTypeVal = (string) ($task['task_type'] ?? 'Problem Solving');
                $titleVal = !empty($task['title']) ? (string) $task['title'] : "{$chapterVal} — {$taskTypeVal}";
                $subjectVal = (string) ($task['subject'] ?? 'General');
                $slotVal = (string) ($task['slot'] ?? 'Morning');
                $durationVal = max(5, (int) ($task['estimated_minutes'] ?? 60));
                $objectiveNotes = trim((string) ($task['objective'] ?? ''));
                $incomingCriterion = trim((string) ($task['completion_criterion'] ?? ''));

                if ($match !== null) {
                    $matchDate = (string) $match['date'];
                    $matchIdx = (int) $match['index'];
                    $claimedMergeKeys["{$matchDate}::{$matchIdx}"] = true;
                    $prevBlk = $match['block'];
                    $preservedBpTaskId = !empty($prevBlk['blueprint_task_id'])
                        ? (string) $prevBlk['blueprint_task_id']
                        : (string) $taskId;

                    $prevSnap = is_array($prevBlk['blueprint_published_snapshot'] ?? null)
                        ? $prevBlk['blueprint_published_snapshot']
                        : null;
                    $baselineBpCriterion = ($prevSnap !== null && array_key_exists('completion_criterion', $prevSnap))
                        ? trim((string) $prevSnap['completion_criterion'])
                        : trim((string) ($prevBlk['completion_criterion'] ?? ''));

                    $bpCriterionChanged = array_key_exists('completion_criterion', $task)
                        && ($incomingCriterion !== $baselineBpCriterion);

                    // Start from the existing block so ALL student edits (title, duration, slot, notes,
                    // rescheduled date, roadmap_priority_id, custom criterion on retry, completion state) remain intact.
                    $updatedBlock = $prevBlk;
                    if (empty($updatedBlock['id'])) {
                        $updatedBlock['id'] = 'blk_bp_' . substr(md5($preservedBpTaskId), 0, 12);
                    }
                    $updatedBlock['blueprint_task_id'] = $preservedBpTaskId;
                    $updatedBlock['blueprint_id'] = $blueprintId;
                    $updatedBlock['source'] = $updatedBlock['source'] ?? 'blueprint';
                    $updatedBlock['source_title'] = $updatedBlock['source_title'] ?? '90-Day Blueprint';
                    $updatedBlock['origin'] = $updatedBlock['origin'] ?? 'blueprint';

                    if ($prevSnap === null) {
                        $updatedBlock['blueprint_published_snapshot'] = [
                            'title'                => (string) ($updatedBlock['title'] ?? $titleVal),
                            'subject'              => (string) ($updatedBlock['subject'] ?? $subjectVal),
                            'chapter'              => (string) ($updatedBlock['chapter'] ?? $chapterVal),
                            'task_type'            => (string) ($updatedBlock['task_type'] ?? $taskTypeVal),
                            'duration'             => (int) ($updatedBlock['duration'] ?? $durationVal),
                            'slot'                 => (string) ($updatedBlock['slot'] ?? $slotVal),
                            'scheduled_date'       => $matchDate,
                            'notes'                => (string) ($updatedBlock['notes'] ?? $objectiveNotes),
                            'completion_criterion' => $baselineBpCriterion,
                        ];
                    }

                    if ($bpCriterionChanged) {
                        $effectiveTitle = (string) ($updatedBlock['title'] ?? $titleVal);
                        $resetOutcome = PlanJourneyService::applyCriterionChangeReset(
                            $updatedBlock,
                            $effectiveTitle,
                            $incomingCriterion,
                            $nowMysql
                        );
                        $updatedBlock = $resetOutcome['block'];
                        if (!empty($resetOutcome['reset_completion'])) {
                            $criterionResetCount++;
                        }
                        $updatedBlock['completion_criterion'] = $incomingCriterion;
                        $updatedBlock['blueprint_published_snapshot']['completion_criterion'] = $incomingCriterion;
                        $updatedBlock['updated_at'] = $nowMysql;
                    }

                    $pData['planner'][$matchDate]['blocks'][$matchIdx] = $updatedBlock;
                    $skippedDuplicatesCount++;
                } else {
                    $newBpTaskId = (string) $taskId;
                    $blockData = [
                        'id'                   => 'blk_bp_' . substr(md5($newBpTaskId), 0, 12),
                        'title'                => $titleVal,
                        'blueprint_task_id'    => $newBpTaskId,
                        'blueprint_id'         => $blueprintId,
                        'scheduled_date'       => $dateKey,
                        'day'                  => $task['day_name'] ?? (new DateTimeImmutable($dateKey, $this->timezone))->format('l'),
                        'slot'                 => $slotVal,
                        'subject'              => $subjectVal,
                        'chapter'              => $chapterVal,
                        'task_type'            => $taskTypeVal,
                        'duration'             => $durationVal,
                        'priority'             => 'High',
                        'status'               => 'Not Started',
                        'is_completed'         => false,
                        'completion_note'      => '',
                        'completed_at'         => null,
                        'completion_history'   => [],
                        'notes'                => $objectiveNotes,
                        'completion_criterion' => $incomingCriterion,
                        'priority_reason'      => $task['priority_reason'] ?? '',
                        'source'               => 'blueprint',
                        'source_title'         => '90-Day Blueprint',
                        'origin'               => 'blueprint',
                        'blueprint_published_snapshot' => [
                            'title'                => $titleVal,
                            'subject'              => $subjectVal,
                            'chapter'              => $chapterVal,
                            'task_type'            => $taskTypeVal,
                            'duration'             => $durationVal,
                            'slot'                 => $slotVal,
                            'scheduled_date'       => $dateKey,
                            'notes'                => $objectiveNotes,
                            'completion_criterion' => $incomingCriterion,
                        ],
                    ];
                    $pData['planner'][$dateKey]['blocks'][] = $blockData;
                    $newlyInsertedCount++;
                }

                $publishedTaskIds[] = $taskId;
                $publishedCount++;
            }

            // Sync explicit Blueprint weekly availability hours into power_planner assumptions on publish
            if (!empty($assumptions['has_explicit_availability']) && isset($assumptions['weekly_availability_total_hours']) && is_numeric($assumptions['weekly_availability_total_hours'])) {
                if (!isset($pData['assumptions']) || !is_array($pData['assumptions'])) {
                    $pData['assumptions'] = [];
                }
                $pData['assumptions']['weekly_availability_hours'] = round((float) $assumptions['weekly_availability_total_hours'], 2);
            }

            // Monotonically increment revision
            $nextRevision = max($currentRevision, $baseRevision) + 1;
            $pData['revision'] = $nextRevision;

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
            if (isset($savedBpState['upstream_baseline']) && is_array($savedBpState['upstream_baseline']) && isset($pData['assumptions']['weekly_availability_hours']) && is_numeric($pData['assumptions']['weekly_availability_hours'])) {
                $savedBpState['upstream_baseline']['planner_weekly_hours'] = round((float) $pData['assumptions']['weekly_availability_hours'], 2);
            }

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
                'message'                => "{$newlyInsertedCount} proposed task(s) added to Weekly Planner and Daily Missions.",
                'published_count'        => $publishedCount,
                'published_tasks_count'  => $newlyInsertedCount,
                'skipped_duplicates'     => $skippedDuplicatesCount,
                'criterion_reset_count'  => $criterionResetCount,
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
     * Locate an existing published Blueprint block in `power_planner['planner']` matching `$task`.
     *
     * Pass 1 searches across ALL dates by exact `blueprint_task_id` or `[Blueprint: {id}]` note tag
     * (target date first, then other dates so student-rescheduled tasks are matched and preserved).
     * Pass 2 checks semantic Blueprint match (`subject_key` + normalized `chapter` + `task_type`)
     * on `$targetDateKey` when no explicit `blueprint_task_id` conflict exists.
     *
     * @param array<string, mixed>      $plannerMap
     * @param array<string, mixed>      $task
     * @param string                    $targetDateKey
     * @param array<string, bool>       $claimedKeys
     * @return array{date:string,index:int,block:array<string,mixed>,match_kind:string}|null
     */
    protected function findMatchingPublishedBlueprintBlock(
        array $plannerMap,
        array $task,
        string $targetDateKey,
        array $claimedKeys = []
    ): ?array {
        $taskId = trim((string) ($task['task_id'] ?? ''));

        // Order dates so $targetDateKey is inspected first, followed by remaining dates
        $orderedDates = [];
        if (isset($plannerMap[$targetDateKey])) {
            $orderedDates[] = $targetDateKey;
        }
        foreach (array_keys($plannerMap) as $dKey) {
            $dStr = (string) $dKey;
            if ($dStr !== $targetDateKey) {
                $orderedDates[] = $dStr;
            }
        }

        // Pass 1: Exact blueprint_task_id or [Blueprint: {id}] tag across all dates
        if ($taskId !== '') {
            foreach ($orderedDates as $dStr) {
                $blocks = $plannerMap[$dStr]['blocks'] ?? [];
                if (!is_array($blocks)) {
                    continue;
                }
                foreach ($blocks as $idx => $blk) {
                    if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                        continue;
                    }
                    $claimKey = "{$dStr}::{$idx}";
                    if (isset($claimedKeys[$claimKey])) {
                        continue;
                    }
                    if (!empty($blk['blueprint_task_id']) && (string) $blk['blueprint_task_id'] === $taskId) {
                        return [
                            'date'       => $dStr,
                            'index'      => (int) $idx,
                            'block'      => $blk,
                            'match_kind' => 'id',
                        ];
                    }
                    if (!empty($blk['notes']) && strpos((string) $blk['notes'], "[Blueprint: {$taskId}]") !== false) {
                        return [
                            'date'       => $dStr,
                            'index'      => (int) $idx,
                            'block'      => $blk,
                            'match_kind' => 'id',
                        ];
                    }
                }
            }
        }

        // Pass 2: Semantic Blueprint match on $targetDateKey (honoring snapshot chapter if student renamed title)
        $targetNormChap = ChapterPriorityEngine::normalizeChapterName((string) ($task['chapter'] ?? ''));
        $targetNormType = strtolower(trim((string) ($task['task_type'] ?? '')));
        $targetSubjKey = self::resolveSubjectKey((string) ($task['subject'] ?? ''));

        if ($targetNormChap !== '' && isset($plannerMap[$targetDateKey]['blocks']) && is_array($plannerMap[$targetDateKey]['blocks'])) {
            foreach ($plannerMap[$targetDateKey]['blocks'] as $idx => $blk) {
                if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                    continue;
                }
                $claimKey = "{$targetDateKey}::{$idx}";
                if (isset($claimedKeys[$claimKey])) {
                    continue;
                }
                $isExistingBp = (($blk['origin'] ?? '') === 'blueprint')
                    || (($blk['source'] ?? '') === 'blueprint')
                    || !empty($blk['blueprint_task_id']);
                if (!$isExistingBp) {
                    continue;
                }

                $exSubjKey = self::resolveSubjectKey((string) ($blk['blueprint_published_snapshot']['subject'] ?? ($blk['subject'] ?? '')));
                if ($targetSubjKey !== 'general' && $exSubjKey !== 'general' && $targetSubjKey !== $exSubjKey) {
                    continue;
                }

                $snapChap = (string) ($blk['blueprint_published_snapshot']['chapter'] ?? '');
                $exNormChap = ChapterPriorityEngine::normalizeChapterName($snapChap !== '' ? $snapChap : (string) ($blk['chapter'] ?? ''));
                $exNormType = strtolower(trim((string) ($blk['blueprint_published_snapshot']['task_type'] ?? ($blk['task_type'] ?? ''))));
                if ($exNormChap === $targetNormChap && $exNormType === $targetNormType) {
                    return [
                        'date'       => $targetDateKey,
                        'index'      => (int) $idx,
                        'block'      => $blk,
                        'match_kind' => 'semantic',
                    ];
                }
            }
        }

        return null;
    }

    /**
     * Compute normalized signature for a milestone criterion (`text` + `evidence_type`).
     */
    protected static function computeCriterionSignature(string $text, string $evidenceType): string {
        $normText = strtolower((string) preg_replace('/\s+/', ' ', trim($text)));
        return hash('sha256', $normText . '|' . strtolower(trim($evidenceType)));
    }

    /**
     * Normalize optional explicit identifier links on a milestone criterion:
     * - `linked_task_id` (aliases: `linked_planner_task_id`, `linked_blueprint_task_id`)
     * - `linked_checkpoint_id` (`wp_cnm_checkpoints.id`)
     * - `linked_sub_topic_id` (alias: `linked_subtopic_id`, `wp_cnm_academic_sub_topics.sub_topic_id`)
     * - `linked_question_ids` (`wp_cnm_checkpoint_questions.id`[])
     *
     * @return array{linked_task_id:?string,linked_checkpoint_id:?int,linked_sub_topic_id:?int,linked_question_ids:array<int,int>}
     */
    protected static function normalizeCriterionLinks(array $cr): array {
        $rawTaskId = $cr['linked_task_id']
            ?? ($cr['linked_planner_task_id'] ?? ($cr['linked_blueprint_task_id'] ?? ''));
        $linkedTaskId = is_scalar($rawTaskId)
            ? mb_substr(trim(sanitize_text_field((string) $rawTaskId)), 0, 120)
            : '';

        $rawChkId = $cr['linked_checkpoint_id'] ?? null;
        $linkedCheckpointId = (is_numeric($rawChkId) && (int) $rawChkId > 0) ? (int) $rawChkId : null;

        $rawSubId = $cr['linked_sub_topic_id'] ?? ($cr['linked_subtopic_id'] ?? null);
        $linkedSubTopicId = (is_numeric($rawSubId) && (int) $rawSubId > 0) ? (int) $rawSubId : null;

        $qIds = [];
        if (isset($cr['linked_question_ids']) && is_array($cr['linked_question_ids'])) {
            foreach (array_slice($cr['linked_question_ids'], 0, 100) as $rawQid) {
                if (is_numeric($rawQid) && (int) $rawQid > 0) {
                    $qIds[(int) $rawQid] = (int) $rawQid;
                }
            }
        }
        $linkedQuestionIds = array_values($qIds);
        sort($linkedQuestionIds);

        return [
            'linked_task_id'       => $linkedTaskId !== '' ? $linkedTaskId : null,
            'linked_checkpoint_id' => $linkedCheckpointId,
            'linked_sub_topic_id'  => $linkedSubTopicId,
            'linked_question_ids'  => $linkedQuestionIds,
        ];
    }

    /**
     * Build deterministic comparison signature for a normalized criterion link set.
     */
    protected static function computeCriterionLinksSignature(array $links): string {
        $t = (string) ($links['linked_task_id'] ?? '');
        $c = (int) ($links['linked_checkpoint_id'] ?? 0);
        $s = (int) ($links['linked_sub_topic_id'] ?? 0);
        $q = implode(',', array_map('intval', $links['linked_question_ids'] ?? []));
        if ($t === '' && $c <= 0 && $s <= 0 && $q === '') {
            return 'none';
        }
        return "t={$t}|c={$c}|s={$s}|q={$q}";
    }

    /**
     * Stamp criterion-change lineage on submitted `phase_plans` relative to previously saved `phase_plans`.
     * Whenever a previously saved milestone criterion's text or evidence_type changes, advances
     * `min_planner_revision` and `min_attempt_id` past current outcomes so a changed completion criterion
     * can NEVER remain completed using an old outcome.
     */
    protected function stampCriteriaChangeLineage(
        int $studentId,
        array $submittedPhasePlans,
        array $previousSavedPhasePlans
    ): array {
        if (empty($submittedPhasePlans)) {
            return $submittedPhasePlans;
        }

        $prevByPhaseNum = [];
        foreach ($previousSavedPhasePlans as $pp) {
            if (is_array($pp) && isset($pp['phase_num'])) {
                $prevByPhaseNum[(int) $pp['phase_num']] = $pp;
            }
        }

        $currentPlannerRev = 0;
        $existingCompletedBlockTokens = [];
        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded)) {
                $currentPlannerRev = max(0, (int) ($pState->data_decoded['revision'] ?? 0));
                foreach (($pState->data_decoded['planner'] ?? []) as $dKey => $dObj) {
                    foreach (($dObj['blocks'] ?? []) as $bIdx => $blk) {
                        if (!is_array($blk)) {
                            continue;
                        }
                        $isDone = !empty($blk['is_completed'])
                            || in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true);
                        if ($isDone) {
                            $tok = self::buildBlockCompletionToken($blk, (string) $dKey, (int) $bIdx);
                            $existingCompletedBlockTokens[$tok] = true;
                        }
                    }
                }
            }
        } catch (Throwable $e) {}
        $completedTokenList = array_keys($existingCompletedBlockTokens);

        $currentMaxAttemptId = 0;
        $completedLessonIdsList = [];
        try {
            global $wpdb;
            if (isset($wpdb) && $wpdb instanceof \wpdb && $studentId > 0) {
                $attTable = $wpdb->prefix . 'cnm_checkpoint_attempts';
                if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $attTable))) {
                    $currentMaxAttemptId = max(0, (int) $wpdb->get_var($wpdb->prepare(
                        "SELECT COALESCE(MAX(id), 0) FROM {$attTable} WHERE student_id = %d",
                        $studentId
                    )));
                }
                $lectTable = $wpdb->prefix . 'cnm_lecture_progress';
                if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lectTable))) {
                    $doneLessonRows = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT lesson_id FROM {$lectTable} WHERE student_id = %d AND is_completed = 1",
                        $studentId
                    )) ?: [];
                    $completedLessonIdsList = array_values(array_unique(array_filter(array_map('intval', $doneLessonRows))));
                }
            }
        } catch (Throwable $e) {}

        $hasPreviousSaved = !empty($prevByPhaseNum);

        foreach ($submittedPhasePlans as &$sp) {
            if (!is_array($sp)) {
                continue;
            }
            $pNum = (int) ($sp['phase_num'] ?? 0);
            $prevPhase = $prevByPhaseNum[$pNum] ?? null;
            $prevCritsById = [];
            $prevCritsByIdx = [];
            if (is_array($prevPhase['milestone']['criteria'] ?? null)) {
                foreach (array_values($prevPhase['milestone']['criteria']) as $pIdx => $pCr) {
                    if (!is_array($pCr)) {
                        continue;
                    }
                    $prevCritsByIdx[$pIdx] = $pCr;
                    if (!empty($pCr['criterion_id'])) {
                        $prevCritsById[(string) $pCr['criterion_id']] = $pCr;
                    }
                }
            }

            if (!isset($sp['milestone']['criteria']) || !is_array($sp['milestone']['criteria'])) {
                continue;
            }

            foreach ($sp['milestone']['criteria'] as $cIdx => &$cr) {
                if (!is_array($cr)) {
                    continue;
                }
                $cId = (string) ($cr['criterion_id'] ?? '');
                $cText = (string) ($cr['text'] ?? '');
                $cEv = (string) ($cr['evidence_type'] ?? 'self_report');
                $newSig = self::computeCriterionSignature($cText, $cEv);
                $newLinks = self::normalizeCriterionLinks($cr);
                $newLinksSig = self::computeCriterionLinksSignature($newLinks);
                $hasExplicitLinkFields = !empty($cr['has_explicit_link_fields']);
                $linkConfirmed = !empty($cr['link_confirmed']);
                unset($cr['has_explicit_link_fields'], $cr['link_confirmed']);

                $prevCr = ($cId !== '' && isset($prevCritsById[$cId]))
                    ? $prevCritsById[$cId]
                    : ($prevCritsByIdx[$cIdx] ?? null);

                if ($prevCr !== null) {
                    $prevSig = !empty($prevCr['criterion_sig'])
                        ? (string) $prevCr['criterion_sig']
                        : self::computeCriterionSignature((string) ($prevCr['text'] ?? ''), (string) ($prevCr['evidence_type'] ?? 'self_report'));
                    $prevLinks = self::normalizeCriterionLinks($prevCr);
                    $prevLinksSig = self::computeCriterionLinksSignature($prevLinks);

                    if ($newSig === $prevSig) {
                        // Unchanged criterion: preserve existing lineage & explicit link binding (allowing explicit link attachment/update)
                        $effectiveLinks = $hasExplicitLinkFields ? $newLinks : ($newLinksSig !== 'none' ? $newLinks : $prevLinks);
                        $cr['criterion_sig'] = $newSig;
                        $cr['is_custom'] = array_key_exists('is_custom', $prevCr) ? !empty($prevCr['is_custom']) : ($cr['is_custom'] ?? true);
                        $cr['target_subject'] = $cr['target_subject'] ?? ($prevCr['target_subject'] ?? null);
                        $cr['target_chapter_id'] = $cr['target_chapter_id'] ?? ($prevCr['target_chapter_id'] ?? null);
                        $cr['target_chapter'] = $cr['target_chapter'] ?? ($prevCr['target_chapter'] ?? null);
                        $cr['is_phase_wide_default'] = !empty($prevCr['is_phase_wide_default']);
                        $cr['min_planner_revision'] = (int) ($prevCr['min_planner_revision'] ?? 0);
                        $cr['min_attempt_id'] = (int) ($prevCr['min_attempt_id'] ?? 0);
                        $cr['invalidated_completions'] = is_array($prevCr['invalidated_completions'] ?? null)
                            ? $prevCr['invalidated_completions']
                            : [];
                        $cr['invalidated_lesson_ids'] = is_array($prevCr['invalidated_lesson_ids'] ?? null)
                            ? array_values(array_map('intval', $prevCr['invalidated_lesson_ids']))
                            : [];
                        $cr = array_merge($cr, $effectiveLinks);
                    } else {
                        // Changed completion criterion: invalidate all prior planner/checkpoint/lesson outcomes!
                        // Drop inherited stale links unless caller explicitly supplied a different link or confirmed link binding.
                        $keepSubmittedLink = ($newLinksSig !== 'none') && ($newLinksSig !== $prevLinksSig || $linkConfirmed);
                        $effectiveLinks = $keepSubmittedLink
                            ? $newLinks
                            : [
                                'linked_task_id'       => null,
                                'linked_checkpoint_id' => null,
                                'linked_sub_topic_id'  => null,
                                'linked_question_ids'  => [],
                            ];
                        $cr['criterion_sig'] = $newSig;
                        $cr['is_custom'] = true;
                        $cr['target_subject'] = $cr['target_subject'] ?? null;
                        $cr['target_chapter_id'] = $cr['target_chapter_id'] ?? null;
                        $cr['target_chapter'] = $cr['target_chapter'] ?? null;
                        $cr['is_phase_wide_default'] = false;
                        $cr['min_planner_revision'] = $currentPlannerRev + 1;
                        $cr['min_attempt_id'] = $currentMaxAttemptId + 1;
                        $cr['invalidated_completions'] = $completedTokenList;
                        $cr['invalidated_lesson_ids'] = $completedLessonIdsList;
                        $cr = array_merge($cr, $effectiveLinks);
                    }
                } else {
                    $cr['criterion_sig'] = $newSig;
                    $cr['is_custom'] = true;
                    $cr = array_merge($cr, $newLinks);
                    if ($hasPreviousSaved) {
                        // Newly added custom criterion on an already-saved Blueprint also requires fresh completion
                        $cr['min_planner_revision'] = max((int) ($cr['min_planner_revision'] ?? 0), $currentPlannerRev + 1);
                        $cr['min_attempt_id'] = max((int) ($cr['min_attempt_id'] ?? 0), $currentMaxAttemptId + 1);
                        $cr['invalidated_completions'] = $completedTokenList;
                        $cr['invalidated_lesson_ids'] = $completedLessonIdsList;
                    } else {
                        $cr['min_planner_revision'] = (int) ($cr['min_planner_revision'] ?? 0);
                        $cr['min_attempt_id'] = (int) ($cr['min_attempt_id'] ?? 0);
                        $cr['invalidated_completions'] = [];
                        $cr['invalidated_lesson_ids'] = [];
                    }
                }
            }
            unset($cr);
        }
        unset($sp);

        return $submittedPhasePlans;
    }

    /**
     * Build deterministic token identifying a specific completion event on a planner block,
     * so invalidated prior outcomes stay invalidated even if unrelated planner revisions occur,
     * while reopening & freshly completing the block produces a new token.
     */
    protected static function buildBlockCompletionToken(array $blk, string $dateKey, int $idx = 0): string {
        $bid = !empty($blk['id']) ? (string) $blk['id'] : "{$dateKey}_{$idx}";
        $compAt = (string) ($blk['completed_at'] ?? '');
        $histLen = is_array($blk['completion_history'] ?? null) ? count($blk['completion_history']) : 0;
        $noteHash = substr(md5((string) ($blk['completion_note'] ?? '')), 0, 8);
        return "{$bid}@{$compAt}#{$histLen}:{$noteHash}";
    }

    /**
     * Recalculate Blueprint:
     * - Supports `preview_only => true` (strictly zero DB writes while previewing proposed changes)
     * - Enforces `expected_version` optimistic concurrency when persisting
     * - Preserves completed tasks, manual planner tasks, and customized phase edits unless reset requested
     * - Creates reviewable revision with additions/removals/moves
     */
    public function recalculate(int $studentId, array $assumptionsOverrides = []): array {
        $previewOnly = !empty($assumptionsOverrides['preview_only']);
        $expectedVersion = (array_key_exists('expected_version', $assumptionsOverrides)
            && $assumptionsOverrides['expected_version'] !== null
            && $assumptionsOverrides['expected_version'] !== '')
            ? (int) $assumptionsOverrides['expected_version']
            : null;

        // 1. Fetch previous saved blueprint to compute diff and check concurrency
        $savedBp = $this->loadSavedBlueprintState($studentId, true) ?: [];
        $hasSaved = !empty($savedBp);
        $currentVersion = $hasSaved ? (int) ($savedBp['version'] ?? 1) : 0;

        if (!$previewOnly && $expectedVersion !== null && $expectedVersion !== $currentVersion) {
            return [
                'success'         => false,
                'conflict'        => true,
                'code'            => 409,
                'current_version' => $currentVersion,
                'error'           => "Concurrent update detected: your Blueprint was updated in another session (saved v{$currentVersion} vs expected v{$expectedVersion}). Reload or review the latest saved plan before overwriting.",
                'message'         => "Concurrent update detected: your Blueprint was updated in another session (saved v{$currentVersion} vs expected v{$expectedVersion}). Reload or review the latest saved plan before overwriting.",
            ];
        }

        $tz = $this->resolveStudentTimezone($studentId, $savedBp['assumptions'] ?? [], $assumptionsOverrides);
        $this->timezone = $tz;
        $nowTz = new DateTimeImmutable('now', $tz);
        $todayStr = $nowTz->format('Y-m-d');

        $oldTasks = $savedBp['proposed_tasks_next_7_days'] ?? [];
        $oldPhases = is_array($savedBp['phase_plans'] ?? null) ? $savedBp['phase_plans'] : [];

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

        // 4. Calculate additions, removals, moves, and phase priority changes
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

        $preservedCustomPhasesCount = 0;
        foreach (($currentBp['phase_plans'] ?? []) as $pp) {
            if (!empty($pp['is_customized'])) {
                $preservedCustomPhasesCount++;
            }
        }
        $oldPhaseTopics = [];
        foreach ($oldPhases as $op) {
            foreach (($op['priorities'] ?? []) as $pr) {
                $oldPhaseTopics[] = (string) ($pr['display_topic'] ?? ($pr['chapter'] ?? ''));
            }
        }
        $newPhaseTopics = [];
        foreach (($currentBp['phase_plans'] ?? []) as $np) {
            foreach (($np['priorities'] ?? []) as $pr) {
                $newPhaseTopics[] = (string) ($pr['display_topic'] ?? ($pr['chapter'] ?? ''));
            }
        }

        $revisionDiff = [
            'additions'                     => $additions,
            'removals'                      => $removals,
            'moves'                         => $moves,
            'uncompleted_past_tasks'        => $uncompletedPastTasks,
            'preserved_completed_count'     => $preservedCompleted,
            'preserved_manual_count'        => $preservedManual,
            'preserved_custom_phases_count' => $preservedCustomPhasesCount,
            'added_phase_topics'            => array_values(array_diff(array_unique($newPhaseTopics), array_unique($oldPhaseTopics))),
            'removed_phase_topics'          => array_values(array_diff(array_unique($oldPhaseTopics), array_unique($newPhaseTopics))),
        ];

        $currentBp['revision_diff'] = $revisionDiff;

        if ($previewOnly) {
            $currentBp['meta']['is_preview'] = true;
            $currentBp['meta']['version'] = $currentVersion;
            return [
                'success'                   => true,
                'preview_only'              => true,
                'message'                   => 'Proposed Blueprint update previewed. Your saved Blueprint and Weekly Planner commitments remain unchanged until you apply or save.',
                'version'                   => $currentVersion,
                'revision_diff'             => $revisionDiff,
                'preserved_completed_tasks' => $preservedCompleted,
                'preserved_manual_tasks'    => $preservedManual,
                'blueprint'                 => $currentBp,
            ];
        }

        // 5. Save new draft version with diff
        $newVersion = $hasSaved ? ($currentVersion + 1) : 1;
        $nowMysql = function_exists('current_time') ? current_time('mysql') : $nowTz->format('Y-m-d H:i:s');
        $upstreamBaseline = $this->computeUpstreamBaseline($studentId, $currentBp['assumptions']);

        $savedOk = $this->saveRawBlueprintState($studentId, [
            'blueprint_id'               => $currentBp['meta']['blueprint_id'],
            'version'                    => $newVersion,
            'status'                     => ($savedBp['status'] ?? '') === 'active' ? 'active' : 'draft',
            'last_reviewed_at'           => $nowMysql,
            'assumptions'                => $currentBp['assumptions'],
            'phase_plans'                => $this->stripDerivedFieldsFromPhasePlans($currentBp['phase_plans'] ?? []),
            'proposed_tasks_next_7_days' => $currentBp['proposed_tasks_next_7_days'],
            'published_info'             => $currentBp['published_info'],
            'revision_diff'              => $revisionDiff,
            'upstream_baseline'          => $upstreamBaseline,
        ]);
        if (!$savedOk) {
            throw new \RuntimeException('Unable to persist recalculated Blueprint draft due to a database error. Please retry.');
        }

        $reloadedBp = $this->buildBlueprint($studentId);

        return [
            'success'                   => true,
            'preview_only'              => false,
            'message'                   => 'Blueprint recalculated successfully into a new reviewable draft.',
            'version'                   => $newVersion,
            'revision_diff'             => $revisionDiff,
            'preserved_completed_tasks' => $preservedCompleted,
            'preserved_manual_tasks'    => $preservedManual,
            'blueprint'                 => $reloadedBp,
        ];
    }

    /**
     * Validated, Concurrency-Guarded Save for 90-Day Blueprint v1
     * - Serializes per-student writes under `cnm_blueprint_lock_{studentId}`
     * - Rejects stale `expected_version` with HTTP 409 (`conflict => true`) to prevent silent overwrites
     * - Sanitizes assumptions, editable 3-phase priorities, and milestone completion criteria
     * - Never trusts client-supplied milestone completion statuses (status is always evaluated server-side)
     */
    public function saveBlueprintValidated(int $studentId, array $payload, ?int $expectedVersion = null): array {
        global $wpdb;

        if (!empty($this->simulatedFailures['blueprint_write'])) {
            return [
                'success'   => false,
                'code'      => 503,
                'retryable' => true,
                'error'     => (string) $this->simulatedFailures['blueprint_write'],
                'message'   => (string) $this->simulatedFailures['blueprint_write'],
            ];
        }

        $lockName = "cnm_blueprint_lock_{$studentId}";
        $lockAcquired = false;
        if (isset($wpdb) && $wpdb instanceof \wpdb) {
            $got = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lockName, 5));
            if ((int) $got !== 1) {
                return [
                    'success'  => false,
                    'conflict' => true,
                    'busy'     => true,
                    'code'     => 409,
                    'error'    => 'Your Blueprint is currently saving another update. Please retry in a moment.',
                    'message'  => 'Your Blueprint is currently saving another update. Please retry in a moment.',
                ];
            }
            $lockAcquired = true;
        }

        try {
            $savedBp = $this->loadSavedBlueprintState($studentId, true) ?: [];
            $hasSaved = !empty($savedBp);
            $currentVersion = $hasSaved ? (int) ($savedBp['version'] ?? 1) : 0;

            if ($expectedVersion !== null && $expectedVersion !== $currentVersion) {
                return [
                    'success'         => false,
                    'conflict'        => true,
                    'code'            => 409,
                    'current_version' => $currentVersion,
                    'error'           => "Your Blueprint was updated in another tab or session (current v{$currentVersion}, expected v{$expectedVersion}). Reload the latest version so you do not overwrite recent changes.",
                    'message'         => "Your Blueprint was updated in another tab or session (current v{$currentVersion}, expected v{$expectedVersion}). Reload the latest version so you do not overwrite recent changes.",
                ];
            }

            $assumpIn = is_array($payload['assumptions'] ?? null) ? $payload['assumptions'] : $payload;
            $overrides = [];

            if (isset($assumpIn['target_exam'])) {
                $examVal = strtoupper(trim((string) $assumpIn['target_exam']));
                if (!in_array($examVal, ['JEE', 'NEET'], true)) {
                    return [
                        'success' => false,
                        'code'    => 400,
                        'error'   => 'Target exam must be JEE or NEET.',
                        'message' => 'Target exam must be JEE or NEET.',
                    ];
                }
                $overrides['target_exam'] = $examVal;
            }
            if (array_key_exists('goal_statement', $assumpIn)) {
                $overrides['goal_statement'] = mb_substr(trim(sanitize_text_field((string) $assumpIn['goal_statement'])), 0, 260);
            }
            if (isset($assumpIn['start_date'])) {
                $sd = trim((string) $assumpIn['start_date']);
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sd)) {
                    return [
                        'success' => false,
                        'code'    => 400,
                        'error'   => 'Invalid Blueprint start date format (expected YYYY-MM-DD).',
                        'message' => 'Invalid Blueprint start date format (expected YYYY-MM-DD).',
                    ];
                }
                $overrides['start_date'] = $sd;
            }
            if (array_key_exists('exam_date', $assumpIn)) {
                $edRaw = $assumpIn['exam_date'];
                $ed = ($edRaw !== null && trim((string) $edRaw) !== '') ? trim((string) $edRaw) : '';
                if ($ed !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $ed)) {
                    return [
                        'success' => false,
                        'code'    => 400,
                        'error'   => 'Invalid target exam date format (expected YYYY-MM-DD).',
                        'message' => 'Invalid target exam date format (expected YYYY-MM-DD).',
                    ];
                }
                $overrides['exam_date'] = $ed;
            }
            if (array_key_exists('next_review_date', $assumpIn)) {
                $nrd = trim((string) ($assumpIn['next_review_date'] ?? ''));
                if ($nrd !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nrd)) {
                    return [
                        'success' => false,
                        'code'    => 400,
                        'error'   => 'Invalid next review date format (expected YYYY-MM-DD).',
                        'message' => 'Invalid next review date format (expected YYYY-MM-DD).',
                    ];
                }
                $overrides['next_review_date'] = $nrd !== '' ? $nrd : null;
            }
            if (isset($assumpIn['timezone']) && is_string($assumpIn['timezone'])) {
                $overrides['timezone'] = trim($assumpIn['timezone']);
            }
            if (isset($assumpIn['target_score']) && is_numeric($assumpIn['target_score'])) {
                $overrides['target_score'] = (int) $assumpIn['target_score'];
            }
            if (isset($assumpIn['buffer_pct']) && is_numeric($assumpIn['buffer_pct'])) {
                $overrides['buffer_pct'] = max(0.0, min(50.0, (float) $assumpIn['buffer_pct']));
            }
            if (isset($assumpIn['weekly_availability_hours']) && (is_array($assumpIn['weekly_availability_hours']) || is_numeric($assumpIn['weekly_availability_hours']))) {
                $overrides['weekly_availability_hours'] = $assumpIn['weekly_availability_hours'];
            } elseif (isset($assumpIn['weekly_availability_total_hours']) && is_numeric($assumpIn['weekly_availability_total_hours'])) {
                $overrides['weekly_availability_total_hours'] = max(0.0, min(112.0, (float) $assumpIn['weekly_availability_total_hours']));
            }
            if (isset($assumpIn['unavailable_dates']) && is_array($assumpIn['unavailable_dates'])) {
                $overrides['unavailable_dates'] = $assumpIn['unavailable_dates'];
            }

            if (isset($payload['phase_plans']) && is_array($payload['phase_plans'])) {
                $overrides['phase_plans'] = $this->sanitizeSubmittedPhasePlans($payload['phase_plans']);
            }
            if (!empty($payload['reset_custom_phases'])) {
                $overrides['reset_custom_phases'] = true;
            }
            if (!empty($payload['regenerate_draft'])) {
                $overrides['regenerate_draft'] = true;
            } elseif (
                isset($overrides['weekly_availability_hours'])
                || isset($overrides['weekly_availability_total_hours'])
                || isset($overrides['start_date'])
                || isset($overrides['target_exam'])
            ) {
                $overrides['regenerate_draft'] = true;
            }

            try {
                $builtBp = $this->buildBlueprint($studentId, $overrides);
            } catch (Exception $ve) {
                return [
                    'success' => false,
                    'code'    => 400,
                    'error'   => $ve->getMessage(),
                    'message' => $ve->getMessage(),
                ];
            }

            $newVersion = $currentVersion + 1;
            $tz = $this->resolveStudentTimezone($studentId, $builtBp['assumptions'], []);
            $nowTz = new DateTimeImmutable('now', $tz);
            $nowMysql = function_exists('current_time') ? current_time('mysql') : $nowTz->format('Y-m-d H:i:s');
            $upstreamBaseline = $this->computeUpstreamBaseline($studentId, $builtBp['assumptions']);

            $toPersist = [
                'blueprint_id'               => $builtBp['meta']['blueprint_id'],
                'version'                    => $newVersion,
                'status'                     => ($savedBp['status'] ?? '') === 'active' ? 'active' : 'saved',
                'last_reviewed_at'           => $nowMysql,
                'assumptions'                => $builtBp['assumptions'],
                'phase_plans'                => $this->stripDerivedFieldsFromPhasePlans($builtBp['phase_plans'] ?? []),
                'proposed_tasks_next_7_days' => $builtBp['proposed_tasks_next_7_days'] ?? [],
                'published_info'             => $savedBp['published_info'] ?? ($builtBp['published_info'] ?? [
                    'published_at'           => null,
                    'published_through_date' => null,
                    'published_task_ids'     => [],
                ]),
                'revision_diff'              => $savedBp['revision_diff'] ?? null,
                'upstream_baseline'          => $upstreamBaseline,
            ];

            $savedOk = $this->saveRawBlueprintState($studentId, $toPersist);
            if (!$savedOk) {
                return [
                    'success'   => false,
                    'code'      => 503,
                    'retryable' => true,
                    'error'     => 'We could not save your Blueprint right now due to a database error. Your edits remain on screen — please retry.',
                    'message'   => 'We could not save your Blueprint right now due to a database error. Your edits remain on screen — please retry.',
                ];
            }

            $freshBp = $this->buildBlueprint($studentId);
            return [
                'success'   => true,
                'version'   => $newVersion,
                'message'   => 'Blueprint saved.',
                'blueprint' => $freshBp,
            ];
        } catch (Throwable $e) {
            return [
                'success'   => false,
                'code'      => 503,
                'retryable' => true,
                'error'     => 'Blueprint save failed: ' . $e->getMessage(),
                'message'   => 'Blueprint save failed: ' . $e->getMessage(),
            ];
        } finally {
            if ($lockAcquired && isset($wpdb) && $wpdb instanceof \wpdb) {
                $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lockName));
            }
        }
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
    public function loadSavedBlueprintState(int $studentId, bool $throwOnDbError = false): ?array {
        if (!empty($this->simulatedFailures['blueprint_state'])) {
            if ($throwOnDbError) {
                throw new \RuntimeException((string) $this->simulatedFailures['blueprint_state']);
            }
            return null;
        }
        try {
            $row = $this->runCheckedDbCall(function (\wpdb $db) use ($studentId) {
                return $db->get_row($db->prepare(
                    "SELECT id, data, updated_at FROM {$db->prefix}cnm_universal_tool_states
                     WHERE student_id = %d AND tool_type = 'blueprint' AND tool_key = 'default'",
                    $studentId
                ), ARRAY_A);
            }, 'Failed loading saved blueprint state');

            if ($row && !empty($row['data'])) {
                $decoded = json_decode($row['data'], true);
                if (!is_array($decoded)) {
                    if ($throwOnDbError) {
                        throw new \RuntimeException('Stored Blueprint record could not be decoded.');
                    }
                    return null;
                }
                if (empty($decoded['updated_at']) && !empty($row['updated_at'])) {
                    $decoded['updated_at'] = $row['updated_at'];
                }
                return $decoded;
            }
        } catch (Throwable $e) {
            if ($throwOnDbError) {
                throw $e;
            }
        }

        return null;
    }

    // =========================================================================
    // 90-DAY BLUEPRINT V1 AUTHORITATIVE READ-MODEL & SANITIZATION HELPERS
    // =========================================================================

    /**
     * Annotate proposed 7-day tasks with live Weekly Planner (`power_planner`) scheduling & completion status
     * without mutating any state.
     */
    protected function annotateProposedTasksWithPlannerStatus(int $studentId, array $tasks): array {
        $plannerByTaskId = [];
        $plannerBySemanticKey = [];
        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded['planner']) && is_array($pState->data_decoded['planner'])) {
                foreach ($pState->data_decoded['planner'] as $dateKey => $dayObj) {
                    foreach (($dayObj['blocks'] ?? []) as $blk) {
                        if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        $isDone = !empty($blk['is_completed']) || in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true);
                        $bpId = !empty($blk['blueprint_task_id']) ? trim((string) $blk['blueprint_task_id']) : null;
                        if (($bpId === null || $bpId === '') && !empty($blk['notes']) && preg_match('/\[Blueprint:\s*([^\]]+)\]/i', (string) $blk['notes'], $mBp)) {
                            $bpId = trim((string) $mBp[1]);
                        }
                        if ($bpId !== null && $bpId !== '') {
                            $plannerByTaskId[$bpId] = [
                                'block_id'     => (string) ($blk['id'] ?? ''),
                                'date'         => (string) $dateKey,
                                'is_completed' => $isDone,
                            ];
                        }
                        $isBp = (($blk['origin'] ?? '') === 'blueprint') || (($blk['source'] ?? '') === 'blueprint') || ($bpId !== null && $bpId !== '');
                        if ($isBp) {
                            $snapChap = (string) ($blk['blueprint_published_snapshot']['chapter'] ?? '');
                            $snapType = (string) ($blk['blueprint_published_snapshot']['task_type'] ?? ($blk['task_type'] ?? ''));
                            $snapSubj = self::resolveSubjectKey((string) ($blk['blueprint_published_snapshot']['subject'] ?? ($blk['subject'] ?? '')));
                            $semKey = $dateKey . '::' . $snapSubj . '::' . ChapterPriorityEngine::normalizeChapterName($snapChap !== '' ? $snapChap : (string) ($blk['chapter'] ?? '')) . '::' . strtolower(trim($snapType));
                            $plannerBySemanticKey[$semKey] = [
                                'block_id'     => (string) ($blk['id'] ?? ''),
                                'date'         => (string) $dateKey,
                                'is_completed' => $isDone,
                            ];
                        }
                    }
                }
            }
        } catch (Throwable $e) {}

        $out = [];
        foreach ($tasks as $t) {
            $tid = (string) ($t['task_id'] ?? '');
            $dKey = (string) ($t['planned_date'] ?? '');
            $subjKey = $t['subject_key'] ?? self::resolveSubjectKey((string) ($t['subject'] ?? ''));
            $semKey = $dKey . '::' . $subjKey . '::' . ChapterPriorityEngine::normalizeChapterName((string) ($t['chapter'] ?? '')) . '::' . strtolower(trim((string) ($t['task_type'] ?? '')));
            $match = ($tid !== '' && isset($plannerByTaskId[$tid]))
                ? $plannerByTaskId[$tid]
                : ($plannerBySemanticKey[$semKey] ?? null);

            $t['subject_key'] = $subjKey;
            $t['display_topic'] = $t['display_topic'] ?? self::cleanDisplayTopicName((string) ($t['chapter'] ?? ''));
            $t['formatted_date'] = $this->formatHumanDate($dKey, false, $this->timezone) ?? $dKey;
            $t['already_in_planner'] = ($match !== null);
            $t['planner_block_id'] = $match['block_id'] ?? null;
            $t['planner_is_completed'] = !empty($match['is_completed']);
            $out[] = $t;
        }
        return $out;
    }

    /**
     * Ensure edited priorities on the active phase are selectable in "Plan this week" alongside
     * capacity-bounded 7-day tasks, preserving deterministic `blueprint_task_id`s.
     */
    protected function mergeActivePhasePrioritiesIntoProposedTasks(
        int $studentId,
        array $phasePlans,
        array $proposedTasks,
        array $capacitySummary
    ): array {
        $activePhase = null;
        foreach ($phasePlans as $pp) {
            if (!empty($pp['is_current_phase'])) {
                $activePhase = $pp;
                break;
            }
        }
        if ($activePhase === null && !empty($phasePlans)) {
            $activePhase = $phasePlans[0];
        }
        if ($activePhase === null || empty($activePhase['priorities'])) {
            return $proposedTasks;
        }

        $existingNormChapters = [];
        $proposedMinutesByDate = [];
        foreach ($proposedTasks as $pt) {
            $existingNormChapters[ChapterPriorityEngine::normalizeChapterName((string) ($pt['chapter'] ?? ''))] = true;
            $dKey = (string) ($pt['planned_date'] ?? '');
            if ($dKey !== '') {
                $proposedMinutesByDate[$dKey] = ($proposedMinutesByDate[$dKey] ?? 0) + (int) ($pt['estimated_minutes'] ?? 60);
            }
        }

        $candidateDays = [];
        foreach (($capacitySummary['daily_ledger'] ?? []) as $day) {
            $dKey = (string) ($day['date'] ?? '');
            $remMin = (int) ($day['net_capacity_minutes'] ?? 0) - ($proposedMinutesByDate[$dKey] ?? 0);
            if ($remMin >= 60) {
                $day['_rem_min'] = $remMin;
                $candidateDays[] = $day;
            }
        }
        if (empty($candidateDays)) {
            return $proposedTasks;
        }

        $added = [];
        foreach ($activePhase['priorities'] as $idx => $prio) {
            $chapRaw = (string) ($prio['chapter'] ?? ($prio['display_topic'] ?? ''));
            $norm = ChapterPriorityEngine::normalizeChapterName($chapRaw);
            if ($norm === '' || isset($existingNormChapters[$norm])) {
                continue;
            }
            $pickedDayIdx = null;
            foreach ($candidateDays as $cIdx => $cDay) {
                if (($cDay['_rem_min'] ?? 0) >= 60) {
                    $pickedDayIdx = $cIdx;
                    break;
                }
            }
            if ($pickedDayIdx === null) {
                break;
            }
            $dayRow = $candidateDays[$pickedDayIdx];
            $candidateDays[$pickedDayIdx]['_rem_min'] -= 60;
            $dateKey = (string) $dayRow['date'];
            $taskType = $this->mapWorkLabelToTaskType((string) ($prio['recommended_work'] ?? ''));
            $taskId = 'bp_task_' . str_replace('-', '', $dateKey) . '_' . substr(md5($norm . '_' . strtolower($taskType) . '_prio' . $idx), 0, 10);

            $added[] = [
                'task_id'              => $taskId,
                'planned_date'         => $dateKey,
                'day_name'             => (string) ($dayRow['day_name'] ?? 'Monday'),
                'slot'                 => 'Morning',
                'subject'              => (string) ($prio['subject'] ?? 'Physics'),
                'subject_key'          => self::resolveSubjectKey((string) ($prio['subject'] ?? 'Physics')),
                'chapter'              => $chapRaw,
                'display_topic'        => self::cleanDisplayTopicName($chapRaw),
                'chapter_id'           => (string) ($prio['chapter_id'] ?? md5($chapRaw)),
                'grade'                => $prio['rating'] ?? null,
                'task_type'            => $taskType,
                'objective'            => (string) ($prio['recommended_work'] ?? 'Focused topic work') . ' — ' . self::cleanDisplayTopicName($chapRaw),
                'estimated_minutes'    => 60,
                'completion_criterion' => 'Complete focused study session and record outcome.',
                'priority_reason'      => (string) ($prio['reason'] ?? 'Selected current-phase priority.'),
                'origin'               => 'blueprint',
                'status'               => 'proposed',
                'is_selected'          => true,
            ];
            $existingNormChapters[$norm] = true;
        }

        if (empty($added)) {
            return $proposedTasks;
        }
        return $this->annotateProposedTasksWithPlannerStatus($studentId, array_merge($added, $proposedTasks));
    }

    protected function mapWorkLabelToTaskType(string $workLabel): string {
        $low = strtolower(trim($workLabel));
        if (str_contains($low, 'application') || str_contains($low, 'problem') || str_contains($low, 'practice')) {
            return 'Problem Solving';
        }
        if (str_contains($low, 'mock') || str_contains($low, 'reassess') || str_contains($low, 'diagnostic')) {
            return 'Mock Test';
        }
        if (str_contains($low, 'revis') || str_contains($low, 'maint')) {
            return 'Revision';
        }
        return 'Theory';
    }

    /**
     * Build Goal & Horizon Model (Section 2 & Section 4):
     * - Dynamic dates from chosen start_date and timezone (no hardcoded mockup dates)
     * - Visibly shortened plan when exam is sooner (never suggesting 90 days remain)
     * - Concluded/expired state when today > end_date
     */
    protected function buildGoalAndHorizonModel(
        array $assumptions,
        array $horizon,
        string $todayStr,
        DateTimeZone $tz,
        array $evidence,
        array $phasePlans
    ): array {
        $totalDays = (int) $horizon['total_days'];
        $isShortened = !empty($horizon['is_shortened']);
        $isConcluded = ($todayStr > $horizon['end_date']);
        $isFuture = ($todayStr < $horizon['start_date']);

        if ($isConcluded) {
            $heading = "Your {$totalDays}-day blueprint.";
            $subtitle = 'This planning window concluded on ' . ($this->formatHumanDate($horizon['end_date'], true, $tz) ?? $horizon['end_date']) . '. Update your start date to begin a new horizon.';
        } elseif ($isShortened) {
            $heading = "Your next {$totalDays} days.";
            $subtitle = "Shortened {$totalDays}-day horizon before your exam. Reviewed every week.";
        } else {
            $heading = 'Your next 90 days.';
            $subtitle = 'A realistic direction. Reviewed every week.';
        }

        $savedGoal = trim((string) ($assumptions['goal_statement'] ?? ''));
        $isCustomGoal = ($savedGoal !== '');
        if ($isCustomGoal) {
            $goalStatement = $savedGoal;
        } else {
            $activeSubjects = [];
            foreach (($phasePlans[0]['priorities'] ?? []) as $pr) {
                $s = trim((string) ($pr['subject'] ?? ''));
                if ($s !== '' && !in_array($s, $activeSubjects, true)) {
                    $activeSubjects[] = $s;
                }
            }
            $hasRatings = !empty($evidence['inputs']['chapter_grades']['has_records']);
            if ($hasRatings && count($activeSubjects) >= 2) {
                $goalStatement = 'Strengthen priority concepts and independent problem solving across '
                    . implode(' and ', array_slice($activeSubjects, 0, 2)) . '.';
            } elseif ($hasRatings && count($activeSubjects) === 1) {
                $goalStatement = "Strengthen priority concepts and independent problem solving in {$activeSubjects[0]}.";
            } else {
                $goalStatement = "Set your {$assumptions['target_exam']} starting point and weekly availability to build a realistic study direction.";
            }
        }

        $startHumanWithYear = $this->formatHumanDate($horizon['start_date'], true, $tz) ?? $horizon['start_date'];
        $endHumanWithYear = $this->formatHumanDate($horizon['end_date'], true, $tz) ?? $horizon['end_date'];
        $startHumanShort = $this->formatHumanDate($horizon['start_date'], false, $tz) ?? $horizon['start_date'];
        $endHumanShort = $this->formatHumanDate($horizon['end_date'], false, $tz) ?? $horizon['end_date'];

        $examDateStr = $assumptions['exam_date'] ?? null;
        $examDateHuman = $examDateStr ? $this->formatHumanDate($examDateStr, true, $tz) : null;

        return [
            'eyebrow'                => 'REFOCUS / 90-Day Blueprint',
            'heading'                => $heading,
            'subtitle'               => $subtitle,
            'goal_statement'         => $goalStatement,
            'goal_short_mobile'      => mb_strlen($goalStatement) > 54 ? (mb_substr($goalStatement, 0, 51) . '...') : $goalStatement,
            'is_custom_goal'         => $isCustomGoal,
            'target_exam'            => $assumptions['target_exam'],
            'exam_preparation_label' => "{$assumptions['target_exam']} preparation",
            'exam_date'              => $examDateStr,
            'exam_date_label'        => $examDateHuman ? "Target exam: {$examDateHuman}" : null,
            'start_date'             => $horizon['start_date'],
            'end_date'               => $horizon['end_date'],
            'date_range_label'       => "{$startHumanWithYear} – {$endHumanWithYear}",
            'date_range_short'       => "{$startHumanShort} – {$endHumanShort}",
            'total_days'             => $totalDays,
            'is_shortened'           => $isShortened,
            'shortened_reason'       => $horizon['shortened_reason'],
            'is_concluded'           => $isConcluded,
            'is_future'              => $isFuture,
            'roadmap_heading'        => 'Your roadmap',
            'roadmap_mobile_label'   => $isShortened ? "Full {$totalDays}-day roadmap" : 'Full 90-day roadmap',
            'roadmap_note'           => 'Flexible phases: revision and practice continue throughout.',
        ];
    }

    /**
     * Evaluate Plan Status (`setup_needed` | `provisional` | `established` | `concluded`)
     * with honest, actionable explanations for missing ratings or missing availability.
     */
    protected function evaluatePlanStatus(
        bool $isSavedBlueprint,
        array $assumptions,
        array $horizon,
        array $evidence,
        array $progress,
        string $todayStr
    ): array {
        $cg = $evidence['inputs']['chapter_grades'] ?? [];
        $cov = $cg['coverage_counts'] ?? [];
        $fullyRated = (int) ($cov['fully_rated'] ?? 0);
        $partiallyRated = (int) ($cov['partially_rated'] ?? 0);
        $totalRated = (int) ($cg['total_rated'] ?? ($fullyRated + $partiallyRated));
        $unassessed = (int) ($cg['unassessed_count'] ?? 0);
        $totalSyllabus = (int) ($cg['total_syllabus_chapters'] ?? ($totalRated + $unassessed));
        $hasExplicitAvailability = !empty($assumptions['has_explicit_availability']);
        $isConcluded = ($todayStr > $horizon['end_date']);
        $rankSnapshotUrl = function_exists('site_url') ? site_url('/dashboard/refocus/rank-snapshot') : '/dashboard/refocus/rank-snapshot';

        $missingRatings = ($totalRated === 0);
        $partialRatings = ($totalRated > 0 && ($unassessed > 0 || $partiallyRated > 0));
        $missingAvailability = !$hasExplicitAvailability;

        $actions = [];
        if ($missingRatings) {
            $actions[] = [
                'key'   => 'start_assessment',
                'label' => 'Start topic assessment →',
                'kind'  => 'link',
                'url'   => $rankSnapshotUrl,
            ];
        } elseif ($partialRatings) {
            $actions[] = [
                'key'   => 'continue_assessment',
                'label' => 'Continue assessment →',
                'kind'  => 'link',
                'url'   => $rankSnapshotUrl,
            ];
        }
        if ($missingAvailability) {
            $actions[] = [
                'key'   => 'set_availability',
                'label' => 'Set weekly hours →',
                'kind'  => 'modal',
                'modal' => 'adjust_blueprint',
            ];
        }

        if ($isConcluded) {
            return [
                'state'                => 'concluded',
                'label'                => 'Concluded horizon',
                'pill_text'            => 'Blueprint window ended · Start new dates →',
                'pill_action_kind'     => 'modal',
                'pill_action_target'   => 'adjust_blueprint',
                'explanation'          => 'Your scheduled Blueprint dates have elapsed. Elapsed calendar days do not automatically complete milestones — review outcomes and set a new start date.',
                'missing_ratings'      => $missingRatings,
                'partial_ratings'      => $partialRatings,
                'missing_availability' => $missingAvailability,
                'assessed_count'       => $totalRated,
                'partially_rated_count'=> $partiallyRated,
                'unassessed_count'     => $unassessed,
                'total_syllabus_count' => $totalSyllabus,
                'actions'              => array_merge([[
                    'key'   => 'update_horizon',
                    'label' => 'Update start & exam dates →',
                    'kind'  => 'modal',
                    'modal' => 'adjust_blueprint',
                ]], $actions),
            ];
        }

        if ($missingRatings && $missingAvailability) {
            return [
                'state'                => 'setup_needed',
                'label'                => 'Provisional setup',
                'pill_text'            => 'Setup needed · Assess topics & set hours →',
                'pill_action_kind'     => 'link',
                'pill_action_target'   => $rankSnapshotUrl,
                'explanation'          => 'No topic ratings or weekly study hours are saved yet. Rate a few topics in Rank Snapshot and set your weekly availability to generate a tailored provisional draft.',
                'missing_ratings'      => true,
                'partial_ratings'      => false,
                'missing_availability' => true,
                'assessed_count'       => 0,
                'partially_rated_count'=> 0,
                'unassessed_count'     => $unassessed,
                'total_syllabus_count' => $totalSyllabus,
                'actions'              => $actions,
            ];
        }

        if ($missingRatings || $partialRatings || $missingAvailability || !$isSavedBlueprint) {
            if ($missingRatings) {
                $pillText = 'No topic ratings · Start assessment →';
                $pillKind = 'link';
                $pillTarget = $rankSnapshotUrl;
                $explanation = 'Provisional plan: weekly hours are saved, but no topics are rated yet. Starter priorities are diagnostic until you rate topics in Rank Snapshot.';
            } elseif ($partialRatings) {
                $pillText = 'Assessment incomplete · Continue assessment →';
                $pillKind = 'link';
                $pillTarget = $rankSnapshotUrl;
                $partNote = $partiallyRated > 0 ? " ({$partiallyRated} partly rated)" : '';
                $availTail = $missingAvailability ? ' Set your weekly study hours to confirm capacity.' : '';
                $explanation = "Suggested priorities cover {$totalRated} assessed " . ($totalRated === 1 ? 'topic' : 'topics') . "{$partNote}. {$unassessed} unrated " . ($unassessed === 1 ? 'topic remains' : 'topics remain') . " unassessed.{$availTail}";
            } elseif ($missingAvailability) {
                $pillText = 'Availability needed · Set weekly hours →';
                $pillKind = 'modal';
                $pillTarget = 'adjust_blueprint';
                $explanation = 'Provisional plan: topic ratings are recorded, but your realistic weekly study hours are not saved yet.';
            } else {
                $pillText = 'Provisional draft · Save blueprint →';
                $pillKind = 'action';
                $pillTarget = 'save_blueprint';
                $explanation = 'Unsaved provisional draft generated from your ratings and weekly availability. Save your Blueprint to establish this direction.';
            }

            return [
                'state'                => 'provisional',
                'label'                => 'Provisional',
                'pill_text'            => $pillText,
                'pill_action_kind'     => $pillKind,
                'pill_action_target'   => $pillTarget,
                'explanation'          => $explanation,
                'missing_ratings'      => $missingRatings,
                'partial_ratings'      => $partialRatings,
                'missing_availability' => $missingAvailability,
                'assessed_count'       => $totalRated,
                'partially_rated_count'=> $partiallyRated,
                'unassessed_count'     => $unassessed,
                'total_syllabus_count' => $totalSyllabus,
                'actions'              => $actions,
            ];
        }

        $hrsFormatted = rtrim(rtrim(number_format((float) $assumptions['weekly_availability_total_hours'], 1), '0'), '.');
        return [
            'state'                => 'established',
            'label'                => 'Established',
            'pill_text'            => 'Established blueprint',
            'pill_action_kind'     => null,
            'pill_action_target'   => null,
            'explanation'          => "Established from {$totalRated} assessed topics and {$hrsFormatted}h/week saved study availability.",
            'missing_ratings'      => false,
            'partial_ratings'      => false,
            'missing_availability' => false,
            'assessed_count'       => $totalRated,
            'partially_rated_count'=> 0,
            'unassessed_count'     => 0,
            'total_syllabus_count' => $totalSyllabus,
            'actions'              => [],
        ];
    }

    /**
     * Build Review Date & Reassessment Schedule (`Reviewed ... · Next review ...`)
     */
    protected function buildReviewSchedule(
        ?array $savedBlueprintState,
        array $assumptions,
        array $horizon,
        string $todayStr,
        DateTimeZone $tz,
        bool $isParentViewer
    ): array {
        $lastSavedRaw = $savedBlueprintState['last_reviewed_at'] ?? ($savedBlueprintState['updated_at'] ?? null);
        $lastReviewedDate = null;
        if (is_string($lastSavedRaw) && preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($lastSavedRaw), $m)) {
            $lastReviewedDate = $m[1];
        }
        $lastReviewedShort = $lastReviewedDate ? $this->formatHumanDate($lastReviewedDate, false, $tz) : null;

        $explicitNextReview = $assumptions['next_review_date'] ?? null;
        if ($explicitNextReview && preg_match('/^\d{4}-\d{2}-\d{2}$/', $explicitNextReview)) {
            $nextReviewDate = $explicitNextReview;
        } else {
            $anchor = $lastReviewedDate ?: max($todayStr, $horizon['start_date']);
            $anchorObj = new DateTimeImmutable($anchor, $tz);
            $candObj = $anchorObj->modify('+7 days');
            $endObj = new DateTimeImmutable($horizon['end_date'], $tz);
            if ($candObj > $endObj && $endObj >= new DateTimeImmutable($todayStr, $tz)) {
                $candObj = $endObj;
            }
            $nextReviewDate = $candObj->format('Y-m-d');
        }
        $nextReviewShort = $this->formatHumanDate($nextReviewDate, false, $tz) ?? $nextReviewDate;

        $summaryLine = $lastReviewedShort
            ? "Reviewed {$lastReviewedShort} · Next review {$nextReviewShort}"
            : "Unsaved draft · First review {$nextReviewShort}";

        return [
            'last_reviewed_date'  => $lastReviewedDate,
            'last_reviewed_label' => $lastReviewedShort ? "Reviewed {$lastReviewedShort}" : 'Not saved yet',
            'next_review_date'    => $nextReviewDate,
            'next_review_label'   => "Next review {$nextReviewShort}",
            'summary_line'        => $summaryLine,
            'weekly_review_url'   => (!$isParentViewer && function_exists('site_url'))
                ? site_url('/dashboard/refocus/weekly-review')
                : null,
        ];
    }

    /**
     * Load real authored lessons, prerequisites, live teaching schedule, planner blocks,
     * and independent reassessment vs assisted practice records in bulk (zero N+1 queries, zero fabrication).
     */
    protected function loadRealLessonPrerequisiteAndReassessmentContext(int $studentId, string $todayStr): array {
        global $wpdb;

        $ctx = [
            'subject_key_by_id'              => [],
            'topics_by_id'                   => [],
            'topics_by_norm'                 => [],
            'topics_by_subj_norm'            => [],
            'topics_by_key'                  => [],
            'subtopics_list'                 => [],
            'subtopics_by_id'                => [],
            'master_chapters'                => [],
            'lessons_by_topic_id'            => [],
            'lessons_by_norm_title'          => [],
            'lessons_by_id'                  => [],
            'downstream_by_concept'          => [],
            'live_by_norm_topic'             => [],
            'checkpoints_by_id'              => [],
            'question_tags_by_id'            => [],
            'questions_by_checkpoint'        => [],
            'questions_by_sub_topic'         => [],
            'reassess_by_lesson_id'          => [],
            'reassess_by_checkpoint_id'      => [],
            'reassess_by_question_id'        => [],
            'attempts_by_lesson_id'          => [],
            'attempts_list_by_lesson_id'     => [],
            'attempts_list_by_checkpoint_id' => [],
            'all_attempts'                   => [],
            'has_pub_chk_by_lesson'          => [],
            'completed_lessons_by_id'        => [],
            'planner_by_norm_chap'           => [],
            'planner_revision'               => 0,
            'planner_blocks'                 => [],
            'practice_evidence_unavailable'  => false,
            'practice_evidence_error'        => null,
        ];

        // Build canonical syllabus chapter index from ChapterPriorityEngine (existing authoritative catalog)
        foreach (ChapterPriorityEngine::getMasterChaptersList() as $cls => $subjMap) {
            foreach ($subjMap as $subjName => $chapList) {
                $sKey = self::resolveSubjectKey((string) $subjName);
                foreach ($chapList as $cName) {
                    $cId = md5("{$cls}_{$subjName}_{$cName}");
                    $cNorm = ChapterPriorityEngine::normalizeChapterName((string) $cName);
                    $cleanDisp = self::cleanDisplayTopicName((string) $cName);
                    $wordPhrase = trim((string) preg_replace('/[^a-z0-9]+/i', ' ', strtolower($cleanDisp)));
                    $phrases = $wordPhrase !== '' ? [$wordPhrase] : [];
                    foreach (preg_split('/\s+(?:and|&)\s+|,\s*/i', strtolower($cleanDisp)) ?: [] as $seg) {
                        $segPhrase = trim((string) preg_replace('/[^a-z0-9]+/i', ' ', $seg));
                        if (strlen($segPhrase) >= 8 && !in_array($segPhrase, ['basic mathematics', 'everyday life', 'principles and processes', 'its applications'], true)) {
                            $phrases[] = $segPhrase;
                        }
                    }
                    $ctx['master_chapters'][] = [
                        'chapter_id'  => $cId,
                        'subject'     => (string) $subjName,
                        'subject_key' => $sKey,
                        'chapter'     => (string) $cName,
                        'chap_norm'   => $cNorm,
                        'phrases'     => array_values(array_unique($phrases)),
                    ];
                }
            }
        }

        if (!isset($wpdb) || !($wpdb instanceof \wpdb) || $studentId <= 0) {
            return $ctx;
        }

        $isFixtureStudent = function_exists('get_user_meta') && !empty(get_user_meta($studentId, 'cnm_is_test_fixture', true));
        $entRepo = function_exists('cnm_app') ? (cnm_app(EntitlementRepository::class) ?: new EntitlementRepository()) : new EntitlementRepository();
        $entCache = [
            'reconnect' => $entRepo->hasAccess($studentId, 'reconnect'),
            'reinforce' => $entRepo->hasAccess($studentId, 'reinforce'),
            'refocus'   => $entRepo->hasAccess($studentId, 'refocus'),
        ];

        $prevSuppress = $wpdb->suppress_errors(true);
        try {
            // 1. Academic taxonomy (subjects, topics, subtopics) via CourseRepository::getAllAcademicTaxonomy
            $topicsTable = $wpdb->prefix . 'cnm_academic_topics';
            $subjectsTable = $wpdb->prefix . 'cnm_academic_subjects';
            $hasTopicsTable = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $topicsTable));
            $hasSubjectsTable = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $subjectsTable));
            if ($hasTopicsTable && $hasSubjectsTable) {
                $courseRepo = function_exists('cnm_app')
                    ? (cnm_app(CourseRepository::class) ?: new CourseRepository($entRepo, $wpdb))
                    : new CourseRepository($entRepo, $wpdb);
                $taxonomy = $courseRepo->getAllAcademicTaxonomy($isFixtureStudent);
                foreach (($taxonomy['subjects'] ?? []) as $sr) {
                    $sid = (int) ($sr['subject_id'] ?? 0);
                    if ($sid > 0) {
                        $ctx['subject_key_by_id'][$sid] = self::resolveSubjectKey((string) ($sr['subject_name'] ?? ''));
                    }
                }
                foreach (($taxonomy['topics'] ?? []) as $r) {
                    $tid = (int) ($r['topic_id'] ?? 0);
                    if ($tid <= 0) {
                        continue;
                    }
                    $sid = (int) ($r['subject_id'] ?? 0);
                    $tSubjKey = $ctx['subject_key_by_id'][$sid] ?? 'general';
                    $tName = (string) ($r['topic_name'] ?? '');
                    $norm = ChapterPriorityEngine::normalizeChapterName($tName);
                    $cKey = !empty($r['chapter_key']) ? (string) $r['chapter_key'] : '';
                    $cleanDisp = self::cleanDisplayTopicName($tName);
                    $wordPhrase = trim((string) preg_replace('/[^a-z0-9]+/i', ' ', strtolower($cleanDisp)));

                    $ctx['topics_by_id'][$tid] = [
                        'topic_id'    => $tid,
                        'subject_id'  => $sid,
                        'subject_key' => $tSubjKey,
                        'topic_name'  => $tName,
                        'chap_norm'   => $norm,
                        'chapter_key' => $cKey,
                        'phrase'      => $wordPhrase,
                    ];
                    if ($norm !== '') {
                        $ctx['topics_by_norm'][$norm] = $tid;
                        if ($tSubjKey !== 'general') {
                            $ctx['topics_by_subj_norm'][$tSubjKey . '::' . $norm] = $tid;
                        }
                    }
                    if ($cKey !== '') {
                        $ctx['topics_by_key'][$cKey] = $tid;
                    }
                }
                foreach (($taxonomy['subtopics'] ?? []) as $stRow) {
                    $tid = (int) ($stRow['topic_id'] ?? 0);
                    if ($tid <= 0 || !isset($ctx['topics_by_id'][$tid])) {
                        continue;
                    }
                    $stId = (int) ($stRow['sub_topic_id'] ?? 0);
                    $stName = trim((string) ($stRow['sub_topic_name'] ?? ''));
                    $parentTopic = $ctx['topics_by_id'][$tid];
                    $parentChapId = $parentTopic['chapter_key'] !== '' ? $parentTopic['chapter_key'] : md5($parentTopic['topic_name']);
                    if ($stId > 0) {
                        $ctx['subtopics_by_id'][$stId] = [
                            'sub_topic_id'   => $stId,
                            'sub_topic_name' => $stName,
                            'topic_id'       => $tid,
                            'subject_key'    => $parentTopic['subject_key'],
                            'chapter_id'     => $parentChapId,
                            'chapter'        => $parentTopic['topic_name'],
                            'chap_norm'      => $parentTopic['chap_norm'],
                        ];
                    }
                    $stPhrase = trim((string) preg_replace('/[^a-z0-9]+/i', ' ', strtolower($stName)));
                    if (strlen($stPhrase) < 4) {
                        continue;
                    }
                    $ctx['subtopics_list'][] = [
                        'sub_topic_id'   => $stId,
                        'topic_id'       => $tid,
                        'subject_key'    => $parentTopic['subject_key'],
                        'chapter_id'     => $parentChapId,
                        'chapter'        => $parentTopic['topic_name'],
                        'chap_norm'      => $parentTopic['chap_norm'],
                        'phrase'         => $stPhrase,
                    ];
                }
            }

            // 2. Published courses & lessons (RECONNECT / REINFORCE) + completed lecture progress
            $coursesTable = $wpdb->prefix . 'cnm_courses';
            $lessonsTable = $wpdb->prefix . 'cnm_course_lessons';
            if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $coursesTable))
                && (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lessonsTable))) {
                $fixtureFilter = $isFixtureStudent ? '' : 'AND COALESCE(c.is_test_fixture, 0) = 0';
                $lessonRows = $wpdb->get_results(
                    "SELECT l.id, l.course_id, l.title, l.slug, c.product_code, c.title AS course_title
                     FROM {$lessonsTable} l
                     INNER JOIN {$coursesTable} c ON c.id = l.course_id
                     WHERE c.status = 'published'
                       AND l.status = 'published'
                       AND LOWER(c.product_code) IN ('reconnect', 'reinforce')
                       {$fixtureFilter}
                     ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC",
                    ARRAY_A
                ) ?: [];

                $lessonMetaMap = \CNM\Dashboard\Database\EntityMetaRepository::getMany(
                    'lesson',
                    array_map(static fn(array $lr): int => (int) ($lr['id'] ?? 0), $lessonRows)
                );

                foreach ($lessonRows as $lr) {
                    $lid = (int) $lr['id'];
                    $prod = strtolower(trim((string) ($lr['product_code'] ?? '')));
                    $meta = $lessonMetaMap[$lid] ?? [];
                    if (!is_array($meta)) {
                        $meta = [];
                    }
                    $topicId = !empty($meta['topic_id']) ? (int) $meta['topic_id'] : null;
                    $metaSubjectId = !empty($meta['subject_id']) ? (int) $meta['subject_id'] : null;
                    $lessonSubjectKey = 'general';
                    if ($metaSubjectId && isset($ctx['subject_key_by_id'][$metaSubjectId])) {
                        $lessonSubjectKey = $ctx['subject_key_by_id'][$metaSubjectId];
                    } elseif ($topicId && isset($ctx['topics_by_id'][$topicId])) {
                        $lessonSubjectKey = $ctx['topics_by_id'][$topicId]['subject_key'];
                    } elseif (!empty($meta['subject'])) {
                        $lessonSubjectKey = self::resolveSubjectKey((string) $meta['subject']);
                    }
                    $linkedConceptId = !empty($meta['linked_concept_lesson_id']) ? (int) $meta['linked_concept_lesson_id'] : null;
                    $linkedPracticeId = !empty($meta['linked_practice_lesson_id']) ? (int) $meta['linked_practice_lesson_id'] : null;
                    $isEntitled = !empty($entCache[$prod]);

                    $entry = [
                        'id'                        => $lid,
                        'title'                     => (string) $lr['title'],
                        'product_code'              => $prod,
                        'is_entitled'               => $isEntitled,
                        'topic_id'                  => $topicId,
                        'subject_key'               => $lessonSubjectKey,
                        'linked_concept_lesson_id'  => $linkedConceptId,
                        'linked_practice_lesson_id' => $linkedPracticeId,
                    ];
                    $ctx['lessons_by_id'][$lid] = $entry;
                    if ($topicId) {
                        $ctx['lessons_by_topic_id'][$topicId][] = $entry;
                    }
                    $normTitle = ChapterPriorityEngine::normalizeChapterName((string) $lr['title']);
                    if ($normTitle !== '') {
                        $ctx['lessons_by_norm_title'][$normTitle][] = $entry;
                    }
                    if ($linkedConceptId) {
                        $ctx['downstream_by_concept'][$linkedConceptId][] = $entry;
                    }
                }
            }

            $lectTable = $wpdb->prefix . 'cnm_lecture_progress';
            if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $lectTable))) {
                $doneLessons = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT lesson_id FROM {$lectTable} WHERE student_id = %d AND is_completed = 1",
                    $studentId
                )) ?: [];
                foreach ($doneLessons as $dlid) {
                    $dlidInt = (int) $dlid;
                    if ($dlidInt > 0) {
                        $ctx['completed_lessons_by_id'][$dlidInt] = true;
                    }
                }
            }

            // 3. Published checkpoints, question taxonomy tags, completed checkpoint attempts, practice events & reassessments
            // Delegates practice-event provenance to PracticeLoopRepository (never maintaining a separate unchecked query).
            // Any actual practice-event or question-tag query failure produces unavailable evidence and NEVER independent verification.
            $chkTable = $wpdb->prefix . 'cnm_checkpoints';
            $qTable   = $wpdb->prefix . 'cnm_checkpoint_questions';
            $attTable = $wpdb->prefix . 'cnm_checkpoint_attempts';
            $evtTable = $wpdb->prefix . 'cnm_practice_events';
            $reaTable = $wpdb->prefix . 'cnm_practice_reassessments';

            if (!empty($ctx['lessons_by_id'])) {
                $lessonIds = array_keys($ctx['lessons_by_id']);
                $inPlaceholders = implode(',', array_map('intval', $lessonIds));

                if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $chkTable))) {
                    $pubChks = $wpdb->get_results(
                        "SELECT id, lesson_id, passing_percentage FROM {$chkTable}
                         WHERE lesson_id IN ({$inPlaceholders}) AND status = 'published'",
                        ARRAY_A
                    ) ?: [];
                    foreach ($pubChks as $pc) {
                        $pcId = (int) $pc['id'];
                        $pcLessonId = (int) $pc['lesson_id'];
                        $pcSubjKey = $ctx['lessons_by_id'][$pcLessonId]['subject_key'] ?? 'general';
                        $chkInfo = [
                            'checkpoint_id'      => $pcId,
                            'lesson_id'          => $pcLessonId,
                            'subject_key'        => $pcSubjKey,
                            'passing_percentage' => (float) ($pc['passing_percentage'] ?? 75.0),
                        ];
                        $ctx['has_pub_chk_by_lesson'][$pcLessonId][] = $chkInfo;
                        $ctx['checkpoints_by_id'][$pcId] = $chkInfo;
                    }
                }
            }

            if (!empty($this->simulatedFailures['practice_events'])) {
                $ctx['practice_evidence_unavailable'] = true;
                $ctx['practice_evidence_error'] = (string) $this->simulatedFailures['practice_events'];
            } else {
                try {
                    $practiceRepo = function_exists('cnm_app')
                        ? (cnm_app(PracticeLoopRepository::class) ?: new PracticeLoopRepository($wpdb))
                        : new PracticeLoopRepository($wpdb);
                    $queriedPracticeEvents = false;

                    $hasEventsTable = (bool) $this->runCheckedDbCall(function (\wpdb $db) use ($evtTable) {
                        return $db->get_var($db->prepare('SHOW TABLES LIKE %s', $evtTable));
                    }, 'Failed checking practice events table');

                    $hasQTable = (bool) $this->runCheckedDbCall(function (\wpdb $db) use ($qTable) {
                        return $db->get_var($db->prepare('SHOW TABLES LIKE %s', $qTable));
                    }, 'Failed checking checkpoint questions table');

                    if (!empty($ctx['lessons_by_id'])) {
                        $lessonIds = array_keys($ctx['lessons_by_id']);
                        $inPlaceholders = implode(',', array_map('intval', $lessonIds));

                        $hasAttTable = (bool) $this->runCheckedDbCall(function (\wpdb $db) use ($attTable) {
                            return $db->get_var($db->prepare('SHOW TABLES LIKE %s', $attTable));
                        }, 'Failed checking checkpoint attempts table');

                        $attempts = [];
                        if ($hasAttTable) {
                            $attempts = $this->runCheckedDbCall(function (\wpdb $db) use ($attTable, $studentId, $inPlaceholders) {
                                return $db->get_results($db->prepare(
                                    "SELECT id, checkpoint_id, lesson_id, attempt_number, total_questions, correct_count, score_percentage, snapshot_data, detailed_results
                                     FROM {$attTable}
                                     WHERE student_id = %d AND lesson_id IN ({$inPlaceholders}) AND status = 'completed'
                                     ORDER BY id DESC",
                                    $studentId
                                ), ARRAY_A);
                            }, 'Failed querying completed checkpoint attempts') ?: [];

                            if (!empty($attempts) && !$hasEventsTable) {
                                throw new \RuntimeException('Practice events provenance table is unavailable.');
                            }
                        }

                        // Preload authoritative question taxonomy tags (`sub_topic_id`, `topic_id`, `subject_id`) across published & attempted checkpoints
                        $allRelevantChkIds = array_keys($ctx['checkpoints_by_id']);
                        foreach ($attempts as $attRow) {
                            $aChkId = (int) ($attRow['checkpoint_id'] ?? 0);
                            if ($aChkId > 0) {
                                $allRelevantChkIds[] = $aChkId;
                            }
                        }
                        $allRelevantChkIds = array_values(array_unique(array_filter(array_map('intval', $allRelevantChkIds))));

                        if ($hasQTable && !empty($allRelevantChkIds)) {
                            $chkPlaceholders = implode(',', $allRelevantChkIds);
                            $qTagRows = $this->runCheckedDbCall(function (\wpdb $db) use ($qTable, $chkPlaceholders) {
                                return $db->get_results(
                                    "SELECT id, checkpoint_id, subject_id, topic_id, sub_topic_id
                                     FROM {$qTable}
                                     WHERE checkpoint_id IN ({$chkPlaceholders})",
                                    ARRAY_A
                                );
                            }, 'Failed querying checkpoint question taxonomy tags') ?: [];

                            foreach ($qTagRows as $qtr) {
                                $qidInt = (int) ($qtr['id'] ?? 0);
                                $qChkInt = (int) ($qtr['checkpoint_id'] ?? 0);
                                if ($qidInt <= 0 || $qChkInt <= 0) {
                                    continue;
                                }
                                $qSubjId = !empty($qtr['subject_id']) ? (int) $qtr['subject_id'] : null;
                                $qTopicId = !empty($qtr['topic_id']) ? (int) $qtr['topic_id'] : null;
                                $qSubTopicId = !empty($qtr['sub_topic_id']) ? (int) $qtr['sub_topic_id'] : null;
                                $qSubjKey = ($qSubjId && isset($ctx['subject_key_by_id'][$qSubjId]))
                                    ? $ctx['subject_key_by_id'][$qSubjId]
                                    : (($qSubTopicId && isset($ctx['subtopics_by_id'][$qSubTopicId]))
                                        ? $ctx['subtopics_by_id'][$qSubTopicId]['subject_key']
                                        : ($ctx['checkpoints_by_id'][$qChkInt]['subject_key'] ?? 'general'));

                                $tagMeta = [
                                    'question_id'   => $qidInt,
                                    'checkpoint_id' => $qChkInt,
                                    'subject_id'    => $qSubjId,
                                    'subject_key'   => $qSubjKey,
                                    'topic_id'      => $qTopicId,
                                    'sub_topic_id'  => $qSubTopicId,
                                ];
                                $ctx['question_tags_by_id'][$qidInt] = $tagMeta;
                                $ctx['questions_by_checkpoint'][$qChkInt][$qidInt] = $tagMeta;
                                if ($qSubTopicId !== null && $qSubTopicId > 0) {
                                    $ctx['questions_by_sub_topic'][$qSubTopicId][$qidInt] = $tagMeta;
                                }
                            }
                        }

                        if ($hasAttTable && !empty($attempts)) {
                            foreach ($attempts as $att) {
                                $lid = (int) $att['lesson_id'];
                                $attId = (int) ($att['id'] ?? 0);
                                $chkId = (int) $att['checkpoint_id'];
                                $attNum = (int) $att['attempt_number'];
                                $detailed = !empty($att['detailed_results']) ? json_decode((string) $att['detailed_results'], true) : [];
                                if (!is_array($detailed)) {
                                    $detailed = [];
                                }

                                $snapDecoded = !empty($att['snapshot_data']) ? json_decode((string) $att['snapshot_data'], true) : [];
                                $snapQuestions = is_array($snapDecoded['questions'] ?? null) ? $snapDecoded['questions'] : [];
                                $snapTagsByQid = [];
                                $snapSubTopicCounts = [];
                                $snapQuestionIds = [];
                                foreach ($snapQuestions as $sq) {
                                    if (!is_array($sq)) {
                                        continue;
                                    }
                                    $sqId = (int) ($sq['id'] ?? ($sq['question_id'] ?? 0));
                                    if ($sqId <= 0) {
                                        continue;
                                    }
                                    $snapQuestionIds[$sqId] = true;
                                    $liveFallback = $ctx['question_tags_by_id'][$sqId] ?? [];
                                    $sqSubId = !empty($sq['sub_topic_id'])
                                        ? (int) $sq['sub_topic_id']
                                        : (!empty($liveFallback['sub_topic_id']) ? (int) $liveFallback['sub_topic_id'] : null);
                                    $sqTopId = !empty($sq['topic_id'])
                                        ? (int) $sq['topic_id']
                                        : (!empty($liveFallback['topic_id']) ? (int) $liveFallback['topic_id'] : null);
                                    $sqSubjId = !empty($sq['subject_id'])
                                        ? (int) $sq['subject_id']
                                        : (!empty($liveFallback['subject_id']) ? (int) $liveFallback['subject_id'] : null);
                                    $snapTagsByQid[$sqId] = [
                                        'sub_topic_id' => $sqSubId,
                                        'topic_id'     => $sqTopId,
                                        'subject_id'   => $sqSubjId,
                                    ];
                                    if ($sqSubId !== null && $sqSubId > 0) {
                                        $snapSubTopicCounts[$sqSubId] = ($snapSubTopicCounts[$sqSubId] ?? 0) + 1;
                                    }
                                }

                                // Authoritative checked query & mode derivation via PracticeLoopRepository::buildSummary()
                                $summary = $practiceRepo->buildSummary($studentId, $chkId, $attNum, $detailed);
                                $queriedPracticeEvents = true;

                                $enrichedQuestions = [];
                                foreach (($summary['questions'] ?? []) as $pq) {
                                    $qid = (int) ($pq['question_id'] ?? 0);
                                    if ($qid <= 0) {
                                        continue;
                                    }
                                    $snapTag = $snapTagsByQid[$qid] ?? [];
                                    $liveTag = $ctx['question_tags_by_id'][$qid] ?? [];
                                    $qSubTopicId = !empty($snapTag['sub_topic_id'])
                                        ? (int) $snapTag['sub_topic_id']
                                        : (!empty($liveTag['sub_topic_id']) ? (int) $liveTag['sub_topic_id'] : null);
                                    $qTopicId = !empty($snapTag['topic_id'])
                                        ? (int) $snapTag['topic_id']
                                        : (!empty($liveTag['topic_id']) ? (int) $liveTag['topic_id'] : null);
                                    $qSubjId = !empty($snapTag['subject_id'])
                                        ? (int) $snapTag['subject_id']
                                        : (!empty($liveTag['subject_id']) ? (int) $liveTag['subject_id'] : null);
                                    $qSubjKey = ($qSubjId && isset($ctx['subject_key_by_id'][$qSubjId]))
                                        ? $ctx['subject_key_by_id'][$qSubjId]
                                        : (($qSubTopicId && isset($ctx['subtopics_by_id'][$qSubTopicId]))
                                            ? $ctx['subtopics_by_id'][$qSubTopicId]['subject_key']
                                            : ($ctx['lessons_by_id'][$lid]['subject_key'] ?? 'general'));

                                    $enrichedQuestions[$qid] = array_merge($pq, [
                                        'sub_topic_id' => $qSubTopicId,
                                        'topic_id'     => $qTopicId,
                                        'subject_key'  => $qSubjKey,
                                    ]);
                                }

                                if ((int) ($summary['total_questions'] ?? 0) > 0) {
                                    $totalQ = (int) $summary['total_questions'];
                                    $indepCorrect = (int) ($summary['independently_solved'] ?? 0);
                                    $counts = is_array($summary['counts'] ?? null) ? $summary['counts'] : [];
                                    $assistedCorrect = (int) (($counts['assisted_correct'] ?? 0) + ($counts['solution_viewed_correct'] ?? 0));
                                } else {
                                    $totalQ = max(count($detailed), (int) ($att['total_questions'] ?? 0));
                                    $evByQ = $practiceRepo->getEventsByQuestion($studentId, $chkId, $attNum);
                                    $hasAnyAssist = false;
                                    foreach ($evByQ as $qEvs) {
                                        foreach ($qEvs as $qe) {
                                            if (in_array($qe['event_type'] ?? '', [PracticeLoopRepository::EVENT_HINT, PracticeLoopRepository::EVENT_SOLUTION], true) || !empty($qe['bypassed_attempt'])) {
                                                $hasAnyAssist = true;
                                                break 2;
                                            }
                                        }
                                    }
                                    if ($hasAnyAssist) {
                                        $indepCorrect = 0;
                                        $assistedCorrect = (int) ($att['correct_count'] ?? 0);
                                    } else {
                                        $indepCorrect = (int) ($att['correct_count'] ?? 0);
                                        $assistedCorrect = 0;
                                    }
                                }

                                $attEntry = [
                                    'attempt_id'            => $attId,
                                    'checkpoint_id'         => $chkId,
                                    'lesson_id'             => $lid,
                                    'subject_key'           => $ctx['lessons_by_id'][$lid]['subject_key'] ?? 'general',
                                    'attempt_number'        => $attNum,
                                    'total_questions'       => $totalQ,
                                    'independent_correct'   => $indepCorrect,
                                    'assisted_correct'      => $assistedCorrect,
                                    'score_percentage'      => (float) ($att['score_percentage'] ?? 0.0),
                                    'questions'             => $enrichedQuestions,
                                    'snap_subtopic_counts'  => $snapSubTopicCounts,
                                    'snap_question_ids'     => array_keys($snapQuestionIds),
                                ];
                                $ctx['attempts_list_by_lesson_id'][$lid][] = $attEntry;
                                $ctx['attempts_list_by_checkpoint_id'][$chkId][] = $attEntry;
                                $ctx['all_attempts'][] = $attEntry;
                                if (!isset($ctx['attempts_by_lesson_id'][$lid])) {
                                    $ctx['attempts_by_lesson_id'][$lid] = $attEntry;
                                }
                            }
                        }

                        $hasReaTable = (bool) $this->runCheckedDbCall(function (\wpdb $db) use ($reaTable) {
                            return $db->get_var($db->prepare('SHOW TABLES LIKE %s', $reaTable));
                        }, 'Failed checking practice reassessments table');

                        if ($hasReaTable) {
                            $reassessRows = $this->runCheckedDbCall(function (\wpdb $db) use ($reaTable, $studentId, $inPlaceholders) {
                                return $db->get_results($db->prepare(
                                    "SELECT id, checkpoint_id, lesson_id, question_id, status, due_date, attempt_count
                                     FROM {$reaTable}
                                     WHERE student_id = %d AND lesson_id IN ({$inPlaceholders})",
                                    $studentId
                                ), ARRAY_A);
                            }, 'Failed querying practice reassessments') ?: [];
                            foreach ($reassessRows as $rr) {
                                $lid = (int) $rr['lesson_id'];
                                $rChkId = (int) ($rr['checkpoint_id'] ?? 0);
                                $rQid = (int) ($rr['question_id'] ?? 0);
                                $st = strtolower((string) ($rr['status'] ?? 'pending'));
                                $bucket = ($st === 'passed') ? 'passed' : (($st === 'failed') ? 'failed' : 'pending');

                                if (!isset($ctx['reassess_by_lesson_id'][$lid])) {
                                    $ctx['reassess_by_lesson_id'][$lid] = ['pending' => 0, 'failed' => 0, 'passed' => 0];
                                }
                                $ctx['reassess_by_lesson_id'][$lid][$bucket]++;

                                if ($rChkId > 0) {
                                    if (!isset($ctx['reassess_by_checkpoint_id'][$rChkId])) {
                                        $ctx['reassess_by_checkpoint_id'][$rChkId] = ['pending' => 0, 'failed' => 0, 'passed' => 0];
                                    }
                                    $ctx['reassess_by_checkpoint_id'][$rChkId][$bucket]++;
                                }
                                if ($rQid > 0) {
                                    if (!isset($ctx['reassess_by_question_id'][$rQid])) {
                                        $ctx['reassess_by_question_id'][$rQid] = ['pending' => 0, 'failed' => 0, 'passed' => 0];
                                    }
                                    $ctx['reassess_by_question_id'][$rQid][$bucket]++;
                                }
                            }
                        }
                    }

                    if (!$queriedPracticeEvents && $hasEventsTable) {
                        $this->runCheckedDbCall(function (\wpdb $db) use ($evtTable, $studentId) {
                            return $db->get_results($db->prepare(
                                "SELECT id FROM {$evtTable} WHERE student_id = %d LIMIT 1",
                                $studentId
                            ), ARRAY_A);
                        }, 'Failed querying practice events provenance');
                    }
                } catch (Throwable $peErr) {
                    $ctx['practice_evidence_unavailable'] = true;
                    $ctx['practice_evidence_error'] = $peErr->getMessage();
                    $ctx['question_tags_by_id'] = [];
                    $ctx['questions_by_checkpoint'] = [];
                    $ctx['questions_by_sub_topic'] = [];
                    $ctx['attempts_by_lesson_id'] = [];
                    $ctx['attempts_list_by_lesson_id'] = [];
                    $ctx['attempts_list_by_checkpoint_id'] = [];
                    $ctx['all_attempts'] = [];
                    $ctx['reassess_by_lesson_id'] = [];
                    $ctx['reassess_by_checkpoint_id'] = [];
                    $ctx['reassess_by_question_id'] = [];
                }
            }

            // 4. Live teaching schedule (wp_cnm_live_sessions) — missing schedule remains 'unknown'
            $liveTable = $wpdb->prefix . 'cnm_live_sessions';
            if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $liveTable))) {
                $studentBatch = function_exists('get_user_meta') ? (string) (get_user_meta($studentId, 'cnm_batch_id', true) ?: '') : '';
                $liveRows = $wpdb->get_results(
                    "SELECT id, title, program_slug, batch_id, start_time, status
                     FROM {$liveTable}
                     WHERE status IN ('live', 'scheduled')
                     ORDER BY start_time ASC
                     LIMIT 40",
                    ARRAY_A
                ) ?: [];
                foreach ($liveRows as $lr) {
                    if (!empty($lr['batch_id']) && (string) $lr['batch_id'] !== $studentBatch) {
                        continue;
                    }
                    $prog = strtolower((string) ($lr['program_slug'] ?? ''));
                    if ($prog !== '' && isset($entCache[$prog]) && !$entCache[$prog]) {
                        continue;
                    }
                    $normLive = ChapterPriorityEngine::normalizeChapterName((string) ($lr['title'] ?? ''));
                    if ($normLive !== '') {
                        $ctx['live_by_norm_topic'][$normLive] = [
                            'title'      => (string) $lr['title'],
                            'start_time' => (string) ($lr['start_time'] ?? ''),
                            'status'     => (string) ($lr['status'] ?? 'scheduled'),
                        ];
                    }
                }
            }

            // 5. Planner blocks with explicit IDs (`id`, `blueprint_task_id`, `linked_criterion_id`), subject_key, chapter, and completion_token
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded)) {
                $ctx['planner_revision'] = max(0, (int) ($pState->data_decoded['revision'] ?? 0));
            }
            if ($pState && isset($pState->data_decoded['planner']) && is_array($pState->data_decoded['planner'])) {
                foreach ($pState->data_decoded['planner'] as $dateKey => $dayObj) {
                    foreach (($dayObj['blocks'] ?? []) as $bIdx => $blk) {
                        if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        $snapChap = (string) ($blk['blueprint_published_snapshot']['chapter'] ?? '');
                        $rawBlkChap = $snapChap !== '' ? $snapChap : (string) ($blk['chapter'] ?? ($blk['title'] ?? ''));
                        $chapNorm = ChapterPriorityEngine::normalizeChapterName($rawBlkChap);
                        $blkSubjKey = self::resolveSubjectKey((string) ($blk['subject'] ?? ($blk['blueprint_published_snapshot']['subject'] ?? '')));
                        $isDone = !empty($blk['is_completed']) || in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true);
                        $bpTaskId = trim((string) ($blk['blueprint_task_id'] ?? ''));
                        $notesBpIds = [];
                        if (!empty($blk['notes']) && preg_match_all('/\[Blueprint:\s*([^\]]+)\]/i', (string) $blk['notes'], $mBpNotes)) {
                            foreach ($mBpNotes[1] as $mNoteId) {
                                $cleanNoteId = trim((string) $mNoteId);
                                if ($cleanNoteId !== '') {
                                    $notesBpIds[] = $cleanNoteId;
                                }
                            }
                        }
                        $linkedCritId = !empty($blk['linked_criterion_id'])
                            ? sanitize_key((string) $blk['linked_criterion_id'])
                            : (!empty($blk['criterion_id']) ? sanitize_key((string) $blk['criterion_id']) : '');

                        $ctx['planner_blocks'][] = [
                            'id'                       => !empty($blk['id']) ? (string) $blk['id'] : "{$dateKey}_{$bIdx}",
                            'blueprint_task_id'        => $bpTaskId,
                            'notes_blueprint_task_ids' => array_values(array_unique($notesBpIds)),
                            'linked_criterion_id'      => $linkedCritId,
                            'date'                     => (string) $dateKey,
                            'subject_key'              => $blkSubjKey,
                            'chap_norm'                => $chapNorm,
                            'is_completed'             => $isDone,
                            'completion_token'         => self::buildBlockCompletionToken($blk, (string) $dateKey, (int) $bIdx),
                        ];

                        if ($chapNorm === '') {
                            continue;
                        }
                        if (!isset($ctx['planner_by_norm_chap'][$chapNorm])) {
                            $ctx['planner_by_norm_chap'][$chapNorm] = [
                                'scheduled_count' => 0,
                                'completed_count' => 0,
                                'upcoming_mock_date' => null,
                            ];
                        }
                        $ctx['planner_by_norm_chap'][$chapNorm]['scheduled_count']++;
                        if ($isDone) {
                            $ctx['planner_by_norm_chap'][$chapNorm]['completed_count']++;
                        }
                        $typeLow = strtolower((string) ($blk['task_type'] ?? ''));
                        if ($dateKey >= $todayStr && (str_contains($typeLow, 'mock') || str_contains($typeLow, 'test'))) {
                            if ($ctx['planner_by_norm_chap'][$chapNorm]['upcoming_mock_date'] === null || $dateKey < $ctx['planner_by_norm_chap'][$chapNorm]['upcoming_mock_date']) {
                                $ctx['planner_by_norm_chap'][$chapNorm]['upcoming_mock_date'] = $dateKey;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $e) {
            // Non-fatal enrichment failure leaves unknown fields honestly unknown
        } finally {
            $wpdb->suppress_errors($prevSuppress);
        }

        return $ctx;
    }

    /**
     * Resolve matching lessons for a topic/chapter from real authored curriculum (never fabricated),
     * enforcing strict subject isolation when `$expectedSubjectKey` is known.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function matchRealLessonsForChapter(
        string $chapterKey,
        string $chapterName,
        array $realCtx,
        ?string $expectedSubjectKey = null
    ): array {
        $normChap = ChapterPriorityEngine::normalizeChapterName($chapterName);
        $expSubj = ($expectedSubjectKey !== null && $expectedSubjectKey !== '' && $expectedSubjectKey !== 'general')
            ? $expectedSubjectKey
            : null;

        $topicId = null;
        if ($chapterKey !== '' && isset($realCtx['topics_by_key'][$chapterKey])) {
            $candTid = (int) $realCtx['topics_by_key'][$chapterKey];
            $candSubj = $realCtx['topics_by_id'][$candTid]['subject_key'] ?? 'general';
            if ($expSubj === null || $candSubj === 'general' || $candSubj === $expSubj) {
                $topicId = $candTid;
            }
        }
        if ($topicId === null && $normChap !== '') {
            if ($expSubj !== null && isset($realCtx['topics_by_subj_norm'][$expSubj . '::' . $normChap])) {
                $topicId = (int) $realCtx['topics_by_subj_norm'][$expSubj . '::' . $normChap];
            } elseif (isset($realCtx['topics_by_norm'][$normChap])) {
                $candTid = (int) $realCtx['topics_by_norm'][$normChap];
                $candSubj = $realCtx['topics_by_id'][$candTid]['subject_key'] ?? 'general';
                if ($expSubj === null || $candSubj === 'general' || $candSubj === $expSubj) {
                    $topicId = $candTid;
                }
            }
        }

        $isSubjectCompatible = static function (array $lesson) use ($expSubj): bool {
            if ($expSubj === null) {
                return true;
            }
            $lSubj = (string) ($lesson['subject_key'] ?? 'general');
            return ($lSubj === 'general' || $lSubj === $expSubj);
        };

        $matches = [];
        $seenIds = [];
        if ($topicId && !empty($realCtx['lessons_by_topic_id'][$topicId])) {
            foreach ($realCtx['lessons_by_topic_id'][$topicId] as $l) {
                if (!$isSubjectCompatible($l)) {
                    continue;
                }
                $matches[] = $l;
                $seenIds[(int) $l['id']] = true;
            }
        }
        if ($normChap !== '') {
            foreach ($realCtx['lessons_by_norm_title'] as $normLessonTitle => $list) {
                if ($normLessonTitle === $normChap || (strlen($normChap) >= 6 && str_contains($normLessonTitle, $normChap))) {
                    foreach ($list as $l) {
                        if (!$isSubjectCompatible($l)) {
                            continue;
                        }
                        if (!isset($seenIds[(int) $l['id']])) {
                            $matches[] = $l;
                            $seenIds[(int) $l['id']] = true;
                        }
                    }
                }
            }
        }
        return $matches;
    }

    /**
     * Build 3 Editable Phase Plans (Days 1-30, 31-60, 61-90 or shortened boundaries)
     * with honest Rank Snapshot priority derivation, real authored learning links/gaps,
     * and honest milestones distinguishing Planned work, Self-reported completion,
     * Independent reassessment, Assisted practice, Unavailable evidence, and Not attempted.
     */
    protected function buildPhasePlans(
        int $studentId,
        array $assumptions,
        array $horizon,
        array &$evidence,
        array $savedOrOverridePhasePlans,
        string $todayStr,
        bool $isRegenerating = false,
        bool $resetCustomPhases = false
    ): array {
        $tz = $this->timezone;
        $exam = $assumptions['target_exam'];
        $realCtx = $this->loadRealLessonPrerequisiteAndReassessmentContext($studentId, $todayStr);
        if (!empty($realCtx['practice_evidence_unavailable'])) {
            $evidence['source_status']['practice_events'] = [
                'status' => 'source_unavailable',
                'error'  => (string) ($realCtx['practice_evidence_error'] ?? 'Practice event provenance unavailable.'),
            ];
            $evidence['has_unavailable_sources'] = true;
        }

        // Read authoritative Rank Snapshot chapter profiles
        $savedGrades = [];
        $chapterProfiles = [];
        if (!isset($this->simulatedFailures['rank_snapshot'])) {
            try {
                $snap = $this->readAuthoritativeChapterAssessments($studentId, false);
                $savedGrades = $snap['grades'];
                $chapterProfiles = $snap['profiles'];
            } catch (Throwable $e) {}
        }

        $hasAnyExplicitRating = !empty($savedGrades);
        $calculatedPriorities = $hasAnyExplicitRating
            ? ChapterPriorityEngine::calculateAllPriorities($studentId, $exam, 'all', $savedGrades, $chapterProfiles)
            : [];

        // Partition assessed topics honestly:
        // - Phase 1 prioritizes blocking C concepts + reserved untouched N/A slot (+ partial A completion prompt if needed)
        // - Phase 2 prioritizes B application gaps + remaining C/N/A progression
        // - Phase 3 prioritizes consolidation, mixed assessments & A maintenance
        $cItems = [];
        $bItems = [];
        $naItems = [];
        $partialAItems = [];
        $fullAItems = [];

        foreach ($calculatedPriorities as $pItem) {
            $g = $pItem['grade'];
            if ($g === 'C') {
                $cItems[] = $pItem;
            } elseif ($g === 'B') {
                $bItems[] = $pItem;
            } elseif ($g === 'N/A') {
                $naItems[] = $pItem;
            } elseif ($g === 'A') {
                if (!empty($pItem['needs_assessment_completion'])) {
                    $partialAItems[] = $pItem;
                } else {
                    $fullAItems[] = $pItem;
                }
            }
        }

        // Phase 1 default priorities: C concepts precede comparable N/A, while untouched N/A gets reserved capacity
        $phase1Pool = [];
        foreach (array_slice($cItems, 0, 2) as $it) {
            $phase1Pool[] = $it;
        }
        if (!empty($bItems) && count($phase1Pool) < 2) {
            $phase1Pool[] = $bItems[0];
        }
        if (!empty($naItems)) {
            $phase1Pool[] = $naItems[0]; // Reserved untouched content capacity
        }
        foreach ($cItems as $it) {
            if (count($phase1Pool) >= 4) break;
            if (!in_array($it, $phase1Pool, true)) $phase1Pool[] = $it;
        }
        foreach ($bItems as $it) {
            if (count($phase1Pool) >= 3) break;
            if (!in_array($it, $phase1Pool, true)) $phase1Pool[] = $it;
        }
        foreach ($partialAItems as $it) {
            if (count($phase1Pool) >= 4) break;
            $phase1Pool[] = $it;
        }

        $usedPhase1Ids = array_column($phase1Pool, 'chap_id');

        // Phase 2 default priorities: B application + remaining C / N/A
        $phase2Pool = [];
        foreach (array_merge($bItems, array_slice($cItems, 2), array_slice($naItems, 1), $partialAItems) as $it) {
            if (count($phase2Pool) >= 4) break;
            if (!in_array($it['chap_id'], $usedPhase1Ids, true) || count($calculatedPriorities) <= 3) {
                if (!in_array($it['chap_id'], array_column($phase2Pool, 'chap_id'), true)) {
                    $phase2Pool[] = $it;
                }
            }
        }
        if (empty($phase2Pool)) {
            $phase2Pool = array_slice(array_merge($bItems, $cItems, $naItems, $partialAItems, $fullAItems), 0, 3);
        }

        // Phase 3 default priorities: consolidation across assessed topics (weakest + A maintenance)
        $phase3Pool = array_slice(array_merge($bItems, $fullAItems, $cItems, $naItems, $partialAItems), 0, 3);

        $defaultPools = [
            1 => $phase1Pool,
            2 => $phase2Pool,
            3 => $phase3Pool,
        ];

        // Index saved/override phase plans by phase_num
        $savedByNum = [];
        foreach ($savedOrOverridePhasePlans as $sp) {
            if (is_array($sp) && isset($sp['phase_num'])) {
                $savedByNum[(int) $sp['phase_num']] = $sp;
            }
        }

        // Determine current phase based on $todayStr relative to phase windows
        $currentPhaseNum = 1;
        foreach ($horizon['phases'] as $hp) {
            if ($todayStr >= $hp['start_date'] && $todayStr <= $hp['end_date'] && $hp['days_count'] > 0) {
                $currentPhaseNum = (int) $hp['phase_num'];
                break;
            }
        }
        if ($todayStr > $horizon['end_date']) {
            // Find last phase with days_count > 0
            foreach (array_reverse($horizon['phases']) as $hp) {
                if ($hp['days_count'] > 0) {
                    $currentPhaseNum = (int) $hp['phase_num'];
                    break;
                }
            }
        }

        $builtPhases = [];
        foreach ($horizon['phases'] as $hp) {
            $pNum = (int) $hp['phase_num'];
            $savedPhase = (!$resetCustomPhases && isset($savedByNum[$pNum])) ? $savedByNum[$pNum] : null;
            $keepSavedCustom = ($savedPhase !== null) && (!empty($savedPhase['is_customized']) || !$isRegenerating);

            $phaseTitle = ($keepSavedCustom && !empty($savedPhase['title']))
                ? (string) $savedPhase['title']
                : (string) $hp['title'];
            $phaseSummary = ($keepSavedCustom && !empty($savedPhase['summary']))
                ? (string) $savedPhase['summary']
                : (string) $hp['summary'];
            $isCustomized = !empty($savedPhase['is_customized']) && !$resetCustomPhases;

            // Build priorities list for this phase
            $priorities = [];
            if ($keepSavedCustom && isset($savedPhase['priorities']) && is_array($savedPhase['priorities'])) {
                foreach ($savedPhase['priorities'] as $spItem) {
                    if (!is_array($spItem)) continue;
                    $chapName = trim((string) ($spItem['chapter'] ?? ($spItem['display_topic'] ?? '')));
                    if ($chapName === '') continue;
                    $chapId = (string) ($spItem['chapter_id'] ?? md5($chapName));
                    $subj = trim((string) ($spItem['subject'] ?? 'Physics'));
                    // Refresh live rating & coverage from Rank Snapshot if available so stale rating labels never persist
                    $liveProf = $chapterProfiles[$chapId] ?? null;
                    if ($liveProf === null) {
                        $normTarget = ChapterPriorityEngine::normalizeChapterName($chapName);
                        foreach ($chapterProfiles as $ck => $cp) {
                            if ($ck === $normTarget) {
                                $liveProf = $cp;
                                break;
                            }
                        }
                    }
                    $rating = $liveProf['effective_grade'] ?? ($spItem['rating'] ?? 'Unrated');
                    $coverageState = $liveProf['coverage_state'] ?? ($spItem['coverage_state'] ?? ($rating === 'Unrated' ? 'unassessed' : 'fully_rated'));

                    $enriched = $this->enrichSinglePhasePriority(
                        $chapId,
                        $subj,
                        $chapName,
                        (string) $rating,
                        (string) $coverageState,
                        $liveProf,
                        $exam,
                        $assumptions['exam_date'],
                        $realCtx,
                        $spItem['recommended_work'] ?? null,
                        $spItem['reason'] ?? null
                    );
                    $priorities[] = $enriched;
                }
            } else {
                $pool = $defaultPools[$pNum] ?? [];
                if (!empty($pool)) {
                    foreach ($pool as $pItem) {
                        $chapId = (string) $pItem['chap_id'];
                        $liveProf = $chapterProfiles[$chapId] ?? null;
                        $priorities[] = $this->enrichSinglePhasePriority(
                            $chapId,
                            (string) $pItem['subject'],
                            (string) $pItem['chapter'],
                            (string) $pItem['grade'],
                            (string) ($pItem['coverage_state'] ?? 'fully_rated'),
                            $liveProf,
                            $exam,
                            $assumptions['exam_date'],
                            $realCtx,
                            null,
                            null,
                            $pNum
                        );
                    }
                } elseif (!$hasAnyExplicitRating) {
                    // Honest setup state when student has zero Rank Snapshot ratings:
                    // show diagnostic starter direction without inventing weaknesses or fake ratings!
                    $diagPool = array_slice($this->getDiagnosticStarterPlan($exam), ($pNum - 1) * 2, 2);
                    foreach ($diagPool as $dItem) {
                        $chapName = (string) $dItem['chapter'];
                        $chapId = md5($chapName);
                        $priorities[] = $this->enrichSinglePhasePriority(
                            $chapId,
                            (string) $dItem['subject'],
                            $chapName,
                            'Unrated',
                            'unassessed',
                            null,
                            $exam,
                            $assumptions['exam_date'],
                            $realCtx,
                            $pNum === 1 ? 'Diagnostic baseline check' : 'Starter practice (rate topics to tailor)',
                            'Unrated in Rank Snapshot — rate topics to replace starter suggestions with your real gaps.',
                            $pNum
                        );
                    }
                }
            }

            // Build Milestone for this phase
            $primaryTopic = !empty($priorities[0]['display_topic'])
                ? (string) $priorities[0]['display_topic']
                : ($pNum === 1 ? 'priority foundation concepts' : ($pNum === 2 ? 'multi-concept problem sets' : 'mixed timed assessments'));

            $defaultTargetObj = (new DateTimeImmutable($hp['start_date'], $tz))
                ->modify('+' . max(0, min((int) $hp['days_count'] - 1, (int) min(10, floor(max(1, (int) $hp['days_count']) / 2)))) . ' days');
            if ($pNum > 1) {
                $defaultTargetObj = new DateTimeImmutable($hp['end_date'], $tz);
            }
            $defaultTargetDate = $defaultTargetObj->format('Y-m-d');

            $savedMilestone = ($keepSavedCustom && is_array($savedPhase['milestone'] ?? null)) ? $savedPhase['milestone'] : null;
            $milestoneTitle = ($savedMilestone && !empty($savedMilestone['title']))
                ? (string) $savedMilestone['title']
                : ($pNum === 1
                    ? 'Use ' . strtolower($primaryTopic) . ' independently'
                    : ($pNum === 2
                        ? 'Solve multi-concept ' . strtolower($primaryTopic) . ' sets without hints'
                        : 'Complete timed mixed-topic rehearsal & error review'));

            $milestoneTargetDate = ($savedMilestone && !empty($savedMilestone['target_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $savedMilestone['target_date']))
                ? (string) $savedMilestone['target_date']
                : $defaultTargetDate;
            // Clamp target date inside Blueprint horizon if horizon changed
            if ($milestoneTargetDate < $horizon['start_date']) {
                $milestoneTargetDate = $hp['start_date'];
            } elseif ($milestoneTargetDate > $horizon['end_date']) {
                $milestoneTargetDate = $hp['end_date'];
            }

            $primarySubject = !empty($priorities[0]['subject']) ? (string) $priorities[0]['subject'] : null;
            $primaryChapterId = !empty($priorities[0]['chapter_id']) ? (string) $priorities[0]['chapter_id'] : null;
            $primaryRawChapter = !empty($priorities[0]['chapter']) ? (string) $priorities[0]['chapter'] : null;

            $defaultC1Text = $pNum === 1
                ? "Explain the core method for {$primaryTopic} in your own words."
                : ($pNum === 2
                    ? "Complete scheduled problem sets for {$primaryTopic} and log error notes."
                    : 'Complete scheduled mixed-topic revision blocks in Weekly Planner.');
            $defaultC2Text = $pNum === 3
                ? 'Solve 3 of 4 independent reassessment questions across weak topics without help.'
                : "Solve 3 of 4 reassessment questions on {$primaryTopic} without help.";

            $rawCriteria = ($savedMilestone && !empty($savedMilestone['criteria']) && is_array($savedMilestone['criteria']))
                ? $savedMilestone['criteria']
                : [
                    [
                        'criterion_id'          => "p{$pNum}_c1",
                        'text'                  => $defaultC1Text,
                        'evidence_type'         => 'self_report',
                        'criterion_sig'         => self::computeCriterionSignature($defaultC1Text, 'self_report'),
                        'is_custom'             => false,
                        'target_subject'        => $pNum === 3 ? null : $primarySubject,
                        'target_chapter_id'     => $pNum === 3 ? null : $primaryChapterId,
                        'target_chapter'        => $pNum === 3 ? null : $primaryRawChapter,
                        'is_phase_wide_default' => ($pNum === 3 || $primaryRawChapter === null),
                    ],
                    [
                        'criterion_id'          => "p{$pNum}_c2",
                        'text'                  => $defaultC2Text,
                        'evidence_type'         => 'independent_reassessment',
                        'criterion_sig'         => self::computeCriterionSignature($defaultC2Text, 'independent_reassessment'),
                        'is_custom'             => false,
                        'target_subject'        => $pNum === 3 ? null : $primarySubject,
                        'target_chapter_id'     => $pNum === 3 ? null : $primaryChapterId,
                        'target_chapter'        => $pNum === 3 ? null : $primaryRawChapter,
                        'is_phase_wide_default' => ($pNum === 3 || $primaryRawChapter === null),
                    ],
                ];

            $phaseTopicInfos = [];
            foreach ($priorities as $pr) {
                $prSubj = (string) ($pr['subject'] ?? '');
                $prChap = (string) ($pr['chapter'] ?? ($pr['display_topic'] ?? ''));
                $phaseTopicInfos[] = [
                    'subject'     => $prSubj,
                    'subject_key' => !empty($pr['subject_key']) ? (string) $pr['subject_key'] : self::resolveSubjectKey($prSubj),
                    'chapter_id'  => (string) ($pr['chapter_id'] ?? ''),
                    'chapter'     => $prChap,
                    'chap_norm'   => ChapterPriorityEngine::normalizeChapterName($prChap),
                ];
            }
            $evaluatedCriteria = $this->evaluateMilestoneCriteria(
                $studentId,
                $rawCriteria,
                $phaseTopicInfos,
                $realCtx,
                $milestoneTitle,
                $pNum
            );

            $builtPhases[] = [
                'phase_num'          => $pNum,
                'badge_num'          => $hp['badge_num'],
                'title'              => $phaseTitle,
                'summary'            => $phaseSummary,
                'days_count'         => (int) $hp['days_count'],
                'day_start'          => (int) $hp['day_start'],
                'day_end'            => (int) $hp['day_end'],
                'days_label'         => $hp['days_label'],
                'start_date'         => $hp['start_date'],
                'end_date'           => $hp['end_date'],
                'date_range_short'   => $hp['date_range_short'],
                'is_current_phase'   => ($pNum === $currentPhaseNum),
                'is_customized'      => $isCustomized,
                'planning_window_note'=> 'Editable planning window — advancing dates never marks topics mastered automatically.',
                'priorities'         => $priorities,
                'milestone'          => [
                    'title'             => $milestoneTitle,
                    'target_date'       => $milestoneTargetDate,
                    'target_date_label' => 'Target: ' . ($this->formatHumanDate($milestoneTargetDate, false, $tz) ?? $milestoneTargetDate),
                    'criteria_note'     => 'Milestone criteria distinguish planned work, self-reported study, assisted practice, and independent reassessment.',
                    'criteria'          => $evaluatedCriteria,
                ],
            ];
        }

        return $builtPhases;
    }

    /**
     * Enrich a single phase priority item with honest Rank Snapshot rating/coverage,
     * real prerequisite & teaching schedule checks ('unknown' when absent), internal weightage disclosure,
     * and real entitled learning link (or explicit missing-lesson gap).
     */
    protected function enrichSinglePhasePriority(
        string $chapId,
        string $subject,
        string $rawChapter,
        string $rating,
        string $coverageState,
        ?array $liveProfile,
        string $exam,
        ?string $examDateStr,
        array $realCtx,
        ?string $customRecommendedWork = null,
        ?string $customReason = null,
        int $phaseNum = 1
    ): array {
        $displayTopic = self::cleanDisplayTopicName($rawChapter);
        $subjectKey = self::resolveSubjectKey($subject);
        $normChap = ChapterPriorityEngine::normalizeChapterName($rawChapter);

        // Real lesson & prerequisite lookup (subject-isolated)
        $matchedLessons = $this->matchRealLessonsForChapter($chapId, $rawChapter, $realCtx, $subjectKey);
        $preferredProduct = ($rating === 'C' || $rating === 'N/A') ? 'reconnect' : 'reinforce';
        $chosenEntitledLesson = null;
        $chosenUnentitledLesson = null;

        foreach ($matchedLessons as $ml) {
            if (!empty($ml['is_entitled'])) {
                if ($chosenEntitledLesson === null || $ml['product_code'] === $preferredProduct) {
                    $chosenEntitledLesson = $ml;
                    if ($ml['product_code'] === $preferredProduct) {
                        break;
                    }
                }
            } elseif ($chosenUnentitledLesson === null) {
                $chosenUnentitledLesson = $ml;
            }
        }

        if ($chosenEntitledLesson !== null) {
            $lid = (int) $chosenEntitledLesson['id'];
            $prod = (string) $chosenEntitledLesson['product_code'];
            $learningLink = [
                'available'    => true,
                'entitled'     => true,
                'lesson_id'    => $lid,
                'lesson_title' => (string) $chosenEntitledLesson['title'],
                'product_code' => $prod,
                'label'        => ($prod === 'reconnect') ? 'Open concept lesson →' : 'Open practice lesson →',
                'url'          => function_exists('site_url')
                    ? site_url("/dashboard/courses/lesson/{$lid}?return_to=blueprint")
                    : "/dashboard/courses/lesson/{$lid}?return_to=blueprint",
                'gap_label'    => null,
            ];
        } elseif ($chosenUnentitledLesson !== null) {
            $prodUp = strtoupper((string) $chosenUnentitledLesson['product_code']);
            $learningLink = [
                'available'    => false,
                'entitled'     => false,
                'lesson_id'    => (int) $chosenUnentitledLesson['id'],
                'lesson_title' => (string) $chosenUnentitledLesson['title'],
                'product_code' => (string) $chosenUnentitledLesson['product_code'],
                'label'        => null,
                'url'          => null,
                'gap_label'    => "{$prodUp} lesson published (enrollment required)",
            ];
        } else {
            $learningLink = [
                'available'    => false,
                'entitled'     => false,
                'lesson_id'    => null,
                'lesson_title' => null,
                'product_code' => null,
                'label'        => null,
                'url'          => null,
                'gap_label'    => 'No linked lesson published yet',
            ];
        }

        // Real authored prerequisite status (never fabricated; missing stays 'unknown')
        $prereqStatus = 'unknown';
        $prereqLabel = null;
        foreach ($matchedLessons as $ml) {
            $lid = (int) $ml['id'];
            if (!empty($ml['linked_concept_lesson_id']) && isset($realCtx['lessons_by_id'][(int) $ml['linked_concept_lesson_id']])) {
                $conceptLesson = $realCtx['lessons_by_id'][(int) $ml['linked_concept_lesson_id']];
                $prereqStatus = 'authored';
                $prereqLabel = 'After concept prerequisite: ' . self::cleanDisplayTopicName((string) $conceptLesson['title']);
                break;
            }
            if (!empty($realCtx['downstream_by_concept'][$lid])) {
                $down = $realCtx['downstream_by_concept'][$lid][0];
                $prereqStatus = 'authored';
                $prereqLabel = 'Why: prerequisite for ' . strtolower(self::cleanDisplayTopicName((string) $down['title']));
                break;
            }
        }

        // Real teaching schedule status (never fabricated; missing stays 'unknown')
        $scheduleStatus = 'unknown';
        $scheduleLabel = null;
        if ($normChap !== '') {
            foreach ($realCtx['live_by_norm_topic'] as $normLive => $liveInfo) {
                if ($normLive === $normChap || (strlen($normChap) >= 6 && str_contains($normLive, $normChap))) {
                    $scheduleStatus = 'scheduled';
                    $scheduleLabel = 'Alongside scheduled live teaching: ' . $liveInfo['title'];
                    break;
                }
            }
        }

        // Real deadline check (upcoming planner mock or imminent exam date)
        $deadlineLabel = null;
        if (!empty($realCtx['planner_by_norm_chap'][$normChap]['upcoming_mock_date'])) {
            $mDate = $realCtx['planner_by_norm_chap'][$normChap]['upcoming_mock_date'];
            $deadlineLabel = 'Scheduled assessment on ' . ($this->formatHumanDate($mDate, false, $this->timezone) ?? $mDate);
        } elseif ($examDateStr) {
            $deadlineLabel = 'Target exam ' . ($this->formatHumanDate($examDateStr, false, $this->timezone) ?? $examDateStr);
        }

        // Internal exam weightage assumption (explicitly labeled as planning assumption, never verified historical fact)
        $weightInfo = ChapterWeightageData::getWeightage($exam, 'Class 11', $subject, $rawChapter);
        if (empty($weightInfo['weightage_available'])) {
            $weightInfo = ChapterWeightageData::getWeightage($exam, 'Class 12', $subject, $rawChapter);
        }
        $weightLabel = (!empty($weightInfo['weightage_available']) && !empty($weightInfo['weightage_label']))
            ? "~{$weightInfo['weightage_label']} planning weightage assumption (" . ChapterWeightageData::DATASET_VERSION . ')'
            : null;

        // Recommended work label (honoring partial A != B, N/A != Unrated)
        if ($customRecommendedWork !== null && trim($customRecommendedWork) !== '') {
            $recommendedWork = trim(sanitize_text_field($customRecommendedWork));
        } else {
            if ($rating === 'C') {
                $recommendedWork = 'Concept repair';
            } elseif ($rating === 'B') {
                $recommendedWork = 'Advanced application';
            } elseif ($rating === 'N/A') {
                $recommendedWork = 'First exposure';
            } elseif ($rating === 'A') {
                $recommendedWork = ($coverageState === 'partially_rated')
                    ? 'Complete subtopic ratings & maintenance'
                    : ($phaseNum === 3 ? 'Mixed timed rehearsal' : 'Timed maintenance check');
            } else {
                $recommendedWork = 'Diagnostic check';
            }
        }

        // Reason text combining real authored relationships, weakness/untouched status, deadlines, and weightage assumption
        if ($customReason !== null && trim($customReason) !== '') {
            $reason = trim(sanitize_text_field($customReason));
        } else {
            $reasonParts = [];
            if ($prereqStatus === 'authored' && $prereqLabel !== null) {
                $reasonParts[] = $prereqLabel;
            } elseif ($scheduleStatus === 'scheduled' && $scheduleLabel !== null) {
                $reasonParts[] = $scheduleLabel;
            } elseif ($rating === 'C') {
                $cSubs = is_array($liveProfile['c_subtopics'] ?? null) ? array_slice($liveProfile['c_subtopics'], 0, 2) : [];
                $reasonParts[] = !empty($cSubs)
                    ? ('Why: concept gap in ' . implode(', ', $cSubs))
                    : 'Why: blocking concept gap (rated C)';
            } elseif ($rating === 'B') {
                $bSubs = is_array($liveProfile['b_subtopics'] ?? null) ? array_slice($liveProfile['b_subtopics'], 0, 2) : [];
                $reasonParts[] = !empty($bSubs)
                    ? ('Strengthen independent solving in ' . implode(', ', $bSubs))
                    : 'Build independent advanced problem solving (rated B)';
            } elseif ($rating === 'N/A') {
                $naSubs = is_array($liveProfile['na_subtopics'] ?? null) ? array_slice($liveProfile['na_subtopics'], 0, 2) : [];
                $reasonParts[] = !empty($naSubs)
                    ? ('Reserved untouched capacity: ' . implode(', ', $naSubs) . ' not started yet')
                    : 'Reserved capacity for untouched topic (rated N/A)';
            } elseif ($rating === 'A' && $coverageState === 'partially_rated') {
                $rCnt = (int) ($liveProfile['rated_subtopics_count'] ?? 0);
                $reqCnt = (int) ($liveProfile['required_subtopics_count'] ?? 0);
                $reasonParts[] = ($reqCnt > 0)
                    ? "Partly assessed ({$rCnt}/{$reqCnt} subtopics rated A; rest unrated — not treated as B)"
                    : 'Partly assessed (A so far) — rate remaining subtopics';
            } elseif ($rating === 'A') {
                $reasonParts[] = 'Retain strong topic under timed mixed practice';
            } else {
                $reasonParts[] = 'Topic unrated — assess in Rank Snapshot';
            }

            if ($weightLabel !== null && count($reasonParts) < 2) {
                $reasonParts[] = $weightLabel;
            } elseif ($deadlineLabel !== null && count($reasonParts) < 2) {
                $reasonParts[] = $deadlineLabel;
            }
            $reason = implode(' · ', $reasonParts);
        }

        $ratingDisplay = match ($rating) {
            'A', 'B', 'C', 'N/A' => $rating,
            default              => 'Unrated',
        };
        if ($ratingDisplay === 'A' && $coverageState === 'partially_rated') {
            $ratingBadgeNote = 'Partly rated (A so far)';
        } elseif ($ratingDisplay === 'N/A') {
            $ratingBadgeNote = 'Not started';
        } elseif ($ratingDisplay === 'Unrated') {
            $ratingBadgeNote = 'Unknown';
        } else {
            $ratingBadgeNote = null;
        }

        return [
            'chapter_id'               => $chapId,
            'subject'                  => $subject,
            'subject_key'              => $subjectKey,
            'chapter'                  => $rawChapter,
            'display_topic'            => $displayTopic,
            'rating'                   => $ratingDisplay,
            'rating_note'              => $ratingBadgeNote,
            'coverage_state'           => $coverageState,
            'recommended_work'         => $recommendedWork,
            'reason'                   => $reason,
            'prerequisite_status'      => $prereqStatus, // 'authored' | 'unknown'
            'teaching_schedule_status' => $scheduleStatus, // 'scheduled' | 'unknown'
            'weightage_assumption'     => $weightLabel,
            'weightage_is_assumption'  => true,
            'learning_link'            => $learningLink,
        ];
    }

    /**
     * Evaluate milestone completion criteria honestly against authoritative sources:
     * - Requires an explicit identifier link (`linked_task_id` / block `linked_criterion_id` for planner criteria;
     *   `linked_checkpoint_id`, `linked_sub_topic_id`, or `linked_question_ids` for assessment criteria) for automatic completion.
     * - Chapter/topic membership may identify relevant recorded evidence, surfacing
     *   "Relevant activity recorded · Criterion confirmation pending", NEVER automatic completion or independent verification.
     * - Never infers authoritative completion from free-text similarity.
     * - Distinguishes: Planned work, Self-reported completion, Independent reassessment, Assisted practice,
     *   Relevant activity confirmation pending, Unavailable evidence, Custom unmapped pending, and Not attempted.
     * - Enforces strict subject & topic isolation (e.g. completing Chemistry work NEVER satisfies a Physics milestone).
     * - Enforces exact reassessment thresholds (e.g. a criterion requiring 4/4 NEVER passes at 3/4).
     * - Keeps unmapped custom criteria strictly pending.
     * - Enforces criterion-change lineage (`invalidated_completions`, `invalidated_lesson_ids`, `min_attempt_id`)
     *   so a changed criterion cannot remain completed using an old outcome.
     * - Marks `evidence_unavailable` whenever practice-event or question-tag provenance fails, NEVER independent verification.
     * - Pending / unattempted / unavailable criteria NEVER use a checked icon (`icon_kind` is `'circle_empty'` or `'document'`).
     */
    protected function evaluateMilestoneCriteria(
        int $studentId,
        array $rawCriteria,
        array $phaseTopicInfos,
        array $realCtx,
        string $milestoneTitle = '',
        int $phaseNum = 1
    ): array {
        $milestoneScope = $this->resolveAcademicTargetsFromText($milestoneTitle, $realCtx);
        $msExplicitSubj = $milestoneScope['explicit_subject_key'];
        $msMatchedTargets = $milestoneScope['matched_targets'];

        $milestoneSubjectKey = $msExplicitSubj;
        if ($milestoneSubjectKey === null && !empty($msMatchedTargets)) {
            $uniqSubjs = array_values(array_unique(array_filter(
                array_column($msMatchedTargets, 'subject_key'),
                static fn($s) => is_string($s) && $s !== '' && $s !== 'general'
            )));
            if (count($uniqSubjs) === 1) {
                $milestoneSubjectKey = $uniqSubjs[0];
            }
        }

        $evaluated = [];
        foreach ($rawCriteria as $idx => $rc) {
            if (!is_array($rc)) continue;
            $text = trim(sanitize_text_field((string) ($rc['text'] ?? '')));
            if ($text === '') continue;

            $cid = !empty($rc['criterion_id']) ? sanitize_key((string) $rc['criterion_id']) : ('crit_' . ($idx + 1));
            $evType = in_array($rc['evidence_type'] ?? '', ['planned_work', 'self_report', 'independent_reassessment', 'assisted_practice'], true)
                ? (string) $rc['evidence_type']
                : ($idx === 0 ? 'self_report' : 'independent_reassessment');

            $links = self::normalizeCriterionLinks($rc);
            $linkedTaskId = $links['linked_task_id'];
            $linkedCheckpointId = $links['linked_checkpoint_id'];
            $linkedSubTopicId = $links['linked_sub_topic_id'];
            $linkedQuestionIds = $links['linked_question_ids'];

            $hasCriterionLinkedBlock = false;
            if (in_array($evType, ['planned_work', 'self_report'], true) && $cid !== '') {
                foreach (($realCtx['planner_blocks'] ?? []) as $pbCheck) {
                    if (($pbCheck['linked_criterion_id'] ?? '') === $cid) {
                        $hasCriterionLinkedBlock = true;
                        break;
                    }
                }
            }
            $hasExplicitTaskLink = in_array($evType, ['planned_work', 'self_report'], true)
                && ($linkedTaskId !== null || $hasCriterionLinkedBlock);
            $hasExplicitAssessmentLink = in_array($evType, ['independent_reassessment', 'assisted_practice'], true)
                && ($linkedCheckpointId !== null || $linkedSubTopicId !== null || !empty($linkedQuestionIds));
            $hasExplicitLink = $hasExplicitTaskLink || $hasExplicitAssessmentLink;

            $invalidatedTokens = [];
            if (is_array($rc['invalidated_completions'] ?? null)) {
                foreach ($rc['invalidated_completions'] as $tok) {
                    if (is_string($tok) && $tok !== '') {
                        $invalidatedTokens[$tok] = true;
                    }
                }
            }
            $invalidatedLessonIds = [];
            if (is_array($rc['invalidated_lesson_ids'] ?? null)) {
                foreach ($rc['invalidated_lesson_ids'] as $ilid) {
                    $ilidInt = (int) $ilid;
                    if ($ilidInt > 0) {
                        $invalidatedLessonIds[$ilidInt] = true;
                    }
                }
            }
            $minAttemptId = max(0, (int) ($rc['min_attempt_id'] ?? 0));
            $minPlannerRevision = max(0, (int) ($rc['min_planner_revision'] ?? 0));
            $currentPlannerRev = (int) ($realCtx['planner_revision'] ?? 0);

            $scope = $this->resolveCriterionEvaluationScope(
                $rc,
                $text,
                $evType,
                $phaseTopicInfos,
                $realCtx,
                $milestoneSubjectKey,
                $msMatchedTargets,
                $hasExplicitLink
            );

            $lineageFields = [
                'criterion_sig'           => !empty($rc['criterion_sig'])
                    ? (string) $rc['criterion_sig']
                    : self::computeCriterionSignature($text, $evType),
                'is_custom'               => array_key_exists('is_custom', $rc) ? !empty($rc['is_custom']) : true,
                'target_subject'          => $rc['target_subject'] ?? null,
                'target_chapter_id'       => $rc['target_chapter_id'] ?? null,
                'target_chapter'          => $rc['target_chapter'] ?? null,
                'is_phase_wide_default'   => !empty($rc['is_phase_wide_default']),
                'linked_task_id'          => $linkedTaskId,
                'linked_checkpoint_id'    => $linkedCheckpointId,
                'linked_sub_topic_id'     => $linkedSubTopicId,
                'linked_question_ids'     => $linkedQuestionIds,
                'min_planner_revision'    => $minPlannerRevision,
                'min_attempt_id'          => $minAttemptId,
                'invalidated_completions' => array_keys($invalidatedTokens),
                'invalidated_lesson_ids'  => array_keys($invalidatedLessonIds),
            ];

            // Practice-event / question-tag provenance failure on reassessment/practice criteria MUST report unavailable evidence, never independent verification
            if (in_array($evType, ['independent_reassessment', 'assisted_practice'], true) && !empty($realCtx['practice_evidence_unavailable'])) {
                $evaluated[] = array_merge($lineageFields, [
                    'criterion_id'          => $cid,
                    'text'                  => $text,
                    'evidence_type'         => $evType,
                    'evidence_source_label' => 'Practice event provenance unavailable — independent verification cannot be confirmed',
                    'status_key'            => 'evidence_unavailable',
                    'status_label'          => 'Evidence unavailable',
                    'icon_kind'             => 'circle_empty',
                    'is_pending'            => true,
                    'is_verified_mastery'   => false,
                ]);
                continue;
            }

            // Unmapped custom criteria remain strictly pending (never auto-satisfied by topic/phase work)
            if (empty($scope['is_mapped'])) {
                $unmappedIcon = in_array($evType, ['planned_work', 'self_report'], true) ? 'document' : 'circle_empty';
                $evaluated[] = array_merge($lineageFields, [
                    'criterion_id'          => $cid,
                    'text'                  => $text,
                    'evidence_type'         => $evType,
                    'evidence_source_label' => 'Custom criterion (not mapped to automated reassessment or planner topic)',
                    'status_key'            => 'custom_criterion_pending',
                    'status_label'          => 'Pending (custom criterion)',
                    'icon_kind'             => $unmappedIcon,
                    'is_pending'            => true,
                    'is_verified_mastery'   => false,
                ]);
                continue;
            }

            $targets = $scope['targets'];
            $allowedSubjectKey = $scope['subject_key'];

            // -----------------------------------------------------------------
            // A. Study / Planner Criteria (`planned_work`, `self_report`)
            // -----------------------------------------------------------------
            if (in_array($evType, ['planned_work', 'self_report'], true)) {
                if ($hasExplicitTaskLink) {
                    // Explicit task link present: match ONLY the intended planner block(s) by explicit identifier
                    $linkedScheduledBlocks = 0;
                    $linkedCompletedBlocks = 0;
                    $seenLinkedBlockIds = [];

                    foreach (($realCtx['planner_blocks'] ?? []) as $blkInfo) {
                        $bid = (string) ($blkInfo['id'] ?? '');
                        if ($bid !== '' && isset($seenLinkedBlockIds[$bid])) {
                            continue;
                        }
                        $bpTid = (string) ($blkInfo['blueprint_task_id'] ?? '');
                        $noteBpIds = is_array($blkInfo['notes_blueprint_task_ids'] ?? null) ? $blkInfo['notes_blueprint_task_ids'] : [];
                        $blkLinkedCid = (string) ($blkInfo['linked_criterion_id'] ?? '');

                        $matchesExplicitId = false;
                        if ($linkedTaskId !== null && (
                            $bid === $linkedTaskId
                            || ($bpTid !== '' && $bpTid === $linkedTaskId)
                            || in_array($linkedTaskId, $noteBpIds, true)
                        )) {
                            $matchesExplicitId = true;
                        }
                        if (!$matchesExplicitId && $blkLinkedCid !== '' && $blkLinkedCid === $cid) {
                            $matchesExplicitId = true;
                        }
                        if (!$matchesExplicitId) {
                            continue;
                        }

                        // Enforce cross-subject isolation even on linked blocks
                        $blkSubj = (string) ($blkInfo['subject_key'] ?? 'general');
                        if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $blkSubj !== 'general' && $blkSubj !== $allowedSubjectKey) {
                            continue;
                        }

                        if ($bid !== '') {
                            $seenLinkedBlockIds[$bid] = true;
                        }
                        $linkedScheduledBlocks++;

                        $compTok = (string) ($blkInfo['completion_token'] ?? '');
                        $isInvalidatedOldCompletion = ($compTok !== '' && isset($invalidatedTokens[$compTok]))
                            || ($minPlannerRevision > 0 && $currentPlannerRev < $minPlannerRevision);
                        if (!empty($blkInfo['is_completed']) && !$isInvalidatedOldCompletion) {
                            $linkedCompletedBlocks++;
                        }
                    }

                    if ($evType === 'planned_work') {
                        if ($linkedCompletedBlocks > 0) {
                            $statusKey = 'self_reported_complete';
                            $statusLabel = 'Self-reported complete';
                            $iconKind = 'document';
                            $sourceLabel = 'Weekly Planner self-report (does not establish mastery)';
                        } elseif ($linkedScheduledBlocks > 0) {
                            $statusKey = 'planned_work';
                            $statusLabel = 'Planned work';
                            $iconKind = 'document';
                            $sourceLabel = 'Scheduled in Weekly Planner';
                        } else {
                            $statusKey = 'planned_unscheduled';
                            $statusLabel = 'Not scheduled yet';
                            $iconKind = 'circle_empty';
                            $sourceLabel = 'Planned work (apply via Plan this week)';
                        }
                    } else {
                        if ($linkedCompletedBlocks > 0) {
                            $statusKey = 'self_reported_complete';
                            $statusLabel = 'Self-reported complete';
                            $iconKind = 'document';
                            $sourceLabel = 'Self-reported in Weekly Planner (unverified until reassessment)';
                        } else {
                            $statusKey = 'self_report_pending';
                            $statusLabel = 'Self-report pending';
                            $iconKind = 'document';
                            $sourceLabel = $linkedScheduledBlocks > 0
                                ? 'Planned in Weekly Planner · awaiting self-report'
                                : 'Self-reported study criterion';
                        }
                    }
                } else {
                    // NO explicit task link: chapter/topic membership may identify relevant recorded activity ONLY,
                    // never automatic criterion completion and never free-text similarity completion.
                    $chapterScheduledBlocks = 0;
                    $chapterCompletedBlocks = 0;
                    $seenBlockIds = [];

                    foreach (($realCtx['planner_blocks'] ?? []) as $blkInfo) {
                        $bid = (string) ($blkInfo['id'] ?? '');
                        if ($bid !== '' && isset($seenBlockIds[$bid])) {
                            continue;
                        }
                        $blkSubj = (string) ($blkInfo['subject_key'] ?? 'general');
                        $blkChapNorm = (string) ($blkInfo['chap_norm'] ?? '');
                        if ($blkChapNorm === '') {
                            continue;
                        }

                        $matchesChapter = false;
                        foreach ($targets as $tgt) {
                            $tSubj = (string) ($tgt['subject_key'] ?? 'general');
                            $tNorm = (string) ($tgt['chap_norm'] ?? '');
                            if ($tNorm === '' || $tNorm !== $blkChapNorm) {
                                continue;
                            }
                            if ($tSubj !== 'general' && $blkSubj !== 'general' && $tSubj !== $blkSubj) {
                                continue;
                            }
                            if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $blkSubj !== 'general' && $blkSubj !== $allowedSubjectKey) {
                                continue;
                            }
                            $matchesChapter = true;
                            break;
                        }
                        if (!$matchesChapter) {
                            continue;
                        }

                        if ($bid !== '') {
                            $seenBlockIds[$bid] = true;
                        }
                        $chapterScheduledBlocks++;

                        $compTok = (string) ($blkInfo['completion_token'] ?? '');
                        $isInvalidatedOldCompletion = ($compTok !== '' && isset($invalidatedTokens[$compTok]))
                            || ($minPlannerRevision > 0 && $currentPlannerRev < $minPlannerRevision);
                        if (!empty($blkInfo['is_completed']) && !$isInvalidatedOldCompletion) {
                            $chapterCompletedBlocks++;
                        }
                    }

                    $chapterCompletedLessons = 0;
                    foreach ($targets as $tgt) {
                        $tSubj = (string) ($tgt['subject_key'] ?? 'general');
                        $effectiveSubj = ($tSubj !== '' && $tSubj !== 'general') ? $tSubj : $allowedSubjectKey;
                        $lessons = $this->matchRealLessonsForChapter(
                            (string) ($tgt['chapter_id'] ?? ''),
                            (string) ($tgt['chapter'] ?? ''),
                            $realCtx,
                            $effectiveSubj
                        );
                        foreach ($lessons as $l) {
                            $lid = (int) ($l['id'] ?? 0);
                            if ($lid > 0 && !empty($realCtx['completed_lessons_by_id'][$lid]) && !isset($invalidatedLessonIds[$lid])) {
                                $chapterCompletedLessons++;
                            }
                        }
                    }

                    if ($chapterCompletedBlocks > 0 || $chapterCompletedLessons > 0) {
                        $statusKey = 'confirmation_pending';
                        $statusLabel = 'Relevant activity recorded · Criterion confirmation pending';
                        $iconKind = 'document';
                        $sourceLabel = 'Topic activity recorded — explicit task link required to confirm criterion completion';
                    } elseif ($evType === 'planned_work') {
                        if ($chapterScheduledBlocks > 0) {
                            $statusKey = 'planned_work';
                            $statusLabel = 'Planned work';
                            $iconKind = 'document';
                            $sourceLabel = 'Scheduled in Weekly Planner (unlinked to specific criterion)';
                        } else {
                            $statusKey = 'planned_unscheduled';
                            $statusLabel = 'Not scheduled yet';
                            $iconKind = 'circle_empty';
                            $sourceLabel = 'Planned work (apply via Plan this week)';
                        }
                    } else {
                        $statusKey = 'self_report_pending';
                        $statusLabel = 'Self-report pending';
                        $iconKind = 'document';
                        $sourceLabel = $chapterScheduledBlocks > 0
                            ? 'Topic work scheduled in Weekly Planner · awaiting explicit confirmation'
                            : 'Self-reported study criterion';
                    }
                }

                $evaluated[] = array_merge($lineageFields, [
                    'criterion_id'          => $cid,
                    'text'                  => $text,
                    'evidence_type'         => $evType,
                    'evidence_source_label' => $sourceLabel,
                    'status_key'            => $statusKey,
                    'status_label'          => $statusLabel,
                    'icon_kind'             => $iconKind,
                    'is_pending'            => true,
                    'is_verified_mastery'   => false,
                ]);
                continue;
            }

            // -----------------------------------------------------------------
            // B. Assessment / Practice Criteria (`independent_reassessment`, `assisted_practice`)
            // -----------------------------------------------------------------
            if ($hasExplicitAssessmentLink) {
                $hasPublishedCheckpoint = false;
                $pendingReassessCount = 0;
                $failedReassessCount = 0;
                $defaultPassingPct = 75.0;
                $eligibleAttempts = [];

                $isCrossSubjectLinkConflict = false;
                if ($linkedCheckpointId !== null && isset($realCtx['checkpoints_by_id'][$linkedCheckpointId])) {
                    $chkSubj = (string) ($realCtx['checkpoints_by_id'][$linkedCheckpointId]['subject_key'] ?? 'general');
                    if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $chkSubj !== 'general' && $chkSubj !== $allowedSubjectKey) {
                        $isCrossSubjectLinkConflict = true;
                    }
                }
                if ($linkedSubTopicId !== null && isset($realCtx['subtopics_by_id'][$linkedSubTopicId])) {
                    $stSubj = (string) ($realCtx['subtopics_by_id'][$linkedSubTopicId]['subject_key'] ?? 'general');
                    if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $stSubj !== 'general' && $stSubj !== $allowedSubjectKey) {
                        $isCrossSubjectLinkConflict = true;
                    }
                }

                if (!$isCrossSubjectLinkConflict) {
                    if ($linkedSubTopicId === null && empty($linkedQuestionIds)) {
                        // Linked directly to a specific `checkpoint_id`
                        $chkMeta = ($linkedCheckpointId !== null) ? ($realCtx['checkpoints_by_id'][$linkedCheckpointId] ?? null) : null;
                        if ($chkMeta !== null) {
                            $hasPublishedCheckpoint = true;
                            if (isset($chkMeta['passing_percentage']) && (float) $chkMeta['passing_percentage'] > 0) {
                                $defaultPassingPct = max($defaultPassingPct, (float) $chkMeta['passing_percentage']);
                            }
                        }
                        if ($linkedCheckpointId !== null && !empty($realCtx['reassess_by_checkpoint_id'][$linkedCheckpointId])) {
                            $hasPublishedCheckpoint = true;
                            $pendingReassessCount += (int) $realCtx['reassess_by_checkpoint_id'][$linkedCheckpointId]['pending'];
                            $failedReassessCount += (int) $realCtx['reassess_by_checkpoint_id'][$linkedCheckpointId]['failed'];
                        }
                        if ($linkedCheckpointId !== null && !empty($realCtx['attempts_list_by_checkpoint_id'][$linkedCheckpointId])) {
                            foreach ($realCtx['attempts_list_by_checkpoint_id'][$linkedCheckpointId] as $candAtt) {
                                $attSubj = (string) ($candAtt['subject_key'] ?? 'general');
                                if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $attSubj !== 'general' && $attSubj !== $allowedSubjectKey) {
                                    continue;
                                }
                                if ((int) ($candAtt['attempt_id'] ?? 0) >= $minAttemptId) {
                                    $eligibleAttempts[] = $candAtt;
                                    break;
                                }
                            }
                        }
                    } else {
                        // Scoped to `linked_sub_topic_id` and/or `linked_question_ids` (optionally intersected with `linked_checkpoint_id`).
                        // Strictly evaluates ONLY questions tagged to that subtopic/question set (never untagged chapter-only questions).
                        $candidateChkIds = [];
                        if ($linkedCheckpointId !== null) {
                            if (isset($realCtx['checkpoints_by_id'][$linkedCheckpointId]) || isset($realCtx['attempts_list_by_checkpoint_id'][$linkedCheckpointId])) {
                                $candidateChkIds[] = $linkedCheckpointId;
                            }
                        } else {
                            $candidateChkIds = array_values(array_unique(array_merge(
                                array_keys($realCtx['checkpoints_by_id'] ?? []),
                                array_keys($realCtx['attempts_list_by_checkpoint_id'] ?? [])
                            )));
                        }

                        $liveMatchingQidsByChk = [];
                        $countedReassessQids = [];
                        foreach ($candidateChkIds as $cChkId) {
                            $cChkMeta = $realCtx['checkpoints_by_id'][$cChkId] ?? null;
                            if ($cChkMeta !== null) {
                                $cChkSubj = (string) ($cChkMeta['subject_key'] ?? 'general');
                                if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $cChkSubj !== 'general' && $cChkSubj !== $allowedSubjectKey) {
                                    continue;
                                }
                            }
                            foreach (($realCtx['questions_by_checkpoint'][$cChkId] ?? []) as $qIdKey => $qMeta) {
                                $qIdInt = (int) $qIdKey;
                                $qSubId = !empty($qMeta['sub_topic_id']) ? (int) $qMeta['sub_topic_id'] : null;
                                $qSubj = (string) ($qMeta['subject_key'] ?? 'general');
                                if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $qSubj !== 'general' && $qSubj !== $allowedSubjectKey) {
                                    continue;
                                }
                                if ($linkedSubTopicId !== null && $qSubId !== $linkedSubTopicId) {
                                    continue;
                                }
                                if (!empty($linkedQuestionIds) && !in_array($qIdInt, $linkedQuestionIds, true)) {
                                    continue;
                                }
                                $liveMatchingQidsByChk[$cChkId][$qIdInt] = true;
                                if ($cChkMeta !== null) {
                                    $hasPublishedCheckpoint = true;
                                    if (isset($cChkMeta['passing_percentage']) && (float) $cChkMeta['passing_percentage'] > 0) {
                                        $defaultPassingPct = max($defaultPassingPct, (float) $cChkMeta['passing_percentage']);
                                    }
                                }
                                if (!isset($countedReassessQids[$qIdInt]) && !empty($realCtx['reassess_by_question_id'][$qIdInt])) {
                                    $countedReassessQids[$qIdInt] = true;
                                    $pendingReassessCount += (int) $realCtx['reassess_by_question_id'][$qIdInt]['pending'];
                                    $failedReassessCount += (int) $realCtx['reassess_by_question_id'][$qIdInt]['failed'];
                                }
                            }
                        }

                        foreach ($candidateChkIds as $cChkId) {
                            $attList = $realCtx['attempts_list_by_checkpoint_id'][$cChkId] ?? [];
                            if (empty($attList)) {
                                continue;
                            }
                            // Take latest completed attempt on this checkpoint with attempt_id >= $minAttemptId
                            $candAtt = null;
                            foreach ($attList as $aItem) {
                                $attSubj = (string) ($aItem['subject_key'] ?? 'general');
                                if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $attSubj !== 'general' && $attSubj !== $allowedSubjectKey) {
                                    continue;
                                }
                                if ((int) ($aItem['attempt_id'] ?? 0) >= $minAttemptId) {
                                    $candAtt = $aItem;
                                    break;
                                }
                            }
                            if ($candAtt === null) {
                                continue;
                            }

                            $matchedQs = [];
                            foreach (($candAtt['questions'] ?? []) as $qItem) {
                                $qIdInt = (int) ($qItem['question_id'] ?? 0);
                                $qSubId = !empty($qItem['sub_topic_id']) ? (int) $qItem['sub_topic_id'] : null;
                                $qSubj = (string) ($qItem['subject_key'] ?? 'general');
                                if ($allowedSubjectKey !== null && $allowedSubjectKey !== 'general' && $qSubj !== 'general' && $qSubj !== $allowedSubjectKey) {
                                    continue;
                                }
                                if ($linkedSubTopicId !== null && $qSubId !== $linkedSubTopicId) {
                                    continue;
                                }
                                if (!empty($linkedQuestionIds) && !in_array($qIdInt, $linkedQuestionIds, true)) {
                                    continue;
                                }
                                $matchedQs[$qIdInt] = $qItem;
                            }

                            $expectedScopedCount = 0;
                            if ($linkedSubTopicId !== null && empty($linkedQuestionIds)) {
                                $snapSubCnt = (int) ($candAtt['snap_subtopic_counts'][$linkedSubTopicId] ?? 0);
                                $liveSubCnt = count($liveMatchingQidsByChk[$cChkId] ?? []);
                                $expectedScopedCount = $snapSubCnt > 0 ? $snapSubCnt : $liveSubCnt;
                            } elseif (!empty($linkedQuestionIds)) {
                                $snapQids = is_array($candAtt['snap_question_ids'] ?? null) ? $candAtt['snap_question_ids'] : [];
                                if (!empty($snapQids)) {
                                    foreach ($snapQids as $sqId) {
                                        if (!in_array((int) $sqId, $linkedQuestionIds, true)) {
                                            continue;
                                        }
                                        if ($linkedSubTopicId !== null) {
                                            $qTag = $candAtt['questions'][(int) $sqId] ?? ($realCtx['question_tags_by_id'][(int) $sqId] ?? []);
                                            if ((int) ($qTag['sub_topic_id'] ?? 0) !== $linkedSubTopicId) {
                                                continue;
                                            }
                                        }
                                        $expectedScopedCount++;
                                    }
                                } else {
                                    $expectedScopedCount = count($liveMatchingQidsByChk[$cChkId] ?? []);
                                }
                            }

                            if (empty($matchedQs) && $expectedScopedCount === 0) {
                                continue;
                            }

                            $scopedTotal = max(count($matchedQs), $expectedScopedCount);
                            if (!empty($linkedQuestionIds) && $linkedCheckpointId === null && $linkedSubTopicId === null) {
                                $scopedTotal = max($scopedTotal, count($linkedQuestionIds));
                            }
                            $scopedIndep = 0;
                            $scopedAssisted = 0;
                            foreach ($matchedQs as $mq) {
                                if (!empty($mq['counts_as_independent_solve'])) {
                                    $scopedIndep++;
                                } elseif (!empty($mq['is_correct']) && in_array($mq['mode'] ?? '', [PracticeLoopRepository::MODE_ASSISTED, PracticeLoopRepository::MODE_SOLUTION_VIEWED], true)) {
                                    $scopedAssisted++;
                                }
                            }

                            $eligibleAttempts[] = [
                                'attempt_id'          => (int) ($candAtt['attempt_id'] ?? 0),
                                'checkpoint_id'       => $cChkId,
                                'total_questions'     => $scopedTotal,
                                'independent_correct' => $scopedIndep,
                                'assisted_correct'    => $scopedAssisted,
                            ];
                        }
                    }
                }

                $completedAttemptsCount = count($eligibleAttempts);
                $thresholdSpec = self::parseReassessmentThreshold($text, $defaultPassingPct);

                $passingAttempt = null;
                $bestAttempt = null;
                $anyAssistedCorrect = 0;
                foreach ($eligibleAttempts as $att) {
                    $anyAssistedCorrect = max($anyAssistedCorrect, (int) ($att['assisted_correct'] ?? 0));
                    if ($bestAttempt === null || (int) $att['independent_correct'] > (int) $bestAttempt['independent_correct']) {
                        $bestAttempt = $att;
                    }
                    if ($passingAttempt === null && self::attemptMeetsThreshold(
                        (int) ($att['independent_correct'] ?? 0),
                        (int) ($att['total_questions'] ?? 0),
                        $thresholdSpec
                    )) {
                        $passingAttempt = $att;
                    }
                }

                $bestIndependentCorrect = $bestAttempt ? (int) $bestAttempt['independent_correct'] : 0;
                $bestAssistedCorrect = $bestAttempt ? max((int) $bestAttempt['assisted_correct'], $anyAssistedCorrect) : 0;
                $bestTotalQuestions = $bestAttempt ? (int) $bestAttempt['total_questions'] : 0;

                if ($evType === 'assisted_practice') {
                    if ($bestAssistedCorrect > 0) {
                        $statusKey = 'assisted_practice';
                        $statusLabel = 'Assisted practice recorded';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Practice loop (hints/solutions used — distinct from independent mastery)';
                    } elseif (!$hasPublishedCheckpoint) {
                        $statusKey = 'reassessment_unavailable';
                        $statusLabel = 'No practice checkpoint yet';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Curriculum gap: no published checkpoint for this linked target yet';
                    } else {
                        $statusKey = 'not_attempted';
                        $statusLabel = 'Not attempted';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Practice checkpoint';
                    }
                } else {
                    if (!$hasPublishedCheckpoint && $completedAttemptsCount === 0 && $pendingReassessCount === 0 && $failedReassessCount === 0) {
                        $statusKey = 'reassessment_unavailable';
                        $statusLabel = 'Not attempted · No reassessment yet';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Independent reassessment (not published for this linked target yet)';
                    } elseif ($pendingReassessCount > 0 || $failedReassessCount > 0) {
                        $statusKey = 'reassessment_pending';
                        $statusLabel = 'Pending reassessment';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Independent reassessment queue (' . ($pendingReassessCount + $failedReassessCount) . ' pending)';
                    } elseif ($completedAttemptsCount === 0) {
                        $statusKey = 'not_attempted';
                        $statusLabel = 'Not attempted';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Independent reassessment';
                    } elseif ($passingAttempt !== null) {
                        $passIndep = (int) $passingAttempt['independent_correct'];
                        $passTotal = (int) $passingAttempt['total_questions'];
                        $ratioText = ($passTotal > 0) ? " ({$passIndep}/{$passTotal})" : '';
                        $statusKey = 'independent_verified';
                        $statusLabel = "Independent reassessment passed{$ratioText}";
                        $iconKind = 'verified_check';
                        $sourceLabel = 'Verified independent reassessment (no hints or solutions)';
                    } elseif ($bestAssistedCorrect > 0) {
                        $statusKey = 'assisted_practice';
                        $statusLabel = "Assisted practice ({$bestIndependentCorrect}/" . max(1, $bestTotalQuestions) . ' independent)';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Practice loop: hints/solution used — independent reassessment still pending';
                    } else {
                        $statusKey = 'reassessment_pending';
                        $statusLabel = "Pending ({$bestIndependentCorrect}/" . max(1, $bestTotalQuestions) . ' independent)';
                        $iconKind = 'circle_empty';
                        $sourceLabel = 'Independent reassessment attempt below target';
                    }
                }
            } else {
                // NO explicit checkpoint / subtopic / question-set link:
                // Chapter/topic membership may identify relevant recorded assessment evidence ONLY,
                // never automatic criterion completion or independent verification.
                $matchedLessonIds = [];
                foreach ($targets as $tgt) {
                    $tSubj = (string) ($tgt['subject_key'] ?? 'general');
                    $effectiveSubj = ($tSubj !== '' && $tSubj !== 'general') ? $tSubj : $allowedSubjectKey;
                    $lessons = $this->matchRealLessonsForChapter(
                        (string) ($tgt['chapter_id'] ?? ''),
                        (string) ($tgt['chapter'] ?? ''),
                        $realCtx,
                        $effectiveSubj
                    );
                    foreach ($lessons as $l) {
                        $matchedLessonIds[(int) $l['id']] = true;
                    }
                }

                $hasChapterPublishedCheckpoint = false;
                $chapterPendingReassess = 0;
                $chapterFailedReassess = 0;
                $chapterFreshAttempts = 0;

                foreach (array_keys($matchedLessonIds) as $lid) {
                    if (!empty($realCtx['has_pub_chk_by_lesson'][$lid])) {
                        $hasChapterPublishedCheckpoint = true;
                    }
                    if (!empty($realCtx['reassess_by_lesson_id'][$lid])) {
                        $hasChapterPublishedCheckpoint = true;
                        $chapterPendingReassess += (int) $realCtx['reassess_by_lesson_id'][$lid]['pending'];
                        $chapterFailedReassess += (int) $realCtx['reassess_by_lesson_id'][$lid]['failed'];
                    }
                    if (!empty($realCtx['attempts_list_by_lesson_id'][$lid])) {
                        foreach ($realCtx['attempts_list_by_lesson_id'][$lid] as $candAtt) {
                            if ((int) ($candAtt['attempt_id'] ?? 0) >= $minAttemptId) {
                                $chapterFreshAttempts++;
                                break;
                            }
                        }
                    }
                }

                if ($chapterFreshAttempts > 0 || $chapterPendingReassess > 0 || $chapterFailedReassess > 0) {
                    $statusKey = 'confirmation_pending';
                    $statusLabel = 'Relevant activity recorded · Criterion confirmation pending';
                    $iconKind = 'circle_empty';
                    $sourceLabel = 'Topic assessment activity recorded — explicit checkpoint or question-set link required to verify criterion';
                } elseif (!$hasChapterPublishedCheckpoint) {
                    $statusKey = 'reassessment_unavailable';
                    $statusLabel = ($evType === 'assisted_practice')
                        ? 'No practice checkpoint yet'
                        : 'Not attempted · No reassessment yet';
                    $iconKind = 'circle_empty';
                    $sourceLabel = ($evType === 'assisted_practice')
                        ? 'Curriculum gap: no published checkpoint for this topic yet'
                        : 'Independent reassessment (not published for this topic yet)';
                } else {
                    $statusKey = 'not_attempted';
                    $statusLabel = 'Not attempted';
                    $iconKind = 'circle_empty';
                    $sourceLabel = ($evType === 'assisted_practice') ? 'Practice checkpoint' : 'Independent reassessment';
                }
            }

            $evaluated[] = array_merge($lineageFields, [
                'criterion_id'          => $cid,
                'text'                  => $text,
                'evidence_type'         => $evType,
                'evidence_source_label' => $sourceLabel,
                'status_key'            => $statusKey,
                'status_label'          => $statusLabel,
                'icon_kind'             => $iconKind, // 'circle_empty' | 'document' | 'verified_check' (checked ONLY for independent_verified!)
                'is_pending'            => ($statusKey !== 'independent_verified'),
                'is_verified_mastery'   => ($statusKey === 'independent_verified'),
            ]);
        }

        return $evaluated;
    }

    /**
     * Resolve explicit subject and canonical syllabus chapters/topics/subtopics mentioned in `$text`.
     *
     * @return array{explicit_subject_key:?string,matched_targets:array<int,array<string,string>>}
     */
    protected function resolveAcademicTargetsFromText(
        string $text,
        array $realCtx,
        ?string $preferredSubjectKey = null
    ): array {
        $haystack = ' ' . trim((string) preg_replace('/[^a-z0-9]+/i', ' ', strtolower($text))) . ' ';
        if (trim($haystack) === '') {
            return ['explicit_subject_key' => null, 'matched_targets' => []];
        }

        $explicitSubjs = [];
        if (preg_match('/\b(physics)\b/i', $text)) {
            $explicitSubjs['physics'] = true;
        }
        if (preg_match('/\b(chemistry|organic\s+chemistry|inorganic\s+chemistry|physical\s+chemistry)\b/i', $text)) {
            $explicitSubjs['chemistry'] = true;
        }
        if (preg_match('/\b(mathematics|maths|math)\b/i', $text)) {
            $explicitSubjs['mathematics'] = true;
        }
        if (preg_match('/\b(biology|botany|zoology)\b/i', $text)) {
            $explicitSubjs['biology'] = true;
        }
        $explicitSubjectKey = (count($explicitSubjs) === 1) ? (string) array_key_first($explicitSubjs) : null;

        $candidatesByKey = [];
        foreach (($realCtx['master_chapters'] ?? []) as $mc) {
            foreach (($mc['phrases'] ?? []) as $ph) {
                if ($ph !== '' && str_contains($haystack, ' ' . $ph . ' ')) {
                    $uKey = $mc['subject_key'] . '::' . $mc['chap_norm'];
                    $candidatesByKey[$uKey] = [
                        'subject_key' => (string) $mc['subject_key'],
                        'chapter_id'  => (string) $mc['chapter_id'],
                        'chapter'     => (string) $mc['chapter'],
                        'chap_norm'   => (string) $mc['chap_norm'],
                    ];
                    break;
                }
            }
        }

        foreach (($realCtx['topics_by_id'] ?? []) as $tp) {
            $ph = (string) ($tp['phrase'] ?? '');
            if ($ph !== '' && strlen($ph) >= 4 && str_contains($haystack, ' ' . $ph . ' ')) {
                $uKey = $tp['subject_key'] . '::' . $tp['chap_norm'];
                if (!isset($candidatesByKey[$uKey])) {
                    $candidatesByKey[$uKey] = [
                        'subject_key' => (string) $tp['subject_key'],
                        'chapter_id'  => (string) ($tp['chapter_key'] !== '' ? $tp['chapter_key'] : md5((string) $tp['topic_name'])),
                        'chapter'     => (string) $tp['topic_name'],
                        'chap_norm'   => (string) $tp['chap_norm'],
                    ];
                }
            }
        }

        foreach (($realCtx['subtopics_list'] ?? []) as $st) {
            $ph = (string) ($st['phrase'] ?? '');
            if ($ph !== '' && strlen($ph) >= 4 && str_contains($haystack, ' ' . $ph . ' ')) {
                $uKey = $st['subject_key'] . '::' . $st['chap_norm'];
                if (!isset($candidatesByKey[$uKey])) {
                    $candidatesByKey[$uKey] = [
                        'subject_key' => (string) $st['subject_key'],
                        'chapter_id'  => (string) $st['chapter_id'],
                        'chapter'     => (string) $st['chapter'],
                        'chap_norm'   => (string) $st['chap_norm'],
                    ];
                }
            }
        }

        $matched = array_values($candidatesByKey);
        if (count($matched) > 1) {
            $filterSubj = $explicitSubjectKey ?? $preferredSubjectKey;
            if ($filterSubj !== null && $filterSubj !== '' && $filterSubj !== 'general') {
                $filtered = array_values(array_filter(
                    $matched,
                    static fn($m) => ($m['subject_key'] ?? '') === $filterSubj
                ));
                if (!empty($filtered)) {
                    $matched = $filtered;
                }
            }
        }

        return [
            'explicit_subject_key' => $explicitSubjectKey,
            'matched_targets'      => $matched,
        ];
    }

    /**
     * Resolve whether a milestone criterion maps to an authoritative syllabus/planner/reassessment scope
     * and enforce strict subject/topic isolation. Unmapped custom criteria return `is_mapped => false`.
     * Free-text similarity to planner tasks NEVER establishes scope or completion.
     *
     * @return array{is_mapped:bool,subject_key:?string,targets:array<int,array<string,string>>}
     */
    protected function resolveCriterionEvaluationScope(
        array $rc,
        string $text,
        string $evType,
        array $phaseTopicInfos,
        array $realCtx,
        ?string $milestoneSubjectKey,
        array $msMatchedTargets,
        bool $hasExplicitLink = false
    ): array {
        $isDefaultGenerated = array_key_exists('is_custom', $rc) && ($rc['is_custom'] === false);

        if ($isDefaultGenerated && !empty($rc['is_phase_wide_default'])) {
            $targets = [];
            foreach ($phaseTopicInfos as $pt) {
                $ptSubj = (string) ($pt['subject_key'] ?? 'general');
                if ($milestoneSubjectKey !== null && $ptSubj !== 'general' && $ptSubj !== $milestoneSubjectKey) {
                    continue;
                }
                $targets[] = [
                    'subject_key' => $ptSubj,
                    'chapter_id'  => (string) ($pt['chapter_id'] ?? ''),
                    'chapter'     => (string) ($pt['chapter'] ?? ''),
                    'chap_norm'   => (string) ($pt['chap_norm'] ?? ChapterPriorityEngine::normalizeChapterName((string) ($pt['chapter'] ?? ''))),
                ];
            }
            return [
                'is_mapped'   => !empty($targets) || $hasExplicitLink,
                'subject_key' => $milestoneSubjectKey,
                'targets'     => $targets,
            ];
        }

        // Reject offline/external/untracked custom study descriptions so they remain honestly pending
        if (!$isDefaultGenerated && preg_match('/\b(offline|physical\s+binder|handwritten|flashcards?|binder|notebook|coaching\s+worksheet|coaching\s+sheet|coaching\s+module|study\s+partner|irodov|hc\s*verma|hcv|cengage|ncert\s+highlighting|on\s+paper|printed\s+sheet)\b/i', $text)) {
            return ['is_mapped' => false, 'subject_key' => $milestoneSubjectKey, 'targets' => []];
        }

        // Explicit structured chapter metadata on criterion (`target_chapter` / `target_subject`)
        $tChap = trim((string) ($rc['target_chapter'] ?? ''));
        if ($tChap !== '') {
            $tSubjKey = self::resolveSubjectKey((string) ($rc['target_subject'] ?? ''));
            if ($milestoneSubjectKey !== null && $tSubjKey !== 'general' && $tSubjKey !== $milestoneSubjectKey) {
                return ['is_mapped' => false, 'subject_key' => $milestoneSubjectKey, 'targets' => []];
            }
            return [
                'is_mapped'   => true,
                'subject_key' => $tSubjKey !== 'general' ? $tSubjKey : $milestoneSubjectKey,
                'targets'     => [[
                    'subject_key' => $tSubjKey,
                    'chapter_id'  => (string) ($rc['target_chapter_id'] ?? md5($tChap)),
                    'chapter'     => $tChap,
                    'chap_norm'   => ChapterPriorityEngine::normalizeChapterName($tChap),
                ]],
            ];
        }

        $critScope = $this->resolveAcademicTargetsFromText($text, $realCtx, $milestoneSubjectKey);
        $critExplicitSubj = $critScope['explicit_subject_key'];
        $rawCritTargets = $critScope['matched_targets'];

        // Cross-subject conflict guard (e.g., Chemistry criterion inside a Physics milestone)
        if ($milestoneSubjectKey !== null && $critExplicitSubj !== null && $critExplicitSubj !== $milestoneSubjectKey) {
            return ['is_mapped' => false, 'subject_key' => $milestoneSubjectKey, 'targets' => []];
        }

        $effectiveSubjectKey = $critExplicitSubj ?? $milestoneSubjectKey;
        $critTargets = $rawCritTargets;
        if ($effectiveSubjectKey !== null) {
            $critTargets = array_values(array_filter(
                $critTargets,
                static fn($t) => ($t['subject_key'] ?? 'general') === 'general' || ($t['subject_key'] ?? '') === $effectiveSubjectKey
            ));
            if (!empty($rawCritTargets) && empty($critTargets)) {
                return ['is_mapped' => false, 'subject_key' => $effectiveSubjectKey, 'targets' => []];
            }
        }
        if ($effectiveSubjectKey === null && !empty($critTargets)) {
            $uSubjs = array_values(array_unique(array_filter(
                array_column($critTargets, 'subject_key'),
                static fn($s) => is_string($s) && $s !== '' && $s !== 'general'
            )));
            if (count($uSubjs) === 1) {
                $effectiveSubjectKey = $uSubjs[0];
            }
        }

        // An explicitly linked criterion (linked_task_id / linked_checkpoint_id / linked_sub_topic_id / linked_question_ids)
        // is directly mapped to its intended target (subject isolation is still enforced against $effectiveSubjectKey).
        if ($hasExplicitLink) {
            return [
                'is_mapped'   => true,
                'subject_key' => $effectiveSubjectKey,
                'targets'     => !empty($critTargets) ? $critTargets : $msMatchedTargets,
            ];
        }

        if (!empty($critTargets)) {
            if (in_array($evType, ['independent_reassessment', 'assisted_practice'], true)) {
                $hasAssessmentPattern = (bool) preg_match(
                    '/\b(reassessments?|checkpoints?|questions?|problems?|quiz|quizzes|tests?|attempts?|solve|answer|score|pass|accuracy)\b/i',
                    $text
                );
                if (!$hasAssessmentPattern) {
                    return ['is_mapped' => false, 'subject_key' => $effectiveSubjectKey, 'targets' => []];
                }
            }
            return [
                'is_mapped'   => true,
                'subject_key' => $effectiveSubjectKey,
                'targets'     => $critTargets,
            ];
        }

        // Reject explicit "on <unknown topic>" / "for <unknown topic>" clauses that did not match any syllabus topic
        if (preg_match('/\b(?:on|for)\s+([a-z][a-z0-9\s\-]{3,40})/i', $text, $mClause)) {
            $clauseLow = trim(strtolower($mClause[1]));
            if (!preg_match('/^(time|first|the\s+first|each|every|all|this|your|my|reassessment|checkpoint|schedule|target|exam|jee|neet)\b/', $clauseLow)) {
                return ['is_mapped' => false, 'subject_key' => $effectiveSubjectKey, 'targets' => []];
            }
        }

        if (in_array($evType, ['independent_reassessment', 'assisted_practice'], true)) {
            $hasAssessmentPattern = (bool) preg_match(
                '/\b(reassessments?|checkpoints?|questions?|problems?|quiz|quizzes|tests?|attempts?|solve|answer|score|pass|accuracy)\b/i',
                $text
            );
            if (!$hasAssessmentPattern) {
                return ['is_mapped' => false, 'subject_key' => $effectiveSubjectKey, 'targets' => []];
            }
        }

        if (count($msMatchedTargets) === 1) {
            return [
                'is_mapped'   => true,
                'subject_key' => $effectiveSubjectKey ?? ($msMatchedTargets[0]['subject_key'] ?? null),
                'targets'     => $msMatchedTargets,
            ];
        }

        if ($critExplicitSubj !== null) {
            $subjPhaseTargets = [];
            foreach ($phaseTopicInfos as $pt) {
                if (($pt['subject_key'] ?? '') === $critExplicitSubj) {
                    $subjPhaseTargets[] = [
                        'subject_key' => $critExplicitSubj,
                        'chapter_id'  => (string) ($pt['chapter_id'] ?? ''),
                        'chapter'     => (string) ($pt['chapter'] ?? ''),
                        'chap_norm'   => (string) ($pt['chap_norm'] ?? ''),
                    ];
                }
            }
            if (!empty($subjPhaseTargets)) {
                return [
                    'is_mapped'   => true,
                    'subject_key' => $critExplicitSubj,
                    'targets'     => $subjPhaseTargets,
                ];
            }
        }

        return ['is_mapped' => false, 'subject_key' => $effectiveSubjectKey, 'targets' => []];
    }

    /**
     * Parse exact independent-reassessment requirement from criterion text (e.g. `4/4`, `3 of 4`, `4 out of 4`, `100%`, `all 4`, `all`).
     *
     * @return array{mode:string,numerator?:int,denominator?:int,percentage?:float,min_count?:int,ratio?:float}
     */
    protected static function parseReassessmentThreshold(string $text, float $defaultPassingPct = 75.0): array {
        if (preg_match('/\b(\d+)\s*(?:\/|of|out\s+of)\s*(\d+)\b/i', $text, $mFrac)) {
            $num = (int) $mFrac[1];
            $den = (int) $mFrac[2];
            if ($den <= 0 || $num > $den || $num <= 0) {
                return ['mode' => 'impossible'];
            }
            return [
                'mode'        => 'fraction',
                'numerator'   => $num,
                'denominator' => $den,
            ];
        }

        if (preg_match('/\b(\d+(?:\.\d+)?)\s*(?:%|percent\b)/i', $text, $mPct)) {
            $pct = (float) $mPct[1];
            if ($pct <= 0 || $pct > 100.0) {
                return $pct > 100.0 ? ['mode' => 'impossible'] : ['mode' => 'default', 'ratio' => max(0.75, $defaultPassingPct / 100.0)];
            }
            return [
                'mode'       => 'percentage',
                'percentage' => $pct,
            ];
        }

        if (preg_match('/\ball\s+(\d+)\b/i', $text, $mAllN)) {
            $n = (int) $mAllN[1];
            return $n > 0 ? ['mode' => 'all_n', 'min_count' => $n] : ['mode' => 'impossible'];
        }

        if (preg_match('/\b(?:solve|answer|get|pass|complete)\s+(?:all|every)\b|\b(?:full\s+marks|zero\s+mistakes|no\s+mistakes|perfect\s+score)\b/i', $text)) {
            return ['mode' => 'all'];
        }

        if (preg_match('/\b(?:at\s+least\s+|solve\s+|answer\s+)(\d+)\s+(?:independent\s+)?(?:reassessment\s+|checkpoint\s+)?(?:questions?|problems?|items?)\b/i', $text, $mCnt)) {
            $cnt = (int) $mCnt[1];
            if ($cnt > 0) {
                return [
                    'mode'      => 'count',
                    'min_count' => $cnt,
                    'ratio'     => max(0.75, $defaultPassingPct / 100.0),
                ];
            }
        }

        return [
            'mode'  => 'default',
            'ratio' => max(0.75, $defaultPassingPct / 100.0),
        ];
    }

    /**
     * Evaluate whether a single checkpoint attempt's independent score satisfies `$spec`.
     */
    protected static function attemptMeetsThreshold(int $indepCorrect, int $totalQuestions, array $spec): bool {
        if ($totalQuestions <= 0 || $indepCorrect < 0) {
            return false;
        }
        $mode = $spec['mode'] ?? 'default';
        if ($mode === 'impossible') {
            return false;
        }
        if ($mode === 'fraction') {
            $reqNum = (int) ($spec['numerator'] ?? 1);
            $reqDen = max(1, (int) ($spec['denominator'] ?? 1));
            $reqRatio = $reqNum / $reqDen;
            return ($indepCorrect >= $reqNum) && ((($indepCorrect / $totalQuestions) + 1e-9) >= $reqRatio);
        }
        if ($mode === 'percentage') {
            $reqPct = (float) ($spec['percentage'] ?? 75.0);
            return ((($indepCorrect / $totalQuestions) * 100.0) + 1e-9) >= $reqPct;
        }
        if ($mode === 'all_n') {
            $reqN = (int) ($spec['min_count'] ?? 1);
            return ($totalQuestions >= $reqN) && ($indepCorrect === $totalQuestions) && ($indepCorrect >= $reqN);
        }
        if ($mode === 'all') {
            return $indepCorrect === $totalQuestions;
        }
        if ($mode === 'count') {
            $reqCnt = (int) ($spec['min_count'] ?? 1);
            $reqRatio = (float) ($spec['ratio'] ?? 0.75);
            return ($indepCorrect >= $reqCnt) && ((($indepCorrect / $totalQuestions) + 1e-9) >= $reqRatio);
        }

        $reqRatio = (float) ($spec['ratio'] ?? 0.75);
        return (($indepCorrect / $totalQuestions) + 1e-9) >= $reqRatio;
    }

    /**
     * Sanitize student-edited phase plans submitted via POST /blueprint/save.
     * Client-supplied status fields are stripped so completion/mastery can never be spoofed.
     */
    protected function sanitizeSubmittedPhasePlans(array $rawPhases): array {
        $clean = [];
        foreach ($rawPhases as $idx => $rp) {
            if (!is_array($rp)) continue;
            $pNum = isset($rp['phase_num']) ? (int) $rp['phase_num'] : ($idx + 1);
            if ($pNum < 1 || $pNum > 3) continue;

            $priorities = [];
            if (isset($rp['priorities']) && is_array($rp['priorities'])) {
                foreach (array_slice($rp['priorities'], 0, 8) as $pr) {
                    if (!is_array($pr)) continue;
                    $chap = mb_substr(trim(sanitize_text_field((string) ($pr['chapter'] ?? ($pr['display_topic'] ?? '')))), 0, 140);
                    if ($chap === '') continue;
                    $subj = mb_substr(trim(sanitize_text_field((string) ($pr['subject'] ?? 'Physics'))), 0, 40);
                    $priorities[] = [
                        'chapter_id'       => !empty($pr['chapter_id']) ? sanitize_text_field((string) $pr['chapter_id']) : md5($chap),
                        'subject'          => $subj !== '' ? $subj : 'Physics',
                        'chapter'          => $chap,
                        'display_topic'    => self::cleanDisplayTopicName($chap),
                        'recommended_work' => mb_substr(trim(sanitize_text_field((string) ($pr['recommended_work'] ?? ''))), 0, 100),
                        'reason'           => mb_substr(trim(sanitize_text_field((string) ($pr['reason'] ?? ''))), 0, 220),
                    ];
                }
            }

            $msIn = is_array($rp['milestone'] ?? null) ? $rp['milestone'] : [];
            $criteria = [];
            if (isset($msIn['criteria']) && is_array($msIn['criteria'])) {
                foreach (array_slice($msIn['criteria'], 0, 6) as $cIdx => $cr) {
                    if (!is_array($cr)) continue;
                    $cText = mb_substr(trim(sanitize_text_field((string) ($cr['text'] ?? ''))), 0, 200);
                    if ($cText === '') continue;
                    $evType = in_array($cr['evidence_type'] ?? '', ['planned_work', 'self_report', 'independent_reassessment', 'assisted_practice'], true)
                        ? (string) $cr['evidence_type']
                        : 'self_report';
                    $normLinks = self::normalizeCriterionLinks($cr);
                    $hasExplicitLinkFields = array_key_exists('linked_task_id', $cr)
                        || array_key_exists('linked_planner_task_id', $cr)
                        || array_key_exists('linked_blueprint_task_id', $cr)
                        || array_key_exists('linked_checkpoint_id', $cr)
                        || array_key_exists('linked_sub_topic_id', $cr)
                        || array_key_exists('linked_subtopic_id', $cr)
                        || array_key_exists('linked_question_ids', $cr);
                    $tSubjIn = isset($cr['target_subject']) && is_scalar($cr['target_subject'])
                        ? mb_substr(trim(sanitize_text_field((string) $cr['target_subject'])), 0, 40)
                        : '';
                    $tChapIn = isset($cr['target_chapter']) && is_scalar($cr['target_chapter'])
                        ? mb_substr(trim(sanitize_text_field((string) $cr['target_chapter'])), 0, 140)
                        : '';
                    $tChapIdIn = isset($cr['target_chapter_id']) && is_scalar($cr['target_chapter_id'])
                        ? mb_substr(trim(sanitize_text_field((string) $cr['target_chapter_id'])), 0, 80)
                        : '';

                    $criteria[] = array_merge([
                        'criterion_id'             => !empty($cr['criterion_id']) ? sanitize_key((string) $cr['criterion_id']) : "p{$pNum}_c" . ($cIdx + 1),
                        'text'                     => $cText,
                        'evidence_type'            => $evType,
                        'target_subject'           => $tSubjIn !== '' ? $tSubjIn : null,
                        'target_chapter'           => $tChapIn !== '' ? $tChapIn : null,
                        'target_chapter_id'        => $tChapIdIn !== '' ? $tChapIdIn : null,
                        'has_explicit_link_fields' => $hasExplicitLinkFields,
                        'link_confirmed'           => !empty($cr['link_confirmed']),
                    ], $normLinks);
                }
            }

            $tDate = isset($msIn['target_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string) $msIn['target_date']))
                ? trim((string) $msIn['target_date'])
                : null;

            $clean[] = [
                'phase_num'     => $pNum,
                'title'         => mb_substr(trim(sanitize_text_field((string) ($rp['title'] ?? ''))), 0, 80),
                'summary'       => mb_substr(trim(sanitize_text_field((string) ($rp['summary'] ?? ''))), 0, 200),
                'is_customized' => array_key_exists('is_customized', $rp) ? !empty($rp['is_customized']) : true,
                'priorities'    => $priorities,
                'milestone'     => [
                    'title'       => mb_substr(trim(sanitize_text_field((string) ($msIn['title'] ?? ''))), 0, 140),
                    'target_date' => $tDate,
                    'criteria'    => $criteria,
                ],
            ];
        }
        return $clean;
    }

    /**
     * Strip live-evaluated status/link fields before persisting `phase_plans` to `wp_cnm_universal_tool_states`
     * while preserving criterion-change lineage (`criterion_sig`, `is_custom`, `target_*`, `linked_*`, `min_*`, `invalidated_*`)
     * so reloads always re-evaluate live ratings, entitlements, and reassessment outcomes cleanly without reusing invalidated outcomes.
     */
    protected function stripDerivedFieldsFromPhasePlans(array $phasePlans): array {
        $stored = [];
        foreach ($phasePlans as $pp) {
            $prios = [];
            foreach (($pp['priorities'] ?? []) as $pr) {
                $prios[] = [
                    'chapter_id'       => $pr['chapter_id'] ?? null,
                    'subject'          => $pr['subject'] ?? 'Physics',
                    'chapter'          => $pr['chapter'] ?? ($pr['display_topic'] ?? ''),
                    'display_topic'    => $pr['display_topic'] ?? '',
                    'recommended_work' => $pr['recommended_work'] ?? '',
                    'reason'           => $pr['reason'] ?? '',
                ];
            }
            $crits = [];
            foreach (($pp['milestone']['criteria'] ?? []) as $cr) {
                $cText = (string) ($cr['text'] ?? '');
                $cEv = (string) ($cr['evidence_type'] ?? 'self_report');
                $normLinks = self::normalizeCriterionLinks(is_array($cr) ? $cr : []);
                $crits[] = [
                    'criterion_id'            => $cr['criterion_id'] ?? '',
                    'text'                    => $cText,
                    'evidence_type'           => $cEv,
                    'criterion_sig'           => !empty($cr['criterion_sig'])
                        ? (string) $cr['criterion_sig']
                        : self::computeCriterionSignature($cText, $cEv),
                    'is_custom'               => array_key_exists('is_custom', $cr) ? !empty($cr['is_custom']) : true,
                    'target_subject'          => $cr['target_subject'] ?? null,
                    'target_chapter_id'       => $cr['target_chapter_id'] ?? null,
                    'target_chapter'          => $cr['target_chapter'] ?? null,
                    'is_phase_wide_default'   => !empty($cr['is_phase_wide_default']),
                    'linked_task_id'          => $normLinks['linked_task_id'],
                    'linked_checkpoint_id'    => $normLinks['linked_checkpoint_id'],
                    'linked_sub_topic_id'     => $normLinks['linked_sub_topic_id'],
                    'linked_question_ids'     => $normLinks['linked_question_ids'],
                    'min_planner_revision'    => (int) ($cr['min_planner_revision'] ?? 0),
                    'min_attempt_id'          => (int) ($cr['min_attempt_id'] ?? 0),
                    'invalidated_completions' => is_array($cr['invalidated_completions'] ?? null)
                        ? array_values($cr['invalidated_completions'])
                        : [],
                    'invalidated_lesson_ids'  => is_array($cr['invalidated_lesson_ids'] ?? null)
                        ? array_values(array_map('intval', $cr['invalidated_lesson_ids']))
                        : [],
                ];
            }
            $stored[] = [
                'phase_num'     => (int) ($pp['phase_num'] ?? 1),
                'title'         => (string) ($pp['title'] ?? ''),
                'summary'       => (string) ($pp['summary'] ?? ''),
                'is_customized' => !empty($pp['is_customized']),
                'priorities'    => $prios,
                'milestone'     => [
                    'title'       => (string) ($pp['milestone']['title'] ?? ''),
                    'target_date' => $pp['milestone']['target_date'] ?? null,
                    'criteria'    => $crits,
                ],
            ];
        }
        return $stored;
    }

    /**
     * Build Capacity Card ("Your weekly commitment"):
     * - Available study time, committed time (actually scheduled in `power_planner` for the 7-day window), and buffer.
     * - Progress graphic percentages (`committed_bar_pct`, `buffer_bar_pct`, `overflow_bar_pct`) EXACTLY match their numbers
     *   and include `graphic_measure_label` describing explicitly that it measures planned weekly capacity, NOT completed work or mastery.
     * - Clearly separates `completed_work` (self-reported completed planner blocks + recorded Focus Block timer hours).
     */
    protected function buildCapacityCard(
        int $studentId,
        array $assumptions,
        array $capacitySummary,
        array $evidence,
        string $windowStartStr
    ): array {
        $hasExplicitAvail = !empty($assumptions['has_explicit_availability']);
        $availMinutes = $hasExplicitAvail ? (int) ($capacitySummary['declared_available_minutes'] ?? 0) : null;
        $availHours = $availMinutes !== null ? round($availMinutes / 60, 1) : null;
        $bufferPct = (float) ($assumptions['buffer_pct'] ?? 15.0);
        $bufferMinutes = $availMinutes !== null ? (int) ($capacitySummary['buffer_minutes'] ?? 0) : null;
        $bufferHours = $bufferMinutes !== null ? round($bufferMinutes / 60, 1) : null;

        // Inspect actual scheduled blocks in power_planner across the 7-day window [windowStartStr .. windowStartStr+6]
        $committedMinutes = 0;
        $scheduledTasksCount = 0;
        $selfReportedDoneCount = 0;
        $selfReportedDoneMinutes = 0;

        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded['planner']) && is_array($pState->data_decoded['planner'])) {
                $pMap = $pState->data_decoded['planner'];
                $wStart = new DateTimeImmutable($windowStartStr, $this->timezone);
                $seenIds = [];
                for ($d = 0; $d < 7; $d++) {
                    $dKey = $wStart->modify("+{$d} days")->format('Y-m-d');
                    foreach (($pMap[$dKey]['blocks'] ?? []) as $idx => $blk) {
                        if (!is_array($blk) || strtolower((string) ($blk['status'] ?? '')) === 'cancelled') {
                            continue;
                        }
                        $bid = !empty($blk['id']) ? (string) $blk['id'] : "{$dKey}_{$idx}";
                        if (isset($seenIds[$bid])) continue;
                        $seenIds[$bid] = true;

                        $dur = isset($blk['duration']) && is_numeric($blk['duration']) ? max(0, (int) $blk['duration']) : 0;
                        $committedMinutes += $dur;
                        $scheduledTasksCount++;
                        $isDone = !empty($blk['is_completed']) || in_array(strtolower((string) ($blk['status'] ?? '')), ['completed', 'done', 'complete'], true);
                        if ($isDone) {
                            $selfReportedDoneCount++;
                            $selfReportedDoneMinutes += $dur;
                        }
                    }
                }
            }
        } catch (Throwable $e) {}

        $committedHours = round($committedMinutes / 60, 1);
        $recordedFocusHours = (float) ($evidence['inputs']['recorded_study']['timer_hours_last_7_days'] ?? 0.0);

        $fmtHrs = static function (?float $h): string {
            if ($h === null) return 'Not set';
            $formatted = rtrim(rtrim(number_format($h, 1), '0'), '.');
            return "{$formatted}h";
        };

        $isOverloaded = false;
        $allocationPct = null;
        $committedBarPct = 0.0;
        $bufferBarPct = 0.0;
        $unallocatedHours = null;

        if ($availMinutes === null) {
            $bufferLine = 'Weekly study hours not set yet.';
            $sourceLine = 'Set your weekly hours to compare scheduled tasks against capacity.';
            $graphicMeasureLabel = 'Planning capacity meter inactive until weekly study hours are set.';
        } elseif ($availMinutes <= 0) {
            $isOverloaded = ($committedMinutes > 0);
            $allocationPct = $isOverloaded ? 100.0 : 0.0;
            $committedBarPct = $isOverloaded ? 100.0 : 0.0;
            $bufferLine = $isOverloaded
                ? ($fmtHrs($committedHours) . ' committed above 0h saved availability.')
                : '0h weekly study availability saved.';
            $sourceLine = 'Based on your saved availability.';
            $graphicMeasureLabel = "Measures planned schedule only: {$fmtHrs($committedHours)} committed of 0h available.";
        } else {
            $rawPct = round(($committedMinutes / $availMinutes) * 100, 1);
            $allocationPct = $rawPct;
            if ($committedMinutes > $availMinutes) {
                $isOverloaded = true;
                $committedBarPct = 100.0;
                $bufferBarPct = 0.0;
                $excessHrs = round(($committedMinutes - $availMinutes) / 60, 1);
                $bufferLine = "Overcommitted by {$fmtHrs($excessHrs)} — no buffer remaining.";
            } else {
                $committedBarPct = $rawPct;
                $remainingMin = max(0, $availMinutes - $committedMinutes);
                $effectiveBufMin = min($remainingMin, (int) $bufferMinutes);
                $bufferBarPct = round(($effectiveBufMin / $availMinutes) * 100, 1);
                $unallocatedHours = round($remainingMin / 60, 1);
                $bufferLine = "{$fmtHrs($bufferHours)} reserved for catch-up and rest"
                    . ($unallocatedHours > $bufferHours ? (' · ' . $fmtHrs(round($unallocatedHours - $bufferHours, 1)) . ' open to plan.') : '.');
            }
            $sourceLine = 'Based on your saved availability (' . $assumptions['availability_source'] . ').';
            $graphicMeasureLabel = "Planning allocation: {$fmtHrs($committedHours)} committed of {$fmtHrs($availHours)} available ({$rawPct}%). Measures scheduled time, not completed study.";
        }

        return [
            'heading'                 => 'Your weekly commitment',
            'has_explicit_availability'=> $hasExplicitAvail,
            'available_minutes'       => $availMinutes,
            'available_hours'         => $availHours,
            'available_label'         => $fmtHrs($availHours),
            'committed_minutes'       => $committedMinutes,
            'committed_hours'         => $committedHours,
            'committed_label'         => $fmtHrs($committedHours),
            'buffer_pct'              => $bufferPct,
            'buffer_minutes'          => $bufferMinutes,
            'buffer_hours'            => $bufferHours,
            'buffer_label'            => $fmtHrs($bufferHours),
            'buffer_line'             => $bufferLine,
            'source_line'             => $sourceLine,
            'is_overloaded'           => $isOverloaded,
            'allocation_pct'          => $allocationPct,
            'committed_bar_pct'       => $committedBarPct,
            'buffer_bar_pct'          => $bufferBarPct,
            'graphic_measure_label'   => $graphicMeasureLabel,
            'mobile_summary_label'    => $hasExplicitAvail
                ? "{$fmtHrs($committedHours)} of {$fmtHrs($availHours)}"
                : "{$fmtHrs($committedHours)} planned · hours not set",
            'completed_work'          => [
                'heading'                    => 'Recorded execution (separate from planned capacity)',
                'scheduled_tasks_count'      => $scheduledTasksCount,
                'self_reported_done_count'   => $selfReportedDoneCount,
                'self_reported_done_hours'   => round($selfReportedDoneMinutes / 60, 1),
                'recorded_focus_timer_hours' => $recordedFocusHours,
                'summary_line'               => "{$selfReportedDoneCount}/{$scheduledTasksCount} scheduled tasks self-reported done · {$fmtHrs($recordedFocusHours)} Focus Block timer logged (last 7d)",
            ],
            'planner_url'             => function_exists('site_url')
                ? site_url('/dashboard/refocus/weekly-planner?from=blueprint')
                : '/dashboard/refocus/weekly-planner?from=blueprint',
        ];
    }

    /**
     * Build Separate Supporting Mentor Guidance Section:
     * - Strips private mentor feedback for parent viewers (`visible => false`).
     * - Never fabricates mentor names, initials, or quotes.
     * - Explicitly confirms independent weekly planning remains available when no mentor is assigned.
     */
    protected function buildMentorGuidanceSection(int $studentId, bool $isParentViewer): array {
        if ($isParentViewer) {
            return [
                'visible'         => false,
                'state'           => 'parent_hidden',
                'heading'         => 'Mentor guidance',
                'mentor_assigned' => false,
            ];
        }

        try {
            $mentorRepo = function_exists('cnm_app') ? (cnm_app(MentorWorkflowRepository::class) ?: new MentorWorkflowRepository()) : new MentorWorkflowRepository();
            $mentorSvc = function_exists('cnm_app')
                ? (cnm_app(MentorWorkflowService::class) ?: new MentorWorkflowService($mentorRepo, null, null, null, $this->repository))
                : new MentorWorkflowService($mentorRepo, null, null, null, $this->repository);

            $assigned = $mentorSvc->getAssignedMentorForStudent($studentId);
            if ($assigned === null || empty($assigned['mentor_id'])) {
                return [
                    'visible'         => true,
                    'state'           => 'unassigned',
                    'heading'         => 'Mentor guidance',
                    'mentor_assigned' => false,
                    'mentor_name'     => null,
                    'mentor_initials' => null,
                    'badge_label'     => 'No mentor assigned',
                    'body'            => 'No mentor is assigned to your account yet. You can plan your week and adjust your 90-Day Blueprint independently at any time.',
                    'action_label'    => null,
                    'action_url'      => null,
                ];
            }

            $mentorId = (int) $assigned['mentor_id'];
            $mentorName = trim((string) ($assigned['mentor_name'] ?? 'Assigned Mentor'));
            $parts = preg_split('/\s+/', $mentorName) ?: [];
            $initials = '';
            foreach (array_slice($parts, 0, 2) as $pt) {
                $initials .= mb_strtoupper(mb_substr($pt, 0, 1));
            }
            if ($initials === '') {
                $initials = 'M';
            }

            global $wpdb;
            $latestFeedback = null;
            if (isset($wpdb) && $wpdb instanceof \wpdb) {
                $fbTable = $mentorRepo->getFeedbackTable();
                if ((bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $fbTable))) {
                    $fbRow = $wpdb->get_row($wpdb->prepare(
                        "SELECT id FROM {$fbTable}
                         WHERE student_id = %d AND mentor_id = %d
                         ORDER BY created_at DESC, id DESC
                         LIMIT 1",
                        $studentId,
                        $mentorId
                    ), ARRAY_A);
                    if ($fbRow && !empty($fbRow['id'])) {
                        $latestFeedback = $mentorRepo->getFeedbackById((int) $fbRow['id']);
                    }
                }
            }

            $reviewUrl = function_exists('site_url') ? site_url('/dashboard/refocus/weekly-review') : '/dashboard/refocus/weekly-review';

            if (is_array($latestFeedback) && !empty($latestFeedback['feedback_text'])) {
                $fbText = trim((string) $latestFeedback['feedback_text']);
                $excerpt = mb_strlen($fbText) > 175 ? (mb_substr($fbText, 0, 172) . '...') : $fbText;
                $weekKey = !empty($latestFeedback['week_key']) ? (string) $latestFeedback['week_key'] : 'Recent review';
                return [
                    'visible'         => true,
                    'state'           => 'feedback_available',
                    'heading'         => 'Mentor guidance',
                    'mentor_assigned' => true,
                    'mentor_name'     => $mentorName,
                    'mentor_initials' => $initials,
                    'badge_label'     => "{$mentorName} · {$weekKey}",
                    'body'            => $excerpt,
                    'action_label'    => 'View guidance →',
                    'action_url'      => $reviewUrl,
                ];
            }

            return [
                'visible'         => true,
                'state'           => 'assigned_no_feedback',
                'heading'         => 'Mentor guidance',
                'mentor_assigned' => true,
                'mentor_name'     => $mentorName,
                'mentor_initials' => $initials,
                'badge_label'     => "Assigned: {$mentorName}",
                'body'            => 'No mentor note recorded yet. Share a weekly review when ready — independent planning remains available below.',
                'action_label'    => 'Open weekly review →',
                'action_url'      => $reviewUrl,
            ];
        } catch (Throwable $e) {
            return [
                'visible'         => true,
                'state'           => 'unavailable',
                'heading'         => 'Mentor guidance',
                'mentor_assigned' => false,
                'mentor_name'     => null,
                'mentor_initials' => null,
                'badge_label'     => 'Supporting guidance',
                'body'            => 'Mentor notes could not be loaded right now. Independent weekly planning remains available below.',
                'action_label'    => null,
                'action_url'      => null,
            ];
        }
    }

    /**
     * Compute deterministic snapshot of upstream Rank Snapshot ratings + Weekly Planner availability
     * at the moment a Blueprint is saved, so future page loads detect upstream changes without mutating state.
     */
    protected function computeUpstreamBaseline(int $studentId, array $assumptions): array {
        $grades = [];
        $updatedAt = null;
        try {
            $snap = $this->readAuthoritativeChapterAssessments($studentId, false);
            $grades = $snap['grades'];
            ksort($grades);
            $updatedAt = $snap['updated_at'];
        } catch (Throwable $e) {}

        $plannerWeeklyHours = null;
        try {
            $pState = $this->repository ? $this->repository->getCurrentState($studentId, 'power_planner', 'default') : null;
            if ($pState && isset($pState->data_decoded['assumptions']['weekly_availability_hours'])
                && is_numeric($pState->data_decoded['assumptions']['weekly_availability_hours'])) {
                $plannerWeeklyHours = round((float) $pState->data_decoded['assumptions']['weekly_availability_hours'], 2);
            }
        } catch (Throwable $e) {}

        return [
            'ratings_hash'         => md5(json_encode($grades)),
            'rated_count'          => count($grades),
            'rank_snapshot_at'     => $updatedAt,
            'weekly_hours'         => round((float) ($assumptions['weekly_availability_total_hours'] ?? 0.0), 2),
            'planner_weekly_hours' => $plannerWeeklyHours,
        ];
    }

    /**
     * Detect whether Rank Snapshot ratings or Weekly Planner availability changed since the Blueprint was saved.
     * Strictly read-only: surfaces a "Review proposed changes" banner instead of mutating on load.
     */
    protected function detectUpstreamChanges(
        ?array $savedBlueprintState,
        array $evidence,
        array $assumptions,
        bool $isSavedBlueprint
    ): array {
        if (!$isSavedBlueprint || empty($savedBlueprintState['upstream_baseline']) || !is_array($savedBlueprintState['upstream_baseline'])) {
            return [
                'has_changes'          => false,
                'ratings_changed'      => false,
                'availability_changed' => false,
                'summary'              => null,
            ];
        }

        $base = $savedBlueprintState['upstream_baseline'];
        $current = $this->computeUpstreamBaseline((int) ($savedBlueprintState['student_id'] ?? 0), []);
        // Re-read current grades hash directly from evidence/readAuthoritativeChapterAssessments
        if (empty($current['ratings_hash']) || ($savedBlueprintState['blueprint_id'] ?? '') !== '') {
            $stuId = (int) str_replace('bp_', '', (string) ($savedBlueprintState['blueprint_id'] ?? '0'));
            if ($stuId > 0) {
                $current = $this->computeUpstreamBaseline($stuId, $assumptions);
            }
        }

        $ratingsChanged = !empty($base['ratings_hash']) && ($base['ratings_hash'] !== $current['ratings_hash']);
        $basePlannerHrs = ($base['planner_weekly_hours'] ?? null) !== null ? (float) $base['planner_weekly_hours'] : null;
        $currPlannerHrs = ($current['planner_weekly_hours'] ?? null) !== null ? (float) $current['planner_weekly_hours'] : null;
        $plannerAvailChanged = ($currPlannerHrs !== null)
            && ($basePlannerHrs === null || abs($currPlannerHrs - $basePlannerHrs) > 0.1)
            && (abs($currPlannerHrs - (float) ($base['weekly_hours'] ?? 0.0)) > 0.1);

        if (!$ratingsChanged && !$plannerAvailChanged) {
            return [
                'has_changes'          => false,
                'ratings_changed'      => false,
                'availability_changed' => false,
                'summary'              => null,
            ];
        }

        $reasons = [];
        if ($ratingsChanged) {
            $reasons[] = 'your Rank Snapshot topic ratings changed';
        }
        if ($plannerAvailChanged) {
            $reasons[] = 'your Weekly Planner study hours changed to ' . $current['planner_weekly_hours'] . 'h/week';
        }

        return [
            'has_changes'                  => true,
            'ratings_changed'              => $ratingsChanged,
            'availability_changed'         => $plannerAvailChanged,
            'proposed_planner_weekly_hours'=> $plannerAvailChanged ? $current['planner_weekly_hours'] : null,
            'summary'                      => 'Since you last saved this Blueprint, ' . implode(' and ', $reasons) . '. Preview proposed updates without overwriting your saved commitments.',
        ];
    }

    /**
     * Build compact topic catalog for the Phase Priority Editor modal.
     */
    protected function buildAssessedTopicCatalog(int $studentId, string $exam): array {
        $examNorm = strtoupper(trim($exam)) === 'NEET' ? 'NEET' : 'JEE';
        $subjects = ($examNorm === 'NEET')
            ? ['Physics', 'Chemistry', 'Biology']
            : ['Physics', 'Chemistry', 'Mathematics'];

        $profiles = [];
        if (!isset($this->simulatedFailures['rank_snapshot'])) {
            try {
                $snap = $this->readAuthoritativeChapterAssessments($studentId, false);
                $profiles = $snap['profiles'];
            } catch (Throwable $e) {}
        }

        $master = ChapterPriorityEngine::getMasterChaptersList();
        $catalog = [];
        foreach (['Class 11', 'Class 12'] as $cls) {
            foreach ($subjects as $subj) {
                foreach (($master[$cls][$subj] ?? []) as $cName) {
                    $cid = md5("{$cls}_{$subj}_{$cName}");
                    $prof = $profiles[$cid] ?? ($profiles[ChapterPriorityEngine::normalizeChapterName($cName)] ?? null);
                    $grade = $prof['effective_grade'] ?? 'Unrated';
                    $cov = $prof['coverage_state'] ?? ($grade === 'Unrated' ? 'unassessed' : 'fully_rated');
                    $catalog[] = [
                        'chapter_id'     => $cid,
                        'class_level'    => $cls,
                        'subject'        => $subj,
                        'subject_key'    => self::resolveSubjectKey($subj),
                        'chapter'        => $cName,
                        'display_topic'  => self::cleanDisplayTopicName($cName),
                        'rating'         => $grade,
                        'coverage_state' => $cov,
                    ];
                }
            }
        }
        return $catalog;
    }
}
