<?php
/**
 * REWIRE Mindset Logs Template (9.9/10 Hourly & Daily Quick-Log Edition)
 * Renders Learning Ledger (Hourly Mistake Logger), Daily Win Log, and Inner Critic Log.
 *
 * @var array $logs
 * @var array $prompts
 * @var int $studentId
 */

$criticLogs = is_array($logs['critic_logs'] ?? null) ? $logs['critic_logs'] : [];
$mistakes   = is_array($logs['learning_ledger'] ?? null) ? $logs['learning_ledger'] : [];
$dailyWins  = is_array($logs['daily_wins'] ?? null) ? $logs['daily_wins'] : [];

$criticNames = is_array($prompts['critic_suggested_names'] ?? null) ? $prompts['critic_suggested_names'] : [];
$errorTypes  = is_array($prompts['error_types'] ?? null) ? $prompts['error_types'] : [];
$revision    = (int) ($logs['revision'] ?? 1);
$todayYmd    = current_time('Y-m-d');
$todayDay    = current_time('l');
$plus3Ymd    = date('Y-m-d', strtotime($todayYmd . ' +3 days'));

$reqTabRaw = isset($_GET['tab']) ? sanitize_key((string) $_GET['tab']) : '';
$initialTab = in_array($reqTabRaw, ['critic', 'ledger', 'wins'], true) ? $reqTabRaw : 'critic';

// Precompute initial Learning Ledger stats
$ledgerTotal    = count($mistakes);
$ledgerReviewed = 0;
$ledgerDueNow   = 0;
$ledgerTypeCounts = [
    'A' => 0,
    'B' => 0,
    'C' => 0,
    'D' => 0,
];
foreach ($mistakes as $mItem) {
    $isRev = (($mItem['status'] ?? '') === 'reviewed');
    if ($isRev) {
        $ledgerReviewed++;
    } else {
        $rDate = (string) ($mItem['review_date'] ?? '');
        if ($rDate === '' || $rDate <= $todayYmd) {
            $ledgerDueNow++;
        }
    }
    $mTypeCode = strtoupper(trim((string) ($mItem['error_type'] ?? 'A')));
    if (isset($ledgerTypeCounts[$mTypeCode])) {
        $ledgerTypeCounts[$mTypeCode]++;
    } else {
        $ledgerTypeCounts['A']++;
    }
}
$ledgerPending        = max(0, $ledgerTotal - $ledgerReviewed);
$ledgerMarksReclaimed = $ledgerReviewed * 4;
$ledgerClosurePct     = $ledgerTotal > 0 ? (int) round(($ledgerReviewed / $ledgerTotal) * 100) : 0;

$ledgerDominantBadge = '4 Error Types';
if ($ledgerTotal > 0) {
    $topTypeKey = 'A';
    $topTypeVal = -1;
    foreach ($ledgerTypeCounts as $typeKey => $typeCnt) {
        if ($typeCnt > $topTypeVal) {
            $topTypeVal = $typeCnt;
            $topTypeKey = $typeKey;
        }
    }
    $ledgerDominantBadge = 'Top: Type ' . $topTypeKey;
}

$bugFunnelChartData = [
    'stages' => [
        ['label' => 'Captured Bugs',    'value' => $ledgerTotal,          'color' => '#38BDF8'],
        ['label' => 'Active Queue',     'value' => $ledgerPending,        'color' => '#F59E0B'],
        ['label' => 'Bugs Squashed',    'value' => $ledgerReviewed,       'color' => '#10B981'],
        ['label' => '+Marks Protected', 'value' => $ledgerMarksReclaimed, 'color' => '#A855F7'],
    ],
];

$bugDnaChartData = [
    'centerValue' => (string) $ledgerTotal,
    'centerLabel' => $ledgerTotal === 1 ? 'Bug Logged' : 'Bugs Logged',
    'slices'      => [
        ['label' => 'Type A Calc Rush',     'value' => $ledgerTypeCounts['A'], 'color' => '#F59E0B'],
        ['label' => 'Type B Concept Gap',   'value' => $ledgerTypeCounts['B'], 'color' => '#38BDF8'],
        ['label' => 'Type C Misread',       'value' => $ledgerTypeCounts['C'], 'color' => '#A855F7'],
        ['label' => 'Type D Time Pressure', 'value' => $ledgerTypeCounts['D'], 'color' => '#F43F5E'],
    ],
];

$bugClosureSublabel = $ledgerTotal === 0
    ? 'Log First Bug'
    : ($ledgerClosurePct >= 75 ? 'High Closure' : ($ledgerClosurePct >= 40 ? 'Closing Fast' : 'Queue Active'));
$bugClosureChartData = [
    'value'    => $ledgerClosurePct,
    'max'      => 100,
    'label'    => 'Squashed',
    'sublabel' => $bugClosureSublabel,
    'unit'     => '%',
    'accent'   => 'emerald',
];

// Precompute initial Critic stats
$criticTotal    = count($criticLogs);
$criticReframed = 0;
foreach ($criticLogs as $cItem) {
    if (trim((string) ($cItem['reframe'] ?? '')) !== '') {
        $criticReframed++;
    }
}
$latestCriticName = !empty($criticLogs[0]['critic_name']) ? (string) $criticLogs[0]['critic_name'] : 'None yet';
?>
<div class="cnm-rewire-container" id="cnm-rewire-logs-root" data-revision="<?php echo esc_attr((string) $revision); ?>" data-student-id="<?php echo esc_attr((string) $studentId); ?>" data-initial-tab="<?php echo esc_attr($initialTab); ?>" data-today-ymd="<?php echo esc_attr($todayYmd); ?>">
    <!-- Header -->
    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge" data-cnm-lex="rewire.logs.badge"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.badge', (int) $studentId, 'PRIVATE STUDY NOTEBOOK') : 'REWIRE · High-Frequency Evidence & Mistake Logs'); ?></div>
        <h1 data-cnm-lex="rewire.logs.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.title', (int) $studentId, 'Mistake & Study Notebook') : 'Mindset & Pattern Logs'); ?></h1>
        <p class="cnm-rewire-hero-lead" data-cnm-lex="rewire.logs.sub">
            <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.sub', (int) $studentId, 'Write down tricky mistakes so you never repeat them, reset stressful thoughts, and note daily wins.') : 'Fast, private evidence journals.'); ?>
        </p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <span><span class="cnm-rw-privacy-tag">[Private to student]</span> Your logs are strictly private and never shared without your explicit action.</span>
        </div>
    </div>

    <!-- 3-Card High-Signal Tool Switcher (Strict role="tablist" with only role="tab" buttons) -->
    <div class="cnm-rewire-nav-strip cnm-rw-tool-switcher" role="tablist" aria-label="Logs sections">
        <button type="button" class="cnm-rewire-tab-btn <?php echo $initialTab === 'critic' ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $initialTab === 'critic' ? 'true' : 'false'; ?>" aria-controls="section-critic" id="tab-critic" data-tab-key="critic">
            <span class="cnm-rw-tab-left">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                <span><span data-cnm-lex="rewire.logs.tab_critic"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.tab_critic', (int) $studentId, 'Negative Thought Reset') : 'Inner Critic Log'); ?></span> (<span id="tab-count-critic"><?php echo (int) $criticTotal; ?></span>)</span>
            </span>
            <span class="cnm-rw-tab-meta">
                <span class="cnm-rw-tab-pill">Reframe</span>
            </span>
        </button>

        <button type="button" class="cnm-rewire-tab-btn <?php echo $initialTab === 'ledger' ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $initialTab === 'ledger' ? 'true' : 'false'; ?>" aria-controls="section-ledger" id="tab-ledger" data-tab-key="ledger">
            <span class="cnm-rw-tab-left">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                <span><span data-cnm-lex="rewire.logs.tab_ledger"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.tab_ledger', (int) $studentId, 'Mistake Log') : 'Learning Ledger'); ?></span> (<span id="tab-count-ledger"><?php echo (int) $ledgerTotal; ?></span>)</span>
            </span>
            <span class="cnm-rw-tab-meta">
                <span class="cnm-rw-tab-pill" id="tab-pill-ledger"><?php echo $ledgerPending > 0 ? ((int) $ledgerPending . ' Open') : 'Hourly'; ?></span>
            </span>
        </button>

        <button type="button" class="cnm-rewire-tab-btn <?php echo $initialTab === 'wins' ? 'active' : ''; ?>" role="tab" aria-selected="<?php echo $initialTab === 'wins' ? 'true' : 'false'; ?>" aria-controls="section-wins" id="tab-wins" data-tab-key="wins">
            <span class="cnm-rw-tab-left">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.45 1-1 1H7"/><path d="M14 14.66V17c0 .55.45 1 1 1h2"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2z"/></svg>
                <span><span data-cnm-lex="rewire.logs.tab_wins"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.logs.tab_wins', (int) $studentId, "Today's Good Moments") : 'Daily Win Log'); ?></span> (<span id="tab-count-wins"><?php echo count($dailyWins); ?></span>)</span>
            </span>
            <span class="cnm-rw-tab-meta">
                <span class="cnm-rw-tab-pill">Daily</span>
            </span>
        </button>
    </div>

    <!-- Toast Notification -->
    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
        <span id="cnm-rewire-toast-text">Entry recorded successfully.</span>
    </div>

    <!-- Inline Conflict Banner -->
    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner" style="display: none; background: #2B1515; border: 1px solid #EF4444; border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; color: #FCA5A5; font-size: 14px;" role="alert">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span id="cnm-rewire-conflict-msg">Workspace was updated in another tab or session. Your local changes are preserved in draft.</span>
            </div>
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();" style="border-color: #EF4444; color: #FEE2E2; padding: 6px 14px; font-size: 13px;">
                Reload &amp; Reconcile
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 1: INNER CRITIC EXTERNALIZATION LOG -->
    <!-- ================================================================= -->
    <div id="section-critic" class="cnm-rewire-section" style="<?php echo $initialTab === 'critic' ? 'display: block;' : 'display: none;'; ?>" role="tabpanel" aria-labelledby="tab-critic">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">Inner Critic Externalization Log</h2>
                    <p class="cnm-rewire-card-sub">Separating the voice from the truth. By naming the critic, you strip away its authority and create objective distance.</p>
                </div>
            </div>

            <div class="cnm-rw-log-split">
                <!-- Left Column: Quick Externalization Form -->
                <form id="form-critic-entry" class="cnm-rw-quicklog-form">
                    <div class="cnm-rw-form-head">
                        <h3 class="cnm-rw-form-title">Log a Critic Moment</h3>
                        <span class="cnm-rw-speed-tag">15-Sec Reframe</span>
                    </div>

                    <!-- 1-tap thinking-trap chips with clean inline SVGs -->
                    <div class="cnm-rw-trap-block" id="cnmRwTrapChips">
                        <span class="cnm-rw-trap-label" id="cnmRwTrapLabel">1-Tap Starter: which thinking trap showed up?</span>
                        <div class="cnm-rw-trap-chips" role="group" aria-labelledby="cnmRwTrapLabel">
                            <button type="button" class="cnm-rw-chip" data-trap="rank" aria-pressed="false">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/></svg>
                                <span>Rank Catastrophizing</span>
                            </button>
                            <button type="button" class="cnm-rw-chip" data-trap="comparison" aria-pressed="false">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                                <span>Comparison Spiral</span>
                            </button>
                            <button type="button" class="cnm-rw-chip" data-trap="perfectionism" aria-pressed="false">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                <span>Perfectionism Freeze</span>
                            </button>
                            <button type="button" class="cnm-rw-chip" data-trap="tilt" aria-pressed="false">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="23 18 13.5 8.5 8.5 13.5 1 6"/><polyline points="17 18 23 18 23 12"/></svg>
                                <span>Post-Mock Tilt</span>
                            </button>
                        </div>
                        <p class="cnm-rw-trap-hint" id="cnmRwTrapHint" aria-live="polite">Tapping a chip only fills empty boxes with a starter you can rewrite in your own words.</p>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="critic-name-select" class="cnm-rewire-label">Critic's Name:</label>
                            <select id="critic-name-select" class="cnm-rewire-select" style="min-height: 44px;">
                                <?php foreach ($criticNames as $cn): ?>
                                    <option value="<?php echo esc_attr($cn['name']); ?>"><?php echo esc_html($cn['name'] . ' (' . $cn['meaning'] . ')'); ?></option>
                                <?php endforeach; ?>
                                <option value="Custom">Custom Name...</option>
                            </select>
                            <input type="text" id="critic-custom-name" class="cnm-rewire-input" placeholder="Type custom name..." style="display: none; margin-top: 8px; min-height: 44px;">
                        </div>
                        <div>
                            <label for="critic-trigger-input" class="cnm-rewire-label">When Did It Appear (Trigger)?</label>
                            <input type="text" id="critic-trigger-input" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Before starting mock or hard chapter">
                            <span class="cnm-draft-indicator" id="draft-ind-critic-trigger-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="critic-phrase-input" class="cnm-rewire-label">The Critic's Exact Phrase (Negative Script):</label>
                        <input type="text" id="critic-phrase-input" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. 'You are going to run out of time and fail.'">
                        <span class="cnm-draft-indicator" id="draft-ind-critic-phrase-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="critic-reframe-input" class="cnm-rewire-label">Anti-Critic Protocol Reframe (Acknowledge &rarr; Externalize &rarr; Refocus):</label>
                        <textarea id="critic-reframe-input" class="cnm-rewire-textarea" placeholder="e.g. 'Thanks for the feedback, Pappu, but that is not helpful right now. I am focusing on Question 1.'"></textarea>
                        <span class="cnm-draft-indicator" id="draft-ind-critic-reframe-input" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div id="critic-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-critic" class="cnm-rewire-btn cnm-rewire-btn-primary" style="width: 100%;">
                        Record Critic Entry
                    </button>
                </form>

                <!-- Right Column: Critic Telemetry + Live Filterable Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence" aria-live="polite" style="margin-bottom: 0;">
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwCriticTotal"><?php echo (int) $criticTotal; ?></span>
                            <span class="cnm-rw-win-cap">Moments Externalized</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwCriticReframed" style="color: #4ADE80;"><?php echo (int) $criticReframed; ?></span>
                            <span class="cnm-rw-win-cap">Reframed into Action</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwCriticLatest" style="font-size: 17px; line-height: 1.4;"><?php echo esc_html($latestCriticName); ?></span>
                            <span class="cnm-rw-win-cap">Latest Named Voice</span>
                        </div>
                    </div>

                    <div class="cnm-rw-feed-toolbar">
                        <div class="cnm-rw-feed-toolbar-top">
                            <h3 class="cnm-rw-feed-heading">Recent Externalization Entries</h3>
                            <input type="search" id="critic-search-input" class="cnm-rw-search-input" placeholder="Search phrase, trigger, or critic name..." aria-label="Search critic entries">
                        </div>
                    </div>

                    <div id="critic-entries-list" class="cnm-rewire-entry-list" data-no-i18n="1">
                        <?php if (empty($criticLogs)): ?>
                            <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-critic-msg">No critic moments logged yet. Tap a thinking-trap starter on the left whenever exam anxiety arises.</p>
                        <?php else: ?>
                            <?php foreach ($criticLogs as $c): ?>
                                <div class="cnm-rewire-entry-card" data-critic-card="1">
                                    <div class="cnm-rewire-entry-header">
                                        <span class="cnm-rewire-badge cnm-rewire-badge-critic"><?php echo esc_html($c['critic_name'] ?? 'The Critic'); ?></span>
                                        <span class="cnm-rewire-entry-date"><?php echo esc_html($c['logged_at'] ?? ''); ?></span>
                                    </div>
                                    <div style="color: #F87171; font-weight: 600; font-size: 14.5px; margin-bottom: 6px;">
                                        &ldquo;<?php echo esc_html($c['phrase'] ?? ''); ?>&rdquo;
                                    </div>
                                    <?php if (!empty($c['trigger'])): ?>
                                        <div style="color: #8E9CAE; font-size: 12.5px; margin-bottom: 8px;">
                                            <strong>Trigger:</strong> <?php echo esc_html($c['trigger']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($c['reframe'])): ?>
                                        <div style="background: rgba(16, 185, 129, 0.08); border-left: 3px solid #10B981; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #D1FAE5; font-size: 13px;">
                                            <strong>Reframe:</strong> <?php echo esc_html($c['reframe']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 2: THE LEARNING LEDGER (HOURLY MISTAKE LOGGER) -->
    <!-- ================================================================= -->
    <div id="section-ledger" class="cnm-rewire-section" style="<?php echo $initialTab === 'ledger' ? 'display: block;' : 'display: none;'; ?>" role="tabpanel" aria-labelledby="tab-ledger">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title" data-cnm-lex="rewire.ledger.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.ledger.title', (int) $studentId, 'Mistake Log') : 'The Learning Ledger: Hourly Mistake Logger'); ?></h2>
                    <p class="cnm-rewire-card-sub" data-cnm-lex="rewire.ledger.sub"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.ledger.sub', (int) $studentId, 'Record any question you got wrong, note the right method, and revise it in 3 days.') : 'Capture practice and mock errors in 10 seconds right as they happen.'); ?></p>
                </div>
            </div>

            <!-- Gamified Mode Only: Bug Tracker Telemetry Deck -->
            <section class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only" id="cnmBugTrackerCharts" aria-label="Bug Tracker Telemetry Deck" style="margin-bottom: 20px;">
                <div class="cnm-gchart-card">
                    <div class="cnm-gchart-head">
                        <span class="cnm-gchart-eyebrow">BUG RECOVERY FUNNEL</span>
                        <span class="cnm-gchart-badge" id="cnmBugFunnelBadge">+<?php echo (int) $ledgerMarksReclaimed; ?> Marks</span>
                    </div>
                    <div class="cnm-gchart-mount"
                         id="cnmBugFunnelChart"
                         data-cnm-chart="funnel-bars"
                         data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bugFunnelChartData, JSON_UNESCAPED_SLASHES)); ?>">
                    </div>
                </div>

                <div class="cnm-gchart-card">
                    <div class="cnm-gchart-head">
                        <span class="cnm-gchart-eyebrow">ERROR-TYPE BUG DNA</span>
                        <span class="cnm-gchart-badge" id="cnmBugDnaBadge"><?php echo esc_html($ledgerDominantBadge); ?></span>
                    </div>
                    <div class="cnm-gchart-mount"
                         id="cnmBugDnaChart"
                         data-cnm-chart="donut-ring"
                         data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bugDnaChartData, JSON_UNESCAPED_SLASHES)); ?>">
                    </div>
                </div>

                <div class="cnm-gchart-card">
                    <div class="cnm-gchart-head">
                        <span class="cnm-gchart-eyebrow">BUG SQUASH CLOSURE</span>
                        <span class="cnm-gchart-badge" id="cnmBugClosureBadge"><?php echo (int) $ledgerReviewed; ?> / <?php echo (int) $ledgerTotal; ?> Closed</span>
                    </div>
                    <div class="cnm-gchart-mount"
                         id="cnmBugClosureChart"
                         data-cnm-chart="radial-gauge"
                         data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($bugClosureChartData, JSON_UNESCAPED_SLASHES)); ?>">
                    </div>
                </div>
            </section>

            <div class="cnm-rw-log-split">
                <!-- Left Column: 10-Second Mistake Logger -->
                <form id="form-ledger-entry" class="cnm-rw-quicklog-form">
                    <div class="cnm-rw-form-head">
                        <h3 class="cnm-rw-form-title">Quick-Log a Mistake</h3>
                        <span class="cnm-rw-speed-tag">Hourly Tool &middot; 10s</span>
                    </div>

                    <!-- 1-Tap Subject Prefix Chips -->
                    <div class="cnm-rw-trap-block" style="margin-bottom: 12px;">
                        <span class="cnm-rw-trap-label">1. Tap Subject &amp; Error Pattern (Optional Fast Fill):</span>
                        <div class="cnm-rw-trap-chips" style="margin-bottom: 8px;" role="group" aria-label="Quick subject prefix">
                            <button type="button" class="cnm-rw-chip" data-ledger-subject-chip="Physics">Physics</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-subject-chip="Chemistry">Chemistry</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-subject-chip="Mathematics">Mathematics</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-subject-chip="Biology">Biology</button>
                        </div>
                        <div class="cnm-rw-trap-chips" role="group" aria-label="Quick mistake pattern starter">
                            <button type="button" class="cnm-rw-chip" data-ledger-starter="A">Type A: Sign / Calc Rush</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-starter="B">Type B: Concept / Formula</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-starter="C">Type C: Misread Stem</button>
                            <button type="button" class="cnm-rw-chip" data-ledger-starter="D">Type D: Time Pressure</button>
                        </div>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="ledger-subject" class="cnm-rewire-label">Subject &amp; Topic:</label>
                            <input type="text" id="ledger-subject" list="cnmRwLedgerChaptersList" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Physics · Rotational Motion">
                            <datalist id="cnmRwLedgerChaptersList">
                                <?php
                                $rwLedgerExam = (string) get_user_meta((int) get_current_user_id(), 'cnm_target_exam', true);
                                $rwCatalog = \CNM\Dashboard\Services\ChapterWeightageData::getEnrichedCatalogForExam($rwLedgerExam !== '' ? $rwLedgerExam : 'ALL');
                                foreach ($rwCatalog as $rwSubj => $rwClasses):
                                    foreach ($rwClasses as $rwCls => $rwChaps):
                                        foreach ($rwChaps as $rwCh):
                                            $rwVal = sprintf('%s · %s', $rwSubj, (string) $rwCh['clean_title']);
                                            $rwLbl = sprintf('%s (%s%s)', $rwCls, (string) $rwCh['weightage_label'], !empty($rwCh['yield_short']) ? ' · ' . $rwCh['yield_short'] : '');
                                ?>
                                    <option value="<?php echo esc_attr($rwVal); ?>" label="<?php echo esc_attr($rwLbl); ?>"></option>
                                <?php
                                        endforeach;
                                    endforeach;
                                endforeach;
                                ?>
                            </datalist>
                        </div>
                        <div>
                            <label for="ledger-error-type" class="cnm-rewire-label">Error Type:</label>
                            <select id="ledger-error-type" class="cnm-rewire-select" style="min-height: 44px;">
                                <option value="A">Type A: Calculation / Rushing Error</option>
                                <option value="B">Type B: Conceptual Gap</option>
                                <option value="C">Type C: Misreading / Interpretation</option>
                                <option value="D">Type D: Time Management / Pressure</option>
                            </select>
                        </div>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="ledger-source" class="cnm-rewire-label">Test / Problem Source:</label>
                            <input type="text" id="ledger-source" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Mock 4, Q.22 or Drill">
                        </div>
                        <div>
                            <label for="ledger-date" class="cnm-rewire-label">Date Logged:</label>
                            <input type="date" id="ledger-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo esc_attr($todayYmd); ?>">
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="ledger-root-cause" class="cnm-rewire-label">Root Cause Analysis (Why did this error happen?):</label>
                        <textarea id="ledger-root-cause" class="cnm-rewire-textarea" rows="2" required placeholder="e.g. Rushed the algebra and used the wrong sign; skipped writing the intermediate step."></textarea>
                        <span class="cnm-draft-indicator" id="draft-ind-ledger-root-cause" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="ledger-corrective-action" class="cnm-rewire-label">Corrective Action (What will I do to close this gap?):</label>
                        <input type="text" id="ledger-corrective-action" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Solve 5 torque balance problems with step-by-step sign checks.">
                        <span class="cnm-draft-indicator" id="draft-ind-ledger-corrective-action" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
                            <label for="ledger-review-date" class="cnm-rewire-label" style="margin-bottom: 0;">Spaced Review Date:</label>
                            <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                <button type="button" class="cnm-rw-preset-btn" data-review-offset="1">+1d Tomorrow</button>
                                <button type="button" class="cnm-rw-preset-btn is-active" data-review-offset="3">+3d Standard</button>
                                <button type="button" class="cnm-rw-preset-btn" data-review-offset="7">+7d Weekly</button>
                            </div>
                        </div>
                        <input type="date" id="ledger-review-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo esc_attr($plus3Ymd); ?>">
                    </div>

                    <div id="ledger-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-ledger" class="cnm-rewire-btn cnm-rewire-btn-primary" style="width: 100%;" data-cnm-lex="rewire.ledger.add_btn">
                        <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.ledger.add_btn', (int) $studentId, 'Save Mistake') : 'Record Mistake in Ledger'); ?>
                    </button>
                </form>

                <!-- Right Column: Ledger Telemetry + Filters + Mistake Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence" aria-live="polite" style="margin-bottom: 0;">
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwLedgerTotal"><?php echo (int) $ledgerTotal; ?></span>
                            <span class="cnm-rw-win-cap">Mistakes Captured</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwLedgerPending" style="color: #FBBF24;"><?php echo (int) $ledgerPending; ?></span>
                            <span class="cnm-rw-win-cap">Open for Review (<?php echo (int) $ledgerDueNow; ?> Due)</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwLedgerReviewed" style="color: #4ADE80;"><?php echo (int) $ledgerReviewed; ?></span>
                            <span class="cnm-rw-win-cap">Gaps Permanently Closed</span>
                        </div>
                    </div>

                    <div class="cnm-rw-feed-toolbar">
                        <div class="cnm-rw-feed-toolbar-top">
                            <h3 class="cnm-rw-feed-heading">Tracked Mistakes &amp; Reassessment</h3>
                            <input type="search" id="ledger-search-input" class="cnm-rw-search-input" placeholder="Search subject, root cause, or source..." aria-label="Search Learning Ledger">
                        </div>
                        <div class="cnm-rw-filter-row" role="group" aria-label="Filter Learning Ledger entries">
                            <button type="button" class="cnm-rw-filter-pill is-active" data-ledger-filter="all">All</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="due">Due Now</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="pending">Open</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="reviewed">Reviewed</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="type-a">Type A</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="type-b">Type B</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="type-c">Type C</button>
                            <button type="button" class="cnm-rw-filter-pill" data-ledger-filter="type-d">Type D</button>
                        </div>
                    </div>

                    <div id="ledger-entries-list" class="cnm-rewire-entry-list" data-no-i18n="1">
                        <?php if (empty($mistakes)): ?>
                            <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-ledger-msg">No mistakes logged yet. Every mistake logged on the left is a gap permanently closed.</p>
                        <?php else: ?>
                            <?php foreach ($mistakes as $m):
                                $typeCode = strtoupper((string) ($m['error_type'] ?? 'A'));
                                $isReviewed = (($m['status'] ?? '') === 'reviewed');
                                $revDateStr = (string) ($m['review_date'] ?? '');
                            ?>
                                <div class="cnm-rewire-entry-card"
                                     id="ledger-row-<?php echo esc_attr($m['id'] ?? ''); ?>"
                                     data-ledger-card="1"
                                     data-error-type="<?php echo esc_attr(strtolower($typeCode)); ?>"
                                     data-ledger-status="<?php echo $isReviewed ? 'reviewed' : 'pending_review'; ?>"
                                     data-review-date="<?php echo esc_attr($revDateStr); ?>">
                                    <div class="cnm-rewire-entry-header">
                                        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                            <span class="cnm-rewire-badge cnm-rewire-badge-error-<?php echo esc_attr(strtolower($typeCode)); ?>">
                                                Type <?php echo esc_html($typeCode); ?>
                                            </span>
                                            <strong style="color: #F4F7FC; font-size: 14px;"><?php echo esc_html($m['subject'] ?? ''); ?></strong>
                                            <?php if (!empty($m['source_name'])): ?>
                                                <span style="color: #8E9CAE; font-size: 12.5px;">(<?php echo esc_html($m['source_name']); ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                            <span class="cnm-rewire-entry-date">Review: <?php echo esc_html($revDateStr !== '' ? $revDateStr : 'Not set'); ?></span>
                                            <button type="button" class="cnm-rewire-btn <?php echo $isReviewed ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'; ?> btn-toggle-ledger-status" data-id="<?php echo esc_attr($m['id'] ?? ''); ?>" data-status="<?php echo $isReviewed ? 'pending_review' : 'reviewed'; ?>" style="min-height: 44px; min-width: 44px; padding: 6px 14px; font-size: 13px;">
                                                <?php echo $isReviewed ? '✓ Reviewed' : 'Mark Reviewed'; ?>
                                            </button>
                                        </div>
                                    </div>
                                    <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 6px;">
                                        <strong>Root Cause:</strong> <?php echo esc_html($m['root_cause'] ?? ''); ?>
                                    </div>
                                    <div style="background: rgba(242, 184, 75, 0.08); border-left: 3px solid #F2B84B; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #FEEBC8; font-size: 13px;">
                                        <strong>Corrective Action:</strong> <?php echo esc_html($m['corrective_action'] ?? ''); ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- LOG 3: THE DAILY WIN LOG (DAILY / HOURLY EVIDENCE LOGGER) -->
    <!-- ================================================================= -->
    <div id="section-wins" class="cnm-rewire-section" style="<?php echo $initialTab === 'wins' ? 'display: block;' : 'display: none;'; ?>" role="tabpanel" aria-labelledby="tab-wins">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">The Daily Win Log: Building Your Evidence Journal</h2>
                    <p class="cnm-rewire-card-sub">Tracking consistency over external results. Log a study win in 5 seconds after any focus block or at the end of your day.</p>
                </div>
            </div>

            <div class="cnm-rw-log-split">
                <!-- Left Column: 5-Second Daily Win Quick-Logger -->
                <form id="form-win-entry" class="cnm-rw-quicklog-form">
                    <div class="cnm-rw-form-head">
                        <h3 class="cnm-rw-form-title">Log Today's Wins</h3>
                        <span class="cnm-rw-speed-tag">Daily Tool &middot; 5s</span>
                    </div>

                    <!-- 1-Tap Quick-Win Starters -->
                    <div class="cnm-rw-trap-block" style="margin-bottom: 12px;">
                        <span class="cnm-rw-trap-label">1-Tap Quick Win Starter (or type your own below):</span>
                        <div class="cnm-rw-trap-chips" role="group" aria-label="Quick win starters">
                            <button type="button" class="cnm-rw-chip" data-win-starter="Completed full deep-work focus block without phone distractions.">Deep Focus Block</button>
                            <button type="button" class="cnm-rw-chip" data-win-starter="Started my study session on time as planned.">Started On Time</button>
                            <button type="button" class="cnm-rw-chip" data-win-starter="Logged and corrected my conceptual mistakes in the Learning Ledger.">Closed Ledger Gap</button>
                            <button type="button" class="cnm-rw-chip" data-win-starter="Showed up and completed my Minimum Viable Day (MVD) with patience.">Hit MVD Target</button>
                        </div>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="win-date" class="cnm-rewire-label">Date:</label>
                            <input type="date" id="win-date" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo esc_attr($todayYmd); ?>">
                        </div>
                        <div>
                            <label for="win-day" class="cnm-rewire-label">Day of Week (Auto-Synced):</label>
                            <input type="text" id="win-day" class="cnm-rewire-input" style="min-height: 44px;" value="<?php echo esc_attr($todayDay); ?>" readonly>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="win-effort" class="cnm-rewire-label">Primary Win #1 (Effort &middot; Required):</label>
                        <input type="text" id="win-effort" class="cnm-rewire-input" style="min-height: 44px;" required placeholder="e.g. Completed full study block for Math without phone checks.">
                        <span class="cnm-draft-indicator" id="draft-ind-win-effort" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="win-discipline" class="cnm-rewire-label">Win #2 (Discipline &middot; Optional):</label>
                            <input type="text" id="win-discipline" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Started morning session on time.">
                            <span class="cnm-draft-indicator" id="draft-ind-win-discipline" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                        </div>
                        <div>
                            <label for="win-learning" class="cnm-rewire-label">Win #3 (Learning &middot; Optional):</label>
                            <input type="text" id="win-learning" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Fixed wave optics error.">
                            <span class="cnm-draft-indicator" id="draft-ind-win-learning" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="win-persistence" class="cnm-rewire-label">Proof of Persistence (Optional):</label>
                        <input type="text" id="win-persistence" class="cnm-rewire-input" style="min-height: 44px;" placeholder="e.g. Showed up and completed my chosen MVD with patience.">
                        <span class="cnm-draft-indicator" id="draft-ind-win-persistence" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>

                    <div id="win-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-win" class="cnm-rewire-btn cnm-rewire-btn-primary" style="width: 100%;">
                        Record Daily Win
                    </button>
                </form>

                <!-- Right Column: Win-Day Evidence Counter + Filter Toolbar + Win Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence" id="cnmRwWinEvidence" aria-live="polite" style="margin-bottom: 0;">
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwWinDays">0</span>
                            <span class="cnm-rw-win-cap">Win days logged</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwWinWeek">0</span>
                            <span class="cnm-rw-win-cap">In the last 7 days</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwWinMonth">0</span>
                            <span class="cnm-rw-win-cap">In the last 30 days</span>
                        </div>
                        <p class="cnm-rw-win-note" id="cnmRwWinNote">Every logged day stays in your evidence journal. A gap never erases it.</p>
                    </div>

                    <div class="cnm-rw-feed-toolbar">
                        <div class="cnm-rw-feed-toolbar-top">
                            <h3 class="cnm-rw-feed-heading">Recent Daily Wins</h3>
                            <input type="search" id="win-search-input" class="cnm-rw-search-input" placeholder="Search wins by keyword or day..." aria-label="Search Daily Wins">
                        </div>
                    </div>

                    <div id="win-entries-list" class="cnm-rewire-entry-list" data-no-i18n="1">
                        <?php if (empty($dailyWins)): ?>
                            <p style="color: #7E8B9B; font-size: 13.5px;" id="empty-win-msg">No wins logged yet. Tap a 1-tap starter on the left or record your proof of persistence at the end of every study block.</p>
                        <?php else: ?>
                            <?php foreach ($dailyWins as $w): ?>
                                <div class="cnm-rewire-entry-card" data-win-card="1" data-win-date="<?php echo esc_attr((string) ($w['date'] ?? '')); ?>">
                                    <div class="cnm-rewire-entry-header">
                                        <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                                        <span class="cnm-rewire-entry-date"><?php echo esc_html(($w['day'] ?? '') . ' · ' . ($w['date'] ?? '')); ?></span>
                                    </div>
                                    <div style="font-size: 13.5px; line-height: 1.5; color: #BBC7D8;">
                                        <div><strong>Effort:</strong> <?php echo esc_html($w['win_effort'] ?? ''); ?></div>
                                        <?php if (!empty($w['win_discipline'])): ?>
                                            <div><strong>Discipline:</strong> <?php echo esc_html($w['win_discipline']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($w['win_learning'])): ?>
                                            <div><strong>Learning:</strong> <?php echo esc_html($w['win_learning']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($w['proof_persistence'])): ?>
                                            <div style="color: #34D399; margin-top: 4px;"><strong>Persistence:</strong> <?php echo esc_html($w['proof_persistence']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    const root = document.getElementById('cnm-rewire-logs-root');
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    const todayYmd = root ? (root.getAttribute('data-today-ymd') || '') : '';
    let currentRevision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    function escHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function generateActionId(prefix) {
        return (prefix || 'act_rw_log_') + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    function getPendingActionId(scope) {
        const k = `cnm_rewire_pending_act_${studentId}_${scope}`;
        let act = localStorage.getItem(k);
        if (!act) {
            act = generateActionId('act_' + scope + '_');
            localStorage.setItem(k, act);
        }
        return act;
    }

    function clearPendingActionId(scope) {
        try {
            localStorage.removeItem(`cnm_rewire_pending_act_${studentId}_${scope}`);
        } catch (e) {}
    }

    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) {
            msgEl.textContent = msg;
        }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function setInlineError(elId, msg) {
        const errEl = document.getElementById(elId);
        if (!errEl) return;
        if (msg) {
            errEl.textContent = msg;
            errEl.style.display = 'block';
        } else {
            errEl.textContent = '';
            errEl.style.display = 'none';
        }
    }

    function draftKey(fieldId) {
        return `cnm_rewire_draft_${studentId}_${fieldId}`;
    }

    function saveDraft(fieldId, val) {
        try {
            if (val && val.trim() !== '') {
                localStorage.setItem(draftKey(fieldId), val);
            } else {
                localStorage.removeItem(draftKey(fieldId));
            }
        } catch (e) {}
    }

    function clearDraft(fieldId) {
        try {
            localStorage.removeItem(draftKey(fieldId));
            const ind = document.getElementById('draft-ind-' + fieldId);
            if (ind) ind.style.display = 'none';
        } catch (e) {}
    }

    function restoreDraft(fieldId) {
        try {
            const saved = localStorage.getItem(draftKey(fieldId));
            const elem = document.getElementById(fieldId);
            if (saved && elem && saved !== elem.value) {
                elem.value = saved;
                const ind = document.getElementById('draft-ind-' + fieldId);
                if (ind) ind.style.display = 'block';
            }
        } catch (e) {}
    }

    const logScopeMap = {
        'critic-trigger-input': 'crit',
        'critic-phrase-input': 'crit',
        'critic-reframe-input': 'crit',
        'ledger-root-cause': 'ledger',
        'ledger-corrective-action': 'ledger',
        'win-effort': 'win',
        'win-discipline': 'win',
        'win-learning': 'win',
        'win-persistence': 'win'
    };

    Object.keys(logScopeMap).forEach(id => {
        restoreDraft(id);
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                saveDraft(id, el.value);
                clearPendingActionId(logScopeMap[id]);
            });
        }
    });

    ['critic-name-select', 'critic-custom-name'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('crit'));
            el.addEventListener('input', () => clearPendingActionId('crit'));
        }
    });
    ['ledger-date', 'ledger-subject', 'ledger-source', 'ledger-error-type', 'ledger-review-date'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('ledger'));
            el.addEventListener('input', () => clearPendingActionId('ledger'));
        }
    });
    ['win-date', 'win-day'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('win'));
            el.addEventListener('input', () => clearPendingActionId('win'));
        }
    });

    // Auto-sync #win-date -> #win-day
    const winDateEl = document.getElementById('win-date');
    const winDayEl = document.getElementById('win-day');
    const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    function syncWinDayFromDate() {
        if (!winDateEl || !winDayEl) return;
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(winDateEl.value || '');
        if (m) {
            const dt = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
            winDayEl.value = dayNames[dt.getUTCDay()] || winDayEl.value;
        }
    }
    if (winDateEl) {
        winDateEl.addEventListener('change', syncWinDayFromDate);
        winDateEl.addEventListener('input', syncWinDayFromDate);
    }

    // Mobile Drawer Focus-Trap and Escape Key Handling
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('cnmSidebar');
            const menuBtn = document.getElementById('menu');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                sidebar.classList.remove('active', 'open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                    menuBtn.focus();
                }
            }
        } else if (e.key === 'Tab') {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                const focusables = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        }
    });

    // Tab switching + URL ?tab= deep-linking + Studio & Sidebar subnav sync
    const tabBtns = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');

    function activateLogTab(tabKey, pushHistory) {
        const keyMap = { critic: 'tab-critic', ledger: 'tab-ledger', wins: 'tab-wins' };
        const btn = document.getElementById(keyMap[tabKey] || 'tab-critic');
        if (!btn) return;

        tabBtns.forEach(b => {
            b.classList.remove('active');
            b.setAttribute('aria-selected', 'false');
        });
        sections.forEach(s => { s.style.display = 'none'; });

        btn.classList.add('active');
        btn.setAttribute('aria-selected', 'true');
        const targetId = btn.getAttribute('aria-controls');
        const targetSection = document.getElementById(targetId);
        if (targetSection) {
            targetSection.style.display = 'block';
            if (tabKey === 'ledger' && window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
                const deck = document.getElementById('cnmBugTrackerCharts');
                if (deck) window.CNM_GAMIFIED_CHARTS.mountAll(deck);
            }
        }

        if (pushHistory && window.history && window.history.replaceState) {
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('tab', tabKey);
                window.history.replaceState({}, '', u.toString());
            } catch (err) {}
        }
    }

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            const k = btn.getAttribute('data-tab-key') || 'critic';
            activateLogTab(k, true);
        });
    });

    // Boot from URL ?tab= or #hash
    (function initTabFromUrl() {
        try {
            const u = new URL(window.location.href);
            const qTab = (u.searchParams.get('tab') || '').toLowerCase();
            const hTab = (window.location.hash || '').replace(/^#/, '').toLowerCase();
            if (['critic', 'ledger', 'wins'].includes(qTab)) {
                activateLogTab(qTab, false);
            } else if (['critic', 'ledger', 'wins'].includes(hTab)) {
                activateLogTab(hTab, false);
            }
        } catch (err) {}
    })();

    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3500);
        }
    }

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    // Critic custom name toggle
    const criticSelect = document.getElementById('critic-name-select');
    const criticCustom = document.getElementById('critic-custom-name');
    if (criticSelect && criticCustom) {
        criticSelect.addEventListener('change', () => {
            criticCustom.style.display = (criticSelect.value === 'Custom') ? 'block' : 'none';
        });
    }

    function updateCriticCounters() {
        const cards = document.querySelectorAll('#critic-entries-list .cnm-rewire-entry-card');
        const totalEl = document.getElementById('cnmRwCriticTotal');
        const tabCntEl = document.getElementById('tab-count-critic');
        if (totalEl) totalEl.textContent = String(cards.length);
        if (tabCntEl) tabCntEl.textContent = String(cards.length);
    }

    // Submit Critic Entry
    const formCritic = document.getElementById('form-critic-entry');
    if (formCritic) {
        formCritic.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('critic-inline-error', '');
            const btn = document.getElementById('btn-submit-critic');
            btn.disabled = true;

            const actionId = getPendingActionId('crit');
            const name = (criticSelect.value === 'Custom') ? criticCustom.value.trim() : criticSelect.value;
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                critic_name: name || 'The Critic',
                trigger: document.getElementById('critic-trigger-input').value,
                phrase: document.getElementById('critic-phrase-input').value,
                reframe: document.getElementById('critic-reframe-input').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/critic-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('crit');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('crit');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Critic moment logged.');
                    formCritic.reset();
                    ['critic-trigger-input', 'critic-phrase-input', 'critic-reframe-input'].forEach(clearDraft);
                    const list = document.getElementById('critic-entries-list');
                    const empty = document.getElementById('empty-critic-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.setAttribute('data-critic-card', '1');
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-critic">${escHtml(d.data.critic_name)}</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.logged_at)}</span>
                        </div>
                        <div style="color: #F87171; font-weight: 600; font-size: 14.5px; margin-bottom: 6px;">
                            &ldquo;${escHtml(d.data.phrase)}&rdquo;
                        </div>
                        ${d.data.trigger ? `<div style="color: #8E9CAE; font-size: 12.5px; margin-bottom: 8px;"><strong>Trigger:</strong> ${escHtml(d.data.trigger)}</div>` : ''}
                        ${d.data.reframe ? `<div style="background: rgba(16, 185, 129, 0.08); border-left: 3px solid #10B981; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #D1FAE5; font-size: 13px;"><strong>Reframe:</strong> ${escHtml(d.data.reframe)}</div>` : ''}
                    `;
                    list.insertBefore(card, list.firstChild);
                    updateCriticCounters();
                    if (d.data.reframe) {
                        const refEl = document.getElementById('cnmRwCriticReframed');
                        if (refEl) refEl.textContent = String((parseInt(refEl.textContent || '0', 10) || 0) + 1);
                    }
                    const latestEl = document.getElementById('cnmRwCriticLatest');
                    if (latestEl && d.data.critic_name) latestEl.textContent = d.data.critic_name;
                } else {
                    const errMsg = d.error || 'Failed to save critic entry.';
                    setInlineError('critic-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('critic-inline-error', 'Network error while saving critic entry.');
                showToast('Network error while saving critic entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Recompute Learning Ledger stats
    function updateLedgerCounters() {
        const cards = document.querySelectorAll('#ledger-entries-list .cnm-rewire-entry-card');
        let total = 0;
        let reviewed = 0;
        let due = 0;
        const typeCounts = { a: 0, b: 0, c: 0, d: 0 };
        cards.forEach(c => {
            total++;
            const st = c.getAttribute('data-ledger-status') || '';
            const rDate = c.getAttribute('data-review-date') || '';
            const errType = (c.getAttribute('data-error-type') || 'a').toLowerCase();
            if (Object.prototype.hasOwnProperty.call(typeCounts, errType)) {
                typeCounts[errType]++;
            } else {
                typeCounts.a++;
            }
            if (st === 'reviewed') {
                reviewed++;
            } else if (!rDate || !todayYmd || rDate <= todayYmd) {
                due++;
            }
        });
        const pending = Math.max(0, total - reviewed);
        const marksReclaimed = reviewed * 4;
        const closurePct = total > 0 ? Math.round((reviewed / total) * 100) : 0;
        const totEl = document.getElementById('cnmRwLedgerTotal');
        const pendEl = document.getElementById('cnmRwLedgerPending');
        const revEl = document.getElementById('cnmRwLedgerReviewed');
        const tabCnt = document.getElementById('tab-count-ledger');
        const tabPill = document.getElementById('tab-pill-ledger');
        if (totEl) totEl.textContent = String(total);
        if (pendEl) pendEl.textContent = `${pending}`;
        if (revEl) revEl.textContent = String(reviewed);
        if (tabCnt) tabCnt.textContent = String(total);
        if (tabPill) tabPill.textContent = pending > 0 ? `${pending} Open` : 'Hourly';

        // Sync Gamified Bug Tracker Telemetry Deck
        const deck = document.getElementById('cnmBugTrackerCharts');
        if (deck) {
            const funnelEl = document.getElementById('cnmBugFunnelChart');
            const dnaEl = document.getElementById('cnmBugDnaChart');
            const closureEl = document.getElementById('cnmBugClosureChart');
            const funnelBadge = document.getElementById('cnmBugFunnelBadge');
            const dnaBadge = document.getElementById('cnmBugDnaBadge');
            const closureBadge = document.getElementById('cnmBugClosureBadge');

            let topBadge = '4 Error Types';
            if (total > 0) {
                let topKey = 'a';
                let topVal = -1;
                ['a', 'b', 'c', 'd'].forEach(k => {
                    if (typeCounts[k] > topVal) {
                        topVal = typeCounts[k];
                        topKey = k;
                    }
                });
                topBadge = `Top: Type ${topKey.toUpperCase()}`;
            }

            if (funnelBadge) funnelBadge.textContent = `+${marksReclaimed} Marks`;
            if (dnaBadge) dnaBadge.textContent = topBadge;
            if (closureBadge) closureBadge.textContent = `${reviewed} / ${total} Closed`;

            if (funnelEl) {
                funnelEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    stages: [
                        { label: 'Captured Bugs', value: total, color: '#38BDF8' },
                        { label: 'Active Queue', value: pending, color: '#F59E0B' },
                        { label: 'Bugs Squashed', value: reviewed, color: '#10B981' },
                        { label: '+Marks Protected', value: marksReclaimed, color: '#A855F7' }
                    ]
                }));
            }
            if (dnaEl) {
                dnaEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    centerValue: String(total),
                    centerLabel: total === 1 ? 'Bug Logged' : 'Bugs Logged',
                    slices: [
                        { label: 'Type A Calc Rush', value: typeCounts.a, color: '#F59E0B' },
                        { label: 'Type B Concept Gap', value: typeCounts.b, color: '#38BDF8' },
                        { label: 'Type C Misread', value: typeCounts.c, color: '#A855F7' },
                        { label: 'Type D Time Pressure', value: typeCounts.d, color: '#F43F5E' }
                    ]
                }));
            }
            if (closureEl) {
                const sublabel = total === 0
                    ? 'Log First Bug'
                    : (closurePct >= 75 ? 'High Closure' : (closurePct >= 40 ? 'Closing Fast' : 'Queue Active'));
                closureEl.setAttribute('data-cnm-chart-data', JSON.stringify({
                    value: closurePct,
                    max: 100,
                    label: 'Squashed',
                    sublabel: sublabel,
                    unit: '%',
                    accent: 'emerald'
                }));
            }
            if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
                window.CNM_GAMIFIED_CHARTS.mountAll(deck);
            }
        }
    }

    // Submit Learning Ledger Entry
    const formLedger = document.getElementById('form-ledger-entry');
    if (formLedger) {
        formLedger.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('ledger-inline-error', '');
            const btn = document.getElementById('btn-submit-ledger');
            btn.disabled = true;

            const actionId = getPendingActionId('ledger');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('ledger-date').value,
                subject: document.getElementById('ledger-subject').value,
                source_name: document.getElementById('ledger-source').value,
                error_type: document.getElementById('ledger-error-type').value,
                root_cause: document.getElementById('ledger-root-cause').value,
                corrective_action: document.getElementById('ledger-corrective-action').value,
                review_date: document.getElementById('ledger-review-date').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('ledger');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('ledger');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Mistake logged in Learning Ledger.');
                    formLedger.reset();
                    ['ledger-root-cause', 'ledger-corrective-action'].forEach(clearDraft);
                    document.getElementById('ledger-date').value = '<?php echo esc_js($todayYmd); ?>';
                    document.getElementById('ledger-review-date').value = '<?php echo esc_js($plus3Ymd); ?>';
                    const list = document.getElementById('ledger-entries-list');
                    const empty = document.getElementById('empty-ledger-msg');
                    if (empty) empty.remove();
                    const typeLower = d.data.error_type ? String(d.data.error_type).toLowerCase() : 'a';
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.id = `ledger-row-${escHtml(d.data.id)}`;
                    card.setAttribute('data-ledger-card', '1');
                    card.setAttribute('data-error-type', typeLower);
                    card.setAttribute('data-ledger-status', 'pending_review');
                    card.setAttribute('data-review-date', String(d.data.review_date || ''));
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                <span class="cnm-rewire-badge cnm-rewire-badge-error-${escHtml(typeLower)}">Type ${escHtml(d.data.error_type)}</span>
                                <strong style="color: #F4F7FC; font-size: 14px;">${escHtml(d.data.subject)}</strong>
                                ${d.data.source_name ? `<span style="color: #8E9CAE; font-size: 12.5px;">(${escHtml(d.data.source_name)})</span>` : ''}
                            </div>
                            <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                <span class="cnm-rewire-entry-date">Review: ${escHtml(d.data.review_date)}</span>
                                <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary btn-toggle-ledger-status" data-id="${escHtml(d.data.id)}" data-status="reviewed" style="min-height: 44px; min-width: 44px; padding: 6px 14px; font-size: 13px;">Mark Reviewed</button>
                            </div>
                        </div>
                        <div style="font-size: 13.5px; color: #BBC7D8; margin-bottom: 6px;">
                            <strong>Root Cause:</strong> ${escHtml(d.data.root_cause)}
                        </div>
                        <div style="background: rgba(242, 184, 75, 0.08); border-left: 3px solid #F2B84B; padding: 8px 12px; border-radius: 0 6px 6px 0; color: #FEEBC8; font-size: 13px;">
                            <strong>Corrective Action:</strong> ${escHtml(d.data.corrective_action)}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    bindLedgerButtons();
                    updateLedgerCounters();
                } else {
                    const errMsg = d.error || 'Failed to save mistake entry.';
                    setInlineError('ledger-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('ledger-inline-error', 'Network error while saving mistake entry.');
                showToast('Network error while saving mistake entry.');
            } finally {
                btn.disabled = false;
            }
        });
    }

    // Toggle ledger status
    function bindLedgerButtons() {
        document.querySelectorAll('.btn-toggle-ledger-status').forEach(btn => {
            btn.onclick = async () => {
                const id = btn.getAttribute('data-id');
                const status = btn.getAttribute('data-status');
                const actionId = generateActionId('act_status_');
                try {
                    const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/learning-ledger/status`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce,
                            'X-Action-ID': actionId,
                            'X-Expected-Revision': String(currentRevision)
                        },
                        body: JSON.stringify({
                            action_id: actionId,
                            expected_revision: currentRevision,
                            entry_id: id,
                            status: status,
                            self_verified: (status === 'reviewed')
                        })
                    });
                    if (res.status === 409) {
                        showConflictBanner('Workspace was modified in another tab or session. Please reload to sync.');
                        return;
                    }
                    const d = await res.json();
                    if (d.success) {
                        if (d.data && d.data.revision) {
                            currentRevision = d.data.revision;
                        }
                        const isRev = (status === 'reviewed');
                        const isGamified = document.documentElement && document.documentElement.getAttribute('data-cnm-mode') === 'gamified';
                        btn.textContent = isRev ? (isGamified ? 'Bug Squashed' : 'Revised') : (isGamified ? 'Squash Bug (+90 XP)' : 'Mark as Revised');
                        btn.className = `cnm-rewire-btn ${isRev ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'} btn-toggle-ledger-status`;
                        btn.setAttribute('data-status', isRev ? 'pending_review' : 'reviewed');
                        const parentCard = btn.closest('.cnm-rewire-entry-card');
                        if (parentCard) {
                            parentCard.setAttribute('data-ledger-status', isRev ? 'reviewed' : 'pending_review');
                        }
                        updateLedgerCounters();
                        if (isRev && d.data && d.data.xp_event && d.data.xp_event.awarded) {
                            window.dispatchEvent(new CustomEvent('cnm:xp-awarded', {
                                detail: {
                                    xp_awarded: d.data.xp_event.xp_awarded,
                                    label: isGamified ? 'Bug Squashed!' : 'Mistake Revised',
                                    sfx_cue: d.data.xp_event.sfx_cue || 'bug_squash'
                                }
                            }));
                        }
                        showToast(isRev ? (isGamified ? 'Bug squashed and XP credited.' : 'Mistake marked as revised.') : 'Reopened for review.');
                    } else {
                        showToast('Failed to update status: ' + (d.error || 'Server error'));
                    }
                } catch (e) {
                    showToast('Network error while updating status.');
                }
            };
        });
    }
    bindLedgerButtons();

    // Submit Daily Win Entry
    const formWin = document.getElementById('form-win-entry');
    if (formWin) {
        formWin.addEventListener('submit', async (e) => {
            e.preventDefault();
            setInlineError('win-inline-error', '');
            const btn = document.getElementById('btn-submit-win');
            btn.disabled = true;

            const actionId = getPendingActionId('win');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                date: document.getElementById('win-date').value,
                day: document.getElementById('win-day').value,
                win_effort: document.getElementById('win-effort').value,
                win_discipline: document.getElementById('win-discipline').value,
                win_learning: document.getElementById('win-learning').value,
                proof_persistence: document.getElementById('win-persistence').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/win-log`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const d = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('win');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload.');
                } else if (d.success) {
                    clearPendingActionId('win');
                    if (d.data && d.data.revision) {
                        currentRevision = d.data.revision;
                    }
                    showToast('Daily win recorded.');
                    formWin.reset();
                    ['win-effort', 'win-discipline', 'win-learning', 'win-persistence'].forEach(clearDraft);
                    document.getElementById('win-date').value = '<?php echo esc_js($todayYmd); ?>';
                    document.getElementById('win-day').value = '<?php echo esc_js($todayDay); ?>';
                    const list = document.getElementById('win-entries-list');
                    const empty = document.getElementById('empty-win-msg');
                    if (empty) empty.remove();
                    const card = document.createElement('div');
                    card.className = 'cnm-rewire-entry-card';
                    card.setAttribute('data-win-card', '1');
                    card.setAttribute('data-win-date', String((d.data && d.data.date) || ''));
                    card.innerHTML = `
                        <div class="cnm-rewire-entry-header">
                            <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                            <span class="cnm-rewire-entry-date">${escHtml(d.data.day)} · ${escHtml(d.data.date)}</span>
                        </div>
                        <div style="font-size: 13.5px; line-height: 1.5; color: #BBC7D8;">
                            <div><strong>Effort:</strong> ${escHtml(d.data.win_effort)}</div>
                            ${d.data.win_discipline ? `<div><strong>Discipline:</strong> ${escHtml(d.data.win_discipline)}</div>` : ''}
                            ${d.data.win_learning ? `<div><strong>Learning:</strong> ${escHtml(d.data.win_learning)}</div>` : ''}
                            ${d.data.proof_persistence ? `<div style="color: #34D399; margin-top: 4px;"><strong>Persistence:</strong> ${escHtml(d.data.proof_persistence)}</div>` : ''}
                        </div>
                    `;
                    list.insertBefore(card, list.firstChild);
                    const tabCntWin = document.getElementById('tab-count-wins');
                    if (tabCntWin) {
                        const allWinCards = document.querySelectorAll('#win-entries-list .cnm-rewire-entry-card');
                        tabCntWin.textContent = String(allWinCards.length);
                    }
                    document.dispatchEvent(new CustomEvent('cnm-rw-wins-changed', { detail: { added: true } }));
                } else {
                    const errMsg = d.error || 'Failed to save win log.';
                    setInlineError('win-inline-error', errMsg);
                    showToast('Error: ' + errMsg);
                }
            } catch (err) {
                setInlineError('win-inline-error', 'Network error while saving win log.');
                showToast('Network error while saving win log.');
            } finally {
                btn.disabled = false;
            }
        });
    }
})();
</script>

<script>
/* Wave 2 + 9.9/10 Quick-Log Starters, Spaced Review Presets, Live Filters & Win-Day Counter */
(function () {
    'use strict';

    // 1. Thinking-trap chips (Inner Critic)
    var traps = {
        rank: {
            trigger: 'Thinking about my final rank or result',
            phrase: "If this mock goes badly, my whole rank is finished.",
            reframe: "One paper is one data point, not my final rank. What I control right now is the next question."
        },
        comparison: {
            trigger: "Seeing a friend's score or a topper's post",
            phrase: "Everyone else is ahead of me.",
            reframe: "Their path is not my scoreboard. I compare me-today with me-last-week."
        },
        perfectionism: {
            trigger: 'Right before starting a hard chapter or question',
            phrase: "If I can't do it perfectly, there's no point starting.",
            reframe: "Done imperfectly beats not started. I will give it a rough 10-minute first attempt."
        },
        tilt: {
            trigger: 'Right after seeing a mock test result',
            phrase: "I'm just not good enough for this.",
            reframe: "This score shows me which marks to recover next. I will log three mistakes in my Learning Ledger."
        }
    };
    var fieldMap = { trigger: 'critic-trigger-input', phrase: 'critic-phrase-input', reframe: 'critic-reframe-input' };
    var starters = [];
    Object.keys(traps).forEach(function (k) {
        Object.keys(fieldMap).forEach(function (f) { starters.push(traps[k][f]); });
    });
    var chipWrap = document.getElementById('cnmRwTrapChips');
    var hint = document.getElementById('cnmRwTrapHint');
    if (chipWrap) {
        var chips = Array.prototype.slice.call(chipWrap.querySelectorAll('[data-trap]'));
        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var t = traps[chip.getAttribute('data-trap')];
                if (!t) { return; }
                var filled = 0;
                Object.keys(fieldMap).forEach(function (f) {
                    var el = document.getElementById(fieldMap[f]);
                    if (!el) { return; }
                    var cur = (el.value || '').trim();
                    if (cur === '' || starters.indexOf(cur) !== -1) {
                        el.value = t[f];
                        el.dispatchEvent(new Event('input', { bubbles: true }));
                        filled++;
                    }
                });
                chips.forEach(function (c) {
                    var on = c === chip;
                    c.classList.toggle('is-active', on);
                    c.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                if (hint) {
                    hint.textContent = filled > 0
                        ? 'Starter added. Rewrite it in your own words before you save.'
                        : 'Your own words are already there, so nothing was replaced.';
                }
                var reframe = document.getElementById(fieldMap.reframe);
                if (reframe) { reframe.focus(); }
            });
        });
        var formCritic = document.getElementById('form-critic-entry');
        if (formCritic) {
            formCritic.addEventListener('reset', function () {
                chips.forEach(function (c) { c.classList.remove('is-active'); c.setAttribute('aria-pressed', 'false'); });
            });
        }
    }

    // 2. Learning Ledger 1-Tap Subject Prefix Chips & Error Starters
    var subjInput = document.getElementById('ledger-subject');
    document.querySelectorAll('[data-ledger-subject-chip]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!subjInput) return;
            var subj = btn.getAttribute('data-ledger-subject-chip') || '';
            var cur = subjInput.value.trim();
            if (cur === '' || /^(Physics|Chemistry|Mathematics|Biology)\s*·?\s*$/i.test(cur)) {
                subjInput.value = subj + ' · ';
            } else if (!cur.toLowerCase().startsWith(subj.toLowerCase())) {
                subjInput.value = subj + ' · ' + cur.replace(/^(Physics|Chemistry|Mathematics|Biology)\s*·\s*/i, '');
            }
            subjInput.dispatchEvent(new Event('input', { bubbles: true }));
            subjInput.focus();
        });
    });

    var ledgerStarters = {
        A: {
            root: 'Rushed the calculation/sign conversion without writing the intermediate step.',
            fix: 'Re-solve 5 similar problems writing every sign and unit explicitly.'
        },
        B: {
            root: 'Conceptual or formula recall gap on the core chapter principle.',
            fix: 'Review the concept note and solve 4 untimed application questions.'
        },
        C: {
            root: 'Misread the question stem / overlooked a key constraint (NOT / units / graph axis).',
            fix: 'Underline given constraints and target quantity before starting any calculation.'
        },
        D: {
            root: 'Spent too long stuck on one step under time pressure instead of skipping and returning.',
            fix: 'Apply the 90-second move-on rule and practice a timed 15-minute mini-drill.'
        }
    };
    var ledgerStarterValues = [];
    Object.keys(ledgerStarters).forEach(function (k) {
        ledgerStarterValues.push(ledgerStarters[k].root, ledgerStarters[k].fix);
    });
    document.querySelectorAll('[data-ledger-starter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var code = btn.getAttribute('data-ledger-starter') || 'A';
            var tpl = ledgerStarters[code];
            if (!tpl) return;
            var typeSel = document.getElementById('ledger-error-type');
            var rootEl = document.getElementById('ledger-root-cause');
            var fixEl = document.getElementById('ledger-corrective-action');
            if (typeSel) {
                typeSel.value = code;
                typeSel.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (rootEl && (rootEl.value.trim() === '' || ledgerStarterValues.indexOf(rootEl.value.trim()) !== -1)) {
                rootEl.value = tpl.root;
                rootEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (fixEl && (fixEl.value.trim() === '' || ledgerStarterValues.indexOf(fixEl.value.trim()) !== -1)) {
                fixEl.value = tpl.fix;
                fixEl.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    });

    // Spaced Review Date Presets (+1d, +3d, +7d)
    document.querySelectorAll('[data-review-offset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var days = parseInt(btn.getAttribute('data-review-offset') || '3', 10);
            var revInput = document.getElementById('ledger-review-date');
            if (!revInput) return;
            var d = new Date();
            d.setDate(d.getDate() + days);
            var yyyy = d.getFullYear();
            var mm = String(d.getMonth() + 1).padStart(2, '0');
            var dd = String(d.getDate()).padStart(2, '0');
            revInput.value = yyyy + '-' + mm + '-' + dd;
            revInput.dispatchEvent(new Event('change', { bubbles: true }));
            document.querySelectorAll('[data-review-offset]').forEach(function (b) {
                b.classList.toggle('is-active', b === btn);
            });
        });
    });

    // 3. Daily Win 1-Tap Starters
    document.querySelectorAll('[data-win-starter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var text = btn.getAttribute('data-win-starter') || '';
            var effortEl = document.getElementById('win-effort');
            if (effortEl) {
                effortEl.value = text;
                effortEl.dispatchEvent(new Event('input', { bubbles: true }));
                effortEl.focus();
            }
        });
    });

    // 4. Live Filtering on Learning Ledger, Critic Feed & Daily Wins
    var activeLedgerFilter = 'all';
    var ledgerSearchInput = document.getElementById('ledger-search-input');
    var rootEl = document.getElementById('cnm-rewire-logs-root');
    var todayStr = rootEl ? (rootEl.getAttribute('data-today-ymd') || '') : '';

    function filterLedgerCards() {
        var q = (ledgerSearchInput ? ledgerSearchInput.value : '').trim().toLowerCase();
        document.querySelectorAll('#ledger-entries-list .cnm-rewire-entry-card').forEach(function (card) {
            var st = card.getAttribute('data-ledger-status') || 'pending_review';
            var errType = card.getAttribute('data-error-type') || 'a';
            var rDate = card.getAttribute('data-review-date') || '';
            var show = true;
            if (activeLedgerFilter === 'pending') show = (st !== 'reviewed');
            else if (activeLedgerFilter === 'reviewed') show = (st === 'reviewed');
            else if (activeLedgerFilter === 'due') show = (st !== 'reviewed' && (!rDate || !todayStr || rDate <= todayStr));
            else if (activeLedgerFilter.indexOf('type-') === 0) show = ('type-' + errType === activeLedgerFilter);
            if (show && q !== '') {
                show = (card.textContent || '').toLowerCase().indexOf(q) !== -1;
            }
            card.style.display = show ? '' : 'none';
        });
    }

    document.querySelectorAll('[data-ledger-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeLedgerFilter = btn.getAttribute('data-ledger-filter') || 'all';
            document.querySelectorAll('[data-ledger-filter]').forEach(function (b) {
                b.classList.toggle('is-active', b === btn);
            });
            filterLedgerCards();
        });
    });
    if (ledgerSearchInput) {
        ledgerSearchInput.addEventListener('input', filterLedgerCards);
    }

    var criticSearchInput = document.getElementById('critic-search-input');
    if (criticSearchInput) {
        criticSearchInput.addEventListener('input', function () {
            var q = criticSearchInput.value.trim().toLowerCase();
            document.querySelectorAll('#critic-entries-list .cnm-rewire-entry-card').forEach(function (card) {
                card.style.display = (q === '' || (card.textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    var winSearchInput = document.getElementById('win-search-input');
    if (winSearchInput) {
        winSearchInput.addEventListener('input', function () {
            var q = winSearchInput.value.trim().toLowerCase();
            document.querySelectorAll('#win-entries-list .cnm-rewire-entry-card').forEach(function (card) {
                card.style.display = (q === '' || (card.textContent || '').toLowerCase().indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    // 5. Win-day evidence counter
    var daysEl = document.getElementById('cnmRwWinDays');
    var weekEl = document.getElementById('cnmRwWinWeek');
    var monthEl = document.getElementById('cnmRwWinMonth');
    var noteEl = document.getElementById('cnmRwWinNote');
    var box = document.getElementById('cnmRwWinEvidence');

    function toUtcDay(str) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(str || ''));
        return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) / 86400000 : null;
    }
    function compute() {
        var list = document.getElementById('win-entries-list');
        if (!list) { return { days: 0, week: 0, month: 0 }; }
        var seen = {};
        list.querySelectorAll('[data-win-date]').forEach(function (el) {
            var day = toUtcDay(el.getAttribute('data-win-date'));
            if (day !== null) { seen[day] = true; }
        });
        var days = Object.keys(seen).map(Number);
        var now = new Date();
        var today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000;
        var week = days.filter(function (d) { return d <= today && d > today - 7; }).length;
        var month = days.filter(function (d) { return d <= today && d > today - 30; }).length;
        return { days: days.length, week: week, month: month };
    }
    function paint(celebrate) {
        var s = compute();
        if (daysEl) { daysEl.textContent = String(s.days); }
        if (weekEl) { weekEl.textContent = String(s.week); }
        if (monthEl) { monthEl.textContent = String(s.month); }
        if (noteEl) {
            noteEl.textContent = celebrate
                ? 'Win logged. That is one more piece of real evidence in your journal.'
                : (s.days === 0
                    ? 'Log your first win today. Small wins count.'
                    : 'Every logged day stays in your evidence journal. A gap never erases it.');
        }
        if (celebrate && box) {
            box.classList.remove('is-celebrating');
            void box.offsetWidth;
            box.classList.add('is-celebrating');
        }
    }
    document.addEventListener('cnm-rw-wins-changed', function () { paint(true); });
    paint(false);
})();
</script>
