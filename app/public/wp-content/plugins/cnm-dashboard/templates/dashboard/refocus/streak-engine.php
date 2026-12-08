<?php
/**
 * Component: REFOCUS -> Study Streak Engine UI Presentation Template
 * 
 * Consistency Command Center featuring:
 * - 5 Hero Summary Cards
 * - 30-Day Monthly Streak Calendar
 * - 14-Day Study Time Trend Graph
 * - 7-Day x 4-Slot Consistency Heatmap
 * - Right Sidebar with Summary, Milestones (7/14/21/30/60/90 days), and Streak Boosters
 * - Streak Protection Shield Status Card
 * - Best Study Day & Streak Impact Metrics
 * - Bottom AI Coaching Insight Panel
 * 
 * Variables:
 * - $dto: DashboardDTO
 */
$targetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: 'JEE';
$studentId = (int) ($dto->studentId ?? 0);
$streak = (int) ($dto->streakCount ?? 0);
$bestStreak = $streak;
$freezeTokens = 0;
$streakBreaks = 0;
$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
$dailyAvgHrs = $weeklyActiveHrs > 0 ? round($weeklyActiveHrs / 7, 1) : 0;
$consistency = (int) ($dto->consistencyRate ?? 0);

$focusHoursByDate = [];
$slotCounts = [
    'Morning (06-12)'   => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
    'Afternoon (12-17)' => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
    'Evening (17-21)'   => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
    'Night (21-00)'     => array_fill_keys(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 0),
];
$hasSlotData = false;
$weekdaySeconds = [];
$peakStudyHours = 0.0;
$peakStudyWeekday = null;

global $wpdb;
if ($studentId > 0 && !empty($wpdb)) {
    $streaksTable = $wpdb->prefix . 'cnm_streaks';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $streaksTable)) === $streaksTable) {
        $sRow = $wpdb->get_row($wpdb->prepare(
            "SELECT current_streak, longest_streak, freeze_tokens, total_breaks
             FROM {$streaksTable} WHERE student_id = %d LIMIT 1",
            $studentId
        ), ARRAY_A);
        if (is_array($sRow)) {
            $bestStreak = max($streak, (int) ($sRow['longest_streak'] ?? 0));
            $freezeTokens = max(0, (int) ($sRow['freeze_tokens'] ?? 0));
            $streakBreaks = max(0, (int) ($sRow['total_breaks'] ?? 0));
        }
    }

    $focusTable = $wpdb->prefix . 'cnm_focus_sessions';
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $focusTable)) === $focusTable) {
        $since14 = date('Y-m-d 00:00:00', strtotime('-14 days'));
        $fRows = $wpdb->get_results($wpdb->prepare(
            "SELECT completed_at, duration_seconds
             FROM {$focusTable}
             WHERE student_id = %d AND completed_at IS NOT NULL AND duration_seconds > 0 AND completed_at >= %s
             ORDER BY completed_at DESC",
            $studentId,
            $since14
        ), ARRAY_A) ?: [];
        foreach ($fRows as $fr) {
            $ts = strtotime((string) ($fr['completed_at'] ?? ''));
            $secs = max(0, (int) ($fr['duration_seconds'] ?? 0));
            if ($ts === false || $secs <= 0) {
                continue;
            }
            $dKey = date('Y-m-d', $ts);
            $focusHoursByDate[$dKey] = ($focusHoursByDate[$dKey] ?? 0.0) + ($secs / 3600.0);

            $wDay = date('D', $ts);
            $fullWDay = date('l', $ts);
            $weekdaySeconds[$fullWDay] = ($weekdaySeconds[$fullWDay] ?? 0) + $secs;

            $hr = (int) date('G', $ts);
            $slotKey = ($hr >= 6 && $hr < 12) ? 'Morning (06-12)'
                : (($hr >= 12 && $hr < 17) ? 'Afternoon (12-17)'
                : (($hr >= 17 && $hr < 21) ? 'Evening (17-21)' : 'Night (21-00)'));
            if (isset($slotCounts[$slotKey][$wDay])) {
                $slotCounts[$slotKey][$wDay] += $secs;
                $hasSlotData = true;
            }
        }
    }
}

if (!empty($weekdaySeconds)) {
    arsort($weekdaySeconds);
    $peakStudyWeekday = (string) array_key_first($weekdaySeconds);
    $peakStudyHours = round(((int) reset($weekdaySeconds)) / 3600.0, 1);
}

$daysInMonth = 30;
$milestoneStreak = max($streak, $bestStreak);
?>
<div class="cnm-streak-wrapper" id="refocusStreakWrapper">

    <!-- 1. Hero Header -->
    <div class="cnm-streak-header-bar">
        <div class="cnm-streak-title-block">
            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-14px">
                <div class="cnm-streak-icon-badge">🔥</div>
                <div>
                    <h2 class="cnm-streak-main-title">Study Streak Engine</h2>
                    <p class="cnm-streak-sub-title">Consistency today. Rank tomorrow.</p>
                </div>
            </div>
        </div>

        <div class="cnm-streak-header-telemetry">
            <div class="cnm-streak-chip">
                <span class="cnm-streak-chip-label">Current Streak</span>
                <span class="cnm-streak-chip-val cnm-s-c-primary-gold">🔥 <?php echo (int) $streak; ?> Days</span>
            </div>
            <div class="cnm-streak-chip">
                <span class="cnm-streak-chip-label">Rank Score Tier</span>
                <span class="cnm-streak-chip-val cnm-s-c-primary-emerald">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
            <div class="cnm-streak-chip">
                <span class="cnm-streak-chip-label">Student Profile</span>
                <span class="cnm-streak-chip-val cnm-s-c-text-primary"><?php echo esc_html($dto->userName); ?></span>
            </div>
        </div>
    </div>

    <!-- 2. Hero Summary Row (5 Large Cards) -->
    <div class="cnm-streak-summary-grid">
        <!-- Current Streak -->
        <div class="cnm-streak-stat-card">
            <span class="cnm-streak-stat-label">Current Active Streak</span>
            <div class="cnm-streak-stat-val cnm-s-c-primary-gold">
                🔥 <?php echo (int) $streak; ?> Days
            </div>
            <span class="cnm-streak-stat-sub"><?php echo $streak > 0 ? 'Consistency engine active' : 'Start a focus session today'; ?></span>
        </div>

        <!-- Best Streak -->
        <div class="cnm-streak-stat-card">
            <span class="cnm-streak-stat-label">Personal Best Streak</span>
            <div class="cnm-streak-stat-val cnm-s-c-primary-emerald">
                🏆 <?php echo $bestStreak > 0 ? $bestStreak . ' Days' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-streak-stat-sub">Record streak benchmark</span>
        </div>

        <!-- Consistency Score -->
        <div class="cnm-streak-stat-card">
            <span class="cnm-streak-stat-label">Consistency Rating</span>
            <div class="cnm-streak-stat-val cnm-s-c-primary-purple">
                <?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-streak-stat-sub">Study day active ratio</span>
        </div>

        <!-- Completion Rate -->
        <div class="cnm-streak-stat-card">
            <span class="cnm-streak-stat-label">Mission Completion</span>
            <div class="cnm-streak-stat-val cnm-s-c-blue-bright">
                <?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-streak-stat-sub">Daily checklist completion</span>
        </div>

        <!-- Weekly Focus Average -->
        <div class="cnm-streak-stat-card">
            <span class="cnm-streak-stat-label">Weekly Daily Average</span>
            <div class="cnm-streak-stat-val cnm-s-c-primary-gold">
                <?php echo $dailyAvgHrs > 0 ? $dailyAvgHrs . ' hrs/day' : 'No Data Yet'; ?>
            </div>
            <span class="cnm-streak-stat-sub"><?php echo $weeklyActiveHrs > 0 ? "{$weeklyActiveHrs} total weekly hrs" : 'No focus history recorded'; ?></span>
        </div>
    </div>

    <!-- 3. Streak Calendar & 4. Study Time Trend Grid -->
    <div class="cnm-streak-grid-2col cnm-u-mt-5">
        
        <!-- 3. Streak Calendar Card (30 Days Grid) -->
        <div class="cnm-card cnm-glass-card cnm-s-p-22px">
            <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                <h3 class="cnm-title-section">📅 30-Day Streak Calendar</h3>
                <span class="cnm-label-small cnm-badge-gold">Monthly Log</span>
            </div>

            <div class="cnm-calendar-grid cnm-u-mt-4">
                <?php for ($d = 1; $d <= 30; $d++): 
                    if ($d <= $streak) {
                        $stateClass = 'completed';
                        $icon = '✓';
                    } elseif ($d == $streak + 1) {
                        $stateClass = 'current';
                        $icon = '🔥';
                    } else {
                        $stateClass = 'future';
                        $icon = $d;
                    }
                ?>
                <div class="cnm-calendar-day <?php echo esc_attr($stateClass); ?>" title="Day <?php echo (int) $d; ?>">
                    <span class="day-num">Day <?php echo (int) $d; ?></span>
                    <span class="day-status"><?php echo esc_html((string) $icon); ?></span>
                </div>
                <?php endfor; ?>
            </div>

            <div class="cnm-u-flex cnm-s-g-14px cnm-u-mt-4 cnm-s-fs-11px cnm-s-c-text-secondary cnm-u-justify-center cnm-u-flex-wrap">
                <span><span class="dot-completed">●</span> Completed</span>
                <span><span class="dot-current">●</span> Current Target</span>
                <span><span class="dot-partial">●</span> Partial</span>
                <span><span class="dot-future">●</span> Upcoming</span>
            </div>
        </div>

        <!-- 4. Study Time Trend Graph Card (14 Days) -->
        <div class="cnm-card cnm-glass-card cnm-s-p-22px">
            <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                <h3 class="cnm-title-section">📈 14-Day Study Hours Trend</h3>
                <span class="cnm-label-small cnm-badge-purple">Pacing History</span>
            </div>

            <div class="cnm-u-mt-4">
                <?php
                $trendPoints = [];
                $trendTotalHrs = 0.0;
                $trendPeakHrs = 0.0;
                $trendPeakDay = 'None yet';
                for ($i = 13; $i >= 0; $i--) {
                    $dateKey = date('Y-m-d', strtotime("-{$i} days"));
                    $val = round((float) ($dto->weeklyMissionsHistory[$dateKey] ?? ($focusHoursByDate[$dateKey] ?? 0.0)), 1);
                    $trendTotalHrs += $val;
                    if ($val > $trendPeakHrs) {
                        $trendPeakHrs = $val;
                        $trendPeakDay = date('l', strtotime("-{$i} days"));
                    }
                    $trendPoints[] = [
                        'dayNum' => 14 - $i,
                        'dayLbl' => date('d', strtotime("-{$i} days")),
                        'val'    => $val,
                    ];
                }
                ?>
                <?php if ($weeklyActiveHrs <= 0 && $trendTotalHrs <= 0): ?>
                <div class="cnm-s-p-36px cnm-u-text-center cnm-s-c-text-muted cnm-s-fs-13px">
                    <div class="cnm-s-fs-32px cnm-u-mb-2">📉</div>
                    <p class="cnm-u-m-0 cnm-u-font-semi cnm-s-c-text-secondary">No Study Hours Trend Recorded Yet</p>
                    <p class="cnm-s-m-4px-0-0-0 cnm-s-fs-11p5px">Complete focus sessions to populate your 14-day study time trend.</p>
                </div>
                <?php else: ?>
                <div class="cnm-u-flex cnm-u-justify-between cnm-s-ai-flex-end cnm-s-h-110px cnm-s-p-0-10px">
                    <?php
                    $barCeil = max(1.0, $trendPeakHrs);
                    foreach ($trendPoints as $tp):
                        $val = $tp['val'];
                        $height = $val > 0 ? min(100, max(12, (int) round(($val / $barCeil) * 100))) : 8;
                        $barColor = $val > 0 ? 'linear-gradient(180deg, var(--primary-gold) 0%, rgba(245,158,11,0.3) 100%)' : 'rgba(255,255,255,0.04)';
                    ?>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-s-g-6px">
                        <div style="height: <?php echo (int) $height; ?>px; width: 14px; background: <?php echo esc_attr($barColor); ?>; border-radius: 4px; transition: height 0.3s;" title="Day <?php echo (int) $tp['dayNum']; ?>: <?php echo esc_attr((string) $val); ?> hrs"></div>
                        <span class="cnm-s-fs-9px cnm-s-c-text-muted"><?php echo esc_html($tp['dayLbl']); ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-mt-3 cnm-s-fs-12px cnm-u-font-semi">
                    <span>14-Day Average: <strong class="cnm-s-c-primary-gold"><?php echo round($trendTotalHrs / 14, 1); ?> hrs/day</strong></span>
                    <span>Peak Day: <strong class="cnm-s-c-primary-emerald"><?php echo $trendPeakHrs > 0 ? esc_html($trendPeakDay . ' (' . $trendPeakHrs . ' hrs)') : 'None yet'; ?></strong></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

    <!-- 5. Consistency Heatmap & Right Sidebar Workspace Grid -->
    <div class="cnm-streak-grid-main cnm-u-mt-5">
        
        <!-- MAIN SECTION: Heatmap, Protection Shield, Best Day, Impact -->
        <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5">
            
            <!-- 5. Consistency Heatmap (Time Slots x 7 Days) -->
            <div class="cnm-card cnm-glass-card cnm-s-p-22px">
                <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                    <h3 class="cnm-title-section">🔥 Weekly Time Slot Consistency Heatmap</h3>
                    <span class="cnm-label-small cnm-badge-gold">Slot Intensity</span>
                </div>

                <?php if (!$hasSlotData): ?>
                <div class="cnm-s-p-28px cnm-u-text-center cnm-s-c-text-muted cnm-s-fs-13px">
                    <p class="cnm-u-m-0 cnm-u-font-semi cnm-s-c-text-secondary">No Time-Slot Activity Recorded Yet</p>
                    <p class="cnm-s-m-4px-0-0-0 cnm-s-fs-11p5px">Complete Focus Blocks across the week to reveal your highest-intensity study time slots.</p>
                </div>
                <?php else: ?>
                <div class="cnm-s-ovx-auto cnm-u-mt-4">
                    <table class="cnm-heatmap-table">
                        <thead>
                            <tr>
                                <th>Time Slot</th>
                                <th>Mon</th>
                                <th>Tue</th>
                                <th>Wed</th>
                                <th>Thu</th>
                                <th>Fri</th>
                                <th>Sat</th>
                                <th>Sun</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($slotCounts as $slotLabel => $daySecs): ?>
                            <tr>
                                <td><strong><?php echo esc_html($slotLabel); ?></strong></td>
                                <?php foreach ($daySecs as $secVal):
                                    $mins = (int) round($secVal / 60);
                                    if ($mins >= 120) {
                                        $lvl = 4; $txt = 'Peak';
                                    } elseif ($mins >= 60) {
                                        $lvl = 3; $txt = 'High';
                                    } elseif ($mins >= 25) {
                                        $lvl = 2; $txt = 'Med';
                                    } elseif ($mins > 0) {
                                        $lvl = 1; $txt = 'Low';
                                    } else {
                                        $lvl = 0; $txt = '—';
                                    }
                                ?>
                                <td class="heat-lvl-<?php echo (int) $lvl; ?>"><?php echo esc_html($txt); ?></td>
                                <?php endforeach; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <!-- 7. Streak Protection Shield Card -->
            <div class="cnm-card cnm-glass-card cnm-s-p-22px cnm-s-bl-4px-solid-primary-emerald">
                <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                    <h3 class="cnm-title-section cnm-s-c-primary-emerald">🛡️ Streak Protection Shield Status</h3>
                    <span class="cnm-label-small cnm-badge-emerald"><?php echo $streak > 0 ? 'Active' : 'Standby'; ?></span>
                </div>

                <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-140px-1fr cnm-s-g-14px cnm-s-mt-14px">
                    <div class="cnm-s-p-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-border-color cnm-s-rad-8px">
                        <span class="cnm-label-small">Streak Status</span>
                        <div class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-primary-emerald cnm-s-mt-2px"><?php echo $streak > 0 ? ($streak . 'd Active') : 'Not Started'; ?></div>
                    </div>

                    <div class="cnm-s-p-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-border-color cnm-s-rad-8px">
                        <span class="cnm-label-small">Shield Status</span>
                        <div class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-primary-emerald cnm-s-mt-2px"><?php echo (int) $freezeTokens; ?> Freeze<?php echo $freezeTokens === 1 ? '' : 's'; ?> Left</div>
                    </div>

                    <div class="cnm-s-p-12px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-border-color cnm-s-rad-8px">
                        <span class="cnm-label-small">Streak Breaks</span>
                        <div class="cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-text-primary cnm-s-mt-2px"><?php echo (int) $streakBreaks; ?> Recorded</div>
                    </div>
                </div>
            </div>

            <!-- 8. Best Study Day & 9. Streak Impact Row -->
            <div class="cnm-streak-grid-2col">
                <!-- 8. Best Study Day -->
                <div class="cnm-card cnm-glass-card cnm-s-p-20px">
                    <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                        <h3 class="cnm-title-section">🌟 Best Study Day Profile</h3>
                        <span class="cnm-label-small cnm-badge-gold">Peak Performance</span>
                    </div>

                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3 cnm-s-fs-13px">
                        <div class="cnm-u-flex cnm-u-justify-between">
                            <span class="cnm-s-c-text-secondary">Peak Study Day (14d):</span>
                            <strong class="cnm-s-c-primary-gold"><?php echo $peakStudyWeekday ? esc_html($peakStudyWeekday) : 'No Data Yet'; ?></strong>
                        </div>
                        <div class="cnm-u-flex cnm-u-justify-between">
                            <span class="cnm-s-c-text-secondary">Hours Logged:</span>
                            <strong class="cnm-s-c-primary-emerald"><?php echo $peakStudyHours > 0 ? esc_html($peakStudyHours . ' Hours') : 'No Data Yet'; ?></strong>
                        </div>
                        <div class="cnm-u-flex cnm-u-justify-between">
                            <span class="cnm-s-c-text-secondary">Consistency Rating:</span>
                            <strong class="cnm-s-c-primary-emerald"><?php echo $consistency > 0 ? $consistency . '%' : 'No Data Yet'; ?></strong>
                        </div>
                    </div>
                </div>

                <!-- 9. Streak Impact Cards -->
                <div class="cnm-card cnm-glass-card cnm-s-p-20px">
                    <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                        <h3 class="cnm-title-section">⚡ Consistency Impact</h3>
                        <span class="cnm-label-small cnm-badge-purple">Compounding</span>
                    </div>

                    <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-s-g-10px cnm-u-mt-3">
                        <div class="cnm-s-p-10px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-u-text-center">
                            <span class="cnm-label-small">Concepts Mastered</span>
                            <div class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-primary-emerald cnm-s-mt-2px">
                                <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessScore) . '%' : '--'; ?>
                            </div>
                        </div>

                        <div class="cnm-s-p-10px cnm-s-bg-rgba-255-255-255-0p02 cnm-s-b-1px-solid-border-color cnm-s-rad-8px cnm-u-text-center">
                            <span class="cnm-label-small">Total Rank XP</span>
                            <div class="cnm-s-fs-18px cnm-s-fw-800 cnm-s-c-primary-gold cnm-s-mt-2px">
                                ⚡ <?php echo number_format($dto->totalXp); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- 6. RIGHT SIDEBAR: Summary, Milestones & Boosters -->
        <div class="cnm-streak-sidebar">
            
            <!-- Streak Summary Card -->
            <div class="cnm-card cnm-glass-card cnm-s-p-20px">
                <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                    <h3 class="cnm-title-section">📊 Streak Audit</h3>
                    <span class="cnm-label-small cnm-badge-gold">Summary</span>
                </div>
                <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-10px cnm-u-mt-3 cnm-s-fs-13px">
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-s-c-text-secondary">Active Streak:</span>
                        <strong class="cnm-s-c-primary-gold">🔥 <?php echo (int) $streak; ?> Days</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-s-c-text-secondary">Best Streak Record:</span>
                        <strong class="cnm-s-c-primary-emerald"><?php echo $bestStreak > 0 ? $bestStreak . ' Days' : 'No Data Yet'; ?></strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-s-c-text-secondary">Streak Breaks:</span>
                        <strong class="cnm-s-c-text-primary"><?php echo (int) $streakBreaks; ?> Breaks</strong>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between">
                        <span class="cnm-s-c-text-secondary">Consistency Ratio:</span>
                        <strong class="cnm-s-c-primary-purple"><?php echo (int) $consistency; ?>%</strong>
                    </div>
                </div>
            </div>

            <!-- Milestones Unlocked Card (7/14/21/30/60/90 Days) -->
            <div class="cnm-card cnm-glass-card cnm-s-p-20px">
                <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                    <h3 class="cnm-title-section">🏅 Milestone Badges</h3>
                    <span class="cnm-label-small cnm-badge-purple">Rewards</span>
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3">
                    <?php
                    $milestones = [
                        ['days' => 7,  'icon' => '🏆', 'label' => '7-Day Igniter'],
                        ['days' => 14, 'icon' => '⚡', 'label' => '14-Day Momentum'],
                        ['days' => 21, 'icon' => '🔥', 'label' => '21-Day Habit Master'],
                        ['days' => 30, 'icon' => '🛡️', 'label' => '30-Day Ironclad'],
                        ['days' => 60, 'icon' => '💎', 'label' => '60-Day Titan'],
                        ['days' => 90, 'icon' => '👑', 'label' => '90-Day Gold Standard'],
                    ];
                    foreach ($milestones as $ms):
                        $unlocked = ($milestoneStreak >= $ms['days']);
                    ?>
                    <div class="cnm-milestone-item <?php echo $unlocked ? 'unlocked' : 'locked'; ?>">
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                            <span><?php echo $unlocked ? $ms['icon'] : '🔒'; ?></span>
                            <span class="cnm-s-fs-12p5px cnm-u-font-bold"><?php echo esc_html($ms['label']); ?></span>
                        </div>
                        <span class="<?php echo $unlocked ? 'cnm-badge-emerald' : 'cnm-badge-purple'; ?>" style="font-size: 10px; padding: 2px 6px;<?php echo $unlocked ? '' : ' opacity: 0.6;'; ?>">
                            <?php echo $unlocked ? 'UNLOCKED' : 'LOCKED'; ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Streak Boosters Card -->
            <div class="cnm-card cnm-glass-card cnm-s-p-20px">
                <div class="cnm-card-header cnm-s-bb-1px-solid-border-color cnm-s-pb-10px">
                    <h3 class="cnm-title-section">🚀 Streak Boosters</h3>
                    <span class="cnm-label-small cnm-badge-gold">Actions</span>
                </div>

                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-mt-3">
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus')); ?>" class="cnm-booster-btn">
                        <span>▶ Start Focus Block</span>
                        <strong>+150 XP</strong>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#daily-missions')); ?>" class="cnm-booster-btn">
                        <span>✓ Complete Daily Mission</span>
                        <strong>+350 XP</strong>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-ledger')); ?>" class="cnm-booster-btn">
                        <span>🔄 Log Spaced Revision</span>
                        <strong>+200 XP</strong>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#refocus-autopsy')); ?>" class="cnm-booster-btn">
                        <span>🔍 Solve Mock Autopsy</span>
                        <strong>+300 XP</strong>
                    </a>
                    <a href="<?php echo esc_url(site_url('/dashboard#weakness-radar')); ?>" class="cnm-booster-btn">
                        <span>🧠 Review Weak Concepts</span>
                        <strong>+250 XP</strong>
                    </a>
                </div>
            </div>

        </div>

    </div>

    <!-- 10. Bottom Insight Panel (AI Coach Integration) -->
    <div class="cnm-card cnm-glass-card cnm-u-mt-5 cnm-s-p-24px cnm-s-bl-4px-solid-primary-gold">
        <div class="cnm-u-flex cnm-u-items-start cnm-u-gap-4">
            <div class="cnm-s-fs-28px">🤖</div>
            <div>
                <h4 class="cnm-s-m-0-0-4px-0 cnm-s-fs-16px cnm-s-fw-800 cnm-s-c-primary-gold">AI Consistency Insight & Today's Recommendation</h4>
                <p class="cnm-s-m-0-0-10px-0 cnm-s-fs-13px cnm-s-c-text-primary cnm-s-lh-1p5">
                    <?php if ($streak > 0): ?>
                        Your active study streak is currently at <strong><?php echo (int) $streak; ?> Days</strong>. Maintaining evening focus session consistency is your strongest predictor for upgrading to the Gold Tier rank band.
                    <?php else: ?>
                        Start a 25-minute focus block today to initiate your study streak engine and begin building your consistency rating.
                    <?php endif; ?>
                </p>
                <div class="cnm-s-fs-12px cnm-u-font-semi cnm-s-c-text-secondary">
                    ⚡ Today's Recommendation: Complete your scheduled daily mission to lock in today's streak marker.
                </div>
            </div>
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Study Streak Engine Presentation Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-streak-wrapper {
    display: flex;
    flex-direction: column;
    gap: 0;
    font-family: inherit;
}

.cnm-streak-header-bar {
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

.cnm-streak-icon-badge {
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

.cnm-streak-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-streak-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-streak-header-telemetry {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-streak-chip {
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

.cnm-streak-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-streak-chip-val {
    font-size: 13px;
    font-weight: 800;
}

/* Hero Summary Grid (5 Cards) */
.cnm-streak-summary-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
    gap: 16px;
}

.cnm-streak-stat-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 18px 20px;
    backdrop-filter: blur(10px);
    display: flex;
    flex-direction: column;
    gap: 6px;
}

.cnm-streak-stat-label {
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-streak-stat-val {
    font-size: 22px;
    font-weight: 800;
}

.cnm-streak-stat-sub {
    font-size: 11px;
    color: var(--text-secondary);
}

.cnm-streak-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
    gap: 20px;
}

.cnm-streak-grid-main {
    display: grid;
    grid-template-columns: 1fr 300px;
    gap: 20px;
}

/* 30-Day Calendar Grid */
.cnm-calendar-grid {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 10px;
}

.cnm-calendar-day {
    aspect-ratio: 1;
    border-radius: 10px;
    border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.02);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    font-size: 10.5px;
    gap: 2px;
}
.cnm-calendar-day.completed {
    background: rgba(245, 158, 11, 0.12);
    border-color: rgba(245, 158, 11, 0.4);
    color: var(--primary-gold);
    font-weight: 800;
}
.cnm-calendar-day.current {
    background: rgba(16, 185, 129, 0.15);
    border: 2px solid var(--primary-emerald);
    color: var(--primary-emerald);
    font-weight: 800;
}
.cnm-calendar-day.partial {
    background: rgba(139, 92, 246, 0.1);
    border-color: rgba(139, 92, 246, 0.3);
    color: #A78BFA;
}
.cnm-calendar-day.future {
    opacity: 0.4;
}

.dot-completed { color: var(--primary-gold); }
.dot-current { color: var(--primary-emerald); }
.dot-partial { color: #A78BFA; }
.dot-future { color: var(--text-muted); }

/* Heatmap Table */
.cnm-heatmap-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 6px;
    font-size: 12px;
}
.cnm-heatmap-table th {
    padding: 8px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 6px;
    color: var(--text-muted);
    font-size: 11px;
}
.cnm-heatmap-table td {
    padding: 10px;
    border-radius: 6px;
    text-align: center;
    font-size: 11px;
    font-weight: 700;
}
.heat-lvl-0 { background: rgba(255,255,255,0.02); color: var(--text-muted); }
.heat-lvl-1 { background: rgba(245, 158, 11, 0.1); color: #FCD34D; }
.heat-lvl-2 { background: rgba(245, 158, 11, 0.25); color: #FBBF24; }
.heat-lvl-3 { background: rgba(245, 158, 11, 0.45); color: #000; font-weight: 800; }
.heat-lvl-4 { background: var(--primary-gold); color: #000; font-weight: 800; box-shadow: 0 0 10px rgba(245, 158, 11, 0.4); }

.cnm-streak-sidebar {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.cnm-milestone-item {
    padding: 10px 12px;
    border-radius: 8px;
    border: 1px solid var(--border-color);
    background: rgba(255,255,255,0.02);
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.cnm-milestone-item.unlocked {
    border-color: rgba(16, 185, 129, 0.3);
    background: rgba(16, 185, 129, 0.05);
}
.cnm-milestone-item.locked {
    opacity: 0.5;
}

.cnm-booster-btn {
    padding: 10px 12px;
    background: rgba(255,255,255,0.02);
    border: 1px solid var(--border-color);
    border-radius: 8px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12px;
    color: var(--text-primary);
    text-decoration: none;
    transition: all 0.2s;
}
.cnm-booster-btn:hover {
    background: rgba(245, 158, 11, 0.08);
    border-color: var(--primary-gold);
    color: var(--primary-gold);
}

@media (max-width: 1050px) {
    .cnm-streak-grid-main {
        grid-template-columns: 1fr;
    }
}
</style>
