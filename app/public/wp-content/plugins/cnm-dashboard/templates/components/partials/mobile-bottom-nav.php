<?php
/**
 * Shared Partial: Responsive Mobile Bottom Tab Bar (<= 768px)
 * Uses real SSR routes only (0 #hash routes), >= 44px touch targets, 0px overflow at 390px/320px.
 */
if (!defined('ABSPATH') || defined('CNM_MOBILE_BOTTOM_NAV_RENDERED')) {
    return;
}
define('CNM_MOBILE_BOTTOM_NAV_RENDERED', true);

$mobCtx = $sidebarContext ?? ($context ?? 'dashboard');
$mobCur = !empty($curNav) ? (string) $curNav : 'today';
$mobActiveTab = 'today';
if ($mobCtx === 'reconnect' || in_array($mobCur, ['learn', 'courses', 'home', 'chapter_map', 'library', 'revisit', 'doubts'], true)) {
    $mobActiveTab = 'learn';
} elseif ($mobCtx === 'reinforce' || str_starts_with($mobCur, 'reinforce') || in_array($mobCur, ['practice', 'drills', 'reassessments', 'resources', 'problem_workspace'], true)) {
    $mobActiveTab = 'practice';
} elseif ($mobCtx === 'refocus' || in_array($mobCur, ['refocus', 'plan', 'focus_blocks', 'daily_missions', 'weekly_planner'], true)) {
    $mobActiveTab = 'focus';
} elseif ($mobCtx === 'rise' || str_starts_with($mobCur, 'rise') || in_array($mobCur, ['exam', 'rehearsal', 'analytics', 'autopsy', 'exam_plan'], true)) {
    $mobActiveTab = 'mocks';
}

$mobItems = [
    [
        'key'   => 'today',
        'id'    => 'cnmMobNavToday',
        'url'   => site_url('/dashboard'),
        'label' => function_exists('cnm_t') ? cnm_t('Today') : 'Today',
        'svg'   => '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
    ],
    [
        'key'   => 'learn',
        'id'    => 'cnmMobNavConcepts',
        'url'   => site_url('/dashboard/courses'),
        'label' => function_exists('cnm_t') ? cnm_t('Learn') : 'Learn',
        'svg'   => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
    ],
    [
        'key'   => 'practice',
        'id'    => 'cnmMobNavPractice',
        'url'   => site_url('/dashboard/reinforce'),
        'label' => function_exists('cnm_t') ? cnm_t('Practice') : 'Practice',
        'svg'   => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
    ],
    [
        'key'   => 'focus',
        'id'    => 'cnmMobNavDeepWork',
        'url'   => site_url('/dashboard/refocus/focus-blocks'),
        'label' => function_exists('cnm_t') ? cnm_t('Focus') : 'Focus',
        'svg'   => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    ],
    [
        'key'   => 'mocks',
        'id'    => 'cnmMobNavMocks',
        'url'   => site_url('/dashboard/rise'),
        'label' => function_exists('cnm_t') ? cnm_t('Mocks') : 'Mocks',
        'svg'   => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    ],
];
?>
<nav class="cnm-mobile-bottom-nav" aria-label="<?php echo function_exists('cnm_esc_t') ? cnm_esc_t('Mobile Navigation') : 'Mobile Navigation'; ?>">
    <?php foreach ($mobItems as $mItem):
        $isMobActive = ($mobActiveTab === $mItem['key']);
    ?>
        <a href="<?php echo esc_url($mItem['url']); ?>"
           class="cnm-mob-nav-item<?php echo $isMobActive ? ' active' : ''; ?>"
           id="<?php echo esc_attr($mItem['id']); ?>"
           aria-label="<?php echo esc_attr($mItem['label']); ?>"
           <?php echo $isMobActive ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-mob-nav-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?php echo $mItem['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></svg>
            </span>
            <span class="cnm-mob-nav-label"><?php echo esc_html($mItem['label']); ?></span>
        </a>
    <?php endforeach; ?>
</nav>
