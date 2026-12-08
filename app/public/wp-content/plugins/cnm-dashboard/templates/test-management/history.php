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
                        <div class="eyebrow" style="color: #F2B84B; font-weight: 800;">REINFORCE + RISE · ACADEMIC PERFORMANCE ARCHIVE</div>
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
                        <span class="cnm-label-small" style="display: block; margin-bottom: 6px; color: #93A3B8;">Total Tests</span>
                        <span class="cnm-stat-number cnm-gold-purple-gradient" style="margin-bottom: 0; font-size: 30px; font-weight: 900; line-height: 1.1;"><?php echo esc_html($summary->totalTestsTaken); ?></span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 6px; color: #93A3B8;">Average Score</span>
                        <span class="cnm-stat-number" style="color: #F2B84B; margin-bottom: 0; font-size: 30px; font-weight: 900; line-height: 1.1;"><?php echo esc_html(round($summary->averagePercentage, 1)); ?>%</span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 6px; color: #93A3B8;">Highest Score</span>
                        <span class="cnm-stat-number" style="color: #4ADE80; margin-bottom: 0; font-size: 30px; font-weight: 900; line-height: 1.1;"><?php echo esc_html(round($summary->highestScore, 1)); ?><span style="font-size: 15px; color: #93A3B8;">%</span></span>
                    </div>
                    <div class="cnm-card cnm-glass-card cnm-test-stat-card">
                        <span class="cnm-label-small" style="display: block; margin-bottom: 6px; color: #93A3B8;">Latest Test Date</span>
                        <span class="cnm-stat-number" style="color: #F4F7FC; margin-bottom: 0; font-size: 19px; font-weight: 800; line-height: 1.5;"><?php echo esc_html($summary->latestTestDate !== '0000-00-00' && $summary->latestTestDate !== 'N/A' ? $summary->latestTestDate : 'N/A'); ?></span>
                    </div>
                </div>

                <!-- Attempts History List -->
                <div class="cnm-card cnm-glass-card" style="width: 100%; padding: 0; overflow: hidden; border: 1px solid #22314A; box-sizing: border-box;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; padding: 18px 20px; border-bottom: 1px solid #22314A; background: rgba(8, 15, 29, 0.55);">
                        <h2 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 16px; font-weight: 800;">Attempts Logs</h2>
                        <span class="cnm-label-small" style="color: #93A3B8; text-transform: none; letter-spacing: 0; font-size: 11.5px;">Sorted by Date (Recent First)</span>
                    </div>

                    <?php if (empty($history)) : ?>
                        <div style="padding: 48px 20px; text-align: center; color: #93A3B8;">
                            <span style="font-size: 36px; display: block; margin-bottom: 10px;">📊</span>
                            <p class="cnm-text-body" style="color: #F4F7FC; font-weight: 800; font-size: 16px; margin-bottom: 6px;">NO TEST RESULTS YET</p>
                            <p class="cnm-label-small" style="max-width: 460px; margin: 0 auto 16px; text-transform: none; letter-spacing: 0; color: #93A3B8; line-height: 1.55; font-size: 13px;">Log your first test result to start building your performance history and trajectory curve.</p>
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
                                        <th style="text-align: right;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($history as $row) : ?>
                                        <tr>
                                            <td style="font-weight: 600; color: #F4F7FC; white-space: nowrap;">
                                                <?php echo esc_html($row->attemptDate); ?>
                                            </td>
                                            <td>
                                                <span style="color: #F4F7FC; font-weight: 700; display: block; font-size: 13.5px;"><?php echo esc_html($row->testName); ?></span>
                                                <span style="font-size: 11px; color: #93A3B8; display: block; margin-top: 4px; font-weight: 600;">
                                                    <?php echo esc_html($row->testType); ?> &bull; <?php echo esc_html($row->examType); ?> &bull; <?php echo esc_html($row->testSource); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($row->subTopicName)) : ?>
                                                    <span style="font-size: 12px; color: #BBC7D8; display: block; line-height: 1.4;">
                                                        Sub-topic: <strong style="color: #F4F7FC; font-weight: 600;"><?php echo esc_html($row->subTopicName); ?></strong>
                                                    </span>
                                                <?php elseif ($row->isManual && $row->testScope === 'full_syllabus') : ?>
                                                    <span style="font-size: 12px; color: #BBC7D8; display: block; line-height: 1.4;">
                                                        Scope: <strong style="color: #F4F7FC; font-weight: 600;">Full Syllabus (<?php echo esc_html($row->subjectStream); ?>)</strong>
                                                    </span>
                                                <?php elseif ($row->isManual && $row->testScope === 'subject_test') : ?>
                                                    <span style="font-size: 12px; color: #BBC7D8; display: block; line-height: 1.4;">
                                                        Subject: <strong style="color: #F4F7FC; font-weight: 600;"><?php echo esc_html($row->subjectName); ?></strong>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td style="white-space: nowrap;">
                                                <span style="color: #F4F7FC; font-weight: 800; display: block; font-size: 13.5px;"><?php echo esc_html($row->scoreObtained); ?> / <?php echo esc_html($row->maxScoreDisplay); ?></span>
                                                <span style="font-size: 12px; font-weight: 700; color: #F2B84B; display: block; margin-top: 2px;"><?php echo esc_html(round($row->scorePercentage, 1)); ?>%</span>
                                            </td>
                                            <td style="text-align: right; white-space: nowrap;">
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
