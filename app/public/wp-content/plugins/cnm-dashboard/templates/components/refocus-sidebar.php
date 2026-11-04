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

    <?php if (!empty($navGroups)): ?>
        <nav class="cnm-rh-nav-groups" aria-label="REFOCUS tools">
            <?php foreach ($navGroups as $group): ?>
                <div class="cnm-rh-nav-group">
                    <div class="cnm-rh-nav-heading"><?php echo esc_html((string) ($group['heading'] ?? '')); ?></div>
                    <?php foreach (($group['items'] ?? []) as $item): ?>
                        <?php
                        $itemKey = (string) ($item['key'] ?? '');
                        $isActive = ($curActiveKey === $itemKey);
                        ?>
                        <?php if (!empty($item['accessible'])): ?>
                            <a class="cnm-rh-nav-link<?php echo $isActive ? ' is-active' : ''; ?>"
                               href="<?php echo esc_url((string) $item['url']); ?>"
                               data-rh-nav-key="<?php echo esc_attr($itemKey); ?>"
                               <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                                <?php echo cnm_render_rh_nav_svg($itemKey); ?>
                                <span><?php echo esc_html((string) $item['label']); ?></span>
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
        <a class="cnm-rh-workspace-footer-link" href="<?php echo esc_url((string) $footerWorkspace['url']); ?>">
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
