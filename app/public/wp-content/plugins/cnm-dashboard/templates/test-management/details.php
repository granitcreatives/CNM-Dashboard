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
            <h1 class="cnm-title-dashboard cnm-u-mb-6" id="pageTitle">Test Scorecard</h1>

            <div class="cnm-container py-8 max-w-3xl mx-auto cnm-p-4">
                <!-- Breadcrumbs -->
                <div class="mb-6 cnm-u-mb-6">
                    <a href="<?php echo esc_url(site_url('/dashboard#test-history')); ?>" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1" class="cnm-text-gold cnm-fs-base cnm-u-font-semi cnm-no-underline cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-transition-opacity">
                        ← Back to Test History
                    </a>
                </div>

                <!-- Header Card with elegant glow & hierarchy -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-8 cnm-p-8 cnm-bg-inset cnm-border cnm-radius-md cnm-blur-sm cnm-mb-8 cnm-shadow-lg">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-5">
                        <div>
                            <span class="cnm-u-text-10 cnm-fw-extrabold cnm-text-gold cnm-uppercase cnm-tracking-widest cnm-u-block cnm-u-mb-2 cnm-tracking-wider">Performance Scorecard</span>
                            <h1 class="cnm-fs-3xl cnm-fw-black cnm-text-white cnm-u-m-0 cnm-leading-tight cnm-tracking-tight"><?php echo esc_html($attempt->testName); ?></h1>
                            
                            <!-- Prominent custom badges with curated brand styling -->
                            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-mt-4 cnm-u-flex-wrap">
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
                        <div class="cnm-u-text-right cnm-bg-inset cnm-pad-btn-lg cnm-radius-md cnm-border">
                            <span class="cnm-fs-hero cnm-fw-black cnm-text-white cnm-leading-none cnm-u-block"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?><span class="cnm-fs-xl cnm-text-gold cnm-u-font-bold cnm-ml-1">%</span></span>
                            <span class="cnm-u-block cnm-fs-2xs cnm-uppercase cnm-text-muted cnm-tracking-wider cnm-mt-2 cnm-u-font-bold">Percentage</span>
                        </div>
                    </div>
                </div>

                <!-- Spacing improvements around score metrics cards -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg mb-8 cnm-p-6 cnm-bg-inset cnm-border cnm-radius-md cnm-mb-8">
                    <h2 class="cnm-fs-lg cnm-fw-extrabold cnm-text-white cnm-mb-5 cnm-tracking-tight">Performance Metrics</h2>
                    
                    <div class="cnm-u-grid cnm-grid-auto-md cnm-u-gap-5">
                        <div class="cnm-p-5 cnm-bg-inset cnm-border cnm-radius-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase cnm-tracking-wide cnm-u-block cnm-mb-2 cnm-u-font-bold">Score Obtained</span>
                            <span class="cnm-fs-3xl cnm-fw-extrabold cnm-text-white"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-fs-md cnm-text-muted cnm-fw-medium">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></span>
                        </div>
                        <div class="cnm-p-5 cnm-bg-inset cnm-border cnm-radius-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase cnm-tracking-wide cnm-u-block cnm-mb-2 cnm-u-font-bold">Attempt Date</span>
                            <span class="cnm-fs-2xl cnm-fw-extrabold cnm-text-gold"><?php echo esc_html($attempt->attemptDate); ?></span>
                        </div>
                        <div class="cnm-p-5 cnm-bg-inset cnm-border cnm-radius-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-text-muted cnm-uppercase cnm-tracking-wide cnm-u-block cnm-mb-2 cnm-u-font-bold">Attempt Status</span>
                            <span class="cnm-fs-2xl cnm-fw-extrabold cnm-text-success">Completed</span>
                        </div>
                    </div>
                </div>

                <!-- Syllabus Mapping & Topics Needing Improvement -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg cnm-p-6 cnm-bg-inset cnm-border cnm-radius-md">
                    <h2 class="cnm-fs-lg cnm-fw-extrabold cnm-text-white cnm-mb-5 cnm-tracking-tight">Syllabus Mapping</h2>
                    
                    <div class="cnm-u-flex cnm-u-flex-wrap cnm-gap-2 cnm-u-mb-6">
                        <?php if (!empty($attempt->subjectName)) : ?>
                            <span class="cnm-bg-purple-soft cnm-border-purple cnm-text-purple cnm-fs-sm cnm-pad-btn-sm cnm-radius-xl cnm-u-font-bold">
                                Subject: <?php echo esc_html($attempt->subjectName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->topicName)) : ?>
                            <span class="cnm-bg-inset cnm-border cnm-text-secondary cnm-fs-sm cnm-pad-btn-sm cnm-radius-xl cnm-u-font-bold">
                                Topic: <?php echo esc_html($attempt->topicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->subTopicName)) : ?>
                            <span class="cnm-bg-inset cnm-border cnm-text-secondary cnm-fs-sm cnm-pad-btn-sm cnm-radius-xl cnm-u-font-bold">
                                Sub-topic: <?php echo esc_html($attempt->subTopicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($attempt->isManual && $attempt->testScope === 'full_syllabus') : ?>
                            <span class="cnm-bg-purple-soft cnm-border-purple cnm-text-purple cnm-fs-sm cnm-pad-btn-sm cnm-radius-xl cnm-u-font-bold">
                                Scope: Full Syllabus (<?php echo esc_html($attempt->subjectStream ?: 'JEE'); ?>)
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Subject Marks Breakdown layout improvements -->
                    <?php if ($attempt->testScope === 'full_syllabus') : ?>
                        <div class="cnm-bg-inset cnm-border cnm-radius-md cnm-p-6 cnm-u-mb-6">
                            <h3 class="cnm-fs-md cnm-fw-extrabold cnm-text-white cnm-u-mb-5 cnm-uppercase cnm-tracking-wide">Subject Marks Breakdown</h3>
                            <div class="cnm-u-grid cnm-grid-auto-xs cnm-u-gap-5">
                                <div class="cnm-bg-subtle cnm-border cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Physics</span>
                                    <strong class="cnm-fs-2xl cnm-text-white"><?php echo esc_html($attempt->physicsMarks); ?></strong>
                                </div>
                                <div class="cnm-bg-subtle cnm-border cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Chemistry</span>
                                    <strong class="cnm-fs-2xl cnm-text-white"><?php echo esc_html($attempt->chemistryMarks); ?></strong>
                                </div>
                                <div class="cnm-bg-subtle cnm-border cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">
                                        <?php echo $attempt->subjectStream === 'NEET' ? 'Biology' : 'Mathematics'; ?>
                                    </span>
                                    <strong class="cnm-fs-2xl cnm-text-white"><?php echo esc_html($attempt->mathBioMarks); ?></strong>
                                </div>
                                <div class="cnm-bg-gold-tint cnm-border-warning cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-fs-xs cnm-text-gold cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Total Score</span>
                                    <strong class="cnm-fs-2xl cnm-text-gold"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-fs-sm cnm-text-muted">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></strong>
                                </div>
                                <div class="cnm-bg-success-soft cnm-border-success cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-fs-xs cnm-text-success cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Percentage</span>
                                    <strong class="cnm-fs-2xl cnm-text-success"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?>%</strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($attempt->incorrectCount > 0) : ?>
                        <!-- Actionable Weakness detection widget linking to Refocus module -->
                        <div class="cnm-p-6 cnm-bg-error-tint cnm-border-error cnm-radius-md cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-u-flex-col cnm-u-justify-between cnm-border-l-error">
                            <div class="cnm-u-flex cnm-u-gap-3 cnm-u-items-start">
                                <span class="cnm-fs-2xl cnm-leading-none">⚠️</span>
                                <div>
                                    <h4 class="cnm-fs-base cnm-fw-extrabold cnm-text-error cnm-u-m-0 cnm-uppercase cnm-tracking-wide">Knowledge Gaps Detected</h4>
                                    <p class="cnm-fs-sm cnm-u-text-error cnm-u-mt-2 cnm-leading-relaxed">
                                        One or more concept items were flagged during this attempt. These topics have been registered as active knowledge gaps in your Weakness Radar.
                                    </p>
                                    <p class="cnm-fs-sm cnm-text-muted cnm-mt-2 cnm-leading-relaxed cnm-border-l cnm-pl-3">
                                        <strong>Recommended Action:</strong> Launch a 25-minute Pomodoro block in <strong>REFOCUS</strong> targeting these specific subtopics to review notes, solve practice problems, and clear these gaps.
                                    </p>
                                </div>
                            </div>
                            <div class="cnm-u-mt-4 cnm-u-w-full cnm-u-text-right">
                                <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-btn cnm-btn-primary cnm-h-icon-lg cnm-px-4 cnm-fs-sm cnm-bg-danger-cta cnm-border-none cnm-text-white cnm-fw-extrabold cnm-radius-sm cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-no-underline cnm-u-cursor-pointer cnm-uppercase cnm-tracking-wide cnm-transition cnm-shadow-md" onmouseover="this.style.background='#dc2626'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#ef4444'; this.style.transform='translateY(0)';">
                                    Launch Refocus Timer →
                                </a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="cnm-p-6 cnm-bg-success-soft cnm-border-success cnm-radius-md cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-border-l-success">
                            <span class="cnm-fs-2xl cnm-leading-none">🎉</span>
                            <div>
                                <h4 class="cnm-fs-base cnm-fw-extrabold cnm-u-color-emerald cnm-u-m-0 cnm-uppercase cnm-tracking-wide">Excellent Accuracy</h4>
                                <p class="cnm-fs-sm cnm-u-text-success cnm-u-mt-2 cnm-leading-relaxed">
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
