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
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'dashboard']); ?>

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

                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-header-signout-btn cnm-btn cnm-btn-secondary" style="margin-left: 12px; font-size: 12px; padding: 6px 12px; min-height: 32px; display: inline-flex; align-items: center; text-decoration: none;" title="Sign Out">
                    Sign Out
                </a>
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

                    <!-- 2. AI Coach Widget (Version 2 Intelligence Engine) -->
                    <?php echo cnm_view('dashboard/ai-coach-widget', ['dto' => $dto]); ?>

                    <!-- 3. Daily Missions Card -->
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

                    <!-- 4. Cognitive Readiness Ring Card -->
                    <?php echo cnm_view('components/progress-ring-card', [
                        'title' => 'Cognitive Readiness',
                        'value' => $dto->readinessUnlocked ? $dto->readinessScore : 0,
                        'displayText' => $dto->readinessUnlocked ? null : 'Collecting Data',
                        'badge' => $dto->readinessUnlocked ? ucfirst($dto->readinessStatus) : 'Collecting Data',
                        'footer_text' => $dto->readinessUnlocked ? 'Calculated from sleep & brain dump logs.' : 'Complete 5 tests, 5 focus sessions, and 7 active study days to unlock.'
                    ]); ?>

                    <!-- 5. Study Streak Card -->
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

                    <!-- 5B. Academic Progress & Course Lectures Card -->
                    <?php if (!empty($dto->courseProgress['recent_lesson'])): 
                        $recL = $dto->courseProgress['recent_lesson'];
                    ?>
                        <div class="cnm-card cnm-course-progress-card" id="cnm-student-course-progress-card" style="grid-column: span 2; background: var(--card-bg, #161c24); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: var(--card-radius, 10px); padding: 20px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="font-size: 18px;">🎓</span>
                                    <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #fff;">Academic Progress &amp; Course Lectures</h3>
                                </div>
                                <span id="cnm-student-completed-lectures-badge" style="font-size: 12px; color: var(--primary-gold, #D6AF36); font-weight: 600;">
                                    <?php echo (int)($dto->courseProgress['completed_lectures_count'] ?? 0); ?> Lectures Completed
                                </span>
                            </div>
                            <div style="background: var(--sidebar-bg, #0f141a); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: 6px; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                                <div>
                                    <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Recent Lesson</div>
                                    <div id="cnm-student-recent-lesson-title" style="color: #fff; font-weight: 600; font-size: 13.5px;"><?php echo esc_html($recL['title'] ?? 'Lesson'); ?></div>
                                    <div style="color: #64748b; font-size: 12px;"><?php echo esc_html($recL['course_title'] ?? 'Course'); ?></div>
                                </div>
                                <a id="cnm-btn-resume-recent-lesson" href="<?php echo esc_url($recL['player_url'] ?? site_url('/dashboard/courses/lesson/' . ($recL['id'] ?? ''))); ?>" style="background: var(--primary-gold, #D6AF36); color: #000; text-decoration: none; padding: 7px 16px; border-radius: 4px; font-size: 12.5px; font-weight: 700;">
                                    Resume &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- 6. My Journey Widget (Version 2 Timeline Stream) -->
                    <?php echo cnm_view('dashboard/journey-widget', ['dto' => $dto]); ?>

                    <!-- 7. Focus Telemetry Chart Card -->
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

                    <!-- 8. Weakness Radar Card -->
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

                <a href="<?php echo esc_url(wp_logout_url(home_url('/login'))); ?>" class="cnm-header-signout-btn cnm-btn cnm-btn-secondary" style="margin-left: 12px; font-size: 12px; padding: 6px 12px; min-height: 32px; display: inline-flex; align-items: center; text-decoration: none;" title="Sign Out">
                    Sign Out
                </a>
            </div>

            <!-- Journey Page View (Version 2) -->
            <div class="cnm-content-page" id="page-journey" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>

            <!-- Placeholder views for other sections -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <?php echo cnm_view('dashboard/rise/exam-readiness', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <?php echo cnm_view('dashboard/rise/brain-dump', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rise-fear" style="display:none;">
                <?php echo cnm_view('dashboard/rise/fear-deconstructor', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rise-panic" style="display:none;">
                <?php echo cnm_view('dashboard/rise/panic-detector', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-missions" style="display:none;">
                <!-- Alias container for #refocus-missions route -->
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
                <?php echo cnm_view('dashboard/rewire/mission-launch', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-identity-audit" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/identity-audit', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-win-vault" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/win-vault', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-bugs" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/bug-tracker', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-power-zone" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/power-zone', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-reset" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/reset-engine', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-operator" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/operator-profile', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-radar" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/progress-radar', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rewire-emergency" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/emergency-mode', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-rank-snapshot" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-snapshot', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-power-planner" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/power-planner', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-win-vault" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/win-vault', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus" style="display:none;">
                <!-- Alias container for #refocus route -->
            </div>

            <div class="cnm-content-page" id="page-focus-block" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/focus-block', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-blueprint" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/blueprint', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-autopsy" style="display:none;">
                <?php $shellAuthz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class); $shellSid = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id()); echo ($shellAuthz && $shellAuthz->hasStudentProductAccess($shellSid, 'refocus')) ? cnm_view('dashboard/refocus/mock-autopsy', ['dto' => $dto]) : '<div class="cnm-card" style="padding: 28px; text-align: center;"><span class="cnm-title-section">Mock Autopsy requires REFOCUS access</span><p class="cnm-text-body">Active REFOCUS enrollment is required to run structured Mock Autopsy analysis on your test attempts.</p></div>'; ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-streak" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/streak-engine', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-confidence" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/confidence-dashboard', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-xp" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-xp', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-ledger" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <?php echo cnm_view('dashboard/rise/card-generator', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-card">
                    <span class="cnm-title-section">Parent Access Settings</span>
                    <p class="cnm-text-body">Manage parent monitoring codes details.</p>
                </div>
            </div>

            <!-- Study Planner Panel -->
            <div class="cnm-content-page" id="page-study-planner" style="display:none;">
                <?php echo cnm_view('study-planner/index', [
                    'dto'        => $dto,
                    'subjects'   => $subjects  ?? [],
                    'topics'     => $topics    ?? [],
                    'sub_topics' => $sub_topics ?? []
                ]); ?>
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

<!-- Beta Student Feedback Modal -->
<?php echo cnm_view('components/feedback-modal', ['dto' => $dto]); ?>
