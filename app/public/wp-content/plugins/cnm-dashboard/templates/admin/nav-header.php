<?php
/**
 * Shared Admin OS v2 Shell Partial (Left Sidebar + Top Omnibar + Ctrl+K Command Palette)
 *
 * Provides a unified, role/capability-aware Operator OS experience across all CNM admin consoles:
 * - Overview (/admin)
 * - Curriculum (/admin/courses)
 * - Authoring Studio (/admin/reconnect-authoring)
 * - Doubt Desk (/admin/doubts)
 * - Mentoring (/admin/mentoring)
 * - Identities & Import (/admin/identities)
 * - Orders & Admissions (/admin/orders)
 * - Live Sessions (/admin/live-sessions)
 * - Beta Operations (/admin/beta)
 *
 * Preserves 100% of AdminNavigationWorkflowTest.php & AdminNavigationBrowserTest.js contracts.
 *
 * @var string|null $activeTab Currently active tab key (optional; auto-detected if omitted)
 */

if (!defined('ABSPATH')) {
    exit;
}

$currentUri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';

if (empty($activeTab)) {
    if (strpos($currentUri, '/admin/courses') !== false) {
        $activeTab = 'curriculum';
    } elseif (strpos($currentUri, '/admin/reconnect-authoring') !== false) {
        $activeTab = 'authoring';
    } elseif (strpos($currentUri, '/admin/identities') !== false) {
        $activeTab = 'identities';
    } elseif (strpos($currentUri, '/admin/orders') !== false) {
        $activeTab = 'orders';
    } elseif (strpos($currentUri, '/admin/doubts') !== false) {
        $activeTab = 'doubts';
    } elseif (strpos($currentUri, '/admin/mentoring') !== false) {
        $activeTab = 'mentoring';
    } elseif (strpos($currentUri, '/admin/live-sessions') !== false) {
        $activeTab = 'live-sessions';
    } elseif (strpos($currentUri, '/admin/beta') !== false) {
        $activeTab = 'beta';
    } elseif (strpos($currentUri, '/admin/preflight') !== false) {
        $activeTab = 'preflight';
    } else {
        $activeTab = 'overview';
    }
}

$currentUser = wp_get_current_user();
$userId = get_current_user_id();
$roles = (array) ($currentUser ? $currentUser->roles : []);
$isAdmin = current_user_can('manage_options') || in_array('administrator', $roles, true);
$canCrm = $isAdmin || user_can($userId, 'manage_cnm_crm');
$canDoubts = $isAdmin || user_can($userId, 'manage_cnm_doubts') || in_array('tutor', $roles, true) || in_array('cnm_tutor', $roles, true);
$canMentoring = $isAdmin
    || user_can($userId, 'manage_cnm_mentoring')
    || user_can($userId, 'cnm_mentor')
    || user_can($userId, 'manage_cnm_doubts')
    || in_array('mentor', $roles, true)
    || in_array('tutor', $roles, true)
    || in_array('cnm_tutor', $roles, true)
    || in_array('instructor', $roles, true);

// Fast, zero-write live badge telemetry (reuses $overviewStats on /admin; tiny cached scalar checks elsewhere)
$cnmOsBadgeCounts = [
    'curriculum' => null,
    'doubts'     => null,
    'orders'     => null,
];

if (
    isset($overviewStats)
    && is_array($overviewStats)
    && array_key_exists('real_courses', $overviewStats)
    && array_key_exists('open_doubts', $overviewStats)
    && array_key_exists('total_orders', $overviewStats)
) {
    $cnmOsBadgeCounts['curriculum'] = (int) $overviewStats['real_courses'];
    $cnmOsBadgeCounts['doubts']     = (int) $overviewStats['open_doubts'];
    $cnmOsBadgeCounts['orders']     = (int) $overviewStats['total_orders'];
} else {
    $cnmPrecomputedRealCourses = null;
    if (isset($curriculumStats) && is_array($curriculumStats) && array_key_exists('real_courses_count', $curriculumStats)) {
        $cnmPrecomputedRealCourses = (int) $curriculumStats['real_courses_count'];
    } elseif (isset($stats) && is_array($stats) && array_key_exists('real_courses_count', $stats)) {
        $cnmPrecomputedRealCourses = (int) $stats['real_courses_count'];
    }

    static $cnmOsStaticNavTelemetry = null;
    if ($cnmOsStaticNavTelemetry === null) {
        $cnmOsStaticNavTelemetry = [
            'curriculum' => $cnmPrecomputedRealCourses,
            'doubts'     => null,
            'orders'     => null,
        ];
        global $wpdb;
        if (isset($wpdb) && $wpdb instanceof \wpdb) {
            $cnmPrevSuppress = $wpdb->suppress_errors(true);
            try {
                $cnmLikePattern = $wpdb->esc_like($wpdb->prefix . 'cnm_') . '%';
                $cnmFoundTables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $cnmLikePattern)) ?: [];
                $cnmTableMap = array_fill_keys($cnmFoundTables, true);

                $cnmTblCourses = $wpdb->prefix . 'cnm_courses';
                if ($isAdmin && $cnmOsStaticNavTelemetry['curriculum'] === null && isset($cnmTableMap[$cnmTblCourses])) {
                    $cnmCourseRows = $wpdb->get_results(
                        "SELECT title, slug, is_test_fixture FROM {$cnmTblCourses}",
                        ARRAY_A
                    ) ?: [];
                    $cnmRealCourseCnt = 0;
                    foreach ($cnmCourseRows as $cnmCRow) {
                        if (!\CNM\Dashboard\Database\CourseRepository::isFixtureLikeCourseRow($cnmCRow)) {
                            $cnmRealCourseCnt++;
                        }
                    }
                    $cnmOsStaticNavTelemetry['curriculum'] = $cnmRealCourseCnt;
                }

                $cnmTblDoubts = $wpdb->prefix . 'cnm_doubts';
                if ($canDoubts && isset($cnmTableMap[$cnmTblDoubts])) {
                    $cnmOsStaticNavTelemetry['doubts'] = (int) $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$cnmTblDoubts} WHERE status IN ('open', 'pending', 'reopened')"
                    );
                }

                $cnmTblOrders = $wpdb->prefix . 'cnm_orders';
                if ($isAdmin && isset($cnmTableMap[$cnmTblOrders])) {
                    $cnmOsStaticNavTelemetry['orders'] = (int) $wpdb->get_var(
                        "SELECT COUNT(*) FROM {$cnmTblOrders}"
                    );
                }
            } catch (\Throwable $cnmNavErr) {
                // Fail silently on telemetry if schema is mid-migration
            } finally {
                $wpdb->suppress_errors($cnmPrevSuppress);
            }
        }
    } elseif ($cnmPrecomputedRealCourses !== null) {
        $cnmOsStaticNavTelemetry['curriculum'] = $cnmPrecomputedRealCourses;
    }
    $cnmOsBadgeCounts = $cnmOsStaticNavTelemetry;
}

// Grouped Console Definitions (DOM order strictly keeps #adminNav_overview first & #adminNav_curriculum second!)
$allNavItems = [
    'overview' => [
        'label'   => 'Flight Deck',
        'group'   => 'FLIGHT DECK',
        'url'     => home_url('/admin'),
        'visible' => $isAdmin,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect></svg>',
    ],
    'curriculum' => [
        'label'   => 'Curriculum Matrix',
        'group'   => '5R CONTENT LAB',
        'url'     => home_url('/admin/courses'),
        'visible' => $isAdmin,
        'badge'   => $cnmOsBadgeCounts['curriculum'],
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path></svg>',
    ],
    'authoring' => [
        'label'   => '7-Tab Studio',
        'group'   => '5R CONTENT LAB',
        'url'     => home_url('/admin/reconnect-authoring'),
        'visible' => $isAdmin,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>',
    ],
    'doubts' => [
        'label'   => 'Doubt Triage',
        'group'   => 'SCHOLAR COGNITION',
        'url'     => home_url('/admin/doubts'),
        'visible' => $canDoubts,
        'badge'   => $cnmOsBadgeCounts['doubts'],
        'warn'    => ((int) ($cnmOsBadgeCounts['doubts'] ?? 0) > 0),
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>',
    ],
    'mentoring' => [
        'label'   => 'Mentorship Loop',
        'group'   => 'SCHOLAR COGNITION',
        'url'     => home_url('/admin/mentoring'),
        'visible' => $canMentoring,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>',
    ],
    'identities' => [
        'label'   => 'Identity Graph',
        'group'   => 'COHORT & INTAKE',
        'url'     => home_url('/admin/identities'),
        'visible' => $canCrm,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>',
    ],
    'orders' => [
        'label'   => 'Admission Ledger',
        'group'   => 'COHORT & INTAKE',
        'url'     => home_url('/admin/orders'),
        'visible' => $isAdmin,
        'badge'   => $cnmOsBadgeCounts['orders'],
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>',
    ],
    'live-sessions' => [
        'label'   => 'Live Broadcasts',
        'group'   => 'RUNTIME & TELEMETRY',
        'url'     => home_url('/admin/live-sessions'),
        'visible' => $isAdmin,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>',
    ],
    'beta' => [
        'label'   => 'Lab Diagnostics',
        'group'   => 'RUNTIME & TELEMETRY',
        'url'     => home_url('/admin/beta'),
        'visible' => $isAdmin,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>',
    ],
    'preflight' => [
        'label'   => 'Launch Preflight',
        'group'   => 'RUNTIME & TELEMETRY',
        'url'     => home_url('/admin/preflight'),
        'visible' => $isAdmin,
        'badge'   => null,
        'warn'    => false,
        'icon'    => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>',
    ],
];

$navGroups = [
    'FLIGHT DECK',
    '5R CONTENT LAB',
    'SCHOLAR COGNITION',
    'COHORT & INTAKE',
    'RUNTIME & TELEMETRY',
];

// Operator identity & initials
$roleBadge = 'STAFF';
if ($isAdmin) {
    $roleBadge = 'ADMINISTRATOR';
} elseif ($canDoubts || $canMentoring) {
    $roleBadge = 'TUTOR / MENTOR';
} elseif ($canCrm) {
    $roleBadge = 'CRM OPERATOR';
}

$adminDisplayName = ($currentUser && !empty($currentUser->display_name))
    ? (string) $currentUser->display_name
    : 'Operator';

$cnmNameParts = preg_split('/\s+/', trim($adminDisplayName)) ?: [];
if (count($cnmNameParts) >= 2) {
    $cnmOperatorInitials = strtoupper(substr($cnmNameParts[0], 0, 1) . substr($cnmNameParts[1], 0, 1));
} else {
    $cnmOperatorInitials = strtoupper(substr(trim($adminDisplayName), 0, 2) ?: 'OP');
}

$cnmCurrentConsoleLabel = isset($allNavItems[$activeTab]['label'])
    ? (string) $allNavItems[$activeTab]['label']
    : 'Administration';

// Switched student cookie detection for topbar indicator
$cnmOsSwitchedId = ($isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id']))
    ? max(0, (int) $_COOKIE['cnm_admin_switched_student_id'])
    : 0;

// Export ONLY visible consoles for client-side Command Palette
$cnmVisibleConsolesForCmdk = [];
foreach ($allNavItems as $cKey => $cItem) {
    if (!empty($cItem['visible'])) {
        $cnmVisibleConsolesForCmdk[] = [
            'key'   => (string) $cKey,
            'label' => (string) $cItem['label'],
            'group' => (string) $cItem['group'],
            'url'   => (string) $cItem['url'],
        ];
    }
}
$cnmConsolesJson = wp_json_encode(
    $cnmVisibleConsolesForCmdk,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';

// Resolve Admin OS v2 CSS & JS URLs via AssetManifest (with automatic filemtime fallback)
$cnmOsPluginMainFile = defined('CNM_DASHBOARD_DIR')
    ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
    : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
$cnmOsBaseVer = !empty($version)
    ? (string) $version
    : (function_exists('cnm_config') ? (string) cnm_config('app.version', '2.0.0') : '2.0.0');
$cnmOsAssetUrl = static function (string $relPath) use ($cnmOsPluginMainFile, $cnmOsBaseVer): string {
    if (class_exists(\CNM\Dashboard\Services\Assets\AssetManifest::class)) {
        return \CNM\Dashboard\Services\Assets\AssetManifest::url($relPath, $cnmOsBaseVer);
    }
    $disk = dirname(__DIR__, 2) . '/assets/' . ltrim($relPath, '/');
    $ver = is_file($disk) ? ($cnmOsBaseVer . '.' . (string) filemtime($disk)) : $cnmOsBaseVer;
    return plugins_url('assets/' . ltrim($relPath, '/'), $cnmOsPluginMainFile) . '?ver=' . rawurlencode($ver);
};
$cnmOsCssHref    = $cnmOsAssetUrl('css/admin-os-shell.css');
$cnmOsJsHref     = $cnmOsAssetUrl('js/admin-os-shell.js');
$cnmOsTokensHref = $cnmOsAssetUrl('css/cnm-design-tokens.css');
$cnmOsUiPrimHref = $cnmOsAssetUrl('js/cnm-ui-primitives.js');

$cnmOsRestRoot    = rest_url();
$cnmOsRestNonce   = wp_create_nonce('wp_rest');
$cnmOsSwitchNonce = $isAdmin ? wp_create_nonce('cnm_admin_switch_action') : '';
?>
<script>
(function() {
    var d = document.documentElement;
    d.classList.add('has-cnm-admin-os');
    try {
        var t = localStorage.getItem('cnm_admin_os_theme');
        d.setAttribute('data-cnm-admin-theme', (t === 'light' || t === 'dark') ? t : 'dark');
        if (localStorage.getItem('cnm_admin_os_rail') === 'collapsed') {
            d.setAttribute('data-cnm-rail-collapsed', '1');
        } else {
            d.removeAttribute('data-cnm-rail-collapsed');
        }
    } catch (e) {
        d.setAttribute('data-cnm-admin-theme', 'dark');
    }
})();
</script>
<link rel="stylesheet" id="cnm-design-tokens-css" href="<?php echo esc_url($cnmOsTokensHref); ?>">
<link rel="stylesheet" id="cnm-admin-os-shell-css" href="<?php echo esc_url($cnmOsCssHref); ?>">
<?php if (!defined('CNM_UI_PRIMITIVES_RENDERED')) { define('CNM_UI_PRIMITIVES_RENDERED', true); ?>
<script src="<?php echo esc_url($cnmOsUiPrimHref); ?>"></script>
<?php } ?>

<header class="cnm-admin-shell-header" role="banner">
    <div class="cnm-os-rail-head">
        <a href="<?php echo esc_url($isAdmin ? home_url('/admin') : ($cnmVisibleConsolesForCmdk[0]['url'] ?? home_url('/'))); ?>" class="cnm-os-brand" title="CNM // SYSTEM LABS — Rank Engineering Core">
            <span class="cnm-os-monogram" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" focusable="false">
                    <polygon points="12 2 20.5 7 20.5 17 12 22 3.5 17 3.5 7 12 2"></polygon>
                    <circle cx="12" cy="12" r="3"></circle>
                </svg>
            </span>
            <span class="cnm-os-brand-copy">
                <span class="cnm-os-brand-title">CNM // SYSTEM LABS</span>
                <span class="cnm-os-brand-sub">RANK ENGINEERING CORE</span>
            </span>
        </a>
    </div>

    <nav class="cnm-admin-nav-bar" aria-label="Administrative Consoles">
        <?php foreach ($navGroups as $groupName): ?>
            <?php
            $groupItems = array_filter(
                $allNavItems,
                static fn(array $it): bool => !empty($it['visible']) && ($it['group'] ?? '') === $groupName
            );
            if (empty($groupItems)) {
                continue;
            }
            ?>
            <div class="cnm-os-nav-group-label" aria-hidden="true"><?php echo esc_html($groupName); ?></div>
            <?php foreach ($groupItems as $key => $item): ?>
                <?php
                $isItemActive = ($activeTab === $key);
                $badgeVal = $item['badge'] ?? null;
                $hasBadge = ($badgeVal !== null && (int) $badgeVal > 0);
                $tooltipText = $hasBadge
                    ? ($item['label'] . ' (' . (int) $badgeVal . ')')
                    : (string) $item['label'];
                ?>
                <a href="<?php echo esc_url($item['url']); ?>"
                   id="adminNav_<?php echo esc_attr($key); ?>"
                   class="cnm-admin-nav-item <?php echo $isItemActive ? 'active' : ''; ?>"
                   title="<?php echo esc_attr($tooltipText); ?>"
                   <?php echo $isItemActive ? 'aria-current="page"' : ''; ?>
                   data-nav-tab="<?php echo esc_attr($key); ?>">
                    <span class="nav-icon" aria-hidden="true"><?php echo $item['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- hardcoded static SVG ?></span>
                    <span class="cnm-os-nav-label"><?php echo esc_html($item['label']); ?></span>
                    <?php if ($hasBadge): ?>
                        <span class="cnm-os-nav-badge <?php echo !empty($item['warn']) ? 'is-warn' : ''; ?>" aria-hidden="true">
                            <?php echo (int) $badgeVal; ?>
                        </span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="cnm-os-rail-footer">
        <div class="cnm-os-operator-row">
            <span class="cnm-os-operator-avatar" aria-hidden="true"><?php echo esc_html($cnmOperatorInitials); ?></span>
            <div class="cnm-os-user-info">
                <span class="cnm-os-user-name" title="<?php echo esc_attr($adminDisplayName); ?>">
                    <?php echo esc_html($adminDisplayName); ?>
                </span>
                <span class="cnm-os-role-badge <?php echo $isAdmin ? 'is-admin' : ''; ?>">
                    <?php echo esc_html($roleBadge); ?>
                </span>
            </div>
        </div>
        <div class="cnm-os-rail-actions">
            <a href="<?php echo esc_url(home_url('/logout')); ?>" class="cnm-admin-signout-btn" title="Sign out of administration session">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                <span class="cnm-os-signout-label">Sign Out</span>
            </a>
            <button type="button" id="cnm-os-rail-collapse-btn" class="cnm-os-rail-collapse-btn" aria-label="Toggle sidebar width" aria-expanded="true" title="Collapse sidebar">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><polyline points="15 18 9 12 15 6"></polyline></svg>
            </button>
        </div>
    </div>
</header>

<div class="cnm-os-topbar" role="region" aria-label="System Labs Instrumentation Bar">
    <div class="cnm-os-topbar-left">
        <button type="button" id="cnm-os-topbar-rail-btn" class="cnm-os-topbar-rail-btn" aria-label="Toggle sidebar width" aria-expanded="true" title="Toggle sidebar">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line></svg>
        </button>
        <div class="cnm-os-breadcrumb" aria-label="Console location">
            <a href="<?php echo esc_url($isAdmin ? home_url('/admin') : ($cnmVisibleConsolesForCmdk[0]['url'] ?? home_url('/'))); ?>" class="cnm-os-bc-root">SYSTEM LABS</a>
            <span class="cnm-os-bc-sep" aria-hidden="true">&rsaquo;</span>
            <span class="cnm-os-bc-current"><?php echo esc_html($cnmCurrentConsoleLabel); ?></span>
        </div>
        <span class="cnm-os-engine-pill" aria-hidden="true">
            <span class="cnm-os-pulse-dot"></span>
            <span>5R CORE NOMINAL</span>
        </span>
    </div>

    <div class="cnm-os-topbar-center">
        <button type="button"
                id="cnm-os-cmdk-trigger"
                class="cnm-os-cmdk-trigger"
                aria-haspopup="dialog"
                aria-expanded="false"
                aria-controls="cnm-os-cmdk-modal">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <span class="cnm-os-cmdk-placeholder">Execute command, inspect scholar #ID, or jump to 5R lab...</span>
            <kbd class="cnm-os-cmdk-kbd">Ctrl K</kbd>
        </button>
    </div>

    <div class="cnm-os-topbar-right">
        <span class="cnm-os-clock" id="cnm-os-live-clock" aria-hidden="true"><?php echo esc_html(wp_date('H:i:s', null, new \DateTimeZone('Asia/Kolkata'))); ?> IST</span>

        <?php if ($cnmOsSwitchedId > 0): ?>
            <a href="<?php echo esc_url(home_url('/dashboard')); ?>"
               class="cnm-os-switched-pill"
               title="Open switched scholar workspace (#<?php echo (int) $cnmOsSwitchedId; ?>)">
                <span class="cnm-os-switched-dot" aria-hidden="true"></span>
                <span class="cnm-os-switched-label">Viewing Scholar</span>
                <span>#<?php echo (int) $cnmOsSwitchedId; ?> &nearr;</span>
            </a>
        <?php endif; ?>

        <div class="cnm-os-theme-switch" role="group" aria-label="Workspace color theme">
            <button type="button"
                    id="cnm-os-theme-dark"
                    class="cnm-os-theme-btn is-active"
                    data-theme-value="dark"
                    aria-pressed="true"
                    title="Obsidian Lab Mode">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"></path></svg>
                <span class="cnm-os-theme-btn-label">Obsidian</span>
            </button>
            <button type="button"
                    id="cnm-os-theme-light"
                    class="cnm-os-theme-btn"
                    data-theme-value="light"
                    aria-pressed="false"
                    title="Alabaster Lab Mode">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>
                <span class="cnm-os-theme-btn-label">Alabaster</span>
            </button>
        </div>
    </div>
</div>

<div id="cnm-os-cmdk-modal"
     class="cnm-os-cmdk-backdrop"
     role="dialog"
     aria-modal="true"
     aria-label="Operator Command Palette"
     aria-hidden="true"
     data-is-admin="<?php echo $isAdmin ? '1' : '0'; ?>"
     data-rest-root="<?php echo esc_attr($cnmOsRestRoot); ?>"
     data-rest-nonce="<?php echo esc_attr($cnmOsRestNonce); ?>"
     data-admin-url="<?php echo esc_attr(home_url('/admin')); ?>"
     data-switch-url="<?php echo esc_attr(home_url('/admin/switch')); ?>"
     data-switch-nonce="<?php echo esc_attr($cnmOsSwitchNonce); ?>"
     data-switched-student="<?php echo (int) $cnmOsSwitchedId; ?>"
     data-consoles="<?php echo esc_attr($cnmConsolesJson); ?>">
    <div class="cnm-os-cmdk-dialog">
        <div class="cnm-os-cmdk-head">
            <span class="cnm-os-cmdk-search-icon" aria-hidden="true">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" focusable="false"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            </span>
            <input type="text"
                   id="cnm-os-cmdk-input"
                   class="cnm-os-cmdk-input"
                   role="combobox"
                   aria-autocomplete="list"
                   aria-expanded="false"
                   aria-controls="cnm-os-cmdk-results"
                   aria-label="Search students, courses, consoles, or quick actions"
                   autocomplete="off"
                   spellcheck="false"
                   placeholder="<?php echo esc_attr($isAdmin ? 'Search scholars (#ID, name, email), 5R modules, or lab commands...' : 'Jump to lab console or switch surface...'); ?>">
            <span id="cnm-os-cmdk-spinner" class="cnm-os-cmdk-spinner" aria-hidden="true"></span>
            <button type="button" id="cnm-os-cmdk-close" class="cnm-os-cmdk-close" aria-label="Close command palette">Esc</button>
        </div>
        <div id="cnm-os-cmdk-results" class="cnm-os-cmdk-results" role="listbox" aria-label="Command palette results"></div>
        <div class="cnm-os-cmdk-foot">
            <div class="cnm-os-cmdk-hints">
                <span><kbd>&uarr;</kbd> <kbd>&darr;</kbd> Navigate</span>
                <span><kbd>&crarr;</kbd> Open / Inspect</span>
                <span><kbd>Esc</kbd> Close</span>
            </div>
            <span>CNM // SYSTEM LABS · 5R CORE</span>
        </div>
    </div>
</div>

<script src="<?php echo esc_url($cnmOsJsHref); ?>"></script>
