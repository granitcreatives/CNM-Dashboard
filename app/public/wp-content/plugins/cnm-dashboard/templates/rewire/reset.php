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

    <!-- Mental Armor Studio navigation (Workspace / Logs / Contracts / Bio-Reset) -->
    <nav class="cnm-rw-studio-nav" aria-label="REWIRE Mental Armor Studio">
        <a href="<?php echo esc_url(site_url('/dashboard/rewire')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🧭</span><span>Workspace</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/logs')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">📓</span><span>Logs</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>" class="cnm-rw-studio-link"><span aria-hidden="true">🎯</span><span>Contracts</span></a>
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/reset')); ?>" class="cnm-rw-studio-link is-active" aria-current="page"><span aria-hidden="true">🌬️</span><span>Bio-Reset</span></a>
    </nav>

    <div class="cnm-rewire-hero">
        <div class="cnm-rewire-hero-badge">REWIRE · Reset</div>
        <h1><?php echo esc_html($protocol['title'] ?? 'Reset Routine'); ?></h1>
        <p class="cnm-rewire-hero-lead"><?php echo esc_html($protocol['lead'] ?? ''); ?></p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <span>[Private to student] Your reset sessions are visible only to you.</span>
        </div>
    </div>

    <div class="cnm-rewire-nav-strip">
        <a href="<?php echo esc_url(site_url('/dashboard/rewire/contracts')); ?>" class="cnm-rewire-tab-btn">&larr; Circle of Control &amp; Patterns</a>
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
                <span class="cnm-rw-eyebrow">BIO-RESET ENGINE · OPTIONAL · STOP ANY TIME</span>
                <h2 class="cnm-rewire-card-title" id="cnmRwBioTitle">Pick a 1-minute reset</h2>
                <p class="cnm-rewire-card-sub">Simple breathing and attention exercises many students use before a study block or a mock. If anything feels uncomfortable, stop and breathe normally.</p>
            </div>
            <button type="button" class="cnm-rw-chip" id="cnmRwBioSoundToggle" aria-pressed="false">🔕 Chime: Off</button>
        </div>

        <div class="cnm-rw-bio-protocols" role="radiogroup" aria-label="Choose a reset protocol">
            <button type="button" class="cnm-rw-bio-proto is-active" role="radio" aria-checked="true" data-protocol="box">
                <strong>1. Box Breathing 4-4-4-4</strong>
                <span>Inhale 4 · Hold 4 · Exhale 4 · Hold 4</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" data-protocol="sigh">
                <strong>2. Double-Inhale Sigh</strong>
                <span>Inhale 2s + top-up 1s · Long exhale 6s</span>
            </button>
            <button type="button" class="cnm-rw-bio-proto" role="radio" aria-checked="false" data-protocol="ground">
                <strong>3. 5-4-3-2-1 Exam-Nerves Grounding</strong>
                <span>See 5 · Feel 4 · Hear 3 · Smell 2 · Notice 1</span>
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
                    <span class="cnm-rw-bio-count" id="cnmRwBioCount">--</span>
                </div>
            </div>
            <div class="cnm-rw-bio-side">
                <p class="cnm-rw-bio-instruction" id="cnmRwBioInstruction">Choose a protocol, then press Start. About one minute.</p>
                <p class="cnm-rw-bio-meta" id="cnmRwBioMeta">Round 0 of 4</p>
                <div class="cnm-rw-bio-actions">
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-primary" id="cnmRwBioStart">Start</button>
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" id="cnmRwBioPause" disabled>Pause</button>
                    <button type="button" class="cnm-rewire-btn cnm-rewire-btn-ghost" id="cnmRwBioStop" disabled>Stop</button>
                </div>
            </div>
        </div>
    </section>

    <div class="cnm-rewire-card">
        <p class="cnm-rw7-wrap" id="rw7-reset-note"><?php echo esc_html($protocol['note'] ?? ''); ?></p>
        <p id="rw7-reset-status" class="cnm-rw7-status" role="status" aria-live="polite">
            <?php
            if ($status === 'paused') { echo 'Paused. Resume whenever you are ready.'; }
            elseif ($status === 'in_progress') { echo 'In progress. Pause or stop any time.'; }
            else { echo 'Not started. Begin when you want a short reset.'; }
            ?>
        </p>

        <ol id="rw7-reset-steps" class="cnm-rw7-steps">
            <?php foreach ($steps as $step):
                $sid  = (string) $step['id'];
                $done = in_array($sid, $completedIds, true);
                ?>
                <li class="cnm-rw7-step<?php echo $done ? ' is-done' : ''; ?><?php echo ($sid === $currentStep) ? ' is-current' : ''; ?>"
                    data-step-id="<?php echo esc_attr($sid); ?>"
                    <?php echo ($sid === $currentStep) ? 'aria-current="step"' : ''; ?>>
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

        <div class="cnm-rw7-actions" style="display: flex; gap: 10px; align-items: center;">
            <button type="button" id="btn-reset-start" class="cnm-rewire-btn cnm-rewire-btn-secondary" style="display: none;"><?php echo ($status === 'paused') ? 'Resume' : (($status === 'in_progress') ? 'Continue' : 'Begin'); ?></button>
            <button type="button" id="btn-reset-pause" class="cnm-rewire-btn cnm-rewire-btn-secondary" style="display: none;">Pause</button>
            <button type="button" id="btn-reset-complete" class="cnm-rewire-btn cnm-rewire-btn-primary" style="min-width: 180px;">✓ Finish &amp; Log Reset</button>
        </div>

        <div class="cnm-rewire-form-group" style="margin-top: 16px;">
            <label for="reset-note" class="cnm-rewire-label">One thing I control right now (optional)</label>
            <textarea id="reset-note" class="cnm-rewire-textarea" maxlength="500"><?php echo esc_textarea((string) ($active['note'] ?? '')); ?></textarea>
            <span class="cnm-draft-indicator" id="draft-ind-reset-note" style="display: none;">Draft recovered</span>
        </div>
    </div>

    <?php if (!empty($recent)): ?>
        <div class="cnm-rewire-card">
            <h2 class="cnm-rewire-card-title">Recent resets</h2>
            <?php foreach ($recent as $r): ?>
                <div class="cnm-rewire-entry-card">
                    <span class="cnm-rewire-entry-date"><?php echo esc_html((string) ($r['updated_at'] ?? '')); ?></span>
                    <div class="cnm-rw7-wrap"><?php echo esc_html(count((array) ($r['completed_steps'] ?? [])) . ' of ' . count($steps) . ' steps completed'); ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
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
    let state = <?php echo wp_json_encode($status ?: 'idle', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    C.bindDraft('reset-note', 'reset');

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
        stepEls.forEach(function(li) {
            const done = li.querySelector('.rw7-step-done').checked;
            li.classList.toggle('is-done', done);
            li.classList.toggle('is-current', li.getAttribute('data-step-id') === cur && state !== 'completed');
            if (li.getAttribute('data-step-id') === cur && state !== 'completed') { li.setAttribute('aria-current', 'step'); }
            else { li.removeAttribute('aria-current'); }
        });
        const labels = {
            idle: 'Not started. Begin when you want a short reset.',
            in_progress: 'In progress. Pause or stop any time.',
            paused: 'Paused. Resume whenever you are ready.',
            completed: 'Finished. Well done for taking a pause.'
        };
        statusEl.textContent = labels[state] || labels.idle;
        startBtn.textContent = state === 'paused' ? 'Resume' : (state === 'in_progress' ? 'Continue' : 'Begin');
    }

    async function save(nextState, btn) {
        // Every action changes the payload, so each save uses a fresh action_id.
        btn.disabled = true;
        const payload = {
            status: nextState,
            current_step: currentStepId(),
            completed_steps: completedIds(),
            note: document.getElementById('reset-note').value
        };
        if (sessionId) { payload.session_id = sessionId; }
        const r = await C.post('reset-session', 'reset', payload, { freshAction: true });
        if (r.ok && r.data && r.data.session) {
            sessionId = r.data.session.session_id || sessionId;
            state = nextState;
            C.clearDraft('reset-note');
            paint();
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
        if (state === 'completed') {
            // Start a fresh session instead of reopening a finished one.
            sessionId = '';
            stepEls.forEach(function(li) { li.querySelector('.rw7-step-done').checked = false; });
        }
        save('in_progress', startBtn);
    });
    document.getElementById('btn-reset-pause').addEventListener('click', function() {
        if (state === 'idle') { C.toast('Nothing to pause yet. Press Begin first.'); return; }
        save('paused', this);
    });
    document.getElementById('btn-reset-complete').addEventListener('click', function() { save('completed', this); });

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
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    var protoBtns = Array.prototype.slice.call(engine.querySelectorAll('[data-protocol]'));
    var ring = document.getElementById('cnmRwBioRingProgress');
    var orb = document.getElementById('cnmRwBioOrb');
    var phaseEl = document.getElementById('cnmRwBioPhase');
    var countEl = document.getElementById('cnmRwBioCount');
    var instrEl = document.getElementById('cnmRwBioInstruction');
    var metaEl = document.getElementById('cnmRwBioMeta');
    var startBtn = document.getElementById('cnmRwBioStart');
    var pauseBtn = document.getElementById('cnmRwBioPause');
    var stopBtn = document.getElementById('cnmRwBioStop');
    var soundBtn = document.getElementById('cnmRwBioSoundToggle');

    var SOUND_KEY = 'cnm_rw_bio_chime';
    var soundOn = false;
    try { soundOn = localStorage.getItem(SOUND_KEY) === 'on'; } catch (e) {}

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
        soundBtn.textContent = soundOn ? '🔔 Chime: On' : '🔕 Chime: Off';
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
        startBtn.textContent = 'Go again';
        pauseBtn.disabled = true;
        stopBtn.disabled = true;
        engine.classList.remove('is-running');
        engine.classList.add('is-complete');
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
        instrEl.textContent = 'Press Start when you are ready. You can pause or stop at any point.';
        metaEl.textContent = p.rounds > 1 ? ('Round 0 of ' + p.rounds) : ('Step 0 of ' + p.phases.length);
        setOrb('rest', 0.6);
        startBtn.textContent = 'Start';
        pauseBtn.disabled = true;
        pauseBtn.textContent = 'Pause';
        stopBtn.disabled = true;
        engine.classList.remove('is-running', 'is-complete', 'is-paused');
    }
    function start() {
        if (running) { return; }
        if (engine.classList.contains('is-complete')) { resetState(); }
        running = true;
        engine.classList.add('is-running');
        engine.classList.remove('is-paused');
        pauseBtn.disabled = false;
        pauseBtn.textContent = 'Pause';
        stopBtn.disabled = false;
        startBtn.textContent = 'Running…';

        // Harmonize with session tracking
        var sessStartBtn = document.getElementById('btn-reset-start');
        if (sessStartBtn && sessStartBtn.textContent === 'Begin') {
            sessStartBtn.click();
        }

        enterPhase();
        timer = setInterval(tick, 1000);
    }
    function pause() {
        if (running) {
            stopTimer();
            running = false;
            engine.classList.add('is-paused');
            pauseBtn.textContent = 'Resume';
            startBtn.textContent = 'Paused';
            phaseEl.textContent = 'Paused';
            if (orb) {
                orb.style.transitionDuration = '0s';
                orb.style.transform = window.getComputedStyle(orb).transform;
            }
            var sessPauseBtn = document.getElementById('btn-reset-pause');
            if (sessPauseBtn) { sessPauseBtn.click(); }
        } else if (engine.classList.contains('is-paused')) {
            running = true;
            engine.classList.remove('is-paused');
            pauseBtn.textContent = 'Pause';
            startBtn.textContent = 'Running…';
            if (orb) { orb.style.transform = ''; }
            var sessStartBtn = document.getElementById('btn-reset-start');
            if (sessStartBtn) { sessStartBtn.click(); }
            enterPhase();
            timer = setInterval(tick, 1000);
        }
    }

    protoBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            current = btn.getAttribute('data-protocol') || 'box';
            protoBtns.forEach(function (b) {
                var on = b === btn;
                b.classList.toggle('is-active', on);
                b.setAttribute('aria-checked', on ? 'true' : 'false');
            });
            engine.setAttribute('data-protocol', current);
            resetState();
        });
    });
    startBtn.addEventListener('click', start);
    pauseBtn.addEventListener('click', pause);
    stopBtn.addEventListener('click', resetState);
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

    engine.setAttribute('data-protocol', current);
    paintSound();
    resetState();
})();
</script>
