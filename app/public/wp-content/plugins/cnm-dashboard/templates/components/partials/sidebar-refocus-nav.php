<?php
/**
 * Shared Partial: REFOCUS Program Navigation inside Unified Student Sidebar
 * Preserves #cnmRhNavDrawer, .cnm-rh-nav-link.is-active, and data-rh-nav-key contracts
 * with zero #hash routes in navigation links.
 */
if (!defined('ABSPATH')) {
    return;
}

$curActiveKey = !empty($curNav) ? (string) $curNav : 'overview';
$isParentViewer = !empty($isParentView);
$rfNav = is_array($navigation ?? null) ? $navigation : [];
if (empty($rfNav) && function_exists('cnm_app')) {
    try {
        $homeService = cnm_app(\CNM\Dashboard\Services\Refocus\RefocusHomeService::class);
        $rfNav = $homeService->buildProgramNavigation($targetStudentId, $isParentViewer, $curActiveKey);
    } catch (\Throwable $e) {
        $rfNav = [];
    }
}

$normalizeRealRoute = static function (string $url, string $fallback): string {
    $raw = trim($url) !== '' ? $url : $fallback;
    if (preg_match('#/dashboard\#today$#i', $raw)) {
        return site_url('/dashboard');
    }
    if (preg_match('#/dashboard\#programs$#i', $raw)) {
        return site_url('/dashboard/profile?tab=programs');
    }
    return $raw;
};

$backWorkspace = is_array($rfNav['back_to_workspace'] ?? null)
    ? $rfNav['back_to_workspace']
    : [
        'label' => $isParentViewer ? 'Parent portal' : 'My workspace',
        'url'   => $isParentViewer ? add_query_arg('student_id', $targetStudentId, site_url('/parent')) : site_url('/dashboard'),
    ];
$backWorkspaceUrl = $normalizeRealRoute((string) ($backWorkspace['url'] ?? ''), site_url('/dashboard'));

$overviewNav = is_array($rfNav['overview'] ?? null)
    ? $rfNav['overview']
    : [
        'key'        => 'overview',
        'label'      => 'Overview',
        'url'        => $isParentViewer ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus')) : site_url('/dashboard/refocus'),
        'active'     => ($curActiveKey === 'overview'),
        'accessible' => true,
    ];
$navGroups = is_array($rfNav['groups'] ?? null) ? $rfNav['groups'] : [];
$footerWorkspace = is_array($rfNav['footer_workspace'] ?? null)
    ? $rfNav['footer_workspace']
    : [
        'label' => $isParentViewer ? 'Parent portal' : 'Student workspace',
        'url'   => $backWorkspaceUrl,
    ];
$brandHomeUrl = $isParentViewer
    ? add_query_arg('student_id', $targetStudentId, site_url('/dashboard/refocus'))
    : site_url('/dashboard/refocus');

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

$rhHasRefocusPro = true;
if ($targetStudentId > 0 && function_exists('cnm_evaluate_subtool_access')) {
    $rhBpEval = cnm_evaluate_subtool_access($targetStudentId, 'refocus', 'blueprint', false);
    $rhHasRefocusPro = !empty($rhBpEval['allowed']);
}
$rhProOnlyNavKeys = ['blueprint', 'weekly_planner', 'mock_autopsy', 'weekly_review', 'strategy_sessions'];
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
?>
<aside class="cnm-rh-rail cnm-sidebar--refocus" id="cnmRhNavDrawer" aria-label="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('REFOCUS program navigation') : 'REFOCUS program navigation'; ?>">
    <div class="cnm-rh-rail-top">
        <a class="cnm-rh-brand" href="<?php echo esc_url($brandHomeUrl); ?>">
            <span class="cnm-rh-brand-mark">CNM</span>
            <span class="cnm-rh-brand-sub">SYSTEM LABS</span>
            <span class="cnm-rh-brand-prog">REFOCUS</span>
        </a>
        <button type="button" class="cnm-rh-drawer-close" id="cnmRhDrawerCloseBtn" aria-label="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Close program menu') : 'Close program menu'; ?>">
            &#10005; <?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Close') : 'Close'; ?>
        </button>
    </div>

    <a class="cnm-rh-back-workspace" href="<?php echo esc_url($backWorkspaceUrl); ?>">
        <span aria-hidden="true">&larr;</span>
        <span><?php echo esc_html((string) ($backWorkspace['label'] ?? 'My workspace')); ?></span>
    </a>

    <div class="cnm-rh-sidebar-hud cnm-s-p-0-14px-12px cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
        <button type="button" class="cnm-header-search-btn cnm-u-w-full cnm-u-iflex cnm-u-items-center cnm-s-jc-flex-start cnm-u-gap-2 cnm-s-p-8px-12px cnm-u-minh-44 cnm-s-bg-rgba-17-26-43-0p85 cnm-s-b-1px-solid-surface-border cnm-s-rad-8px cnm-u-color-muted cnm-s-fs-12p5px cnm-s-fw-500 cnm-u-cursor-pointer cnm-s-tr-all-0p15s-ease" id="cnmOpenCommandPalette" title="Search">
            <span class="cnm-u-iflex cnm-u-items-center cnm-s-g-6px">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Search') : 'Search'; ?></span>
            </span>
        </button>
        <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2">
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>"
               id="cnmShellStreakPill"
               class="cnm-shell-streak-pill<?php echo $sidebarStreakDays >= 3 ? ' is-hot' : ''; ?> cnm-s-fx-1 cnm-u-minh-44 cnm-s-fs-12px cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-g-6px cnm-s-p-6px-10px cnm-s-bg-rgba-245-158-11-0p12 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-rad-8px cnm-s-c-amber cnm-s-td-none cnm-u-font-bold"
               aria-label="<?php echo esc_attr($sidebarStreakLabel . ' — view progress'); ?>"
               title="<?php echo esc_attr($sidebarStreakLabel); ?>">
                <span class="cnm-shell-streak-flame" aria-hidden="true">🔥</span>
                <span class="cnm-shell-streak-days" id="cnmShellStreakDays"><?php echo esc_html($sidebarStreakLabel); ?></span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>" class="cnm-header-programs-btn cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-gap-1 cnm-s-p-6px-10px cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-s-c-ink-soft cnm-s-fs-12px cnm-u-font-semi cnm-s-td-none">
                <?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Programs') : 'Programs'; ?>
            </a>
        </div>
        <?php
        if (function_exists('cnm_render_mode_switcher_html')) {
            echo cnm_render_mode_switcher_html($targetStudentId, 'sidebar');
        }
        $refocusUiLang = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($targetStudentId) : 'en';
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
                <?php echo $renderSidebarSvg('overview'); ?>
                <span><?php echo esc_html((string) $overviewNav['label']); ?></span>
            </a>
        <?php else: ?>
            <div class="cnm-rh-nav-disabled" aria-disabled="true">
                <span class="cnm-rh-nav-disabled-left">
                    <?php echo $renderSidebarSvg('overview'); ?>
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
                    <?php foreach (($group['items'] ?? []) as $item):
                        $itemKey = (string) ($item['key'] ?? '');
                        $isActive = ($curActiveKey === $itemKey);
                        $showRhProTag = (!$rhHasRefocusPro && in_array($itemKey, $rhProOnlyNavKeys, true));
                        $rhLexKey = $rhLexMap[$itemKey] ?? '';
                        $rhItemLabel = ($rhLexKey !== '' && function_exists('cnm_lex'))
                            ? cnm_lex($rhLexKey, $targetStudentId, (string) $item['label'])
                            : (string) $item['label'];
                    ?>
                        <?php if (!empty($item['accessible'])): ?>
                            <a class="cnm-rh-nav-link<?php echo $isActive ? ' is-active' : ''; ?>"
                               href="<?php echo esc_url((string) $item['url']); ?>"
                               data-rh-nav-key="<?php echo esc_attr($itemKey); ?>"
                               <?php echo $isActive ? 'aria-current="page"' : ''; ?>>
                                <?php echo $renderSidebarSvg($itemKey); ?>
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
                                    <?php echo $renderSidebarSvg($itemKey); ?>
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
        <?php if (!$isParentViewer): ?>
            <a class="cnm-rh-nav-link cnm-sidebar-logout-link" href="<?php echo esc_url(site_url('/logout')); ?>" data-nav="logout">
                <?php echo $renderSidebarSvg('logout'); ?>
                <span><?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Sign Out') : 'Sign Out'; ?></span>
            </a>
        <?php endif; ?>
    </div>
</aside>
<?php
cnm_enqueue_print_script('js/cnm-refocus-drawer.js', 'cnm-refocus-drawer', [], true);
if (!defined('CNM_COMMAND_PALETTE_RENDERED')) {
    define('CNM_COMMAND_PALETTE_RENDERED', true);
    if (!function_exists('cnm_view')) {
        require_once dirname(__DIR__, 3) . '/helpers.php';
    }
    echo cnm_view('components/command-palette', ['dto' => $dto ?? null]);
}
require __DIR__ . '/mobile-bottom-nav.php';
require __DIR__ . '/sidebar-boot.php';
