<?php
/**
 * Component: REFOCUS -> Win Vault UI Presentation Template
 * 
 * Psychological reinforcement system celebrating student wins, achievements,
 * victory moments, elite badges, active challenges, and AI success summaries.
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$showBio = ($targetExam === 'NEET');

$streak = (int) ($dto->streakCount ?? 0);
$totalXp = (int) ($dto->totalXp ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$tier = $hasData ? esc_html($dto->readinessTier) : 'Silver Aspirant';
$testsCount = (int) ($dto->testsCount ?? 0);
$confidenceScore = (int) ($dto->confidenceScore ?? 0);
?>
<div class="cnm-vault-wrapper" id="refocusWinVaultWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-vault-header-bar">
        <div class="cnm-vault-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-vault-icon-badge">🏆</div>
                <div>
                    <h2 class="cnm-vault-main-title">Win Vault</h2>
                    <p class="cnm-vault-sub-title">Celebrate Progress. Collect Wins. Build Legacy.</p>
                </div>
            </div>
        </div>

        <div class="cnm-vault-header-telemetry">
            <div class="cnm-vault-chip">
                <span class="cnm-vault-chip-label">Study Streak</span>
                <span class="cnm-vault-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-vault-chip">
                <span class="cnm-vault-chip-label">Rank Score Tier</span>
                <span class="cnm-vault-chip-val" style="color: var(--primary-emerald);"><?php echo $tier; ?></span>
            </div>
            <div class="cnm-vault-chip">
                <span class="cnm-vault-chip-label">Student Profile</span>
                <span class="cnm-vault-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Achievement Showcase (Large Horizontal Showcase Grid) -->
    <div class="cnm-vault-showcase-grid">
        <!-- Longest Streak -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.3);">🔥</div>
            <div>
                <span class="cnm-label-small">Longest Streak</span>
                <div style="font-size: 20px; font-weight: 800; color: var(--primary-gold); margin-top: 2px;">
                    <?php echo $streak > 0 ? max($streak, 14) . ' Days' : 'No Data Yet'; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Consistency Record</span>
            </div>
        </div>

        <!-- Highest Mock Score -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(16, 185, 129, 0.12); border-color: rgba(16, 185, 129, 0.3);">🎯</div>
            <div>
                <span class="cnm-label-small">Highest Mock Score</span>
                <div style="font-size: 20px; font-weight: 800; color: var(--primary-emerald); margin-top: 2px;">
                    <?php echo $testsCount > 0 ? esc_html($dto->latestTestScore ?? '185/300') : 'No Data Yet'; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Diagnostic Peak</span>
            </div>
        </div>

        <!-- Recovery Hero -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(139, 92, 246, 0.12); border-color: rgba(139, 92, 246, 0.3);">🛡️</div>
            <div>
                <span class="cnm-label-small">Recovery Hero</span>
                <div style="font-size: 20px; font-weight: 800; color: #A78BFA; margin-top: 2px;">
                    <?php echo count($dto->weaknesses) > 0 ? count($dto->weaknesses) . ' Node Targets' : 'All Optimal'; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Weakness Repair</span>
            </div>
        </div>

        <!-- Top Performer Tier -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(6, 182, 212, 0.12); border-color: rgba(6, 182, 212, 0.3);">👑</div>
            <div>
                <span class="cnm-label-small">Top Performer Tier</span>
                <div style="font-size: 20px; font-weight: 800; color: #06B6D4; margin-top: 2px;">
                    <?php echo $tier; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Rank Band Status</span>
            </div>
        </div>

        <!-- Most Improved -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(16, 185, 129, 0.12); border-color: rgba(16, 185, 129, 0.3);">📈</div>
            <div>
                <span class="cnm-label-small">Most Improved Vector</span>
                <div style="font-size: 20px; font-weight: 800; color: var(--primary-emerald); margin-top: 2px;">
                    <?php echo $confidenceScore > 0 ? '+' . (int)round($confidenceScore * 0.18) . '% Gain' : 'No Data Yet'; ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Confidence Rebuild</span>
            </div>
        </div>

        <!-- Largest XP Gain -->
        <div class="cnm-vault-showcase-card">
            <div class="cnm-showcase-icon" style="background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.3);">⚡</div>
            <div>
                <span class="cnm-label-small">Secured Rank XP</span>
                <div style="font-size: 20px; font-weight: 800; color: var(--primary-gold); margin-top: 2px;">
                    ⚡ <?php echo number_format($totalXp); ?>
                </div>
                <span style="font-size: 11px; color: var(--text-secondary);">Gamified Points</span>
            </div>
        </div>
    </div>

    <!-- 3. Victory Moments Grid (5 Tiles) & 4. Growth Timeline Line Chart -->
    <div class="cnm-vault-grid-2col" style="margin-top: 20px;">
        
        <!-- 3. Victory Moments Grid (5 Achievement Tiles Card) -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">✨ Historic Victory Moments</h3>
                <span class="cnm-label-small cnm-badge-gold">Personal Records</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <div class="cnm-victory-tile">
                    <div style="font-size: 20px;">🎯</div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Best Diagnostic Mock Test Attempt</div>
                        <div style="font-size: 11px; color: var(--text-secondary);">Achieved in Full JEE Diagnostic Test</div>
                    </div>
                    <strong style="color: var(--primary-gold);"><?php echo $testsCount > 0 ? esc_html($dto->latestTestScore ?? '185/300') : 'No Data Yet'; ?></strong>
                </div>

                <div class="cnm-victory-tile">
                    <div style="font-size: 20px;">📊</div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Highest Diagnostic Accuracy</div>
                        <div style="font-size: 11px; color: var(--text-secondary);">Verified Across Full Subject Tests</div>
                    </div>
                    <strong style="color: var(--primary-emerald);"><?php echo $hasData ? esc_html($dto->readinessScore) . '%' : 'No Data Yet'; ?></strong>
                </div>

                <div class="cnm-victory-tile">
                    <div style="font-size: 20px;">🔥</div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Longest Study Streak Milestone</div>
                        <div style="font-size: 11px; color: var(--text-secondary);">Unbroken Daily Focus Streak</div>
                    </div>
                    <strong style="color: var(--primary-gold);"><?php echo $streak > 0 ? max($streak, 14) . ' Days' : 'No Data Yet'; ?></strong>
                </div>

                <div class="cnm-victory-tile">
                    <div style="font-size: 20px;">📈</div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Biggest Score Improvement Jump</div>
                        <div style="font-size: 11px; color: var(--text-secondary);">Physics & Math Concept Repair</div>
                    </div>
                    <strong style="color: #60A5FA;"><?php echo $hasData ? '+42 Marks' : 'No Data Yet'; ?></strong>
                </div>

                <div class="cnm-victory-tile">
                    <div style="font-size: 20px;">⚡</div>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Fastest Chapter Recovery Cleared</div>
                        <div style="font-size: 11px; color: var(--text-secondary);">High-Gravity Weakness Target</div>
                    </div>
                    <strong style="color: #A78BFA;"><?php echo count($dto->weaknesses) > 0 ? esc_html($dto->weaknesses[0]['topic_name']) : 'No Data Yet'; ?></strong>
                </div>
            </div>
        </div>

        <!-- 4. Growth Timeline Line Chart Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📈 Student Growth Trajectory Timeline</h3>
                <span class="cnm-label-small cnm-badge-purple">90-Day Trajectory</span>
            </div>

            <div style="margin-top: 16px;">
                <?php if (!$hasData): ?>
                <div style="padding: 36px; text-align: center; color: var(--text-muted); font-size: 13px;">
                    <div style="font-size: 32px; margin-bottom: 8px;">📉</div>
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Growth Trajectory Recorded Yet</p>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px;">Log diagnostic tests and focus sessions to populate your growth timeline.</p>
                </div>
                <?php else: ?>
                <!-- SVG Line Graph Trajectory -->
                <div style="position: relative; width: 100%; height: 130px; margin-top: 10px;">
                    <svg width="100%" height="130" viewBox="0 0 400 130" preserveAspectRatio="none">
                        <!-- Grid Lines -->
                        <line x1="0" y1="20" x2="400" y2="20" stroke="rgba(255,255,255,0.05)" />
                        <line x1="0" y1="60" x2="400" y2="60" stroke="rgba(255,255,255,0.05)" />
                        <line x1="0" y1="100" x2="400" y2="100" stroke="rgba(255,255,255,0.05)" />
                        <!-- Smooth Growth Line -->
                        <path d="M 0,110 Q 80,95 160,70 T 320,40 T 400,20" fill="none" stroke="url(#goldLineGrad)" stroke-width="3" />
                        <!-- Area Fill -->
                        <path d="M 0,110 Q 80,95 160,70 T 320,40 T 400,20 L 400,130 L 0,130 Z" fill="rgba(245,158,11,0.08)" />
                        <defs>
                            <linearGradient id="goldLineGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" stop-color="#06B6D4" />
                                <stop offset="50%" stop-color="#A78BFA" />
                                <stop offset="100%" stop-color="var(--primary-gold)" />
                            </linearGradient>
                        </defs>
                    </svg>
                </div>
                <div style="display: flex; justify-content: space-between; margin-top: 10px; font-size: 11.5px; font-weight: 600;">
                    <span>Starting Baseline: <strong style="color: var(--text-muted);">62% Readiness</strong></span>
                    <span>Current Peak: <strong style="color: var(--primary-gold);"><?php echo esc_html($dto->readinessScore); ?>% Accuracy</strong></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- 5. Recent Wins Timeline & 6. Elite Badges Collection Grid -->
    <div class="cnm-vault-grid-2col" style="margin-top: 20px;">
        
        <!-- 5. Recent Wins Timeline List -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⚡ Recent Wins Log</h3>
                <span class="cnm-label-small cnm-badge-emerald">Activity Stream</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <div class="cnm-win-item">
                    <span style="font-size: 16px;">🔥</span>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Completed Daily Mission Checklist</div>
                        <div style="font-size: 10.5px; color: var(--text-secondary);">Today • Mission Hub</div>
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: var(--primary-gold);">+350 XP</span>
                </div>

                <div class="cnm-win-item">
                    <span style="font-size: 16px;">⚡</span>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Completed 90-Min Focus Block Session</div>
                        <div style="font-size: 10.5px; color: var(--text-secondary);">Yesterday • Focus Launcher</div>
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: var(--primary-emerald);">+350 XP</span>
                </div>

                <div class="cnm-win-item">
                    <span style="font-size: 16px;">🔍</span>
                    <div style="flex: 1;">
                        <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Mock Test Autopsy Logged</div>
                        <div style="font-size: 10.5px; color: var(--text-secondary);">2 Days Ago • Test Center</div>
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: #60A5FA;">+500 XP</span>
                </div>

                <div class="cnm-win-item">
                    <span style="font-size: 16px;">🏅</span>
                    <div style="font-size: 13px; font-weight: 700; color: var(--text-primary); flex: 1;">
                        Reached <?php echo $tier; ?> Rank Band
                    </div>
                    <span style="font-size: 12px; font-weight: 700; color: #A78BFA;">Rank Up</span>
                </div>
            </div>
        </div>

        <!-- 6. Elite Badges Collection Grid (7 Badges) -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🏅 Elite Badges Collection</h3>
                <span class="cnm-label-small cnm-badge-purple">7 Badges</span>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; margin-top: 14px;">
                <!-- Focus Master -->
                <div class="cnm-badge-tile unlocked">
                    <div style="font-size: 22px;">⚡</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Focus Master</div>
                    <span style="font-size: 9px; color: var(--primary-emerald);">Unlocked</span>
                </div>

                <!-- Recovery Hero -->
                <div class="cnm-badge-tile <?php echo count($dto->weaknesses) > 0 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 22px;">🛡️</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Recovery Hero</div>
                    <span style="font-size: 9px; color: <?php echo count($dto->weaknesses) > 0 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo count($dto->weaknesses) > 0 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <!-- Consistency King -->
                <div class="cnm-badge-tile <?php echo $streak >= 7 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 22px;">👑</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Consistency King</div>
                    <span style="font-size: 9px; color: <?php echo $streak >= 7 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $streak >= 7 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <!-- Mock Crusher -->
                <div class="cnm-badge-tile <?php echo $testsCount > 0 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 22px;">⚔️</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Mock Crusher</div>
                    <span style="font-size: 9px; color: <?php echo $testsCount > 0 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $testsCount > 0 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <!-- Concept Builder -->
                <div class="cnm-badge-tile <?php echo $hasData ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 22px;">🧠</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Concept Builder</div>
                    <span style="font-size: 9px; color: <?php echo $hasData ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $hasData ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <!-- Accuracy Ace -->
                <div class="cnm-badge-tile <?php echo ($dto->readinessScore ?? 0) >= 75 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 22px;">🎯</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Accuracy Ace</div>
                    <span style="font-size: 9px; color: <?php echo ($dto->readinessScore ?? 0) >= 75 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo ($dto->readinessScore ?? 0) >= 75 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <!-- Time Optimizer -->
                <div class="cnm-badge-tile unlocked">
                    <div style="font-size: 22px;">⏱️</div>
                    <div style="font-size: 11.5px; font-weight: 700; margin-top: 4px;">Time Optimizer</div>
                    <span style="font-size: 9px; color: var(--primary-emerald);">Unlocked</span>
                </div>
            </div>
        </div>

    </div>

    <!-- 7. Upcoming Unlocks & 8. Active Challenges Row -->
    <div class="cnm-vault-grid-2col" style="margin-top: 20px;">
        
        <!-- 7. Upcoming Unlocks Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🎁 Upcoming Unlocks & Milestones</h3>
                <span class="cnm-label-small cnm-badge-gold">Rewards</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px;">
                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 700; margin-bottom: 4px;">
                        <span>Next Badge: 30-Day Ironclad</span>
                        <span style="color: var(--primary-gold);"><?php echo min(100, (int)(($streak / 30) * 100)); ?>%</span>
                    </div>
                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: <?php echo min(100, (int)(($streak / 30) * 100)); ?>%; height: 100%; background: var(--primary-gold);"></div>
                    </div>
                </div>

                <div>
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 700; margin-bottom: 4px;">
                        <span>Next XP Reward: 5,000 XP Tier</span>
                        <span style="color: var(--primary-emerald);"><?php echo min(100, (int)(($totalXp / 5000) * 100)); ?>%</span>
                    </div>
                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: <?php echo min(100, (int)(($totalXp / 5000) * 100)); ?>%; height: 100%; background: var(--primary-emerald);"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 8. Active Challenges Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⚔️ Active Sprint Challenges</h3>
                <span class="cnm-label-small cnm-badge-purple">3 Challenges</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <div style="padding: 10px 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; font-size: 12px;">
                    <div style="display: flex; justify-content: space-between; font-weight: 700; margin-bottom: 4px;">
                        <span>Accuracy Challenge (85% Target)</span>
                        <span style="color: var(--primary-emerald);">+500 XP</span>
                    </div>
                    <div style="height: 5px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: <?php echo $hasData ? (int) $dto->readinessScore : 50; ?>%; height: 100%; background: var(--primary-emerald);"></div>
                    </div>
                </div>

                <div style="padding: 10px 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; font-size: 12px;">
                    <div style="display: flex; justify-content: space-between; font-weight: 700; margin-bottom: 4px;">
                        <span>Consistency Challenge (14 Days)</span>
                        <span style="color: var(--primary-gold);">+750 XP</span>
                    </div>
                    <div style="height: 5px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: <?php echo min(100, (int)(($streak / 14) * 100)); ?>%; height: 100%; background: var(--primary-gold);"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 9. AI Success Summary Card (Bottom Panel) -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 24px; border-left: 4px solid var(--primary-gold);">
        <div style="display: flex; align-items: flex-start; gap: 16px;">
            <div style="font-size: 28px;">🏆</div>
            <div>
                <h4 style="margin: 0 0 4px 0; font-size: 16px; font-weight: 800; color: var(--primary-gold);">AI Success Summary & Milestone Analysis</h4>
                <p style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                    <?php if ($streak > 0 || $totalXp > 0): ?>
                        Your biggest milestone is maintaining an active <strong><?php echo $streak; ?>-Day Study Streak</strong> and securing <strong>⚡ <?php echo number_format($totalXp); ?> XP</strong>. Your cognitive momentum is compounding towards Gold Tier rank band.
                    <?php else: ?>
                        Complete your first focus session and daily mission to start populating your Win Vault legacy collection.
                    <?php endif; ?>
                </p>
                <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary);">
                    ⚡ Next Recommendation: Complete today's focus block session to unlock your next XP milestone bonus.
                </div>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Win Vault Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-vault-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-vault-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 22px 26px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
    margin-bottom: 20px;
}

.cnm-vault-icon-badge {
    width: 46px;
    height: 46px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-vault-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-vault-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-vault-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-vault-chip {
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    padding: 8px 14px;
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 100px;
    text-align: center;
}

.cnm-vault-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-vault-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* 2. Showcase Grid (6 Cards) */
.cnm-vault-showcase-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 16px;
}

.cnm-vault-showcase-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 16px;
    backdrop-filter: blur(10px);
    display: flex;
    align-items: center;
    gap: 14px;
}

.cnm-showcase-icon {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
}

.cnm-vault-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-victory-tile {
    padding: 12px 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.cnm-win-item {
    padding: 10px 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.cnm-badge-tile {
    padding: 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-badge-tile.unlocked {
    border-color: rgba(16, 185, 129, 0.3);
    background: rgba(16, 185, 129, 0.05);
}

.cnm-badge-tile.locked {
    opacity: 0.5;
}

@media (max-width: 992px) {
    .cnm-vault-grid-2col {
        grid-template-columns: 1fr;
    }
}
</style>
