<?php
/**
 * Component: Shared Student Shell Sidebar Navigation
 * Conforms to the approved CNM Student Design Prototype.
 * 
 * Variables:
 * - $dto: DashboardDTO
 * - $active_target: string (optional)
 */
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$entitledPrograms = $dto->entitledPrograms ?? [
    'reconnect' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reconnect') : true,
    'reinforce' => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'reinforce') : true,
    'refocus'   => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : true,
    'rewire'    => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : true,
    'rise'      => $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : true,
];
$entitledCount = $dto->entitledCount ?? count(array_filter($entitledPrograms));
$studentName = $dto->userName ?? 'Student';
$initials = strtoupper(substr($studentName, 0, 2));
$targetExam = $dto->targetExam ?? get_user_meta($targetStudentId, 'cnm_target_exam', true);
$academicClass = $dto->academicClass ?? get_user_meta($targetStudentId, 'cnm_academic_class', true);
$mentorName = !empty($dto->mentorName) ? $dto->mentorName : (get_user_meta($targetStudentId, 'cnm_mentor_name', true) ?: null);
?>
<aside class="cnm-sidebar" id="cnmSidebar" aria-label="Student Navigation">
    <a class="brand" href="#today">
        <span class="monogram">C</span>
        <span>CNM<span class="brand-sub">SYSTEM LABS</span></span>
    </a>
    
    <div class="workspace">STUDENT WORKSPACE</div>
    
    <nav id="nav" class="cnm-nav-container">
        <?php $curNav = !empty($active_target) ? $active_target : 'today'; ?>
        <!-- Primary Navigation -->
        <a href="/dashboard#today" class="cnm-nav-item <?php echo $curNav === 'today' ? 'active' : ''; ?>" data-nav="today" <?php echo $curNav === 'today' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">◷</span>Today
        </a>
        <a href="/dashboard#learn" class="cnm-nav-item <?php echo $curNav === 'learn' ? 'active' : ''; ?>" data-nav="learn" <?php echo $curNav === 'learn' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">▤</span>Learn
        </a>
        <a href="/dashboard#practice" class="cnm-nav-item <?php echo $curNav === 'practice' ? 'active' : ''; ?>" data-nav="practice" <?php echo $curNav === 'practice' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">◇</span>Practice &amp; tests
        </a>
        <a href="/dashboard#plan" class="cnm-nav-item <?php echo $curNav === 'plan' ? 'active' : ''; ?>" data-nav="plan" <?php echo $curNav === 'plan' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">▦</span>Plan &amp; revise
        </a>
        <a href="/dashboard#progress" class="cnm-nav-item <?php echo $curNav === 'progress' ? 'active' : ''; ?>" data-nav="progress" <?php echo $curNav === 'progress' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">↗</span>Progress
        </a>
        <a href="/dashboard#support" class="cnm-nav-item <?php echo $curNav === 'support' ? 'active' : ''; ?>" data-nav="support" <?php echo $curNav === 'support' ? 'aria-current="page"' : ''; ?>>
            <span class="icon" aria-hidden="true">◎</span>Support
        </a>
        
        <div class="sep" role="separator"></div>
        
        <!-- Secondary Navigation -->
        <a href="/dashboard/live-sessions" class="cnm-nav-item <?php echo $curNav === 'sessions' ? 'active' : ''; ?>" data-nav="sessions">
            <span class="icon" aria-hidden="true">◫</span>Live sessions
        </a>
        <a href="/dashboard#doubts" class="cnm-nav-item <?php echo $curNav === 'doubts' ? 'active' : ''; ?>" data-nav="doubts">
            <span class="icon" aria-hidden="true">◌</span>My doubts
        </a>
    </nav>
    
    <div class="sidebar-bottom">
        <?php if ($entitledCount > 0): ?>
            <a href="#programs" class="cnm-nav-item" data-nav="programs">
                ◈ &nbsp; My programs <span><?php echo esc_html($entitledCount); ?></span>
            </a>
        <?php endif; ?>
        <?php if (!empty($mentorName)): ?>
            <div class="mentor">
                <span class="avatar small"><?php echo esc_html(strtoupper(substr($mentorName, 0, 2))); ?></span>
                <div>
                    Your mentor
                    <small><?php echo esc_html($mentorName); ?></small>
                </div>
                <button type="button" data-action="mentor" aria-label="Contact mentor">↗</button>
            </div>
        <?php endif; ?>
        <div class="profile">
            <span class="avatar"><?php echo esc_html($initials); ?></span>
            <div>
                <?php echo esc_html($studentName); ?>
                <?php if (!empty($targetExam) || !empty($academicClass)): ?>
                    <small><?php echo esc_html(implode(' · ', array_filter([$targetExam, $academicClass]))); ?></small>
                <?php endif; ?>
            </div>
        </div>
    </div>
</aside>
