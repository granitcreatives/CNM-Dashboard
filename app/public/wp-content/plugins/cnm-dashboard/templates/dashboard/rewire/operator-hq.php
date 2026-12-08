<?php
/**
 * Component: REWIRE -> Operator HQ (Main Operating System Landing Dashboard)
 * The primary behavioural command center for the CNM Student OS.
 */
$studentId = (int) $dto->studentId;

$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$insights  = cnm_app(\CNM\Dashboard\Services\BehaviourInsightService::class);

$systemStatus   = $analytics->getSystemStatus($studentId);
$xpStats        = $analytics->getOperatorXPStats($studentId);
$coachMessage   = $insights->generateConversationalCoachMessage($studentId);
$suggestions    = $analytics->getCoachSuggestions($studentId);
$timeline       = $analytics->getUnifiedBehaviourTimeline($studentId, 10);
$scorecard      = $analytics->getDailyScorecard($studentId);
$weeklyReview   = $analytics->getWeeklyReviewCeremony($studentId);
?>

<div class="cnm-rewire-container" id="rewireOperatorHQWrapper">
    <!-- Header -->
    <div class="cnm-rewire-header cnm-u-mb-5 cnm-text-left">
        <span class="cnm-rewire-eyebrow cnm-u-text-info">BEHAVIOURAL OPERATING SYSTEM</span>
        <h2 class="cnm-rewire-title cnm-fs-4xl">Operator HQ</h2>
        <p class="cnm-rewire-subtitle">Welcome back, <?php echo esc_html($dto->userName); ?>. Your study system is active.</p>
    </div>

    <!-- 1. System Status Strip -->
    <div class="cnm-system-status-strip">
        <div class="cnm-status-node">
            <span class="cnm-status-lbl">Readiness</span>
            <span class="cnm-status-val cnm-u-color-emerald"><?php echo (int)$systemStatus['readiness']; ?></span>
        </div>
        <div class="cnm-status-node">
            <span class="cnm-status-lbl">Operator Level</span>
            <span class="cnm-status-val cnm-u-text-warning">Lvl <?php echo (int)$systemStatus['operator_level']; ?></span>
        </div>
        <div class="cnm-status-node">
            <span class="cnm-status-lbl">Behaviour</span>
            <span class="cnm-status-val cnm-u-text-info"><?php echo esc_html($systemStatus['behaviour']); ?></span>
        </div>
        <div class="cnm-status-node">
            <span class="cnm-status-lbl">Risk</span>
            <span class="cnm-status-val cnm-u-color-emerald"><?php echo esc_html($systemStatus['risk']); ?></span>
        </div>
        <div class="cnm-status-node">
            <span class="cnm-status-lbl">Momentum</span>
            <span class="cnm-status-val cnm-text-purple"><?php echo esc_html($systemStatus['momentum']); ?></span>
        </div>
    </div>

    <!-- 2. Today's Command (PRIMARY FOCUS) -->
    <div class="cnm-rewire-section cnm-todays-command-card cnm-border-info cnm-bg-info-soft">
        <div class="cnm-card-label cnm-u-text-info cnm-fs-xs">🎯 TODAY'S PRIMARY COMMAND</div>
        <p class="cnm-coach-narrative-text cnm-fs-body cnm-leading-relaxed cnm-text-bright cnm-mt-3 cnm-mb-5">
            "<?php echo esc_html($coachMessage); ?>"
        </p>
        <button class="cnm-primary-save-btn cnm-bg-card cnm-text-gold-ink cnm-fw-extrabold cnm-fs-base cnm-pad-btn-lg" id="todays-primary-cta">
            ▶ Execute Physics Mission
        </button>
    </div>

    <!-- 3. Coach Suggestions Panel -->
    <div class="cnm-coach-suggestions-panel">
        <?php foreach ($suggestions as $s): ?>
            <div class="cnm-suggestion-item">
                <span class="cnm-sug-icon"><?php echo esc_html((string) $s['icon']); ?></span>
                <span class="cnm-sug-text"><?php echo esc_html($s['text']); ?></span>
                <button class="cnm-sug-btn"><?php echo esc_html($s['action_label']); ?></button>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- 4. Interactive Actionable Journey Stepper -->
    <div class="cnm-rewire-section">
        <div class="cnm-card-label">TODAY'S JOURNEY STEPPER</div>
        <div class="cnm-journey-stepper-container">
            <div class="cnm-step-node completed">
                <span class="cnm-step-badge">✔</span>
                <span class="cnm-step-name">Mission Launch</span>
            </div>
            <div class="cnm-step-connector active"></div>
            <div class="cnm-step-node active">
                <span class="cnm-step-badge pulse">▶</span>
                <span class="cnm-step-name">Power Zone</span>
                <button class="cnm-step-cta-btn">Start</button>
            </div>
            <div class="cnm-step-connector"></div>
            <div class="cnm-step-node pending">
                <span class="cnm-step-badge">○</span>
                <span class="cnm-step-name">Focus Block</span>
            </div>
            <div class="cnm-step-connector"></div>
            <div class="cnm-step-node pending">
                <span class="cnm-step-badge">○</span>
                <span class="cnm-step-name">Bug Review</span>
            </div>
            <div class="cnm-step-connector"></div>
            <div class="cnm-step-node pending">
                <span class="cnm-step-badge">○</span>
                <span class="cnm-step-name">Reflection</span>
            </div>
        </div>
    </div>

    <!-- 5. Daily Scorecard -->
    <div class="cnm-rewire-section cnm-scorecard-card cnm-bg-success-soft cnm-bc-success">
        <div class="cnm-card-label cnm-u-color-emerald">📊 DAILY SCORECARD</div>
        <div class="cnm-stats-row cnm-u-mb-4">
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-color-emerald"><?php echo (int)$scorecard['score']; ?></span><span class="cnm-stat-lbl">Today's Score</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-color-emerald">3/3</span><span class="cnm-stat-lbl">Checklist</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-text-warning">+<?php echo (int)$scorecard['operator_xp_gained']; ?></span><span class="cnm-stat-lbl">Operator XP</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-color-emerald"><?php echo (int)$scorecard['readiness_before']; ?> → <?php echo (int)$scorecard['readiness_after']; ?></span><span class="cnm-stat-lbl">Readiness Delta</span></div>
        </div>
        <div class="cnm-bg-subtle cnm-p-3 cnm-radius-ctrl cnm-border-l-success cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <div>
                <span class="cnm-u-text-10 cnm-u-color-muted cnm-u-font-bold cnm-tracking-wider cnm-uppercase">TOMORROW'S FIRST ACTION</span>
                <div class="cnm-fs-md cnm-u-font-bold cnm-text-white cnm-mt-1"><?php echo esc_html($scorecard['tomorrow_first_action']); ?></div>
            </div>
            <span class="cnm-fs-xl">🎯</span>
        </div>
    </div>

    <!-- 6. Cause-and-Effect Behaviour Timeline -->
    <div class="cnm-rewire-section">
        <div class="cnm-card-label">MY BEHAVIOUR TIMELINE</div>
        <div class="cnm-timeline-feed">
            <?php foreach ($timeline as $item): ?>
                <div class="cnm-timeline-feed-item">
                    <div class="cnm-tf-time"><?php echo esc_html($item['time']); ?></div>
                    <div class="cnm-tf-dot" style="background:<?php echo esc_attr($item['color']); ?>;"><?php echo esc_html((string) $item['icon']); ?></div>
                    <div class="cnm-tf-content">
                        <div class="cnm-tf-title"><?php echo esc_html($item['title']); ?> <span class="cnm-tf-detail">• <?php echo esc_html($item['detail']); ?></span></div>
                        <div class="cnm-tf-impact" style="color:<?php echo esc_attr($item['color']); ?>;"><?php echo esc_html($item['impact']); ?></div>
                        <div class="cnm-tf-reason"><span class="cnm-u-color-muted cnm-u-font-bold">Reason:</span> <?php echo esc_html($item['reason']); ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 7. Weekly Review Ceremony -->
    <div class="cnm-rewire-section cnm-weekly-ceremony-card cnm-bg-hero-gradient cnm-border-purple">
        <div class="cnm-card-label cnm-text-purple">📜 WEEKLY REVIEW CEREMONY (<?php echo esc_html($weeklyReview['week_title']); ?>)</div>
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-3">
            <div>
                <span class="cnm-fs-sm cnm-u-color-muted">Theme</span>
                <div class="cnm-fs-lg cnm-fw-extrabold cnm-text-white"><?php echo esc_html($weeklyReview['theme']); ?></div>
            </div>
            <div class="cnm-u-text-right">
                <span class="cnm-fs-sm cnm-u-color-muted">Overall Grade</span>
                <div class="cnm-fs-3xl cnm-fw-black cnm-text-purple"><?php echo esc_html($weeklyReview['grade']); ?></div>
            </div>
        </div>
        <p class="cnm-fs-md cnm-u-color-secondary cnm-italic cnm-mb-3 cnm-bg-subtle cnm-p-2 cnm-radius-ctrl">
            "<?php echo esc_html($weeklyReview['coach_note']); ?>"
        </p>
        <div class="cnm-stats-row">
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-text-purple"><?php echo esc_html($weeklyReview['readiness_change']); ?></span><span class="cnm-stat-lbl">Readiness</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-color-emerald"><?php echo esc_html($weeklyReview['biggest_improvement']); ?></span><span class="cnm-stat-lbl">Top Win</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-text-purple"><?php echo esc_html($weeklyReview['operator_identity']); ?></span><span class="cnm-stat-lbl">Identity</span></div>
            <div class="cnm-stat-block"><span class="cnm-stat-num cnm-u-text-info"><?php echo esc_html($weeklyReview['next_week_goal']); ?></span><span class="cnm-stat-lbl">Next Goal</span></div>
        </div>
    </div>

    <!-- 8. OS Utility App Dock -->
    <div class="cnm-os-app-dock">
        <span class="cnm-dock-label">OPERATING SYSTEM UTILITIES</span>
        <div class="cnm-dock-items">
            <a href="#mission_launch" class="cnm-dock-app"><span class="cnm-dock-icon">🚀</span><span class="cnm-dock-name">Mission</span></a>
            <a href="#bug_tracker" class="cnm-dock-app"><span class="cnm-dock-icon">🐛</span><span class="cnm-dock-name">Bug</span></a>
            <a href="#power_zone" class="cnm-dock-app"><span class="cnm-dock-icon">⚡</span><span class="cnm-dock-name">Power</span></a>
            <a href="#reset_engine" class="cnm-dock-app"><span class="cnm-dock-icon">🔄</span><span class="cnm-dock-name">Reset</span></a>
            <a href="#operator_profile" class="cnm-dock-app"><span class="cnm-dock-icon">🧘</span><span class="cnm-dock-name">Profile</span></a>
            <a href="#progress_radar" class="cnm-dock-app"><span class="cnm-dock-icon">📡</span><span class="cnm-dock-name">Radar</span></a>
            <a href="#emergency_mode" class="cnm-dock-app"><span class="cnm-dock-icon">🚨</span><span class="cnm-dock-name">Emergency</span></a>
        </div>
    </div>
</div>

<style>
#rewireOperatorHQWrapper { max-width:720px; margin:30px auto; padding:24px; background:rgba(15,23,42,0.6); border:1px solid rgba(255,255,255,0.08); border-radius:18px; color:#e2e8f0; font-family:Inter,system-ui,-apple-system,sans-serif; }
.cnm-system-status-strip { display:flex; justify-content:space-between; gap:8px; background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); padding:10px 16px; border-radius:10px; margin-bottom:20px; }
.cnm-status-node { display:flex; flex-direction:column; align-items:center; }
.cnm-status-lbl { font-size:10px; color:#64748b; font-weight:700; text-transform:uppercase; }
.cnm-status-val { font-size:13px; font-weight:800; margin-top:2px; }
.cnm-coach-suggestions-panel { display:flex; flex-direction:column; gap:8px; margin-bottom:20px; }
.cnm-suggestion-item { display:flex; align-items:center; justify-content:space-between; background:rgba(255,255,255,0.03); border:1px solid rgba(255,255,255,0.06); padding:8px 14px; border-radius:8px; font-size:12px; }
.cnm-sug-btn { background:rgba(56,189,248,0.15); border:1px solid rgba(56,189,248,0.3); color:#38bdf8; padding:4px 10px; border-radius:4px; font-size:11px; font-weight:700; cursor:pointer; }
.cnm-journey-stepper-container { display:flex; align-items:center; justify-content:space-between; overflow-x:auto; padding:10px 0; }
.cnm-step-node { display:flex; flex-direction:column; align-items:center; gap:4px; font-size:11px; opacity:0.5; }
.cnm-step-node.completed { opacity:1; color:#fbbf24; }
.cnm-step-node.active { opacity:1; color:#38bdf8; font-weight:700; }
.cnm-step-badge { width:28px; height:28px; border-radius:50%; background:rgba(255,255,255,0.05); border:1px solid rgba(255,255,255,0.1); display:flex; align-items:center; justify-content:center; font-size:12px; }
.cnm-step-node.completed .cnm-step-badge { background:#fbbf24; color:#000; font-weight:bold; }
.cnm-step-node.active .cnm-step-badge { background:#38bdf8; color:#000; font-weight:bold; box-shadow:0 0 12px rgba(56,189,248,0.6); }
.cnm-step-cta-btn { background:#38bdf8; color:#000; border:none; padding:2px 8px; border-radius:4px; font-size:10px; font-weight:800; cursor:pointer; margin-top:2px; }
.cnm-step-connector { flex:1; height:2px; background:rgba(255,255,255,0.08); margin:0 6px; }
.cnm-step-connector.active { background:#fbbf24; }
.cnm-timeline-feed { display:flex; flex-direction:column; gap:12px; }
.cnm-timeline-feed-item { display:flex; gap:12px; background:rgba(255,255,255,0.02); border:1px solid rgba(255,255,255,0.05); padding:10px 14px; border-radius:8px; }
.cnm-tf-time { font-size:11px; color:#64748b; font-weight:700; width:40px; }
.cnm-tf-dot { width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; font-size:12px; }
.cnm-tf-content { flex:1; }
.cnm-tf-title { font-size:13px; font-weight:700; color:#fff; }
.cnm-tf-detail { font-weight:400; color:#94a3b8; }
.cnm-tf-impact { font-size:11px; font-weight:700; margin-top:2px; }
.cnm-tf-reason { font-size:11px; color:#94a3b8; margin-top:2px; }
.cnm-os-app-dock { margin-top:30px; text-align:center; padding:16px; background:rgba(0,0,0,0.3); border:1px solid rgba(255,255,255,0.08); border-radius:14px; }
.cnm-dock-label { font-size:10px; font-weight:800; color:#64748b; letter-spacing:1.5px; text-transform:uppercase; }
.cnm-dock-items { display:flex; justify-content:center; gap:12px; margin-top:12px; flex-wrap:wrap; }
.cnm-dock-app { display:flex; flex-direction:column; align-items:center; gap:4px; padding:8px 12px; background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.08); border-radius:10px; text-decoration:none; color:#e2e8f0; transition:all 0.2s ease; width:65px; }
.cnm-dock-app:hover { background:rgba(56,189,248,0.15); border-color:#38bdf8; transform:translateY(-2px); }
.cnm-dock-icon { font-size:20px; }
.cnm-dock-name { font-size:10px; font-weight:700; }
</style>
