<?php
/**
 * Template: Test Scorecard Details
 */
?>
<div class="cnm-app-wrapper">
    <!-- Sidebar -->
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'test-history']); ?>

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
            <h1 class="cnm-title-dashboard" id="pageTitle" style="margin-bottom: 24px;">Test Scorecard</h1>

            <div class="cnm-container py-8 max-w-3xl mx-auto" style="padding: 16px;">
                <!-- Breadcrumbs -->
                <div class="mb-6" style="margin-bottom: 24px;">
                    <a href="<?php echo esc_url(site_url('/dashboard#test-history')); ?>" style="color: var(--primary-gold); font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; transition: opacity 0.2s;" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1">
                        ← Back to Test History
                    </a>
                </div>

                <!-- Header Card with elegant glow & hierarchy -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-8" style="padding: 32px; background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: var(--card-radius); backdrop-filter: blur(16px); margin-bottom: 32px; box-shadow: 0 8px 32px rgba(0,0,0,0.2);">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 20px;">
                        <div>
                            <span style="font-size: 10px; font-weight: 800; color: var(--primary-gold); text-transform: uppercase; tracking-widest: 1.5px; display: block; margin-bottom: 8px; letter-spacing: 1px;">Performance Scorecard</span>
                            <h1 style="font-size: 26px; font-weight: 900; color: #fff; margin: 0; line-height: 1.2; letter-spacing: -0.5px;"><?php echo esc_html($attempt->testName); ?></h1>
                            
                            <!-- Prominent custom badges with curated brand styling -->
                            <div style="display: flex; gap: 8px; margin-top: 16px; flex-wrap: wrap;">
                                <?php
                                $source = $attempt->testSource ?: 'Other';
                                $sourceStyle = "background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.15); color: #e2e8f0;";
                                if ($source === 'Allen') {
                                    $sourceStyle = "background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.3); color: #fca5a5;";
                                } elseif ($source === 'Aakash') {
                                    $sourceStyle = "background: rgba(59, 130, 246, 0.15); border: 1px solid rgba(59, 130, 246, 0.3); color: #93c5fd;";
                                } elseif ($source === 'PW') {
                                    $sourceStyle = "background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.3); color: #6ee7b7;";
                                } elseif ($source === 'School') {
                                    $sourceStyle = "background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.3); color: #c084fc;";
                                } elseif ($source === 'Self Practice') {
                                    $sourceStyle = "background: rgba(245, 158, 11, 0.15); border: 1px solid rgba(245, 158, 11, 0.3); color: #fde047;";
                                }
                                ?>
                                <span style="<?php echo esc_attr($sourceStyle); ?> font-size: 11px; padding: 5px 12px; border-radius: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                                    <?php echo esc_html($source); ?>
                                </span>

                                <?php
                                $scope = $attempt->testScope ?: 'full_syllabus';
                                $scopeStyle = "background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.15); color: #e2e8f0;";
                                if ($scope === 'full_syllabus') {
                                    $scopeStyle = "background: linear-gradient(135deg, rgba(245, 158, 11, 0.15), rgba(16, 185, 129, 0.15)); border: 1px solid rgba(245, 158, 11, 0.4); color: var(--primary-gold);";
                                } elseif ($scope === 'subject_test') {
                                    $scopeStyle = "background: rgba(99, 102, 241, 0.15); border: 1px solid rgba(99, 102, 241, 0.3); color: #a5b4fc;";
                                } elseif ($scope === 'chapter_test') {
                                    $scopeStyle = "background: rgba(236, 72, 153, 0.15); border: 1px solid rgba(236, 72, 153, 0.3); color: #f9a8d4;";
                                }
                                ?>
                                <span style="<?php echo esc_attr($scopeStyle); ?> font-size: 11px; padding: 5px 12px; border-radius: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px;">
                                    <?php echo esc_html(str_replace('_', ' ', $scope)); ?>
                                </span>
                            </div>
                        </div>
                        <div style="text-align: right; background: rgba(0,0,0,0.15); padding: 12px 24px; border-radius: 12px; border: 1px solid rgba(255,255,255,0.04);">
                            <span style="font-size: 38px; font-weight: 900; color: #fff; line-height: 1; display: block;"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?><span style="font-size: 18px; color: var(--primary-gold); font-weight: 700; margin-left: 2px;">%</span></span>
                            <span style="display: block; font-size: 9px; text-transform: uppercase; color: var(--text-muted); letter-spacing: 1px; margin-top: 6px; font-weight: 700;">Percentage</span>
                        </div>
                    </div>
                </div>

                <!-- Spacing improvements around score metrics cards -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg mb-8" style="padding: 28px; background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: var(--card-radius); margin-bottom: 32px;">
                    <h2 style="font-size: 16px; font-weight: 800; color: #fff; margin: 0 0 20px 0; letter-spacing: -0.2px;">Performance Metrics</h2>
                    
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                        <div style="padding: 20px; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.05); border-radius: 10px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 6px; font-weight: 700;">Score Obtained</span>
                            <span style="font-size: 24px; font-weight: 800; color: #fff;"><?php echo esc_html($attempt->scoreObtained); ?> <span style="font-size: 13px; color: var(--text-muted); font-weight: 500;">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></span>
                        </div>
                        <div style="padding: 20px; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.05); border-radius: 10px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 6px; font-weight: 700;">Attempt Date</span>
                            <span style="font-size: 20px; font-weight: 800; color: var(--primary-gold);"><?php echo esc_html($attempt->attemptDate); ?></span>
                        </div>
                        <div style="padding: 20px; background: rgba(0,0,0,0.2); border: 1px solid rgba(255,255,255,0.05); border-radius: 10px; display: flex; flex-direction: column; justify-content: center;">
                            <span style="font-size: 10px; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 6px; font-weight: 700;">Attempt Status</span>
                            <span style="font-size: 20px; font-weight: 800; color: var(--primary-emerald);">Completed</span>
                        </div>
                    </div>
                </div>

                <!-- Syllabus Mapping & Topics Needing Improvement -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg" style="padding: 28px; background: rgba(30, 41, 59, 0.25); border: 1px solid var(--border-color); border-radius: var(--card-radius);">
                    <h2 style="font-size: 16px; font-weight: 800; color: #fff; margin: 0 0 20px 0; letter-spacing: -0.2px;">Syllabus Mapping</h2>
                    
                    <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 24px;">
                        <?php if (!empty($attempt->subjectName)) : ?>
                            <span style="background: rgba(139, 92, 246, 0.1); border: 1px solid rgba(139, 92, 246, 0.25); color: #c084fc; font-size: 12px; padding: 6px 14px; border-radius: 20px; font-weight: 700;">
                                Subject: <?php echo esc_html($attempt->subjectName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->topicName)) : ?>
                            <span style="background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); color: var(--text-secondary); font-size: 12px; padding: 6px 14px; border-radius: 20px; font-weight: 700;">
                                Topic: <?php echo esc_html($attempt->topicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->subTopicName)) : ?>
                            <span style="background: rgba(0,0,0,0.3); border: 1px solid var(--border-color); color: var(--text-secondary); font-size: 12px; padding: 6px 14px; border-radius: 20px; font-weight: 700;">
                                Sub-topic: <?php echo esc_html($attempt->subTopicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($attempt->isManual && $attempt->testScope === 'full_syllabus') : ?>
                            <span style="background: rgba(139, 92, 246, 0.1); border: 1px solid rgba(139, 92, 246, 0.2); color: #c084fc; font-size: 12px; padding: 6px 14px; border-radius: 20px; font-weight: 700;">
                                Scope: Full Syllabus (<?php echo esc_html($attempt->subjectStream ?: 'JEE'); ?>)
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Subject Marks Breakdown layout improvements -->
                    <?php if ($attempt->testScope === 'full_syllabus') : ?>
                        <div style="background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 12px; padding: 24px; margin-bottom: 24px;">
                            <h3 style="font-size: 13px; font-weight: 800; color: #fff; margin-bottom: 20px; text-transform: uppercase; letter-spacing: 0.5px;">Subject Marks Breakdown</h3>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 20px;">
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid rgba(255,255,255,0.05); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 4px; font-weight: 600;">Physics</span>
                                    <strong style="font-size: 20px; color: #fff;"><?php echo esc_html($attempt->physicsMarks); ?></strong>
                                </div>
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid rgba(255,255,255,0.05); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 4px; font-weight: 600;">Chemistry</span>
                                    <strong style="font-size: 20px; color: #fff;"><?php echo esc_html($attempt->chemistryMarks); ?></strong>
                                </div>
                                <div style="background: rgba(255,255,255,0.01); border: 1px solid rgba(255,255,255,0.05); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-bottom: 4px; font-weight: 600;">
                                        <?php echo $attempt->subjectStream === 'NEET' ? 'Biology' : 'Mathematics'; ?>
                                    </span>
                                    <strong style="font-size: 20px; color: #fff;"><?php echo esc_html($attempt->mathBioMarks); ?></strong>
                                </div>
                                <div style="background: rgba(245, 158, 11, 0.04); border: 1px solid rgba(245, 158, 11, 0.15); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 11px; color: var(--primary-gold); display: block; margin-bottom: 4px; font-weight: 700;">Total Score</span>
                                    <strong style="font-size: 20px; color: var(--primary-gold);"><?php echo esc_html($attempt->scoreObtained); ?> <span style="font-size: 12px; color: var(--text-muted);">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></strong>
                                </div>
                                <div style="background: rgba(16, 185, 129, 0.04); border: 1px solid rgba(16, 185, 129, 0.15); padding: 16px; border-radius: 8px;">
                                    <span style="font-size: 11px; color: var(--primary-emerald); display: block; margin-bottom: 4px; font-weight: 700;">Percentage</span>
                                    <strong style="font-size: 20px; color: var(--primary-emerald);"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?>%</strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($attempt->incorrectCount > 0) : ?>
                        <!-- Actionable Weakness detection widget linking to Refocus module -->
                        <div style="padding: 24px; background: rgba(239, 68, 68, 0.04); border: 1px solid rgba(239, 68, 68, 0.2); border-radius: 12px; display: flex; align-items: flex-start; gap: 16px; flex-direction: column; justify-content: space-between; border-left: 4px solid #f87171;">
                            <div style="display: flex; gap: 12px; align-items: flex-start;">
                                <span style="font-size: 22px; line-height: 1;">⚠️</span>
                                <div>
                                    <h4 style="font-size: 14px; font-weight: 800; color: #fca5a5; margin: 0; text-transform: uppercase; letter-spacing: 0.5px;">Knowledge Gaps Detected</h4>
                                    <p style="font-size: 12.5px; color: #f87171; margin-top: 8px; line-height: 1.6;">
                                        One or more concept items were flagged during this attempt. These topics have been registered as active knowledge gaps in your Weakness Radar.
                                    </p>
                                    <p style="font-size: 12px; color: var(--text-muted); margin-top: 10px; line-height: 1.6; border-left: 2px solid rgba(255,255,255,0.1); padding-left: 10px;">
                                        <strong>Recommended Action:</strong> Launch a 25-minute Pomodoro block in <strong>REFOCUS</strong> targeting these specific subtopics to review notes, solve practice problems, and clear these gaps.
                                    </p>
                                </div>
                            </div>
                            <div style="margin-top: 16px; width: 100%; text-align: right;">
                                <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-btn cnm-btn-primary" style="height: 38px; padding: 0 20px; font-size: 12px; background: #ef4444; border: none; color: #fff; font-weight: 800; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; cursor: pointer; text-transform: uppercase; letter-spacing: 0.5px; transition: all 0.2s; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.25);" onmouseover="this.style.background='#dc2626'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#ef4444'; this.style.transform='translateY(0)';">
                                    Launch Refocus Timer →
                                </a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div style="padding: 24px; background: rgba(16, 185, 129, 0.04); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: 12px; display: flex; align-items: flex-start; gap: 16px; border-left: 4px solid var(--primary-emerald);">
                            <span style="font-size: 22px; line-height: 1;">🎉</span>
                            <div>
                                <h4 style="font-size: 14px; font-weight: 800; color: #a7f3d0; margin: 0; text-transform: uppercase; letter-spacing: 0.5px;">Excellent Accuracy</h4>
                                <p style="font-size: 12.5px; color: #34d399; margin-top: 8px; line-height: 1.6;">
                                    No incorrect sub-topic entries logged. Continue submitting your external mock test outcomes to monitor and calibrate your performance trends.
                                </p>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>
