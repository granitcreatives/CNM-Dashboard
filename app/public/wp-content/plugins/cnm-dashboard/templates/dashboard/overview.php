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
                    
                    <!-- Section A. Command Center Header & Core Snapshot -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 4px; flex-wrap: wrap;">
                                    <h2 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome back, <?php echo esc_html($dto->userName); ?></h2>
                                    <?php
                                    $sysStatus = $dto->system_status ?? 'DATA COLLECTION';
                                    $statusStyle = 'background: rgba(148, 163, 184, 0.1); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.3);';
                                    if ($sysStatus === 'ON TRACK') {
                                        $statusStyle = 'background: rgba(52, 211, 153, 0.15); color: #34d399; border: 1px solid rgba(52, 211, 153, 0.4);';
                                    } elseif ($sysStatus === 'ATTENTION REQUIRED') {
                                        $statusStyle = 'background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.4);';
                                    } elseif ($sysStatus === 'RECOVERY REQUIRED') {
                                        $statusStyle = 'background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.4);';
                                    }
                                    ?>
                                    <span style="padding: 4px 10px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; <?php echo $statusStyle; ?>">
                                        ● SYSTEM STATUS: <?php echo esc_html($sysStatus); ?>
                                    </span>
                                </div>
                                <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: 4px;"><?php echo esc_html($dto->userRoleLabel); ?></span>
                            </div>
                        </div>

                        <!-- Core Performance Snapshot -->
                        <div style="margin-top: 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; width: 100%;">
                            <!-- Exam Readiness -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Exam Readiness</span>
                                <?php
                                    global $wpdb;
                                    $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $dto->studentId));
                                    if ($realTestsCount === 0) {
                                        $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_exam_readiness WHERE student_id = %d", $dto->studentId));
                                    }
                                    $isReadinessUnlocked = !empty($dto->readiness_unlocked) || !empty($dto->isReadinessCalculated) || $realTestsCount >= 3;
                                    $scoreVal = (int)($dto->readiness_score ?? ($dto->readinessScore ?? 0));
                                ?>
                                <?php if ($isReadinessUnlocked && $scoreVal > 0): ?>
                                    <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $scoreVal; ?>%</span>
                                    <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo esc_html($dto->readiness_tier ?? 'Target Track'); ?> (<?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged)</span>
                                <?php elseif ($realTestsCount > 0): ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--primary-gold); margin: 4px 0;">Baseline Established</span>
                                    <span style="font-size: 11px; color: var(--text-muted);"><?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged • Complete <?php echo max(1, 3 - $realTestsCount); ?> more test<?php echo (3 - $realTestsCount) > 1 ? 's' : ''; ?> to unlock score</span>
                                <?php else: ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 4px 0;">Collecting Data</span>
                                    <span style="font-size: 11px; color: var(--text-muted);">Log your first test result to establish your baseline</span>
                                <?php endif; ?>
                            </div>

                            <!-- Rank / Trajectory -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Rank Snapshot</span>
                                <?php if (!empty($dto->predicted_rank_unlocked) && !empty($dto->current_band)): ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 4px 0;"><?php echo esc_html($dto->current_band); ?></span>
                                <span style="font-size: 11px; color: var(--primary-gold); font-weight: 600;"><?php echo esc_html($dto->predicted_rank_trajectory); ?></span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Prediction Locked</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Complete diagnostic sessions</span>
                                <?php endif; ?>
                            </div>

                            <!-- Execution Rate -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Execution Rate</span>
                                <?php
                                $execRate = (int) ($dto->consistencyRate ?? 0);
                                $hasExecution = ($execRate > 0 || (int)$dto->focusCount > 0 || (int)$dto->missionsCount > 0);
                                if ($hasExecution):
                                    $rateVal = $execRate > 0 ? $execRate : min(100, (int)((($dto->focusCount ?? 0) * 25) + (($dto->missionsCount ?? 0) * 15)));
                                ?>
                                <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $rateVal; ?>%</span>
                                <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo (int)$dto->focusCount; ?> Focus Sessions | <?php echo (int)$dto->missionsCount; ?> Missions</span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Execution Data Collecting</span>
                                <span style="font-size: 11px; color: var(--text-muted);"><?php echo (int)($dto->missions_count ?? 0); ?> Missions logged</span>
                                <?php endif; ?>
                            </div>

                            <!-- Consecutive Streak -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Study Streak</span>
                                <span class="cnm-stat-number" style="font-size: 28px; margin: 0; color: var(--primary-gold);"><?php echo (int)($dto->streakCount); ?> Days</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Consecutive Active Study Days</span>
                            </div>
                        </div>

                        <!-- CNM Mentor / Next Best Action -->
                        <div id="dashboardMentorCard" style="margin-top: 16px; padding: 16px; border: 1px solid rgba(212, 175, 55, 0.4); background: linear-gradient(135deg, rgba(212, 175, 55, 0.05) 0%, rgba(139, 92, 246, 0.05) 100%); border-radius: var(--card-radius);">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                                <div style="flex: 1; min-width: 280px;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                        <span style="font-size: 16px;">💡</span>
                                        <span class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">CNM MENTOR — YOUR NEXT BEST ACTION</span>
                                    </div>
                                    <h3 id="mentorActionTitle" style="margin: 0 0 4px 0; font-size: 18px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->next_best_action['action_title'] ?? 'Complete System Setup'); ?></h3>
                                    <p id="mentorActionReason" style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-secondary); line-height: 1.4;"><?php echo esc_html($dto->next_best_action['reason'] ?? 'Initial telemetry is being gathered to calibrate your study plan.'); ?></p>
                                    <div style="display: flex; align-items: center; gap: 8px; font-size: 11px; color: var(--text-muted);">
                                        <span id="mentorActionSignal" style="padding: 2px 8px; background: rgba(255,255,255,0.05); border-radius: 4px; border: 1px solid rgba(255,255,255,0.1);">Signal: <?php echo esc_html($dto->next_best_action['supporting_signal'] ?? 'Telemetry Active'); ?></span>
                                        <?php if (!empty($dto->next_best_action['evidence_tool'])): ?>
                                        <span id="mentorActionTool" style="padding: 2px 8px; background: rgba(139, 92, 246, 0.15); color: #a78bfa; border-radius: 4px; border: 1px solid rgba(139, 92, 246, 0.3); text-transform: uppercase; font-weight: 700;">Tool: <?php echo esc_html($dto->next_best_action['evidence_tool']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; align-self: center;">
                                    <a id="mentorActionLink" href="<?php echo esc_url($dto->next_best_action['action_url'] ?? '#'); ?>" class="cnm-btn-theme-gold" style="display: inline-block; padding: 8px 16px; font-size: 12px; text-decoration: none; border-radius: 6px; font-weight: 700; white-space: nowrap;"><?php echo esc_html($dto->next_best_action['action_label'] ?? 'Take Action'); ?></a>
                                </div>
                            </div>
                        </div>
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

                    <!-- Section D. Today's Actions / Daily Missions -->
                    <div id="dashboardTodaysActionsCard" class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <?php
                            $realMissions = $dto->dailyMissions ?? [];
                            $hasRealMissions = !empty($realMissions);
                            $completedCount = 0;
                            $inProgressCount = 0;
                            $pendingCount = 0;

                            if ($hasRealMissions) {
                                foreach ($realMissions as $m) {
                                    $st = strtolower($m['mission_status'] ?? '');
                                    $isDone = !empty($m['is_completed']) || $st === 'completed';
                                    if ($isDone) {
                                        $completedCount++;
                                    } elseif ($st === 'in progress' || $st === 'started') {
                                        $inProgressCount++;
                                    } else {
                                        $pendingCount++;
                                    }
                                }
                            }
                        ?>
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Today's Actions</h3>
                                <p id="todaysActionsSummaryText" style="font-size: 11px; color: var(--text-muted); margin: 2px 0 0 0; <?php echo $hasRealMissions ? '' : 'display:none;'; ?>">
                                    <?php echo sprintf("%d Mission(s) Today • %d Completed • %d In Progress • %d Pending", count($realMissions), $completedCount, $inProgressCount, $pendingCount); ?>
                                </p>
                            </div>
                            <span id="todaysActionsBadge" class="cnm-label-small cnm-badge-gold" style="padding: 4px 10px; border-radius: var(--button-radius);">
                                <?php echo $hasRealMissions ? sprintf("%d Today's Missions", count($realMissions)) : "No Mission Planned"; ?>
                            </span>
                        </div>

                        <div id="todaysActionsList" style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px; width: 100%;">
                            <?php if ($hasRealMissions): ?>
                                <?php foreach ($realMissions as $mission): ?>
                                    <?php
                                        $mStatus = $mission['mission_status'] ?? 'Pending';
                                        $mStatusLower = strtolower($mStatus);
                                        $isCompleted = !empty($mission['is_completed']) || $mStatusLower === 'completed';
                                        $isInProgress = !$isCompleted && ($mStatusLower === 'in progress' || $mStatusLower === 'started');

                                        $icon = $isCompleted ? '✓' : ($isInProgress ? '→' : '○');
                                        $statusLabel = $isCompleted ? 'COMPLETED' : ($isInProgress ? 'IN PROGRESS' : 'PENDING');
                                        $statusBg = $isCompleted ? 'rgba(16, 185, 129, 0.1)' : ($isInProgress ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                        $statusColor = $isCompleted ? 'var(--primary-emerald)' : ($isInProgress ? 'var(--primary-gold)' : 'var(--text-muted)');
                                        $borderAccent = $isCompleted ? 'rgba(16, 185, 129, 0.25)' : ($isInProgress ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                        $subjName = $mission['subject'] ?? ($mission['mission_category'] ?? 'General');
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div style="display: flex; align-items: center; gap: 14px;">
                                            <span style="font-size: 16px; font-weight: 800; color: <?php echo $statusColor; ?>; width: 20px; text-align: center;"><?php echo $icon; ?></span>
                                            <div>
                                                <p class="cnm-text-body" style="font-weight: 700; font-size: 14.5px; margin: 0; <?php echo $isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);'; ?>"><?php echo esc_html($mission['mission_title'] ?? $mission['title'] ?? 'Planned Study Mission'); ?></p>
                                                <p class="cnm-label-small" style="font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html($subjName); ?><?php echo !empty($mission['description']) ? ' · ' . esc_html($mission['description']) : ''; ?></p>
                                            </div>
                                        </div>
                                        <div style="text-align: right;">
                                            <span class="cnm-label-small" style="color: <?php echo $statusColor; ?>; font-weight: 800; background: <?php echo $statusBg; ?>; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;"><?php echo $statusLabel; ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);">
                                    <div style="font-size: 24px; margin-bottom: 8px;">📌</div>
                                    <p class="cnm-text-body" style="color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;">No mission has been planned for today yet.</p>
                                    <p class="cnm-label-small" style="max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.</p>
                                    <span class="cnm-label-small" style="color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;">STATUS: WAITING FOR TODAY'S MISSION</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section E. Weakness Radar Map -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weakness Radar</h3>
                            <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: var(--button-radius); background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.3); color: var(--primary-purple);">FEATURE COMING SOON</span>
                        </div>
                        <div style="padding: 32px; text-align: center; border: 1px dashed rgba(139, 92, 246, 0.3); border-radius: var(--card-radius); background: rgba(139, 92, 246, 0.02); margin-top: 8px;">
                            <div style="font-size: 28px; margin-bottom: 8px;">📡</div>
                            <p class="cnm-text-body" style="color: var(--primary-purple); font-weight: 700; font-size: 15px; margin-bottom: 6px; letter-spacing: 0.5px;">FEATURE COMING SOON</p>
                            <p class="cnm-label-small" style="max-width: 480px; margin: 0 auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">The Weakness Radar will identify recurring subject and chapter-level weakness patterns from your diagnostic activity.</p>
                            <div style="margin-top: 14px;">
                                <span class="cnm-label-small" style="background: rgba(255, 255, 255, 0.05); border: 1px solid var(--border-color); padding: 4px 12px; border-radius: 99px; color: var(--text-muted);">COMING SOON</span>
                            </div>
                        </div>
                    </div>



                    <!-- Section G. System Command Progress (REFOCUS + REWIRE + RISE) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Cross-Module System Telemetry</h3>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-top: 16px;">
                            
                            <!-- REFOCUS Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(212, 175, 55, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🎯</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-gold); letter-spacing: 0.5px; text-transform: uppercase;">REFOCUS EXECUTION</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Rank Trajectory:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->predictedRankTrajectory ?? 'Stable'); ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Focus Sessions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Completed</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Daily Missions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->missionsCount ?? 0); ?> Logged</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Win Vault Total:</span>
                                        <span style="font-weight: 700; color: var(--primary-gold);"><?php echo (int)($dto->totalWinsCount ?? 0); ?> Wins (<?php echo (int)($dto->totalXpSum ?? 0); ?> XP)</span>
                                    </div>
                                </div>
                            </div>

                            <!-- REWIRE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(139, 92, 246, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🧠</span>
                                    <span style="font-weight: 700; font-size: 13px; color: #a78bfa; letter-spacing: 0.5px; text-transform: uppercase;">REWIRE DIAGNOSTICS</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Cognitive Bugs:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->cognitiveBugsCount === null) {
                                                echo ($dto->availability['cognitive_bugs'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->cognitiveBugsCount . ' Logged';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Power Zone:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Sessions</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Recovery Status:</span>
                                        <span style="font-weight: 700; color: var(--primary-emerald);"><?php echo esc_html($dto->systemHealthStatus ?? 'STABLE'); ?></span>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 2px;">
                                        <span style="color: var(--text-secondary); font-size: 11px;">Identity Audit:</span>
                                        <span style="font-size: 11px; font-style: italic; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo esc_html($dto->identityStatement ?? 'Initial Assessment Pending'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- RISE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(52, 211, 153, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">⚡</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-emerald); letter-spacing: 0.5px; text-transform: uppercase;">RISE PERFORMANCE</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Exam Readiness:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->readinessScore === null) {
                                                echo ($dto->availability['readiness_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->readinessScore . '% (' . esc_html($dto->readiness_tier ?? 'Building') . ')';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Panic Score:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->panicScore === null) {
                                                echo ($dto->availability['panic_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->panicScore . '/100';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Active Fears:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->fearCount === null) {
                                                echo ($dto->availability['fear_count'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->fearCount . ' Deconstructed';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Brain Dump Stress:</span>
                                        <span style="font-weight: 700; color: var(--primary-purple);"><?php echo esc_html($dto->stressLevel ?? 'Medium'); ?></span>
                                    </div>
                                </div>
                            </div>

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

            <!-- Daily Missions page container -->
            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <!-- Route alias container for #refocus-missions -->
            <div class="cnm-content-page" id="page-refocus-missions" style="display:none;">
                <!-- Alias container for #refocus-missions route -->
            </div>

            <!-- REFOCUS Focus Block Launcher Container -->
            <div class="cnm-content-page" id="page-refocus" style="display:none;">
                <!-- Alias container for #refocus route -->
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
                <?php echo cnm_view('dashboard/rise/brain-dump', ['dto' => $dto]); ?>
            </div>

            <!-- Fear Deconstructor Page -->
            <div class="cnm-content-page" id="page-rise-fear" style="display:none;">
                <?php echo cnm_view('dashboard/rise/fear-deconstructor', ['dto' => $dto]); ?>
            </div>

            <!-- Panic Trigger Detector Page -->
            <div class="cnm-content-page" id="page-rise-panic" style="display:none;">
                <?php echo cnm_view('dashboard/rise/panic-detector', ['dto' => $dto]); ?>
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

            <!-- REWIRE Page: Mission Launch Command Center -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/mission-launch', ['dto' => $dto]); ?>
            </div>

            <!-- REWIRE Page: Identity Audit™ -->
            <div class="cnm-content-page" id="page-identity-audit" style="display:none;">
                <?php echo cnm_view('dashboard/rewire/identity-audit', ['dto' => $dto]); ?>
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
                <?php echo cnm_view('dashboard/rise/card-generator', ['dto' => $dto]); ?>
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

            <!-- Log Test Result Page -->
            <div class="cnm-content-page" id="page-add-test" style="display:none;">
                <?php echo cnm_view('test-management/add-test', ['dto' => $dto, 'student_id' => $dto->studentId]); ?>
            </div>

            <!-- Test History Page -->
            <div class="cnm-content-page" id="page-test-history" style="display:none;">
                <?php
                    $testRepo = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class);
                    $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
                    $historyList = $testService ? $testService->getStudentHistory($dto->studentId) : ($testRepo ? $testRepo->getHistory($dto->studentId) : []);
                    $testSummary = $testService ? $testService->getStudentSummary($dto->studentId) : (object)[
                        'totalTestsTaken' => 0,
                        'averagePercentage' => 0,
                        'highestScore' => 0,
                        'latestTestDate' => 'N/A'
                    ];
                    echo cnm_view('test-management/history', [
                        'dto' => $dto,
                        'history' => $historyList,
                        'summary' => $testSummary
                    ]);
                ?>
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

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                window.cnmCompleteMission = function(missionSlot, missionTitle) {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/mission/complete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            mission_slot: missionSlot,
                            mission_title: missionTitle,
                            student_id: <?php echo $dto->studentId; ?>
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to mark mission as completed.');
                        return res.json();
                    })
                    .then(() => {
                        window.location.reload();
                    })
                    .catch(err => alert(err.message));
                };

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

                // Helper to authoritatively update CNM Mentor Card DOM elements
                function updateCnmMentorCard(rec) {
                    if (!rec) return;
                    var mentorTitle = document.getElementById('mentorActionTitle');
                    var mentorReason = document.getElementById('mentorActionReason');
                    var mentorSignal = document.getElementById('mentorActionSignal');
                    var mentorTool = document.getElementById('mentorActionTool');
                    var mentorLink = document.getElementById('mentorActionLink');

                    if (mentorTitle && rec.action_title) mentorTitle.textContent = rec.action_title;
                    if (mentorReason && rec.reason) mentorReason.textContent = rec.reason;
                    if (mentorSignal && rec.supporting_signal) mentorSignal.textContent = 'Signal: ' + rec.supporting_signal;
                    if (mentorTool) {
                        if (rec.evidence_tool) {
                            mentorTool.textContent = 'Tool: ' + rec.evidence_tool;
                            mentorTool.style.display = 'inline-block';
                        } else {
                            mentorTool.style.display = 'none';
                        }
                    }
                    if (mentorLink) {
                        if (rec.action_url) mentorLink.href = rec.action_url;
                        if (rec.action_label) mentorLink.textContent = rec.action_label;
                    }
                }

                function getCnmKolkataDate() {
                    try {
                        var kolkataStr = new Intl.DateTimeFormat('en-CA', {
                            timeZone: 'Asia/Kolkata',
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit'
                        }).format(new Date());
                        return kolkataStr;
                    } catch(e) {
                        var now = new Date();
                        var y = now.getFullYear();
                        var m = String(now.getMonth() + 1).padStart(2, '0');
                        var d = String(now.getDate()).padStart(2, '0');
                        return y + '-' + m + '-' + d;
                    }
                }

                var lastPlannerMap = null;

                function renderTodaysActionsFromPlanner(planner) {
                    if (!planner) return;
                    var todayStr = getCnmKolkataDate();
                    var todayData = planner[todayStr] || { blocks: [] };
                    var blocks = Array.isArray(todayData.blocks) ? todayData.blocks : [];

                    var summaryText = document.getElementById('todaysActionsSummaryText');
                    var badge = document.getElementById('todaysActionsBadge');
                    var list = document.getElementById('todaysActionsList');

                    var completed = 0;
                    var inProgress = 0;
                    var pending = 0;
                    blocks.forEach(function(b) {
                        var isDone = (b.status === 'Completed' || !!b.is_completed);
                        var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                        if (isDone) completed++;
                        else if (isInProg) inProgress++;
                        else pending++;
                    });

                    if (summaryText) {
                        if (blocks.length > 0) {
                            summaryText.style.display = 'block';
                            summaryText.textContent = blocks.length + " Mission(s) Today • " + completed + " Completed • " + inProgress + " In Progress • " + pending + " Pending";
                        } else {
                            summaryText.style.display = 'none';
                        }
                    }
                    if (badge) {
                        badge.textContent = blocks.length > 0 ? (blocks.length + " Today's Missions") : "No Mission Planned";
                    }
                    if (list) {
                        list.textContent = '';
                        if (blocks.length === 0) {
                            var emptyBox = document.createElement('div');
                            emptyBox.style.cssText = 'padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);';

                            var emptyIcon = document.createElement('div');
                            emptyIcon.style.cssText = 'font-size: 24px; margin-bottom: 8px;';
                            emptyIcon.textContent = '📌';
                            emptyBox.appendChild(emptyIcon);

                            var emptyHeading = document.createElement('p');
                            emptyHeading.className = 'cnm-text-body';
                            emptyHeading.style.cssText = 'color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;';
                            emptyHeading.textContent = "No mission has been planned for today yet.";
                            emptyBox.appendChild(emptyHeading);

                            var emptyDesc = document.createElement('p');
                            emptyDesc.className = 'cnm-label-small';
                            emptyDesc.style.cssText = 'max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;';
                            emptyDesc.textContent = "Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.";
                            emptyBox.appendChild(emptyDesc);

                            var emptyBadge = document.createElement('span');
                            emptyBadge.className = 'cnm-label-small';
                            emptyBadge.style.cssText = 'color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;';
                            emptyBadge.textContent = "STATUS: WAITING FOR TODAY'S MISSION";
                            emptyBox.appendChild(emptyBadge);

                            list.appendChild(emptyBox);
                        } else {
                            blocks.forEach(function(b) {
                                var isDone = (b.status === 'Completed' || !!b.is_completed);
                                var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                                var icon = isDone ? '✓' : (isInProg ? '→' : '○');
                                var statusLabel = isDone ? 'COMPLETED' : (isInProg ? 'IN PROGRESS' : 'PENDING');
                                var statusBg = isDone ? 'rgba(16, 185, 129, 0.1)' : (isInProg ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                var statusColor = isDone ? 'var(--primary-emerald)' : (isInProg ? 'var(--primary-gold)' : 'var(--text-muted)');
                                var borderAccent = isDone ? 'rgba(16, 185, 129, 0.25)' : (isInProg ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                var subjName = b.subject || b.task_type || 'General';
                                var title = b.chapter || b.title || 'Planned Study Mission';
                                var desc = b.notes ? (' · ' + b.notes) : (b.duration ? (' · ' + b.duration + 'm') : '');

                                var itemCard = document.createElement('div');
                                itemCard.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid ' + borderAccent + '; border-radius: var(--input-radius); width: 100%;';

                                var leftCol = document.createElement('div');
                                leftCol.style.cssText = 'display: flex; align-items: center; gap: 14px;';

                                var iconSpan = document.createElement('span');
                                iconSpan.style.cssText = 'font-size: 16px; font-weight: 800; color: ' + statusColor + '; width: 20px; text-align: center;';
                                iconSpan.textContent = icon;
                                leftCol.appendChild(iconSpan);

                                var textBlock = document.createElement('div');

                                var titleP = document.createElement('p');
                                titleP.className = 'cnm-text-body';
                                titleP.style.cssText = 'font-weight: 700; font-size: 14.5px; margin: 0; ' + (isDone ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);');
                                titleP.textContent = title;
                                textBlock.appendChild(titleP);

                                var descP = document.createElement('p');
                                descP.className = 'cnm-label-small';
                                descP.style.cssText = 'font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);';
                                descP.textContent = subjName + desc;
                                textBlock.appendChild(descP);

                                leftCol.appendChild(textBlock);
                                itemCard.appendChild(leftCol);

                                var rightCol = document.createElement('div');
                                rightCol.style.cssText = 'text-align: right;';

                                var statusSpan = document.createElement('span');
                                statusSpan.className = 'cnm-label-small';
                                statusSpan.style.cssText = 'color: ' + statusColor + '; font-weight: 800; background: ' + statusBg + '; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;';
                                statusSpan.textContent = statusLabel;
                                rightCol.appendChild(statusSpan);

                                itemCard.appendChild(rightCol);
                                list.appendChild(itemCard);
                            });
                        }
                    }
                }

                function refreshMentorCard() {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/recommendation', {
                        headers: {
                            'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(function(res) { return res.ok ? res.json() : null; })
                    .then(function(data) {
                        if (data && data.success && data.next_best_action) {
                            updateCnmMentorCard(data.next_best_action);
                        }
                    })
                    .catch(function(err) {
                        console.warn('[Mentor Refresh Error]', err);
                    });
                }

                // Dynamically sync Section D (Today's Actions) & CNM Mentor Card when planner updates
                window.addEventListener('cnm:planner-updated', function(e) {
                    var planner = (e.detail && e.detail.planner) ? e.detail.planner : null;
                    if (planner) {
                        lastPlannerMap = planner;
                        renderTodaysActionsFromPlanner(planner);
                    }

                    // Authoritative Mentor Card refresh: use payload recommendation or fetch authoritative endpoint
                    if (e.detail && e.detail.next_best_action) {
                        updateCnmMentorCard(e.detail.next_best_action);
                    } else {
                        refreshMentorCard();
                    }
                });

                // Listen to SPA tab changes to ensure fresh UI when Dashboard tab is activated
                window.addEventListener('cnm:page:changed', function(e) {
                    if (e.detail && e.detail.targetId === 'dashboard') {
                        if (lastPlannerMap) {
                            renderTodaysActionsFromPlanner(lastPlannerMap);
                        }
                    }
                });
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
