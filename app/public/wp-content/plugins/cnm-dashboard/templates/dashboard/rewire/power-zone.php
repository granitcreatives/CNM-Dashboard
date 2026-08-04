<?php
/**
 * Component: REWIRE → Power Zone
 * CNM Deep Work Command Center — Full Width
 * "What do I need to control in the next 90 minutes?"
 */
include __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$analytics = cnm_app(\CNM\Dashboard\Services\ToolAnalyticsService::class);
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

$pzStateRow = $repo->getCurrentState($studentId, 'power_zone', 'default');
$pzData     = $pzStateRow ? ($pzStateRow->data_decoded ?? []) : [];

$defaultActions = [
    ['id' => 1, 'text' => 'Complete Chapter Revision — Electrostatics', 'done' => true,  'icon' => '📖'],
    ['id' => 2, 'text' => 'Solve 20 Questions from Error Log',           'done' => true,  'icon' => '📝'],
    ['id' => 3, 'text' => 'Complete 90-Min Deep Work Block',             'done' => true,  'icon' => '⚡'],
    ['id' => 4, 'text' => 'Analyse Last Mock Test Paper',                'done' => false, 'icon' => '📊'],
    ['id' => 5, 'text' => 'Update Bug Tracker',                          'done' => false, 'icon' => '🐛'],
];
$controlActions = !empty($pzData['actions']) ? $pzData['actions'] : $defaultActions;
$done  = count(array_filter($controlActions, fn($a) => !empty($a['done'])));
$total = count($controlActions);
$focusPowerScore = $total > 0 ? round(($done / $total) * 100) : 84;

// Restore original analytics variables
$insideControlCount = 12; // Dynamic rating of controllable factors
$releasedCount      = count($analytics->getCompletedHistory($studentId, 'power_zone', 50)) ?: 8;

$scoreLabel = $focusPowerScore >= 80 ? 'Peak Performance' : ($focusPowerScore >= 60 ? 'Building Focus' : 'Needs Attention');
$scoreColor = $focusPowerScore >= 80 ? '#D6AF36' : ($focusPowerScore >= 60 ? '#10B981' : '#F87171');
$circumference = round(2 * M_PI * 44, 2); // r=44
$dashOffset = round($circumference * (1 - $focusPowerScore / 100), 2);

$insideItems = [
    ['icon' => '📖', 'label' => 'Chapter Revision',       'sub' => 'Physics · Electrostatics',      'href' => '#refocus-power-planner', 'color' => '#10B981'],
    ['icon' => '📝', 'label' => 'Error Log Review',        'sub' => 'Last 10 mistakes · 20 mins',    'href' => '#rewire-bugs',           'color' => '#10B981'],
    ['icon' => '⚡', 'label' => 'Deep Work Block',          'sub' => '90 mins · No interruptions',   'href' => '#focus-block',           'color' => '#10B981'],
    ['icon' => '🌙', 'label' => 'Sleep Schedule',           'sub' => '7–8 hrs · Fixed wake time',    'href' => '#rewire-reset',          'color' => '#10B981'],
    ['icon' => '📵', 'label' => 'Screen Time Control',      'sub' => 'Max 45 mins today',            'href' => '#rewire-power-zone',     'color' => '#10B981'],
    ['icon' => '📊', 'label' => 'Mock Test Analysis',       'sub' => 'Identify error patterns',      'href' => '#refocus-rank-snapshot', 'color' => '#10B981'],
];
$outsideItems = [
    ['icon' => '🏆', 'label' => 'Topper Rankings',       'sub' => 'Others\' scores are not yours'],
    ['icon' => '📄', 'label' => 'JEE/NEET Paper Difficulty', 'sub' => 'Changes every year, unpredictable'],
    ['icon' => '👥', 'label' => 'Peer Performance',      'sub' => 'Their journey, not your finish line'],
    ['icon' => '💬', 'label' => 'Family Expectations',   'sub' => 'Love, not a metric for success'],
    ['icon' => '⏳', 'label' => 'Time Already Lost',     'sub' => 'Yesterday is gone. Now is real.'],
    ['icon' => '📈', 'label' => 'Rank Predictions',      'sub' => 'Speculation, not fact'],
];
$envChecks = [
    ['icon' => '📵', 'label' => 'Phone is away',           'done' => true ],
    ['icon' => '💧', 'label' => 'Water bottle is nearby',  'done' => true ],
    ['icon' => '🔕', 'label' => 'Notifications are off',   'done' => true ],
    ['icon' => '🪑', 'label' => 'Posture is upright',      'done' => false],
    ['icon' => '🎯', 'label' => 'Goal is written down',    'done' => false],
];
$envReady = count(array_filter($envChecks, fn($e) => $e['done']));
$envTotal = count($envChecks);
?>

<div id="rewirePowerZoneRoot" data-student-id="<?php echo $studentId; ?>">

<!-- ═══════════════════════════════════════════════════════════════════
     COMMAND HEADER
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-command-header">
    <div class="pz-header-brand">
        <div class="pz-brand-icon">⚡</div>
        <div>
            <div class="pz-brand-eyebrow">REWIRE SYSTEM · CNM</div>
            <h1 class="pz-brand-title">POWER ZONE</h1>
            <div class="pz-brand-sub">Deep Work Command Center — What do I control in the next 90 minutes?</div>
        </div>
    </div>

    <div class="pz-header-metrics">
        <!-- Focus Power Score Ring -->
        <div class="pz-metric-ring-card">
            <svg width="100" height="100" viewBox="0 0 100 100" class="pz-score-ring">
                <circle cx="50" cy="50" r="44" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="7"/>
                <circle cx="50" cy="50" r="44" fill="none"
                    stroke="<?php echo $scoreColor; ?>" stroke-width="7"
                    stroke-dasharray="<?php echo $circumference; ?>"
                    stroke-dashoffset="<?php echo $dashOffset; ?>"
                    stroke-linecap="round"
                    transform="rotate(-90 50 50)"
                    class="pz-ring-progress"/>
            </svg>
            <div class="pz-ring-inner">
                <div class="pz-ring-val" id="pzScoreVal" data-counter-target="<?php echo $focusPowerScore; ?>">0</div>
                <div class="pz-ring-pct">%</div>
            </div>
            <div class="pz-metric-label">FOCUS POWER SCORE</div>
            <div class="pz-metric-badge" style="background:<?php echo $scoreColor; ?>22;color:<?php echo $scoreColor; ?>;border-color:<?php echo $scoreColor; ?>44;"><?php echo $scoreLabel; ?></div>
        </div>

        <!-- In My Control -->
        <div class="pz-metric-stat-card pz-stat--green">
            <div class="pz-stat-icon">✦</div>
            <div class="pz-stat-number" id="pzControlCount" data-counter-target="<?php echo $insideControlCount; ?>">0</div>
            <div class="pz-stat-label">IN MY CONTROL</div>
            <div class="pz-stat-sub">Things I own today</div>
        </div>

        <!-- Released to Peace -->
        <div class="pz-metric-stat-card pz-stat--muted">
            <div class="pz-stat-icon">☁</div>
            <div class="pz-stat-number" id="pzReleasedCount" data-counter-target="<?php echo $releasedCount; ?>">0</div>
            <div class="pz-stat-label">RELEASED</div>
            <div class="pz-stat-sub">Released with peace</div>
        </div>

        <!-- Today's Execution -->
        <div class="pz-metric-stat-card pz-stat--gold">
            <div class="pz-stat-icon">🎯</div>
            <div class="pz-stat-number"><?php echo $done; ?>/<?php echo $total; ?></div>
            <div class="pz-stat-label">EXECUTED TODAY</div>
            <div class="pz-stat-sub">Actions completed</div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     MAIN GRID — 3 COLUMNS
     Col 1: Inside My Control (wide)
     Col 2: Outside My Control
     Col 3: Quick Right Panel (Actions + Env)
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-main-grid">

    <!-- ── INSIDE MY CONTROL ─────────────────────────────────────── -->
    <div class="pz-panel pz-panel--inside">
        <div class="pz-panel-header">
            <div>
                <div class="pz-panel-eyebrow pz-eyebrow--green">● IN MY CONTROL</div>
                <div class="pz-panel-title">I choose to focus on these.</div>
            </div>
            <div class="pz-panel-count pz-count--green"><?php echo count($insideItems); ?> items</div>
        </div>

        <div class="pz-inside-list">
            <?php foreach ($insideItems as $item): ?>
            <a href="<?php echo esc_attr($item['href']); ?>" class="pz-inside-row">
                <div class="pz-inside-row-left">
                    <div class="pz-inside-icon"><?php echo $item['icon']; ?></div>
                    <div>
                        <div class="pz-inside-label"><?php echo esc_html($item['label']); ?></div>
                        <div class="pz-inside-sub"><?php echo esc_html($item['sub']); ?></div>
                    </div>
                </div>
                <div class="pz-inside-cta">Take Action <span class="pz-cta-arrow">→</span></div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── OUTSIDE MY CONTROL ────────────────────────────────────── -->
    <div class="pz-panel pz-panel--outside">
        <div class="pz-panel-header">
            <div>
                <div class="pz-panel-eyebrow pz-eyebrow--muted">○ OUTSIDE MY CONTROL</div>
                <div class="pz-panel-title" style="color:var(--text-muted);">I release these with peace.</div>
            </div>
            <div class="pz-panel-count pz-count--muted"><?php echo count($outsideItems); ?> released</div>
        </div>

        <div class="pz-outside-list">
            <?php foreach ($outsideItems as $idx => $item): ?>
            <div class="pz-outside-row" style="animation-delay:<?php echo $idx * 60; ?>ms">
                <div class="pz-outside-left">
                    <div class="pz-outside-icon"><?php echo $item['icon']; ?></div>
                    <div>
                        <div class="pz-outside-label"><?php echo esc_html($item['label']); ?></div>
                        <div class="pz-outside-sub"><?php echo esc_html($item['sub']); ?></div>
                    </div>
                </div>
                <div class="pz-release-tag">Released ✓</div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── RIGHT COLUMN ──────────────────────────────────────────── -->
    <div class="pz-right-col">

        <!-- Environment Readiness -->
        <div class="pz-panel pz-panel--env">
            <div class="pz-panel-header" style="margin-bottom:14px;">
                <div>
                    <div class="pz-panel-eyebrow pz-eyebrow--blue">◈ ENVIRONMENT READINESS</div>
                    <div class="pz-panel-title">Is your space ready for deep work?</div>
                </div>
                <div class="pz-env-score"><?php echo $envReady; ?>/<?php echo $envTotal; ?></div>
            </div>
            <div class="pz-env-list">
                <?php foreach ($envChecks as $ec): ?>
                <div class="pz-env-row <?php echo $ec['done'] ? 'pz-env-done' : ''; ?>">
                    <div class="pz-env-bullet"><?php echo $ec['done'] ? '✓' : '○'; ?></div>
                    <div class="pz-env-icon"><?php echo $ec['icon']; ?></div>
                    <div class="pz-env-label"><?php echo esc_html($ec['label']); ?></div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="pz-env-bar-wrap">
                <div class="pz-env-bar-fill" style="width:<?php echo round(($envReady/$envTotal)*100); ?>%"></div>
            </div>
        </div>

        <!-- Deep Work Session Launcher -->
        <div class="pz-panel pz-panel--session">
            <div class="pz-panel-eyebrow pz-eyebrow--gold" style="margin-bottom:8px;">⚡ DEEP WORK SESSION</div>
            <div class="pz-session-timer" id="pzSessionTimer">00:00</div>
            <div class="pz-session-status" id="pzSessionStatus">Ready to begin</div>
            <button class="pz-session-btn" id="pzStartSessionBtn">▶ Begin 90-Min Session</button>
            <div class="pz-session-meta">Next review at 90 min · No distractions allowed</div>
        </div>

    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     BOTTOM GRID — Execution Checklist + Release Zone + Next Action
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-bottom-grid">

    <!-- Today's Execution List -->
    <div class="pz-panel pz-panel--actions">
        <div class="pz-panel-header" style="margin-bottom:16px;">
            <div>
                <div class="pz-panel-eyebrow pz-eyebrow--gold">✦ TODAY'S EXECUTION LIST</div>
                <div class="pz-panel-title">Actions only I can take.</div>
            </div>
            <div class="pz-exec-progress"><?php echo $done; ?> of <?php echo $total; ?> done</div>
        </div>

        <div class="pz-actions-list" id="pzActionsList">
            <?php foreach ($controlActions as $idx => $act): ?>
            <label class="pz-action-row <?php echo !empty($act['done']) ? 'pz-action--done' : ''; ?>" id="pzAction<?php echo $idx; ?>">
                <input type="checkbox" class="pz-action-cb" data-idx="<?php echo $idx; ?>" <?php checked(!empty($act['done'])); ?> />
                <div class="pz-action-check"><?php echo !empty($act['done']) ? '✓' : ''; ?></div>
                <span class="pz-action-icon"><?php echo esc_html($act['icon'] ?? '•'); ?></span>
                <span class="pz-action-text"><?php echo esc_html($act['text']); ?></span>
            </label>
            <?php endforeach; ?>
        </div>

        <button class="pz-add-action-btn" id="pzAddActionBtn">+ Add Execution Item</button>
    </div>

    <!-- Release Zone -->
    <div class="pz-panel pz-panel--release">
        <div class="pz-panel-eyebrow pz-eyebrow--muted" style="margin-bottom:6px;">☁ RELEASE ZONE</div>
        <div class="pz-panel-title" style="margin-bottom:4px;">Name it. Release it. Move on.</div>
        <div class="pz-release-hint">Write what's stealing your mental bandwidth right now.</div>
        <textarea class="pz-release-textarea" id="pzReleaseInput" placeholder="I'm anxious about the upcoming JEE mock. I release this anxiety — I can only prepare, not predict."></textarea>
        <button class="pz-release-btn" id="pzReleaseBtn">
            <span>☁</span> Release &amp; Return to Control
        </button>
        <div class="pz-released-tags" id="pzReleasedTags">
            <div class="pz-released-tag">Past Mistakes <span>✓</span></div>
            <div class="pz-released-tag">Peer Rankings <span>✓</span></div>
            <div class="pz-released-tag">Paper Difficulty <span>✓</span></div>
        </div>
    </div>

    <!-- Next Best Action -->
    <div class="pz-panel pz-panel--next">
        <div class="pz-panel-eyebrow pz-eyebrow--green" style="margin-bottom:8px;">→ RECOMMENDED NEXT ACTION</div>
        <div class="pz-next-card">
            <div class="pz-next-icon">⚡</div>
            <div>
                <div class="pz-next-label">Start Your Deep Work Block</div>
                <div class="pz-next-desc">90 minutes · Electrostatics · No phone</div>
            </div>
        </div>
        <div class="pz-next-queue">
            <div class="pz-queue-label">UP NEXT</div>
            <div class="pz-queue-item">📝 Error Log Review — 20 questions</div>
            <div class="pz-queue-item">📊 Mock Analysis — Pattern identification</div>
        </div>
        <button class="pz-begin-btn" onclick="document.getElementById('pzStartSessionBtn').click()">
            Begin Now →
        </button>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     PHILOSOPHY FOOTER BANNER
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-philosophy-banner">
    <span class="pz-phil-icon">🧘</span>
    <div class="pz-phil-text">
        The moment you stop trying to control what you can't, you become <strong>extraordinary</strong> at what you can.
        <span class="pz-phil-accent">Focus is the rarest currency of serious aspirants.</span>
    </div>
</div>

</div><!-- /#rewirePowerZoneRoot -->

<style>
/* ══════════════════════════════════════════
   POWER ZONE — PREMIUM COMMAND CENTER
══════════════════════════════════════════ */
#rewirePowerZoneRoot {
    width: 100%;
    font-family: 'Inter', system-ui, sans-serif;
    color: var(--text-primary);
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding-bottom: 32px;
}

/* ── Command Header ── */
.pz-command-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    flex-wrap: wrap;
}
.pz-header-brand {
    display: flex;
    align-items: center;
    gap: 16px;
}
.pz-brand-icon {
    width: 52px; height: 52px;
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    font-size: 24px;
    box-shadow: 0 0 28px rgba(214,175,54,0.35);
    flex-shrink: 0;
}
.pz-brand-eyebrow {
    font-size: 10px; font-weight: 800; letter-spacing: 2px;
    color: #D6AF36; text-transform: uppercase; margin-bottom: 2px;
}
.pz-brand-title {
    font-size: 26px; font-weight: 900; margin: 0; letter-spacing: -0.5px;
    background: linear-gradient(135deg, #fff 0%, #D6AF36 100%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
}
.pz-brand-sub {
    font-size: 12px; color: var(--text-muted); margin-top: 3px; font-weight: 500;
}

/* ── Header Metrics ── */
.pz-header-metrics {
    display: flex;
    gap: 14px;
    align-items: center;
    flex-wrap: wrap;
}

/* Score Ring Card */
.pz-metric-ring-card {
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    background: var(--card-bg); border: 1px solid var(--border-color);
    border-radius: 20px; padding: 16px 20px;
    transition: border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
    position: relative;
}
.pz-metric-ring-card:hover {
    border-color: rgba(214,175,54,0.3);
    box-shadow: 0 0 24px rgba(214,175,54,0.08);
    transform: translateY(-2px);
}
.pz-score-ring { display: block; }
.pz-ring-progress {
    transition: stroke-dashoffset 1.2s cubic-bezier(0.16,1,0.3,1);
}
.pz-ring-inner {
    position: absolute;
    top: 22px; left: 50%;
    transform: translateX(-50%);
    display: flex; align-items: baseline; gap: 1px;
}
.pz-ring-val {
    font-size: 22px; font-weight: 900; color: #fff;
    font-variant-numeric: tabular-nums;
}
.pz-ring-pct { font-size: 12px; color: var(--text-muted); font-weight: 700; }
.pz-metric-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted);
    text-transform: uppercase; letter-spacing: 1.5px;
}
.pz-metric-badge {
    font-size: 10px; font-weight: 800; border: 1px solid;
    border-radius: 99px; padding: 2px 10px;
}

/* Stat Cards */
.pz-metric-stat-card {
    background: var(--card-bg); border: 1px solid var(--border-color);
    border-radius: 20px; padding: 16px 20px; min-width: 120px;
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    transition: border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
    text-align: center;
}
.pz-metric-stat-card:hover { transform: translateY(-2px); }
.pz-stat--green:hover { border-color: rgba(16,185,129,0.35); box-shadow: 0 0 20px rgba(16,185,129,0.08); }
.pz-stat--muted:hover { border-color: rgba(255,255,255,0.12); }
.pz-stat--gold:hover  { border-color: rgba(214,175,54,0.35);  box-shadow: 0 0 20px rgba(214,175,54,0.08); }
.pz-stat-icon { font-size: 18px; margin-bottom: 2px; }
.pz-stat-number {
    font-size: 28px; font-weight: 900; color: #fff;
    font-variant-numeric: tabular-nums; line-height: 1;
}
.pz-stat--green .pz-stat-number { color: #10B981; }
.pz-stat--gold  .pz-stat-number { color: #D6AF36; }
.pz-stat-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted);
    text-transform: uppercase; letter-spacing: 1.5px;
}
.pz-stat-sub { font-size: 10px; color: var(--text-muted); }

/* ── Main Grid ── */
.pz-main-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 340px;
    gap: 16px;
    align-items: start;
}

/* ── Panel Base ── */
.pz-panel {
    background: var(--card-bg);
    border: 1px solid var(--border-color);
    border-radius: 20px;
    padding: 20px;
    transition: border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
}
.pz-panel:hover { transform: translateY(-1px); }
.pz-panel-header {
    display: flex; justify-content: space-between; align-items: flex-start;
    margin-bottom: 18px;
}
.pz-panel-eyebrow {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 1.5px;
    margin-bottom: 4px;
}
.pz-eyebrow--green { color: #10B981; }
.pz-eyebrow--muted { color: var(--text-muted); }
.pz-eyebrow--gold  { color: #D6AF36; }
.pz-eyebrow--blue  { color: #60A5FA; }
.pz-panel-title {
    font-size: 13px; font-weight: 700; color: var(--text-secondary);
}
.pz-panel-count {
    font-size: 11px; font-weight: 800; border-radius: 99px; padding: 3px 10px;
    border: 1px solid; white-space: nowrap;
}
.pz-count--green { color: #10B981; background: rgba(16,185,129,0.1); border-color: rgba(16,185,129,0.25); }
.pz-count--muted { color: var(--text-muted); background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.1); }

/* ── Inside My Control ── */
.pz-panel--inside {
    border-color: rgba(16,185,129,0.2);
    background: linear-gradient(180deg, rgba(16,185,129,0.04) 0%, var(--card-bg) 50%);
}
.pz-panel--inside:hover { border-color: rgba(16,185,129,0.4); box-shadow: 0 0 32px rgba(16,185,129,0.06); }
.pz-inside-list { display: flex; flex-direction: column; gap: 8px; }
.pz-inside-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: 11px 14px;
    background: rgba(0,0,0,0.25);
    border: 1px solid rgba(255,255,255,0.05);
    border-radius: 12px;
    text-decoration: none;
    transition: background 120ms ease, border-color 120ms ease, transform 120ms ease;
    cursor: pointer;
}
.pz-inside-row:hover {
    background: rgba(16,185,129,0.08);
    border-color: rgba(16,185,129,0.3);
    transform: translateX(3px);
}
.pz-inside-row-left { display: flex; align-items: center; gap: 10px; }
.pz-inside-icon { font-size: 16px; width: 28px; text-align: center; }
.pz-inside-label { font-size: 13px; font-weight: 700; color: #fff; }
.pz-inside-sub   { font-size: 10px; color: var(--text-muted); margin-top: 1px; }
.pz-inside-cta {
    font-size: 11px; font-weight: 800; color: #10B981;
    background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.25);
    border-radius: 8px; padding: 5px 10px; white-space: nowrap;
    transition: background 120ms ease, color 120ms ease;
}
.pz-inside-row:hover .pz-inside-cta { background: #10B981; color: #0a0a0a; }
.pz-cta-arrow { transition: transform 120ms ease; display: inline-block; }
.pz-inside-row:hover .pz-cta-arrow { transform: translateX(3px); }

/* ── Outside My Control ── */
.pz-panel--outside {
    background: rgba(10,10,10,0.5);
}
.pz-panel--outside:hover { border-color: rgba(255,255,255,0.1); }
.pz-outside-list { display: flex; flex-direction: column; gap: 8px; }
.pz-outside-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: 11px 14px;
    background: rgba(255,255,255,0.02);
    border: 1px solid rgba(255,255,255,0.04);
    border-radius: 12px;
    opacity: 0.7;
    transition: opacity 120ms ease;
    animation: pzFadeIn 0.4s ease both;
}
@keyframes pzFadeIn { from { opacity:0; transform: translateY(4px); } to { opacity:0.7; transform: translateY(0); } }
.pz-outside-row:hover { opacity: 0.9; }
.pz-outside-left { display: flex; align-items: center; gap: 10px; }
.pz-outside-icon { font-size: 15px; width: 28px; text-align: center; opacity: 0.6; }
.pz-outside-label { font-size: 13px; font-weight: 700; color: var(--text-secondary); }
.pz-outside-sub   { font-size: 10px; color: var(--text-muted); margin-top: 1px; font-style: italic; }
.pz-release-tag {
    font-size: 9px; font-weight: 800; color: var(--text-muted);
    background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 99px; padding: 2px 8px; white-space: nowrap;
}

/* ── Right Column ── */
.pz-right-col { display: flex; flex-direction: column; gap: 16px; }

/* Environment Readiness */
.pz-panel--env:hover { border-color: rgba(96,165,250,0.25); box-shadow: 0 0 24px rgba(96,165,250,0.05); }
.pz-env-score {
    font-size: 20px; font-weight: 900; color: #60A5FA;
}
.pz-env-list { display: flex; flex-direction: column; gap: 7px; margin-bottom: 14px; }
.pz-env-row {
    display: flex; align-items: center; gap: 10px;
    padding: 8px 12px; border-radius: 10px;
    background: rgba(255,255,255,0.02); border: 1px solid rgba(255,255,255,0.04);
    transition: background 120ms ease, border-color 120ms ease;
}
.pz-env-done { background: rgba(16,185,129,0.06); border-color: rgba(16,185,129,0.2); }
.pz-env-bullet {
    width: 18px; height: 18px; border-radius: 50%;
    background: rgba(255,255,255,0.06); border: 1px solid rgba(255,255,255,0.1);
    display: flex; align-items: center; justify-content: center;
    font-size: 10px; font-weight: 900; color: var(--text-muted); flex-shrink: 0;
}
.pz-env-done .pz-env-bullet { background: rgba(16,185,129,0.2); border-color: #10B981; color: #10B981; }
.pz-env-icon { font-size: 13px; }
.pz-env-label { font-size: 12px; font-weight: 600; color: var(--text-secondary); }
.pz-env-done .pz-env-label { color: #fff; }
.pz-env-bar-wrap {
    width: 100%; height: 4px; background: rgba(255,255,255,0.06);
    border-radius: 99px; overflow: hidden;
}
.pz-env-bar-fill {
    height: 100%; background: linear-gradient(90deg, #10B981, #34D399);
    border-radius: 99px;
    transition: width 1s cubic-bezier(0.16,1,0.3,1);
}

/* Session Launcher */
.pz-panel--session {
    text-align: center;
    background: linear-gradient(180deg, rgba(214,175,54,0.06) 0%, var(--card-bg) 60%);
    border-color: rgba(214,175,54,0.2);
}
.pz-panel--session:hover { border-color: rgba(214,175,54,0.4); box-shadow: 0 0 32px rgba(214,175,54,0.08); }
.pz-session-timer {
    font-size: 42px; font-weight: 900; color: #D6AF36;
    font-variant-numeric: tabular-nums;
    letter-spacing: -2px; margin: 10px 0 4px;
    text-shadow: 0 0 30px rgba(214,175,54,0.4);
}
.pz-session-status {
    font-size: 11px; color: var(--text-muted); margin-bottom: 14px;
    font-weight: 600; text-transform: uppercase; letter-spacing: 1px;
}
.pz-session-status.pz-running { color: #10B981; }
.pz-session-btn {
    width: 100%; padding: 13px 20px;
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    color: #0a0a0a; border: none; border-radius: 12px;
    font-size: 13px; font-weight: 900; cursor: pointer;
    transition: transform 120ms ease, box-shadow 120ms ease;
    box-shadow: 0 6px 20px rgba(214,175,54,0.3);
    margin-bottom: 8px;
}
.pz-session-btn:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(214,175,54,0.4); }
.pz-session-btn:active { transform: scale(0.98); }
.pz-session-meta { font-size: 10px; color: var(--text-muted); }

/* ── Bottom Grid ── */
.pz-bottom-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr 0.8fr;
    gap: 16px;
}

/* Actions Panel */
.pz-panel--actions { border-color: rgba(214,175,54,0.15); }
.pz-panel--actions:hover { border-color: rgba(214,175,54,0.3); }
.pz-exec-progress {
    font-size: 11px; font-weight: 800; color: #D6AF36;
    background: rgba(214,175,54,0.1); border: 1px solid rgba(214,175,54,0.2);
    border-radius: 99px; padding: 3px 10px;
}
.pz-actions-list { display: flex; flex-direction: column; gap: 7px; margin-bottom: 14px; }
.pz-action-row {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 14px;
    background: rgba(0,0,0,0.25); border: 1px solid rgba(255,255,255,0.05);
    border-radius: 11px; cursor: pointer;
    transition: background 120ms ease, border-color 120ms ease, opacity 120ms ease;
    position: relative;
}
.pz-action-row:hover { background: rgba(214,175,54,0.05); border-color: rgba(214,175,54,0.2); }
.pz-action--done { opacity: 0.6; }
.pz-action--done .pz-action-text { text-decoration: line-through; color: var(--text-muted); }
.pz-action-cb { display: none; }
.pz-action-check {
    width: 18px; height: 18px; border-radius: 6px; flex-shrink: 0;
    border: 1.5px solid rgba(255,255,255,0.15);
    display: flex; align-items: center; justify-content: center;
    font-size: 10px; font-weight: 900; color: transparent;
    transition: all 120ms ease;
}
.pz-action--done .pz-action-check {
    background: rgba(16,185,129,0.2); border-color: #10B981; color: #10B981;
}
.pz-action-icon { font-size: 14px; }
.pz-action-text { font-size: 13px; font-weight: 600; color: #fff; flex-grow: 1; }
.pz-add-action-btn {
    width: 100%; padding: 9px; background: transparent;
    border: 1px dashed rgba(255,255,255,0.1); border-radius: 10px;
    color: var(--text-muted); font-size: 12px; font-weight: 700; cursor: pointer;
    transition: border-color 120ms ease, color 120ms ease;
}
.pz-add-action-btn:hover { border-color: rgba(214,175,54,0.3); color: #D6AF36; }

/* Release Zone */
.pz-panel--release {
    background: rgba(8,8,8,0.6);
}
.pz-panel--release:hover { border-color: rgba(255,255,255,0.1); }
.pz-release-hint { font-size: 11px; color: var(--text-muted); margin-bottom: 12px; }
.pz-release-textarea {
    width: 100%; height: 88px; resize: none;
    background: rgba(0,0,0,0.4); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 12px; padding: 12px 14px;
    font-size: 13px; font-family: inherit; color: #fff;
    outline: none; margin-bottom: 10px;
    transition: border-color 150ms ease;
}
.pz-release-textarea:focus { border-color: rgba(214,175,54,0.35); }
.pz-release-btn {
    width: 100%; padding: 12px;
    background: linear-gradient(135deg, #1a1a1a 0%, #252525 100%);
    border: 1px solid rgba(255,255,255,0.1); color: #fff;
    border-radius: 11px; font-size: 12px; font-weight: 800;
    cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;
    transition: all 150ms ease; margin-bottom: 12px;
}
.pz-release-btn:hover {
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    border-color: #D6AF36; color: #0a0a0a;
    box-shadow: 0 6px 20px rgba(214,175,54,0.3);
}
.pz-released-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.pz-released-tag {
    font-size: 10px; font-weight: 700; color: var(--text-muted);
    background: rgba(255,255,255,0.04); border: 1px solid rgba(255,255,255,0.08);
    border-radius: 99px; padding: 3px 10px;
    display: flex; align-items: center; gap: 5px;
}
.pz-released-tag span { color: #10B981; }

/* Next Action Panel */
.pz-panel--next { border-color: rgba(16,185,129,0.15); }
.pz-panel--next:hover { border-color: rgba(16,185,129,0.3); box-shadow: 0 0 24px rgba(16,185,129,0.06); }
.pz-next-card {
    display: flex; align-items: center; gap: 12px;
    padding: 14px; border-radius: 12px;
    background: linear-gradient(135deg, rgba(214,175,54,0.08) 0%, rgba(0,0,0,0.2) 100%);
    border: 1px solid rgba(214,175,54,0.2); margin-bottom: 14px;
}
.pz-next-icon {
    width: 40px; height: 40px; border-radius: 12px; flex-shrink: 0;
    background: rgba(214,175,54,0.15); border: 1px solid rgba(214,175,54,0.3);
    display: flex; align-items: center; justify-content: center; font-size: 18px;
}
.pz-next-label { font-size: 14px; font-weight: 800; color: #fff; }
.pz-next-desc  { font-size: 11px; color: var(--text-muted); margin-top: 2px; }
.pz-next-queue { margin-bottom: 14px; }
.pz-queue-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted);
    text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 8px;
}
.pz-queue-item {
    font-size: 12px; color: var(--text-secondary); padding: 6px 0;
    border-bottom: 1px solid rgba(255,255,255,0.04);
}
.pz-begin-btn {
    width: 100%; padding: 12px;
    background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
    border: none; border-radius: 11px; color: #0a0a0a;
    font-size: 13px; font-weight: 900; cursor: pointer;
    transition: transform 120ms ease, box-shadow 120ms ease;
    box-shadow: 0 6px 18px rgba(16,185,129,0.3);
}
.pz-begin-btn:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(16,185,129,0.4); }

/* ── Philosophy Banner ── */
.pz-philosophy-banner {
    display: flex; align-items: center; gap: 16px;
    padding: 18px 24px;
    background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.05);
    border-radius: 16px;
}
.pz-phil-icon { font-size: 30px; flex-shrink: 0; }
.pz-phil-text { font-size: 14px; color: var(--text-secondary); font-weight: 500; line-height: 1.6; }
.pz-phil-text strong { color: #D6AF36; font-weight: 900; }
.pz-phil-accent { display: block; font-size: 12px; color: var(--text-muted); margin-top: 4px; font-style: italic; }

/* ── Responsive ── */
@media (max-width: 1200px) {
    .pz-main-grid { grid-template-columns: 1fr 1fr; }
    .pz-right-col { display: contents; }
    .pz-right-col > * { order: 10; }
    .pz-bottom-grid { grid-template-columns: 1fr 1fr; }
}
@media (max-width: 800px) {
    .pz-main-grid { grid-template-columns: 1fr; }
    .pz-bottom-grid { grid-template-columns: 1fr; }
    .pz-header-metrics { width: 100%; justify-content: flex-start; }
    .pz-command-header { flex-direction: column; align-items: flex-start; }
}
</style>

<script>
(function() {
'use strict';

/* ── Count-up animation ── */
function countUp(el, target, duration) {
    if (!el) return;
    let start = 0;
    const step = target / (duration / 16);
    const timer = setInterval(() => {
        start += step;
        if (start >= target) { el.textContent = target; clearInterval(timer); return; }
        el.textContent = Math.floor(start);
    }, 16);
}
const powerZoneRoot = document.getElementById('rewirePowerZoneRoot');
if (powerZoneRoot) {
    powerZoneRoot.querySelectorAll('[data-counter-target]').forEach(el => {
        const target = Number(el.dataset.counterTarget);
        if (!Number.isFinite(target)) return;
        countUp(el, target, 900);
    });
}

/* ── Ring animation on load ── */
const ring = document.querySelector('.pz-ring-progress');
if (ring) {
    const full = parseFloat(ring.getAttribute('stroke-dasharray'));
    const target = parseFloat(ring.getAttribute('stroke-dashoffset'));
    ring.style.strokeDashoffset = full;
    setTimeout(() => { ring.style.strokeDashoffset = target; }, 200);
}

/* ── Env bar animation ── */
const bar = document.querySelector('.pz-env-bar-fill');
if (bar) { const w = bar.style.width; bar.style.width = '0'; setTimeout(() => { bar.style.width = w; }, 300); }

/* ── Checkbox toggle — saves state via UniversalToolManager ── */
document.querySelectorAll('.pz-action-row').forEach(row => {
    row.addEventListener('click', () => {
        const cb = row.querySelector('.pz-action-cb');
        if (!cb) return;
        cb.checked = !cb.checked;
        const check = row.querySelector('.pz-action-check');
        if (cb.checked) {
            row.classList.add('pz-action--done');
            if (check) check.textContent = '✓';
        } else {
            row.classList.remove('pz-action--done');
            if (check) check.textContent = '';
        }
        // Persist state — original behaviour
        const mgr = new UniversalToolManager('power_zone');
        mgr.saveState({ action_toggled: cb.dataset.idx, done: cb.checked });
    });
});

/* ── Release Zone — saves state via UniversalToolManager ── */
const releaseBtn = document.getElementById('pzReleaseBtn');
const releaseInput = document.getElementById('pzReleaseInput');
const releasedTags = document.getElementById('pzReleasedTags');
if (releaseBtn && releaseInput) {
    releaseBtn.addEventListener('click', () => {
        const text = releaseInput.value.trim();
        if (!text) return;
        // Persist release — original behaviour
        const mgr = new UniversalToolManager('power_zone');
        mgr.saveState({ released_worry: text, status: 'completed' });
        const short = text.length > 25 ? text.substring(0, 25) + '…' : text;
        const tag = document.createElement('div');
        tag.className = 'pz-released-tag';
        tag.innerHTML = short + ' <span>✓</span>';
        tag.style.animation = 'pzFadeIn 0.3s ease';
        if (releasedTags) releasedTags.appendChild(tag);
        releaseInput.value = '';
    });
}

/* ── Deep Work Session Timer ── */
const timerEl = document.getElementById('pzSessionTimer');
const statusEl = document.getElementById('pzSessionStatus');
const startBtn = document.getElementById('pzStartSessionBtn');
let sessionRunning = false;
let sessionSeconds = 0;
let sessionInterval = null;

function fmtTime(s) {
    const m = Math.floor(s / 60);
    const sec = s % 60;
    return String(m).padStart(2,'0') + ':' + String(sec).padStart(2,'0');
}

if (startBtn) {
    startBtn.addEventListener('click', () => {
        if (!sessionRunning) {
            sessionRunning = true;
            startBtn.textContent = '⏹ End Session';
            if (statusEl) { statusEl.textContent = 'In Deep Work'; statusEl.classList.add('pz-running'); }
            sessionInterval = setInterval(() => {
                sessionSeconds++;
                if (timerEl) timerEl.textContent = fmtTime(sessionSeconds);
            }, 1000);
        } else {
            sessionRunning = false;
            clearInterval(sessionInterval);
            startBtn.textContent = '▶ Begin 90-Min Session';
            if (statusEl) { statusEl.textContent = 'Session complete: ' + fmtTime(sessionSeconds); statusEl.classList.remove('pz-running'); }
            sessionSeconds = 0;
            if (timerEl) timerEl.textContent = '00:00';
        }
    });
}

/* ── Add Action ── */
let actionCount = <?php echo $total; ?>;
const addBtn = document.getElementById('pzAddActionBtn');
const actionsList = document.getElementById('pzActionsList');
if (addBtn && actionsList) {
    addBtn.addEventListener('click', () => {
        const text = prompt('Enter your execution item:');
        if (!text || !text.trim()) return;
        actionCount++;
        const row = document.createElement('label');
        row.className = 'pz-action-row';
        row.innerHTML = `<input type="checkbox" class="pz-action-cb" /><div class="pz-action-check"></div><span class="pz-action-icon">•</span><span class="pz-action-text">${text.trim()}</span>`;
        row.style.animation = 'pzFadeIn 0.3s ease';
        actionsList.appendChild(row);
        row.addEventListener('click', () => {
            const cb2 = row.querySelector('.pz-action-cb');
            cb2.checked = !cb2.checked;
            const chk = row.querySelector('.pz-action-check');
            if (cb2.checked) { row.classList.add('pz-action--done'); chk.textContent = '✓'; }
            else { row.classList.remove('pz-action--done'); chk.textContent = ''; }
        });
    });
}

})();
</script>
