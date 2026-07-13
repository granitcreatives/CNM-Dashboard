<?php
/**
 * CNM Student OS - Student Dashboard Shell View Layout
 * Mapped to DashboardDTO View Model.
 */
?>
<div class="cnm-app-wrapper">
<?php
$switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
if (current_user_can('manage_options') && $switchedStudentId):
?>
<div style="background: rgba(255, 193, 7, 0.15); border-bottom: 1px solid var(--primary-gold); padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; width: 100%; position: absolute; top:0; left:0; right:0; z-index: 9999; backdrop-filter: blur(10px);">
    <p style="margin:0; color: var(--primary-gold); font-size:12px; font-weight:700; font-family: monospace;">👁 ADMIN VIEWING: <?php echo esc_html($dto->userName); ?>'S STUDENT PROFILE</p>
    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin:0;">
        <input type="hidden" name="student_id" value="0">
        <button type="submit" class="cnm-btn" style="height:26px; padding: 0 12px; font-size:10px; background: var(--primary-gold); color: #000; border: none; font-weight:700; border-radius: 4px; cursor: pointer;">Exit Switched View</button>
    </form>
</div>
<style>
/* Add top spacing when admin switcher is visible to prevent layout overlapping */
.cnm-sidebar, .cnm-main-content {
    margin-top: 47px !important;
}
</style>
<?php endif; ?>
    <!-- Sidebar -->
    <aside class="cnm-sidebar" id="cnmSidebar">
        <!-- Logo Area -->
        <div class="cnm-sidebar-brand">
            <span class="cnm-brand-logo">CNM SYSTEM LABS</span>
            <span class="cnm-brand-sub">STUDENT OS</span>
        </div>
        <div class="cnm-sidebar-brand-collapsed">CNM</div>

        <!-- Navigation Menu -->
        <nav class="cnm-sidebar-nav">
            <a href="#" class="cnm-nav-link active" data-target="dashboard">
                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
                <span class="cnm-nav-label">Dashboard</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rise-score">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
                <span class="cnm-nav-label">RISE Score</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="brain-dump">
                <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                <span class="cnm-nav-label">Brain Dump</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="daily-missions">
                <svg viewBox="0 0 24 24"><path d="m9 11-4 4 4 4m6-4H5m14-8v8"></path><circle cx="19" cy="5" r="2"></circle></svg>
                <span class="cnm-nav-label">Daily Missions</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="weakness-radar">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m16.2 7.8-2.9 5.6-5.6 2.9 2.9-5.6z"></path></svg>
                <span class="cnm-nav-label">Weakness Radar</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rewire">
                <svg viewBox="0 0 24 24"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path><path d="M12 6v6l4 2"></path></svg>
                <span class="cnm-nav-label">REWIRE</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="rise-card">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span class="cnm-nav-label">RISE Card</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="parent-dashboard">
                <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                <span class="cnm-nav-label">Parent Dashboard</span>
            </a>
            <a href="#" class="cnm-nav-link" data-target="settings">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.5 1z"></path></svg>
                <span class="cnm-nav-label">Settings</span>
            </a>
            <a href="<?php echo esc_url(wp_logout_url(home_url())); ?>" class="cnm-nav-link cnm-logout-link" data-target="logout">
                <svg viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span class="cnm-nav-label">Logout</span>
            </a>
        </nav>

        <!-- Sidebar Bottom Card -->
        <div class="cnm-sidebar-bottom-card">
            <span class="cnm-rank-engine-title">Rank Engine</span>
            <span class="cnm-rank-engine-sub">Driven By Rank Engine™</span>
            <div class="cnm-rank-engine-stats">
                <span>Readiness</span>
                <span><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></span>
            </div>
            <div class="cnm-progress-bar">
                <div class="cnm-progress-fill" style="width: <?php echo $dto->readinessUnlocked ? esc_attr($dto->readinessScore) : 0; ?>%;"></div>
            </div>
        </div>
    </aside>

    <!-- Workspace Panel -->
    <div class="cnm-workspace">
        <!-- Top Navbar -->
        <header class="cnm-navbar">
            <div class="cnm-navbar-left">
                <button class="cnm-mobile-toggle" id="mobileToggle" aria-label="Toggle navigation">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="4" y1="12" x2="20" y2="12"></line>
                        <line x1="4" y1="6" x2="20" y2="6"></line>
                        <line x1="4" y1="18" x2="20" y2="18"></line>
                    </svg>
                </button>
            </div>
            <div class="cnm-navbar-right">
                <!-- Search Box -->
                <div class="cnm-search-wrapper">
                    <span class="cnm-search-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </span>
                    <input type="text" class="cnm-search-input" placeholder="Search keys...">
                </div>

                <!-- Notification -->
                <button class="cnm-icon-button" aria-label="Notifications">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                    <?php if ($dto->unreadNotifications > 0): ?>
                        <span class="cnm-notification-dot"></span>
                    <?php endif; ?>
                </button>

                <!-- Settings Icon Link -->
                <button class="cnm-icon-button" aria-label="Quick Settings">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.5 1z"></path></svg>
                </button>

                <!-- Profile Pill -->
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr($dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name"><?php echo esc_html($dto->userName); ?></span>
                        <?php
                        $shellTargetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($shellTargetExam):
                        ?>
                        <span class="cnm-profile-exam">Target Exam: <?php echo esc_html($shellTargetExam); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main class="cnm-main-content">
            <h1 class="cnm-title-dashboard" id="pageTitle">Dashboard</h1>

            <!-- Dashboard Page View -->
            <div class="cnm-content-page" id="page-dashboard">
                <div class="cnm-cards-grid">
                    <!-- 1. Hero Card -->
                    <?php echo cnm_view('components/hero-card', [
                        'greeting' => $dto->greeting,
                        'nextMissionTitle' => $dto->nextMissionTitle,
                        'hasActiveSession' => $dto->hasActiveSession
                    ]); ?>

                    <!-- 2. Cognitive Readiness Ring Card -->
                    <?php echo cnm_view('components/progress-ring-card', [
                        'title' => 'Cognitive Readiness',
                        'value' => $dto->readinessUnlocked ? $dto->readinessScore : 0,
                        'displayText' => $dto->readinessUnlocked ? null : 'Collecting Data',
                        'badge' => $dto->readinessUnlocked ? ucfirst($dto->readinessStatus) : 'Collecting Data',
                        'footer_text' => $dto->readinessUnlocked ? 'Calculated from sleep & brain dump logs.' : 'Complete 5 tests, 5 focus sessions, and 7 active study days to unlock.'
                    ]); ?>

                    <!-- 3. Study Streak Card -->
                    <?php 
                        $freezeBadge = "{$dto->freezeCardsLeft} Freezes Left";
                        $actions = cnm_view('components/cta-button', ['label' => 'Freeze Streak', 'variant' => 'secondary']);
                        echo cnm_view('components/statistic-card', [
                            'title' => 'Study Streak',
                            'value' => $dto->streakCount,
                            'unit' => 'Days',
                            'badge' => $freezeBadge,
                            'footer_text' => 'Streak freezes safeguard midnight resets.',
                            'actions' => $actions
                        ]); 
                    ?>

                    <!-- 4. Focus Telemetry Chart Card -->
                    <?php
                    $focusLabels = [];
                    $focusData = [];
                    for ($i = 6; $i >= 0; $i--) {
                        $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                        $focusLabels[] = date('D', strtotime("-{$i} days"));
                        $focusData[] = $dto->weeklyStudyEngagement[$dateStr] ?? 0;
                    }
                    echo cnm_view('components/chart-card', [
                        'title' => 'Focus Telemetry',
                        'chart_id' => 'weekly_focus',
                        'chart_type' => 'line',
                        'labels' => $focusLabels,
                        'datasets' => [
                            [
                                'label' => 'Focus Minutes',
                                'data' => $focusData
                            ]
                        ],
                        'footer_text' => 'Weekly overview of focus minutes completed.'
                    ]); ?>

                    <!-- 5. Daily Missions Card -->
                    <div class="cnm-card cnm-missions-card">
                        <?php echo cnm_view('components/card-header', [
                            'title' => 'Daily Missions Checklist',
                            'badge' => "{$dto->completedMissions} / {$dto->totalMissions} Completed",
                            'badge_color' => 'var(--primary-gold)'
                        ]); ?>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin: 12px 0;">
                            <?php if (empty($dto->missionsList)): ?>
                                <?php echo cnm_view('components/empty-state', [
                                    'title' => 'No Scheduled Missions',
                                    'description' => 'Create a task or consult your study planner to get started.'
                                ]); ?>
                            <?php else: ?>
                                <?php foreach ($dto->missionsList as $mission): ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 12px; background-color: var(--sidebar-bg); border: 1px solid var(--border-color); border-radius: var(--input-radius);">
                                        <div style="display: flex; align-items: center; gap: 12px;">
                                            <input type="checkbox" <?php echo $mission['status'] === 'completed' ? 'checked' : ''; ?> disabled style="accent-color: var(--primary-gold); cursor: not-allowed;">
                                            <span class="cnm-text-body" style="<?php echo $mission['status'] === 'completed' ? 'text-decoration: line-through; color: var(--text-muted);' : ''; ?>"><?php echo esc_html($mission['title']); ?></span>
                                        </div>
                                        <span class="cnm-label-small" style="font-size: 10px; color: <?php echo $mission['status'] === 'completed' ? 'var(--color-success)' : 'var(--text-muted)'; ?>;"><?php echo esc_html(ucfirst($mission['status'])); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- 6. Weakness Radar Card -->
                    <div class="cnm-card cnm-weakness-card">
                        <?php echo cnm_view('components/card-header', ['title' => 'Weakness Radar Map']); ?>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin: 12px 0;">
                            <?php if (empty($dto->weaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <?php echo cnm_view('components/empty-state', [
                                        'title' => 'Weakness Radar Not Generated Yet',
                                        'description' => 'Take your first diagnostic test to generate your academic weakness map.'
                                    ]); ?>
                                <?php else: ?>
                                    <?php echo cnm_view('components/empty-state', [
                                        'title' => 'All Subject Nodes Optimal',
                                        'description' => 'No weaknesses discovered. Keep testing to gather diagnostic profiles.'
                                    ]); ?>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->weaknesses as $weakness): ?>
                                    <?php 
                                        $color = 'var(--text-muted)';
                                        if ($weakness['severity_level'] === 'critical') $color = 'var(--color-danger)';
                                        elseif ($weakness['severity_level'] === 'warning') $color = 'var(--color-warning)';
                                    ?>
                                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; border-bottom: 1px solid var(--border-color);">
                                        <span class="cnm-text-body"><?php echo esc_html($weakness['topic_name']); ?></span>
                                        <span class="cnm-label-small" style="color: <?php echo $color; ?>;"><?php echo esc_html($weakness['score']); ?>%</span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Placeholder views for other sections -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <?php echo cnm_view('components/statistic-card', [
                    'title' => 'RISE Score Dashboard',
                    'value' => 84,
                    'unit' => '/ 100',
                    'footer_text' => 'Computed historical learning score.'
                ]); ?>
            </div>

            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <div class="cnm-cards-grid">
                    <div class="cnm-card" style="grid-column: span 2;">
                        <?php echo cnm_view('components/card-header', ['title' => 'Brain Dump Console']); ?>
                        <p class="cnm-text-body">Submit logged freeform thoughts to empty cognitive capacity prior to starting focus study logs.</p>
                        <textarea class="cnm-input" style="height: 120px; resize: none; margin: 12px 0;" placeholder="Log your thoughts here..."></textarea>
                        <?php echo cnm_view('components/cta-button', ['label' => 'Submit Brain Dump', 'variant' => 'primary']); ?>
                    </div>
                </div>
            </div>

            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <div class="cnm-card">
                    <?php echo cnm_view('components/empty-state', [
                        'title' => 'All Scheduled Tasks Complete',
                        'description' => 'Consult settings or schedule next study routines.'
                    ]); ?>
                </div>
            </div>

            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-card">
                    <?php echo cnm_view('components/empty-state', [
                        'title' => 'Radar Sweep Clear',
                        'description' => 'Academic categories show optimal scores.'
                    ]); ?>
                </div>
            </div>

            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <div class="cnm-card">
                    <span class="cnm-title-section">REWIRE Logs</span>
                    <p class="cnm-text-body">Weekly stress and review audits charts templates.</p>
                </div>
            </div>

            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <div class="cnm-card">
                    <span class="cnm-title-section">RISE Status</span>
                    <p class="cnm-text-body">Active exam diagnostics history logs.</p>
                </div>
            </div>

            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-card">
                    <span class="cnm-title-section">Parent Access Settings</span>
                    <p class="cnm-text-body">Manage parent monitoring codes details.</p>
                </div>
            </div>

            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <div class="cnm-card">
                    <span class="cnm-title-section">Config Profiles</span>
                    <p class="cnm-text-body">Reset personal dashboard views details.</p>
                </div>
            </div>
        </main>
    </div>
</div>
