<?php
/**
 * Component: REWIRE → WIN VAULT™
 *
 * "Celebrate progress. Collect wins. Build evidence."
 *
 * @var object $dto DashboardDTO
 */

$studentId   = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::resolveStudentId($dto->studentId ?? 0);
$studentName = esc_html($dto->userName ?? 'Student Member');
$targetExam  = esc_html($dto->targetExam ?? 'JEE Advanced 2026');
$restNonce   = wp_create_nonce('wp_rest');
$siteUrl     = site_url();

global $wpdb;
$tableWins = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::ensureWinVaultTableSchema($wpdb);

// Fetch initial win summary and history from controller
$summaryData = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultSummary($studentId);
$historyWins = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getWinVaultHistory($studentId, 20, 0);

$totalWinsCount = (int)($summaryData['total_wins'] ?? 0);
$isColdStart    = ($totalWinsCount === 0);
?>

<style>
.cnm-win-vault-container {
    max-width: 960px;
    margin: 0 auto;
    padding: 24px 16px;
    color: #F8FAFC;
    font-family: Inter, system-ui, -apple-system, sans-serif;
}
.cnm-win-card {
    background: rgba(15, 23, 42, 0.85);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4);
    backdrop-filter: blur(12px);
    transition: transform 0.2s ease, border-color 0.2s ease;
}
.cnm-win-card:hover {
    border-color: rgba(245, 158, 11, 0.3);
}
.cnm-badge-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 16px;
}
.cnm-badge-card {
    background: rgba(0, 0, 0, 0.35);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 16px;
    text-align: center;
    position: relative;
    overflow: hidden;
    transition: all 0.2s ease;
}
.cnm-badge-card.unlocked {
    border-color: rgba(245, 158, 11, 0.4);
    background: linear-gradient(135deg, rgba(245, 158, 11, 0.08) 0%, rgba(15, 23, 42, 0.9) 100%);
}
.cnm-timeline-item {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    padding: 16px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 12px;
    margin-bottom: 12px;
    transition: all 0.2s ease;
}
.cnm-timeline-item:hover {
    border-color: rgba(245, 158, 11, 0.3);
    transform: translateX(4px);
}
.cnm-progress-bar-bg {
    width: 100%;
    height: 8px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 4px;
    overflow: hidden;
}
.cnm-progress-bar-fill {
    height: 100%;
    background: linear-gradient(90deg, #F59E0B 0%, #10B981 100%);
    border-radius: 4px;
    transition: width 0.4s ease;
}
</style>

<div class="cnm-win-vault-container" id="winVaultWrapper">

    <!-- ═══════════════════════════════════════
         1. PAGE HEADER & HERO METRICS
    ════════════════════════════════════════ -->
    <div style="margin-bottom:28px;">
        <a href="#rewire" onclick="if(window.location.hash!=='#rewire'){window.location.hash='rewire';}" style="display:inline-flex; align-items:center; gap:6px; color:#38BDF8; font-size:13px; font-weight:600; text-decoration:none; margin-bottom:16px;">
            ← Back to REWIRE Dashboard
        </a>
        <div style="font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1.5px; text-transform:uppercase; margin-bottom:6px;">
            CNM SYSTEM LABS → REWIRE
        </div>
        <h1 style="font-size:32px; font-weight:900; color:#FFF; margin:0 0 8px 0; letter-spacing:-0.5px; display:flex; align-items:center; gap:12px;">
            🏆 WIN VAULT™
        </h1>
        <p style="font-size:15px; color:rgba(255,255,255,0.7); margin:0 0 20px 0; line-height:1.5;">
            "Celebrate progress. Collect wins. Build evidence."
        </p>

        <!-- Student Meta Header Bar -->
        <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:16px; padding:16px 20px; background:rgba(15,23,42,0.9); border:1px solid rgba(245,158,11,0.3); border-radius:14px; box-shadow:0 4px 20px rgba(0,0,0,0.3);">
            <div style="display:flex; align-items:center; gap:12px;">
                <div style="width:42px; height:42px; border-radius:50%; background:linear-gradient(135deg, #F59E0B, #D97706); display:flex; align-items:center; justify-content:center; font-weight:900; color:#000; font-size:18px;">
                    <?php echo strtoupper(substr($studentName, 0, 1)); ?>
                </div>
                <div>
                    <div style="font-size:15px; font-weight:800; color:#FFF;"><?php echo $studentName; ?></div>
                    <div style="font-size:12px; color:#38BDF8; font-weight:600;"><?php echo $targetExam; ?></div>
                </div>
            </div>
            <div style="display:flex; align-items:center; gap:24px;">
                <div style="text-align:center;">
                    <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">Current Streak</div>
                    <div style="font-size:18px; font-weight:900; color:#F59E0B;" id="wvHeaderStreak">
                        🔥 <?php echo (int)($summaryData['streak_days'] ?? 0); ?> Days
                    </div>
                </div>
                <div style="height:28px; width:1px; background:rgba(255,255,255,0.12);"></div>
                <div style="text-align:center;">
                    <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">Rank Engine Score</div>
                    <div style="font-size:18px; font-weight:900; color:#10B981;" id="wvHeaderRank">
                        ⚡ <?php echo (int)($summaryData['rank_score'] ?? 75); ?> / 100
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- COLD START BANNER (IF 0 WINS) -->
    <?php if ($isColdStart): ?>
    <div class="cnm-win-card" id="wvColdStartBanner" style="border-color:rgba(56,189,248,0.4); background:linear-gradient(135deg, rgba(56,189,248,0.1) 0%, rgba(15,23,42,0.95) 100%); text-align:center; padding:36px 24px;">
        <div style="font-size:40px; margin-bottom:12px;">🌟</div>
        <h3 style="font-size:22px; font-weight:900; color:#FFF; margin:0 0 8px 0;">YOUR FIRST WIN IS WAITING</h3>
        <p style="font-size:14px; color:rgba(255,255,255,0.7); max-width:540px; margin:0 auto 20px auto; line-height:1.6;">
            Complete your first meaningful CNM action—like finishing a Focus Block, creating an Identity Audit, or completing a Daily Mission—and your Win Vault will begin building your permanent evidence of progress.
        </p>
        <a href="#refocus-missions" onclick="if(window.location.hash!=='#refocus-missions'){window.location.hash='refocus-missions';}" style="display:inline-block; background:linear-gradient(135deg, #F59E0B 0%, #D97706 100%); border:none; color:#000; padding:12px 24px; border-radius:10px; font-weight:900; font-size:14px; text-decoration:none; box-shadow:0 4px 16px rgba(245,158,11,0.3);">
            START TODAY'S MISSION →
        </a>
    </div>
    <?php endif; ?>

    <!-- ═══════════════════════════════════════
         2. SECTION 1 — ACHIEVEMENT SHOWCASE
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
            <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0; letter-spacing:0.5px; display:flex; align-items:center; gap:8px;">
                ⭐ ACHIEVEMENT SHOWCASE
            </h2>
            <span style="font-size:12px; color:rgba(255,255,255,0.5); font-weight:600;">Top Milestones</span>
        </div>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:12px;" id="wvAchievementShowcase">
            <?php 
            $showcase = $summaryData['showcase_achievements'] ?? [];
            foreach ($showcase as $ach): 
            ?>
                <div style="padding:14px; background:rgba(0,0,0,0.4); border:1px solid rgba(245,158,11,0.25); border-radius:12px; text-align:center;">
                    <div style="font-size:26px; margin-bottom:6px;"><?php echo esc_html($ach['icon'] ?? '🏆'); ?></div>
                    <div style="font-size:13px; font-weight:800; color:#FFF; margin-bottom:2px;"><?php echo esc_html($ach['title']); ?></div>
                    <div style="font-size:11px; color:rgba(255,255,255,0.6);"><?php echo esc_html($ach['subtitle']); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. SECTION 2 — VICTORY MOMENTS
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0 0 16px 0; letter-spacing:0.5px;">
            🔥 VICTORY MOMENTS
        </h2>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:14px;" id="wvVictoryMoments">
            <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">BEST MOCK SCORE</div>
                <div style="font-size:22px; font-weight:900; color:#10B981; margin-top:4px;">
                    <?php echo esc_html($summaryData['victory_moments']['best_mock'] ?? 'Collecting...'); ?>
                </div>
            </div>
            <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">LONGEST STREAK</div>
                <div style="font-size:22px; font-weight:900; color:#F59E0B; margin-top:4px;">
                    <?php echo esc_html($summaryData['victory_moments']['longest_streak'] ?? 'Collecting...'); ?>
                </div>
            </div>
            <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">BIGGEST IMPROVEMENT</div>
                <div style="font-size:22px; font-weight:900; color:#38BDF8; margin-top:4px;">
                    <?php echo esc_html($summaryData['victory_moments']['biggest_improvement'] ?? 'Collecting...'); ?>
                </div>
            </div>
            <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">HIGHEST ACCURACY</div>
                <div style="font-size:22px; font-weight:900; color:#A78BFA; margin-top:4px;">
                    <?php echo esc_html($summaryData['victory_moments']['highest_accuracy'] ?? 'Collecting...'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         4. SECTION 3 — RECENT WINS (TIMELINE)
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:18px;">
            <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0; letter-spacing:0.5px;">
                📜 RECENT WINS TIMELINE
            </h2>
            <span style="font-size:12px; color:rgba(255,255,255,0.5);" id="wvWinsCounter"><?php echo $totalWinsCount; ?> Verified Wins</span>
        </div>

        <div id="wvRecentWinsContainer">
            <?php if ($isColdStart): ?>
                <div style="text-align:center; padding:32px 16px; color:rgba(255,255,255,0.5); font-size:13.5px;">
                    No wins recorded yet. Complete a task in REWIRE, REFOCUS, or RISE to generate your first win!
                </div>
            <?php else: ?>
                <?php foreach ($historyWins as $win): ?>
                    <div class="cnm-timeline-item">
                        <div style="font-size:24px; padding:8px; background:rgba(245,158,11,0.1); border-radius:10px;">
                            <?php 
                            $catIcons = [
                                'FOCUS' => '⏱',
                                'ACCURACY' => '🎯',
                                'READINESS' => '⚡',
                                'EXECUTION' => '✓',
                                'RESILIENCE' => '🛡',
                                'IDENTITY' => '🧠',
                                'PLANNING' => '📅',
                                'EXAM EXECUTION' => '📝'
                            ];
                            echo $catIcons[$win['category']] ?? '🏆';
                            ?>
                        </div>
                        <div style="flex:1;">
                            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2px;">
                                <div style="font-size:14px; font-weight:800; color:#FFF;"><?php echo esc_html($win['title']); ?></div>
                                <div style="font-size:12px; font-weight:900; color:#10B981; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:10px;">
                                    +<?php echo (int)$win['xp_earned']; ?> XP
                                </div>
                            </div>
                            <div style="font-size:13px; color:rgba(255,255,255,0.7); margin-bottom:4px; line-height:1.4;">
                                <?php echo esc_html($win['description']); ?>
                            </div>
                            <div style="font-size:11px; color:rgba(255,255,255,0.4); display:flex; align-items:center; gap:12px;">
                                <span><?php echo date('M j, Y • g:i A', strtotime($win['created_at'])); ?></span>
                                <span>• Category: <?php echo esc_html($win['category']); ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($totalWinsCount >= 20): ?>
            <button type="button" id="btnWvLoadMore" style="width:100%; margin-top:12px; padding:12px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.12); border-radius:10px; color:#FFF; font-weight:700; font-size:13px; cursor:pointer; transition:all 0.2s ease;">
                LOAD MORE WINS ↓
            </button>
        <?php endif; ?>
    </div>

    <!-- ═══════════════════════════════════════
         5. SECTION 4 — ELITE BADGES COLLECTION
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0 0 16px 0; letter-spacing:0.5px;">
            🎖 ELITE BADGES COLLECTION
        </h2>
        <div class="cnm-badge-grid" id="wvBadgeGrid">
            <?php 
            $badges = $summaryData['badges'] ?? [];
            foreach ($badges as $b):
                $isUnlocked = !empty($b['unlocked']);
            ?>
                <div class="cnm-badge-card<?php echo $isUnlocked ? ' unlocked' : ''; ?>">
                    <div style="font-size:32px; margin-bottom:6px; opacity:<?php echo $isUnlocked ? '1' : '0.4'; ?>;">
                        <?php echo esc_html($b['icon']); ?>
                    </div>
                    <div style="font-size:13px; font-weight:800; color:<?php echo $isUnlocked ? '#FFF' : 'rgba(255,255,255,0.5)'; ?>; margin-bottom:2px;">
                        <?php echo esc_html($b['name']); ?>
                    </div>
                    <div style="font-size:11px; color:#F59E0B; font-weight:700; margin-bottom:4px;">
                        Level <?php echo (int)($b['level'] ?? 1); ?>
                    </div>
                    <div style="font-size:11px; color:rgba(255,255,255,0.5);">
                        <?php echo esc_html($b['progress_text']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         6. SECTION 5 — GROWTH TIMELINE
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
            <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0; letter-spacing:0.5px;">
                📈 GROWTH TIMELINE
            </h2>
            <select id="wvMetricSelect" style="padding:6px 12px; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.15); border-radius:8px; color:#FFF; font-size:12px; font-weight:600; outline:none;">
                <option value="Score">Rank Engine Score</option>
                <option value="Accuracy">Accuracy</option>
                <option value="Readiness">Exam Readiness</option>
                <option value="Focused Hours">Focused Hours</option>
            </select>
        </div>
        <div style="height:180px; background:rgba(0,0,0,0.3); border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:16px; display:flex; align-items:flex-end; justify-content:space-between; gap:12px;" id="wvGrowthGraph">
            <?php 
            $graphPoints = $summaryData['growth_timeline']['points'] ?? [];
            if (empty($graphPoints)): 
            ?>
                <div style="width:100%; text-align:center; margin:auto; color:rgba(255,255,255,0.5); font-size:13px;">
                    Your growth timeline will appear as you build measurable history.
                </div>
            <?php else: ?>
                <?php foreach ($graphPoints as $pt): ?>
                    <div style="flex:1; display:flex; flex-direction:column; align-items:center; gap:6px;">
                        <div style="font-size:11px; font-weight:700; color:#38BDF8;"><?php echo esc_html($pt['val']); ?></div>
                        <div style="width:100%; max-width:24px; height:<?php echo max(15, (int)$pt['height_pct']); ?>%; background:linear-gradient(180deg, #38BDF8 0%, rgba(56,189,248,0.2) 100%); border-radius:4px 4px 0 0;"></div>
                        <div style="font-size:10px; color:rgba(255,255,255,0.5);"><?php echo esc_html($pt['label']); ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         7. SECTION 6 & 7 — UNLOCKS & CHALLENGES
    ════════════════════════════════════════ -->
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:20px; margin-bottom:24px;">
        
        <!-- Upcoming Unlocks -->
        <div class="cnm-win-card" style="margin-bottom:0;">
            <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0 0 16px 0; letter-spacing:0.5px;">
                🔓 UPCOMING UNLOCKS
            </h2>
            <div style="margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:6px;">
                    <span style="color:#FFF;">Next Badge: <?php echo esc_html($summaryData['upcoming_unlocks']['next_badge_title'] ?? 'Deep Worker'); ?></span>
                    <span style="color:#F59E0B;"><?php echo esc_html($summaryData['upcoming_unlocks']['next_badge_progress'] ?? '3 / 5'); ?></span>
                </div>
                <div class="cnm-progress-bar-bg">
                    <div class="cnm-progress-bar-fill" style="width:<?php echo (int)($summaryData['upcoming_unlocks']['next_badge_pct'] ?? 60); ?>%;"></div>
                </div>
            </div>
            <div>
                <div style="display:flex; justify-content:space-between; font-size:12px; font-weight:700; margin-bottom:6px;">
                    <span style="color:#FFF;">Next XP Tier Reward (+80 XP)</span>
                    <span style="color:#10B981;"><?php echo esc_html($summaryData['upcoming_unlocks']['next_xp_progress'] ?? '350 / 500 XP'); ?></span>
                </div>
                <div class="cnm-progress-bar-bg">
                    <div class="cnm-progress-bar-fill" style="width:<?php echo (int)($summaryData['upcoming_unlocks']['next_xp_pct'] ?? 70); ?>%;"></div>
                </div>
            </div>
        </div>

        <!-- Active Challenges -->
        <div class="cnm-win-card" style="margin-bottom:0;">
            <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0 0 16px 0; letter-spacing:0.5px;">
                🎯 ACTIVE CHALLENGES
            </h2>
            <?php 
            $challenges = $summaryData['active_challenges'] ?? [];
            foreach ($challenges as $ch):
            ?>
                <div style="margin-bottom:12px; padding:10px 12px; background:rgba(0,0,0,0.3); border-radius:8px;">
                    <div style="display:flex; justify-content:space-between; font-size:12.5px; font-weight:700; margin-bottom:4px;">
                        <span style="color:#FFF;"><?php echo esc_html($ch['title']); ?></span>
                        <span style="color:#38BDF8;"><?php echo esc_html($ch['progress_text']); ?></span>
                    </div>
                    <div class="cnm-progress-bar-bg">
                        <div class="cnm-progress-bar-fill" style="width:<?php echo (int)$ch['pct']; ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         8. SECTION 8 — AI SUCCESS SUMMARY
    ════════════════════════════════════════ -->
    <div class="cnm-win-card">
        <h2 style="font-size:16px; font-weight:800; color:#F59E0B; margin:0 0 12px 0; letter-spacing:0.5px; display:flex; align-items:center; gap:8px;">
            🤖 AI SUCCESS SUMMARY
        </h2>
        <p style="font-size:14px; color:rgba(255,255,255,0.85); line-height:1.6; margin:0 0 16px 0; padding:16px; background:rgba(0,0,0,0.3); border-left:3px solid #F59E0B; border-radius:8px;" id="wvAiSummaryText">
            <?php echo esc_html($summaryData['ai_summary_text'] ?? "I'm still collecting enough evidence to identify your strongest growth pattern."); ?>
        </p>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(140px, 1fr)); gap:12px; text-align:center;">
            <div style="padding:10px; background:rgba(255,255,255,0.04); border-radius:8px;">
                <div style="font-size:11px; color:rgba(255,255,255,0.5); font-weight:700;">MOCKS IMPROVED</div>
                <div style="font-size:16px; font-weight:900; color:#FFF; margin-top:2px;"><?php echo (int)($summaryData['ai_stats']['mocks_improved'] ?? 0); ?></div>
            </div>
            <div style="padding:10px; background:rgba(255,255,255,0.04); border-radius:8px;">
                <div style="font-size:11px; color:rgba(255,255,255,0.5); font-weight:700;">ACCURACY UP</div>
                <div style="font-size:16px; font-weight:900; color:#10B981; margin-top:2px;"><?php echo esc_html($summaryData['ai_stats']['accuracy_up'] ?? '+0%'); ?></div>
            </div>
            <div style="padding:10px; background:rgba(255,255,255,0.04); border-radius:8px;">
                <div style="font-size:11px; color:rgba(255,255,255,0.5); font-weight:700;">CHAPTERS CLOSED</div>
                <div style="font-size:16px; font-weight:900; color:#38BDF8; margin-top:2px;"><?php echo (int)($summaryData['ai_stats']['chapters_closed'] ?? 0); ?></div>
            </div>
            <div style="padding:10px; background:rgba(255,255,255,0.04); border-radius:8px;">
                <div style="font-size:11px; color:rgba(255,255,255,0.5); font-weight:700;">XP EARNED THIS WEEK</div>
                <div style="font-size:16px; font-weight:900; color:#F59E0B; margin-top:2px;"><?php echo (int)($summaryData['ai_stats']['xp_this_week'] ?? 0); ?></div>
            </div>
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════
     JAVASCRIPT CONTROLLER LOGIC
════════════════════════════════════════ -->
<script>
(function() {
    let winOffset = 20;

    function getFetchNonce() {
        return '<?php echo $restNonce; ?>';
    }

    function getRestUrl(path) {
        return '<?php echo esc_url_raw(rest_url('cnm-dashboard/v1/')); ?>' + path;
    }

    console.log('[WIN VAULT DEBUG] SCRIPT LOADED');

    function fetchWinVaultSummary() {
        const url = getRestUrl('dashboard/win-vault/summary');
        console.log('[WIN VAULT DEBUG] INIT START');
        console.log('[WIN VAULT DEBUG] FETCH URL:', url);

        fetch(url, {
            method: 'GET',
            headers: {
                'X-WP-Nonce': getFetchNonce()
            },
            credentials: 'same-origin'
        })
        .then(res => {
            console.log('[WIN VAULT DEBUG] HTTP STATUS:', res.status);
            return res.json();
        })
        .then(data => {
            console.log('[WIN VAULT DEBUG] API RAW DATA:', data);
            const payload = data?.summary || data?.data?.summary || data?.data || data || {};
            console.log('[WIN VAULT DEBUG] TOTAL WINS:', payload.total_wins);
            console.log('[WIN VAULT DEBUG] CALLING renderWinVaultData');
            renderWinVaultData(payload);
        })
        .catch(err => console.error('[WIN VAULT DEBUG] Summary fetch error:', err));
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function renderWinVaultData(summaryData) {
        if (!summaryData) return;
        console.log('[WIN VAULT DEBUG] RENDER FUNCTION RECEIVED:', summaryData);

        const totalWins = Number(summaryData.total_wins || 0);

        // 1. Cold Start Banner
        const coldStartBanner = document.getElementById('wvColdStartBanner');
        if (coldStartBanner) {
            coldStartBanner.style.display = totalWins > 0 ? 'none' : 'block';
            console.log('[WIN VAULT DEBUG] Cold start banner set to:', coldStartBanner.style.display);
        }

        // 2. Wins Counter Element
        const counter = document.getElementById('wvWinsCounter');
        if (counter) {
            counter.textContent = totalWins + ' Verified Wins';
            console.log('[WIN VAULT DEBUG] Counter element updated to:', counter.textContent);
        } else {
            console.warn('[WIN VAULT DEBUG] Counter element #wvWinsCounter NOT FOUND in DOM');
        }

        // 3. Header Streak & Rank
        const streakEl = document.getElementById('wvHeaderStreak');
        if (streakEl) {
            streakEl.innerHTML = '🔥 ' + (summaryData.streak_days || 0) + ' Days';
        }
        const rankEl = document.getElementById('wvHeaderRank');
        if (rankEl) {
            rankEl.innerHTML = '⚡ ' + (summaryData.rank_score || 75) + ' / 100';
        }

        // 4. Recent Wins Container
        const container = document.getElementById('wvRecentWinsContainer');
        const recentWins = Array.isArray(summaryData.recent_wins) ? summaryData.recent_wins : [];
        console.log('[WIN VAULT DEBUG] Recent wins array count:', recentWins.length);

        if (container) {
            if (recentWins.length === 0 && totalWins === 0) {
                container.innerHTML = `<div style="text-align:center; padding:32px 16px; color:rgba(255,255,255,0.5); font-size:13.5px;">
                    No wins recorded yet. Complete a task in REWIRE, REFOCUS, or RISE to generate your first win!
                </div>`;
            } else if (recentWins.length > 0) {
                const catIcons = {
                    'FOCUS': '⏱',
                    'ACCURACY': '🎯',
                    'READINESS': '⚡',
                    'EXECUTION': '✓',
                    'RESILIENCE': '🛡',
                    'IDENTITY': '🧠',
                    'PLANNING': '📅',
                    'EXAM EXECUTION': '📝',
                    'KNOWLEDGE': '📖'
                };
                container.innerHTML = recentWins.map(win => {
                    const icon = catIcons[win.category] || '🏆';
                    const formattedDate = win.created_at ? new Date(win.created_at).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }) : '';
                    return `
                        <div class="cnm-timeline-item">
                            <div style="font-size:24px; padding:8px; background:rgba(245,158,11,0.1); border-radius:10px;">${icon}</div>
                            <div style="flex:1;">
                                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:2px;">
                                    <div style="font-size:14px; font-weight:800; color:#FFF;">${escapeHtml(win.title)}</div>
                                    <div style="font-size:12px; font-weight:900; color:#10B981; background:rgba(16,185,129,0.1); padding:2px 8px; border-radius:10px;">+${win.xp_earned} XP</div>
                                </div>
                                <div style="font-size:13px; color:rgba(255,255,255,0.7); margin-bottom:4px; line-height:1.4;">${escapeHtml(win.description)}</div>
                                <div style="font-size:11px; color:rgba(255,255,255,0.4); display:flex; align-items:center; gap:12px;">
                                    <span>${formattedDate}</span>
                                    <span>• Category: ${escapeHtml(win.category)}</span>
                                </div>
                            </div>
                        </div>
                    `;
                }).join('');
            }
        }

        // 5. Achievement Showcase
        const showcaseContainer = document.getElementById('wvAchievementShowcase');
        if (showcaseContainer && Array.isArray(summaryData.showcase_achievements) && summaryData.showcase_achievements.length > 0) {
            showcaseContainer.innerHTML = summaryData.showcase_achievements.map(ach => `
                <div style="padding:14px; background:rgba(0,0,0,0.4); border:1px solid rgba(245,158,11,0.25); border-radius:12px; text-align:center;">
                    <div style="font-size:26px; margin-bottom:6px;">${escapeHtml(ach.icon || '🏆')}</div>
                    <div style="font-size:13px; font-weight:800; color:#FFF; margin-bottom:2px;">${escapeHtml(ach.title)}</div>
                    <div style="font-size:11px; color:rgba(255,255,255,0.6);">${escapeHtml(ach.subtitle)}</div>
                </div>
            `).join('');
        }

        // 6. Victory Moments
        if (summaryData.victory_moments) {
            const vm = summaryData.victory_moments;
            const vmContainer = document.getElementById('wvVictoryMoments');
            if (vmContainer) {
                vmContainer.innerHTML = `
                    <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                        <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">BEST MOCK SCORE</div>
                        <div style="font-size:22px; font-weight:900; color:#10B981; margin-top:4px;">${escapeHtml(vm.best_mock || 'Collecting...')}</div>
                    </div>
                    <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                        <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">LONGEST STREAK</div>
                        <div style="font-size:22px; font-weight:900; color:#F59E0B; margin-top:4px;">${escapeHtml(vm.longest_streak || 'Collecting...')}</div>
                    </div>
                    <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                        <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">BIGGEST IMPROVEMENT</div>
                        <div style="font-size:22px; font-weight:900; color:#38BDF8; margin-top:4px;">${escapeHtml(vm.biggest_improvement || 'Collecting...')}</div>
                    </div>
                    <div style="padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.1); border-radius:12px;">
                        <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase;">HIGHEST ACCURACY</div>
                        <div style="font-size:22px; font-weight:900; color:#A78BFA; margin-top:4px;">${escapeHtml(vm.highest_accuracy || 'Collecting...')}</div>
                    </div>
                `;
            }
        }

        // 7. AI Summary Text
        const aiText = document.getElementById('wvAiSummaryText');
        if (aiText && summaryData.ai_summary_text) {
            aiText.textContent = summaryData.ai_summary_text;
        }
    }

    // Attach SPA & Hash Navigation Listeners
    function setupRouteListeners() {
        window.addEventListener('cnm:page:changed', function(e) {
            const tid = e && e.detail && e.detail.targetId;
            if (!tid || tid === 'win-vault' || tid === 'rewire-win-vault' || tid.indexOf('win-vault') !== -1) {
                fetchWinVaultSummary();
            }
        });

        window.addEventListener('hashchange', function() {
            const h = window.location.hash || '';
            if (h.indexOf('win-vault') !== -1 || h.indexOf('rewire-win-vault') !== -1) {
                fetchWinVaultSummary();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fetchWinVaultSummary);
    } else {
        fetchWinVaultSummary();
    }

    setupRouteListeners();
})();
</script>
