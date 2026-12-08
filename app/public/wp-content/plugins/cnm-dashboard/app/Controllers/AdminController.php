<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;

/**
 * Controller managing administrative switcher dashboards, mappings review, and search actions.
 */
class AdminController {
    protected View $view;
    protected AssetManager $assets;

    /**
     * Constructor.
     */
    public function __construct(View $view, AssetManager $assets) {
        $this->view = $view;
        $this->assets = $assets;
    }

    /**
     * Canonical 5R programs and package keys in authoritative baseline order.
     */
    protected const CANONICAL_PROGRAMS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    protected const ALL_ENTITLEMENT_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm'];

    /**
     * Determine whether a student user belongs to automated CI/demo fixtures rather than the real cohort.
     *
     * @param \WP_User $user
     * @return bool
     */
    public static function isFixtureStudent(\WP_User $user): bool {
        return self::isFixtureIdentity(
            (int) $user->ID,
            (string) ($user->user_login ?? ''),
            (string) ($user->user_email ?? '')
        );
    }

    /**
     * Evaluate fixture classification from raw user identity fields without extra user queries.
     *
     * @param int    $userId
     * @param string $userLogin
     * @param string $userEmail
     * @return bool
     */
    public static function isFixtureIdentity(int $userId, string $userLogin, string $userEmail): bool {
        if ($userId === 95 || $userId === 1) {
            return false;
        }

        $login = strtolower(trim($userLogin));
        $email = strtolower(trim($userEmail));

        $prefixes = [
            'demo_', 'test_', 'stud_', 'vcb_', 'p2_', 'rf_', 'rcx_', 'rw_', 'rise_', 'f2f3_',
            'mock_', 'wk_', 'sp_', 'sponsor_', 'qa_', 'fixture_', 'adm_nav_', 'tut_nav_',
            'crm_nav_', 'stu_nav_', 'par_nav_', 'audit_', 'ent_', 'tmp_', 'e2e_', 'bench_', 'exploit_',
        ];
        foreach ($prefixes as $prefix) {
            if (str_starts_with($login, $prefix) || str_starts_with($email, $prefix)) {
                return true;
            }
        }

        if (str_contains($login, 'demo') || str_contains($login, 'test')) {
            return true;
        }

        foreach (['@example.com', '@test.', '.internal', '.local', '@invalid'] as $marker) {
            if (str_contains($email, $marker) || str_ends_with($email, $marker)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve normalized academic cohort metadata (class_label, exam_label, exam_stream) from cached usermeta.
     *
     * @param int $userId
     * @return array{class_label: string, exam_label: string, exam_stream: string}
     */
    protected function resolveStudentAcademicMeta(int $userId): array {
        $rawClass = get_user_meta($userId, 'cnm_class', true);
        if ($rawClass === '' || $rawClass === null || $rawClass === false) {
            $rawClass = get_user_meta($userId, 'class_level', true);
        }

        $classStr = is_scalar($rawClass) ? trim((string) $rawClass) : '';
        $classLower = strtolower($classStr);
        if ($classLower === '' || in_array($classLower, ['unset', 'n/a', 'na', 'none', 'null'], true)) {
            $classLabel = 'Unset';
        } elseif (in_array($classLower, ['11', 'class 11', '11th', 'xi'], true)) {
            $classLabel = 'Class 11';
        } elseif (in_array($classLower, ['12', 'class 12', '12th', 'xii'], true)) {
            $classLabel = 'Class 12';
        } elseif (in_array($classLower, ['dropper', '13', 'class 13', 'repeater', 'dropper / repeater'], true)) {
            $classLabel = 'Dropper';
        } elseif (in_array($classLower, ['9', 'class 9', '9th'], true)) {
            $classLabel = 'Class 9';
        } elseif (in_array($classLower, ['10', 'class 10', '10th'], true)) {
            $classLabel = 'Class 10';
        } else {
            $classLabel = sanitize_text_field($classStr);
        }

        $examSources = [
            get_user_meta($userId, 'cnm_dream_target', true),
            get_user_meta($userId, 'cnm_target_exam', true),
            get_user_meta($userId, 'target_exam', true),
        ];

        $examLabel = 'Unset';
        $streamCorpus = '';
        foreach ($examSources as $src) {
            $candidate = $this->extractReadableExamLabel($src);
            if ($candidate !== '') {
                $streamCorpus .= ' ' . $candidate;
                if ($examLabel === 'Unset') {
                    $examLabel = $candidate;
                }
            }
        }

        $examStream = '';
        if (stripos($streamCorpus, 'neet') !== false) {
            $examStream = 'NEET';
        } elseif (stripos($streamCorpus, 'jee') !== false) {
            $examStream = 'JEE';
        }

        return [
            'class_label' => $classLabel,
            'exam_label'  => $examLabel,
            'exam_stream' => $examStream,
        ];
    }

    /**
     * Extract a clean human-readable exam label from JSON, array, or string usermeta.
     *
     * @param mixed $rawValue
     * @return string
     */
    protected function extractReadableExamLabel($rawValue): string {
        if ($rawValue === null || $rawValue === false || $rawValue === '') {
            return '';
        }

        $data = $rawValue;
        if (is_string($rawValue)) {
            $trimmed = trim($rawValue);
            if ($trimmed === '') {
                return '';
            }
            if (($trimmed[0] === '{' || $trimmed[0] === '[')) {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $data = $decoded;
                }
            }
        }

        $extracted = '';
        if (is_array($data)) {
            foreach (['exam_label', 'target_exam', 'exam', 'stream', 'goal', 'title', 'name'] as $key) {
                if (!empty($data[$key]) && is_scalar($data[$key])) {
                    $extracted = trim((string) $data[$key]);
                    break;
                }
            }
            $year = '';
            foreach (['year', 'target_year', 'exam_year'] as $yKey) {
                if (!empty($data[$yKey]) && is_scalar($data[$yKey])) {
                    $year = trim((string) $data[$yKey]);
                    break;
                }
            }
            if ($extracted !== '' && $year !== '' && !str_contains($extracted, $year)) {
                $extracted .= ' ' . $year;
            }
        } elseif (is_scalar($data)) {
            $extracted = trim((string) $data);
        }

        if ($extracted === '') {
            return '';
        }

        $lower = strtolower($extracted);
        if (in_array($lower, ['unset', 'n/a', 'na', 'none', 'null'], true)) {
            return '';
        }
        if ($lower === 'neet') {
            return 'NEET';
        }
        if ($lower === 'neet ug' || $lower === 'neet_ug') {
            return 'NEET UG';
        }
        if ($lower === 'jee') {
            return 'JEE';
        }
        if (in_array($lower, ['jee main & advanced', 'jee_main_advanced', 'jee main and advanced'], true)) {
            return 'JEE Main & Advanced';
        }

        return sanitize_text_field($extracted);
    }

    /**
     * Evaluate batched entitlement rows for a student and optionally cross-verify via EntitlementRepository::hasAccess().
     *
     * @param int                                                   $studentId
     * @param array<int, object>                                    $studentEntRows
     * @param string                                                $nowUtc
     * @param int                                                   $nowUtcTs
     * @param \CNM\Dashboard\Database\EntitlementRepository|null    $verifyRepo
     * @return array{entitlements: array<string, array<string, mixed>>, active_program_count: int}
     */
    protected function buildStudentEntitlementSummary(
        int $studentId,
        array $studentEntRows,
        string $nowUtc,
        int $nowUtcTs,
        ?\CNM\Dashboard\Database\EntitlementRepository $verifyRepo = null
    ): array {
        $isValidActiveRow = static function (object $row) use ($nowUtc): bool {
            if (($row->status ?? '') !== 'active') {
                return false;
            }
            $startsAt = (string) ($row->starts_at ?? '');
            if ($startsAt === '' || $startsAt > $nowUtc) {
                return false;
            }
            if ((int) ($row->is_unlimited ?? 0) === 1) {
                return true;
            }
            $expiresAt = (string) ($row->expires_at ?? '');
            return $expiresAt !== '' && $expiresAt >= $nowUtc;
        };

        $isExpiredRow = static function (object $row) use ($nowUtc): bool {
            $status = (string) ($row->status ?? '');
            if ($status === 'expired') {
                return true;
            }
            if ($status === 'active' && (int) ($row->is_unlimited ?? 0) === 0) {
                $expiresAt = (string) ($row->expires_at ?? '');
                return $expiresAt !== '' && $expiresAt < $nowUtc;
            }
            return false;
        };

        $pickBestActive = static function (array $candidates): ?object {
            $best = null;
            foreach ($candidates as $cand) {
                if ((int) ($cand->is_unlimited ?? 0) === 1) {
                    return $cand;
                }
                if ($best === null || (string) ($cand->expires_at ?? '') > (string) ($best->expires_at ?? '')) {
                    $best = $cand;
                }
            }
            return $best;
        };

        $activeByProduct = [];
        $expiredByProduct = [];
        foreach ($studentEntRows as $row) {
            $prod = strtolower((string) ($row->product_code ?? ''));
            if ($prod === '') {
                continue;
            }
            if ($isValidActiveRow($row)) {
                $activeByProduct[$prod][] = $row;
            } elseif ($isExpiredRow($row) && !isset($expiredByProduct[$prod])) {
                $expiredByProduct[$prod] = $row;
            }
        }

        $bestFullActive = $pickBestActive($activeByProduct['full_cnm'] ?? []);
        $latestFullExpired = $expiredByProduct['full_cnm'] ?? null;

        $entitlements = [];
        foreach (self::ALL_ENTITLEMENT_KEYS as $prod) {
            $bestDirect = $pickBestActive($activeByProduct[$prod] ?? []);
            if ($prod === 'full_cnm') {
                $effectiveRow = $bestDirect;
            } elseif ($bestDirect !== null && (int) ($bestDirect->is_unlimited ?? 0) === 1) {
                $effectiveRow = $bestDirect;
            } elseif ($bestFullActive !== null && (int) ($bestFullActive->is_unlimited ?? 0) === 1) {
                $effectiveRow = $bestFullActive;
            } elseif ($bestDirect !== null && $bestFullActive !== null) {
                $effectiveRow = ((string) ($bestDirect->expires_at ?? '') >= (string) ($bestFullActive->expires_at ?? ''))
                    ? $bestDirect
                    : $bestFullActive;
            } else {
                $effectiveRow = $bestDirect ?? $bestFullActive;
            }

            $isActive = $verifyRepo !== null
                ? $verifyRepo->hasAccess($studentId, $prod)
                : ($effectiveRow !== null);

            if ($isActive) {
                $isUnlimited = $effectiveRow ? ((int) ($effectiveRow->is_unlimited ?? 0) === 1) : false;
                $expiresAt = (!$isUnlimited && $effectiveRow && !empty($effectiveRow->expires_at))
                    ? (string) $effectiveRow->expires_at
                    : null;
                $source = $effectiveRow ? (string) ($effectiveRow->source ?? 'admin_grant') : 'admin_grant';
                $expTs = $expiresAt !== null ? strtotime($expiresAt . ' UTC') : false;
                $expiringSoon = (!$isUnlimited && $expTs !== false && ($expTs - $nowUtcTs) >= 0 && ($expTs - $nowUtcTs) <= (14 * 86400));
                $expiresLabel = $isUnlimited
                    ? 'Unlimited'
                    : ($expTs !== false ? 'Exp ' . wp_date('M j, Y', $expTs) : '');

                $entitlements[$prod] = [
                    'active'        => true,
                    'is_unlimited'  => $isUnlimited,
                    'expires_at'    => $expiresAt,
                    'expires_label' => $expiresLabel,
                    'source'        => $source,
                    'expiring_soon' => $expiringSoon,
                    'is_expired'    => false,
                ];
            } else {
                $expRow = $expiredByProduct[$prod] ?? ($prod !== 'full_cnm' ? $latestFullExpired : null);
                $isExpired = ($expRow !== null);
                $entitlements[$prod] = [
                    'active'        => false,
                    'is_unlimited'  => false,
                    'expires_at'    => ($expRow && !empty($expRow->expires_at)) ? (string) $expRow->expires_at : null,
                    'expires_label' => $isExpired ? 'Expired' : '',
                    'source'        => $expRow ? (string) ($expRow->source ?? '') : '',
                    'expiring_soon' => false,
                    'is_expired'    => $isExpired,
                ];
            }
        }

        $activeProgramCount = 0;
        foreach (self::CANONICAL_PROGRAMS as $canonProd) {
            if (!empty($entitlements[$canonProd]['active'])) {
                $activeProgramCount++;
            }
        }

        return [
            'entitlements'         => $entitlements,
            'active_program_count' => $activeProgramCount,
        ];
    }

    /**
     * Parse and whitelist return_query state parameters for safe post-mutation redirects.
     *
     * @param string $rawQuery
     * @return array<string, string|int>
     */
    protected function parseSafeReturnQuery(string $rawQuery): array {
        if ($rawQuery === '') {
            return [];
        }

        $parsed = [];
        parse_str(ltrim($rawQuery, '?&'), $parsed);
        if (!is_array($parsed)) {
            return [];
        }

        $safe = [];
        if (isset($parsed['search']) && is_scalar($parsed['search'])) {
            $searchVal = sanitize_text_field((string) $parsed['search']);
            if ($searchVal !== '') {
                $safe['search'] = $searchVal;
            }
        }
        if (isset($parsed['page']) && is_scalar($parsed['page'])) {
            $pageVal = (int) $parsed['page'];
            if ($pageVal > 1) {
                $safe['page'] = $pageVal;
            }
        }
        if (isset($parsed['program']) && is_scalar($parsed['program'])) {
            $progVal = sanitize_key((string) $parsed['program']);
            if (in_array($progVal, ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm', 'unentitled'], true)) {
                $safe['program'] = $progVal;
            }
        }
        if (isset($parsed['exam']) && is_scalar($parsed['exam'])) {
            $examVal = strtoupper(sanitize_text_field((string) $parsed['exam']));
            if (in_array($examVal, ['JEE', 'NEET'], true)) {
                $safe['exam'] = $examVal;
            }
        }
        if (isset($parsed['status']) && is_scalar($parsed['status'])) {
            $statusVal = sanitize_key((string) $parsed['status']);
            if (in_array($statusVal, ['active', 'disabled'], true)) {
                $safe['status'] = $statusVal;
            }
        }
        if (isset($parsed['show_fixtures']) && (string) $parsed['show_fixtures'] === '1') {
            $safe['show_fixtures'] = '1';
        }
        if (isset($parsed['triage']) && (string) $parsed['triage'] === '1') {
            $safe['triage'] = '1';
        }

        return $safe;
    }

    /**
     * GET /admin
     * Read-only executive overview, filtered student directory, and sponsor linkage audit (zero DB writes).
     */
    public function index(): void {
        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to access Admin Overview.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        global $wpdb;

        $search = isset($_GET['search']) ? sanitize_text_field(wp_unslash($_GET['search'])) : '';
        $programRaw = isset($_GET['program']) ? sanitize_key(wp_unslash($_GET['program'])) : 'all';
        $program = in_array($programRaw, ['all', 'reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm', 'unentitled'], true)
            ? $programRaw
            : 'all';

        $examRaw = isset($_GET['exam']) ? strtoupper(sanitize_text_field(wp_unslash($_GET['exam']))) : 'ALL';
        $exam = in_array($examRaw, ['JEE', 'NEET'], true) ? $examRaw : 'all';

        $statusRaw = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : 'all';
        $status = in_array($statusRaw, ['all', 'active', 'disabled'], true) ? $statusRaw : 'all';

        $showFixtures = !empty($_GET['show_fixtures']) && $_GET['show_fixtures'] === '1';
        $triageOnly = !empty($_GET['triage']) && $_GET['triage'] === '1';
        $updatedStudent = isset($_GET['updated_student']) ? max(0, (int) $_GET['updated_student']) : 0;
        $inspectStudent = isset($_GET['inspect_student']) ? max(0, (int) $_GET['inspect_student']) : 0;
        $hasExplicitPage = isset($_GET['paged']) || isset($_GET['page']);
        $page = max(1, (int) ($_GET['paged'] ?? $_GET['page'] ?? 1));
        $perPage = 12;

        // Discover existing plugin tables in a single query for safe telemetry checks
        $cnmLike = $wpdb->esc_like($wpdb->prefix . 'cnm_') . '%';
        $foundTables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $cnmLike)) ?: [];
        $existingTables = array_fill_keys($foundTables, true);

        // Fetch all student users once and warm usermeta cache in one call (zero N+1 meta queries)
        $allStudentUsers = get_users([
            'role'    => 'student',
            'orderby' => 'ID',
            'order'   => 'DESC',
        ]);
        $allIds = array_map(static fn($u) => (int) $u->ID, $allStudentUsers);
        if (!empty($allIds)) {
            update_meta_cache('user', $allIds);
        }

        $nowUtc = current_time('mysql', 1);
        $nowUtcTs = strtotime($nowUtc . ' UTC') ?: time();

        // Batch-load all student entitlement rows in ONE query
        $entRowsByStudent = [];
        $tableEntitlements = $wpdb->prefix . 'cnm_entitlements';
        if (!empty($allIds) && isset($existingTables[$tableEntitlements])) {
            $placeholders = implode(',', array_fill(0, count($allIds), '%d'));
            $entSql = $wpdb->prepare(
                "SELECT * FROM {$tableEntitlements} WHERE student_id IN ({$placeholders}) ORDER BY id DESC",
                $allIds
            );
            $rawEntRows = $wpdb->get_results($entSql) ?: [];
            foreach ($rawEntRows as $eRow) {
                $entRowsByStudent[(int) $eRow->student_id][] = $eRow;
            }
        }

        $entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)
            ?: new \CNM\Dashboard\Database\EntitlementRepository();

        $programCountsReal = array_fill_keys(self::ALL_ENTITLEMENT_KEYS, 0);
        $programCountsAll = array_fill_keys(self::ALL_ENTITLEMENT_KEYS, 0);
        $realStudentsCount = 0;
        $realActiveStudentsCount = 0;
        $fixtureStudentsCount = 0;
        $disabledRealStudentsCount = 0;

        $hydratedDirectory = [];
        foreach ($allStudentUsers as $u) {
            $uid = (int) $u->ID;
            $isFixture = self::isFixtureStudent($u);
            $isDisabled = ((int) get_user_meta($uid, 'cnm_account_disabled', true) === 1);
            $academicMeta = $this->resolveStudentAcademicMeta($uid);
            $entSummary = $this->buildStudentEntitlementSummary(
                $uid,
                $entRowsByStudent[$uid] ?? [],
                $nowUtc,
                $nowUtcTs,
                null
            );

            if ($isFixture) {
                $fixtureStudentsCount++;
            } else {
                $realStudentsCount++;
                if ($isDisabled) {
                    $disabledRealStudentsCount++;
                } else {
                    $realActiveStudentsCount++;
                }
            }

            foreach (self::ALL_ENTITLEMENT_KEYS as $prodKey) {
                if (!empty($entSummary['entitlements'][$prodKey]['active'])) {
                    $programCountsAll[$prodKey]++;
                    if (!$isFixture) {
                        $programCountsReal[$prodKey]++;
                    }
                }
            }

            $hydratedDirectory[] = [
                'id'                   => $uid,
                'user'                 => $u,
                'display_name'         => (string) $u->display_name,
                'user_login'           => (string) $u->user_login,
                'user_nicename'        => (string) ($u->user_nicename ?? ''),
                'user_email'           => (string) $u->user_email,
                'class_label'          => $academicMeta['class_label'],
                'exam_label'           => $academicMeta['exam_label'],
                'exam_stream'          => $academicMeta['exam_stream'],
                'is_disabled'          => $isDisabled,
                'is_fixture'           => $isFixture,
                'active_program_count' => $entSummary['active_program_count'],
                'entitlements'         => $entSummary['entitlements'],
            ];
        }

        // Optional Triage-Alert filter (runs 1 lightweight query ONLY when ?triage=1 is requested)
        $triageStudentSet = null;
        if ($triageOnly && isset($existingTables[$wpdb->prefix . 'cnm_doubts'])) {
            $triageIds = $wpdb->get_col(
                "SELECT DISTINCT student_id FROM {$wpdb->prefix}cnm_doubts WHERE status IN ('open', 'pending', 'reopened')"
            ) ?: [];
            $triageStudentSet = array_fill_keys(array_map('intval', $triageIds), true);
        }

        // Build non-cohort filter predicate (#ID or numeric ID + display_name/login/nicename/email + program/exam/status/triage)
        $exactSearchId = 0;
        if ($search !== '' && preg_match('/^#?(\d+)$/', $search, $idMatch)) {
            $exactSearchId = (int) $idMatch[1];
        }

        $matchesCriteria = static function (array $row) use ($search, $exactSearchId, $program, $exam, $status, $triageOnly, $triageStudentSet): bool {
            if ($triageOnly) {
                if (!is_array($triageStudentSet) || empty($triageStudentSet[(int) $row['id']])) {
                    return false;
                }
            }
            if ($search !== '') {
                $matchedSearch = ($exactSearchId > 0 && $row['id'] === $exactSearchId)
                    || stripos($row['display_name'], $search) !== false
                    || stripos($row['user_login'], $search) !== false
                    || stripos($row['user_nicename'], $search) !== false
                    || stripos($row['user_email'], $search) !== false;
                if (!$matchedSearch) {
                    return false;
                }
            }

            if ($program !== 'all') {
                if ($program === 'unentitled') {
                    if ($row['active_program_count'] > 0 || !empty($row['entitlements']['full_cnm']['active'])) {
                        return false;
                    }
                } elseif (empty($row['entitlements'][$program]['active'])) {
                    return false;
                }
            }

            if ($exam !== 'all' && $row['exam_stream'] !== $exam) {
                return false;
            }

            if ($status === 'active' && $row['is_disabled']) {
                return false;
            }
            if ($status === 'disabled' && !$row['is_disabled']) {
                return false;
            }

            return true;
        };

        $autoFixtureFallback = false;
        if ($showFixtures) {
            $filteredDirectory = array_values(array_filter($hydratedDirectory, $matchesCriteria));
        } else {
            $realMatches = array_values(array_filter(
                $hydratedDirectory,
                static fn(array $r): bool => !$r['is_fixture'] && $matchesCriteria($r)
            ));
            if (empty($realMatches) && $search !== '') {
                $allMatches = array_values(array_filter($hydratedDirectory, $matchesCriteria));
                if (!empty($allMatches)) {
                    $filteredDirectory = $allMatches;
                    $autoFixtureFallback = true;
                } else {
                    $filteredDirectory = [];
                }
            } else {
                $filteredDirectory = $realMatches;
            }
        }

        // Ensure deep-linked ?inspect_student={id} (or ?updated_student={id}) always surfaces the target student cleanly
        $focusStudentId = $inspectStudent > 0 ? $inspectStudent : $updatedStudent;
        if ($focusStudentId > 0) {
            $focusItem = null;
            foreach ($hydratedDirectory as $hdItem) {
                if ($hdItem['id'] === $focusStudentId) {
                    $focusItem = $hdItem;
                    break;
                }
            }

            if ($focusItem !== null) {
                $inFiltered = false;
                foreach ($filteredDirectory as $fdItem) {
                    if ($fdItem['id'] === $focusStudentId) {
                        $inFiltered = true;
                        break;
                    }
                }

                if (!$inFiltered && $focusItem['is_fixture'] && !$showFixtures && $matchesCriteria($focusItem)) {
                    $filteredDirectory = array_values(array_filter($hydratedDirectory, $matchesCriteria));
                    $autoFixtureFallback = true;
                }

                if (!$hasExplicitPage) {
                    foreach ($filteredDirectory as $fdIdx => $fdItem) {
                        if ($fdItem['id'] === $focusStudentId) {
                            $page = (int) floor($fdIdx / $perPage) + 1;
                            break;
                        }
                    }
                }
            }
        }

        $totalStudents = count($filteredDirectory);
        $totalPages = max(1, (int) ceil($totalStudents / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $pagedDirectory = array_slice($filteredDirectory, ($page - 1) * $perPage, $perPage);
        $pageStudentIds = array_values(array_unique(array_map(
            static fn(array $item): int => (int) $item['id'],
            $pagedDirectory
        )));

        // Batched Student 360° Operational & Cognitive 5R Pulse for current page (lightweight IN(...) queries, zero N+1, zero GET writes)
        $doubtsPulseByStudent = [];
        $ordersPulseByStudent = [];
        $parentsPulseByStudent = [];
        $focusPulseByStudent = [];
        $streakPulseByStudent = [];
        $lecturePulseByStudent = [];
        $checkpointPulseByStudent = [];
        $testPulseByStudent = [];
        $xpPulseByStudent = [];

        $tableDoubts = $wpdb->prefix . 'cnm_doubts';
        $tableOrders = $wpdb->prefix . 'cnm_orders';
        $tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        $tableFocus = $wpdb->prefix . 'cnm_focus_sessions';
        $tableStreaks = $wpdb->prefix . 'cnm_streaks';
        $tableLecture = $wpdb->prefix . 'cnm_lecture_progress';
        $tableChk = $wpdb->prefix . 'cnm_checkpoint_attempts';
        $tableScores = $wpdb->prefix . 'cnm_test_scores';
        $tableXp = $wpdb->prefix . 'cnm_xp_transactions';

        if (!empty($pageStudentIds)) {
            $pagePlaceholders = implode(',', array_fill(0, count($pageStudentIds), '%d'));

            if (isset($existingTables[$tableDoubts])) {
                try {
                    $doubtPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS total_doubts,
                                SUM(CASE WHEN status IN ('open', 'pending', 'reopened') THEN 1 ELSE 0 END) AS open_doubts
                         FROM {$tableDoubts}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($doubtPulseRows as $dRow) {
                        $doubtsPulseByStudent[(int) $dRow->student_id] = [
                            'open_doubts'  => (int) ($dRow->open_doubts ?? 0),
                            'total_doubts' => (int) ($dRow->total_doubts ?? 0),
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely without interrupting overview render
                }
            }

            if (isset($existingTables[$tableOrders])) {
                try {
                    $orderPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS orders_count,
                                SUM(CASE WHEN payment_status IN ('paid', 'captured', 'completed') OR admission_status IN ('admitted', 'completed') THEN 1 ELSE 0 END) AS paid_orders
                         FROM {$tableOrders}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($orderPulseRows as $oRow) {
                        $ordersPulseByStudent[(int) $oRow->student_id] = [
                            'orders_count' => (int) ($oRow->orders_count ?? 0),
                            'paid_orders'  => (int) ($oRow->paid_orders ?? 0),
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely without interrupting overview render
                }
            }

            if (isset($existingTables[$tableMappings])) {
                try {
                    $parentPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT m.student_id,
                                m.parent_id,
                                m.relationship_type,
                                u_parent.display_name AS parent_name,
                                u_parent.user_login AS parent_login,
                                u_parent.user_email AS parent_email
                         FROM {$tableMappings} m
                         JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
                         WHERE m.student_id IN ({$pagePlaceholders})
                         ORDER BY m.created_at DESC",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($parentPulseRows as $pRow) {
                        $parentId = (int) ($pRow->parent_id ?? 0);
                        $parentLogin = (string) ($pRow->parent_login ?? '');
                        $parentEmail = (string) ($pRow->parent_email ?? '');
                        $relRaw = trim((string) ($pRow->relationship_type ?? ''));
                        $parentsPulseByStudent[(int) $pRow->student_id][] = [
                            'parent_id'          => $parentId,
                            'parent_name'        => (string) ($pRow->parent_name ?: $parentLogin ?: ('Parent #' . $parentId)),
                            'parent_email'       => $parentEmail,
                            'relationship_label' => ucfirst($relRaw !== '' ? $relRaw : 'Parent'),
                            'is_fixture'         => self::isFixtureIdentity($parentId, $parentLogin, $parentEmail),
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely without interrupting overview render
                }
            }

            if (isset($existingTables[$tableFocus])) {
                try {
                    $focusPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS focus_sessions,
                                COALESCE(SUM(GREATEST(confirmed_duration_seconds, duration_seconds)), 0) AS focus_sec,
                                MAX(completed_at) AS last_focus_at
                         FROM {$tableFocus}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($focusPulseRows as $fRow) {
                        $focusPulseByStudent[(int) $fRow->student_id] = [
                            'focus_sessions' => (int) ($fRow->focus_sessions ?? 0),
                            'focus_minutes'  => (int) round(((int) ($fRow->focus_sec ?? 0)) / 60),
                            'last_focus_at'  => !empty($fRow->last_focus_at) ? (string) $fRow->last_focus_at : null,
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }

            if (isset($existingTables[$tableStreaks])) {
                try {
                    $streakPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id, current_streak, last_active_date
                         FROM {$tableStreaks}
                         WHERE student_id IN ({$pagePlaceholders})",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($streakPulseRows as $sRow) {
                        $streakPulseByStudent[(int) $sRow->student_id] = [
                            'current_streak'   => (int) ($sRow->current_streak ?? 0),
                            'last_active_date' => !empty($sRow->last_active_date) ? (string) $sRow->last_active_date : '',
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }

            if (isset($existingTables[$tableLecture])) {
                try {
                    $lecPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS lectures_touched,
                                SUM(CASE WHEN is_completed = 1 THEN 1 ELSE 0 END) AS lectures_done,
                                COALESCE(SUM(watched_seconds), 0) AS watched_sec
                         FROM {$tableLecture}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($lecPulseRows as $lRow) {
                        $lecturePulseByStudent[(int) $lRow->student_id] = [
                            'lectures_touched' => (int) ($lRow->lectures_touched ?? 0),
                            'lectures_done'    => (int) ($lRow->lectures_done ?? 0),
                            'watched_minutes'  => (int) round(((float) ($lRow->watched_sec ?? 0)) / 60),
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }

            if (isset($existingTables[$tableChk])) {
                try {
                    $chkPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS checkpoints_run,
                                AVG(CASE WHEN status = 'completed' THEN score_percentage ELSE NULL END) AS avg_chk_pct
                         FROM {$tableChk}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($chkPulseRows as $cRow) {
                        $checkpointPulseByStudent[(int) $cRow->student_id] = [
                            'checkpoints_run' => (int) ($cRow->checkpoints_run ?? 0),
                            'avg_chk_pct'     => $cRow->avg_chk_pct !== null ? round((float) $cRow->avg_chk_pct, 1) : null,
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }

            if (isset($existingTables[$tableScores])) {
                try {
                    $scorePulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COUNT(*) AS tests_count,
                                MAX(score_obtained) AS best_score,
                                MAX(max_marks) AS best_max
                         FROM {$tableScores}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($scorePulseRows as $tRow) {
                        $testPulseByStudent[(int) $tRow->student_id] = [
                            'tests_count' => (int) ($tRow->tests_count ?? 0),
                            'best_score'  => $tRow->best_score !== null ? round((float) $tRow->best_score, 1) : null,
                            'best_max'    => $tRow->best_max !== null ? round((float) $tRow->best_max, 0) : null,
                        ];
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }

            if (isset($existingTables[$tableXp])) {
                try {
                    $xpPulseRows = $wpdb->get_results($wpdb->prepare(
                        "SELECT student_id,
                                COALESCE(SUM(CASE WHEN is_reversed = 0 THEN xp_amount ELSE 0 END), 0) AS total_xp
                         FROM {$tableXp}
                         WHERE student_id IN ({$pagePlaceholders})
                         GROUP BY student_id",
                        $pageStudentIds
                    )) ?: [];
                    foreach ($xpPulseRows as $xRow) {
                        $xpPulseByStudent[(int) $xRow->student_id] = (int) ($xRow->total_xp ?? 0);
                    }
                } catch (\Throwable $e) {
                    // Fail safely
                }
            }
        }

        $students = [];
        $studentRows = [];
        foreach ($pagedDirectory as $item) {
            $uObj = $item['user'];
            $sid = (int) $item['id'];
            $students[] = $uObj;

            $dPulse = $doubtsPulseByStudent[$sid] ?? ['open_doubts' => 0, 'total_doubts' => 0];
            $oPulse = $ordersPulseByStudent[$sid] ?? ['orders_count' => 0, 'paid_orders' => 0];
            $pPulse = $parentsPulseByStudent[$sid] ?? [];
            $fPulse = $focusPulseByStudent[$sid] ?? ['focus_sessions' => 0, 'focus_minutes' => 0, 'last_focus_at' => null];
            $sPulse = $streakPulseByStudent[$sid] ?? ['current_streak' => 0, 'last_active_date' => ''];
            $lPulse = $lecturePulseByStudent[$sid] ?? ['lectures_touched' => 0, 'lectures_done' => 0, 'watched_minutes' => 0];
            $cPulse = $checkpointPulseByStudent[$sid] ?? ['checkpoints_run' => 0, 'avg_chk_pct' => null];
            $tPulse = $testPulseByStudent[$sid] ?? ['tests_count' => 0, 'best_score' => null, 'best_max' => null];
            $totalXp = $xpPulseByStudent[$sid] ?? 0;

            $hasCognitiveFlow = (
                $fPulse['focus_sessions'] > 0
                || $lPulse['lectures_touched'] > 0
                || $cPulse['checkpoints_run'] > 0
                || $tPulse['tests_count'] > 0
                || $sPulse['current_streak'] > 0
            );
            if ($dPulse['open_doubts'] > 0) {
                $calibrationState = 'TRIAGE_ALERT';
            } elseif ($hasCognitiveFlow) {
                $calibrationState = 'ACTIVE_FLOW';
            } elseif ((int) $item['active_program_count'] > 0 && empty($item['is_disabled'])) {
                $calibrationState = 'CALIBRATING';
            } else {
                $calibrationState = 'STANDBY';
            }

            $regRaw = (string) ($uObj->user_registered ?? '');
            $regTs = ($regRaw !== '' && $regRaw !== '0000-00-00 00:00:00') ? strtotime($regRaw) : false;

            $studentRows[] = [
                'id'                   => $sid,
                'user'                 => $uObj,
                'display_name'         => $item['display_name'],
                'user_login'           => $item['user_login'],
                'user_email'           => $item['user_email'],
                'class_label'          => $item['class_label'],
                'exam_label'           => $item['exam_label'],
                'exam_stream'          => $item['exam_stream'],
                'is_disabled'          => $item['is_disabled'],
                'is_fixture'           => $item['is_fixture'],
                'active_program_count' => $item['active_program_count'],
                'entitlements'         => $item['entitlements'],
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

        // Fetch and annotate parent-student mappings
        $tableMappings = $wpdb->prefix . 'cnm_parent_student_mappings';
        $mappings = [];
        $realMappingsCount = 0;
        $fixtureMappingsCount = 0;
        $totalMappingsCount = 0;
        if (isset($existingTables[$tableMappings])) {
            $mappings = $wpdb->get_results(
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
                 LIMIT 200"
            ) ?: [];

            foreach ($mappings as $map) {
                $parentIsFixture = self::isFixtureIdentity(
                    (int) ($map->parent_id ?? 0),
                    (string) ($map->parent_login ?? ''),
                    (string) ($map->parent_email ?? '')
                );
                $studentIsFixture = self::isFixtureIdentity(
                    (int) ($map->student_id ?? 0),
                    (string) ($map->student_login ?? ''),
                    (string) ($map->student_email ?? '')
                );
                $map->is_fixture = ($parentIsFixture || $studentIsFixture);
                $map->parent_email = (string) ($map->parent_email ?? '');
                $map->student_email = (string) ($map->student_email ?? '');
                $relRaw = trim((string) ($map->relationship_type ?? ''));
                $map->relationship_label = ucfirst($relRaw !== '' ? $relRaw : 'Parent');

                if ($map->is_fixture) {
                    $fixtureMappingsCount++;
                } else {
                    $realMappingsCount++;
                }
            }

            $totalMappingsCount = count($mappings);
            if ($totalMappingsCount >= 200) {
                $totalMappingsCount = (int) $wpdb->get_var(
                    "SELECT COUNT(*) FROM {$tableMappings} m
                     JOIN {$wpdb->users} u_parent ON m.parent_id = u_parent.ID
                     JOIN {$wpdb->users} u_student ON m.student_id = u_student.ID"
                );
            }
        }

        // Compute lightweight scalar platform telemetry safely in minimal consolidated queries (<= 4 queries total)
        $scalarSelects = [];
        $tableCourses = $wpdb->prefix . 'cnm_courses';
        $realCoursesCount = 0;
        $publishedCoursesCount = 0;
        if (isset($existingTables[$tableCourses])) {
            try {
                $courseSummaryRows = $wpdb->get_results(
                    "SELECT title, slug, status, is_test_fixture FROM {$tableCourses}",
                    ARRAY_A
                ) ?: [];
                foreach ($courseSummaryRows as $cRow) {
                    if (\CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow($cRow)) {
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

        $openDoubtsCount = (int) ($scalarRow['open_doubts'] ?? 0);
        $totalDoubtsCount = (int) ($scalarRow['total_doubts'] ?? 0);
        $totalOrdersCount = (int) ($scalarRow['total_orders'] ?? 0);
        $completedOrdersCount = (int) ($scalarRow['completed_orders'] ?? 0);
        $sharedReviewsCount = (int) ($scalarRow['shared_reviews'] ?? 0);
        $upcomingSessionsCount = (int) ($scalarRow['upcoming_sessions'] ?? 0);
        $totalIdentitiesCount = (int) ($scalarRow['total_identities'] ?? 0);

        $activeEntitlementsCount = isset($existingTables[$tableEntitlements])
            ? (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$tableEntitlements}
                 WHERE status = 'active'
                   AND starts_at <= %s
                   AND (is_unlimited = 1 OR (expires_at IS NOT NULL AND expires_at >= %s))",
                $nowUtc,
                $nowUtc
            ))
            : 0;

        $labsBundle = $this->buildSystemLabsTelemetry($wpdb, $existingTables, $hydratedDirectory);
        $systemLabsTelemetry = $labsBundle['telemetry'];
        $liveLabSignals = $labsBundle['signals'];

        $overviewStats = [
            'real_students'        => $realStudentsCount,
            'real_active_students' => $realActiveStudentsCount,
            'fixture_students'     => $fixtureStudentsCount,
            'disabled_students'    => $disabledRealStudentsCount,
            'total_all_students'   => count($allStudentUsers),
            'active_entitlements'  => $activeEntitlementsCount,
            'program_counts'       => $programCountsReal,
            'program_counts_all'   => $programCountsAll,
            'real_courses'         => $realCoursesCount,
            'published_courses'    => $publishedCoursesCount,
            'open_doubts'          => $openDoubtsCount,
            'total_doubts'         => $totalDoubtsCount,
            'total_orders'         => $totalOrdersCount,
            'completed_orders'     => $completedOrdersCount,
            'shared_reviews'       => $sharedReviewsCount,
            'upcoming_sessions'    => $upcomingSessionsCount,
            'total_identities'     => $totalIdentitiesCount,
            'real_mappings'        => $realMappingsCount,
            'fixture_mappings'     => $fixtureMappingsCount,
            'total_mappings'       => $totalMappingsCount,
        ];

        // Resolve switched student governance state
        $switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
        $switchedStudentName = '';
        $switchedStudentMeta = [
            'id'    => 0,
            'name'  => '',
            'login' => '',
            'exam'  => 'Unset',
            'class' => 'Unset',
        ];
        if ($switchedStudentId > 0) {
            $switchedUser = get_userdata($switchedStudentId);
            if ($switchedUser) {
                $switchedStudentName = (string) $switchedUser->display_name;
                $switchedAcademic = $this->resolveStudentAcademicMeta($switchedStudentId);
                $switchedStudentMeta = [
                    'id'    => $switchedStudentId,
                    'name'  => $switchedStudentName,
                    'login' => (string) $switchedUser->user_login,
                    'exam'  => $switchedAcademic['exam_label'],
                    'class' => $switchedAcademic['class_label'],
                ];
            } else {
                $switchedStudentId = 0;
            }
        }

        $filters = [
            'search'                => $search,
            'program'               => $program,
            'exam'                  => $exam,
            'status'                => $status,
            'show_fixtures'         => $showFixtures,
            'triage'                => $triageOnly,
            'auto_fixture_fallback' => $autoFixtureFallback,
            'updated_student'       => $updatedStudent,
            'inspect_student'       => $inspectStudent,
        ];

        $returnQuery = http_build_query(array_filter([
            'search'        => $search !== '' ? $search : null,
            'page'          => $page > 1 ? $page : null,
            'program'       => $program !== 'all' ? $program : null,
            'exam'          => $exam !== 'all' ? $exam : null,
            'status'        => $status !== 'all' ? $status : null,
            'show_fixtures' => ($showFixtures || ($autoFixtureFallback && $search === '')) ? '1' : null,
            'triage'        => $triageOnly ? '1' : null,
        ], static fn($val) => $val !== null && $val !== ''));

        echo $this->view->render('admin/admin-dashboard', [
            'title'                  => 'CNM // SYSTEM LABS — Founder & 5R Rank Engineering Flight Deck',
            'students'               => $students,
            'studentRows'            => $studentRows,
            'mappings'               => $mappings,
            'overviewStats'          => $overviewStats,
            'systemLabsTelemetry'    => $systemLabsTelemetry,
            'liveLabSignals'         => $liveLabSignals,
            'filters'                => $filters,
            'return_query'           => $returnQuery,
            'search'                 => $search,
            'page'                   => $page,
            'perPage'                => $perPage,
            'totalPages'             => $totalPages,
            'totalStudents'          => $totalStudents,
            'switchedStudentId'      => $switchedStudentId,
            'switchedStudentName'    => $switchedStudentName,
            'switchedStudentMeta'    => $switchedStudentMeta,
            'success_msg'            => isset($_GET['success_msg']) ? sanitize_text_field(wp_unslash($_GET['success_msg'])) : '',
            'error_msg'              => isset($_GET['error_msg']) ? sanitize_text_field(wp_unslash($_GET['error_msg'])) : '',
            'app_css_url'            => $this->assets->getStyleUrl('css/app.css'),
            'admin_overview_css_url' => $this->assets->getStyleUrl('css/admin-overview.css'),
            'app_js_url'             => $this->assets->getScriptUrl('js/app.js'),
            'version'                => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Build real server-side 5R cognitive telemetry and cross-engine live signal stream (zero GET DB writes).
     *
     * @param \wpdb                 $wpdb
     * @param array<string, bool>   $existingTables
     * @param array<int, array>     $hydratedDirectory
     * @return array{telemetry: array<string, int|float>, signals: array<int, array<string, mixed>>}
     */
    protected function buildSystemLabsTelemetry(\wpdb $wpdb, array $existingTables, array $hydratedDirectory): array {
        $neetScholars = 0;
        $jeeScholars = 0;
        $unsetStreamScholars = 0;
        foreach ($hydratedDirectory as $row) {
            if (!empty($row['is_fixture'])) {
                continue;
            }
            $stream = (string) ($row['exam_stream'] ?? '');
            if ($stream === 'NEET') {
                $neetScholars++;
            } elseif ($stream === 'JEE') {
                $jeeScholars++;
            } else {
                $unsetStreamScholars++;
            }
        }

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

        // Single UNION ALL query fetching latest 3 real-user events per 5R engine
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
                        'is_fixture'   => self::isFixtureIdentity($sid, $sLogin, $sEmail),
                        'time_ago'     => $timeAgo,
                    ];
                }
            } catch (\Throwable $e) {
                $signals = [];
            }
        }

        return [
            'telemetry' => [
                'neet_scholars'          => $neetScholars,
                'jee_scholars'           => $jeeScholars,
                'unset_stream_scholars'  => $unsetStreamScholars,
                'focus_blocks_total'     => (int) ($focusAgg['cnt'] ?? 0),
                'focus_hours_total'      => round(((float) ($focusAgg['sec'] ?? 0)) / 3600, 1),
                'active_focus_now'       => (int) ($labScalars['active_focus_now'] ?? 0),
                'lecture_sessions_total' => (int) ($lecAgg['cnt'] ?? 0),
                'concept_hours_watched'  => round(((float) ($lecAgg['sec'] ?? 0)) / 3600, 1),
                'lectures_completed'     => (int) ($lecAgg['done'] ?? 0),
                'checkpoint_runs_total'  => (int) ($chkAgg['cnt'] ?? 0),
                'checkpoint_avg_accuracy'=> round((float) ($chkAgg['avg_pct'] ?? 0), 1),
                'questions_solved_total' => (int) ($chkAgg['solved'] ?? 0),
                'verified_tests_total'   => (int) ($labScalars['verified_tests_total'] ?? 0),
                'mock_autopsies_total'   => (int) ($labScalars['mock_autopsies_total'] ?? 0),
                'planner_states_total'   => (int) ($labScalars['planner_states_total'] ?? 0),
                'wins_vaulted_total'     => (int) ($labScalars['wins_vaulted_total'] ?? 0),
                'xp_awarded_total'       => (int) ($labScalars['xp_awarded_total'] ?? 0),
                'peak_streak_days'       => (int) ($labScalars['peak_streak_days'] ?? 0),
            ],
            'signals' => $signals,
        ];
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/admin/omnibar
     * Read-only Ctrl+K operator omnibar search across students and courses (manage_options only, zero DB writes).
     *
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response|\WP_Error
     */
    public function omnibarSearch(\WP_REST_Request $request) {
        if (!is_user_logged_in() || get_current_user_id() <= 0) {
            return new \WP_Error(
                'rest_not_logged_in',
                'Authentication required.',
                ['status' => 401]
            );
        }

        if (!current_user_can('manage_options')) {
            return new \WP_Error(
                'rest_forbidden',
                'Administrator privileges required.',
                ['status' => 403]
            );
        }

        global $wpdb;

        $rawQ = $request->get_param('q');
        if ($rawQ === null && isset($_GET['q'])) {
            $rawQ = wp_unslash($_GET['q']);
        }
        $q = is_scalar($rawQ) ? trim(sanitize_text_field((string) $rawQ)) : '';

        $exactId = 0;
        if ($q !== '' && preg_match('/^#?(\d+)$/', $q, $idMatch)) {
            $exactId = (int) $idMatch[1];
        }

        $allStudentUsers = get_users([
            'role'    => 'student',
            'orderby' => 'ID',
            'order'   => 'DESC',
        ]);

        $selectedUsers = [];
        if ($q === '') {
            $realCandidates = [];
            foreach ($allStudentUsers as $u) {
                if (!self::isFixtureStudent($u)) {
                    $realCandidates[] = $u;
                }
            }
            $realCandidateIds = array_map(static fn($u): int => (int) $u->ID, $realCandidates);
            if (!empty($realCandidateIds)) {
                update_meta_cache('user', $realCandidateIds);
            }
            foreach ($realCandidates as $u) {
                if ((int) get_user_meta((int) $u->ID, 'cnm_account_disabled', true) !== 1) {
                    $selectedUsers[] = $u;
                    if (count($selectedUsers) >= 6) {
                        break;
                    }
                }
            }
        } else {
            $exactReal = [];
            $realMatches = [];
            $exactFixtures = [];
            $fixtureMatches = [];

            foreach ($allStudentUsers as $u) {
                $uid = (int) $u->ID;
                $isExact = ($exactId > 0 && $uid === $exactId);
                $matched = $isExact
                    || stripos((string) $u->display_name, $q) !== false
                    || stripos((string) $u->user_login, $q) !== false
                    || stripos((string) ($u->user_nicename ?? ''), $q) !== false
                    || stripos((string) $u->user_email, $q) !== false;

                if (!$matched) {
                    continue;
                }

                if (self::isFixtureStudent($u)) {
                    if ($isExact) {
                        $exactFixtures[] = $u;
                    } else {
                        $fixtureMatches[] = $u;
                    }
                } else {
                    if ($isExact) {
                        $exactReal[] = $u;
                    } else {
                        $realMatches[] = $u;
                    }
                }
            }

            $selectedUsers = array_slice(
                array_merge($exactReal, $realMatches, $exactFixtures, $fixtureMatches),
                0,
                8
            );
            $selectedIds = array_map(static fn($u): int => (int) $u->ID, $selectedUsers);
            if (!empty($selectedIds)) {
                update_meta_cache('user', $selectedIds);
            }
        }

        $cnmLike = $wpdb->esc_like($wpdb->prefix . 'cnm_') . '%';
        $foundTables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $cnmLike)) ?: [];
        $existingTables = array_fill_keys($foundTables, true);

        $selectedStudentIds = array_values(array_unique(array_map(
            static fn($u): int => (int) $u->ID,
            $selectedUsers
        )));
        $entRowsByStudent = [];
        $tableEntitlements = $wpdb->prefix . 'cnm_entitlements';
        if (!empty($selectedStudentIds) && isset($existingTables[$tableEntitlements])) {
            $placeholders = implode(',', array_fill(0, count($selectedStudentIds), '%d'));
            $rawEntRows = $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$tableEntitlements} WHERE student_id IN ({$placeholders}) ORDER BY id DESC",
                $selectedStudentIds
            )) ?: [];
            foreach ($rawEntRows as $eRow) {
                $entRowsByStudent[(int) $eRow->student_id][] = $eRow;
            }
        }

        $nowUtc = current_time('mysql', 1);
        $nowUtcTs = strtotime($nowUtc . ' UTC') ?: time();

        $studentsPayload = [];
        foreach ($selectedUsers as $u) {
            $uid = (int) $u->ID;
            $academicMeta = $this->resolveStudentAcademicMeta($uid);
            $entSummary = $this->buildStudentEntitlementSummary(
                $uid,
                $entRowsByStudent[$uid] ?? [],
                $nowUtc,
                $nowUtcTs,
                null
            );
            $activePrograms = [];
            foreach (self::CANONICAL_PROGRAMS as $progCode) {
                if (!empty($entSummary['entitlements'][$progCode]['active'])) {
                    $activePrograms[] = strtoupper($progCode);
                }
            }

            $studentsPayload[] = [
                'id'              => $uid,
                'name'            => (string) ($u->display_name !== '' ? $u->display_name : $u->user_login),
                'login'           => (string) $u->user_login,
                'email'           => (string) $u->user_email,
                'exam_label'      => $academicMeta['exam_label'],
                'class_label'     => $academicMeta['class_label'],
                'is_fixture'      => self::isFixtureStudent($u),
                'is_disabled'     => ((int) get_user_meta($uid, 'cnm_account_disabled', true) === 1),
                'active_programs' => $activePrograms,
                'inspect_url'     => home_url('/admin?search=' . rawurlencode('#' . $uid) . '&inspect_student=' . $uid),
            ];
        }

        $coursesPayload = [];
        $tableCourses = $wpdb->prefix . 'cnm_courses';
        try {
            $coursesTableExists = isset($existingTables[$tableCourses]);

            if ($coursesTableExists) {
                if ($q === '') {
                    $rawCourseRows = $wpdb->get_results(
                        "SELECT id, title, slug, product_code, status, is_test_fixture
                         FROM {$tableCourses}
                         WHERE is_test_fixture = 0
                         ORDER BY CASE WHEN status = 'published' THEN 0 ELSE 1 END, sort_order ASC, id DESC
                         LIMIT 40",
                        ARRAY_A
                    ) ?: [];
                    $courseRows = [];
                    foreach ($rawCourseRows as $cr) {
                        if (\CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow($cr)) {
                            continue;
                        }
                        $courseRows[] = $cr;
                        if (count($courseRows) >= 4) {
                            break;
                        }
                    }
                } else {
                    $likeQ = '%' . $wpdb->esc_like($q) . '%';
                    if ($exactId > 0) {
                        $courseRows = $wpdb->get_results($wpdb->prepare(
                            "SELECT id, title, slug, product_code, status, is_test_fixture
                             FROM {$tableCourses}
                             WHERE id = %d OR title LIKE %s OR slug LIKE %s
                             ORDER BY is_test_fixture ASC, CASE WHEN id = %d THEN 0 ELSE 1 END, CASE WHEN status = 'published' THEN 0 ELSE 1 END, id DESC
                             LIMIT 6",
                            $exactId,
                            $likeQ,
                            $likeQ,
                            $exactId
                        ), ARRAY_A) ?: [];
                    } else {
                        $courseRows = $wpdb->get_results($wpdb->prepare(
                            "SELECT id, title, slug, product_code, status, is_test_fixture
                             FROM {$tableCourses}
                             WHERE title LIKE %s OR slug LIKE %s
                             ORDER BY is_test_fixture ASC, CASE WHEN status = 'published' THEN 0 ELSE 1 END, id DESC
                             LIMIT 6",
                            $likeQ,
                            $likeQ
                        ), ARRAY_A) ?: [];
                    }
                }

                foreach ($courseRows as $c) {
                    $cid = (int) ($c['id'] ?? 0);
                    $prodLower = strtolower((string) ($c['product_code'] ?? ''));
                    $coursesPayload[] = [
                        'id'             => $cid,
                        'title'          => (string) ($c['title'] ?? ''),
                        'slug'           => (string) ($c['slug'] ?? ''),
                        'product_code'   => strtoupper($prodLower),
                        'status'         => (string) ($c['status'] ?? 'draft'),
                        'is_fixture'     => \CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow($c),
                        'curriculum_url' => home_url('/admin/courses?search=' . rawurlencode('#' . $cid)),
                        'studio_url'     => $prodLower === 'reconnect'
                            ? home_url('/admin/reconnect-authoring')
                            : home_url('/admin/courses'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Fail safely without interrupting student omnibar search
        }

        $response = new \WP_REST_Response([
            'success'           => true,
            'query'             => $q,
            'students'          => $studentsPayload,
            'courses'           => $coursesPayload,
            'switch_action_url' => home_url('/admin/switch'),
            'switch_nonce'      => wp_create_nonce('cnm_admin_switch_action'),
        ], 200);
        $response->header('Cache-Control', 'no-store, no-cache, must-revalidate, private');

        return $response;
    }

    /**
     * POST /admin/switch
     */
    public function switchStudent(): void {
        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to switch student context.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_switch_nonce']) || !wp_verify_nonce($_POST['cnm_admin_switch_nonce'], 'cnm_admin_switch_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
        $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $isSsl = function_exists('is_ssl') && is_ssl();
        $cookiePath = (defined('COOKIEPATH') && COOKIEPATH) ? COOKIEPATH : '/';
        $cookieDomain = (defined('COOKIE_DOMAIN') && COOKIE_DOMAIN) ? COOKIE_DOMAIN : '';

        if ($studentId > 0) {
            $student = get_userdata($studentId);
            if ($student && in_array('student', $student->roles, true)) {
                $this->recordImpersonationAuditLog($actorId, $studentId, 'switch_start');
                setcookie('cnm_admin_switched_student_id', (string) $studentId, [
                    'expires'  => time() + 3600 * 4,
                    'path'     => $cookiePath,
                    'domain'   => $cookieDomain,
                    'secure'   => $isSsl,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
                wp_redirect(home_url('/dashboard'));
                exit;
            }
        }

        // Switch back/clear switched cookie
        $previousTargetId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
        $this->recordImpersonationAuditLog($actorId, $previousTargetId, 'switch_clear');
        setcookie('cnm_admin_switched_student_id', '', [
            'expires'  => time() - 3600,
            'path'     => $cookiePath,
            'domain'   => $cookieDomain,
            'secure'   => $isSsl,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        wp_redirect(home_url('/admin'));
        exit;
    }

    /**
     * Audit-log admin student impersonation start/clear events with actor, target, timestamp, IP, and User-Agent.
     */
    protected function recordImpersonationAuditLog(int $actorId, int $targetStudentId, string $event): void {
        $timestamp = function_exists('current_time') ? (string) current_time('mysql', true) : gmdate('Y-m-d H:i:s');
        $ipAddress = function_exists('sanitize_text_field')
            ? sanitize_text_field((string) ($_SERVER['REMOTE_ADDR'] ?? ''))
            : substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
        $rawUa = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $userAgent = substr(
            function_exists('sanitize_text_field') ? sanitize_text_field($rawUa) : $rawUa,
            0,
            255
        );

        $entry = [
            'event'             => $event,
            'actor_id'          => $actorId,
            'target_student_id' => $targetStudentId,
            'timestamp'         => $timestamp,
            'ip_address'        => $ipAddress,
            'user_agent'        => $userAgent,
        ];

        error_log('[CNM AUDIT] admin_impersonation ' . (string) wp_json_encode($entry));

        if (function_exists('get_option') && function_exists('update_option')) {
            $logs = get_option('cnm_admin_impersonation_audit_log', []);
            if (!is_array($logs)) {
                $logs = [];
            }
            $logs[] = $entry;
            if (count($logs) > 500) {
                $logs = array_slice($logs, -500);
            }
            update_option('cnm_admin_impersonation_audit_log', $logs, false);
        }
    }

    /**
     * POST /admin/create-student
     */
    public function createStudent(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to create students.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_create_student_nonce']) || !wp_verify_nonce($_POST['cnm_admin_create_student_nonce'], 'cnm_admin_create_student_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $password = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';

        if (empty($name) || empty($email) || empty($password)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Name, email and password are required fields.')));
            exit;
        }

        if (strlen($name) < 2 || strlen($name) > 100) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name must be between 2 and 100 characters.')));
            exit;
        }

        if (!preg_match('/^[a-zA-Z\s\-\'\.]+$/', $name)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Full Name can only contain letters, spaces, hyphens, periods, and apostrophes.')));
            exit;
        }

        if (!is_email($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Please enter a valid email address.')));
            exit;
        }

        if (email_exists($email)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('User with this email already exists.')));
            exit;
        }

        if (strlen($password) < 8) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Password must be at least 8 characters long.')));
            exit;
        }

        // Resolve multi-program selection (access_programs[]) with 100% legacy fallback to access_level
        $postedPrograms = (isset($_POST['access_programs']) && is_array($_POST['access_programs']))
            ? array_values(array_intersect(
                array_map('sanitize_key', wp_unslash($_POST['access_programs'])),
                self::ALL_ENTITLEMENT_KEYS
            ))
            : [];
        $legacyLevel = isset($_POST['access_level']) ? sanitize_key(wp_unslash($_POST['access_level'])) : '';

        if (!empty($postedPrograms)) {
            $hasFull = in_array('full_cnm', $postedPrograms, true)
                || count(array_intersect(self::CANONICAL_PROGRAMS, $postedPrograms)) === 5;
            $reconnect = ($hasFull || in_array('reconnect', $postedPrograms, true)) ? 1 : 0;
            $reinforce = ($hasFull || in_array('reinforce', $postedPrograms, true)) ? 1 : 0;
            $refocus   = ($hasFull || in_array('refocus', $postedPrograms, true)) ? 1 : 0;
            $rewire    = ($hasFull || in_array('rewire', $postedPrograms, true)) ? 1 : 0;
            $rise      = ($hasFull || in_array('rise', $postedPrograms, true)) ? 1 : 0;
            $full      = ($reconnect && $reinforce && $refocus && $rewire && $rise) ? 1 : 0;
        } elseif ($legacyLevel !== '' && in_array($legacyLevel, ['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full', 'full_cnm'], true)) {
            $full      = ($legacyLevel === 'full' || $legacyLevel === 'full_cnm') ? 1 : 0;
            $reconnect = ($legacyLevel === 'reconnect' || $full) ? 1 : 0;
            $reinforce = ($legacyLevel === 'reinforce' || $full) ? 1 : 0;
            $refocus   = ($legacyLevel === 'refocus'   || $full) ? 1 : 0;
            $rewire    = ($legacyLevel === 'rewire'    || $full) ? 1 : 0;
            $rise      = ($legacyLevel === 'rise'      || $full) ? 1 : 0;
        } else {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Please select at least one program entitlement for student provisioning.')));
            exit;
        }

        if (!$reconnect && !$reinforce && !$refocus && !$rewire && !$rise) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Please select at least one program entitlement for student provisioning.')));
            exit;
        }

        $duration_type = isset($_POST['duration_type']) ? sanitize_text_field(wp_unslash($_POST['duration_type'])) : '';
        $expires_at = !empty($_POST['expires_at']) ? sanitize_text_field(wp_unslash($_POST['expires_at'])) : '';

        // Explicit duration choice is required; do NOT default omitted duration to lifetime!
        if (empty($duration_type)) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Explicit duration choice (Lifetime/Unlimited or Finite Expiry) is required for student provisioning.')));
            exit;
        }

        if ($duration_type === 'finite') {
            if (empty($expires_at)) {
                wp_redirect(home_url('/admin?error_msg=' . urlencode('Finite access requires an explicit expiration date.')));
                exit;
            }
            $ts = strtotime($expires_at);
            if ($ts === false || $ts <= time()) {
                wp_redirect(home_url('/admin?error_msg=' . urlencode('Expiration date must be a valid future date.')));
                exit;
            }
            $is_unlimited = false;
            $normalized_expiry = gmdate('Y-m-d H:i:s', $ts);
        } elseif ($duration_type === 'unlimited') {
            $is_unlimited = true;
            $normalized_expiry = null;
        } else {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Invalid duration choice selected.')));
            exit;
        }

        $username = sanitize_user(current(explode('@', $email)));
        if ($username === '' || username_exists($username)) {
            $base = $username !== '' ? $username : 'student';
            $username = $base . '_' . wp_rand(100, 999);
            while (username_exists($username)) {
                $username = $base . '_' . wp_rand(1000, 9999);
            }
        }

        $userId = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'display_name' => $name,
            'user_pass'    => $password,
            'role'         => 'student',
        ]);

        if (is_wp_error($userId)) {
            error_log('[CNM AdminController::createStudent] ' . $userId->get_error_message());
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Unable to create student user account. Please verify the submitted details and try again.')));
            exit;
        }

        // Persist optional academic cohort metadata (target_exam & class_level)
        $rawTargetExam = isset($_POST['target_exam']) ? trim(sanitize_text_field(wp_unslash($_POST['target_exam']))) : '';
        if ($rawTargetExam !== '' && !in_array(strtolower($rawTargetExam), ['unset', 'none', 'n/a'], true)) {
            $canonicalStream = '';
            if (stripos($rawTargetExam, 'neet') !== false) {
                $canonicalStream = 'NEET';
            } elseif (stripos($rawTargetExam, 'jee') !== false) {
                $canonicalStream = 'JEE';
            } else {
                $canonicalStream = $rawTargetExam;
            }
            update_user_meta($userId, 'cnm_target_exam', $canonicalStream);
            update_user_meta($userId, 'cnm_dream_target', $rawTargetExam);
        }

        $rawClassLevel = isset($_POST['class_level']) ? trim(sanitize_text_field(wp_unslash($_POST['class_level']))) : '';
        if ($rawClassLevel !== '' && !in_array(strtolower($rawClassLevel), ['unset', 'none', 'n/a'], true)) {
            $clLower = strtolower($rawClassLevel);
            if (in_array($clLower, ['11', 'class 11', '11th'], true)) {
                $normalizedClass = '11';
            } elseif (in_array($clLower, ['12', 'class 12', '12th'], true)) {
                $normalizedClass = '12';
            } elseif (in_array($clLower, ['dropper', '13', 'class 13', 'repeater', 'dropper / repeater'], true)) {
                $normalizedClass = 'Dropper';
            } else {
                $normalizedClass = $rawClassLevel;
            }
            update_user_meta($userId, 'cnm_class', $normalizedClass);
        }

        // Assign product access via EntitlementRepository & legacy usermeta
        $entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();
        $actorId = get_current_user_id();

        $grantOpts = [
            'source'       => 'admin_grant',
            'is_unlimited' => $is_unlimited,
            'actor_id'     => $actorId,
            'reason'       => 'Initial student provisioning',
        ];
        if (!$is_unlimited) {
            $grantOpts['expires_at'] = $normalized_expiry;
        }

        $acquiredLock = $entitlementRepo->acquireLock($userId, 5);
        $entitlementRepo->beginTransaction();
        try {
            if ($full) {
                $entitlementRepo->grantEntitlement($userId, 'full_cnm', $grantOpts);
            }
            if ($reconnect) {
                $entitlementRepo->grantEntitlement($userId, 'reconnect', $grantOpts);
            }
            if ($reinforce) {
                $entitlementRepo->grantEntitlement($userId, 'reinforce', $grantOpts);
            }
            if ($refocus) {
                $entitlementRepo->grantEntitlement($userId, 'refocus', $grantOpts);
            }
            if ($rewire) {
                $entitlementRepo->grantEntitlement($userId, 'rewire', $grantOpts);
            }
            if ($rise) {
                $entitlementRepo->grantEntitlement($userId, 'rise', $grantOpts);
            }
            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            error_log('[CNM AdminController::createStudent] ' . $e->getMessage());
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Failed to assign student entitlements. Please verify duration terms and try again.')));
            exit;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        update_user_meta($userId, 'cnm_access_reconnect', $reconnect);
        update_user_meta($userId, 'cnm_access_reinforce', $reinforce);
        update_user_meta($userId, 'cnm_access_refocus', $refocus);
        update_user_meta($userId, 'cnm_access_rewire', $rewire);
        update_user_meta($userId, 'cnm_access_rise', $rise);
        update_user_meta($userId, 'cnm_access_full_cnm', $full);

        wp_redirect(home_url('/admin?success_msg=' . urlencode("Student account for {$name} successfully provisioned!")));
        exit;
    }

    /**
     * POST /admin/permissions
     */
    public function updatePermissions(): void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_redirect(home_url('/admin'));
            exit;
        }

        if (!current_user_can('manage_options')) {
            wp_die(
                'Access Denied. Administrator privileges required to update student permissions.',
                'Unauthorized Access',
                ['response' => 403]
            );
        }

        if (!isset($_POST['cnm_admin_permissions_nonce']) || !wp_verify_nonce($_POST['cnm_admin_permissions_nonce'], 'cnm_admin_permissions_action')) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode('Security check failed. Please refresh the page and try again.')));
            exit;
        }

        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
        if ($studentId <= 0) {
            wp_redirect(home_url('/admin'));
            exit;
        }

        $rawReturnQuery = isset($_POST['return_query']) && is_scalar($_POST['return_query'])
            ? (string) wp_unslash($_POST['return_query'])
            : '';
        $returnArgs = $this->parseSafeReturnQuery($rawReturnQuery);

        $new_password = isset($_POST['new_password']) ? (string) wp_unslash($_POST['new_password']) : '';
        if ($new_password !== '' && strlen($new_password) < 8) {
            $errArgs = array_merge($returnArgs, [
                'updated_student' => $studentId,
                'error_msg'       => 'New password must be at least 8 characters long.',
            ]);
            wp_redirect(home_url('/admin?' . http_build_query($errArgs)));
            exit;
        }

        $actorId = get_current_user_id();

        // Check for options if provided (e.g. finite expiry or unlimited)
        $options = [];
        $defaultDuration = isset($_POST['default_duration_type']) ? sanitize_text_field(wp_unslash($_POST['default_duration_type'])) : '';
        $defaultExpires  = !empty($_POST['default_expires_at']) ? sanitize_text_field(wp_unslash($_POST['default_expires_at'])) : '';

        foreach (['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full_cnm'] as $prod) {
            $prodDuration = isset($_POST["access_{$prod}_duration_type"]) ? sanitize_text_field(wp_unslash($_POST["access_{$prod}_duration_type"])) : $defaultDuration;
            $prodExpires  = !empty($_POST["access_{$prod}_expires_at"]) ? sanitize_text_field(wp_unslash($_POST["access_{$prod}_expires_at"])) : $defaultExpires;

            if ($prodDuration === 'unlimited' || (isset($_POST["access_{$prod}_is_unlimited"]) && $_POST["access_{$prod}_is_unlimited"] === '1')) {
                $options[$prod]['duration_type'] = 'unlimited';
                $options[$prod]['is_unlimited'] = true;
                $options[$prod]['expires_at'] = null;
            } elseif ($prodDuration === 'finite' || (!empty($prodExpires) && $prodDuration !== 'preserve')) {
                $options[$prod]['duration_type'] = 'finite';
                $options[$prod]['is_unlimited'] = false;
                $options[$prod]['expires_at'] = sanitize_text_field($prodExpires);
            } else {
                $options[$prod]['duration_type'] = 'preserve';
            }
        }

        $safeErrorMsg = null;
        try {
            $this->syncStudentPermissions($studentId, [
                'rewire'    => isset($_POST['access_rewire']) ? 1 : 0,
                'refocus'   => isset($_POST['access_refocus']) ? 1 : 0,
                'rise'      => isset($_POST['access_rise']) ? 1 : 0,
                'reconnect' => isset($_POST['access_reconnect']) ? 1 : 0,
                'reinforce' => isset($_POST['access_reinforce']) ? 1 : 0,
                'full_cnm'  => isset($_POST['access_full_cnm']) ? 1 : 0,
            ], $actorId, $options);

            // Toggle account status (active/disabled)
            $disabled = isset($_POST['account_disabled']) ? 1 : 0;
            update_user_meta($studentId, 'cnm_account_disabled', $disabled);
            if ($disabled && class_exists('\WP_Session_Tokens')) {
                \WP_Session_Tokens::get_instance($studentId)->destroy_all();
            }

            // Manually reset password if field is populated
            if ($new_password !== '') {
                wp_set_password($new_password, $studentId);
            }
        } catch (\Throwable $e) {
            error_log('[CNM AdminController::updatePermissions] ' . $e->getMessage());
            $safeErrorMsg = 'Unable to update student permissions. Please verify the selected access terms and try again.';
            if ($e instanceof \InvalidArgumentException) {
                $msgLower = strtolower($e->getMessage());
                if (str_contains($msgLower, 'duration') || str_contains($msgLower, 'expires_at') || str_contains($msgLower, 'unlimited')) {
                    $safeErrorMsg = 'Explicit duration terms (Unlimited or Finite future expiry date) are required when granting new program access.';
                } elseif (str_contains($msgLower, 'later than') || str_contains($msgLower, 'invalid date')) {
                    $safeErrorMsg = 'Expiration date must be a valid future date.';
                } elseif (str_contains($msgLower, 'capability') || str_contains($msgLower, 'authorized')) {
                    $safeErrorMsg = 'Administrator privileges are required to modify student permissions.';
                }
            }
        }

        if ($safeErrorMsg !== null) {
            $errArgs = array_merge($returnArgs, [
                'updated_student' => $studentId,
                'error_msg'       => $safeErrorMsg,
            ]);
            wp_redirect(home_url('/admin?' . http_build_query($errArgs)));
            exit;
        }

        $okArgs = array_merge($returnArgs, [
            'updated_student' => $studentId,
            'success_msg'     => 'Student permissions and details successfully updated!',
        ]);
        wp_redirect(home_url('/admin?' . http_build_query($okArgs)));
        exit;
    }

    /**
     * Synchronize student permissions between legacy usermeta and authoritative entitlements.
     * Protects the entire multi-product synchronization with advisory locking and atomic transaction.
     *
     * @param int   $studentId
     * @param array $permissions Map of product codes ('rise', 'rewire', 'refocus', 'full_cnm') to bool/int.
     * @param int   $actorId
     * @param array $options Optional duration options per product or globally.
     * @return array
     */
    public function syncStudentPermissions(int $studentId, array $permissions, int $actorId = 0, array $options = []): array {
        if ($studentId <= 0) {
            return [];
        }

        $actorId = $actorId ?: get_current_user_id();
        if ($actorId <= 0 || !user_can($actorId, 'manage_options')) {
            throw new \InvalidArgumentException("Actor {$actorId} lacks administrative capability (manage_options).");
        }

        $entitlementRepo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class) ?: new \CNM\Dashboard\Database\EntitlementRepository();

        $rewire = !empty($permissions['rewire']) ? 1 : 0;
        $refocus = !empty($permissions['refocus']) ? 1 : 0;
        $rise = !empty($permissions['rise']) ? 1 : 0;
        $reconnect = !empty($permissions['reconnect']) ? 1 : 0;
        $reinforce = !empty($permissions['reinforce']) ? 1 : 0;
        $full = !empty($permissions['full_cnm']) ? 1 : 0;

        // All 5 canonical programs required for full_cnm package
        if (!$rewire || !$refocus || !$rise || !$reconnect || !$reinforce) {
            $full = 0;
        }

        $targetMap = [
            'rewire'    => $rewire,
            'refocus'   => $refocus,
            'rise'      => $rise,
            'reconnect' => $reconnect,
            'reinforce' => $reinforce,
            'full_cnm'  => $full,
        ];

        // Hold student mutation lock through the actual outer transaction commit/rollback
        $acquiredLock = $entitlementRepo->acquireLock($studentId, 5);
        $entitlementRepo->beginTransaction();
        try {
            $existingEntitlements = $entitlementRepo->getEntitlements($studentId);

            foreach ($targetMap as $product => $targetActive) {
                // Find direct entitlement records for this specific product
                $directActive = null;
                $directRevoked = null;
                foreach ($existingEntitlements as $ent) {
                    if ($ent['product_code'] === $product) {
                        if ($ent['status'] === 'active') {
                            $directActive = $ent;
                        } elseif (in_array($ent['status'], ['revoked', 'suspended'], true)) {
                            $directRevoked = $ent;
                        }
                    }
                }

                $productOpts = $options[$product] ?? $options ?? [];
                $durationType = $productOpts['duration_type'] ?? '';
                $hasDeliberateChange = ($durationType === 'unlimited' || $durationType === 'finite');
                if (!$hasDeliberateChange && (isset($productOpts['is_unlimited']) || !empty($productOpts['expires_at']))) {
                    if ($durationType !== 'preserve') {
                        $hasDeliberateChange = true;
                    }
                }

                if ($targetActive && !$directActive) {
                    if ($directRevoked) {
                        // Re-enabling revoked/suspended access must use an intentional, authorised, audited reinstatement operation
                        $entitlementRepo->reinstateEntitlement(
                            $studentId,
                            $product,
                            $actorId,
                            "Admin reinstated {$product} via switchboard",
                            ['source' => $directRevoked['source'] ?? 'admin_grant']
                        );

                        if ($hasDeliberateChange) {
                            $amendTerms = [];
                            if (isset($productOpts['is_unlimited'])) {
                                $amendTerms['is_unlimited'] = (bool)$productOpts['is_unlimited'];
                            }
                            if (!empty($productOpts['expires_at'])) {
                                $amendTerms['expires_at'] = $productOpts['expires_at'];
                            }
                            $entitlementRepo->amendEntitlement(
                                $studentId,
                                $product,
                                $amendTerms,
                                $actorId,
                                "Admin updated terms upon reinstatement"
                            );
                        }
                    } else {
                        // Require an explicit duration choice for new access! Do NOT default omitted duration to lifetime!
                        if ($durationType === 'preserve' || (!isset($productOpts['is_unlimited']) && empty($productOpts['expires_at']))) {
                            throw new \InvalidArgumentException("Explicit duration choice (finite with valid expiry or unlimited) is required when granting access to {$product}.");
                        }

                        $isUnlimited = !empty($productOpts['is_unlimited']);
                        $expiresAt = !empty($productOpts['expires_at']) ? $productOpts['expires_at'] : null;

                        if (!$isUnlimited && empty($expiresAt)) {
                            throw new \InvalidArgumentException("Finite grant for {$product} requires an explicit expires_at.");
                        }

                        $grantData = [
                            'source'       => 'admin_grant',
                            'is_unlimited' => $isUnlimited,
                            'actor_id'     => $actorId,
                            'reason'       => "Admin granted {$product} via switchboard"
                        ];
                        if (!$isUnlimited) {
                            $grantData['expires_at'] = $expiresAt;
                        }
                        if (!empty($productOpts['starts_at'])) {
                            $grantData['starts_at'] = $productOpts['starts_at'];
                        }

                        $entitlementRepo->grantEntitlement($studentId, $product, $grantData);
                    }
                } elseif (!$targetActive && $directActive) {
                    // Deliberate revocation: audited operation with explicit reason
                    $entitlementRepo->revokeEntitlement($studentId, $product, $actorId, "Admin revoked {$product} via switchboard");
                } elseif ($targetActive && $directActive) {
                    // Active direct entitlement: preserve terms by default unless deliberate duration change requested
                    if ($hasDeliberateChange) {
                        $amendTerms = [];
                        if (isset($productOpts['is_unlimited']) && $productOpts['is_unlimited']) {
                            $amendTerms['is_unlimited'] = true;
                            $amendTerms['expires_at'] = null;
                        } elseif (!empty($productOpts['expires_at'])) {
                            $amendTerms['is_unlimited'] = false;
                            $amendTerms['expires_at'] = $productOpts['expires_at'];
                        }
                        if (!empty($amendTerms)) {
                            $entitlementRepo->amendEntitlement(
                                $studentId,
                                $product,
                                $amendTerms,
                                $actorId,
                                "Admin updated terms via switchboard"
                            );
                        }
                    }
                }

                // Keep legacy metadata consistent with successfully persisted access
                update_user_meta($studentId, 'cnm_access_' . $product, $entitlementRepo->hasAccess($studentId, $product) ? 1 : 0);
            }

            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            throw $e;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        return [
            'rewire'    => $entitlementRepo->hasAccess($studentId, 'rewire') ? 1 : 0,
            'refocus'   => $entitlementRepo->hasAccess($studentId, 'refocus') ? 1 : 0,
            'rise'      => $entitlementRepo->hasAccess($studentId, 'rise') ? 1 : 0,
            'reconnect' => $entitlementRepo->hasAccess($studentId, 'reconnect') ? 1 : 0,
            'reinforce' => $entitlementRepo->hasAccess($studentId, 'reinforce') ? 1 : 0,
            'full_cnm'  => $entitlementRepo->hasAccess($studentId, 'full_cnm') ? 1 : 0,
        ];
    }
}
