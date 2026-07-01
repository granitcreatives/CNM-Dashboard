<?php
/**
 * CNM Student OS - Student Dashboard Overview View Layout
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
                <span><?php echo esc_html($dto->readinessScore); ?>%</span>
            </div>
            <div class="cnm-progress-bar">
                <div class="cnm-progress-fill" style="width: <?php echo esc_attr($dto->readinessScore); ?>%;"></div>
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

                <!-- Profile Pill -->
                <div class="cnm-profile-pill">
                    <div class="cnm-profile-avatar">
                        <?php echo esc_html(strtoupper(substr($dto->userName, 0, 1))); ?>
                    </div>
                    <div class="cnm-profile-info">
                        <span class="cnm-profile-name"><?php echo esc_html($dto->userName); ?></span>
                        <?php
                        $targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($targetExam):
                        ?>
                        <span class="cnm-profile-exam">Target Exam: <?php echo esc_html($targetExam); ?></span>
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
                    
                    <!-- Section A. Hero Section -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h2 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome back, <?php echo esc_html($dto->userName); ?></h2>
                            <span class="cnm-label-small cnm-badge-purple" style="padding: 6px 12px; border-radius: var(--button-radius);"><?php echo esc_html($dto->userRoleLabel); ?></span>
                        </div>
                        <?php if ($dto->readinessTier === 'Getting Started'): ?>
                        <!-- Getting Started onboarding state — no artificial score is shown -->
                        <div style="display: flex; flex-direction: column; align-items: center; gap: 20px; padding: 32px 0; text-align: center;">
                            <div style="width: 80px; height: 80px; border-radius: 50%; border: 2px dashed var(--primary-gold); display: flex; align-items: center; justify-content: center; background: rgba(212,175,55,0.05);">
                                <span style="font-size: 36px;">🚀</span>
                            </div>
                            <div>
                                <h3 style="font-size: 22px; font-weight: 700; color: var(--text-primary); margin-bottom: 8px;">Your RISE Score is not generated yet</h3>
                                <p class="cnm-text-body" style="max-width: 500px; margin: 0 auto; line-height: 1.7; color: var(--text-secondary);"><?php echo esc_html($dto->readinessExplanation ?? 'Complete your first test, focus session, or daily mission to generate your RISE Score.'); ?></p>
                            </div>
                            <div style="display: flex; gap: 16px; flex-wrap: wrap; justify-content: center; margin-top: 8px;">
                                <div style="padding: 16px 24px; background: rgba(212,175,55,0.08); border: 1px solid var(--primary-gold); border-radius: 10px; min-width: 140px;">
                                    <span class="cnm-label-small" style="color: var(--primary-gold);">Step 1</span>
                                    <p style="font-size: 14px; font-weight: 600; color: var(--text-primary); margin-top: 4px;">Take a diagnostic test</p>
                                </div>
                                <div style="padding: 16px 24px; background: rgba(111,66,193,0.08); border: 1px solid rgba(111,66,193,0.4); border-radius: 10px; min-width: 140px;">
                                    <span class="cnm-label-small" style="color: var(--primary-purple);">Step 2</span>
                                    <p style="font-size: 14px; font-weight: 600; color: var(--text-primary); margin-top: 4px;">Start a focus session</p>
                                </div>
                                <div style="padding: 16px 24px; background: rgba(52,211,153,0.08); border: 1px solid rgba(52,211,153,0.3); border-radius: 10px; min-width: 140px;">
                                    <span class="cnm-label-small" style="color: var(--primary-emerald);">Step 3</span>
                                    <p style="font-size: 14px; font-weight: 600; color: var(--text-primary); margin-top: 4px;">Complete daily missions</p>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <p class="cnm-text-body" style="margin-bottom: 12px;">Here is your unified cognitive readiness and predicted rank overview.</p>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; width: 100%;">
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <span class="cnm-label-small">Readiness Score</span>
                                <span class="cnm-stat-number cnm-gold-purple-gradient" style="margin-bottom: 0;"><?php echo esc_html($dto->readinessScore); ?>%</span>
                            </div>
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <span class="cnm-label-small">Readiness Tier</span>
                                <span class="cnm-stat-number" style="font-size: 24px; color: var(--primary-emerald); margin-bottom: 0;"><?php echo esc_html($dto->readinessTier); ?></span>
                            </div>
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <span class="cnm-label-small">Stress Level</span>
                                <span class="cnm-stat-number" style="font-size: 24px; color: <?php echo ($dto->stressLevel === 'High') ? 'var(--color-danger)' : 'var(--text-secondary)'; ?>; margin-bottom: 0;"><?php echo esc_html($dto->stressLevel); ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Section B. Predicted Rank Card -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Predicted Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Current Band</span>
                                <p class="cnm-text-body cnm-gold-purple-gradient" style="font-size: 18px; font-weight: 700; margin-top: 4px;"><?php echo esc_html($dto->currentBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Confidence</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankConfidence); ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Trajectory</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankTrajectory); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section C. Potential Rank Card -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Potential Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Potential Band</span>
                                <p class="cnm-text-body" style="font-size: 18px; font-weight: 700; color: var(--primary-emerald); margin-top: 4px;"><?php echo esc_html($dto->potentialBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Potential Upgrade</span>
                                    <p class="cnm-text-body" style="font-weight: 700; color: var(--primary-gold); margin-top: 2px;"><?php echo esc_html($dto->potentialUpgrade); ?></p>
                                </div>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <span class="cnm-label-small">Biggest Unlock Factor</span>
                                <p class="cnm-text-body" style="margin-top: 4px; font-size: 13px; font-style: italic; line-height: 1.5; color: var(--text-secondary);"><?php echo esc_html($dto->biggestUnlockFactor); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Study Streak Card -->
                    <div class="cnm-card cnm-glass-card" style="border: 1px solid rgba(212, 175, 55, 0.2); background: linear-gradient(145deg, rgba(212, 175, 55, 0.05), transparent);">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Study Streak</h3>
                            <span class="cnm-label-small cnm-badge-gold"><?php echo esc_html($dto->freezeCardsLeft); ?> Freezes Left</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 24px; padding: 8px 0;">
                            <div style="font-size: 48px; font-weight: 800; font-family: 'Outfit'; color: var(--primary-gold);"><?php echo esc_html($dto->streakCount); ?></div>
                            <div>
                                <p class="cnm-text-body" style="font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">Active Days Streak</p>
                                <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0;">Daily midnight check-ins locked in.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Brain Dump Preview Card -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Brain Dump</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <div>
                                <span class="cnm-label-small">Last Reflective Dump</span>
                                <?php 
                                    $latestDump = !empty($dto->recentBrainDumps) ? $dto->recentBrainDumps[0] : null;
                                    $latestDumpText = $latestDump ? esc_html($latestDump['reflection_text']) : 'No reflection logs logged yet.';
                                    $latestDumpStress = $latestDump ? esc_html($latestDump['stress_level']) : 'N/A';
                                ?>
                                <p class="cnm-text-body" style="font-size: 14px; margin-top: 4px; line-height: 1.5; color: var(--text-secondary);">"<?php echo $latestDumpText; ?>"</p>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px; display: flex; justify-content: space-between;">
                                <div>
                                    <span class="cnm-label-small">Stress level</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--primary-purple); margin-top: 2px;"><?php echo $latestDumpStress; ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Mental Health</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--primary-emerald); margin-top: 2px;"><?php echo ($latestDumpStress === 'High') ? 'Stressed' : 'Healthy'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section D. Daily Missions Checklist -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Daily Missions Checklist</h3>
                            <span class="cnm-label-small cnm-badge-gold" style="padding: 4px 10px; border-radius: var(--button-radius);">Today's 3 Missions</span>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 8px;">
                            <?php if (empty($dto->dailyMissions)): ?>
                                <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.005);">
                                    <p class="cnm-text-body" style="color: var(--text-muted); margin-bottom: 0;">No missions generated for today.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->dailyMissions as $mission): ?>
                                    <?php
                                        $missionStatus = $mission['mission_status'] ?? 'Pending';
                                        $isCompleted = !empty($mission['is_completed']);
                                        $statusColor = 'var(--text-muted)';
                                        $borderAccent = 'var(--border-color)';
                                        if ($isCompleted) {
                                            $statusColor = 'var(--primary-emerald)';
                                            $borderAccent = 'rgba(16, 185, 129, 0.2)';
                                        } elseif ($missionStatus === 'Started') {
                                            $statusColor = 'var(--primary-gold)';
                                            $borderAccent = 'rgba(212, 175, 55, 0.2)';
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%; transition: background 0.2s;">
                                        <div style="display: flex; align-items: center; gap: 16px;">
                                            <input type="checkbox" <?php echo $isCompleted ? 'checked' : ''; ?> disabled style="accent-color: var(--primary-gold); cursor: not-allowed; width: 20px; height: 20px; border-radius: 6px;">
                                            <div>
                                                <p class="cnm-text-body" style="font-weight: 600; margin-bottom: 0; <?php echo $isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);'; ?>"><?php echo esc_html($mission['mission_title'] ?? ''); ?></p>
                                                <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html($mission['description'] ?? ''); ?></p>
                                            </div>
                                        </div>
                                        <span class="cnm-label-small" style="color: <?php echo $statusColor; ?>; font-weight: 800; background: rgba(255,255,255,0.02); padding: 4px 10px; border-radius: 99px;"><?php echo esc_html($missionStatus); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section E. Weakness Radar Map -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weakness Radar Map</h3>
                            <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: var(--button-radius);">Top 3 Active Weaknesses</span>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 8px;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.005);">
                                    <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">All Subject Nodes Optimal</p>
                                    <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">No diagnostic weaknesses detected. Keep taking practice tests to maintain proficiency.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $weakness): ?>
                                    <?php
                                        $severity = $weakness['severity'] ?? 'Medium';
                                        $color = 'var(--text-muted)';
                                        $borderAccent = 'var(--border-color)';
                                        if ($severity === 'Critical' || $severity === 'High') {
                                            $color = 'var(--color-danger)';
                                            $borderAccent = 'rgba(255, 77, 79, 0.15)';
                                        } elseif ($severity === 'Medium') {
                                            $color = 'var(--color-warning)';
                                            $borderAccent = 'rgba(245, 158, 11, 0.15)';
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div>
                                            <p class="cnm-text-body" style="font-weight: 600; margin-bottom: 0; color: var(--text-primary);"><?php echo esc_html($weakness['sub_topic_name'] ?? ''); ?></p>
                                            <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html(($weakness['subject_name'] ?? '') . ' > ' . ($weakness['topic_name'] ?? '')); ?></p>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 24px;">
                                            <div style="text-align: right;">
                                                <span class="cnm-label-small">Severity</span>
                                                <p style="font-size: 13px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($severity); ?></p>
                                            </div>
                                            <div style="text-align: right; min-width: 80px;">
                                                <span class="cnm-label-small">Confidence</span>
                                                <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; color: var(--text-primary); margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($weakness['confidence_score'] ?? 0); ?>%</p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- RISE Score Page -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Section 1. Composite Readiness Ring -->
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%; gap: 32px;">
                        <div style="flex: 1;">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">RISE Unified Readiness</h3>
                            <p class="cnm-text-body" style="line-height: 1.6; max-width: 500px;">Your overall readiness rating is computed based on historical focus session ratios, consistency trends, and mock diagnostics accuracies.</p>
                            <div style="margin-top: 20px; display: flex; gap: 16px;">
                                <span class="cnm-trend-indicator cnm-trend-up">▲ Trajectory: Upward</span>
                                <?php if ($dto->readinessTier !== 'Getting Started' && $dto->streakCount >= 7): ?>
                                <span class="cnm-trend-indicator cnm-badge-gold">Rank Multiplier Active</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="position: relative; width: 160px; height: 160px; display: flex; align-items: center; justify-content: center;">
                            <svg class="cnm-progress-ring-svg" width="160" height="160">
                                <circle class="cnm-progress-ring-circle" stroke="rgba(139, 92, 246, 0.08)" stroke-width="12" fill="transparent" r="70" cx="80" cy="80" />
                                <circle class="cnm-progress-ring-circle cnm-purple-glow" stroke="url(#purpleGrad)" stroke-width="12" fill="transparent" r="70" cx="80" cy="80" stroke-dasharray="440" stroke-dashoffset="<?php echo 440 - (440 * $dto->readinessScore / 100); ?>" stroke-linecap="round" />
                                <defs>
                                    <linearGradient id="purpleGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                        <stop offset="0%" stop-color="var(--primary-purple)" />
                                        <stop offset="100%" stop-color="var(--primary-blue)" />
                                    </linearGradient>
                                </defs>
                            </svg>
                            <div style="position: absolute; text-align: center;">
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-bottom: 0; line-height: 1;"><?php echo esc_html($dto->readinessScore); ?>%</p>
                                <span class="cnm-label-small" style="font-size: 9px; letter-spacing: 1px; color: var(--text-muted);">Readiness</span>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2. Subject Readiness Cards -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h4 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Math Readiness</h4>
                            <span class="cnm-trend-indicator cnm-trend-up">75%</span>
                        </div>
                        <div class="cnm-progress-bar" style="margin-top: 8px; height: 8px;">
                            <div class="cnm-progress-fill" style="width: 75%; background-color: var(--primary-gold);"></div>
                        </div>
                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary);">Weakness node on Logarithms limits current potential band upgrade.</p>
                    </div>

                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h4 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Physics Readiness</h4>
                            <span class="cnm-trend-indicator cnm-trend-up" style="color: var(--primary-emerald); background-color: rgba(16, 185, 129, 0.1);">90%</span>
                        </div>
                        <div class="cnm-progress-bar" style="margin-top: 8px; height: 8px;">
                            <div class="cnm-progress-fill" style="width: 90%; background-color: var(--primary-emerald);"></div>
                        </div>
                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary);">Optimal performance in Kinematics and Newton's Laws focus logs.</p>
                    </div>

                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h4 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Chemistry Readiness</h4>
                            <span class="cnm-trend-indicator cnm-trend-up" style="color: var(--primary-purple); background-color: rgba(139, 92, 246, 0.1);">80%</span>
                        </div>
                        <div class="cnm-progress-bar" style="margin-top: 8px; height: 8px;">
                            <div class="cnm-progress-fill" style="width: 80%; background-color: var(--primary-purple);"></div>
                        </div>
                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary);">Active thermodynamics gap is key to unlocking organic score multiplier.</p>
                    </div>

                    <!-- Section 3. Subject Comparison & Breakdown -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 3; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weighted Readiness Contribution Breakdown</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px; margin-top: 12px; width: 100%;">
                            <div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                                    <span class="cnm-text-body" style="font-weight: 600; color: var(--text-primary);">Test Accuracy Component (40%)</span>
                                    <span class="cnm-text-body" style="font-weight: 700;">85%</span>
                                </div>
                                <div class="cnm-progress-bar" style="height: 6px;"><div class="cnm-progress-fill" style="width: 85%; background: var(--primary-purple);"></div></div>
                            </div>
                            <div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                                    <span class="cnm-text-body" style="font-weight: 600; color: var(--text-primary);">Daily Missions Completion (15%)</span>
                                    <span class="cnm-text-body" style="font-weight: 700;">80%</span>
                                </div>
                                <div class="cnm-progress-bar" style="height: 6px;"><div class="cnm-progress-fill" style="width: 80%; background: var(--primary-purple);"></div></div>
                            </div>
                            <div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                                    <span class="cnm-text-body" style="font-weight: 600; color: var(--text-primary);">Study Consistency Factor (20%)</span>
                                    <span class="cnm-text-body" style="font-weight: 700;">88%</span>
                                </div>
                                <div class="cnm-progress-bar" style="height: 6px;"><div class="cnm-progress-fill" style="width: 88%; background: var(--primary-purple);"></div></div>
                            </div>
                            <div>
                                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                                    <span class="cnm-text-body" style="font-weight: 600; color: var(--text-primary);">Study Focus Ratios (25%)</span>
                                    <span class="cnm-text-body" style="font-weight: 700;">90%</span>
                                </div>
                                <div class="cnm-progress-bar" style="height: 6px;"><div class="cnm-progress-fill" style="width: 90%; background: var(--primary-purple);"></div></div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Brain Dump Page -->
            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Recall Trend Graph -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weekly Cognitive Stress Trend</h3>
                        </div>
                        <div style="position: relative; margin-top: 16px; width: 100%;">
                            <?php
                            $stressLevelsMap = ['Low' => 120, 'Medium' => 80, 'High' => 30];
                            $points = [];
                            $x = 40;
                            $xStep = 70;
                            for ($i = 6; $i >= 0; $i--) {
                                $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                                $label = date('M d', strtotime("-{$i} days"));
                                $stressVal = $dto->stressHistory[$dateStr] ?? 'Medium';
                                $y = $stressLevelsMap[$stressVal] ?? 80;
                                $points[] = ['x' => $x, 'y' => $y, 'label' => $label, 'val' => $stressVal];
                                $x += $xStep;
                            }
                            $pathD = '';
                            foreach ($points as $index => $pt) {
                                $pathD .= ($index === 0) ? "M {$pt['x']} {$pt['y']}" : " L {$pt['x']} {$pt['y']}";
                            }
                            ?>
                            <svg viewBox="0 0 500 150" class="cnm-svg-chart" style="width:100%; height:150px; overflow: visible;">
                                <g stroke="rgba(255,255,255,0.03)" stroke-width="1">
                                    <line x1="0" y1="30" x2="500" y2="30" />
                                    <line x1="0" y1="80" x2="500" y2="80" />
                                    <line x1="0" y1="120" x2="500" y2="120" />
                                </g>
                                <path d="<?php echo esc_attr($pathD); ?>" fill="none" stroke="var(--primary-purple)" stroke-width="3" class="cnm-svg-line" />
                                <?php foreach ($points as $pt) { ?>
                                    <circle cx="<?php echo $pt['x']; ?>" cy="<?php echo $pt['y']; ?>" r="5" fill="var(--primary-purple)" class="cnm-purple-glow" />
                                    <text x="<?php echo $pt['x']; ?>" y="142" fill="var(--text-secondary)" font-size="9" text-anchor="middle"><?php echo esc_html($pt['label']); ?></text>
                                <?php } ?>
                            </svg>
                        </div>
                    </div>

                    <!-- Metrics Cards -->
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small">Total Dump Sessions</span>
                        <div class="cnm-stat-number cnm-gold-purple-gradient"><?php echo count($dto->recentBrainDumps); ?></div>
                        <p class="cnm-text-body" style="font-size: 13px;">Mental offloading logs logged before starting high-focus blocks.</p>
                    </div>

                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small">Average Stress Level</span>
                        <div class="cnm-stat-number" style="color: var(--primary-gold);"><?php echo esc_html($dto->stressLevel); ?></div>
                        <p class="cnm-text-body" style="font-size: 13px;">Consistently stable, displaying healthy emotional resilience trends.</p>
                    </div>

                    <!-- Console submission -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Log a Cognitive Brain Dump</h3>
                        </div>
                        <p class="cnm-text-body" style="margin-top: 4px;">Clear active mental memory spaces by logging unorganized study priorities or personal stressors.</p>
                        <textarea id="brainDumpText" class="cnm-input" style="height: 120px; resize: none; margin: 12px 0; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 14px; border-radius: var(--input-radius);" placeholder="Dump details here..."></textarea>
                        <div style="display: flex; gap: 12px; align-items: center;">
                            <select id="brainDumpStress" class="cnm-input" style="width: 140px; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: var(--input-radius);">
                                <option value="Low">Low Stress</option>
                                <option value="Medium" selected>Medium Stress</option>
                                <option value="High">High Stress</option>
                            </select>
                            <button id="btnSubmitBrainDump" class="cnm-btn cnm-btn-primary">Submit Offload log</button>
                        </div>
                    </div>

                    <!-- Session History -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Reflection Logs Archive</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->recentBrainDumps)): ?>
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No reflection logs logged yet.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->recentBrainDumps as $dump): ?>
                                    <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius);">
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                            <span class="cnm-label-small" style="color: var(--primary-purple);"><?php echo esc_html($dump['logged_at']); ?></span>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Stress: <?php echo esc_html($dump['stress_level']); ?></span>
                                        </div>
                                        <p class="cnm-text-body" style="font-size: 14px; line-height: 1.5; color: var(--text-primary);">"<?php echo esc_html($dump['reflection_text']); ?>"</p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
                <script>
                document.addEventListener('DOMContentLoaded', function() {
                    const submitBtn = document.querySelector('#btnSubmitBrainDump');
                    if (submitBtn) {
                        submitBtn.addEventListener('click', function(e) {
                            e.preventDefault();
                            const text = document.querySelector('#brainDumpText').value;
                            const stress = document.querySelector('#brainDumpStress').value;
                            if (!text.trim()) {
                                alert('Reflection text cannot be empty.');
                                return;
                            }
                            fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                                },
                                body: JSON.stringify({
                                    content: text,
                                    stress_level: stress,
                                    student_id: <?php echo $dto->studentId; ?>
                                })
                            })
                            .then(res => res.json())
                            .then(data => {
                                if (data.success) {
                                    alert('Reflective log persisted successfully!');
                                    location.reload();
                                } else {
                                    alert('Error: ' + (data.error || 'Failed to log'));
                                }
                            })
                            .catch(err => alert('Error: ' + err.message));
                        });
                    }
                });
                </script>
            </div>

            <!-- Daily Missions Page -->
            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Stats Card -->
                    <?php
                    $completedCountToday = 0;
                    foreach ($dto->dailyMissions as $m) {
                        if (!empty($m['is_completed'])) {
                            $completedCountToday++;
                        }
                    }
                    $totalMissionsToday = count($dto->dailyMissions);
                    $missionsPercentToday = ($totalMissionsToday > 0) ? (int) round(($completedCountToday / $totalMissionsToday) * 100) : 0;
                    $dashOffsetToday = 263 - (($missionsPercentToday / 100) * 263);
                    ?>
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%;">
                        <div>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 6px;">Daily Missions Status</h3>
                            <p class="cnm-text-body" style="font-size: 15px; max-width: 400px;">Complete checklist slots daily to boost consistency. Completing all 3 awards a 350 XP completion bonus.</p>
                            <div style="display: flex; gap: 20px; margin-top: 16px;">
                                <div>
                                    <span class="cnm-label-small">XP Secured</span>
                                    <p class="cnm-stat-number cnm-gold-purple-gradient" style="margin-bottom: 0; font-size: 24px;"><?php echo ($completedCountToday * 150); ?> / <?php echo ($totalMissionsToday * 150); ?> XP</p>
                                </div>
                                <div>
                                    <span class="cnm-label-small">Weekly Ratio</span>
                                    <p class="cnm-stat-number" style="margin-bottom: 0; font-size: 24px; color: var(--primary-emerald);"><?php echo esc_html($dto->consistencyRate); ?>%</p>
                                </div>
                            </div>
                        </div>
                        <div style="position: relative; width: 100px; height: 100px; display: flex; align-items: center; justify-content: center;">
                            <svg class="cnm-progress-ring-svg" width="100" height="100">
                                <circle class="cnm-progress-ring-circle" stroke="rgba(212, 175, 55, 0.08)" stroke-width="8" fill="transparent" r="42" cx="50" cy="50" />
                                <circle class="cnm-progress-ring-circle cnm-gold-glow" stroke="var(--primary-gold)" stroke-width="8" fill="transparent" r="42" cx="50" cy="50" stroke-dasharray="263" stroke-dashoffset="<?php echo $dashOffsetToday; ?>" stroke-linecap="round" />
                            </svg>
                            <span style="position: absolute; font-family:'Outfit'; font-weight:700; color: var(--primary-gold);"><?php echo $missionsPercentToday; ?>%</span>
                        </div>
                    </div>

                    <!-- checklist -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Today's Mission Checklist</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->dailyMissions)): ?>
                                <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                    <p class="cnm-text-body" style="color: var(--text-muted); margin-bottom: 0;">Tasks clear.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->dailyMissions as $mission): ?>
                                    <?php
                                        $missionStatus = $mission['mission_status'] ?? 'Pending';
                                        $isCompleted = !empty($mission['is_completed']);
                                        $borderAccent = $isCompleted ? 'rgba(16, 185, 129, 0.2)' : 'var(--border-color)';
                                        $statusText = $isCompleted ? 'Completed' : 'Pending Action';
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.005); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div style="display: flex; align-items: center; gap: 16px;">
                                            <input type="checkbox" <?php echo $isCompleted ? 'checked' : ''; ?> disabled style="accent-color: var(--primary-gold); cursor: not-allowed; width: 18px; height: 18px;">
                                            <div>
                                                <p class="cnm-text-body" style="font-weight: 600; margin-bottom: 0; <?php echo $isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);'; ?>"><?php echo esc_html($mission['mission_title'] ?? ''); ?></p>
                                                <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html($mission['description'] ?? ''); ?></p>
                                            </div>
                                        </div>
                                        <span class="cnm-label-small cnm-badge-gold" style="font-size: 10px; font-weight:700; padding: 4px 10px; border-radius: 99px; text-transform:none; letter-spacing:0;"><?php echo esc_html($statusText); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Weekly completion stats graph -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weekly Mission Activity Logs</h3>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: flex-end; height: 100px; margin-top: 20px; padding: 0 20px;">
                            <?php
                            for ($i = 6; $i >= 0; $i--) {
                                $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                                $dayLabel = date('D', strtotime("-{$i} days"));
                                $completedCount = $dto->weeklyMissionsHistory[$dateStr] ?? 0;
                                $height = min(90, 10 + ($completedCount * 25));
                                $color = $completedCount > 0 ? 'var(--primary-purple)' : 'rgba(255,255,255,0.03)';
                                ?>
                                <div style="display: flex; flex-direction: column; align-items: center; gap: 8px;">
                                    <div style="height: <?php echo $height; ?>px; width: 16px; background: <?php echo $color; ?>; border-radius: 4px; transition: height 0.3s;" title="<?php echo $completedCount; ?> missions completed"></div>
                                    <span class="cnm-label-small" style="font-size: 9px;"><?php echo $dayLabel; ?></span>
                                </div>
                            <?php } ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Weakness Radar Page -->
            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Radar Polygon graph visualization -->
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%; gap: 32px;">
                        <div style="flex: 1;">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Academic Gap Sweep</h3>
                            <p class="cnm-text-body" style="font-size: 15px; line-height: 1.6;">The Weakness Radar sweeps performance ratios across syllabus nodes. Critical categories highlight gravity values that require immediate focus sessions.</p>
                            <div style="margin-top: 16px; display: flex; gap: 12px;">
                            <?php
                            $criticalGapCount = count(array_filter($dto->activeWeaknesses, fn($w) => in_array($w['severity'] ?? '', ['Critical', 'High'])));
                            ?>
                            <span class="cnm-trend-indicator cnm-trend-down" style="color: var(--color-danger); background-color: rgba(255,77,79,0.1);"><?php echo $criticalGapCount; ?> Critical Gap<?php echo $criticalGapCount !== 1 ? 's' : ''; ?></span>
                            <span class="cnm-trend-indicator cnm-badge-purple">Remediation Active</span>
                            </div>
                        </div>
                        <div style="width: 160px; height: 160px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.01); border-radius: 50%; border: 1px solid var(--border-color); position: relative;">
                            <svg viewBox="0 0 100 100" style="width: 120px; height: 120px; transform: rotate(18deg);">
                                <polygon points="50,10 90,38 75,85 25,85 10,38" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                <polygon points="50,20 82,42 70,80 30,80 18,42" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                <polygon points="50,10 70,80 25,85 18,42 50,30" fill="rgba(139, 92, 246, 0.2)" stroke="var(--primary-purple)" stroke-width="2" />
                            </svg>
                        </div>
                    </div>

                    <!-- active weaknesses nodes list -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Academic Remediation Queue</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                    <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">Radar Sweep Clean</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $weakness): ?>
                                    <?php
                                        $severity = $weakness['severity'] ?? 'Medium';
                                        $color = 'var(--text-muted)';
                                        $borderAccent = 'var(--border-color)';
                                        if ($severity === 'Critical' || $severity === 'High') {
                                            $color = 'var(--color-danger)';
                                            $borderAccent = 'rgba(255, 77, 79, 0.15)';
                                        } elseif ($severity === 'Medium') {
                                            $color = 'var(--color-warning)';
                                            $borderAccent = 'rgba(245, 158, 11, 0.15)';
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div>
                                            <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-bottom: 0;"><?php echo esc_html($weakness['sub_topic_name'] ?? ''); ?></p>
                                            <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html(($weakness['subject_name'] ?? '') . ' > ' . ($weakness['topic_name'] ?? '')); ?></p>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 24px;">
                                            <div style="text-align: right;">
                                                <span class="cnm-label-small">Node Gravity</span>
                                                <p style="font-size: 13px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($weakness['gravity'] ?? 0); ?> / 10</p>
                                            </div>
                                            <div style="text-align: right; min-width: 80px;">
                                                <span class="cnm-label-small">Gaps Severity</span>
                                                <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($severity); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    </div>

                    <!-- Improvement Recommendations (dynamically generated from active weaknesses) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Improvement Recommendations</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                    <p class="cnm-text-body" style="font-size: 14px; color: var(--primary-emerald); font-weight: 600;">No active gaps to remediate. Keep your streak going.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $index => $w): ?>
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005); display: flex; flex-direction: column; gap: 6px;">
                                        <span class="cnm-label-small" style="color: var(--primary-gold);">Remediation Step <?php echo $index + 1; ?></span>
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-primary); line-height: 1.5; font-weight: 600;">Resolve <?php echo esc_html($w['subject_name'] ?? ''); ?> &rsaquo; <?php echo esc_html($w['sub_topic_name'] ?? ''); ?> diagnostic node gaps</p>
                                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary); margin-top: 2px;">Severity: <?php echo esc_html($w['severity'] ?? 'Medium'); ?> &mdash; Node Gravity: <?php echo esc_html($w['gravity'] ?? 0); ?>/10. Completing focused practice sessions on this sub-topic will help unlock your potential rank upgrade.</p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

            <!-- REWIRE Page -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Discipline Score Ring -->
                    <?php
                    $disciplineScore = (int) round(($dto->consistencyRate + $dto->readinessScore) / 2);
                    $disciplineDashOffset = 377 - (($disciplineScore / 100) * 377);
                    ?>
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%; gap: 32px;">
                        <div style="flex: 1;">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">REWIRE Discipline Audit</h3>
                            <p class="cnm-text-body" style="font-size: 15px; line-height: 1.6;">Discipline score monitors consistency metrics, attendance, and focus log streaks. Keep study schedules to avoid streak freezes.</p>
                            <div style="margin-top: 16px; display: flex; gap: 12px;">
                                <span class="cnm-trend-indicator cnm-trend-up"><?php echo $disciplineScore; ?>% Discipline Score</span>
                                <?php if ($dto->streakCount > 0 && $dto->freezeCardsLeft > 0): ?>
                                <span class="cnm-trend-indicator cnm-badge-gold">Streak Safe</span>
                                <?php elseif ($dto->streakCount > 0): ?>
                                <span class="cnm-trend-indicator" style="color: var(--color-danger); background-color: rgba(255,77,79,0.08);">Streak At Risk</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div style="position: relative; width: 140px; height: 140px; display: flex; align-items: center; justify-content: center;">
                            <svg class="cnm-progress-ring-svg" width="140" height="140">
                                <circle class="cnm-progress-ring-circle" stroke="rgba(212, 175, 55, 0.08)" stroke-width="10" fill="transparent" r="60" cx="70" cy="70" />
                                <circle class="cnm-progress-ring-circle cnm-gold-glow" stroke="var(--primary-gold)" stroke-width="10" fill="transparent" r="60" cx="70" cy="70" stroke-dasharray="377" stroke-dashoffset="<?php echo $disciplineDashOffset; ?>" stroke-linecap="round" />
                            </svg>
                            <span class="cnm-stat-number cnm-text-gradient" style="position: absolute; font-size: 24px;"><?php echo $disciplineScore; ?>%</span>
                        </div>
                    </div>

                    <!-- Habit Metric Cards -->
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small">Weekly Active Minutes</span>
                        <div class="cnm-stat-number cnm-gold-purple-gradient"><?php echo esc_html($dto->weeklyActiveMinutes); ?>m</div>
                        <p class="cnm-text-body" style="font-size: 13px;">Accumulated study logs duration recorded on academic sub-topics.</p>
                    </div>

                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small">Consistency Rate</span>
                        <div class="cnm-stat-number" style="color: var(--primary-emerald);"><?php echo esc_html($dto->consistencyRate); ?>%</div>
                        <p class="cnm-text-body" style="font-size: 13px;">Punctual completions rate for daily missions checklists.</p>
                    </div>

                    <!-- Discipline Trend Section -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weekly Study Engagement Trends</h3>
                        </div>
                        <div style="position: relative; margin-top: 16px; width: 100%;">
                            <?php
                            $studyPoints = [];
                            $x = 40;
                            $xStep = 70;
                            $maxMinutes = 1;
                            for ($i = 6; $i >= 0; $i--) {
                                $dateStr = date('Y-m-d', strtotime("-{$i} days"));
                                $dayLabel = date('D', strtotime("-{$i} days"));
                                $minutes = $dto->weeklyStudyEngagement[$dateStr] ?? 0;
                                if ($minutes > $maxMinutes) {
                                    $maxMinutes = $minutes;
                                }
                                $studyPoints[] = ['x' => $x, 'minutes' => $minutes, 'label' => $dayLabel];
                                $x += $xStep;
                            }
                            foreach ($studyPoints as &$pt) {
                                $pt['y'] = 110 - (($pt['minutes'] / $maxMinutes) * 80);
                            }
                            $studyPathD = '';
                            foreach ($studyPoints as $index => $pt) {
                                $studyPathD .= ($index === 0) ? "M {$pt['x']} {$pt['y']}" : " L {$pt['x']} {$pt['y']}";
                            }
                            ?>
                            <svg viewBox="0 0 500 120" style="width:100%; height:120px; overflow: visible;">
                                <g stroke="rgba(255,255,255,0.03)" stroke-width="1">
                                    <line x1="0" y1="30" x2="500" y2="30" />
                                    <line x1="0" y1="70" x2="500" y2="70" />
                                    <line x1="0" y1="110" x2="500" y2="110" />
                                </g>
                                <path d="<?php echo esc_attr($studyPathD); ?>" fill="none" stroke="var(--primary-gold)" stroke-width="3" class="cnm-svg-line" />
                                <?php foreach ($studyPoints as $pt) { ?>
                                    <circle cx="<?php echo $pt['x']; ?>" cy="<?php echo $pt['y']; ?>" r="5" fill="var(--primary-gold)" class="cnm-gold-glow" title="<?php echo $pt['minutes']; ?> mins" />
                                    <text x="<?php echo $pt['x']; ?>" y="118" fill="var(--text-secondary)" font-size="9" text-anchor="middle"><?php echo esc_html($pt['label']); ?></text>
                                <?php } ?>
                            </svg>
                        </div>
                    </div>

                </div>
            </div>

            <!-- RISE Card Page -->
            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Printable layout report sheet container -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; border: 2px solid var(--primary-gold); padding: 40px; background: linear-gradient(135deg, rgba(16,16,16,0.9) 0%, rgba(212,175,55,0.03) 100%);">
                        <div style="text-align: center; border-bottom: 1px solid var(--border-color); padding-bottom: 24px; margin-bottom: 24px;">
                            <span class="cnm-brand-sub" style="font-size: 12px;">CNM Student OS</span>
                            <h2 class="cnm-title-page cnm-gold-purple-gradient" style="font-size: 28px; margin-top: 6px; letter-spacing: 1px; font-weight:800;">RISE PERFORMANCE REPORT</h2>
                            <p class="cnm-label-small" style="text-transform:none; letter-spacing:0; margin-top: 8px;">Official Academic Diagnostics Certification Summary</p>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin-bottom: 24px;">
                            <div>
                                <span class="cnm-label-small">Student Profile</span>
                                <p class="cnm-text-body" style="font-size:18px; font-weight: 700; color: var(--text-primary); margin-top: 4px;"><?php echo esc_html($dto->userName); ?></p>
                                <?php
                                $enrollmentTier = get_user_meta($dto->studentId, 'cnm_enrollment_tier', true) ?: 'Student Member';
                                ?>
                                <p class="cnm-label-small" style="text-transform:none; letter-spacing:0; color:var(--text-secondary); margin-top: 2px;"><?php echo esc_html($enrollmentTier); ?></p>
                            </div>
                            <div style="text-align: right;">
                                <span class="cnm-label-small">Target Exam Domain</span>
                                <?php $riseTargetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: '—'; ?>
                                <p class="cnm-text-body" style="font-size:18px; font-weight: 700; color: var(--primary-gold); margin-top: 4px;"><?php echo esc_html($riseTargetExam); ?></p>
                                <p class="cnm-label-small" style="text-transform:none; letter-spacing:0; color:var(--text-secondary); margin-top: 2px;">Diagnostics Syllabus Scale</p>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); padding: 20px; border-radius: 12px; margin-bottom: 24px;">
                            <div style="text-align: center;">
                                <span class="cnm-label-small">Cognitive Readiness</span>
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-bottom:0; font-size:28px;"><?php echo esc_html($dto->readinessScore); ?>%</p>
                            </div>
                            <div style="text-align: center; border-left: 1px solid var(--border-color); border-right: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Current Band</span>
                                <p class="cnm-text-body" style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-top: 8px;"><?php echo esc_html($dto->currentBand); ?></p>
                            </div>
                            <div style="text-align: center;">
                                <span class="cnm-label-small">Upgrade Potential</span>
                                <p class="cnm-text-body" style="font-size: 15px; font-weight: 700; color: var(--primary-emerald); margin-top: 8px;"><?php echo esc_html($dto->potentialBand); ?></p>
                            </div>
                        </div>

                        <div style="border-top: 1px solid var(--border-color); padding-top: 24px; display: flex; justify-content: space-between; align-items: center;">
                            <span class="cnm-label-small" style="font-size: 10px; color: var(--text-muted);">Verification Timestamp: <?php echo date('Y-m-d H:i:s'); ?></span>
                            <button class="cnm-btn cnm-btn-primary" style="height:36px; font-size:12px;" onclick="window.print()">Print Card Profile</button>
                        </div>
                    </div>

                    <!-- parent share section -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Sponsor Share Gateway</h3>
                        </div>
                        <p class="cnm-text-body" style="margin-top: 4px;">Share active learning progress with parents or institutional sponsors. Generated tokens allow read-only access to progress trends.</p>
                        <div style="display: flex; gap: 12px; margin-top: 12px;">
                            <?php
                            // Prefer share_token URL (secure, Phase 4). Fall back to legacy monitoring_code.
                            global $wpdb;
                            $shareTokenRow = $wpdb->get_row($wpdb->prepare(
                                "SELECT share_token FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE student_id = %d LIMIT 1",
                                $dto->studentId
                            ));
                            $shareUrl = $shareTokenRow && $shareTokenRow->share_token
                                ? home_url('/parent') . '?share_token=' . rawurlencode($shareTokenRow->share_token)
                                : home_url('/parent') . '?monitoring_code=CNM-' . $dto->studentId . '-SHARE';
                            ?>
                            <input class="cnm-input" type="text" readonly value="<?php echo esc_attr($shareUrl); ?>" style="background: rgba(0,0,0,0.2); font-family:monospace; font-size: 12px; flex: 1;">
                            <?php echo cnm_view('components/cta-button', ['label' => 'Copy Share Token', 'variant' => 'secondary']); ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Parent Dashboard Page -->
            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Readiness Summary -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 4px;">Parent Sponsor Workspace</h3>
                            <span class="cnm-label-small cnm-badge-gold">Sponsor View</span>
                        </div>
                        <p class="cnm-text-body">Currently monitoring: <strong><?php echo esc_html($dto->userName); ?></strong>
                        <?php
                        $parentTargetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($parentTargetExam): ?> (Syllabus domain: <?php echo esc_html($parentTargetExam); ?>)<?php endif; ?></p>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 16px;">
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Readiness Score</span>
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-top: 4px; margin-bottom: 0;"><?php echo esc_html($dto->readinessScore); ?>%</p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Daily Checklist</span>
                                <?php
                                $completedCountParent = 0;
                                foreach ($dto->dailyMissions as $m) {
                                    if (!empty($m['is_completed'])) {
                                        $completedCountParent++;
                                    }
                                }
                                $totalMissionsParent = count($dto->dailyMissions);
                                ?>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--primary-gold);"><?php echo $completedCountParent; ?>/<?php echo $totalMissionsParent; ?> Done</p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Active Gaps</span>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--color-danger);"><?php echo count($dto->activeWeaknesses); ?> Nodes</p>
                            </div>
                        </div>
                    </div>

                    <!-- Progress trend -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Diagnostics Trajectory</h4>
                        <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-top: 8px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Current Predicted Band:</span>
                            <span class="cnm-label-small cnm-badge-purple" style="text-transform: none; letter-spacing:0; font-size:12px; font-weight:700;"><?php echo esc_html($dto->currentBand); ?></span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 12px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Upgrade trajectory:</span>
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->predictedRankTrajectory); ?></span>
                        </div>
                    </div>

                    <!-- Weakness Summary -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Active Diagnostics Gaps</h4>
                        <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 8px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <p class="cnm-text-body" style="font-size:13px; color: var(--primary-emerald);">All subject nodes optimal.</p>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $w): ?>
                                    <div style="display:flex; justify-content: space-between; font-size: 13px;">
                                        <span class="cnm-text-body" style="font-size:13px; color: var(--text-primary); font-weight: 600;"><?php echo esc_html($w['sub_topic_name']); ?></span>
                                        <span class="cnm-label-small" style="color: var(--color-danger); text-transform:none; letter-spacing:0; font-weight:700;">Gravity: <?php echo esc_html($w['gravity']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Settings Page -->
            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Profile section -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Student Profile Settings</h3>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; width: 100%;">
                            <div>
                                <span class="cnm-label-small">Full Name</span>
                                <input class="cnm-input" type="text" value="<?php echo esc_attr($dto->userName); ?>" style="margin-top: 6px;">
                            </div>
                            <div>
                                <span class="cnm-label-small">Target Exam Syllabus</span>
                                <input class="cnm-input" type="text" readonly value="<?php echo esc_attr(get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: '—'); ?>" style="margin-top: 6px; background: rgba(0,0,0,0.1); cursor:not-allowed;">
                            </div>
                        </div>
                    </div>

                    <!-- Preferences Section -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Daily digest updates</h4>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Email progress digests</span>
                            <input type="checkbox" checked style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Sponsor updates alerts</span>
                            <input type="checkbox" checked style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                        </div>
                    </div>

                    <!-- Notification settings -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Notification Toggles</h4>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Weakness radar sweeps alerts</span>
                            <input type="checkbox" checked style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Missions reminder pings</span>
                            <input type="checkbox" style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                        </div>
                    </div>

                </div>
            </div>
        </main>
    </div>
</div>
