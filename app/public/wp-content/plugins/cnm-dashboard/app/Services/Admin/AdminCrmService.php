<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Admin;

use CNM\Dashboard\App\Controllers\AdminController;
use CNM\Dashboard\Database\EntitlementRepository;

/**
 * Admin CRM & Scale Directory Service.
 *
 * Replaces in-memory `get_users()` + PHP `array_slice()` with parameterized SQL
 * filtering, counting, and `LIMIT/OFFSET` pagination; adds phone & linked-parent
 * search; powers the Student 360° dossier (timeline, notes, tags, orders, parents),
 * saved segments, and bulk CRM actions (bulk enrol, bulk tag, staged message queue).
 */
class AdminCrmService
{
    public const CANONICAL_PROGRAMS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    public const ALL_ENTITLEMENT_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm'];
    public const PHONE_META_KEYS = [
        'cnm_mobile_number',
        'cnm_mobile',
        'cnm_student_mobile',
        'phone_number',
        'phone',
        'mobile',
        'billing_phone',
    ];

    protected AdminSchemaDiscoveryService $schemaDiscovery;

    public function __construct(?AdminSchemaDiscoveryService $schemaDiscovery = null)
    {
        $this->schemaDiscovery = $schemaDiscovery ?? new AdminSchemaDiscoveryService();
    }

    /**
     * Query paginated students via parameterized SQL and hydrate ONLY the current page's IDs.
     *
     * @param \wpdb                $wpdb
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function queryPaginatedStudents(\wpdb $wpdb, array $params): array
    {
        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb);
        $nowUtc = current_time('mysql', 1);
        $nowUtcTs = strtotime($nowUtc . ' UTC') ?: time();

        $search = trim((string) ($params['search'] ?? ''));
        $program = (string) ($params['program'] ?? 'all');
        $exam = (string) ($params['exam'] ?? 'all');
        $status = (string) ($params['status'] ?? 'all');
        $segment = (string) ($params['segment'] ?? '');
        $tag = sanitize_key((string) ($params['tag'] ?? ''));
        $showFixtures = !empty($params['show_fixtures']);
        $triageOnly = !empty($params['triage']);
        $inspectStudent = max(0, (int) ($params['inspect_student'] ?? 0));
        $updatedStudent = max(0, (int) ($params['updated_student'] ?? 0));
        $hasExplicitPage = !empty($params['has_explicit_page']);
        $page = max(1, (int) ($params['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($params['per_page'] ?? 12)));

        $filterSpec = [
            'search'   => $search,
            'program'  => $program,
            'exam'     => $exam,
            'status'   => $status,
            'segment'  => $segment,
            'tag'      => $tag,
            'triage'   => $triageOnly,
        ];

        $autoFixtureFallback = false;
        $includeFixtures = $showFixtures;
        $focusStudentId = $inspectStudent > 0 ? $inspectStudent : $updatedStudent;

        $whereBundle = $this->buildStudentWhereSql($wpdb, $existingTables, $filterSpec, $includeFixtures, $nowUtc, $nowUtcTs);

        // Fast-path for page 1 without deep-linked focus: fetch perPage+1 first to avoid COUNT(*) when result <= perPage
        $pageUserRows = null;
        $totalStudents = null;
        if ($page === 1 && $focusStudentId <= 0) {
            $probeRows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name, u.user_registered
                 {$whereBundle['from']}
                 {$whereBundle['where']}
                 ORDER BY u.ID DESC
                 LIMIT %d",
                $perPage + 1
            )) ?: [];

            if (count($probeRows) === 0 && !$includeFixtures && $search !== '') {
                $allWhereBundle = $this->buildStudentWhereSql($wpdb, $existingTables, $filterSpec, true, $nowUtc, $nowUtcTs);
                $allProbe = $wpdb->get_results($wpdb->prepare(
                    "SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name, u.user_registered
                     {$allWhereBundle['from']}
                     {$allWhereBundle['where']}
                     ORDER BY u.ID DESC
                     LIMIT %d",
                    $perPage + 1
                )) ?: [];
                if (!empty($allProbe)) {
                    $whereBundle = $allWhereBundle;
                    $probeRows = $allProbe;
                    $autoFixtureFallback = true;
                    $includeFixtures = true;
                }
            }

            if (count($probeRows) <= $perPage) {
                $pageUserRows = $probeRows;
                $totalStudents = count($probeRows);
            } else {
                $pageUserRows = array_slice($probeRows, 0, $perPage);
            }
        }

        if ($totalStudents === null) {
            $totalStudents = (int) $wpdb->get_var(
                "SELECT COUNT(*) {$whereBundle['from']} {$whereBundle['where']}"
            );

            if (!$includeFixtures && $totalStudents === 0 && $search !== '') {
                $allWhereBundle = $this->buildStudentWhereSql($wpdb, $existingTables, $filterSpec, true, $nowUtc, $nowUtcTs);
                $allCount = (int) $wpdb->get_var("SELECT COUNT(*) {$allWhereBundle['from']} {$allWhereBundle['where']}");
                if ($allCount > 0) {
                    $whereBundle = $allWhereBundle;
                    $totalStudents = $allCount;
                    $autoFixtureFallback = true;
                    $includeFixtures = true;
                    $pageUserRows = null;
                }
            }
        }

        // Deep-linked ?inspect_student=ID or ?updated_student=ID: jump to page or auto-fallback if fixture
        if ($focusStudentId > 0) {
            $focusInCurrent = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) {$whereBundle['from']} {$whereBundle['where']} AND u.ID = %d",
                $focusStudentId
            )) > 0;

            if (!$focusInCurrent && !$includeFixtures) {
                $allWhereBundle = $this->buildStudentWhereSql($wpdb, $existingTables, $filterSpec, true, $nowUtc, $nowUtcTs);
                $focusInAll = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) {$allWhereBundle['from']} {$allWhereBundle['where']} AND u.ID = %d",
                    $focusStudentId
                )) > 0;
                if ($focusInAll) {
                    $whereBundle = $allWhereBundle;
                    $totalStudents = (int) $wpdb->get_var("SELECT COUNT(*) {$whereBundle['from']} {$whereBundle['where']}");
                    $autoFixtureFallback = true;
                    $focusInCurrent = true;
                }
            }

            if ($focusInCurrent && !$hasExplicitPage) {
                $rowsAhead = (int) $wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) {$whereBundle['from']} {$whereBundle['where']} AND u.ID > %d",
                    $focusStudentId
                ));
                $page = (int) floor($rowsAhead / $perPage) + 1;
            }
            $pageUserRows = null;
        }

        $totalPages = max(1, (int) ceil($totalStudents / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
            $pageUserRows = null;
        }
        $offset = ($page - 1) * $perPage;

        if ($pageUserRows === null) {
            $pageUserRows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name, u.user_registered
                 {$whereBundle['from']}
                 {$whereBundle['where']}
                 ORDER BY u.ID DESC
                 LIMIT %d OFFSET %d",
                $perPage,
                $offset
            )) ?: [];
        }

        $pageStudentIds = array_values(array_unique(array_map(
            static fn($row): int => (int) ($row->ID ?? 0),
            $pageUserRows
        )));
        $pageStudentIds = array_values(array_filter($pageStudentIds, static fn(int $id): bool => $id > 0));

        if (!empty($pageStudentIds)) {
            update_meta_cache('user', $pageStudentIds);
        }

        $hydrated = $this->hydrateStudentPageRows($wpdb, $existingTables, $pageUserRows, $pageStudentIds, $nowUtc, $nowUtcTs);

        return [
            'students'              => $hydrated['students'],
            'studentRows'           => $hydrated['studentRows'],
            'totalStudents'         => $totalStudents,
            'totalPages'            => $totalPages,
            'page'                  => $page,
            'perPage'               => $perPage,
            'autoFixtureFallback'   => $autoFixtureFallback,
            'mappings'              => $this->fetchSponsorMappings($wpdb, $existingTables, 200),
            'savedSegments'         => $this->listSavedSegments($wpdb, $existingTables),
            'availableTags'         => $this->listTopTags($wpdb, $existingTables),
        ];
    }

    /**
     * Build parameterized FROM + WHERE clauses for SQL student search & segment filtering.
     *
     * @param \wpdb                $wpdb
     * @param array<string, bool>  $existingTables
     * @param array<string, mixed> $filters
     * @param bool                 $includeFixtures
     * @param string               $nowUtc
     * @param int                  $nowUtcTs
     * @return array{from: string, where: string}
     */
    protected function buildStudentWhereSql(
        \wpdb $wpdb,
        array $existingTables,
        array $filters,
        bool $includeFixtures,
        string $nowUtc,
        int $nowUtcTs
    ): array {
        $capKey = $wpdb->prefix . 'capabilities';
        $from = "FROM {$wpdb->users} u
                 INNER JOIN {$wpdb->usermeta} um_cap
                    ON um_cap.user_id = u.ID
                   AND um_cap.meta_key = " . $wpdb->prepare('%s', $capKey) . "
                   AND um_cap.meta_value LIKE " . $wpdb->prepare('%s', '%"student"%');

        $clauses = ['1=1'];

        if (!$includeFixtures) {
            $isFixExpr = AdminOverviewService::buildFixtureSqlCondition($wpdb, 'u');
            $clauses[] = "NOT {$isFixExpr}";
        }

        // Status filter
        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $clauses[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->usermeta} um_dis WHERE um_dis.user_id = u.ID AND um_dis.meta_key = 'cnm_account_disabled' AND um_dis.meta_value = '1')";
        } elseif ($status === 'disabled') {
            $clauses[] = "EXISTS (SELECT 1 FROM {$wpdb->usermeta} um_dis WHERE um_dis.user_id = u.ID AND um_dis.meta_key = 'cnm_account_disabled' AND um_dis.meta_value = '1')";
        }

        // Exam stream filter
        $exam = (string) ($filters['exam'] ?? 'all');
        if ($exam === 'JEE' || $exam === 'NEET') {
            $examLike = '%' . $wpdb->esc_like(strtolower($exam)) . '%';
            $clauses[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$wpdb->usermeta} um_ex
                         WHERE um_ex.user_id = u.ID
                           AND um_ex.meta_key IN ('cnm_dream_target', 'cnm_target_exam', 'target_exam')
                           AND LOWER(um_ex.meta_value) LIKE %s)",
                $examLike
            );
        }

        // Program entitlement filter
        $program = (string) ($filters['program'] ?? 'all');
        $tableEnt = $wpdb->prefix . 'cnm_entitlements';
        if ($program !== 'all' && isset($existingTables[$tableEnt])) {
            if ($program === 'unentitled') {
                $clauses[] = $wpdb->prepare(
                    "NOT EXISTS (SELECT 1 FROM {$tableEnt} e
                                 WHERE e.student_id = u.ID
                                   AND e.status = 'active'
                                   AND e.starts_at <= %s
                                   AND (e.is_unlimited = 1 OR (e.expires_at IS NOT NULL AND e.expires_at >= %s)))",
                    $nowUtc,
                    $nowUtc
                );
            } elseif (in_array($program, self::ALL_ENTITLEMENT_KEYS, true)) {
                $clauses[] = $wpdb->prepare(
                    "EXISTS (SELECT 1 FROM {$tableEnt} e
                             WHERE e.student_id = u.ID
                               AND e.product_code IN (%s, 'full_cnm')
                               AND e.status = 'active'
                               AND e.starts_at <= %s
                               AND (e.is_unlimited = 1 OR (e.expires_at IS NOT NULL AND e.expires_at >= %s)))",
                    $program,
                    $nowUtc,
                    $nowUtc
                );
            }
        }

        // Triage open doubts filter
        $tableDoubts = $wpdb->prefix . 'cnm_doubts';
        if (!empty($filters['triage']) && isset($existingTables[$tableDoubts])) {
            $clauses[] = "EXISTS (SELECT 1 FROM {$tableDoubts} d WHERE d.student_id = u.ID AND d.status IN ('open', 'pending', 'reopened'))";
        }

        // Operational Segment filter (expiring_7d, expiring_30d, at_risk_7d)
        $segment = (string) ($filters['segment'] ?? '');
        if (($segment === 'expiring_7d' || $segment === 'expiring_30d') && isset($existingTables[$tableEnt])) {
            $days = $segment === 'expiring_7d' ? 7 : 30;
            $expCeiling = gmdate('Y-m-d H:i:s', $nowUtcTs + ($days * 86400));
            $clauses[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$tableEnt} e_exp
                         WHERE e_exp.student_id = u.ID
                           AND e_exp.status = 'active'
                           AND e_exp.is_unlimited = 0
                           AND e_exp.expires_at IS NOT NULL
                           AND e_exp.expires_at >= %s
                           AND e_exp.expires_at <= %s)",
                $nowUtc,
                $expCeiling
            );
        } elseif ($segment === 'at_risk_7d' && isset($existingTables[$tableEnt])) {
            $cutoff7dUtc = gmdate('Y-m-d H:i:s', $nowUtcTs - (7 * 86400));
            $cutoffDate = substr($cutoff7dUtc, 0, 10);
            $clauses[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$tableEnt} e_act
                         WHERE e_act.student_id = u.ID
                           AND e_act.status = 'active'
                           AND e_act.starts_at <= %s
                           AND (e_act.is_unlimited = 1 OR (e_act.expires_at IS NOT NULL AND e_act.expires_at >= %s)))",
                $nowUtc,
                $nowUtc
            );
            $clauses[] = "NOT EXISTS (SELECT 1 FROM {$wpdb->usermeta} um_dis2 WHERE um_dis2.user_id = u.ID AND um_dis2.meta_key = 'cnm_account_disabled' AND um_dis2.meta_value = '1')";
            if (isset($existingTables[$wpdb->prefix . 'cnm_streaks'])) {
                $clauses[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_streaks s WHERE s.student_id = u.ID AND s.last_active_date >= %s)", $cutoffDate);
            }
            if (isset($existingTables[$wpdb->prefix . 'cnm_focus_sessions'])) {
                $clauses[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_focus_sessions f WHERE f.student_id = u.ID AND f.completed_at >= %s)", $cutoff7dUtc);
            }
            if (isset($existingTables[$wpdb->prefix . 'cnm_lecture_progress'])) {
                $clauses[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_lecture_progress lp WHERE lp.student_id = u.ID AND lp.last_played_at >= %s)", $cutoff7dUtc);
            }
            if (isset($existingTables[$wpdb->prefix . 'cnm_checkpoint_attempts'])) {
                $clauses[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_checkpoint_attempts ca WHERE ca.student_id = u.ID AND ca.updated_at >= %s)", $cutoff7dUtc);
            }
            if (isset($existingTables[$wpdb->prefix . 'cnm_test_scores'])) {
                $clauses[] = $wpdb->prepare("NOT EXISTS (SELECT 1 FROM {$wpdb->prefix}cnm_test_scores ts WHERE ts.student_id = u.ID AND ts.submitted_at >= %s)", $cutoff7dUtc);
            }
        }

        // CRM Tag filter
        $tag = sanitize_key((string) ($filters['tag'] ?? ''));
        $tableTags = $wpdb->prefix . 'cnm_student_crm_tags';
        if ($tag !== '' && isset($existingTables[$tableTags])) {
            $clauses[] = $wpdb->prepare(
                "EXISTS (SELECT 1 FROM {$tableTags} t WHERE t.student_id = u.ID AND t.tag_slug = %s)",
                $tag
            );
        }

        // Search filter: ID, display_name, login, nicename, email, pre-resolved phone & linked-parent IDs
        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $searchParts = [];
            if (preg_match('/^#?(\d+)$/', $search, $idMatch)) {
                $exactId = (int) $idMatch[1];
                if ($exactId > 0) {
                    $searchParts[] = $wpdb->prepare('u.ID = %d', $exactId);
                }
            }

            $likeQ = '%' . $wpdb->esc_like($search) . '%';
            $searchParts[] = $wpdb->prepare('u.display_name LIKE %s', $likeQ);
            $searchParts[] = $wpdb->prepare('u.user_login LIKE %s', $likeQ);
            $searchParts[] = $wpdb->prepare('u.user_nicename LIKE %s', $likeQ);
            $searchParts[] = $wpdb->prepare('u.user_email LIKE %s', $likeQ);

            // Pre-resolve phone & linked-parent matching student IDs once (avoids correlated subqueries across 10k+ users)
            $extraStudentIds = [];
            $phonePlaceholders = implode(',', array_fill(0, count(self::PHONE_META_KEYS), '%s'));
            $digitsOnly = preg_replace('/\D+/', '', $search) ?? '';

            if (strlen($digitsOnly) >= 4) {
                $phoneLikes = array_unique([$likeQ, '%' . $wpdb->esc_like($digitsOnly) . '%']);
                foreach ($phoneLikes as $pLike) {
                    $metaArgs = array_merge(self::PHONE_META_KEYS, [$pLike]);
                    $phIds = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ({$phonePlaceholders}) AND meta_value LIKE %s LIMIT 200",
                        $metaArgs
                    )) ?: [];
                    foreach ($phIds as $pid) {
                        $extraStudentIds[] = (int) $pid;
                    }
                    if (isset($existingTables[$wpdb->prefix . 'cnm_identities'])) {
                        $tIden = $wpdb->prefix . 'cnm_identities';
                        $idnIds = $wpdb->get_col($wpdb->prepare(
                            "SELECT DISTINCT wp_user_id FROM {$tIden} WHERE wp_user_id > 0 AND (phone LIKE %s OR secondary_phone LIKE %s) LIMIT 200",
                            $pLike,
                            $pLike
                        )) ?: [];
                        foreach ($idnIds as $iid) {
                            $extraStudentIds[] = (int) $iid;
                        }
                    }
                }
            }

            $tableMap = $wpdb->prefix . 'cnm_parent_student_mappings';
            if (isset($existingTables[$tableMap])) {
                $pIds = $wpdb->get_col($wpdb->prepare(
                    "SELECT DISTINCT psm.student_id
                     FROM {$tableMap} psm
                     INNER JOIN {$wpdb->users} up ON up.ID = psm.parent_id
                     WHERE up.display_name LIKE %s OR up.user_login LIKE %s OR up.user_email LIKE %s
                     LIMIT 200",
                    $likeQ,
                    $likeQ,
                    $likeQ
                )) ?: [];
                foreach ($pIds as $sid) {
                    $extraStudentIds[] = (int) $sid;
                }
                if (strlen($digitsOnly) >= 4) {
                    $parentPhoneArgs = array_merge(self::PHONE_META_KEYS, [$likeQ]);
                    $ppIds = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT psm2.student_id
                         FROM {$tableMap} psm2
                         INNER JOIN {$wpdb->usermeta} uph ON uph.user_id = psm2.parent_id
                         WHERE uph.meta_key IN ({$phonePlaceholders}) AND uph.meta_value LIKE %s
                         LIMIT 200",
                        $parentPhoneArgs
                    )) ?: [];
                    foreach ($ppIds as $sid) {
                        $extraStudentIds[] = (int) $sid;
                    }
                }
            }

            $extraStudentIds = array_values(array_unique(array_filter($extraStudentIds, static fn(int $id): bool => $id > 0)));
            if (!empty($extraStudentIds)) {
                $searchParts[] = 'u.ID IN (' . implode(',', $extraStudentIds) . ')';
            }

            $clauses[] = '(' . implode(' OR ', $searchParts) . ')';
        }

        return [
            'from'  => $from,
            'where' => 'WHERE ' . implode(' AND ', $clauses),
        ];
    }

    /**
     * SQL-backed omnibar student search (LIMIT 8, zero `get_users()` load-all).
     *
     * @param \wpdb  $wpdb
     * @param string $q
     * @param int    $limit
     * @return array<int, array<string, mixed>>
     */
    public function omnibarSearchStudents(\wpdb $wpdb, string $q, int $limit = 8): array
    {
        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb);
        $nowUtc = current_time('mysql', 1);
        $nowUtcTs = strtotime($nowUtc . ' UTC') ?: time();
        $isFixExpr = AdminOverviewService::buildFixtureSqlCondition($wpdb, 'u');

        $selectedRows = [];
        if ($q === '') {
            $wb = $this->buildStudentWhereSql($wpdb, $existingTables, ['status' => 'active'], false, $nowUtc, $nowUtcTs);
            $selectedRows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name, u.user_registered
                 {$wb['from']} {$wb['where']}
                 ORDER BY u.ID DESC
                 LIMIT %d",
                min($limit, 6)
            )) ?: [];
        } else {
            $wb = $this->buildStudentWhereSql($wpdb, $existingTables, ['search' => $q], true, $nowUtc, $nowUtcTs);
            $exactId = 0;
            if (preg_match('/^#?(\d+)$/', $q, $m)) {
                $exactId = (int) $m[1];
            }
            $selectedRows = $wpdb->get_results($wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_nicename, u.user_email, u.display_name, u.user_registered
                 {$wb['from']} {$wb['where']}
                 ORDER BY ({$isFixExpr}) ASC, CASE WHEN u.ID = %d THEN 0 ELSE 1 END, u.ID DESC
                 LIMIT %d",
                $exactId,
                $limit
            )) ?: [];
        }

        $ids = array_values(array_filter(array_map(static fn($r): int => (int) ($r->ID ?? 0), $selectedRows)));
        if (!empty($ids)) {
            update_meta_cache('user', $ids);
        }

        $entRowsByStudent = $this->batchLoadEntitlementRows($wpdb, $existingTables, $ids);
        $payload = [];
        foreach ($selectedRows as $uRow) {
            $uid = (int) $uRow->ID;
            $academicMeta = AdminController::resolveStudentAcademicMetaForUser($uid);
            $entSummary = AdminController::buildEntitlementSummaryForStudent(
                $uid,
                $entRowsByStudent[$uid] ?? [],
                $nowUtc,
                $nowUtcTs
            );
            $activePrograms = [];
            foreach (self::CANONICAL_PROGRAMS as $progCode) {
                if (!empty($entSummary['entitlements'][$progCode]['active'])) {
                    $activePrograms[] = strtoupper($progCode);
                }
            }
            $payload[] = [
                'id'              => $uid,
                'name'            => (string) ($uRow->display_name !== '' ? $uRow->display_name : $uRow->user_login),
                'login'           => (string) $uRow->user_login,
                'email'           => (string) $uRow->user_email,
                'phone'           => $this->resolveUserPhone($uid),
                'exam_label'      => $academicMeta['exam_label'],
                'class_label'     => $academicMeta['class_label'],
                'is_fixture'      => AdminController::isFixtureIdentity($uid, (string) $uRow->user_login, (string) $uRow->user_email),
                'is_disabled'     => ((int) get_user_meta($uid, 'cnm_account_disabled', true) === 1),
                'active_programs' => $activePrograms,
                'inspect_url'     => home_url('/admin?search=' . rawurlencode('#' . $uid) . '&inspect_student=' . $uid),
            ];
        }

        return $payload;
    }

    /**
     * Hydrate full view-models ONLY for the current page's student IDs (<= perPage).
     *
     * @param \wpdb               $wpdb
     * @param array<string, bool> $existingTables
     * @param array<int, object>  $pageUserRows
     * @param array<int, int>     $pageStudentIds
     * @param string              $nowUtc
     * @param int                 $nowUtcTs
     * @return array{students: array<int, \WP_User>, studentRows: array<int, array<string, mixed>>}
     */
    protected function hydrateStudentPageRows(
        \wpdb $wpdb,
        array $existingTables,
        array $pageUserRows,
        array $pageStudentIds,
        string $nowUtc,
        int $nowUtcTs
    ): array {
        $entRowsByStudent = $this->batchLoadEntitlementRows($wpdb, $existingTables, $pageStudentIds);
        $doubtsPulse = [];
        $ordersPulse = [];
        $parentsPulse = [];
        $focusPulse = [];
        $streakPulse = [];
        $lecturePulse = [];
        $checkpointPulse = [];
        $testPulse = [];
        $xpPulse = [];
        $tagsByStudent = [];
        $notesCountByStudent = [];

        if (!empty($pageStudentIds)) {
            $ph = implode(',', array_fill(0, count($pageStudentIds), '%d'));

            if (isset($existingTables[$wpdb->prefix . 'cnm_doubts'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS total_doubts,
                            SUM(CASE WHEN status IN ('open', 'pending', 'reopened') THEN 1 ELSE 0 END) AS open_doubts
                     FROM {$wpdb->prefix}cnm_doubts WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $doubtsPulse[(int) $r->student_id] = [
                        'open_doubts'  => (int) ($r->open_doubts ?? 0),
                        'total_doubts' => (int) ($r->total_doubts ?? 0),
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_orders'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS orders_count,
                            SUM(CASE WHEN payment_status IN ('paid', 'captured', 'completed') OR admission_status IN ('admitted', 'completed') THEN 1 ELSE 0 END) AS paid_orders
                     FROM {$wpdb->prefix}cnm_orders WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $ordersPulse[(int) $r->student_id] = [
                        'orders_count' => (int) ($r->orders_count ?? 0),
                        'paid_orders'  => (int) ($r->paid_orders ?? 0),
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_parent_student_mappings'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT m.student_id, m.parent_id, m.relationship_type,
                            u_p.display_name AS parent_name, u_p.user_login AS parent_login, u_p.user_email AS parent_email
                     FROM {$wpdb->prefix}cnm_parent_student_mappings m
                     JOIN {$wpdb->users} u_p ON m.parent_id = u_p.ID
                     WHERE m.student_id IN ({$ph})
                     ORDER BY m.created_at DESC",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $pid = (int) ($r->parent_id ?? 0);
                    $pLogin = (string) ($r->parent_login ?? '');
                    $pEmail = (string) ($r->parent_email ?? '');
                    $relRaw = trim((string) ($r->relationship_type ?? ''));
                    $parentsPulse[(int) $r->student_id][] = [
                        'parent_id'          => $pid,
                        'parent_name'        => (string) ($r->parent_name ?: $pLogin ?: ('Parent #' . $pid)),
                        'parent_email'       => $pEmail,
                        'parent_phone'       => $this->resolveUserPhone($pid),
                        'relationship_label' => ucfirst($relRaw !== '' ? $relRaw : 'Parent'),
                        'is_fixture'         => AdminController::isFixtureIdentity($pid, $pLogin, $pEmail),
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_focus_sessions'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS focus_sessions,
                            COALESCE(SUM(GREATEST(confirmed_duration_seconds, duration_seconds)), 0) AS focus_sec,
                            MAX(completed_at) AS last_focus_at
                     FROM {$wpdb->prefix}cnm_focus_sessions WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $focusPulse[(int) $r->student_id] = [
                        'focus_sessions' => (int) ($r->focus_sessions ?? 0),
                        'focus_minutes'  => (int) round(((int) ($r->focus_sec ?? 0)) / 60),
                        'last_focus_at'  => !empty($r->last_focus_at) ? (string) $r->last_focus_at : null,
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_streaks'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, current_streak, last_active_date FROM {$wpdb->prefix}cnm_streaks WHERE student_id IN ({$ph})",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $streakPulse[(int) $r->student_id] = [
                        'current_streak'   => (int) ($r->current_streak ?? 0),
                        'last_active_date' => !empty($r->last_active_date) ? (string) $r->last_active_date : '',
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_lecture_progress'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS lectures_touched,
                            SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) AS lectures_done,
                            COALESCE(SUM(watched_seconds), 0) AS watched_sec
                     FROM {$wpdb->prefix}cnm_lecture_progress WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $lecturePulse[(int) $r->student_id] = [
                        'lectures_touched' => (int) ($r->lectures_touched ?? 0),
                        'lectures_done'    => (int) ($r->lectures_done ?? 0),
                        'watched_minutes'  => (int) round(((float) ($r->watched_sec ?? 0)) / 60),
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_checkpoint_attempts'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS checkpoints_run,
                            AVG(CASE WHEN status = 'completed' THEN score_percentage ELSE NULL END) AS avg_chk_pct
                     FROM {$wpdb->prefix}cnm_checkpoint_attempts WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $checkpointPulse[(int) $r->student_id] = [
                        'checkpoints_run' => (int) ($r->checkpoints_run ?? 0),
                        'avg_chk_pct'     => $r->avg_chk_pct !== null ? round((float) $r->avg_chk_pct, 1) : null,
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_test_scores'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS tests_count, MAX(score_obtained) AS best_score, MAX(max_marks) AS best_max
                     FROM {$wpdb->prefix}cnm_test_scores WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $testPulse[(int) $r->student_id] = [
                        'tests_count' => (int) ($r->tests_count ?? 0),
                        'best_score'  => $r->best_score !== null ? round((float) $r->best_score, 1) : null,
                        'best_max'    => $r->best_max !== null ? round((float) $r->best_max, 0) : null,
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_xp_transactions'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COALESCE(SUM(CASE WHEN is_reversed = 0 THEN xp_amount ELSE 0 END), 0) AS total_xp
                     FROM {$wpdb->prefix}cnm_xp_transactions WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $xpPulse[(int) $r->student_id] = (int) ($r->total_xp ?? 0);
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_student_crm_tags'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, tag_slug, tag_label FROM {$wpdb->prefix}cnm_student_crm_tags WHERE student_id IN ({$ph}) ORDER BY created_at ASC",
                    $pageStudentIds
                ), ARRAY_A) ?: [];
                foreach ($rows as $r) {
                    $tagsByStudent[(int) $r['student_id']][] = [
                        'slug'  => (string) $r['tag_slug'],
                        'label' => (string) $r['tag_label'],
                    ];
                }
            }

            if (isset($existingTables[$wpdb->prefix . 'cnm_student_crm_notes'])) {
                $rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT student_id, COUNT(*) AS cnt FROM {$wpdb->prefix}cnm_student_crm_notes WHERE student_id IN ({$ph}) GROUP BY student_id",
                    $pageStudentIds
                )) ?: [];
                foreach ($rows as $r) {
                    $notesCountByStudent[(int) $r->student_id] = (int) ($r->cnt ?? 0);
                }
            }
        }

        $students = [];
        $studentRows = [];
        foreach ($pageUserRows as $uRow) {
            $sid = (int) $uRow->ID;
            $uObj = new \WP_User($sid);
            $students[] = $uObj;

            $academicMeta = AdminController::resolveStudentAcademicMetaForUser($sid);
            $entSummary = AdminController::buildEntitlementSummaryForStudent(
                $sid,
                $entRowsByStudent[$sid] ?? [],
                $nowUtc,
                $nowUtcTs
            );

            $dPulse = $doubtsPulse[$sid] ?? ['open_doubts' => 0, 'total_doubts' => 0];
            $oPulse = $ordersPulse[$sid] ?? ['orders_count' => 0, 'paid_orders' => 0];
            $pPulse = $parentsPulse[$sid] ?? [];
            $fPulse = $focusPulse[$sid] ?? ['focus_sessions' => 0, 'focus_minutes' => 0, 'last_focus_at' => null];
            $sPulse = $streakPulse[$sid] ?? ['current_streak' => 0, 'last_active_date' => ''];
            $lPulse = $lecturePulse[$sid] ?? ['lectures_touched' => 0, 'lectures_done' => 0, 'watched_minutes' => 0];
            $cPulse = $checkpointPulse[$sid] ?? ['checkpoints_run' => 0, 'avg_chk_pct' => null];
            $tPulse = $testPulse[$sid] ?? ['tests_count' => 0, 'best_score' => null, 'best_max' => null];
            $totalXp = $xpPulse[$sid] ?? 0;

            $hasCognitiveFlow = (
                $fPulse['focus_sessions'] > 0
                || $lPulse['lectures_touched'] > 0
                || $cPulse['checkpoints_run'] > 0
                || $tPulse['tests_count'] > 0
                || $sPulse['current_streak'] > 0
            );
            $isDisabled = ((int) get_user_meta($sid, 'cnm_account_disabled', true) === 1);
            if ($dPulse['open_doubts'] > 0) {
                $calibrationState = 'TRIAGE_ALERT';
            } elseif ($hasCognitiveFlow) {
                $calibrationState = 'ACTIVE_FLOW';
            } elseif ((int) $entSummary['active_program_count'] > 0 && !$isDisabled) {
                $calibrationState = 'CALIBRATING';
            } else {
                $calibrationState = 'STANDBY';
            }

            $regRaw = (string) ($uRow->user_registered ?? '');
            $regTs = ($regRaw !== '' && $regRaw !== '0000-00-00 00:00:00') ? strtotime($regRaw) : false;

            $studentRows[] = [
                'id'                   => $sid,
                'user'                 => $uObj,
                'display_name'         => (string) $uRow->display_name,
                'user_login'           => (string) $uRow->user_login,
                'user_email'           => (string) $uRow->user_email,
                'phone'                => $this->resolveUserPhone($sid),
                'class_label'          => $academicMeta['class_label'],
                'exam_label'           => $academicMeta['exam_label'],
                'exam_stream'          => $academicMeta['exam_stream'],
                'is_disabled'          => $isDisabled,
                'is_fixture'           => AdminController::isFixtureIdentity($sid, (string) $uRow->user_login, (string) $uRow->user_email),
                'active_program_count' => $entSummary['active_program_count'],
                'entitlements'         => $entSummary['entitlements'],
                'crm_tags'             => $tagsByStudent[$sid] ?? [],
                'crm_notes_count'      => $notesCountByStudent[$sid] ?? 0,
                'pulse'                => [
                    'open_doubts'       => (int) $dPulse['open_doubts'],
                    'total_doubts'      => (int) $dPulse['total_doubts'],
                    'orders_count'      => (int) $oPulse['orders_count'],
                    'total_orders'      => (int) $oPulse['orders_count'],
                    'paid_orders'       => (int) $oPulse['paid_orders'],
                    'parents_count'     => count($pPulse),
                    'parents'           => $pPulse,
                    'registered_at'     => $regTs !== false ? wp_date('M j, Y', $regTs) : '—',
                    'focus_sessions'    => (int) $fPulse['focus_sessions'],
                    'focus_minutes'     => (int) $fPulse['focus_minutes'],
                    'current_streak'    => (int) $sPulse['current_streak'],
                    'last_active_date'  => (string) $sPulse['last_active_date'],
                    'lectures_touched'  => (int) $lPulse['lectures_touched'],
                    'lectures_done'     => (int) $lPulse['lectures_done'],
                    'watched_minutes'   => (int) $lPulse['watched_minutes'],
                    'checkpoints_run'   => (int) $cPulse['checkpoints_run'],
                    'avg_chk_pct'       => $cPulse['avg_chk_pct'],
                    'tests_count'       => (int) $tPulse['tests_count'],
                    'best_score'        => $tPulse['best_score'],
                    'best_max'          => $tPulse['best_max'],
                    'total_xp'          => (int) $totalXp,
                    'calibration_state' => $calibrationState,
                ],
            ];
        }

        return [
            'students'    => $students,
            'studentRows' => $studentRows,
        ];
    }

    /**
     * Load Student 360° rich dossier (timeline, staff notes, tags, linked parents, orders, entitlements).
     *
     * @param \wpdb $wpdb
     * @param int   $studentId
     * @return array<string, mixed>|null
     */
    public function getStudent360Dossier(\wpdb $wpdb, int $studentId): ?array
    {
        if ($studentId <= 0) {
            return null;
        }
        $user = get_userdata($studentId);
        if (!$user) {
            return null;
        }

        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb);
        $nowUtc = current_time('mysql', 1);
        $nowUtcTs = strtotime($nowUtc . ' UTC') ?: time();

        // 1. Notes
        $notes = [];
        $tNotes = $wpdb->prefix . 'cnm_student_crm_notes';
        if (isset($existingTables[$tNotes])) {
            $notes = $wpdb->get_results($wpdb->prepare(
                "SELECT id, student_id, author_id, author_name, note_text, category, is_pinned, created_at
                 FROM {$tNotes} WHERE student_id = %d ORDER BY is_pinned DESC, id DESC LIMIT 30",
                $studentId
            ), ARRAY_A) ?: [];
        }

        // 2. Tags
        $tags = [];
        $tTags = $wpdb->prefix . 'cnm_student_crm_tags';
        if (isset($existingTables[$tTags])) {
            $tags = $wpdb->get_results($wpdb->prepare(
                "SELECT tag_slug AS slug, tag_label AS label, created_at
                 FROM {$tTags} WHERE student_id = %d ORDER BY created_at ASC",
                $studentId
            ), ARRAY_A) ?: [];
        }

        // 3. Orders
        $orders = [];
        $tOrders = $wpdb->prefix . 'cnm_orders';
        if (isset($existingTables[$tOrders])) {
            $rawOrders = $wpdb->get_results($wpdb->prepare(
                "SELECT id, order_number, offer_code, product_code, amount, currency, gateway_provider, payment_status, admission_status, created_at
                 FROM {$tOrders} WHERE student_id = %d ORDER BY id DESC LIMIT 15",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rawOrders as $o) {
                $orders[] = [
                    'id'               => (int) $o['id'],
                    'order_number'     => (string) $o['order_number'],
                    'product_code'     => strtoupper((string) $o['product_code']),
                    'amount_paise'     => (int) $o['amount'],
                    'amount_inr'       => round(((int) $o['amount']) / 100, 2),
                    'payment_status'   => (string) $o['payment_status'],
                    'admission_status' => (string) $o['admission_status'],
                    'gateway_provider' => (string) $o['gateway_provider'],
                    'created_at'       => (string) $o['created_at'],
                ];
            }
        }

        // 4. Entitlements
        $entitlements = [];
        $tEnt = $wpdb->prefix . 'cnm_entitlements';
        if (isset($existingTables[$tEnt])) {
            $entitlements = $wpdb->get_results($wpdb->prepare(
                "SELECT id, product_code, status, starts_at, expires_at, is_unlimited, source, notes, created_at
                 FROM {$tEnt} WHERE student_id = %d ORDER BY id DESC LIMIT 25",
                $studentId
            ), ARRAY_A) ?: [];
        }

        // 5. Linked Parents
        $parents = [];
        $tMap = $wpdb->prefix . 'cnm_parent_student_mappings';
        if (isset($existingTables[$tMap])) {
            $rawParents = $wpdb->get_results($wpdb->prepare(
                "SELECT m.parent_id, m.relationship_type, m.created_at, u_p.display_name, u_p.user_login, u_p.user_email
                 FROM {$tMap} m
                 INNER JOIN {$wpdb->users} u_p ON u_p.ID = m.parent_id
                 WHERE m.student_id = %d ORDER BY m.created_at DESC",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rawParents as $pr) {
                $pid = (int) $pr['parent_id'];
                $parents[] = [
                    'parent_id'    => $pid,
                    'name'         => (string) ($pr['display_name'] ?: $pr['user_login']),
                    'email'        => (string) ($pr['user_email'] ?? ''),
                    'phone'        => $this->resolveUserPhone($pid),
                    'relationship' => ucfirst((string) ($pr['relationship_type'] ?: 'Parent')),
                    'linked_at'    => (string) ($pr['created_at'] ?? ''),
                ];
            }
        }

        // 6. Activity Timeline (merged & sorted newest-first, max 20)
        $timeline = $this->buildStudentTimeline($wpdb, $existingTables, $studentId, $nowUtcTs);

        // 7. Staff Tasks
        $tasks = [];
        $tTasks = $wpdb->prefix . 'cnm_staff_tasks';
        if (isset($existingTables[$tTasks])) {
            $tasks = $wpdb->get_results($wpdb->prepare(
                "SELECT id, task_type, status, due_date, notes, created_at
                 FROM {$tTasks} WHERE student_id = %d ORDER BY id DESC LIMIT 10",
                $studentId
            ), ARRAY_A) ?: [];
        }

        return [
            'student' => [
                'id'           => $studentId,
                'display_name' => (string) $user->display_name,
                'user_login'   => (string) $user->user_login,
                'user_email'   => (string) $user->user_email,
                'phone'        => $this->resolveUserPhone($studentId),
            ],
            'notes'        => $notes,
            'tags'         => $tags,
            'orders'       => $orders,
            'entitlements' => $entitlements,
            'parents'      => $parents,
            'tasks'        => $tasks,
            'timeline'     => $timeline,
        ];
    }

    /**
     * Build merged chronological activity timeline (<= 20 items) for a single student.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildStudentTimeline(\wpdb $wpdb, array $existingTables, int $studentId, int $nowUtcTs): array
    {
        $events = [];

        if (isset($existingTables[$wpdb->prefix . 'cnm_focus_sessions'])) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT COALESCE(NULLIF(subject_label, ''), 'Focus Block') AS title,
                        GREATEST(confirmed_duration_seconds, duration_seconds) AS sec,
                        completed_at AS ts
                 FROM {$wpdb->prefix}cnm_focus_sessions
                 WHERE student_id = %d AND completed_at IS NOT NULL
                 ORDER BY completed_at DESC LIMIT 6",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $mins = max(1, (int) round(((int) $r['sec']) / 60));
                $events[] = [
                    'engine'    => 'REFOCUS',
                    'title'     => (string) $r['title'],
                    'detail'    => $mins . ' min Focus Block completed',
                    'timestamp' => (string) $r['ts'],
                ];
            }
        }

        if (isset($existingTables[$wpdb->prefix . 'cnm_test_scores'])) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT COALESCE(NULLIF(test_name_custom, ''), NULLIF(test_type, ''), 'Assessment') AS title,
                        score_obtained, max_marks, submitted_at AS ts
                 FROM {$wpdb->prefix}cnm_test_scores
                 WHERE student_id = %d AND submitted_at IS NOT NULL
                 ORDER BY submitted_at DESC LIMIT 6",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $events[] = [
                    'engine'    => 'RISE',
                    'title'     => (string) $r['title'],
                    'detail'    => 'Score ' . round((float) $r['score_obtained'], 1) . ($r['max_marks'] ? '/' . round((float) $r['max_marks'], 0) : ''),
                    'timestamp' => (string) $r['ts'],
                ];
            }
        }

        if (isset($existingTables[$wpdb->prefix . 'cnm_checkpoint_attempts'])) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT correct_count, total_questions, score_percentage, COALESCE(submitted_at, created_at) AS ts
                 FROM {$wpdb->prefix}cnm_checkpoint_attempts
                 WHERE student_id = %d
                 ORDER BY COALESCE(submitted_at, created_at) DESC LIMIT 6",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $events[] = [
                    'engine'    => 'REINFORCE',
                    'title'     => 'Concept Checkpoint',
                    'detail'    => (int) $r['correct_count'] . '/' . (int) $r['total_questions'] . ' (' . (int) round((float) $r['score_percentage']) . '%)',
                    'timestamp' => (string) $r['ts'],
                ];
            }
        }

        if (isset($existingTables[$wpdb->prefix . 'cnm_doubts'])) {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT COALESCE(NULLIF(title, ''), NULLIF(subject_name, ''), 'Academic Doubt') AS title,
                        status, created_at AS ts
                 FROM {$wpdb->prefix}cnm_doubts
                 WHERE student_id = %d
                 ORDER BY created_at DESC LIMIT 6",
                $studentId
            ), ARRAY_A) ?: [];
            foreach ($rows as $r) {
                $events[] = [
                    'engine'    => 'DOUBT',
                    'title'     => (string) $r['title'],
                    'detail'    => 'Status: ' . ucfirst((string) $r['status']),
                    'timestamp' => (string) $r['ts'],
                ];
            }
        }

        usort($events, static function (array $a, array $b): int {
            return strcmp((string) $b['timestamp'], (string) $a['timestamp']);
        });

        $events = array_slice($events, 0, 20);
        foreach ($events as &$ev) {
            $ts = strtotime((string) $ev['timestamp'] . ' UTC');
            $ev['time_label'] = $ts ? wp_date('M j, H:i', $ts) : (string) $ev['timestamp'];
        }
        unset($ev);

        return $events;
    }

    /**
     * Add a staff CRM note to a student dossier.
     */
    public function addStudentNote(\wpdb $wpdb, int $studentId, int $authorId, string $authorName, string $noteText, string $category = 'general', bool $isPinned = false): array
    {
        $cleanText = trim(sanitize_textarea_field($noteText));
        if ($studentId <= 0 || $cleanText === '') {
            throw new \InvalidArgumentException('Student ID and note text are required.');
        }
        $cleanCat = in_array($category, ['general', 'followup', 'academic', 'billing', 'escalation'], true) ? $category : 'general';
        $tNotes = $wpdb->prefix . 'cnm_student_crm_notes';
        $now = current_time('mysql', 1);

        $ok = $wpdb->insert($tNotes, [
            'student_id'  => $studentId,
            'author_id'   => $authorId,
            'author_name' => sanitize_text_field($authorName !== '' ? $authorName : 'Admin'),
            'note_text'   => $cleanText,
            'category'    => $cleanCat,
            'is_pinned'   => $isPinned ? 1 : 0,
            'created_at'  => $now,
        ], ['%d', '%d', '%s', '%s', '%s', '%d', '%s']);

        if ($ok === false) {
            throw new \RuntimeException('Failed to save staff note.');
        }

        return [
            'id'          => (int) $wpdb->insert_id,
            'student_id'  => $studentId,
            'author_id'   => $authorId,
            'author_name' => $authorName,
            'note_text'   => $cleanText,
            'category'    => $cleanCat,
            'is_pinned'   => $isPinned ? 1 : 0,
            'created_at'  => $now,
        ];
    }

    /**
     * Delete a staff CRM note for a student.
     */
    public function deleteStudentNote(\wpdb $wpdb, int $studentId, int $noteId): bool
    {
        if ($studentId <= 0 || $noteId <= 0) {
            return false;
        }
        $tNotes = $wpdb->prefix . 'cnm_student_crm_notes';
        return (bool) $wpdb->delete($tNotes, ['id' => $noteId, 'student_id' => $studentId], ['%d', '%d']);
    }

    /**
     * Add a CRM tag to a student (idempotent).
     */
    public function addStudentTag(\wpdb $wpdb, int $studentId, string $tagLabel, int $actorId): array
    {
        $cleanLabel = substr(trim(sanitize_text_field($tagLabel)), 0, 64);
        $slug = sanitize_key($cleanLabel);
        if ($studentId <= 0 || $slug === '') {
            throw new \InvalidArgumentException('Valid student ID and tag label are required.');
        }

        $tTags = $wpdb->prefix . 'cnm_student_crm_tags';
        $now = current_time('mysql', 1);
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$tTags} (student_id, tag_slug, tag_label, created_by, created_at)
             VALUES (%d, %s, %s, %d, %s)",
            $studentId,
            $slug,
            $cleanLabel,
            $actorId,
            $now
        ));

        return ['slug' => $slug, 'label' => $cleanLabel];
    }

    /**
     * Remove a CRM tag from a student.
     */
    public function removeStudentTag(\wpdb $wpdb, int $studentId, string $tagSlug): bool
    {
        $slug = sanitize_key($tagSlug);
        if ($studentId <= 0 || $slug === '') {
            return false;
        }
        $tTags = $wpdb->prefix . 'cnm_student_crm_tags';
        return (bool) $wpdb->delete($tTags, ['student_id' => $studentId, 'tag_slug' => $slug], ['%d', '%s']);
    }

    /**
     * Create a follow-up triage task in `wp_cnm_staff_tasks` (idempotent per active follow-up).
     */
    public function createFollowUpTask(\wpdb $wpdb, int $studentId, int $actorId, string $notes = ''): int
    {
        if ($studentId <= 0) {
            throw new \InvalidArgumentException('Valid student ID is required.');
        }
        $tTasks = $wpdb->prefix . 'cnm_staff_tasks';
        $now = current_time('mysql', 1);
        $due = gmdate('Y-m-d H:i:s', time() + 86400);
        $cleanNotes = trim(sanitize_textarea_field($notes)) ?: 'At-risk 7d+ inactive scholar check-in scheduled via Flight Deck.';

        $existingId = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$tTasks} WHERE student_id = %d AND task_type = 'at_risk_followup' AND status = 'open' LIMIT 1",
            $studentId
        ));
        if ($existingId > 0) {
            $wpdb->update($tTasks, [
                'notes'      => $cleanNotes,
                'owner_id'   => $actorId,
                'due_date'   => $due,
                'updated_at' => $now,
            ], ['id' => $existingId]);
            return $existingId;
        }

        $wpdb->insert($tTasks, [
            'student_id'    => $studentId,
            'task_type'     => 'at_risk_followup',
            'owner_id'      => $actorId,
            'due_date'      => $due,
            'status'        => 'open',
            'evidence_json' => wp_json_encode(['source' => 'admin_flight_deck']),
            'notes'         => $cleanNotes,
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        return (int) $wpdb->insert_id;
    }

    /**
     * List saved segments for the CRM directory.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listSavedSegments(\wpdb $wpdb, ?array $existingTables = null): array
    {
        $existingTables = $existingTables ?? $this->schemaDiscovery->getExistingCnmTables($wpdb);
        $tSeg = $wpdb->prefix . 'cnm_admin_saved_segments';
        if (!isset($existingTables[$tSeg])) {
            return [];
        }
        $rows = $wpdb->get_results(
            "SELECT id, segment_key, name, filters_json, created_by, created_at FROM {$tSeg} ORDER BY id DESC LIMIT 40",
            ARRAY_A
        ) ?: [];
        foreach ($rows as &$r) {
            $decoded = json_decode((string) ($r['filters_json'] ?? '{}'), true);
            $r['filters'] = is_array($decoded) ? $decoded : [];
        }
        unset($r);
        return $rows;
    }

    /**
     * Save or update a custom CRM segment.
     */
    public function saveSegment(\wpdb $wpdb, string $name, array $filters, int $actorId): array
    {
        $cleanName = substr(trim(sanitize_text_field($name)), 0, 120);
        if ($cleanName === '') {
            throw new \InvalidArgumentException('Segment name is required.');
        }

        $allowedFilters = [
            'search'        => sanitize_text_field((string) ($filters['search'] ?? '')),
            'program'       => sanitize_key((string) ($filters['program'] ?? 'all')),
            'exam'          => strtoupper(sanitize_text_field((string) ($filters['exam'] ?? 'all'))),
            'status'        => sanitize_key((string) ($filters['status'] ?? 'all')),
            'segment'       => sanitize_key((string) ($filters['segment'] ?? '')),
            'tag'           => sanitize_key((string) ($filters['tag'] ?? '')),
            'triage'        => !empty($filters['triage']) ? '1' : '0',
            'show_fixtures' => !empty($filters['show_fixtures']) ? '1' : '0',
        ];
        if (!in_array($allowedFilters['exam'], ['JEE', 'NEET'], true)) {
            $allowedFilters['exam'] = 'all';
        }

        $key = sanitize_key($cleanName) . '_' . substr(md5($cleanName . wp_json_encode($allowedFilters)), 0, 8);
        $tSeg = $wpdb->prefix . 'cnm_admin_saved_segments';
        $now = current_time('mysql', 1);

        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$tSeg} (segment_key, name, filters_json, created_by, is_shared, created_at, updated_at)
             VALUES (%s, %s, %s, %d, 1, %s, %s)
             ON DUPLICATE KEY UPDATE name = VALUES(name), filters_json = VALUES(filters_json), updated_at = VALUES(updated_at)",
            $key,
            $cleanName,
            wp_json_encode($allowedFilters),
            $actorId,
            $now,
            $now
        ));

        $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$tSeg} WHERE segment_key = %s LIMIT 1", $key));
        return [
            'id'          => $id,
            'segment_key' => $key,
            'name'        => $cleanName,
            'filters'     => $allowedFilters,
        ];
    }

    /**
     * Delete a saved segment by ID.
     */
    public function deleteSegment(\wpdb $wpdb, int $segmentId): bool
    {
        if ($segmentId <= 0) {
            return false;
        }
        $tSeg = $wpdb->prefix . 'cnm_admin_saved_segments';
        return (bool) $wpdb->delete($tSeg, ['id' => $segmentId], ['%d']);
    }

    /**
     * Bulk grant program entitlements to selected students with advisory locks & transactions.
     *
     * @param \wpdb            $wpdb
     * @param array<int, int>  $studentIds
     * @param array<int, string> $programs
     * @param string           $durationType 'unlimited'|'finite'
     * @param string|null      $expiresAt
     * @param int              $actorId
     * @return array{processed: int, skipped: int, errors: array<int, string>}
     */
    public function bulkGrantEntitlements(
        \wpdb $wpdb,
        array $studentIds,
        array $programs,
        string $durationType,
        ?string $expiresAt,
        int $actorId
    ): array {
        $cleanIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0))), 0, 200);
        $cleanProgs = array_values(array_intersect(array_map('sanitize_key', $programs), self::ALL_ENTITLEMENT_KEYS));
        if (empty($cleanIds) || empty($cleanProgs)) {
            throw new \InvalidArgumentException('At least one student and one program must be selected.');
        }

        if ($durationType === 'unlimited') {
            $isUnlimited = true;
            $normalizedExpiry = null;
        } elseif ($durationType === 'finite') {
            $ts = $expiresAt ? strtotime($expiresAt) : false;
            if ($ts === false || $ts <= time()) {
                throw new \InvalidArgumentException('Finite bulk enrolment requires a valid future expiration date.');
            }
            $isUnlimited = false;
            $normalizedExpiry = gmdate('Y-m-d H:i:s', $ts);
        } else {
            throw new \InvalidArgumentException('Duration type must be unlimited or finite.');
        }

        $entRepo = cnm_app(EntitlementRepository::class) ?: new EntitlementRepository();
        $processed = 0;
        $skipped = 0;
        $errors = [];

        foreach ($cleanIds as $sid) {
            $user = get_userdata($sid);
            if (!$user || !in_array('student', (array) $user->roles, true)) {
                $skipped++;
                continue;
            }
            $lock = $entRepo->acquireLock($sid, 5);
            $entRepo->beginTransaction();
            try {
                $opts = [
                    'source'       => 'admin_bulk_enrol',
                    'is_unlimited' => $isUnlimited,
                    'actor_id'     => $actorId,
                    'reason'       => 'Bulk CRM enrolment from Flight Deck',
                ];
                if (!$isUnlimited && $normalizedExpiry !== null) {
                    $opts['expires_at'] = $normalizedExpiry;
                }
                foreach ($cleanProgs as $prod) {
                    $entRepo->grantEntitlement($sid, $prod, $opts);
                    update_user_meta($sid, 'cnm_access_' . $prod, 1);
                }
                $entRepo->commitTransaction();
                $processed++;
            } catch (\Throwable $e) {
                $entRepo->rollbackTransaction();
                $errors[] = "Student #{$sid}: " . $e->getMessage();
            } finally {
                $entRepo->releaseLock($lock);
            }
        }

        AdminOverviewService::invalidateAllCaches();
        if (function_exists('do_action')) {
            do_action('cnm_entitlement_changed');
        }

        return [
            'processed' => $processed,
            'skipped'   => $skipped,
            'errors'    => $errors,
        ];
    }

    /**
     * Bulk add or remove a CRM tag across selected student IDs.
     *
     * @param array<int, int> $studentIds
     * @return array{processed: int, tag_slug: string}
     */
    public function bulkTagStudents(\wpdb $wpdb, array $studentIds, string $tagLabel, string $mode, int $actorId): array
    {
        $cleanIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0))), 0, 200);
        $cleanLabel = substr(trim(sanitize_text_field($tagLabel)), 0, 64);
        $slug = sanitize_key($cleanLabel);
        if (empty($cleanIds) || $slug === '') {
            throw new \InvalidArgumentException('At least one student and a valid tag are required.');
        }

        $processed = 0;
        foreach ($cleanIds as $sid) {
            if ($mode === 'remove') {
                if ($this->removeStudentTag($wpdb, $sid, $slug)) {
                    $processed++;
                }
            } else {
                $this->addStudentTag($wpdb, $sid, $cleanLabel, $actorId);
                $processed++;
            }
        }

        return ['processed' => $processed, 'tag_slug' => $slug];
    }

    /**
     * Queue staged bulk messages in `wp_cnm_notification_logs` (NEVER sends live WhatsApp/SMS/email).
     *
     * @param array<int, int> $studentIds
     * @return array{queued: int, skipped: int, channel: string}
     */
    public function bulkQueueStagedMessages(\wpdb $wpdb, array $studentIds, string $channel, string $subject, string $messageBody, int $actorId): array
    {
        $cleanIds = array_slice(array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn(int $id): bool => $id > 0))), 0, 200);
        $cleanChannel = in_array($channel, ['whatsapp', 'email', 'in_app'], true) ? $channel : 'whatsapp';
        $cleanSubject = substr(trim(sanitize_text_field($subject)), 0, 140);
        $cleanBody = trim(sanitize_textarea_field($messageBody));
        if (empty($cleanIds) || $cleanBody === '') {
            throw new \InvalidArgumentException('At least one student and message body are required.');
        }

        $tLogs = $wpdb->prefix . 'cnm_notification_logs';
        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb);
        if (!isset($existingTables[$tLogs])) {
            throw new \RuntimeException('Notification logs table is not installed.');
        }

        $now = current_time('mysql', 1);
        $queued = 0;
        $skipped = 0;

        foreach ($cleanIds as $sid) {
            $user = get_userdata($sid);
            if (!$user) {
                $skipped++;
                continue;
            }
            $target = $cleanChannel === 'email'
                ? (string) $user->user_email
                : ($cleanChannel === 'whatsapp' ? $this->resolveUserPhone($sid) : ('user:' . $sid));

            $wpdb->insert($tLogs, [
                'user_id'             => $sid,
                'channel'             => $cleanChannel,
                'event_type'          => 'admin_crm_bulk_message',
                'recipient_target'    => $target !== '' ? $target : ('student #' . $sid),
                'template_code'       => 'CNM_CRM_STAGED_OUTREACH_V1',
                'status'              => 'staged',
                'provider'            => 'staged_crm_queue',
                'provider_message_id' => 'staged_' . $sid . '_' . time(),
                'payload_json'        => wp_json_encode([
                    'subject'     => $cleanSubject,
                    'message'     => $cleanBody,
                    'queued_by'   => $actorId,
                    'staged_only' => true,
                ]),
                'error_message'       => null,
                'created_at'          => $now,
            ]);
            $queued++;
        }

        return [
            'queued'  => $queued,
            'skipped' => $skipped,
            'channel' => $cleanChannel,
        ];
    }

    /**
     * Batch-load entitlements for a small page of student IDs.
     *
     * @param array<int, int> $studentIds
     * @return array<int, array<int, object>>
     */
    protected function batchLoadEntitlementRows(\wpdb $wpdb, array $existingTables, array $studentIds): array
    {
        $tableEnt = $wpdb->prefix . 'cnm_entitlements';
        if (empty($studentIds) || !isset($existingTables[$tableEnt])) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($studentIds), '%d'));
        $raw = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$tableEnt} WHERE student_id IN ({$ph}) ORDER BY id DESC",
            $studentIds
        )) ?: [];

        $out = [];
        foreach ($raw as $row) {
            $out[(int) $row->student_id][] = $row;
        }
        return $out;
    }

    /**
     * Fetch up to $limit parent-student sponsor mappings with fixture annotation.
     *
     * @return array<int, object>
     */
    protected function fetchSponsorMappings(\wpdb $wpdb, array $existingTables, int $limit = 200): array
    {
        $tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        if (!isset($existingTables[$tableMappings])) {
            return [];
        }

        $mappings = $wpdb->get_results($wpdb->prepare(
            "SELECT m.*,
                    u_parent.display_name AS parent_name,
                    u_parent.user_login AS parent_login,
                    u_parent.user_email AS parent_email,
                    u_student.display_name AS student_name,
                    u_student.user_login AS student_login,
                    u_student.user_email AS student_email
             FROM {$tableMappings} m
             JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
             JOIN {$wpdb->users} u_student ON m.student_id = u_student.ID
             ORDER BY m.created_at DESC
             LIMIT %d",
            $limit
        )) ?: [];

        foreach ($mappings as $map) {
            $parentIsFixture = AdminController::isFixtureIdentity(
                (int) ($map->parent_id ?? 0),
                (string) ($map->parent_login ?? ''),
                (string) ($map->parent_email ?? '')
            );
            $studentIsFixture = AdminController::isFixtureIdentity(
                (int) ($map->student_id ?? 0),
                (string) ($map->student_login ?? ''),
                (string) ($map->student_email ?? '')
            );
            $map->is_fixture = ($parentIsFixture || $studentIsFixture);
            $map->parent_email = (string) ($map->parent_email ?? '');
            $map->student_email = (string) ($map->student_email ?? '');
            $relRaw = trim((string) ($map->relationship_type ?? ''));
            $map->relationship_label = ucfirst($relRaw !== '' ? $relRaw : 'Parent');
        }

        return $mappings;
    }

    /**
     * Return top CRM tags used across students for quick filtering.
     *
     * @return array<int, array{slug: string, label: string, count: int}>
     */
    protected function listTopTags(\wpdb $wpdb, array $existingTables): array
    {
        $tTags = $wpdb->prefix . 'cnm_student_crm_tags';
        if (!isset($existingTables[$tTags])) {
            return [];
        }
        $rows = $wpdb->get_results(
            "SELECT tag_slug AS slug, MAX(tag_label) AS label, COUNT(*) AS cnt
             FROM {$tTags}
             GROUP BY tag_slug
             ORDER BY cnt DESC, tag_slug ASC
             LIMIT 20",
            ARRAY_A
        ) ?: [];

        return array_map(static fn(array $r): array => [
            'slug'  => (string) $r['slug'],
            'label' => (string) $r['label'],
            'count' => (int) $r['cnt'],
        ], $rows);
    }

    /**
     * Resolve user phone from cached usermeta keys.
     */
    public function resolveUserPhone(int $userId): string
    {
        if ($userId <= 0 || !function_exists('get_user_meta')) {
            return '';
        }
        foreach (self::PHONE_META_KEYS as $key) {
            $val = get_user_meta($userId, $key, true);
            if (is_scalar($val) && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }
        return '';
    }
}
