<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService;
use CNM\Dashboard\Services\Admin\AdminOverviewService;
use CNM\Dashboard\Services\Admin\AdminCrmService;

/**
 * Controller managing administrative switcher dashboards, SQL-paginated CRM directory,
 * Student 360° dossiers, saved segments, bulk actions, and omnibar search.
 */
class AdminController {
    protected View $view;
    protected AssetManager $assets;
    protected AdminSchemaDiscoveryService $schemaDiscovery;
    protected AdminOverviewService $overviewService;
    protected AdminCrmService $crmService;

    /**
     * Constructor.
     */
    public function __construct(
        View $view,
        AssetManager $assets,
        ?AdminOverviewService $overviewService = null,
        ?AdminCrmService $crmService = null,
        ?AdminSchemaDiscoveryService $schemaDiscovery = null
    ) {
        $this->view = $view;
        $this->assets = $assets;
        $this->schemaDiscovery = $schemaDiscovery ?? (cnm_app(AdminSchemaDiscoveryService::class) ?: new AdminSchemaDiscoveryService());
        $this->overviewService = $overviewService ?? (cnm_app(AdminOverviewService::class) ?: new AdminOverviewService($this->schemaDiscovery));
        $this->crmService = $crmService ?? (cnm_app(AdminCrmService::class) ?: new AdminCrmService($this->schemaDiscovery));
    }

    /**
     * Canonical 5R programs and package keys in authoritative baseline order.
     */
    protected const CANONICAL_PROGRAMS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise'];
    protected const ALL_ENTITLEMENT_KEYS = ['reconnect', 'reinforce', 'refocus', 'rewire', 'rise', 'full_cnm'];

    /**
     * Determine whether a student user belongs to automated CI/demo fixtures rather than the real cohort.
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
            'cnm_scale_stu_',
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
     * Public static adapter for resolving cached academic cohort metadata.
     *
     * @return array{class_label: string, exam_label: string, exam_stream: string}
     */
    public static function resolveStudentAcademicMetaForUser(int $userId): array {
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
            $candidate = self::extractReadableExamLabelStatic($src);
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

    protected function resolveStudentAcademicMeta(int $userId): array {
        return self::resolveStudentAcademicMetaForUser($userId);
    }

    protected static function extractReadableExamLabelStatic($rawValue): string {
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
     * Evaluate batched entitlement rows for a student.
     *
     * @param int                                                $studentId
     * @param array<int, object>                                 $studentEntRows
     * @param string                                             $nowUtc
     * @param int                                                $nowUtcTs
     * @param \CNM\Dashboard\Database\EntitlementRepository|null $verifyRepo
     * @return array{entitlements: array<string, array<string, mixed>>, active_program_count: int}
     */
    public static function buildEntitlementSummaryForStudent(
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
        if (isset($parsed['segment']) && is_scalar($parsed['segment'])) {
            $segVal = sanitize_key((string) $parsed['segment']);
            if (in_array($segVal, ['expiring_7d', 'expiring_30d', 'at_risk_7d'], true)) {
                $safe['segment'] = $segVal;
            }
        }
        if (isset($parsed['tag']) && is_scalar($parsed['tag'])) {
            $tagVal = sanitize_key((string) $parsed['tag']);
            if ($tagVal !== '') {
                $safe['tag'] = $tagVal;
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
     * Read-only executive overview, cached operational KPIs, SQL-paginated CRM directory & 360° inspector.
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

        $segmentRaw = isset($_GET['segment']) ? sanitize_key(wp_unslash($_GET['segment'])) : '';
        $segment = in_array($segmentRaw, ['expiring_7d', 'expiring_30d', 'at_risk_7d'], true) ? $segmentRaw : '';
        $tag = isset($_GET['tag']) ? sanitize_key(wp_unslash($_GET['tag'])) : '';

        $showFixtures = !empty($_GET['show_fixtures']) && $_GET['show_fixtures'] === '1';
        $triageOnly = !empty($_GET['triage']) && $_GET['triage'] === '1';
        $updatedStudent = isset($_GET['updated_student']) ? max(0, (int) $_GET['updated_student']) : 0;
        $inspectStudent = isset($_GET['inspect_student']) ? max(0, (int) $_GET['inspect_student']) : 0;
        $hasExplicitPage = isset($_GET['paged']) || isset($_GET['page']);
        $page = max(1, (int) ($_GET['paged'] ?? $_GET['page'] ?? 1));
        $perPage = 12;
        $refreshKpis = !empty($_GET['refresh_kpis']) && $_GET['refresh_kpis'] === '1';

        // 1. Cached KPI & Operational Metrics Rollup (<= 5 min TTL + mutation invalidation)
        $kpiBundle = $this->overviewService->getOverviewBundle($wpdb, $refreshKpis);

        // 2. SQL-level filtering, search (incl. phone & linked parent), and LIMIT/OFFSET pagination
        $crmResult = $this->crmService->queryPaginatedStudents($wpdb, [
            'search'            => $search,
            'program'           => $program,
            'exam'              => $exam,
            'status'            => $status,
            'segment'           => $segment,
            'tag'               => $tag,
            'show_fixtures'     => $showFixtures,
            'triage'            => $triageOnly,
            'updated_student'   => $updatedStudent,
            'inspect_student'   => $inspectStudent,
            'has_explicit_page' => $hasExplicitPage,
            'page'              => $page,
            'per_page'          => $perPage,
        ]);

        $switchedState = $this->resolveSwitchedStudentState();

        $filters = [
            'search'                => $search,
            'program'               => $program,
            'exam'                  => $exam,
            'status'                => $status,
            'segment'               => $segment,
            'tag'                   => $tag,
            'show_fixtures'         => $showFixtures,
            'triage'                => $triageOnly,
            'auto_fixture_fallback' => $crmResult['autoFixtureFallback'],
            'updated_student'       => $updatedStudent,
            'inspect_student'       => $inspectStudent,
        ];

        $returnQuery = http_build_query(array_filter([
            'search'        => $search !== '' ? $search : null,
            'page'          => $crmResult['page'] > 1 ? $crmResult['page'] : null,
            'program'       => $program !== 'all' ? $program : null,
            'exam'          => $exam !== 'all' ? $exam : null,
            'status'        => $status !== 'all' ? $status : null,
            'segment'       => $segment !== '' ? $segment : null,
            'tag'           => $tag !== '' ? $tag : null,
            'show_fixtures' => ($showFixtures || ($crmResult['autoFixtureFallback'] && $search === '')) ? '1' : null,
            'triage'        => $triageOnly ? '1' : null,
        ], static fn($val) => $val !== null && $val !== ''));

        echo $this->view->render('admin/admin-dashboard', [
            'title'                  => 'CNM // SYSTEM LABS — Founder & 5R Rank Engineering Flight Deck',
            'students'               => $crmResult['students'],
            'studentRows'            => $crmResult['studentRows'],
            'mappings'               => $crmResult['mappings'],
            'savedSegments'          => $crmResult['savedSegments'],
            'availableTags'          => $crmResult['availableTags'],
            'overviewStats'          => $kpiBundle['overviewStats'],
            'operationalKpis'        => $kpiBundle['operationalKpis'],
            'systemLabsTelemetry'    => $kpiBundle['systemLabsTelemetry'],
            'liveLabSignals'         => $kpiBundle['liveLabSignals'],
            'kpiCachedAtUtc'         => $kpiBundle['cached_at_utc'] ?? '',
            'filters'                => $filters,
            'return_query'           => $returnQuery,
            'search'                 => $search,
            'page'                   => $crmResult['page'],
            'perPage'                => $crmResult['perPage'],
            'totalPages'             => $crmResult['totalPages'],
            'totalStudents'          => $crmResult['totalStudents'],
            'switchedStudentId'      => $switchedState['id'],
            'switchedStudentName'    => $switchedState['name'],
            'switchedStudentMeta'    => $switchedState['meta'],
            'restNonce'              => wp_create_nonce('wp_rest'),
            'success_msg'            => isset($_GET['success_msg']) ? sanitize_text_field(wp_unslash($_GET['success_msg'])) : '',
            'error_msg'              => isset($_GET['error_msg']) ? sanitize_text_field(wp_unslash($_GET['error_msg'])) : '',
            'app_css_url'            => $this->assets->getStyleUrl('css/app.css'),
            'admin_overview_css_url' => $this->assets->getStyleUrl('css/admin-overview.css'),
            'app_js_url'             => $this->assets->getScriptUrl('js/app.js'),
            'version'                => cnm_config('app.version', '1.0.0'),
        ], 'layouts/dashboard');
    }

    /**
     * Resolve switched-student cookie state for governance banner.
     *
     * @return array{id: int, name: string, meta: array<string, mixed>}
     */
    protected function resolveSwitchedStudentState(): array {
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
        return [
            'id'   => $switchedStudentId,
            'name' => $switchedStudentName,
            'meta' => $switchedStudentMeta,
        ];
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/admin/omnibar
     * Read-only Ctrl+K operator omnibar search across students and courses (SQL LIMIT 8).
     */
    public function omnibarSearch(\WP_REST_Request $request) {
        if (!is_user_logged_in() || get_current_user_id() <= 0) {
            return new \WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        if (!current_user_can('manage_options')) {
            return new \WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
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

        $studentsPayload = $this->crmService->omnibarSearchStudents($wpdb, $q, 8);
        $existingTables = $this->schemaDiscovery->getExistingCnmTables($wpdb);

        $coursesPayload = [];
        $tableCourses = $wpdb->prefix . 'cnm_courses';
        try {
            if (isset($existingTables[$tableCourses])) {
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
     * Authorize an admin REST call and enforce `wp_rest` nonce on mutating requests.
     *
     * @return \WP_Error|null
     */
    protected function authorizeAdminRest(\WP_REST_Request $request, bool $requireMutationNonce = false): ?\WP_Error {
        if (!is_user_logged_in() || get_current_user_id() <= 0) {
            return new \WP_Error('rest_not_logged_in', 'Authentication required.', ['status' => 401]);
        }
        if (!current_user_can('manage_options')) {
            return new \WP_Error('rest_forbidden', 'Administrator privileges required.', ['status' => 403]);
        }
        if ($requireMutationNonce) {
            $nonce = (string) ($request->get_header('X-WP-Nonce') ?: $request->get_param('_wpnonce') ?: '');
            if ($nonce === '' || !wp_verify_nonce($nonce, 'wp_rest')) {
                return new \WP_Error('rest_nonce_invalid', 'Invalid or missing security nonce.', ['status' => 403]);
            }
        }
        return null;
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/admin/students/{id}/dossier
     */
    public function getStudentDossier(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, false)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $dossier = $this->crmService->getStudent360Dossier($wpdb, $studentId);
            if ($dossier === null) {
                return new \WP_REST_Response(['success' => false, 'error' => 'Student not found.'], 404);
            }
            return new \WP_REST_Response(['success' => true, 'dossier' => $dossier], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/students/{id}/notes
     */
    public function addStudentNote(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $params = $request->get_json_params() ?: $request->get_body_params();
            $noteText = (string) ($params['note_text'] ?? '');
            $category = (string) ($params['category'] ?? 'general');
            $isPinned = !empty($params['is_pinned']);
            $actor = wp_get_current_user();
            $actorId = (int) ($actor->ID ?? 0);
            $actorName = (string) ($actor->display_name ?: $actor->user_login ?: 'Admin');

            $note = $this->crmService->addStudentNote($wpdb, $studentId, $actorId, $actorName, $noteText, $category, $isPinned);
            return new \WP_REST_Response(['success' => true, 'note' => $note], 201);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * DELETE /wp-json/cnm-dashboard/v1/admin/students/{id}/notes/{note_id}
     */
    public function deleteStudentNote(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $noteId = (int) $request->get_param('note_id');
            $deleted = $this->crmService->deleteStudentNote($wpdb, $studentId, $noteId);
            return new \WP_REST_Response(['success' => $deleted], $deleted ? 200 : 404);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/students/{id}/tags
     */
    public function addStudentTag(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $params = $request->get_json_params() ?: $request->get_body_params();
            $tagLabel = (string) ($params['tag_label'] ?? $params['tag'] ?? '');
            $tag = $this->crmService->addStudentTag($wpdb, $studentId, $tagLabel, get_current_user_id());
            return new \WP_REST_Response(['success' => true, 'tag' => $tag], 201);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * DELETE /wp-json/cnm-dashboard/v1/admin/students/{id}/tags/{tag_slug}
     */
    public function removeStudentTag(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $tagSlug = (string) $request->get_param('tag_slug');
            $removed = $this->crmService->removeStudentTag($wpdb, $studentId, $tagSlug);
            return new \WP_REST_Response(['success' => $removed], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/students/{id}/follow-up
     */
    public function createStudentFollowUpTask(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $studentId = (int) $request->get_param('id');
            $params = $request->get_json_params() ?: $request->get_body_params();
            $notes = (string) ($params['notes'] ?? '');
            $taskId = $this->crmService->createFollowUpTask($wpdb, $studentId, get_current_user_id(), $notes);
            return new \WP_REST_Response(['success' => true, 'task_id' => $taskId], 201);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * GET /wp-json/cnm-dashboard/v1/admin/segments
     */
    public function listSavedSegments(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, false)) {
            return $err;
        }
        try {
            global $wpdb;
            return new \WP_REST_Response([
                'success'  => true,
                'segments' => $this->crmService->listSavedSegments($wpdb),
            ], 200);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/segments
     */
    public function saveSegment(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $params = $request->get_json_params() ?: $request->get_body_params();
            $name = (string) ($params['name'] ?? '');
            $filters = is_array($params['filters'] ?? null) ? $params['filters'] : [];
            $segment = $this->crmService->saveSegment($wpdb, $name, $filters, get_current_user_id());
            return new \WP_REST_Response(['success' => true, 'segment' => $segment], 201);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * DELETE /wp-json/cnm-dashboard/v1/admin/segments/{id}
     */
    public function deleteSegment(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $segmentId = (int) $request->get_param('id');
            $deleted = $this->crmService->deleteSegment($wpdb, $segmentId);
            return new \WP_REST_Response(['success' => $deleted], $deleted ? 200 : 404);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/bulk/enrol
     */
    public function bulkEnrol(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $params = $request->get_json_params() ?: $request->get_body_params();
            $studentIds = is_array($params['student_ids'] ?? null) ? $params['student_ids'] : [];
            $programs = is_array($params['programs'] ?? null) ? $params['programs'] : [];
            $durationType = sanitize_key((string) ($params['duration_type'] ?? ''));
            $expiresAt = isset($params['expires_at']) ? sanitize_text_field((string) $params['expires_at']) : null;

            $res = $this->crmService->bulkGrantEntitlements($wpdb, $studentIds, $programs, $durationType, $expiresAt, get_current_user_id());
            return new \WP_REST_Response(array_merge(['success' => true], $res), 200);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/bulk/tag
     */
    public function bulkTag(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $params = $request->get_json_params() ?: $request->get_body_params();
            $studentIds = is_array($params['student_ids'] ?? null) ? $params['student_ids'] : [];
            $tagLabel = (string) ($params['tag_label'] ?? '');
            $mode = sanitize_key((string) ($params['mode'] ?? 'add'));
            $res = $this->crmService->bulkTagStudents($wpdb, $studentIds, $tagLabel, $mode, get_current_user_id());
            return new \WP_REST_Response(array_merge(['success' => true], $res), 200);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
    }

    /**
     * POST /wp-json/cnm-dashboard/v1/admin/bulk/stage-message
     */
    public function bulkStageMessage(\WP_REST_Request $request) {
        if ($err = $this->authorizeAdminRest($request, true)) {
            return $err;
        }
        try {
            global $wpdb;
            $params = $request->get_json_params() ?: $request->get_body_params();
            $studentIds = is_array($params['student_ids'] ?? null) ? $params['student_ids'] : [];
            $channel = sanitize_key((string) ($params['channel'] ?? 'whatsapp'));
            $subject = (string) ($params['subject'] ?? '');
            $message = (string) ($params['message'] ?? '');
            $res = $this->crmService->bulkQueueStagedMessages($wpdb, $studentIds, $channel, $subject, $message, get_current_user_id());
            return new \WP_REST_Response(array_merge(['success' => true], $res), 200);
        } catch (\InvalidArgumentException $e) {
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return cnm_server_error_response($e, __METHOD__);
        }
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
     * Audit-log admin student impersonation start/clear events.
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

        $rawPhone = isset($_POST['phone']) ? trim(sanitize_text_field(wp_unslash($_POST['phone']))) : '';
        if ($rawPhone !== '') {
            update_user_meta($userId, 'cnm_mobile_number', $rawPhone);
        }

        $rawTargetExam = isset($_POST['target_exam']) ? trim(sanitize_text_field(wp_unslash($_POST['target_exam']))) : '';
        if ($rawTargetExam !== '' && !in_array(strtolower($rawTargetExam), ['unset', 'none', 'n/a'], true)) {
            $canonicalStream = stripos($rawTargetExam, 'neet') !== false
                ? 'NEET'
                : (stripos($rawTargetExam, 'jee') !== false ? 'JEE' : $rawTargetExam);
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

        AdminOverviewService::invalidateAllCaches();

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

            $disabled = isset($_POST['account_disabled']) ? 1 : 0;
            update_user_meta($studentId, 'cnm_account_disabled', $disabled);
            if ($disabled && class_exists('\WP_Session_Tokens')) {
                \WP_Session_Tokens::get_instance($studentId)->destroy_all();
            }

            if ($new_password !== '') {
                wp_set_password($new_password, $studentId);
            }
            AdminOverviewService::invalidateAllCaches();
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

        $acquiredLock = $entitlementRepo->acquireLock($studentId, 5);
        $entitlementRepo->beginTransaction();
        try {
            $existingEntitlements = $entitlementRepo->getEntitlements($studentId);

            foreach ($targetMap as $product => $targetActive) {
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
                                $amendTerms['is_unlimited'] = (bool) $productOpts['is_unlimited'];
                            }
                            if (!empty($productOpts['expires_at'])) {
                                $amendTerms['expires_at'] = $productOpts['expires_at'];
                            }
                            $entitlementRepo->amendEntitlement(
                                $studentId,
                                $product,
                                $amendTerms,
                                $actorId,
                                'Admin updated terms upon reinstatement'
                            );
                        }
                    } else {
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
                            'reason'       => "Admin granted {$product} via switchboard",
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
                    $entitlementRepo->revokeEntitlement($studentId, $product, $actorId, "Admin revoked {$product} via switchboard");
                } elseif ($targetActive && $directActive && $hasDeliberateChange) {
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
                            'Admin updated terms via switchboard'
                        );
                    }
                }

                update_user_meta($studentId, 'cnm_access_' . $product, $entitlementRepo->hasAccess($studentId, $product) ? 1 : 0);
            }

            $entitlementRepo->commitTransaction();
        } catch (\Throwable $e) {
            $entitlementRepo->rollbackTransaction();
            throw $e;
        } finally {
            $entitlementRepo->releaseLock($acquiredLock);
        }

        AdminOverviewService::invalidateAllCaches();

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
