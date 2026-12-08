<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Ops;

use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Auth\AuthorizationService;
use Throwable;

/**
 * Controller-Backed Admin OS v2 Navigation & Badge Telemetry Service.
 *
 * Replaces template-level `strpos` URI matching and raw `SHOW TABLES` SQL inside
 * `templates/admin/nav-header.php` with an authoritative route->tab map, role/capability
 * gating across all Wave-2 staff consoles, and short-TTL transient-cached badge counts.
 */
class AdminNavigationService
{
    public const BADGE_TRANSIENT_KEY = 'cnm_admin_nav_badges_v1';
    public const BADGE_TRANSIENT_TTL = 60;

    /**
     * Authoritative route prefix -> active tab key map (longest prefixes first).
     *
     * @var array<string, string>
     */
    public const ROUTE_TAB_MAP = [
        '/admin/reconnect-authoring' => 'authoring',
        '/admin/live-sessions'       => 'live-sessions',
        '/admin/identities'          => 'identities',
        '/admin/mentoring'           => 'mentoring',
        '/admin/preflight'           => 'preflight',
        '/admin/courses'             => 'curriculum',
        '/admin/orders'              => 'orders',
        '/admin/doubts'              => 'doubts',
        '/admin/batches'             => 'batches',
        '/admin/comms'               => 'comms',
        '/admin/reports'             => 'reports',
        '/admin/audit'               => 'audit',
        '/admin/queues'              => 'queues',
        '/admin/beta'                => 'beta',
        '/admin'                     => 'overview',
    ];

    /**
     * @var array<int, string>
     */
    public const NAV_GROUPS = [
        'FLIGHT DECK',
        '5R CONTENT LAB',
        'SCHOLAR COGNITION',
        'COHORT & INTAKE',
        'RUNTIME & TELEMETRY',
    ];

    /** @var object|null */
    protected $wpdb;

    protected OpsAlertService $alertService;

    public function __construct($wpdb = null, ?OpsAlertService $alertService = null)
    {
        $this->wpdb         = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        $this->alertService = $alertService ?? new OpsAlertService($this->wpdb);
    }

    /**
     * Resolve the active console tab key from an explicit override or normalized request path.
     */
    public function resolveActiveTab(string $requestUri, ?string $explicitTab = null): string
    {
        $cleanExplicit = is_string($explicitTab) ? trim($explicitTab) : '';
        if ($cleanExplicit !== '') {
            return $cleanExplicit;
        }

        $path = (string) (parse_url($requestUri, PHP_URL_PATH) ?: '');
        $homePath = function_exists('home_url') ? (string) (parse_url(home_url(), PHP_URL_PATH) ?: '') : '';
        if ($homePath !== '' && $homePath !== '/' && str_starts_with($path, $homePath)) {
            $path = substr($path, strlen($homePath)) ?: '/';
        }
        $normalized = '/' . trim($path, '/');

        foreach (self::ROUTE_TAB_MAP as $prefix => $tabKey) {
            if ($normalized === $prefix || ($prefix !== '/admin' && str_starts_with($normalized, $prefix . '/'))) {
                return $tabKey;
            }
        }

        return 'overview';
    }

    /**
     * Build the complete navigation, capability, badge, and ops-alert view model for `nav-header.php`.
     *
     * @param array<string, mixed> $precomputedStats Optional stats passed from host controller
     * @return array<string, mixed>
     */
    public function buildNavigationContext(
        ?string $explicitTab = null,
        ?string $requestUri = null,
        array $precomputedStats = []
    ): array {
        $uri = $requestUri ?? (string) ($_SERVER['REQUEST_URI'] ?? '');
        $activeTab = $this->resolveActiveTab($uri, $explicitTab);

        $user = function_exists('wp_get_current_user') ? wp_get_current_user() : null;
        $userId = $user && isset($user->ID) ? (int) $user->ID : 0;

        $isAdmin       = AuthorizationService::isAdminUser($user);
        $canCurriculum = AuthorizationService::canManageCurriculum($user);
        $canCommerce   = AuthorizationService::canManageCommerce($user);
        $canBatches    = AuthorizationService::canManageBatches($user);
        $canCrm        = AuthorizationService::canManageCrm($user);
        $canDoubts     = AuthorizationService::canManageDoubts($user);
        $canMentoring  = $isAdmin || AuthorizationService::isMentorUser($user) || $canDoubts;
        $canComms      = AuthorizationService::canManageComms($user);
        $canReports    = AuthorizationService::canManageReports($user);
        $canAudit      = AuthorizationService::canViewAuditLog($user);
        $canQueues     = AuthorizationService::canManageQueues($user);

        $badges = $this->getCachedBadgeCounts([
            'curriculum' => $canCurriculum,
            'doubts'     => $canDoubts,
            'orders'     => $canCommerce,
            'queues'     => $canQueues,
        ], $precomputedStats);

        $opsAlerts = ($isAdmin || $canQueues) ? $this->alertService->evaluateAlerts() : [
            'status'         => 'healthy',
            'critical_count' => 0,
            'warning_count'  => 0,
            'total_count'    => 0,
            'alerts'         => [],
        ];

        $allNavItems = $this->buildNavItemsDefinition([
            'is_admin'       => $isAdmin,
            'can_curriculum' => $canCurriculum,
            'can_commerce'   => $canCommerce,
            'can_batches'    => $canBatches,
            'can_crm'        => $canCrm,
            'can_doubts'     => $canDoubts,
            'can_mentoring'  => $canMentoring,
            'can_comms'      => $canComms,
            'can_reports'    => $canReports,
            'can_audit'      => $canAudit,
            'can_queues'     => $canQueues,
        ], $badges, $opsAlerts);

        $visibleConsoles = [];
        foreach ($allNavItems as $key => $item) {
            if (!empty($item['visible'])) {
                $visibleConsoles[] = [
                    'key'   => (string) $key,
                    'label' => (string) $item['label'],
                    'group' => (string) $item['group'],
                    'url'   => (string) $item['url'],
                ];
            }
        }

        $displayName = ($user && !empty($user->display_name)) ? (string) $user->display_name : 'Operator';
        $nameParts = preg_split('/\s+/', trim($displayName)) ?: [];
        $initials = count($nameParts) >= 2
            ? strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1))
            : strtoupper(substr(trim($displayName), 0, 2) ?: 'OP');

        $homeTarget = $isAdmin
            ? (function_exists('home_url') ? home_url('/admin') : '/admin')
            : ($visibleConsoles[0]['url'] ?? AuthorizationService::getStaffPrimaryAdminUrl($user));

        return [
            'active_tab'            => $activeTab,
            'user_id'               => $userId,
            'is_admin'              => $isAdmin,
            'role_badge'            => AuthorizationService::getStaffRoleBadge($user),
            'display_name'          => $displayName,
            'initials'              => $initials,
            'home_target'           => $homeTarget,
            'current_console_label' => isset($allNavItems[$activeTab]['label'])
                ? (string) $allNavItems[$activeTab]['label']
                : 'Administration',
            'nav_groups'            => self::NAV_GROUPS,
            'nav_items'             => $allNavItems,
            'visible_consoles'      => $visibleConsoles,
            'badges'                => $badges,
            'ops_alerts'            => $opsAlerts,
        ];
    }

    /**
     * Resolve cached scalar badge counts (`curriculum`, `doubts`, `orders`, `queues`).
     *
     * @param array<string, bool>  $scopes
     * @param array<string, mixed> $precomputedStats
     * @return array<string, int|null>
     */
    public function getCachedBadgeCounts(array $scopes, array $precomputedStats = []): array
    {
        $badges = [
            'curriculum' => null,
            'doubts'     => null,
            'orders'     => null,
            'queues'     => null,
        ];

        if (isset($precomputedStats['real_courses'])) {
            $badges['curriculum'] = (int) $precomputedStats['real_courses'];
        } elseif (isset($precomputedStats['real_courses_count'])) {
            $badges['curriculum'] = (int) $precomputedStats['real_courses_count'];
        }
        if (isset($precomputedStats['open_doubts'])) {
            $badges['doubts'] = (int) $precomputedStats['open_doubts'];
        }
        if (isset($precomputedStats['total_orders'])) {
            $badges['orders'] = (int) $precomputedStats['total_orders'];
        }

        $cached = function_exists('get_transient') ? get_transient(self::BADGE_TRANSIENT_KEY) : false;
        if (is_array($cached)) {
            foreach ($badges as $k => $val) {
                if ($val === null && !empty($scopes[$k]) && array_key_exists($k, $cached)) {
                    $badges[$k] = $cached[$k] !== null ? (int) $cached[$k] : null;
                }
            }
            $allPopulated = true;
            foreach ($scopes as $k => $needed) {
                if ($needed && $badges[$k] === null) {
                    $allPopulated = false;
                    break;
                }
            }
            if ($allPopulated) {
                return $badges;
            }
        }

        if (!$this->wpdb || !method_exists($this->wpdb, 'get_var')) {
            return $badges;
        }

        $prev = method_exists($this->wpdb, 'suppress_errors') ? $this->wpdb->suppress_errors(true) : false;
        try {
            $like = $this->wpdb->esc_like($this->wpdb->prefix . 'cnm_') . '%';
            $foundTables = $this->wpdb->get_col($this->wpdb->prepare('SHOW TABLES LIKE %s', $like)) ?: [];
            $tableMap = array_fill_keys($foundTables, true);

            $coursesTable = $this->wpdb->prefix . 'cnm_courses';
            if ($badges['curriculum'] === null && !empty($scopes['curriculum']) && isset($tableMap[$coursesTable])) {
                $rows = $this->wpdb->get_results("SELECT title, slug, is_test_fixture FROM `{$coursesTable}`", ARRAY_A) ?: [];
                $cnt = 0;
                foreach ($rows as $row) {
                    if (!CourseRepository::isFixtureLikeCourseRow($row)) {
                        $cnt++;
                    }
                }
                $badges['curriculum'] = $cnt;
            }

            $doubtsTable = $this->wpdb->prefix . 'cnm_doubts';
            if ($badges['doubts'] === null && !empty($scopes['doubts']) && isset($tableMap[$doubtsTable])) {
                $badges['doubts'] = (int) $this->wpdb->get_var(
                    "SELECT COUNT(*) FROM `{$doubtsTable}` WHERE status IN ('open', 'pending', 'reopened')"
                );
            }

            $ordersTable = $this->wpdb->prefix . 'cnm_orders';
            if ($badges['orders'] === null && !empty($scopes['orders']) && isset($tableMap[$ordersTable])) {
                $badges['orders'] = (int) $this->wpdb->get_var("SELECT COUNT(*) FROM `{$ordersTable}`");
            }

            $outboxTable = $this->wpdb->prefix . 'cnm_outbox_events';
            if ($badges['queues'] === null && !empty($scopes['queues']) && isset($tableMap[$outboxTable])) {
                $badges['queues'] = (int) $this->wpdb->get_var(
                    "SELECT COUNT(*) FROM `{$outboxTable}` WHERE status IN ('failed', 'dead_letter')"
                );
            }
        } catch (Throwable $e) {
            // Silently tolerate partial migration states
        } finally {
            if (method_exists($this->wpdb, 'suppress_errors')) {
                $this->wpdb->suppress_errors($prev);
            }
        }

        if (function_exists('set_transient')) {
            set_transient(self::BADGE_TRANSIENT_KEY, $badges, self::BADGE_TRANSIENT_TTL);
        }

        return $badges;
    }

    /**
     * Build the ordered nav items map.
     * DOM order keeps `overview` 1st, `curriculum` 2nd, and `beta` near end (`AdminNavigationBrowserTest.js` contract).
     *
     * @param array<string, bool>     $caps
     * @param array<string, int|null> $badges
     * @param array<string, mixed>    $opsAlerts
     * @return array<string, array<string, mixed>>
     */
    protected function buildNavItemsDefinition(array $caps, array $badges, array $opsAlerts): array
    {
        $url = static fn(string $p): string => function_exists('home_url') ? home_url($p) : $p;
        $queueBadge = (int) ($badges['queues'] ?? 0);
        $alertCount = (int) ($opsAlerts['total_count'] ?? 0);

        return [
            'overview' => [
                'label'   => 'Flight Deck',
                'group'   => 'FLIGHT DECK',
                'url'     => $url('/admin'),
                'visible' => !empty($caps['is_admin']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect></svg>',
            ],
            'curriculum' => [
                'label'   => 'Curriculum Matrix',
                'group'   => '5R CONTENT LAB',
                'url'     => $url('/admin/courses'),
                'visible' => !empty($caps['can_curriculum']),
                'badge'   => $badges['curriculum'],
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>',
            ],
            'authoring' => [
                'label'   => '7-Tab Studio',
                'group'   => '5R CONTENT LAB',
                'url'     => $url('/admin/reconnect-authoring'),
                'visible' => !empty($caps['can_curriculum']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>',
            ],
            'doubts' => [
                'label'   => 'Doubt Triage',
                'group'   => 'SCHOLAR COGNITION',
                'url'     => $url('/admin/doubts'),
                'visible' => !empty($caps['can_doubts']),
                'badge'   => $badges['doubts'],
                'warn'    => ((int) ($badges['doubts'] ?? 0) > 0),
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
            ],
            'mentoring' => [
                'label'   => 'Mentorship Loop',
                'group'   => 'SCHOLAR COGNITION',
                'url'     => $url('/admin/mentoring'),
                'visible' => !empty($caps['can_mentoring']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>',
            ],
            'identities' => [
                'label'   => 'Identity Graph',
                'group'   => 'COHORT & INTAKE',
                'url'     => $url('/admin/identities'),
                'visible' => !empty($caps['can_crm']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
            ],
            'orders' => [
                'label'   => 'Admission Ledger',
                'group'   => 'COHORT & INTAKE',
                'url'     => $url('/admin/orders'),
                'visible' => !empty($caps['can_commerce']),
                'badge'   => $badges['orders'],
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>',
            ],
            'batches' => [
                'label'   => 'Batches & Cohorts',
                'group'   => 'COHORT & INTAKE',
                'url'     => $url('/admin/batches'),
                'visible' => !empty($caps['can_batches']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>',
            ],
            'comms' => [
                'label'   => 'Broadcast Centre',
                'group'   => 'COHORT & INTAKE',
                'url'     => $url('/admin/comms'),
                'visible' => !empty($caps['can_comms']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M22 2L11 13"></path><path d="M22 2l-7 20-4-9-9-4 20-7z"></path></svg>',
            ],
            'reports' => [
                'label'   => 'Reports & Exports',
                'group'   => 'COHORT & INTAKE',
                'url'     => $url('/admin/reports'),
                'visible' => !empty($caps['can_reports']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>',
            ],
            'live-sessions' => [
                'label'   => 'Live Broadcasts',
                'group'   => 'RUNTIME & TELEMETRY',
                'url'     => $url('/admin/live-sessions'),
                'visible' => !empty($caps['can_batches']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>',
            ],
            'audit' => [
                'label'   => 'Audit Trail',
                'group'   => 'RUNTIME & TELEMETRY',
                'url'     => $url('/admin/audit'),
                'visible' => !empty($caps['can_audit']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>',
            ],
            'queues' => [
                'label'   => 'Queues & Alerts',
                'group'   => 'RUNTIME & TELEMETRY',
                'url'     => $url('/admin/queues'),
                'visible' => !empty($caps['can_queues']),
                'badge'   => $queueBadge > 0 ? $queueBadge : ($alertCount > 0 ? $alertCount : null),
                'warn'    => ($queueBadge > 0 || $alertCount > 0),
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline></svg>',
            ],
            'beta' => [
                'label'   => 'Lab Diagnostics',
                'group'   => 'RUNTIME & TELEMETRY',
                'url'     => $url('/admin/beta'),
                'visible' => !empty($caps['is_admin']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>',
            ],
            'preflight' => [
                'label'   => 'Launch Preflight',
                'group'   => 'RUNTIME & TELEMETRY',
                'url'     => $url('/admin/preflight'),
                'visible' => !empty($caps['is_admin']),
                'badge'   => null,
                'warn'    => false,
                'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>',
            ],
        ];
    }
}
