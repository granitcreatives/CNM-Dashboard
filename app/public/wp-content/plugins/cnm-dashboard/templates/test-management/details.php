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

            <div class="cnm-container py-8 max-w-3xl mx-auto cnm-s-p-16px">
                <!-- Breadcrumbs -->
                <div class="mb-6 cnm-u-mb-6">
                    <a href="<?php echo esc_url(site_url('/dashboard#test-history')); ?>" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1" class="cnm-s-c-primary-gold cnm-s-fs-14px cnm-u-font-semi cnm-s-td-none cnm-u-iflex cnm-u-items-center cnm-s-g-6px cnm-s-tr-opacity-0p2s">
                        ← Back to Test History
                    </a>
                </div>

                <!-- Header Card with elegant glow & hierarchy -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-8 cnm-s-p-32px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-card-radius cnm-s-bf-blur-16px cnm-s-mb-32px cnm-s-sh-0-8px-32px-rgba-0-0-0-0p2">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-5">
                        <div>
                            <span class="cnm-u-text-10 cnm-s-fw-800 cnm-s-c-primary-gold cnm-s-tt-uppercase cnm-s-tracking-widest-1p5px cnm-u-block cnm-u-mb-2 cnm-s-ls-1px-2">Performance Scorecard</span>
                            <h1 class="cnm-s-fs-26px cnm-s-fw-900 cnm-s-c-white cnm-u-m-0 cnm-s-lh-1p2 cnm-s-ls-0p5px"><?php echo esc_html($attempt->testName); ?></h1>
                            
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
                        <div class="cnm-u-text-right cnm-s-bg-rgba-0-0-0-0p15 cnm-s-p-12px-24px cnm-s-rad-12px cnm-s-b-1px-solid-rgba-255-255-255-0p04">
                            <span class="cnm-s-fs-38px cnm-s-fw-900 cnm-s-c-white cnm-s-lh-1 cnm-u-block"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?><span class="cnm-s-fs-18px cnm-s-c-primary-gold cnm-u-font-bold cnm-s-ml-2px">%</span></span>
                            <span class="cnm-u-block cnm-s-fs-9px cnm-s-tt-uppercase cnm-s-c-text-muted cnm-s-ls-1px-2 cnm-s-mt-6px cnm-u-font-bold">Percentage</span>
                        </div>
                    </div>
                </div>

                <!-- Spacing improvements around score metrics cards -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg mb-8 cnm-s-p-28px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-card-radius cnm-s-mb-32px">
                    <h2 class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-20px-0 cnm-s-ls-0p2px">Performance Metrics</h2>
                    
                    <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-200px-1fr cnm-u-gap-5">
                        <div class="cnm-s-p-20px cnm-s-bg-rgba-0-0-0-0p2 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-rad-10px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-block cnm-s-mb-6px cnm-u-font-bold">Score Obtained</span>
                            <span class="cnm-s-fs-24px cnm-s-fw-800 cnm-s-c-white"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-s-fs-13px cnm-s-c-text-muted cnm-s-fw-500">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></span>
                        </div>
                        <div class="cnm-s-p-20px cnm-s-bg-rgba-0-0-0-0p2 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-rad-10px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-block cnm-s-mb-6px cnm-u-font-bold">Attempt Date</span>
                            <span class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-primary-gold"><?php echo esc_html($attempt->attemptDate); ?></span>
                        </div>
                        <div class="cnm-s-p-20px cnm-s-bg-rgba-0-0-0-0p2 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-rad-10px cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-block cnm-s-mb-6px cnm-u-font-bold">Attempt Status</span>
                            <span class="cnm-s-fs-20px cnm-s-fw-800 cnm-s-c-primary-emerald">Completed</span>
                        </div>
                    </div>
                </div>

                <!-- Syllabus Mapping & Topics Needing Improvement -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg cnm-s-p-28px cnm-s-bg-rgba-30-41-59-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-card-radius">
                    <h2 class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-white cnm-s-m-0-0-20px-0 cnm-s-ls-0p2px">Syllabus Mapping</h2>
                    
                    <div class="cnm-u-flex cnm-u-flex-wrap cnm-s-g-10px cnm-u-mb-6">
                        <?php if (!empty($attempt->subjectName)) : ?>
                            <span class="cnm-s-bg-rgba-139-92-246-0p1 cnm-s-b-1px-solid-rgba-139-92-246-0p25 cnm-s-c-purple-text cnm-s-fs-12px cnm-s-p-6px-14px cnm-s-rad-20px cnm-u-font-bold">
                                Subject: <?php echo esc_html($attempt->subjectName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->topicName)) : ?>
                            <span class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-c-text-secondary cnm-s-fs-12px cnm-s-p-6px-14px cnm-s-rad-20px cnm-u-font-bold">
                                Topic: <?php echo esc_html($attempt->topicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->subTopicName)) : ?>
                            <span class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-border-color cnm-s-c-text-secondary cnm-s-fs-12px cnm-s-p-6px-14px cnm-s-rad-20px cnm-u-font-bold">
                                Sub-topic: <?php echo esc_html($attempt->subTopicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($attempt->isManual && $attempt->testScope === 'full_syllabus') : ?>
                            <span class="cnm-s-bg-rgba-139-92-246-0p1 cnm-s-b-1px-solid-rgba-139-92-246-0p2 cnm-s-c-purple-text cnm-s-fs-12px cnm-s-p-6px-14px cnm-s-rad-20px cnm-u-font-bold">
                                Scope: Full Syllabus (<?php echo esc_html($attempt->subjectStream ?: 'JEE'); ?>)
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Subject Marks Breakdown layout improvements -->
                    <?php if ($attempt->testScope === 'full_syllabus') : ?>
                        <div class="cnm-s-bg-rgba-0-0-0-0p25 cnm-s-b-1px-solid-border-color cnm-s-rad-12px cnm-s-p-24px cnm-u-mb-6">
                            <h3 class="cnm-s-fs-13px cnm-s-fw-800 cnm-s-c-white cnm-u-mb-5 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Subject Marks Breakdown</h3>
                            <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-130px-1fr cnm-u-gap-5">
                                <div class="cnm-s-bg-rgba-255-255-255-0p01 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Physics</span>
                                    <strong class="cnm-s-fs-20px cnm-s-c-white"><?php echo esc_html($attempt->physicsMarks); ?></strong>
                                </div>
                                <div class="cnm-s-bg-rgba-255-255-255-0p01 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Chemistry</span>
                                    <strong class="cnm-s-fs-20px cnm-s-c-white"><?php echo esc_html($attempt->chemistryMarks); ?></strong>
                                </div>
                                <div class="cnm-s-bg-rgba-255-255-255-0p01 cnm-s-b-1px-solid-rgba-255-255-255-0p05 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-s-fs-11px cnm-s-c-text-muted cnm-u-block cnm-u-mb-1 cnm-u-font-semi">
                                        <?php echo $attempt->subjectStream === 'NEET' ? 'Biology' : 'Mathematics'; ?>
                                    </span>
                                    <strong class="cnm-s-fs-20px cnm-s-c-white"><?php echo esc_html($attempt->mathBioMarks); ?></strong>
                                </div>
                                <div class="cnm-s-bg-rgba-245-158-11-0p04 cnm-s-b-1px-solid-rgba-245-158-11-0p15 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-s-fs-11px cnm-s-c-primary-gold cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Total Score</span>
                                    <strong class="cnm-s-fs-20px cnm-s-c-primary-gold"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-s-fs-12px cnm-s-c-text-muted">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></strong>
                                </div>
                                <div class="cnm-s-bg-rgba-16-185-129-0p04 cnm-s-b-1px-solid-rgba-16-185-129-0p15 cnm-s-p-16px cnm-s-rad-8px">
                                    <span class="cnm-s-fs-11px cnm-s-c-primary-emerald cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Percentage</span>
                                    <strong class="cnm-s-fs-20px cnm-s-c-primary-emerald"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?>%</strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($attempt->incorrectCount > 0) : ?>
                        <!-- Actionable Weakness detection widget linking to Refocus module -->
                        <div class="cnm-s-p-24px cnm-s-bg-rgba-239-68-68-0p04 cnm-s-b-1px-solid-rgba-239-68-68-0p2 cnm-s-rad-12px cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-u-flex-col cnm-u-justify-between cnm-s-bl-4px-solid-status-error">
                            <div class="cnm-u-flex cnm-u-gap-3 cnm-u-items-start">
                                <span class="cnm-s-fs-22px cnm-s-lh-1">⚠️</span>
                                <div>
                                    <h4 class="cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-error-text cnm-u-m-0 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Knowledge Gaps Detected</h4>
                                    <p class="cnm-s-fs-12p5px cnm-u-text-error cnm-u-mt-2 cnm-s-lh-1p6">
                                        One or more concept items were flagged during this attempt. These topics have been registered as active knowledge gaps in your Weakness Radar.
                                    </p>
                                    <p class="cnm-s-fs-12px cnm-s-c-text-muted cnm-s-mt-10px cnm-s-lh-1p6 cnm-s-bl-2px-solid-rgba-255-255-255-0p1 cnm-s-pl-10px">
                                        <strong>Recommended Action:</strong> Launch a 25-minute Pomodoro block in <strong>REFOCUS</strong> targeting these specific subtopics to review notes, solve practice problems, and clear these gaps.
                                    </p>
                                </div>
                            </div>
                            <div class="cnm-u-mt-4 cnm-u-w-full cnm-u-text-right">
                                <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-btn cnm-btn-primary cnm-s-h-38px cnm-s-p-0-20px cnm-s-fs-12px cnm-s-bg-danger-cta cnm-s-b-none cnm-s-c-white cnm-s-fw-800 cnm-s-rad-6px cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-s-td-none cnm-u-cursor-pointer cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-s-tr-all-0p2s cnm-s-sh-0-4px-12px-rgba-239-68-68-0p25" onmouseover="this.style.background='#dc2626'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#ef4444'; this.style.transform='translateY(0)';">
                                    Launch Refocus Timer →
                                </a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="cnm-s-p-24px cnm-s-bg-rgba-16-185-129-0p04 cnm-s-b-1px-solid-rgba-16-185-129-0p2 cnm-s-rad-12px cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-s-bl-4px-solid-primary-emerald">
                            <span class="cnm-s-fs-22px cnm-s-lh-1">🎉</span>
                            <div>
                                <h4 class="cnm-s-fs-14px cnm-s-fw-800 cnm-u-color-emerald cnm-u-m-0 cnm-s-tt-uppercase cnm-s-ls-0p5px-2">Excellent Accuracy</h4>
                                <p class="cnm-s-fs-12p5px cnm-u-text-success cnm-u-mt-2 cnm-s-lh-1p6">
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
