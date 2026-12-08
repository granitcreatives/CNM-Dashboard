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

$precomputedStats = [];
if (isset($overviewStats) && is_array($overviewStats)) {
    $precomputedStats = $overviewStats;
} elseif (isset($curriculumStats) && is_array($curriculumStats)) {
    $precomputedStats = $curriculumStats;
} elseif (isset($stats) && is_array($stats)) {
    $precomputedStats = $stats;
}

if (!isset($navContext) || !is_array($navContext)) {
    $navService = new \CNM\Dashboard\Services\Ops\AdminNavigationService();
    $navContext = $navService->buildNavigationContext(
        isset($activeTab) ? (string) $activeTab : null,
        (string) ($_SERVER['REQUEST_URI'] ?? ''),
        $precomputedStats
    );
}

$activeTab               = (string) ($navContext['active_tab'] ?? ($activeTab ?? 'overview'));
$isAdmin                 = !empty($navContext['is_admin']);
$allNavItems             = is_array($navContext['nav_items'] ?? null) ? $navContext['nav_items'] : [];
$navGroups               = is_array($navContext['nav_groups'] ?? null) ? $navContext['nav_groups'] : \CNM\Dashboard\Services\Ops\AdminNavigationService::NAV_GROUPS;
$roleBadge               = (string) ($navContext['role_badge'] ?? 'STAFF');
$adminDisplayName        = (string) ($navContext['display_name'] ?? 'Operator');
$cnmOperatorInitials     = (string) ($navContext['initials'] ?? 'OP');
$cnmCurrentConsoleLabel  = (string) ($navContext['current_console_label'] ?? 'Administration');
$cnmHomeTarget           = (string) ($navContext['home_target'] ?? home_url('/admin'));
$cnmVisibleConsolesForCmdk = is_array($navContext['visible_consoles'] ?? null) ? $navContext['visible_consoles'] : [];
$cnmOpsAlerts            = is_array($navContext['ops_alerts'] ?? null) ? $navContext['ops_alerts'] : ['total_count' => 0, 'alerts' => []];

// Switched student cookie detection for topbar indicator
$cnmOsSwitchedId = ($isAdmin && !empty($_COOKIE['cnm_admin_switched_student_id']))
    ? max(0, (int) $_COOKIE['cnm_admin_switched_student_id'])
    : 0;

$cnmConsolesJson = wp_json_encode(
    $cnmVisibleConsolesForCmdk,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]';

// Resolve Admin OS v2 CSS & JS handles via WordPress enqueue + AssetManifest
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
<?php
cnm_enqueue_print_style('css/cnm-design-tokens.css', 'cnm-design-tokens');
cnm_enqueue_print_style('css/admin-os-shell.css', 'cnm-admin-os-shell');
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    cnm_enqueue_print_script('js/cnm-ui-primitives.js', 'cnm-ui-primitives', [], false, false);
}
?>

<header class="cnm-admin-shell-header" role="banner">
    <div class="cnm-os-rail-head">
        <a href="<?php echo esc_url($cnmHomeTarget); ?>" class="cnm-os-brand" title="CNM // SYSTEM LABS — Rank Engineering Core">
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
            <a href="<?php echo esc_url($cnmHomeTarget); ?>" class="cnm-os-bc-root">SYSTEM LABS</a>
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

<?php cnm_enqueue_print_script('js/admin-os-shell.js', 'cnm-admin-os-shell'); ?>

<?php if ($activeTab === 'overview' && !empty($cnmOpsAlerts['alerts'])): ?>
    <aside class="cnm-os-ops-alert-strip" role="status" aria-label="Automated Operational Alerts">
        <div class="cnm-os-ops-alert-strip-head">
            <span class="cnm-os-ops-alert-badge <?php echo ($cnmOpsAlerts['status'] ?? '') === 'critical' ? 'is-critical' : 'is-warning'; ?>">
                <?php echo ($cnmOpsAlerts['status'] ?? '') === 'critical' ? 'CRITICAL OPS ALERT' : 'OPS WARNING'; ?>
            </span>
            <span class="cnm-os-ops-alert-summary">
                <?php echo (int) ($cnmOpsAlerts['total_count'] ?? 0); ?> active operational threshold alerts detected
            </span>
        </div>
        <div class="cnm-os-ops-alert-items">
            <?php foreach (array_slice((array) $cnmOpsAlerts['alerts'], 0, 3) as $cnmAlert): ?>
                <div class="cnm-os-ops-alert-item <?php echo ($cnmAlert['severity'] ?? '') === 'critical' ? 'is-critical' : 'is-warning'; ?>">
                    <span class="cnm-os-ops-alert-title"><?php echo esc_html((string) ($cnmAlert['title'] ?? '')); ?></span>
                    <a href="<?php echo esc_url((string) ($cnmAlert['action_url'] ?? home_url('/admin/queues'))); ?>" class="cnm-os-ops-alert-link">
                        <?php echo esc_html((string) ($cnmAlert['action_label'] ?? 'Inspect')); ?> &rarr;
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </aside>
<?php endif; ?>
