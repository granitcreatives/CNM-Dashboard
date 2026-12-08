<?php
namespace CNM\Dashboard\App\Controllers;

use CNM\Dashboard\App\View;
use CNM\Dashboard\App\AssetManager;
use CNM\Dashboard\Services\Admin\AdminSchemaDiscoveryService;
use CNM\Dashboard\Services\Admin\AdminOverviewService;
use CNM\Dashboard\Services\Admin\AdminCrmService;
use CNM\Dashboard\Services\Admin\AdminStudentProvisioningService;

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
    protected AdminStudentProvisioningService $provisioningService;

    /**
     * Constructor.
     */
    public function __construct(
        View $view,
        AssetManager $assets,
        ?AdminOverviewService $overviewService = null,
        ?AdminCrmService $crmService = null,
        ?AdminSchemaDiscoveryService $schemaDiscovery = null,
        ?AdminStudentProvisioningService $provisioningService = null
    ) {
        $this->view = $view;
        $this->assets = $assets;
        $this->schemaDiscovery = $schemaDiscovery ?? (cnm_app(AdminSchemaDiscoveryService::class) ?: new AdminSchemaDiscoveryService());
        $this->overviewService = $overviewService ?? (cnm_app(AdminOverviewService::class) ?: new AdminOverviewService($this->schemaDiscovery));
        $this->crmService = $crmService ?? (cnm_app(AdminCrmService::class) ?: new AdminCrmService($this->schemaDiscovery));
        $this->provisioningService = $provisioningService ?? (cnm_app(AdminStudentProvisioningService::class) ?: new AdminStudentProvisioningService());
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
        return AdminStudentProvisioningService::isFixtureIdentity($userId, $userLogin, $userEmail);
    }

    /**
     * Public static adapter for resolving cached academic cohort metadata.
     *
     * @return array{class_label: string, exam_label: string, exam_stream: string}
     */
    public static function resolveStudentAcademicMetaForUser(int $userId): array {
        return AdminStudentProvisioningService::resolveStudentAcademicMetaForUser($userId);
    }

    protected function resolveStudentAcademicMeta(int $userId): array {
        return self::resolveStudentAcademicMetaForUser($userId);
    }

    protected static function extractReadableExamLabelStatic($rawValue): string {
        return AdminStudentProvisioningService::extractReadableExamLabel($rawValue);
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
        return AdminStudentProvisioningService::buildEntitlementSummaryForStudent(
            $studentId,
            $studentEntRows,
            $nowUtc,
            $nowUtcTs,
            $verifyRepo
        );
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
        $coursesPayload = $this->provisioningService->searchOmnibarCourses($wpdb, $existingTables, $q, $exactId);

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

        $result = $this->provisioningService->provisionStudent($_POST, get_current_user_id());
        if (empty($result['ok'])) {
            wp_redirect(home_url('/admin?error_msg=' . urlencode((string) ($result['error'] ?? 'Unable to provision student.'))));
            exit;
        }

        $name = (string) ($result['name'] ?? 'Student');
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

        $result = $this->provisioningService->updateStudentPermissionsFromRequest($studentId, $_POST, get_current_user_id());
        if (empty($result['ok'])) {
            $errArgs = array_merge($returnArgs, [
                'updated_student' => $studentId,
                'error_msg'       => (string) ($result['error'] ?? 'Unable to update student permissions.'),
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
        return $this->provisioningService->syncStudentPermissions($studentId, $permissions, $actorId, $options);
    }
}
