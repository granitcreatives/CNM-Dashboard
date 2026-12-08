<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Parent;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use CNM\Dashboard\Services\Gamification\LeaderboardService;
use wpdb;

/**
 * Parent Portal Read-Model & Telemetry Service
 *
 * Encapsulates all database queries, weekly summary deltas, headline verdicts,
 * score trends, subject/chapter heat-maps, syllabus coverage, cohort >= 30 gates,
 * commerce/GST invoice lookup, notification logs/prefs, and parent-owned language
 * preferences so templates and controllers contain zero raw SQL or SHOW TABLES.
 */
class ParentDashboardService
{
    public const MIN_COHORT_SIZE = LeaderboardService::MIN_COHORT_SIZE;
    public const PARENT_LANG_META_KEY = 'cnm_parent_ui_lang';
    public const PARENT_PREFS_META_KEY = 'cnm_parent_notification_prefs';

    protected wpdb $wpdb;

    /** @var array<string, bool> */
    protected array $tableExistsCache = [];

    public function __construct(?wpdb $wpdb = null)
    {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
    }

    /**
     * Check once per request whether a CNM table exists.
     */
    public function hasTable(string $shortName): bool
    {
        $fullName = $this->wpdb->prefix . ltrim($shortName, $this->wpdb->prefix === '' ? '' : '');
        // Prevent double-prefixing if caller passes short name without prefix
        if (!str_starts_with($shortName, $this->wpdb->prefix)) {
            $fullName = $this->wpdb->prefix . $shortName;
        } else {
            $fullName = $shortName;
        }

        if (isset($this->tableExistsCache[$fullName])) {
            return $this->tableExistsCache[$fullName];
        }

        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $fullName)) === $fullName;
        $this->tableExistsCache[$fullName] = $exists;
        return $exists;
    }

    /**
     * Get the parent's own UI language ('en' | 'hi'), completely independent of the child's setting.
     */
    public function getParentUiLang(int $parentId): string
    {
        if ($parentId > 0 && function_exists('get_user_meta')) {
            $saved = get_user_meta($parentId, self::PARENT_LANG_META_KEY, true);
            if ($saved === 'hi' || $saved === 'en') {
                return $saved;
            }
        }
        return 'en';
    }

    /**
     * Persist the parent's own UI language ('en' | 'hi') strictly on parent usermeta.
     *
     * @return array{success: bool, lang: string}
     */
    public function setParentUiLang(int $parentId, string $lang): array
    {
        $normalized = strtolower(trim($lang)) === 'hi' ? 'hi' : 'en';
        if ($parentId > 0 && function_exists('update_user_meta')) {
            update_user_meta($parentId, self::PARENT_LANG_META_KEY, $normalized);
        }
        return [
            'success' => true,
            'lang'    => $normalized,
        ];
    }

    /**
     * Build the full Parent Portal payload for an authorized linked child.
     *
     * @param int         $parentId
     * @param int         $studentId
     * @param array       $testHistory
     * @param object|null $dto
     * @return array<string, mixed>
     */
    public function buildFullParentPayload(int $parentId, int $studentId, array $testHistory = [], ?object $dto = null): array
    {
        $summary       = $this->buildWeeklySummary($studentId, $testHistory, $dto);
        $verdict       = $this->buildHeadlineVerdict($studentId, $summary, $testHistory);
        $trend         = $this->getScoreTrend($studentId, $testHistory);
        $subjectScores = $this->getSubjectTestSummary($studentId);
        $heatmap       = $this->getSubjectChapterHeatmap($studentId);
        $coverage      = $this->getSyllabusCoverage($studentId);
        $cohort        = $this->getBatchAverageSummary($studentId);
        $guidance      = $this->buildWeeklyHelpGuidance($studentId, $summary, $verdict, $heatmap);
        $commerce      = $this->getCommerceAndInvoices($parentId, $studentId, $summary['plan_status'] ?? []);
        $notifPrefs    = $this->getNotificationPrefs($parentId);
        $notifLogs     = $this->getNotificationLogs($parentId, 25);

        return [
            'summary'           => $summary,
            'verdict'           => $verdict,
            'score_trend'       => $trend,
            'subject_scores'    => $subjectScores,
            'heatmap'           => $heatmap,
            'syllabus_coverage' => $coverage,
            'batch_average'     => $cohort,
            'weekly_guidance'   => $guidance,
            'commerce'          => $commerce,
            'notification_prefs'=> $notifPrefs,
            'notification_logs' => $notifLogs,
        ];
    }

    /**
     * Build live read-only weekly academic summary with Week-over-Week deltas.
     *
     * @param int         $studentId
     * @param array       $testHistory
     * @param object|null $dto
     * @return array<string, mixed>
     */
    public function buildWeeklySummary(int $studentId, array $testHistory = [], ?object $dto = null): array
    {
        $weekStartDate  = date('Y-m-d', strtotime('monday this week'));
        $sevenDaysAgo   = date('Y-m-d 00:00:00', strtotime('-6 days'));
        $fourteenDaysAgo= date('Y-m-d 00:00:00', strtotime('-13 days'));

        // 1. Live weekly & prior-week focus minutes from wp_cnm_focus_sessions
        $weeklyFocusSeconds  = 0;
        $weeklyFocusSessions = 0;
        $prevFocusSeconds    = 0;
        $lastFocusAt         = null;

        if ($this->hasTable('cnm_focus_sessions')) {
            $tFocus = $this->wpdb->prefix . 'cnm_focus_sessions';
            $focusRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT
                    SUM(CASE WHEN COALESCE(completed_at, started_at) >= %s THEN 1 ELSE 0 END) AS curr_cnt,
                    COALESCE(SUM(CASE
                        WHEN COALESCE(completed_at, started_at) >= %s THEN
                            CASE WHEN confirmed_duration_seconds IS NOT NULL AND confirmed_duration_seconds > 0 THEN confirmed_duration_seconds ELSE COALESCE(duration_seconds, 0) END
                        ELSE 0
                    END), 0) AS curr_sec,
                    COALESCE(SUM(CASE
                        WHEN COALESCE(completed_at, started_at) >= %s AND COALESCE(completed_at, started_at) < %s THEN
                            CASE WHEN confirmed_duration_seconds IS NOT NULL AND confirmed_duration_seconds > 0 THEN confirmed_duration_seconds ELSE COALESCE(duration_seconds, 0) END
                        ELSE 0
                    END), 0) AS prev_sec,
                    MAX(COALESCE(completed_at, started_at)) AS last_at
                 FROM {$tFocus}
                 WHERE student_id = %d
                   AND COALESCE(completed_at, started_at) >= %s",
                $sevenDaysAgo,
                $sevenDaysAgo,
                $fourteenDaysAgo,
                $sevenDaysAgo,
                $studentId,
                $fourteenDaysAgo
            ), ARRAY_A);

            if (is_array($focusRow)) {
                $weeklyFocusSessions = (int) ($focusRow['curr_cnt'] ?? 0);
                $weeklyFocusSeconds  = (int) ($focusRow['curr_sec'] ?? 0);
                $prevFocusSeconds    = (int) ($focusRow['prev_sec'] ?? 0);
                $lastFocusAt         = !empty($focusRow['last_at']) ? (string) $focusRow['last_at'] : null;
            }
        }
        $weeklyFocusMinutes = (int) round($weeklyFocusSeconds / 60);
        $prevFocusMinutes   = (int) round($prevFocusSeconds / 60);
        $focusWowDeltaMin   = $weeklyFocusMinutes - $prevFocusMinutes;

        // 2. Live completed missions in past 7 days + prior 7 days
        $completedMissionsDb   = 0;
        $prevMissionsDb        = 0;
        $lastMissionAt         = null;

        if ($this->hasTable('cnm_daily_missions_history')) {
            $tMissions = $this->wpdb->prefix . 'cnm_daily_missions_history';
            $mRow = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT
                    SUM(CASE WHEN completed_at >= %s THEN 1 ELSE 0 END) AS curr_cnt,
                    SUM(CASE WHEN completed_at >= %s AND completed_at < %s THEN 1 ELSE 0 END) AS prev_cnt,
                    MAX(completed_at) AS last_at
                 FROM {$tMissions}
                 WHERE student_id = %d AND is_completed = 1 AND completed_at >= %s",
                $sevenDaysAgo,
                $fourteenDaysAgo,
                $sevenDaysAgo,
                $studentId,
                $fourteenDaysAgo
            ), ARRAY_A);
            if (is_array($mRow)) {
                $completedMissionsDb = (int) ($mRow['curr_cnt'] ?? 0);
                $prevMissionsDb      = (int) ($mRow['prev_cnt'] ?? 0);
                $lastMissionAt       = !empty($mRow['last_at']) ? (string) $mRow['last_at'] : null;
            }
        }

        $dtoMissionSum = 0;
        if ($dto && isset($dto->weeklyMissionsHistory) && is_array($dto->weeklyMissionsHistory)) {
            foreach ($dto->weeklyMissionsHistory as $cnt) {
                $dtoMissionSum += (int) $cnt;
            }
        }
        $completedMissionsWeek = max($completedMissionsDb, $dtoMissionSum);
        $missionsWowDelta      = $completedMissionsWeek - $prevMissionsDb;

        // 3. Recent verified test scores & WoW delta
        $recentTestsCount = count($testHistory);
        $latestTest = null;
        $testsThisWeek = 0;
        $testsPrevWeek = 0;
        $scoreDeltaPct = null;

        if (!empty($testHistory)) {
            $first = $testHistory[0];
            $latestTest = [
                'name'       => (string) ($first->testName ?? 'Recent Assessment'),
                'score'      => (string) (($first->scoreObtained ?? '0') . ' / ' . ($first->maxScoreDisplay ?? '100')),
                'percentage' => round((float) ($first->scorePercentage ?? 0), 1),
                'date'       => (string) ($first->attemptDate ?? ''),
                'is_manual'  => !empty($first->isManual),
            ];
            if (count($testHistory) >= 2) {
                $second = $testHistory[1];
                $scoreDeltaPct = round((float) ($first->scorePercentage ?? 0) - (float) ($second->scorePercentage ?? 0), 1);
            }
            $sevenTs = strtotime($sevenDaysAgo);
            $fourteenTs = strtotime($fourteenDaysAgo);
            foreach ($testHistory as $t) {
                $ts = strtotime((string) ($t->attemptDate ?? ''));
                if ($ts !== false) {
                    if ($ts >= $sevenTs) {
                        $testsThisWeek++;
                    } elseif ($ts >= $fourteenTs) {
                        $testsPrevWeek++;
                    }
                }
            }
        }

        // 4. Inactivity days calculation (from latest focus session, mission, or last login)
        $lastActivityTs = 0;
        foreach ([$lastFocusAt, $lastMissionAt, get_user_meta($studentId, 'cnm_last_login', true)] as $candidate) {
            if (!empty($candidate)) {
                $ts = strtotime((string) $candidate);
                if ($ts !== false && $ts > $lastActivityTs) {
                    $lastActivityTs = $ts;
                }
            }
        }
        $inactivityDays = $lastActivityTs > 0
            ? max(0, (int) floor((time() - $lastActivityTs) / 86400))
            : null;

        // 5. Active entitlements & trial expiry
        $planStatus = $this->resolvePlanStatus($studentId);

        return [
            'week_start_date'         => $weekStartDate,
            'weekly_focus_minutes'    => $weeklyFocusMinutes,
            'weekly_focus_sessions'   => $weeklyFocusSessions,
            'prev_focus_minutes'      => $prevFocusMinutes,
            'focus_wow_delta_min'     => $focusWowDeltaMin,
            'completed_missions_week' => $completedMissionsWeek,
            'prev_missions_week'      => $prevMissionsDb,
            'missions_wow_delta'      => $missionsWowDelta,
            'recent_tests_count'      => $recentTestsCount,
            'tests_this_week'         => $testsThisWeek,
            'tests_prev_week'         => $testsPrevWeek,
            'latest_test'             => $latestTest,
            'score_delta_pct'         => $scoreDeltaPct,
            'inactivity_days'         => $inactivityDays,
            'plan_status'             => $planStatus,
        ];
    }

    /**
     * Resolve active plan / trial status for a student.
     *
     * @return array<string, mixed>
     */
    protected function resolvePlanStatus(int $studentId): array
    {
        $activeProducts = [];
        $earliestExpiry = null;
        $isUnlimited = false;

        if ($this->hasTable('cnm_entitlements')) {
            $tEnt = $this->wpdb->prefix . 'cnm_entitlements';
            $entRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT product_code, expires_at, is_unlimited
                 FROM {$tEnt}
                 WHERE student_id = %d
                   AND status = 'active'
                   AND (is_unlimited = 1 OR expires_at IS NULL OR expires_at > NOW())",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($entRows as $er) {
                $code = strtoupper((string) ($er['product_code'] ?? ''));
                if ($code !== '') {
                    $activeProducts[$code] = $code;
                }
                if (!empty($er['is_unlimited'])) {
                    $isUnlimited = true;
                } elseif (!empty($er['expires_at'])) {
                    $expStr = (string) $er['expires_at'];
                    if ($earliestExpiry === null || strtotime($expStr) < strtotime($earliestExpiry)) {
                        $earliestExpiry = $expStr;
                    }
                }
            }
        }

        $trialStatus = function_exists('cnm_get_student_trial_status')
            ? cnm_get_student_trial_status($studentId)
            : ['state' => 'eligible', 'days_remaining' => 0, 'expires_at_utc' => null];

        $activeProductList = array_values($activeProducts);
        $trialState = (string) ($trialStatus['state'] ?? 'eligible');
        $trialDaysRemaining = (int) ($trialStatus['days_remaining'] ?? 0);

        if (count($activeProductList) >= 5) {
            $planTierLabel = 'All-5R Pro Complete';
            $needsUpgrade  = ($earliestExpiry !== null && strtotime($earliestExpiry) < strtotime('+14 days'));
        } elseif (!empty($activeProductList)) {
            $planTierLabel = count($activeProductList) . ' Active Program' . (count($activeProductList) === 1 ? '' : 's');
            $needsUpgrade  = true;
        } elseif ($trialState === 'active') {
            $planTierLabel = '7-Day Free Trial (' . max(0, $trialDaysRemaining) . 'd left)';
            $needsUpgrade  = true;
        } elseif ($trialState === 'expired') {
            $planTierLabel = 'Trial Ended · Upgrade Ready';
            $needsUpgrade  = true;
        } else {
            $planTierLabel = 'Starter (Free Access)';
            $needsUpgrade  = true;
        }

        $expiryDisplay = null;
        if ($isUnlimited && $earliestExpiry === null && !empty($activeProductList)) {
            $expiryDisplay = 'Active · No Expiry';
        } elseif ($earliestExpiry !== null) {
            $expiryDisplay = 'Valid until ' . date('d M Y', strtotime($earliestExpiry));
        } elseif ($trialState === 'active' && !empty($trialStatus['expires_at_utc'])) {
            $expiryDisplay = 'Trial ends ' . date('d M Y', strtotime((string) $trialStatus['expires_at_utc']));
        }

        $expiresAt = $earliestExpiry ?: ($trialStatus['expires_at_utc'] ?? null);
        $daysUntilExpiry = null;
        if ($expiresAt !== null && !$isUnlimited) {
            $diffSec = strtotime((string) $expiresAt) - time();
            $daysUntilExpiry = max(0, (int) ceil($diffSec / 86400));
        }

        return [
            'tier_label'           => $planTierLabel,
            'active_products'      => $activeProductList,
            'expires_at'           => $expiresAt,
            'days_until_expiry'    => $daysUntilExpiry,
            'is_unlimited'         => $isUnlimited,
            'expiry_display'       => $expiryDisplay ?: 'Upgrade anytime to unlock all 5R tools',
            'trial_state'          => $trialState,
            'trial_days_remaining' => $trialDaysRemaining,
            'needs_upgrade'        => $needsUpgrade,
        ];
    }

    /**
     * Plain-language at-a-glance headline verdict ("On track" / "Needs attention")
     * with a 1-line reason and Week-over-Week delta.
     *
     * @return array<string, mixed>
     */
    public function buildHeadlineVerdict(int $studentId, array $summary, array $testHistory): array
    {
        $focusMin     = (int) ($summary['weekly_focus_minutes'] ?? 0);
        $missions     = (int) ($summary['completed_missions_week'] ?? 0);
        $focusDelta   = (int) ($summary['focus_wow_delta_min'] ?? 0);
        $inactivity   = $summary['inactivity_days'] ?? null;
        $latestTest   = $summary['latest_test'] ?? null;
        $scoreDelta   = $summary['score_delta_pct'] ?? null;

        $deltaSign = $focusDelta >= 0 ? '+' : '';
        $wowText   = sprintf('%s%d min focus vs last week', $deltaSign, $focusDelta);

        if ($inactivity !== null && (int) $inactivity >= 3 && $focusMin === 0 && $missions === 0) {
            return [
                'status'      => 'needs_attention',
                'tone'        => 'warning',
                'label'       => 'Needs attention',
                'reason'      => sprintf('No study focus or missions logged in the past %d days — a gentle check-in or mentor callback can help restart momentum.', (int) $inactivity),
                'delta_badge' => $wowText,
            ];
        }

        if ($focusMin === 0 && $missions === 0 && empty($testHistory)) {
            return [
                'status'      => 'getting_started',
                'tone'        => 'info',
                'label'       => 'Getting started',
                'reason'      => 'Your child has not logged focus blocks or test scores this week yet. Summaries update automatically once they study.',
                'delta_badge' => 'Baseline week',
            ];
        }

        if ($latestTest !== null && (float) ($latestTest['percentage'] ?? 0) < 40.0 && $focusMin < 90) {
            return [
                'status'      => 'needs_attention',
                'tone'        => 'warning',
                'label'       => 'Needs attention',
                'reason'      => sprintf('Recent test score is %.1f%% with %d min of weekly focus; consider scheduling a mentor review.', (float) $latestTest['percentage'], $focusMin),
                'delta_badge' => $scoreDelta !== null ? sprintf('%+.1f%% test delta', (float) $scoreDelta) : $wowText,
            ];
        }

        if ($focusMin >= 60 || $missions >= 2 || ($latestTest !== null && (float) $latestTest['percentage'] >= 50.0)) {
            $reasonParts = [];
            if ($focusMin > 0) {
                $reasonParts[] = sprintf('%d min verified focus', $focusMin);
            }
            if ($missions > 0) {
                $reasonParts[] = sprintf('%d study mission%s completed', $missions, $missions === 1 ? '' : 's');
            }
            if ($latestTest !== null) {
                $reasonParts[] = sprintf('latest test %.1f%%', (float) $latestTest['percentage']);
            }
            return [
                'status'      => 'on_track',
                'tone'        => 'success',
                'label'       => 'On track',
                'reason'      => 'Steady weekly rhythm: ' . implode(', ', $reasonParts) . '.',
                'delta_badge' => $wowText,
            ];
        }

        return [
            'status'      => 'needs_attention',
            'tone'        => 'warning',
            'label'       => 'Needs attention',
            'reason'      => sprintf('Light study activity this week (%d min focus, %d mission%s).', $focusMin, $missions, $missions === 1 ? '' : 's'),
            'delta_badge' => $wowText,
        ];
    }

    /**
     * Build chronological score trend series preserving Verified vs Manual Self-Reported labels.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getScoreTrend(int $studentId, array $testHistory): array
    {
        if (empty($testHistory)) {
            return [];
        }

        $slice = array_slice($testHistory, 0, 12);
        $slice = array_reverse($slice);

        $points = [];
        foreach ($slice as $row) {
            $pct = round((float) ($row->scorePercentage ?? 0), 1);
            $isManual = !empty($row->isManual);
            $points[] = [
                'label'        => (string) ($row->testName ?? 'Assessment'),
                'date'         => (string) ($row->attemptDate ?? ''),
                'percentage'   => max(0.0, min(100.0, $pct)),
                'score_text'   => (string) (($row->scoreObtained ?? '0') . '/' . ($row->maxScoreDisplay ?? '100')),
                'is_manual'    => $isManual,
                'source_label' => $isManual ? 'Self-reported' : 'Verified CBT',
            ];
        }
        return $points;
    }

    /**
     * Subject-wise test score trend & verified vs manual separation from `wp_cnm_test_scores` (P03).
     * Never fabricates scores when a subject has 0 logged tests.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSubjectTestSummary(int $studentId): array
    {
        if ($studentId <= 0 || !$this->hasTable('cnm_test_scores') || !$this->hasTable('cnm_academic_subjects')) {
            return [];
        }

        $tScores   = $this->wpdb->prefix . 'cnm_test_scores';
        $tSubjects = $this->wpdb->prefix . 'cnm_academic_subjects';
        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT s.subject_id, COALESCE(sub.subject_name, 'General') AS subject_name,
                    CASE WHEN s.score_percentage > 0 THEN s.score_percentage
                         WHEN COALESCE(s.max_marks, 0) > 0 THEN ROUND((s.score_obtained / s.max_marks) * 100, 2)
                         ELSE 0 END AS score_percentage,
                    s.is_manual, s.attempt_date, s.score_id
             FROM {$tScores} s
             INNER JOIN {$tSubjects} sub ON sub.subject_id = s.subject_id
             WHERE s.student_id = %d
               AND s.subject_id IS NOT NULL
               AND s.subject_id > 0
             ORDER BY s.attempt_date ASC, s.score_id ASC",
            $studentId
        ), ARRAY_A) ?: [];

        if (empty($rows)) {
            return [];
        }

        $grouped = [];
        foreach ($rows as $r) {
            $sid = (int) ($r['subject_id'] ?? 0);
            if ($sid <= 0) {
                continue;
            }
            if (!isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'subject_id'     => $sid,
                    'subject_name'   => (string) ($r['subject_name'] ?? 'General'),
                    'scores'         => [],
                    'verified_count' => 0,
                    'manual_count'   => 0,
                ];
            }
            $pct = max(0.0, min(100.0, (float) ($r['score_percentage'] ?? 0)));
            $grouped[$sid]['scores'][] = $pct;
            if (!empty($r['is_manual'])) {
                $grouped[$sid]['manual_count']++;
            } else {
                $grouped[$sid]['verified_count']++;
            }
        }

        $out = [];
        foreach ($grouped as $g) {
            $scores = $g['scores'];
            $cnt = count($scores);
            $latest = round((float) $scores[$cnt - 1], 1);
            $prev = $cnt >= 2 ? round((float) $scores[$cnt - 2], 1) : null;
            $delta = $prev !== null ? round($latest - $prev, 1) : null;
            $avg = round(array_sum($scores) / $cnt, 1);

            $out[] = [
                'subject_name'   => $g['subject_name'],
                'attempts'       => $cnt,
                'verified_count' => $g['verified_count'],
                'manual_count'   => $g['manual_count'],
                'avg_pct'        => $avg,
                'latest_pct'     => $latest,
                'delta_pct'      => $delta,
                'has_manual'     => $g['manual_count'] > 0,
                'source_label'   => $g['manual_count'] > 0
                    ? ($g['verified_count'] > 0 ? 'Mixed (CBT + Self-reported)' : 'Self-reported')
                    : 'Verified CBT',
            ];
        }

        return $out;
    }

    /**
     * Build Subject / Chapter strength heat-map from WeaknessRadar & verified test scores.
     * Never fabricates fallback numbers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSubjectChapterHeatmap(int $studentId): array
    {
        $items = [];

        // 1. Primary source: WeaknessRadar module nodes (real student performance)
        try {
            if (function_exists('cnm_app') && class_exists(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class)) {
                $weakSvc = cnm_app(\CNM\Dashboard\Modules\WeaknessRadar\Services\WeaknessService::class);
                if ($weakSvc) {
                    $nodes = $weakSvc->getStudentWeaknesses($studentId, ['status' => ['Active', 'Improving', 'Resolved']]);
                    foreach (array_slice($nodes, 0, 12) as $node) {
                        $acc = round((float) ($node->accuracy ?? 0), 1);
                        $band = $acc >= 75.0 ? 'strong' : ($acc >= 50.0 ? 'moderate' : 'focus_needed');
                        $items[] = [
                            'subject'      => (string) ($node->subjectName ?: 'General'),
                            'chapter'      => (string) ($node->topicName ?: $node->subTopicName ?: 'Topic'),
                            'subtopic'     => (string) ($node->subTopicName ?? ''),
                            'accuracy_pct' => $acc,
                            'band'         => $band,
                            'band_label'   => $band === 'strong' ? 'Strong' : ($band === 'moderate' ? 'Developing' : 'Needs Focus'),
                            'source'       => 'Weakness Radar',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Non-blocking: fall back to test scores aggregation below
        }

        // 2. Supplement with subject-level test score averages from wp_cnm_test_scores if available
        if (empty($items) && $this->hasTable('cnm_test_scores') && $this->hasTable('cnm_academic_subjects')) {
            $tScores   = $this->wpdb->prefix . 'cnm_test_scores';
            $tSubjects = $this->wpdb->prefix . 'cnm_academic_subjects';
            $tTopics   = $this->wpdb->prefix . 'cnm_academic_topics';

            $hasTopics = $this->hasTable('cnm_academic_topics');
            $sql = $hasTopics
                ? "SELECT s.subject_id, COALESCE(sub.subject_name, 'General') AS subject_name,
                          COALESCE(top.topic_name, 'Overall Subject') AS chapter_name,
                          AVG(s.score_percentage) AS avg_pct, COUNT(*) AS attempts, MAX(s.is_manual) AS has_manual
                   FROM {$tScores} s
                   LEFT JOIN {$tSubjects} sub ON sub.subject_id = s.subject_id
                   LEFT JOIN {$tTopics} top ON top.topic_id = s.topic_id
                   WHERE s.student_id = %d AND s.subject_id IS NOT NULL AND s.subject_id > 0
                   GROUP BY s.subject_id, s.topic_id
                   ORDER BY avg_pct ASC
                   LIMIT 12"
                : "SELECT s.subject_id, COALESCE(sub.subject_name, 'General') AS subject_name,
                          'Overall Subject' AS chapter_name,
                          AVG(s.score_percentage) AS avg_pct, COUNT(*) AS attempts, MAX(s.is_manual) AS has_manual
                   FROM {$tScores} s
                   LEFT JOIN {$tSubjects} sub ON sub.subject_id = s.subject_id
                   WHERE s.student_id = %d AND s.subject_id IS NOT NULL AND s.subject_id > 0
                   GROUP BY s.subject_id
                   ORDER BY avg_pct ASC
                   LIMIT 12";

            $rows = $this->wpdb->get_results($this->wpdb->prepare($sql, $studentId), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $acc = round((float) ($r['avg_pct'] ?? 0), 1);
                $band = $acc >= 75.0 ? 'strong' : ($acc >= 50.0 ? 'moderate' : 'focus_needed');
                $items[] = [
                    'subject'      => (string) ($r['subject_name'] ?? 'General'),
                    'chapter'      => (string) ($r['chapter_name'] ?? 'Overall'),
                    'subtopic'     => '',
                    'accuracy_pct' => $acc,
                    'band'         => $band,
                    'band_label'   => $band === 'strong' ? 'Strong' : ($band === 'moderate' ? 'Developing' : 'Needs Focus'),
                    'source'       => !empty($r['has_manual']) ? 'Includes self-reported' : 'Verified scores',
                ];
            }
        }

        return $items;
    }

    /**
     * Compute real syllabus coverage % from published non-fixture courses & lecture progress.
     *
     * @return array<string, mixed>
     */
    public function getSyllabusCoverage(int $studentId): array
    {
        if (!$this->hasTable('cnm_courses') || !$this->hasTable('cnm_course_lessons') || !$this->hasTable('cnm_lecture_progress')) {
            return ['total_lessons' => 0, 'completed_lessons' => 0, 'coverage_pct' => 0.0, 'subjects' => []];
        }

        $tCourses  = $this->wpdb->prefix . 'cnm_courses';
        $tLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $tProgress = $this->wpdb->prefix . 'cnm_lecture_progress';

        $rows = $this->wpdb->get_results($this->wpdb->prepare(
            "SELECT
                c.title AS subject_label,
                COUNT(DISTINCT l.id) AS total_lessons,
                COUNT(DISTINCT CASE WHEN lp.is_completed = 1 THEN l.id END) AS completed_lessons
             FROM {$tCourses} c
             INNER JOIN {$tLessons} l ON l.course_id = c.id AND l.status = 'published'
             LEFT JOIN {$tProgress} lp ON lp.lesson_id = l.id AND lp.student_id = %d
             WHERE c.status = 'published'
               AND COALESCE(c.is_test_fixture, 0) = 0
               AND UPPER(COALESCE(c.product_code, 'RECONNECT')) = 'RECONNECT'
             GROUP BY c.id, c.title
             ORDER BY subject_label ASC",
            $studentId
        ), ARRAY_A) ?: [];

        $total = 0;
        $completed = 0;
        $subjects = [];
        foreach ($rows as $r) {
            $tot = (int) ($r['total_lessons'] ?? 0);
            $cmp = (int) ($r['completed_lessons'] ?? 0);
            $total += $tot;
            $completed += $cmp;
            $subjects[] = [
                'subject'           => (string) ($r['subject_label'] ?? 'Course'),
                'total_lessons'     => $tot,
                'completed_lessons' => $cmp,
                'coverage_pct'      => $tot > 0 ? round(($cmp / $tot) * 100, 1) : 0.0,
            ];
        }

        return [
            'total_lessons'     => $total,
            'completed_lessons' => $completed,
            'coverage_pct'      => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
            'subjects'          => $subjects,
        ];
    }

    /**
     * Cohort / Batch Average comparison strictly gated behind >= 30 active students.
     *
     * @return array<string, mixed>
     */
    public function getBatchAverageSummary(int $studentId): array
    {
        $targetExam = (string) (get_user_meta($studentId, 'cnm_target_exam', true) ?: 'JEE');
        $stream = stripos($targetExam, 'NEET') !== false ? 'NEET' : 'JEE';

        if (!$this->hasTable('cnm_test_scores')) {
            return [
                'visible'         => false,
                'cohort_size'     => 0,
                'min_cohort_size' => self::MIN_COHORT_SIZE,
                'stream'          => $stream,
                'batch_avg_pct'   => null,
                'notice'          => sprintf('Batch average is hidden until at least %d verified students are active in %s.', self::MIN_COHORT_SIZE, $stream),
            ];
        }

        $tScores = $this->wpdb->prefix . 'cnm_test_scores';
        $row = $this->wpdb->get_row($this->wpdb->prepare(
            "SELECT COUNT(DISTINCT s.student_id) AS cohort_size, AVG(s.score_percentage) AS avg_pct
             FROM {$tScores} s
             INNER JOIN {$this->wpdb->usermeta} um ON um.user_id = s.student_id AND um.meta_key = 'cnm_target_exam'
             WHERE s.is_manual = 0
               AND UPPER(um.meta_value) LIKE %s",
            '%' . $this->wpdb->esc_like($stream) . '%'
        ), ARRAY_A);

        $cohortSize = (int) ($row['cohort_size'] ?? 0);
        if ($cohortSize < self::MIN_COHORT_SIZE) {
            return [
                'visible'         => false,
                'cohort_size'     => $cohortSize,
                'min_cohort_size' => self::MIN_COHORT_SIZE,
                'stream'          => $stream,
                'batch_avg_pct'   => null,
                'notice'          => sprintf('Cohort comparison unlocks at %d+ verified %s peers (currently %d).', self::MIN_COHORT_SIZE, $stream, $cohortSize),
            ];
        }

        return [
            'visible'         => true,
            'cohort_size'     => $cohortSize,
            'min_cohort_size' => self::MIN_COHORT_SIZE,
            'stream'          => $stream,
            'batch_avg_pct'   => round((float) ($row['avg_pct'] ?? 0), 1),
            'notice'          => sprintf('Verified %s cohort average across %d active students.', $stream, $cohortSize),
        ];
    }

    /**
     * Build calm, actionable "How you can help this week" suggestions strictly within VIS_PARENT.
     *
     * @return array<int, array{title: string, action: string}>
     */
    public function buildWeeklyHelpGuidance(int $studentId, array $summary, array $verdict, array $heatmap): array
    {
        $tips = [];
        $focusMin = (int) ($summary['weekly_focus_minutes'] ?? 0);
        $inactivity = $summary['inactivity_days'] ?? null;

        if ($inactivity !== null && (int) $inactivity >= 3) {
            $tips[] = [
                'title'  => 'Gentle Routine Restart',
                'action' => 'Encourage one 25-minute Focus Block today rather than a long session — small wins rebuild consistency.',
            ];
        } elseif ($focusMin >= 60) {
            $tips[] = [
                'title'  => 'Reinforce Consistency',
                'action' => sprintf('Acknowledge the %d minutes of focused study this week without tying praise only to test marks.', $focusMin),
            ];
        } else {
            $tips[] = [
                'title'  => 'Protect Distraction-Free Study Time',
                'action' => 'Help keep a predictable 45-minute quiet evening window free of household interruptions.',
            ];
        }

        $weakItems = array_values(array_filter($heatmap, static fn(array $h): bool => ($h['band'] ?? '') === 'focus_needed'));
        if (!empty($weakItems)) {
            $topWeak = $weakItems[0];
            $tips[] = [
                'title'  => 'Targeted Revision Support',
                'action' => sprintf('%s (%s) is currently at %.0f%% accuracy — ask if they would like a mentor callback to plan revision.', $topWeak['chapter'], $topWeak['subject'], (float) $topWeak['accuracy_pct']),
            ];
        }

        if (($verdict['status'] ?? '') === 'needs_attention') {
            $tips[] = [
                'title'  => 'Connect with Mentor',
                'action' => 'Book a short PTM slot or request a mentor callback below so faculty can adjust next week’s workload.',
            ];
        } else {
            $tips[] = [
                'title'  => 'Respect Reflection Privacy',
                'action' => 'Keep mindset journals private; check in on energy and sleep before upcoming mock exams.',
            ];
        }

        return array_slice($tips, 0, 3);
    }

    /**
     * Fetch active plan, 7d/1d renewal reminders, payment history, and GST invoices.
     *
     * @return array<string, mixed>
     */
    public function getCommerceAndInvoices(int $parentId, int $studentId, array $planStatus = []): array
    {
        $daysLeft = $planStatus['days_until_expiry'] ?? null;
        $isUnlimited = !empty($planStatus['is_unlimited']);
        $renewalReminder = null;

        if (!$isUnlimited && $daysLeft !== null) {
            if ($daysLeft <= 1) {
                $renewalReminder = [
                    'urgency' => 'critical',
                    'badge'   => '1-Day Renewal Reminder',
                    'message' => 'Your child’s current plan or trial expires within 24 hours. Renew now to prevent study interruption.',
                ];
            } elseif ($daysLeft <= 7) {
                $renewalReminder = [
                    'urgency' => 'warning',
                    'badge'   => '7-Day Renewal Reminder',
                    'message' => sprintf('Plan expires in %d day%s. Renew ahead of time for uninterrupted access.', $daysLeft, $daysLeft === 1 ? '' : 's'),
                ];
            }
        }

        $orders = [];
        if ($this->hasTable('cnm_orders')) {
            $tOrders = $this->wpdb->prefix . 'cnm_orders';
            $orderRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, order_number, student_id, offer_code, product_code, amount, currency,
                        payment_status, admission_status, metadata_json, created_at
                 FROM {$tOrders}
                 WHERE student_id = %d
                 ORDER BY id DESC
                 LIMIT 20",
                $studentId
            ), ARRAY_A) ?: [];

            $invoicesByOrder = [];
            if ($this->hasTable('cnm_gst_invoices')) {
                $tInv = $this->wpdb->prefix . 'cnm_gst_invoices';
                $invRows = $this->wpdb->get_results($this->wpdb->prepare(
                    "SELECT id, invoice_number, document_type, order_id, order_number, total_paise, issued_at
                     FROM {$tInv}
                     WHERE beneficiary_student_id = %d OR payer_user_id = %d
                     ORDER BY id DESC
                     LIMIT 40",
                    $studentId,
                    $parentId
                ), ARRAY_A) ?: [];
                foreach ($invRows as $inv) {
                    $ordNo = (string) ($inv['order_number'] ?? '');
                    if ($ordNo !== '' && !isset($invoicesByOrder[$ordNo])) {
                        $invoicesByOrder[$ordNo] = $inv;
                    }
                }
            }

            foreach ($orderRows as $ord) {
                $meta = json_decode((string) ($ord['metadata_json'] ?? '{}'), true) ?: [];
                $payerId = (int) ($meta['payer_user_id'] ?? $ord['student_id']);
                // Ensure parent sees orders for their linked student (paid by parent or student)
                if ((int) $ord['student_id'] !== $studentId && $payerId !== $parentId) {
                    continue;
                }
                $ordNo = (string) ($ord['order_number'] ?? '');
                $inv = $invoicesByOrder[$ordNo] ?? null;
                $isPaid = in_array((string) $ord['payment_status'], ['captured', 'refunded', 'disputed'], true);
                $orders[] = [
                    'order_id'       => (int) $ord['id'],
                    'order_number'   => $ordNo,
                    'product_code'   => strtoupper((string) ($ord['product_code'] ?? '')),
                    'offer_code'     => (string) ($ord['offer_code'] ?? ''),
                    'amount_inr'     => number_format(((int) ($ord['amount'] ?? 0)) / 100, 2),
                    'payment_status' => (string) ($ord['payment_status'] ?? 'created'),
                    'created_at'     => (string) ($ord['created_at'] ?? ''),
                    'invoice_number' => $inv ? (string) $inv['invoice_number'] : null,
                    'invoice_url'    => $isPaid ? home_url('/checkout/invoice/' . rawurlencode($ordNo)) : null,
                ];
            }
        }

        $instalments = [];
        $instalmentSummary = [
            'total_count'     => 0,
            'paid_count'      => 0,
            'pending_count'   => 0,
            'overdue_count'   => 0,
            'outstanding_inr' => '0.00',
        ];
        if ($this->hasTable('cnm_fee_instalments')) {
            $tInst = $this->wpdb->prefix . 'cnm_fee_instalments';
            $instRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, order_id, plan_title, instalment_no, total_instalments,
                        amount_paise, due_date, status, paid_at, payment_reference
                 FROM {$tInst}
                 WHERE student_id = %d
                 ORDER BY due_date ASC, id ASC
                 LIMIT 50",
                $studentId
            ), ARRAY_A) ?: [];
            $today = current_time('Y-m-d');
            $outstandingPaise = 0;
            foreach ($instRows as $ir) {
                $status = (string) ($ir['status'] ?? 'pending');
                $dueDate = (string) ($ir['due_date'] ?? '');
                $isOverdue = ($status === 'overdue') || ($status === 'pending' && $dueDate !== '' && $dueDate < $today);
                $amtPaise = max(0, (int) ($ir['amount_paise'] ?? 0));
                $instalmentSummary['total_count']++;
                if ($status === 'paid') {
                    $instalmentSummary['paid_count']++;
                } elseif ($status !== 'waived') {
                    $instalmentSummary['pending_count']++;
                    $outstandingPaise += $amtPaise;
                    if ($isOverdue) {
                        $instalmentSummary['overdue_count']++;
                    }
                }
                $instalments[] = [
                    'id'                => (int) ($ir['id'] ?? 0),
                    'plan_title'        => (string) ($ir['plan_title'] ?? 'Fee Instalment Plan'),
                    'instalment_no'     => (int) ($ir['instalment_no'] ?? 1),
                    'total_instalments' => (int) ($ir['total_instalments'] ?? 1),
                    'amount_inr'        => number_format($amtPaise / 100, 2),
                    'due_date'          => $dueDate,
                    'status'            => $isOverdue ? 'overdue' : $status,
                    'is_overdue'        => $isOverdue,
                    'paid_at'           => !empty($ir['paid_at']) ? (string) $ir['paid_at'] : null,
                    'payment_reference' => !empty($ir['payment_reference']) ? (string) $ir['payment_reference'] : null,
                ];
            }
            $instalmentSummary['outstanding_inr'] = number_format($outstandingPaise / 100, 2);
        }

        return [
            'plan_status'        => $planStatus,
            'renewal_reminder'   => $renewalReminder,
            'orders'             => $orders,
            'instalments'        => $instalments,
            'instalment_summary' => $instalmentSummary,
        ];
    }

    /**
     * Get parent notification opt-in preferences.
     *
     * @return array<string, bool>
     */
    public function getNotificationPrefs(int $parentId): array
    {
        $defaults = [
            'weekly_digest_email'    => true,
            'weekly_digest_whatsapp' => true,
            'test_result_alerts'     => true,
            'inactivity_alerts'      => true,
        ];
        if ($parentId <= 0 || !function_exists('get_user_meta')) {
            return $defaults;
        }
        $saved = get_user_meta($parentId, self::PARENT_PREFS_META_KEY, true);
        if (!is_array($saved)) {
            return $defaults;
        }
        return [
            'weekly_digest_email'    => array_key_exists('weekly_digest_email', $saved) ? (bool) $saved['weekly_digest_email'] : true,
            'weekly_digest_whatsapp' => array_key_exists('weekly_digest_whatsapp', $saved) ? (bool) $saved['weekly_digest_whatsapp'] : true,
            'test_result_alerts'     => array_key_exists('test_result_alerts', $saved) ? (bool) $saved['test_result_alerts'] : true,
            'inactivity_alerts'      => array_key_exists('inactivity_alerts', $saved) ? (bool) $saved['inactivity_alerts'] : true,
        ];
    }

    /**
     * Save parent notification opt-in preferences strictly on parent usermeta.
     *
     * @return array<string, bool>
     */
    public function saveNotificationPrefs(int $parentId, array $input): array
    {
        $current = $this->getNotificationPrefs($parentId);
        $updated = [];
        foreach (array_keys($current) as $key) {
            $updated[$key] = array_key_exists($key, $input)
                ? filter_var($input[$key], FILTER_VALIDATE_BOOLEAN)
                : $current[$key];
        }
        if ($parentId > 0 && function_exists('update_user_meta')) {
            update_user_meta($parentId, self::PARENT_PREFS_META_KEY, $updated);
        }
        return $updated;
    }

    /**
     * Fetch parent's delivery & alert log from `wp_cnm_notification_logs` and `wp_cnm_parent_digests`.
     *
     * @return array{logs: array<int, array<string, mixed>>, digests: array<int, array<string, mixed>>}
     */
    public function getNotificationLogs(int $parentId, int $limit = 25): array
    {
        $logs = [];
        $digests = [];
        $safeLimit = max(1, min(100, $limit));

        if ($parentId > 0 && $this->hasTable('cnm_notification_logs')) {
            $tLogs = $this->wpdb->prefix . 'cnm_notification_logs';
            $rows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, channel, event_type, recipient_target, template_code, status, provider, created_at
                 FROM {$tLogs}
                 WHERE user_id = %d
                 ORDER BY id DESC
                 LIMIT %d",
                $parentId,
                $safeLimit
            ), ARRAY_A) ?: [];
            $logs = $rows;
        }

        if ($parentId > 0 && $this->hasTable('cnm_parent_digests')) {
            $tDigests = $this->wpdb->prefix . 'cnm_parent_digests';
            $dRows = $this->wpdb->get_results($this->wpdb->prepare(
                "SELECT id, student_id, week_start_date, summary_json, delivered_channel, delivered_at, created_at
                 FROM {$tDigests}
                 WHERE parent_id = %d
                 ORDER BY week_start_date DESC, id DESC
                 LIMIT 10",
                $parentId
            ), ARRAY_A) ?: [];
            foreach ($dRows as $dr) {
                $decoded = json_decode((string) ($dr['summary_json'] ?? '{}'), true);
                $dr['summary'] = is_array($decoded) ? $decoded : [];
                $digests[] = $dr;
            }
        }

        return [
            'logs'    => $logs,
            'digests' => $digests,
        ];
    }
}
