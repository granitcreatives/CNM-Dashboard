<?php
/**
 * Shared Component: Canonical REFOCUS Program Navigation Sidebar
 *
 * Visual Reference: REFOCUS Mock Autopsy v1
 *
 * Rules:
 * - Desktop expanded width: 248px
 * - Exactly one active item with subdued gold-tinted background, gold left indicator, gold icon, gold label
 * - Solid gold reserved for primary action buttons only
 * - Uniform typography, row height >= 44px touch targets
 * - Clean SVG outline icons across all 10 tools
 * - Mobile navigation drawer with modal focus, backdrop, and close control
 * - Strategy Sessions unconditionally active and linked for entitled students
 *
 * Variables passed or in scope:
 * @var string|null              $activeKey       Active tool key (e.g. 'overview', 'rank_snapshot', 'mock_autopsy')
 * @var int|null                 $studentId       Student ID
 * @var bool|null                $isParentView    Whether viewed by a linked parent
 * @var string|null              $studentInitials Two-letter student initials
 * @var array<string,mixed>|null $navigation      Optional navigation array from controller/service
 */

if (!defined('ABSPATH')) {
    exit;
}

$curActiveKey = !empty($activeKey) ? (string) $activeKey : 'overview';
$targetStudentId = isset($studentId) ? (int) $studentId : (int) get_current_user_id();
$isParentViewer = !empty($isParentView);
$initials = !empty($studentInitials) ? (string) $studentInitials : 'ST';

if (empty($navigation) || !is_array($navigation)) {
    if (function_exists('cnm_app')) {
        try {
            /** @var \CNM\Dashboard\Services\Refocus\RefocusHomeService $homeService */
            $homeService = cnm_app(\CNM\Dashboard\Services\Refocus\RefocusHomeService::class);
            $navigation = $homeService->buildProgramNavigation($targetStudentId, $isParentViewer, $curActiveKey);
        } catch (\Throwable $e) {
            $navigation = [];
        }
    }
}

$backWorkspace = is_array($navigation['back_to_workspace'] ?? null)
    ? $navigation['back_to_workspace']
    : [
        'label' => $isParentViewer ? 'Parent portal' : 'My workspace',
        'url'   => $isParentViewer ? add_query_arg('student_id', $targetStudentId, site_url('/parent')) : site_url('/dashboard#today'),
    ];

$overviewNav = is_array($navigation['overview'] ?? null)
    ? $navigation['overview']
    : [
        'key'        => 'overview',
        'label'      => 'Overview',
        'url'        => $isParentViewer ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus')) : site_url('/dashboard/refocus'),
        'active'     => ($curActiveKey === 'overview'),
        'accessible' => true,
    ];

$navGroups = is_array($navigation['groups'] ?? null) ? $navigation['groups'] : [];
$footerWorkspace = is_array($navigation['footer_workspace'] ?? null)
    ? $navigation['footer_workspace']
    : [
        'label' => $isParentViewer ? 'Parent portal' : 'Student workspace',
        'url'   => $backWorkspace['url'],
    ];

$brandHomeUrl = $isParentViewer
    ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus'))
    : site_url('/dashboard/refocus');

if (!function_exists('cnm_render_rh_nav_svg')) {
    function cnm_render_rh_nav_svg(string $key): string {
        return match ($key) {
            'overview' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>',
            'rank_snapshot' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V10"/><path d="M12 20V4"/><path d="M18 20v-6"/></svg>',
            'blueprint' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8"/><path d="M8 12h8"/><path d="M8 17h5"/></svg>',
            'weekly_planner' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
            'daily_missions' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/></svg>',
            'focus_blocks' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5"/><path d="M9 2h6"/></svg>',
            'mock_autopsy' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>',
            'weekly_review' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 20V14"/><path d="M12 20V8"/><path d="M18 20V4"/></svg>',
            'strategy_sessions' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
            'progress_wins' => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 21h8"/><path d="M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0V4z"/><path d="M17 5h3v2a3 3 0 0 1-3 3"/><path d="M7 5H4v2a3 3 0 0 0 3 3"/></svg>',
            default => '<svg class="cnm-rh-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
        };
    }
}
if (!defined('CNM_UI_PRIMITIVES_RENDERED')) {
    define('CNM_UI_PRIMITIVES_RENDERED', true);
    $cnmRfHeadPluginFile = defined('CNM_DASHBOARD_DIR')
        ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
        : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
    $cnmRfTokensDisk = dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css';
    $cnmRfUiPrimDisk = dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js';
    $cnmRfTokensVer  = is_file($cnmRfTokensDisk) ? (string) filemtime($cnmRfTokensDisk) : '1.0.0';
    $cnmRfUiPrimVer  = is_file($cnmRfUiPrimDisk) ? (string) filemtime($cnmRfUiPrimDisk) : '1.0.0';
    $cnmRfTokensUrl  = plugins_url('assets/css/cnm-design-tokens.css', $cnmRfHeadPluginFile);
    $cnmRfUiPrimUrl  = plugins_url('assets/js/cnm-ui-primitives.js', $cnmRfHeadPluginFile);
    ?>
    <link rel="stylesheet" href="<?php echo esc_url($cnmRfTokensUrl); ?>?ver=<?php echo esc_attr($cnmRfTokensVer); ?>">
    <script src="<?php echo esc_url($cnmRfUiPrimUrl); ?>?ver=<?php echo esc_attr($cnmRfUiPrimVer); ?>"></script>
    <?php
}
?>
<!-- Program Navigation Rail (Canonical REFOCUS Sidebar) -->
<aside class="cnm-rh-rail" id="cnmRhNavDrawer" aria-label="REFOCUS program navigation">
    <div class="cnm-rh-rail-top">
        <a class="cnm-rh-brand" href="<?php echo esc_url($brandHomeUrl); ?>">
            <span class="cnm-rh-brand-mark">CNM</span>
            <span class="cnm-rh-brand-sub">SYSTEM LABS</span>
            <span class="cnm-rh-brand-prog">REFOCUS</span>
        </a>
        <button type="button" class="cnm-rh-drawer-close" id="cnmRhDrawerCloseBtn" aria-label="Close program menu">
            &#10005; Close
        </button>
    </div>

    <a class="cnm-rh-back-workspace" href="<?php echo esc_url((string) $backWorkspace['url']); ?>">
        <span aria-hidden="true">&larr;</span>
        <span><?php echo esc_html((string) $backWorkspace['label']); ?></span>
    </a>

    <!-- Universal Quick Search & Streak Header in Sidebar -->
    <?php
        $sidebarStreakDays = 0;
        $sidebarPulseClass = '\\CNM\\Dashboard\\App\\Services\\Intelligence\\StudentPulseService';
        if ($targetStudentId > 0 && class_exists($sidebarPulseClass)) {
            try {
                $sidebarPulseSvc = new $sidebarPulseClass();
                if (method_exists($sidebarPulseSvc, 'getPulseSnapshot')) {
                    $sidebarPulseSnap = $sidebarPulseSvc->getPulseSnapshot($targetStudentId);
                    if (is_array($sidebarPulseSnap) && is_array($sidebarPulseSnap['xp_boost'] ?? null)) {
                        $sidebarStreakDays = max(0, (int) ($sidebarPulseSnap['xp_boost']['streak_days'] ?? 0));
                    }
                }
            } catch (\Throwable $e) {
                $sidebarStreakDays = 0;
            }
        }
        $sidebarStreakLabel = $sidebarStreakDays . 'd Streak';
    ?>
    <div class="cnm-rh-sidebar-hud" style="padding: 0 14px 12px; display: flex; flex-direction: column; gap: 8px;">
        <button type="button" class="cnm-header-search-btn" id="cnmOpenCommandPalette" title="Search" aria-label="Search" style="width: 100%; display: inline-flex; align-items: center; justify-content: flex-start; gap: 8px; padding: 8px 12px; min-height: 44px; background: rgba(17, 26, 43, 0.85); border: 1px solid #23354E; border-radius: 8px; color: #8E9EB5; font-size: 12.5px; font-weight: 500; cursor: pointer; transition: all 0.15s ease;">
            <span style="display: inline-flex; align-items: center; gap: 6px;">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <span>Search</span>
            </span>
        </button>
        <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>"
               id="cnmShellStreakPill"
               class="cnm-shell-streak-pill<?php echo $sidebarStreakDays >= 3 ? ' is-hot' : ''; ?>"
               aria-label="<?php echo esc_attr($sidebarStreakLabel . ' — view progress'); ?>"
               title="<?php echo esc_attr($sidebarStreakLabel); ?>"
               style="flex: 1; min-height: 44px; font-size: 12px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; padding: 6px 10px; background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.3); border-radius: 8px; color: #F59E0B; text-decoration: none; font-weight: 700;">
                <span class="cnm-shell-streak-flame" aria-hidden="true">🔥</span>
                <span class="cnm-shell-streak-days" id="cnmShellStreakDays"><?php echo esc_html($sidebarStreakLabel); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#programs')); ?>" class="cnm-header-programs-btn" style="min-height: 44px; display: inline-flex; align-items: center; gap: 4px; padding: 6px 10px; background: #111A2B; border: 1px solid #2B3B52; border-radius: 8px; color: #BBC7D8; font-size: 12px; font-weight: 600; text-decoration: none;">
                Programs
            </a>
        </div>
        <?php
        if (function_exists('cnm_render_mode_switcher_html')) {
            echo cnm_render_mode_switcher_html((int) ($targetStudentId ?? 0), 'sidebar');
        }
        $refocusUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang((int) ($targetStudentId ?? 0)) : 'en';
        if (function_exists('cnm_render_lang_toggle_html')) {
            echo cnm_render_lang_toggle_html($refocusUiLang, 'sidebar');
        }
        ?>
    </div>

    <div class="cnm-rh-overview-wrap">
        <?php $isOverviewActive = ($curActiveKey === 'overview'); ?>
        <?php if (!empty($overviewNav['accessible'])): ?>
            <a class="cnm-rh-nav-link<?php echo $isOverviewActive ? ' is-active' : ''; ?>"
               href="<?php echo esc_url((string) $overviewNav['url']); ?>"
               data-rh-nav-key="overview"
               <?php echo $isOverviewActive ? 'aria-current="page"' : ''; ?>>
                <?php echo cnm_render_rh_nav_svg('overview'); ?>
                <span><?php echo esc_html((string) $overviewNav['label']); ?></span>
            </a>
        <?php else: ?>
            <div class="cnm-rh-nav-disabled" aria-disabled="true">
                <span class="cnm-rh-nav-disabled-left">
                    <?php echo cnm_render_rh_nav_svg('overview'); ?>
                    <span><?php echo esc_html((string) $overviewNav['label']); ?></span>
                </span>
            </div>
        <?php endif; ?>
    </div>

    <?php
    $rhHasRefocusPro = true;
    $rhStudentEvalId = (int) ($targetStudentId ?? 0);
    if ($rhStudentEvalId > 0 && function_exists('cnm_evaluate_subtool_access')) {
        $rhBpEval = cnm_evaluate_subtool_access($rhStudentEvalId, 'refocus', 'blueprint', false);
        $rhHasRefocusPro = !empty($rhBpEval['allowed']);
    }
    $rhProOnlyNavKeys = ['blueprint', 'weekly_planner', 'mock_autopsy', 'weekly_review', 'strategy_sessions'];
    ?>
    <?php if (!empty($navGroups)): ?>
        <nav class="cnm-rh-nav-groups" aria-label="REFOCUS tools">
            <?php foreach ($navGroups as $group): ?>
                <div class="cnm-rh-nav-group">
                    <div class="cnm-rh-nav-heading"><?php echo esc_html((string) ($group['heading'] ?? '')); ?></div>
                    <?php foreach (($group['items'] ?? []) as $item): ?>
                        <?php
                        $itemKey = (string) ($item['key'] ?? '');
                        $isActive = ($curActiveKey === $itemKey);
                        $showRhProTag = (!$rhHasRefocusPro && in_array($itemKey, $rhProOnlyNavKeys, true));
                        $rhLexMap = [
                            'rank_snapshot'     => 'refocus.nav.rank_snapshot',
                            'blueprint'         => 'refocus.nav.blueprint',
                            'weekly_planner'    => 'refocus.nav.weekly_planner',
                            'daily_missions'    => 'refocus.nav.daily_missions',
                            'focus_blocks'      => 'refocus.nav.focus_blocks',
                            'mock_autopsy'      => 'refocus.nav.mock_autopsy',
                            'weekly_review'     => 'refocus.nav.weekly_review',
                            'strategy_sessions' => 'refocus.nav.strategy',
                            'progress_wins'     => 'refocus.nav.progress_wins',
                        ];
                        $rhLexKey = $rhLexMap[$itemKey] ?? '';
                        $rhItemLabel = ($rhLexKey !== '' && function_exists('cnm_lex'))
                            ? cnm_lex($rhLexKey, $rhStudentEvalId, (string) $item['label'])
                            : (string) $item['label'];
                        ?>
                        <?php if (!empty($item['accessible'])): ?>
                            <a class="cnm-rh-nav-link<?php echo $isActive ? ' is-active' : ''; ?>"
                               href="<?php echo esc_url((string) $item['url']); ?>"
                               data-rh-nav-key="<?php echo esc_attr($itemKey); ?>"
                               <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                                <?php echo cnm_render_rh_nav_svg($itemKey); ?>
                                <span<?php echo $rhLexKey !== '' ? (' data-cnm-lex="' . esc_attr($rhLexKey) . '"') : ''; ?>><?php echo esc_html($rhItemLabel); ?></span>
                                <?php if ($showRhProTag): ?>
                                    <span class="cnm-rh-pro-tag">PRO</span>
                                <?php endif; ?>
                            </a>
                        <?php else: ?>
                            <div class="cnm-rh-nav-disabled"
                                 aria-disabled="true"
                                 title="<?php echo esc_attr((string) ($item['unavailable_reason'] ?? 'Unavailable')); ?>">
                                <span class="cnm-rh-nav-disabled-left">
                                    <?php echo cnm_render_rh_nav_svg($itemKey); ?>
                                    <span><?php echo esc_html((string) $item['label']); ?></span>
                                </span>
                                <span><?php echo esc_html((string) ($item['unavailable_badge'] ?? 'Unavailable')); ?></span>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="cnm-rh-rail-footer">
        <a class="cnm-rh-workspace-footer-link" href="<?php echo esc_url(site_url('/dashboard/profile')); ?>">
            <span class="cnm-rh-avatar" aria-hidden="true"><?php echo esc_html($initials); ?></span>
            <span><?php echo esc_html((string) $footerWorkspace['label']); ?> &rsaquo;</span>
        </a>
    </div>
</aside>

<script>
(function () {
    if (window.__cnmRhDrawerInitialized) return;
    window.__cnmRhDrawerInitialized = true;

    function initDrawer() {
        var menuBtn = document.getElementById('cnmRhMenuBtn');
        var closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        var drawer = document.getElementById('cnmRhNavDrawer');
        var backdrop = document.getElementById('cnmRhBackdrop');
        var lastFocusedBeforeOpen = null;
        var isolatedEls = [];

        if (!drawer) return;

        function isMobile() {
            return window.matchMedia('(max-width: 959px)').matches;
        }

        function isolateBackground() {
            unisolateBackground();
            var curr = drawer;
            while (curr && curr !== document.body) {
                var parent = curr.parentElement;
                if (!parent) break;
                var siblings = Array.prototype.slice.call(parent.children);
                for (var i = 0; i < siblings.length; i++) {
                    var el = siblings[i];
                    if (el === curr || el === drawer || el === backdrop || el.contains(drawer) || el.contains(backdrop) || el.tagName === 'SCRIPT' || el.tagName === 'STYLE') {
                        continue;
                    }
                    if (!el.hasAttribute('inert')) {
                        el.setAttribute('data-cnm-drawer-isolated', 'true');
                        el.setAttribute('inert', '');
                        try { el.inert = true; } catch (e) {}
                        isolatedEls.push(el);
                    }
                }
                curr = parent;
            }
        }

        function unisolateBackground() {
            if (isolatedEls.length > 0) {
                isolatedEls.forEach(function (el) {
                    if (el.getAttribute('data-cnm-drawer-isolated') === 'true') {
                        el.removeAttribute('inert');
                        try { el.inert = false; } catch (e) {}
                        el.removeAttribute('data-cnm-drawer-isolated');
                    }
                });
                isolatedEls = [];
            }
            var stray = document.querySelectorAll('[data-cnm-drawer-isolated]');
            for (var i = 0; i < stray.length; i++) {
                stray[i].removeAttribute('inert');
                try { stray[i].inert = false; } catch (e) {}
                stray[i].removeAttribute('data-cnm-drawer-isolated');
            }
        }

        function openDrawer() {
            if (!drawer) return;
            lastFocusedBeforeOpen = (document.activeElement && document.activeElement !== document.body)
                ? document.activeElement
                : menuBtn;

            drawer.removeAttribute('inert');
            try { drawer.inert = false; } catch (e) {}
            drawer.removeAttribute('aria-hidden');

            drawer.classList.add('is-open');
            drawer.setAttribute('role', 'dialog');
            drawer.setAttribute('aria-modal', 'true');

            if (backdrop) {
                backdrop.classList.add('is-open');
                backdrop.removeAttribute('aria-hidden');
            }
            if (menuBtn) {
                menuBtn.setAttribute('aria-expanded', 'true');
            }

            document.body.classList.add('cnm-rh-drawer-open');
            document.body.classList.add('menu-open');

            isolateBackground();

            if (closeBtn) {
                closeBtn.focus();
            } else {
                var first = drawer.querySelector('a[href], button:not([disabled])');
                if (first) first.focus();
            }
        }

        function closeDrawer(restoreFocus) {
            if (!drawer) return;

            drawer.classList.remove('is-open');
            drawer.removeAttribute('role');
            drawer.removeAttribute('aria-modal');

            if (backdrop) {
                backdrop.classList.remove('is-open');
                backdrop.setAttribute('aria-hidden', 'true');
            }
            if (menuBtn) {
                menuBtn.setAttribute('aria-expanded', 'false');
            }

            document.body.classList.remove('cnm-rh-drawer-open');
            document.body.classList.remove('menu-open');

            unisolateBackground();

            if (isMobile()) {
                drawer.setAttribute('inert', '');
                try { drawer.inert = true; } catch (e) {}
                drawer.setAttribute('aria-hidden', 'true');
            } else {
                drawer.removeAttribute('inert');
                try { drawer.inert = false; } catch (e) {}
                drawer.removeAttribute('aria-hidden');
            }

            if (restoreFocus) {
                var target = lastFocusedBeforeOpen || menuBtn;
                if (target && typeof target.focus === 'function') {
                    target.focus();
                }
            }
        }

        function syncViewportState() {
            if (isMobile()) {
                if (!drawer.classList.contains('is-open')) {
                    drawer.setAttribute('inert', '');
                    try { drawer.inert = true; } catch (e) {}
                    drawer.setAttribute('aria-hidden', 'true');
                    if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
                }
            } else {
                if (drawer.classList.contains('is-open')) {
                    closeDrawer(false);
                }
                drawer.removeAttribute('inert');
                try { drawer.inert = false; } catch (e) {}
                drawer.removeAttribute('aria-hidden');
                drawer.removeAttribute('role');
                drawer.removeAttribute('aria-modal');
                unisolateBackground();
                document.body.classList.remove('cnm-rh-drawer-open');
                document.body.classList.remove('menu-open');
                if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
            }
        }

        if (menuBtn) {
            menuBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var isOpen = drawer.classList.contains('is-open');
                if (isOpen) {
                    closeDrawer(true);
                } else {
                    openDrawer();
                }
            });
        }
        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closeDrawer(true);
            });
        }
        if (backdrop) {
            backdrop.addEventListener('click', function (e) {
                e.preventDefault();
                closeDrawer(true);
            });
        }

        document.addEventListener('keydown', function (e) {
            if (!drawer || !drawer.classList.contains('is-open') || !isMobile()) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                closeDrawer(true);
                return;
            }
            if (e.key === 'Tab') {
                var focusables = drawer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
                var visible = Array.prototype.filter.call(focusables, function (el) {
                    return !el.hidden && el.offsetParent !== null;
                });
                if (!visible.length) {
                    e.preventDefault();
                    return;
                }
                var first = visible[0];
                var last = visible[visible.length - 1];
                if (e.shiftKey && (document.activeElement === first || !drawer.contains(document.activeElement))) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        var mql = window.matchMedia('(max-width: 959px)');
        if (typeof mql.addEventListener === 'function') {
            mql.addEventListener('change', syncViewportState);
        } else if (typeof mql.addListener === 'function') {
            mql.addListener(syncViewportState);
        }
        window.addEventListener('resize', syncViewportState);

        syncViewportState();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDrawer);
    } else {
        initDrawer();
    }
})();
</script>

<!-- Mobile Bottom Navigation Bar (Gen-Z Thumb Zone) -->
<nav class="cnm-mobile-bottom-nav" aria-label="Mobile Navigation" style="overflow-x: clip;">
    <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-mob-nav-item" aria-label="Today">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Today</span>
    </a>
    <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-mob-nav-item" aria-label="Concepts">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Concepts</span>
    </a>
    <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-mob-nav-item" aria-label="Practice">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Practice</span>
    </a>
    <a href="<?php echo esc_url(site_url('/dashboard/refocus/focus-blocks')); ?>" class="cnm-mob-nav-item active" aria-label="Deep Work">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Deep Work</span>
    </a>
    <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-mob-nav-item" aria-label="Mindset">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a8 8 0 0 0-8 8c0 3.31 2.02 6.16 4.9 7.37L9 22h6l.1-4.63C17.98 16.16 20 13.31 20 10a8 8 0 0 0-8-8z"/><line x1="9" y1="18" x2="15" y2="18"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Mindset</span>
    </a>
    <a href="<?php echo esc_url(site_url('/dashboard/rise')); ?>" class="cnm-mob-nav-item" aria-label="RISE Exam Rehearsal">
        <span class="cnm-mob-nav-icon">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
        </span>
        <span class="cnm-mob-nav-label">Mocks</span>
    </a>
</nav>

<!-- Universal Command Palette Component -->
<?php
if (!defined('CNM_COMMAND_PALETTE_RENDERED')) {
    define('CNM_COMMAND_PALETTE_RENDERED', true);
    if (!function_exists('cnm_view')) {
        require_once dirname(__DIR__, 2) . '/helpers.php';
    }
    echo cnm_view('components/command-palette', ['dto' => $dto ?? null]);
}
if (!defined('CNM_I18N_ASSETS_RENDERED')) {
    define('CNM_I18N_ASSETS_RENDERED', true);
    $cnmRfPluginFile = defined('CNM_DASHBOARD_DIR')
        ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
        : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
    $cnmRfLangCfg = function_exists('cnm_get_lang_client_config')
        ? cnm_get_lang_client_config((int) ($targetStudentId ?? 0))
        : ['lang' => 'en', 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
    $cnmRfLangCfg['isLoggedIn'] = function_exists('is_user_logged_in') ? is_user_logged_in() : false;
    $cnmRfDictDisk = dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js';
    $cnmRfI18nDisk = dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js';
    $cnmRfDictVer  = is_file($cnmRfDictDisk) ? (string) filemtime($cnmRfDictDisk) : '1.0.0';
    $cnmRfI18nVer  = is_file($cnmRfI18nDisk) ? (string) filemtime($cnmRfI18nDisk) : '1.0.0';
    $cnmRfDictUrl  = plugins_url('assets/js/cnm-i18n-dict.js', $cnmRfPluginFile);
    $cnmRfI18nUrl  = plugins_url('assets/js/cnm-i18n.js', $cnmRfPluginFile);
    $cnmRfPrefsPayload = function_exists('cnm_get_student_prefs_client_payload')
        ? cnm_get_student_prefs_client_payload((int) ($targetStudentId ?? 0))
        : ['prefs' => [], 'restBase' => esc_url_raw(rest_url('cnm-dashboard/v1/student/settings')), 'nonce' => wp_create_nonce('wp_rest'), 'isReadOnly' => false, 'studentId' => (int) ($targetStudentId ?? 0)];
    $cnmRfPrefsJsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-student-prefs.js';
    $cnmRfPrefsJsVer  = is_file($cnmRfPrefsJsDisk) ? (string) filemtime($cnmRfPrefsJsDisk) : '1.0.0';
    $cnmRfPrefsJsUrl  = plugins_url('assets/js/cnm-student-prefs.js', $cnmRfPluginFile);
    $cnmRfUpgCssDisk  = dirname(__DIR__, 2) . '/assets/css/student-upgrade.css';
    $cnmRfUpgCssVer   = is_file($cnmRfUpgCssDisk) ? (string) filemtime($cnmRfUpgCssDisk) : '1.0.0';
    $cnmRfUpgCssUrl   = plugins_url('assets/css/student-upgrade.css', $cnmRfPluginFile);
    $cnmRfTrialJsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-student-trial.js';
    $cnmRfTrialJsVer  = is_file($cnmRfTrialJsDisk) ? (string) filemtime($cnmRfTrialJsDisk) : '1.0.0';
    $cnmRfTrialJsUrl  = plugins_url('assets/js/cnm-student-trial.js', $cnmRfPluginFile);
    ?>
    <link rel="stylesheet" href="<?php echo esc_url($cnmRfUpgCssUrl); ?>?ver=<?php echo esc_attr($cnmRfUpgCssVer); ?>">
    <?php
    if (function_exists('cnm_render_dual_mode_head_assets')) {
        echo cnm_render_dual_mode_head_assets((int) ($targetStudentId ?? 0), '1.0.0');
    }
    ?>
    <script>
        (function(){
            var m = <?php echo wp_json_encode(function_exists('cnm_get_student_dashboard_mode') ? cnm_get_student_dashboard_mode((int) ($targetStudentId ?? 0)) : 'simple'); ?>;
            if (document.documentElement && !document.documentElement.getAttribute('data-cnm-mode')) {
                document.documentElement.setAttribute('data-cnm-mode', m);
            }
        })();
        window.CNM_LANG_CONFIG = window.CNM_LANG_CONFIG || <?php echo wp_json_encode($cnmRfLangCfg); ?>;
        window.CNM_I18N_CONFIG = window.CNM_I18N_CONFIG || window.CNM_LANG_CONFIG;
        window.CNM_STUDENT_PREFS = window.CNM_STUDENT_PREFS || <?php echo wp_json_encode($cnmRfPrefsPayload); ?>;
    </script>
    <script src="<?php echo esc_url($cnmRfDictUrl); ?>?ver=<?php echo esc_attr($cnmRfDictVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmRfI18nUrl); ?>?ver=<?php echo esc_attr($cnmRfI18nVer); ?>" defer></script>
    <?php
    if (function_exists('cnm_render_dual_mode_footer_assets')) {
        echo cnm_render_dual_mode_footer_assets((int) ($targetStudentId ?? 0), '1.0.0');
    }
    ?>
    <script src="<?php echo esc_url($cnmRfPrefsJsUrl); ?>?ver=<?php echo esc_attr($cnmRfPrefsJsVer); ?>" defer></script>
    <script src="<?php echo esc_url($cnmRfTrialJsUrl); ?>?ver=<?php echo esc_attr($cnmRfTrialJsVer); ?>" defer></script>
    <?php
}
if (!defined('CNM_OFFLINE_PWA_RENDERED')) {
    define('CNM_OFFLINE_PWA_RENDERED', true);
    $cnmRfPwaPluginFile = defined('CNM_DASHBOARD_DIR')
        ? (CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
        : (dirname(__DIR__, 2) . '/cnm-dashboard.php');
    $cnmRfPwaJsDisk = dirname(__DIR__, 2) . '/assets/js/cnm-offline-pwa.js';
    $cnmRfPwaJsVer  = is_file($cnmRfPwaJsDisk) ? (string) filemtime($cnmRfPwaJsDisk) : '1.0.0';
    $cnmRfPwaJsUrl  = plugins_url('assets/js/cnm-offline-pwa.js', $cnmRfPwaPluginFile);
    ?>
    <link rel="manifest" href="/manifest.webmanifest">
    <meta name="theme-color" content="#070E1B">
    <script src="<?php echo esc_url($cnmRfPwaJsUrl); ?>?ver=<?php echo esc_attr($cnmRfPwaJsVer); ?>" defer></script>
    <?php
}
?>
