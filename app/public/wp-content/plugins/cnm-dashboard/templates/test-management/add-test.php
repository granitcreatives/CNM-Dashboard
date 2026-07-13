<?php
/**
 * Template: Log Test Result
 */
?>
<div class="cnm-app-wrapper">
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
            <a href="<?php echo esc_url(site_url('/dashboard#rise-card')); ?>" class="cnm-nav-link" data-target="rise-card">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"></rect><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                <span class="cnm-nav-label">RISE Card</span>
            </a>
            <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-nav-link" data-target="test-history">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span class="cnm-nav-label">Test History</span>
            </a>
            <a href="<?php echo esc_url(site_url('/tests/add')); ?>" class="cnm-nav-link active" data-target="add-test">
                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="12" y1="18" x2="12" y2="12"></line><line x1="9" y1="15" x2="15" y2="15"></line></svg>
                <span class="cnm-nav-label">Log Test Result</span>
            </a>
            <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-nav-link" data-target="refocus">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                <span class="cnm-nav-label">REFOCUS</span>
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
            <h1 class="cnm-title-dashboard" id="pageTitle" style="margin-bottom: 24px;">Log Test Result</h1>

            <div class="cnm-container py-8 max-w-2xl mx-auto" style="padding: 16px;">
                <div class="mb-6" style="margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center;">
                    <a href="<?php echo esc_url(site_url('/dashboard')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
                        ← Back to Dashboard
                    </a>
                    <a href="<?php echo esc_url(site_url('/tests/history')); ?>" class="cnm-btn" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); text-decoration: none; font-size: 12px; display: inline-flex; align-items: center; height: 36px; padding: 0 16px; border-radius: var(--button-radius); font-weight: 700; transition: all 0.2s;" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='rgba(255,255,255,0.05)'">
                        ← View History
                    </a>
                </div>

                <!-- Status Alert Card -->
                <div id="add-test-alert" class="hidden mb-6 p-4 rounded-lg border text-sm" style="display: none; padding: 14px; border-radius: var(--card-radius); margin-bottom: 20px; font-size: 13px;"></div>

                <!-- Unified Log Test Result Card -->
                <div class="cnm-card cnm-glass-card" style="margin-bottom: 32px; width: 100%; padding: 32px;">
                    <form id="add-offline-test-form" class="space-y-6" style="display: flex; flex-direction: column; gap: 28px;">
                        
                        <!-- SECTION 1: Test Information -->
                        <div class="cnm-form-section" style="border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 24px;">
                            <h3 style="font-size: 14px; font-weight: 800; color: var(--primary-gold); text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                                <span style="display: inline-block; width: 6px; height: 6px; background: var(--primary-gold); border-radius: 50%;"></span>
                                1. Test Information
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 20px;">
                                <div>
                                    <label for="offline_test_name" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Test Name</label>
                                    <input type="text" id="offline_test_name" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="e.g. Minor Test 04" required>
                                </div>
                                <div>
                                    <label for="offline_test_date" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Attempt Date</label>
                                    <input type="date" id="offline_test_date" value="<?php echo esc_attr(date('Y-m-d')); ?>" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" required>
                                </div>
                                <div>
                                    <label for="test_source" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Test Source</label>
                                    <select id="test_source" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;">
                                        <option value="Allen">Allen</option>
                                        <option value="Aakash">Aakash</option>
                                        <option value="PW">PW (PhysicsWallah)</option>
                                        <option value="School">School</option>
                                        <option value="Self Practice">Self Practice</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 2: Test Scope & Details -->
                        <div class="cnm-form-section" style="border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 24px;">
                            <h3 style="font-size: 14px; font-weight: 800; color: var(--primary-gold); text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                                <span style="display: inline-block; width: 6px; height: 6px; background: var(--primary-gold); border-radius: 50%;"></span>
                                2. Test Scope & Selection
                            </h3>
                            <div style="display: flex; flex-direction: column; gap: 20px;">
                                <div>
                                    <label for="test_scope" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Test Scope</label>
                                    <select id="test_scope" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" required>
                                        <option value="full_syllabus">Full Syllabus Test</option>
                                        <option value="subject_test">Subject Test</option>
                                        <option value="chapter_test">Chapter Test</option>
                                    </select>
                                </div>

                                <!-- Subject Stream (Only for Full Syllabus) -->
                                <div id="wrapper-subject-stream">
                                    <label for="offline_subject_stream" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Subject Stream</label>
                                    <select id="offline_subject_stream" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;">
                                        <option value="JEE">JEE (Physics, Chemistry, Maths)</option>
                                        <option value="NEET">NEET (Physics, Chemistry, Biology)</option>
                                    </select>
                                </div>

                                <!-- Academic Dropdowns (Conditional) -->
                                <div id="wrapper-subject-select" style="display:none;">
                                    <label for="subject_id" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Subject</label>
                                    <select id="subject_id" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;">
                                        <option value="">-- Select Subject --</option>
                                        <?php foreach ($subjects as $subj) : ?>
                                            <option value="<?php echo esc_attr($subj->subject_id); ?>"><?php echo esc_html($subj->subject_name); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div id="wrapper-topic-select" style="display:none;">
                                    <label for="topic_id" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Topic</label>
                                    <select id="topic_id" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;">
                                        <option value="">-- Select Topic --</option>
                                    </select>
                                </div>

                                <div id="wrapper-subtopic-select" style="display:none;">
                                    <label for="sub_topic_id" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Sub-topic / Chapter</label>
                                    <select id="sub_topic_id" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;">
                                        <option value="">-- Select Sub-topic --</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: Marks Entry -->
                        <div class="cnm-form-section" style="border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 24px;">
                            <h3 style="font-size: 14px; font-weight: 800; color: var(--primary-gold); text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 20px 0; display: flex; align-items: center; gap: 8px;">
                                <span style="display: inline-block; width: 6px; height: 6px; background: var(--primary-gold); border-radius: 50%;"></span>
                                3. Marks Entry
                            </h3>
                            <div style="display: flex; flex-direction: column; gap: 20px;">
                                <!-- Subject-Specific Marks (Only for Full Syllabus) -->
                                <div id="wrapper-marks-grid" class="grid grid-cols-1 md:grid-cols-3 gap-4" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 16px; background: rgba(0,0,0,0.2); padding: 20px; border-radius: 8px; border: 1px solid var(--border-color);">
                                    <div>
                                        <label for="offline_physics_marks" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--text-secondary);">Physics Marks</label>
                                        <input type="number" step="0.01" id="offline_physics_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="0.00" required>
                                    </div>
                                    <div>
                                        <label for="offline_chemistry_marks" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--text-secondary);">Chemistry Marks</label>
                                        <input type="number" step="0.01" id="offline_chemistry_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="0.00" required>
                                    </div>
                                    <div id="field-math-bio-wrapper">
                                        <label for="offline_math_bio_marks" id="lbl-math-bio" class="cnm-label-small" style="display: block; margin-bottom: 6px; color: var(--text-secondary);">Mathematics Marks</label>
                                        <input type="number" step="0.01" id="offline_math_bio_marks" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 10px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="0.00" required>
                                    </div>
                                </div>

                                <!-- Generic Score Obtained (For Subject/Chapter Test) -->
                                <div id="wrapper-score-obtained" style="display:none;">
                                    <label for="offline_score_obtained" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Score Obtained</label>
                                    <input type="number" step="0.01" id="offline_score_obtained" min="0" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="e.g. 84">
                                </div>

                                <!-- Maximum Marks -->
                                <div>
                                    <label for="offline_max_marks" class="cnm-label-small" style="display: block; margin-bottom: 8px; color: var(--text-secondary);">Maximum Score</label>
                                    <input type="number" step="0.01" id="offline_max_marks" min="1" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; padding: 12px; border-radius: var(--input-radius); outline: none; transition: border-color 0.2s;" placeholder="e.g. 300" required>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 4: Knowledge Gaps -->
                        <div id="wrapper-weakness-selection" class="cnm-form-section" style="border-bottom: 1px solid rgba(255,255,255,0.06); padding-bottom: 24px;">
                            <h3 style="font-size: 14px; font-weight: 800; color: #fb7185; text-transform: uppercase; letter-spacing: 0.5px; margin: 0 0 8px 0; display: flex; align-items: center; gap: 8px;">
                                <span style="display: inline-block; width: 6px; height: 6px; background: #fb7185; border-radius: 50%;"></span>
                                4. Where Did You Lose Marks?
                            </h3>
                            <p style="font-size: 12px; color: var(--text-muted); margin-bottom: 16px; line-height: 1.5;">
                                Select the chapters or concepts where you made mistakes in this test. These concepts will be added to your Weakness Radar for revision tracking.
                            </p>
                            <div id="weakness-checkbox-container" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: var(--input-radius); padding: 20px; max-height: 240px; overflow-y: auto; display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 12px;">
                                <!-- Populated dynamically by JS -->
                            </div>
                        </div>

                        <!-- Submit Action -->
                        <button type="submit" id="btn-submit-test" class="cnm-btn cnm-btn-primary" style="width: 100%; padding: 14px; font-size: 14px; color: #000; font-weight: 800; border-radius: 8px; text-transform: uppercase; letter-spacing: 0.5px; transition: all 0.2s; cursor: pointer; border: none; background: var(--primary-gold);">
                            Save Test Result
                        </button>
                    </form>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const allTopics = <?php echo json_encode($topics); ?>;
    const allSubTopics = <?php echo json_encode($sub_topics); ?>;

    const scopeSelect = document.getElementById('test_scope');
    const streamSelect = document.getElementById('offline_subject_stream');
    const lblMathBio = document.getElementById('lbl-math-bio');

    const streamWrapper = document.getElementById('wrapper-subject-stream');
    const subjectWrapper = document.getElementById('wrapper-subject-select');
    const topicWrapper = document.getElementById('wrapper-topic-select');
    const subTopicWrapper = document.getElementById('wrapper-subtopic-select');
    const marksGrid = document.getElementById('wrapper-marks-grid');
    const scoreObtainedWrapper = document.getElementById('wrapper-score-obtained');
    const weaknessWrapper = document.getElementById('wrapper-weakness-selection');
    const checkboxContainer = document.getElementById('weakness-checkbox-container');

    const subjectSelect = document.getElementById('subject_id');
    const topicSelect = document.getElementById('topic_id');
    const subTopicSelect = document.getElementById('sub_topic_id');

    const physicsInput = document.getElementById('offline_physics_marks');
    const chemistryInput = document.getElementById('offline_chemistry_marks');
    const mathBioInput = document.getElementById('offline_math_bio_marks');
    const scoreObtainedInput = document.getElementById('offline_score_obtained');
    const maxMarksInput = document.getElementById('offline_max_marks');

    const alertDiv = document.getElementById('add-test-alert');
    const formOffline = document.getElementById('add-offline-test-form');
    const btnSubmit = document.getElementById('btn-submit-test');

    let isSubmitting = false;

    // Populates checkboxes dynamically based on selected scope and subject
    function renderWeaknessCheckboxes() {
        const scope = scopeSelect.value;
        const selectedSubjectId = parseInt(subjectSelect.value) || 0;

        if (scope === 'chapter_test') {
            weaknessWrapper.style.display = 'none';
            return;
        }

        weaknessWrapper.style.display = 'block';
        checkboxContainer.innerHTML = '';

        let filtered = [];
        if (scope === 'full_syllabus') {
            filtered = allSubTopics;
        } else if (scope === 'subject_test') {
            if (selectedSubjectId > 0) {
                const topicIds = allTopics.filter(t => parseInt(t.subject_id) === selectedSubjectId).map(t => parseInt(t.topic_id));
                filtered = allSubTopics.filter(st => topicIds.includes(parseInt(st.topic_id)));
            }
        }

        if (filtered.length === 0) {
            checkboxContainer.innerHTML = '<p style="font-size: 12px; color: var(--text-muted); margin: 0; grid-column: 1 / -1; text-align: center;">Please select a subject above to filter syllabus concepts.</p>';
            return;
        }

        filtered.forEach(sub => {
            const label = document.createElement('label');
            label.style.display = 'flex';
            label.style.alignItems = 'center';
            label.style.gap = '10px';
            label.style.fontSize = '12px';
            label.style.color = 'var(--text-secondary)';
            label.style.cursor = 'pointer';
            label.style.padding = '10px 14px';
            label.style.background = 'rgba(255,255,255,0.02)';
            label.style.border = '1px solid rgba(255,255,255,0.06)';
            label.style.borderRadius = '8px';
            label.style.transition = 'all 0.15s ease';

            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'offline_sub_topics[]';
            checkbox.value = sub.sub_topic_id;
            checkbox.style.accentColor = 'var(--primary-gold)';
            checkbox.style.width = '16px';
            checkbox.style.height = '16px';
            checkbox.style.cursor = 'pointer';

            const span = document.createElement('span');
            span.textContent = sub.sub_topic_name;

            label.appendChild(checkbox);
            label.appendChild(span);
            checkboxContainer.appendChild(label);

            label.addEventListener('mouseenter', () => {
                if (!checkbox.checked) {
                    label.style.background = 'rgba(255,255,255,0.05)';
                    label.style.borderColor = 'rgba(255,255,255,0.12)';
                    label.style.color = '#fff';
                }
            });
            label.addEventListener('mouseleave', () => {
                if (!checkbox.checked) {
                    label.style.background = 'rgba(255,255,255,0.02)';
                    label.style.borderColor = 'rgba(255,255,255,0.06)';
                    label.style.color = 'var(--text-secondary)';
                }
            });
            checkbox.addEventListener('change', () => {
                if (checkbox.checked) {
                    label.style.background = 'rgba(245, 158, 11, 0.08)';
                    label.style.borderColor = 'rgba(245, 158, 11, 0.3)';
                    label.style.color = 'var(--primary-gold)';
                } else {
                    label.style.background = 'rgba(255,255,255,0.02)';
                    label.style.borderColor = 'rgba(255,255,255,0.06)';
                    label.style.color = 'var(--text-secondary)';
                }
            });
        });
    }

    // 1. Field Visibility Control
    function updateFormFields() {
        const scope = scopeSelect.value;

        // Hide all conditional wrappers
        streamWrapper.style.display = 'none';
        subjectWrapper.style.display = 'none';
        topicWrapper.style.display = 'none';
        subTopicWrapper.style.display = 'none';
        marksGrid.style.display = 'none';
        scoreObtainedWrapper.style.display = 'none';

        // Clear required states
        physicsInput.required = false;
        chemistryInput.required = false;
        mathBioInput.required = false;
        scoreObtainedInput.required = false;
        subjectSelect.required = false;
        topicSelect.required = false;
        subTopicSelect.required = false;

        if (scope === 'full_syllabus') {
            streamWrapper.style.display = 'block';
            marksGrid.style.display = 'grid';

            physicsInput.required = true;
            chemistryInput.required = true;
            mathBioInput.required = true;
        } else if (scope === 'subject_test') {
            subjectWrapper.style.display = 'block';
            scoreObtainedWrapper.style.display = 'block';

            subjectSelect.required = true;
            scoreObtainedInput.required = true;
        } else if (scope === 'chapter_test') {
            subjectWrapper.style.display = 'block';
            topicWrapper.style.display = 'block';
            subTopicWrapper.style.display = 'block';
            scoreObtainedWrapper.style.display = 'block';

            subjectSelect.required = true;
            topicSelect.required = true;
            subTopicSelect.required = true;
            scoreObtainedInput.required = true;
        }
        
        renderWeaknessCheckboxes();
    }

    scopeSelect.addEventListener('change', updateFormFields);
    subjectSelect.addEventListener('change', renderWeaknessCheckboxes);
    updateFormFields(); // Run initial state

    // 2. Stream Label toggle
    streamSelect.addEventListener('change', function() {
        if (streamSelect.value === 'NEET') {
            lblMathBio.textContent = 'Biology Marks';
        } else {
            lblMathBio.textContent = 'Mathematics Marks';
        }
    });

    // 3. Cascading Dropdowns logic
    subjectSelect.addEventListener('change', function() {
        const subjectId = parseInt(subjectSelect.value);
        
        // Reset topic
        topicSelect.innerHTML = '<option value="">-- Select Topic --</option>';
        subTopicSelect.innerHTML = '<option value="">-- Select Sub-topic --</option>';

        if (!subjectId) return;

        // Filter and append topics
        const topics = allTopics.filter(t => parseInt(t.subject_id) === subjectId);
        topics.forEach(t => {
            const opt = document.createElement('option');
            opt.value = t.topic_id;
            opt.textContent = t.topic_name;
            topicSelect.appendChild(opt);
        });
    });

    topicSelect.addEventListener('change', function() {
        const topicId = parseInt(topicSelect.value);
        
        // Reset subtopics
        subTopicSelect.innerHTML = '<option value="">-- Select Sub-topic --</option>';

        if (!topicId) return;

        // Filter and append subtopics
        const subTopics = allSubTopics.filter(s => parseInt(s.topic_id) === topicId);
        subTopics.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.sub_topic_id;
            opt.textContent = s.sub_topic_name;
            subTopicSelect.appendChild(opt);
        });
    });

    // 4. Form Submit handler
    formOffline.addEventListener('submit', function(e) {
        e.preventDefault();

        if (isSubmitting) return; // Prevent duplicate requests

        const scope = scopeSelect.value;
        const name = document.getElementById('offline_test_name').value.trim();
        const dateVal = document.getElementById('offline_test_date').value;
        const source = document.getElementById('test_source').value;
        const maxVal = maxMarksInput.value.trim();
        const maxMarks = parseFloat(maxVal) || 0;

        if (name === '' || maxVal === '') {
            showAlert('Test Name and Maximum Score are required.', 'red');
            return;
        }
        if (maxMarks <= 0) {
            showAlert('Maximum marks must be greater than zero.', 'red');
            return;
        }

        let pMarks = 0;
        let cMarks = 0;
        let mbMarks = 0;
        let scoreObtained = 0;
        let subjectId = 0;
        let topicId = 0;
        let subTopicId = 0;
        let stream = '';

        if (scope === 'full_syllabus') {
            const pVal = physicsInput.value.trim();
            const cVal = chemistryInput.value.trim();
            const mbVal = mathBioInput.value.trim();
            stream = streamSelect.value;

            if (pVal === '' || cVal === '' || mbVal === '') {
                showAlert('Please provide Physics, Chemistry, and Math/Bio marks.', 'red');
                return;
            }

            pMarks = parseFloat(pVal) || 0;
            cMarks = parseFloat(cVal) || 0;
            mbMarks = parseFloat(mbVal) || 0;
            scoreObtained = pMarks + cMarks + mbMarks;

            if (pMarks < 0 || cMarks < 0 || mbMarks < 0) {
                showAlert('Obtained marks cannot be negative.', 'red');
                return;
            }
            if (pMarks === 0 && cMarks === 0 && mbMarks === 0) {
                showAlert('Accidental submission: All subject marks cannot be zero.', 'red');
                return;
            }
        } else {
            const scoreVal = scoreObtainedInput.value.trim();
            if (scoreVal === '') {
                showAlert('Score obtained is required.', 'red');
                return;
            }
            scoreObtained = parseFloat(scoreVal) || 0;

            if (scoreObtained < 0) {
                showAlert('Score obtained cannot be negative.', 'red');
                return;
            }
            if (scoreObtained === 0) {
                showAlert('Obtained score cannot be zero.', 'red');
                return;
            }

            subjectId = parseInt(subjectSelect.value) || 0;
            if (subjectId <= 0) {
                showAlert('Please select a Subject.', 'red');
                return;
            }

            if (scope === 'chapter_test') {
                topicId = parseInt(topicSelect.value) || 0;
                subTopicId = parseInt(subTopicSelect.value) || 0;
                if (topicId <= 0 || subTopicId <= 0) {
                    showAlert('Please select Topic and Subtopic.', 'red');
                    return;
                }
            }
        }

        if (scoreObtained > maxMarks) {
            showAlert(`Score obtained (${scoreObtained}) cannot exceed Maximum Score (${maxMarks}).`, 'red');
            return;
        }

        // Gather checked sub-topics checklist values
        let subTopicIds = [];
        if (scope === 'chapter_test') {
            if (scoreObtained < maxMarks && subTopicId > 0) {
                subTopicIds = [subTopicId];
            }
        } else {
            const checkedBoxes = document.querySelectorAll('input[name="offline_sub_topics[]"]:checked');
            subTopicIds = Array.from(checkedBoxes).map(cb => parseInt(cb.value));
        }

        // Set UI loading state
        isSubmitting = true;
        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Saving Result...';
        btnSubmit.style.opacity = '0.6';

        const payload = {
            test_name: name,
            attempt_date: dateVal,
            test_scope: scope,
            test_source: source,
            max_marks: maxMarks,
            physics_marks: scope === 'full_syllabus' ? pMarks : null,
            chemistry_marks: scope === 'full_syllabus' ? cMarks : null,
            math_bio_marks: scope === 'full_syllabus' ? mbMarks : null,
            score_obtained: scoreObtained,
            subject_stream: scope === 'full_syllabus' ? stream : 'JEE',
            subject_id: subjectId,
            topic_id: topicId,
            sub_topic_id: subTopicId,
            incorrect_sub_topics: subTopicIds,
            student_id: <?php echo (int) $student_id; ?>
        };

        const nonce = '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>';
        showAlert('Saving test result...', 'indigo');

        fetch('/wp-json/cnm-dashboard/v1/tests/manual', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify(payload)
        })
        .then(response => response.json().then(data => {
            if (!response.ok) throw new Error(data.error || 'Server error saving test result.');
            return data;
        }))
        .then(data => {
            showAlert('Test result successfully logged! Redirecting back to Test History...', 'green');
            setTimeout(() => {
                window.location.href = '/tests/history';
            }, 1500);
        })
        .catch(err => {
            showAlert(err.message, 'red');
            // Re-enable submit button in case of failure
            isSubmitting = false;
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Save Test Result';
            btnSubmit.style.opacity = '1';
        });
    });

    function showAlert(msg, color) {
        alertDiv.classList.remove('hidden', 'bg-red-950', 'border-red-800', 'text-red-400', 'bg-green-950', 'border-green-800', 'text-green-400', 'bg-indigo-950', 'border-indigo-800', 'text-indigo-400');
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
