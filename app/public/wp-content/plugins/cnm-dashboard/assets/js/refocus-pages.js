/**
 * CNM REFOCUS Standalone Page Controllers
 */
(function () {
    'use strict';

    // Populate synchronous boot payload for Weekly Review before refocus-weekly-review.js executes.
    var wrBootEl = document.getElementById('cnmWrBootData');
    if (wrBootEl && !window.CNM_WEEKLY_REVIEW_BOOT) {
        try {
            window.CNM_WEEKLY_REVIEW_BOOT = JSON.parse(wrBootEl.textContent || '{}');
        } catch (e) {
            window.CNM_WEEKLY_REVIEW_BOOT = {};
        }
    }
})();

function cnmRefocusWidgetReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

/* --- Source: blueprint-page.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';
    var hud = document.getElementById('cnmBpHorizonHud');
    if (!hud) return;
    var steps = hud.querySelectorAll('[data-bp-horizon-phase]');
    for (var i = 0; i < steps.length; i++) {
        steps[i].addEventListener('click', function () {
            var ph = this.getAttribute('data-bp-horizon-phase');
            for (var j = 0; j < steps.length; j++) {
                var active = steps[j] === this;
                steps[j].classList.toggle('is-current', active);
                steps[j].setAttribute('aria-pressed', active ? 'true' : 'false');
            }
            var targetTab = document.querySelector('[data-bp-action="select-phase"][data-phase-num="' + ph + '"]');
            if (targetTab && typeof targetTab.click === 'function') {
                targetTab.click();
            }
        });
    }
})();
});



/* --- Source: daily-missions-page.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';

    var hud = document.getElementById('cnmDmExecutionHud');
    if (!hud) return;

    var dominoBtn = document.getElementById('cnmDmDominoToggle');
    var ringCircle = document.getElementById('cnmDmHudRingCircle');
    var ringPct = document.getElementById('cnmDmHudRingPct');
    var hudTitle = document.getElementById('cnmDmHudTitle');
    var hudRem = document.getElementById('cnmDmHudRemainingMins');
    var CIRCUMFERENCE = 138.23;

    if (dominoBtn) {
        dominoBtn.addEventListener('click', function () {
            var active = document.body.classList.toggle('cnm-dm-domino-active');
            dominoBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
            dominoBtn.innerHTML = active
                ? '&#127919; One Task at a Time: ON (Exit)'
                : '&#127919; One Task at a Time';
        });
        var initMissionsView = window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.study_rhythm
            ? window.CNM_STUDENT_PREFS.prefs.study_rhythm.missions_focus_view
            : 'list';
        if (initMissionsView === 'single' && !document.body.classList.contains('cnm-dm-domino-active')) {
            document.body.classList.add('cnm-dm-domino-active');
            dominoBtn.setAttribute('aria-pressed', 'true');
            dominoBtn.textContent = '🎯 One Task at a Time: ON (Exit)';
        }
    }

    function parseDurationFromPills(container) {
        if (!container) return { mins: 0, count: 0, untimed: 0 };
        var cards = container.querySelectorAll('.cnm-dm-mission-card, li, article');
        if (!cards.length && container.children.length) {
            cards = container.children;
        }
        var seen = new Set();
        var mins = 0;
        var count = 0;
        var untimed = 0;
        for (var i = 0; i < cards.length; i++) {
            var c = cards[i];
            if (seen.has(c)) continue;
            seen.add(c);
            var pills = c.querySelectorAll('.cnm-dm-pill');
            if (!pills.length) continue;
            count++;
            var foundMin = 0;
            for (var p = 0; p < pills.length; p++) {
                var txt = (pills[p].textContent || '').trim();
                var mMin = txt.match(/(\d+)\s*min/i);
                var mHr = txt.match(/(\d+(?:\.\d+)?)\s*h(?:r|our)?/i);
                if (mMin) {
                    foundMin = parseInt(mMin[1], 10);
                    break;
                } else if (mHr) {
                    foundMin = Math.round(parseFloat(mHr[1]) * 60);
                    break;
                }
            }
            if (foundMin > 0) {
                mins += foundMin;
            } else {
                untimed++;
            }
        }
        return { mins: mins, count: count, untimed: untimed };
    }

    var workspace = document.getElementById('cnmDmWorkspaceBody');
    var summary = document.getElementById('cnmDmSummaryStrip');
    var isSyncingHud = false;
    var obs = null;

    function observeDmSources() {
        if (!obs) return;
        if (workspace) obs.observe(workspace, { childList: true, subtree: true, attributes: true });
        if (summary) obs.observe(summary, { childList: true, subtree: true, characterData: true });
    }

    function syncHud() {
        if (isSyncingHud) return;
        isSyncingHud = true;
        if (obs) obs.disconnect();
        try {
            var pctEl = document.getElementById('cnmDmCompletionPctLabel');
            var compEl = document.getElementById('cnmDmCompletedValue');
            var rawPct = pctEl ? parseFloat((pctEl.textContent || '0').replace(/[^0-9.]/g, '')) : 0;
            if (isNaN(rawPct)) rawPct = 0;
            rawPct = Math.max(0, Math.min(100, rawPct));

            var offsetStr = (CIRCUMFERENCE * (1 - (rawPct / 100))).toFixed(2);
            if (ringCircle && ringCircle.getAttribute('stroke-dashoffset') !== offsetStr) {
                ringCircle.setAttribute('stroke-dashoffset', offsetStr);
            }
            var pctStr = Math.round(rawPct) + '%';
            if (ringPct && ringPct.textContent !== pctStr) {
                ringPct.textContent = pctStr;
            }
            if (hudTitle && compEl) {
                var nextTitle = (compEl.textContent || '0 / 0').trim() + ' missions finished';
                if (hudTitle.textContent !== nextTitle) hudTitle.textContent = nextTitle;
            }

            var nextBox = document.getElementById('cnmDmNextMissionContainer');
            var remList = document.getElementById('cnmDmRemainingList');
            var a = parseDurationFromPills(nextBox);
            var b = parseDurationFromPills(remList);
            var totalRemCount = a.count + b.count;
            var totalRemMins = a.mins + b.mins;
            var totalUntimed = a.untimed + b.untimed;

            if (hudRem) {
                var nextRemText = '';
                if (totalRemCount === 0) {
                    nextRemText = rawPct >= 100
                        ? 'All scheduled missions finished today'
                        : 'No unfinished missions left in queue';
                } else if (totalRemMins > 0) {
                    var hr = Math.floor(totalRemMins / 60);
                    var remM = totalRemMins % 60;
                    var fmt = hr > 0 ? (hr + 'h ' + (remM > 0 ? remM + 'm' : '')) : (remM + 'm');
                    nextRemText = fmt.trim() + ' estimated left across ' + totalRemCount + (totalRemCount === 1 ? ' mission' : ' missions') + (totalUntimed > 0 ? (' (+' + totalUntimed + ' untimed)') : '');
                } else {
                    nextRemText = totalRemCount + (totalRemCount === 1 ? ' mission' : ' missions') + ' left today (untimed)';
                }
                if (hudRem.textContent !== nextRemText) hudRem.textContent = nextRemText;
            }
        } finally {
            observeDmSources();
            isSyncingHud = false;
        }
    }

    obs = new MutationObserver(syncHud);
    observeDmSources();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncHud);
    }
    setTimeout(syncHud, 60);
    setTimeout(syncHud, 400);
})();
});



/* --- Source: focus-blocks-page.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';

    var audioPills = document.querySelectorAll('[data-zen-audio]');
    var volSlider = document.getElementById('cnmZenAudioVolume');
    var volPctEl = document.getElementById('cnmZenAudioVolPct');
    var audioStatusEl = document.getElementById('cnmZenAudioStatus');
    var zenToggleBtn = document.getElementById('cnmZenToggleBtn');
    if (!audioPills.length && !zenToggleBtn && !volSlider) return;

    var ctx = null;
    var masterGain = null;
    var activeStoppers = [];
    var currentPreset = 'off';
    var currentVol = volSlider ? (Number(volSlider.value || 35) / 100) : 0.35;

    function ensureContext() {
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return null;
        if (!ctx) {
            ctx = new AudioCtx();
            masterGain = ctx.createGain();
            masterGain.gain.setValueAtTime(0.0001, ctx.currentTime);
            masterGain.connect(ctx.destination);
        }
        if (ctx.state === 'suspended') {
            ctx.resume().catch(function () {});
        }
        return ctx;
    }

    function cleanupNodes() {
        while (activeStoppers.length > 0) {
            var fn = activeStoppers.pop();
            try { fn(); } catch (e) {}
        }
    }

    function createNoiseBuffer(audioCtx, mode) {
        var length = audioCtx.sampleRate * 3;
        var buffer = audioCtx.createBuffer(2, length, audioCtx.sampleRate);
        for (var ch = 0; ch < 2; ch++) {
            var out = buffer.getChannelData(ch);
            var lastOut = 0.0;
            var b0 = 0, b1 = 0, b2 = 0;
            for (var i = 0; i < length; i++) {
                var white = Math.random() * 2 - 1;
                if (mode === 'brown') {
                    lastOut = (lastOut + (0.02 * white)) / 1.02;
                    out[i] = lastOut * 3.2;
                } else {
                    b0 = 0.99765 * b0 + white * 0.0990460;
                    b1 = 0.96300 * b1 + white * 0.2965164;
                    b2 = 0.57000 * b2 + white * 1.0526913;
                    out[i] = (b0 + b1 + b2 + white * 0.1848) * 0.14;
                }
            }
        }
        return buffer;
    }

    function setPresetUI(preset) {
        for (var i = 0; i < audioPills.length; i++) {
            var btn = audioPills[i];
            var match = btn.getAttribute('data-zen-audio') === preset;
            btn.classList.toggle('is-active', match);
            btn.setAttribute('aria-pressed', match ? 'true' : 'false');
        }
        if (audioStatusEl) {
            var labelMap = {
                off: 'Audio off',
                brown: 'Playing · Warm Brown Noise',
                rain: 'Playing · Soft Rain',
                '40hz': 'Playing · 40Hz Deep Focus Hum'
            };
            audioStatusEl.textContent = labelMap[preset] || 'Audio off';
            audioStatusEl.setAttribute('data-active', preset === 'off' ? 'false' : 'true');
        }
    }

    function stopAudio() {
        currentPreset = 'off';
        if (ctx && masterGain) {
            try {
                masterGain.gain.cancelScheduledValues(ctx.currentTime);
                masterGain.gain.setTargetAtTime(0.0001, ctx.currentTime, 0.04);
            } catch (e) {}
        }
        setTimeout(function () {
            if (currentPreset === 'off') {
                cleanupNodes();
            }
        }, 90);
        setPresetUI('off');
    }

    function startPreset(preset) {
        if (preset === 'off') {
            stopAudio();
            return;
        }
        var audioCtx = ensureContext();
        if (!audioCtx || !masterGain) {
            setPresetUI('off');
            if (audioStatusEl) audioStatusEl.textContent = 'Audio unavailable in browser';
            return;
        }

        cleanupNodes();
        currentPreset = preset;
        var now = audioCtx.currentTime;

        if (preset === 'brown') {
            var src = audioCtx.createBufferSource();
            src.buffer = createNoiseBuffer(audioCtx, 'brown');
            src.loop = true;
            var lpf = audioCtx.createBiquadFilter();
            lpf.type = 'lowpass';
            lpf.frequency.setValueAtTime(420, now);
            src.connect(lpf);
            lpf.connect(masterGain);
            src.start(now);
            activeStoppers.push(function () { src.stop(); src.disconnect(); lpf.disconnect(); });
        } else if (preset === 'rain') {
            var rainSrc = audioCtx.createBufferSource();
            rainSrc.buffer = createNoiseBuffer(audioCtx, 'pink');
            rainSrc.loop = true;
            var bpf = audioCtx.createBiquadFilter();
            bpf.type = 'bandpass';
            bpf.frequency.setValueAtTime(1150, now);
            bpf.Q.setValueAtTime(0.65, now);
            var rainGain = audioCtx.createGain();
            rainGain.gain.setValueAtTime(0.75, now);
            var lfo = audioCtx.createOscillator();
            var lfoDepth = audioCtx.createGain();
            lfo.frequency.setValueAtTime(0.18, now);
            lfoDepth.gain.setValueAtTime(0.14, now);
            lfo.connect(lfoDepth);
            lfoDepth.connect(rainGain.gain);
            rainSrc.connect(bpf);
            bpf.connect(rainGain);
            rainGain.connect(masterGain);
            rainSrc.start(now);
            lfo.start(now);
            activeStoppers.push(function () {
                rainSrc.stop(); lfo.stop();
                rainSrc.disconnect(); bpf.disconnect(); rainGain.disconnect(); lfo.disconnect(); lfoDepth.disconnect();
            });
        } else if (preset === '40hz') {
            var oscL = audioCtx.createOscillator();
            var oscR = audioCtx.createOscillator();
            var oscSub = audioCtx.createOscillator();
            var merger = audioCtx.createChannelMerger(2);
            var gBin = audioCtx.createGain();
            var gSub = audioCtx.createGain();
            oscL.type = 'sine';
            oscR.type = 'sine';
            oscSub.type = 'sine';
            oscL.frequency.setValueAtTime(200, now);
            oscR.frequency.setValueAtTime(240, now);
            oscSub.frequency.setValueAtTime(80, now);
            gBin.gain.setValueAtTime(0.28, now);
            gSub.gain.setValueAtTime(0.14, now);
            oscL.connect(merger, 0, 0);
            oscR.connect(merger, 0, 1);
            merger.connect(gBin);
            gBin.connect(masterGain);
            oscSub.connect(gSub);
            gSub.connect(masterGain);
            oscL.start(now);
            oscR.start(now);
            oscSub.start(now);
            activeStoppers.push(function () {
                oscL.stop(); oscR.stop(); oscSub.stop();
                oscL.disconnect(); oscR.disconnect(); oscSub.disconnect();
                merger.disconnect(); gBin.disconnect(); gSub.disconnect();
            });
        }

        masterGain.gain.cancelScheduledValues(now);
        masterGain.gain.setTargetAtTime(Math.max(0.02, currentVol * 0.45), now, 0.08);
        setPresetUI(preset);
    }

    for (var i = 0; i < audioPills.length; i++) {
        audioPills[i].addEventListener('click', function () {
            var target = this.getAttribute('data-zen-audio') || 'off';
            if (target === 'off' || target === currentPreset) {
                stopAudio();
            } else {
                startPreset(target);
            }
        });
    }

    if (volSlider) {
        volSlider.addEventListener('input', function () {
            var pct = Math.max(5, Math.min(100, Number(volSlider.value || 35)));
            currentVol = pct / 100;
            if (volPctEl) volPctEl.textContent = pct + '%';
            if (ctx && masterGain && currentPreset !== 'off') {
                masterGain.gain.setTargetAtTime(Math.max(0.02, currentVol * 0.45), ctx.currentTime, 0.05);
            }
        });
    }

    function setZenMode(enabled) {
        document.body.classList.toggle('cnm-fb-zen-active', !!enabled);
        if (zenToggleBtn) {
            zenToggleBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            zenToggleBtn.innerHTML = enabled ? '&#10005; Exit Zen Mode' : '&#127756; Zen Fullscreen Mode';
        }
        if (enabled) {
            if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                try {
                    var req = document.documentElement.requestFullscreen();
                    if (req && typeof req.catch === 'function') req.catch(function () {});
                } catch (e) {}
            }
        } else if (document.fullscreenElement && document.exitFullscreen) {
            try {
                var ex = document.exitFullscreen();
                if (ex && typeof ex.catch === 'function') ex.catch(function () {});
            } catch (e) {}
        }
    }

    if (zenToggleBtn) {
        zenToggleBtn.addEventListener('click', function () {
            var isOn = document.body.classList.contains('cnm-fb-zen-active');
            setZenMode(!isOn);
        });
    }

    document.addEventListener('fullscreenchange', function () {
        if (!document.fullscreenElement && document.body.classList.contains('cnm-fb-zen-active')) {
            setZenMode(false);
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && document.body.classList.contains('cnm-fb-zen-active')) {
            setZenMode(false);
        }
    });

    // Synchronize SVG radial progress ring + Deep Focus Momentum badge + auto-stop audio on pause/end
    var progressCircle = document.getElementById('cnmZenProgressCircle');
    var ringPctEl = document.getElementById('cnmZenRingPct');
    var momentumBadge = document.getElementById('cnmZenMomentumBadge');
    var momentumText = document.getElementById('cnmZenMomentumText');
    var activeSection = document.getElementById('cnmFbActiveSection');
    var remClockEl = document.getElementById('cnmFbRemainingClock');
    var plannedLabelEl = document.getElementById('cnmFbPlannedLabel');
    var activeStateBadge = document.getElementById('cnmFbActiveStateBadge');
    var wasRunning = false;
    var CIRCUMFERENCE = 540.35;

    function parseClockSeconds(str) {
        var m = String(str || '').trim().match(/^(\d+):(\d{2})$/);
        if (!m) return null;
        return (parseInt(m[1], 10) * 60) + parseInt(m[2], 10);
    }

    function parsePlannedSeconds(str) {
        var m = String(str || '').match(/(\d+)\s*min/i);
        if (!m) return null;
        return Math.max(60, parseInt(m[1], 10) * 60);
    }

    var isSyncingZen = false;
    var observer = null;

    function observeZenSources() {
        if (!observer) return;
        if (activeSection) observer.observe(activeSection, { attributes: true, attributeFilter: ['hidden'] });
        if (activeStateBadge) observer.observe(activeStateBadge, { attributes: true, attributeFilter: ['data-state'] });
        if (remClockEl) observer.observe(remClockEl, { childList: true, characterData: true, subtree: true });
        if (plannedLabelEl) observer.observe(plannedLabelEl, { childList: true, characterData: true, subtree: true });
    }

    function syncZenTelemetry() {
        if (isSyncingZen) return;
        isSyncingZen = true;
        if (observer) observer.disconnect();
        try {
            var isVisible = !!(activeSection && !activeSection.hidden);
            var st = activeStateBadge ? activeStateBadge.getAttribute('data-state') : 'active';
            var isRunning = isVisible && st !== 'paused';

            if (wasRunning && !isRunning && currentPreset !== 'off') {
                stopAudio();
            }
            wasRunning = isRunning;

            if (momentumBadge && momentumText) {
                var targetState = st === 'paused' ? 'paused' : 'active';
                var targetTxt = st === 'paused'
                    ? 'Paused · Deep Focus preserved'
                    : 'Deep Focus Momentum · Locked In';
                if (momentumBadge.getAttribute('data-state') !== targetState) {
                    momentumBadge.setAttribute('data-state', targetState);
                }
                if (momentumText.textContent !== targetTxt) {
                    momentumText.textContent = targetTxt;
                }
            }

            if (progressCircle && ringPctEl && remClockEl && plannedLabelEl) {
                var rem = parseClockSeconds(remClockEl.textContent);
                var total = parsePlannedSeconds(plannedLabelEl.textContent);
                if (rem !== null && total !== null && total > 0) {
                    // Invert to % elapsed so ring fills up as block progresses
                    var elapsedRatio = Math.max(0, Math.min(1, 1 - (rem / total)));
                    var offsetStr = (CIRCUMFERENCE * (1 - elapsedRatio)).toFixed(2);
                    var pctStr = Math.round(elapsedRatio * 100) + '%';
                    if (progressCircle.getAttribute('stroke-dashoffset') !== offsetStr) {
                        progressCircle.setAttribute('stroke-dashoffset', offsetStr);
                    }
                    if (ringPctEl.textContent !== pctStr) {
                        ringPctEl.textContent = pctStr;
                    }
                }
            }
        } finally {
            observeZenSources();
            isSyncingZen = false;
        }
    }

    if (activeSection) {
        observer = new MutationObserver(syncZenTelemetry);
        syncZenTelemetry();
    }

    var pauseBtn = document.getElementById('cnmFbPauseBtn');
    var finishBtn = document.getElementById('cnmFbFinishBtn');
    if (pauseBtn) pauseBtn.addEventListener('click', stopAudio);
    if (finishBtn) finishBtn.addEventListener('click', stopAudio);
    window.addEventListener('pagehide', stopAudio);
    window.addEventListener('beforeunload', stopAudio);

    // Quick Micro-Distraction Tag Chips autofill
    var chipButtons = document.querySelectorAll('[data-chip-cat]');
    var noteInput = document.getElementById('cnmFbDistractionNote');
    for (var c = 0; c < chipButtons.length; c++) {
        chipButtons[c].addEventListener('click', function () {
            var cat = this.getAttribute('data-chip-cat') || 'other';
            var noteTag = this.getAttribute('data-chip-note') || '';
            for (var k = 0; k < chipButtons.length; k++) {
                chipButtons[k].classList.toggle('is-selected', chipButtons[k] === this);
            }
            var radio = document.querySelector('input[name="distraction_category"][value="' + cat + '"]');
            if (radio) {
                radio.checked = true;
                radio.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (noteInput && noteTag) {
                var existing = (noteInput.value || '').trim();
                var isPrevAuto = false;
                for (var k2 = 0; k2 < chipButtons.length; k2++) {
                    if (existing === (chipButtons[k2].getAttribute('data-chip-note') || '').trim()) {
                        isPrevAuto = true;
                        break;
                    }
                }
                if (!existing || isPrevAuto) {
                    noteInput.value = noteTag;
                }
                noteInput.focus();
            }
        });
    }
    // Phase B: Deep Focus Lock-In Banner & Earned Micro-Celebration on confirmed save
    var lockInBanner = document.getElementById('cnmFocusLockInBanner');
    var fbMain = document.getElementById('cnmFbMainContent');
    var lastConnState = '';
    function syncFocusLockInState() {
        if (!fbMain) return;
        var activeEl = fbMain.querySelector('[data-session-state="running"], [data-state="running"], .is-running');
        var shouldHide = !activeEl;
        if (lockInBanner && lockInBanner.hidden !== shouldHide) {
            lockInBanner.hidden = shouldHide;
        }
        var connBadge = document.getElementById('cnmFbConnStatusBadge');
        var connText = document.getElementById('cnmFbConnStatusText');
        var curText = connText ? (connText.textContent || '').trim() : '';
        if (connBadge && curText && curText !== lastConnState) {
            if (/logged|completed|saved to win vault/i.test(curText) && lastConnState !== '' && typeof window.cnmCelebrateWin === 'function') {
                window.cnmCelebrateWin({
                    title: 'Focus Block Logged \u2713',
                    subtext: 'Confirmed deep-work time added to Win Vault.',
                    tone: 'emerald'
                });
            }
            lastConnState = curText;
        }
    }
    if (fbMain && typeof MutationObserver === 'function') {
        new MutationObserver(syncFocusLockInState).observe(fbMain, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['data-session-state', 'data-state', 'class']
        });
    }
    syncFocusLockInState();
    // Sync default focus duration, soundscape, and volume from CNM_STUDENT_PREFS
    function applyFocusBlockPrefs(prefs) {
        if (!prefs || typeof prefs !== 'object') return;
        var r = prefs.study_rhythm || {};
        var t = prefs.tools || {};
        var mins = parseInt(r.default_focus_minutes, 10);
        if ((mins === 25 || mins === 50 || mins === 90) && !window.location.search.includes('suggested_duration=')) {
            var durBtn = document.querySelector('[data-duration="' + mins + '"], [data-fb-duration="' + mins + '"]');
            if (durBtn && !durBtn.classList.contains('is-active')) { durBtn.click(); }
        }
        if (t.focus_soundscape) {
            var sndBtn = document.querySelector('[data-soundscape="' + t.focus_soundscape + '"], [data-ambient="' + t.focus_soundscape + '"]');
            if (sndBtn && !sndBtn.classList.contains('is-active')) { sndBtn.setAttribute('data-pref-default', '1'); }
        }
        if (typeof t.focus_volume === 'number') {
            var volEl = document.querySelector('input[type="range"][id*="Volume"], input[type="range"][id*="volume"]');
            if (volEl) { volEl.value = String(t.focus_volume); }
        }
    }
    document.addEventListener('DOMContentLoaded', function () {
        if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs) {
            applyFocusBlockPrefs(window.CNM_STUDENT_PREFS.prefs);
        }
    });
    window.addEventListener('cnm:prefs-changed', function (e) {
        if (e && e.detail) applyFocusBlockPrefs(e.detail);
    });
})();
});



/* --- Source: home.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';

    var shell = document.getElementById('cnmRhShell');
    if (!shell) {
        return;
    }

    // Progressive disclosure drawer toggles
    shell.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var drawer = btn.closest('.cnm-progressive-drawer');
            if (!drawer) { return; }
            var open = drawer.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            var caret = btn.querySelector('.cnm-progressive-drawer__caret');
            if (caret) { caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE'; }
        });
    });

    // 1. Bounded Retry & Non-Destructive Error Recovery
    var restUrl = shell.getAttribute('data-rest-url') || '';
    var restNonce = shell.getAttribute('data-rest-nonce') || '';
    var retryBtn = document.getElementById('cnmRhRetryBtn');
    var refreshBtn = document.getElementById('cnmRhRefreshBtn');
    var banner = document.getElementById('cnmRhStatusBanner');
    var bannerText = document.getElementById('cnmRhStatusText');
    var bannerRetryBtn = document.getElementById('cnmRhBannerRetryBtn');

    var MAX_RETRIES = 3;
    var retryAttempts = 0;
    var inFlight = false;

    function showBanner(kind, message, showRetryButton) {
        if (!banner || !bannerText) {
            return;
        }
        banner.className = 'cnm-rh-status-banner is-visible ' + (kind === 'error' ? 'is-error' : 'is-loading');
        banner.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        bannerText.textContent = message;
        if (bannerRetryBtn) {
            bannerRetryBtn.style.display = showRetryButton ? 'inline-flex' : 'none';
            bannerRetryBtn.disabled = retryAttempts >= MAX_RETRIES;
        }
    }

    function hideBanner() {
        if (!banner) {
            return;
        }
        banner.className = 'cnm-rh-status-banner';
    }

    function requestHomeVerification(isRetryClick) {
        if (inFlight || !restUrl) {
            return;
        }
        if (isRetryClick && retryAttempts >= MAX_RETRIES) {
            showBanner('error', 'Maximum retry attempts reached (' + MAX_RETRIES + ' of ' + MAX_RETRIES + '). Your saved plan is untouched — please reload the page shortly.', false);
            if (retryBtn) {
                retryBtn.disabled = true;
            }
            return;
        }

        if (isRetryClick) {
            retryAttempts += 1;
        }

        inFlight = true;
        if (retryBtn) {
            retryBtn.disabled = true;
        }
        if (refreshBtn) {
            refreshBtn.disabled = true;
        }

        showBanner(
            'loading',
            isRetryClick
                ? ('Checking your saved REFOCUS plan (attempt ' + retryAttempts + ' of ' + MAX_RETRIES + ')...')
                : 'Refreshing your REFOCUS Overview...',
            false
        );

        var controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        var timeoutId = controller ? setTimeout(function () { controller.abort(); }, 10000) : null;

        fetch(restUrl + window.location.search, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': restNonce
            },
            signal: controller ? controller.signal : undefined
        })
        .then(function (resp) {
            if (timeoutId) {
                clearTimeout(timeoutId);
            }
            return resp.json().catch(function () { return null; }).then(function (body) {
                return { ok: resp.ok, status: resp.status, body: body };
            });
        })
        .then(function (res) {
            inFlight = false;
            if (refreshBtn) {
                refreshBtn.disabled = false;
            }

            if (res.ok && res.body && res.body.status === 'ok') {
                retryAttempts = 0;
                showBanner('loading', 'Connected. Loading your current REFOCUS Overview...', false);
                window.location.reload();
                return;
            }

            var errMsg = (res.body && (res.body.error_message || res.body.error))
                ? String(res.body.error_message || res.body.error)
                : 'Unable to reach REFOCUS planning data right now. Your existing saved data is preserved.';
            var canRetryMore = retryAttempts < MAX_RETRIES;
            if (retryBtn) {
                retryBtn.disabled = !canRetryMore;
            }
            showBanner(
                'error',
                canRetryMore
                    ? (errMsg + ' (Retry ' + retryAttempts + ' of ' + MAX_RETRIES + ' available)')
                    : (errMsg + ' (Maximum ' + MAX_RETRIES + ' retries reached)'),
                canRetryMore
            );
        })
        .catch(function () {
            if (timeoutId) {
                clearTimeout(timeoutId);
            }
            inFlight = false;
            if (refreshBtn) {
                refreshBtn.disabled = false;
            }
            var canRetryMore = retryAttempts < MAX_RETRIES;
            if (retryBtn) {
                retryBtn.disabled = !canRetryMore;
            }
            showBanner(
                'error',
                canRetryMore
                    ? 'Network error while checking your REFOCUS plan. Existing displayed state is preserved.'
                    : 'Network error persisted after ' + MAX_RETRIES + ' attempts. Your saved data remains intact.',
                canRetryMore
            );
        });
    }

    if (retryBtn) {
        retryBtn.addEventListener('click', function () {
            requestHomeVerification(true);
        });
    }
    if (bannerRetryBtn) {
        bannerRetryBtn.addEventListener('click', function () {
            requestHomeVerification(true);
        });
    }
    if (refreshBtn) {
        refreshBtn.addEventListener('click', function () {
            hideBanner();
            requestHomeVerification(false);
        });
    }
})();
});



/* --- Source: mock-autopsy-page.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';
    var funnel = document.getElementById('cnmMaRecoveryFunnel');
    if (!funnel) return;

    var causeBox = document.getElementById('cnmMaFunnelCauses');
    var statsStrip = document.getElementById('cnmMaStatsStrip');
    var step2Box = document.getElementById('cnmMaStep2Content');
    var loggedEl = document.getElementById('cnmMaFunnelLogged');
    var taggedEl = document.getElementById('cnmMaFunnelTagged');
    var isSyncing = false;
    var obs = null;

    function observeMaSources() {
        if (!obs) return;
        if (statsStrip) obs.observe(statsStrip, { childList: true, subtree: true });
        if (step2Box) obs.observe(step2Box, { childList: true, subtree: true });
    }

    function syncMaFunnel() {
        if (isSyncing) return;
        isSyncing = true;
        if (obs) obs.disconnect();
        try {
            var bootEl = document.getElementById('cnmMockAutopsyBootData');
            var causeCounts = {};
            if (bootEl) {
                try {
                    var payload = JSON.parse(bootEl.textContent || '{}');
                    var ws = payload.initial_workspace || null;
                    if (ws && Array.isArray(ws.questions)) {
                        ws.questions.forEach(function (q) {
                            if (q && q.primary_cause_label) {
                                causeCounts[q.primary_cause_label] = (causeCounts[q.primary_cause_label] || 0) + 1;
                            }
                        });
                    }
                } catch (e) {}
            }
            // Also scan live rendered cause pills in Step 1/2/Saved Detail if open
            var liveCauses = document.querySelectorAll('.cnm-ma-cause-row .cnm-ma-pill, #cnmMaStep2Content [data-cause-label]');
            for (var i = 0; i < liveCauses.length; i++) {
                var txt = (liveCauses[i].getAttribute('data-cause-label') || liveCauses[i].textContent || '').replace(/\(Self-reported\)/gi, '').trim();
                if (txt) causeCounts[txt] = (causeCounts[txt] || 0) + 1;
            }
            var keys = Object.keys(causeCounts);
            if (keys.length && causeBox) {
                var html = keys.slice(0, 6).map(function (k) {
                    return '<span class="cnm-w2-pill cnm-w2-pill--gold">' + k.replace(/</g, '&lt;') + ': ' + causeCounts[k] + '</span>';
                }).join('');
                if (causeBox.innerHTML !== html) causeBox.innerHTML = html;
            }

            if (statsStrip && loggedEl) {
                var redStat = statsStrip.querySelector('.cnm-ma-stat-big.is-red');
                if (redStat) {
                    var incTxt = (redStat.textContent || '').trim();
                    if (/^\d+$/.test(incTxt) && loggedEl.textContent !== incTxt) {
                        loggedEl.textContent = incTxt;
                    }
                }
            }
            var hEl = document.getElementById('cnmMaStep1Heading');
            if (hEl && taggedEl) {
                var m = (hEl.textContent || '').match(/\((\d+)\s+of\s+\d+\)/i);
                if (m && taggedEl.textContent !== m[1]) {
                    taggedEl.textContent = m[1];
                }
            }
        } finally {
            observeMaSources();
            isSyncing = false;
        }
    }

    obs = new MutationObserver(syncMaFunnel);
    observeMaSources();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncMaFunnel);
    }
    setTimeout(syncMaFunnel, 120);
})();
});



/* --- Source: rank-snapshot-page.php (#1) --- */
cnmRefocusWidgetReady(function () {
(function() {
    'use strict';
    var impactEl = document.getElementById('cnmRankImpactCounter');
    if (!impactEl && !document.getElementById('cnmRsChapterList')) return;
    function refreshImpactCounter() {
        if (!impactEl) return;
        var list = document.getElementById('cnmRsChapterList');
        var rated = list ? list.querySelectorAll('.cnm-rs-chapter-item.is-complete, .cnm-rs-chapter-item.is-rated, .cnm-rs-chapter-item[data-status="complete"], .cnm-rs-chapter-item[data-status="partial"]').length : 0;
        impactEl.textContent = 'High-Yield Priorities Mapped: ' + String(rated) + ' ' + (rated === 1 ? 'chapter' : 'chapters');
    }
    var mainEl = document.getElementById('cnmRsMainContent');
    if (mainEl) {
        mainEl.addEventListener('click', function() { setTimeout(refreshImpactCounter, 120); });
    }
    var chList = document.getElementById('cnmRsChapterList');
    if (chList && typeof MutationObserver === 'function') {
        new MutationObserver(refreshImpactCounter).observe(chList, { childList: true, subtree: true, attributes: true });
    }
    setTimeout(refreshImpactCounter, 250);
})();
});



/* --- Source: rank-snapshot-page.php (#2) --- */
cnmRefocusWidgetReady(function () {
(function() {
    'use strict';
    var sprintBtn = document.getElementById('cnmRankSnapshotSprint3Btn');
    if (!sprintBtn) return;
    var active = false;
    function applySprint3Filter() {
        var list = document.getElementById('cnmRsChapterList');
        if (!list) return;
        var items = Array.prototype.slice.call(list.querySelectorAll('.cnm-rs-chapter-item'));
        if (!active) {
            items.forEach(function(it) { it.style.display = ''; });
            return;
        }
        var shown = 0;
        var firstUnrated = null;
        items.forEach(function(it) {
            var isRated = it.classList.contains('is-complete') || it.classList.contains('is-rated') || it.getAttribute('data-status') === 'complete';
            if (!isRated && shown < 3) {
                it.style.display = '';
                if (!firstUnrated) { firstUnrated = it; }
                shown++;
            } else {
                it.style.display = 'none';
            }
        });
        if (shown === 0) {
            items.slice(0, 3).forEach(function(it) { it.style.display = ''; });
        } else if (firstUnrated && typeof firstUnrated.click === 'function') {
            firstUnrated.click();
        }
    }
    sprintBtn.addEventListener('click', function() {
        active = !active;
        sprintBtn.setAttribute('aria-pressed', active ? 'true' : 'false');
        sprintBtn.textContent = active ? 'Show All Chapters' : '\u26A1 90-Second Sprint: Focus Next 3 Unrated Chapters';
        applySprint3Filter();
    });
})();
});



/* --- Source: rank-snapshot-page.php (#3) --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';

    var hud = document.getElementById('cnmRsTacticalHud');
    if (!hud) return;

    var filterBtns = document.querySelectorAll('[data-rs-filter]');
    var emptyNotice = document.getElementById('cnmRsFilterEmpty');
    var confFill = document.getElementById('cnmRsConfFill');
    var confTrack = document.getElementById('cnmRsConfTrack');
    var confStat = document.getElementById('cnmRsConfStat');
    var activeFilter = 'all';

    function detectRowTier(el) {
        var sel = el.querySelector('.cnm-rs-rate-btn.is-selected[data-rs-rate-btn]');
        if (!sel) {
            sel = el.querySelector('.cnm-rs-rate-btn[aria-pressed="true"][data-rs-rate-btn]');
        }
        if (!sel) return 'unrated';
        return sel.getAttribute('data-rs-rate-btn') || 'unrated';
    }

    var tbodyEl = document.getElementById('cnmRsTableBody');
    var mobileEl = document.getElementById('cnmRsMobileCards');
    var coverageEl = document.getElementById('cnmRsCoverageBox');
    var isFiltering = false;
    var obs = null;

    function observeRsSources() {
        if (!obs) return;
        if (tbodyEl) obs.observe(tbodyEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-pressed'] });
        if (mobileEl) obs.observe(mobileEl, { childList: true, subtree: true, attributes: true, attributeFilter: ['class', 'aria-pressed'] });
        if (coverageEl) obs.observe(coverageEl, { childList: true, subtree: true, characterData: true });
    }

    function applyFiltersAndMeter() {
        if (isFiltering) return;
        isFiltering = true;
        if (obs) obs.disconnect();
        try {
            var rows = tbodyEl ? tbodyEl.querySelectorAll('tr') : [];
            var cards = mobileEl ? mobileEl.children : [];

            var counts = { all: 0, C: 0, unrated: 0, B: 0, A: 0 };
            var visibleCount = 0;

            for (var i = 0; i < rows.length; i++) {
                var r = rows[i];
                var tier = detectRowTier(r);
                counts.all++;
                if (counts.hasOwnProperty(tier)) counts[tier]++;
                var match = (activeFilter === 'all') || (tier === activeFilter);
                if (r.classList.contains('cnm-rs-row-filtered-out') !== !match) {
                    r.classList.toggle('cnm-rs-row-filtered-out', !match);
                }
                if (match) visibleCount++;
            }

            if (!rows.length && cards.length) {
                for (var m0 = 0; m0 < cards.length; m0++) {
                    var c0 = cards[m0];
                    var tierM0 = detectRowTier(c0);
                    counts.all++;
                    if (counts.hasOwnProperty(tierM0)) counts[tierM0]++;
                }
            }

            for (var j = 0; j < cards.length; j++) {
                var card = cards[j];
                var cTier = detectRowTier(card);
                var cMatch = (activeFilter === 'all') || (cTier === activeFilter);
                if (card.classList.contains('cnm-rs-row-filtered-out') !== !cMatch) {
                    card.classList.toggle('cnm-rs-row-filtered-out', !cMatch);
                }
                if (!rows.length && cMatch) visibleCount++;
            }

            ['all', 'C', 'unrated', 'B', 'A'].forEach(function (key) {
                var cEl = hud.querySelector('[data-rs-count="' + key + '"]');
                var cntStr = String(counts[key] || 0);
                if (cEl && cEl.textContent !== cntStr) cEl.textContent = cntStr;
            });

            if (emptyNotice) {
                var shouldHide = !(counts.all > 0 && visibleCount === 0 && activeFilter !== 'all');
                if (emptyNotice.hidden !== shouldHide) emptyNotice.hidden = shouldHide;
            }

            // Update Overall Syllabus Confidence Bar from authoritative syllabus coverage line + chapter ratings
            var overallLine = document.getElementById('cnmRsCoverageOverallLine');
            var subjLine = document.getElementById('cnmRsCoverageSubjectFully');
            var srcText = (overallLine && overallLine.textContent.trim()) ? overallLine.textContent : (subjLine ? subjLine.textContent : '');
            var m = String(srcText || '').match(/(\d+)\s+of\s+(\d+)/i);
            var pct = 0;
            var label = 'Self-assessed readiness';
            if (m) {
                var doneCh = parseInt(m[1], 10);
                var totalCh = Math.max(1, parseInt(m[2], 10));
                pct = Math.max(0, Math.min(100, Math.round((doneCh / totalCh) * 100)));
                label = pct + '% syllabus rated (' + doneCh + '/' + totalCh + ' chapters)';
            } else if (counts.all > 0) {
                var ratedHere = counts.all - counts.unrated;
                pct = Math.round((ratedHere / counts.all) * 100);
                label = pct + '% of active chapter rated (' + ratedHere + '/' + counts.all + ')';
            }

            if (confFill && confFill.style.width !== pct + '%') confFill.style.width = pct + '%';
            if (confTrack && confTrack.getAttribute('aria-valuenow') !== String(pct)) confTrack.setAttribute('aria-valuenow', String(pct));
            if (confStat && confStat.textContent !== label) confStat.textContent = label;
        } finally {
            observeRsSources();
            isFiltering = false;
        }
    }

    for (var k = 0; k < filterBtns.length; k++) {
        filterBtns[k].addEventListener('click', function () {
            activeFilter = this.getAttribute('data-rs-filter') || 'all';
            for (var b = 0; b < filterBtns.length; b++) {
                var isMatch = filterBtns[b] === this;
                filterBtns[b].classList.toggle('is-active', isMatch);
                filterBtns[b].setAttribute('aria-pressed', isMatch ? 'true' : 'false');
            }
            applyFiltersAndMeter();
        });
    }

    obs = new MutationObserver(applyFiltersAndMeter);
    observeRsSources();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', applyFiltersAndMeter);
    }
    setTimeout(applyFiltersAndMeter, 60);
    setTimeout(applyFiltersAndMeter, 350);
})();
});



/* --- Source: strategy-sessions-page.php --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';
    var hud = document.getElementById('cnmSsMasterclassHud');
    var appRoot = document.getElementById('cnmSsAppRoot');
    if (!hud || !appRoot) return;

    var hudChips = hud.querySelectorAll('[data-ss-hud-cat]');
    var isSyncing = false;
    var obs = null;

    function syncActiveChip() {
        if (isSyncing) return;
        isSyncing = true;
        if (obs) obs.disconnect();
        try {
            var activeInner = appRoot.querySelector('[data-ss-action="filter-category"].is-active');
            if (activeInner) {
                var cat = (activeInner.getAttribute('data-category') || 'All').toLowerCase();
                for (var i = 0; i < hudChips.length; i++) {
                    var match = (hudChips[i].getAttribute('data-ss-hud-cat') || '').toLowerCase() === cat;
                    if (hudChips[i].classList.contains('is-active') !== match) {
                        hudChips[i].classList.toggle('is-active', match);
                    }
                    var pStr = match ? 'true' : 'false';
                    if (hudChips[i].getAttribute('aria-pressed') !== pStr) {
                        hudChips[i].setAttribute('aria-pressed', pStr);
                    }
                }
            }
        } finally {
            if (obs) obs.observe(appRoot, { childList: true, subtree: true });
            isSyncing = false;
        }
    }

    for (var i = 0; i < hudChips.length; i++) {
        hudChips[i].addEventListener('click', function () {
            var targetCat = this.getAttribute('data-ss-hud-cat') || 'All';
            for (var j = 0; j < hudChips.length; j++) {
                var act = hudChips[j] === this;
                hudChips[j].classList.toggle('is-active', act);
                hudChips[j].setAttribute('aria-pressed', act ? 'true' : 'false');
            }
            var innerBtn = null;
            var allInner = appRoot.querySelectorAll('[data-ss-action="filter-category"]');
            for (var k = 0; k < allInner.length; k++) {
                if ((allInner[k].getAttribute('data-category') || '').toLowerCase() === targetCat.toLowerCase()) {
                    innerBtn = allInner[k];
                    break;
                }
            }
            if (innerBtn) {
                innerBtn.click();
                var grid = document.getElementById('cnmSsBrowseSection');
                if (grid && grid.scrollIntoView) grid.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });
    }

    obs = new MutationObserver(syncActiveChip);
    obs.observe(appRoot, { childList: true, subtree: true });
    setTimeout(syncActiveChip, 100);
})();
});



/* --- Source: weekly-planner-page.php (#1) --- */
cnmRefocusWidgetReady(function () {
(function() {
    'use strict';
    var strip = document.getElementById('cnmPlannerBalanceStrip');
    var mainEl = document.getElementById('cnmWpMainContent');
    if (!strip || !mainEl) return;
    function syncBalancePills() {
        var text = (mainEl.textContent || '').toLowerCase();
        var cards = Array.prototype.slice.call(mainEl.querySelectorAll('.cnm-wp-task, .cnm-wp-card, [data-task-id]'));
        var cardText = cards.map(function(c) { return (c.textContent || '').toLowerCase(); }).join(' ');
        var source = cards.length > 0 ? cardText : text;
        strip.querySelectorAll('.cnm-subject-balance-pill').forEach(function(pill) {
            var key = (pill.getAttribute('data-balance-subject') || '').toLowerCase();
            var matched = key && (source.indexOf(key) !== -1 || (key === 'mathematics' && source.indexOf('math') !== -1) || (key === 'biology' && source.indexOf('bio') !== -1));
            pill.classList.toggle('is-scheduled', !!matched);
        });
    }
    if (typeof MutationObserver === 'function') {
        new MutationObserver(syncBalancePills).observe(mainEl, { childList: true, subtree: true });
    }
    setTimeout(syncBalancePills, 300);
})();
});



/* --- Source: weekly-planner-page.php (#2) --- */
cnmRefocusWidgetReady(function () {
(function () {
    'use strict';

    var strip = document.getElementById('cnmWpBalanceStrip');
    if (!strip) return;

    var summaryEl = document.getElementById('cnmWpBalanceSummary');
    var badgeEl = document.getElementById('cnmWpBurnoutBadge');
    var segPhys = document.getElementById('cnmWpMixPhys');
    var segChem = document.getElementById('cnmWpMixChem');
    var segMaths = document.getElementById('cnmWpMixMaths');
    var segRev = document.getElementById('cnmWpMixRev');
    var legendEl = document.getElementById('cnmWpMixLegend');

    function parseDurationText(txt) {
        var s = String(txt || '');
        var hMatch = s.match(/(\d+(?:\.\d+)?)\s*h/i);
        var mMatch = s.match(/(\d+)\s*m/i);
        var mins = 0;
        if (hMatch) mins += Math.round(parseFloat(hMatch[1]) * 60);
        if (mMatch) mins += parseInt(mMatch[1], 10);
        return mins > 0 ? mins : 30;
    }

    function bucketFor(subjText, titleText) {
        var s = (String(subjText || '') + ' ' + String(titleText || '')).toLowerCase();
        if (s.indexOf('physics') !== -1) return 'physics';
        if (s.indexOf('chem') !== -1) return 'chemistry';
        if (s.indexOf('math') !== -1 || s.indexOf('bio') !== -1 || s.indexOf('botany') !== -1 || s.indexOf('zoology') !== -1) return 'maths';
        return 'revision';
    }

    var isComputingBalance = false;
    var obs = null;

    function observeBalanceSources() {
        if (!obs) return;
        var calGrid = document.getElementById('cnmWpCalGrid');
        var flexRow = document.getElementById('cnmWpFlexibleRow');
        var mobAgenda = document.getElementById('cnmWpMobileAgenda');
        var fillEl = document.getElementById('cnmWpAllocationBarFill');
        if (calGrid) obs.observe(calGrid, { childList: true, subtree: true });
        if (flexRow) obs.observe(flexRow, { childList: true, subtree: true });
        if (mobAgenda) obs.observe(mobAgenda, { childList: true, subtree: true });
        if (fillEl) obs.observe(fillEl, { attributes: true, attributeFilter: ['data-ratio-pct', 'class'] });
    }

    function computeWeekBalance() {
        if (isComputingBalance) return;
        isComputingBalance = true;
        if (obs) obs.disconnect();
        try {
            var totals = { physics: 0, chemistry: 0, maths: 0, revision: 0 };
            var blockCount = 0;

            var calBlocks = document.querySelectorAll('.cnm-wp-cal-block');
            if (calBlocks.length) {
                for (var i = 0; i < calBlocks.length; i++) {
                    var b = calBlocks[i];
                    var mins = parseInt(b.getAttribute('data-duration-minutes') || '0', 10) || 30;
                    var subjEl = b.querySelector('.cnm-wp-cal-block__subj');
                    var titleEl = b.querySelector('.cnm-wp-cal-block__title');
                    var bucket = bucketFor(subjEl ? subjEl.textContent : '', titleEl ? titleEl.textContent : '');
                    totals[bucket] += mins;
                    blockCount++;
                }
            }

            var flexChips = document.querySelectorAll('.cnm-wp-flex-chip');
            for (var j = 0; j < flexChips.length; j++) {
                var ch = flexChips[j];
                var meta = ch.querySelector('.cnm-wp-flex-chip__meta');
                var metaTxt = meta ? meta.textContent : '';
                var bucketF = bucketFor(metaTxt, ch.textContent);
                totals[bucketF] += parseDurationText(metaTxt);
                blockCount++;
            }

            var grand = totals.physics + totals.chemistry + totals.maths + totals.revision;
            var hasBio = strip.getAttribute('data-is-neet') === '1';
            var thirdLabel = hasBio ? 'Biology' : 'Maths';

            if (grand === 0) {
                var emptySummary = 'No blocks scheduled in this week yet';
                if (summaryEl && summaryEl.textContent !== emptySummary) summaryEl.textContent = emptySummary;
                [segPhys, segChem, segMaths, segRev].forEach(function (el) {
                    if (el && el.style.width !== '0%') el.style.width = '0%';
                });
                var emptyLegend = '<span class="cnm-wp-mix-item">Add timed or flexible blocks to view subject balance.</span>';
                if (legendEl && legendEl.innerHTML !== emptyLegend) legendEl.innerHTML = emptyLegend;
            } else {
                var pPhys = Math.round((totals.physics / grand) * 100);
                var pChem = Math.round((totals.chemistry / grand) * 100);
                var pMath = Math.round((totals.maths / grand) * 100);
                var pRev = Math.max(0, 100 - pPhys - pChem - pMath);

                if (segPhys && segPhys.style.width !== pPhys + '%') segPhys.style.width = pPhys + '%';
                if (segChem && segChem.style.width !== pChem + '%') segChem.style.width = pChem + '%';
                if (segMaths && segMaths.style.width !== pMath + '%') segMaths.style.width = pMath + '%';
                if (segRev && segRev.style.width !== pRev + '%') segRev.style.width = pRev + '%';

                var hrs = (grand / 60).toFixed(1).replace(/\.0$/, '');
                var nextSummary = blockCount + (blockCount === 1 ? ' block' : ' blocks') + ' (' + hrs + 'h across week)';
                if (summaryEl && summaryEl.textContent !== nextSummary) {
                    summaryEl.textContent = nextSummary;
                }

                if (legendEl) {
                    var items = [
                        { name: 'Physics', pct: pPhys, color: '#38BDF8', mins: totals.physics },
                        { name: 'Chemistry', pct: pChem, color: '#10B981', mins: totals.chemistry },
                        { name: thirdLabel, pct: pMath, color: '#A78BFA', mins: totals.maths },
                        { name: 'Revision / General', pct: pRev, color: '#D4AF37', mins: totals.revision }
                    ];
                    var html = '';
                    for (var k = 0; k < items.length; k++) {
                        if (items[k].mins <= 0) continue;
                        html += '<span class="cnm-wp-mix-item">' +
                            '<span class="cnm-wp-mix-dot" style="background:' + items[k].color + ';"></span>' +
                            '<span>' + items[k].name + ' ' + items[k].pct + '%</span>' +
                        '</span>';
                    }
                    if (legendEl.innerHTML !== html) {
                        legendEl.innerHTML = html;
                    }
                }
            }

            if (badgeEl) {
                var fillEl = document.getElementById('cnmWpAllocationBarFill');
                var ratioRaw = fillEl ? fillEl.getAttribute('data-ratio-pct') : '';
                var isOver = fillEl ? fillEl.classList.contains('is-overallocated') : false;
                var nextZone = 'flow';
                var nextBadgeHtml = '';
                if (!ratioRaw && !isOver) {
                    nextZone = 'unset';
                    nextBadgeHtml = '&#9898; Set study budget for load guard';
                } else {
                    var ratio = parseFloat(ratioRaw || '0');
                    if (isOver || ratio > 100) {
                        nextZone = 'burnout';
                        nextBadgeHtml = '&#128308; Burnout Risk &mdash; Trim 1-2 Blocks';
                    } else if (ratio > 85) {
                        nextZone = 'high';
                        nextBadgeHtml = '&#128993; High Load (' + Math.round(ratio) + '%)';
                    } else {
                        nextZone = 'flow';
                        nextBadgeHtml = '&#128994; Sustainable Flow (' + Math.round(ratio) + '%)';
                    }
                }
                if (badgeEl.getAttribute('data-zone') !== nextZone) badgeEl.setAttribute('data-zone', nextZone);
                if (badgeEl.innerHTML !== nextBadgeHtml) badgeEl.innerHTML = nextBadgeHtml;
            }
        } finally {
            observeBalanceSources();
            isComputingBalance = false;
        }
    }

    obs = new MutationObserver(computeWeekBalance);
    observeBalanceSources();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', computeWeekBalance);
    }
    setTimeout(computeWeekBalance, 60);
    setTimeout(computeWeekBalance, 400);
})();
});



/* --- Source: weekly-review-page.php --- */
cnmRefocusWidgetReady(function () {
(function() {
    'use strict';
    var wrap = document.getElementById('cnmWeeklyReviewStarterChips');
    if (!wrap) return;
    wrap.addEventListener('click', function(e) {
        var chip = e.target && e.target.closest ? e.target.closest('.cnm-starter-chip') : null;
        if (!chip) return;
        var starter = chip.getAttribute('data-wr-starter') || '';
        if (!starter) return;
        var root = document.getElementById('cnmWrAppRoot');
        if (!root) return;
        var textareas = Array.prototype.slice.call(root.querySelectorAll('textarea:not([disabled])'));
        var target = textareas.find(function(ta) { return ta.offsetParent !== null; }) || textareas[0];
        if (!target) return;
        var cur = target.value.trim();
        target.value = cur ? (cur + '\n' + starter + ' ') : (starter + ' ');
        target.focus();
        target.dispatchEvent(new Event('input', { bubbles: true }));
    });
})();
});
