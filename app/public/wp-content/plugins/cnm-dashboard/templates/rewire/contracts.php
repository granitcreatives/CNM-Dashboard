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

    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner" style="display: none;" role="alert">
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
                <span id="cnmRwCircleDirtyBadge" class="cnm-rw-dirty-pill" style="display: none;" role="status" aria-live="polite">
                    Unsaved changes &mdash; press Save worksheet
                </span>
            </div>

            <!-- Wave 2: 1-Tap Study Contract Starter Chips -->
            <div class="cnm-rw-starter-chips cnm-contract-starter-chips" id="cnmContractStarterChips" aria-label="1-Tap Study Contract Starter Chips" style="margin: 14px 0 16px; background: rgba(22, 34, 56, 0.45); border: 1px dashed rgba(242, 184, 75, 0.3); border-radius: 10px; padding: 14px 16px;">
                <span class="cnm-rw-preset-label" style="font-size: 12px; font-weight: 700; color: #F2B84B; text-transform: uppercase; letter-spacing: 0.05em; display: block; margin-bottom: 8px;">💡 1-Tap Starter Chips (Circle of Control):</span>
                <div class="cnm-rw-preset-chips" style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="circle"
                            data-worry="Phone notifications breaking my Physics focus"
                            data-bucket="control"
                            data-step="Keep phone in another room during 25m focus sprint."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
                        + Phone notifications breaking my Physics focus
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="circle"
                            data-worry="Comparing my mock score with classmates"
                            data-bucket="outside"
                            data-step="Focus strictly on my 1-slip autopsy and next 5 DPP marks."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
                        + Comparing my mock score with classmates
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="circle"
                            data-worry="Postponing tough numericals until night"
                            data-bucket="control"
                            data-step="Solve 3 tough numericals as my primary move at 10 AM."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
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
                    <span class="cnm-rw-coc-bar-in" id="cnmRwCocBarIn" style="width: 0%;"></span>
                </div>
                <p class="cnm-rw-coc-note" id="cnmRwCocNote">Add a worry below to see your split.</p>
            </div>

            <div class="cnm-rw7-worry-header" id="cnmRwWorryHeader" aria-hidden="true"<?php echo empty($worries) ? ' style="display: none;"' : ''; ?>>
                <span>1. Worry or Study Friction</span>
                <span>2. Control Circle</span>
                <span>3. One Small Next Step</span>
                <span>Action</span>
            </div>

            <div id="rw7-empty-worries" class="cnm-rw-empty-callout"<?php echo !empty($worries) ? ' style="display: none;"' : ''; ?>>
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

            <div class="cnm-rewire-form-group" style="margin-top: 18px;">
                <label for="circle-reflection" class="cnm-rewire-label">What do I want to focus on first?</label>
                <textarea id="circle-reflection" class="cnm-rewire-textarea" maxlength="2000" placeholder="e.g. Solve 15 NCERT-based questions on the one chapter I can control today..."><?php echo esc_textarea($circle['reflection'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-circle-reflection" style="display: none;">Draft recovered</span>
            </div>

            <div class="cnm-rw-card-footer-actions">
                <button type="button" id="btn-save-circle" class="cnm-rewire-btn cnm-rewire-btn-primary">Save worksheet</button>
            </div>
        </div>
    </div>

    <!-- ============================ STUDY PATTERN BUGS ============================ -->
    <div id="section-bugs" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-bugs">
        <div class="cnm-rewire-card" id="tab-panel-bugs">
            <h2 class="cnm-rewire-card-title">Study pattern bug tracker</h2>
            <p class="cnm-rewire-card-sub">A bug is a repeatable pattern, not a flaw in you. Name it, note what sets it off, and try a workaround.</p>

            <!-- Wave 2: 1-Tap Study Bug Starter Chips -->
            <div class="cnm-rw-starter-chips cnm-contract-starter-chips" id="cnmContractStarterChipsBugs" aria-label="1-Tap Study Bug Starter Chips" style="margin: 14px 0 16px; background: rgba(22, 34, 56, 0.45); border: 1px dashed rgba(242, 184, 75, 0.3); border-radius: 10px; padding: 14px 16px;">
                <span class="cnm-rw-preset-label" style="font-size: 12px; font-weight: 700; color: #F2B84B; text-transform: uppercase; letter-spacing: 0.05em; display: block; margin-bottom: 8px;">💡 1-Tap Starter Chips (Study Pattern Bugs):</span>
                <div class="cnm-rw-preset-chips" style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="bugs"
                            data-pattern="Phone notifications breaking my Physics focus"
                            data-trigger="Mid-problem resistance or notification vibration"
                            data-workaround="Leave phone outside study area during focus block."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
                        + Phone notifications breaking my Physics focus
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="bugs"
                            data-pattern="Comparing my mock score with classmates"
                            data-trigger="Chat group score discussions after test"
                            data-workaround="Mute group until evening; run personal autopsy first."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
                        + Comparing my mock score with classmates
                    </button>
                    <button type="button" class="cnm-rw-chip cnm-contract-chip"
                            data-target-tab="bugs"
                            data-pattern="Postponing tough numericals until night"
                            data-trigger="Cognitive fatigue in the evening making numericals feel impossible"
                            data-workaround="Do numericals in first 45 minutes of morning study."
                            style="min-height: 44px; padding: 8px 14px; font-size: 13px; text-align: left; cursor: pointer;">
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
                    <span class="cnm-rw-squash-seg cnm-rw-squash-seg--resolved" id="cnmRwSquashResolvedBar" style="width: 0%;"></span>
                    <span class="cnm-rw-squash-seg cnm-rw-squash-seg--watching" id="cnmRwSquashWatchingBar" style="width: 0%;"></span>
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
                        <span class="cnm-draft-indicator" id="draft-ind-bug-pattern" style="display: none;">Draft recovered</span>
                    </div>
                    <div class="cnm-rewire-form-group">
                        <label for="bug-trigger" class="cnm-rewire-label">What usually sets it off?</label>
                        <input type="text" id="bug-trigger" class="cnm-rewire-input" maxlength="300" placeholder="e.g. Getting stuck for more than 2 minutes">
                        <span class="cnm-draft-indicator" id="draft-ind-bug-trigger" style="display: none;">Draft recovered</span>
                    </div>
                </div>
                <div class="cnm-rewire-form-group">
                    <label for="bug-workaround" class="cnm-rewire-label">Workaround to try</label>
                    <textarea id="bug-workaround" class="cnm-rewire-textarea" maxlength="1000" placeholder="e.g. Keep phone outside the study room and write down one known formula first..."></textarea>
                    <span class="cnm-draft-indicator" id="draft-ind-bug-workaround" style="display: none;">Draft recovered</span>
                </div>
                <button type="submit" id="btn-add-bug" class="cnm-rewire-btn cnm-rewire-btn-primary">Add to tracker</button>
            </form>

            <div class="cnm-rw-bug-list-head">
                <h3 class="cnm-rw7-h3" style="margin: 0;">Tracked patterns</h3>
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
    <div id="section-share" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-share">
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
                    <span class="cnm-draft-indicator" id="draft-ind-share-note" style="display: none;">Draft recovered</span>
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
    <div id="cnmSharePreviewModal" class="cnm-rewire-modal cnm-rw-modal-backdrop" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="cnmSharePreviewTitle">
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
    <div id="cnmRevokeConfirmModal" class="cnm-rewire-modal cnm-rw-modal-backdrop" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="cnmRevokeConfirmTitle">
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
<script>
(function() {
    'use strict';
    const C = window.CNMRewire7;

    // Tabs + Summary Pod navigation + Roving Arrow Key Support
    const tabs = Array.prototype.slice.call(document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]'));
    const sections = document.querySelectorAll('.cnm-rewire-section');
    const summaryPods = document.querySelectorAll('.cnm-rw-summary-pod[data-jump-tab]');

    function activateTab(btn, focusTab) {
        if (!btn) return;
        tabs.forEach(function(b) {
            const isTarget = (b === btn);
            b.classList.toggle('active', isTarget);
            b.setAttribute('aria-selected', isTarget ? 'true' : 'false');
            b.setAttribute('tabindex', isTarget ? '0' : '-1');
        });
        sections.forEach(function(s) { s.style.display = 'none'; });
        const targetId = btn.getAttribute('aria-controls');
        const targetSection = targetId ? document.getElementById(targetId) : null;
        if (targetSection) { targetSection.style.display = 'block'; }
        summaryPods.forEach(function(pod) {
            pod.classList.toggle('is-active', pod.getAttribute('data-jump-tab') === btn.id);
        });
        if (focusTab) { btn.focus(); }
    }

    tabs.forEach(function(btn, idx) {
        btn.addEventListener('click', function() {
            activateTab(btn, false);
        });
        btn.addEventListener('keydown', function(e) {
            let nextIdx = -1;
            if (e.key === 'ArrowRight') { nextIdx = (idx + 1) % tabs.length; }
            else if (e.key === 'ArrowLeft') { nextIdx = (idx - 1 + tabs.length) % tabs.length; }
            else if (e.key === 'Home') { nextIdx = 0; }
            else if (e.key === 'End') { nextIdx = tabs.length - 1; }
            if (nextIdx !== -1) {
                e.preventDefault();
                activateTab(tabs[nextIdx], true);
            }
        });
    });

    summaryPods.forEach(function(pod) {
        pod.addEventListener('click', function() {
            const tabEl = document.getElementById(pod.getAttribute('data-jump-tab'));
            if (tabEl) { activateTab(tabEl, false); }
        });
    });

    // Drafts
    C.bindDraft('circle-reflection', 'circle');
    C.bindDraft('bug-pattern', 'bug');
    C.bindDraft('bug-trigger', 'bug');
    C.bindDraft('bug-workaround', 'bug');
    C.bindDraft('share-note', 'share');

    const bucketLabels = <?php echo wp_json_encode($bucketLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const sectionLabelsMap = <?php echo wp_json_encode($sectionLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // ---- Circle of Control ----
    const list = document.getElementById('rw7-worry-list');
    const dirtyBadge = document.getElementById('cnmRwCircleDirtyBadge');
    const worryHeader = document.getElementById('cnmRwWorryHeader');
    const emptyWorries = document.getElementById('rw7-empty-worries');

    function setCircleDirty(isDirty) {
        if (dirtyBadge) {
            dirtyBadge.style.display = isDirty ? 'inline-flex' : 'none';
        }
    }

    function syncWorryListChrome() {
        const count = list ? list.querySelectorAll('.cnm-rw7-worry-row').length : 0;
        if (worryHeader) { worryHeader.style.display = count > 0 ? '' : 'none'; }
        if (emptyWorries) { emptyWorries.style.display = count === 0 ? '' : 'none'; }
    }

    function bindRow(row) {
        row.querySelectorAll('input, select').forEach(function(el) {
            el.addEventListener('input', function() { C.clearPending('circle'); setCircleDirty(true); });
            el.addEventListener('change', function() { C.clearPending('circle'); setCircleDirty(true); });
        });
        const rm = row.querySelector('.rw7-w-remove');
        if (rm) {
            rm.addEventListener('click', function() {
                row.remove();
                C.clearPending('circle');
                setCircleDirty(true);
                syncWorryListChrome();
                document.dispatchEvent(new CustomEvent('cnm-rw7-circle-changed'));
            });
        }
    }

    function buildRow(prefillText, prefillBucket, prefillStep) {
        const row = document.createElement('div');
        row.className = 'cnm-rw7-worry-row';

        const text = document.createElement('input');
        text.type = 'text';
        text.className = 'cnm-rewire-input rw7-w-text';
        text.maxLength = 300;
        text.placeholder = 'e.g. Mock score dropped in Organic Chemistry';
        text.setAttribute('aria-label', 'Worry');
        if (prefillText) { text.value = prefillText; }

        const sel = document.createElement('select');
        sel.className = 'cnm-rewire-select rw7-w-bucket';
        sel.setAttribute('aria-label', 'Which circle');
        Object.keys(bucketLabels).forEach(function(k) {
            const o = document.createElement('option');
            o.value = k;
            o.textContent = bucketLabels[k];
            if (prefillBucket && prefillBucket === k) { o.selected = true; }
            sel.appendChild(o);
        });

        const step = document.createElement('input');
        step.type = 'text';
        step.className = 'cnm-rewire-input rw7-w-step';
        step.maxLength = 300;
        step.placeholder = 'One small next step';
        step.setAttribute('aria-label', 'One small next step');
        if (prefillStep) { step.value = prefillStep; }

        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-w-remove';
        rm.textContent = 'Remove';
        rm.setAttribute('aria-label', 'Remove this worry');

        row.appendChild(text);
        row.appendChild(sel);
        row.appendChild(step);
        row.appendChild(rm);
        bindRow(row);
        return row;
    }

    list.querySelectorAll('.cnm-rw7-worry-row').forEach(bindRow);

    // Check if a controllable note was promoted from Bio-Reset Routine
    try {
        const promotedNote = sessionStorage.getItem('cnm_rw7_promoted_control_note');
        if (promotedNote && promotedNote.trim() !== '') {
            sessionStorage.removeItem('cnm_rw7_promoted_control_note');
            const pRow = buildRow(promotedNote.trim(), 'control', '');
            list.appendChild(pRow);
            setCircleDirty(true);
            syncWorryListChrome();
        }
    } catch (e) {}

    document.getElementById('btn-add-worry').addEventListener('click', function() {
        const row = buildRow();
        list.appendChild(row);
        syncWorryListChrome();
        row.querySelector('.rw7-w-text').focus();
        C.clearPending('circle');
        setCircleDirty(true);
    });

    const reflEl = document.getElementById('circle-reflection');
    if (reflEl) {
        reflEl.addEventListener('input', function() { setCircleDirty(true); });
    }

    document.getElementById('btn-save-circle').addEventListener('click', async function() {
        const btn = this;
        btn.disabled = true;
        const worries = [];
        list.querySelectorAll('.cnm-rw7-worry-row').forEach(function(row) {
            const text = row.querySelector('.rw7-w-text').value.trim();
            if (text !== '') {
                worries.push({
                    text: text,
                    bucket: row.querySelector('.rw7-w-bucket').value,
                    next_step: row.querySelector('.rw7-w-step').value.trim()
                });
            }
        });
        const r = await C.post('circle-of-control', 'circle', {
            worries: worries,
            reflection: document.getElementById('circle-reflection').value
        });
        if (r.ok) {
            C.clearDraft('circle-reflection');
            setCircleDirty(false);
            C.toast('Worksheet saved.');
        } else if (r.status !== 409) {
            C.toast('Could not save: ' + r.error);
        }
        btn.disabled = false;
    });

    // ---- Bugs ----
    const bugList = document.getElementById('rw7-bug-list');
    const statusLabels = <?php echo wp_json_encode($statusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    let activeBugFilter = 'all';

    function applyBugFilter() {
        if (!bugList) return;
        bugList.querySelectorAll('.rw7-bug').forEach(function(card) {
            const st = card.getAttribute('data-bug-status') || 'open';
            const show = (activeBugFilter === 'all' || st === activeBugFilter);
            card.style.display = show ? '' : 'none';
        });
    }

    document.querySelectorAll('.cnm-rw-bug-filter').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            activeBugFilter = fBtn.getAttribute('data-filter-status') || 'all';
            document.querySelectorAll('.cnm-rw-bug-filter').forEach(function(b) {
                const match = (b === fBtn);
                b.classList.toggle('is-active', match);
                b.setAttribute('aria-pressed', match ? 'true' : 'false');
            });
            applyBugFilter();
        });
    });

    // Quick-fill preset chips
    document.querySelectorAll('.cnm-rw-bug-preset').forEach(function(chip) {
        chip.addEventListener('click', function() {
            const pEl = document.getElementById('bug-pattern');
            const tEl = document.getElementById('bug-trigger');
            const wEl = document.getElementById('bug-workaround');
            if (pEl) { pEl.value = chip.getAttribute('data-pattern') || ''; pEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (tEl) { tEl.value = chip.getAttribute('data-trigger') || ''; tEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (wEl) { wEl.value = chip.getAttribute('data-workaround') || ''; wEl.dispatchEvent(new Event('input', { bubbles: true })); }
            if (pEl) { pEl.focus(); }
        });
    });

    // Wave 2: 1-Tap Study Contract Starter Chips (Circle of Control & Study Bugs)
    document.querySelectorAll('.cnm-contract-chip').forEach(function(chip) {
        chip.addEventListener('click', function() {
            var tab = chip.getAttribute('data-target-tab');
            if (tab === 'circle') {
                var worry = chip.getAttribute('data-worry') || '';
                var bucket = chip.getAttribute('data-bucket') || 'control';
                var step = chip.getAttribute('data-step') || '';
                var row = buildRow(worry, bucket, step);
                list.appendChild(row);
                syncWorryListChrome();
                setCircleDirty(true);
                var stepInput = row.querySelector('.rw7-w-step');
                if (stepInput) { stepInput.focus(); }
            } else if (tab === 'bugs') {
                var pattern = chip.getAttribute('data-pattern') || '';
                var trigger = chip.getAttribute('data-trigger') || '';
                var workaround = chip.getAttribute('data-workaround') || '';
                var pEl = document.getElementById('bug-pattern');
                var tEl = document.getElementById('bug-trigger');
                var wEl = document.getElementById('bug-workaround');
                if (pEl) { pEl.value = pattern; pEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (tEl) { tEl.value = trigger; tEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (wEl) { wEl.value = workaround; wEl.dispatchEvent(new Event('input', { bubbles: true })); }
                if (wEl) { wEl.focus(); }
            }
        });
    });

    function bindBugButtons(scope) {
        scope.querySelectorAll('.rw7-bug-set').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                const card = btn.closest('.rw7-bug');
                btn.disabled = true;
                const r = await C.post('study-bugs/status', 'bugstatus', {
                    bug_id: card.getAttribute('data-bug-id'),
                    status: btn.getAttribute('data-status')
                }, { freshAction: true });
                if (r.ok) {
                    const newStatus = btn.getAttribute('data-status') || 'open';
                    card.querySelector('.rw7-bug-status').textContent = statusLabels[newStatus] || '';
                    card.setAttribute('data-bug-status', newStatus);
                    card.querySelectorAll('.rw7-bug-set').forEach(function(b) {
                        const isMatch = b.getAttribute('data-status') === newStatus;
                        b.classList.toggle('is-active', isMatch);
                        b.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
                    });
                    applyBugFilter();
                    document.dispatchEvent(new CustomEvent('cnm-rw7-bugs-changed'));
                    C.toast('Status updated.');
                } else if (r.status !== 409) { C.toast('Could not update: ' + r.error); }
                btn.disabled = false;
            });
        });
    }
    bindBugButtons(bugList);

    function addLine(card, label, value) {
        if (!value) { return; }
        const d = document.createElement('div');
        d.className = 'cnm-rw7-wrap';
        const s = document.createElement('strong');
        s.textContent = label + ' ';
        d.appendChild(s);
        d.appendChild(document.createTextNode(value));
        card.appendChild(d);
    }

    document.getElementById('form-bug').addEventListener('submit', async function(e) {
        e.preventDefault();
        const btn = document.getElementById('btn-add-bug');
        const pattern = document.getElementById('bug-pattern').value.trim();
        if (pattern === '') { C.toast('Describe the pattern first.'); return; }
        btn.disabled = true;
        const r = await C.post('study-bugs', 'bug', {
            pattern: pattern,
            trigger: document.getElementById('bug-trigger').value,
            workaround: document.getElementById('bug-workaround').value
        });
        if (r.ok && r.data && r.data.bug) {
            const b = r.data.bug;
            ['bug-pattern', 'bug-trigger', 'bug-workaround'].forEach(function(id) {
                document.getElementById(id).value = '';
                C.clearDraft(id);
            });
            const empty = document.getElementById('rw7-empty-bugs');
            if (empty) { empty.remove(); }

            const curStatus = (b.status && statusLabels[b.status]) ? b.status : 'open';
            const card = document.createElement('div');
            card.className = 'cnm-rewire-entry-card rw7-bug';
            card.setAttribute('data-bug-id', b.bug_id);
            card.setAttribute('data-bug-status', curStatus);

            const head = document.createElement('div');
            head.className = 'cnm-rewire-entry-header';
            const strong = document.createElement('strong');
            strong.className = 'cnm-rw7-wrap';
            strong.textContent = b.pattern;
            const badge = document.createElement('span');
            badge.className = 'cnm-rewire-badge rw7-bug-status';
            badge.textContent = statusLabels[curStatus] || statusLabels.open;
            head.appendChild(strong);
            head.appendChild(badge);
            card.appendChild(head);
            addLine(card, 'Trigger:', b.trigger);
            addLine(card, 'Workaround:', b.workaround);

            const actions = document.createElement('div');
            actions.className = 'cnm-rw7-actions';
            Object.keys(statusLabels).forEach(function(k) {
                const isAct = (k === curStatus);
                const sb = document.createElement('button');
                sb.type = 'button';
                sb.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-bug-set' + (isAct ? ' is-active' : '');
                sb.setAttribute('data-status', k);
                sb.setAttribute('aria-pressed', isAct ? 'true' : 'false');
                sb.textContent = statusLabels[k];
                actions.appendChild(sb);
            });
            card.appendChild(actions);
            bugList.insertBefore(card, bugList.firstChild);
            bindBugButtons(card);
            applyBugFilter();
            document.dispatchEvent(new CustomEvent('cnm-rw7-bugs-changed'));
            C.toast('Pattern added.');
        } else if (r.status !== 409) { C.toast('Could not add: ' + r.error); }
        btn.disabled = false;
    });

    // ---- Share & Accessible Modals ----
    document.querySelectorAll('.rw7-share-section').forEach(function(cb) {
        cb.addEventListener('change', function() { C.clearPending('share'); });
    });

    const shareBtn = document.getElementById('btn-share-snapshot');
    const shareModal = document.getElementById('cnmSharePreviewModal');
    const previewSections = document.getElementById('cnmSharePreviewSections');
    const confirmShareBtn = document.getElementById('btnConfirmShareSnapshot');
    const cancelShareBtn = document.getElementById('btnCancelSharePreview');

    const revokeModal = document.getElementById('cnmRevokeConfirmModal');
    const confirmRevokeBtn = document.getElementById('btnConfirmRevoke');
    const cancelRevokeBtn = document.getElementById('btnCancelRevoke');
    const shareList = document.getElementById('rw7-share-list');
    let pendingRevokeUid = null;
    let pendingRevokeCard = null;
    let pendingRevokeBtn = null;
    let lastModalTrigger = null;

    function closeShareModal() {
        if (shareModal) { shareModal.style.display = 'none'; }
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    function closeRevokeModal() {
        if (revokeModal) { revokeModal.style.display = 'none'; }
        pendingRevokeUid = null;
        if (lastModalTrigger && typeof lastModalTrigger.focus === 'function') {
            lastModalTrigger.focus();
            lastModalTrigger = null;
        }
    }

    function updateShareSummaryPod() {
        const podVal = document.getElementById('cnmRwPodShareVal');
        if (!podVal || !shareList) return;
        let activeCount = 0;
        shareList.querySelectorAll('.rw7-share').forEach(function(card) {
            const stEl = card.querySelector('.rw7-share-status');
            if (stEl && stEl.textContent.trim() === 'Shared') { activeCount++; }
        });
        podVal.setAttribute('data-active-shares', String(activeCount));
        podVal.textContent = activeCount > 0 ? (activeCount + ' active shared') : 'Private (0 shared)';
    }

    function bindRevokeBtn(btn) {
        btn.addEventListener('click', function() {
            const card = btn.closest('.rw7-share');
            pendingRevokeUid = card.getAttribute('data-snapshot-uid');
            pendingRevokeCard = card;
            pendingRevokeBtn = btn;
            lastModalTrigger = btn;
            if (revokeModal) {
                revokeModal.style.display = 'flex';
                if (confirmRevokeBtn) { confirmRevokeBtn.focus(); }
            }
        });
    }

    document.querySelectorAll('.rw7-share-revoke').forEach(bindRevokeBtn);

    if (shareBtn && shareModal) {
        shareBtn.addEventListener('click', function() {
            const picked = [];
            const pickedLabels = [];
            document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) {
                picked.push(cb.value);
                const lbl = cb.closest('label') ? cb.closest('label').querySelector('span').textContent.trim() : cb.value;
                pickedLabels.push(lbl);
            });
            if (picked.length === 0) { C.toast('Tick at least one section to share.'); return; }
            if (previewSections) {
                previewSections.textContent = '';
                const strong = document.createElement('strong');
                strong.textContent = 'Selected Sections (' + picked.length + '):';
                previewSections.appendChild(strong);
                const ul = document.createElement('ul');
                ul.style.cssText = 'margin:6px 0 0 16px; padding:0;';
                pickedLabels.forEach(function(l) {
                    const li = document.createElement('li');
                    li.textContent = l;
                    ul.appendChild(li);
                });
                previewSections.appendChild(ul);
            }
            lastModalTrigger = shareBtn;
            shareModal.style.display = 'flex';
            if (confirmShareBtn) { confirmShareBtn.focus(); }
        });

        if (cancelShareBtn) {
            cancelShareBtn.addEventListener('click', closeShareModal);
        }

        if (confirmShareBtn) {
            confirmShareBtn.addEventListener('click', async function() {
                const picked = [];
                document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) { picked.push(cb.value); });
                confirmShareBtn.disabled = true;
                const r = await C.post('mentor-share', 'share', {
                    sections: picked,
                    student_note: document.getElementById('share-note').value
                });
                if (r.ok) {
                    C.clearDraft('share-note');
                    const noteEl = document.getElementById('share-note');
                    if (noteEl) { noteEl.value = ''; }
                    // Immediately insert the shared snapshot card in-DOM so state is instant
                    if (shareList && r.data && (r.data.snapshot_uid || (r.data.snapshot && r.data.snapshot.snapshot_uid))) {
                        const snapUid = r.data.snapshot_uid || (r.data.snapshot && r.data.snapshot.snapshot_uid) || '';
                        const snapVer = r.data.share_version || (r.data.snapshot && r.data.snapshot.share_version) || 1;
                        const snapAt = r.data.shared_at || (r.data.snapshot && r.data.snapshot.shared_at) || 'Just now';
                        const emptyShares = document.getElementById('rw7-empty-shares');
                        if (emptyShares) { emptyShares.remove(); }
                        const sCard = document.createElement('div');
                        sCard.className = 'cnm-rewire-entry-card rw7-share';
                        sCard.setAttribute('data-snapshot-uid', snapUid);
                        const sHead = document.createElement('div');
                        sHead.className = 'cnm-rewire-entry-header';
                        const sStrong = document.createElement('strong');
                        sStrong.textContent = 'Snapshot v' + snapVer;
                        const sBadge = document.createElement('span');
                        sBadge.className = 'cnm-rewire-badge rw7-share-status';
                        sBadge.textContent = 'Shared';
                        sHead.appendChild(sStrong);
                        sHead.appendChild(sBadge);
                        sCard.appendChild(sHead);
                        const sSecs = document.createElement('div');
                        sSecs.className = 'cnm-rw7-wrap';
                        const secKeys = Array.isArray(r.data.sections) ? r.data.sections : picked;
                        const secNames = secKeys.map(function(k) { return sectionLabelsMap[k] || k; });
                        sSecs.textContent = secNames.join(', ');
                        sCard.appendChild(sSecs);
                        const sDate = document.createElement('div');
                        sDate.className = 'cnm-rewire-entry-date';
                        sDate.textContent = snapAt;
                        sCard.appendChild(sDate);
                        const sActions = document.createElement('div');
                        sActions.className = 'cnm-rw7-actions';
                        const revBtn = document.createElement('button');
                        revBtn.type = 'button';
                        revBtn.className = 'cnm-rewire-btn cnm-rewire-btn-secondary rw7-share-revoke';
                        revBtn.textContent = 'Stop sharing';
                        sActions.appendChild(revBtn);
                        sCard.appendChild(sActions);
                        shareList.insertBefore(sCard, shareList.firstChild);
                        bindRevokeBtn(revBtn);
                        updateShareSummaryPod();
                    }
                    document.querySelectorAll('.rw7-share-section:checked').forEach(function(cb) { cb.checked = false; });
                    closeShareModal();
                    C.toast('Snapshot shared with your mentor.');
                } else if (r.status !== 409) {
                    C.toast('Could not share: ' + r.error);
                }
                confirmShareBtn.disabled = false;
            });
        }
    }

    if (cancelRevokeBtn && revokeModal) {
        cancelRevokeBtn.addEventListener('click', closeRevokeModal);
    }

    if (confirmRevokeBtn && revokeModal) {
        confirmRevokeBtn.addEventListener('click', async function() {
            if (!pendingRevokeUid) return;
            confirmRevokeBtn.disabled = true;
            const r = await C.post('mentor-share/revoke', 'revoke', { snapshot_uid: pendingRevokeUid }, { freshAction: true });
            if (r.ok) {
                if (pendingRevokeCard) {
                    pendingRevokeCard.querySelector('.rw7-share-status').textContent = 'Sharing stopped';
                }
                if (pendingRevokeBtn) {
                    pendingRevokeBtn.remove();
                }
                updateShareSummaryPod();
                closeRevokeModal();
                C.toast('Sharing stopped. Your mentor can no longer see this snapshot.');
            } else {
                if (r.status !== 409) { C.toast('Could not stop sharing: ' + r.error); }
            }
            confirmRevokeBtn.disabled = false;
            pendingRevokeUid = null;
        });
    }

    // Escape & Focus Trap inside active modal
    document.addEventListener('keydown', function(e) {
        const activeModal = (shareModal && shareModal.style.display === 'flex') ? shareModal
            : ((revokeModal && revokeModal.style.display === 'flex') ? revokeModal : null);
        if (!activeModal) return;
        if (e.key === 'Escape') {
            if (activeModal === shareModal) { closeShareModal(); }
            else { closeRevokeModal(); }
            return;
        }
        if (e.key === 'Tab') {
            const focusables = activeModal.querySelectorAll('button:not([disabled]), [href], input, select, textarea, [tabindex]:not([tabindex="-1"])');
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
    });
})();
</script>

<script>
/* Wave 2: Circle-of-Control split + Study-Bug squash meter + Top 3-Pod Summary Strip. Event-driven only. */
(function () {
    'use strict';
    var list = document.getElementById('rw7-worry-list');
    var addBtn = document.getElementById('btn-add-worry');
    var bugList = document.getElementById('rw7-bug-list');

    function setText(id, v) {
        var el = document.getElementById(id);
        if (el && el.textContent !== String(v)) { el.textContent = String(v); }
    }
    function setWidth(id, pct) {
        var el = document.getElementById(id);
        if (el) { el.style.width = Math.max(0, Math.min(100, pct)) + '%'; }
    }

    function paintCircle() {
        if (!list) { return; }
        var control = 0, influence = 0, outside = 0, steps = 0;
        list.querySelectorAll('.cnm-rw7-worry-row').forEach(function (row) {
            var text = row.querySelector('.rw7-w-text');
            if (!text || text.value.trim() === '') { return; }
            var bucket = (row.querySelector('.rw7-w-bucket') || {}).value || 'control';
            if (bucket === 'outside') { outside++; } else if (bucket === 'influence') { influence++; } else { control++; }
            var step = row.querySelector('.rw7-w-step');
            if (step && step.value.trim() !== '') { steps++; }
        });
        var inside = control + influence;
        var total = inside + outside;
        var pct = total > 0 ? Math.round((inside / total) * 100) : 0;
        setText('cnmRwCocInside', inside);
        setText('cnmRwCocOutside', outside);
        setText('cnmRwCocInsideDetail', control + ' control · ' + influence + ' influence');
        setText('cnmRwCocStepDetail', steps + ' small next step' + (steps === 1 ? '' : 's') + ' written');
        setWidth('cnmRwCocBarIn', pct);
        var bar = document.getElementById('cnmRwCocBar');
        if (bar) { bar.setAttribute('aria-label', pct + '% of your worries are inside your control or influence'); }
        setText('cnmRwCocNote', total === 0
            ? 'Add a worry below to see your split.'
            : (outside > 0
                ? pct + '% is yours to act on. For the ' + outside + ' outside item' + (outside === 1 ? '' : 's') + ', notice it and let it go for now.'
                : 'Everything listed is yours to act on. Pick the smallest next step first.'));

        // Sync Top Summary Pod 1
        setText('cnmRwPodCircleVal', inside + ' actionable');
        setText('cnmRwPodCircleSub', steps + ' next step' + (steps === 1 ? '' : 's') + ' ready · ' + outside + ' outside noise');
    }

    function paintBugs() {
        if (!bugList) { return; }
        var counts = { open: 0, watching: 0, resolved: 0 };
        bugList.querySelectorAll('.rw7-bug').forEach(function (card) {
            var s = card.getAttribute('data-bug-status') || 'open';
            if (!Object.prototype.hasOwnProperty.call(counts, s)) { s = 'open'; }
            counts[s]++;
        });
        var total = counts.open + counts.watching + counts.resolved;
        var rPct = total > 0 ? Math.round((counts.resolved / total) * 100) : 0;
        var wPct = total > 0 ? Math.round((counts.watching / total) * 100) : 0;
        setText('cnmRwSquashPct', rPct + '%');
        setText('cnmRwSquashResolved', counts.resolved);
        setText('cnmRwSquashWatching', counts.watching);
        setText('cnmRwSquashOpen', counts.open);
        setWidth('cnmRwSquashResolvedBar', rPct);
        setWidth('cnmRwSquashWatchingBar', Math.min(wPct, 100 - rPct));
        setText('cnmRwSquashNote', total === 0
            ? 'Track a pattern to start your squash rate.'
            : (counts.resolved > 0
                ? counts.resolved + ' of ' + total + ' patterns squashed. Each one is a workaround that worked.'
                : 'Patterns tracked: ' + total + '. Try one workaround this week and mark it Watching.'));

        // Sync Tab Counter & Top Summary Pod 2
        setText('cnmRwTabBugsCount', total);
        setText('cnmRwPodBugsVal', counts.open + ' open');
        setText('cnmRwPodBugsSub', counts.watching + ' watching · ' + counts.resolved + ' resolved');
    }

    if (list) {
        list.addEventListener('input', paintCircle);
        list.addEventListener('change', paintCircle);
        list.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('.rw7-w-remove')) { setTimeout(paintCircle, 0); }
        });
    }
    if (addBtn) { addBtn.addEventListener('click', function () { setTimeout(paintCircle, 0); }); }
    document.addEventListener('cnm-rw7-circle-changed', paintCircle);
    document.addEventListener('cnm-rw7-bugs-changed', paintBugs);

    paintCircle();
    paintBugs();
})();
</script>
