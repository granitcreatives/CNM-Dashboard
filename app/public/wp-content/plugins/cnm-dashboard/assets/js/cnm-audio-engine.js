/**
 * CNM Student Dashboard — Adaptive Music, Soundscapes & Tactile SFX Engine
 *
 * Capabilities:
 * - Zero external CDN dependencies: combines local MP3 soundscapes (`assets/audio/reset-engine/*.mp3`)
 *   with a studio-quality procedural WebAudio synthesizer (Velvet Lo-Fi Pulse, Deep Focus Synth,
 *   Kinetic Drill Tempo, Analytical Ambient, 40Hz Gamma, 10Hz Alpha, Warm Brown Noise).
 * - Room-aware auto-matching (`auto` track maps to active 5R route context).
 * - Automatic 400ms smooth duck/pause during RECONNECT video lectures and live mentor calls.
 * - Strict Exam Hall Silence Lock on timed RISE rehearsals (`audioContext === 'exam_lock'`).
 * - Complete silence in Simple Mode (`html[data-cnm-mode="simple"]`).
 * - Zero-latency synthesized Micro-SFX (`xp_tick`, `quest_clear`, `bug_squash`, `focus_complete`,
 *   `level_up`, `league_promote`, `streak_shield`, `ui_switch_mode`) + floating `+XP` pill in Gamified Mode.
 */
(function (root, doc) {
    'use strict';

    if (root.__cnmAudioEngineLoaded) {
        return;
    }
    root.__cnmAudioEngineLoaded = true;

    if (root.location && /^\/(?:admin|parent)(?:\/|$|\?)/i.test(String(root.location.pathname || ''))) {
        return;
    }

    var SESSION_PLAY_KEY = 'cnm_audio_playing';
    var SESSION_TRACK_KEY = 'cnm_audio_track';

    var ctx = null;
    var masterGain = null;
    var activeNodes = [];
    var loopTimer = null;
    var htmlAudio = null;
    var isPlaying = false;
    var isDucked = false;
    var examLocked = false;
    var comboStep = 0;
    var comboResetTimer = null;

    function getExpCfg() {
        return (root.CNM_EXPERIENCE_CONFIG && typeof root.CNM_EXPERIENCE_CONFIG === 'object')
            ? root.CNM_EXPERIENCE_CONFIG
            : {};
    }

    function getPrefs() {
        return (root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.prefs)
            ? root.CNM_STUDENT_PREFS.prefs
            : { tools: {} };
    }

    function isGamifiedMode() {
        var html = doc.documentElement;
        return Boolean(html && html.getAttribute('data-cnm-mode') === 'gamified');
    }

    function isReducedMotion() {
        var html = doc.documentElement;
        if (html && html.getAttribute('data-cnm-motion') === 'reduced') return true;
        return Boolean(root.matchMedia && root.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    function isSfxEnabled() {
        if (!isGamifiedMode() || examLocked) return false;
        var tools = (getPrefs().tools) || {};
        if (tools.sfx_enabled === false || tools.sound_chimes === false) return false;
        var btn = doc.getElementById('cnmAudioSfxToggle');
        if (btn && btn.getAttribute('aria-pressed') === 'false') return false;
        return true;
    }

    function getVolumeScalar() {
        var slider = doc.getElementById('cnmAudioVolSlider');
        var raw = slider ? Number(slider.value) : Number(((getPrefs().tools || {}).focus_volume) || 45);
        if (isNaN(raw)) raw = 45;
        return Math.max(0, Math.min(1, raw / 100)) * 0.32;
    }

    function ensureAudioContext() {
        if (!ctx) {
            var AudioCtx = root.AudioContext || root.webkitAudioContext;
            if (!AudioCtx) return null;
            ctx = new AudioCtx();
            masterGain = ctx.createGain();
            masterGain.gain.value = getVolumeScalar();
            masterGain.connect(ctx.destination);
        }
        if (ctx.state === 'suspended') {
            ctx.resume().catch(function () {});
        }
        return ctx;
    }

    function resolveEffectiveTrack(requested) {
        var req = String(requested || 'auto');
        if (req !== 'auto') return req;
        var room = String(getExpCfg().audioContext || 'command_home');
        switch (room) {
            case 'exam_lock':       return 'silence';
            case 'video_lesson':    return 'silence';
            case 'live_call':       return 'silence';
            case 'focus_reactor':   return 'synthwave';
            case 'combat_practice': return 'kinetic';
            case 'bug_forensics':   return 'ambient';
            case 'bio_reset':       return 'forest';
            default:                return 'lofi';
        }
    }

    function stopSources() {
        if (loopTimer) {
            clearInterval(loopTimer);
            loopTimer = null;
        }
        for (var i = 0; i < activeNodes.length; i++) {
            try {
                if (typeof activeNodes[i].stop === 'function') activeNodes[i].stop();
                if (typeof activeNodes[i].disconnect === 'function') activeNodes[i].disconnect();
            } catch (e) { /* ignore */ }
        }
        activeNodes = [];
        if (htmlAudio) {
            try {
                htmlAudio.pause();
                htmlAudio.currentTime = 0;
            } catch (e) { /* ignore */ }
            htmlAudio = null;
        }
    }

    function startMp3Loop(filename) {
        var base = String(getExpCfg().audioBaseUrl || '/wp-content/plugins/cnm-dashboard/assets/audio/');
        var url = base + 'reset-engine/' + filename;
        try {
            htmlAudio = new root.Audio(url);
            htmlAudio.loop = true;
            htmlAudio.volume = Math.min(1, getVolumeScalar() * 2.2);
            htmlAudio.play().catch(function () {
                // Autoplay policy blocked until gesture; stay clean without throwing
                isPlaying = false;
                syncDeckUi();
            });
        } catch (e) {
            startBrownNoise();
        }
    }

    function startBrownNoise() {
        var ac = ensureAudioContext();
        if (!ac || !masterGain) return;
        var bufferSize = ac.sampleRate * 3;
        var buffer = ac.createBuffer(1, bufferSize, ac.sampleRate);
        var data = buffer.getChannelData(0);
        var lastOut = 0.0;
        for (var i = 0; i < bufferSize; i++) {
            var white = Math.random() * 2 - 1;
            data[i] = (lastOut + (0.02 * white)) / 1.02;
            lastOut = data[i];
            data[i] *= 2.8;
        }
        var noise = ac.createBufferSource();
        noise.buffer = buffer;
        noise.loop = true;

        var filter = ac.createBiquadFilter();
        filter.type = 'lowpass';
        filter.frequency.value = 380;

        noise.connect(filter);
        filter.connect(masterGain);
        noise.start();
        activeNodes.push(noise, filter);
    }

    function startBinaural(baseHz, beatHz) {
        var ac = ensureAudioContext();
        if (!ac || !masterGain) return;
        var merger = ac.createChannelMerger(2);
        var oscL = ac.createOscillator();
        var oscR = ac.createOscillator();
        var gainL = ac.createGain();
        var gainR = ac.createGain();
        oscL.type = 'sine';
        oscR.type = 'sine';
        oscL.frequency.value = baseHz;
        oscR.frequency.value = baseHz + beatHz;
        gainL.gain.value = 0.22;
        gainR.gain.value = 0.22;
        oscL.connect(gainL);
        oscR.connect(gainR);
        gainL.connect(merger, 0, 0);
        gainR.connect(merger, 0, 1);
        merger.connect(masterGain);
        oscL.start();
        oscR.start();
        activeNodes.push(oscL, oscR, gainL, gainR, merger);
    }

    function startProceduralMusic(style) {
        var ac = ensureAudioContext();
        if (!ac || !masterGain) return;

        var chords = {
            lofi: [
                [261.63, 329.63, 392.00, 493.88], // Cmaj7
                [220.00, 261.63, 329.63, 392.00], // Am7
                [293.66, 349.23, 440.00, 523.25], // Dm7
                [196.00, 246.94, 293.66, 349.23]  // G7
            ],
            synthwave: [
                [174.61, 220.00, 261.63, 329.63], // Fmaj7
                [196.00, 246.94, 293.66, 392.00], // G6
                [164.81, 196.00, 246.94, 293.66], // Em7
                [220.00, 261.63, 329.63, 440.00]  // Am
            ],
            kinetic: [
                [261.63, 329.63, 392.00, 523.25],
                [293.66, 369.99, 440.00, 587.33],
                [329.63, 392.00, 493.88, 659.25],
                [246.94, 293.66, 392.00, 493.88]
            ],
            ambient: [
                [130.81, 196.00, 261.63, 329.63],
                [146.83, 220.00, 293.66, 349.23],
                [110.00, 164.81, 220.00, 261.63],
                [130.81, 196.00, 246.94, 293.66]
            ]
        };

        var seq = chords[style] || chords.lofi;
        var intervalMs = (style === 'kinetic') ? 1400 : (style === 'ambient' ? 4200 : 2800);
        var stepIdx = 0;

        function playChord() {
            if (!ctx || !masterGain || !isPlaying || isDucked || examLocked) return;
            var notes = seq[stepIdx % seq.length];
            stepIdx++;
            var now = ctx.currentTime;
            var dur = intervalMs / 1000;

            var lp = ctx.createBiquadFilter();
            lp.type = 'lowpass';
            lp.frequency.value = (style === 'kinetic') ? 1350 : (style === 'ambient' ? 620 : 880);
            lp.connect(masterGain);

            for (var n = 0; n < notes.length; n++) {
                var osc = ctx.createOscillator();
                var env = ctx.createGain();
                osc.type = (style === 'synthwave') ? 'sawtooth' : (style === 'kinetic' ? 'triangle' : 'sine');
                osc.frequency.setValueAtTime(notes[n], now);
                env.gain.setValueAtTime(0.0001, now);
                env.gain.linearRampToValueAtTime(style === 'synthwave' ? 0.055 : 0.09, now + Math.min(0.45, dur * 0.25));
                env.gain.exponentialRampToValueAtTime(0.0008, now + dur * 0.96);
                osc.connect(env);
                env.connect(lp);
                osc.start(now);
                osc.stop(now + dur);
            }
        }

        playChord();
        loopTimer = setInterval(playChord, intervalMs);
    }

    function startTrack(trackOverride) {
        if (!isGamifiedMode() || examLocked) {
            stopTrack();
            return;
        }
        var select = doc.getElementById('cnmAudioTrackSelect');
        var raw = trackOverride || (select ? select.value : 'auto');
        var effective = resolveEffectiveTrack(raw);

        stopSources();
        if (effective === 'silence') {
            isPlaying = false;
            syncDeckUi();
            return;
        }

        isPlaying = true;
        isDucked = false;
        try {
            root.sessionStorage.setItem(SESSION_PLAY_KEY, '1');
            root.sessionStorage.setItem(SESSION_TRACK_KEY, raw);
        } catch (e) { /* ignore */ }

        if (effective === 'rain') {
            startMp3Loop('light-rain.mp3');
        } else if (effective === 'forest') {
            startMp3Loop('forest-stream.mp3');
        } else if (effective === 'brown') {
            startBrownNoise();
        } else if (effective === 'gamma40') {
            startBinaural(200, 40);
        } else if (effective === 'alpha10') {
            startBinaural(180, 10);
        } else {
            startProceduralMusic(effective);
        }
        syncDeckUi();
    }

    function stopTrack() {
        isPlaying = false;
        stopSources();
        try {
            root.sessionStorage.setItem(SESSION_PLAY_KEY, '0');
        } catch (e) { /* ignore */ }
        syncDeckUi();
    }

    function setDucked(duck) {
        isDucked = Boolean(duck);
        var vol = isDucked ? 0.0001 : getVolumeScalar();
        if (masterGain && ctx) {
            masterGain.gain.cancelScheduledValues(ctx.currentTime);
            masterGain.gain.linearRampToValueAtTime(vol, ctx.currentTime + 0.4);
        }
        if (htmlAudio) {
            htmlAudio.volume = isDucked ? 0 : Math.min(1, getVolumeScalar() * 2.2);
        }
    }

    /**
     * Synthesized Zero-Latency Micro-SFX Chimes (WebAudio).
     */
    function playSfx(cue) {
        if (!isSfxEnabled()) return;
        var ac = ensureAudioContext();
        if (!ac) return;
        var now = ac.currentTime;
        var vol = Math.max(0.06, Math.min(0.24, getVolumeScalar() * 1.1));

        function tone(freq, startOffset, dur, type, amp) {
            var osc = ac.createOscillator();
            var g = ac.createGain();
            osc.type = type || 'triangle';
            osc.frequency.setValueAtTime(freq, now + startOffset);
            g.gain.setValueAtTime(0.0001, now + startOffset);
            g.gain.linearRampToValueAtTime(amp || vol, now + startOffset + 0.015);
            g.gain.exponentialRampToValueAtTime(0.0005, now + startOffset + dur);
            osc.connect(g);
            g.connect(ac.destination);
            osc.start(now + startOffset);
            osc.stop(now + startOffset + dur + 0.02);
        }

        if (cue === 'bug_squash') {
            tone(320, 0, 0.07, 'sine', vol);
            tone(523.25, 0.06, 0.14, 'triangle', vol);
            tone(659.25, 0.13, 0.22, 'triangle', vol);
            tone(783.99, 0.20, 0.28, 'sine', vol * 0.9);
        } else if (cue === 'level_up' || cue === 'league_promote') {
            tone(523.25, 0, 0.14, 'triangle', vol);
            tone(659.25, 0.11, 0.14, 'triangle', vol);
            tone(783.99, 0.22, 0.16, 'triangle', vol);
            tone(1046.50, 0.34, 0.42, 'sine', vol * 1.1);
        } else if (cue === 'focus_complete') {
            tone(432, 0, 0.55, 'sine', vol);
            tone(648, 0.18, 0.65, 'sine', vol * 0.85);
        } else if (cue === 'quest_clear') {
            tone(523.25, 0, 0.13, 'triangle', vol);
            tone(783.99, 0.11, 0.26, 'triangle', vol);
        } else if (cue === 'streak_shield') {
            tone(587.33, 0, 0.15, 'sine', vol * 0.9);
            tone(880.00, 0.12, 0.30, 'sine', vol * 0.8);
        } else if (cue === 'ui_switch_mode') {
            tone(440, 0, 0.09, 'sine', vol * 0.65);
            tone(554.37, 0.06, 0.12, 'sine', vol * 0.65);
        } else {
            // xp_tick with smooth combo pitch climb
            var pitch = 523.25 * Math.pow(1.06, Math.min(8, comboStep));
            comboStep++;
            if (comboResetTimer) clearTimeout(comboResetTimer);
            comboResetTimer = setTimeout(function () { comboStep = 0; }, 4000);
            tone(pitch, 0, 0.14, 'triangle', vol);
        }
    }

    /**
     * Render non-blocking floating +XP burst pill in Gamified Mode.
     */
    function showXpBurst(detail) {
        if (!isGamifiedMode() || examLocked || !detail) return;
        var xp = Number(detail.xp_awarded || 0);
        if (xp <= 0) return;
        if (detail.sfx_cue) {
            playSfx(detail.sfx_cue);
        }
        if (isReducedMotion()) return;

        var old = doc.querySelector('.cnm-floating-xp-burst');
        if (old && old.parentNode) old.parentNode.removeChild(old);

        var pill = doc.createElement('div');
        pill.className = 'cnm-floating-xp-burst';
        pill.setAttribute('role', 'status');
        pill.setAttribute('aria-live', 'polite');
        pill.textContent = '+' + xp + ' XP' + (detail.label ? (' · ' + String(detail.label)) : '');
        doc.body && doc.body.appendChild(pill);

        setTimeout(function () {
            if (pill && pill.parentNode) pill.parentNode.removeChild(pill);
        }, 3200);
    }

    function syncDeckUi() {
        var playBtn = doc.getElementById('cnmAudioPlayToggle');
        var playIcon = doc.getElementById('cnmAudioPlayIcon');
        var pauseIcon = doc.getElementById('cnmAudioPauseIcon');
        if (playBtn) {
            playBtn.setAttribute('aria-pressed', isPlaying ? 'true' : 'false');
            playBtn.classList.toggle('is-playing', isPlaying);
        }
        if (playIcon) playIcon.hidden = isPlaying;
        if (pauseIcon) pauseIcon.hidden = !isPlaying;
    }

    function persistAudioPref(patch) {
        var payload = root.CNM_STUDENT_PREFS || {};
        if (payload.isReadOnly) return;
        var url = payload.restBase || '/wp-json/cnm-dashboard/v1/student/settings';
        var nonce = payload.nonce || (root.wpApiSettings && root.wpApiSettings.nonce) || '';
        if (!nonce) return;
        root.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
            body: JSON.stringify({ tools: patch })
        }).catch(function () {});
    }

    function bindUi() {
        var room = String(getExpCfg().audioContext || '');
        if (room === 'exam_lock') {
            examLocked = true;
            stopTrack();
        }

        var playBtn = doc.getElementById('cnmAudioPlayToggle');
        if (playBtn) {
            playBtn.addEventListener('click', function () {
                if (isPlaying) {
                    stopTrack();
                    persistAudioPref({ music_enabled: false });
                } else {
                    startTrack();
                    persistAudioPref({ music_enabled: true });
                }
            });
        }

        var select = doc.getElementById('cnmAudioTrackSelect');
        if (select) {
            try {
                var savedTrack = root.sessionStorage.getItem(SESSION_TRACK_KEY);
                if (savedTrack && select.querySelector('option[value="' + savedTrack + '"]')) {
                    select.value = savedTrack;
                }
            } catch (e) { /* ignore */ }
            select.addEventListener('change', function () {
                var val = select.value;
                persistAudioPref({ music_track: val });
                if (isPlaying) {
                    startTrack(val);
                }
            });
        }

        var volSlider = doc.getElementById('cnmAudioVolSlider');
        if (volSlider) {
            volSlider.addEventListener('input', function () {
                if (masterGain && ctx && !isDucked) {
                    masterGain.gain.setValueAtTime(getVolumeScalar(), ctx.currentTime);
                }
                if (htmlAudio && !isDucked) {
                    htmlAudio.volume = Math.min(1, getVolumeScalar() * 2.2);
                }
            });
            volSlider.addEventListener('change', function () {
                persistAudioPref({ focus_volume: Number(volSlider.value) || 45 });
            });
        }

        var sfxBtn = doc.getElementById('cnmAudioSfxToggle');
        if (sfxBtn) {
            sfxBtn.addEventListener('click', function () {
                var next = sfxBtn.getAttribute('aria-pressed') !== 'true';
                sfxBtn.setAttribute('aria-pressed', next ? 'true' : 'false');
                sfxBtn.classList.toggle('is-playing', next);
                persistAudioPref({ sfx_enabled: next, sound_chimes: next });
                if (next) playSfx('xp_tick');
            });
        }

        // Auto-duck whenever any video/audio lesson plays on the page
        doc.addEventListener('play', function (e) {
            var target = e && e.target;
            if (!target || target === htmlAudio) return;
            var tag = String(target.tagName || '').toLowerCase();
            if (tag === 'video' || tag === 'audio') {
                setDucked(true);
            }
        }, true);

        doc.addEventListener('pause', function (e) {
            var target = e && e.target;
            if (!target || target === htmlAudio) return;
            var tag = String(target.tagName || '').toLowerCase();
            if (tag === 'video' || tag === 'audio') {
                setDucked(false);
            }
        }, true);

        // Custom events from CNM modules
        root.addEventListener('cnm:media-active', function (ev) {
            setDucked(Boolean(ev && ev.detail && ev.detail.active !== false));
        });
        root.addEventListener('cnm:exam-lock', function (ev) {
            examLocked = Boolean(ev && ev.detail && ev.detail.active !== false);
            if (examLocked) stopTrack();
        });
        root.addEventListener('cnm:mode-changed', function (ev) {
            var m = ev && ev.detail ? ev.detail.mode : 'simple';
            if (m !== 'gamified') {
                stopTrack();
            }
        });
        root.addEventListener('cnm:sfx', function (ev) {
            if (ev && ev.detail && ev.detail.cue) {
                playSfx(ev.detail.cue);
            }
        });
        root.addEventListener('cnm:xp-awarded', function (ev) {
            showXpBurst(ev && ev.detail ? ev.detail : null);
        });
    }

    root.CNM_AUDIO = {
        play: startTrack,
        stop: stopTrack,
        playSfx: playSfx,
        setDucked: setDucked,
        isPlaying: function () { return isPlaying; },
        isExamLocked: function () { return examLocked; },
        getEffectiveTrack: function () {
            var sel = doc.getElementById('cnmAudioTrackSelect');
            return resolveEffectiveTrack(sel ? sel.value : 'auto');
        }
    };

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', bindUi);
    } else {
        bindUi();
    }
})(window, document);
