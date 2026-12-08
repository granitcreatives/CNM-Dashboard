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
$studentId = (int) ($dto->studentId ?? 0);
$totalXp = (int) ($dto->totalXp ?? 0);
$hasData = !empty($dto->readinessUnlocked);
$tier = $hasData ? esc_html($dto->readinessTier) : 'Calibrating';
$streak = (int) ($dto->streakCount ?? 0);
$nextRankTarget = max(5000, $totalXp + 1500);
$xpPercent = $totalXp > 0 ? min(100, max(1, (int) round(($totalXp / $nextRankTarget) * 100))) : 0;

$xpByCategory = [
    'concepts' => 0,
    'practice' => 0,
    'mocks'    => 0,
    'missions' => 0,
    'focus'    => 0,
];
$recentXpRows = [];
$daysOrder = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
$weeklyXpByDay = array_fill_keys($daysOrder, 0);

global $wpdb;
if ($studentId > 0 && !empty($wpdb)) {
    $xpTable = $wpdb->prefix . 'cnm_xp_transactions';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $xpTable)) === $xpTable) {
        $catRows = $wpdb->get_results($wpdb->prepare(
            "SELECT source_type, COALESCE(SUM(xp_amount), 0) AS total_xp
             FROM {$xpTable}
             WHERE student_id = %d AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
             GROUP BY source_type",
            $studentId
        ), ARRAY_A) ?: [];
        foreach ($catRows as $cr) {
            $st = strtolower((string) ($cr['source_type'] ?? ''));
            $amt = max(0, (int) ($cr['total_xp'] ?? 0));
            if (str_contains($st, 'concept') || str_contains($st, 'lesson') || str_contains($st, 'explore')) {
                $xpByCategory['concepts'] += $amt;
            } elseif (str_contains($st, 'practice') || str_contains($st, 'drill') || str_contains($st, 'reassess') || str_contains($st, 'checkpoint')) {
                $xpByCategory['practice'] += $amt;
            } elseif (str_contains($st, 'mock') || str_contains($st, 'cbt') || str_contains($st, 'rehearsal') || str_contains($st, 'autopsy')) {
                $xpByCategory['mocks'] += $amt;
            } elseif (str_contains($st, 'mission')) {
                $xpByCategory['missions'] += $amt;
            } else {
                $xpByCategory['focus'] += $amt;
            }
        }

        $recentXpRows = $wpdb->get_results($wpdb->prepare(
            "SELECT xp_amount, source_type, description, earned_at
             FROM {$xpTable}
             WHERE student_id = %d AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
             ORDER BY earned_at DESC, id DESC
             LIMIT 5",
            $studentId
        ), ARRAY_A) ?: [];

        $tz = new \DateTimeZone('Asia/Kolkata');
        $mondayStr = (new \DateTimeImmutable('monday this week 00:00:00', $tz))->format('Y-m-d H:i:s');
        $dayRows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(earned_at) AS d, COALESCE(SUM(xp_amount), 0) AS day_xp
             FROM {$xpTable}
             WHERE student_id = %d AND earned_at >= %s AND (is_reversed IS NULL OR is_reversed = 0) AND xp_amount > 0
             GROUP BY DATE(earned_at)",
            $studentId,
            $mondayStr
        ), ARRAY_A) ?: [];
        foreach ($dayRows as $dr) {
            $ts = strtotime((string) ($dr['d'] ?? ''));
            if ($ts !== false) {
                $dayLbl = date('D', $ts);
                if (isset($weeklyXpByDay[$dayLbl])) {
                    $weeklyXpByDay[$dayLbl] += max(0, (int) ($dr['day_xp'] ?? 0));
                }
            }
        }
    }
}

$weeklyXp = array_sum($weeklyXpByDay);
$peakDayLabel = 'None yet';
$peakDayXp = 0;
foreach ($weeklyXpByDay as $dLbl => $dXp) {
    if ($dXp > $peakDayXp) {
        $peakDayXp = $dXp;
        $peakDayLabel = $dLbl;
    }
}

$streakMult = class_exists(\CNM\Dashboard\Services\Gamification\UnifiedXPEngine::class)
    ? \CNM\Dashboard\Services\Gamification\UnifiedXPEngine::getStreakMultiplier($streak)
    : ['multiplier' => 1.0, 'label' => '1.0x'];

$lbPayload = ['cohort_unlocked' => false, 'active_cohort_size' => 0, 'min_cohort_size' => 30, 'entries' => []];
if (class_exists(\CNM\Dashboard\Services\Gamification\LeaderboardService::class) && $studentId > 0) {
    try {
        $lbSvc = new \CNM\Dashboard\Services\Gamification\LeaderboardService($wpdb);
        $lbPayload = $lbSvc->getLeaderboard($studentId, 'weekly_xp');
    } catch (\Throwable $e) {
        // Keep safe empty payload
    }
}
?>
<div class="cnm-xp-wrapper" id="refocusXpWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-xp-header-bar">
        <div class="cnm-xp-title-block">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-x1e4e71">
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
                <span class="cnm-xp-chip-val cnm-u-x38ae72">🔥 <?php echo (int) $streak; ?> Days</span>
            </div>
            <div class="cnm-xp-chip">
                <span class="cnm-xp-chip-label">Rank Score Tier</span>
                <span class="cnm-xp-chip-val cnm-u-x08c79a"><?php echo esc_html((string) $tier); ?></span>
            </div>
            <div class="cnm-xp-chip">
                <span class="cnm-xp-chip-label">Student Profile</span>
                <span class="cnm-xp-chip-val cnm-u-x29dc4c"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2-Column Hero Row: Current Rank Hero Card & Next Rank Rewards Card -->
    <div class="cnm-xp-grid-2col">
        
        <!-- 2. Current Rank Hero Card -->
        <div class="cnm-card cnm-glass-card cnm-rank-hero-card">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-w-full">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-4">
                    <div class="cnm-rank-emblem">👑</div>
                    <div>
                        <span class="cnm-label-small cnm-badge-gold">Current Tier</span>
                        <h3 class="cnm-u-x7f0901 cnm-u-x6b1af0 cnm-u-x29dc4c cnm-u-xc5c013"><?php echo esc_html((string) $tier); ?></h3>
                    </div>
                </div>

                <div class="cnm-u-text-right">
                    <span class="cnm-label-small">Total Secured XP</span>
                    <div class="cnm-u-xe48a4a cnm-u-x6b1af0 cnm-u-x38ae72">⚡ <?php echo number_format($totalXp); ?> XP</div>
                </div>
            </div>

            <!-- XP Progress Bar -->
            <div class="cnm-u-mt-5 cnm-u-w-full">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-xad2a2a cnm-u-font-bold cnm-u-x4feedf">
                    <span>Progress to Next Rank</span>
                    <span class="cnm-u-x08c79a"><?php echo number_format($totalXp); ?> / <?php echo number_format($nextRankTarget); ?> XP (<?php echo (int) $xpPercent; ?>%)</span>
                </div>
                <div class="cnm-u-x08104d cnm-u-x99cb54 cnm-u-xb08f71 cnm-u-x9e7cc8 cnm-u-x50666a">
                    <div style="width: <?php echo (int) $xpPercent; ?>%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%); border-radius: 6px; transition: width 0.4s ease;"></div>
                </div>
            </div>

            <div class="cnm-u-flex cnm-u-justify-between cnm-u-xb26aec cnm-u-w-full cnm-u-x7a4594">
                <span>XP Earned This Week: <strong class="cnm-u-x38ae72"><?php echo $weeklyXp > 0 ? number_format($weeklyXp) . ' XP' : 'No Data Yet'; ?></strong></span>
                <span>XP to Unlock Next Rank: <strong class="cnm-u-x08c79a"><?php echo number_format($nextRankTarget - $totalXp); ?> XP</strong></span>
            </div>
        </div>

        <!-- 3. Next Rank Rewards Card -->
        <div class="cnm-card cnm-glass-card cnm-u-xb254df cnm-u-x31a383">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
                <h3 class="cnm-title-section cnm-u-x88160c">🎁 Next Rank Unlocks & Rewards</h3>
                <span class="cnm-label-small cnm-badge-purple">Gold Tier</span>
            </div>

            <div class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b cnm-u-xb26aec">
                <div class="cnm-u-x309466 cnm-u-font-bold cnm-u-x29dc4c">
                    Target Rank: <span class="cnm-u-x38ae72">Gold Master Tier</span>
                </div>
                <div class="cnm-u-x7a4594 cnm-u-x0f6b1e cnm-u-x0c84f6">
                    Reach <strong><?php echo number_format($nextRankTarget); ?> XP</strong> to unlock:
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-x63af93 cnm-u-x7a4594">
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><span class="cnm-u-x08c79a">✓</span> Priority AI Coach deep strategy insights</div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><span class="cnm-u-x08c79a">✓</span> Advanced Mock Autopsy diagnostic maps</div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><span class="cnm-u-x08c79a">✓</span> Gold Master Badge on public profile</div>
                </div>

                <div class="cnm-u-x082f6e">
                    <div class="cnm-u-x2cd242 cnm-u-x99cb54 cnm-u-xeeaa02 cnm-u-x9e7cc8">
                        <div style="width: <?php echo (int) $xpPercent; ?>%; height: 100%; background: #A78BFA;"></div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- 4. XP Breakdown Table -->
    <div class="cnm-card cnm-glass-card cnm-u-mt-5 cnm-u-xb254df">
        <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
            <h3 class="cnm-title-section">📊 XP Category Breakdown</h3>
            <span class="cnm-label-small cnm-badge-gold">Earnings Matrix</span>
        </div>

        <div class="cnm-u-x42d445 cnm-u-xb26aec">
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
                    <?php
                    $xpCats = [
                        ['label' => 'Concept Learning Nodes',    'xp' => $xpByCategory['concepts'], 'max' => 2000, 'color' => 'var(--primary-gold)'],
                        ['label' => 'Practice Questions Solved', 'xp' => $xpByCategory['practice'], 'max' => 3000, 'color' => 'var(--primary-emerald)'],
                        ['label' => 'Mock Test Diagnostics',     'xp' => $xpByCategory['mocks'],    'max' => 2500, 'color' => '#60A5FA'],
                        ['label' => 'Daily Missions Checklist',  'xp' => $xpByCategory['missions'], 'max' => 1500, 'color' => '#A78BFA'],
                        ['label' => 'Deep Focus Blocks',         'xp' => $xpByCategory['focus'],    'max' => 2000, 'color' => 'var(--primary-gold)'],
                    ];
                    foreach ($xpCats as $cat):
                        $catPct = $cat['max'] > 0 ? min(100, (int) round(($cat['xp'] / $cat['max']) * 100)) : 0;
                    ?>
                    <tr>
                        <td><strong><?php echo esc_html($cat['label']); ?></strong></td>
                        <td><strong style="color: <?php echo esc_attr($cat['color']); ?>;"><?php echo $cat['xp'] > 0 ? number_format($cat['xp']) . ' XP' : '0 XP'; ?></strong></td>
                        <td><?php echo number_format($cat['max']); ?> XP</td>
                        <td class="cnm-u-xec060b">
                            <div class="cnm-u-x2cd242 cnm-u-x99cb54 cnm-u-xeeaa02 cnm-u-x9e7cc8">
                                <div style="width: <?php echo (int) $catPct; ?>%; height: 100%; background: <?php echo esc_attr($cat['color']); ?>;"></div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 5. Recent XP Activities & 6. Weekly XP Progress (2-Col Grid) -->
    <div class="cnm-xp-grid-2col cnm-u-mt-5">
        
        <!-- 5. Recent XP Activities Timeline List -->
        <div class="cnm-card cnm-glass-card cnm-u-xb254df">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
                <h3 class="cnm-title-section">⚡ Recent XP Activities</h3>
                <span class="cnm-label-small cnm-badge-emerald">Live Stream</span>
            </div>

            <div class="cnm-u-flex cnm-u-flex-col cnm-u-xa6798b cnm-u-xb26aec">
                <?php if (empty($recentXpRows)): ?>
                <div class="cnm-u-x263cc9 cnm-u-text-center cnm-u-xbf4b67 cnm-u-xeefff2">
                    <p class="cnm-u-m-0 cnm-u-font-semi cnm-u-x0f6b1e">No XP Activity Recorded Yet</p>
                    <p class="cnm-u-xbd940d cnm-u-x556be5">Complete daily missions, focus blocks, or practice sets to build your verified XP ledger.</p>
                </div>
                <?php else: ?>
                    <?php foreach ($recentXpRows as $xRow):
                        $xAmt  = (int) ($xRow['xp_amount'] ?? 0);
                        $xDesc = trim((string) ($xRow['description'] ?? ''));
                        if ($xDesc === '') {
                            $xDesc = ucwords(str_replace('_', ' ', (string) ($xRow['source_type'] ?? 'Study Activity')));
                        }
                        $xWhen = !empty($xRow['earned_at']) ? date('d M, H:i', strtotime((string) $xRow['earned_at'])) : 'Recorded';
                    ?>
                    <div class="cnm-activity-item">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-3">
                            <span class="cnm-u-xb87efa">⚡</span>
                            <div>
                                <div class="cnm-u-xeefff2 cnm-u-font-bold cnm-u-x29dc4c"><?php echo esc_html($xDesc); ?></div>
                                <div class="cnm-u-x05998e cnm-u-x0f6b1e"><?php echo esc_html($xWhen); ?></div>
                            </div>
                        </div>
                        <span class="cnm-u-xeefff2 cnm-u-x6b1af0 cnm-u-x38ae72">+<?php echo number_format($xAmt); ?> XP</span>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- 6. Weekly XP Progress Bar Chart -->
        <div class="cnm-card cnm-glass-card cnm-u-xb254df">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
                <h3 class="cnm-title-section">📈 Weekly XP Progress</h3>
                <span class="cnm-label-small cnm-badge-purple">Mon–Sun</span>
            </div>

            <div class="cnm-u-mt-4">
                <?php if ($weeklyXp <= 0): ?>
                <div class="cnm-u-xcee304 cnm-u-text-center cnm-u-xbf4b67 cnm-u-xeefff2">
                    <div class="cnm-u-x425b32 cnm-u-mb-2">📉</div>
                    <p class="cnm-u-m-0 cnm-u-font-semi cnm-u-x0f6b1e">No Weekly XP Recorded Yet</p>
                    <p class="cnm-u-xbd940d cnm-u-x556be5">Complete focus sessions and missions this week to build your weekly XP chart.</p>
                </div>
                <?php else: ?>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-xd6573b cnm-u-x94c7e2 cnm-u-xcadae4">
                    <?php
                    $barMax = max(1, $peakDayXp);
                    foreach ($weeklyXpByDay as $d => $val):
                        $height = $val > 0 ? min(90, max(12, (int) round(($val / $barMax) * 90))) : 8;
                        $barColor = $val > 0 ? 'linear-gradient(180deg, var(--primary-gold) 0%, rgba(245,158,11,0.3) 100%)' : 'rgba(255,255,255,0.04)';
                    ?>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-x63af93">
                        <div style="height: <?php echo (int) $height; ?>px; width: 22px; background: <?php echo esc_attr($barColor); ?>; border-radius: 4px;" title="<?php echo esc_attr($d . ': ' . $val . ' XP'); ?>"></div>
                        <span class="cnm-u-xcdc34a cnm-u-xbf4b67"><?php echo esc_html($d); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-mt-3 cnm-u-x7a4594 cnm-u-font-semi">
                    <span>Weekly Total: <strong class="cnm-u-x38ae72"><?php echo number_format($weeklyXp); ?> XP</strong></span>
                    <span>Peak Day: <strong class="cnm-u-x08c79a"><?php echo $peakDayXp > 0 ? esc_html($peakDayLabel . ' (+' . number_format($peakDayXp) . ' XP)') : 'None yet'; ?></strong></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- 7. XP Multipliers Grid -->
    <div class="cnm-card cnm-glass-card cnm-u-mt-5 cnm-u-xb254df">
        <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
            <h3 class="cnm-title-section">🔥 Active XP Multipliers</h3>
            <span class="cnm-label-small cnm-badge-gold">Current Streak Multiplier: <?php echo esc_html((string) $streakMult['label']); ?></span>
        </div>

        <div class="cnm-u-grid cnm-u-xa393f4 cnm-u-x1e4e71 cnm-u-xb26aec">
            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Active Streak Bonus</span>
                <div class="cnm-u-x253abc cnm-u-x6b1af0 cnm-u-x38ae72 cnm-u-xaeb83f"><?php echo esc_html((string) $streakMult['label']); ?> XP</div>
                <span class="cnm-u-x05998e cnm-u-xbf4b67"><?php echo $streak > 0 ? ($streak . '-Day Active Streak') : 'Build a 3+ day streak to unlock'; ?></span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Daily Mission Reward</span>
                <div class="cnm-u-x253abc cnm-u-x6b1af0 cnm-u-x08c79a cnm-u-xaeb83f"><?php echo $xpByCategory['missions'] > 0 ? 'Active' : 'Ready'; ?></div>
                <span class="cnm-u-x05998e cnm-u-xbf4b67">Earned on verified mission completion</span>
            </div>

            <div class="cnm-multiplier-card">
                <span class="cnm-label-small">Focus Block Reward</span>
                <div class="cnm-u-x253abc cnm-u-x6b1af0 cnm-u-xc5021f cnm-u-xaeb83f"><?php echo $xpByCategory['focus'] > 0 ? 'Active' : 'Ready'; ?></div>
                <span class="cnm-u-x05998e cnm-u-xbf4b67">Earned on completed focus sessions</span>
            </div>
        </div>
    </div>

    <!-- 8. Leaderboard & 9. XP Achievements Grid (2-Col Grid) -->
    <div class="cnm-xp-grid-2col cnm-u-mt-5">
        
        <!-- 8. Leaderboard Table -->
        <div class="cnm-card cnm-glass-card cnm-u-xb254df">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
                <h3 class="cnm-title-section">🏆 Aspirant Rank Leaderboard</h3>
                <span class="cnm-label-small cnm-badge-gold"><?php echo !empty($lbPayload['cohort_unlocked']) ? 'Live Cohort' : 'Threshold Guard'; ?></span>
            </div>

            <?php
            $cohortActiveCount = (int) ($lbPayload['active_cohort_size'] ?? 0);
            $cohortMinRequired = (int) ($lbPayload['min_cohort_size'] ?? 30);
            $cohortUnlocked = !empty($lbPayload['cohort_unlocked']) && $cohortActiveCount >= $cohortMinRequired;
            ?>
            <?php if (!$cohortUnlocked || empty($lbPayload['entries'])): ?>
            <div class="cnm-u-xacfd10 cnm-u-text-center cnm-u-xbf4b67 cnm-u-xeefff2">
                <p class="cnm-u-m-0 cnm-u-font-bold cnm-u-x0f6b1e">Cohort Leaderboard Unlocks at <?php echo (int) $cohortMinRequired; ?> Active Students</p>
                <p class="cnm-u-x8705c6 cnm-u-x7a4594">
                    Currently <?php echo (int) $cohortActiveCount; ?> of <?php echo (int) $cohortMinRequired; ?> active students in this cohort track.
                    Your XP (<?php echo number_format($totalXp); ?> XP) is tracked privately until the cohort threshold is met.
                </p>
            </div>
            <?php else: ?>
            <div class="cnm-u-x42d445 cnm-u-xb26aec">
                <table class="cnm-xp-table">
                    <thead>
                        <tr>
                            <th>Rank</th>
                            <th>Aspirant</th>
                            <th>Level</th>
                            <th>Weekly XP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lbPayload['entries'] as $lbRow): ?>
                        <tr<?php echo !empty($lbRow['is_me']) ? '' : ''; ?> class="cnm-u-x132d80 cnm-u-x7e214a">
                            <td><strong class="cnm-u-x38ae72">#<?php echo (int) ($lbRow['rank'] ?? 0); ?></strong></td>
                            <td><?php echo esc_html((string) ($lbRow['callsign'] ?? 'Scholar')); ?><?php echo !empty($lbRow['is_me']) ? ' (You)' : ''; ?></td>
                            <td>LVL <?php echo (int) ($lbRow['level'] ?? 1); ?></td>
                            <td><strong><?php echo number_format((int) ($lbRow['weekly_xp'] ?? 0)); ?> XP</strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>

        <!-- 9. XP Achievements Grid (6 Badges) -->
        <div class="cnm-card cnm-glass-card cnm-u-xb254df">
            <div class="cnm-card-header cnm-u-x31df06 cnm-u-xb8fb4b">
                <h3 class="cnm-title-section">🏅 XP Milestone Achievements</h3>
                <span class="cnm-label-small cnm-badge-purple">Badges</span>
            </div>

            <div class="cnm-u-grid cnm-u-x59cd03 cnm-u-xa6798b cnm-u-xb26aec">
                <div class="cnm-achievement-card <?php echo $totalXp > 0 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">🔰</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">First XP</div>
                    <span class="cnm-u-text-95 <?php echo $totalXp > 0 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $totalXp > 0 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $totalXp >= 1000 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">⚡</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">1,000 XP</div>
                    <span class="cnm-u-text-95 <?php echo $totalXp >= 1000 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $totalXp >= 1000 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $totalXp >= 5000 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">🔒</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">5,000 XP</div>
                    <span class="cnm-u-text-95 <?php echo $totalXp >= 5000 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $totalXp >= 5000 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $totalXp >= 10000 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">👑</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">10,000 XP</div>
                    <span class="cnm-u-text-95 <?php echo $totalXp >= 10000 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $totalXp >= 10000 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $streak >= 7 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">🔥</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">Consistency Master</div>
                    <span class="cnm-u-text-95 <?php echo $streak >= 7 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $streak >= 7 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>

                <div class="cnm-achievement-card <?php echo $dto->testsCount > 0 ? 'unlocked' : 'locked'; ?>">
                    <div class="cnm-u-x4ef9d2">⚔️</div>
                    <div class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-mt-1">Mock Warrior</div>
                    <span class="cnm-u-text-95 <?php echo $dto->testsCount > 0 ? 'cnm-u-color-emerald' : 'cnm-u-color-muted'; ?>">
                        <?php echo $dto->testsCount > 0 ? 'Unlocked' : 'Locked'; ?>
                    </span>
                </div>
            </div>
        </div>

    </div>

    <!-- 10. Bottom Information Strip (3 Cards) -->
    <div class="cnm-u-grid cnm-u-xe16840 cnm-u-gap-4 cnm-u-mt-5">
        <div class="cnm-card cnm-glass-card cnm-u-xf8d354">
            <h4 class="cnm-u-x98fa46 cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-x38ae72">⚡ What is Rank XP?</h4>
            <p class="cnm-u-m-0 cnm-u-x7a4594 cnm-u-x0f6b1e cnm-u-x0c84f6">
                Rank XP measures your daily cognitive effort, consistency, and diagnostic test execution. Higher XP elevates your Rank Score Tier.
            </p>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-xf8d354">
            <h4 class="cnm-u-x98fa46 cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-x08c79a">🎯 Use XP Wisely</h4>
            <p class="cnm-u-m-0 cnm-u-x7a4594 cnm-u-x0f6b1e cnm-u-x0c84f6">
                Consistently completing daily missions and focus blocks awards compound XP multipliers to accelerate your rank progression.
            </p>
        </div>

        <div class="cnm-card cnm-glass-card cnm-u-xf8d354">
            <h4 class="cnm-u-x98fa46 cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-x88160c">🚀 Keep Climbing</h4>
            <p class="cnm-u-m-0 cnm-u-x7a4594 cnm-u-x0f6b1e cnm-u-x0c84f6">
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
