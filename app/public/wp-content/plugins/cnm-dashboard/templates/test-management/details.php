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

            <div class="cnm-container py-8 max-w-3xl mx-auto cnm-u-x872b66">
                <!-- Breadcrumbs -->
                <div class="mb-6 cnm-u-mb-6">
                    <a href="<?php echo esc_url(site_url('/dashboard#test-history')); ?>" onmouseover="this.style.opacity=0.8" onmouseout="this.style.opacity=1" class="cnm-u-x38ae72 cnm-u-xdf6710 cnm-u-font-semi cnm-u-xbc605c cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-x655cd6">
                        ← Back to Test History
                    </a>
                </div>

                <!-- Header Card with elegant glow & hierarchy -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-xl mb-8 cnm-u-xcee304 cnm-u-xb6a983 cnm-u-x87cb09 cnm-u-xf72a45 cnm-u-x1f0ea6 cnm-u-x7316ba cnm-u-xfb4411">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-5">
                        <div>
                            <span class="cnm-u-xcdc34a cnm-u-x6b1af0 cnm-u-x38ae72 cnm-u-x4342a5 cnm-u-x8f933d cnm-u-block cnm-u-mb-2 cnm-u-x2ecb57">Performance Scorecard</span>
                            <h1 class="cnm-u-xe48a4a cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-m-0 cnm-u-x973ba1 cnm-u-xe386e2"><?php echo esc_html($attempt->testName); ?></h1>
                            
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
                        <div class="cnm-u-text-right cnm-u-xf3d512 cnm-u-xab97eb cnm-u-xf9fa07 cnm-u-x86fcca">
                            <span class="cnm-u-x1c3abd cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-x6b9c27 cnm-u-block"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?><span class="cnm-u-x35868d cnm-u-x38ae72 cnm-u-font-bold cnm-u-x39bb1b">%</span></span>
                            <span class="cnm-u-block cnm-u-x900fb8 cnm-u-x4342a5 cnm-u-xbf4b67 cnm-u-x2ecb57 cnm-u-x082f6e cnm-u-font-bold">Percentage</span>
                        </div>
                    </div>
                </div>

                <!-- Spacing improvements around score metrics cards -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg mb-8 cnm-u-x263cc9 cnm-u-xb6a983 cnm-u-x87cb09 cnm-u-xf72a45 cnm-u-x7316ba">
                    <h2 class="cnm-u-xb87efa cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-x337e09 cnm-u-x87b838">Performance Metrics</h2>
                    
                    <div class="cnm-u-grid cnm-u-x722e9a cnm-u-gap-5">
                        <div class="cnm-u-xf8d354 cnm-u-xa321fa cnm-u-xeb850d cnm-u-x420aab cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-block cnm-u-x4feedf cnm-u-font-bold">Score Obtained</span>
                            <span class="cnm-u-x7f0901 cnm-u-x6b1af0 cnm-u-xbbd2b8"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-u-xeefff2 cnm-u-xbf4b67 cnm-u-xaf5bb0">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></span>
                        </div>
                        <div class="cnm-u-xf8d354 cnm-u-xa321fa cnm-u-xeb850d cnm-u-x420aab cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-block cnm-u-x4feedf cnm-u-font-bold">Attempt Date</span>
                            <span class="cnm-u-x4ef9d2 cnm-u-x6b1af0 cnm-u-x38ae72"><?php echo esc_html($attempt->attemptDate); ?></span>
                        </div>
                        <div class="cnm-u-xf8d354 cnm-u-xa321fa cnm-u-xeb850d cnm-u-x420aab cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-block cnm-u-x4feedf cnm-u-font-bold">Attempt Status</span>
                            <span class="cnm-u-x4ef9d2 cnm-u-x6b1af0 cnm-u-x08c79a">Completed</span>
                        </div>
                    </div>
                </div>

                <!-- Syllabus Mapping & Topics Needing Improvement -->
                <div class="cnm-card p-6 bg-slate-900 border border-slate-800 rounded-xl shadow-lg cnm-u-x263cc9 cnm-u-xb6a983 cnm-u-x87cb09 cnm-u-xf72a45">
                    <h2 class="cnm-u-xb87efa cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-x337e09 cnm-u-x87b838">Syllabus Mapping</h2>
                    
                    <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-xa6798b cnm-u-mb-6">
                        <?php if (!empty($attempt->subjectName)) : ?>
                            <span class="cnm-u-x0cda5b cnm-u-x88f238 cnm-u-x21b55e cnm-u-x7a4594 cnm-u-xc53472 cnm-u-x59f7bc cnm-u-font-bold">
                                Subject: <?php echo esc_html($attempt->subjectName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->topicName)) : ?>
                            <span class="cnm-u-x5ef3be cnm-u-x87cb09 cnm-u-x0f6b1e cnm-u-x7a4594 cnm-u-xc53472 cnm-u-x59f7bc cnm-u-font-bold">
                                Topic: <?php echo esc_html($attempt->topicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($attempt->subTopicName)) : ?>
                            <span class="cnm-u-x5ef3be cnm-u-x87cb09 cnm-u-x0f6b1e cnm-u-x7a4594 cnm-u-xc53472 cnm-u-x59f7bc cnm-u-font-bold">
                                Sub-topic: <?php echo esc_html($attempt->subTopicName); ?>
                            </span>
                        <?php endif; ?>
                        <?php if ($attempt->isManual && $attempt->testScope === 'full_syllabus') : ?>
                            <span class="cnm-u-x0cda5b cnm-u-xf463ec cnm-u-x21b55e cnm-u-x7a4594 cnm-u-xc53472 cnm-u-x59f7bc cnm-u-font-bold">
                                Scope: Full Syllabus (<?php echo esc_html($attempt->subjectStream ?: 'JEE'); ?>)
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- Subject Marks Breakdown layout improvements -->
                    <?php if ($attempt->testScope === 'full_syllabus') : ?>
                        <div class="cnm-u-xf9a8b1 cnm-u-x87cb09 cnm-u-xf9fa07 cnm-u-x0acd09 cnm-u-mb-6">
                            <h3 class="cnm-u-xeefff2 cnm-u-x6b1af0 cnm-u-xbbd2b8 cnm-u-mb-5 cnm-u-x4342a5 cnm-u-x5db9ed">Subject Marks Breakdown</h3>
                            <div class="cnm-u-grid cnm-u-x59cd03 cnm-u-gap-5">
                                <div class="cnm-u-xe3eb56 cnm-u-xeb850d cnm-u-x872b66 cnm-u-x76ed9a">
                                    <span class="cnm-u-xe9e0e4 cnm-u-xbf4b67 cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Physics</span>
                                    <strong class="cnm-u-x4ef9d2 cnm-u-xbbd2b8"><?php echo esc_html($attempt->physicsMarks); ?></strong>
                                </div>
                                <div class="cnm-u-xe3eb56 cnm-u-xeb850d cnm-u-x872b66 cnm-u-x76ed9a">
                                    <span class="cnm-u-xe9e0e4 cnm-u-xbf4b67 cnm-u-block cnm-u-mb-1 cnm-u-font-semi">Chemistry</span>
                                    <strong class="cnm-u-x4ef9d2 cnm-u-xbbd2b8"><?php echo esc_html($attempt->chemistryMarks); ?></strong>
                                </div>
                                <div class="cnm-u-xe3eb56 cnm-u-xeb850d cnm-u-x872b66 cnm-u-x76ed9a">
                                    <span class="cnm-u-xe9e0e4 cnm-u-xbf4b67 cnm-u-block cnm-u-mb-1 cnm-u-font-semi">
                                        <?php echo $attempt->subjectStream === 'NEET' ? 'Biology' : 'Mathematics'; ?>
                                    </span>
                                    <strong class="cnm-u-x4ef9d2 cnm-u-xbbd2b8"><?php echo esc_html($attempt->mathBioMarks); ?></strong>
                                </div>
                                <div class="cnm-u-x805941 cnm-u-x27affa cnm-u-x872b66 cnm-u-x76ed9a">
                                    <span class="cnm-u-xe9e0e4 cnm-u-x38ae72 cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Total Score</span>
                                    <strong class="cnm-u-x4ef9d2 cnm-u-x38ae72"><?php echo esc_html($attempt->scoreObtained); ?> <span class="cnm-u-x7a4594 cnm-u-xbf4b67">/ <?php echo esc_html($attempt->maxScoreDisplay); ?></span></strong>
                                </div>
                                <div class="cnm-u-x11fb3b cnm-u-x57aa28 cnm-u-x872b66 cnm-u-x76ed9a">
                                    <span class="cnm-u-xe9e0e4 cnm-u-x08c79a cnm-u-block cnm-u-mb-1 cnm-u-font-bold">Percentage</span>
                                    <strong class="cnm-u-x4ef9d2 cnm-u-x08c79a"><?php echo esc_html(round($attempt->scorePercentage, 1)); ?>%</strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ($attempt->incorrectCount > 0) : ?>
                        <!-- Actionable Weakness detection widget linking to Refocus module -->
                        <div class="cnm-u-x0acd09 cnm-u-x94958c cnm-u-xdc332f cnm-u-xf9fa07 cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-u-flex-col cnm-u-justify-between cnm-u-x8a4b80">
                            <div class="cnm-u-flex cnm-u-gap-3 cnm-u-items-start">
                                <span class="cnm-u-x253abc cnm-u-x6b9c27">⚠️</span>
                                <div>
                                    <h4 class="cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-x8b328e cnm-u-m-0 cnm-u-x4342a5 cnm-u-x5db9ed">Knowledge Gaps Detected</h4>
                                    <p class="cnm-u-xad2a2a cnm-u-xdafa35 cnm-u-mt-2 cnm-u-x6dbc24">
                                        One or more concept items were flagged during this attempt. These topics have been registered as active knowledge gaps in your Weakness Radar.
                                    </p>
                                    <p class="cnm-u-x7a4594 cnm-u-xbf4b67 cnm-u-x54d32d cnm-u-x6dbc24 cnm-u-x419d9d cnm-u-xc27e65">
                                        <strong>Recommended Action:</strong> Launch a 25-minute Pomodoro block in <strong>REFOCUS</strong> targeting these specific subtopics to review notes, solve practice problems, and clear these gaps.
                                    </p>
                                </div>
                            </div>
                            <div class="cnm-u-mt-4 cnm-u-w-full cnm-u-text-right">
                                <a href="<?php echo esc_url(site_url('/refocus')); ?>" class="cnm-btn cnm-btn-primary cnm-u-x9f2af7 cnm-u-x452328 cnm-u-x7a4594 cnm-u-xe51076 cnm-u-x067d8a cnm-u-xbbd2b8 cnm-u-x6b1af0 cnm-u-xb08f71 cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-u-xbc605c cnm-u-x8410c9 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-x5625f5 cnm-u-x37488e" onmouseover="this.style.background='#dc2626'; this.style.transform='translateY(-1px)';" onmouseout="this.style.background='#ef4444'; this.style.transform='translateY(0)';">
                                    Launch Refocus Timer →
                                </a>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="cnm-u-x0acd09 cnm-u-x11fb3b cnm-u-xfd0e18 cnm-u-xf9fa07 cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-u-xd42548">
                            <span class="cnm-u-x253abc cnm-u-x6b9c27">🎉</span>
                            <div>
                                <h4 class="cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-xf2aefd cnm-u-m-0 cnm-u-x4342a5 cnm-u-x5db9ed">Excellent Accuracy</h4>
                                <p class="cnm-u-xad2a2a cnm-u-x254d0c cnm-u-mt-2 cnm-u-x6dbc24">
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
