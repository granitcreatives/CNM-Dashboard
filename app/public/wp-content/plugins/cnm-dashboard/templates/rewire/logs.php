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
    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-radius-ctrl cnm-pad-card-sm cnm-u-mb-5 cnm-text-error cnm-fs-base" role="alert">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2">
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span id="cnm-rewire-conflict-msg">Workspace was updated in another tab or session. Your local changes are preserved in draft.</span>
            </div>
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary cnm-bc-error cnm-text-error cnm-pad-btn-sm cnm-fs-md" onclick="window.location.reload();">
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
                            <select id="critic-name-select" class="cnm-rewire-select cnm-u-minh-44">
                                <?php foreach ($criticNames as $cn): ?>
                                    <option value="<?php echo esc_attr($cn['name']); ?>"><?php echo esc_html($cn['name'] . ' (' . $cn['meaning'] . ')'); ?></option>
                                <?php endforeach; ?>
                                <option value="Custom">Custom Name...</option>
                            </select>
                            <input type="text" id="critic-custom-name" class="cnm-rewire-input cnm-u-hidden cnm-u-mt-2 cnm-u-minh-44" placeholder="Type custom name...">
                        </div>
                        <div>
                            <label for="critic-trigger-input" class="cnm-rewire-label">When Did It Appear (Trigger)?</label>
                            <input type="text" id="critic-trigger-input" class="cnm-rewire-input cnm-u-minh-44" placeholder="e.g. Before starting mock or hard chapter">
                            <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-critic-trigger-input">Draft recovered</span>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="critic-phrase-input" class="cnm-rewire-label">The Critic's Exact Phrase (Negative Script):</label>
                        <input type="text" id="critic-phrase-input" class="cnm-rewire-input cnm-u-minh-44" required placeholder="e.g. 'You are going to run out of time and fail.'">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-critic-phrase-input">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="critic-reframe-input" class="cnm-rewire-label">Anti-Critic Protocol Reframe (Acknowledge &rarr; Externalize &rarr; Refocus):</label>
                        <textarea id="critic-reframe-input" class="cnm-rewire-textarea" placeholder="e.g. 'Thanks for the feedback, Pappu, but that is not helpful right now. I am focusing on Question 1.'"></textarea>
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-critic-reframe-input">Draft recovered</span>
                    </div>

                    <div id="critic-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-critic" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-w-full">
                        Record Critic Entry
                    </button>
                </form>

                <!-- Right Column: Critic Telemetry + Live Filterable Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence cnm-u-mb-0" aria-live="polite">
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwCriticTotal"><?php echo (int) $criticTotal; ?></span>
                            <span class="cnm-rw-win-cap">Moments Externalized</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num cnm-text-success" id="cnmRwCriticReframed"><?php echo (int) $criticReframed; ?></span>
                            <span class="cnm-rw-win-cap">Reframed into Action</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num cnm-fs-lg cnm-u-leading-14" id="cnmRwCriticLatest"><?php echo esc_html($latestCriticName); ?></span>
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
                            <p id="empty-critic-msg" class="cnm-u-color-muted cnm-fs-md">No critic moments logged yet. Tap a thinking-trap starter on the left whenever exam anxiety arises.</p>
                        <?php else: ?>
                            <?php foreach ($criticLogs as $c): ?>
                                <div class="cnm-rewire-entry-card" data-critic-card="1">
                                    <div class="cnm-rewire-entry-header">
                                        <span class="cnm-rewire-badge cnm-rewire-badge-critic"><?php echo esc_html($c['critic_name'] ?? 'The Critic'); ?></span>
                                        <span class="cnm-rewire-entry-date"><?php echo esc_html($c['logged_at'] ?? ''); ?></span>
                                    </div>
                                    <div class="cnm-u-text-error cnm-u-font-semi cnm-fs-base cnm-mb-2">
                                        &ldquo;<?php echo esc_html($c['phrase'] ?? ''); ?>&rdquo;
                                    </div>
                                    <?php if (!empty($c['trigger'])): ?>
                                        <div class="cnm-u-color-muted cnm-fs-sm cnm-u-mb-2">
                                            <strong>Trigger:</strong> <?php echo esc_html($c['trigger']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($c['reframe'])): ?>
                                        <div class="cnm-bg-success-soft cnm-border-l-success cnm-pad-btn-sm cnm-radius-md cnm-u-color-emerald cnm-fs-md">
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
            <section class="cnm-gchart-grid cnm-gchart-grid--3 cnm-gamified-only cnm-u-mb-5" id="cnmBugTrackerCharts" aria-label="Bug Tracker Telemetry Deck">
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
                    <div class="cnm-rw-trap-block cnm-u-mb-3">
                        <span class="cnm-rw-trap-label">1. Tap Subject &amp; Error Pattern (Optional Fast Fill):</span>
                        <div class="cnm-rw-trap-chips cnm-u-mb-2" role="group" aria-label="Quick subject prefix">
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
                            <input type="text" id="ledger-subject" list="cnmRwLedgerChaptersList" class="cnm-rewire-input cnm-u-minh-44" required placeholder="e.g. Physics · Rotational Motion">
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
                            <select id="ledger-error-type" class="cnm-rewire-select cnm-u-minh-44">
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
                            <input type="text" id="ledger-source" class="cnm-rewire-input cnm-u-minh-44" placeholder="e.g. Mock 4, Q.22 or Drill">
                        </div>
                        <div>
                            <label for="ledger-date" class="cnm-rewire-label">Date Logged:</label>
                            <input type="date" id="ledger-date" class="cnm-rewire-input cnm-u-minh-44" value="<?php echo esc_attr($todayYmd); ?>">
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="ledger-root-cause" class="cnm-rewire-label">Root Cause Analysis (Why did this error happen?):</label>
                        <textarea id="ledger-root-cause" class="cnm-rewire-textarea" rows="2" required placeholder="e.g. Rushed the algebra and used the wrong sign; skipped writing the intermediate step."></textarea>
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-ledger-root-cause">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="ledger-corrective-action" class="cnm-rewire-label">Corrective Action (What will I do to close this gap?):</label>
                        <input type="text" id="ledger-corrective-action" class="cnm-rewire-input cnm-u-minh-44" required placeholder="e.g. Solve 5 torque balance problems with step-by-step sign checks.">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-ledger-corrective-action">Draft recovered</span>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-mb-2">
                            <label for="ledger-review-date" class="cnm-rewire-label cnm-u-mb-0">Spaced Review Date:</label>
                            <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                <button type="button" class="cnm-rw-preset-btn" data-review-offset="1">+1d Tomorrow</button>
                                <button type="button" class="cnm-rw-preset-btn is-active" data-review-offset="3">+3d Standard</button>
                                <button type="button" class="cnm-rw-preset-btn" data-review-offset="7">+7d Weekly</button>
                            </div>
                        </div>
                        <input type="date" id="ledger-review-date" class="cnm-rewire-input cnm-u-minh-44" value="<?php echo esc_attr($plus3Ymd); ?>">
                    </div>

                    <div id="ledger-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-ledger" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-w-full" data-cnm-lex="rewire.ledger.add_btn">
                        <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.ledger.add_btn', (int) $studentId, 'Save Mistake') : 'Record Mistake in Ledger'); ?>
                    </button>
                </form>

                <!-- Right Column: Ledger Telemetry + Filters + Mistake Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence cnm-u-mb-0" aria-live="polite">
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num" id="cnmRwLedgerTotal"><?php echo (int) $ledgerTotal; ?></span>
                            <span class="cnm-rw-win-cap">Mistakes Captured</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num cnm-u-text-warning" id="cnmRwLedgerPending"><?php echo (int) $ledgerPending; ?></span>
                            <span class="cnm-rw-win-cap">Open for Review (<?php echo (int) $ledgerDueNow; ?> Due)</span>
                        </div>
                        <div class="cnm-rw-win-stat">
                            <span class="cnm-rw-win-num cnm-text-success" id="cnmRwLedgerReviewed"><?php echo (int) $ledgerReviewed; ?></span>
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
                            <p id="empty-ledger-msg" class="cnm-u-color-muted cnm-fs-md">No mistakes logged yet. Every mistake logged on the left is a gap permanently closed.</p>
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
                                        <div class="cnm-u-flex cnm-u-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                            <span class="cnm-rewire-badge cnm-rewire-badge-error-<?php echo esc_attr(strtolower($typeCode)); ?>">
                                                Type <?php echo esc_html($typeCode); ?>
                                            </span>
                                            <strong class="cnm-u-color-primary cnm-fs-base"><?php echo esc_html($m['subject'] ?? ''); ?></strong>
                                            <?php if (!empty($m['source_name'])): ?>
                                                <span class="cnm-u-color-muted cnm-fs-sm">(<?php echo esc_html($m['source_name']); ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                            <span class="cnm-rewire-entry-date">Review: <?php echo esc_html($revDateStr !== '' ? $revDateStr : 'Not set'); ?></span>
                                            <button type="button" class="cnm-rewire-btn <?php echo $isReviewed ? 'cnm-rewire-btn-ghost' : 'cnm-rewire-btn-secondary'; ?> btn-toggle-ledger-status cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn-sm cnm-fs-md" data-id="<?php echo esc_attr($m['id'] ?? ''); ?>" data-status="<?php echo $isReviewed ? 'pending_review' : 'reviewed'; ?>">
                                                <?php echo $isReviewed ? '✓ Reviewed' : 'Mark Reviewed'; ?>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="cnm-fs-md cnm-text-secondary cnm-mb-2">
                                        <strong>Root Cause:</strong> <?php echo esc_html($m['root_cause'] ?? ''); ?>
                                    </div>
                                    <div class="cnm-bg-gold-tint cnm-border-l-gold cnm-pad-btn-sm cnm-radius-md cnm-text-gold-strong cnm-fs-md">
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
                    <div class="cnm-rw-trap-block cnm-u-mb-3">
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
                            <input type="date" id="win-date" class="cnm-rewire-input cnm-u-minh-44" value="<?php echo esc_attr($todayYmd); ?>">
                        </div>
                        <div>
                            <label for="win-day" class="cnm-rewire-label">Day of Week (Auto-Synced):</label>
                            <input type="text" id="win-day" class="cnm-rewire-input cnm-u-minh-44" value="<?php echo esc_attr($todayDay); ?>" readonly>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="win-effort" class="cnm-rewire-label">Primary Win #1 (Effort &middot; Required):</label>
                        <input type="text" id="win-effort" class="cnm-rewire-input cnm-u-minh-44" required placeholder="e.g. Completed full study block for Math without phone checks.">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-win-effort">Draft recovered</span>
                    </div>

                    <div class="cnm-rw-2col-grid">
                        <div>
                            <label for="win-discipline" class="cnm-rewire-label">Win #2 (Discipline &middot; Optional):</label>
                            <input type="text" id="win-discipline" class="cnm-rewire-input cnm-u-minh-44" placeholder="e.g. Started morning session on time.">
                            <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-win-discipline">Draft recovered</span>
                        </div>
                        <div>
                            <label for="win-learning" class="cnm-rewire-label">Win #3 (Learning &middot; Optional):</label>
                            <input type="text" id="win-learning" class="cnm-rewire-input cnm-u-minh-44" placeholder="e.g. Fixed wave optics error.">
                            <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-win-learning">Draft recovered</span>
                        </div>
                    </div>

                    <div class="cnm-rewire-form-group">
                        <label for="win-persistence" class="cnm-rewire-label">Proof of Persistence (Optional):</label>
                        <input type="text" id="win-persistence" class="cnm-rewire-input cnm-u-minh-44" placeholder="e.g. Showed up and completed my chosen MVD with patience.">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-win-persistence">Draft recovered</span>
                    </div>

                    <div id="win-inline-error" class="cnm-rw-inline-error" role="alert"></div>

                    <button type="submit" id="btn-submit-win" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-w-full">
                        Record Daily Win
                    </button>
                </form>

                <!-- Right Column: Win-Day Evidence Counter + Filter Toolbar + Win Feed -->
                <div class="cnm-rw-feed-col">
                    <div class="cnm-rw-win-evidence cnm-u-mb-0" id="cnmRwWinEvidence" aria-live="polite">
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
                            <p id="empty-win-msg" class="cnm-u-color-muted cnm-fs-md">No wins logged yet. Tap a 1-tap starter on the left or record your proof of persistence at the end of every study block.</p>
                        <?php else: ?>
                            <?php foreach ($dailyWins as $w): ?>
                                <div class="cnm-rewire-entry-card" data-win-card="1" data-win-date="<?php echo esc_attr((string) ($w['date'] ?? '')); ?>">
                                    <div class="cnm-rewire-entry-header">
                                        <span class="cnm-rewire-badge cnm-rewire-badge-win">★ Win</span>
                                        <span class="cnm-rewire-entry-date"><?php echo esc_html(($w['day'] ?? '') . ' · ' . ($w['date'] ?? '')); ?></span>
                                    </div>
                                    <div class="cnm-fs-md cnm-leading-normal cnm-text-secondary">
                                        <div><strong>Effort:</strong> <?php echo esc_html($w['win_effort'] ?? ''); ?></div>
                                        <?php if (!empty($w['win_discipline'])): ?>
                                            <div><strong>Discipline:</strong> <?php echo esc_html($w['win_discipline']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($w['win_learning'])): ?>
                                            <div><strong>Learning:</strong> <?php echo esc_html($w['win_learning']); ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($w['proof_persistence'])): ?>
                                            <div class="cnm-u-text-success cnm-u-mt-1"><strong>Persistence:</strong> <?php echo esc_html($w['proof_persistence']); ?></div>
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
<?php
$rewireLogsBoot = [
    'todayYmd' => (string) ($todayYmd ?? ''),
    'plus3Ymd' => (string) ($plus3Ymd ?? ''),
    'todayDay' => (string) ($todayDay ?? ''),
];
?>
<script id="cnmRewireLogsBoot" type="application/json"><?php echo wp_json_encode($rewireLogsBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-widgets.js', 'cnm-rewire-widgets');
}
?>
