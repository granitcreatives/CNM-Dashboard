<?php
/**
 * REWIRE Slice 7: Reset Routine (pauseable, optional, non-judgmental).
 *
 * @var array $payload
 * @var int   $studentId
 */

$protocol = is_array($payload['reset_protocol'] ?? null) ? $payload['reset_protocol'] : ['steps' => []];
$steps    = is_array($protocol['steps'] ?? null) ? $protocol['steps'] : [];
$events   = is_array($payload['reset_events'] ?? null) ? $payload['reset_events'] : [];
$revision = (int) ($payload['revision'] ?? 1);

// Resume the most recent unfinished session, if any.
$active = null;
foreach ($events as $ev) {
    if (in_array($ev['status'] ?? '', ['in_progress', 'paused'], true)) {
        $active = $ev;
        break;
    }
}
$completedIds = $active ? (array) ($active['completed_steps'] ?? []) : [];
$currentStep  = $active ? (string) ($active['current_step'] ?? '') : '';
$status       = $active ? (string) ($active['status'] ?? '') : '';
$recent       = array_slice(array_filter($events, static fn($e) => ($e['status'] ?? '') === 'completed'), 0, 5);
?>
<div class="cnm-rewire-container" id="cnm-rewire-reset-root" data-rewire7-root="1"
     data-revision="<?php echo esc_attr((string) $revision); ?>"
     data-student-id="<?php echo esc_attr((string) $studentId); ?>"
     data-session-id="<?php echo esc_attr((string) ($active['session_id'] ?? '')); ?>">

    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge" data-cnm-lex="rewire.nav.reset"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.nav.reset', (int) $studentId, '2-Minute Calm Break') : 'REWIRE · Bio-Reset & Grounding'); ?></div>
        <h1 data-cnm-lex="rewire.reset.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.reset.title', (int) $studentId, '2-Minute Calm Break') : ($protocol['title'] ?? 'Reset & Refocus Routine')); ?></h1>
        <p class="cnm-rewire-hero-lead" data-cnm-lex="rewire.reset.sub"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.reset.sub', (int) $studentId, 'Take two quiet minutes to breathe and reset your mind before your next study session.') : ($protocol['lead'] ?? '')); ?></p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg class="cnm-rw-svg-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span><span class="cnm-rw-privacy-tag">[Private to student]</span> Your reset sessions are visible only to you.</span>
        </div>
    </div>

    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <span id="cnm-rewire-toast-text">Saved.</span>
    </div>

    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner" style="display: none;" role="alert">
        <span id="cnm-rewire-conflict-msg">This page is out of date. Reload to continue.</span>
        <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();">Reload &amp; Reconcile</button>
    </div>

    <!-- Wave 2: 3-Protocol Bio-Reset Engine (client-only pacer; nothing is saved or shared) -->
    <section class="cnm-rewire-card cnm-rw-bio" id="cnmRwBioResetEngine" aria-labelledby="cnmRwBioTitle">
        <div class="cnm-rw-bio-head">
            <div>
                <span class="cnm-rw-eyebrow">BIO-RESET ENGINE &middot; OPTIONAL &middot; STOP ANY TIME</span>
                <h2 class="cnm-rewire-card-title" id="cnmRwBioTitle">Pick a 1-minute reset</h2>
                <p class="cnm-rewire-card-sub">Simple breathing and attention exercises many students use before a study block or a mock. If anything feels uncomfortable, stop and breathe normally.</p>
            </div>
            <button type="button" class="cnm-rw-chip" id="cnmRwBioSoundToggle" aria-pressed="false">
                <svg id="cnmRwBioSoundIconOff" class="cnm-rw-svg-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M13.73 21a2 2 0 0 1-3.46 0"/><path d="M18.63 13A17.89 17.89 0 0 1 18 8"/><path d="M6.26 6.26A5.86 5.86 0 0 0 6 8c0 7-3 9-3 9h14"/><path d="M18 8a6 6 0 0 0-9.33-5"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                <svg id="cnmRwBioSoundIconOn" class="cnm-rw-svg-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" style="display: none;"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                <span id="cnmRwBioSoundLabel">Chime: Off</span>
            </button>
        </div>

        <div class="cnm-rw-bio-protocols" role="radiogroup" aria-label="Choose a reset protocol">
            <button type="button" class="cnm-rw-bio-proto is-active" role="radio" aria-checked="true" tabindex="0" data-protocol="box">
                <strong>1. Box Breathing 4-4-4-4</strong>
                <span>Inhale 4 &middot; Hold 4 &middot; Exhale 4 &middot; Hold 4</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" tabindex="-1" data-protocol="sigh">
                <strong>2. Double-Inhale Sigh</strong>
                <span>Inhale 2s + top-up 1s &middot; Long exhale 6s</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" tabindex="-1" data-protocol="ground">
                <strong>3. 5-4-3-2-1 Exam-Nerves Grounding</strong>
                <span>See 5 &middot; Feel 4 &middot; Hear 3 &middot; Smell 2 &middot; Notice 1</span>
            </button>
        </div>

        <div class="cnm-rw-bio-stage">
            <div class="cnm-rw-bio-ring-wrap">
                <svg class="cnm-rw-bio-ring" viewBox="0 0 200 200" aria-hidden="true" focusable="false">
                    <defs>
                        <linearGradient id="cnmRwBioGrad" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stop-color="#F2B84B"/>
                            <stop offset="100%" stop-color="#4ADE80"/>
                        </linearGradient>
                    </defs>
                    <circle cx="100" cy="100" r="86" fill="none" stroke="#1E2C42" stroke-width="10"/>
                    <circle id="cnmRwBioRingProgress" cx="100" cy="100" r="86" fill="none" stroke="url(#cnmRwBioGrad)" stroke-width="10" stroke-linecap="round" stroke-dasharray="540.35" stroke-dashoffset="540.35" transform="rotate(-90 100 100)"/>
                </svg>
                <div class="cnm-rw-bio-orb" id="cnmRwBioOrb" aria-hidden="true"></div>
                <div class="cnm-rw-bio-center">
                    <span class="cnm-rw-bio-phase" id="cnmRwBioPhase" aria-live="polite">Ready</span>
                    <span class="cnm-rw-bio-count" id="cnmRwBioCount">64s</span>
                </div>
            </div>
            <div class="cnm-rw-bio-side">
                <p class="cnm-rw-bio-instruction" id="cnmRwBioInstruction">Press Start 1-Min Pacer here (or Begin below) whenever you are ready. Pause or stop at any point.</p>
                <p class="cnm-rw-bio-meta" id="cnmRwBioMeta">Round 0 of 4</p>
                <div class="cnm-rw-bio-actions">
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-primary" id="cnmRwBioStartPause" style="min-height: 44px;">
                        <svg id="cnmRwBioStartIcon" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><polygon points="6 4 20 12 6 20 6 4"/></svg>
                        <svg id="cnmRwBioPauseIcon" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false" style="display: none;"><rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/></svg>
                        <span id="cnmRwBioStartLabel">Start 1-Min Pacer</span>
                    </button>
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-ghost" id="cnmRwBioStop" style="min-height: 44px;" disabled>Reset Pacer</button>
                </div>
            </div>
        </div>
    </section>

    <div class="cnm-rewire-card">
        <div class="cnm-rw7-checklist-head">
            <div>
                <h2 class="cnm-rewire-card-title">5-Step Study-Break Checklist</h2>
                <p class="cnm-rw7-wrap cnm-rw7-checklist-note" id="rw7-reset-note"><?php echo esc_html($protocol['note'] ?? ''); ?></p>
            </div>
            <span id="rw7-steps-progress-pill" class="cnm-rw7-progress-pill" aria-live="polite">
                <?php echo esc_html(count($completedIds) . ' of ' . count($steps) . ' steps checked'); ?>
            </span>
        </div>
        <?php
        $statusClass = 'is-idle';
        if ($status === 'paused') { $statusClass = 'is-paused'; }
        elseif ($status === 'in_progress') { $statusClass = 'is-running'; }
        ?>
        <p id="rw7-reset-status" class="cnm-rw7-status <?php echo esc_attr($statusClass); ?>" role="status" aria-live="polite">
            <?php
            if ($status === 'paused') { echo 'Paused. Resume whenever you are ready.'; }
            elseif ($status === 'in_progress') { echo 'In progress. Pause or stop any time.'; }
            else { echo 'Not started. Begin when you want a short reset.'; }
            ?>
        </p>

        <ol id="rw7-reset-steps" class="cnm-rw7-steps">
            <?php foreach ($steps as $stepIndex => $step):
                $sid  = (string) $step['id'];
                $done = in_array($sid, $completedIds, true);
                ?>
                <li class="cnm-rw7-step<?php echo $done ? ' is-done' : ''; ?><?php echo ($sid === $currentStep) ? ' is-current' : ''; ?>"
                    data-step-id="<?php echo esc_attr($sid); ?>"
                    <?php echo ($sid === $currentStep) ? 'aria-current="step"' : ''; ?>>
                    <span class="cnm-rw7-step-num" aria-hidden="true"><?php echo esc_html(sprintf('%02d', ((int) $stepIndex) + 1)); ?></span>
                    <div class="cnm-rw7-step-body">
                        <strong class="cnm-rw7-wrap"><?php echo esc_html($step['title']); ?></strong>
                        <span class="cnm-rw7-wrap"><?php echo esc_html($step['body']); ?></span>
                    </div>
                    <label class="cnm-rw7-check">
                        <input type="checkbox" class="rw7-step-done" <?php checked($done); ?>>
                        <span>Done</span>
                    </label>
                </li>
            <?php endforeach; ?>
        </ol>

        <div class="cnm-rw7-actions" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;">
            <button type="button" id="btn-reset-start" class="cnm-rewire-btn cnm-rewire-btn-primary" style="min-height: 44px;"><?php echo ($status === 'paused') ? 'Resume' : (($status === 'in_progress') ? 'Continue' : 'Begin'); ?></button>
            <button type="button" id="btn-reset-pause" class="cnm-rewire-btn cnm-rewire-btn-secondary" style="min-height: 44px;">Pause</button>
            <button type="button" id="btn-reset-complete" class="cnm-rewire-btn cnm-rewire-btn-secondary" style="min-height: 44px; min-width: 180px;">&#10003; Finish &amp; Log Reset</button>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-rewire-btn cnm-rewire-btn-primary" id="cnmResetReturnTodayBtn" style="display: <?php echo ($status === 'completed') ? 'inline-flex' : 'none'; ?>; min-height: 44px; text-decoration: none; align-items: center; justify-content: center;">Calm &amp; Ready &mdash; Return to Today&#39;s #1 Study Step &rarr;</a>
        </div>

        <div class="cnm-rewire-form-group" style="margin-top: 16px;">
            <div class="cnm-rw7-note-meta">
                <label for="reset-note" class="cnm-rewire-label" style="margin-bottom: 0;">One thing I control right now (optional)</label>
                <span id="reset-note-counter" class="cnm-rw7-char-counter" aria-live="polite"><?php echo esc_html(strlen((string) ($active['note'] ?? '')) . ' / 500'); ?></span>
            </div>
            <textarea id="reset-note" class="cnm-rewire-textarea" maxlength="500" placeholder="e.g. Solve the next 5 questions calmly without checking the clock..."><?php echo esc_textarea((string) ($active['note'] ?? '')); ?></textarea>
            <span class="cnm-draft-indicator" id="draft-ind-reset-note" style="display: none;">Draft recovered</span>
        </div>
    </div>

    <div class="cnm-rewire-card" id="rw7-recent-resets-card">
        <h2 class="cnm-rewire-card-title">Recent resets</h2>
        <div id="rw7-recent-resets-list" class="cnm-rewire-entry-list">
            <?php if (empty($recent)): ?>
                <p class="cnm-rw7-empty" id="rw7-empty-resets">No completed resets logged yet &mdash; take a short pause whenever you want one.</p>
            <?php else: ?>
                <?php foreach ($recent as $r): ?>
                    <div class="cnm-rewire-entry-card rw7-recent-reset-item">
                        <span class="cnm-rewire-entry-date"><?php echo esc_html((string) ($r['updated_at'] ?? '')); ?></span>
                        <div class="cnm-rw7-wrap"><?php echo esc_html(count((array) ($r['completed_steps'] ?? [])) . ' of ' . count($steps) . ' steps completed'); ?></div>
                        <?php if (!empty($r['note'])): ?>
                            <div class="cnm-rw7-recent-note" style="margin-top: 6px; font-size: 13px; color: var(--cnm-rw-text-sub, #94A3B8); font-style: italic;">&ldquo;<?php echo esc_html((string) $r['note']); ?>&rdquo;</div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/_slice7-js.php'; ?>
<script>
(function() {
    'use strict';
    const C = window.CNMRewire7;
    const rootEl = document.getElementById('cnm-rewire-reset-root');
    let sessionId = rootEl.getAttribute('data-session-id') || '';
    const stepEls = Array.prototype.slice.call(document.querySelectorAll('#rw7-reset-steps .cnm-rw7-step'));
    const statusEl = document.getElementById('rw7-reset-status');
    const startBtn = document.getElementById('btn-reset-start');
    const progressPill = document.getElementById('rw7-steps-progress-pill');
    const noteEl = document.getElementById('reset-note');
    const noteCounter = document.getElementById('reset-note-counter');
    const recentList = document.getElementById('rw7-recent-resets-list');
    let state = <?php echo wp_json_encode($status ?: 'idle', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    C.bindDraft('reset-note', 'reset');

    function paintNoteCounter() {
        if (!noteEl || !noteCounter) { return; }
        noteCounter.textContent = String((noteEl.value || '').length) + ' / 500';
    }
    if (noteEl) {
        noteEl.addEventListener('input', paintNoteCounter);
        paintNoteCounter();
    }

    function completedIds() {
        return stepEls.filter(function(li) { return li.querySelector('.rw7-step-done').checked; })
            .map(function(li) { return li.getAttribute('data-step-id'); });
    }

    function currentStepId() {
        const done = completedIds();
        const next = stepEls.find(function(li) { return done.indexOf(li.getAttribute('data-step-id')) === -1; });
        return next ? next.getAttribute('data-step-id') : stepEls[stepEls.length - 1].getAttribute('data-step-id');
    }

    function paint() {
        const cur = currentStepId();
        const doneCount = completedIds().length;
        stepEls.forEach(function(li) {
            const done = li.querySelector('.rw7-step-done').checked;
            li.classList.toggle('is-done', done);
            li.classList.toggle('is-current', li.getAttribute('data-step-id') === cur && state !== 'completed');
            if (li.getAttribute('data-step-id') === cur && state !== 'completed') { li.setAttribute('aria-current', 'step'); }
            else { li.removeAttribute('aria-current'); }
        });
        if (progressPill) {
            progressPill.textContent = String(doneCount) + ' of ' + String(stepEls.length) + ' steps checked';
            progressPill.classList.toggle('is-all-done', stepEls.length > 0 && doneCount === stepEls.length);
        }
        const labels = {
            idle: 'Not started. Begin when you want a short reset.',
            in_progress: 'In progress. Pause or stop any time.',
            paused: 'Paused. Resume whenever you are ready.',
            completed: 'Finished. Well done for taking a pause.'
        };
        statusEl.textContent = labels[state] || labels.idle;
        statusEl.classList.remove('is-idle', 'is-running', 'is-paused', 'is-completed');
        statusEl.classList.add(
            state === 'in_progress' ? 'is-running' :
            (state === 'paused' ? 'is-paused' :
            (state === 'completed' ? 'is-completed' : 'is-idle'))
        );
        startBtn.textContent = state === 'paused' ? 'Resume' : (state === 'in_progress' ? 'Continue' : 'Begin');
    }

    async function save(nextState, btn) {
        // Every action changes the payload, so each save uses a fresh action_id.
        btn.disabled = true;
        const doneArr = completedIds();
        const payload = {
            status: nextState,
            current_step: currentStepId(),
            completed_steps: doneArr,
            note: document.getElementById('reset-note').value
        };
        if (sessionId) { payload.session_id = sessionId; }
        const r = await C.post('reset-session', 'reset', payload, { freshAction: true });
        if (r.ok && r.data && r.data.session) {
            sessionId = r.data.session.session_id || sessionId;
            state = nextState;
            C.clearDraft('reset-note');
            paint();
            if (nextState === 'completed') {
                const returnTodayBtn = document.getElementById('cnmResetReturnTodayBtn');
                if (returnTodayBtn) {
                    returnTodayBtn.style.display = 'inline-flex';
                }
                if (typeof window.cnmCelebrateWin === 'function') {
                    window.cnmCelebrateWin({
                        title: 'Reset Logged ✓',
                        subtext: 'Reset completed.',
                        tone: 'emerald'
                    });
                }
                if (recentList) {
                const emptyRes = document.getElementById('rw7-empty-resets');
                if (emptyRes) { emptyRes.remove(); }
                const item = document.createElement('div');
                item.className = 'cnm-rewire-entry-card rw7-recent-reset-item';
                const dt = document.createElement('span');
                dt.className = 'cnm-rewire-entry-date';
                dt.textContent = r.data.session.updated_at || 'Just now';
                const body = document.createElement('div');
                body.className = 'cnm-rw7-wrap';
                body.textContent = doneArr.length + ' of ' + stepEls.length + ' steps completed';
                item.appendChild(dt);
                item.appendChild(body);
                const savedNote = (r.data.session.note || document.getElementById('reset-note').value || '').trim();
                if (savedNote) {
                    const noteDiv = document.createElement('div');
                    noteDiv.className = 'cnm-rw7-recent-note';
                    noteDiv.style.marginTop = '6px';
                    noteDiv.style.fontSize = '13px';
                    noteDiv.style.color = 'var(--cnm-rw-text-sub, #94A3B8)';
                    noteDiv.style.fontStyle = 'italic';
                    noteDiv.textContent = '\u201c' + savedNote + '\u201d';
                    item.appendChild(noteDiv);
                }
                recentList.insertBefore(item, recentList.firstChild);
                }
            }
            C.toast(nextState === 'paused' ? 'Paused. Your place is saved.' : (nextState === 'completed' ? 'Reset finished.' : 'Saved.'));
        } else if (r.status !== 409) {
            C.toast('Could not save: ' + r.error);
        }
        btn.disabled = false;
    }

    stepEls.forEach(function(li) {
        li.querySelector('.rw7-step-done').addEventListener('change', function() { C.clearPending('reset'); paint(); });
    });

    startBtn.addEventListener('click', function() {
        const returnTodayBtn = document.getElementById('cnmResetReturnTodayBtn');
        if (returnTodayBtn) {
            returnTodayBtn.style.display = 'none';
        }
        if (state === 'completed') {
            sessionId = '';
            stepEls.forEach(function(li) { li.querySelector('.rw7-step-done').checked = false; });
        }
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.start === 'function') {
            window.CNMRewireBioPacer.start();
        }
        save('in_progress', startBtn);
    });
    document.getElementById('btn-reset-pause').addEventListener('click', function() {
        if (state === 'idle') { C.toast('Nothing to pause yet. Press Begin first.'); return; }
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.pause === 'function') {
            window.CNMRewireBioPacer.pause();
        }
        save('paused', this);
    });
    document.getElementById('btn-reset-complete').addEventListener('click', function() {
        if (window.CNMRewireBioPacer && typeof window.CNMRewireBioPacer.stop === 'function') {
            window.CNMRewireBioPacer.stop();
        }
        save('completed', this);
    });

    paint();
})();
</script>

<script>
/* Wave 2: 3-Protocol Bio-Reset Engine. Pure client pacer: no fetch, no storage of content, nothing shared. */
(function () {
    'use strict';
    var engine = document.getElementById('cnmRwBioResetEngine');
    if (!engine) { return; }

    var PROTOCOLS = {
        box: {
            rounds: 4,
            phases: [
                { label: 'Inhale', secs: 4, orb: 'grow', text: 'Breathe in slowly through your nose.' },
                { label: 'Hold', secs: 4, orb: 'hold-big', text: 'Hold gently. Shoulders soft.' },
                { label: 'Exhale', secs: 4, orb: 'shrink', text: 'Breathe out slowly through your mouth.' },
                { label: 'Hold', secs: 4, orb: 'hold-small', text: 'Pause before the next breath.' }
            ]
        },
        sigh: {
            rounds: 5,
            phases: [
                { label: 'Inhale', secs: 2, orb: 'grow', text: 'Inhale through your nose.' },
                { label: 'Top-up', secs: 1, orb: 'grow-more', text: 'A second short sip of air on top.' },
                { label: 'Long exhale', secs: 6, orb: 'shrink', text: 'Let it all out slowly through your mouth.' }
            ]
        },
        ground: {
            rounds: 1,
            phases: [
                { label: 'See 5', secs: 15, orb: 'hold-big', text: 'Name 5 things you can see around you.' },
                { label: 'Feel 4', secs: 12, orb: 'hold-big', text: 'Notice 4 things you can feel: chair, feet, pen, desk.' },
                { label: 'Hear 3', secs: 10, orb: 'hold-big', text: 'Listen for 3 sounds, near or far.' },
                { label: 'Smell 2', secs: 8, orb: 'hold-big', text: 'Notice 2 smells, or 2 scents you like.' },
                { label: 'Notice 1', secs: 6, orb: 'hold-big', text: 'Name 1 thing you will do next in your study block.' }
            ]
        }
    };
    var CIRC = 540.35;
    var reduceMotion = (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) ||
        !!(window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.appearance && window.CNM_STUDENT_PREFS.prefs.appearance.reduced_motion);

    var protoBtns = Array.prototype.slice.call(engine.querySelectorAll('[data-protocol]'));
    var ring = document.getElementById('cnmRwBioRingProgress');
    var orb = document.getElementById('cnmRwBioOrb');
    var phaseEl = document.getElementById('cnmRwBioPhase');
    var countEl = document.getElementById('cnmRwBioCount');
    var instrEl = document.getElementById('cnmRwBioInstruction');
    var metaEl = document.getElementById('cnmRwBioMeta');
    var pacerStartBtn = document.getElementById('cnmRwBioStartPause');
    var startIcon = document.getElementById('cnmRwBioStartIcon');
    var pauseIcon = document.getElementById('cnmRwBioPauseIcon');
    var startLabel = document.getElementById('cnmRwBioStartLabel');
    var stopBtn = document.getElementById('cnmRwBioStop');
    var soundBtn = document.getElementById('cnmRwBioSoundToggle');
    var soundIconOff = document.getElementById('cnmRwBioSoundIconOff');
    var soundIconOn = document.getElementById('cnmRwBioSoundIconOn');
    var soundLabel = document.getElementById('cnmRwBioSoundLabel');

    var SOUND_KEY = 'cnm_rw_bio_chime';
    var soundOn = false;
    try { soundOn = localStorage.getItem(SOUND_KEY) === 'on'; } catch (e) {}
    if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && typeof window.CNM_STUDENT_PREFS.prefs.tools.sound_chimes !== 'undefined') {
        soundOn = !!window.CNM_STUDENT_PREFS.prefs.tools.sound_chimes;
    }

    var current = 'box';
    var timer = null;
    var running = false;
    var round = 1, phaseIdx = 0, phaseElapsed = 0, totalElapsed = 0;

    function totalSecs(p) {
        return p.phases.reduce(function (s, ph) { return s + ph.secs; }, 0) * p.rounds;
    }
    function chime(kind) {
        if (soundOn && window.CNMRewire7 && typeof window.CNMRewire7.chime === 'function') {
            window.CNMRewire7.chime(kind);
        }
    }
    function paintSound() {
        if (!soundBtn) { return; }
        soundBtn.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
        soundBtn.classList.toggle('is-active', soundOn);
        if (soundIconOff) { soundIconOff.style.display = soundOn ? 'none' : ''; }
        if (soundIconOn) { soundIconOn.style.display = soundOn ? '' : 'none'; }
        if (soundLabel) {
            soundLabel.textContent = soundOn ? 'Chime: On' : 'Chime: Off';
        }
    }
    function paintPacerBtn() {
        if (!pacerStartBtn) { return; }
        if (running) {
            if (startIcon) { startIcon.style.display = 'none'; }
            if (pauseIcon) { pauseIcon.style.display = ''; }
            if (startLabel) { startLabel.textContent = 'Pause Pacer'; }
        } else if (engine.classList.contains('is-paused')) {
            if (startIcon) { startIcon.style.display = ''; }
            if (pauseIcon) { pauseIcon.style.display = 'none'; }
            if (startLabel) { startLabel.textContent = 'Resume Pacer'; }
        } else {
            if (startIcon) { startIcon.style.display = ''; }
            if (pauseIcon) { pauseIcon.style.display = 'none'; }
            if (startLabel) { startLabel.textContent = 'Start 1-Min Pacer'; }
        }
    }
    function setOrb(state, secs) {
        if (!orb) { return; }
        orb.style.transitionDuration = reduceMotion ? '0s' : (secs + 's');
        orb.setAttribute('data-orb', state);
    }
    function paintRing() {
        var p = PROTOCOLS[current];
        var frac = Math.min(1, totalElapsed / totalSecs(p));
        if (ring) { ring.setAttribute('stroke-dashoffset', String(CIRC * (1 - frac))); }
    }
    function enterPhase() {
        var p = PROTOCOLS[current];
        var ph = p.phases[phaseIdx];
        phaseEl.textContent = ph.label;
        instrEl.textContent = ph.text;
        countEl.textContent = String(ph.secs - phaseElapsed);
        metaEl.textContent = p.rounds > 1 ? ('Round ' + round + ' of ' + p.rounds) : ('Step ' + (phaseIdx + 1) + ' of ' + p.phases.length);
        setOrb(ph.orb, ph.secs - phaseElapsed);
        chime(/exhale/i.test(ph.label) ? 'out' : 'in');
    }
    function finish() {
        stopTimer();
        running = false;
        totalElapsed = totalSecs(PROTOCOLS[current]);
        paintRing();
        phaseEl.textContent = 'Done';
        countEl.textContent = '✓';
        instrEl.textContent = 'Nice. Take that steadier feeling into your next small step.';
        setOrb('rest', 1);
        if (stopBtn) { stopBtn.disabled = true; }
        engine.classList.remove('is-running', 'is-paused');
        engine.classList.add('is-complete');
        paintPacerBtn();
        chime('done');
    }
    function tick() {
        var p = PROTOCOLS[current];
        phaseElapsed++;
        totalElapsed++;
        var ph = p.phases[phaseIdx];
        if (phaseElapsed >= ph.secs) {
            phaseElapsed = 0;
            phaseIdx++;
            if (phaseIdx >= p.phases.length) {
                phaseIdx = 0;
                round++;
                if (round > p.rounds) { finish(); return; }
            }
            enterPhase();
        } else {
            countEl.textContent = String(ph.secs - phaseElapsed);
        }
        paintRing();
    }
    function stopTimer() {
        if (timer) { clearInterval(timer); timer = null; }
    }
    function resetState() {
        stopTimer();
        running = false;
        if (orb) { orb.style.transform = ''; }
        round = 1; phaseIdx = 0; phaseElapsed = 0; totalElapsed = 0;
        paintRing();
        var p = PROTOCOLS[current];
        phaseEl.textContent = 'Ready';
        countEl.textContent = String(Math.round(totalSecs(p))) + 's';
        instrEl.textContent = 'Press Start Pacer right here (or Begin below) when you are ready. You can pause or stop at any point.';
        metaEl.textContent = p.rounds > 1 ? ('Round 0 of ' + p.rounds) : ('Step 0 of ' + p.phases.length);
        setOrb('rest', 0.6);
        if (stopBtn) { stopBtn.disabled = true; }
        engine.classList.remove('is-running', 'is-complete', 'is-paused');
        paintPacerBtn();
    }
    function start() {
        if (running) { return; }
        if (engine.classList.contains('is-complete')) { resetState(); }
        running = true;
        engine.classList.add('is-running');
        engine.classList.remove('is-paused');
        if (stopBtn) { stopBtn.disabled = false; }
        if (orb) { orb.style.transform = ''; }
        enterPhase();
        paintPacerBtn();
        timer = setInterval(tick, 1000);
    }
    function pause() {
        if (running) {
            stopTimer();
            running = false;
            engine.classList.add('is-paused');
            phaseEl.textContent = 'Paused';
            if (orb) {
                orb.style.transitionDuration = '0s';
                orb.style.transform = window.getComputedStyle(orb).transform;
            }
            paintPacerBtn();
        }
    }

    function selectProtocol(btn, focusBtn) {
        if (!btn) return;
        current = btn.getAttribute('data-protocol') || 'box';
        protoBtns.forEach(function (b) {
            var on = b === btn;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
            b.setAttribute('tabindex', on ? '0' : '-1');
        });
        engine.setAttribute('data-protocol', current);
        resetState();
        if (focusBtn) { btn.focus(); }
    }

    protoBtns.forEach(function (btn, idx) {
        btn.addEventListener('click', function () {
            selectProtocol(btn, false);
        });
        btn.addEventListener('keydown', function (e) {
            var nextIdx = -1;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { nextIdx = (idx + 1) % protoBtns.length; }
            else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { nextIdx = (idx - 1 + protoBtns.length) % protoBtns.length; }
            else if (e.key === 'Home') { nextIdx = 0; }
            else if (e.key === 'End') { nextIdx = protoBtns.length - 1; }
            if (nextIdx !== -1) {
                e.preventDefault();
                selectProtocol(protoBtns[nextIdx], true);
            }
        });
    });

    if (pacerStartBtn) {
        pacerStartBtn.addEventListener('click', function () {
            if (running) { pause(); }
            else { start(); }
        });
    }
    if (stopBtn) { stopBtn.addEventListener('click', resetState); }
    window.CNMRewireBioPacer = { start: start, pause: pause, stop: resetState };
    if (soundBtn) {
        soundBtn.addEventListener('click', function () {
            soundOn = !soundOn;
            try { localStorage.setItem(SOUND_KEY, soundOn ? 'on' : 'off'); } catch (e) {}
            paintSound();
            if (soundOn) { chime('in'); }
        });
    }
    document.addEventListener('visibilitychange', function () {
        if (document.hidden && running) { pause(); }
    });
    window.addEventListener('pagehide', stopTimer);

    window.addEventListener('cnm:prefs-changed', function (ev) {
        var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
        if (!p) return;
        if (p.tools && typeof p.tools.sound_chimes !== 'undefined') {
            soundOn = !!p.tools.sound_chimes;
            paintSound();
        }
        if (p.appearance && typeof p.appearance.reduced_motion !== 'undefined') {
            reduceMotion = !!p.appearance.reduced_motion;
        }
    });

    engine.setAttribute('data-protocol', current);
    paintSound();
    resetState();
})();
</script>
