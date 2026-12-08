<?php
/**
 * Template: Test Attempts History (Dual-mode: Embedded in #page-test-history or Standalone /tests/history)
 */
$isEmbedded = !empty($is_embedded);
$backHref = $isEmbedded ? '#practice' : esc_url(site_url('/dashboard#practice'));
$addTestHref = $isEmbedded ? '#add-test' : esc_url(site_url('/dashboard#add-test'));
?>
<?php if (!$isEmbedded): ?>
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
<?php endif; ?>

            <div class="cnm-test-mgmt-shell">
                <div class="cnm-test-mgmt-hero">
                    <div>
                        <div class="eyebrow cnm-u-text-gold cnm-fw-extrabold">REINFORCE + RISE · ACADEMIC PERFORMANCE ARCHIVE</div>
                        <h1 class="cnm-test-mgmt-title">Test History &amp; Score Analysis</h1>
                        <p class="cnm-test-mgmt-sub">Review past test attempts, subject score breakdowns, and launch deep-dive autopsies or 4-quadrant analytics.</p>
                    </div>
                    <div class="cnm-test-mgmt-actions">
                        <a href="<?php echo esc_url((string) $backHref); ?>" data-target="practice" onclick="if(window.cnmNavigateTo && document.getElementById('page-practice')){window.cnmNavigateTo('practice');return false;}" class="cnm-rh-btn cnm-rh-btn-secondary">
                            &larr; Practice Hub
                        </a>
                        <a href="<?php echo esc_url(site_url('/dashboard/rise/analytics')); ?>" class="cnm-rh-btn cnm-rh-btn-secondary">
                            📈 4-Quadrant Analytics &nearr;
                        </a>
                        <a href="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>" class="cnm-rh-btn cnm-rh-btn-secondary">
                            🔬 Mock Autopsy &nearr;
                        </a>
                        <?php 
                        $authz = \CNM\Dashboard\App\Container::getInstance()->make(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
                        if ($authz->hasRole('student')) : 
                        ?>
                            <a href="<?php echo esc_url((string) $addTestHref); ?>" data-target="add-test" onclick="if(window.cnmNavigateTo && document.getElementById('page-add-test')){window.cnmNavigateTo('add-test');return false;}" class="cnm-rh-btn cnm-rh-btn-primary">
                                + Log Test Result
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Analytical summary stats cards -->
                <div class="cnm-test-stats-grid">
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small cnm-u-block cnm-mb-2 cnm-u-color-muted">Total Tests</span>
                        <span class="cnm-stat-number cnm-gold-purple-gradient cnm-u-mb-0 cnm-fs-4xl cnm-fw-black cnm-leading-none"><?php echo esc_html($summary->totalTestsTaken); ?></span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small cnm-u-block cnm-mb-2 cnm-u-color-muted">Average Score</span>
                        <span class="cnm-stat-number cnm-u-text-gold cnm-u-mb-0 cnm-fs-4xl cnm-fw-black cnm-leading-none"><?php echo esc_html(round($summary->averagePercentage, 1)); ?>%</span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small cnm-u-block cnm-mb-2 cnm-u-color-muted">Highest Score</span>
                        <span class="cnm-stat-number cnm-text-success cnm-u-mb-0 cnm-fs-4xl cnm-fw-black cnm-leading-none"><?php echo esc_html(round($summary->highestScore, 1)); ?><span class="cnm-fs-body cnm-u-color-muted">%</span></span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small cnm-u-block cnm-mb-2 cnm-u-color-muted">Latest Test Date</span>
                        <span class="cnm-stat-number cnm-u-color-primary cnm-u-mb-0 cnm-fs-xl cnm-fw-extrabold cnm-leading-normal"><?php echo esc_html($summary->latestTestDate !== '0000-00-00' && $summary->latestTestDate !== 'N/A' ? $summary->latestTestDate : 'N/A'); ?></span>
                    </div>
                </div>

                <!-- Attempts History List -->
                <div class="cnm-card cnm-glass-card cnm-u-w-full cnm-p-0 cnm-overflow-hidden cnm-border cnm-box-border">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2 cnm-pad-card cnm-border-b cnm-bg-inset">
                        <h2 class="cnm-title-section cnm-text-gradient cnm-u-m-0 cnm-fs-lg cnm-fw-extrabold">Attempts Logs</h2>
                        <span class="cnm-label-small cnm-u-color-muted cnm-normal-case cnm-tracking-normal cnm-fs-xs">Sorted by Date (Recent First)</span>
                    </div>

                    <?php if (empty($history)) : ?>
                        <div class="cnm-pad-card-lg cnm-u-text-center cnm-u-color-muted">
                            <span class="cnm-fs-hero cnm-u-block cnm-mb-2">📊</span>
                            <p class="cnm-text-body cnm-u-color-primary cnm-fw-extrabold cnm-fs-lg cnm-mb-2">NO TEST RESULTS YET</p>
                            <p class="cnm-label-small cnm-max-w-sm cnm-mx-auto cnm-mb-4 cnm-normal-case cnm-tracking-normal cnm-u-color-muted cnm-leading-normal cnm-fs-md">Log your first test result to start building your performance history and trajectory curve.</p>
                            <a href="<?php echo esc_url((string) $addTestHref); ?>" data-target="add-test" onclick="if(window.cnmNavigateTo && document.getElementById('page-add-test')){window.cnmNavigateTo('add-test');return false;}" class="cnm-rh-btn cnm-rh-btn-primary">+ Log Your First Test &rarr;</a>
                        </div>
                    <?php else : ?>
                        <div class="cnm-test-history-table-wrap">
                            <table class="cnm-test-history-table">
                                <thead>
                                    <tr>
                                        <th>Attempt Date</th>
                                        <th>Test Details</th>
                                        <th>Syllabus Target</th>
                                        <th>Score</th>
                                        <th class="cnm-u-text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $row) : ?>
                                        <tr>
                                            <td class="cnm-u-font-semi cnm-u-color-primary cnm-nowrap">
                                                <?php echo esc_html($row->attemptDate); ?>
                                            </td>
                                            <td>
                                                <span class="cnm-u-color-primary cnm-u-font-bold cnm-u-block cnm-fs-md"><?php echo esc_html($row->testName); ?></span>
                                                <span class="cnm-fs-xs cnm-u-color-muted cnm-u-block cnm-u-mt-1 cnm-u-font-semi">
                                                    <?php echo esc_html($row->testType); ?> &bull; <?php echo esc_html($row->examType); ?> &bull; <?php echo esc_html($row->testSource); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($row->subTopicName)) : ?>
                                                    <span class="cnm-fs-sm cnm-text-secondary cnm-u-block cnm-u-leading-14">
                                                        Sub-topic: <strong class="cnm-u-color-primary cnm-u-font-semi"><?php echo esc_html($row->subTopicName); ?></strong>
                                                    </span>
                                                <?php elseif ($row->isManual && $row->testScope === 'full_syllabus') : ?>
                                                    <span class="cnm-fs-sm cnm-text-secondary cnm-u-block cnm-u-leading-14">
                                                        Scope: <strong class="cnm-u-color-primary cnm-u-font-semi">Full Syllabus (<?php echo esc_html($row->subjectStream); ?>)</strong>
                                                    </span>
                                                <?php elseif ($row->isManual && $row->testScope === 'subject_test') : ?>
                                                    <span class="cnm-fs-sm cnm-text-secondary cnm-u-block cnm-u-leading-14">
                                                        Subject: <strong class="cnm-u-color-primary cnm-u-font-semi"><?php echo esc_html($row->subjectName); ?></strong>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="cnm-nowrap">
                                                <span class="cnm-u-color-primary cnm-fw-extrabold cnm-u-block cnm-fs-md"><?php echo esc_html($row->scoreObtained); ?> / <?php echo esc_html($row->maxScoreDisplay); ?></span>
                                                <span class="cnm-fs-sm cnm-u-font-bold cnm-u-text-gold cnm-u-block cnm-mt-1"><?php echo esc_html(round($row->scorePercentage, 1)); ?>%</span>
                                            </td>
                                            <td class="cnm-u-text-right cnm-nowrap">
                                                <a href="<?php echo esc_url(site_url('/dashboard/tests/' . $row->scoreId)); ?>" class="cnm-btn-view-scorecard">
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

<?php if (!$isEmbedded): ?>
        </main>
    </div>
</div>
<?php endif; ?>
