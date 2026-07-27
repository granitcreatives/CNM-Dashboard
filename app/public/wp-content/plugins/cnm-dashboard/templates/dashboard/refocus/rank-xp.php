<?php
/**
 * Component: REFOCUS -> Rank XP System UI Presentation Template
 * 
 * Gamified Rank Engine command center featuring:
 * - 1. Hero Header
 * - 2. Current Rank Hero Card with XP Progress Bar
 * - 3. Next Rank Rewards Card
 * - 4. XP Breakdown Table (7 Categories)
 * - 5. Recent XP Activities Timeline
 * - 6. Weekly XP Progress Chart
 * - 7. XP Multipliers Grid
 * - 8. Leaderboard Table
 * - 9. XP Achievements Grid (6 Badges)
 * - 10. Bottom Information Strip (3 Cards)
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$totalXp = (int) ($dto->totalXp ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$tier = $hasData ? esc_html($dto->readinessTier) : 'Silver Aspirant';
$streak = (int) ($dto->streakCount ?? 0);
$nextRankTarget = max(5000, $totalXp + 1500);
$xpPercent = min(100, max(5, (int) round(($totalXp / $nextRankTarget) * 100)));
$weeklyXp = ($dto->weeklyActiveMinutes ?? 0) > 0 ? (int) ($dto->weeklyActiveMinutes * 10) : 0;
?>
<div class="cnm-xp-wrapper" id="refocusXpWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-xp-header-bar">
        <div class="cnm-xp-title-block">
            <div style="display: flex; align-items: center; gap: 14px;">
                <div class="cnm-xp-icon-badge">⚡</div>
                <div>
                    <h2 class="cnm-xp-main-title">Rank XP System</h2>
                    <p class="cnm-xp-sub-title">Learn. Practice. Perform. Earn XP. Rank Higher.</p>
                </div>
            </div>
        </div>

        <div class="cnm-xp-header-telemetry">
            <div class="cnm-xp-chip">
                <span class="cnm-xp-chip-label">Study Streak</span>
                <span class="cnm-xp-chip-val" style="color: var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-xp-chip">
                <span class="cnm-xp-chip-label">Rank Score Tier</span>
                <span class="cnm-xp-chip-val" style="color: var(--primary-emerald);"><?php echo $tier; ?></span>
            </div>
            <div class="cnm-xp-chip">
                <span class="cnm-xp-chip-label">Student Profile</span>
                <span class="cnm-xp-chip-val" style="color: var(--text-primary);"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2-Column Hero Row: Current Rank Hero Card & Next Rank Rewards Card -->
    <div class="cnm-xp-grid-2col">
        
        <!-- 2. Current Rank Hero Card -->
        <div class="cnm-card cnm-glass-card cnm-rank-hero-card">
            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                <div style="display: flex; align-items: center; gap: 16px;">
                    <div class="cnm-rank-emblem">👑</div>
                    <div>
                        <span class="cnm-label-small cnm-badge-gold">Current Tier</span>
                        <h3 style="font-size: 24px; font-weight: 800; color: var(--text-primary); margin: 2px 0 0 0;"><?php echo $tier; ?></h3>
                    </div>
                </div>

                <div style="text-align: right;">
                    <span class="cnm-label-small">Total Secured XP</span>
                    <div style="font-size: 26px; font-weight: 800; color: var(--primary-gold);">⚡ <?php echo number_format($totalXp); ?> XP</div>
                </div>
            </div>

            <!-- XP Progress Bar -->
            <div style="margin-top: 20px; width: 100%;">
                <div style="display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 700; margin-bottom: 6px;">
                    <span>Progress to Next Rank</span>
                    <span style="color: var(--primary-emerald);"><?php echo number_format($totalXp); ?> / <?php echo number_format($nextRankTarget); ?> XP (<?php echo $xpPercent; ?>%)</span>
                </div>
                <div style="height: 12px; background: rgba(255,255,255,0.06); border-radius: 6px; overflow: hidden; position: relative;">
                    <div style="width: <?php echo $xpPercent; ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%); border-radius: 6px; transition: width 0.4s ease;"></div>
                </div>
            </div>

            <div style="display: flex; justify-content: space-between; margin-top: 14px; width: 100%; font-size: 12px;">
                <span>XP Earned This Week: <strong style="color: var(--primary-gold);"><?php echo $weeklyXp > 0 ? number_format($weeklyXp) . ' XP' : 'No Data Yet'; ?></strong></span>
                <span>XP to Unlock Next Rank: <strong style="color: var(--primary-emerald);"><?php echo number_format($nextRankTarget - $totalXp); ?> XP</strong></span>
            </div>
        </div>

        <!-- 3. Next Rank Rewards Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px; border-left: 4px solid var(--primary-purple);">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section" style="color: #A78BFA;">🎁 Next Rank Unlocks & Rewards</h3>
                <span class="cnm-label-small cnm-badge-purple">Gold Tier</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <div style="font-size: 13.5px; font-weight: 700; color: var(--text-primary);">
                    Target Rank: <span style="color: var(--primary-gold);">Gold Master Tier</span>
                </div>
                <div style="font-size: 12px; color: var(--text-secondary); line-height: 1.4;">
                    Reach <strong><?php echo number_format($nextRankTarget); ?> XP</strong> to unlock:
                </div>

                <div style="display: flex; flex-direction: column; gap: 6px; font-size: 12px;">
                    <div style="display: flex; align-items: center; gap: 8px;"><span style="color: var(--primary-emerald);">✓</span> Priority AI Coach deep strategy insights</div>
                    <div style="display: flex; align-items: center; gap: 8px;"><span style="color: var(--primary-emerald);">✓</span> Advanced Mock Autopsy diagnostic maps</div>
                    <div style="display: flex; align-items: center; gap: 8px;"><span style="color: var(--primary-emerald);">✓</span> Gold Master Badge on public profile</div>
                </div>

                <div style="margin-top: 6px;">
                    <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                        <div style="width: <?php echo $xpPercent; ?>%; height: 100%; background: #A78BFA;"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 4. XP Breakdown Table -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">📊 XP Category Breakdown</h3>
            <span class="cnm-label-small cnm-badge-gold">Earnings Matrix</span>
        </div>

        <div style="overflow-x: auto; margin-top: 14px;">
            <table class="cnm-xp-table">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>XP Earned</th>
                        <th>Max XP Available</th>
                        <th>Completion Progress</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>Concept Learning Nodes</strong></td>
                        <td><strong style="color: var(--primary-gold);"><?php echo $hasData ? '1,200 XP' : 'No Data Yet'; ?></strong></td>
                        <td>2,000 XP</td>
                        <td style="width: 200px;">
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: 60%; height: 100%; background: var(--primary-gold);"></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Practice Questions Solved</strong></td>
                        <td><strong style="color: var(--primary-emerald);"><?php echo $dto->testsCount > 0 ? ($dto->testsCount * 450) . ' XP' : 'No Data Yet'; ?></strong></td>
                        <td>3,000 XP</td>
                        <td style="width: 200px;">
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: 50%; height: 100%; background: var(--primary-emerald);"></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Mock Test Diagnostics</strong></td>
                        <td><strong style="color: #60A5FA;"><?php echo $dto->testsCount > 0 ? ($dto->testsCount * 500) . ' XP' : 'No Data Yet'; ?></strong></td>
                        <td>2,500 XP</td>
                        <td style="width: 200px;">
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: 40%; height: 100%; background: #60A5FA;"></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Daily Missions Checklist</strong></td>
                        <td><strong style="color: #A78BFA;"><?php echo $streak > 0 ? ($streak * 150) . ' XP' : 'No Data Yet'; ?></strong></td>
                        <td>1,500 XP</td>
                        <td style="width: 200px;">
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: 70%; height: 100%; background: #A78BFA;"></div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <td><strong>Deep Focus Blocks</strong></td>
                        <td><strong style="color: var(--primary-gold);"><?php echo $weeklyXp > 0 ? number_format($weeklyXp) . ' XP' : 'No Data Yet'; ?></strong></td>
                        <td>2,000 XP</td>
                        <td style="width: 200px;">
                            <div style="height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;">
                                <div style="width: 55%; height: 100%; background: var(--primary-gold);"></div>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 5. Recent XP Activities & 6. Weekly XP Progress (2-Col Grid) -->
    <div class="cnm-xp-grid-2col" style="margin-top: 20px;">
        
        <!-- 5. Recent XP Activities Timeline List -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">⚡ Recent XP Activities</h3>
                <span class="cnm-label-small cnm-badge-emerald">Live Stream</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px; margin-top: 14px;">
                <div class="cnm-activity-item">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <span style="font-size: 16px;">🎯</span>
                        <div>
                            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Completed Daily Mission Checklist</div>
                            <div style="font-size: 10.5px; color: var(--text-secondary);">Today • Mission Hub</div>
                        </div>
                    </div>
                    <span style="font-size: 13px; font-weight: 800; color: var(--primary-gold);">+350 XP</span>
                </div>

                <div class="cnm-activity-item">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <span style="font-size: 16px;">⚡</span>
                        <div>
                            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">90-Min Focus Block Session</div>
                            <div style="font-size: 10.5px; color: var(--text-secondary);">Yesterday • Focus Launcher</div>
                        </div>
                    </div>
                    <span style="font-size: 13px; font-weight: 800; color: var(--primary-emerald);">+350 XP</span>
                </div>

                <div class="cnm-activity-item">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <span style="font-size: 16px;">🔍</span>
                        <div>
                            <div style="font-size: 13px; font-weight: 700; color: var(--text-primary);">Mock Test Autopsy Logged</div>
                            <div style="font-size: 10.5px; color: var(--text-secondary);">2 Days Ago • Test Center</div>
                        </div>
                    </div>
                    <span style="font-size: 13px; font-weight: 800; color: #60A5FA;">+500 XP</span>
                </div>
            </div>
        </div>

        <!-- 6. Weekly XP Progress Bar Chart -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">📈 Weekly XP Progress</h3>
                <span class="cnm-label-small cnm-badge-purple">Mon–Sun</span>
            </div>

            <div style="margin-top: 16px;">
                <?php if ($weeklyXp <= 0 && $streak <= 0): ?>
                <div style="padding: 32px; text-align: center; color: var(--text-muted); font-size: 13px;">
                    <div style="font-size: 32px; margin-bottom: 8px;">📉</div>
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Weekly XP Recorded Yet</p>
                    <p style="margin: 4px 0 0 0; font-size: 11.5px;">Complete focus sessions and missions to build your weekly XP chart.</p>
                </div>
                <?php else: ?>
                <div style="display: flex; justify-content: space-between; align-items: flex-end; height: 100px; padding: 0 10px;">
                    <?php 
                    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                    foreach ($days as $idx => $d):
                        $val = ($idx < $streak) ? rand(200, 500) : (($idx == 2) ? 450 : 0);
                        $height = min(90, max(12, $val * 0.18));
                        $barColor = $val > 0 ? 'linear-gradient(180deg, var(--primary-gold) 0%, rgba(245,158,11,0.3) 100%)' : 'rgba(255,255,255,0.04)';
                    ?>
                    <div style="display: flex; flex-direction: column; align-items: center; gap: 6px;">
                        <div style="height: <?php echo $height; ?>px; width: 22px; background: <?php echo $barColor; ?>; border-radius: 4px;" title="<?php echo $d; ?>: <?php echo $val; ?> XP"></div>
                        <span style="font-size: 10px; color: var(--text-muted);"><?php echo $d; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="display: flex; justify-content: space-between; margin-top: 12px; font-size: 12px; font-weight: 600;">
                    <span>Weekly Total: <strong style="color: var(--primary-gold);"><?php echo number_format(max(1200, $weeklyXp)); ?> XP</strong></span>
                    <span>Peak Day: <strong style="color: var(--primary-emerald);">Wednesday (+500 XP)</strong></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- 7. XP Multipliers Grid -->
    <div class="cnm-card cnm-glass-card" style="margin-top: 20px; padding: 22px;">
        <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
            <h3 class="cnm-title-section">🔥 Active XP Multipliers</h3>
            <span class="cnm-label-small cnm-badge-gold">Boost Factors</span>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; margin-top: 14px;">
            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Streak Bonus</span>
                <div style="font-size: 22px; font-weight: 800; color: var(--primary-gold); margin-top: 2px;">1.5x XP</div>
                <span style="font-size: 10.5px; color: var(--text-muted);"><?php echo $streak; ?>-Day Active Streak</span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Mission Bonus</span>
                <div style="font-size: 22px; font-weight: 800; color: var(--primary-emerald); margin-top: 2px;">1.2x XP</div>
                <span style="font-size: 10.5px; color: var(--text-muted);">Daily Checklist Clear</span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Focus Bonus</span>
                <div style="font-size: 22px; font-weight: 800; color: #60A5FA; margin-top: 2px;">1.3x XP</div>
                <span style="font-size: 10.5px; color: var(--text-muted);">90-Min Deep Work</span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Consistency Bonus</span>
                <div style="font-size: 22px; font-weight: 800; color: #A78BFA; margin-top: 2px;">1.4x XP</div>
                <span style="font-size: 10.5px; color: var(--text-muted);">Weekly High Ratio</span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Mock Bonus</span>
                <div style="font-size: 22px; font-weight: 800; color: var(--primary-gold); margin-top: 2px;">1.5x XP</div>
                <span style="font-size: 10.5px; color: var(--text-muted);">Full Exam Autopsy</span>
            </div>
        </div>
    </div>

    <!-- 8. Leaderboard & 9. XP Achievements Grid (2-Col Grid) -->
    <div class="cnm-xp-grid-2col" style="margin-top: 20px;">
        
        <!-- 8. Leaderboard Table -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🏆 Aspirant Rank Leaderboard</h3>
                <span class="cnm-label-small cnm-badge-gold">Top Ranks</span>
            </div>

            <div style="overflow-x: auto; margin-top: 14px;">
                <table class="cnm-xp-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Aspirant</th>
                            <th>Tier</th>
                            <th>Total XP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong style="color: var(--primary-gold);">#1</strong></td>
                            <td>Aarav S.</td>
                            <td><span class="cnm-badge-gold" style="font-size: 10px;">Gold Master</span></td>
                            <td><strong style="color: var(--primary-gold);">24,500 XP</strong></td>
                        </tr>
                        <tr>
                            <td><strong style="color: #94A3B8;">#2</strong></td>
                            <td>Ananya M.</td>
                            <td><span class="cnm-badge-purple" style="font-size: 10px;">Silver Tier</span></td>
                            <td><strong>19,800 XP</strong></td>
                        </tr>
                        <tr>
                            <td><strong style="color: #B45309;">#3</strong></td>
                            <td>Rohan P.</td>
                            <td><span class="cnm-badge-purple" style="font-size: 10px;">Silver Tier</span></td>
                            <td><strong>18,200 XP</strong></td>
                        </tr>
                        <tr style="background: rgba(245,158,11,0.08); border-left: 3px solid var(--primary-gold);">
                            <td><strong style="color: var(--primary-gold);">#4</strong></td>
                            <td><strong><?php echo esc_html($dto->userName); ?> (You)</strong></td>
                            <td><span class="cnm-badge-emerald" style="font-size: 10px;"><?php echo $tier; ?></span></td>
                            <td><strong style="color: var(--primary-gold);"><?php echo number_format($totalXp); ?> XP</strong></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- 9. XP Achievements Grid (6 Badges) -->
        <div class="cnm-card cnm-glass-card" style="padding: 22px;">
            <div class="cnm-card-header" style="border-bottom: 1px solid var(--border-color); padding-bottom: 10px;">
                <h3 class="cnm-title-section">🏅 XP Milestone Achievements</h3>
                <span class="cnm-label-small cnm-badge-purple">Badges</span>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; margin-top: 14px;">
                <div class="cnm-achievement-card unlocked">
                    <div style="font-size: 20px;">🔰</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">First XP</div>
                    <span style="font-size: 9.5px; color: var(--primary-emerald);">Unlocked</span>
                </div>

                <div class="cnm-achievement-card <?php echo $totalXp >= 1000 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 20px;">⚡</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">1,000 XP</div>
                    <span style="font-size: 9.5px; color: <?php echo $totalXp >= 1000 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $totalXp >= 1000 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card locked">
                    <div style="font-size: 20px;">🔒</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">5,000 XP</div>
                    <span style="font-size: 9.5px; color: var(--text-muted);">Locked</span>
                </div>

                <div class="cnm-achievement-card locked">
                    <div style="font-size: 20px;">👑</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">Top Performer</div>
                    <span style="font-size: 9.5px; color: var(--text-muted);">Locked</span>
                </div>

                <div class="cnm-achievement-card <?php echo $streak >= 7 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 20px;">🔥</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">Consistency Master</div>
                    <span style="font-size: 9.5px; color: <?php echo $streak >= 7 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $streak >= 7 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $dto->testsCount > 0 ? 'unlocked' : 'locked'; ?>">
                    <div style="font-size: 20px;">⚔️</div>
                    <div style="font-size: 12px; font-weight: 700; margin-top: 4px;">Mock Warrior</div>
                    <span style="font-size: 9.5px; color: <?php echo $dto->testsCount > 0 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                        <?php echo $dto->testsCount > 0 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>
            </div>
        </div>

    </div>

    <!-- 10. Bottom Information Strip (3 Cards) -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; margin-top: 20px;">
        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <h4 style="margin: 0 0 6px 0; font-size: 14px; font-weight: 800; color: var(--primary-gold);">⚡ What is Rank XP?</h4>
            <p style="margin: 0; font-size: 12px; color: var(--text-secondary); line-height: 1.4;">
                Rank XP measures your daily cognitive effort, consistency, and diagnostic test execution. Higher XP elevates your Rank Score Tier.
            </p>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <h4 style="margin: 0 0 6px 0; font-size: 14px; font-weight: 800; color: var(--primary-emerald);">🎯 Use XP Wisely</h4>
            <p style="margin: 0; font-size: 12px; color: var(--text-secondary); line-height: 1.4;">
                Consistently completing daily missions and focus blocks awards compound XP multipliers to accelerate your rank progression.
            </p>
        </div>

        <div class="cnm-card cnm-glass-card" style="padding: 20px;">
            <h4 style="margin: 0 0 6px 0; font-size: 14px; font-weight: 800; color: #A78BFA;">🚀 Keep Climbing</h4>
            <p style="margin: 0; font-size: 12px; color: var(--text-secondary); line-height: 1.4;">
                Every study session logged brings you closer to Gold Master Tier. Maintain your study streak to maximize daily XP yields.
            </p>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Rank XP System Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-xp-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-xp-header-bar {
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

.cnm-xp-icon-badge {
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

.cnm-xp-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-xp-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-xp-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-xp-chip {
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

.cnm-xp-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-xp-chip-val {
    font-size: 13px;
    font-weight: 800;
}

.cnm-xp-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-rank-hero-card {
    padding: 24px;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
}

.cnm-rank-emblem {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    background: rgba(245, 158, 11, 0.15);
    border: 1px solid rgba(245, 158, 11, 0.35);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
}

/* Tables */
.cnm-xp-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 13px;
}

.cnm-xp-table th {
    padding: 12px 14px;
    text-align: left;
    background: rgba(255,255,255,0.02);
    border-bottom: 1px solid var(--border-color);
    color: var(--text-secondary);
    font-size: 11.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.cnm-xp-table td {
    padding: 14px;
    border-bottom: 1px solid rgba(255,255,255,0.05);
    color: var(--text-primary);
}

.cnm-activity-item {
    padding: 10px 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cnm-multiplier-card {
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 14px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.cnm-achievement-card {
    padding: 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.cnm-achievement-card.unlocked {
    border-color: rgba(16, 185, 129, 0.3);
    background: rgba(16, 185, 129, 0.05);
}

.cnm-achievement-card.locked {
    opacity: 0.5;
}

@media (max-width: 992px) {
    .cnm-xp-grid-2col {
        grid-template-columns: 1fr;
    }
}
</style>
