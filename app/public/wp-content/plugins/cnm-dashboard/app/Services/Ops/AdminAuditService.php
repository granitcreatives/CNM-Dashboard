<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use CNM\Dashboard\Services\Auth\AuthorizationService;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Immutable Append-Only Admin & Staff Governance Audit Service (`wp_cnm_admin_audit_log`).
 *
 * Captures every privileged staff/admin mutation (impersonation switch, entitlements,
 * refunds, doubt assignment/escalation, course/lesson publish/rollback, identity import,
 * role changes, broadcast dispatches, and queue replays) without ever exposing update or
 * delete operations on audit rows.
 */
class AdminAuditService
{
    protected const SENSITIVE_KEYS = [
        'password',
        'new_password',
        'user_pass',
        'pass',
        'secret',
        'token',
        'api_key',
        'nonce',
        '_wpnonce',
        'cnm_admin_switch_nonce',
        'cnm_admin_permissions_nonce',
        'cnm_admin_create_student_nonce',
        'signature',
        'cookie',
        'dsn',
    ];

    /** @var object|null */
    protected $wpdb;

    protected ErrorReportingService $errorMonitor;

    protected static bool $hooksRegistered = false;

    /** @var array<string, bool> */
    protected static array $requestDedup = [];

    /** @var array<int, array<int, string>> */
    protected static array $previousRolesCache = [];

    public function __construct($wpdb = null, ?ErrorReportingService $errorMonitor = null)
    {
        $this->wpdb         = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        $this->errorMonitor = $errorMonitor ?? new ErrorReportingService();
    }

    public function getTableName(): string
    {
        $prefix = ($this->wpdb && isset($this->wpdb->prefix)) ? (string) $this->wpdb->prefix : 'wp_';
        return $prefix . 'cnm_admin_audit_log';
    }

    /**
     * Append a single immutable audit event to `wp_cnm_admin_audit_log`.
     *
     * @param string               $action  Dot-namespaced verb (e.g. `commerce.refund`, `impersonation.switch_start`)
     * @param array<string, mixed> $context Keys: actor_id, category, target_type, target_id, summary, details, dedup_key
     */
    public function record(string $action, array $context = []): int
    {
        $cleanAction = strtolower(substr(preg_replace('/[^a-zA-Z0-9._-]/', '_', $action) ?: 'admin.action', 0, 96));

        if (!empty($context['dedup_key'])) {
            $dedup = (string) $context['dedup_key'];
            if (isset(self::$requestDedup[$dedup])) {
                return 0;
            }
            self::$requestDedup[$dedup] = true;
        }

        $actorId = isset($context['actor_id'])
            ? (int) $context['actor_id']
            : (function_exists('get_current_user_id') ? (int) get_current_user_id() : 0);

        $actorRole = isset($context['actor_role'])
            ? sanitize_key((string) $context['actor_role'])
            : $this->resolvePrimaryRole($actorId);

        $category = isset($context['category']) && $context['category'] !== ''
            ? sanitize_key((string) $context['category'])
            : $this->inferCategory($cleanAction);

        $targetType = sanitize_key((string) ($context['target_type'] ?? ''));
        $targetId   = max(0, (int) ($context['target_id'] ?? 0));
        $summary    = substr(sanitize_text_field((string) ($context['summary'] ?? $cleanAction)), 0, 255);

        $details = is_array($context['details'] ?? null) ? $context['details'] : [];
        $sanitizedDetails = $this->sanitizeDetails($details);
        $detailsJson = function_exists('wp_json_encode')
            ? wp_json_encode($sanitizedDetails)
            : json_encode($sanitizedDetails);

        $ipAddress = sanitize_text_field(substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64));
        $userAgent = sanitize_text_field(substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255));
        $reqUri    = sanitize_text_field(substr((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: ''), 0, 255));
        $createdAt = gmdate('Y-m-d H:i:s');

        $this->errorMonitor->addBreadcrumb('audit', $cleanAction, [
            'actor_id'    => $actorId,
            'target_type' => $targetType,
            'target_id'   => $targetId,
        ]);

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var') || !method_exists($this->wpdb, 'insert')) {
            return 0;
        }

        $table = $this->getTableName();
        $prev = method_exists($this->wpdb, 'suppress_errors') ? $this->wpdb->suppress_errors(true) : false;
        try {
            $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
            if ($exists !== $table) {
                return 0;
            }

            $inserted = $this->wpdb->insert(
                $table,
                [
                    'actor_id'     => $actorId,
                    'actor_role'   => $actorRole,
                    'action'       => $cleanAction,
                    'category'     => $category,
                    'target_type'  => $targetType,
                    'target_id'    => $targetId,
                    'summary'      => $summary,
                    'details_json' => is_string($detailsJson) ? $detailsJson : '{}',
                    'ip_address'   => $ipAddress,
                    'user_agent'   => $userAgent,
                    'request_uri'  => $reqUri,
                    'created_at'   => $createdAt,
                ],
                ['%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
            );

            return $inserted ? (int) $this->wpdb->insert_id : 0;
        } catch (Throwable $e) {
            error_log('[CNM AdminAuditService] Failed to persist audit row: ' . $e->getMessage());
            return 0;
        } finally {
            if (method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($prev);
            }
        }
    }

    /**
     * Search & filter immutable audit records.
     *
     * @param array<string, mixed> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int, limit: int, offset: int}
     */
    public function search(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $limit  = max(1, min(200, $limit));
        $offset = max(0, $offset);

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_results')) {
            return ['items' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        }

        $table = $this->getTableName();
        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return ['items' => [], 'total' => 0, 'limit' => $limit, 'offset' => $offset];
        }

        [$whereSql, $params] = $this->buildWhereClause($filters);

        $countSql = "SELECT COUNT(*) FROM `{$table}` a {$whereSql}";
        $total = !empty($params)
            ? (int) $this->wpdb->get_var($this->wpdb->prepare($countSql, ...$params))
            : (int) $this->wpdb->get_var($countSql);

        $usersTable = $this->wpdb->users ?? ($this->wpdb->prefix . 'users');
        $querySql = "SELECT a.*, u.display_name AS actor_name, u.user_email AS actor_email
                     FROM `{$table}` a
                     LEFT JOIN `{$usersTable}` u ON u.ID = a.actor_id
                     {$whereSql}
                     ORDER BY a.audit_id DESC
                     LIMIT %d OFFSET %d";

        $queryParams = array_merge($params, [$limit, $offset]);
        $rows = $this->wpdb->get_results($this->wpdb->prepare($querySql, ...$queryParams), ARRAY_A) ?: [];

        foreach ($rows as &$row) {
            $decoded = !empty($row['details_json']) ? json_decode((string) $row['details_json'], true) : [];
            $row['details'] = is_array($decoded) ? $decoded : [];
        }
        unset($row);

        return [
            'items'  => $rows,
            'total'  => $total,
            'limit'  => $limit,
            'offset' => $offset,
        ];
    }

    /**
     * Distinct categories & recent actions for filter controls.
     *
     * @return array{categories: array<int, string>, actions: array<int, string>}
     */
    public function getFacets(): array
    {
        if (!$this->wpdb || !method_exists($this->wpdb, 'get_col')) {
            return ['categories' => [], 'actions' => []];
        }
        $table = $this->getTableName();
        $exists = $this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $table));
        if ($exists !== $table) {
            return ['categories' => [], 'actions' => []];
        }

        $categories = $this->wpdb->get_col("SELECT DISTINCT category FROM `{$table}` ORDER BY category ASC") ?: [];
        $actions    = $this->wpdb->get_col("SELECT DISTINCT action FROM `{$table}` ORDER BY action ASC LIMIT 100") ?: [];

        return [
            'categories' => array_values(array_map('strval', $categories)),
            'actions'    => array_values(array_map('strval', $actions)),
        ];
    }

    /**
     * Generate RFC-4180 CSV export with formula-injection neutralization (`=`, `+`, `-`, `@`, `\t`, `\r`).
     *
     * @param array<string, mixed> $filters
     */
    public function exportCsv(array $filters = [], int $maxRows = 2000): string
    {
        $result = $this->search($filters, max(1, min(5000, $maxRows)), 0);
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) {
            return '';
        }

        $headers = [
            'audit_id',
            'created_at_utc',
            'actor_id',
            'actor_name',
            'actor_role',
            'category',
            'action',
            'target_type',
            'target_id',
            'summary',
            'ip_address',
            'request_uri',
            'details_json',
        ];
        fputcsv($fh, $headers);

        foreach ($result['items'] as $row) {
            fputcsv($fh, [
                (string) ($row['audit_id'] ?? ''),
                $this->escapeCsvCell((string) ($row['created_at'] ?? '')),
                (string) ($row['actor_id'] ?? '0'),
                $this->escapeCsvCell((string) ($row['actor_name'] ?? '')),
                $this->escapeCsvCell((string) ($row['actor_role'] ?? '')),
                $this->escapeCsvCell((string) ($row['category'] ?? '')),
                $this->escapeCsvCell((string) ($row['action'] ?? '')),
                $this->escapeCsvCell((string) ($row['target_type'] ?? '')),
                (string) ($row['target_id'] ?? '0'),
                $this->escapeCsvCell((string) ($row['summary'] ?? '')),
                $this->escapeCsvCell((string) ($row['ip_address'] ?? '')),
                $this->escapeCsvCell((string) ($row['request_uri'] ?? '')),
                $this->escapeCsvCell((string) ($row['details_json'] ?? '{}')),
            ]);
        }

        rewind($fh);
        $csv = (string) stream_get_contents($fh);
        fclose($fh);
        return $csv;
    }

    /**
     * Neutralize spreadsheet formula injection characters (`=`, `+`, `-`, `@`, `\t`, `\r`).
     */
    public function escapeCsvCell(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $first = $value[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }

    /**
     * Register automatic WordPress & REST audit hooks across all admin/staff mutations.
     */
    public static function registerHooks(): void
    {
        if (self::$hooksRegistered || !function_exists('add_action')) {
            return;
        }
        self::$hooksRegistered = true;

        // 1. Explicit domain hook: do_action('cnm_admin_audit', $action, $context)
        add_action('cnm_admin_audit', static function (string $action, array $context = []): void {
            (new self())->record($action, $context);
        }, 10, 2);

        // 2. Mirror impersonation switch_start / switch_clear option updates into wp_cnm_admin_audit_log
        $handleImpersonationLog = static function ($value): void {
            if (!is_array($value) || empty($value)) {
                return;
            }
            $last = end($value);
            if (!is_array($last) || empty($last['event'])) {
                return;
            }
            $event = sanitize_key((string) $last['event']);
            $actorId = (int) ($last['actor_id'] ?? 0);
            $targetId = (int) ($last['target_student_id'] ?? 0);
            (new self())->record('impersonation.' . $event, [
                'actor_id'    => $actorId,
                'category'    => 'impersonation',
                'target_type' => 'student',
                'target_id'   => $targetId,
                'summary'     => sprintf('Impersonation %s for student #%d', $event, $targetId),
                'details'     => [
                    'event'             => $event,
                    'target_student_id' => $targetId,
                    'timestamp'         => (string) ($last['timestamp'] ?? ''),
                ],
                'dedup_key'   => 'impersonation_' . $event . '_' . $actorId . '_' . $targetId,
            ]);
        };
        add_action('add_option_cnm_admin_impersonation_audit_log', static function ($option, $value) use ($handleImpersonationLog): void {
            $handleImpersonationLog($value);
        }, 10, 2);
        add_action('update_option_cnm_admin_impersonation_audit_log', static function ($oldVal, $newVal) use ($handleImpersonationLog): void {
            $handleImpersonationLog($newVal);
        }, 10, 2);

        // 3. WordPress Role & Capability changes
        add_action('set_user_role', static function ($userId, $role, $oldRoles = []): void {
            $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($actorId <= 0 && empty($oldRoles)) {
                return;
            }
            (new self())->record('rbac.role_changed', [
                'actor_id'    => $actorId,
                'category'    => 'rbac',
                'target_type' => 'user',
                'target_id'   => (int) $userId,
                'summary'     => sprintf('Set role "%s" on user #%d', (string) $role, (int) $userId),
                'details'     => [
                    'new_role'  => (string) $role,
                    'old_roles' => array_values((array) $oldRoles),
                ],
            ]);
        }, 10, 3);

        add_action('add_user_role', static function ($userId, $role): void {
            $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($actorId <= 0) {
                return;
            }
            (new self())->record('rbac.role_added', [
                'actor_id'    => $actorId,
                'category'    => 'rbac',
                'target_type' => 'user',
                'target_id'   => (int) $userId,
                'summary'     => sprintf('Added role "%s" to user #%d', (string) $role, (int) $userId),
                'details'     => ['added_role' => (string) $role],
            ]);
        }, 10, 2);

        add_action('remove_user_role', static function ($userId, $role): void {
            $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($actorId <= 0) {
                return;
            }
            (new self())->record('rbac.role_removed', [
                'actor_id'    => $actorId,
                'category'    => 'rbac',
                'target_type' => 'user',
                'target_id'   => (int) $userId,
                'summary'     => sprintf('Removed role "%s" from user #%d', (string) $role, (int) $userId),
                'details'     => ['removed_role' => (string) $role],
            ]);
        }, 10, 2);

        // 4. Sensitive user meta mutations performed by staff/admins
        $handleMetaChange = static function ($metaId, $userId, $metaKey, $metaValue): void {
            $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            if ($actorId <= 0 || !AuthorizationService::isAnyStaffUser()) {
                return;
            }
            if ($metaKey === 'cnm_account_disabled') {
                (new self())->record('rbac.account_disabled_changed', [
                    'actor_id'    => $actorId,
                    'category'    => 'rbac',
                    'target_type' => 'user',
                    'target_id'   => (int) $userId,
                    'summary'     => ((int) $metaValue === 1)
                        ? sprintf('Disabled user account #%d', (int) $userId)
                        : sprintf('Re-enabled user account #%d', (int) $userId),
                    'details'     => ['disabled' => ((int) $metaValue === 1)],
                    'dedup_key'   => 'acct_disabled_' . (int) $userId . '_' . ((int) $metaValue),
                ]);
            } elseif ($metaKey === 'cnm_assigned_mentor_id') {
                (new self())->record('identity.mentor_assigned', [
                    'actor_id'    => $actorId,
                    'category'    => 'identity',
                    'target_type' => 'student',
                    'target_id'   => (int) $userId,
                    'summary'     => sprintf('Assigned mentor #%d to student #%d', (int) $metaValue, (int) $userId),
                    'details'     => ['mentor_id' => (int) $metaValue],
                    'dedup_key'   => 'mentor_assign_' . (int) $userId . '_' . (int) $metaValue,
                ]);
            }
        };
        add_action('added_user_meta', $handleMetaChange, 10, 4);
        add_action('updated_user_meta', $handleMetaChange, 10, 4);

        // 5. Capture web POST redirects for /admin/permissions and /admin/create-student (which exit after redirect)
        if (function_exists('add_filter')) {
            add_filter('wp_redirect', static function ($location) {
                $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
                $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
                if ($method === 'POST' && $actorId > 0 && AuthorizationService::isAdminUser()) {
                    if (preg_match('#/admin/permissions/?$#', $path) && !str_contains((string) $location, 'error_msg=')) {
                        $studentId = isset($_POST['student_id']) ? (int) $_POST['student_id'] : 0;
                        $granted = [];
                        foreach (['rewire', 'refocus', 'rise', 'reconnect', 'reinforce', 'full_cnm'] as $prod) {
                            $granted[$prod] = isset($_POST["access_{$prod}"]) ? 1 : 0;
                        }
                        (new self())->record('entitlement.updated', [
                            'actor_id'    => $actorId,
                            'category'    => 'entitlements',
                            'target_type' => 'student',
                            'target_id'   => $studentId,
                            'summary'     => sprintf('Updated entitlements for student #%d', $studentId),
                            'details'     => [
                                'permissions'     => $granted,
                                'password_reset'  => !empty($_POST['new_password']),
                            ],
                            'dedup_key'   => 'web_perm_' . $actorId . '_' . $studentId,
                        ]);
                    } elseif (preg_match('#/admin/create-student/?$#', $path) && !str_contains((string) $location, 'error_msg=')) {
                        $email = isset($_POST['email']) ? sanitize_email((string) $_POST['email']) : '';
                        (new self())->record('identity.student_provisioned', [
                            'actor_id'    => $actorId,
                            'category'    => 'identity',
                            'target_type' => 'student',
                            'target_id'   => 0,
                            'summary'     => sprintf('Provisioned student account (%s)', $email),
                            'details'     => ['student_email' => $email],
                            'dedup_key'   => 'web_create_stu_' . $actorId . '_' . $email,
                        ]);
                    }
                }
                return $location;
            }, 10, 1);

            // 6. Auto-capture all successful 2xx mutating Admin/Staff REST API calls
            add_filter('rest_post_dispatch', static function ($response, $server, $request) {
                if (!$response instanceof WP_REST_Response || !$request instanceof WP_REST_Request) {
                    return $response;
                }
                $status = (int) $response->get_status();
                $method = strtoupper((string) $request->get_method());
                if ($status < 200 || $status >= 300 || !in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    return $response;
                }
                $route = (string) $request->get_route();
                if (!str_starts_with($route, '/cnm-dashboard/')) {
                    return $response;
                }
                $actorId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
                if ($actorId <= 0 || !AuthorizationService::isAnyStaffUser()) {
                    return $response;
                }
                $match = (new self())->matchRestMutationRoute($route, $method, $request, $response);
                if ($match !== null) {
                    (new self())->record($match['action'], $match['context']);
                }
                return $response;
            }, 20, 3);
        }
    }

    /**
     * Map mutating Admin/Staff REST routes to structured audit actions.
     *
     * @return array{action: string, context: array<string, mixed>}|null
     */
    public function matchRestMutationRoute(
        string $route,
        string $method,
        WP_REST_Request $request,
        WP_REST_Response $response
    ): ?array {
        $params = array_merge(
            (array) ($request->get_url_params() ?: []),
            (array) ($request->get_query_params() ?: []),
            (array) ($request->get_body_params() ?: []),
            is_array($request->get_json_params()) ? $request->get_json_params() : []
        );
        $respData = is_array($response->get_data()) ? $response->get_data() : [];
        $idParam = (int) ($params['id'] ?? $respData['id'] ?? $respData['course_id'] ?? $respData['lesson_id'] ?? 0);

        $rules = [
            ['#^/cnm-dashboard/v\d+/commerce/admin/orders/(\d+)/refund$#', 'commerce.refund', 'commerce', 'order'],
            ['#^/cnm-dashboard/v\d+/commerce/admin/orders/offline-admit$#', 'commerce.offline_admit', 'commerce', 'order'],
            ['#^/cnm-dashboard/v\d+/commerce/admin/orders/(\d+)/retry-admission$#', 'commerce.retry_admission', 'commerce', 'order'],
            ['#^/cnm-dashboard/v\d+/commerce/admin/orders/(\d+)/retry-post-processing$#', 'commerce.retry_post_processing', 'commerce', 'order'],
            ['#^/cnm-dashboard/v\d+/commerce/admin/#', 'commerce.mutation', 'commerce', 'order'],
            ['#^/cnm-dashboard/v\d+/courses/admin/doubts/(\d+)/assign$#', 'doubt.assigned', 'doubts', 'doubt'],
            ['#^/cnm-dashboard/v\d+/courses/admin/doubts/(\d+)/escalate$#', 'doubt.escalated', 'doubts', 'doubt'],
            ['#^/cnm-dashboard/v\d+/courses/doubts/(\d+)/(reply|resolve|reopen)$#', 'doubt.$2', 'doubts', 'doubt'],
            ['#^/cnm-dashboard/v\d+/courses/lessons/(\d+)/(publish|unpublish)$#', 'lesson.$2', 'curriculum', 'lesson'],
            ['#^/cnm-dashboard/v\d+/admin/reconnect-authoring/lessons/(\d+)/(publish|unpublish)$#', 'lesson.$2', 'curriculum', 'lesson'],
            ['#^/cnm-dashboard/v\d+/courses/.*?/rollback$#', 'curriculum.rollback', 'curriculum', 'lesson'],
            ['#^/cnm-dashboard/v\d+/courses/admin/bulk-import/commit$#', 'curriculum.bulk_import', 'curriculum', 'course'],
            ['#^/cnm-dashboard/v\d+/courses/admin/sections/(\d+)/quick-content$#', 'curriculum.quick_content', 'curriculum', 'section'],
            ['#^/cnm-dashboard/v\d+/courses/admin/provision-canonical-chapters$#', 'curriculum.provision_chapters', 'curriculum', 'course'],
            ['#^/cnm-dashboard/v\d+/courses/admin/identities/import/commit$#', 'identity.import_commit', 'identity', 'import_batch'],
            ['#^/cnm-dashboard/v\d+/courses/admin/identities/link-student$#', 'identity.linked_student', 'identity', 'student'],
            ['#^/cnm-dashboard/v\d+/courses/admin/identities/(\d+)/assign-mentor$#', 'identity.mentor_assigned', 'identity', 'student'],
            ['#^/cnm-dashboard/v\d+/courses/admin/identities/(\d+)/resolve-ambiguous-lead$#', 'identity.lead_resolved', 'identity', 'lead'],
            ['#^/cnm-dashboard/v\d+/courses/admin/staff-tasks/#', 'identity.staff_task_updated', 'identity', 'staff_task'],
            ['#^/cnm-dashboard/v\d+/live-sessions/admin(?:/(\d+))?(?:/(cancel|attendance|recording))?$#', 'batches.live_session', 'batches', 'live_session'],
            ['#^/cnm-dashboard/v\d+/(?:batches/admin|admin/batches)#', 'batches.updated', 'batches', 'batch'],
            ['#^/cnm-dashboard/v\d+/(?:comms/admin|admin/comms)#', 'comms.broadcast_dispatched', 'comms', 'broadcast'],
            ['#^/cnm-dashboard/v\d+/ops/queues/replay$#', 'ops.queue_replay', 'ops', 'outbox_event'],
            ['#^/cnm-dashboard/v\d+/ops/queues/run-worker$#', 'ops.queue_worker_run', 'ops', 'outbox_event'],
            ['#^/cnm-dashboard/v\d+/ops/queues/release-leases$#', 'ops.queue_release_leases', 'ops', 'outbox_event'],
            ['#^/cnm-dashboard/v\d+/courses(?:/\d+|/sections/\d+|/lessons/\d+|/checkpoints/\d+)?#', 'curriculum.mutated', 'curriculum', 'course'],
            ['#^/cnm-dashboard/v\d+/admin/reconnect-authoring/#', 'curriculum.authoring_mutated', 'curriculum', 'lesson'],
        ];

        foreach ($rules as [$pattern, $actionTpl, $category, $targetType]) {
            if (preg_match($pattern, $route, $m) === 1) {
                $action = $actionTpl;
                if (isset($m[2]) && str_contains($actionTpl, '$2')) {
                    $action = str_replace('$2', $m[2], $actionTpl);
                } elseif ($actionTpl === 'batches.live_session' && !empty($m[2])) {
                    $action = 'batches.live_session_' . $m[2];
                }
                $targetId = ($idParam > 0) ? $idParam : (isset($m[1]) && is_numeric($m[1]) ? (int) $m[1] : 0);
                return [
                    'action'  => $action,
                    'context' => [
                        'category'    => $category,
                        'target_type' => $targetType,
                        'target_id'   => $targetId,
                        'summary'     => sprintf('%s %s (%s #%d)', $method, $action, $targetType, $targetId),
                        'details'     => [
                            'method' => $method,
                            'route'  => $route,
                            'params' => $this->sanitizeDetails($params),
                        ],
                        'dedup_key'   => 'rest_' . $method . '_' . $route . '_' . $targetId,
                    ],
                ];
            }
        }

        return null;
    }

    /**
     * Strip passwords, secrets, tokens, cookies, and nonces recursively before persisting details.
     *
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    public function sanitizeDetails(array $details, int $depth = 0): array
    {
        if ($depth > 5) {
            return ['_truncated' => true];
        }
        $clean = [];
        foreach ($details as $k => $v) {
            $key = (string) $k;
            $keyLower = strtolower($key);
            $isSensitive = in_array($keyLower, self::SENSITIVE_KEYS, true)
                || preg_match('/password|secret|token|cookie|nonce|api_key|dsn|signature/i', $keyLower) === 1;
            if ($isSensitive) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($v)) {
                $clean[$key] = $this->sanitizeDetails($v, $depth + 1);
            } elseif (is_string($v)) {
                $clean[$key] = substr($v, 0, 400);
            } elseif (is_scalar($v) || $v === null) {
                $clean[$key] = $v;
            }
        }
        return $clean;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<int, mixed>}
     */
    protected function buildWhereClause(array $filters): array
    {
        $clauses = [];
        $params  = [];

        $category = sanitize_key((string) ($filters['category'] ?? ''));
        if ($category !== '' && $category !== 'all') {
            $clauses[] = 'a.category = %s';
            $params[]  = $category;
        }

        $action = trim(sanitize_text_field((string) ($filters['action'] ?? '')));
        if ($action !== '' && $action !== 'all') {
            $clauses[] = 'a.action = %s';
            $params[]  = $action;
        }

        $actorId = isset($filters['actor_id']) ? (int) $filters['actor_id'] : 0;
        if ($actorId > 0) {
            $clauses[] = 'a.actor_id = %d';
            $params[]  = $actorId;
        }

        $targetType = sanitize_key((string) ($filters['target_type'] ?? ''));
        if ($targetType !== '' && $targetType !== 'all') {
            $clauses[] = 'a.target_type = %s';
            $params[]  = $targetType;
        }

        $targetId = isset($filters['target_id']) ? (int) $filters['target_id'] : 0;
        if ($targetId > 0) {
            $clauses[] = 'a.target_id = %d';
            $params[]  = $targetId;
        }

        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $clauses[] = 'a.created_at >= %s';
            $params[]  = $dateFrom . ' 00:00:00';
        }

        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $clauses[] = 'a.created_at <= %s';
            $params[]  = $dateTo . ' 23:59:59';
        }

        $q = trim(sanitize_text_field((string) ($filters['q'] ?? '')));
        if ($q !== '') {
            $like = '%' . $this->wpdb->esc_like($q) . '%';
            $clauses[] = '(a.action LIKE %s OR a.summary LIKE %s OR a.actor_role LIKE %s OR a.target_type LIKE %s OR CAST(a.target_id AS CHAR) = %s OR CAST(a.actor_id AS CHAR) = %s)';
            array_push($params, $like, $like, $like, $like, $q, $q);
        }

        $whereSql = !empty($clauses) ? 'WHERE ' . implode(' AND ', $clauses) : '';
        return [$whereSql, $params];
    }

    protected function resolvePrimaryRole(int $userId): string
    {
        if ($userId <= 0 || !function_exists('get_userdata')) {
            return 'system';
        }
        $user = get_userdata($userId);
        if (!$user || empty($user->roles)) {
            return 'unknown';
        }
        $roles = array_values((array) $user->roles);
        return sanitize_key((string) ($roles[0] ?? 'unknown'));
    }

    protected function inferCategory(string $action): string
    {
        $prefix = explode('.', $action)[0] ?? 'general';
        return match ($prefix) {
            'impersonation' => 'impersonation',
            'rbac'          => 'rbac',
            'entitlement'   => 'entitlements',
            'commerce'      => 'commerce',
            'doubt'         => 'doubts',
            'lesson', 'curriculum' => 'curriculum',
            'identity'      => 'identity',
            'comms'         => 'comms',
            'batches'       => 'batches',
            'ops'           => 'ops',
            default         => 'general',
        };
    }
}
