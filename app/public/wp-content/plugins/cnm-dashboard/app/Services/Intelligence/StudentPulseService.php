<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\Intelligence;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;
use wpdb;

/**
 * Cross-Program Real Intelligence Spine (Student Pulse Service).
 *
 * Computes real DB-backed telemetry across RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE
 * without fabricating scores or mutating protected universal tool row counts.
 * Customizations (`cnm_dream_target`, `cnm_daily_vibe_mode`, `cnm_error_dna_quick_tags`)
 * persist strictly in `wp_usermeta`.
 */
class StudentPulseService {
    public const VIBE_MODES = ['beast', 'flow', 'mvd'];

    public const DNA_TYPES = ['concept_gap', 'formula_slip', 'calc_trap', 'time_panic'];

    public const DNA_META = [
        'concept_gap' => [
            'label' => 'Concept Gap',
            'icon'  => '🧠',
            'tone'  => 'purple',
        ],
        'formula_slip' => [
            'label' => 'Formula Slip',
            'icon'  => '📐',
            'tone'  => 'amber',
        ],
        'calc_trap' => [
            'label' => 'Calc Trap',
            'icon'  => '🧮',
            'tone'  => 'cyan',
        ],
        'time_panic' => [
            'label' => 'Time Panic',
            'icon'  => '⏱️',
            'tone'  => 'rose',
        ],
    ];

    public const META_DREAM_TARGET    = 'cnm_dream_target';
    public const META_VIBE_MODE       = 'cnm_daily_vibe_mode';
    public const META_DNA_QUICK_TAGS  = 'cnm_error_dna_quick_tags';
    public const QUICK_TAG_CAP        = 200;

    public const BENCHMARK_JEE_SECONDS  = 90;
    public const BENCHMARK_NEET_SECONDS = 48;
    public const XP_PER_LEVEL           = 300;

    protected wpdb $wpdb;
    protected DateTimeZone $timezone;

    /** @var array<string, bool> */
    private array $tableCache = [];

    public function __construct(?wpdb $wpdb = null) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->timezone = new DateTimeZone('Asia/Kolkata');
    }

    /**
     * Build the full cross-program intelligence pulse snapshot for a student.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    public function getPulseSnapshot(int $studentId): array {
        $nowIst = $this->nowIst();

        if ($studentId <= 0) {
            return $this->buildEmptySnapshot(0, $nowIst);
        }

        $dreamTarget = $this->getDreamTarget($studentId);
        $vibeMode = $this->getVibeMode($studentId);
        $benchmarkSec = (int) $dreamTarget['benchmark_seconds'];

        $velocity = $this->computeSolvingVelocity($studentId, $benchmarkSec);
        $dnaAndMarks = $this->computeErrorDnaAndUnlockableMarks($studentId);
        $heatmapBundle = $this->computeHeatmap84d($studentId, $nowIst);
        $xpBoost = $this->computeXpBoost($studentId);
        $chapterBundle = $this->computeChapterMasteryAndWeakestLink($studentId, $benchmarkSec);

        $p = $this->wpdb->prefix;
        $testsCompleted = 0;
        if ($this->tableExists('cnm_test_scores')) {
            $testsCompleted = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
                $studentId
            ));
        }
        if ($this->tableExists('cnm_rise_rehearsal_attempts')) {
            $testsCompleted += (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_rise_rehearsal_attempts WHERE student_id = %d AND status IN ('submitted', 'expired', 'completed')",
                $studentId
            ));
        }

        $days28 = array_slice((array) ($heatmapBundle['days'] ?? []), -28);
        $activeDays28d = 0;
        foreach ($days28 as $dCell) {
            if ((int) ($dCell['intensity_level'] ?? 0) > 0) {
                $activeDays28d++;
            }
        }

        $activeDays = (int) ($heatmapBundle['summary']['active_days_84d'] ?? 0);
        $isCalibrating = ($testsCompleted === 0 && $activeDays < 3);
        $calibrationMessage = 'Calibrating — complete 1 mock or 3 study days to unlock trajectory';
        $hasErrorDna = ((int) ($dnaAndMarks['error_dna']['total'] ?? 0)) > 0;

        $overdueReviewLabel = 'Queue clear';
        if ($this->tableExists('cnm_review_items')) {
            $firstDue = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT next_review_date FROM {$p}cnm_review_items
                 WHERE student_id = %d AND is_archived = 0 AND next_review_date <= %s
                 ORDER BY next_review_date ASC, id ASC LIMIT 1",
                $studentId,
                $nowIst->format('Y-m-d')
            ), ARRAY_A);
            if (!empty($firstDue['next_review_date'])) {
                $d = (string) $firstDue['next_review_date'];
                if ($d < $nowIst->format('Y-m-d')) {
                    $overdueReviewLabel = 'Due now (overdue since ' . wp_date('j M', strtotime($d)) . ')';
                } else {
                    $overdueReviewLabel = 'Due today (' . wp_date('j M', strtotime($d)) . ')';
                }
            } else {
                $firstUpcoming = $this->wpdb->get_row($this->wpdb->prepare(
                    "SELECT next_review_date FROM {$p}cnm_review_items
                     WHERE student_id = %d AND is_archived = 0 AND next_review_date > %s
                     ORDER BY next_review_date ASC, id ASC LIMIT 1",
                    $studentId,
                    $nowIst->format('Y-m-d')
                ), ARRAY_A);
                if (!empty($firstUpcoming['next_review_date'])) {
                    $overdueReviewLabel = 'Scheduled for ' . wp_date('j M', strtotime((string) $firstUpcoming['next_review_date']));
                }
            }
        }

        $pendingReassess = (int) ($dnaAndMarks['unlockable_marks_breakdown']['pending_reassessments'] ?? 0);
        $autopsyMarks = (int) ($dnaAndMarks['unlockable_marks_breakdown']['autopsy_marks'] ?? 0);
        $unlockableMarks = (int) ($dnaAndMarks['unlockable_marks'] ?? 0);

        if ($pendingReassess > 0 && $autopsyMarks === 0) {
            $recoverableSourceLabel = "{$pendingReassess} unredeemed practice reassessment" . ($pendingReassess > 1 ? 's' : '') . " (+{$unlockableMarks} marks) — or tag mock slips in Autopsy to unlock Error DNA.";
        } elseif ($autopsyMarks > 0 && $pendingReassess > 0) {
            $recoverableSourceLabel = "Combined from mock exam slips (+{$autopsyMarks} marks) and {$pendingReassess} practice reassessment" . ($pendingReassess > 1 ? 's' : '') . ".";
        } elseif ($autopsyMarks > 0) {
            $recoverableSourceLabel = "From untagged mock exam slips (+{$autopsyMarks} marks) in Mock Autopsy.";
        } else {
            $recoverableSourceLabel = "";
        }

        $smartNextMove = $this->computeSmartNextMove(
            $studentId,
            $pendingReassess,
            $autopsyMarks,
            $chapterBundle['weakest_link']
        );

        $subjectMix = $this->computeWeeklySubjectMix($studentId, $nowIst, (string) ($dreamTarget['exam_stream'] ?? 'JEE'));
        $heatmapSummary = $heatmapBundle['summary'] ?? [];
        $heatmapSummary['active_days_28d'] = $activeDays28d;

        // Balanced 14-day XP Momentum, Subject Power OVR & League Summary (strictly read-only)
        $xpMomentumData = ['xp_momentum_score' => 0, 'marks_reclaimed' => 0, 'pillars' => [], 'estimated_rank_lift_spots' => 0];
        $subjectPowerCards = [];
        $leagueSummary = ['league_tier' => 'bronze', 'league_label' => 'Bronze League', 'rank' => 0, 'weekly_xp' => 0];
        $isNeetStream = stripos((string) ($dreamTarget['exam_stream'] ?? $dreamTarget['exam_type'] ?? 'JEE'), 'NEET') !== false;

        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            try {
                $xpEngine = new \CNM\Dashboard\Services\Gamification\UnifiedXPEngine($this->wpdb);
                $xpMomentumData = $xpEngine->computeBalancedMomentum($studentId);
                $subjectPowerCards = $xpEngine->computeSubjectPower($studentId, $isNeetStream);
            } catch (\Throwable $e) {
                // Keep safe defaults
            }
        }
        if (class_exists(\CNM\Dashboard\Services\Gamification\LeaderboardService::class)) {
            try {
                $lbSvc = new \CNM\Dashboard\Services\Gamification\LeaderboardService($this->wpdb);
                $leagueSummary = $lbSvc->getStudentHeaderSummary($studentId);
            } catch (\Throwable $e) {
                // Keep safe defaults
            }
        }

        return [
            'student_id'                          => $studentId,
            'is_calibrating'                      => $isCalibrating,
            'tests_completed'                     => $testsCompleted,
            'active_days'                         => $activeDays,
            'active_days_28d'                     => $activeDays28d,
            'calibration_message'                 => $calibrationMessage,
            'has_error_dna'                       => $hasErrorDna,
            'overdue_review_label'                => $overdueReviewLabel,
            'generated_at'                        => $nowIst->format('Y-m-d H:i:s'),
            'dream_target'                        => $dreamTarget,
            'vibe_mode'                           => $vibeMode,
            'solving_velocity'                    => $velocity,
            'unlockable_marks'                    => (int) $dnaAndMarks['unlockable_marks'],
            'unlockable_marks_breakdown'          => $dnaAndMarks['unlockable_marks_breakdown'],
            'recoverable_autopsy_marks'           => $autopsyMarks,
            'recoverable_pending_reassessments'   => $pendingReassess,
            'recoverable_source_label'            => $recoverableSourceLabel,
            'error_dna'                           => $dnaAndMarks['error_dna'],
            'chapter_mastery'                     => $chapterBundle['chapters'],
            'weakest_link'                        => $chapterBundle['weakest_link'],
            'heatmap_84d'                         => $heatmapBundle['days'],
            'heatmap_summary'                     => $heatmapSummary,
            'weekly_subject_mix'                  => $subjectMix['mix'],
            'weekly_subject_total_minutes'        => $subjectMix['total_minutes'],
            'xp_boost'                            => $xpBoost,
            'xp_momentum_score'                   => (int) ($xpMomentumData['xp_momentum_score'] ?? 0),
            'xp_momentum_breakdown'               => $xpMomentumData,
            'marks_reclaimed'                     => (int) ($xpMomentumData['marks_reclaimed'] ?? 0),
            'subject_power'                       => $subjectPowerCards,
            'league_summary'                      => $leagueSummary,
            'smart_next_move'                     => $smartNextMove,
        ];
    }

    /**
     * Deterministic 3-move Daily Tactical Coach Briefing across all 5 programmes.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    public function getTacticalBriefing(int $studentId): array {
        $nowIst = $this->nowIst();
        $today = $nowIst->format('Y-m-d');

        if ($studentId <= 0) {
            return [
                'headline'                            => 'Calibrate Your Daily 3-Move Plan',
                'subheadline'                         => 'Sign in as a student to compute live retention alerts and solving speed.',
                'readiness_trend_label'               => 'Getting Started',
                'readiness_tone'                      => 'neutral',
                'forgetting_curve_due'                => 0,
                'overdue_review_label'                => 'Queue clear',
                'recoverable_autopsy_marks'           => 0,
                'recoverable_pending_reassessments'   => 0,
                'recoverable_source_label'            => '',
                'is_calibrating'                      => true,
                'tests_completed'                     => 0,
                'active_days'                         => 0,
                'active_days_28d'                     => 0,
                'calibration_message'          => 'Complete 1 mock or 3 study days to see rank projection',
                'has_error_dna'                => false,
                'weekly_subject_mix'           => [
                    ['subject' => 'Physics', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
                    ['subject' => 'Chemistry', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
                    ['subject' => 'Mathematics', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
                ],
                'weekly_subject_total_minutes' => 0,
                'three_moves'                  => [
                    [
                        'rank'        => 1,
                        'program'     => 'REINFORCE',
                        'title'       => 'Review Mistake Reassessment Queue',
                        'reason'      => 'Turn captured practice slips into independent mastery.',
                        'est_minutes' => 15,
                        'roi_badge'   => '+4 to +8 Marks',
                        'url'         => site_url('/dashboard/reinforce/reassessments'),
                    ],
                    [
                        'rank'        => 2,
                        'program'     => 'REFOCUS',
                        'title'       => 'Execute Priority Daily Mission',
                        'reason'      => 'Anchor your top high-leverage syllabus block first.',
                        'est_minutes' => 25,
                        'roi_badge'   => 'Daily Mission',
                        'url'         => site_url('/dashboard/refocus/daily-missions'),
                    ],
                    [
                        'rank'        => 3,
                        'program'     => 'RECONNECT',
                        'title'       => 'Revisit Core Concepts & Formulas',
                        'reason'      => 'Strengthen conceptual hooks before timed drills.',
                        'est_minutes' => 15,
                        'roi_badge'   => 'Concept Lock',
                        'url'         => site_url('/dashboard/courses/revisit'),
                    ],
                ],
            ];
        }

        $p = $this->wpdb->prefix;
        $dreamTarget = $this->getDreamTarget($studentId);
        $benchmarkSec = (int) ($dreamTarget['benchmark_seconds'] ?? self::BENCHMARK_JEE_SECONDS);
        $velocity = $this->computeSolvingVelocity($studentId, $benchmarkSec);
        $dnaAndMarks = $this->computeErrorDnaAndUnlockableMarks($studentId);
        $chapterBundle = $this->computeChapterMasteryAndWeakestLink($studentId, $benchmarkSec);
        $weakestLink = $chapterBundle['weakest_link'] ?? null;

        $autopsyMarks = (int) ($dnaAndMarks['unlockable_marks_breakdown']['autopsy_marks'] ?? 0);
        $pendingReassess = (int) ($dnaAndMarks['unlockable_marks_breakdown']['pending_reassessments'] ?? 0);
        $unlockableMarks = (int) ($dnaAndMarks['unlockable_marks'] ?? 0);
        $dominantDnaLabel = (string) ($dnaAndMarks['error_dna']['dominant_label'] ?? '');

        if ($pendingReassess > 0 && $autopsyMarks === 0) {
            $recoverableSourceLabel = "{$pendingReassess} unredeemed practice reassessment" . ($pendingReassess > 1 ? 's' : '') . " (+{$unlockableMarks} marks) — or tag mock slips in Autopsy to unlock Error DNA.";
        } elseif ($autopsyMarks > 0 && $pendingReassess > 0) {
            $recoverableSourceLabel = "Combined from mock exam slips (+{$autopsyMarks} marks) and {$pendingReassess} practice reassessment" . ($pendingReassess > 1 ? 's' : '') . ".";
        } elseif ($autopsyMarks > 0) {
            $recoverableSourceLabel = "From untagged mock exam slips (+{$autopsyMarks} marks) in Mock Autopsy.";
        } else {
            $recoverableSourceLabel = "";
        }

        // 1. Real Readiness & Recent Mock Delta
        $readinessScore = null;
        $readinessState = '';
        if ($this->tableExists('cnm_readiness_states')) {
            $rRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT readiness_score, readiness_state FROM {$p}cnm_readiness_states WHERE student_id = %d LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($rRow) && isset($rRow['readiness_score'])) {
                $readinessScore = (int) $rRow['readiness_score'];
                $readinessState = trim((string) ($rRow['readiness_state'] ?? ''));
            }
        }

        $scoreDeltaLabel = '';
        if ($this->tableExists('cnm_test_scores')) {
            $recentScores = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT score_percentage FROM {$p}cnm_test_scores
                 WHERE student_id = %d
                 ORDER BY attempt_date DESC, score_id DESC
                 LIMIT 2",
                $studentId
            ), ARRAY_A) ?: [];
            if (count($recentScores) >= 2) {
                $latest = (float) ($recentScores[0]['score_percentage'] ?? 0);
                $prev = (float) ($recentScores[1]['score_percentage'] ?? 0);
                $diff = round($latest - $prev, 1);
                $sign = $diff > 0 ? '+' : '';
                $scoreDeltaLabel = "{$sign}{$diff}% vs prior test";
            } elseif (count($recentScores) === 1) {
                $latest = round((float) ($recentScores[0]['score_percentage'] ?? 0), 1);
                $scoreDeltaLabel = "Latest test {$latest}%";
            }
        }

        $testsCompleted = 0;
        if ($this->tableExists('cnm_test_scores')) {
            $testsCompleted = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_test_scores WHERE student_id = %d",
                $studentId
            ));
        }
        if ($this->tableExists('cnm_rise_rehearsal_attempts')) {
            $testsCompleted += (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM {$p}cnm_rise_rehearsal_attempts WHERE student_id = %d AND status IN ('submitted', 'expired', 'completed')",
                $studentId
            ));
        }

        $hb = $this->computeHeatmap84d($studentId, $nowIst);
        $days28 = array_slice((array) ($hb['days'] ?? []), -28);
        $activeDays28d = 0;
        foreach ($days28 as $dCell) {
            if ((int) ($dCell['intensity_level'] ?? 0) > 0) {
                $activeDays28d++;
            }
        }
        $activeDays = (int) ($hb['summary']['active_days_84d'] ?? 0);
        $isCalibrating = ($testsCompleted === 0 && $activeDays < 3);
        $calibrationMessage = 'Complete 1 mock or 3 study days to see rank projection';
        $hasErrorDna = ((int) ($dnaAndMarks['error_dna']['total'] ?? 0)) > 0;

        if ($readinessScore === null || $readinessScore <= 0 || $isCalibrating) {
            $readinessTrendLabel = 'Getting Started';
            $readinessTone = 'neutral';
        } elseif ($scoreDeltaLabel !== '') {
            $readinessTrendLabel = "Readiness {$readinessScore}% · {$scoreDeltaLabel}";
            $readinessTone = ($readinessScore >= 60 ? 'positive' : 'amber');
        } elseif ($readinessState !== '') {
            $readinessTrendLabel = "Readiness {$readinessScore}% ({$readinessState})";
            $readinessTone = ($readinessScore >= 60 ? 'positive' : 'amber');
        } else {
            $readinessTrendLabel = "Readiness {$readinessScore}%";
            $readinessTone = ($readinessScore >= 60 ? 'positive' : 'amber');
        }

        // 2. Forgetting-Curve Due Count (spaced recall + due mistake reassessments)
        $dueReviewsCount = 0;
        $firstDueReviewTitle = '';
        $firstDueReviewDate = '';
        if ($this->tableExists('cnm_review_items')) {
            $dueReviewRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT concept_title, next_review_date FROM {$p}cnm_review_items
                 WHERE student_id = %d AND is_archived = 0 AND next_review_date <= %s
                 ORDER BY next_review_date ASC, id ASC",
                $studentId,
                $today
            ), ARRAY_A) ?: [];
            $dueReviewsCount = count($dueReviewRows);
            if ($dueReviewsCount > 0) {
                $firstDueReviewTitle = (string) ($dueReviewRows[0]['concept_title'] ?? '');
                $firstDueReviewDate = (string) ($dueReviewRows[0]['next_review_date'] ?? '');
            }
        }

        $overdueReviewLabel = 'Queue clear';
        if ($dueReviewsCount > 0 && $firstDueReviewDate !== '') {
            if ($firstDueReviewDate < $today) {
                $overdueReviewLabel = 'Due now (overdue since ' . wp_date('j M', strtotime($firstDueReviewDate)) . ')';
            } else {
                $overdueReviewLabel = 'Due today (' . wp_date('j M', strtotime($firstDueReviewDate)) . ')';
            }
        } elseif ($this->tableExists('cnm_review_items')) {
            $firstUpcoming = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT next_review_date FROM {$p}cnm_review_items
                 WHERE student_id = %d AND is_archived = 0 AND next_review_date > %s
                 ORDER BY next_review_date ASC, id ASC LIMIT 1",
                $studentId,
                $today
            ), ARRAY_A);
            if (!empty($firstUpcoming['next_review_date'])) {
                $overdueReviewLabel = 'Scheduled for ' . wp_date('j M', strtotime((string) $firstUpcoming['next_review_date']));
            }
        }

        $dueReassessCount = 0;
        $upcomingReassessCount = 0;
        if ($this->tableExists('cnm_practice_reassessments')) {
            $reassessRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT due_date FROM {$p}cnm_practice_reassessments
                 WHERE student_id = %d AND status != 'passed'
                 ORDER BY due_date ASC, id ASC",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($reassessRows as $rr) {
                if ((string) ($rr['due_date'] ?? '') <= $today) {
                    $dueReassessCount++;
                } else {
                    $upcomingReassessCount++;
                }
            }
        }

        $forgettingCurveDue = $dueReviewsCount + $dueReassessCount;

        // 3. Today's Top Unfinished Mission (power_planner read-only) & Active Drill
        $topMissionTitle = '';
        $topMissionMinutes = 25;
        $todayCompletedCount = 0;
        $todayUnfinishedCount = 0;
        if ($this->tableExists('cnm_universal_tool_states')) {
            $plannerJson = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT data FROM {$p}cnm_universal_tool_states
                 WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' AND (status IS NULL OR status != 'deleted')
                 ORDER BY id DESC LIMIT 1",
                $studentId
            ));
            if (is_string($plannerJson) && $plannerJson !== '') {
                $decoded = json_decode($plannerJson, true);
                if (is_array($decoded) && isset($decoded['planner'][$today]['blocks']) && is_array($decoded['planner'][$today]['blocks'])) {
                    foreach ($decoded['planner'][$today]['blocks'] as $blk) {
                        if (!is_array($blk)) {
                            continue;
                        }
                        $isDone = !empty($blk['is_completed']) || in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true);
                        if ($isDone) {
                            $todayCompletedCount++;
                        } else {
                            $todayUnfinishedCount++;
                            if ($topMissionTitle === '' && !empty($blk['title'])) {
                                $topMissionTitle = trim((string) $blk['title']);
                                $mins = (int) ($blk['duration_minutes'] ?? $blk['minutes'] ?? 25);
                                if ($mins >= 10 && $mins <= 90) {
                                    $topMissionMinutes = $mins;
                                }
                            }
                        }
                    }
                }
            }
        }

        $activeDrillUid = '';
        $activeDrillTitle = '';
        if ($this->tableExists('cnm_reinforce_drills')) {
            $activeDrill = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT drill_uid, title FROM {$p}cnm_reinforce_drills
                 WHERE student_id = %d AND status = 'in_progress'
                 ORDER BY updated_at DESC LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($activeDrill) && !empty($activeDrill['drill_uid'])) {
                $activeDrillUid = (string) $activeDrill['drill_uid'];
                $activeDrillTitle = (string) ($activeDrill['title'] ?: 'Speed Drill');
            }
        }

        // 4. Concept Revisit / Active Rewire Contract
        $recentBookmarkTitle = '';
        if ($this->tableExists('cnm_lesson_bookmarks')) {
            $bmSql = $this->tableExists('cnm_course_lessons')
                ? "SELECT b.title AS bm_title, l.title AS lesson_title
                   FROM {$p}cnm_lesson_bookmarks b
                   LEFT JOIN {$p}cnm_course_lessons l ON l.id = b.lesson_id
                   WHERE b.student_id = %d
                   ORDER BY b.updated_at DESC, b.id DESC LIMIT 1"
                : "SELECT title AS bm_title, '' AS lesson_title
                   FROM {$p}cnm_lesson_bookmarks
                   WHERE student_id = %d
                   ORDER BY updated_at DESC, id DESC LIMIT 1";
            $bmRow = $this->wpdb->get_row($this->wpdb->prepare($bmSql, $studentId), ARRAY_A);
            if (is_array($bmRow)) {
                $rawBmTitle = trim((string) ($bmRow['bm_title'] ?? ''));
                $rawLTitle  = trim((string) ($bmRow['lesson_title'] ?? ''));
                if (preg_match('/^Moment\s+at\s+([0-9:]+)/i', $rawBmTitle, $matches)) {
                    $timestamp = $matches[1];
                    $cleanLTitle = $this->sanitizeStudentFacingLabel($rawLTitle, '');
                    $recentBookmarkTitle = $cleanLTitle !== '' ? "{$cleanLTitle} ({$timestamp})" : "Lecture Moment ({$timestamp})";
                } else {
                    $recentBookmarkTitle = $rawBmTitle ?: $this->sanitizeStudentFacingLabel($rawLTitle, 'Saved Bookmark');
                }
            }
        }

        $activeContractTitle = '';
        $activeContractMins = 25;
        if ($this->tableExists('cnm_rewire_contracts')) {
            $cRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT title, duration_minutes FROM {$p}cnm_rewire_contracts
                 WHERE student_id = %d AND status IN ('active', 'pending')
                 ORDER BY updated_at DESC, id DESC LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($cRow) && !empty($cRow['title'])) {
                $activeContractTitle = trim((string) $cRow['title']);
                $cm = (int) ($cRow['duration_minutes'] ?? 25);
                if ($cm >= 5 && $cm <= 60) {
                    $activeContractMins = $cm;
                }
            }
        }

        // Assemble 3 distinct, real-DB high-ROI moves
        // Move #1: Urgent Mistake/Forgetting-Curve Reassessment or Autopsy Leak
        if ($dueReassessCount > 0) {
            $roi = $dueReassessCount * 4;
            $move1 = [
                'rank'        => 1,
                'program'     => 'REINFORCE',
                'title'       => "Redeem {$dueReassessCount} Due Mistake Reassessment" . ($dueReassessCount > 1 ? 's' : ''),
                'reason'      => 'Solve captured slips independently before the forgetting curve resets memory.',
                'est_minutes' => min(25, max(8, $dueReassessCount * 5)),
                'roi_badge'   => "+{$roi} Marks ROI",
                'url'         => site_url('/dashboard/reinforce/reassessments'),
            ];
        } elseif ($dueReviewsCount > 0) {
            $roi = min(16, $dueReviewsCount * 4);
            $badge = ($overdueReviewLabel !== 'Queue clear' && $overdueReviewLabel !== '') ? $overdueReviewLabel : "+{$roi} Marks Retention";
            $m1Title = $firstDueReviewTitle !== ''
                ? "Spaced Recall: " . $this->truncateText($firstDueReviewTitle, 68)
                : "Clear {$dueReviewsCount} Due Spaced Recall" . ($dueReviewsCount > 1 ? 's' : '');
            $move1 = [
                'rank'        => 1,
                'program'     => 'REFOCUS',
                'title'       => $m1Title,
                'reason'      => '2-minute retrieval right at decay threshold protects exam recall.',
                'est_minutes' => min(20, max(6, $dueReviewsCount * 4)),
                'roi_badge'   => $badge,
                'url'         => site_url('/dashboard#revision'),
            ];
        } elseif ($autopsyMarks > 0) {
            $dnaNote = $dominantDnaLabel !== ''
                ? "Dominant Error DNA ({$dominantDnaLabel}) is driving recoverable negative marks."
                : 'Convert unforced mock exam slips into scheduled fixes before your next full test.';
            $move1 = [
                'rank'        => 1,
                'program'     => 'RISE',
                'title'       => 'Recover Mock Exam Autopsy Leaks',
                'reason'      => $dnaNote,
                'est_minutes' => 15,
                'roi_badge'   => "+{$autopsyMarks} Marks Recoverable",
                'url'         => site_url('/dashboard/rise/autopsy'),
            ];
        } elseif ($upcomingReassessCount > 0) {
            $roi = $upcomingReassessCount * 4;
            $move1 = [
                'rank'        => 1,
                'program'     => 'REINFORCE',
                'title'       => "Audit {$upcomingReassessCount} Queued Mistake" . ($upcomingReassessCount > 1 ? 's' : ''),
                'reason'      => 'Preview upcoming reassessments and fortify formula weak spots.',
                'est_minutes' => 12,
                'roi_badge'   => "+{$roi} Marks Queued",
                'url'         => site_url('/dashboard/reinforce/reassessments'),
            ];
        } else {
            $move1 = [
                'rank'        => 1,
                'program'     => 'RISE',
                'title'       => 'Run Mock Autopsy & Leak Scan',
                'reason'      => 'Tag recent test slips to unlock live Recoverable Marks & Error DNA tracking.',
                'est_minutes' => 15,
                'roi_badge'   => '+4 to +12 Marks Scan',
                'url'         => site_url('/dashboard/rise/autopsy'),
            ];
        }

        // Move #2: Today's Top Mission or Weakest-Chapter Speed Drill
        if ($topMissionTitle !== '' && $move1['url'] !== site_url('/dashboard/refocus/daily-missions')) {
            $move2 = [
                'rank'        => 2,
                'program'     => 'REFOCUS',
                'title'       => 'Execute: ' . $this->truncateText($topMissionTitle, 44),
                'reason'      => 'Highest-priority unfinished mission scheduled in your daily execution plan.',
                'est_minutes' => $topMissionMinutes,
                'roi_badge'   => 'Daily Mission',
                'url'         => site_url('/dashboard/refocus/daily-missions'),
            ];
        } elseif ($activeDrillUid !== '') {
            $cleanDrillTitle = $this->sanitizeStudentFacingLabel($activeDrillTitle, 'Timed Speed-Lab Drill');
            $move2 = [
                'rank'        => 2,
                'program'     => 'REINFORCE',
                'title'       => 'Finish Drill: ' . $this->truncateText($cleanDrillTitle, 38),
                'reason'      => 'Complete your active timed drill to calibrate real speed vs benchmark.',
                'est_minutes' => 15,
                'roi_badge'   => '+8 Speed Momentum',
                'url'         => site_url('/dashboard/reinforce/drills?drill=' . rawurlencode($activeDrillUid)),
            ];
        } elseif (is_array($weakestLink) && !empty($weakestLink['url'])) {
            $cleanWlTitle = $this->sanitizeStudentFacingLabel((string) ($weakestLink['title'] ?? ''), (string) ($weakestLink['chapter_name'] ?? 'Practice Set'));
            $move2 = [
                'rank'        => 2,
                'program'     => 'REINFORCE',
                'title'       => 'Weakest-Link Sprint: ' . $this->truncateText($cleanWlTitle, 36),
                'reason'      => (string) ($weakestLink['reason'] ?? 'Raise accuracy floor on your weakest chapter.'),
                'est_minutes' => 20,
                'roi_badge'   => '+4 to +8 Marks',
                'url'         => (string) $weakestLink['url'],
            ];
        } else {
            $move2 = [
                'rank'        => 2,
                'program'     => 'REINFORCE',
                'title'       => 'Launch Timed Speed-Lab Drill',
                'reason'      => "Benchmark solving speed directly against your {$benchmarkSec}s/Q exam target.",
                'est_minutes' => 15,
                'roi_badge'   => '+4 to +8 Marks',
                'url'         => site_url('/dashboard/reinforce/drills'),
            ];
        }

        // Move #3: Concept Revisit or Mindset/Focus Lock (avoid duplicating Move 1/2 URLs)
        $usedUrls = [$move1['url'], $move2['url']];
        if ($recentBookmarkTitle !== '' && !in_array(site_url('/dashboard/courses/revisit'), $usedUrls, true)) {
            $move3 = [
                'rank'        => 3,
                'program'     => 'RECONNECT',
                'title'       => 'Revisit Bookmark: ' . $this->truncateText($recentBookmarkTitle, 56),
                'reason'      => 'Re-anchor your saved concept moment and test formulas in active recall.',
                'est_minutes' => 12,
                'roi_badge'   => 'Saved Bookmark',
                'url'         => site_url('/dashboard/courses/revisit'),
            ];
        } elseif ($activeContractTitle !== '' && !in_array(site_url('/dashboard/rewire/contracts'), $usedUrls, true)) {
            $move3 = [
                'rank'        => 3,
                'program'     => 'REWIRE',
                'title'       => 'Lock Contract: ' . $this->truncateText($activeContractTitle, 38),
                'reason'      => 'Follow through on your execution contract to keep consistency unbreakable.',
                'est_minutes' => $activeContractMins,
                'roi_badge'   => 'Mental Armor',
                'url'         => site_url('/dashboard/rewire/contracts'),
            ];
        } elseif (!in_array(site_url('/dashboard/reinforce/resources'), $usedUrls, true)) {
            $move3 = [
                'rank'        => 3,
                'program'     => 'RECONNECT',
                'title'       => 'Formula Vault Active Recall',
                'reason'      => 'Run a 10-minute Flash-Quiz Occlusion pass on high-yield exam formulas.',
                'est_minutes' => 10,
                'roi_badge'   => 'Formula Retention',
                'url'         => site_url('/dashboard/reinforce/resources'),
            ];
        } else {
            $move3 = [
                'rank'        => 3,
                'program'     => 'REWIRE',
                'title'       => '25-Min Deep Work Focus Lock',
                'reason'      => 'Calm nervous system noise and sustain zero-distraction execution.',
                'est_minutes' => 25,
                'roi_badge'   => 'Focus Block',
                'url'         => site_url('/dashboard/refocus/focus-blocks'),
            ];
        }

        $todayPlannedAllDone = ($todayCompletedCount > 0 && $todayUnfinishedCount === 0);
        if ($todayPlannedAllDone && $forgettingCurveDue > 0 && $topMissionTitle === '') {
            $headline = "Clear {$forgettingCurveDue} Due Retention Item" . ($forgettingCurveDue > 1 ? 's' : '') . " to Lock Today's Win";
        } elseif ($forgettingCurveDue > 0) {
            $headline = "Clear {$forgettingCurveDue} Due Retention Item" . ($forgettingCurveDue > 1 ? 's' : '') . ", Then Execute Today's Sprint";
        } elseif ($unlockableMarks > 0) {
            $headline = "Unlock +{$unlockableMarks} Recoverable Marks Across 3 Moves";
        } else {
            $headline = "Your 3-Move Precision Plan for {$dreamTarget['exam_label']}";
        }

        $subParts = [];
        if ($dominantDnaLabel !== '') {
            $subParts[] = "Top leak: {$dominantDnaLabel}";
        }
        if (!empty($velocity['has_timing_data']) && !empty($velocity['avg_seconds_per_q'])) {
            $subParts[] = "Pace {$velocity['avg_seconds_per_q']}s vs {$benchmarkSec}s/Q target";
        } else {
            $subParts[] = "Target pace ≤ {$benchmarkSec}s/Q";
        }
        if ($pendingReassess > 0) {
            $subParts[] = "{$pendingReassess} pending reassessment" . ($pendingReassess > 1 ? 's' : '');
        }
        $subheadline = implode(' · ', $subParts);

        $subjectMix = $this->computeWeeklySubjectMix($studentId, $nowIst, (string) ($dreamTarget['exam_stream'] ?? 'JEE'));

        return [
            'headline'                     => $headline,
            'subheadline'                  => $subheadline,
            'readiness_trend_label'        => $readinessTrendLabel,
            'readiness_tone'               => $readinessTone,
            'forgetting_curve_due'         => $forgettingCurveDue,
            'overdue_review_label'         => $overdueReviewLabel,
            'is_calibrating'               => $isCalibrating,
            'tests_completed'              => $testsCompleted,
            'active_days'                  => $activeDays,
            'active_days_28d'              => $activeDays28d,
            'calibration_message'                 => $calibrationMessage,
            'has_error_dna'                       => $hasErrorDna,
            'recoverable_autopsy_marks'           => $autopsyMarks,
            'recoverable_pending_reassessments'   => $pendingReassess,
            'recoverable_source_label'            => $recoverableSourceLabel,
            'weekly_subject_mix'                  => $subjectMix['mix'],
            'weekly_subject_total_minutes'        => $subjectMix['total_minutes'],
            'three_moves'                         => [$move1, $move2, $move3],
        ];
    }

    /**
     * Read student's Dream Target with smart JEE/NEET defaults from profile user_meta.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    public function getDreamTarget(int $studentId): array {
        $profileExam = strtoupper(trim((string) get_user_meta($studentId, 'cnm_target_exam', true)));
        $defaultStream = (strpos($profileExam, 'NEET') !== false) ? 'NEET' : 'JEE';

        $examDateMeta = trim((string) get_user_meta($studentId, 'cnm_exam_date', true));
        $defaultYear = ((int) $this->nowIst()->format('Y')) + 1;
        if (preg_match('/(20[2-3]\d)/', $examDateMeta, $ym)) {
            $defaultYear = (int) $ym[1];
        }
        $defaultYear = max(2025, min(2035, $defaultYear));

        $saved = get_user_meta($studentId, self::META_DREAM_TARGET, true);
        $isCustomized = is_array($saved) && !empty($saved);

        $examType = $defaultStream;
        $savedParsedYear = null;
        if (is_array($saved) && !empty($saved['exam_type'])) {
            [$savedClean, $savedParsedYear] = $this->splitExamTypeAndYear((string) $saved['exam_type']);
            $examType = $this->normalizeExamType($savedClean, $defaultStream);
        } elseif ($profileExam !== '') {
            [$profileClean, ] = $this->splitExamTypeAndYear($profileExam);
            $examType = $this->normalizeExamType($profileClean, $defaultStream);
        }

        $isNeet = (stripos($examType, 'NEET') !== false);
        $examStream = $isNeet ? 'NEET' : 'JEE';
        $defaultCollege = $isNeet ? 'AIIMS New Delhi (MBBS)' : 'IIT Bombay (CSE)';
        $defaultAir = 500;

        $dreamCollege = $defaultCollege;
        if (is_array($saved) && isset($saved['dream_college'])) {
            $cleaned = $this->sanitizeCollege((string) $saved['dream_college']);
            if ($cleaned !== '') {
                $dreamCollege = $cleaned;
            }
        }

        $targetAir = $defaultAir;
        if (is_array($saved) && isset($saved['target_air']) && is_numeric($saved['target_air'])) {
            $targetAir = max(1, min(50000, (int) $saved['target_air']));
        }

        $targetYear = $defaultYear;
        if (is_array($saved) && isset($saved['target_year']) && is_numeric($saved['target_year'])) {
            $targetYear = max(2025, min(2035, (int) $saved['target_year']));
        } elseif ($savedParsedYear !== null) {
            $targetYear = $savedParsedYear;
        }

        return [
            'exam_type'         => $examType,
            'exam_label'        => trim($examType . ' ' . $targetYear),
            'exam_stream'       => $examStream,
            'dream_college'     => $dreamCollege,
            'target_air'        => $targetAir,
            'target_year'       => $targetYear,
            'is_customized'     => $isCustomized,
            'benchmark_seconds' => $isNeet ? self::BENCHMARK_NEET_SECONDS : self::BENCHMARK_JEE_SECONDS,
        ];
    }

    /**
     * Validate, sanitize, and save student's Dream Target into wp_usermeta.
     *
     * @param int $studentId
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function setDreamTarget(int $studentId, array $input): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.');
        }

        $current = $this->getDreamTarget($studentId);
        $examType = $current['exam_type'];
        $parsedYearFromExam = null;

        // Admission Lock: Check if caller is student and if admission record is locked
        $isAdmin = (function_exists('cnm_is_admin_console_request') && cnm_is_admin_console_request())
            || (function_exists('current_user_can') && current_user_can('manage_options'));
        $existingAdmissionExam = (string) get_user_meta($studentId, 'cnm_target_exam', true);
        $existingAdmissionYear = (string) get_user_meta($studentId, 'cnm_target_year', true);
        $isAdmissionLocked = !$isAdmin && (!empty($existingAdmissionExam) || !empty($current['exam_type']));

        if (!$isAdmissionLocked && array_key_exists('exam_type', $input) && trim((string) $input['exam_type']) !== '') {
            [$rawExam, $parsedYearFromExam] = $this->splitExamTypeAndYear((string) $input['exam_type']);
            $allowed = ['JEE', 'JEE MAIN', 'JEE ADVANCED', 'NEET', 'NEET UG'];
            if (!in_array($rawExam, $allowed, true)) {
                throw new InvalidArgumentException('Exam type must be JEE or NEET.');
            }
            $examType = $rawExam;
        } elseif ($isAdmissionLocked && !empty($existingAdmissionExam)) {
            $examType = $existingAdmissionExam;
        }

        $isNeet = (stripos($examType, 'NEET') !== false);
        $dreamCollege = $current['dream_college'];
        if (array_key_exists('dream_college', $input)) {
            $cleaned = $this->sanitizeCollege((string) $input['dream_college']);
            if ($cleaned === '') {
                $dreamCollege = $isNeet ? 'AIIMS New Delhi (MBBS)' : 'IIT Bombay (CSE)';
            } else {
                $dreamCollege = $cleaned;
            }
        }

        $targetAir = (int) $current['target_air'];
        if (array_key_exists('target_air', $input) && $input['target_air'] !== '' && $input['target_air'] !== null) {
            if (!is_numeric($input['target_air'])) {
                throw new InvalidArgumentException('Target AIR must be a numeric rank.');
            }
            $targetAir = max(1, min(50000, (int) $input['target_air']));
        }

        $targetYear = (int) $current['target_year'];
        if ($isAdmissionLocked && !empty($existingAdmissionYear) && is_numeric($existingAdmissionYear)) {
            $targetYear = (int) $existingAdmissionYear;
        } else {
            $hasExplicitYear = array_key_exists('target_year', $input)
                && $input['target_year'] !== ''
                && $input['target_year'] !== null
                && is_numeric($input['target_year']);
            if ($hasExplicitYear) {
                $targetYear = max(2025, min(2035, (int) $input['target_year']));
            } elseif ($parsedYearFromExam !== null) {
                $targetYear = $parsedYearFromExam;
            }
        }

        $payload = [
            'exam_type'     => $examType,
            'dream_college' => $dreamCollege,
            'target_air'    => $targetAir,
            'target_year'   => $targetYear,
            'updated_at'    => $this->nowIst()->format('Y-m-d H:i:s'),
        ];

        update_user_meta($studentId, self::META_DREAM_TARGET, $payload);
        $normalizedExam = $isNeet ? 'NEET' : 'JEE';
        if (!$isAdmissionLocked || empty($existingAdmissionExam)) {
            update_user_meta($studentId, 'cnm_target_exam', $normalizedExam);
        }

        return $this->getDreamTarget($studentId);
    }

    /**
     * Read active daily energy / vibe mode for a student ('beast' | 'flow' | 'mvd').
     *
     * @param int $studentId
     * @return string
     */
    public function getVibeMode(int $studentId): string {
        $raw = strtolower(trim((string) get_user_meta($studentId, self::META_VIBE_MODE, true)));
        return in_array($raw, self::VIBE_MODES, true) ? $raw : 'flow';
    }

    /**
     * Persist validated daily energy / vibe mode in wp_usermeta.
     *
     * @param int $studentId
     * @param string $mode
     * @return string
     */
    public function setVibeMode(int $studentId, string $mode): string {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.');
        }

        $normalized = strtolower(trim(sanitize_text_field($mode)));
        if (!in_array($normalized, self::VIBE_MODES, true)) {
            throw new InvalidArgumentException("Invalid vibe_mode. Allowed: beast, flow, mvd.");
        }

        update_user_meta($studentId, self::META_VIBE_MODE, $normalized);

        return $normalized;
    }

    /**
     * Compute real read-only weekly subject mix from cnm_focus_sessions and canonical power_planner.
     *
     * @param int $studentId
     * @param \DateTimeImmutable $nowIst
     * @param string $examStream 'NEET' or 'JEE'
     * @return array{mix: array<int, array{subject: string, minutes: int, sessions: int, pct: int}>, total_minutes: int}
     */
    public function computeWeeklySubjectMix(int $studentId, \DateTimeImmutable $nowIst, string $examStream = 'JEE'): array {
        $isNeet = (stripos($examStream, 'NEET') !== false);
        $thirdSubject = $isNeet ? 'Biology' : 'Mathematics';
        $canonicalSubjects = ['Physics', 'Chemistry', $thirdSubject];

        $minutes = [
            'Physics'      => 0,
            'Chemistry'    => 0,
            $thirdSubject  => 0,
        ];
        $sessions = [
            'Physics'      => 0,
            'Chemistry'    => 0,
            $thirdSubject  => 0,
        ];

        $p = $this->wpdb->prefix;
        $monday = $nowIst->modify('this week monday')->format('Y-m-d');
        $sunday = $nowIst->modify('this week sunday')->format('Y-m-d');

        // 1. Authoritative timer minutes from completed focus sessions this week
        if ($this->tableExists('cnm_focus_sessions')) {
            $startWeek = $monday . ' 00:00:00';
            $endWeek = $sunday . ' 23:59:59';
            $hasAcademicSubjects = $this->tableExists('cnm_academic_subjects');
            if ($hasAcademicSubjects) {
                $rows = $this->wpdb->get_results($this->wpdb->prepare("
                    SELECT COALESCE(sub.subject_name, fs.subject_label, '') as subject_name,
                           COALESCE(SUM(fs.duration_seconds), 0) as total_sec,
                           COUNT(*) as count
                    FROM {$p}cnm_focus_sessions fs
                    LEFT JOIN {$p}cnm_academic_subjects sub ON fs.subject_id = sub.subject_id
                    WHERE fs.student_id = %d 
                      AND (fs.completion_status = 'completed' OR fs.completion_status = 'fully')
                      AND fs.completed_at BETWEEN %s AND %s
                    GROUP BY subject_name
                ", $studentId, $startWeek, $endWeek), ARRAY_A) ?: [];
            } else {
                $rows = $this->wpdb->get_results($this->wpdb->prepare("
                    SELECT COALESCE(fs.subject_label, '') as subject_name,
                           COALESCE(SUM(fs.duration_seconds), 0) as total_sec,
                           COUNT(*) as count
                    FROM {$p}cnm_focus_sessions fs
                    WHERE fs.student_id = %d 
                      AND (fs.completion_status = 'completed' OR fs.completion_status = 'fully')
                      AND fs.completed_at BETWEEN %s AND %s
                    GROUP BY fs.subject_label
                ", $studentId, $startWeek, $endWeek), ARRAY_A) ?: [];
            }

            foreach ($rows as $r) {
                $subj = $this->mapToCanonicalSubject((string) ($r['subject_name'] ?? ''), $isNeet);
                if ($subj !== null) {
                    $sec = (int) ($r['total_sec'] ?? 0);
                    $minutes[$subj] += (int) round($sec / 60);
                    $sessions[$subj] += (int) ($r['count'] ?? 0);
                }
            }
        }

        // 2. Also inspect canonical power_planner completed blocks this week to credit session count
        if ($this->tableExists('cnm_universal_tool_states')) {
            $plannerRow = $this->wpdb->get_row($this->wpdb->prepare("
                SELECT data FROM {$p}cnm_universal_tool_states
                WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' AND (status IS NULL OR status != 'deleted')
                ORDER BY id DESC LIMIT 1
            ", $studentId));
            if ($plannerRow && !empty($plannerRow->data)) {
                $pData = json_decode($plannerRow->data, true);
                if (is_array($pData) && !empty($pData['planner']) && is_array($pData['planner'])) {
                    foreach ($pData['planner'] as $pDate => $pDay) {
                        if ($pDate >= $monday && $pDate <= $sunday && !empty($pDay['blocks']) && is_array($pDay['blocks'])) {
                            foreach ($pDay['blocks'] as $blk) {
                                $isCompleted = in_array(strtolower($blk['status'] ?? ''), ['completed', 'done', 'complete'], true) || !empty($blk['is_completed']);
                                if ($isCompleted) {
                                    $subj = $this->mapToCanonicalSubject((string) ($blk['subject'] ?? ''), $isNeet);
                                    if ($subj !== null) {
                                        $sessions[$subj]++;
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }

        $totalMinutes = $minutes['Physics'] + $minutes['Chemistry'] + $minutes[$thirdSubject];
        $mix = [];
        foreach ($canonicalSubjects as $subj) {
            $m = $minutes[$subj];
            $pct = $totalMinutes > 0 ? (int) round(($m / $totalMinutes) * 100) : 0;
            $mix[] = [
                'subject'  => $subj,
                'minutes'  => $m,
                'sessions' => $sessions[$subj],
                'pct'      => $pct,
            ];
        }

        return [
            'mix'           => $mix,
            'total_minutes' => $totalMinutes,
        ];
    }

    /**
     * Map arbitrary subject string to one of the 3 canonical exam subjects.
     */
    protected function mapToCanonicalSubject(string $raw, bool $isNeet): ?string {
        $clean = trim($raw);
        if ($clean === '') {
            return null;
        }
        if (stripos($clean, 'Phys') !== false) {
            return 'Physics';
        }
        if (stripos($clean, 'Chem') !== false) {
            return 'Chemistry';
        }
        if ($isNeet) {
            if (stripos($clean, 'Bio') !== false || stripos($clean, 'Botan') !== false || stripos($clean, 'Zool') !== false) {
                return 'Biology';
            }
        } else {
            if (stripos($clean, 'Math') !== false) {
                return 'Mathematics';
            }
        }
        return null;
    }

    /**
     * Record a 1-tap Error DNA tag in wp_usermeta ring buffer (capped at 200 items)
     * and return the updated Error DNA summary.
     *
     * @param int $studentId
     * @param int $questionId
     * @param int $lessonId
     * @param string $dnaType
     * @return array<string, mixed>
     */
    public function recordQuickDnaTag(int $studentId, int $questionId, int $lessonId, string $dnaType): array {
        if ($studentId <= 0) {
            throw new InvalidArgumentException('Valid student ID required.');
        }

        $normalizedType = strtolower(trim(sanitize_text_field($dnaType)));
        if (!in_array($normalizedType, self::DNA_TYPES, true)) {
            throw new InvalidArgumentException('Invalid dna_type. Allowed: concept_gap, formula_slip, calc_trap, time_panic.');
        }

        $qid = max(0, $questionId);
        $lid = max(0, $lessonId);
        if ($qid === 0 && $lid === 0) {
            throw new InvalidArgumentException('Either question_id or lesson_id must be positive.');
        }

        $existing = get_user_meta($studentId, self::META_DNA_QUICK_TAGS, true);
        $buffer = is_array($existing) ? array_values($existing) : [];

        $entry = [
            'question_id' => $qid,
            'lesson_id'   => $lid,
            'dna_type'    => $normalizedType,
            'tagged_at'   => $this->nowIst()->format('Y-m-d H:i:s'),
        ];

        $buffer[] = $entry;
        if (count($buffer) > self::QUICK_TAG_CAP) {
            $buffer = array_slice($buffer, -self::QUICK_TAG_CAP);
        }

        update_user_meta($studentId, self::META_DNA_QUICK_TAGS, $buffer);

        $summary = $this->computeErrorDnaAndUnlockableMarks($studentId);

        return [
            'last_tag'     => $entry,
            'buffer_count' => count($buffer),
            'error_dna'    => $summary['error_dna'],
        ];
    }

    /**
     * Compute real solving velocity, accuracy, benchmark pace status, and active combo streak.
     *
     * @param int $studentId
     * @param int $benchmarkSec
     * @return array<string, mixed>
     */
    protected function computeSolvingVelocity(int $studentId, int $benchmarkSec): array {
        $p = $this->wpdb->prefix;

        $firstAttemptQuestions = 0;
        $firstAttemptCorrect   = 0;
        $fallbackQuestions     = 0;
        $fallbackCorrect       = 0;

        $totalTimedSeconds     = 0;
        $totalTimedQuestions   = 0;
        $independentSolved     = 0;
        $gradedOutcomes        = [];

        if ($this->tableExists('cnm_checkpoint_attempts')) {
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, attempt_number, total_questions, correct_count, incorrect_count,
                        created_at, submitted_at, snapshot_data, detailed_results
                 FROM {$p}cnm_checkpoint_attempts
                 WHERE student_id = %d AND status = 'completed'
                 ORDER BY COALESCE(submitted_at, updated_at, created_at) ASC, id ASC",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($rows as $row) {
                $qAnswered = (int) ($row['correct_count'] ?? 0) + (int) ($row['incorrect_count'] ?? 0);
                $qTotal = max($qAnswered, (int) ($row['total_questions'] ?? 0));
                $qCorrect = (int) ($row['correct_count'] ?? 0);

                $fallbackQuestions += $qAnswered > 0 ? $qAnswered : $qTotal;
                $fallbackCorrect += $qCorrect;

                if ((int) ($row['attempt_number'] ?? 1) === 1) {
                    $firstAttemptQuestions += $qAnswered > 0 ? $qAnswered : $qTotal;
                    $firstAttemptCorrect += $qCorrect;
                }

                $snapshot = !empty($row['snapshot_data']) ? json_decode((string) $row['snapshot_data'], true) : null;
                if (is_array($snapshot) && isset($snapshot['submitted_evidence']['independently_solved_count'])) {
                    $independentSolved += (int) $snapshot['submitted_evidence']['independently_solved_count'];
                } elseif ((int) ($row['attempt_number'] ?? 1) === 1) {
                    $independentSolved += $qCorrect;
                }

                $detailed = !empty($row['detailed_results']) ? json_decode((string) $row['detailed_results'], true) : null;
                $foundPerItemTiming = false;
                if (is_array($detailed)) {
                    foreach ($detailed as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        if (empty($item['is_unattempted'])) {
                            $gradedOutcomes[] = !empty($item['is_correct']);
                        }
                        if (isset($item['time_spent_seconds']) && is_numeric($item['time_spent_seconds'])) {
                            $itemSec = (int) $item['time_spent_seconds'];
                            if ($itemSec > 0 && $itemSec <= 1800) {
                                $totalTimedSeconds += $itemSec;
                                $totalTimedQuestions++;
                                $foundPerItemTiming = true;
                            }
                        }
                    }
                } elseif ($qAnswered > 0) {
                    // Attempt row without detailed JSON: preserve chronological correct/incorrect trace.
                    for ($i = 0; $i < (int) ($row['incorrect_count'] ?? 0); $i++) {
                        $gradedOutcomes[] = false;
                    }
                    for ($i = 0; $i < $qCorrect; $i++) {
                        $gradedOutcomes[] = true;
                    }
                }

                if (!$foundPerItemTiming && $qAnswered > 0 && !empty($row['submitted_at']) && !empty($row['created_at'])) {
                    $tStart = strtotime((string) $row['created_at']);
                    $tEnd = strtotime((string) $row['submitted_at']);
                    if ($tStart !== false && $tEnd !== false && $tEnd > $tStart) {
                        $delta = $tEnd - $tStart;
                        if ($delta >= $qAnswered && $delta <= 7200) {
                            $totalTimedSeconds += $delta;
                            $totalTimedQuestions += $qAnswered;
                        }
                    }
                }
            }
        }

        if ($this->tableExists('cnm_reinforce_drills')) {
            $drills = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT elapsed_seconds, correct_count, incorrect_count, results_json
                 FROM {$p}cnm_reinforce_drills
                 WHERE student_id = %d AND status IN ('completed', 'timed_out')
                 ORDER BY COALESCE(completed_at, updated_at, created_at) ASC, id ASC",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($drills as $drill) {
                $dCorrect = (int) ($drill['correct_count'] ?? 0);
                $dIncorrect = (int) ($drill['incorrect_count'] ?? 0);
                $dAnswered = $dCorrect + $dIncorrect;

                if ($dAnswered > 0) {
                    $firstAttemptQuestions += $dAnswered;
                    $firstAttemptCorrect += $dCorrect;
                    $fallbackQuestions += $dAnswered;
                    $fallbackCorrect += $dCorrect;
                    $independentSolved += $dCorrect;

                    $elapsed = (int) ($drill['elapsed_seconds'] ?? 0);
                    if ($elapsed > 0 && $elapsed <= 14400) {
                        $totalTimedSeconds += $elapsed;
                        $totalTimedQuestions += $dAnswered;
                    }
                }

                $dResults = !empty($drill['results_json']) ? json_decode((string) $drill['results_json'], true) : null;
                if (is_array($dResults)) {
                    foreach ($dResults as $dr) {
                        if (!is_array($dr)) {
                            continue;
                        }
                        $st = (string) ($dr['status'] ?? '');
                        if ($st === 'correct') {
                            $gradedOutcomes[] = true;
                        } elseif ($st === 'incorrect') {
                            $gradedOutcomes[] = false;
                        }
                    }
                }
            }
        }

        // Supplement timing from consecutive first_answer events when attempt/drill clocks lacked deltas.
        $eventAnswers = 0;
        if ($this->tableExists('cnm_practice_events')) {
            $events = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT checkpoint_id, attempt_number, created_at
                 FROM {$p}cnm_practice_events
                 WHERE student_id = %d AND event_type = 'first_answer'
                 ORDER BY checkpoint_id ASC, attempt_number ASC, created_at ASC, id ASC",
                $studentId
            ), ARRAY_A) ?: [];

            $eventAnswers = count($events);
            if ($totalTimedQuestions === 0 && $eventAnswers >= 2) {
                $prevScope = '';
                $prevTs = 0;
                foreach ($events as $ev) {
                    $scope = ((int) $ev['checkpoint_id']) . ':' . ((int) $ev['attempt_number']);
                    $ts = strtotime((string) $ev['created_at']) ?: 0;
                    if ($scope === $prevScope && $ts > $prevTs) {
                        $diff = $ts - $prevTs;
                        if ($diff >= 3 && $diff <= 600) {
                            $totalTimedSeconds += $diff;
                            $totalTimedQuestions++;
                        }
                    }
                    $prevScope = $scope;
                    $prevTs = $ts;
                }
            }
        }

        // Fallback timing from mock autopsy per-question logs if REINFORCE lacks timing evidence.
        if ($totalTimedQuestions === 0 && $this->tableExists('cnm_mock_autopsy_items')) {
            $autopsyRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT COALESCE(SUM(time_spent_seconds), 0) AS sec_sum,
                        COUNT(*) AS cnt
                 FROM {$p}cnm_mock_autopsy_items
                 WHERE student_id = %d AND time_spent_seconds > 0",
                $studentId
            ), ARRAY_A);
            if ($autopsyRow && (int) ($autopsyRow['cnt'] ?? 0) > 0) {
                $totalTimedSeconds = (int) $autopsyRow['sec_sum'];
                $totalTimedQuestions = (int) $autopsyRow['cnt'];
            }
        }

        $questionsSolved = $firstAttemptQuestions > 0 ? $firstAttemptQuestions : $fallbackQuestions;
        $questionsCorrect = $firstAttemptQuestions > 0 ? $firstAttemptCorrect : $fallbackCorrect;
        $questionsSolved = max($questionsSolved, $eventAnswers);

        $hasAccuracyData = ($questionsSolved > 0 && ($firstAttemptQuestions > 0 || $fallbackQuestions > 0));
        $accuracyBase = $firstAttemptQuestions > 0 ? $firstAttemptQuestions : $fallbackQuestions;
        $accuracyPct = $accuracyBase > 0 ? round(($questionsCorrect / $accuracyBase) * 100, 1) : 0.0;

        $hasTimingData = $totalTimedQuestions > 0;
        $avgSecPerQ = $hasTimingData ? max(1, (int) round($totalTimedSeconds / $totalTimedQuestions)) : null;
        $paceDelta = $avgSecPerQ !== null ? ($avgSecPerQ - $benchmarkSec) : null;

        if ($avgSecPerQ === null) {
            $paceStatus = 'calibrating';
            $paceLabel  = 'Calibrating Pace';
        } elseif ($avgSecPerQ <= $benchmarkSec) {
            $paceStatus = 'fast';
            $paceLabel  = 'Ahead of Pace';
        } elseif ($avgSecPerQ <= (int) round($benchmarkSec * 1.25)) {
            $paceStatus = 'on_pace';
            $paceLabel  = 'On Benchmark';
        } else {
            $paceStatus = 'slow';
            $paceLabel  = 'Speed Bottleneck';
        }

        $comboStreak = 0;
        for ($i = count($gradedOutcomes) - 1; $i >= 0; $i--) {
            if ($gradedOutcomes[$i] === true) {
                $comboStreak++;
            } else {
                break;
            }
        }

        return [
            'avg_seconds_per_q'   => $avgSecPerQ,
            'avg_seconds'         => $avgSecPerQ,
            'avg_time_seconds'    => $avgSecPerQ,
            'benchmark_seconds'   => $benchmarkSec,
            'has_timing_data'     => $hasTimingData,
            'is_calibrating'      => !$hasTimingData,
            'has_accuracy_data'   => $hasAccuracyData,
            'accuracy_pct'        => $accuracyPct,
            'questions_solved'    => $questionsSolved,
            'questions_correct'   => $questionsCorrect,
            'independent_solved'  => $independentSolved,
            'pace_delta_seconds'  => $paceDelta,
            'pace_status'         => $paceStatus,
            'pace_label'          => $paceLabel,
            'active_combo_streak' => $comboStreak,
        ];
    }

    /**
     * Compute real unlockable marks and 4-category Error DNA distribution.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    protected function computeErrorDnaAndUnlockableMarks(int $studentId): array {
        $p = $this->wpdb->prefix;
        $counts = [
            'concept_gap'  => 0,
            'formula_slip' => 0,
            'calc_trap'    => 0,
            'time_panic'   => 0,
        ];

        $autopsyMarks = 0.0;
        $linkedReassessmentIds = [];

        if ($this->tableExists('cnm_mock_autopsy_items')) {
            $autopsyRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT primary_cause, outcome, marks_difference, marks_unearned, marks_penalty, reassessment_id
                 FROM {$p}cnm_mock_autopsy_items
                 WHERE student_id = %d",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($autopsyRows as $row) {
                $dnaKey = $this->mapAutopsyCauseToDnaKey((string) ($row['primary_cause'] ?? ''));
                if ($dnaKey !== null) {
                    $counts[$dnaKey]++;
                }

                $outcome = strtolower(trim((string) ($row['outcome'] ?? '')));
                if ($outcome !== 'correct') {
                    $diff = (float) ($row['marks_difference'] ?? 0);
                    if ($diff <= 0) {
                        $diff = (float) ($row['marks_unearned'] ?? 0) + (float) ($row['marks_penalty'] ?? 0);
                    }
                    $autopsyMarks += ($diff > 0) ? $diff : 4.0;
                }

                if (!empty($row['reassessment_id'])) {
                    $linkedReassessmentIds[(int) $row['reassessment_id']] = true;
                }
            }
        }

        $pendingReassessmentsCount = 0;
        $unlinkedPendingCount = 0;
        if ($this->tableExists('cnm_practice_reassessments')) {
            $pendingRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id
                 FROM {$p}cnm_practice_reassessments
                 WHERE student_id = %d AND status = 'pending'",
                $studentId
            ), ARRAY_A) ?: [];

            $pendingReassessmentsCount = count($pendingRows);
            foreach ($pendingRows as $pr) {
                $rid = (int) ($pr['id'] ?? 0);
                if (!isset($linkedReassessmentIds[$rid])) {
                    $unlinkedPendingCount++;
                }
            }
        }

        // Merge quick 1-tap DNA tags recorded in wp_usermeta.
        $quickTags = get_user_meta($studentId, self::META_DNA_QUICK_TAGS, true);
        if (is_array($quickTags)) {
            foreach ($quickTags as $tag) {
                if (is_array($tag) && isset($tag['dna_type']) && isset($counts[$tag['dna_type']])) {
                    $counts[$tag['dna_type']]++;
                }
            }
        }

        $totalDna = array_sum($counts);
        $dominantKey = null;
        $maxCount = 0;
        $items = [];

        foreach (self::DNA_TYPES as $key) {
            $cnt = $counts[$key];
            $pct = $totalDna > 0 ? round(($cnt / $totalDna) * 100, 1) : 0.0;
            if ($cnt > $maxCount) {
                $maxCount = $cnt;
                $dominantKey = $key;
            }
            $meta = self::DNA_META[$key];
            $items[] = [
                'key'   => $key,
                'label' => $meta['label'],
                'icon'  => $meta['icon'],
                'tone'  => $meta['tone'],
                'count' => $cnt,
                'pct'   => $pct,
            ];
        }

        $autopsyRounded = (int) round($autopsyMarks);
        $reassessmentMarks = $unlinkedPendingCount * 4;
        $unlockableMarks = $autopsyRounded + $reassessmentMarks;

        return [
            'unlockable_marks' => $unlockableMarks,
            'unlockable_marks_breakdown' => [
                'autopsy_marks'         => $autopsyRounded,
                'reassessment_marks'    => $reassessmentMarks,
                'pending_reassessments' => $pendingReassessmentsCount,
            ],
            'error_dna' => [
                'concept_gap'    => $counts['concept_gap'],
                'formula_slip'   => $counts['formula_slip'],
                'calc_trap'      => $counts['calc_trap'],
                'time_panic'     => $counts['time_panic'],
                'total'          => $totalDna,
                'dominant'       => $dominantKey,
                'dominant_label' => $dominantKey !== null ? self::DNA_META[$dominantKey]['label'] : null,
                'items'          => $items,
            ],
        ];
    }

    /**
     * Build 84-day daily consistency array from focus sessions, checkpoint attempts,
     * review history, and read-only power_planner blocks.
     *
     * @param int $studentId
     * @param DateTimeImmutable $nowIst
     * @return array<string, mixed>
     */
    protected function computeHeatmap84d(int $studentId, DateTimeImmutable $nowIst): array {
        $p = $this->wpdb->prefix;
        $startDateObj = $nowIst->sub(new DateInterval('P83D'));
        $startDate = $startDateObj->format('Y-m-d');
        $startDateTime = $startDate . ' 00:00:00';

        $daily = [];
        for ($i = 0; $i < 84; $i++) {
            $d = $startDateObj->add(new DateInterval("P{$i}D"))->format('Y-m-d');
            $daily[$d] = [
                'date'              => $d,
                'focus_minutes'     => 0,
                'problems_solved'   => 0,
                'tasks_completed'   => 0,
                'reviews_completed' => 0,
                'intensity_level'   => 0,
            ];
        }

        // 1. Focus sessions
        if ($this->tableExists('cnm_focus_sessions')) {
            $focusRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT DATE(completed_at) AS d, COALESCE(SUM(duration_seconds), 0) AS sec_total
                 FROM {$p}cnm_focus_sessions
                 WHERE student_id = %d AND completed_at >= %s
                 GROUP BY DATE(completed_at)",
                $studentId,
                $startDateTime
            ), ARRAY_A) ?: [];
            foreach ($focusRows as $fr) {
                $d = (string) ($fr['d'] ?? '');
                if (isset($daily[$d])) {
                    $daily[$d]['focus_minutes'] += (int) round(((int) ($fr['sec_total'] ?? 0)) / 60);
                }
            }
        }

        // 2. Checkpoint attempts + completed drills
        if ($this->tableExists('cnm_checkpoint_attempts')) {
            $attRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT DATE(COALESCE(submitted_at, created_at)) AS d,
                        COALESCE(SUM(GREATEST(correct_count + incorrect_count, total_questions)), 0) AS probs
                 FROM {$p}cnm_checkpoint_attempts
                 WHERE student_id = %d AND status = 'completed'
                   AND COALESCE(submitted_at, created_at) >= %s
                 GROUP BY DATE(COALESCE(submitted_at, created_at))",
                $studentId,
                $startDateTime
            ), ARRAY_A) ?: [];
            foreach ($attRows as $ar) {
                $d = (string) ($ar['d'] ?? '');
                if (isset($daily[$d])) {
                    $daily[$d]['problems_solved'] += (int) ($ar['probs'] ?? 0);
                }
            }
        }

        if ($this->tableExists('cnm_reinforce_drills')) {
            $drillRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT DATE(COALESCE(completed_at, updated_at)) AS d,
                        COALESCE(SUM(correct_count + incorrect_count), 0) AS probs
                 FROM {$p}cnm_reinforce_drills
                 WHERE student_id = %d AND status IN ('completed', 'timed_out')
                   AND COALESCE(completed_at, updated_at) >= %s
                 GROUP BY DATE(COALESCE(completed_at, updated_at))",
                $studentId,
                $startDateTime
            ), ARRAY_A) ?: [];
            foreach ($drillRows as $dr) {
                $d = (string) ($dr['d'] ?? '');
                if (isset($daily[$d])) {
                    $daily[$d]['problems_solved'] += (int) ($dr['probs'] ?? 0);
                }
            }
        }

        // 3. Spaced recall reviews
        if ($this->tableExists('cnm_review_history')) {
            $revRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT COALESCE(actual_review_date, DATE(reviewed_at)) AS d, COUNT(*) AS cnt
                 FROM {$p}cnm_review_history
                 WHERE student_id = %d
                   AND COALESCE(actual_review_date, DATE(reviewed_at)) >= %s
                 GROUP BY COALESCE(actual_review_date, DATE(reviewed_at))",
                $studentId,
                $startDate
            ), ARRAY_A) ?: [];
            foreach ($revRows as $rr) {
                $d = (string) ($rr['d'] ?? '');
                if (isset($daily[$d])) {
                    $daily[$d]['reviews_completed'] += (int) ($rr['cnt'] ?? 0);
                }
            }
        }

        // 4. Read-only power_planner completed blocks
        if ($this->tableExists('cnm_universal_tool_states')) {
            $plannerJson = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT data
                 FROM {$p}cnm_universal_tool_states
                 WHERE student_id = %d AND tool_type = 'power_planner' AND tool_key = 'default' AND status != 'deleted'
                 LIMIT 1",
                $studentId
            ));
            if (is_string($plannerJson) && $plannerJson !== '') {
                $decoded = json_decode($plannerJson, true);
                if (is_array($decoded) && isset($decoded['planner']) && is_array($decoded['planner'])) {
                    foreach ($decoded['planner'] as $dateKey => $dayObj) {
                        if (!isset($daily[$dateKey]) || !is_array($dayObj)) {
                            continue;
                        }
                        $blocks = $dayObj['blocks'] ?? [];
                        if (!is_array($blocks)) {
                            continue;
                        }
                        foreach ($blocks as $block) {
                            if (!is_array($block)) {
                                continue;
                            }
                            $isDone = !empty($block['is_completed']) || (($block['status'] ?? '') === 'Completed');
                            if ($isDone) {
                                $daily[$dateKey]['tasks_completed']++;
                            }
                        }
                    }
                }
            }
        }

        $activeDays = 0;
        $totalFocus = 0;
        $totalProblems = 0;
        $totalTasks = 0;

        foreach ($daily as $d => $cell) {
            $focusScore = $cell['focus_minutes'] > 0 ? max(1, (int) floor($cell['focus_minutes'] / 15)) : 0;
            $score = $focusScore + $cell['problems_solved'] + ($cell['tasks_completed'] * 2) + $cell['reviews_completed'];

            if ($score <= 0) {
                $level = 0;
            } elseif ($score <= 3) {
                $level = 1;
            } elseif ($score <= 8) {
                $level = 2;
            } elseif ($score <= 15) {
                $level = 3;
            } else {
                $level = 4;
            }

            $daily[$d]['intensity_level'] = $level;
            if ($level > 0) {
                $activeDays++;
            }
            $totalFocus += $cell['focus_minutes'];
            $totalProblems += $cell['problems_solved'];
            $totalTasks += $cell['tasks_completed'];
        }

        $days28 = array_slice($daily, -28);
        $activeDays28d = 0;
        foreach ($days28 as $dCell) {
            if ((int) ($dCell['intensity_level'] ?? 0) > 0) {
                $activeDays28d++;
            }
        }

        return [
            'days' => array_values($daily),
            'summary' => [
                'active_days_84d'     => $activeDays,
                'active_days_28d'     => $activeDays28d,
                'total_focus_minutes' => $totalFocus,
                'total_problems_84d'  => $totalProblems,
                'total_tasks_84d'     => $totalTasks,
            ],
        ];
    }

    /**
     * Compute XP level progression and streak multiplier from authoritative tables.
     *
     * @param int $studentId
     * @return array<string, mixed>
     */
    protected function computeXpBoost(int $studentId): array {
        $p = $this->wpdb->prefix;
        $totalXp = 0;

        if ($this->tableExists('cnm_xp_transactions')) {
            $totalXp = max(0, (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COALESCE(SUM(xp_amount), 0) FROM {$p}cnm_xp_transactions WHERE student_id = %d",
                $studentId
            )));
        } else {
            $totalXp = max(0, (int) get_user_meta($studentId, 'cnm_total_xp', true));
        }

        if (class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)) {
            $lvlProfile = \CNM\Dashboard\Services\Gamification\UnifiedXPEngine::computeLevelProfile($totalXp);
            $currentLevel = (int) $lvlProfile['level'];
            $xpIntoLevel = (int) $lvlProfile['xp_in_level'];
            $xpNeededForLevel = (int) $lvlProfile['xp_needed_for_level'];
            $xpToNext = (int) $lvlProfile['xp_to_next_level'];
            $progressPct = (float) $lvlProfile['level_progress_pct'];
            $rankTitle = (string) $lvlProfile['rank_title'];
        } else {
            $currentLevel = max(1, (int) floor($totalXp / self::XP_PER_LEVEL) + 1);
            $xpIntoLevel = $totalXp % self::XP_PER_LEVEL;
            $xpNeededForLevel = self::XP_PER_LEVEL;
            $xpToNext = self::XP_PER_LEVEL - $xpIntoLevel;
            $progressPct = round(($xpIntoLevel / self::XP_PER_LEVEL) * 100, 1);
            $rankTitle = 'Cadet';
        }

        $streakDays = 0;
        $freezeTokens = 0;
        $isFrozen = false;

        if ($this->tableExists('cnm_streaks')) {
            $sRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT current_streak, freeze_tokens, is_frozen FROM {$p}cnm_streaks WHERE student_id = %d LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($sRow)) {
                $streakDays = max(0, (int) ($sRow['current_streak'] ?? 0));
                $freezeTokens = max(0, (int) ($sRow['freeze_tokens'] ?? 0));
                $isFrozen = !empty($sRow['is_frozen']);
            }
        }

        $multInfo = class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)
            ? \CNM\Dashboard\Services\Gamification\UnifiedXPEngine::getStreakMultiplier($streakDays)
            : ['multiplier' => ($streakDays >= 7 ? 1.5 : ($streakDays >= 3 ? 1.25 : 1.0)), 'label' => ($streakDays >= 7 ? '1.5x' : ($streakDays >= 3 ? '1.25x' : '1.0x'))];
        $multiplier = (float) $multInfo['multiplier'];
        $multiplierLabel = (string) $multInfo['label'];

        return [
            'total_xp'            => $totalXp,
            'current_level'       => $currentLevel,
            'level'               => $currentLevel,
            'rank_title'          => $rankTitle,
            'xp_per_level'        => $xpNeededForLevel,
            'xp_in_level'         => $xpIntoLevel,
            'xp_needed_for_level' => $xpNeededForLevel,
            'xp_into_level'       => $xpIntoLevel,
            'xp_to_next_level'    => $xpToNext,
            'level_progress_pct'  => $progressPct,
            'streak_days'         => $streakDays,
            'freeze_tokens'       => $freezeTokens,
            'is_frozen'           => $isFrozen,
            'multiplier'          => $multiplier,
            'multiplier_label'    => $multiplierLabel,
        ];
    }

    /**
     * Compute per-chapter REINFORCE mastery nodes and identify weakest-link blitz target.
     *
     * @param int $studentId
     * @param int $benchmarkSec
     * @return array<string, mixed>
     */
    protected function computeChapterMasteryAndWeakestLink(int $studentId, int $benchmarkSec): array {
        $p = $this->wpdb->prefix;
        if (
            !$this->tableExists('cnm_course_lessons')
            || !$this->tableExists('cnm_courses')
            || !$this->tableExists('cnm_checkpoints')
        ) {
            return ['chapters' => [], 'weakest_link' => null];
        }

        $hasAttempts = $this->tableExists('cnm_checkpoint_attempts');
        $hasSections = $this->tableExists('cnm_course_sections');
        $hasTopics = $this->tableExists('cnm_academic_topics');
        $hasSubjects = $this->tableExists('cnm_academic_subjects');
        $hasLessonMeta = $this->tableExists('cnm_course_lesson_meta');

        $sectionJoin = $hasSections ? "LEFT JOIN {$p}cnm_course_sections sec ON sec.id = l.section_id" : '';
        $sectionCol  = $hasSections ? 'sec.title AS section_title' : "'' AS section_title";

        $sets = $this->wpdb->get_results(
            "SELECT l.id AS lesson_id, l.title AS lesson_title, l.course_id,
                    c.title AS course_title, chk.id AS checkpoint_id,
                    {$sectionCol}
             FROM {$p}cnm_course_lessons l
             INNER JOIN {$p}cnm_courses c ON c.id = l.course_id
             INNER JOIN {$p}cnm_checkpoints chk ON chk.lesson_id = l.id AND chk.status = 'published'
             {$sectionJoin}
             WHERE LOWER(c.product_code) = 'reinforce'
               AND c.status = 'published'
               " . ltrim(\CNM\Dashboard\Database\CourseRepository::studentVisibleCourseSqlFilter('c')) . "
               AND l.status = 'published'
             ORDER BY c.sort_order ASC, l.sort_order ASC, l.id ASC
             LIMIT 36",
            ARRAY_A
        ) ?: [];

        if (empty($sets)) {
            return ['chapters' => [], 'weakest_link' => null];
        }

        $attemptsByChk = [];
        if ($hasAttempts) {
            $attRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT checkpoint_id, attempt_number, status, score_percentage, correct_count, incorrect_count,
                        total_questions, created_at, submitted_at
                 FROM {$p}cnm_checkpoint_attempts
                 WHERE student_id = %d
                 ORDER BY attempt_number ASC, id DESC",
                $studentId
            ), ARRAY_A) ?: [];

            foreach ($attRows as $ar) {
                $cid = (int) ($ar['checkpoint_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                if (!isset($attemptsByChk[$cid])) {
                    $attemptsByChk[$cid] = $ar;
                } elseif ($attemptsByChk[$cid]['status'] !== 'completed' && ($ar['status'] ?? '') === 'completed') {
                    $attemptsByChk[$cid] = $ar;
                }
            }
        }

        // Resolve taxonomy labels if metadata tables exist
        $subjectMap = [];
        $topicMap = [];
        if ($hasLessonMeta && $hasSubjects) {
            $lessonIds = array_map(fn($s) => (int) $s['lesson_id'], $sets);
            $placeholders = implode(',', array_fill(0, count($lessonIds), '%d'));
            $metaRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT lesson_id, meta_key, meta_value FROM {$p}cnm_course_lesson_meta
                 WHERE lesson_id IN ({$placeholders}) AND meta_key IN ('subject_id', 'topic_id')",
                ...$lessonIds
            ), ARRAY_A) ?: [];
            $lMeta = [];
            foreach ($metaRows as $mr) {
                $lMeta[(int) $mr['lesson_id']][$mr['meta_key']] = (int) $mr['meta_value'];
            }
            if (!empty($lMeta)) {
                $subjRows = $this->wpdb->get_results("SELECT subject_id, subject_name FROM {$p}cnm_academic_subjects", ARRAY_A) ?: [];
                foreach ($subjRows as $sr) {
                    $subjectMap[(int) $sr['subject_id']] = (string) $sr['subject_name'];
                }
                if ($hasTopics) {
                    $topRows = $this->wpdb->get_results("SELECT topic_id, topic_name FROM {$p}cnm_academic_topics", ARRAY_A) ?: [];
                    foreach ($topRows as $tr) {
                        $topicMap[(int) $tr['topic_id']] = (string) $tr['topic_name'];
                    }
                }
            }
        } else {
            $lMeta = [];
        }

        $chapters = [];
        $weakestCandidate = null;
        $lowestScore = 999.0;
        $firstUnstarted = null;

        foreach ($sets as $set) {
            $lid = (int) $set['lesson_id'];
            $chkId = (int) $set['checkpoint_id'];
            $subjId = $lMeta[$lid]['subject_id'] ?? 0;
            $topId = $lMeta[$lid]['topic_id'] ?? 0;

            $rawSubject = (string) ($subjectMap[$subjId] ?? ($set['course_title'] ?? ''));
            $subjectName = $this->sanitizeStudentFacingLabel($rawSubject, 'Core Concept');
            $cleanCourse = $this->sanitizeStudentFacingLabel((string) ($set['course_title'] ?? ''), '');
            $cleanTopic = $this->sanitizeStudentFacingLabel($topicMap[$topId] ?? '', '');
            $cleanSection = $this->sanitizeStudentFacingLabel((string) ($set['section_title'] ?? ''), '');
            $fallbackChapter = $cleanCourse ?: "{$subjectName} Practice Set";
            $cleanChapterName = $cleanTopic ?: ($cleanSection ?: $fallbackChapter);
            $chapterName = $cleanChapterName;
            $lessonTitle = $this->sanitizeStudentFacingLabel((string) $set['lesson_title'], $cleanChapterName);

            $att = $attemptsByChk[$chkId] ?? null;
            $status = 'untested';
            $accuracyPct = null;
            $avgSec = null;

            if ($att && ($att['status'] ?? '') === 'completed') {
                $accuracyPct = round((float) ($att['score_percentage'] ?? 0), 1);
                if ($accuracyPct >= 75.0) {
                    $status = 'mastered';
                } elseif ($accuracyPct >= 45.0) {
                    $status = 'building';
                } else {
                    $status = 'weak';
                }

                $answered = (int) ($att['correct_count'] ?? 0) + (int) ($att['incorrect_count'] ?? 0);
                if ($answered > 0 && !empty($att['submitted_at']) && !empty($att['created_at'])) {
                    $delta = strtotime((string) $att['submitted_at']) - strtotime((string) $att['created_at']);
                    if ($delta >= $answered && $delta <= 7200) {
                        $avgSec = (int) round($delta / $answered);
                    }
                }

                // Prefer lowest accuracy, or tie-break by slower speed
                $rankScore = $accuracyPct - ($avgSec !== null && $avgSec > $benchmarkSec ? 5.0 : 0.0);
                if ($rankScore < $lowestScore) {
                    $lowestScore = $rankScore;
                    $weakestCandidate = [
                        'lesson_id'    => $lid,
                        'title'        => $lessonTitle,
                        'subject_name' => $subjectName,
                        'chapter_name' => $chapterName,
                        'accuracy_pct' => $accuracyPct,
                        'avg_sec'      => $avgSec,
                        'url'          => site_url('/dashboard/reinforce/workspace/' . $lid),
                        'reason'       => $accuracyPct < 60.0
                            ? "Lowest mastery ({$accuracyPct}%) — rapid targeted repair unlocks immediate gains."
                            : "Tighten accuracy ({$accuracyPct}%) and pacing toward {$benchmarkSec}s/q target.",
                    ];
                }
            } elseif ($att && ($att['status'] ?? '') === 'in_progress') {
                $status = 'in_progress';
                if ($firstUnstarted === null) {
                    $firstUnstarted = [
                        'lesson_id'    => $lid,
                        'title'        => $lessonTitle,
                        'subject_name' => $subjectName,
                        'chapter_name' => $chapterName,
                        'accuracy_pct' => null,
                        'avg_sec'      => null,
                        'url'          => site_url('/dashboard/reinforce/workspace/' . $lid),
                        'reason'       => 'Finish your in-progress practice set to see your chapter accuracy.',
                    ];
                }
            } elseif ($firstUnstarted === null) {
                $firstUnstarted = [
                    'lesson_id'    => $lid,
                    'title'        => $lessonTitle,
                    'subject_name' => $subjectName,
                    'chapter_name' => $chapterName,
                    'accuracy_pct' => null,
                    'avg_sec'      => null,
                    'url'          => site_url('/dashboard/reinforce/workspace/' . $lid),
                    'reason'       => 'Untested chapter — run a baseline diagnostic blitz.',
                ];
            }

            $chapters[] = [
                'lesson_id'    => $lid,
                'title'        => $lessonTitle,
                'subject_name' => $subjectName,
                'chapter_name' => $chapterName,
                'status'       => $status,
                'accuracy_pct' => $accuracyPct,
                'avg_sec'      => $avgSec,
                'url'          => site_url('/dashboard/reinforce/workspace/' . $lid),
            ];
        }

        return [
            'chapters'     => $chapters,
            'weakest_link' => $weakestCandidate ?? $firstUnstarted,
        ];
    }

    /**
     * Deterministically choose the highest-ROI Smart Next Move across all 5 programs.
     *
     * @param int $studentId
     * @param int $pendingReassessments
     * @param int $autopsyMarks
     * @param array<string, mixed>|null $weakestLink
     * @return array<string, mixed>
     */
    protected function computeSmartNextMove(
        int $studentId,
        int $pendingReassessments,
        int $autopsyMarks,
        ?array $weakestLink
    ): array {
        $p = $this->wpdb->prefix;
        $today = $this->nowIst()->format('Y-m-d');

        // 1. Highest priority: pending REINFORCE mistake reassessments
        if ($pendingReassessments > 0) {
            $marks = $pendingReassessments * 4;
            return [
                'program'         => 'REINFORCE',
                'badge'           => 'MISTAKE RECOVERY',
                'title'           => "Clear {$pendingReassessments} Pending Mistake Reassessment" . ($pendingReassessments > 1 ? 's' : ''),
                'reason'          => 'Re-solving captured mistakes turns negative marks into locked score gains.',
                'est_minutes'     => min(30, max(5, $pendingReassessments * 4)),
                'roi_marks_label' => "+{$marks} Marks ROI",
                'url'             => site_url('/dashboard/reinforce/reassessments'),
            ];
        }

        // 2. Due spaced review recall item
        if ($this->tableExists('cnm_review_items')) {
            $dueReview = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT concept_title, subject
                 FROM {$p}cnm_review_items
                 WHERE student_id = %d AND is_archived = 0 AND next_review_date <= %s
                 ORDER BY next_review_date ASC, id ASC
                 LIMIT 1",
                $studentId,
                $today
            ), ARRAY_A);
            if (is_array($dueReview) && !empty($dueReview['concept_title'])) {
                return [
                    'program'         => 'REFOCUS',
                    'badge'           => 'SPACED RECALL',
                    'title'           => 'Recall Due: ' . $this->truncateText((string) $dueReview['concept_title'], 48),
                    'reason'          => '2-minute active recall prevents forgetting-curve decay before your next mock.',
                    'est_minutes'     => 10,
                    'roi_marks_label' => '+4 Marks Retention',
                    'url'             => site_url('/dashboard#revision'),
                ];
            }
        }

        // 3. In-progress REINFORCE drill
        if ($this->tableExists('cnm_reinforce_drills')) {
            $activeDrill = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT drill_uid, title
                 FROM {$p}cnm_reinforce_drills
                 WHERE student_id = %d AND status = 'in_progress'
                 ORDER BY updated_at DESC
                 LIMIT 1",
                $studentId
            ), ARRAY_A);
            if (is_array($activeDrill) && !empty($activeDrill['drill_uid'])) {
                $cleanDrillTitle = $this->sanitizeStudentFacingLabel((string) ($activeDrill['title'] ?? ''), 'Speed Drill');
                return [
                    'program'         => 'REINFORCE',
                    'badge'           => 'RESUME TIMED DRILL',
                    'title'           => 'Finish: ' . $this->truncateText($cleanDrillTitle, 48),
                    'reason'          => 'Lock in your live timed drill before expiry to update velocity metrics.',
                    'est_minutes'     => 12,
                    'roi_marks_label' => '+8 Speed Momentum',
                    'url'             => site_url('/dashboard/reinforce/drills?drill=' . rawurlencode((string) $activeDrill['drill_uid'])),
                ];
            }
        }

        // 4. Open Mock Autopsy classification
        if ($autopsyMarks > 0 && $this->tableExists('cnm_mock_autopsies')) {
            $openAutopsy = $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT autopsy_uid FROM {$p}cnm_mock_autopsies
                 WHERE student_id = %d AND status != 'completed'
                 ORDER BY updated_at DESC LIMIT 1",
                $studentId
            ));
            if (!empty($openAutopsy)) {
                return [
                    'program'         => 'REFOCUS',
                    'badge'           => 'MOCK AUTOPSY',
                    'title'           => 'Tag Mock Errors & Unlock Score Recovery',
                    'reason'          => 'Eliminating repeat unforced errors delivers the fastest rank jump.',
                    'est_minutes'     => 15,
                    'roi_marks_label' => "+{$autopsyMarks} Marks Recoverable",
                    'url'             => site_url('/dashboard/refocus/mock-autopsy'),
                ];
            }
        }

        // 5. Weakest-link or next REINFORCE practice set
        if (is_array($weakestLink) && !empty($weakestLink['url'])) {
            $cleanWlTitle = $this->sanitizeStudentFacingLabel((string) ($weakestLink['title'] ?? ''), (string) ($weakestLink['chapter_name'] ?? 'Practice Set'));
            return [
                'program'         => 'REINFORCE',
                'badge'           => $weakestLink['accuracy_pct'] !== null ? 'WEAKEST-LINK BLITZ' : 'TARGETED PRACTICE',
                'title'           => 'Drill: ' . $this->truncateText($cleanWlTitle, 50),
                'reason'          => (string) $weakestLink['reason'],
                'est_minutes'     => 20,
                'roi_marks_label' => 'Pace Calibration',
                'url'             => (string) $weakestLink['url'],
            ];
        }

        // 6. Calibrating first step
        return [
            'program'         => 'RECONNECT',
            'badge'           => 'CALIBRATE BASELINE',
            'title'           => 'Start First Concept Lesson & Checkpoint',
            'reason'          => 'Complete one lesson checkpoint to activate real speed, Error DNA, and accuracy insights.',
            'est_minutes'     => 20,
            'roi_marks_label' => 'Activate Core Baseline',
            'url'             => site_url('/dashboard/courses'),
        ];
    }

    /**
     * Map canonical Mock Autopsy `primary_cause` labels onto the 4 Error DNA buckets.
     */
    protected function mapAutopsyCauseToDnaKey(string $cause): ?string {
        $clean = strtolower(trim($cause));
        if ($clean === '') {
            return null;
        }
        if (in_array($clean, self::DNA_TYPES, true)) {
            return $clean;
        }
        if (strpos($clean, 'concept') !== false || strpos($clean, 'not studied') !== false || strpos($clean, 'method') !== false) {
            return 'concept_gap';
        }
        if (strpos($clean, 'recall') !== false || strpos($clean, 'formula') !== false) {
            return 'formula_slip';
        }
        if (strpos($clean, 'calc') !== false || strpos($clean, 'algebra') !== false || strpos($clean, 'misread') !== false) {
            return 'calc_trap';
        }
        if (strpos($clean, 'time') !== false || strpos($clean, 'guess') !== false) {
            return 'time_panic';
        }
        return null;
    }

    /**
     * Split an optional trailing 20xx target year from an exam type string.
     *
     * @param string $raw
     * @return array{0:string, 1:?int}
     */
    protected function splitExamTypeAndYear(string $raw): array {
        $clean = preg_replace('/\s+/', ' ', strtoupper(trim(sanitize_text_field($raw)))) ?? '';
        $year = null;
        if (preg_match('/^(.*?)\s+(20\d{2})$/', $clean, $m)) {
            $clean = trim($m[1]);
            $year = max(2025, min(2035, (int) $m[2]));
        }
        return [$clean, $year];
    }

    protected function normalizeExamType(string $raw, string $fallback): string {
        [$upper, ] = $this->splitExamTypeAndYear($raw);
        if ($upper === '') {
            return $fallback;
        }
        $allowed = ['JEE', 'JEE MAIN', 'JEE ADVANCED', 'NEET', 'NEET UG'];
        if (in_array($upper, $allowed, true)) {
            return $upper;
        }
        return (strpos($upper, 'NEET') !== false) ? 'NEET' : 'JEE';
    }

    protected function sanitizeCollege(string $raw): string {
        $clean = trim(sanitize_text_field($raw));
        if ($clean === '') {
            return '';
        }
        if (function_exists('mb_substr')) {
            return mb_substr($clean, 0, 80, 'UTF-8');
        }
        return substr($clean, 0, 80);
    }

    protected function sanitizeStudentFacingLabel(string $raw, string $fallback = ''): string {
        $clean = trim(sanitize_text_field($raw));
        // Strip parenthetical/bracketed QA markers: e.g. [Founder Demo], (Founder Demo), (QA), etc.
        $clean = (string) preg_replace('/\s*\[[^\]]*(?:Founder|Demo|QA|Test)[^\]]*\]\s*/i', ' ', $clean);
        $clean = (string) preg_replace('/\s*\([^)]*(?:Founder|Demo|QA|Test)[^)]*\)\s*/i', ' ', $clean);
        // Strip internal code prefixes like RF4B, RF4B-1, QA1, TEST-2, etc.
        $clean = (string) preg_replace('/^(?:RF\d+[A-Z]?|QA\d*|TEST[-_\s]*\d*)[\s:._-]+/i', '', trim($clean));
        $clean = trim($clean);

        // Treat short internal codes matching /^(?:[A-Z]{1,3}\d{1,3}|P\d+|C\d+|B\d+|M\d+)$/i or labels shorter than 4 characters when fallback exists
        if (preg_match('/^(?:[A-Z]{1,3}\d{1,3}|P\d+|C\d+|B\d+|M\d+)$/i', $clean) || (strlen($clean) < 4 && $fallback !== '')) {
            return $fallback;
        }

        if ($clean === '' || preg_match('/^(?:drill\s+lesson|test\s+lesson|sample\s+lesson|debug\s+course|test\s+course|sample\s+course|lesson\s*\d*)$/i', $clean) || preg_match('/\b(?:debug|fixture|dummy)\b/i', $clean)) {
            return $fallback;
        }

        return $clean;
    }

    protected function truncateText(string $text, int $max): string {
        $clean = trim($text);
        $len = function_exists('mb_strlen') ? mb_strlen($clean, 'UTF-8') : strlen($clean);
        if ($len <= $max) {
            return $clean;
        }

        $targetLen = $max - 1;
        $minCutoff = (int) floor($max * 0.55);

        if (function_exists('mb_substr')) {
            $slice = mb_substr($clean, 0, $targetLen, 'UTF-8');
            $lastSpace = mb_strrpos($slice, ' ', 0, 'UTF-8');
            if ($lastSpace !== false && $lastSpace >= $minCutoff) {
                return rtrim(mb_substr($slice, 0, $lastSpace, 'UTF-8')) . '…';
            }
            return rtrim($slice) . '…';
        }

        $slice = substr($clean, 0, $targetLen);
        $lastSpace = strrpos($slice, ' ');
        if ($lastSpace !== false && $lastSpace >= $minCutoff) {
            return rtrim(substr($slice, 0, $lastSpace)) . '…';
        }
        return rtrim($slice) . '…';
    }

    protected function nowIst(): DateTimeImmutable {
        return new DateTimeImmutable('now', $this->timezone);
    }

    /**
     * Safe cached table-existence check using prepared SHOW TABLES LIKE. Zero DDL.
     */
    protected function tableExists(string $suffix): bool {
        if (array_key_exists($suffix, $this->tableCache)) {
            return $this->tableCache[$suffix];
        }
        try {
            $full = $this->wpdb->prefix . $suffix;
            $pattern = $this->wpdb->esc_like($full);
            $found = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $pattern));
            $this->tableCache[$suffix] = ($found === $full);
        } catch (Throwable $e) {
            $this->tableCache[$suffix] = false;
        }
        return $this->tableCache[$suffix];
    }

    /**
     * Fallback calibrating snapshot when student ID is invalid.
     *
     * @param int $studentId
     * @param DateTimeImmutable $nowIst
     * @return array<string, mixed>
     */
    protected function buildEmptySnapshot(int $studentId, DateTimeImmutable $nowIst): array {
        $dnaItems = [];
        foreach (self::DNA_TYPES as $key) {
            $meta = self::DNA_META[$key];
            $dnaItems[] = [
                'key'   => $key,
                'label' => $meta['label'],
                'icon'  => $meta['icon'],
                'tone'  => $meta['tone'],
                'count' => 0,
                'pct'   => 0.0,
            ];
        }

        return [
            'student_id'          => $studentId,
            'is_calibrating'      => true,
            'tests_completed'     => 0,
            'active_days'         => 0,
            'calibration_message' => 'Complete 1 mock or 3 study days to see rank projection',
            'has_error_dna'       => false,
            'overdue_review_label'=> 'Queue clear',
            'generated_at'        => $nowIst->format('Y-m-d H:i:s'),
            'dream_target'   => [
                'exam_type'         => 'JEE',
                'exam_stream'       => 'JEE',
                'dream_college'     => 'IIT Bombay (CSE)',
                'target_air'        => 500,
                'target_year'       => ((int) $nowIst->format('Y')) + 1,
                'is_customized'     => false,
                'benchmark_seconds' => self::BENCHMARK_JEE_SECONDS,
            ],
            'vibe_mode'        => 'flow',
            'solving_velocity' => [
                'avg_seconds_per_q'   => null,
                'benchmark_seconds'   => self::BENCHMARK_JEE_SECONDS,
                'has_timing_data'     => false,
                'has_accuracy_data'   => false,
                'accuracy_pct'        => 0.0,
                'questions_solved'    => 0,
                'questions_correct'   => 0,
                'independent_solved'  => 0,
                'pace_delta_seconds'  => null,
                'pace_status'         => 'calibrating',
                'pace_label'          => 'Building Pace',
                'active_combo_streak' => 0,
            ],
            'unlockable_marks' => 0,
            'unlockable_marks_breakdown' => [
                'autopsy_marks'         => 0,
                'reassessment_marks'    => 0,
                'pending_reassessments' => 0,
            ],
            'recoverable_autopsy_marks'           => 0,
            'recoverable_pending_reassessments'   => 0,
            'recoverable_source_label'            => '',
            'error_dna' => [
                'concept_gap'    => 0,
                'formula_slip'   => 0,
                'calc_trap'      => 0,
                'time_panic'     => 0,
                'total'          => 0,
                'dominant'       => null,
                'dominant_label' => null,
                'items'          => $dnaItems,
            ],
            'chapter_mastery' => [],
            'weakest_link'    => null,
            'heatmap_84d'     => [],
            'heatmap_summary' => [
                'active_days_84d'     => 0,
                'active_days_28d'     => 0,
                'total_focus_minutes' => 0,
                'total_problems_84d'  => 0,
                'total_tasks_84d'     => 0,
            ],
            'weekly_subject_mix' => [
                ['subject' => 'Physics', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
                ['subject' => 'Chemistry', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
                ['subject' => 'Mathematics', 'minutes' => 0, 'sessions' => 0, 'pct' => 0],
            ],
            'weekly_subject_total_minutes' => 0,
            'xp_boost' => [
                'total_xp'           => 0,
                'current_level'      => 1,
                'xp_per_level'       => self::XP_PER_LEVEL,
                'xp_into_level'      => 0,
                'xp_to_next_level'   => self::XP_PER_LEVEL,
                'level_progress_pct' => 0.0,
                'streak_days'        => 0,
                'freeze_tokens'      => 0,
                'is_frozen'          => false,
                'multiplier'         => 1.0,
                'multiplier_label'   => '1.0x',
            ],
            'smart_next_move' => [
                'program'         => 'RECONNECT',
                'badge'           => 'CALIBRATE BASELINE',
                'title'           => 'Start First Concept Lesson & Checkpoint',
                'reason'          => 'Complete one lesson checkpoint to activate real speed, Error DNA, and accuracy insights.',
                'est_minutes'     => 20,
                'roi_marks_label' => 'Activate Core Baseline',
                'url'             => site_url('/dashboard/courses'),
            ],
        ];
    }
}

if (!class_exists('CNM\\Dashboard\\Services\\Intelligence\\StudentPulseService', false)) {
    class_alias('CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService', 'CNM\\Dashboard\\Services\\Intelligence\\StudentPulseService');
}

