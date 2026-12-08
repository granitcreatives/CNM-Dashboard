<?php
/**
 * Component: REWIRE → Power Zone
 * CNM Deep Work Command Center — Full Width Standalone
 * "What do I need to control in the next 90 minutes?"
 */
include_once __DIR__ . '/_rewire-shared.php';

$studentId = (int) ($dto->studentId ?? get_current_user_id());
$repo      = cnm_app(\CNM\Dashboard\Database\UniversalToolRepository::class);

$pzStateRow = $repo->getCurrentState($studentId, 'power_zone', 'default');
$pzData     = $pzStateRow ? ($pzStateRow->data_decoded ?? []) : [];

// 1. Controllable Execution Actions (Dynamic from DB or Initialized Controllable Actions)
$defaultActions = [
    ['id' => 'act_1', 'text' => 'Complete 90-Min Deep Work Block', 'done' => false, 'icon' => '⚡', 'category' => 'focus'],
    ['id' => 'act_2', 'text' => 'Review 10 Mistakes from Bug Tracker', 'done' => false, 'icon' => '📝', 'category' => 'review'],
    ['id' => 'act_3', 'text' => 'Analyse Rank Snapshot & Weak Areas', 'done' => false, 'icon' => '📊', 'category' => 'analysis'],
    ['id' => 'act_4', 'text' => 'Execute Chapter Revision Target', 'done' => false, 'icon' => '📖', 'category' => 'revision'],
];
$controlActions = isset($pzData['actions']) && is_array($pzData['actions']) ? $pzData['actions'] : $defaultActions;

// 2. Commitments (Screen Time / Sleep)
$commitments = isset($pzData['commitments']) && is_array($pzData['commitments']) ? $pzData['commitments'] : [];
$screenTimeCommitted = !empty($commitments['screen_time_sleep']['committed']);
$screenTimeCommitText = $commitments['screen_time_sleep']['text'] ?? 'I will take at least 7 hours of sleep daily.';

// 3. Released Items (Outside Control)
$releasedItems = isset($pzData['released_items']) && is_array($pzData['released_items']) ? $pzData['released_items'] : [];

// 4. Behavioural Focus Power Score Calculation
// Evaluates completion ratio across controllable actions and commitments.
// If student has zero interaction history AND no initial saved state, present a genuine "Collecting Data" state.
$hasUserInteraction = !empty($pzStateRow) || $screenTimeCommitted || count(array_filter($controlActions, fn($a) => !empty($a['done']))) > 0 || !empty($releasedItems);

$doneActions = count(array_filter($controlActions, fn($a) => !empty($a['done'])));
$totalActions = count($controlActions);
$doneCommitments = $screenTimeCommitted ? 1 : 0;
$totalCommitments = 1;

$totalUnits = $totalActions + $totalCommitments;
$doneUnits = $doneActions + $doneCommitments;

if (!$hasUserInteraction && $doneUnits === 0) {
    $focusPowerScore = null; // Collecting Data state
    $scoreLabel = 'Collecting Data';
    $scoreColor = '#94A3B8';
    $circumference = round(2 * M_PI * 42, 2);
    $dashOffset = $circumference; // 0% filled
} else {
    $focusPowerScore = $totalUnits > 0 ? (int) round(($doneUnits / $totalUnits) * 100) : 0;
    if ($focusPowerScore >= 80) {
        $scoreLabel = 'Peak Performance';
        $scoreColor = '#D6AF36';
    } elseif ($focusPowerScore >= 50) {
        $scoreLabel = 'Building Focus';
        $scoreColor = '#10B981';
    } else {
        $scoreLabel = 'Needs Attention';
        $scoreColor = '#F87171';
    }
    $circumference = round(2 * M_PI * 42, 2); // r=42
    $dashOffset = round($circumference * (1 - $focusPowerScore / 100), 2);
}

// Controllable Factors List
$insideItems = [
    [
        'id' => 'screen_time',
        'icon' => '📵',
        'label' => 'Screen Time & Sleep Balance',
        'sub' => 'Commitment: 7+ hrs sleep daily',
        'type' => 'commitment',
        'committed' => $screenTimeCommitted,
        'committed_text' => $screenTimeCommitText
    ],
    [
        'id' => 'deep_work',
        'icon' => '⚡',
        'label' => '90-Min Focus Blocks',
        'sub' => 'Uninterrupted deep work execution',
        'type' => 'link',
        'href' => '#focus-block'
    ],
    [
        'id' => 'bug_log',
        'icon' => '🐛',
        'label' => 'Cognitive Bug Tracker',
        'sub' => 'Analyzing & correcting recent errors',
        'type' => 'link',
        'href' => '#rewire-bugs'
    ],
    [
        'id' => 'power_planner',
        'icon' => '🎯',
        'label' => 'Weekly Power Planner Targets',
        'sub' => 'Daily mission execution',
        'type' => 'link',
        'href' => '#refocus-power-planner'
    ],
    [
        'id' => 'rank_snapshot',
        'icon' => '📊',
        'label' => 'Rank Snapshot Analysis',
        'sub' => 'Focusing on weak subject areas',
        'type' => 'link',
        'href' => '#refocus-rank-snapshot'
    ],
];
?>

<div id="rewirePowerZoneRoot" data-student-id="<?php echo (int) $studentId; ?>">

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
            <div class="pz-ring-container">
                <svg width="100" height="100" viewBox="0 0 100 100" class="pz-score-ring">
                    <circle cx="50" cy="50" r="42" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="7"/>
                    <circle cx="50" cy="50" r="42" fill="none"
                        stroke="<?php echo esc_attr($scoreColor); ?>" stroke-width="7"
                        stroke-dasharray="<?php echo esc_attr((string) $circumference); ?>"
                        stroke-dashoffset="<?php echo esc_attr((string) $dashOffset); ?>"
                        stroke-linecap="round"
                        transform="rotate(-90 50 50)"
                        class="pz-ring-progress"/>
                </svg>
                <div class="pz-ring-inner">
                    <div class="pz-ring-val" id="pzScoreVal"><?php echo $focusPowerScore !== null ? $focusPowerScore : '--'; ?></div>
                    <?php if ($focusPowerScore !== null): ?><div class="pz-ring-pct">%</div><?php endif; ?>
                </div>
            </div>
            <div class="pz-metric-label">FOCUS POWER SCORE</div>
            <div class="pz-metric-badge" id="pzScoreBadge" style="background:<?php echo esc_attr($scoreColor); ?>22;color:<?php echo esc_attr($scoreColor); ?>;border-color:<?php echo esc_attr($scoreColor); ?>44;">
                <?php echo esc_html((string) $scoreLabel); ?>
            </div>
        </div>

        <!-- In My Control Stat -->
        <div class="pz-metric-stat-card pz-stat--green">
            <div class="pz-stat-icon">✦</div>
            <div class="pz-stat-number" id="pzControlCount"><?php echo count($insideItems); ?></div>
            <div class="pz-stat-label">IN MY CONTROL</div>
            <div class="pz-stat-sub">Factors owned today</div>
        </div>

        <!-- Released Stat -->
        <div class="pz-metric-stat-card pz-stat--muted">
            <div class="pz-stat-icon">☁</div>
            <div class="pz-stat-number" id="pzReleasedCount"><?php echo count($releasedItems); ?></div>
            <div class="pz-stat-label">RELEASED</div>
            <div class="pz-stat-sub">Released with peace</div>
        </div>

        <!-- Executed Today Stat -->
        <div class="pz-metric-stat-card pz-stat--gold">
            <div class="pz-stat-icon">🎯</div>
            <div class="pz-stat-number" id="pzExecutedStat"><?php echo (int) $doneActions; ?>/<?php echo (int) $totalActions; ?></div>
            <div class="pz-stat-label">EXECUTED TODAY</div>
            <div class="pz-stat-sub">Actions completed</div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     MAIN GRID — 2 COLUMNS (In My Control vs Outside My Control + Release Zone)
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
                <?php if (($item['type'] ?? '') === 'commitment'): ?>
                    <div class="pz-inside-row pz-commitment-row" id="pzRowScreenTime">
                        <div class="pz-inside-row-left">
                            <div class="pz-inside-icon">📵</div>
                            <div>
                                <div class="pz-inside-label"><?php echo esc_html($item['label']); ?></div>
                                <div class="pz-inside-sub" id="pzScreenTimeSub"><?php echo esc_html($item['sub']); ?></div>
                            </div>
                        </div>
                        <div class="pz-inside-right">
                            <?php if ($item['committed']): ?>
                                <span class="pz-committed-badge" id="pzScreenTimeBadge">Committed (7h Sleep) ✓</span>
                            <?php else: ?>
                                <button class="pz-inside-cta-btn" id="pzBtnScreenTimeAction" type="button">
                                    Take Action <span class="pz-cta-arrow">→</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?php echo esc_attr($item['href']); ?>" class="pz-inside-row">
                        <div class="pz-inside-row-left">
                            <div class="pz-inside-icon"><?php echo esc_html((string) $item['icon']); ?></div>
                            <div>
                                <div class="pz-inside-label"><?php echo esc_html($item['label']); ?></div>
                                <div class="pz-inside-sub"><?php echo esc_html($item['sub']); ?></div>
                            </div>
                        </div>
                        <div class="pz-inside-cta">Open <span class="pz-cta-arrow">→</span></div>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── OUTSIDE MY CONTROL (CONTAINING RELEASE ZONE) ───────────── -->
    <div class="pz-panel pz-panel--outside">
        <div class="pz-panel-header">
            <div>
                <div class="pz-panel-eyebrow pz-eyebrow--muted">○ OUTSIDE MY CONTROL</div>
                <div class="pz-panel-title" style="color:var(--text-muted);">I release these with peace.</div>
            </div>
            <div class="pz-panel-count pz-count--muted" id="pzReleaseCountBadge"><?php echo count($releasedItems); ?> released</div>
        </div>

        <!-- Integrated RELEASE ZONE -->
        <div class="pz-release-box">
            <div class="pz-release-header">
                <span class="pz-release-icon">☁</span>
                <span class="pz-release-title">RELEASE ZONE</span>
            </div>
            <div class="pz-release-hint">Write down any external anxiety, comparison, or unpredictable factor stealing your mental focus.</div>
            <textarea class="pz-release-textarea" id="pzReleaseInput" placeholder="I am anxious about paper difficulty or peer ranks. I release this — I only control my effort today."></textarea>
            <button class="pz-release-btn" id="pzReleaseBtn" type="button">
                <span>☁</span> Release &amp; Return to Control
            </button>
        </div>

        <div class="pz-released-section">
            <div class="pz-released-label">RELEASED ITEMS</div>
            <div class="pz-released-tags" id="pzReleasedTags">
                <?php if (empty($releasedItems)): ?>
                    <div class="pz-empty-released-hint" id="pzEmptyReleasedHint">No items released yet. Write any external stressor above to release it with peace.</div>
                <?php else: ?>
                    <?php foreach ($releasedItems as $rel): ?>
                        <div class="pz-released-tag">
                            <span><?php echo esc_html($rel['text'] ?? ''); ?></span>
                            <span class="pz-tag-check">✓</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════════════
     BOTTOM GRID — Today's Execution List + Deep Work Session + Recommended Action
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-bottom-grid">

    <!-- Today's Execution List -->
    <div class="pz-panel pz-panel--actions">
        <div class="pz-panel-header" style="margin-bottom:16px;">
            <div>
                <div class="pz-panel-eyebrow pz-eyebrow--gold">✦ TODAY'S EXECUTION LIST</div>
                <div class="pz-panel-title">Actions only I can take today.</div>
            </div>
            <div class="pz-exec-progress" id="pzExecProgressText"><?php echo (int) $doneActions; ?> of <?php echo (int) $totalActions; ?> done</div>
        </div>

        <div class="pz-actions-list" id="pzActionsList">
            <?php foreach ($controlActions as $idx => $act): ?>
                <label class="pz-action-row <?php echo !empty($act['done']) ? 'pz-action--done' : ''; ?>" data-id="<?php echo esc_attr($act['id'] ?? 'act_' . $idx); ?>">
                    <input type="checkbox" class="pz-action-cb" data-id="<?php echo esc_attr($act['id'] ?? 'act_' . $idx); ?>" <?php checked(!empty($act['done'])); ?> />
                    <div class="pz-action-check"><?php echo !empty($act['done']) ? '✓' : ''; ?></div>
                    <span class="pz-action-icon"><?php echo esc_html($act['icon'] ?? '•'); ?></span>
                    <span class="pz-action-text"><?php echo esc_html($act['text'] ?? ''); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Right Side Stack: Session Launcher + Recommended Next Action -->
    <div class="pz-right-stack">

        <!-- Deep Work Session Launcher -->
        <div class="pz-panel pz-panel--session">
            <div class="pz-panel-eyebrow pz-eyebrow--gold" style="margin-bottom:6px;">⚡ DEEP WORK SESSION</div>
            <div class="pz-session-timer" id="pzSessionTimer">90:00</div>
            <div class="pz-session-status" id="pzSessionStatus">Ready for 90-minute focus</div>
            <button class="pz-session-btn" id="pzStartSessionBtn" type="button">▶ Begin 90-Min Session</button>
        </div>

        <!-- Dynamic Recommended Next Action -->
        <div class="pz-panel pz-panel--next" id="pzNextActionPanel">
            <div class="pz-panel-eyebrow pz-eyebrow--green" style="margin-bottom:8px;">→ RECOMMENDED NEXT ACTION</div>
            <div id="pzNextActionCardContainer">
                <?php
                $pendingActions = array_values(array_filter($controlActions, fn($a) => empty($a['done'])));
                if (!empty($pendingActions)):
                    $nextAction = $pendingActions[0];
                    $upNextList = array_slice($pendingActions, 1);
                ?>
                    <div class="pz-next-card">
                        <div class="pz-next-icon"><?php echo esc_html($nextAction['icon'] ?? '⚡'); ?></div>
                        <div>
                            <div class="pz-next-label" id="pzNextLabel"><?php echo esc_html($nextAction['text'] ?? ''); ?></div>
                            <div class="pz-next-desc">High Priority Controllable Action</div>
                        </div>
                    </div>
                    <?php if (!empty($upNextList)): ?>
                        <div class="pz-next-queue">
                            <div class="pz-queue-label">UP NEXT</div>
                            <?php foreach ($upNextList as $up): ?>
                                <div class="pz-queue-item"><?php echo esc_html(($up['icon'] ?? '•') . ' ' . ($up['text'] ?? '')); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <button class="pz-begin-btn" id="pzNextBeginBtn" type="button" onclick="document.getElementById('pzStartSessionBtn').click()">
                        Execute Now →
                    </button>
                <?php else: ?>
                    <div class="pz-next-completed-state">
                        <div style="font-size:32px; margin-bottom:8px;">🎉</div>
                        <div class="pz-next-label" style="color:#10B981;">All Actions Executed Today!</div>
                        <div class="pz-next-desc" style="margin-top:4px;">You have completed all controllable execution items. Excellent focus.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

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

<!-- ═══════════════════════════════════════════════════════════════════
     SCREEN TIME COMMITMENT MODAL FORM
═══════════════════════════════════════════════════════════════════ -->
<div class="pz-modal-overlay" id="pzScreenTimeModal" style="display: none;">
    <div class="pz-modal-card">
        <div class="pz-modal-header">
            <div class="pz-modal-icon">📵</div>
            <div>
                <h3 class="pz-modal-title">Screen Time &amp; Sleep Commitment</h3>
                <div class="pz-modal-sub">CNM Mental OS Protocol</div>
            </div>
            <button class="pz-modal-close" id="pzModalCloseBtn" type="button">&times;</button>
        </div>
        <div class="pz-modal-body">
            <p>Protecting your daily recovery is mandatory for peak cognitive retention and JEE/NEET rank preparation.</p>
            <div class="pz-commitment-box">
                <div class="pz-commitment-quote">
                    "I commit to taking at least <strong>7 hours of sleep daily</strong> and eliminating unproductive screen time before deep work blocks."
                </div>
            </div>
            <label class="pz-modal-checkbox-label">
                <input type="checkbox" id="pzCommitmentCheckbox" />
                <span>I formally lock in this daily commitment.</span>
            </label>
        </div>
        <div class="pz-modal-footer">
            <button class="pz-modal-cancel-btn" id="pzModalCancelBtn" type="button">Cancel</button>
            <button class="pz-modal-submit-btn" id="pzModalSubmitBtn" type="button" disabled>Lock In Commitment</button>
        </div>
    </div>
</div>

</div><!-- /#rewirePowerZoneRoot -->

<style>
/* ══════════════════════════════════════════
   POWER ZONE — SCOPED STYLING ONLY (#rewirePowerZoneRoot)
══════════════════════════════════════════ */
#rewirePowerZoneRoot {
    width: 100%;
    font-family: 'Inter', system-ui, -apple-system, sans-serif;
    color: var(--text-primary, #e2e8f0);
    display: flex;
    flex-direction: column;
    gap: 20px;
    padding-bottom: 32px;
    box-sizing: border-box;
}

/* ── Command Header ── */
#rewirePowerZoneRoot .pz-command-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 24px;
    flex-wrap: wrap;
}
#rewirePowerZoneRoot .pz-header-brand {
    display: flex;
    align-items: center;
    gap: 16px;
}
#rewirePowerZoneRoot .pz-brand-icon {
    width: 52px; height: 52px;
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    border-radius: 16px;
    display: flex; align-items: center; justify-content: center;
    font-size: 24px;
    box-shadow: 0 0 28px rgba(214,175,54,0.35);
    flex-shrink: 0;
}
#rewirePowerZoneRoot .pz-brand-eyebrow {
    font-size: 10px; font-weight: 800; letter-spacing: 2px;
    color: #D6AF36; text-transform: uppercase; margin-bottom: 2px;
}
#rewirePowerZoneRoot .pz-brand-title {
    font-size: 26px; font-weight: 900; margin: 0; letter-spacing: -0.5px;
    background: linear-gradient(135deg, #fff 0%, #D6AF36 100%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
}
#rewirePowerZoneRoot .pz-brand-sub {
    font-size: 12px; color: var(--text-muted, #94a3b8); margin-top: 3px; font-weight: 500;
}

/* ── Header Metrics ── */
#rewirePowerZoneRoot .pz-header-metrics {
    display: flex;
    gap: 14px;
    align-items: center;
    flex-wrap: wrap;
}

/* Score Ring Card - PERFECT CENTERING FIX */
#rewirePowerZoneRoot .pz-metric-ring-card {
    display: flex; flex-direction: column; align-items: center; gap: 6px;
    background: var(--card-bg, rgba(15, 23, 42, 0.6)); border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    border-radius: 20px; padding: 16px 20px;
    transition: border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
    position: relative; text-align: center;
}
#rewirePowerZoneRoot .pz-metric-ring-card:hover {
    border-color: rgba(214,175,54,0.3);
    box-shadow: 0 0 24px rgba(214,175,54,0.08);
    transform: translateY(-2px);
}
#rewirePowerZoneRoot .pz-ring-container {
    position: relative;
    width: 90px;
    height: 90px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto;
}
#rewirePowerZoneRoot .pz-score-ring {
    position: absolute;
    top: 0; left: 0; width: 100%; height: 100%;
}
#rewirePowerZoneRoot .pz-ring-progress {
    transition: stroke-dashoffset 1s cubic-bezier(0.16,1,0.3,1);
}
#rewirePowerZoneRoot .pz-ring-inner {
    position: relative;
    z-index: 2;
    display: flex; align-items: baseline; justify-content: center; gap: 1px;
    text-align: center;
}
#rewirePowerZoneRoot .pz-ring-val {
    font-size: 22px; font-weight: 900; color: #fff;
    font-variant-numeric: tabular-nums; line-height: 1;
}
#rewirePowerZoneRoot .pz-ring-pct { font-size: 12px; color: var(--text-muted, #94a3b8); font-weight: 700; }
#rewirePowerZoneRoot .pz-metric-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted, #94a3b8);
    text-transform: uppercase; letter-spacing: 1.5px; margin-top: 2px;
}
#rewirePowerZoneRoot .pz-metric-badge {
    font-size: 10px; font-weight: 800; border: 1px solid;
    border-radius: 99px; padding: 2px 10px;
}

/* Stat Cards */
#rewirePowerZoneRoot .pz-metric-stat-card {
    background: var(--card-bg, rgba(15, 23, 42, 0.6)); border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    border-radius: 20px; padding: 16px 20px; min-width: 120px;
    display: flex; flex-direction: column; align-items: center; gap: 4px;
    transition: border-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
    text-align: center;
}
#rewirePowerZoneRoot .pz-metric-stat-card:hover { transform: translateY(-2px); }
#rewirePowerZoneRoot .pz-stat--green:hover { border-color: rgba(16,185,129,0.35); box-shadow: 0 0 20px rgba(16,185,129,0.08); }
#rewirePowerZoneRoot .pz-stat--muted:hover { border-color: rgba(255,255,255,0.12); }
#rewirePowerZoneRoot .pz-stat--gold:hover  { border-color: rgba(214,175,54,0.35);  box-shadow: 0 0 20px rgba(214,175,54,0.08); }
#rewirePowerZoneRoot .pz-stat-icon { font-size: 18px; margin-bottom: 2px; }
#rewirePowerZoneRoot .pz-stat-number {
    font-size: 28px; font-weight: 900; color: #fff;
    font-variant-numeric: tabular-nums; line-height: 1;
}
#rewirePowerZoneRoot .pz-stat--green .pz-stat-number { color: #10B981; }
#rewirePowerZoneRoot .pz-stat--gold  .pz-stat-number { color: #D6AF36; }
#rewirePowerZoneRoot .pz-stat-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted, #94a3b8);
    text-transform: uppercase; letter-spacing: 1.5px;
}
#rewirePowerZoneRoot .pz-stat-sub { font-size: 10px; color: var(--text-muted, #94a3b8); }

/* ── Main Grid ── */
#rewirePowerZoneRoot .pz-main-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    align-items: stretch;
}

/* ── Panel Base ── */
#rewirePowerZoneRoot .pz-panel {
    background: var(--card-bg, rgba(15, 23, 42, 0.6));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    border-radius: 20px;
    padding: 20px;
    transition: border-color 150ms ease, box-shadow 150ms ease;
    display: flex; flex-direction: column;
}
#rewirePowerZoneRoot .pz-panel-header {
    display: flex; justify-content: space-between; align-items: flex-start;
    margin-bottom: 18px;
}
#rewirePowerZoneRoot .pz-panel-eyebrow {
    font-size: 10px; font-weight: 800; text-transform: uppercase; letter-spacing: 1.5px;
    margin-bottom: 4px;
}
#rewirePowerZoneRoot .pz-eyebrow--green { color: #10B981; }
#rewirePowerZoneRoot .pz-eyebrow--muted { color: var(--text-muted, #94a3b8); }
#rewirePowerZoneRoot .pz-eyebrow--gold  { color: #D6AF36; }
#rewirePowerZoneRoot .pz-panel-title {
    font-size: 13px; font-weight: 700; color: var(--text-secondary, #cbd5e1);
}
#rewirePowerZoneRoot .pz-panel-count {
    font-size: 11px; font-weight: 800; border-radius: 99px; padding: 3px 10px;
    border: 1px solid; white-space: nowrap;
}
#rewirePowerZoneRoot .pz-count--green { color: #10B981; background: rgba(16,185,129,0.1); border-color: rgba(16,185,129,0.25); }
#rewirePowerZoneRoot .pz-count--muted { color: var(--text-muted, #94a3b8); background: rgba(255,255,255,0.04); border-color: rgba(255,255,255,0.1); }

/* Inside Control List */
#rewirePowerZoneRoot .pz-panel--inside {
    border-color: rgba(16,185,129,0.2);
    background: linear-gradient(180deg, rgba(16,185,129,0.04) 0%, rgba(15, 23, 42, 0.6) 50%);
}
#rewirePowerZoneRoot .pz-inside-list { display: flex; flex-direction: column; gap: 10px; }
#rewirePowerZoneRoot .pz-inside-row {
    display: flex; justify-content: space-between; align-items: center;
    padding: 12px 16px;
    background: rgba(0,0,0,0.3);
    border: 1px solid rgba(255,255,255,0.06);
    border-radius: 12px;
    text-decoration: none;
    transition: background 120ms ease, border-color 120ms ease, transform 120ms ease;
}
#rewirePowerZoneRoot .pz-inside-row:hover {
    background: rgba(16,185,129,0.08);
    border-color: rgba(16,185,129,0.3);
}
#rewirePowerZoneRoot .pz-inside-row-left { display: flex; align-items: center; gap: 12px; }
#rewirePowerZoneRoot .pz-inside-icon { font-size: 18px; width: 28px; text-align: center; }
#rewirePowerZoneRoot .pz-inside-label { font-size: 13px; font-weight: 700; color: #fff; }
#rewirePowerZoneRoot .pz-inside-sub   { font-size: 11px; color: var(--text-muted, #94a3b8); margin-top: 2px; }
#rewirePowerZoneRoot .pz-inside-cta {
    font-size: 11px; font-weight: 800; color: #10B981;
    background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.25);
    border-radius: 8px; padding: 6px 12px; white-space: nowrap;
}
#rewirePowerZoneRoot .pz-inside-cta-btn {
    font-size: 11px; font-weight: 800; color: #10B981;
    background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.25);
    border-radius: 8px; padding: 6px 12px; white-space: nowrap; cursor: pointer;
    transition: all 120ms ease;
}
#rewirePowerZoneRoot .pz-inside-cta-btn:hover {
    background: #10B981; color: #0a0a0a;
}
#rewirePowerZoneRoot .pz-committed-badge {
    font-size: 11px; font-weight: 800; color: #10B981;
    background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3);
    border-radius: 8px; padding: 6px 12px; white-space: nowrap;
}

/* Outside Control & Release Zone Integration */
#rewirePowerZoneRoot .pz-panel--outside {
    background: rgba(10,10,10,0.5);
}
#rewirePowerZoneRoot .pz-release-box {
    background: rgba(0,0,0,0.4);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 14px;
    padding: 14px;
    margin-bottom: 16px;
}
#rewirePowerZoneRoot .pz-release-header {
    display: flex; align-items: center; gap: 8px;
    font-size: 11px; font-weight: 800; color: var(--text-muted, #94a3b8);
    letter-spacing: 1px; margin-bottom: 6px;
}
#rewirePowerZoneRoot .pz-release-icon { color: #60A5FA; }
#rewirePowerZoneRoot .pz-release-hint {
    font-size: 11px; color: var(--text-muted, #94a3b8); margin-bottom: 10px; line-height: 1.4;
}
#rewirePowerZoneRoot .pz-release-textarea {
    width: 100%; height: 70px; resize: none;
    background: rgba(0,0,0,0.5); border: 1px solid rgba(255,255,255,0.1);
    border-radius: 10px; padding: 10px 12px;
    font-size: 12px; font-family: inherit; color: #fff;
    outline: none; margin-bottom: 10px; box-sizing: border-box;
    transition: border-color 150ms ease;
}
#rewirePowerZoneRoot .pz-release-textarea:focus { border-color: #60A5FA; }
#rewirePowerZoneRoot .pz-release-btn {
    width: 100%; padding: 10px;
    background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
    border: 1px solid rgba(255,255,255,0.15); color: #fff;
    border-radius: 10px; font-size: 12px; font-weight: 800;
    cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px;
    transition: all 150ms ease; min-height: 40px;
}
#rewirePowerZoneRoot .pz-release-btn:hover {
    background: linear-gradient(135deg, #60A5FA 0%, #3B82F6 100%);
    border-color: #60A5FA; color: #000;
    box-shadow: 0 4px 16px rgba(96,165,250,0.3);
}

#rewirePowerZoneRoot .pz-released-section { display: flex; flex-direction: column; gap: 8px; }
#rewirePowerZoneRoot .pz-released-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted, #94a3b8);
    text-transform: uppercase; letter-spacing: 1.5px;
}
#rewirePowerZoneRoot .pz-released-tags { display: flex; flex-direction: column; gap: 6px; }
#rewirePowerZoneRoot .pz-released-tag {
    font-size: 11px; font-weight: 600; color: var(--text-secondary, #cbd5e1);
    background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.06);
    border-radius: 8px; padding: 8px 12px;
    display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
#rewirePowerZoneRoot .pz-tag-check { color: #10B981; font-weight: 900; }
#rewirePowerZoneRoot .pz-empty-released-hint {
    font-size: 11px; color: var(--text-muted, #94a3b8); font-style: italic; padding: 4px 0;
}

/* ── Bottom Grid ── */
#rewirePowerZoneRoot .pz-bottom-grid {
    display: grid;
    grid-template-columns: 1.2fr 0.8fr;
    gap: 20px;
}
#rewirePowerZoneRoot .pz-right-stack { display: flex; flex-direction: column; gap: 20px; }

/* Actions List */
#rewirePowerZoneRoot .pz-panel--actions { border-color: rgba(214,175,54,0.15); }
#rewirePowerZoneRoot .pz-exec-progress {
    font-size: 11px; font-weight: 800; color: #D6AF36;
    background: rgba(214,175,54,0.1); border: 1px solid rgba(214,175,54,0.2);
    border-radius: 99px; padding: 3px 10px;
}
#rewirePowerZoneRoot .pz-actions-list { display: flex; flex-direction: column; gap: 8px; }
#rewirePowerZoneRoot .pz-action-row {
    display: flex; align-items: center; gap: 12px;
    padding: 12px 14px;
    background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06);
    border-radius: 12px; cursor: pointer;
    transition: background 120ms ease, border-color 120ms ease, opacity 120ms ease;
    user-select: none;
}
#rewirePowerZoneRoot .pz-action-row:hover { background: rgba(214,175,54,0.05); border-color: rgba(214,175,54,0.2); }
#rewirePowerZoneRoot .pz-action--done { opacity: 0.6; }
#rewirePowerZoneRoot .pz-action--done .pz-action-text { text-decoration: line-through; color: var(--text-muted, #94a3b8); }
#rewirePowerZoneRoot .pz-action-cb { display: none; }
#rewirePowerZoneRoot .pz-action-check {
    width: 20px; height: 20px; border-radius: 6px; flex-shrink: 0;
    border: 1.5px solid rgba(255,255,255,0.2);
    display: flex; align-items: center; justify-content: center;
    font-size: 11px; font-weight: 900; color: transparent;
    transition: all 120ms ease;
}
#rewirePowerZoneRoot .pz-action--done .pz-action-check {
    background: rgba(16,185,129,0.2); border-color: #10B981; color: #10B981;
}
#rewirePowerZoneRoot .pz-action-icon { font-size: 16px; }
#rewirePowerZoneRoot .pz-action-text { font-size: 13px; font-weight: 600; color: #fff; flex-grow: 1; }

/* Session Launcher */
#rewirePowerZoneRoot .pz-panel--session {
    text-align: center;
    background: linear-gradient(180deg, rgba(214,175,54,0.06) 0%, rgba(15, 23, 42, 0.6) 60%);
    border-color: rgba(214,175,54,0.2);
}
#rewirePowerZoneRoot .pz-session-timer {
    font-size: 38px; font-weight: 900; color: #D6AF36;
    font-variant-numeric: tabular-nums;
    letter-spacing: -1px; margin: 6px 0 2px;
    text-shadow: 0 0 24px rgba(214,175,54,0.3);
}
#rewirePowerZoneRoot .pz-session-status {
    font-size: 11px; color: var(--text-muted, #94a3b8); margin-bottom: 12px;
    font-weight: 600; text-transform: uppercase; letter-spacing: 1px;
}
#rewirePowerZoneRoot .pz-session-status.pz-running { color: #10B981; }
#rewirePowerZoneRoot .pz-session-btn {
    width: 100%; padding: 12px 18px;
    background: linear-gradient(135deg, #D6AF36 0%, #F59E0B 100%);
    color: #0a0a0a; border: none; border-radius: 10px;
    font-size: 13px; font-weight: 900; cursor: pointer;
    transition: transform 120ms ease, box-shadow 120ms ease;
    box-shadow: 0 4px 16px rgba(214,175,54,0.25); min-height: 44px;
}
#rewirePowerZoneRoot .pz-session-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 20px rgba(214,175,54,0.35); }

/* Dynamic Recommended Next Action Panel */
#rewirePowerZoneRoot .pz-panel--next { border-color: rgba(16,185,129,0.2); }
#rewirePowerZoneRoot .pz-next-card {
    display: flex; align-items: center; gap: 12px;
    padding: 14px; border-radius: 12px;
    background: linear-gradient(135deg, rgba(214,175,54,0.08) 0%, rgba(0,0,0,0.3) 100%);
    border: 1px solid rgba(214,175,54,0.2); margin-bottom: 12px;
}
#rewirePowerZoneRoot .pz-next-icon {
    width: 38px; height: 38px; border-radius: 10px; flex-shrink: 0;
    background: rgba(214,175,54,0.15); border: 1px solid rgba(214,175,54,0.3);
    display: flex; align-items: center; justify-content: center; font-size: 18px;
}
#rewirePowerZoneRoot .pz-next-label { font-size: 13px; font-weight: 800; color: #fff; }
#rewirePowerZoneRoot .pz-next-desc  { font-size: 11px; color: var(--text-muted, #94a3b8); margin-top: 2px; }
#rewirePowerZoneRoot .pz-next-queue { margin-bottom: 12px; }
#rewirePowerZoneRoot .pz-queue-label {
    font-size: 9px; font-weight: 800; color: var(--text-muted, #94a3b8);
    text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 6px;
}
#rewirePowerZoneRoot .pz-queue-item {
    font-size: 11px; color: var(--text-secondary, #cbd5e1); padding: 5px 0;
    border-bottom: 1px solid rgba(255,255,255,0.04);
}
#rewirePowerZoneRoot .pz-begin-btn {
    width: 100%; padding: 12px;
    background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
    border: none; border-radius: 10px; color: #0a0a0a;
    font-size: 13px; font-weight: 900; cursor: pointer;
    transition: transform 120ms ease, box-shadow 120ms ease;
    box-shadow: 0 4px 16px rgba(16,185,129,0.25); min-height: 44px;
}
#rewirePowerZoneRoot .pz-next-completed-state {
    text-align: center; padding: 16px 12px;
}

/* ── Philosophy Banner ── */
#rewirePowerZoneRoot .pz-philosophy-banner {
    display: flex; align-items: center; gap: 16px;
    padding: 16px 20px;
    background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.06);
    border-radius: 16px;
}
#rewirePowerZoneRoot .pz-phil-icon { font-size: 26px; flex-shrink: 0; }
#rewirePowerZoneRoot .pz-phil-text { font-size: 13px; color: var(--text-secondary, #cbd5e1); font-weight: 500; line-height: 1.5; }
#rewirePowerZoneRoot .pz-phil-text strong { color: #D6AF36; font-weight: 900; }
#rewirePowerZoneRoot .pz-phil-accent { display: block; font-size: 11px; color: var(--text-muted, #94a3b8); margin-top: 2px; font-style: italic; }

/* ── Modal Overlay & Card ── */
#rewirePowerZoneRoot .pz-modal-overlay {
    position: fixed; inset: 0; z-index: 9999;
    background: rgba(0,0,0,0.75); backdrop-filter: blur(8px);
    display: flex; align-items: center; justify-content: center; padding: 20px;
}
#rewirePowerZoneRoot .pz-modal-card {
    background: #0f172a; border: 1px solid rgba(255,255,255,0.15);
    border-radius: 20px; width: 100%; max-width: 480px; padding: 24px;
    box-shadow: 0 20px 50px rgba(0,0,0,0.5);
    animation: pzModalPop 0.25s cubic-bezier(0.16,1,0.3,1);
}
@keyframes pzModalPop { from { opacity: 0; transform: scale(0.94); } to { opacity: 1; transform: scale(1); } }
#rewirePowerZoneRoot .pz-modal-header {
    display: flex; align-items: center; gap: 14px; margin-bottom: 16px;
    border-bottom: 1px solid rgba(255,255,255,0.08); padding-bottom: 14px; position: relative;
}
#rewirePowerZoneRoot .pz-modal-icon { font-size: 28px; }
#rewirePowerZoneRoot .pz-modal-title { font-size: 16px; font-weight: 800; color: #fff; margin: 0; }
#rewirePowerZoneRoot .pz-modal-sub { font-size: 11px; color: #D6AF36; font-weight: 700; text-transform: uppercase; margin-top: 2px; }
#rewirePowerZoneRoot .pz-modal-close {
    position: absolute; right: 0; top: 0; background: transparent; border: none;
    color: var(--text-muted, #94a3b8); font-size: 24px; cursor: pointer; line-height: 1;
}
#rewirePowerZoneRoot .pz-modal-body { font-size: 13px; color: var(--text-secondary, #cbd5e1); line-height: 1.5; margin-bottom: 20px; }
#rewirePowerZoneRoot .pz-commitment-box {
    background: rgba(214,175,54,0.08); border: 1px solid rgba(214,175,54,0.25);
    border-radius: 12px; padding: 14px; margin: 14px 0;
}
#rewirePowerZoneRoot .pz-commitment-quote { font-size: 13px; color: #fff; font-style: italic; }
#rewirePowerZoneRoot .pz-modal-checkbox-label {
    display: flex; align-items: center; gap: 10px; cursor: pointer; font-size: 12px; font-weight: 600; color: #fff;
}
#rewirePowerZoneRoot .pz-modal-checkbox-label input { accent-color: #10B981; width: 18px; height: 18px; cursor: pointer; }
#rewirePowerZoneRoot .pz-modal-footer { display: flex; justify-content: flex-end; gap: 12px; }
#rewirePowerZoneRoot .pz-modal-cancel-btn {
    padding: 10px 18px; background: transparent; border: 1px solid rgba(255,255,255,0.15);
    color: var(--text-muted, #94a3b8); border-radius: 10px; font-weight: 700; cursor: pointer; font-size: 12px;
}
#rewirePowerZoneRoot .pz-modal-submit-btn {
    padding: 10px 20px; background: linear-gradient(135deg, #10B981 0%, #34D399 100%);
    border: none; color: #0a0a0a; border-radius: 10px; font-weight: 900; cursor: pointer; font-size: 12px;
    opacity: 0.5; pointer-events: none; transition: opacity 150ms ease;
}
#rewirePowerZoneRoot .pz-modal-submit-btn.pz-active { opacity: 1; pointer-events: auto; }

/* ── Responsive Rules ── */
@media (max-width: 992px) {
    #rewirePowerZoneRoot .pz-main-grid { grid-template-columns: 1fr; }
    #rewirePowerZoneRoot .pz-bottom-grid { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
    #rewirePowerZoneRoot .pz-command-header { flex-direction: column; align-items: flex-start; }
    #rewirePowerZoneRoot .pz-header-metrics { width: 100%; justify-content: space-between; }
    #rewirePowerZoneRoot .pz-metric-stat-card { flex: 1; min-width: 0; padding: 12px 10px; }
    #rewirePowerZoneRoot .pz-metric-ring-card { width: 100%; }
}
</style>

<script>
(function() {
'use strict';

const root = document.getElementById('rewirePowerZoneRoot');
if (!root) return;

// State holds in-memory dynamic state synced with server via UniversalToolManager
let currentState = {
    actions: <?php echo json_encode($controlActions); ?>,
    commitments: <?php echo json_encode($commitments); ?>,
    released_items: <?php echo json_encode($releasedItems); ?>
};

// Safe manager initialization
function getManager() {
    return (typeof window.UniversalToolManager !== 'undefined')
        ? new window.UniversalToolManager('power_zone', 'default')
        : (typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('power_zone', 'default') : null);
}

// Recalculates Focus Power Score dynamically and updates DOM
function updateCalculatedScore() {
    const actions = currentState.actions || [];
    const doneActions = actions.filter(a => a.done).length;
    const totalActions = actions.length;

    const screenTimeCommitted = !!(currentState.commitments && currentState.commitments.screen_time_sleep && currentState.commitments.screen_time_sleep.committed);
    const doneCommitments = screenTimeCommitted ? 1 : 0;
    const totalCommitments = 1;

    const totalUnits = totalActions + totalCommitments;
    const doneUnits = doneActions + doneCommitments;

    const scoreValEl = document.getElementById('pzScoreVal');
    const scoreBadgeEl = document.getElementById('pzScoreBadge');
    const ringProgressEl = root.querySelector('.pz-ring-progress');
    const executedStatEl = document.getElementById('pzExecutedStat');
    const progressTextEl = document.getElementById('pzExecProgressText');

    if (executedStatEl) executedStatEl.textContent = `${doneActions}/${totalActions}`;
    if (progressTextEl) progressTextEl.textContent = `${doneActions} of ${totalActions} done`;

    if (totalUnits === 0) {
        if (scoreValEl) scoreValEl.textContent = '--';
        if (scoreBadgeEl) {
            scoreBadgeEl.textContent = 'Collecting Data';
            scoreBadgeEl.style.background = '#94A3B822';
            scoreBadgeEl.style.color = '#94A3B8';
            scoreBadgeEl.style.borderColor = '#94A3B844';
        }
        if (ringProgressEl) {
            const circ = 2 * Math.PI * 42;
            ringProgressEl.style.strokeDashoffset = circ;
        }
        return;
    }

    const score = Math.round((doneUnits / totalUnits) * 100);

    let label = 'Needs Attention';
    let color = '#F87171';
    if (score >= 80) { label = 'Peak Performance'; color = '#D6AF36'; }
    else if (score >= 50) { label = 'Building Focus'; color = '#10B981'; }

    if (scoreValEl) scoreValEl.textContent = score;
    if (scoreBadgeEl) {
        scoreBadgeEl.textContent = label;
        scoreBadgeEl.style.background = color + '22';
        scoreBadgeEl.style.color = color;
        scoreBadgeEl.style.borderColor = color + '44';
    }

    if (ringProgressEl) {
        const circ = 2 * Math.PI * 42;
        const offset = circ * (1 - score / 100);
        ringProgressEl.style.stroke = color;
        ringProgressEl.style.strokeDashoffset = offset;
    }

    updateRecommendedNextAction();
}

// Dynamically updates Recommended Next Action based on incomplete execution tasks
function updateRecommendedNextAction() {
    const container = document.getElementById('pzNextActionCardContainer');
    if (!container) return;

    const actions = currentState.actions || [];
    const pending = actions.filter(a => !a.done);

    if (pending.length > 0) {
        const next = pending[0];
        const upNext = pending.slice(1);

        let queueHtml = '';
        if (upNext.length > 0) {
            queueHtml = `
                <div class="pz-next-queue">
                    <div class="pz-queue-label">UP NEXT</div>
                    ${upNext.map(u => `<div class="pz-queue-item">${u.icon || '•'} ${escapeHtml(u.text)}</div>`).join('')}
                </div>
            `;
        }

        container.innerHTML = `
            <div class="pz-next-card">
                <div class="pz-next-icon">${next.icon || '⚡'}</div>
                <div>
                    <div class="pz-next-label">${escapeHtml(next.text)}</div>
                    <div class="pz-next-desc">High Priority Controllable Action</div>
                </div>
            </div>
            ${queueHtml}
            <button class="pz-begin-btn" type="button" onclick="document.getElementById('pzStartSessionBtn').click()">
                Execute Now →
            </button>
        `;
    } else {
        container.innerHTML = `
            <div class="pz-next-completed-state">
                <div style="font-size:32px; margin-bottom:8px;">🎉</div>
                <div class="pz-next-label" style="color:#10B981;">All Actions Executed Today!</div>
                <div class="pz-next-desc" style="margin-top:4px;">You have completed all controllable execution items. Excellent focus.</div>
            </div>
        `;
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Save complete state to DB using UniversalToolManager
async function persistState() {
    const mgr = getManager();
    if (!mgr) return;
    try {
        const doneActions = (currentState.actions || []).filter(a => a.done).length;
        const totalActions = (currentState.actions || []).length;
        const screenTimeCommitted = !!(currentState.commitments && currentState.commitments.screen_time_sleep && currentState.commitments.screen_time_sleep.committed);
        const doneUnits = doneActions + (screenTimeCommitted ? 1 : 0);
        const totalUnits = totalActions + 1;
        const progress = totalUnits > 0 ? Math.round((doneUnits / totalUnits) * 100) : 0;

        await mgr.save(currentState, 'active', progress);
    } catch (err) {
        console.error('[Power Zone Persist Error]', err);
    }
}

// ── Checkbox Actions Listener ──
document.querySelectorAll('#pzActionsList .pz-action-row').forEach(row => {
    row.addEventListener('click', (e) => {
        e.preventDefault();
        const cb = row.querySelector('.pz-action-cb');
        const actId = row.dataset.id;
        if (!cb || !actId) return;

        cb.checked = !cb.checked;
        const check = row.querySelector('.pz-action-check');

        if (cb.checked) {
            row.classList.add('pz-action--done');
            if (check) check.textContent = '✓';
        } else {
            row.classList.remove('pz-action--done');
            if (check) check.textContent = '';
        }

        // Update in-memory state
        const act = (currentState.actions || []).find(a => String(a.id) === String(actId));
        if (act) {
            act.done = cb.checked;
        }

        updateCalculatedScore();
        persistState();
    });
});

// ── Release Zone Listener ──
const releaseBtn = document.getElementById('pzReleaseBtn');
const releaseInput = document.getElementById('pzReleaseInput');
const releasedTags = document.getElementById('pzReleasedTags');
const releaseCountBadge = document.getElementById('pzReleaseCountBadge');
const releasedStatEl = document.getElementById('pzReleasedCount');

if (releaseBtn && releaseInput) {
    releaseBtn.addEventListener('click', () => {
        const text = releaseInput.value.trim();
        if (!text) return;

        if (!currentState.released_items) currentState.released_items = [];
        currentState.released_items.push({
            id: 'rel_' + Date.now(),
            text: text,
            timestamp: Date.now()
        });

        // Remove empty state hint if present
        const emptyHint = document.getElementById('pzEmptyReleasedHint');
        if (emptyHint) emptyHint.remove();

        const tag = document.createElement('div');
        tag.className = 'pz-released-tag';
        tag.innerHTML = `<span>${escapeHtml(text)}</span><span class="pz-tag-check">✓</span>`;
        if (releasedTags) releasedTags.prepend(tag);

        const count = currentState.released_items.length;
        if (releaseCountBadge) releaseCountBadge.textContent = `${count} released`;
        if (releasedStatEl) releasedStatEl.textContent = count;

        releaseInput.value = '';
        persistState();
    });
}

// ── Screen Time Commitment Modal Handler ──
const screenTimeActionBtn = document.getElementById('pzBtnScreenTimeAction');
const screenTimeModal = document.getElementById('pzScreenTimeModal');
const modalCloseBtn = document.getElementById('pzModalCloseBtn');
const modalCancelBtn = document.getElementById('pzModalCancelBtn');
const modalSubmitBtn = document.getElementById('pzModalSubmitBtn');
const commitmentCheckbox = document.getElementById('pzCommitmentCheckbox');

if (screenTimeActionBtn && screenTimeModal) {
    screenTimeActionBtn.addEventListener('click', () => {
        screenTimeModal.style.display = 'flex';
    });

    const closeModal = () => { screenTimeModal.style.display = 'none'; };
    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
    if (modalCancelBtn) modalCancelBtn.addEventListener('click', closeModal);

    if (commitmentCheckbox && modalSubmitBtn) {
        commitmentCheckbox.addEventListener('change', () => {
            if (commitmentCheckbox.checked) {
                modalSubmitBtn.classList.add('pz-active');
            } else {
                modalSubmitBtn.classList.remove('pz-active');
            }
        });

        modalSubmitBtn.addEventListener('click', () => {
            if (!commitmentCheckbox.checked) return;

            if (!currentState.commitments) currentState.commitments = {};
            currentState.commitments.screen_time_sleep = {
                committed: true,
                text: 'I will take at least 7 hours of sleep daily.',
                timestamp: Date.now()
            };

            // Update UI row right component
            const rowRight = document.querySelector('#pzRowScreenTime .pz-inside-right');
            if (rowRight) {
                rowRight.innerHTML = `<span class="pz-committed-badge" id="pzScreenTimeBadge">Committed (7h Sleep) ✓</span>`;
            }

            closeModal();
            updateCalculatedScore();
            persistState();
        });
    }
}

// ── Deep Work Session Timer ──
const timerEl = document.getElementById('pzSessionTimer');
const statusEl = document.getElementById('pzSessionStatus');
const startBtn = document.getElementById('pzStartSessionBtn');
let sessionRunning = false;
let sessionSeconds = 5400; // 90 mins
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
            if (statusEl) { statusEl.textContent = 'In Deep Work Session'; statusEl.classList.add('pz-running'); }
            sessionInterval = setInterval(() => {
                if (sessionSeconds > 0) {
                    sessionSeconds--;
                    if (timerEl) timerEl.textContent = fmtTime(sessionSeconds);
                } else {
                    clearInterval(sessionInterval);
                    sessionRunning = false;
                    startBtn.textContent = '▶ Begin 90-Min Session';
                    if (statusEl) { statusEl.textContent = 'Session Complete!'; statusEl.classList.remove('pz-running'); }
                }
            }, 1000);
        } else {
            sessionRunning = false;
            clearInterval(sessionInterval);
            startBtn.textContent = '▶ Begin 90-Min Session';
            if (statusEl) { statusEl.textContent = 'Session paused'; statusEl.classList.remove('pz-running'); }
            sessionSeconds = 5400;
            if (timerEl) timerEl.textContent = '90:00';
        }
    });
}

// Initialize SVG score ring position on load
updateCalculatedScore();

})();
</script>
