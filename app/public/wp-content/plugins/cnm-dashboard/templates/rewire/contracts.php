<?php
/**
 * REWIRE Slice 7: Study Contracts workspace.
 * Circle of Control worksheet, study-pattern bug tracker, and opt-in mentor snapshot sharing.
 *
 * @var array $payload
 * @var int   $studentId
 */

$circle    = is_array($payload['circle_of_control'] ?? null) ? $payload['circle_of_control'] : [];
$worries   = is_array($circle['worries'] ?? null) ? $circle['worries'] : [];
$bugs      = is_array($payload['study_bugs'] ?? null) ? $payload['study_bugs'] : [];
$shares    = is_array($payload['mentor_shares'] ?? null) ? $payload['mentor_shares'] : [];
$mentor    = is_array($payload['assigned_mentor'] ?? null) ? $payload['assigned_mentor'] : null;
$revision  = (int) ($payload['revision'] ?? 1);
$sectionLabels = [
    'circle_of_control' => 'Circle of Control worksheet',
    'study_bugs'        => 'Study pattern bugs',
    'learning_ledger'   => 'Learning Ledger entries',
    'daily_wins'        => 'Daily Win Log',
    'mvd'               => 'My Minimum Viable Day plan (without private notes)',
];
$bucketLabels = ['control' => 'I control this', 'influence' => 'I can influence this', 'outside' => 'Outside my control'];
$statusLabels = ['open' => 'Open', 'watching' => 'Watching', 'resolved' => 'Resolved'];

$activeSharesCount = 0;
foreach ($shares as $shItem) {
    if (($shItem['status'] ?? '') === 'shared') {
        $activeSharesCount++;
    }
}
?>
<div class="cnm-rewire-container" id="cnm-rewire-contracts-root" data-rewire7-root="1"
     data-revision="<?php echo esc_attr((string) $revision); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>">

    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge">REWIRE &middot; Study Contracts &amp; Patterns</div>
        <h1>Study Contracts: Circle of Control &amp; Patterns</h1>
        <p class="cnm-rewire-hero-lead">
            Sort what is in your hands from what is not, track recurring study-pattern bugs and the workarounds you try,
            and, only if you choose, share a frozen copy with your assigned mentor.
        </p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg class="cnm-rw-svg-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span><span class="cnm-rw-privacy-tag">[Private to student]</span> Nothing here is shared with a mentor unless you press Share.</span>
        </div>
    </div>

    <!-- 3-Pod Live Study Contract Telemetry Strip -->
    <section class="cnm-rw-contract-summary" id="cnmRwContractSummaryStrip" aria-label="Study contract overview">
        <button type="button" class="cnm-rw-summary-pod is-active" id="cnmRwPodCircle" data-jump-tab="tab-circle">
            <span class="cnm-rw-summary-eyebrow">1. Circle of Control</span>
            <strong class="cnm-rw-summary-val" id="cnmRwPodCircleVal">0 actionable</strong>
            <span class="cnm-rw-summary-sub" id="cnmRwPodCircleSub">0 next steps ready &middot; 0 outside noise</span>
        </button>
        <button type="button" class="cnm-rw-summary-pod" id="cnmRwPodBugs" data-jump-tab="tab-bugs">
            <span class="cnm-rw-summary-eyebrow">2. Study Pattern Bugs</span>
            <strong class="cnm-rw-summary-val" id="cnmRwPodBugsVal">0 open</strong>
            <span class="cnm-rw-summary-sub" id="cnmRwPodBugsSub">0 watching &middot; 0 resolved</span>
        </button>
        <button type="button" class="cnm-rw-summary-pod" id="cnmRwPodShare" data-jump-tab="tab-share">
            <span class="cnm-rw-summary-eyebrow">3. Mentor Snapshots</span>
            <strong class="cnm-rw-summary-val" id="cnmRwPodShareVal" data-active-shares="<?php echo esc_attr((string) $activeSharesCount); ?>">
                <?php echo $activeSharesCount > 0 ? esc_html($activeSharesCount . ' active shared') : 'Private (0 shared)'; ?>
            </strong>
            <span class="cnm-rw-summary-sub" id="cnmRwPodShareSub">
                <?php echo $mentor ? 'Assigned: ' . esc_html($mentor['display_name'] ?? 'Mentor') : 'No mentor assigned yet'; ?>
            </span>
        </button>
    </section>

    <div class="cnm-rewire-nav-strip" role="tablist" aria-label="Study contract sections">
        <button type="button" class="cnm-rewire-tab-btn active" role="tab" aria-selected="true" tabindex="0" aria-controls="section-circle" id="tab-circle">Circle of Control</button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" tabindex="-1" aria-controls="section-bugs" id="tab-bugs">Study Pattern Bugs (<span id="cnmRwTabBugsCount"><?php echo count($bugs); ?></span>)</button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" tabindex="-1" aria-controls="section-share" id="tab-share">Share with Mentor</button>
    </div>

    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <span id="cnm-rewire-toast-text">Saved.</span>
    </div>

    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner cnm-u-hidden" role="alert">
        <span id="cnm-rewire-conflict-msg">This page is out of date. Your typed text is kept as a draft.</span>
        <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();">Reload &amp; Reconcile</button>
    </div>

    <!-- ============================ CIRCLE OF CONTROL ============================ -->
    <div id="section-circle" class="cnm-rewire-section" role="tabpanel" aria-labelledby="tab-circle">
        <div class="cnm-rewire-card" id="tab-panel-circle">
            <div class="cnm-rw-card-head-flex">
                <div>
                    <h2 class="cnm-rewire-card-title">Circle of Control worksheet</h2>
                    <p class="cnm-rewire-card-sub">Write each worry once, place it in a circle, and note one small step you can take. Skip anything that is not useful.</p>
                </div>
                <span id="cnmRwCircleDirtyBadge" class="cnm-rw-dirty-pill cnm-u-hidden" role="status" aria-live="polite">
                    Unsaved changes &mdash; press Save worksheet
                </span>
            </div>

            <!-- Wave 2: 1-Tap Study Contract Starter Chips -->
            <div class="cnm-rw-starter-chips cnm-contract-starter-chips cnm-mt-3 cnm-mb-4 cnm-bg-inset cnm-border-dashed cnm-radius-md cnm-pad-card-sm" id="cnmContractStarterChips" aria-label="1-Tap Study Contract Starter Chips">
                <span class="cnm-rw-preset-label cnm-fs-sm cnm-u-font-bold cnm-u-text-gold cnm-uppercase cnm-tracking-wider cnm-u-block cnm-u-mb-2">💡 1-Tap Starter Chips (Circle of Control):</span>
                <div class="cnm-rw-preset-chips cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="circle"
                            data-worry="Phone notifications breaking my Physics focus"
                            data-bucket="control"
                            data-step="Keep phone in another room during 25m focus sprint."
                           >
                        + Phone notifications breaking my Physics focus
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="circle"
                            data-worry="Comparing my mock score with classmates"
                            data-bucket="outside"
                            data-step="Focus strictly on my 1-slip autopsy and next 5 DPP marks."
                           >
                        + Comparing my mock score with classmates
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="circle"
                            data-worry="Postponing tough numericals until night"
                            data-bucket="control"
                            data-step="Solve 3 tough numericals as my primary move at 10 AM."
                           >
                        + Postponing tough numericals until night
                    </button>
                </div>
            </div>

            <!-- Wave 2: live Circle-of-Control split (reads the rows below; updates as you edit) -->
            <div class="cnm-rw-coc-split" id="cnmRwCocSplit" aria-live="polite">
                <div class="cnm-rw-coc-rings" aria-hidden="true">
                    <span class="cnm-rw-coc-ring cnm-rw-coc-ring--outer"></span>
                    <span class="cnm-rw-coc-ring cnm-rw-coc-ring--inner"></span>
                </div>
                <div class="cnm-rw-coc-cols">
                    <div class="cnm-rw-coc-col cnm-rw-coc-col--in">
                        <span class="cnm-rw-coc-num" id="cnmRwCocInside">0</span>
                        <span class="cnm-rw-coc-cap">Inside my execution</span>
                        <span class="cnm-rw-coc-detail" id="cnmRwCocInsideDetail">0 control &middot; 0 influence</span>
                    </div>
                    <div class="cnm-rw-coc-col cnm-rw-coc-col--out">
                        <span class="cnm-rw-coc-num" id="cnmRwCocOutside">0</span>
                        <span class="cnm-rw-coc-cap">External noise to drop</span>
                        <span class="cnm-rw-coc-detail" id="cnmRwCocStepDetail">0 small next steps written</span>
                    </div>
                </div>
                <div class="cnm-rw-coc-bar" role="img" id="cnmRwCocBar" aria-label="Share of worries inside your control">
                    <span class="cnm-rw-coc-bar-in cnm-w-0" id="cnmRwCocBarIn"></span>
                </div>
                <p class="cnm-rw-coc-note" id="cnmRwCocNote">Add a worry below to see your split.</p>
            </div>

            <div class="cnm-rw7-worry-header cnm-u-hidden" id="cnmRwWorryHeader" aria-hidden="true"<?php echo empty($worries) ? '' : ''; ?>>
                <span>1. Worry or Study Friction</span>
                <span>2. Control Circle</span>
                <span>3. One Small Next Step</span>
                <span>Action</span>
            </div>

            <div id="rw7-empty-worries" class="cnm-rw-empty-callout cnm-u-hidden"<?php echo !empty($worries) ? '' : ''; ?>>
                <p>No worries listed yet. Click <strong>+ Add a worry</strong> below to sort what is in your hands from external exam noise.</p>
            </div>

            <div id="rw7-worry-list" class="cnm-rw7-worry-list">
                <?php foreach ($worries as $w): ?>
                    <div class="cnm-rw7-worry-row">
                        <input type="text" class="cnm-rewire-input rw7-w-text" aria-label="Worry" maxlength="300" placeholder="e.g. Mock score dropped in Organic Chemistry" value="<?php echo esc_attr($w['text'] ?? ''); ?>">
                        <select class="cnm-rewire-select rw7-w-bucket" aria-label="Which circle">
                            <?php foreach ($bucketLabels as $bk => $bl): ?>
                                <option value="<?php echo esc_attr($bk); ?>" <?php selected(($w['bucket'] ?? 'control'), $bk); ?>><?php echo esc_html($bl); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" class="cnm-rewire-input rw7-w-step" aria-label="One small next step" maxlength="300" placeholder="One small next step" value="<?php echo esc_attr($w['next_step'] ?? ''); ?>">
                        <button type="button" class="cnm-rewire-btn cnm-rewire-btn-ghost rw7-w-remove" aria-label="Remove this worry">Remove</button>
                    </div>
                <?php endforeach; ?>
            </div>

            <button type="button" id="btn-add-worry" class="cnm-rewire-btn cnm-rewire-btn-secondary">+ Add a worry</button>

            <div class="cnm-rewire-form-group cnm-mt-4">
                <label for="circle-reflection" class="cnm-rewire-label">What do I want to focus on first?</label>
                <textarea id="circle-reflection" class="cnm-rewire-textarea" maxlength="2000" placeholder="e.g. Solve 15 NCERT-based questions on the one chapter I can control today..."><?php echo esc_textarea($circle['reflection'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-circle-reflection">Draft recovered</span>
            </div>

            <div class="cnm-rw-card-footer-actions">
                <button type="button" id="btn-save-circle" class="cnm-rewire-btn cnm-rewire-btn-primary">Save worksheet</button>
            </div>
        </div>
    </div>

    <!-- ============================ STUDY PATTERN BUGS ============================ -->
    <div id="section-bugs" class="cnm-rewire-section cnm-u-hidden" role="tabpanel" aria-labelledby="tab-bugs">
        <div class="cnm-rewire-card" id="tab-panel-bugs">
            <h2 class="cnm-rewire-card-title">Study pattern bug tracker</h2>
            <p class="cnm-rewire-card-sub">A bug is a repeatable pattern, not a flaw in you. Name it, note what sets it off, and try a workaround.</p>

            <!-- Wave 2: 1-Tap Study Bug Starter Chips -->
            <div class="cnm-rw-starter-chips cnm-contract-starter-chips cnm-mt-3 cnm-mb-4 cnm-bg-inset cnm-border-dashed cnm-radius-md cnm-pad-card-sm" id="cnmContractStarterChipsBugs" aria-label="1-Tap Study Bug Starter Chips">
                <span class="cnm-rw-preset-label cnm-fs-sm cnm-u-font-bold cnm-u-text-gold cnm-uppercase cnm-tracking-wider cnm-u-block cnm-u-mb-2">💡 1-Tap Starter Chips (Study Pattern Bugs):</span>
                <div class="cnm-rw-preset-chips cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="bugs"
                            data-pattern="Phone notifications breaking my Physics focus"
                            data-trigger="Mid-problem resistance or notification vibration"
                            data-workaround="Leave phone outside study area during focus block."
                           >
                        + Phone notifications breaking my Physics focus
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="bugs"
                            data-pattern="Comparing my mock score with classmates"
                            data-trigger="Chat group score discussions after test"
                            data-workaround="Mute group until evening; run personal autopsy first."
                           >
                        + Comparing my mock score with classmates
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip cnm-u-minh-44 cnm-pad-btn-sm cnm-fs-md cnm-text-left cnm-u-cursor-pointer"
                            data-target-tab="bugs"
                            data-pattern="Postponing tough numericals until night"
                            data-trigger="Cognitive fatigue in the evening making numericals feel impossible"
                            data-workaround="Do numericals in first 45 minutes of morning study."
                           >
                        + Postponing tough numericals until night
                    </button>
                </div>
            </div>

            <!-- Wave 2: Study-bug squash rate meter (computed from your tracked bugs) -->
            <div class="cnm-rw-squash" id="cnmRwSquashMeter" aria-live="polite">
                <div class="cnm-rw-squash-head">
                    <span class="cnm-rw-squash-title">Study-Bug Squash Rate</span>
                    <strong class="cnm-rw-squash-pct" id="cnmRwSquashPct">0%</strong>
                </div>
                <div class="cnm-rw-squash-bar" aria-hidden="true">
                    <span class="cnm-rw-squash-seg cnm-rw-squash-seg--resolved cnm-w-0" id="cnmRwSquashResolvedBar"></span>
                    <span class="cnm-rw-squash-seg cnm-rw-squash-seg--watching cnm-w-0" id="cnmRwSquashWatchingBar"></span>
                </div>
                <div class="cnm-rw-squash-legend">
                    <span><i class="cnm-rw-dot cnm-rw-dot--resolved"></i> Resolved <strong id="cnmRwSquashResolved">0</strong></span>
                    <span><i class="cnm-rw-dot cnm-rw-dot--watching"></i> Watching <strong id="cnmRwSquashWatching">0</strong></span>
                    <span><i class="cnm-rw-dot cnm-rw-dot--open"></i> Open <strong id="cnmRwSquashOpen">0</strong></span>
                </div>
                <p class="cnm-rw-coc-note" id="cnmRwSquashNote">Track a pattern to start your squash rate.</p>
            </div>

            <!-- Guided Quick-Fill Presets for Common Exam Study Bugs -->
            <div class="cnm-rw-bug-presets" aria-label="Quick-fill common study pattern bugs">
                <span class="cnm-rw-preset-label">Quick-fill common pattern:</span>
                <div class="cnm-rw-preset-chips">
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-preset"
                            data-pattern="Opening phone right after a hard question"
                            data-trigger="Stuck for more than 2 minutes on an unfamiliar problem"
                            data-workaround="Keep phone in another room during study blocks; mark the question and try the next one.">
                        + Phone reflex after hard question
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-preset"
                            data-pattern="Peeking at worked solution before writing an attempt"
                            data-trigger="Uncertainty about the first formula or setup step"
                            data-workaround="Write down given values and draw a quick diagram before looking at any hint.">
                        + Solution peeking too early
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-preset"
                            data-pattern="Skipping error review right after a mock test"
                            data-trigger="Disappointment with the overall mock score"
                            data-workaround="Review just 3 wrong questions the same evening instead of the entire paper at once.">
                        + Skipping post-mock error review
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-preset"
                            data-pattern="Re-reading theory notes instead of solving questions"
                            data-trigger="Feeling not ready enough to test myself under time"
                            data-workaround="Close notes after 20 minutes and solve 5 timed questions on that subtopic.">
                        + Over-reading theory vs. practice
                    </button>
                </div>
            </div>

            <form id="form-bug" class="cnm-rw7-form" novalidate>
                <div class="cnm-rw7-form-grid-2">
                    <div class="cnm-rewire-form-group">
                        <label for="bug-pattern" class="cnm-rewire-label">Pattern I noticed *</label>
                        <input type="text" id="bug-pattern" class="cnm-rewire-input" maxlength="300" placeholder="e.g. I open my phone right after a hard question">
                        <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-bug-pattern">Draft recovered</span>
                    </div>
                    <div class="cnm-rewire-form-group">
                        <label for="bug-trigger" class="cnm-rewire-label">What usually sets it off?</label>
                        <input type="text" id="bug-trigger" class="cnm-rewire-input" maxlength="300" placeholder="e.g. Getting stuck for more than 2 minutes">
                        <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-bug-trigger">Draft recovered</span>
                    </div>
                </div>
                <div class="cnm-rewire-form-group">
                    <label for="bug-workaround" class="cnm-rewire-label">Workaround to try</label>
                    <textarea id="bug-workaround" class="cnm-rewire-textarea" maxlength="1000" placeholder="e.g. Keep phone outside the study room and write down one known formula first..."></textarea>
                    <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-bug-workaround">Draft recovered</span>
                </div>
                <button type="submit" id="btn-add-bug" class="cnm-rewire-btn cnm-rewire-btn-primary">Add to tracker</button>
            </form>

            <div class="cnm-rw-bug-list-head">
                <h3 class="cnm-rw7-h3 cnm-u-m-0">Tracked patterns</h3>
                <div class="cnm-rw-bug-filters" role="group" aria-label="Filter tracked patterns by status">
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-filter is-active" data-filter-status="all" aria-pressed="true">All</button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-filter" data-filter-status="open" aria-pressed="false">Open</button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-filter" data-filter-status="watching" aria-pressed="false">Watching</button>
                    <button type="button" class="cnm-rw-chip cnm-rw-bug-filter" data-filter-status="resolved" aria-pressed="false">Resolved</button>
                </div>
            </div>

            <div id="rw7-bug-list" class="cnm-rewire-entry-list">
                <?php if (empty($bugs)): ?>
                    <p class="cnm-rw7-empty" id="rw7-empty-bugs">No patterns tracked yet. Add one when you notice it.</p>
                <?php endif; ?>
                <?php foreach ($bugs as $b): ?>
                    <?php $bStatus = isset($statusLabels[$b['status'] ?? '']) ? (string) $b['status'] : 'open'; ?>
                    <div class="cnm-rewire-entry-card rw7-bug" data-bug-id="<?php echo esc_attr($b['bug_id'] ?? ''); ?>" data-bug-status="<?php echo esc_attr($bStatus); ?>">
                        <div class="cnm-rewire-entry-header">
                            <strong class="cnm-rw7-wrap"><?php echo esc_html($b['pattern'] ?? ''); ?></strong>
                            <span class="cnm-rewire-badge rw7-bug-status"><?php echo esc_html($statusLabels[$bStatus] ?? 'Open'); ?></span>
                        </div>
                        <?php if (!empty($b['trigger'])): ?><div class="cnm-rw7-wrap"><strong>Trigger:</strong> <?php echo esc_html($b['trigger']); ?></div><?php endif; ?>
                        <?php if (!empty($b['workaround'])): ?><div class="cnm-rw7-wrap"><strong>Workaround:</strong> <?php echo esc_html($b['workaround']); ?></div><?php endif; ?>
                        <div class="cnm-rw7-actions">
                            <?php foreach ($statusLabels as $sk => $sl): ?>
                                <?php $isBugActive = ($bStatus === $sk); ?>
                                <button type="button" class="cnm-rewire-btn cnm-rewire-btn-ghost rw7-bug-set<?php echo $isBugActive ? ' is-active' : ''; ?>" data-status="<?php echo esc_attr($sk); ?>" aria-pressed="<?php echo $isBugActive ? 'true' : 'false'; ?>"><?php echo esc_html($sl); ?></button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ============================ MENTOR SHARE ============================ -->
    <div id="section-share" class="cnm-rewire-section cnm-u-hidden" role="tabpanel" aria-labelledby="tab-share">
        <div class="cnm-rewire-card">
            <h2 class="cnm-rewire-card-title">Share a snapshot with my mentor</h2>
            <p class="cnm-rewire-card-sub">
                Sharing is your choice, for the sections you tick. Your mentor sees a frozen copy from this moment.
                Anything you write later stays private. Your Inner Study Script, Self-Definition and Inner Critic Log can never be shared.
            </p>

            <?php if ($mentor === null): ?>
                <p class="cnm-rw7-empty" id="rw7-no-mentor">No mentor is assigned to you yet, so there is nobody to share with.</p>
            <?php else: ?>
                <p class="cnm-rw7-wrap"><strong>Assigned mentor:</strong> <?php echo esc_html($mentor['display_name'] ?? ''); ?></p>
                <fieldset class="cnm-rw7-fieldset">
                    <legend class="cnm-rewire-label">Sections to include</legend>
                    <?php foreach ($sectionLabels as $key => $label): ?>
                        <label class="cnm-rw7-check">
                            <input type="checkbox" class="rw7-share-section" value="<?php echo esc_attr($key); ?>">
                            <span><?php echo esc_html($label); ?></span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="cnm-rewire-form-group">
                    <label for="share-note" class="cnm-rewire-label">Note for my mentor (optional)</label>
                    <textarea id="share-note" class="cnm-rewire-textarea" maxlength="1000" placeholder="e.g. Here are the two exam bugs I am working on this week..."></textarea>
                    <span class="cnm-draft-indicator cnm-u-hidden" id="draft-ind-share-note">Draft recovered</span>
                </div>
                <button type="button" id="btn-share-snapshot" class="cnm-rewire-btn cnm-rewire-btn-primary">Share this snapshot</button>
            <?php endif; ?>

            <h3 class="cnm-rw7-h3">What I have shared</h3>
            <div id="rw7-share-list" class="cnm-rewire-entry-list">
                <?php if (empty($shares)): ?>
                    <p class="cnm-rw7-empty" id="rw7-empty-shares">Nothing shared yet.</p>
                <?php endif; ?>
                <?php foreach ($shares as $s): ?>
                    <div class="cnm-rewire-entry-card rw7-share" data-snapshot-uid="<?php echo esc_attr($s['snapshot_uid'] ?? ''); ?>">
                        <div class="cnm-rewire-entry-header">
                            <strong>Snapshot v<?php echo esc_html((string) ($s['share_version'] ?? 1)); ?></strong>
                            <span class="cnm-rewire-badge rw7-share-status"><?php echo esc_html(($s['status'] ?? '') === 'revoked' ? 'Sharing stopped' : 'Shared'); ?></span>
                        </div>
                        <div class="cnm-rw7-wrap"><?php echo esc_html(implode(', ', array_map(static fn($k) => $sectionLabels[$k] ?? $k, (array) ($s['sections'] ?? [])))); ?></div>
                        <div class="cnm-rewire-entry-date"><?php echo esc_html((string) ($s['shared_at'] ?? '')); ?></div>
                        <?php if (($s['status'] ?? '') === 'shared'): ?>
                            <div class="cnm-rw7-actions">
                                <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary rw7-share-revoke">Stop sharing</button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Share Preview Modal -->
    <div id="cnmSharePreviewModal" class="cnm-rewire-modal cnm-rw-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnmSharePreviewTitle">
        <div class="cnm-rw-modal-card">
            <h3 id="cnmSharePreviewTitle" class="cnm-rw-modal-title">Preview Shared Snapshot</h3>
            <p class="cnm-rw-modal-sub">
                You are about to share an immutable snapshot with your assigned mentor (<strong class="cnm-rw-modal-accent"><?php echo esc_html($mentor['display_name'] ?? 'Mentor'); ?></strong>).
            </p>
            <div id="cnmSharePreviewSections" class="cnm-rw-modal-preview-box"></div>
            <p class="cnm-rw-modal-privacy-note">
                <svg class="cnm-rw-svg-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <span>Privacy Guarantee: Your Inner Study Script, Self-Definition, and personal reflections can NEVER be viewed by anyone else.</span>
            </p>
            <div class="cnm-rw-modal-actions">
                <button type="button" id="btnCancelSharePreview" class="cnm-rewire-btn cnm-rewire-btn-ghost">Cancel</button>
                <button type="button" id="btnConfirmShareSnapshot" class="cnm-rewire-btn cnm-rewire-btn-primary">Confirm &amp; Share</button>
            </div>
        </div>
    </div>

    <!-- Revoke Confirmation Modal -->
    <div id="cnmRevokeConfirmModal" class="cnm-rewire-modal cnm-rw-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnmRevokeConfirmTitle">
        <div class="cnm-rw-modal-card cnm-rw-modal-card--compact">
            <h3 id="cnmRevokeConfirmTitle" class="cnm-rw-modal-title">Stop Sharing Snapshot?</h3>
            <p class="cnm-rw-modal-sub">
                Are you sure you want to stop sharing this snapshot? Your mentor will no longer be able to view this review or its contract notes.
            </p>
            <div class="cnm-rw-modal-actions">
                <button type="button" id="btnCancelRevoke" class="cnm-rewire-btn cnm-rewire-btn-ghost">Keep Sharing</button>
                <button type="button" id="btnConfirmRevoke" class="cnm-rewire-btn cnm-rewire-btn-secondary cnm-rw-btn-danger-outline">Stop Sharing</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/_slice7-js.php'; ?>
<?php
$rewireContractsBoot = [
    'bucketLabels'  => $bucketLabels ?? [],
    'sectionLabels' => $sectionLabels ?? [],
    'statusLabels'  => $statusLabels ?? [],
];
?>
<script id="cnmRewireContractsBoot" type="application/json"><?php echo wp_json_encode($rewireContractsBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-widgets.js', 'cnm-rewire-widgets');
}
?>
