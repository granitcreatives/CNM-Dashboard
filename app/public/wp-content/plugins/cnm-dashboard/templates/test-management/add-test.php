<?php
/**
 * Template: Log Test Attempt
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
            <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-nav-link" data-target="test-history">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span class="cnm-nav-label">Test History</span>
            </a>
            <a href="<?php echo esc_url(site_url('/tests/add?mode=offline')); ?>" class="cnm-nav-link active" data-target="add-test">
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
            <h1 class="cnm-title-dashboard" id="pageTitle">Log Test Attempt</h1>

            <div class="cnm-container py-8 max-w-2xl mx-auto">
                <div class="mb-4">
                    <a href="<?php echo esc_url(site_url('/dashboard')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
                        ← Back to Dashboard
                    </a>
                </div>
                <!-- Header -->
                <div class="flex items-center justify-between mb-8" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
                    <div>
                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-secondary); margin-top: 4px;">Record score details and question metrics for analysis.</p>
                    </div>
                    <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-btn" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); text-decoration: none; font-size: 12px; display: inline-flex; align-items: center; height: 36px; padding: 0 16px; border-radius: var(--button-radius);">
                        ← View History
                    </a>
                </div>

                <!-- Status Alert Card -->
                <div id="add-test-alert" class="hidden mb-6 p-4 rounded-lg border text-sm" style="display: none; padding: 14px; border-radius: var(--card-radius); margin-bottom: 20px; font-size: 13px;"></div>

                <!-- Switch Navigation Tabs -->
                <div style="display: flex; border-bottom: 1px solid var(--border-color); margin-bottom: 24px; gap: 16px;">
                    <button id="btn-tab-system" class="active-tab" style="background: none; border: none; font-weight: 700; font-size: 14px; padding-bottom: 12px; color: var(--primary-gold); cursor: pointer; border-bottom: 2px solid var(--primary-gold); font-family: inherit;">
                        System Test Attempt
                    </button>
                    <button id="btn-tab-offline" style="background: none; border: none; font-weight: 600; font-size: 14px; padding-bottom: 12px; color: var(--text-muted); cursor: pointer; border-bottom: 2px solid transparent; font-family: inherit;">
                        Custom Offline Test
                    </button>
                </div>

                <!-- 1. System Quiz Form Card -->
                <div id="container-system" class="cnm-card cnm-glass-card" style="margin-bottom: 32px; width: 100%;">
                    <form id="add-test-attempt-form" class="space-y-6" style="display: flex; flex-direction: column; gap: 20px;">
                        <!-- Test Template selection -->
                        <div>
                            <label for="add_test_definition" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Select Assessment</label>
                            <select id="add_test_definition" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);" required>
                                <option value="">-- Choose Quiz --</option>
                                <?php foreach ($test_definitions as $def) : ?>
                                    <option value="<?php echo esc_attr($def->test_id); ?>" 
                                            data-questions="<?php echo esc_attr($def->total_questions); ?>" 
                                            data-score="<?php echo esc_attr($def->total_score); ?>">
                                        <?php echo esc_html($def->test_name); ?> (Q: <?php echo esc_html($def->total_questions); ?>, Max Score: <?php echo esc_html($def->total_score); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Quantitative Counters Row -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px;">
                            <div>
                                <label for="add_test_correct_count" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--primary-emerald);">Correct Questions</label>
                                <input type="number" id="add_test_correct_count" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0" required>
                            </div>
                            <div>
                                <label for="add_test_incorrect_count" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--color-danger);">Incorrect Questions</label>
                                <input type="number" id="add_test_incorrect_count" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0" required>
                            </div>
                            <div>
                                <label for="add_test_unattempted_count" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--text-muted);">Unattempted</label>
                                <input type="number" id="add_test_unattempted_count" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0" required>
                            </div>
                        </div>

                        <!-- Score & Time Details -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 16px;">
                            <div style="grid-column: span 2;">
                                <label for="add_test_score_obtained" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Score Obtained</label>
                                <input type="number" step="0.01" id="add_test_score_obtained" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0.00" required>
                            </div>
                            <div>
                                <label for="add_test_time_taken" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Time Taken (min)</label>
                                <input type="number" id="add_test_time_taken" min="1" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="Duration" required>
                            </div>
                        </div>

                        <!-- Test Source Selection -->
                        <div>
                            <label for="add_test_source" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Test Source</label>
                            <select id="add_test_source" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);">
                                <option value="Self Practice Test">Self Practice Test</option>
                                <option value="Coaching Test">Coaching Test</option>
                                <option value="School Test">School Test</option>
                                <option value="Mock Test">Mock Test</option>
                                <option value="PYQ Test">PYQ Test</option>
                                <option value="Custom">Custom / Other</option>
                            </select>
                        </div>

                        <!-- Attempt Date -->
                        <div>
                            <label for="add_test_attempt_date" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Attempt Date</label>
                            <input type="date" id="add_test_attempt_date" value="<?php echo esc_attr(date('Y-m-d')); ?>" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);" required>
                        </div>

                        <!-- Validation Info Widget -->
                        <div class="p-3 bg-slate-950 rounded-lg border border-slate-800 flex justify-between text-xs text-gray-500" style="display: flex; justify-content: space-between; padding: 12px; border: 1px solid var(--border-color); background: rgba(0,0,0,0.3); border-radius: 8px; font-size: 11px;">
                            <span>Selected Questions Target: <strong id="val-q-target" style="color: #fff;">0</strong></span>
                            <span>Active Sum: <strong id="val-q-sum" style="color: #fff;">0</strong></span>
                        </div>

                        <!-- Submit Action -->
                        <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; padding: 14px; font-size: 14px;">
                            Save Attempt Records
                        </button>
                    </form>
                </div>

                <!-- 2. Custom Offline Test Form Card -->
                <div id="container-offline" class="cnm-card cnm-glass-card" style="display: none; margin-bottom: 32px; width: 100%;">
                    <form id="add-offline-test-form" class="space-y-6" style="display: flex; flex-direction: column; gap: 20px;">
                        <!-- Test Name -->
                        <div>
                            <label for="offline_test_name" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Test Name</label>
                            <input type="text" id="offline_test_name" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);" placeholder="e.g. Weekly Phase Test - Mechanics" required>
                        </div>

                        <!-- Attempt Date & Stream -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px;">
                            <div>
                                <label for="offline_test_date" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Test Date</label>
                                <input type="date" id="offline_test_date" value="<?php echo esc_attr(date('Y-m-d')); ?>" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);" required>
                            </div>
                            <div>
                                <label for="offline_subject_stream" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Subject Stream</label>
                                <select id="offline_subject_stream" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);">
                                    <option value="JEE">JEE (Math Stream)</option>
                                    <option value="NEET">NEET (Biology Stream)</option>
                                </select>
                            </div>
                        </div>

                        <!-- Test Type -->
                        <div>
                            <label for="offline_test_type" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Test Type</label>
                            <select id="offline_test_type" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);">
                                <option value="Chapter Test">Chapter Test</option>
                                <option value="Part Test">Part Test</option>
                                <option value="Full Syllabus Test">Full Syllabus Test</option>
                            </select>
                        </div>

                        <!-- Subject-Specific Marks Fields -->
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 16px; background: rgba(0,0,0,0.25); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color);">
                            <div>
                                <label for="offline_physics_marks" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Physics Marks</label>
                                <input type="number" step="0.01" id="offline_physics_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0.00" required>
                            </div>
                            <div>
                                <label for="offline_chemistry_marks" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Chemistry Marks</label>
                                <input type="number" step="0.01" id="offline_chemistry_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0.00" required>
                            </div>
                            <div id="field-math-bio-wrapper">
                                <label for="offline_math_bio_marks" id="lbl-math-bio" class="cnm-label-small" style="display: block; margin-bottom: 6px;">Mathematics Marks</label>
                                <input type="number" step="0.01" id="offline_math_bio_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius);" placeholder="0.00" required>
                            </div>
                        </div>

                        <!-- Maximum Marks -->
                        <div>
                            <label for="offline_max_marks" class="cnm-label-small" style="display: block; margin-bottom: 8px;">Maximum Marks</label>
                            <input type="number" step="0.01" id="offline_max_marks" min="1" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius);" placeholder="e.g. 300" required>
                        </div>

                        <!-- Incorrect Sub-topics Checklist -->
                        <div>
                            <label class="cnm-label-small" style="display: block; margin-bottom: 8px;">Flag Incorrect Sub-topics (Gaps)</label>
                            <div style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: var(--input-radius); padding: 16px; max-height: 200px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px;">
                                <?php if (empty($sub_topics)) : ?>
                                    <p style="font-size: 12px; color: var(--text-muted); margin: 0;">No sub-topics found in database.</p>
                                <?php else : ?>
                                    <?php foreach ($sub_topics as $subTopic) : ?>
                                        <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--text-secondary); cursor: pointer;" class="hover:text-white">
                                            <input type="checkbox" name="offline_sub_topics[]" value="<?php echo esc_attr($subTopic->sub_topic_id); ?>" style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                                            <span><?php echo esc_html($subTopic->sub_topic_name); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                            <p style="font-size: 11px; color: var(--text-muted); margin-top: 6px;">Select any sub-topics where you committed errors to update your Weakness Radar diagnostic map.</p>
                        </div>

                        <!-- Submit Action -->
                        <button type="submit" class="cnm-btn cnm-btn-primary" style="width: 100%; padding: 14px; font-size: 14px; color: #000;">
                            Save Offline Test Entry
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const btnTabSystem = document.getElementById('btn-tab-system');
    const btnTabOffline = document.getElementById('btn-tab-offline');
    const containerSystem = document.getElementById('container-system');
    const containerOffline = document.getElementById('container-offline');

    const selectStream = document.getElementById('offline_subject_stream');
    const lblMathBio = document.getElementById('lbl-math-bio');

    // 1. Dual form toggling logic
    function activateTab(tab) {
        if (tab === 'offline') {
            btnTabSystem.style.color = 'var(--text-muted)';
            btnTabSystem.style.borderBottom = '2px solid transparent';
            btnTabSystem.style.fontWeight = '600';

            btnTabOffline.style.color = 'var(--primary-gold)';
            btnTabOffline.style.borderBottom = '2px solid var(--primary-gold)';
            btnTabOffline.style.fontWeight = '700';

            containerSystem.style.display = 'none';
            containerOffline.style.display = 'block';
        } else {
            btnTabSystem.style.color = 'var(--primary-gold)';
            btnTabSystem.style.borderBottom = '2px solid var(--primary-gold)';
            btnTabSystem.style.fontWeight = '700';

            btnTabOffline.style.color = 'var(--text-muted)';
            btnTabOffline.style.borderBottom = '2px solid transparent';
            btnTabOffline.style.fontWeight = '600';

            containerSystem.style.display = 'block';
            containerOffline.style.display = 'none';
        }
    }

    btnTabSystem.addEventListener('click', () => activateTab('system'));
    btnTabOffline.addEventListener('click', () => activateTab('offline'));

    // Check query parameter mode
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('mode') === 'offline') {
        activateTab('offline');
    }

    // Dynamic stream label update
    selectStream.addEventListener('change', function() {
        if (selectStream.value === 'NEET') {
            lblMathBio.textContent = 'Biology Marks';
        } else {
            lblMathBio.textContent = 'Mathematics Marks';
        }
    });


    // 2. Predefined quiz submit logic
    const formSystem = document.getElementById('add-test-attempt-form');
    const select = document.getElementById('add_test_definition');
    const correctInput = document.getElementById('add_test_correct_count');
    const incorrectInput = document.getElementById('add_test_incorrect_count');
    const unattemptedInput = document.getElementById('add_test_unattempted_count');
    const scoreInput = document.getElementById('add_test_score_obtained');
    const timeInput = document.getElementById('add_test_time_taken');
    const dateInput = document.getElementById('add_test_attempt_date');
    const sourceInput = document.getElementById('add_test_source');
    const alertDiv = document.getElementById('add-test-alert');
    const targetEl = document.getElementById('val-q-target');
    const sumEl = document.getElementById('val-q-sum');

    select.addEventListener('change', function() {
        const option = select.selectedOptions[0];
        if (option && option.value) {
            targetEl.textContent = option.getAttribute('data-questions');
        } else {
            targetEl.textContent = '0';
        }
        validateSums();
    });

    function validateSums() {
        const c = parseInt(correctInput.value) || 0;
        const i = parseInt(incorrectInput.value) || 0;
        const u = parseInt(unattemptedInput.value) || 0;
        const sum = c + i + u;
        sumEl.textContent = sum;

        const option = select.selectedOptions[0];
        if (option && option.value) {
            const target = parseInt(option.getAttribute('data-questions')) || 0;
            if (sum !== target) {
                sumEl.className = 'text-red-500 font-bold';
            } else {
                sumEl.className = 'text-green-500 font-bold';
            }
        }
    }

    [correctInput, incorrectInput, unattemptedInput].forEach(el => {
        el.addEventListener('input', validateSums);
    });

    formSystem.addEventListener('submit', function(e) {
        e.preventDefault();

        const correctVal = correctInput.value.trim();
        const incorrectVal = incorrectInput.value.trim();
        const unattemptedVal = unattemptedInput.value.trim();
        const scoreVal = scoreInput.value.trim();

        if (correctVal === '' || incorrectVal === '' || unattemptedVal === '' || scoreVal === '') {
            showAlert('All question counts and obtained score fields are required and cannot be blank.', 'red');
            return;
        }

        const testId = select.value;
        const correct = parseInt(correctInput.value) || 0;
        const incorrect = parseInt(incorrectInput.value) || 0;
        const unattempted = parseInt(unattemptedInput.value) || 0;
        const score = parseFloat(scoreInput.value) || 0;
        const duration = parseInt(timeInput.value) || 0;
        const attemptDate = dateInput.value;
        const source = sourceInput.value;

        if (!testId) {
            showAlert('Please select a system assessment template.', 'red');
            return;
        }

        if (correct === 0 && incorrect === 0 && unattempted === 0) {
            showAlert('Accidental submission: All question counts (correct, incorrect, unattempted) cannot be zero.', 'red');
            return;
        }

        if (score < 0) {
            showAlert('Obtained marks cannot be negative.', 'red');
            return;
        }

        if (score === 0) {
            showAlert('Obtained score cannot be zero.', 'red');
            return;
        }

        const option = select.selectedOptions[0];
        const targetQ = parseInt(option.getAttribute('data-questions')) || 0;
        if ((correct + incorrect + unattempted) !== targetQ) {
            showAlert(`Questions breakdown sum must equal exactly the assessment questions target (${targetQ}).`, 'red');
            return;
        }

        const maxScore = parseFloat(option.getAttribute('data-score')) || 100;
        if (maxScore <= 0) {
            showAlert('Maximum marks must be greater than zero.', 'red');
            return;
        }

        if (score > maxScore) {
            showAlert(`Score obtained cannot exceed maximum assessment score (${maxScore}).`, 'red');
            return;
        }

        const payload = {
            test_id: parseInt(testId),
            correct_count: correct,
            incorrect_count: incorrect,
            unattempted_count: unattempted,
            score_obtained: score,
            time_taken_seconds: duration * 60,
            attempt_date: attemptDate,
            test_source: source,
            student_id: <?php echo (int) $student_id; ?>
        };

        const nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        showAlert('Submitting attempt score card details...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json().then(data => {
            if (!response.ok) throw new Error(data.error || 'Server error occurred.');
            return data;
        }))
        .then(data => {
            showAlert('Assessment attempt registered successfully! Redirecting...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/history';
            }, 1500);
        })
        .catch(err => showAlert(err.message, 'red'));
    });


    // 3. Custom offline test submit logic
    const formOffline = document.getElementById('add-offline-test-form');
    formOffline.addEventListener('submit', function(e) {
        e.preventDefault();

        const name = document.getElementById('offline_test_name').value.trim();
        const dateVal = document.getElementById('offline_test_date').value;
        const stream = selectStream.value;
        const testType = document.getElementById('offline_test_type').value;

        const pVal = document.getElementById('offline_physics_marks').value.trim();
        const cVal = document.getElementById('offline_chemistry_marks').value.trim();
        const mbVal = document.getElementById('offline_math_bio_marks').value.trim();
        const maxVal = document.getElementById('offline_max_marks').value.trim();

        if (name === '' || pVal === '' || cVal === '' || mbVal === '' || maxVal === '') {
            showAlert('All manual test details and obtained/maximum score fields are required and cannot be blank.', 'red');
            return;
        }

        const pMarks = parseFloat(pVal) || 0;
        const cMarks = parseFloat(cVal) || 0;
        const mbMarks = parseFloat(mbVal) || 0;
        const maxMarks = parseFloat(maxVal) || 0;

        if (maxMarks <= 0) {
            showAlert('Maximum marks must be greater than zero.', 'red');
            return;
        }

        if (pMarks < 0 || cMarks < 0 || mbMarks < 0) {
            showAlert('Marks obtained cannot be negative.', 'red');
            return;
        }

        if (pMarks === 0 && cMarks === 0 && mbMarks === 0) {
            showAlert('Accidental submission: All subject marks obtained cannot be zero.', 'red');
            return;
        }

        const sumMarks = pMarks + cMarks + mbMarks;
        if (sumMarks > maxMarks) {
            showAlert(`Sum of subject scores (${sumMarks}) cannot exceed maximum test marks (${maxMarks}).`, 'red');
            return;
        }

        // Gather checked sub-topics checklist values
        const checkedBoxes = document.querySelectorAll('input[name="offline_sub_topics[]"]:checked');
        const subTopicIds = Array.from(checkedBoxes).map(cb => parseInt(cb.value));

        const payload = {
            test_name: name,
            attempt_date: dateVal,
            subject_stream: stream,
            test_type: testType,
            physics_marks: pMarks,
            chemistry_marks: cMarks,
            math_bio_marks: mbMarks,
            max_marks: maxMarks,
            incorrect_sub_topics: subTopicIds,
            student_id: <?php echo (int) $student_id; ?>
        };

        const nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        showAlert('Saving offline test score details...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json().then(data => {
            if (!response.ok) throw new Error(data.error || 'Server error saving offline test.');
            return data;
        }))
        .then(data => {
            showAlert('Offline attempt successfully saved! Redirecting back to Test Center...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/history';
            }, 1500);
        })
        .catch(err => showAlert(err.message, 'red'));
    });

    function showAlert(msg, color) {
        alertDiv.classList.remove('hidden', 'bg-red-950', 'border-red-800', 'text-red-400', 'bg-green-950', 'border-green-800', 'text-green-400', 'bg-indigo-950', 'border-indigo-800', 'text-indigo-400');
        
        // Remove style hide
        alertDiv.style.display = 'block';

        if (color === 'red') {
            alertDiv.style.backgroundColor = 'var(--color-danger-transparent)';
            alertDiv.style.borderColor = 'var(--color-danger)';
            alertDiv.style.color = '#ff4d4f';
        } else if (color === 'green') {
            alertDiv.style.backgroundColor = 'rgba(16, 185, 129, 0.15)';
            alertDiv.style.borderColor = 'var(--primary-emerald)';
            alertDiv.style.color = 'var(--primary-emerald)';
        } else {
            alertDiv.style.backgroundColor = 'rgba(139, 92, 246, 0.15)';
            alertDiv.style.borderColor = 'var(--primary-purple)';
            alertDiv.style.color = '#c084fc';
        }

        alertDiv.textContent = msg;
    }
});
</script>
