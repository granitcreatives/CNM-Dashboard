<?php
/**
 * Component: REWIRE -> Today's Distractions (Bug Tracker)
 * Accent Color: Red (#f87171)
 * Purpose: Simple, mentor-guided behavioural reflection for Class 11 & 12 students.
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

global $wpdb;
$historyTable = $wpdb->prefix . 'cnm_universal_tool_history';

// ── 1. REAL HISTORY QUERY (Latest 50 entries) ────────────────────────────────
$history = $analytics->getCompletedHistory($studentId, 'bug_tracker', 50);

// ── 2. REAL WEEKLY CALCULATIONS ──────────────────────────────────────────────
$todayTs        = current_time('timestamp');
$thisMondayTs   = strtotime('monday this week', $todayTs);
if ($thisMondayTs > $todayTs) { $thisMondayTs -= 604800; } // Handle Sunday boundary
$lastMondayTs   = $thisMondayTs - 604800;
$twoWeeksAgoTs  = $lastMondayTs - 604800;

$thisWeekStr   = date('Y-m-d 00:00:00', $thisMondayTs);
$lastWeekStr   = date('Y-m-d 00:00:00', $lastMondayTs);
$twoWeeksAgoStr= date('Y-m-d 00:00:00', $twoWeeksAgoTs);

// Bugs logged this week
$thisWeekRows = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'
        AND created_at >= %s",
    $studentId, $thisWeekStr
)) ?: [];

$thisWeekCount = count($thisWeekRows);

// Bugs logged last week
$lastWeekRows = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'
        AND created_at >= %s AND created_at < %s",
    $studentId, $lastWeekStr, $thisWeekStr
)) ?: [];

$lastWeekCount = count($lastWeekRows);

// Bugs logged 2-3 weeks ago (for 3-week memory)
$twoWeeksAgoRows = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$historyTable}
      WHERE student_id = %d AND tool_type = 'bug_tracker' AND status = 'completed'
        AND created_at >= %s AND created_at < %s",
    $studentId, $twoWeeksAgoStr, $lastWeekStr
)) ?: [];

// Frequency distribution for THIS WEEK
$thisWeekBehaviors = [];
foreach ($thisWeekRows as $r) {
    $d = json_decode($r->data ?? '{}', true) ?: [];
    $bList = is_array($d['behaviors'] ?? null) ? $d['behaviors'] : [$d['behaviors'] ?? 'Phone'];
    foreach ($bList as $b) {
        $b = trim((string)$b);
        if ($b !== '') { $thisWeekBehaviors[$b] = ($thisWeekBehaviors[$b] ?? 0) + 1; }
    }
}
arsort($thisWeekBehaviors);
$topBugThisWeek = !empty($thisWeekBehaviors) ? array_key_first($thisWeekBehaviors) : null;

// Frequency distribution for LAST WEEK
$lastWeekBehaviors = [];
foreach ($lastWeekRows as $r) {
    $d = json_decode($r->data ?? '{}', true) ?: [];
    $bList = is_array($d['behaviors'] ?? null) ? $d['behaviors'] : [$d['behaviors'] ?? 'Phone'];
    foreach ($bList as $b) {
        $b = trim((string)$b);
        if ($b !== '') { $lastWeekBehaviors[$b] = ($lastWeekBehaviors[$b] ?? 0) + 1; }
    }
}

// Frequency distribution for 2 WEEKS AGO
$twoWeeksAgoBehaviors = [];
foreach ($twoWeeksAgoRows as $r) {
    $d = json_decode($r->data ?? '{}', true) ?: [];
    $bList = is_array($d['behaviors'] ?? null) ? $d['behaviors'] : [$d['behaviors'] ?? 'Phone'];
    foreach ($bList as $b) {
        $b = trim((string)$b);
        if ($b !== '') { $twoWeeksAgoBehaviors[$b] = ($twoWeeksAgoBehaviors[$b] ?? 0) + 1; }
    }
}

// ── 3. REAL MOST IMPROVED & REDUCTION PERCENTAGE ─────────────────────────────
$mostImproved = null;
$maxDiff = 0;
$reductionStr = 'Not enough data';

if ($lastWeekCount > 0) {
    foreach ($lastWeekBehaviors as $bName => $lCount) {
        $tCount = $thisWeekBehaviors[$bName] ?? 0;
        $diff = $lCount - $tCount;
        if ($diff > $maxDiff) {
            $maxDiff = $diff;
            $mostImproved = $bName;
        }
    }

    if ($mostImproved && isset($lastWeekBehaviors[$mostImproved]) && $lastWeekBehaviors[$mostImproved] > 0) {
        $pct = round(($maxDiff / $lastWeekBehaviors[$mostImproved]) * 100);
        $reductionStr = "↓ {$pct}%";
    } elseif ($thisWeekCount < $lastWeekCount) {
        $overallDiff = $lastWeekCount - $thisWeekCount;
        $pct = round(($overallDiff / $lastWeekCount) * 100);
        $reductionStr = "↓ {$pct}%";
        $mostImproved = "Overall Bugs";
    } else {
        $mostImproved = "No improvement yet";
        $reductionStr = "0%";
    }
}

// ── 4. DYNAMIC MENTOR COACH NOTE & RECOMMENDATION ────────────────────────────
$solvedCountThisWeek = 0;
foreach ($thisWeekRows as $r) {
    $d = json_decode($r->data ?? '{}', true) ?: [];
    if (strtolower($d['fixed_today'] ?? '') === 'yes') {
        $solvedCountThisWeek++;
    }
}

if ($topBugThisWeek && ($thisWeekBehaviors[$topBugThisWeek] ?? 0) >= 3) {
    $mentorNote = "You were distracted by {$topBugThisWeek} " . $thisWeekBehaviors[$topBugThisWeek] . " times this week. Let's protect your upcoming sessions from it.";
} elseif ($solvedCountThisWeek >= 2) {
    $mentorNote = "You solved {$solvedCountThisWeek} study distractions this week. Great improvement in your focus resilience!";
} elseif ($mostImproved && $mostImproved !== "No improvement yet") {
    $mentorNote = "Your planning and focus are improving compared to last week. Keep this momentum going.";
} elseif (empty($history)) {
    $mentorNote = "Log your first study distraction today. Understanding what breaks your focus is the first step to fixing it.";
} else {
    $mentorNote = "Your study distractions are becoming less frequent. Keep logging to sharpen your study habits.";
}

// Dynamic Actionable Recommendation Lookup based on Top Bug
$recommendationMap = [
    'Phone'              => 'Keep your phone in another room before starting your first Focus Block.',
    'Social Media'       => 'Log out of social media accounts or turn off notifications during study hours.',
    'Procrastination'    => 'Commit to just 5 minutes of study to break starting friction. Action creates drive.',
    'Anxiety'            => 'Complete a Reset Engine session before starting your next study block.',
    'Low Energy'         => 'Start with your hardest subject while your energy is highest, and hydrate well.',
    'Careless Mistakes'  => 'Slow down during practice, write given values clearly, and review each mistake.',
    'Bad study plan'     => 'Spend 5 minutes creating today\'s study plan before opening your books.',
    'Exam stress'        => 'Take 3 deep breaths and start with a short, easy 15-minute question review.'
];

$topBugKey = $topBugThisWeek ?: 'Phone';
$recommendedAction = $recommendationMap[$topBugKey] ?? 'Keep your desk clear and focus on one topic at a time.';

// ── 5. MULTI-WEEK BEHAVIOURAL MEMORY (3-Week Memory Banner) ──────────────────
$threeWeekMemoryBanner = null;
if ($topBugThisWeek) {
    $w1 = $thisWeekBehaviors[$topBugThisWeek] ?? 0;
    $w2 = $lastWeekBehaviors[$topBugThisWeek] ?? 0;
    $w3 = $twoWeeksAgoBehaviors[$topBugThisWeek] ?? 0;

    if ($w3 > 0 && $w2 >= 0 && $w1 < $w3) {
        $totalRedPct = round((( $w3 - $w1 ) / $w3) * 100);
        if ($totalRedPct > 0) {
            $threeWeekMemoryBanner = [
                'type' => 'success',
                'title' => '🎉 3-Week Progress',
                'text'  => "Great job! {$topBugThisWeek} distractions have reduced by {$totalRedPct}% over the last three weeks."
            ];
        }
    } elseif ($w1 > $w2 && $w2 > 0) {
        $threeWeekMemoryBanner = [
            'type' => 'warning',
            'title' => '⚠️ Attention Alert',
            'text'  => "{$topBugThisWeek} is becoming more common. Try keeping your phone outside your study room."
        ];
    }
}
?>

<div class="cnm-desktop-layout" id="rewireBugTrackerWrapper" data-student-id="<?php echo $studentId; ?>">
    
    <!-- Page Header -->
    <div class="cnm-desktop-header">
        <div class="cnm-header-left">
            <span class="cnm-eyebrow-tag" style="color: #f87171;">REWIRE • STUDY DEBUGGER</span>
            <h1 class="cnm-page-title">Bug Tracker</h1>
            <p class="cnm-page-subtitle">Isolate your study distractions and plan tomorrow's fix with your mentor.</p>
        </div>
        <div class="cnm-header-badge">
            Target Exam: <strong style="color:#f87171;"><?php echo esc_html($userTargetExam); ?></strong>
        </div>
    </div>

    <!-- 3-Week Behavioral Memory Banner (if applicable) -->
    <?php if ($threeWeekMemoryBanner): ?>
    <div style="margin-bottom: 20px; padding: 14px 18px; border-radius: 12px; background: <?php echo $threeWeekMemoryBanner['type'] === 'success' ? 'rgba(16,185,129,0.08)' : 'rgba(251,191,36,0.08)'; ?>; border: 1px solid <?php echo $threeWeekMemoryBanner['type'] === 'success' ? 'rgba(16,185,129,0.25)' : 'rgba(251,191,36,0.25)'; ?>; display: flex; align-items: center; gap: 12px;">
        <span style="font-size: 20px;"><?php echo $threeWeekMemoryBanner['type'] === 'success' ? '🌟' : '💡'; ?></span>
        <div>
            <div style="font-size: 13px; font-weight: 800; color: <?php echo $threeWeekMemoryBanner['type'] === 'success' ? '#10b981' : '#fbbf24'; ?>;"><?php echo esc_html($threeWeekMemoryBanner['title']); ?></div>
            <div style="font-size: 13px; color: #cbd5e1; margin-top: 2px;"><?php echo esc_html($threeWeekMemoryBanner['text']); ?></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- 70% / 30% Responsive Desktop Grid -->
    <div class="cnm-desktop-grid">
        
        <!-- LEFT WORKSPACE (70%) -->
        <div class="cnm-main-workspace">
            <div class="cnm-workspace-card" style="border-top: 3px solid #f87171;">
                <div class="cnm-card-section-title" style="color:#f87171;">
                    <span>🐛</span> WHAT DISTRACTED YOU TODAY?
                </div>

                <!-- 1. Distractions Selection -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">What distracted you? (Choose all that apply)</label>
                    <p class="cnm-text-body" style="font-size:12px; color:#94a3b8; margin: 0 0 8px 0;">We'll use this to find your biggest study problems.</p>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;" id="bug-behaviors" class="multi-select">
                        <button type="button" class="cnm-choice-chip active" data-value="Phone" style="padding:8px 14px; background:rgba(248,113,113,0.15); border:1px solid #f87171; border-radius:99px; color:#fff; cursor:pointer;">📱 Phone</button>
                        <button type="button" class="cnm-choice-chip" data-value="Procrastination" style="padding:8px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">⏳ Procrastination</button>
                        <button type="button" class="cnm-choice-chip" data-value="Social Media" style="padding:8px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">💬 Social Media</button>
                        <button type="button" class="cnm-choice-chip" data-value="Anxiety" style="padding:8px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">😟 Anxiety</button>
                        <button type="button" class="cnm-choice-chip" data-value="Low Energy" style="padding:8px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">🥱 Low Energy</button>
                        <button type="button" class="cnm-choice-chip" data-value="Careless Mistakes" style="padding:8px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#e2e8f0; cursor:pointer;">❌ Careless Mistakes</button>
                    </div>
                </div>

                <!-- 2. Main Reason Dropdown -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">What was the main reason?</label>
                    <p class="cnm-text-body" style="font-size:12px; color:#94a3b8; margin: 0 0 8px 0;">This helps us identify root causes across your subjects.</p>
                    <select class="cnm-select-field" id="bug-causes-select">
                        <option value="Hard study topic">Hard study topic</option>
                        <option value="Social media / Phone alerts">Social media / Phone alerts</option>
                        <option value="Tired / Lack of sleep">Tired / Lack of sleep</option>
                        <option value="Bad study plan">Bad study plan</option>
                        <option value="Exam stress / Anxiety">Exam stress / Anxiety</option>
                    </select>
                </div>

                <!-- 3. Severity Chips -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">How serious was it?</label>
                    <p class="cnm-text-body" style="font-size:12px; color:#94a3b8; margin: 0 0 8px 0;">This helps us know which problem needs attention first.</p>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;" id="bug-severity-chips">
                        <button type="button" class="cnm-choice-chip" data-value="Low" style="padding:6px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">Low</button>
                        <button type="button" class="cnm-choice-chip active" data-value="Medium" style="padding:6px 14px; background:rgba(251,191,36,0.15); border:1px solid #fbbf24; border-radius:99px; color:#fbbf24; cursor:pointer;">Medium</button>
                        <button type="button" class="cnm-choice-chip" data-value="High" style="padding:6px 14px; background:rgba(248,113,113,0.15); border:1px solid #f87171; border-radius:99px; color:#f87171; cursor:pointer;">High</button>
                        <button type="button" class="cnm-choice-chip" data-value="Critical" style="padding:6px 14px; background:rgba(239,68,68,0.2); border:1px solid #ef4444; border-radius:99px; color:#ef4444; font-weight:700; cursor:pointer;">Critical</button>
                    </div>
                </div>

                <!-- 4. Recurrence Chips -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">How often does this happen?</label>
                    <p class="cnm-text-body" style="font-size:12px; color:#94a3b8; margin: 0 0 8px 0;">This helps us find habits that repeat often.</p>
                    <div style="display:flex; gap:10px; flex-wrap:wrap;" id="bug-recurrence-chips">
                        <button type="button" class="cnm-choice-chip active" data-value="First Time" style="padding:6px 14px; background:rgba(56,189,248,0.15); border:1px solid #38bdf8; border-radius:99px; color:#38bdf8; cursor:pointer;">First Time</button>
                        <button type="button" class="cnm-choice-chip" data-value="Sometimes" style="padding:6px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">Sometimes</button>
                        <button type="button" class="cnm-choice-chip" data-value="Often" style="padding:6px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">Often</button>
                        <button type="button" class="cnm-choice-chip" data-value="Every Day" style="padding:6px 14px; background:rgba(248,113,113,0.15); border:1px solid #f87171; border-radius:99px; color:#f87171; cursor:pointer;">Every Day</button>
                    </div>
                </div>

                <!-- 5. Solved & Stopped Study Options -->
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px;">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Did you solve this today?</label>
                        <p class="cnm-text-body" style="font-size:11px; color:#94a3b8; margin: 0 0 6px 0;">This measures your daily recovery resilience.</p>
                        <div style="display:flex; gap:10px;" id="bug-fixed-chips">
                            <button type="button" class="cnm-choice-chip active" data-value="Yes" style="padding:6px 14px; background:rgba(16,185,129,0.15); border:1px solid #10b981; border-radius:99px; color:#10b981; cursor:pointer;">Yes</button>
                            <button type="button" class="cnm-choice-chip" data-value="No" style="padding:6px 14px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">No</button>
                        </div>
                    </div>
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Did this stop your study today?</label>
                        <p class="cnm-text-body" style="font-size:11px; color:#94a3b8; margin: 0 0 6px 0;">Helps evaluate study impact severity.</p>
                        <div style="display:flex; gap:8px;" id="bug-stopped-chips">
                            <button type="button" class="cnm-choice-chip" data-value="Yes" style="padding:6px 10px; font-size:12px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">Yes</button>
                            <button type="button" class="cnm-choice-chip active" data-value="A little" style="padding:6px 10px; font-size:12px; background:rgba(251,191,36,0.15); border:1px solid #fbbf24; border-radius:99px; color:#fbbf24; cursor:pointer;">A little</button>
                            <button type="button" class="cnm-choice-chip" data-value="No" style="padding:6px 10px; font-size:12px; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); border-radius:99px; color:#cbd5e1; cursor:pointer;">No</button>
                        </div>
                    </div>
                </div>

                <!-- 6. Tomorrow's Plan / Corrective Action -->
                <div class="cnm-form-group">
                    <label class="cnm-form-label">What will you do differently tomorrow?</label>
                    <p class="cnm-text-body" style="font-size:12px; color:#94a3b8; margin: 0 0 8px 0;">We'll remind you about this before your next study session.</p>
                    <textarea class="cnm-textarea-field" id="bug-action-plan" rows="3" placeholder="e.g. Put phone in another room during the first 90-minute study session.">Put phone in another room during the first 90-minute study block.</textarea>
                </div>

                <div style="margin-top:24px;">
                    <button type="button" class="cnm-btn-primary-action" id="save-bug-btn" style="background:#f87171; color:#ffffff;">
                        ✔ Save Distraction & Plan
                    </button>
                </div>
            </div>
        </div>

        <!-- RIGHT SIDEBAR (30%) -->
        <div class="cnm-sidebar-stack">

            <!-- Behavioural Trends Card (100% REAL CALCULATED DATA) -->
            <div class="cnm-sidebar-card">
                <div class="cnm-card-section-title">BEHAVIOURAL TRENDS</div>
                <div class="cnm-stats-row">
                    <div class="cnm-stat-box" title="Number of distractions you recorded this week.">
                        <div class="cnm-stat-number" style="color:#f87171;"><?php echo $thisWeekCount; ?></div>
                        <div class="cnm-stat-label">Bugs Logged</div>
                        <div style="font-size:10px; color:#64748b; margin-top:2px;">This week</div>
                    </div>
                    <div class="cnm-stat-box" title="The distraction that affected you most this week.">
                        <div class="cnm-stat-number" style="color:#f87171; font-size:13px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;"><?php echo esc_html($topBugThisWeek ?: 'None'); ?></div>
                        <div class="cnm-stat-label">Top Bug</div>
                        <div style="font-size:10px; color:#64748b; margin-top:2px;">Top friction</div>
                    </div>
                    <div class="cnm-stat-box" title="The habit that improved the most compared to last week.">
                        <div class="cnm-stat-number" style="color:#10b981; font-size:12px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;"><?php echo esc_html($mostImproved ?: 'No data'); ?></div>
                        <div class="cnm-stat-label">Most Improved</div>
                        <div style="font-size:10px; color:#64748b; margin-top:2px;">vs Last week</div>
                    </div>
                    <div class="cnm-stat-box" title="How much that distraction reduced compared to last week.">
                        <div class="cnm-stat-number" style="color:#10b981; font-size:13px;"><?php echo esc_html($reductionStr); ?></div>
                        <div class="cnm-stat-label">Reduction</div>
                        <div style="font-size:10px; color:#64748b; margin-top:2px;">Change %</div>
                    </div>
                </div>
            </div>

            <!-- Dynamic Actionable Recommendation Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #f87171; background: rgba(248,113,113,0.03);">
                <div class="cnm-card-section-title" style="color:#f87171;">RECOMMENDED ACTION</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($recommendedAction); ?>"
                </p>
            </div>

            <!-- Dynamic Mentor Coach Note Card -->
            <div class="cnm-sidebar-card" style="border-left: 3px solid #fbbf24; background: rgba(251,191,36,0.03);">
                <div class="cnm-card-section-title" style="color:#fbbf24;">MENTOR COACH NOTE</div>
                <p style="font-size:13px; line-height:1.5; color:#cbd5e1; margin:0;">
                    "<?php echo esc_html($mentorNote); ?>"
                </p>
            </div>
        </div>

        <!-- FULL-WIDTH BOTTOM HISTORY SECTION (Max 6 visible, scrollable, no deletion) -->
        <div class="cnm-bottom-history-section">
            <div class="cnm-workspace-card">
                <div class="cnm-card-section-title">DISTRACTION LOG HISTORY (PERMANENT ARCHIVE)</div>
                <?php if (!empty($history)): ?>
                <div style="max-height: 380px; overflow-y: auto; border-radius: 8px; border: 1px solid rgba(255,255,255,0.05);">
                    <table class="cnm-history-table" style="margin:0;">
                        <thead style="position: sticky; top: 0; background: #0f172a; z-index: 2;">
                            <tr>
                                <th>Date</th>
                                <th>Distraction</th>
                                <th>Severity</th>
                                <th>Recurrence</th>
                                <th>Plan / Patch</th>
                                <th>NEXT STEP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $shortNextStepMap = [
                                'Phone'              => 'Keep phone outside your room',
                                'Social Media'       => 'Turn off all notifications',
                                'Low Energy'         => 'Study difficult topics first',
                                'Procrastination'    => 'Start with a small task',
                                'Bad study plan'     => 'Plan before you begin',
                                'Poor Planning'      => 'Plan before you begin',
                                'Anxiety'            => 'Complete a Reset session',
                                'Exam stress'        => 'Complete a Reset session',
                                'Careless Mistakes'  => 'Slow down and review answers',
                                'Friends'            => 'Study in a quiet place',
                                'Mind Wandering'     => 'Take a short break',
                                'Burnout'            => 'Reduce today\'s study load',
                                'Tired'              => 'Study difficult topics first'
                            ];

                            foreach ($history as $row):
                                $d = $row->data_decoded;
                                $bRaw = $d['behaviors'] ?? 'Phone';
                                $behaviors = is_array($bRaw) ? implode(', ', $bRaw) : (string)$bRaw;
                                $primaryB  = is_array($bRaw) ? ($bRaw[0] ?? 'Phone') : (string)$bRaw;
                                $severity  = $d['severity'] ?? 'Medium';
                                $recurrence= $d['recurrence'] ?? 'First Time';
                                $patch     = $d['action_plan'] ?? 'Keep phone away.';
                                $dateStr   = wp_date('M d, Y', strtotime($row->created_at));

                                // NEXT STEP: Short 5-6 word mentor recommendation (never repeats student's own plan)
                                $nextStep  = $shortNextStepMap[$primaryB] ?? 'Focus on one task at a time';
                                $sevColor  = ($severity === 'Critical' || $severity === 'High') ? '#f87171' : '#fbbf24';
                            ?>
                            <tr>
                                <td style="color:#94a3b8; font-size:12px;"><?php echo esc_html($dateStr); ?></td>
                                <td><strong style="color:#f87171;"><?php echo esc_html($behaviors); ?></strong></td>
                                <td><span style="color:<?php echo $sevColor; ?>; font-weight:700; font-size:12px;"><?php echo esc_html($severity); ?></span></td>
                                <td style="color:#cbd5e1; font-size:12px;"><?php echo esc_html($recurrence); ?></td>
                                <td style="color:#cbd5e1;"><?php echo esc_html($patch); ?></td>
                                <td><span style="color:#10b981; font-weight:600; font-size:12px;"><?php echo esc_html($nextStep); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <p style="color:#64748b; font-size:13px; margin:0;">No distractions logged yet. Keep your focus record clean.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

<!-- AFTER-SAVE ANALYSIS MODAL OVERLAY -->
<div id="bug-after-save-modal" style="display:none; position:fixed; top:0; left:0; right:0; bottom:0; background:rgba(15,23,42,0.85); backdrop-filter:blur(10px); z-index:9999; align-items:center; justify-content:center; padding:20px;">
    <div style="background:#0f172a; border:1px solid rgba(248,113,113,0.4); border-radius:16px; max-width:500px; width:100%; padding:28px; box-shadow:0 20px 50px rgba(0,0,0,0.5); text-align:center;">
        <span style="font-size:42px; display:block; margin-bottom:12px;">🎉</span>
        <h3 style="font-size:20px; font-weight:800; color:#ffffff; margin:0 0 6px 0;">Your study pattern has been updated!</h3>
        <p style="font-size:13px; color:#94a3b8; margin:0 0 20px 0;">Here is your mentor analysis for today's entry:</p>

        <div style="display:flex; flex-direction:column; gap:12px; text-align:left; margin-bottom:24px;">
            <div style="background:rgba(16,185,129,0.08); border:1px solid rgba(16,185,129,0.2); padding:12px 14px; border-radius:10px;">
                <div style="font-size:11px; font-weight:800; color:#10b981; text-transform:uppercase; margin-bottom:4px;">WHAT IMPROVED</div>
                <div style="font-size:13px; color:#cbd5e1;" id="modal-what-improved">You took the first step by finding today's biggest distraction instead of ignoring it.</div>
            </div>
            <div style="background:rgba(251,191,36,0.08); border:1px solid rgba(251,191,36,0.2); padding:12px 14px; border-radius:10px;">
                <div style="font-size:11px; font-weight:800; color:#fbbf24; text-transform:uppercase; margin-bottom:4px;">WHAT STILL NEEDS WORK</div>
                <div style="font-size:13px; color:#cbd5e1;" id="modal-what-needs-work">Protecting your focus during your first 30 minutes of study.</div>
            </div>
        </div>

        <button type="button" id="modal-continue-btn" class="cnm-btn-primary-action" style="background:#f87171; color:#ffffff; width:100%;">
            Continue to Next Recommended Step →
        </button>
    </div>
</div>
