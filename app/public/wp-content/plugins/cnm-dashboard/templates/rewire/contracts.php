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
?>
<div class="cnm-rewire-container" id="cnm-rewire-contracts-root" data-rewire7-root="1"
     data-revision="<?php echo esc_attr((string) $revision); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>">

    <!-- Mental Armor Studio navigation (Workspace / Logs / Contracts / Bio-Reset) -->
    <nav class="cnm-rw-studio-nav" aria-label="REWIRE Mental Armor Studio">
        <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🧭</span><span>Workspace</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">📓</span><span>Logs</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>" class="cnm-rw-studio-link is-active" aria-current="page"><span aria-hidden="true">🎯</span><span>Contracts</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🌬️</span><span>Bio-Reset</span></a>
    </nav>

    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge">REWIRE · Study Patterns</div>
        <h1>Circle of Control &amp; Study Patterns</h1>
        <p class="cnm-rewire-hero-lead">
            Sort what is in your hands from what is not, track recurring study-pattern bugs and the workarounds you try,
            and, only if you choose, share a frozen copy with your assigned mentor.
        </p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <span>[Private to student] Nothing here is shared with a mentor unless you press Share.</span>
        </div>
    </div>

    <div class="cnm-rewire-nav-strip" role="tablist" aria-label="Study contract sections">
        <button type="button" class="cnm-rewire-tab-btn active" role="tab" aria-selected="true" aria-controls="section-circle" id="tab-circle">Circle of Control</button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-bugs" id="tab-bugs">Study Pattern Bugs (<?php echo count($bugs); ?>)</button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-share" id="tab-share">Share with Mentor</button>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-rewire-tab-btn">Reset Routine &rarr;</a>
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
        <div class="cnm-rewire-card">
            <h2 class="cnm-rewire-card-title">Circle of Control worksheet</h2>
            <p class="cnm-rewire-card-sub">Write each worry once, place it in a circle, and note one small step you can take. Skip anything that is not useful.</p>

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
                        <span class="cnm-rw-coc-detail" id="cnmRwCocInsideDetail">0 control · 0 influence</span>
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

            <div id="rw7-worry-list" class="cnm-rw7-worry-list">
                <?php foreach ($worries as $w): ?>
                    <div class="cnm-rw7-worry-row">
                        <input type="text" class="cnm-rewire-input rw7-w-text" aria-label="Worry" maxlength="300" value="<?php echo esc_attr($w['text'] ?? ''); ?>">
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
                <textarea id="circle-reflection" class="cnm-rewire-textarea" maxlength="2000"><?php echo esc_textarea($circle['reflection'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-circle-reflection" style="display: none;">Draft recovered</span>
            </div>

            <button type="button" id="btn-save-circle" class="cnm-rewire-btn cnm-rewire-btn-primary">Save worksheet</button>
        </div>
    </div>

    <!-- ============================ STUDY PATTERN BUGS ============================ -->
    <div id="section-bugs" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-bugs">
        <div class="cnm-rewire-card">
            <h2 class="cnm-rewire-card-title">Study pattern bug tracker</h2>
            <p class="cnm-rewire-card-sub">A bug is a repeatable pattern, not a flaw in you. Name it, note what sets it off, and try a workaround.</p>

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

            <form id="form-bug" class="cnm-rw7-form" novalidate>
                <div class="cnm-rewire-form-group">
                    <label for="bug-pattern" class="cnm-rewire-label">Pattern I noticed</label>
                    <input type="text" id="bug-pattern" class="cnm-rewire-input" maxlength="300" placeholder="e.g. I open my phone right after a hard question">
                    <span class="cnm-draft-indicator" id="draft-ind-bug-pattern" style="display: none;">Draft recovered</span>
                </div>
                <div class="cnm-rewire-form-group">
                    <label for="bug-trigger" class="cnm-rewire-label">What usually sets it off?</label>
                    <input type="text" id="bug-trigger" class="cnm-rewire-input" maxlength="300">
                    <span class="cnm-draft-indicator" id="draft-ind-bug-trigger" style="display: none;">Draft recovered</span>
                </div>
                <div class="cnm-rewire-form-group">
                    <label for="bug-workaround" class="cnm-rewire-label">Workaround to try</label>
                    <textarea id="bug-workaround" class="cnm-rewire-textarea" maxlength="1000"></textarea>
                    <span class="cnm-draft-indicator" id="draft-ind-bug-workaround" style="display: none;">Draft recovered</span>
                </div>
                <button type="submit" id="btn-add-bug" class="cnm-rewire-btn cnm-rewire-btn-primary">Add to tracker</button>
            </form>

            <h3 class="cnm-rw7-h3">Tracked patterns</h3>
            <div id="rw7-bug-list" class="cnm-rewire-entry-list">
                <?php if (empty($bugs)): ?>
                    <p class="cnm-rw7-empty" id="rw7-empty-bugs">No patterns tracked yet. Add one when you notice it.</p>
                <?php endif; ?>
                <?php foreach ($bugs as $b): ?>
                    <div class="cnm-rewire-entry-card rw7-bug" data-bug-id="<?php echo esc_attr($b['bug_id'] ?? ''); ?>" data-bug-status="<?php echo esc_attr(isset($statusLabels[$b['status'] ?? '']) ? (string) $b['status'] : 'open'); ?>">
                        <div class="cnm-rewire-entry-header">
                            <strong class="cnm-rw7-wrap"><?php echo esc_html($b['pattern'] ?? ''); ?></strong>
                            <span class="cnm-rewire-badge rw7-bug-status"><?php echo esc_html($statusLabels[$b['status'] ?? 'open'] ?? 'Open'); ?></span>
                        </div>
                        <?php if (!empty($b['trigger'])): ?><div class="cnm-rw7-wrap"><strong>Trigger:</strong> <?php echo esc_html($b['trigger']); ?></div><?php endif; ?>
                        <?php if (!empty($b['workaround'])): ?><div class="cnm-rw7-wrap"><strong>Workaround:</strong> <?php echo esc_html($b['workaround']); ?></div><?php endif; ?>
                        <div class="cnm-rw7-actions">
                            <?php foreach ($statusLabels as $sk => $sl): ?>
                                <?php $isBugActive = (($b['status'] ?? 'open') === $sk); ?>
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
                    <textarea id="share-note" class="cnm-rewire-textarea" maxlength="1000"></textarea>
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
    <div id="cnmSharePreviewModal" class="cnm-rewire-modal" style="display: none; position: fixed; inset: 0; background: rgba(2, 6, 23, 0.75); backdrop-filter: blur(8px); z-index: 9999; align-items: center; justify-content: center; padding: 20px;" role="dialog" aria-modal="true" aria-labelledby="cnmSharePreviewTitle">
        <div style="background: #0f172a; border: 1px solid #334155; border-radius: 14px; max-width: 520px; width: 100%; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.5);">
            <h3 id="cnmSharePreviewTitle" style="color: #F4F7FC; margin: 0 0 8px; font-size: 18px;">Preview Shared Snapshot</h3>
            <p style="color: #94a3b8; font-size: 13.5px; margin: 0 0 16px;">
                You are about to share an immutable snapshot with your assigned mentor (<strong style="color: #F2B84B;"><?php echo esc_html($mentor['display_name'] ?? 'Mentor'); ?></strong>).
            </p>
            <div id="cnmSharePreviewSections" style="background: #020617; border: 1px solid #1e293b; border-radius: 8px; padding: 12px; margin-bottom: 16px; font-size: 13px; color: #cbd5e1;"></div>
            <p style="font-size: 12px; color: #64748b; margin: 0 0 20px;">
                🔒 Privacy Guarantee: Your Inner Study Script, Self-Definition, and personal reflections can NEVER be viewed by anyone else.
            </p>
            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <button type="button" id="btnCancelSharePreview" class="cnm-rewire-btn cnm-rewire-btn-ghost" style="min-height: 44px;">Cancel</button>
                <button type="button" id="btnConfirmShareSnapshot" class="cnm-rewire-btn cnm-rewire-btn-primary" style="min-height: 44px;">Confirm &amp; Share</button>
            </div>
        </div>
    </div>

    <!-- Revoke Confirmation Modal -->
    <div id="cnmRevokeConfirmModal" class="cnm-rewire-modal" style="display: none; position: fixed; inset: 0; background: rgba(2, 6, 23, 0.75); backdrop-filter: blur(8px); z-index: 9999; align-items: center; justify-content: center; padding: 20px;" role="dialog" aria-modal="true" aria-labelledby="cnmRevokeConfirmTitle">
        <div style="background: #0f172a; border: 1px solid #334155; border-radius: 14px; max-width: 480px; width: 100%; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.5);">
            <h3 id="cnmRevokeConfirmTitle" style="color: #F4F7FC; margin: 0 0 8px; font-size: 18px;">Stop Sharing Snapshot?</h3>
            <p style="color: #94a3b8; font-size: 13.5px; margin: 0 0 20px;">
                Are you sure you want to stop sharing this snapshot? Your mentor will no longer be able to view this review or its contract notes.
            </p>
            <div style="display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;">
                <button type="button" id="btnCancelRevoke" class="cnm-rewire-btn cnm-rewire-btn-ghost" style="min-height: 44px;">Keep Sharing</button>
                <button type="button" id="btnConfirmRevoke" class="cnm-rewire-btn cnm-rewire-btn-secondary" style="min-height: 44px; background: rgba(239, 68, 68, 0.15); border-color: rgba(239, 68, 68, 0.4); color: #fca5a5;">Stop Sharing</button>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/_slice7-js.php'; ?>
<script>
(function() {
    'use strict';
    const C = window.CNMRewire7;

    // Tabs
    const tabs = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');
    tabs.forEach(function(btn) {
        btn.addEventListener('click', function() {
            tabs.forEach(function(b) { b.classList.remove('active'); b.setAttribute('aria-selected', 'false'); });
            sections.forEach(function(s) { s.style.display = 'none'; });
            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
            const t = document.getElementById(btn.getAttribute('aria-controls'));
            if (t) { t.style.display = 'block'; }
        });
    });

    // Drafts
    C.bindDraft('circle-reflection', 'circle');
    C.bindDraft('bug-pattern', 'bug');
    C.bindDraft('bug-trigger', 'bug');
    C.bindDraft('bug-workaround', 'bug');
    C.bindDraft('share-note', 'share');

    const bucketLabels = <?php echo wp_json_encode($bucketLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // ---- Circle of Control ----
    const list = document.getElementById('rw7-worry-list');

    function bindRow(row) {
        row.querySelectorAll('input, select').forEach(function(el) {
            el.addEventListener('input', function() { C.clearPending('circle'); });
            el.addEventListener('change', function() { C.clearPending('circle'); });
        });
        const rm = row.querySelector('.rw7-w-remove');
        if (rm) {
            rm.addEventListener('click', function() { row.remove(); C.clearPending('circle'); });
        }
    }

    function buildRow() {
        const row = document.createElement('div');
        row.className = 'cnm-rw7-worry-row';

        const text = document.createElement('input');
        text.type = 'text'; text.className = 'cnm-rewire-input rw7-w-text'; text.maxLength = 300;
        text.setAttribute('aria-label', 'Worry');

        const sel = document.createElement('select');
        sel.className = 'cnm-rewire-select rw7-w-bucket';
        sel.setAttribute('aria-label', 'Which circle');
        Object.keys(bucketLabels).forEach(function(k) {
            const o = document.createElement('option');
            o.value = k; o.textContent = bucketLabels[k];
            sel.appendChild(o);
        });

        const step = document.createElement('input');
        step.type = 'text'; step.className = 'cnm-rewire-input rw7-w-step'; step.maxLength = 300;
        step.placeholder = 'One small next step';
        step.setAttribute('aria-label', 'One small next step');

        const rm = document.createElement('button');
        rm.type = 'button'; rm.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-w-remove';
        rm.textContent = 'Remove';
        rm.setAttribute('aria-label', 'Remove this worry');

        row.appendChild(text); row.appendChild(sel); row.appendChild(step); row.appendChild(rm);
        bindRow(row);
        return row;
    }

    list.querySelectorAll('.cnm-rw7-worry-row').forEach(bindRow);

    document.getElementById('btn-add-worry').addEventListener('click', function() {
        const row = buildRow();
        list.appendChild(row);
        row.querySelector('.rw7-w-text').focus();
        C.clearPending('circle');
    });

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
        if (r.ok) { C.clearDraft('circle-reflection'); C.toast('Worksheet saved.'); }
        else if (r.status !== 409) { C.toast('Could not save: ' + r.error); }
        btn.disabled = false;
    });

    // ---- Bugs ----
    const bugList = document.getElementById('rw7-bug-list');
    const statusLabels = <?php echo wp_json_encode($statusLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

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
                    card.querySelector('.rw7-bug-status').textContent = statusLabels[btn.getAttribute('data-status')] || '';
                    card.setAttribute('data-bug-status', btn.getAttribute('data-status') || 'open');
                    card.querySelectorAll('.rw7-bug-set').forEach(function(b) {
                        const isMatch = b.getAttribute('data-status') === btn.getAttribute('data-status');
                        b.classList.toggle('is-active', isMatch);
                        b.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
                    });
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

            const card = document.createElement('div');
            card.className = 'cnm-rewire-entry-card rw7-bug';
            card.setAttribute('data-bug-id', b.bug_id);
            card.setAttribute('data-bug-status', 'open');

            const head = document.createElement('div');
            head.className = 'cnm-rewire-entry-header';
            const strong = document.createElement('strong');
            strong.className = 'cnm-rw7-wrap'; strong.textContent = b.pattern;
            const badge = document.createElement('span');
            badge.className = 'cnm-rewire-badge rw7-bug-status'; badge.textContent = statusLabels.open;
            head.appendChild(strong); head.appendChild(badge);
            card.appendChild(head);
            addLine(card, 'Trigger:', b.trigger);
            addLine(card, 'Workaround:', b.workaround);

            const actions = document.createElement('div');
            actions.className = 'cnm-rw7-actions';
            Object.keys(statusLabels).forEach(function(k) {
                const sb = document.createElement('button');
                sb.type = 'button'; sb.className = 'cnm-rewire-btn cnm-rewire-btn-ghost rw7-bug-set';
                sb.setAttribute('data-status', k); sb.textContent = statusLabels[k];
                actions.appendChild(sb);
            });
            card.appendChild(actions);
            bugList.insertBefore(card, bugList.firstChild);
            bindBugButtons(card);
            document.dispatchEvent(new CustomEvent('cnm-rw7-bugs-changed'));
            C.toast('Pattern added.');
        } else if (r.status !== 409) { C.toast('Could not add: ' + r.error); }
        btn.disabled = false;
    });

    // ---- Share ----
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
    let pendingRevokeUid = null;
    let pendingRevokeCard = null;
    let pendingRevokeBtn = null;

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
            shareModal.style.display = 'flex';
            if (confirmShareBtn) { confirmShareBtn.focus(); }
        });

        if (cancelShareBtn) {
            cancelShareBtn.addEventListener('click', function() { shareModal.style.display = 'none'; });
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
                    shareModal.style.display = 'none';
                    C.toast('Snapshot shared with your mentor.');
                    setTimeout(function() { window.location.reload(); }, 900);
                } else if (r.status !== 409) {
                    C.toast('Could not share: ' + r.error);
                }
                confirmShareBtn.disabled = false;
            });
        }
    }

    document.querySelectorAll('.rw7-share-revoke').forEach(function(btn) {
        btn.addEventListener('click', function() {
            const card = btn.closest('.rw7-share');
            pendingRevokeUid = card.getAttribute('data-snapshot-uid');
            pendingRevokeCard = card;
            pendingRevokeBtn = btn;
            if (revokeModal) {
                revokeModal.style.display = 'flex';
            }
        });
    });

    if (cancelRevokeBtn && revokeModal) {
        cancelRevokeBtn.addEventListener('click', function() {
            revokeModal.style.display = 'none';
            pendingRevokeUid = null;
        });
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
                revokeModal.style.display = 'none';
                C.toast('Sharing stopped. Your mentor can no longer see this snapshot.');
            } else {
                if (r.status !== 409) { C.toast('Could not stop sharing: ' + r.error); }
            }
            confirmRevokeBtn.disabled = false;
            pendingRevokeUid = null;
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') return;
        if (shareModal && shareModal.style.display === 'flex') {
            shareModal.style.display = 'none';
        }
        if (revokeModal && revokeModal.style.display === 'flex') {
            revokeModal.style.display = 'none';
            pendingRevokeUid = null;
        }
    });
})();
</script>

<script>
/* Wave 2: Circle-of-Control split + Study-Bug squash meter. Event-driven only (no MutationObserver). */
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
    }

    if (list) {
        list.addEventListener('input', paintCircle);
        list.addEventListener('change', paintCircle);
        list.addEventListener('click', function (e) {
            if (e.target && e.target.closest && e.target.closest('.rw7-w-remove')) { setTimeout(paintCircle, 0); }
        });
    }
    if (addBtn) { addBtn.addEventListener('click', function () { setTimeout(paintCircle, 0); }); }
    document.addEventListener('cnm-rw7-bugs-changed', paintBugs);

    paintCircle();
    paintBugs();
})();
</script>
