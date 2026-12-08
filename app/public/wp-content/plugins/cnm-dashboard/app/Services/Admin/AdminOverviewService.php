<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Admin;

use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\Database\CourseRepository;

/**
 * Computes and caches `/admin` Flight Deck KPIs, Operational Metrics (Revenue Today/MTD,
 * Expiring 7d/30d plans, At-Risk 7d+ inactive students, Median Doubt Response Time, WoW Deltas),
 * and 5R Labs telemetry strictly via SQL aggregates (`<= 5 min` transient TTL + invalidation hooks).
 */
class AdminOverviewService
{
    public const KPI_TRANSIENT_PREFIX = 'cnm_admin_overview_kpis_v1_';
    public const KPI_TTL_SECONDS = 300;
    public const ALL_ENTITLEMENT_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm'];

    protected AdminSchemaDiscoveryService $schemaDiscovery;

    /** @var bool */
    protected static bool $hooksRegistered = false;

    public function __construct(?AdminSchemaDiscoveryService $schemaDiscovery = null)
    {
        $this->schemaDiscovery = $schemaDiscovery ?? new AdminSchemaDiscoveryService();
    }

    /**
     * Register WordPress mutation hooks to invalidate cached overview KPIs promptly.
     */
    public static function registerInvalidationHooks(): void
    {
        if (self::$hooksRegistered || !function_exists('add_action')) {
            return;
        }
        self::$hooksRegistered = true;

        $invalidate = static function (): void {
            self::invalidateAllCaches();
        };

        foreach ([
            'user_register',
            'deleted_user',
            'set_user_role',
            'cnm_entitlement_changed',
            'cnm_order_updated',
            'cnm_doubt_updated',
        ] as $hook) {
            add_action($hook, $invalidate);
        }
    }

    /**
     * Invalidate cached KPI rollups.
     */
    public static function invalidateAllCaches(): void
    {
        if (!function_exists('delete_transient')) {
            return;
        }
        global $wpdb;
        $prefix = ($wpdb instanceof \wpdb) ? $wpdb->prefix : 'wp_';
        delete_transient(self::KPI_TRANSIENT_PREFIX . md5($prefix));
    }

    /**
     * Return SQL predicate expression matching fixture identities on alias `u` (wp_users).
     * Mirrors `AdminController::isFixtureIdentity()` using two fast ICU REGEXP checks.
     */
    public static function buildFixtureSqlCondition(\wpdb $wpdb, string $alias = 'u'): string
    {
        $prefixGroup = '(demo|test|stud|vcb|p2|rf|rcx|rw|rise|f2f3|mock|wk|sp|sponsor|qa|fixture|adm_nav|tut_nav|crm_nav|stu_nav|par_nav|audit|ent|tmp|e2e|bench|exploit|cnm_scale_stu)_';
        $loginRegex = '(?i)^' . $prefixGroup . '|demo|test';
        $emailRegex = '(?i)^' . $prefixGroup . '|@example\\.com|@test\\.|\\.internal|\\.local|@invalid';

        return $wpdb->prepare(
            "({$alias}.ID NOT IN (1, 95) AND ({$alias}.user_login REGEXP %s OR {$alias}.user_email REGEXP %s))",
            $loginRegex,
            $emailRegex
        );
    }

    /**
     * Load cached or freshly computed KPI rollup bundle for `/admin`.
     *
     * @param \wpdb $wpdb
     * @param bool  $forceRefresh
     * @return array<string, mixed>
     */
    public function getOverviewBundle(\wpdb $wpdb, bool $forceRefresh = false): array
    {
        $cacheKey = self::KPI_TRANSIENT_PREFIX . md5($wpdb->prefix);
        if (!$forceRefresh && function_exists('get_transient')) {
            $cached = get_transient($cacheKey);
            if (is_array($cached) && isset($cached['overviewStats'], $cached['operationalKpis'])) {
                return $cached;
            }
        }

        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb, $forceRefresh);
        $nowUtc = current_time('mysql', 1);
        $nowLocal = current_time('mysql', 0);

        $cohort = $this->computeCohortAndEntitlementStats($wpdb, $existingTables, $nowUtc);
        $ops = $this->computeOperationalKpis($wpdb, $existingTables, $nowUtc, $nowLocal);
        $platform = $this->computePlatformTelemetry($wpdb, $existingTables);
        $labs = $this->computeSystemLabsTelemetry($wpdb, $existingTables, $cohort);

        $overviewStats = array_merge($cohort['overview'], $platform);
        $bundle = [
            'overviewStats'       => $overviewStats,
            'operationalKpis'     => $ops,
            'systemLabsTelemetry' => $labs['telemetry'],
            'liveLabSignals'      => $labs['signals'],
            'cached_at_utc'       => $nowUtc,
        ];

        if (function_exists('set_transient')) {
            set_transient($cacheKey, $bundle, self::KPI_TTL_SECONDS);
        }

        return $bundle;
    }

    /**
     * Compute cohort & active program entitlement counts in 2 SQL queries (zero get_users loops).
     *
     * @param \wpdb               $wpdb
     * @param array<string, bool> $existingTables
     * @param string              $nowUtc
     * @return array{overview: array<string, mixed>, neet_scholars: int, jee_scholars: int, unset_stream_scholars: int}
     */
    protected function computeCohortAndEntitlementStats(\wpdb $wpdb, array $existingTables, string $nowUtc): array
    {
        $capKey = $wpdb->prefix . 'capabilities';
        $capLike = '%"student"%';
        $isFixExpr = self::buildFixtureSqlCondition($wpdb, 'u');

        $cohortSql = $wpdb->prepare(
            "SELECT
                COUNT(*) AS total_all_students,
                SUM(CASE WHEN {$isFixExpr} THEN 1 ELSE 0 END) AS fixture_students,
                SUM(CASE WHEN NOT {$isFixExpr} THEN 1 ELSE 0 END) AS real_students,
                SUM(CASE WHEN NOT {$isFixExpr} AND um_dis.meta_value = '1' THEN 1 ELSE 0 END) AS disabled_real_students,
                SUM(CASE WHEN NOT {$isFixExpr} AND LOWER(COALESCE(um_ex.meta_value, '')) LIKE %s THEN 1 ELSE 0 END) AS neet_scholars,
                SUM(CASE WHEN NOT {$isFixExpr} AND LOWER(COALESCE(um_ex.meta_value, '')) NOT LIKE %s AND LOWER(COALESCE(um_ex.meta_value, '')) LIKE %s THEN 1 ELSE 0 END) AS jee_scholars
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} um_cap
                ON um_cap.user_id = u.ID
               AND um_cap.meta_key = %s
               AND um_cap.meta_value LIKE %s
             LEFT JOIN {$wpdb->usermeta} um_dis
                ON um_dis.user_id = u.ID
               AND um_dis.meta_key = 'cnm_account_disabled'
             LEFT JOIN {$wpdb->usermeta} um_ex
                ON um_ex.user_id = u.ID
               AND um_ex.meta_key = 'cnm_target_exam'",
            '%neet%',
            '%neet%',
            '%jee%',
            $capKey,
            $capLike
        );
        $cohortRow = $wpdb->get_row($cohortSql, ARRAY_A) ?: [];

        $totalAllStudents = (int) ($cohortRow['total_all_students'] ?? 0);
        $fixtureStudents = (int) ($cohortRow['fixture_students'] ?? 0);
        $realStudents = (int) ($cohortRow['real_students'] ?? 0);
        $disabledRealStudents = (int) ($cohortRow['disabled_real_students'] ?? 0);
        $realActiveStudents = max(0, $realStudents - $disabledRealStudents);
        $neetScholars = (int) ($cohortRow['neet_scholars'] ?? 0);
        $jeeScholars = (int) ($cohortRow['jee_scholars'] ?? 0);
        $unsetStreamScholars = max(0, $realStudents - $neetScholars - $jeeScholars);

        $programCountsReal = array_fill_keys(self::ALL_ENTITLEMENT_KEYS, 0);
        $programCountsAll = array_fill_keys(self::ALL_ENTITLEMENT_KEYS, 0);
        $activeEntitlementsCount = 0;

        $tableEnt = $wpdb->prefix . 'cnm_entitlements';
        if (isset($existingTables[$tableEnt])) {
            $entAggSql = $wpdb->prepare(
                "SELECT e.product_code,
                        COUNT(DISTINCT e.student_id) AS all_cnt,
                        COUNT(DISTINCT CASE WHEN NOT {$isFixExpr} THEN e.student_id END) AS real_cnt,
                        COUNT(*) AS row_cnt
                 FROM {$tableEnt} e
                 INNER JOIN {$wpdb->users} u ON u.ID = e.student_id
                 WHERE e.status = 'active'
                   AND e.starts_at <= %s
                   AND (e.is_unlimited = 1 OR (e.expires_at IS NOT NULL AND e.expires_at >= %s))
                 GROUP BY e.product_code",
                $nowUtc,
                $nowUtc
            );
            $entRows = $wpdb->get_results($entAggSql, ARRAY_A) ?: [];
            foreach ($entRows as $er) {
                $code = strtolower((string) ($er['product_code'] ?? ''));
                $activeEntitlementsCount += (int) ($er['row_cnt'] ?? 0);
                if (isset($programCountsAll[$code])) {
                    $programCountsAll[$code] = (int) ($er['all_cnt'] ?? 0);
                    $programCountsReal[$code] = (int) ($er['real_cnt'] ?? 0);
                }
            }
        }

        return [
            'overview' => [
                'real_students'        => $realStudents,
                'real_active_students' => $realActiveStudents,
                'fixture_students'     => $fixtureStudents,
                'disabled_students'    => $disabledRealStudents,
                'total_all_students'   => $totalAllStudents,
                'active_entitlements'  => $activeEntitlementsCount,
                'program_counts'       => $programCountsReal,
                'program_counts_all'   => $programCountsAll,
            ],
            'neet_scholars'         => $neetScholars,
            'jee_scholars'          => $jeeScholars,
            'unset_stream_scholars' => $unsetStreamScholars,
        ];
    }

    /**
     * Compute Operational KPIs:
     * - Revenue Today & MTD (paise + formatted INR)
     * - Plans expiring in 7 & 30 days
     * - Inactive / At-Risk students (7+ days no study)
     * - Median doubt first-response time
     * - Week-over-Week deltas (Revenue, Paid Orders, Focus Blocks, Doubts, New Scholars)
     *
     * @param \wpdb               $wpdb
     * @param array<string, bool> $existingTables
     * @param string              $nowUtc
     * @param string              $nowLocal
     * @return array<string, mixed>
     */
    protected function computeOperationalKpis(\wpdb $wpdb, array $existingTables, string $nowUtc, string $nowLocal): array
    {
        $nowTs = strtotime($nowUtc . ' UTC') ?: time();
        $localTs = strtotime($nowLocal) ?: time();
        $todayStartLocal = gmdate('Y-m-d 00:00:00', $localTs);
        $todayStartUtc = gmdate('Y-m-d 00:00:00', $nowTs);
        $todayStart = min($todayStartLocal, $todayStartUtc);
        $mtdStart = min(gmdate('Y-m-01 00:00:00', $localTs), gmdate('Y-m-01 00:00:00', $nowTs));
        $cur7dStart = gmdate('Y-m-d H:i:s', $nowTs - (7 * 86400));
        $prev7dStart = gmdate('Y-m-d H:i:s', $nowTs - (14 * 86400));
        $scanFloor = min($mtdStart, $prev7dStart);

        // 1. Revenue Today, MTD & WoW Paid Orders / Revenue
        $revTodayPaise = 0;
        $revMtdPaise = 0;
        $revCur7dPaise = 0;
        $revPrev7dPaise = 0;
        $ordersCur7d = 0;
        $ordersPrev7d = 0;
        $tableOrders = $wpdb->prefix . 'cnm_orders';
        if (isset($existingTables[$tableOrders])) {
            try {
                $ordRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT
                        COALESCE(SUM(CASE WHEN created_at >= %s THEN amount ELSE 0 END), 0) AS rev_today,
                        COALESCE(SUM(CASE WHEN created_at >= %s THEN amount ELSE 0 END), 0) AS rev_mtd,
                        COALESCE(SUM(CASE WHEN created_at >= %s THEN amount ELSE 0 END), 0) AS rev_cur7d,
                        COALESCE(SUM(CASE WHEN created_at >= %s AND created_at < %s THEN amount ELSE 0 END), 0) AS rev_prev7d,
                        SUM(CASE WHEN created_at >= %s THEN 1 ELSE 0 END) AS orders_cur7d,
                        SUM(CASE WHEN created_at >= %s AND created_at < %s THEN 1 ELSE 0 END) AS orders_prev7d
                     FROM {$tableOrders}
                     WHERE payment_status IN ('paid', 'captured', 'completed')
                       AND gateway_provider != 'scale_seed'
                       AND created_at >= %s",
                    $todayStart,
                    $mtdStart,
                    $cur7dStart,
                    $prev7dStart,
                    $cur7dStart,
                    $cur7dStart,
                    $prev7dStart,
                    $cur7dStart,
                    $scanFloor
                ), ARRAY_A) ?: [];
                $revTodayPaise = (int) ($ordRow['rev_today'] ?? 0);
                $revMtdPaise = (int) ($ordRow['rev_mtd'] ?? 0);
                $revCur7dPaise = (int) ($ordRow['rev_cur7d'] ?? 0);
                $revPrev7dPaise = (int) ($ordRow['rev_prev7d'] ?? 0);
                $ordersCur7d = (int) ($ordRow['orders_cur7d'] ?? 0);
                $ordersPrev7d = (int) ($ordRow['orders_prev7d'] ?? 0);
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        // 2. Plans Expiring in 7 & 30 Days
        $expiring7d = 0;
        $expiring30d = 0;
        $tableEnt = $wpdb->prefix . 'cnm_entitlements';
        $isFixExpr = self::buildFixtureSqlCondition($wpdb, 'u');
        if (isset($existingTables[$tableEnt])) {
            try {
                $exp7Boundary = gmdate('Y-m-d H:i:s', $nowTs + (7 * 86400));
                $exp30Boundary = gmdate('Y-m-d H:i:s', $nowTs + (30 * 86400));
                $expRow = $wpdb->get_row($wpdb->prepare(
                    "SELECT
                        COUNT(DISTINCT CASE WHEN e.expires_at <= %s THEN e.student_id END) AS exp_7d,
                        COUNT(DISTINCT e.student_id) AS exp_30d
                     FROM {$tableEnt} e
                     INNER JOIN {$wpdb->users} u ON u.ID = e.student_id
                     WHERE e.status = 'active'
                       AND e.is_unlimited = 0
                       AND e.expires_at IS NOT NULL
                       AND e.expires_at >= %s
                       AND e.expires_at <= %s
                       AND NOT {$isFixExpr}",
                    $exp7Boundary,
                    $nowUtc,
                    $exp30Boundary
                ), ARRAY_A) ?: [];
                $expiring7d = (int) ($expRow['exp_7d'] ?? 0);
                $expiring30d = (int) ($expRow['exp_30d'] ?? 0);
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        // 3. Inactive / At-Risk students (active real entitled scholars with 7+ days no study)
        $atRisk7dCount = $this->countAtRiskInactiveStudents($wpdb, $existingTables, $nowUtc, $cur7dStart);

        // 4. Median doubt first-response time (minutes) + WoW doubts
        $medianDoubtResponseMinutes = null;
        $doubtResponseSampleSize = 0;
        $doubtsCur7d = 0;
        $doubtsPrev7d = 0;
        $tableDoubts = $wpdb->prefix . 'cnm_doubts';
        if (isset($existingTables[$tableDoubts])) {
            try {
                $doubtWow = $wpdb->get_row($wpdb->prepare(
                    "SELECT
                        SUM(CASE WHEN created_at >= %s THEN 1 ELSE 0 END) AS cur7d,
                        SUM(CASE WHEN created_at >= %s AND created_at < %s THEN 1 ELSE 0 END) AS prev7d
                     FROM {$tableDoubts}
                     WHERE created_at >= %s",
                    $cur7dStart,
                    $prev7dStart,
                    $cur7dStart,
                    $prev7dStart
                ), ARRAY_A) ?: [];
                $doubtsCur7d = (int) ($doubtWow['cur7d'] ?? 0);
                $doubtsPrev7d = (int) ($doubtWow['prev7d'] ?? 0);

                // Fetch up to 1000 recent responded doubts for exact median calculation
                $respSecs = $wpdb->get_col(
                    "SELECT TIMESTAMPDIFF(SECOND, created_at, first_response_at) AS diff_sec
                     FROM {$tableDoubts}
                     WHERE first_response_at IS NOT NULL
                       AND first_response_at >= created_at
                     ORDER BY id DESC
                     LIMIT 1000"
                ) ?: [];

                if (empty($respSecs) && isset($existingTables[$wpdb->prefix . 'cnm_doubt_replies'])) {
                    $tReplies = $wpdb->prefix . 'cnm_doubt_replies';
                    $respSecs = $wpdb->get_col(
                        "SELECT TIMESTAMPDIFF(SECOND, d.created_at, MIN(r.created_at)) AS diff_sec
                         FROM {$tableDoubts} d
                         INNER JOIN {$tReplies} r ON r.doubt_id = d.id AND r.author_role != 'student'
                         GROUP BY d.id, d.created_at
                         HAVING diff_sec >= 0
                         ORDER BY d.id DESC
                         LIMIT 1000"
                    ) ?: [];
                }

                if (!empty($respSecs)) {
                    $vals = array_map('intval', $respSecs);
                    sort($vals, SORT_NUMERIC);
                    $cnt = count($vals);
                    $mid = (int) floor($cnt / 2);
                    $medianSec = ($cnt % 2 === 1)
                        ? (float) $vals[$mid]
                        : ((float) ($vals[$mid - 1] + $vals[$mid]) / 2.0);
                    $medianDoubtResponseMinutes = round($medianSec / 60.0, 1);
                    $doubtResponseSampleSize = $cnt;
                }
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        // 5. WoW Focus Blocks & New Students
        $focusCur7d = 0;
        $focusPrev7d = 0;
        $tableFocus = $wpdb->prefix . 'cnm_focus_sessions';
        if (isset($existingTables[$tableFocus])) {
            try {
                $fWow = $wpdb->get_row($wpdb->prepare(
                    "SELECT
                        SUM(CASE WHEN completed_at >= %s THEN 1 ELSE 0 END) AS cur7d,
                        SUM(CASE WHEN completed_at >= %s AND completed_at < %s THEN 1 ELSE 0 END) AS prev7d
                     FROM {$tableFocus}
                     WHERE completed_at >= %s",
                    $cur7dStart,
                    $prev7dStart,
                    $cur7dStart,
                    $prev7dStart
                ), ARRAY_A) ?: [];
                $focusCur7d = (int) ($fWow['cur7d'] ?? 0);
                $focusPrev7d = (int) ($fWow['prev7d'] ?? 0);
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        $capKey = $wpdb->prefix . 'capabilities';
        $regWow = $wpdb->get_row($wpdb->prepare(
            "SELECT
                SUM(CASE WHEN u.user_registered >= %s THEN 1 ELSE 0 END) AS cur7d,
                SUM(CASE WHEN u.user_registered >= %s AND u.user_registered < %s THEN 1 ELSE 0 END) AS prev7d
             FROM {$wpdb->users} u
             INNER JOIN {$wpdb->usermeta} um_cap
                ON um_cap.user_id = u.ID AND um_cap.meta_key = %s AND um_cap.meta_value LIKE %s
             WHERE NOT {$isFixExpr}
               AND u.user_registered >= %s",
            $cur7dStart,
            $prev7dStart,
            $cur7dStart,
            $capKey,
            '%"student"%',
            $prev7dStart
        ), ARRAY_A) ?: [];
        $studentsCur7d = (int) ($regWow['cur7d'] ?? 0);
        $studentsPrev7d = (int) ($regWow['prev7d'] ?? 0);

        return [
            'revenue_today_paise'            => $revTodayPaise,
            'revenue_mtd_paise'              => $revMtdPaise,
            'revenue_today_inr'              => round($revTodayPaise / 100, 2),
            'revenue_mtd_inr'                => round($revMtdPaise / 100, 2),
            'expiring_7d_count'              => $expiring7d,
            'expiring_30d_count'             => $expiring30d,
            'at_risk_7d_count'               => $atRisk7dCount,
            'median_doubt_response_minutes'  => $medianDoubtResponseMinutes,
            'median_doubt_response_label'    => $this->formatDurationMinutes($medianDoubtResponseMinutes),
            'doubt_response_sample_size'     => $doubtResponseSampleSize,
            'wow' => [
                'revenue'      => $this->buildWowDelta($revCur7dPaise, $revPrev7dPaise),
                'paid_orders'  => $this->buildWowDelta($ordersCur7d, $ordersPrev7d),
                'focus_blocks' => $this->buildWowDelta($focusCur7d, $focusPrev7d),
                'doubts'       => $this->buildWowDelta($doubtsCur7d, $doubtsPrev7d),
                'new_students' => $this->buildWowDelta($studentsCur7d, $studentsPrev7d),
            ],
        ];
    }

    /**
     * Count real active entitled students with zero recorded study activity in the past 7 days.
     */
    protected function countAtRiskInactiveStudents(\wpdb $wpdb, array $existingTables, string $nowUtc, string $cutoff7dUtc): int
    {
        $tableEnt = $wpdb->prefix . 'cnm_entitlements';
        if (!isset($existingTables[$tableEnt])) {
            return 0;
        }

        $isFixExpr = self::buildFixtureSqlCondition($wpdb, 'u');
        $cutoffDate = substr($cutoff7dUtc, 0, 10);

        $notActiveClauses = [];
        if (isset($existingTables[$wpdb->prefix . 'cnm_streaks'])) {
            $notActiveClauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_streaks s WHERE s.student_id = u.ID AND s.last_active_date >= %s)",
                $cutoffDate
            );
        }
        if (isset($existingTables[$wpdb->prefix . 'cnm_focus_sessions'])) {
            $notActiveClauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_focus_sessions f WHERE f.student_id = u.ID AND f.completed_at >= %s)",
                $cutoff7dUtc
            );
        }
        if (isset($existingTables[$wpdb->prefix . 'cnm_lecture_progress'])) {
            $notActiveClauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_lecture_progress lp WHERE lp.student_id = u.ID AND lp.last_played_at >= %s)",
                $cutoff7dUtc
            );
        }
        if (isset($existingTables[$wpdb->prefix . 'cnm_checkpoint_attempts'])) {
            $notActiveClauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_checkpoint_attempts ca WHERE ca.student_id = u.ID AND ca.updated_at >= %s)",
                $cutoff7dUtc
            );
        }
        if (isset($existingTables[$wpdb->prefix . 'cnm_test_scores'])) {
            $notActiveClauses[] = $wpdb->prepare(
                "NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_test_scores ts WHERE ts.student_id = u.ID AND ts.submitted_at >= %s)",
                $cutoff7dUtc
            );
        }

        $activitySql = !empty($notActiveClauses) ? (' AND ' . implode(' AND ', $notActiveClauses)) : '';

        $sql = $wpdb->prepare(
            "SELECT COUNT(DISTINCT e.student_id)
             FROM {$tableEnt} e
             INNER JOIN {$wpdb->users} u ON u.ID = e.student_id
             LEFT JOIN {$wpdb->usermeta} um_dis
                ON um_dis.user_id = u.ID AND um_dis.meta_key = 'cnm_account_disabled' AND um_dis.meta_value = '1'
             WHERE e.status = 'active'
               AND e.starts_at <= %s
               AND (e.is_unlimited = 1 OR (e.expires_at IS NOT NULL AND e.expires_at >= %s))
               AND um_dis.umeta_id IS NULL
               AND NOT {$isFixExpr}
               {$activitySql}",
            $nowUtc,
            $nowUtc
        );

        return (int) $wpdb->get_var($sql);
    }

    /**
     * Compute scalar platform telemetry counts (courses, doubts, orders, mappings, sessions, identities).
     */
    protected function computePlatformTelemetry(\wpdb $wpdb, array $existingTables): array
    {
        $realCoursesCount = 0;
        $publishedCoursesCount = 0;
        $tableCourses = $wpdb->prefix . 'cnm_courses';
        if (isset($existingTables[$tableCourses])) {
            try {
                $courseSummaryRows = $wpdb->get_results(
                    "SELECT title, slug, status, is_test_fixture FROM {$tableCourses}",
                    ARRAY_A
                ) ?: [];
                foreach ($courseSummaryRows as $cRow) {
                    if (CourseRepository::isFixtureLikeCourseRow($cRow)) {
                        continue;
                    }
                    $realCoursesCount++;
                    if (strtolower(trim((string) ($cRow['status'] ?? 'draft'))) === 'published') {
                        $publishedCoursesCount++;
                    }
                }
            } catch (\Throwable $e) {
                $realCoursesCount = 0;
                $publishedCoursesCount = 0;
            }
        }

        $scalarSelects = [];
        $tableDoubts = $wpdb->prefix . 'cnm_doubts';
        if (isset($existingTables[$tableDoubts])) {
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableDoubts} WHERE status IN ('open', 'pending', 'reopened')) AS open_doubts";
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableDoubts}) AS total_doubts";
        }
        $tableOrders = $wpdb->prefix . 'cnm_orders';
        if (isset($existingTables[$tableOrders])) {
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableOrders}) AS total_orders";
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableOrders} WHERE payment_status IN ('paid', 'captured', 'completed') OR admission_status = 'completed') AS completed_orders";
        }
        $tableSharedReviews = $wpdb->prefix . 'cnm_mentor_shared_reviews';
        if (isset($existingTables[$tableSharedReviews])) {
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableSharedReviews} WHERE is_test_fixture = 0) AS shared_reviews";
        }
        $tableLiveSessions = $wpdb->prefix . 'cnm_live_sessions';
        if (isset($existingTables[$tableLiveSessions])) {
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableLiveSessions} WHERE status != 'cancelled' AND start_time >= UTC_TIMESTAMP()) AS upcoming_sessions";
        }
        $tableIdentities = $wpdb->prefix . 'cnm_identities';
        if (isset($existingTables[$tableIdentities])) {
            $scalarSelects[] = "(SELECT COUNT(*) FROM {$tableIdentities}) AS total_identities";
        }

        $scalarRow = [];
        if (!empty($scalarSelects)) {
            try {
                $scalarRow = $wpdb->get_row('SELECT ' . implode(', ', $scalarSelects), ARRAY_A) ?: [];
            } catch (\Throwable $e) {
                $scalarRow = [];
            }
        }

        $realMappingsCount = 0;
        $fixtureMappingsCount = 0;
        $totalMappingsCount = 0;
        $tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        if (isset($existingTables[$tableMappings])) {
            $isParentFix = self::buildFixtureSqlCondition($wpdb, 'u_parent');
            $isStudentFix = self::buildFixtureSqlCondition($wpdb, 'u_student');
            $mapCounts = $wpdb->get_row(
                "SELECT
                    COUNT(*) AS total_cnt,
                    SUM(CASE WHEN ({$isParentFix} OR {$isStudentFix}) THEN 1 ELSE 0 END) AS fix_cnt
                 FROM {$tableMappings} m
                 INNER JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
                 INNER JOIN {$wpdb->users} u_student ON m.student_id = u_student.ID",
                ARRAY_A
            ) ?: [];
            $totalMappingsCount = (int) ($mapCounts['total_cnt'] ?? 0);
            $fixtureMappingsCount = (int) ($mapCounts['fix_cnt'] ?? 0);
            $realMappingsCount = max(0, $totalMappingsCount - $fixtureMappingsCount);
        }

        return [
            'real_courses'      => $realCoursesCount,
            'published_courses' => $publishedCoursesCount,
            'open_doubts'       => (int) ($scalarRow['open_doubts'] ?? 0),
            'total_doubts'      => (int) ($scalarRow['total_doubts'] ?? 0),
            'total_orders'      => (int) ($scalarRow['total_orders'] ?? 0),
            'completed_orders'  => (int) ($scalarRow['completed_orders'] ?? 0),
            'shared_reviews'    => (int) ($scalarRow['shared_reviews'] ?? 0),
            'upcoming_sessions' => (int) ($scalarRow['upcoming_sessions'] ?? 0),
            'total_identities'  => (int) ($scalarRow['total_identities'] ?? 0),
            'real_mappings'     => $realMappingsCount,
            'fixture_mappings'  => $fixtureMappingsCount,
            'total_mappings'    => $totalMappingsCount,
        ];
    }

    /**
     * Build 5R labs telemetry scalars and latest signal stream.
     *
     * @param \wpdb               $wpdb
     * @param array<string, bool> $existingTables
     * @param array<string, mixed> $cohort
     * @return array{telemetry: array<string, int|float>, signals: array<int, array<string, mixed>>}
     */
    protected function computeSystemLabsTelemetry(\wpdb $wpdb, array $existingTables, array $cohort): array
    {
        $tableFocus = $wpdb->prefix . 'cnm_focus_sessions';
        $tableFocusActive = $wpdb->prefix . 'cnm_focus_sessions_active';
        $tableLecture = $wpdb->prefix . 'cnm_lecture_progress';
        $tableChk = $wpdb->prefix . 'cnm_checkpoint_attempts';
        $tableScores = $wpdb->prefix . 'cnm_test_scores';
        $tableAutopsies = $wpdb->prefix . 'cnm_mock_autopsies';
        $tableToolStates = $wpdb->prefix . 'cnm_universal_tool_states';
        $tableWinVault = $wpdb->prefix . 'cnm_win_vault';
        $tableXp = $wpdb->prefix . 'cnm_xp_transactions';
        $tableStreaks = $wpdb->prefix . 'cnm_streaks';
        $tableDoubts = $wpdb->prefix . 'cnm_doubts';

        $labScalars = [];
        $scalarParts = [];
        if (isset($existingTables[$tableFocusActive])) {
            $scalarParts[] = "(SELECT COUNT(*) FROM {$tableFocusActive}) AS active_focus_now";
        }
        if (isset($existingTables[$tableScores])) {
            $scalarParts[] = "(SELECT COUNT(*) FROM {$tableScores}) AS verified_tests_total";
        }
        if (isset($existingTables[$tableAutopsies])) {
            $scalarParts[] = "(SELECT COUNT(*) FROM {$tableAutopsies} WHERE is_test_fixture = 0) AS mock_autopsies_total";
        }
        if (isset($existingTables[$tableToolStates])) {
            $scalarParts[] = "(SELECT COUNT(*) FROM {$tableToolStates}) AS planner_states_total";
        }
        if (isset($existingTables[$tableWinVault])) {
            $scalarParts[] = "(SELECT COUNT(*) FROM {$tableWinVault} WHERE deleted_at IS NULL AND is_test_fixture = 0) AS wins_vaulted_total";
        }
        if (isset($existingTables[$tableXp])) {
            $scalarParts[] = "(SELECT COALESCE(SUM(xp_amount), 0) FROM {$tableXp} WHERE is_reversed = 0 AND is_test_fixture = 0) AS xp_awarded_total";
        }
        if (isset($existingTables[$tableStreaks])) {
            $scalarParts[] = "(SELECT COALESCE(MAX(current_streak), 0) FROM {$tableStreaks}) AS peak_streak_days";
        }

        if (!empty($scalarParts)) {
            try {
                $labScalars = $wpdb->get_row('SELECT ' . implode(', ', $scalarParts), ARRAY_A) ?: [];
            } catch (\Throwable $e) {
                $labScalars = [];
            }
        }

        $focusAgg = ['cnt' => 0, 'sec' => 0];
        if (isset($existingTables[$tableFocus])) {
            try {
                $focusAgg = $wpdb->get_row(
                    "SELECT COUNT(*) AS cnt, COALESCE(SUM(GREATEST(confirmed_duration_seconds, duration_seconds)), 0) AS sec FROM {$tableFocus}",
                    ARRAY_A
                ) ?: $focusAgg;
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        $lecAgg = ['cnt' => 0, 'sec' => 0, 'done' => 0];
        if (isset($existingTables[$tableLecture])) {
            try {
                $lecAgg = $wpdb->get_row(
                    "SELECT COUNT(*) AS cnt, COALESCE(SUM(watched_seconds), 0) AS sec, COALESCE(SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END), 0) AS done FROM {$tableLecture}",
                    ARRAY_A
                ) ?: $lecAgg;
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        $chkAgg = ['cnt' => 0, 'avg_pct' => 0, 'solved' => 0];
        if (isset($existingTables[$tableChk])) {
            try {
                $chkAgg = $wpdb->get_row(
                    "SELECT COUNT(*) AS cnt, COALESCE(AVG(CASE WHEN status = 'completed' THEN score_percentage ELSE NULL END), 0) AS avg_pct, COALESCE(SUM(correct_count), 0) AS solved FROM {$tableChk}",
                    ARRAY_A
                ) ?: $chkAgg;
            } catch (\Throwable $e) {
                // Fail safely
            }
        }

        $unionBranches = [];
        if (isset($existingTables[$tableFocus])) {
            $unionBranches[] = "(SELECT 'REFOCUS' AS engine, f.student_id, u.display_name, u.user_login, u.user_email,
                COALESCE(NULLIF(f.subject_label, ''), 'Focus Block') AS detail_title,
                GREATEST(f.confirmed_duration_seconds, f.duration_seconds) AS metric_val,
                0 AS metric_max,
                f.completed_at AS event_ts
                FROM {$tableFocus} f
                INNER JOIN {$wpdb->users} u ON f.student_id = u.ID
                WHERE f.completed_at IS NOT NULL
                ORDER BY f.completed_at DESC
                LIMIT 3)";
        }
        if (isset($existingTables[$tableScores])) {
            $unionBranches[] = "(SELECT 'RISE' AS engine, t.student_id, u.display_name, u.user_login, u.user_email,
                COALESCE(NULLIF(t.test_name_custom, ''), NULLIF(t.test_type, ''), 'Assessment') AS detail_title,
                t.score_obtained AS metric_val,
                COALESCE(t.max_marks, 0) AS metric_max,
                t.submitted_at AS event_ts
                FROM {$tableScores} t
                INNER JOIN {$wpdb->users} u ON t.student_id = u.ID
                WHERE t.submitted_at IS NOT NULL
                ORDER BY t.submitted_at DESC
                LIMIT 3)";
        }
        if (isset($existingTables[$tableChk])) {
            $unionBranches[] = "(SELECT 'REINFORCE' AS engine, c.student_id, u.display_name, u.user_login, u.user_email,
                CONCAT(c.correct_count, '/', c.total_questions, ' Checkpoint') AS detail_title,
                c.score_percentage AS metric_val,
                100 AS metric_max,
                COALESCE(c.submitted_at, c.created_at) AS event_ts
                FROM {$tableChk} c
                INNER JOIN {$wpdb->users} u ON c.student_id = u.ID
                ORDER BY COALESCE(c.submitted_at, c.created_at) DESC
                LIMIT 3)";
        }
        if (isset($existingTables[$tableDoubts])) {
            $unionBranches[] = "(SELECT 'TRIAGE' AS engine, d.student_id, u.display_name, u.user_login, u.user_email,
                COALESCE(NULLIF(d.title, ''), NULLIF(d.subject_name, ''), 'Academic Doubt') AS detail_title,
                0 AS metric_val,
                0 AS metric_max,
                d.created_at AS event_ts
                FROM {$tableDoubts} d
                INNER JOIN {$wpdb->users} u ON d.student_id = u.ID
                WHERE d.created_at IS NOT NULL
                ORDER BY d.created_at DESC
                LIMIT 3)";
        }

        $signals = [];
        if (!empty($unionBranches)) {
            try {
                $unionSql = implode(' UNION ALL ', $unionBranches) . ' ORDER BY event_ts DESC LIMIT 8';
                $rawSignals = $wpdb->get_results($unionSql, ARRAY_A) ?: [];
                $nowTs = current_time('timestamp', true);
                foreach ($rawSignals as $sig) {
                    $sid = (int) ($sig['student_id'] ?? 0);
                    $sName = (string) ($sig['display_name'] ?: $sig['user_login'] ?: ('Scholar #' . $sid));
                    $sLogin = (string) ($sig['user_login'] ?? '');
                    $sEmail = (string) ($sig['user_email'] ?? '');
                    $engine = (string) ($sig['engine'] ?? 'REFOCUS');
                    $detail = trim((string) ($sig['detail_title'] ?? ''));
                    $mVal = (float) ($sig['metric_val'] ?? 0);
                    $mMax = (float) ($sig['metric_max'] ?? 0);

                    if ($engine === 'REFOCUS') {
                        $mins = max(1, (int) round($mVal / 60));
                        $eventLabel = $detail !== '' ? $detail : 'Deep-Work Focus Block';
                        $metricLabel = $mins . 'm Focus';
                    } elseif ($engine === 'RISE') {
                        $eventLabel = $detail !== '' ? $detail : 'Verified Assessment';
                        $scoreFmt = number_format($mVal, fmod($mVal, 1.0) === 0.0 ? 0 : 1);
                        $metricLabel = $mMax > 0
                            ? ($scoreFmt . '/' . number_format($mMax, 0))
                            : ($scoreFmt . ' pts');
                    } elseif ($engine === 'REINFORCE') {
                        $eventLabel = $detail !== '' ? $detail : 'Concept Checkpoint';
                        $metricLabel = (int) round($mVal) . '% Acc';
                    } else {
                        $eventLabel = $detail !== '' ? $detail : 'Academic Doubt Raised';
                        $metricLabel = 'Doubt Logged';
                    }

                    $evTs = !empty($sig['event_ts']) ? strtotime((string) $sig['event_ts'] . ' UTC') : false;
                    $timeAgo = 'Recorded';
                    if ($evTs !== false && $evTs > 0) {
                        $diff = $nowTs - $evTs;
                        if ($diff >= 0 && $diff < 7 * 86400) {
                            $timeAgo = human_time_diff($evTs, $nowTs) . ' ago';
                        } else {
                            $timeAgo = wp_date('M j', $evTs);
                        }
                    }

                    $signals[] = [
                        'engine'       => $engine,
                        'event_label'  => function_exists('mb_strimwidth') ? mb_strimwidth($eventLabel, 0, 44, '…') : substr($eventLabel, 0, 44),
                        'metric'       => $metricLabel,
                        'student_id'   => $sid,
                        'student_name' => $sName,
                        'is_fixture'   => AdminController::isFixtureIdentity($sid, $sLogin, $sEmail),
                        'time_ago'     => $timeAgo,
                    ];
                }
            } catch (\Throwable $e) {
                $signals = [];
            }
        }

        return [
            'telemetry' => [
                'neet_scholars'           => (int) ($cohort['neet_scholars'] ?? 0),
                'jee_scholars'            => (int) ($cohort['jee_scholars'] ?? 0),
                'unset_stream_scholars'   => (int) ($cohort['unset_stream_scholars'] ?? 0),
                'focus_blocks_total'      => (int) ($focusAgg['cnt'] ?? 0),
                'focus_hours_total'       => round(((float) ($focusAgg['sec'] ?? 0)) / 3600, 1),
                'active_focus_now'        => (int) ($labScalars['active_focus_now'] ?? 0),
                'lecture_sessions_total'  => (int) ($lecAgg['cnt'] ?? 0),
                'concept_hours_watched'   => round(((float) ($lecAgg['sec'] ?? 0)) / 3600, 1),
                'lectures_completed'      => (int) ($lecAgg['done'] ?? 0),
                'checkpoint_runs_total'   => (int) ($chkAgg['cnt'] ?? 0),
                'checkpoint_avg_accuracy' => round((float) ($chkAgg['avg_pct'] ?? 0), 1),
                'questions_solved_total'  => (int) ($chkAgg['solved'] ?? 0),
                'verified_tests_total'    => (int) ($labScalars['verified_tests_total'] ?? 0),
                'mock_autopsies_total'    => (int) ($labScalars['mock_autopsies_total'] ?? 0),
                'planner_states_total'    => (int) ($labScalars['planner_states_total'] ?? 0),
                'wins_vaulted_total'      => (int) ($labScalars['wins_vaulted_total'] ?? 0),
                'xp_awarded_total'        => (int) ($labScalars['xp_awarded_total'] ?? 0),
                'peak_streak_days'        => (int) ($labScalars['peak_streak_days'] ?? 0),
            ],
            'signals' => $signals,
        ];
    }

    /**
     * Format duration in minutes cleanly (`42m`, `2.4h`, `1.5d`, or `—` if null).
     */
    protected function formatDurationMinutes(?float $minutes): string
    {
        if ($minutes === null) {
            return '—';
        }
        if ($minutes < 60) {
            return max(1, (int) round($minutes)) . 'm';
        }
        if ($minutes < 1440) {
            return round($minutes / 60, 1) . 'h';
        }
        return round($minutes / 1440, 1) . 'd';
    }

    /**
     * Build honest Week-over-Week delta struct without fabricating percentages when prior = 0.
     *
     * @return array{current: int, previous: int, delta: int, pct: float|null, label: string}
     */
    protected function buildWowDelta(int $current, int $previous): array
    {
        $delta = $current - $previous;
        if ($previous <= 0) {
            return [
                'current'  => $current,
                'previous' => $previous,
                'delta'    => $delta,
                'pct'      => null,
                'label'    => $current > 0 ? ('+' . $current . ' vs 0 prior') : '0 vs 0 prior',
            ];
        }
        $pct = round(($delta / $previous) * 100, 1);
        $sign = $pct > 0 ? '+' : '';
        return [
            'current'  => $current,
            'previous' => $previous,
            'delta'    => $delta,
            'pct'      => $pct,
            'label'    => $sign . $pct . '% WoW',
        ];
    }
}
