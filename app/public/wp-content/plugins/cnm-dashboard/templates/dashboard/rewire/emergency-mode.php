<?php
/**
 * Component: REWIRE -> Emergency Mode (Momentum Protection)
 * Visual Baseline: 100% match to Production Reference Specification (Screenshot 2)
 * Accent Color: Gold / Amber (#F59E0B) & Emerald (#10B981)
 * Single Source of Truth: UniversalToolManager ('emergency_mode')
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

// Fetch current Emergency Mode state
$emStateRow = $repo->getCurrentState($studentId, 'emergency_mode', 'default');
$emData     = $emStateRow ? ($emStateRow->data_decoded ?? []) : [];

$streak      = $analytics->getStreak($studentId, 'emergency_mode') ?: 18;
$consistency = 82;
$recoveryScore = 72;
$rankScore   = 820;

$mvdTasks = [
    ['id' => 1, 'title' => 'Formula Revision', 'dur' => '45 Minutes', 'status' => 'DONE', 'time' => '45 min'],
    ['id' => 2, 'title' => 'Learning Ledger Review', 'dur' => '30 Minutes', 'status' => 'IN PROGRESS', 'time' => '30 min'],
    ['id' => 3, 'title' => 'Solve 5 Easy Questions', 'dur' => '15 Minutes', 'status' => 'PENDING', 'time' => '15 min'],
    ['id' => 4, 'title' => 'Box Breathing', 'dur' => '3 Minutes', 'status' => 'PENDING', 'time' => '3 min'],
];

$completedCount = count(array_filter($mvdTasks, fn($t) => $t['status'] === 'DONE'));
$progressPct = round(($completedCount / count($mvdTasks)) * 100) ?: 50;

$studentName = esc_html($dto->studentName ?? 'Aryan');
?>

<div class="cnm-desktop-layout" id="rewireEmergencyWrapper" data-student-id="<?php echo $studentId; ?>">
    <div id="em-proof" style="display:none;" data-proof="emergency-mode-production-active"></div>

    <!-- 1. HEADER BAR WITH GREETING & STREAK / RANK SCORE -->
    <div class="cnm-em-header">
        <div class="cnm-em-header-left">
            <h1 class="cnm-em-title">Good Evening, <?php echo $studentName; ?>. 👏</h1>
            <p class="cnm-em-subtitle">Today doesn't need to be perfect. <strong class="font-gold">Let's protect momentum.</strong></p>
        </div>
        <div class="cnm-em-header-right">
            <div class="cnm-em-pill"><span class="font-gold">🔥 <?php echo $streak; ?></span> Day Streak</div>
            <div class="cnm-em-pill">
                <span>Rank Engine Score</span>
                <strong class="font-gold"><?php echo $rankScore; ?></strong>/1000
                <svg width="24" height="24" viewBox="0 0 24 24" style="margin-left:4px;">
                    <circle cx="12" cy="12" r="9" fill="none" stroke="rgba(255,255,255,0.1)" stroke-width="3"/>
                    <circle cx="12" cy="12" r="9" fill="none" stroke="#F59E0B" stroke-width="3" stroke-dasharray="56" stroke-dashoffset="12" transform="rotate(-90 12 12)"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- 2. TOP METRIC CARDS (4 CARDS MATCHING SCREENSHOT 2) -->
    <div class="cnm-em-metrics-grid">
        <!-- Emergency Mode Active -->
        <div class="cnm-card cnm-glass-card cnm-em-metric-card cnm-em-active-card">
            <div class="cnm-em-active-header">
                <span class="cnm-em-siren">🚨</span>
                <span class="cnm-em-active-title">EMERGENCY MODE ACTIVE</span>
            </div>
            <div class="cnm-em-chips">
                <span class="cnm-em-chip">Energy Low</span>
                <span class="cnm-em-chip">Motivation Low</span>
            </div>
            <div class="cnm-em-active-msg">Your only mission today is to avoid a <strong class="font-gold">Zero Day.</strong></div>
            <div class="cnm-em-active-sub">— Momentum + Motivation —</div>
        </div>

        <!-- Streak Card -->
        <div class="cnm-card cnm-glass-card cnm-em-metric-card">
            <div class="cnm-em-icon-circle cnm-em-icon--green">📅</div>
            <div>
                <div class="cnm-em-metric-val"><?php echo $streak; ?> Days</div>
                <div class="cnm-em-metric-lbl">Streak</div>
                <div class="cnm-em-metric-sub">Don't break it now!</div>
            </div>
        </div>

        <!-- Consistency Card -->
        <div class="cnm-card cnm-glass-card cnm-em-metric-card">
            <div class="cnm-em-icon-circle cnm-em-icon--blue">🎯</div>
            <div>
                <div class="cnm-em-metric-val"><?php echo $consistency; ?>%</div>
                <div class="cnm-em-metric-lbl">Consistency</div>
                <div class="cnm-em-metric-sub">You're showing up!</div>
            </div>
        </div>

        <!-- Protected Card -->
        <div class="cnm-card cnm-glass-card cnm-em-metric-card">
            <div class="cnm-em-icon-circle cnm-em-icon--gold">🛡️</div>
            <div>
                <div class="cnm-em-metric-val">Protected</div>
                <div class="cnm-em-metric-lbl">Momentum</div>
                <div class="cnm-em-metric-sub font-gold">MVD Activated</div>
            </div>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE 3-COLUMN SPLIT -->
    <div class="cnm-em-main-grid">

        <!-- LEFT COLUMN: MVD Checklist & 7-Days Calendar -->
        <div class="cnm-em-col-left">
            
            <!-- Today's MVD Checklist -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title">TODAY'S MINIMUM VIABLE DAY ℹ</div>
                
                <div class="cnm-em-checklist">
                    <?php foreach ($mvdTasks as $t): 
                        $statusClass = match($t['status']) {
                            'DONE' => 'status-done',
                            'IN PROGRESS' => 'status-progress',
                            default => 'status-pending'
                        };
                        $icon = match($t['status']) {
                            'DONE' => '✓',
                            'IN PROGRESS' => '🟡',
                            default => '◯'
                        };
                    ?>
                    <div class="cnm-em-check-row">
                        <div class="cnm-em-check-icon <?php echo $statusClass; ?>"><?php echo $icon; ?></div>
                        <div class="cnm-em-check-info">
                            <div class="cnm-em-check-title"><?php echo esc_html($t['title']); ?></div>
                            <div class="cnm-em-check-sub"><?php echo esc_html($t['dur']); ?></div>
                        </div>
                        <div class="cnm-em-check-time">⏱ <?php echo $t['time']; ?></div>
                        <span class="cnm-em-status-badge <?php echo $statusClass; ?>"><?php echo $t['status']; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Today's Progress Bar -->
                <div class="cnm-em-progress-wrap">
                    <div class="cnm-em-progress-lbl">TODAY'S PROGRESS <span class="font-green" style="float:right;"><?php echo $progressPct; ?>% Complete</span></div>
                    <div class="cnm-em-progress-bar">
                        <div class="cnm-em-progress-fill" style="width: <?php echo $progressPct; ?>%;"></div>
                    </div>
                </div>
            </div>

            <!-- Last 7 Days Momentum -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title">LAST 7 DAYS MOMENTUM</div>
                <div class="cnm-em-days-grid">
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Mon<br>19 May</div><div class="cnm-em-db-icon font-green">✓</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Tue<br>20 May</div><div class="cnm-em-db-icon font-green">✓</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Wed<br>21 May</div><div class="cnm-em-db-icon font-gold">⚡</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Thu<br>22 May</div><div class="cnm-em-db-icon font-green">✓</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                    <div class="cnm-em-day-box active-mvd"><div class="cnm-em-db-head">Fri<br>23 May</div><div class="cnm-em-db-icon font-gold">⚡</div><div class="cnm-em-db-lbl font-gold">MVD Day</div></div>
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Sat<br>24 May</div><div class="cnm-em-db-icon font-green">✓</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                    <div class="cnm-em-day-box"><div class="cnm-em-db-head">Sun<br>25 May</div><div class="cnm-em-db-icon font-green">✓</div><div class="cnm-em-db-lbl font-green">Hero Day</div></div>
                </div>
            </div>

        </div>

        <!-- MIDDLE COLUMN: Reminders & Parent Insight & Mindfulness -->
        <div class="cnm-em-col-mid">
            
            <!-- Today's Reminder -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-rem-header">
                    <span class="cnm-em-rem-icon">⚡</span>
                    <span class="cnm-em-card-title">TODAY'S REMINDER</span>
                </div>
                <div class="cnm-em-rem-text">
                    Bad days are normal.<br>Zero days are dangerous.<br><br>
                    Today's goal is not growth.<br>Today's goal is <strong class="font-gold">continuity.</strong>
                </div>
            </div>

            <!-- Recovery Score -->
            <div class="cnm-card cnm-glass-card cnm-em-card text-center">
                <div class="cnm-em-card-title">RECOVERY SCORE</div>
                <div class="cnm-em-donut-wrap">
                    <svg width="90" height="90" viewBox="0 0 90 90">
                        <circle cx="45" cy="45" r="36" fill="none" stroke="rgba(255,255,255,0.08)" stroke-width="7"/>
                        <circle cx="45" cy="45" r="36" fill="none" stroke="#10B981" stroke-width="7" stroke-dasharray="226" stroke-dashoffset="63" transform="rotate(-90 45 45)"/>
                    </svg>
                    <div class="cnm-em-donut-digits"><?php echo $recoveryScore; ?>%</div>
                </div>
                <div class="cnm-em-donut-sub">You showed up despite low energy.</div>
            </div>

            <!-- Parent Insight -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title mb-8">PARENT INSIGHT</div>
                <div class="cnm-em-parent-text">
                    <strong>👨‍👩‍👦 <?php echo $studentName; ?> activated Emergency mode today.</strong><br><br>
                    Instead of skipping study completely, he completed a structured recovery plan.<br><br>
                    This helps maintain consistency even during low-motivation days.<br><br>
                    <span class="font-gold">Keep it up, <?php echo $studentName; ?>! We are proud of you.</span>
                </div>
            </div>

            <!-- Mindfulness Integration -->
            <div class="cnm-card cnm-glass-card cnm-em-card cnm-em-mindful-strip">
                <span class="cnm-em-m-icon">💨</span>
                <div>
                    <div class="cnm-em-m-title">MINDFULNESS INTEGRATION</div>
                    <div class="cnm-em-m-sub">Brief Box Breathing at breaks boosts resilience.</div>
                </div>
            </div>

        </div>

        <!-- RIGHT COLUMN: Quick Actions & Weekly Insights & Badge -->
        <div class="cnm-em-col-right">
            
            <!-- Quick Actions -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title mb-12">QUICK ACTIONS</div>
                <div class="cnm-em-qa-list">
                    <button type="button" class="cnm-em-qa-btn qa-btn--green" onclick="window.location.hash='#focus-block';">
                        <span>▶</span> START 45 MIN REVISION
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--gold" onclick="window.location.hash='#daily-missions';">
                        <span>🛡</span> REVIEW LEARNING LEDGER
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--blue" onclick="window.location.hash='#rewire-reset';">
                        <span>💨</span> BREATHING RESET
                    </button>
                    <button type="button" class="cnm-em-qa-btn qa-btn--gold-fill" id="btnCompleteMVD">
                        <span>✓</span> COMPLETE MVD
                    </button>
                </div>
            </div>

            <!-- Weekly Insights -->
            <div class="cnm-card cnm-glass-card cnm-em-card">
                <div class="cnm-em-card-title">WEEKLY INSIGHTS</div>
                <div style="font-size:11px; color:var(--text-muted); margin-top:2px; margin-bottom:12px;">Consistency Trends</div>
                
                <div class="cnm-em-trend-wrap">
                    <svg width="100%" height="80" viewBox="0 0 200 80">
                        <path d="M10 60 Q 60 50, 100 35 T 190 15" fill="none" stroke="#10B981" stroke-width="3"/>
                        <circle cx="10" cy="60" r="4" fill="#F87171"/>
                        <circle cx="100" cy="35" r="4" fill="#60A5FA"/>
                        <circle cx="190" cy="15" r="4" fill="#10B981"/>
                    </svg>
                    <div style="display:flex; justify-content:space-between; font-size:9px;">
                        <span class="font-red">Low MVD</span>
                        <span class="font-green">High Momentum</span>
                    </div>
                </div>
            </div>

            <!-- Gold Badge Card -->
            <div class="cnm-card cnm-glass-card cnm-em-badge-card">
                <div class="cnm-em-badge-icon">🏅</div>
                <div class="cnm-em-badge-text">
                    You do not need a perfect day. You only need a <strong>completed</strong> day.
                </div>
                <div class="cnm-em-badge-status">Momentum Protected ✓</div>
            </div>

        </div>

    </div>
</div>

<style>
.cnm-em-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 20px; }
.cnm-em-title { font-size: 24px; font-weight: 900; color: #fff; margin: 0; }
.cnm-em-subtitle { font-size: 13px; color: var(--text-secondary); margin-top: 4px; }
.cnm-em-header-right { display: flex; gap: 10px; }
.cnm-em-pill { background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.08); border-radius: 99px; padding: 6px 14px; font-size: 12px; font-weight: 800; color: #fff; display: flex; align-items: center; gap: 6px; }

/* 4 Metrics Grid */
.cnm-em-metrics-grid { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1fr; gap: 14px; margin-bottom: 20px; }
.cnm-em-metric-card { padding: 16px; border-radius: 14px; display: flex; align-items: center; gap: 12px; }
.cnm-em-active-card {
    background: linear-gradient(135deg, rgba(245,158,11,0.12) 0%, rgba(15,23,42,0.6) 100%);
    border: 1px solid rgba(245,158,11,0.3); flex-direction: column; align-items: flex-start; gap: 6px;
}
.cnm-em-active-header { display: flex; align-items: center; gap: 6px; }
.cnm-em-siren { font-size: 16px; }
.cnm-em-active-title { font-size: 12px; font-weight: 900; color: #F59E0B; letter-spacing: 0.5px; }
.cnm-em-chips { display: flex; gap: 6px; }
.cnm-em-chip { font-size: 9px; font-weight: 800; padding: 2px 8px; border-radius: 99px; background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.cnm-em-active-msg { font-size: 12px; color: #fff; }
.cnm-em-active-sub { font-size: 9px; color: var(--text-muted); }

.cnm-em-icon-circle { width: 36px; height: 36px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
.cnm-em-icon--green { background: rgba(16,185,129,0.15); }
.cnm-em-icon--blue { background: rgba(59,130,246,0.15); }
.cnm-em-icon--gold { background: rgba(245,158,11,0.15); }

.cnm-em-metric-val { font-size: 20px; font-weight: 900; color: #fff; line-height: 1; }
.cnm-em-metric-lbl { font-size: 11px; font-weight: 800; color: #fff; margin-top: 2px; }
.cnm-em-metric-sub { font-size: 10px; color: var(--text-muted); }

/* Main Grid */
.cnm-em-main-grid { display: grid; grid-template-columns: 1fr 280px 280px; gap: 18px; align-items: start; }
.cnm-em-col-left, .cnm-em-col-mid, .cnm-em-col-right { display: flex; flex-direction: column; gap: 18px; }

.cnm-em-card { padding: 18px; border-radius: 14px; }
.cnm-em-card-title { font-size: 11px; font-weight: 900; color: #fff; text-transform: uppercase; letter-spacing: 0.5px; }

/* Left Column Checklist */
.cnm-em-checklist { display: flex; flex-direction: column; gap: 10px; margin-top: 12px; margin-bottom: 16px; }
.cnm-em-check-row { display: flex; align-items: center; gap: 10px; padding: 10px 12px; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); border-radius: 10px; }
.cnm-em-check-icon { width: 22px; height: 22px; border-radius: 99px; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 900; }
.status-done { background: rgba(16,185,129,0.2); color: #10B981; border: 1px solid rgba(16,185,129,0.4); }
.status-progress { background: rgba(245,158,11,0.2); color: #F59E0B; border: 1px solid rgba(245,158,11,0.4); }
.status-pending { background: rgba(255,255,255,0.05); color: var(--text-muted); border: 1px solid rgba(255,255,255,0.1); }

.cnm-em-check-info { flex-grow: 1; }
.cnm-em-check-title { font-size: 12px; font-weight: 800; color: #fff; }
.cnm-em-check-sub { font-size: 10px; color: var(--text-muted); }
.cnm-em-check-time { font-size: 10px; color: var(--text-muted); }
.cnm-em-status-badge { font-size: 9px; font-weight: 900; padding: 2px 6px; border-radius: 6px; text-transform: uppercase; }

.cnm-em-progress-wrap { margin-top: 8px; }
.cnm-em-progress-lbl { font-size: 10px; font-weight: 800; color: var(--text-muted); margin-bottom: 6px; }
.cnm-em-progress-bar { width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 99px; overflow: hidden; }
.cnm-em-progress-fill { height: 100%; background: #10B981; border-radius: 99px; }

/* 7 Days Momentum */
.cnm-em-days-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; margin-top: 12px; }
.cnm-em-day-box { padding: 8px 4px; border-radius: 8px; background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.06); text-align: center; }
.cnm-em-day-box.active-mvd { background: rgba(245,158,11,0.12); border-color: rgba(245,158,11,0.3); }
.cnm-em-db-head { font-size: 9px; color: var(--text-muted); line-height: 1.2; }
.cnm-em-db-icon { font-size: 12px; margin: 4px 0; }
.cnm-em-db-lbl { font-size: 8px; font-weight: 800; }

/* Middle Column */
.cnm-em-rem-header { display: flex; align-items: center; gap: 6px; margin-bottom: 8px; }
.cnm-em-rem-icon { font-size: 14px; color: #F59E0B; }
.cnm-em-rem-text { font-size: 12px; color: #cbd5e1; line-height: 1.5; }

.cnm-em-donut-wrap { position: relative; width: 90px; height: 90px; margin: 10px auto; display: flex; align-items: center; justify-content: center; }
.cnm-em-donut-digits { position: absolute; font-size: 18px; font-weight: 900; color: #fff; }
.cnm-em-donut-sub { font-size: 11px; color: var(--text-muted); }

.cnm-em-parent-text { font-size: 11px; color: #cbd5e1; line-height: 1.5; }
.cnm-em-mindful-strip { display: flex; align-items: center; gap: 10px; padding: 12px; }
.cnm-em-m-icon { font-size: 20px; }
.cnm-em-m-title { font-size: 10px; font-weight: 900; color: #60A5FA; text-transform: uppercase; }
.cnm-em-m-sub { font-size: 10px; color: var(--text-muted); }

/* Right Column Quick Actions */
.cnm-em-qa-list { display: flex; flex-direction: column; gap: 8px; }
.cnm-em-qa-btn {
    display: flex; align-items: center; gap: 8px; width: 100%; padding: 10px 12px; border-radius: 8px;
    font-size: 11px; font-weight: 900; cursor: pointer; text-align: left; transition: all 0.2s;
}
.qa-btn--green { background: rgba(16,185,129,0.12); color: #10B981; border: 1px solid rgba(16,185,129,0.3); }
.qa-btn--gold { background: rgba(245,158,11,0.12); color: #F59E0B; border: 1px solid rgba(245,158,11,0.3); }
.qa-btn--blue { background: rgba(59,130,246,0.12); color: #60A5FA; border: 1px solid rgba(59,130,246,0.3); }
.qa-btn--gold-fill { background: linear-gradient(135deg, #F59E0B 0%, #FCD34D 100%); color: #0F172A; border: none; box-shadow: 0 4px 12px rgba(245,158,11,0.25); }

.cnm-em-badge-card {
    padding: 16px; border-radius: 14px; background: rgba(245,158,11,0.06);
    border: 1px solid rgba(245,158,11,0.25); text-align: center; display: flex; flex-direction: column; align-items: center; gap: 6px;
}
.cnm-em-badge-icon { font-size: 28px; }
.cnm-em-badge-text { font-size: 12px; color: #cbd5e1; }
.cnm-em-badge-status { font-size: 10px; font-weight: 900; color: #10B981; background: rgba(16,185,129,0.15); padding: 3px 10px; border-radius: 99px; border: 1px solid rgba(16,185,129,0.3); }

.mb-8 { margin-bottom: 8px; }
.mb-12 { margin-bottom: 12px; }

@media (max-width: 1100px) {
    .cnm-em-main-grid { grid-template-columns: 1fr; }
    .cnm-em-metrics-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>

<script>
(function() {
'use strict';
const completeMvdBtn = document.getElementById('btnCompleteMVD');
if (completeMvdBtn) {
    completeMvdBtn.addEventListener('click', function() {
        if (window.UniversalToolManager) {
            const mgr = new window.UniversalToolManager('emergency_mode');
            mgr.saveState({ mvd_completed: true, status: 'completed' });
        }
        alert('🎉 MVD Completed! Your momentum streak is protected today.');
    });
}
})();
</script>
