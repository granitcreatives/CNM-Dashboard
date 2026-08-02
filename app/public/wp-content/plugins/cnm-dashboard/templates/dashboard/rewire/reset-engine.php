<?php
/**
 * Component: REWIRE -> Take a Break / Recovery Reset (Reset Engine)
 * Accent Color: Green (#10b981)
 * Purpose: Active recovery workflow to recover student focus and return to studying.
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

$history       = $analytics->getCompletedHistory($studentId, 'reset_engine', 15);
$weekStats     = $analytics->getThisWeekStats($studentId, 'reset_engine');
$personalBests = $analytics->getPersonalBests($studentId, 'reset_engine');

// ─────────────────────────────────────────────────────────────────────────────
// RECOVERY EFFECTIVENESS METRIC (Database Calculated)
// ─────────────────────────────────────────────────────────────────────────────
global $wpdb;
$historyTable = $wpdb->prefix . 'cnm_universal_tool_history';

// 1. Fetch 100% of COMPLETED recovery sessions from DB (NO LIMIT for analytics!)
$allCompletedHistory = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'
      ORDER BY id DESC",
    $studentId
));

// Decode json data for every row
foreach ($allCompletedHistory as $row) {
    if (empty($row->data_decoded) && !empty($row->data)) {
        $row->data_decoded = json_decode($row->data, true);
    }
}

$totalCompletedRecoveries = count($allCompletedHistory);
$successfulRecoveries = 0;

// Calculate Return To Study for each completed recovery session
foreach ($allCompletedHistory as $resetRow) {
    $twoHoursLater = date('Y-m-d H:i:s', strtotime($resetRow->created_at) + 7200);

    $ledToFocus = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$historyTable}
          WHERE student_id = %d 
            AND tool_type IN ('refocus', 'focus_session', 'mission_launch', 'power_zone', 'study_planner')
            AND created_at >= %s AND created_at <= %s",
        $studentId, $resetRow->created_at, $twoHoursLater
    ));
    if ($ledToFocus > 0) {
        $successfulRecoveries++;
        $resetRow->led_to_focus = true;
    } else {
        $resetRow->led_to_focus = false;
    }
}

// Returned To Study %
$effPct = $totalCompletedRecoveries > 0 ? round(($successfulRecoveries / $totalCompletedRecoveries) * 100) : 0;

// Average Break Duration (Calculated across 100% completed history)
$totalDurationMins = 0;
foreach ($allCompletedHistory as $row) {
    $d = $row->data_decoded;
    $totalDurationMins += (int) ($d['duration_minutes'] ?? 10);
}
$avgDurationMins = $totalCompletedRecoveries > 0 ? round($totalDurationMins / $totalCompletedRecoveries) : 10;

// Most Helpful Break (Calculate success rate per duration method)
// E.g. "5 Minute Break", "10 Minute Break", "15 Minute Break", "20 Minute Break"
$breakStats = [];
foreach ($allCompletedHistory as $row) {
    $d = $row->data_decoded;
    $dur = (int) ($d['duration_minutes'] ?? 10);
    $breakKey = "{$dur} Minute Break";
    if (!isset($breakStats[$breakKey])) {
        $breakStats[$breakKey] = ['total' => 0, 'success' => 0];
    }
    $breakStats[$breakKey]['total']++;
    if (!empty($row->led_to_focus)) {
        $breakStats[$breakKey]['success']++;
    }
}

$bestMethod = 'None';
$bestRate = -1;
foreach ($breakStats as $breakName => $stat) {
    $rate = ($stat['success'] / $stat['total']);
    if ($rate > $bestRate) {
        $bestRate = $rate;
        $bestMethod = $breakName;
    }
}

// Status rules:
// 90-100% -> Excellent
// 75-89%  -> Good
// 50-74%  -> Needs Improvement
// Below 50% -> Needs Attention
if ($totalCompletedRecoveries === 0) {
    $statusLabel = 'Not enough data';
    $statusColor = '#94a3b8';
} elseif ($effPct >= 90) {
    $statusLabel = 'Excellent';
    $statusColor = '#10b981';
} elseif ($effPct >= 75) {
    $statusLabel = 'Good';
    $statusColor = '#10b981';
} elseif ($effPct >= 50) {
    $statusLabel = 'Needs Improvement';
    $statusColor = '#fbbf24';
} else {
    $statusLabel = 'Needs Attention';
    $statusColor = '#f87171';
}

// Most Common Trigger
$triggerCounts = [];
foreach ($allCompletedHistory as $row) {
    $d = $row->data_decoded;
    $trig = $d['behavior'] ?? ($d['emotion'] ?? 'Couldn\'t Focus');
    $trig = trim((string)$trig);
    if ($trig !== '') {
        $triggerCounts[$trig] = ($triggerCounts[$trig] ?? 0) + 1;
    }
}
arsort($triggerCounts);
$mostCommonTrigger = !empty($triggerCounts) ? array_key_first($triggerCounts) : 'None';
$mostCommonTriggerCount = !empty($triggerCounts) ? reset($triggerCounts) : 0;

// AI Advice
$aiInsight = $insights->generateRecoveryInsight($allCompletedHistory, $mostCommonTrigger, 1.2);

// Display History Table (Uses all completed history, scrollable container after 6 visible)
$history = $allCompletedHistory;

// Calculate Weekly Timeline (This Week vs Last Week)
$todayTs = current_time('timestamp');
$thisMondayTs = strtotime('monday this week', $todayTs);
if ($thisMondayTs > $todayTs) { $thisMondayTs -= 604800; }
$lastMondayTs = $thisMondayTs - 604800;

$thisWeekStr = date('Y-m-d 00:00:00', $thisMondayTs);
$lastWeekStr = date('Y-m-d 00:00:00', $lastMondayTs);

$thisWeekCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'
        AND created_at >= %s",
    $studentId, $thisWeekStr
));

$lastWeekCount = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'reset_engine' AND status = 'completed'
        AND created_at >= %s AND created_at < %s",
    $studentId, $lastWeekStr, $thisWeekStr
));

if ($lastWeekCount > 0 && $thisWeekCount < $lastWeekCount) {
    $timelineText = "Great! You needed fewer recovery breaks this week than last week.";
    $timelineBorder = "#10b981";
    $timelineBg = "rgba(16,185,129,0.08)";
} elseif ($thisWeekCount > $lastWeekCount && $lastWeekCount > 0) {
    $timelineText = "You've needed more recovery breaks this week. Try taking shorter Focus Blocks.";
    $timelineBorder = "#fbbf24";
    $timelineBg = "rgba(251,191,36,0.08)";
} else {
    $timelineText = "Take a break whenever your mind feels tired. Resetting early protects your focus.";
    $timelineBorder = "rgba(255,255,255,0.1)";
    $timelineBg = "rgba(255,255,255,0.03)";
}

// ─────────────────────────────────────────────────────────────────────────────
// PERSISTED RECOVERY TIMER CHECK (Survives Refresh / Logout / Device Change)
// Read current DB state for active in_progress recovery session
// ─────────────────────────────────────────────────────────────────────────────
$currentState = $repo->getCurrentState($studentId, 'reset_engine', 'default');
$isTimerActive = false;
$remainingSeconds = 0;
$activeTimerData = [];

if ($currentState && $currentState->status === 'in_progress' && !empty($currentState->data_decoded)) {
    $d = $currentState->data_decoded;
    $timerStart = strtotime($d['timer_start'] ?? $currentState->updated_at);
    $durationMinutes = (int) ($d['duration_minutes'] ?? 10);
    $totalSeconds = $durationMinutes * 60;
    $elapsedSeconds = time() - $timerStart;
    
    if ($elapsedSeconds < $totalSeconds) {
        $isTimerActive = true;
        $remainingSeconds = max(0, $totalSeconds - $elapsedSeconds);
        $activeTimerData = $d;
    }
}
?>

<div class="cnm-desktop-layout" id="rewireResetEngineWrapper" data-student-id="<?php echo $studentId; ?>">
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag" style="color: #10b981;">REWIRE • RECOVERY RESET</span>
            <h1 class="cnm-page-title">Take a Break</h1>
            <p class="cnm-page-subtitle">A tough session is just data. Clear your mind, take a short break, and start studying again.</p>
        </div>
        <div class="cnm-header-badge">
            Target Exam: <strong style="color:#10b981;"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- Timeline Progress Banner -->
    <div style="margin-bottom: 20px; padding: 14px 18px; border-radius: 12px; background: <?php echo $timelineBg; ?>; border: 1px solid <?php echo $timelineBorder; ?>; display: flex; align-items: center; gap: 12px;">
        <span style="font-size: 20px;">🧘</span>
        <div>
            <div style="font-size: 13px; font-weight: 800; color: <?php echo $timelineBorder; ?>;">Weekly Recovery Trend</div>
            <div style="font-size: 13px; color: #cbd5e1; margin-top: 2px;"><?php echo esc_html($timelineText); ?></div>
        </div>
    </div>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            
            <!-- PERSISTED TIMER UI (Displayed if timer is active or running) -->
            <div id="reset-timer-active-card" class="cnm-workspace-card" style="border-top: 3px solid #10b981; text-align:center; display: <?php echo $isTimerActive ? 'block' : 'none'; ?>;">
                <div class="cnm-card-section-title" style="color:#10b981; justify-content:center;">
                    <span>⏳</span> ACTIVE RECOVERY COUNTDOWN
                </div>

                <div style="font-size:48px; font-weight:800; font-family:'Outfit', monospace; color:#10b981; margin:16px 0 8px 0;" id="reset-countdown-display">
                    <?php 
                        $m = floor($remainingSeconds / 60);
                        $s = $remainingSeconds % 60;
                        echo sprintf('%02d:%02d', $m, $s);
                    ?>
                </div>

                <p style="font-size:13px; color:#cbd5e1; margin-bottom:16px;">
                    Focus on your recovery steps. Relax, hydrate, and clear your mind.
                </p>

                <div style="display:flex; justify-content:center; gap:12px;">
                    <button type="button" class="cnm-btn-primary-action" id="complete-reset-timer-btn" style="background:#10b981; color:#0f172a; max-width:240px;">
                        ✔ Complete Recovery
                    </button>
                </div>
            </div>

            <!-- READY TO STUDY AGAIN PANEL (Displayed when timer completes) -->
            <div id="reset-ready-panel" class="cnm-workspace-card" style="border-top: 3px solid #fbbf24; background: linear-gradient(135deg, rgba(251,191,36,0.08) 0%, rgba(15,23,42,0.9) 100%); display:none; text-align:center; padding:32px;">
                <span style="font-size:40px; display:block; margin-bottom:12px;">🎉</span>
                <h3 style="font-size:22px; font-weight:800; color:#ffffff; margin:0 0 8px 0;">Ready to Study Again?</h3>
                <p style="font-size:14px; color:#cbd5e1; max-width:450px; margin:0 auto 24px auto; line-height:1.5;">
                    Your break is complete. Your mind is clear and ready for deep focus. Choose your next step.
                </p>
                <div style="display:flex; justify-content:center; gap:16px; flex-wrap:wrap;">
                    <button type="button" class="cnm-btn-primary-action" id="reset-action-focus-btn" style="background:#fbbf24; color:#0f172a; max-width:220px;">
                        ⚡ Launch Focus Block
                    </button>
                    <button type="button" class="cnm-btn-primary-action" id="reset-action-plan-btn" style="background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.2); color:#ffffff; max-width:220px;">
                        📋 Plan New Session
                    </button>
                </div>
            </div>

            <!-- RECOVERY WIZARD FORM -->
            <div class="cnm-workspace-card" id="reset-wizard-card" style="border-top: 3px solid #10b981; display: <?php echo $isTimerActive ? 'none' : 'block'; ?>;">
                <div class="cnm-card-section-title" style="color:#10b981;">
                    <span>🛡️</span> TAKE A BREAK & RECOVER
                </div>

                <!-- Emotion Selector Chips -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">How are you feeling right now?</label>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;" id="reset-emotions">
                        <button type="button" class="cnm-choice-chip active" data-value="Anxious" style="padding:8px 16px; background:rgba(16,185,129,0.15); border:1px solid #10b981; border-radius:99px; color:#fff; cursor:pointer;">😰 Anxious</button>
                        <button type="button" class="cnm-choice-chip" data-value="Frustrated" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">😤 Frustrated</button>
                        <button type="button" class="cnm-choice-chip" data-value="Tired" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">🥱 Tired</button>
                        <button type="button" class="cnm-choice-chip" data-value="Overwhelmed" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">🤯 Overwhelmed</button>
                    </div>
                </div>

                <div class="cnm-form-group">
                    <label class="cnm-form-label">Primary Distraction / Friction Point</label>
                    <select class="cnm-select-field" id="reset-behavior-select">
                        <option value="Couldn't Focus">Couldn't Focus / Mind Wandering</option>
                        <option value="Phone Distraction">Phone Distraction</option>
                        <option value="Fatigue / Burnt Out">Fatigue / Burnt Out</option>
                        <option value="Lost Motivation">Lost Motivation</option>
                    </select>
                </div>

                <!-- Recovery Timer Selection Chips -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">Select Recovery Duration</label>
                    <div style="display:flex; gap:10px;" id="reset-timer-chips">
                        <button type="button" class="cnm-choice-chip" data-value="5" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">5 Mins</button>
                        <button type="button" class="cnm-choice-chip active" data-value="10" style="padding:8px 16px; background:rgba(16,185,129,0.15); border:1px solid #10b981; border-radius:99px; color:#10b981; font-weight:700; cursor:pointer;">10 Mins</button>
                        <button type="button" class="cnm-choice-chip" data-value="15" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">15 Mins</button>
                        <button type="button" class="cnm-choice-chip" data-value="20" style="padding:8px 16px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">20 Mins</button>
                    </div>
                </div>

                <!-- Dynamic Structured Recovery Plan Steps -->
                <div style="background:rgba(16,185,129,0.06); border:1px solid rgba(16,185,129,0.2); border-radius:10px; padding:18px; margin-bottom:20px;">
                    <div style="font-size:11px; color:#10b981; font-weight:700; text-transform:uppercase; margin-bottom:10px;">YOUR RECOVERY PLAN</div>
                    <div id="reset-dynamic-steps" style="display:flex; flex-direction:column; gap:10px;">
                        <div style="display:flex; align-items:center; gap:10px; font-size:13px; color:#cbd5e1;">
                            <span style="background:rgba(16,185,129,0.2); color:#10b981; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px;">1</span>
                            <span>3-Minute Box Breathing exercise (Inhale 4s, Hold 4s, Exhale 4s)</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px; font-size:13px; color:#cbd5e1;">
                            <span style="background:rgba(16,185,129,0.2); color:#10b981; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px;">2</span>
                            <span>Hydrate with fresh water & clear study workspace</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px; font-size:13px; color:#cbd5e1;">
                            <span style="background:rgba(16,185,129,0.2); color:#10b981; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px;">3</span>
                            <span>5-Minute calm mental reset walk</span>
                        </div>
                        <div style="display:flex; align-items:center; gap:10px; font-size:13px; color:#cbd5e1;">
                            <span style="background:rgba(16,185,129,0.2); color:#10b981; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-weight:800; font-size:11px;">4</span>
                            <span>Restart low-friction 15-minute problem review session</span>
                        </div>
                    </div>
                </div>

                <div style="margin-top:24px;">
                    <button class="cnm-btn-primary-action" id="start-reset-btn" style="background:#10b981; color:#0f172a;">
                        🛡️ Execute Recovery Reset
                    </button>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">
            <!-- Recovery Effectiveness Metric Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #10b981;">
                <div class="cnm-card-section-title" style="color:#10b981;">RETURNED TO STUDY</div>
                <div style="font-size:32px; font-weight:800; color:#10b981; font-family:'Outfit';"><?php echo $effPct; ?>%</div>
                <p style="font-size:12px; color:#cbd5e1; margin:4px 0 12px 0;">
                    <?php echo $totalCompletedRecoveries > 0 ? "After {$successfulRecoveries} of your {$totalCompletedRecoveries} breaks, you returned to studying." : "Complete your first break reset to measure if recovery worked."; ?>
                </p>
                <div style="font-size:11px; color:#94a3b8; background:rgba(255,255,255,0.03); padding:8px 10px; border-radius:6px; border:1px solid rgba(255,255,255,0.06);">
                    📈 Your recovery routine is helping you get back on track.
                </div>
            </div>

            <!-- Recovery Stats -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">RECOVERY STATS</div>
                <div class="cnm-stats-row">
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#10b981;"><?php echo $totalCompletedRecoveries; ?></div>
                        <div class="cnm-stat-label">Recovery Sessions</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#10b981;"><?php echo $avgDurationMins; ?>m</div>
                        <div class="cnm-stat-label">Average Break</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:#10b981; font-size:12px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;"><?php echo esc_html($bestMethod); ?></div>
                        <div class="cnm-stat-label">Most Helpful Break</div>
                    </div>
                    <div class="cnm-stat-box">
                        <div class="cnm-stat-number" style="color:<?php echo $statusColor; ?>; font-size:12px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;"><?php echo esc_html($statusLabel); ?></div>
                        <div class="cnm-stat-label">Status</div>
                    </div>
                </div>
            </div>

            <!-- MOST COMMON TRIGGER Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #38bdf8;">
                <div class="cnm-card-section-title" style="color:#38bdf8;">MOST COMMON TRIGGER</div>
                <div style="font-size:18px; font-weight:800; color:#ffffff; margin:6px 0 4px 0; font-family:'Outfit';">
                    <?php echo esc_html($mostCommonTrigger); ?>
                </div>
                <div style="font-size:12px; color:#cbd5e1;">
                    <?php echo $mostCommonTriggerCount > 0 ? "Caused {$mostCommonTriggerCount} recovery breaks in your history." : "No recovery triggers recorded yet."; ?>
                </div>
            </div>

            <!-- AI Coach Insight -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #10b981; background: rgba(16,185,129,0.03);">
                <div class="cnm-card-section-title" style="color:#10b981;">COACH'S ADVICE</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($aiInsight); ?>"
                </p>
            </div>
        </div>

        <!-- FULL-WIDTH BOTTOM HISTORY SECTION (Max 6 visible, scrollable, no deletion) -->
        <div class="cnm-bottom-history-section">
            <div class="cnm-workspace-card">
                <div class="cnm-card-section-title">RECOVERY SESSION HISTORY (PERMANENT ARCHIVE)</div>
                <?php if (!empty($history)): ?>
                <div style="max-height: 380px; overflow-y: auto; border-radius: 8px; border: 1px solid rgba(255,255,255,0.05);">
                    <table class="cnm-history-table" style="margin:0;">
                        <thead style="position: sticky; top: 0; background: #0f172a; z-index: 2;">
                            <tr>
                                <th>Date</th>
                                <th>Emotion Reset</th>
                                <th>Friction Point</th>
                                <th>Recovery Method</th>
                                <th>Returned To Study</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($history as $row):
                                $d = $row->data_decoded;
                                $emotion  = $d['emotion'] ?? 'Frustrated';
                                $behavior = $d['behavior'] ?? 'Couldn\'t Focus';
                                $duration = $d['duration_minutes'] ?? 10;
                                $dateStr  = wp_date('M d, Y', strtotime($row->created_at));
                                $led      = !empty($row->led_to_focus);
                            ?>
                            <tr>
                                <td style="color:#94a3b8; font-size:12px;"><?php echo esc_html($dateStr); ?></td>
                                <td><strong style="color:#10b981;"><?php echo esc_html($emotion); ?></strong></td>
                                <td style="color:#cbd5e1; font-size:12px;"><?php echo esc_html($behavior); ?></td>
                                <td style="color:#cbd5e1; font-size:12px;"><?php echo (int)$duration; ?> Mins Recovery</td>
                                <td>
                                    <?php if ($led): ?>
                                        <span style="color:#10b981; font-weight:700; font-size:12px;">✔ Yes</span>
                                    <?php else: ?>
                                        <span style="color:#94a3b8; font-weight:600; font-size:12px;">✗ No</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p style="color:#64748b; font-size:13px; margin:0;">No recovery resets logged yet.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<script>
// Script configuration for persisted countdown timer
window.CNM_RESET_TIMER_REMAINING = <?php echo (int) $remainingSeconds; ?>;
</script>
