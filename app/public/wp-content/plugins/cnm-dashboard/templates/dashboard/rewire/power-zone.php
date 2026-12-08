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
                <div class="pz-panel-title cnm-text-muted">I release these with peace.</div>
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
        <div class="pz-panel-header cnm-u-mb-4">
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
            <div class="pz-panel-eyebrow pz-eyebrow--gold cnm-mb-2">⚡ DEEP WORK SESSION</div>
            <div class="pz-session-timer" id="pzSessionTimer">90:00</div>
            <div class="pz-session-status" id="pzSessionStatus">Ready for 90-minute focus</div>
            <button class="pz-session-btn" id="pzStartSessionBtn" type="button">▶ Begin 90-Min Session</button>
        </div>

        <!-- Dynamic Recommended Next Action -->
        <div class="pz-panel pz-panel--next" id="pzNextActionPanel">
            <div class="pz-panel-eyebrow pz-eyebrow--green cnm-u-mb-2">→ RECOMMENDED NEXT ACTION</div>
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
                        <div class="cnm-fs-4xl cnm-u-mb-2">🎉</div>
                        <div class="pz-next-label cnm-u-color-emerald">All Actions Executed Today!</div>
                        <div class="pz-next-desc cnm-u-mt-1">You have completed all controllable execution items. Excellent focus.</div>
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
<div class="pz-modal-overlay cnm-u-hidden" id="pzScreenTimeModal">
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
<?php
$legacyPowerZoneBoot = [
    'actions'       => $controlActions ?? [],
    'commitments'   => $commitments ?? [],
    'releasedItems' => $releasedItems ?? [],
];
?>
<script id="cnmLegacyPowerZoneBoot" type="application/json"><?php echo wp_json_encode($legacyPowerZoneBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
