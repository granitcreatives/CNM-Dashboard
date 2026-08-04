<?php
/**
 * CNM Student OS - Student Dashboard Overview View Layout
 * Mapped to DashboardDTO View Model.
 */
?>
<div class="cnm-app-wrapper">
<?php
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$showRise = $authz->hasStudentProductAccess($dto->studentId, 'rise');
$showRewire = $authz->hasStudentProductAccess($dto->studentId, 'rewire');
$showRefocus = $authz->hasStudentProductAccess($dto->studentId, 'refocus');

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
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'dashboard']); ?>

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
                        $level = (int) floor(sqrt($dto->totalXp) / 10) + 1;
                        if ($targetExam):
                        ?>
                        <span class="cnm-profile-exam">Target: <?php echo esc_html($targetExam); ?> | Lvl <?php echo $level; ?></span>
                        <?php else: ?>
                        <span class="cnm-profile-exam" style="color: var(--primary-gold); font-weight: bold;">Lvl <?php echo $level; ?> | <?php echo number_format($dto->totalXp); ?> XP</span>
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
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                            <div>
                                <h2 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome back, <?php echo esc_html($dto->userName); ?></h2>
                                <span class="cnm-label-small cnm-badge-purple" style="padding: 6px 12px; border-radius: var(--button-radius);"><?php echo esc_html($dto->userRoleLabel); ?></span>
                            </div>
                            <?php if ($showRise || $showRefocus): ?>
                            <button id="btn-open-study-modal" class="cnm-btn" style="background: var(--primary-gold); color: #000; font-weight: 700; border: none; border-radius: 4px; padding: 8px 16px; cursor: pointer; font-family: inherit; font-size: 13px;">
                                + Log Study Session
                            </button>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($showRise): ?>
                        <?php if (!$dto->readinessUnlocked): ?>
                        <!-- Locked State for Readiness Score -->
                        <div style="display: flex; flex-direction: column; gap: 20px; padding: 20px 0;">
                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 20px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: var(--card-radius); padding: 20px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 16px; min-width: 280px; flex: 1;">
                                    <div style="width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(212,175,55,0.1); border: 1px solid rgba(212,175,55,0.3); color: var(--primary-gold); font-size: 20px; flex-shrink: 0;">
                                        🔒
                                    </div>
                                    <div>
                                        <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--text-primary);">Your Readiness Score is not ready yet</h3>
                                        <p style="margin: 4px 0 0 0; font-size: 13px; color: var(--text-secondary); line-height: 1.4;">We need a little more data before we can calculate your score. Complete the steps below to unlock it.</p>
                                    </div>
                                </div>
                                <div style="text-align: right; min-width: 120px;">
                                    <span class="cnm-label-small" style="display: block;">Data Confidence</span>
                                    <span style="font-size: 20px; font-weight: 700; color: var(--primary-purple);"><?php echo esc_html($dto->confidenceScore); ?>%</span>
                                    <span class="cnm-badge-purple" style="display: inline-block; font-size: 10px; padding: 2px 6px; border-radius: 4px; margin-top: 4px;"><?php echo esc_html($dto->confidenceStatus); ?></span>
                                </div>
                            </div>

                            <div>
                                <h4 style="margin: 0 0 12px 0; font-size: 14px; font-weight: 600; color: var(--text-primary);">Complete these steps to unlock your Readiness Score:</h4>
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                                    <!-- Tests Requirement -->
                                    <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $dto->testsCount >= 5 ? 'rgba(52,211,153,0.3)' : 'var(--border-color)'; ?>; border-radius: 8px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                            <span style="font-size: 13px; font-weight: 600; color: <?php echo $dto->testsCount >= 5 ? 'var(--primary-emerald)' : 'var(--text-primary)'; ?>;">
                                                <?php echo $dto->testsCount >= 5 ? '✓' : '○'; ?> Diagnostic Tests
                                            </span>
                                            <span style="font-size: 12px; color: var(--text-secondary);"><?php echo min(5, $dto->testsCount); ?>/5</span>
                                        </div>
                                        <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 3px; overflow: hidden;">
                                            <div style="width: <?php echo min(100, ($dto->testsCount / 5) * 100); ?>%; height: 100%; background: <?php echo $dto->testsCount >= 5 ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;"></div>
                                        </div>
                                    </div>

                                    <!-- Focus Sessions Requirement -->
                                    <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $dto->focusCount >= 5 ? 'rgba(52,211,153,0.3)' : 'var(--border-color)'; ?>; border-radius: 8px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                            <span style="font-size: 13px; font-weight: 600; color: <?php echo $dto->focusCount >= 5 ? 'var(--primary-emerald)' : 'var(--text-primary)'; ?>;">
                                                <?php echo $dto->focusCount >= 5 ? '✓' : '○'; ?> Focus Sessions
                                            </span>
                                            <span style="font-size: 12px; color: var(--text-secondary);"><?php echo min(5, $dto->focusCount); ?>/5</span>
                                        </div>
                                        <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 3px; overflow: hidden;">
                                            <div style="width: <?php echo min(100, ($dto->focusCount / 5) * 100); ?>%; height: 100%; background: <?php echo $dto->focusCount >= 5 ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;"></div>
                                        </div>
                                    </div>

                                    <!-- Active Days Requirement -->
                                    <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $dto->activeStudyDays >= 7 ? 'rgba(52,211,153,0.3)' : 'var(--border-color)'; ?>; border-radius: 8px;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                                            <span style="font-size: 13px; font-weight: 600; color: <?php echo $dto->activeStudyDays >= 7 ? 'var(--primary-emerald)' : 'var(--text-primary)'; ?>;">
                                                <?php echo $dto->activeStudyDays >= 7 ? '✓' : '○'; ?> Evidence Collected
                                            </span>
                                            <span style="font-size: 12px; color: var(--text-secondary);"><?php echo min(7, $dto->activeStudyDays); ?> / 7 Active Study Days</span>
                                        </div>
                                        <div style="height: 6px; background: rgba(255,255,255,0.05); border-radius: 3px; overflow: hidden;">
                                            <div style="width: <?php echo min(100, ($dto->activeStudyDays / 7) * 100); ?>%; height: 100%; background: <?php echo $dto->activeStudyDays >= 7 ? 'var(--primary-emerald)' : 'var(--primary-gold)'; ?>;"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <p class="cnm-text-body" style="margin-bottom: 12px;">Here is your current Readiness Score and predicted rank.</p>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; width: 100%;">
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <span class="cnm-label-small">Readiness Score</span>
                                <span class="cnm-stat-number cnm-gold-purple-gradient" style="margin-bottom: 0; font-size: 32px;"><?php echo esc_html($dto->readinessScore) . '%'; ?></span>
                            </div>
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <span class="cnm-label-small">Readiness Tier</span>
                                <span class="cnm-stat-number" style="font-size: 24px; color: var(--primary-emerald); margin-bottom: 0;"><?php echo esc_html($dto->readinessTier); ?></span>
                            </div>
                            <div style="padding: 20px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: var(--card-radius); display: flex; flex-direction: column; gap: 8px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                    <span class="cnm-label-small">Data Confidence</span>
                                    <span class="cnm-badge-purple" style="font-size: 9px; padding: 2px 6px; border-radius: 4px;"><?php echo esc_html($dto->confidenceStatus); ?></span>
                                </div>
                                <span class="cnm-stat-number" style="font-size: 24px; color: var(--primary-gold); margin-bottom: 0;"><?php echo esc_html($dto->confidenceScore); ?>%</span>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <?php if ($showRise): ?>
                    <!-- Section B. Predicted Rank Card -->
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->predictedRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">Keep building data to unlock your predicted rank</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 7 tests, 10 focus sessions, and 14 active study days first.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 7 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 7 ? '✓' : '○'; ?> 7 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/7</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 10 ? '✓' : '○'; ?> 10 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 14 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 14 ? '✓' : '○'; ?> 14 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/14</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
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
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->potentialRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">A little more data is needed</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 10 tests, 20 focus sessions, and 21 active study days to unlock.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 10 ? '✓' : '○'; ?> 10 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 20 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 20 ? '✓' : '○'; ?> 20 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/20</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 21 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 21 ? '✓' : '○'; ?> 21 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/21</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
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
                                <p class="cnm-text-body" style="font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">Days in a row</p>
                                <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0;">Keep studying every day to protect your streak.</p>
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
                                <span class="cnm-label-small">Last Reflection</span>
                                <?php 
                                    $latestDump = !empty($dto->recentBrainDumps) ? $dto->recentBrainDumps[0] : null;
                                    $latestDumpText = $latestDump ? esc_html($latestDump['reflection_text']) : 'No reflection written yet.';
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
                                    <p class="cnm-text-body" style="font-weight: 600; color: <?php echo $latestDump ? (($latestDumpStress === 'High') ? 'var(--color-danger)' : 'var(--primary-emerald)') : 'var(--text-muted)'; ?>; margin-top: 2px;"><?php echo $latestDump ? (($latestDumpStress === 'High') ? 'Stressed' : 'Healthy') : 'N/A'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section D. Daily Missions Checklist -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Daily Missions Checklist</h3>
                            <?php
                                $missionCount = count($dto->dailyMissions);
                                if ($missionCount === 0) {
                                    $badgeText = "No Missions Generated";
                                } elseif ($missionCount === 1) {
                                    $badgeText = "Today's 1 Mission";
                                } else {
                                    $badgeText = sprintf("Today's %d Missions", $missionCount);
                                }
                            ?>
                            <span class="cnm-label-small cnm-badge-gold" style="padding: 4px 10px; border-radius: var(--button-radius);"><?php echo esc_html($badgeText); ?></span>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 8px;">
                            <?php if (empty($dto->dailyMissions)): ?>
                                <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.005);">
                                    <p class="cnm-text-body" style="color: var(--text-muted); margin-bottom: 0;">No study tasks for today. Your planner will fill this in automatically.</p>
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
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.005);">
                                        <p class="cnm-text-body" style="color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.005);">
                                        <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">All Subject Nodes Optimal</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">No diagnostic weaknesses detected. Keep taking practice tests to maintain proficiency.</p>
                                    </div>
                                <?php endif; ?>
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
                    <?php endif; ?>

                    <?php if (!$showRise): ?>
                    <!-- Welcome Box for REWIRE/REFOCUS only students -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; padding: 40px 28px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px; min-height: 250px;">
                        <span style="font-size: 48px;">🚀</span>
                        <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome to CNM Student OS</h3>
                        <p class="cnm-text-body" style="color: var(--text-secondary); max-width: 500px; line-height: 1.6; margin: 0; font-size: 14px;">
                            Your learning profile is initialized. Use the sidebar to access your provisioned modules:
                            <?php 
                            $prods = [];
                            if ($showRewire) $prods[] = '<strong style="color: var(--primary-gold);">REWIRE</strong>';
                            if ($showRefocus) $prods[] = '<strong style="color: var(--primary-purple);">REFOCUS</strong>';
                            echo implode(' and ', $prods);
                            ?>.
                        </p>
                    </div>
                    <?php endif; ?>

                </div>
            </div>

            <!-- REFOCUS -> Learning Ledger Page View (Version 2) -->
            <div class="cnm-content-page" id="page-refocus-ledger" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>
            <!-- Alias container for hash compatibility -->
            <div class="cnm-content-page" id="page-journey" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>

            <!-- REFOCUS Tools Containers -->
            <div class="cnm-content-page" id="page-refocus-rank-snapshot" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-snapshot', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-blueprint" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/blueprint', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-power-planner" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/power-planner', ['dto' => $dto]); ?>
            </div>

            <!-- Daily Missions page container for REFOCUS route alias -->
            <div class="cnm-content-page" id="page-refocus-missions" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <!-- REFOCUS Focus Block Launcher Container -->
            <div class="cnm-content-page" id="page-refocus" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/focus-block', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-focus-block" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/focus-block', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-autopsy" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/mock-autopsy', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-streak" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/streak-engine', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-confidence" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/confidence-dashboard', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-xp" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-xp', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-win-vault" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/win-vault', ['dto' => $dto]); ?>
            </div>

            <?php if ($showRise): ?>
            <!-- RISE Score Page -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <?php echo cnm_view('dashboard/rise/exam-readiness', ['dto' => $dto]); ?>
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
                            <?php if (empty($dto->stressHistory)): ?>
                                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 150px; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.005); text-align: center; padding: 16px;">
                                    <p class="cnm-text-body" style="color: var(--text-muted); font-size: 13px; margin: 0;">No cognitive stress logs recorded this week.</p>
                                </div>
                            <?php else: ?>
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
                            <?php endif; ?>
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
                        <?php if (strtoupper(trim($dto->stressLevel)) === 'N/A'): ?>
                            <p class="cnm-text-body" style="font-size: 13px;">No stress history available yet.</p>
                        <?php else: ?>
                            <p class="cnm-text-body" style="font-size: 13px;">Consistently stable, displaying healthy emotional resilience trends.</p>
                        <?php endif; ?>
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
                        <div id="braindump-history-container" style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;"></div>
                        <div id="braindump-history-pagination" style="display: none; padding-top: 12px; margin-top: 12px; border-top: 1px solid var(--border-color);"></div>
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
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <!-- Weakness Radar Page -->
            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Radar Polygon graph visualization -->
                    <?php if ($dto->testsCount === 0) : ?>
                        <!-- State 1: No Tests -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🎯</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.25); color: var(--primary-gold); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Status: Collecting Data</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Take your first test to generate your personalized weakness map.
                            </p>
                        </div>
                    <?php elseif (empty($dto->activeWeaknesses)) : ?>
                        <!-- State 2: Tests Logged but No Weaknesses -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🌟</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.25); color: var(--primary-emerald); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">No Active Knowledge Gaps Detected</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Great job! Your subject nodes are optimal. Keep taking mock tests to monitor performance.
                            </p>
                        </div>
                    <?php else : ?>
                        <!-- State 3: Weaknesses Exist -->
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
                    <?php endif; ?>

                    <!-- active weaknesses nodes list -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Academic Remediation Queue</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">Radar Sweep Clean</p>
                                    </div>
                                <?php endif; ?>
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

                    <!-- Improvement Recommendations (dynamically generated from active weaknesses) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Improvement Recommendations</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--primary-emerald); font-weight: 600;">No active gaps to remediate. Keep your streak going.</p>
                                    </div>
                                <?php endif; ?>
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
                </div>
            </div>

            <?php endif; ?>

            <?php if ($showRewire || true): ?>
            <!-- REWIRE Page: Mission Launch Command Center -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/mission-launch', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Bug Tracker Software Issue Engine -->
            <div class="cnm-content-page" id="page-rewire-bugs" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/bug-tracker', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Power Zone Mental OS -->
            <div class="cnm-content-page" id="page-rewire-power-zone" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/power-zone', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Reset Engine Mental Recovery Room -->
            <div class="cnm-content-page" id="page-rewire-reset" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/reset-engine', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Operator Profile Identity Dashboard -->
            <div class="cnm-content-page" id="page-rewire-operator" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/operator-profile', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Progress Radar Growth Intelligence -->
            <div class="cnm-content-page" id="page-rewire-radar" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/progress-radar', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Emergency Mode Momentum Protection System -->
            <div class="cnm-content-page" id="page-rewire-emergency" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/emergency-mode', ['dto' => $dto]); ?>
            </div>
            <?php endif; ?>

            <?php if ($showRise): ?>
            <!-- RISE Page -->
            <div class="cnm-content-page" id="page-rise" style="display:none;">
                <?php
                global $wpdb;
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $today_date = date('Y-m-d');
                $has_completed_rise_today = false;
                $today_rise_entry = null;

                try {
                    $today_rise_entry = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$table_rise} WHERE student_id = %d AND logged_date = %s LIMIT 1",
                        $dto->studentId,
                        $today_date
                    ));
                    if ($today_rise_entry) {
                        $has_completed_rise_today = true;
                    }
                } catch (\Exception $e) {
                    error_log("Failed to query RISE completion: " . $e->getMessage());
                }
                ?>

                <div class="cnm-cards-grid" style="grid-template-columns: repeat(3, 1fr); gap: 24px; width: 100%;">
                    
                    <!-- Section A. Progress Summary Card (span 2) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; display: flex; flex-direction: column; gap: 16px; justify-content: center; width: 100%;">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px;">RISE Habit Compliance</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Track your daily routines and check off habits to build momentum.</p>
                            </div>
                            <div style="font-size: 32px; filter: drop-shadow(0 0 10px rgba(212,175,55,0.4));">🔥</div>
                        </div>

                        <!-- Progress Summary -->
                        <div style="margin-top: 8px; width: 100%;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span class="cnm-label-small" style="color: var(--text-primary);">Routines Completed</span>
                                <span id="rise-routines-ratio" class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700;">
                                    <?php
                                    $completedCount = 0;
                                    if ($has_completed_rise_today && $today_rise_entry) {
                                        if ($today_rise_entry->morning_routine_completed) $completedCount++;
                                        if ($today_rise_entry->study_routine_completed) $completedCount++;
                                        if ($today_rise_entry->evening_routine_completed) $completedCount++;
                                    }
                                    echo $completedCount;
                                    ?> / 3 Routines Done
                                </span>
                            </div>
                            <div class="cnm-progress-bar" style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; width: 100%;">
                                <div id="rise-progress-fill" class="cnm-progress-fill" style="width: <?php echo ($completedCount / 3) * 100; ?>%; background: var(--primary-gold); height: 100%; transition: width 0.3s ease;"></div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 16px; margin-top: 8px;">
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->consistencyRate); ?>% Weekly Compliance</span>
                            <?php if ($dto->streakCount > 0): ?>
                                <span class="cnm-trend-indicator cnm-badge-gold">Streak Active</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section C. Streak Metrics Card (span 1) -->
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 12px; width: 100%;">
                        <span class="cnm-label-small">Current Consecutive Streak</span>
                        <div class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 40px; font-weight: 800; line-height: 1; margin: 4px 0;">
                            <?php echo esc_html($dto->streakCount); ?> Days
                        </div>
                        <p class="cnm-text-body" style="font-size: 11px; margin: 0; color: var(--text-secondary); line-height: 1.4;">
                            <?php echo $dto->freezeCardsLeft; ?> Streak Freezes left. Logs protect streaks from resets.
                        </p>
                    </div>

                    <!-- Daily Tracker Forms -->
                    <div style="grid-column: span 3; width: 100%;">
                        
                        <?php if ($has_completed_rise_today && $today_rise_entry): ?>
                            <!-- Completion State -->
                            <div class="cnm-card cnm-glass-card" style="padding: 40px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 20px; width: 100%;">
                                <div style="width: 70px; height: 70px; border-radius: 50%; background: rgba(16, 185, 129, 0.1); border: 2px solid var(--primary-emerald); display: flex; align-items: center; justify-content: center; box-shadow: 0 0 20px rgba(16, 185, 129, 0.2);">
                                    <svg viewBox="0 0 24 24" style="width: 36px; height: 36px; fill: var(--primary-emerald);">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 20px; font-weight: 800;">RISE Tracker Logged</h3>
                                    <p class="cnm-text-body" style="font-size: 14px; margin-top: 8px; color: var(--text-secondary);">Your daily preparation metrics for <?php echo esc_html($today_date); ?> have been saved.</p>
                                </div>

                                <div style="display: flex; gap: 16px; margin-top: 8px;">
                                    <button id="btn-toggle-rise-review" class="cnm-btn cnm-btn-secondary" style="font-size: 13px; height: 40px;">Review Checklist Log</button>
                                    <button id="btn-edit-rise" class="cnm-btn cnm-btn-primary" style="font-size: 13px; height: 40px;">Update Tracker</button>
                                </div>

                                <!-- Review Log Details -->
                                <div id="rise-log-review" style="display: none; width: 100%; border-top: 1px solid var(--border-color); padding-top: 24px; margin-top: 12px; text-align: left; flex-direction: column; gap: 20px;">
                                    <!-- Routines Checks -->
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; width: 100%;">
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Morning Routine</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->morning_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->morning_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Study Habits</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->study_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->study_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Evening Reflection</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->evening_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->evening_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Sliders Summary -->
                                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; width: 100%; border: 1px solid var(--border-color); padding: 20px; border-radius: var(--input-radius); background: rgba(0,0,0,0.15);">
                                        <div style="text-align: center;">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Confidence</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->confidence_score; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Readiness</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->self_reported_readiness; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Study Rating</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->study_performance_rating; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Manual Focus</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo number_format((float) $today_rise_entry->focus_hours_manual, 1); ?>h</p>
                                        </div>
                                    </div>

                                    <div>
                                        <span class="cnm-label-small">Preparation State</span>
                                        <p class="cnm-text-body" style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-top: 4px;"><?php echo esc_html($today_rise_entry->exam_state); ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Form Wrapper -->
                        <div id="rise-form-card" class="cnm-card cnm-glass-card" style="padding: 28px; display: <?php echo $has_completed_rise_today ? 'none' : 'flex'; ?>; flex-direction: column; gap: 24px; width: 100%;">
                            <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 16px; width: 100%;">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px; font-weight: 700;">RISE Daily Preparation Check-in</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Log checklist updates and state ratings for today's routines.</p>
                            </div>

                            <form id="rise-tracker-form" style="display: flex; flex-direction: column; gap: 24px; width: 100%;">
                                <!-- Checklist Sections (Grid) -->
                                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; width: 100%;">
                                    <!-- Morning Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Morning Routine</span>
                                            <input type="checkbox" id="morning_routine_completed" name="morning_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->morning_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Review daily study plan & tasks</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Organize study desk & clear clutter</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete morning mindfulness/breathing</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Study Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Study Habits</span>
                                            <input type="checkbox" id="study_routine_completed" name="study_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->study_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete at least 1 focus/Pomodoro block</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Block phone notifications & distractors</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Log academic practice quiz questions</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Evening Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Evening Reflection</span>
                                            <input type="checkbox" id="evening_routine_completed" name="evening_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->evening_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete daily REWIRE framing check-in</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Plan tomorrow's study syllabus schedule</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Clear study area and power down setup</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- State Ratings Form Controls -->
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; width: 100%;">
                                    
                                    <!-- Left Column: Sliders -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Confidence Score -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="confidence_score" class="cnm-label-small" style="color: var(--text-primary);">Confidence Rating (1 - 10)</label>
                                                <span id="confidence_score_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="confidence_score" name="confidence_score" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Self Reported Readiness -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="self_reported_readiness" class="cnm-label-small" style="color: var(--text-primary);">Readiness Rating (1 - 10)</label>
                                                <span id="self_reported_readiness_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="self_reported_readiness" name="self_reported_readiness" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Study Performance Rating -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="study_performance_rating" class="cnm-label-small" style="color: var(--text-primary);">Study Performance Rating (1 - 10)</label>
                                                <span id="study_performance_rating_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="study_performance_rating" name="study_performance_rating" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>
                                    </div>

                                    <!-- Right Column: Focus Hours & Exam State -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Focus Hours -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="focus_hours_manual" class="cnm-label-small" style="color: var(--text-primary);">Manual Focus Session (Hours)</label>
                                            <input type="number" id="focus_hours_manual" name="focus_hours_manual" min="0" max="24" step="0.1" value="<?php echo $has_completed_rise_today ? number_format((float)$today_rise_entry->focus_hours_manual, 1) : '1.0'; ?>" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                        </div>

                                        <!-- Exam State -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="exam_state" class="cnm-label-small" style="color: var(--text-primary);">Current Exam State / Status</label>
                                            <select id="exam_state" name="exam_state" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                                <?php
                                                $activeState = $has_completed_rise_today ? $today_rise_entry->exam_state : 'On Track';
                                                $states = ['Optimal', 'On Track', 'Needs Review', 'Struggling'];
                                                foreach ($states as $state) {
                                                    $selected = ($activeState === $state) ? 'selected' : '';
                                                    echo "<option value='{$state}' {$selected}>{$state}</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" id="rise-submit-btn" class="cnm-btn cnm-btn-primary" style="margin-top: 8px; width: 100%; font-size: 14px; font-weight: 700; height: 48px;">
                                    Save Daily Prep Tracker
                                </button>
                            </form>
                        </div>
                    </div>

                <!-- RISE Prep Log History Archive -->
                <div class="cnm-card cnm-glass-card" style="margin-top: 24px; width: 100%;">
                    <div class="cnm-card-header">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Routines History Logs Archive</h3>
                    </div>
                    <div id="rise-history-container" style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;"></div>
                    <div id="rise-history-pagination" style="display: none; padding-top: 12px; margin-top: 12px; border-top: 1px solid var(--border-color);"></div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', () => {
                // Range display bindings
                const formSliders = [
                    { input: 'confidence_score', display: 'confidence_score_val' },
                    { input: 'self_reported_readiness', display: 'self_reported_readiness_val' },
                    { input: 'study_performance_rating', display: 'study_performance_rating_val' }
                ];

                formSliders.forEach(s => {
                    const inp = document.getElementById(s.input);
                    const disp = document.getElementById(s.display);
                    if (inp && disp) {
                        inp.addEventListener('input', () => {
                            disp.textContent = inp.value;
                        });
                    }
                });

                // Toggles for reviews & edits
                const btnReview = document.getElementById('btn-toggle-rise-review');
                const reviewBox = document.getElementById('rise-log-review');
                const btnEdit = document.getElementById('btn-edit-rise');
                const formCard = document.getElementById('rise-form-card');

                if (btnReview && reviewBox) {
                    btnReview.addEventListener('click', () => {
                        if (reviewBox.style.display === 'none') {
                            reviewBox.style.display = 'flex';
                            btnReview.textContent = 'Hide Review';
                        } else {
                            reviewBox.style.display = 'none';
                            btnReview.textContent = 'Review Checklist Log';
                        }
                    });
                }

                if (btnEdit && formCard) {
                    btnEdit.addEventListener('click', () => {
                        formCard.style.display = 'flex';
                        btnEdit.style.display = 'none';
                    });
                }

                // Form Submit Handler
                const form = document.getElementById('rise-tracker-form');
                const submitBtn = document.getElementById('rise-submit-btn');

                if (form) {
                    form.addEventListener('submit', (e) => {
                        e.preventDefault();

                        const payload = {
                            confidence_score: parseInt(document.getElementById('confidence_score').value),
                            self_reported_readiness: parseInt(document.getElementById('self_reported_readiness').value),
                            exam_state: document.getElementById('exam_state').value,
                            study_performance_rating: parseInt(document.getElementById('study_performance_rating').value),
                            focus_hours_manual: parseFloat(document.getElementById('focus_hours_manual').value),
                            morning_routine_completed: document.getElementById('morning_routine_completed').checked ? 1 : 0,
                            study_routine_completed: document.getElementById('study_routine_completed').checked ? 1 : 0,
                            evening_routine_completed: document.getElementById('evening_routine_completed').checked ? 1 : 0,
                            student_id: <?php echo $dto->studentId; ?>,
                            logged_date: '<?php echo $today_date; ?>'
                        };

                        if (isNaN(payload.focus_hours_manual) || payload.focus_hours_manual < 0) {
                            alert('Please enter a valid amount of focus hours (0 or greater).');
                            return;
                        }

                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Synchronizing...';

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Failed to submit RISE log.');
                            return data;
                        }))
                        .then(data => {
                            alert('RISE daily preparation tracker saved successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Sync failure: ' + err.message);
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Save Daily Prep Tracker';
                        });
                    });
                }
            });
            </script>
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
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-bottom:0; font-size:<?php echo $dto->readinessUnlocked ? '28px' : '13px'; ?>; line-height: 1.2;"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></p>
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
                            // Prefer share_token URL (secure, Phase 4). Fall back to secure monitoring_code.
                            global $wpdb;
                            $shareTokenRow = $wpdb->get_row($wpdb->prepare(
                                "SELECT share_token FROM {$wpdb->prefix}cnm_parent_student_mappings WHERE student_id = %d LIMIT 1",
                                $dto->studentId
                            ));
                            $shareUrl = $shareTokenRow && $shareTokenRow->share_token
                                ? home_url('/parent') . '?share_token=' . rawurlencode($shareTokenRow->share_token)
                                : home_url('/parent') . '?monitoring_code=' . cnm_get_or_generate_student_code($dto->studentId);
                            ?>
                            <input class="cnm-input" type="text" readonly value="<?php echo esc_attr($shareUrl); ?>" style="background: rgba(0,0,0,0.2); font-family:monospace; font-size: 12px; flex: 1;">
                            <?php echo cnm_view('components/cta-button', ['label' => 'Copy Share Token', 'variant' => 'secondary']); ?>
                        </div>
                    </div>

                </div>
            </div>

            <?php endif; ?>

            <!-- Study Planner Page -->
            <div class="cnm-content-page" id="page-study-planner" style="display:none;">
                <?php echo cnm_view('study-planner/index', [
                    'dto' => $dto,
                    'subjects' => $subjects,
                    'topics' => $topics,
                    'sub_topics' => $sub_topics ?? []
                ]); ?>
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
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-top: 4px; margin-bottom: 0; font-size: <?php echo $dto->readinessUnlocked ? '28px' : '13px'; ?>; line-height: 1.2;"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></p>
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
                                <?php if (!$dto->telemetryExists): ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--text-muted);">No diagnostics completed yet.</p>
                                <?php else: ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--primary-emerald);">All subject nodes optimal.</p>
                                <?php endif; ?>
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
                <?php
                $meta_email_digests = get_user_meta($dto->studentId, 'cnm_settings_email_digests', true);
                $meta_sponsor_alerts = get_user_meta($dto->studentId, 'cnm_settings_sponsor_alerts', true);
                $meta_radar_alerts = get_user_meta($dto->studentId, 'cnm_settings_radar_alerts', true);
                $meta_mission_pings = get_user_meta($dto->studentId, 'cnm_settings_mission_pings', true);

                $checked_email_digests = ($meta_email_digests !== '') ? (int)$meta_email_digests : 1;
                $checked_sponsor_alerts = ($meta_sponsor_alerts !== '') ? (int)$meta_sponsor_alerts : 1;
                $checked_radar_alerts = ($meta_radar_alerts !== '') ? (int)$meta_radar_alerts : 1;
                $checked_mission_pings = ($meta_mission_pings !== '') ? (int)$meta_mission_pings : 0;
                ?>
                <form id="cnm-settings-form" style="width: 100%;">
                    <div class="cnm-cards-grid">
                        
                        <!-- Profile section -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                            <div class="cnm-card-header">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Student Profile Settings</h3>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; width: 100%;">
                                <div>
                                    <span class="cnm-label-small">Full Name</span>
                                    <input id="settings_display_name" class="cnm-input" type="text" value="<?php echo esc_attr($dto->userName); ?>" style="margin-top: 6px;" required>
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
                                <input id="settings_email_digests" type="checkbox" <?php checked($checked_email_digests, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Sponsor updates alerts</span>
                                <input id="settings_sponsor_alerts" type="checkbox" <?php checked($checked_sponsor_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                        </div>

                        <!-- Notification settings -->
                        <div class="cnm-card cnm-glass-card">
                            <h4 class="cnm-title-section cnm-text-gradient">Notification Toggles</h4>
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Weakness radar sweeps alerts</span>
                                <input id="settings_radar_alerts" type="checkbox" <?php checked($checked_radar_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Missions reminder pings</span>
                                <input id="settings_mission_pings" type="checkbox" <?php checked($checked_mission_pings, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                        </div>

                        <!-- Save Action Button -->
                        <div style="grid-column: span 2; display: flex; justify-content: flex-end; width: 100%; margin-top: 12px;">
                            <button type="submit" class="cnm-btn cnm-btn-primary" style="padding: 10px 24px; font-size: 14px; font-weight: 600;">Save Changes</button>
                        </div>

                    </div>
                </form>
            </div>

            <!-- Log Study Session Modal Overlay -->
            <div id="studySessionModal" style="display: none; position: fixed; inset: 0; background: rgba(0, 0, 0, 0.7); z-index: 10000; align-items: center; justify-content: center; backdrop-filter: blur(10px); padding: 20px;">
                <div class="cnm-card" style="width: 100%; max-width: 500px; padding: 24px; background: #0c0d12; border: 1px solid var(--border-color); border-radius: 12px; box-shadow: 0 20px 40px rgba(0,0,0,0.5); display: flex; flex-direction: column; gap: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 20px; font-weight: 700;">Log Study Session</h3>
                        <button id="btn-close-study-modal" style="background: none; border: none; color: var(--text-muted); font-size: 24px; cursor: pointer; line-height: 1; padding: 0 4px; font-family: inherit;">&times;</button>
                    </div>
                    <p class="cnm-text-body" style="font-size: 13px; margin: 0; color: var(--text-secondary);">Record study hours completed outside the platform to update focus analytics and readiness.</p>
                    
                    <form id="study-session-form" style="display: flex; flex-direction: column; gap: 16px; width: 100%;">
                        <!-- Date -->
                        <div>
                            <label for="study_session_date" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Session Date</label>
                            <input type="date" id="study_session_date" value="<?php echo date('Y-m-d'); ?>" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;" required>
                        </div>

                        <!-- Subject -->
                        <div>
                            <label for="study_session_subject" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Subject</label>
                            <select id="study_session_subject" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $subj) : ?>
                                    <option value="<?php echo esc_attr($subj->subject_id); ?>"><?php echo esc_html($subj->subject_name); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Topic -->
                        <div>
                            <label for="study_session_topic" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Topic (Optional)</label>
                            <select id="study_session_topic" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;">
                                <option value="">-- Select Topic --</option>
                            </select>
                        </div>

                        <!-- Sub-topic -->
                        <div>
                            <label for="study_session_subtopic" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Sub-topic (Optional)</label>
                            <select id="study_session_subtopic" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;">
                                <option value="">-- Select Sub-topic --</option>
                            </select>
                        </div>

                        <!-- Duration -->
                        <div>
                            <label for="study_session_duration" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Duration (minutes)</label>
                            <input type="number" id="study_session_duration" min="1" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;" placeholder="Duration" required>
                        </div>

                        <!-- Notes -->
                        <div>
                            <label for="study_session_notes" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Optional Notes</label>
                            <textarea id="study_session_notes" class="cnm-input" style="width: 100%; height: 70px; resize: none; background: rgba(0,0,0,0.2); border: 1px solid var(--border-color); color: var(--text-primary); padding: 10px; border-radius: var(--input-radius); font-family: inherit;" placeholder="e.g. Completed 3 practice sets on kinematics..."></textarea>
                        </div>

                        <button type="submit" class="cnm-btn" style="background: var(--primary-gold); color: #000; font-weight: 700; width: 100%; margin-top: 8px; border: none; border-radius: 4px; padding: 12px; cursor: pointer; font-family: inherit; font-size: 14px;">Save Study Log</button>
                    </form>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const modal = document.getElementById('studySessionModal');
                const btnOpen = document.getElementById('btn-open-study-modal');
                const btnClose = document.getElementById('btn-close-study-modal');
                const form = document.getElementById('study-session-form');

                const selectSubject = document.getElementById('study_session_subject');
                const selectTopic = document.getElementById('study_session_topic');
                const selectSubTopic = document.getElementById('study_session_subtopic');

                const allTopics = <?php echo json_encode($topics); ?>;
                const allSubTopics = <?php echo json_encode($sub_topics); ?>;

                if (btnOpen) {
                    btnOpen.addEventListener('click', function() {
                        modal.style.display = 'flex';
                    });
                }

                if (btnClose) {
                    btnClose.addEventListener('click', function() {
                        modal.style.display = 'none';
                    });
                }

                // Close on click outside card
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) {
                        modal.style.display = 'none';
                    }
                });

                // Subject -> Topic filter logic
                selectSubject.addEventListener('change', function() {
                    const subjectId = parseInt(selectSubject.value) || 0;
                    
                    // Reset topic & subtopic dropdowns
                    selectTopic.innerHTML = '<option value="">-- Select Topic --</option>';
                    selectSubTopic.innerHTML = '<option value="">-- Select Sub-topic --</option>';

                    if (subjectId > 0) {
                        const filteredTopics = allTopics.filter(t => parseInt(t.subject_id) === subjectId);
                        filteredTopics.forEach(t => {
                            const opt = document.createElement('option');
                            opt.value = t.topic_id;
                            opt.textContent = t.topic_name;
                            selectTopic.appendChild(opt);
                        });
                    }
                });

                // Topic -> Subtopic filter logic
                selectTopic.addEventListener('change', function() {
                    const topicId = parseInt(selectTopic.value) || 0;
                    
                    // Reset subtopic dropdown
                    selectSubTopic.innerHTML = '<option value="">-- Select Sub-topic --</option>';

                    if (topicId > 0) {
                        const filteredSubTopics = allSubTopics.filter(s => parseInt(s.topic_id) === topicId);
                        filteredSubTopics.forEach(s => {
                            const opt = document.createElement('option');
                            opt.value = s.sub_topic_id;
                            opt.textContent = s.sub_topic_name;
                            selectSubTopic.appendChild(opt);
                        });
                    }
                });

                // Submit Form logic
                form.addEventListener('submit', function(e) {
                    e.preventDefault();

                    const duration = parseInt(document.getElementById('study_session_duration').value) || 0;
                    const dateVal = document.getElementById('study_session_date').value;
                    const notes = document.getElementById('study_session_notes').value.trim();

                    if (duration <= 0) {
                        alert('Duration must be greater than zero.');
                        return;
                    }

                    const subjectId = parseInt(selectSubject.value) || 0;
                    const topicId = parseInt(selectTopic.value) || 0;
                    const subTopicId = parseInt(selectSubTopic.value) || 0;

                    // Form completed datetime (append current time to study date)
                    const now = new Date();
                    const timeStr = now.toTimeString().split(' ')[0]; // HH:MM:SS
                    const completedAt = dateVal + ' ' + timeStr;

                    const payload = {
                        duration_minutes: duration,
                        started_at: '', // Let backend calculate started_at
                        completed_at: completedAt,
                        subject_id: subjectId,
                        topic_id: topicId,
                        sub_topic_id: subTopicId,
                        notes: notes,
                        is_manual: 1,
                        student_id: <?php echo $dto->studentId; ?>
                    };

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/focus', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                        },
                        body: JSON.stringify(payload)
                    })
                    .then(res => res.json().then(data => {
                        if (!res.ok) throw new Error(data.error || 'Server error occurred.');
                        return data;
                    }))
                    .then(data => {
                        alert('Study session logged successfully!');
                        modal.style.display = 'none';
                        window.location.reload();
                    })
                    .catch(err => {
                        alert('Failed to log study session: ' + err.message);
                    });
                });

                // Settings Form Submission
                const settingsForm = document.getElementById('cnm-settings-form');
                if (settingsForm) {
                    settingsForm.addEventListener('submit', function(e) {
                        e.preventDefault();

                        const displayName = document.getElementById('settings_display_name').value.trim();
                        const emailDigests = document.getElementById('settings_email_digests').checked ? 1 : 0;
                        const sponsorAlerts = document.getElementById('settings_sponsor_alerts').checked ? 1 : 0;
                        const radarAlerts = document.getElementById('settings_radar_alerts').checked ? 1 : 0;
                        const missionPings = document.getElementById('settings_mission_pings').checked ? 1 : 0;

                        if (!displayName) {
                            alert('Display name cannot be empty.');
                            return;
                        }

                        const payload = {
                            display_name: displayName,
                            cnm_settings_email_digests: emailDigests,
                            cnm_settings_sponsor_alerts: sponsorAlerts,
                            cnm_settings_radar_alerts: radarAlerts,
                            cnm_settings_mission_pings: missionPings,
                            student_id: <?php echo $dto->studentId; ?>
                        };

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/settings', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Server error occurred.');
                            return data;
                        }))
                        .then(data => {
                            alert('Settings updated successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Failed to save settings: ' + err.message);
                        });
                    });
                }

                // Escape JS quotes helper
                function escapeJsOverview(str) {
                    return str ? str.replace(/'/g, "\\'").replace(/\n/g, "\\n").replace(/\r/g, "") : '';
                }

                // 1. Brain Dump History Loader
                window.cnmBrainDumpPageChange = function(page) {
                    loadBrainDumpHistory(page);
                };

                window.loadBrainDumpHistory = function(page = 1) {
                    const container = document.getElementById('braindump-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading reflection logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/braindump/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No reflection logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('braindump-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(dump => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-purple);">${dump.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-gold); margin-left: 12px;">Stress: ${dump.stress_level}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditBrainDump(${dump.dump_id}, '${escapeJsOverview(dump.reflection_text)}', '${dump.stress_level}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteBrainDump(${dump.dump_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <p class="cnm-text-body" style="font-size: 14px; line-height: 1.5; color: var(--text-primary); margin: 0;">"${dump.reflection_text || ''}"</p>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('braindump-history-pagination', pag.current_page, pag.total_pages, 'cnmBrainDumpPageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditBrainDump = function(id, text, stress) {
                    document.getElementById('edit-dump-id').value = id;
                    document.getElementById('edit-dump-text').value = text;
                    document.getElementById('edit-dump-stress').value = stress;
                    document.getElementById('editBrainDumpModal').style.display = 'flex';
                };

                window.closeEditBrainDumpModal = function() {
                    document.getElementById('editBrainDumpModal').style.display = 'none';
                };

                window.submitEditBrainDump = function() {
                    const id = document.getElementById('edit-dump-id').value;
                    const text = document.getElementById('edit-dump-text').value;
                    const stress = document.getElementById('edit-dump-stress').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            dump_id: id,
                            content: text,
                            stress_level: stress
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update brain dump.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditBrainDumpModal();
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteBrainDump = function(id) {
                    if (!confirm('Are you sure you want to delete this brain dump log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ dump_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete brain dump log.');
                        return res.json();
                    })
                    .then(() => {
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 2. REWIRE History Loader
                window.cnmRewirePageChange = function(page) {
                    loadRewireHistory(page);
                };

                window.loadRewireHistory = function(page = 1) {
                    const container = document.getElementById('rewire-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading workouts...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rewire/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No REWIRE workouts logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rewire-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Category: ${row.challenge_category}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditRewire(${row.log_id}, '${escapeJsOverview(row.challenge_category)}', '${escapeJsOverview(row.challenge_text)}', '${escapeJsOverview(row.fixed_thought)}', '${escapeJsOverview(row.growth_reframe)}', '${escapeJsOverview(row.action_plan)}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteRewire(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 4px; font-size: 13px;">
                                        <p style="margin: 0; color: var(--text-primary);"><strong>Challenge:</strong> "${row.challenge_text || ''}"</p>
                                        <p style="margin: 0; color: var(--primary-emerald);"><strong>Growth Reframe:</strong> "${row.growth_reframe || ''}"</p>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rewire-history-pagination', pag.current_page, pag.total_pages, 'cnmRewirePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditRewire = function(id, category, challenge, fixed, growth, action) {
                    document.getElementById('edit-rewire-id').value = id;
                    document.getElementById('edit-rewire-category').value = category;
                    document.getElementById('edit-rewire-challenge').value = challenge;
                    document.getElementById('edit-rewire-fixed').value = fixed;
                    document.getElementById('edit-rewire-growth').value = growth;
                    document.getElementById('edit-rewire-action').value = action;
                    document.getElementById('editRewireModal').style.display = 'flex';
                };

                window.closeEditRewireModal = function() {
                    document.getElementById('editRewireModal').style.display = 'none';
                };

                window.submitEditRewire = function() {
                    const id = document.getElementById('edit-rewire-id').value;
                    const category = document.getElementById('edit-rewire-category').value;
                    const challenge = document.getElementById('edit-rewire-challenge').value;
                    const fixed = document.getElementById('edit-rewire-fixed').value;
                    const growth = document.getElementById('edit-rewire-growth').value;
                    const action = document.getElementById('edit-rewire-action').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            log_id: id,
                            challenge_category: category,
                            challenge_text: challenge,
                            fixed_thought: fixed,
                            growth_reframe: growth,
                            action_plan: action
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update Rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditRewireModal();
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteRewire = function(id) {
                    if (!confirm('Are you sure you want to delete this REWIRE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 3. RISE History Loader
                window.cnmRisePageChange = function(page) {
                    loadRiseHistory(page);
                };

                window.loadRiseHistory = function(page = 1) {
                    const container = document.getElementById('rise-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading prep logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rise/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No RISE logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rise-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            const morning = parseInt(row.morning_routine_completed) ? '✅ Done' : '❌ Missed';
                            const study = parseInt(row.study_routine_completed) ? '✅ Done' : '❌ Missed';
                            const evening = parseInt(row.evening_routine_completed) ? '✅ Done' : '❌ Missed';

                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_date}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Confidence: ${row.confidence_score}/10</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="deleteRise(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; font-size: 12.5px; color: var(--text-secondary); margin-top: 4px;">
                                        <div>🌅 Morning: ${morning}</div>
                                        <div>📚 Study: ${study}</div>
                                        <div>🌃 Evening: ${evening}</div>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rise-history-pagination', pag.current_page, pag.total_pages, 'cnmRisePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.deleteRise = function(id) {
                    if (!confirm('Are you sure you want to delete this RISE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rise/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete RISE log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRiseHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                // Trigger Initial dynamic history renders on load
                loadBrainDumpHistory(1);
                loadRewireHistory(1);
                loadRiseHistory(1);
            });
            </script>
                    <!-- Edit Brain Dump Modal -->
                    <div id="editBrainDumpModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 480px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit Reflection Log</h3>
                            <input type="hidden" id="edit-dump-id">
                            
                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Stress Level</label>
                                <select id="edit-dump-stress" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Low">Low Stress</option>
                                    <option value="Medium">Medium Stress</option>
                                    <option value="High">High Stress</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Reflection Text</label>
                                <textarea id="edit-dump-text" rows="4" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 10px; font-size: 13px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditBrainDumpModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditBrainDump()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>

                    <!-- Edit Rewire Modal -->
                    <div id="editRewireModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 540px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px; overflow-y: auto; max-height: 90vh;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit REWIRE Workout</h3>
                            <input type="hidden" id="edit-rewire-id">
                            
                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Category</label>
                                <select id="edit-rewire-category" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Academics">Academics & Subject Gaps</option>
                                    <option value="Time Management">Time Management & Procrastination</option>
                                    <option value="Motivation">Motivation & Burnout</option>
                                    <option value="Exam Prep">Exam Preparation & Mock Tests</option>
                                    <option value="Focus Sessions">Distractions during Focus Sessions</option>
                                    <option value="Other">Other Obstacle</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Description</label>
                                <textarea id="edit-rewire-challenge" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Fixed Mindset Thought</label>
                                <textarea id="edit-rewire-fixed" rows="2" style="width: 100%; background: rgba(255, 77, 79, 0.03); border: 1px solid rgba(255, 77, 79, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Growth Mindset Reframe</label>
                                <textarea id="edit-rewire-growth" rows="2" style="width: 100%; background: rgba(16, 185, 129, 0.03); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Direct Action Step</label>
                                <textarea id="edit-rewire-action" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditRewireModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditRewire()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </main>
            </div>
        </div>

<!-- Beta Student Feedback Modal -->
<?php echo cnm_view('components/feedback-modal', ['dto' => $dto]); ?>
