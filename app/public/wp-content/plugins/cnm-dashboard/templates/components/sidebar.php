<?php
/**
 * Component: Shared Student Shell Sidebar Navigation
 * Unifies the Student Dashboard sidebar with the canonical REFOCUS design system.
 *
 * Conforms to:
 * - Desktop expanded width: 248px
 * - Collapse control to 64px icon-only rail with accessible tooltips
 * - Exactly one active item with subtle gold tint and gold edge indicator
 * - Uniform typography and row height (>= 44px touch targets)
 * - Clean SVG outline icons replacing Unicode characters
 * - Mobile navigation drawer with modal focus, backdrop, and close control
 *
 * Variables:
 * - $dto: DashboardDTO (optional)
 * - $active_target: string (optional, defaults to 'today')
 * - $context: string (optional, 'dashboard' | 'refocus')
 * - $navigation: array (optional, program navigation hierarchy for Context B)
 */

$authz = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class) : null;
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$entitledPrograms = $dto->entitledPrograms ?? [
    'reconnect' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reconnect') : true,
    'reinforce' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reinforce') : true,
    'refocus'   => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : true,
    'rewire'    => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : true,
    'rise'      => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : true,
];
$entitledCount = $dto->entitledCount ?? count(array_filter($entitledPrograms));
$studentName = (string) ($dto->userName ?? 'Student');
$initials = strtoupper(substr(trim($studentName), 0, 2)) ?: 'ST';
$targetExam = (string) ($dto->targetExam ?? get_user_meta($targetStudentId, 'cnm_target_exam', true));
$academicClass = (string) ($dto->academicClass ?? get_user_meta($targetStudentId, 'cnm_academic_class', true));
$mentorName = !empty($dto->mentorName) ? (string) $dto->mentorName : (get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null);

$curNav = !empty($active_target) ? $active_target : 'today';
if ($curNav === 'dashboard') {
    $curNav = 'today';
}

$renderSidebarSvg = static function (string $name): string {
    return match ($name) {
        'today' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        'learn' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/><path d="M9 8h6"/><path d="M9 12h4"/></svg>',
        'practice' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 11 3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
        'plan' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>',
        'progress' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>',
        'support' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><line x1="4.93" y1="4.93" x2="9.17" y2="9.17"/><line x1="14.83" y1="14.83" x2="19.07" y2="19.07"/><line x1="14.83" y1="9.17" x2="19.07" y2="4.93"/><line x1="4.93" y1="19.07" x2="9.17" y2="14.83"/></svg>',
        'sessions' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>',
        'doubts' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
        'programs' => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>',
        'collapse' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><path d="m14 9-3 3 3 3"/></svg>',
        'close' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        default => '<svg class="cnm-nav-svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="4"/></svg>',
    };
};
?>
<div class="cnm-sidebar-backdrop" id="cnmSidebarBackdrop" aria-hidden="true"></div>

<aside class="cnm-sidebar" id="cnmSidebar" aria-label="Student Navigation">
    <div class="cnm-sidebar-header">
        <a class="brand" href="/dashboard#today" title="CNM System Labs">
            <span class="monogram">C</span>
            <span class="brand-text">
                <span class="brand-name">CNM</span>
                <span class="brand-sub">SYSTEM LABS</span>
            </span>
        </a>
        <div class="cnm-sidebar-actions">
            <button type="button" class="cnm-sidebar-collapse-btn" id="cnmSidebarCollapseToggle" aria-label="Toggle sidebar collapse" title="Toggle sidebar collapse">
                <?php echo $renderSidebarSvg('collapse'); ?>
            </button>
            <button type="button" class="cnm-sidebar-close-btn" id="cnmSidebarCloseBtn" aria-label="Close navigation menu">
                <?php echo $renderSidebarSvg('close'); ?>
            </button>
        </div>
    </div>
    
    <div class="workspace-label">STUDENT WORKSPACE</div>
    
    <nav id="nav" class="cnm-nav-container" aria-label="Main Navigation">
        <!-- Primary Navigation -->
        <a href="/dashboard#today"
           class="cnm-nav-item <?php echo $curNav === 'today' ? 'active' : ''; ?>"
           data-nav="today"
           title="Today"
           data-tooltip="Today"
           <?php echo $curNav === 'today' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('today'); ?></span>
            <span class="cnm-nav-label">Today</span>
        </a>

        <a href="/dashboard#learn"
           class="cnm-nav-item <?php echo $curNav === 'learn' ? 'active' : ''; ?>"
           data-nav="learn"
           title="Learn"
           data-tooltip="Learn"
           <?php echo $curNav === 'learn' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('learn'); ?></span>
            <span class="cnm-nav-label">Learn</span>
        </a>

        <a href="/dashboard#practice"
           class="cnm-nav-item <?php echo $curNav === 'practice' ? 'active' : ''; ?>"
           data-nav="practice"
           title="Practice & tests"
           data-tooltip="Practice & tests"
           <?php echo $curNav === 'practice' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('practice'); ?></span>
            <span class="cnm-nav-label">Practice &amp; tests</span>
        </a>

        <a href="/dashboard#plan"
           class="cnm-nav-item <?php echo $curNav === 'plan' ? 'active' : ''; ?>"
           data-nav="plan"
           title="Plan & revise"
           data-tooltip="Plan & revise"
           <?php echo $curNav === 'plan' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('plan'); ?></span>
            <span class="cnm-nav-label">Plan &amp; revise</span>
        </a>

        <a href="/dashboard#progress"
           class="cnm-nav-item <?php echo $curNav === 'progress' ? 'active' : ''; ?>"
           data-nav="progress"
           title="Progress"
           data-tooltip="Progress"
           <?php echo $curNav === 'progress' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('progress'); ?></span>
            <span class="cnm-nav-label">Progress</span>
        </a>

        <a href="/dashboard#support"
           class="cnm-nav-item <?php echo $curNav === 'support' ? 'active' : ''; ?>"
           data-nav="support"
           title="Support"
           data-tooltip="Support"
           <?php echo $curNav === 'support' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('support'); ?></span>
            <span class="cnm-nav-label">Support</span>
        </a>
        
        <div class="sep" role="separator"></div>
        
        <!-- Secondary Navigation -->
        <a href="/dashboard/live-sessions"
           class="cnm-nav-item <?php echo $curNav === 'sessions' ? 'active' : ''; ?>"
           data-nav="sessions"
           title="Live sessions"
           data-tooltip="Live sessions"
           <?php echo $curNav === 'sessions' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('sessions'); ?></span>
            <span class="cnm-nav-label">Live sessions</span>
        </a>

        <a href="/dashboard#doubts"
           class="cnm-nav-item <?php echo $curNav === 'doubts' ? 'active' : ''; ?>"
           data-nav="doubts"
           title="My doubts"
           data-tooltip="My doubts"
           <?php echo $curNav === 'doubts' ? 'aria-current="page"' : ''; ?>>
            <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('doubts'); ?></span>
            <span class="cnm-nav-label">My doubts</span>
        </a>
    </nav>
    
    <div class="sidebar-bottom">
        <?php if ($entitledCount > 0): ?>
            <a href="/dashboard#programs"
               class="cnm-nav-item cnm-programs-nav-item <?php echo $curNav === 'programs' ? 'active' : ''; ?>"
               data-nav="programs"
               title="My programs (<?php echo esc_attr((string) $entitledCount); ?>)"
               data-tooltip="My programs (<?php echo esc_attr((string) $entitledCount); ?>)">
                <span class="cnm-nav-icon-wrap" aria-hidden="true"><?php echo $renderSidebarSvg('programs'); ?></span>
                <span class="cnm-nav-label">My programs</span>
                <span class="cnm-programs-count"><?php echo esc_html((string) $entitledCount); ?></span>
            </a>
        <?php endif; ?>

        <?php if (!empty($mentorName)): ?>
            <div class="mentor" title="Assigned mentor: <?php echo esc_attr($mentorName); ?>">
                <span class="avatar small"><?php echo esc_html(strtoupper(substr($mentorName, 0, 2))); ?></span>
                <div class="mentor-details">
                    <span class="mentor-role">Your mentor</span>
                    <small class="mentor-name"><?php echo esc_html($mentorName); ?></small>
                </div>
                <button type="button" data-action="mentor" aria-label="Contact mentor" class="mentor-btn">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="7 7 17 7 17 17"/></svg>
                </button>
            </div>
        <?php endif; ?>

        <div class="profile" title="<?php echo esc_attr($studentName); ?>">
            <span class="avatar"><?php echo esc_html($initials); ?></span>
            <div class="profile-details">
                <span class="profile-name"><?php echo esc_html($studentName); ?></span>
                <?php if (!empty($targetExam) || !empty($academicClass)): ?>
                    <small class="profile-meta"><?php echo esc_html(implode(' · ', array_filter([$targetExam, $academicClass]))); ?></small>
                <?php endif; ?>
            </div>
        </div>
    </div>
</aside>
