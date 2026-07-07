<?php
/**
 * Template: Test Attempts History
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
            <a href="<?php echo esc_url(site_url('/dashboard')); ?>" class="cnm-nav-link" data-target="dashboard">
                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="9" rx="1"></rect><rect x="14" y="3" width="7" height="5" rx="1"></rect><rect x="14" y="12" width="7" height="9" rx="1"></rect><rect x="3" y="16" width="7" height="5" rx="1"></rect></svg>
                <span class="cnm-nav-label">Dashboard</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#rise-score')); ?>" class="cnm-nav-link" data-target="rise-score">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m9 12 2 2 4-4"></path></svg>
                <span class="cnm-nav-label">RISE Score</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#brain-dump')); ?>" class="cnm-nav-link" data-target="brain-dump">
                <svg viewBox="0 0 24 24"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
                <span class="cnm-nav-label">Brain Dump</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#daily-missions')); ?>" class="cnm-nav-link" data-target="daily-missions">
                <svg viewBox="0 0 24 24"><path d="m9 11-4 4 4 4m6-4H5m14-8v8"></path><circle cx="19" cy="5" r="2"></circle></svg>
                <span class="cnm-nav-label">Daily Missions</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#weakness-radar')); ?>" class="cnm-nav-link" data-target="weakness-radar">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="m16.2 7.8-2.9 5.6-5.6 2.9 2.9-5.6z"></path></svg>
                <span class="cnm-nav-label">Weakness Radar</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#rewire')); ?>" class="cnm-nav-link" data-target="rewire">
                <svg viewBox="0 0 24 24"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"></path><path d="M12 6v6l4 2"></path></svg>
                <span class="cnm-nav-label">REWIRE</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#rise')); ?>" class="cnm-nav-link" data-target="rise">
                <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"></path></svg>
                <span class="cnm-nav-label">RISE Tracker</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#rise-card')); ?>" class="cnm-nav-link" data-target="rise-card">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span class="cnm-nav-label">RISE Card</span>
            </a>
            <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-nav-link active" data-target="test-history">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span class="cnm-nav-label">Test History</span>
            </a>
            <a href="<?php echo esc_url(site_url('/tests/add?mode=offline')); ?>" class="cnm-nav-link" data-target="add-test">
                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                <span class="cnm-nav-label">Log Offline Test</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#parent-dashboard')); ?>" class="cnm-nav-link" data-target="parent-dashboard">
                <svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                <span class="cnm-nav-label">Parent Dashboard</span>
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard#settings')); ?>" class="cnm-nav-link" data-target="settings">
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
                <span><?php echo $dto->isReadinessCalculated ? esc_html($dto->readinessScore) . '%' : esc_html($dto->readinessDisplayText); ?></span>
            </div>
            <div class="cnm-progress-bar">
                <div class="cnm-progress-fill" style="width: <?php echo $dto->isReadinessCalculated ? esc_attr($dto->readinessScore) : 0; ?>%;"></div>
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
            <h1 class="cnm-title-dashboard" id="pageTitle">Test Center</h1>

            <div class="cnm-container py-8 max-w-5xl mx-auto">
                <div class="mb-4">
                    <a href="<?php echo esc_url(site_url('/dashboard')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
                        ← Back to Dashboard
                    </a>
                </div>
                <!-- Header -->
                <div class="flex items-center justify-between mb-8" style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-secondary); margin-top: 4px;">Review past quiz attempts, academic scores, and study progression logs.</p>
                    </div>
                    <?php 
                    $authz = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
                    if ($authz->hasRole('student')) : 
                    ?>
                        <div style="display: flex; gap: 12px;">
                            <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-btn cnm-btn-primary">
                                + Log Attempt
                            </a>
                            <a href="<?php echo esc_url(site_url('/tests/add?mode=offline')); ?>" class="cnm-btn" style="background-color: var(--primary-purple); border-color: var(--primary-purple); color: #fff;">
                                + Log Offline Test
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Analytical summary stats cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-8" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 32px; width: 100%;">
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 4px;">Total Tests</span>
                        <span class="cnm-stat-number cnm-gold-purple-gradient" style="margin-bottom: 0;"><?php echo esc_html($summary->totalTestsTaken); ?></span>
                    </div>
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 4px;">Average Score</span>
                        <span class="cnm-stat-number" style="color: var(--primary-gold); margin-bottom: 0;"><?php echo esc_html(round($summary->averagePercentage, 1)); ?>%</span>
                    </div>
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 4px;">Total Correct</span>
                        <span class="cnm-stat-number" style="color: var(--primary-emerald); margin-bottom: 0;"><?php echo esc_html($summary->totalCorrectQuestions); ?></span>
                    </div>
                    <div class="cnm-card cnm-glass-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 4px;">Practice Time</span>
                        <span class="cnm-stat-number" style="color: #fff; margin-bottom: 0;"><?php echo esc_html(round($summary->totalTimeSeconds / 60)); ?> <span style="font-size: 14px; color: var(--text-muted); font-weight: normal;">min</span></span>
                    </div>
                </div>

                <!-- Attempts History List -->
                <div class="cnm-card cnm-glass-card" style="width: 100%; padding: 0; overflow: hidden;">
                    <div class="px-6 py-4 border-b border-slate-800 flex justify-between items-center" style="display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid var(--border-color);">
                        <h2 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0; font-size: 16px;">Attempts Logs</h2>
                        <span class="cnm-label-small" style="color: var(--text-muted); text-transform: none; letter-spacing: 0;">Sorted by Date (Recent First)</span>
                    </div>

                    <?php if (empty($history)) : ?>
                        <div class="p-8 text-center text-gray-500" style="padding: 48px; text-align: center; color: var(--text-muted);">
                            <span style="font-size: 32px; display: block; margin-bottom: 8px;">📊</span>
                            No quiz scores have been recorded yet.
                        </div>
                    <?php else : ?>
                        <div style="overflow-x: auto; width: 100%;">
                            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                                <thead style="background: rgba(0,0,0,0.3); border-bottom: 1px solid var(--border-color);">
                                    <tr>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Attempt Date</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Test Details</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Performance Breakdown</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px;">Score</th>
                                        <th style="padding: 14px 20px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; font-size: 10px; letter-spacing: 1px; text-align: right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $row) : ?>
                                        <tr style="border-bottom: 1px solid var(--border-color); background: rgba(255,255,255,0.005); transition: background 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.02)'" onmouseout="this.style.background='rgba(255,255,255,0.005)'">
                                            <td style="padding: 16px 20px; font-weight: 600; color: #fff;">
                                                <?php echo esc_html($row->attemptDate); ?>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <span style="color: #fff; font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html($row->testName); ?></span>
                                                <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 4px;">
                                                    <?php echo esc_html($row->testType); ?> • <?php echo esc_html($row->examType); ?> • <?php echo esc_html($row->testSource); ?>
                                                </span>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <span style="font-size: 12px; color: var(--text-secondary); display: block;">
                                                    Sub-topic: <strong style="color: #fff; font-weight: 600;"><?php echo esc_html($row->subTopicName); ?></strong>
                                                </span>
                                                <div style="display: flex; gap: 10px; margin-top: 6px; font-size: 11px;">
                                                    <span style="color: var(--primary-emerald); font-weight: 600;">Correct: <?php echo esc_html($row->correctCount); ?></span>
                                                    <span style="color: var(--color-danger); font-weight: 600;">Incorrect: <?php echo esc_html($row->incorrectCount); ?></span>
                                                    <span style="color: var(--text-muted);">Unattempted: <?php echo esc_html($row->unattemptedCount); ?></span>
                                                </div>
                                            </td>
                                            <td style="padding: 16px 20px;">
                                                <span style="color: #fff; font-weight: 700; display: block; font-size: 14px;"><?php echo esc_html($row->scoreObtained); ?> / <?php echo esc_html($row->totalScore); ?></span>
                                                <span style="font-size: 12px; font-weight: 600; color: var(--primary-gold); display: block; margin-top: 2px;"><?php echo esc_html($row->scorePercentage); ?>%</span>
                                            </td>
                                            <td style="padding: 16px 20px; text-align: right;">
                                                <a href="<?php echo esc_url(site_url('/tests/' . $row->scoreId)); ?>" class="cnm-btn" style="height: 28px; padding: 0 12px; font-size: 11px; background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); border-radius: 4px; display: inline-flex; align-items: center; text-decoration: none;">
                                                    View Scorecard
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>
