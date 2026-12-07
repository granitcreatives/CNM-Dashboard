/**
 * CNM Universal Command Palette v2 (Ctrl+K / Cmd+K)
 *
 * Lightweight, vanilla JavaScript spotlight navigation and quick-action engine.
 * - Instant search across programs, high-utility actions, and curriculum.
 * - Slash commands: /vibe beast|flow|mvd, /sprint 25|50, /breathe, /drill, /autopsy, /revisit, /reset.
 * - Embedded 60-second 4-4-4-4 Tactical Calmness Pacer (/breathe).
 * - Recent Trail (last 4 visited CNM pages, sessionStorage).
 * - Live Telemetry Status Footer (GET /pulse/telemetry, cached 60s per session).
 *
 * Contract preserved: #cnmOpenCommandPalette trigger, .is-active visibility class,
 * Escape / backdrop close, ArrowUp/ArrowDown/Enter navigation, window.cnmCommandPalette API,
 * and parent/observer read-only safety (no writes from observer sessions).
 */
(function() {
    'use strict';

    var RECENT_KEY = 'cnm_palette_recent_trail_v1';
    var TELEMETRY_KEY_PREFIX = 'cnm_palette_telemetry_v1_';
    var TELEMETRY_TTL_MS = 60 * 1000;
    var BREATHE_TOTAL_SECONDS = 60;
    var BREATHE_PHASES = [
        { key: 'inhale', label: 'Inhale', hint: 'Breathe in slowly through your nose' },
        { key: 'hold_full', label: 'Hold', hint: 'Hold gently — shoulders relaxed' },
        { key: 'exhale', label: 'Exhale', hint: 'Release slowly through your mouth' },
        { key: 'hold_empty', label: 'Hold', hint: 'Rest empty — stay soft and still' }
    ];
    var PHASE_SECONDS = 4;
    var VIBE_LABELS = {
        beast: '⚡ High Focus',
        flow: '🌊 Balanced',
        mvd: '🛡️ Light Day'
    };

    function safeSessionGet(key) {
        try { return window.sessionStorage.getItem(key); } catch (err) { return null; }
    }

    function safeSessionSet(key, value) {
        try { window.sessionStorage.setItem(key, value); } catch (err) { /* storage unavailable */ }
    }

    function initCommandPalette() {
        // Idempotency guard: the palette script may be enqueued by both the component and the shell.
        if (window.__cnmCommandPaletteBooted) {
            return;
        }

        var modal = document.getElementById('cnmCommandPalette');
        var input = document.getElementById('cnmPaletteInput');
        var backdrop = document.getElementById('cnmPaletteBackdrop');
        var results = document.getElementById('cnmPaletteResults');
        var emptyState = document.getElementById('cnmPaletteEmpty');
        var emptyQuery = document.getElementById('cnmPaletteEmptyQuery');

        if (!modal || !input) {
            return;
        }
        window.__cnmCommandPaletteBooted = true;

        var paletteBox = modal.querySelector('.cnm-palette-box');
        var quickTilesWrap = document.getElementById('cnmPaletteQuickTiles');
        var quickMvdBtn = document.getElementById('cnmPaletteQuickMvdBtn');
        var recentWrap = document.getElementById('cnmPaletteRecentTrail');
        var recentList = document.getElementById('cnmPaletteRecentList');
        var toastEl = document.getElementById('cnmPaletteToast');
        var telemetryEl = document.getElementById('cnmPaletteTelemetry');
        var breatheView = document.getElementById('cnmPaletteBreatheView');
        var breatheRing = document.getElementById('cnmPaletteBreatheRing');
        var breatheCore = document.getElementById('cnmPaletteBreatheCore');
        var breathePhaseEl = document.getElementById('cnmPaletteBreathePhase');
        var breatheCountEl = document.getElementById('cnmPaletteBreatheCount');
        var breatheHintEl = document.getElementById('cnmPaletteBreatheHint');
        var breatheRemainingEl = document.getElementById('cnmPaletteBreatheRemaining');
        var breatheBackBtn = document.getElementById('cnmPaletteBreatheBack');
        var breatheRestartBtn = document.getElementById('cnmPaletteBreatheRestart');
        var keysView = document.getElementById('cnmPaletteKeysView');
        var keysBackBtn = document.getElementById('cnmPaletteKeysBack');
        var openKeysBtn = document.getElementById('cnmPaletteOpenKeysBtn');

        var pulseCfg = window.CNM_PULSE_CONFIG || {};
        var shellPulse = window.CNM_SHELL_PULSE || {};
        var isReadOnly = Boolean(pulseCfg.isReadOnly || shellPulse.isReadOnly || modal.getAttribute('data-read-only') === '1');
        if (isReadOnly && quickMvdBtn) {
            quickMvdBtn.disabled = true;
            quickMvdBtn.hidden = true;
            quickMvdBtn.style.display = 'none';
        }
        var targetStudentId = parseInt(modal.getAttribute('data-student-id') || pulseCfg.targetStudentId || shellPulse.studentId || '0', 10) || 0;
        var currentUserId = parseInt(modal.getAttribute('data-current-user-id') || pulseCfg.currentUserId || '0', 10) || 0;
        var restBase = String(modal.getAttribute('data-rest-base') || pulseCfg.restBase || '');
        if (!restBase && window.wpApiSettings && window.wpApiSettings.root) {
            restBase = String(window.wpApiSettings.root).replace(/\/+$/, '') + '/cnm-dashboard/v1';
        }
        if (!restBase) {
            restBase = '/wp-json/cnm-dashboard/v1';
        }
        restBase = restBase.replace(/\/+$/, '');

        function getRestNonce() {
            if (window.wpApiSettings && window.wpApiSettings.nonce) return String(window.wpApiSettings.nonce);
            if (pulseCfg.nonce) return String(pulseCfg.nonce);
            return String(modal.getAttribute('data-rest-nonce') || '');
        }

        var isOpen = false;
        var toastTimer = null;
        var breatheTimer = null;
        var breatheStartedAt = 0;
        var telemetryInFlight = false;
        var releaseFocusTrap = null;
        var lastFocusedBeforeOpen = null;

        // ------------------------------------------------------------------
        // Selection helpers
        // ------------------------------------------------------------------
        function isBreatheActive() {
            return Boolean(paletteBox && paletteBox.classList.contains('is-breathe-mode'));
        }

        function isKeysActive() {
            return Boolean(paletteBox && paletteBox.classList.contains('is-keys-mode'));
        }

        function getVisibleItems() {
            var allItems = modal.querySelectorAll('.cnm-palette-body .cnm-palette-item');
            var visible = [];
            for (var i = 0; i < allItems.length; i++) {
                var it = allItems[i];
                if (it.style.display === 'none') continue;
                var grp = it.closest('.cnm-palette-group');
                if (grp && grp.style.display === 'none') continue;
                visible.push(it);
            }
            return visible;
        }

        function setSelectedItem(item) {
            var allItems = modal.querySelectorAll('.cnm-palette-item');
            for (var i = 0; i < allItems.length; i++) {
                allItems[i].classList.remove('is-selected');
                allItems[i].classList.remove('is-active');
                allItems[i].setAttribute('aria-selected', 'false');
            }
            if (item) {
                item.classList.add('is-selected');
                item.classList.add('is-active');
                item.setAttribute('aria-selected', 'true');
                if (item.id) {
                    input.setAttribute('aria-activedescendant', item.id);
                }
                if (typeof item.scrollIntoView === 'function') {
                    item.scrollIntoView({ block: 'nearest' });
                }
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        // ------------------------------------------------------------------
        // Toast
        // ------------------------------------------------------------------
        function showToast(message, tone) {
            if (!toastEl) return;
            toastEl.textContent = message;
            toastEl.className = 'cnm-palette-toast is-visible' + (tone ? (' is-' + tone) : '');
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(function() {
                toastEl.className = 'cnm-palette-toast';
            }, 2600);
        }

        // ------------------------------------------------------------------
        // Recent Trail (sessionStorage)
        // ------------------------------------------------------------------
        function currentTrailKey() {
            return window.location.pathname + window.location.search;
        }

        function readRecentTrail() {
            var raw = safeSessionGet(RECENT_KEY);
            if (!raw) return [];
            try {
                var arr = JSON.parse(raw);
                return Array.isArray(arr) ? arr.filter(function(e) {
                    return e && typeof e.url === 'string' && e.url.charAt(0) === '/' && e.url.charAt(1) !== '/';
                }) : [];
            } catch (err) {
                return [];
            }
        }

        function resolvePageTitle() {
            var crumb = document.getElementById('breadcrumb');
            var crumbText = crumb ? String(crumb.textContent || '').trim() : '';
            var docTitle = String(document.title || '').split(/\s[|–—-]\s/)[0].trim();
            var title = crumbText || docTitle || 'CNM Workspace';
            return title.length > 60 ? (title.slice(0, 57) + '…') : title;
        }

        function recordCurrentPage() {
            var path = window.location.pathname || '';
            if (path.indexOf('/dashboard') !== 0) return;
            var key = currentTrailKey();
            var trail = readRecentTrail().filter(function(e) { return e.url !== key; });
            trail.unshift({ url: key, title: resolvePageTitle(), ts: Date.now() });
            safeSessionSet(RECENT_KEY, JSON.stringify(trail.slice(0, 6)));
        }

        function renderRecentTrail() {
            if (!recentWrap || !recentList) return;
            var key = currentTrailKey();
            var entries = readRecentTrail().filter(function(e) { return e.url !== key; }).slice(0, 4);
            recentList.innerHTML = '';
            if (entries.length === 0) {
                recentWrap.style.display = 'none';
                return;
            }
            entries.forEach(function(entry) {
                var chip = document.createElement('a');
                chip.className = 'cnm-palette-recent-chip';
                chip.href = entry.url;
                chip.setAttribute('title', entry.url);
                var icon = document.createElement('span');
                icon.setAttribute('aria-hidden', 'true');
                icon.textContent = '↺';
                var label = document.createElement('span');
                label.className = 'cnm-palette-recent-label';
                label.textContent = String(entry.title || entry.url);
                chip.appendChild(icon);
                chip.appendChild(label);
                recentList.appendChild(chip);
            });
            recentWrap.style.display = '';
        }

        // ------------------------------------------------------------------
        // Live Telemetry Footer (cached 60s per session per student)
        // ------------------------------------------------------------------
        function telemetryCacheKey() {
            return TELEMETRY_KEY_PREFIX + String(targetStudentId || currentUserId || 0);
        }

        function readTelemetryCache() {
            var raw = safeSessionGet(telemetryCacheKey());
            if (!raw) return null;
            try {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object' && parsed.data) return parsed;
            } catch (err) { /* ignore */ }
            return null;
        }

        function writeTelemetryCache(data) {
            safeSessionSet(telemetryCacheKey(), JSON.stringify({ ts: Date.now(), data: data }));
        }

        function normalizeTelemetry(raw) {
            raw = raw || {};
            var xp = raw.xp_boost || {};
            return {
                streak_days: Math.max(0, parseInt(xp.streak_days != null ? xp.streak_days : (raw.streak_days || 0), 10) || 0),
                level: Math.max(1, parseInt(xp.current_level != null ? xp.current_level : (xp.level != null ? xp.level : (raw.level || 1)), 10) || 1),
                vibe_mode: VIBE_LABELS[String(raw.vibe_mode || '').toLowerCase()] ? String(raw.vibe_mode).toLowerCase() : 'flow',
                unlockable_marks: Math.max(0, parseInt(raw.unlockable_marks || 0, 10) || 0)
            };
        }

        function syncVibeBadges(activeMode) {
            var vibeItems = modal.querySelectorAll('[data-command="vibe"]');
            for (var i = 0; i < vibeItems.length; i++) {
                var isCur = (vibeItems[i].getAttribute('data-arg') === activeMode);
                vibeItems[i].classList.toggle('is-current-vibe', isCur);
                var badge = vibeItems[i].querySelector('.cnm-palette-vibe-state');
                if (badge) badge.textContent = isCur ? 'ACTIVE' : (isReadOnly ? 'READ-ONLY' : 'SET');
            }
            if (quickMvdBtn && !isReadOnly) {
                quickMvdBtn.classList.toggle('is-active-vibe', activeMode === 'mvd');
            }
        }

        function syncShellPill(t) {
            var daysEl = document.getElementById('cnmShellStreakDays');
            var lvlEl = document.getElementById('cnmShellStreakLevel');
            var pillEl = document.getElementById('cnmShellStreakPill');
            if (daysEl) daysEl.textContent = String(t.streak_days) + 'd';
            if (lvlEl) lvlEl.textContent = 'LVL ' + String(t.level);
            if (pillEl) {
                pillEl.classList.toggle('is-hot', t.streak_days >= 3);
                pillEl.setAttribute('aria-label', 'Streak ' + t.streak_days + ' days, Level ' + t.level + ' — view progress');
            }
        }

        function renderTelemetry(t, state) {
            if (!telemetryEl) return;
            telemetryEl.innerHTML = '';
            telemetryEl.setAttribute('data-state', state || 'ready');
            if (!t) {
                var muted = document.createElement('span');
                muted.className = 'cnm-palette-telemetry-muted';
                muted.textContent = state === 'loading' ? 'Loading study summary…' : 'Study summary unavailable right now';
                telemetryEl.appendChild(muted);
                return;
            }
            var chips = [
                { cls: 'is-streak', text: '🔥 ' + t.streak_days + 'd streak' },
                { cls: 'is-level', text: 'LVL ' + t.level },
                { cls: 'is-vibe', text: VIBE_LABELS[t.vibe_mode] || VIBE_LABELS.flow },
                { cls: 'is-marks', text: '+' + t.unlockable_marks + ' Marks unlockable' }
            ];
            chips.forEach(function(c) {
                var s = document.createElement('span');
                s.className = 'cnm-palette-telemetry-chip ' + c.cls;
                s.textContent = c.text;
                telemetryEl.appendChild(s);
            });
            syncVibeBadges(t.vibe_mode);
            syncShellPill(t);
        }

        function seedTelemetryFromShell() {
            if (shellPulse && shellPulse.available) {
                return normalizeTelemetry({
                    xp_boost: { streak_days: shellPulse.streakDays, current_level: shellPulse.level },
                    vibe_mode: shellPulse.vibeMode,
                    unlockable_marks: shellPulse.unlockableMarks
                });
            }
            return null;
        }

        function loadTelemetry(forceRefresh) {
            var cached = readTelemetryCache();
            if (cached && !forceRefresh && (Date.now() - (parseInt(cached.ts, 10) || 0)) < TELEMETRY_TTL_MS) {
                renderTelemetry(cached.data, 'ready');
                return;
            }
            var seed = cached ? cached.data : seedTelemetryFromShell();
            renderTelemetry(seed, seed ? 'stale' : 'loading');
            if (telemetryInFlight || typeof window.fetch !== 'function') return;
            telemetryInFlight = true;

            var url = restBase + '/pulse/telemetry';
            if (targetStudentId > 0 && currentUserId > 0 && targetStudentId !== currentUserId) {
                url += (url.indexOf('?') === -1 ? '?' : '&') + 'target_student_id=' + encodeURIComponent(String(targetStudentId));
            }
            var headers = { 'Accept': 'application/json' };
            var nonce = getRestNonce();
            if (nonce) headers['X-WP-Nonce'] = nonce;

            window.fetch(url, { method: 'GET', credentials: 'same-origin', headers: headers })
                .then(function(res) {
                    return res.json().then(function(body) { return { ok: res.ok, body: body }; });
                })
                .then(function(r) {
                    telemetryInFlight = false;
                    if (r.ok && r.body && r.body.status !== 'error') {
                        var norm = normalizeTelemetry(r.body);
                        writeTelemetryCache(norm);
                        renderTelemetry(norm, 'ready');
                    } else {
                        renderTelemetry(seed, seed ? 'stale' : 'error');
                    }
                })
                .catch(function() {
                    telemetryInFlight = false;
                    renderTelemetry(seed, seed ? 'stale' : 'error');
                });
        }

        // ------------------------------------------------------------------
        // Slash-command actions
        // ------------------------------------------------------------------
        function runVibeCommand(mode) {
            if (!VIBE_LABELS[mode]) return;
            if (isReadOnly) {
                showToast('Read-only observer view — only the student can change their vibe mode.', 'warn');
                return;
            }
            if (typeof window.fetch !== 'function') {
                showToast('Vibe mode could not be saved in this browser.', 'error');
                return;
            }
            showToast('Saving ' + VIBE_LABELS[mode] + '…', 'info');
            var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
            var nonce = getRestNonce();
            if (nonce) headers['X-WP-Nonce'] = nonce;

            window.fetch(restBase + '/pulse/vibe-mode', {
                method: 'POST',
                credentials: 'same-origin',
                headers: headers,
                body: JSON.stringify({ vibe_mode: mode })
            })
                .then(function(res) {
                    return res.json().then(function(body) { return { ok: res.ok, status: res.status, body: body }; });
                })
                .then(function(r) {
                    if (r.ok && r.body && r.body.status !== 'error') {
                        var saved = String((r.body && r.body.vibe_mode) || mode).toLowerCase();
                        var cached = readTelemetryCache();
                        var base = cached ? cached.data : (seedTelemetryFromShell() || normalizeTelemetry({}));
                        base.vibe_mode = VIBE_LABELS[saved] ? saved : mode;
                        writeTelemetryCache(base);
                        renderTelemetry(base, 'ready');
                        showToast('✓ ' + (VIBE_LABELS[base.vibe_mode] || 'Vibe mode') + ' activated for today', 'success');
                        input.value = '';
                        filterItems('');
                        try {
                            window.dispatchEvent(new CustomEvent('cnm:vibe-mode-changed', { detail: { vibe_mode: base.vibe_mode, source: 'command-palette' } }));
                        } catch (err) { /* CustomEvent unsupported */ }
                    } else if (r.status === 403) {
                        showToast('Read-only access — vibe mode can only be changed by the student.', 'warn');
                    } else {
                        var msg = (r.body && r.body.message) ? String(r.body.message) : 'Vibe mode could not be saved. Please retry.';
                        showToast(msg, 'error');
                    }
                })
                .catch(function() {
                    showToast('Network issue — vibe mode was not changed. Please retry.', 'error');
                });
        }

        // ------------------------------------------------------------------
        // Embedded 60s 4-4-4-4 Tactical Calmness Pacer
        // ------------------------------------------------------------------
        var RING_CIRCUMFERENCE = 2 * Math.PI * 54;

        function paintBreatheFrame() {
            var elapsedMs = Date.now() - breatheStartedAt;
            var elapsed = Math.min(BREATHE_TOTAL_SECONDS, elapsedMs / 1000);
            var remaining = Math.max(0, Math.ceil(BREATHE_TOTAL_SECONDS - elapsed));

            if (elapsed >= BREATHE_TOTAL_SECONDS) {
                stopBreatheTimer();
                if (breathePhaseEl) breathePhaseEl.textContent = 'Calm locked in ✓';
                if (breatheCountEl) breatheCountEl.textContent = '';
                if (breatheHintEl) breatheHintEl.textContent = 'Nervous system reset complete. Carry this steadiness into your next block.';
                if (breatheRemainingEl) breatheRemainingEl.textContent = '0s left';
                if (breatheRing) breatheRing.style.strokeDashoffset = '0';
                if (breatheView) breatheView.setAttribute('data-phase', 'done');
                if (breatheRestartBtn) breatheRestartBtn.textContent = '↻ Run another 60s';
                return;
            }

            var cycleSec = PHASE_SECONDS * BREATHE_PHASES.length;
            var inCycle = elapsed % cycleSec;
            var phaseIdx = Math.min(BREATHE_PHASES.length - 1, Math.floor(inCycle / PHASE_SECONDS));
            var phaseElapsed = inCycle - (phaseIdx * PHASE_SECONDS);
            var phaseFrac = Math.max(0, Math.min(1, phaseElapsed / PHASE_SECONDS));
            var phase = BREATHE_PHASES[phaseIdx];
            var countdown = Math.max(1, Math.ceil(PHASE_SECONDS - phaseElapsed));

            var fill;
            if (phase.key === 'inhale') fill = phaseFrac;
            else if (phase.key === 'hold_full') fill = 1;
            else if (phase.key === 'exhale') fill = 1 - phaseFrac;
            else fill = 0;

            if (breatheRing) {
                breatheRing.style.strokeDasharray = String(RING_CIRCUMFERENCE);
                breatheRing.style.strokeDashoffset = String(RING_CIRCUMFERENCE * (1 - fill));
            }
            if (breatheCore) {
                breatheCore.setAttribute('r', String(18 + Math.round(fill * 16)));
            }
            if (breatheView && breatheView.getAttribute('data-phase') !== phase.key) {
                breatheView.setAttribute('data-phase', phase.key);
            }
            if (breathePhaseEl && breathePhaseEl.textContent !== phase.label) breathePhaseEl.textContent = phase.label;
            if (breatheCountEl) breatheCountEl.textContent = String(countdown);
            if (breatheHintEl && breatheHintEl.textContent !== phase.hint) breatheHintEl.textContent = phase.hint;
            if (breatheRemainingEl) breatheRemainingEl.textContent = remaining + 's left';
        }

        function stopBreatheTimer() {
            if (breatheTimer) {
                clearInterval(breatheTimer);
                breatheTimer = null;
            }
        }

        function startBreathePacer() {
            stopBreatheTimer();
            breatheStartedAt = Date.now();
            if (breatheRestartBtn) breatheRestartBtn.textContent = '↻ Restart';
            paintBreatheFrame();
            breatheTimer = setInterval(paintBreatheFrame, 200);
        }

        function openBreatheView() {
            if (!paletteBox || !breatheView) return;
            closeKeysView(false);
            paletteBox.classList.add('is-breathe-mode');
            breatheView.hidden = false;
            setSelectedItem(null);
            startBreathePacer();
            setTimeout(function() {
                if (breatheBackBtn) breatheBackBtn.focus();
            }, 30);
        }

        function closeBreatheView(returnFocus) {
            stopBreatheTimer();
            if (!paletteBox || !breatheView) return;
            paletteBox.classList.remove('is-breathe-mode');
            breatheView.hidden = true;
            breatheView.removeAttribute('data-phase');
            if (returnFocus) {
                input.value = '';
                filterItems('');
                setTimeout(function() { input.focus(); }, 20);
            }
        }

        function openKeysView() {
            if (!paletteBox || !keysView) return;
            closeBreatheView(false);
            paletteBox.classList.add('is-keys-mode');
            keysView.hidden = false;
            if (openKeysBtn) {
                openKeysBtn.classList.add('is-active');
                openKeysBtn.setAttribute('aria-expanded', 'true');
            }
            setSelectedItem(null);
            setTimeout(function() {
                if (keysBackBtn) keysBackBtn.focus();
            }, 30);
        }

        function closeKeysView(returnFocus) {
            if (!paletteBox || !keysView) return;
            paletteBox.classList.remove('is-keys-mode');
            keysView.hidden = true;
            if (openKeysBtn) {
                openKeysBtn.classList.remove('is-active');
                openKeysBtn.setAttribute('aria-expanded', 'false');
            }
            if (returnFocus) {
                input.value = '';
                filterItems('');
                setTimeout(function() { input.focus(); }, 20);
            }
        }

        function executeCommandItem(item) {
            var cmd = item.getAttribute('data-command');
            if (cmd === 'vibe') {
                runVibeCommand(String(item.getAttribute('data-arg') || ''));
                return true;
            }
            if (cmd === 'breathe') {
                openBreatheView();
                return true;
            }
            if (cmd === 'keys') {
                openKeysView();
                return true;
            }
            return false;
        }

        // ------------------------------------------------------------------
        // Open / Close
        // ------------------------------------------------------------------
        function openPalette() {
            lastFocusedBeforeOpen = document.activeElement;
            isOpen = true;
            modal.style.display = 'flex';
            modal.classList.add('is-active');
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            input.setAttribute('aria-expanded', 'true');
            closeBreatheView(false);
            closeKeysView(false);
            input.value = '';
            filterItems('');
            renderRecentTrail();
            loadTelemetry(false);
            if (typeof releaseFocusTrap === 'function') {
                releaseFocusTrap();
                releaseFocusTrap = null;
            }
            if (window.CNMUI && typeof window.CNMUI.trapFocus === 'function') {
                releaseFocusTrap = window.CNMUI.trapFocus(modal, closePalette);
            }
            setTimeout(function() {
                input.focus();
                input.select();
            }, 30);
            document.body.style.overflow = 'hidden';
        }

        function closePalette() {
            isOpen = false;
            closeBreatheView(false);
            closeKeysView(false);
            if (typeof releaseFocusTrap === 'function') {
                releaseFocusTrap();
                releaseFocusTrap = null;
            }
            modal.style.display = 'none';
            modal.classList.remove('is-active');
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            input.setAttribute('aria-expanded', 'false');
            document.body.style.overflow = '';
            if (lastFocusedBeforeOpen && typeof lastFocusedBeforeOpen.focus === 'function' && document.contains(lastFocusedBeforeOpen)) {
                try { lastFocusedBeforeOpen.focus(); } catch (err) { /* ignore */ }
            }
            lastFocusedBeforeOpen = null;
        }

        function togglePalette() {
            if (isOpen) {
                closePalette();
            } else {
                openPalette();
            }
        }

        // ------------------------------------------------------------------
        // Filtering (slash-aware)
        // ------------------------------------------------------------------
        function filterItems(query) {
            var raw = String(query || '');
            var q = raw.trim().toLowerCase();
            var isSlash = q.charAt(0) === '/';
            var terms = (!isSlash && q.length > 0) ? q.split(/\s+/) : [];
            var groups = modal.querySelectorAll('.cnm-palette-body .cnm-palette-group');
            var totalVisible = 0;

            for (var g = 0; g < groups.length; g++) {
                var group = groups[g];
                var isCommandGroup = group.getAttribute('data-group') === 'commands';
                var items = group.querySelectorAll('.cnm-palette-item');
                var groupVisible = 0;

                for (var i = 0; i < items.length; i++) {
                    var item = items[i];
                    var matches;

                    if (isSlash) {
                        var slash = String(item.getAttribute('data-slash') || '').toLowerCase();
                        var slashAliases = String(item.getAttribute('data-slash-aliases') || '').toLowerCase();
                        if (!isCommandGroup || !slash) {
                            matches = false;
                        } else if (q === '/') {
                            matches = true;
                        } else {
                            var needle = q.replace(/\s+/g, ' ');
                            matches = slash.indexOf(needle) === 0
                                || needle.indexOf(slash) === 0
                                || slashAliases.split('|').some(function(alias) { return alias && alias.indexOf(needle) === 0; });
                        }
                    } else if (isCommandGroup && terms.length === 0) {
                        // Commands surface only when typing "/" or matching keywords.
                        matches = false;
                    } else {
                        var rawTitle = item.getAttribute('data-title') || '';
                        var title = rawTitle.toLowerCase();
                        var hiTitle = (window.CNM_I18N && typeof window.CNM_I18N.t === 'function')
                            ? String(window.CNM_I18N.t(rawTitle) || '').toLowerCase()
                            : '';
                        var keywords = (item.getAttribute('data-keywords') || '').toLowerCase();
                        var text = (item.textContent || '').toLowerCase();
                        var searchCorpus = title + ' ' + hiTitle + ' ' + keywords + ' ' + text;
                        matches = true;
                        for (var t = 0; t < terms.length; t++) {
                            if (searchCorpus.indexOf(terms[t]) === -1) {
                                matches = false;
                                break;
                            }
                        }
                    }

                    if (matches) {
                        item.style.display = '';
                        groupVisible++;
                        totalVisible++;
                    } else {
                        item.style.display = 'none';
                    }
                }

                group.style.display = groupVisible > 0 ? '' : 'none';
            }

            if (quickTilesWrap) {
                quickTilesWrap.style.display = (q.length === 0) ? '' : 'none';
            }

            if (recentWrap) {
                if (q.length === 0) {
                    renderRecentTrail();
                } else {
                    recentWrap.style.display = 'none';
                }
            }

            if (emptyState) {
                if (totalVisible === 0) {
                    emptyState.style.display = 'block';
                    if (emptyQuery) {
                        emptyQuery.textContent = raw.trim();
                    }
                } else {
                    emptyState.style.display = 'none';
                }
            }

            // Update selection to first visible item
            var visible = getVisibleItems();
            setSelectedItem(visible.length > 0 ? visible[0] : null);
        }

        // ------------------------------------------------------------------
        // 1. Global Keyboard Listeners: Ctrl+K / Cmd+K, Escape, Arrows, Enter
        // ------------------------------------------------------------------
        window.addEventListener('keydown', function(e) {
            if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
                e.preventDefault();
                togglePalette();
                return;
            }

            if (!isOpen) {
                return;
            }

            if (e.key === 'Escape') {
                e.preventDefault();
                closePalette();
                return;
            }

            if (isBreatheActive() || isKeysActive()) {
                return;
            }

            var visibleItems = getVisibleItems();
            if (visibleItems.length === 0) {
                return;
            }

            var currentIndex = -1;
            for (var i = 0; i < visibleItems.length; i++) {
                if (visibleItems[i].classList.contains('is-selected')) {
                    currentIndex = i;
                    break;
                }
            }

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                var nextIndex = (currentIndex + 1) % visibleItems.length;
                setSelectedItem(visibleItems[nextIndex]);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                var prevIndex = (currentIndex - 1 + visibleItems.length) % visibleItems.length;
                setSelectedItem(visibleItems[prevIndex]);
            } else if (e.key === 'Enter') {
                var activeTag = document.activeElement ? document.activeElement.tagName.toLowerCase() : '';
                if (document.activeElement !== input && (activeTag === 'button' || activeTag === 'a')) {
                    return; // let focused buttons/links (e.g. recent chips) handle Enter natively
                }
                e.preventDefault();
                var current = currentIndex >= 0 ? visibleItems[currentIndex] : visibleItems[0];
                if (current) {
                    if (executeCommandItem(current)) {
                        return;
                    }
                    var href = current.getAttribute('href');
                    if (href) {
                        closePalette();
                        window.location.href = href;
                    } else {
                        current.click();
                    }
                }
            }
        });

        // 2. Input filtering
        input.addEventListener('input', function(e) {
            if (isBreatheActive()) closeBreatheView(false);
            if (isKeysActive()) closeKeysView(false);
            filterItems(e.target.value);
        });

        // 3. Mouse click on backdrop to close
        if (backdrop) {
            backdrop.addEventListener('click', closePalette);
        }

        // 4. Hover highlight sync + command clicks
        if (results) {
            results.addEventListener('mousemove', function(e) {
                var targetItem = e.target.closest('.cnm-palette-item');
                if (targetItem && !targetItem.classList.contains('is-selected')) {
                    setSelectedItem(targetItem);
                }
            });
            results.addEventListener('click', function(e) {
                var cmdItem = e.target.closest('.cnm-palette-item[data-command]');
                if (cmdItem) {
                    e.preventDefault();
                    executeCommandItem(cmdItem);
                }
            });
        }

        // 5. Breathe, Keys & Quick-Tile controls
        if (breatheBackBtn) {
            breatheBackBtn.addEventListener('click', function() { closeBreatheView(true); });
        }
        if (breatheRestartBtn) {
            breatheRestartBtn.addEventListener('click', startBreathePacer);
        }
        if (keysBackBtn) {
            keysBackBtn.addEventListener('click', function() { closeKeysView(true); });
        }
        if (openKeysBtn) {
            openKeysBtn.addEventListener('click', function(e) {
                e.preventDefault();
                if (isKeysActive()) {
                    closeKeysView(true);
                } else {
                    openKeysView();
                }
            });
        }
        if (quickTilesWrap) {
            quickTilesWrap.addEventListener('click', function(e) {
                var actBtn = e.target.closest('[data-quick-action]');
                if (actBtn) {
                    e.preventDefault();
                    var qa = actBtn.getAttribute('data-quick-action');
                    if (qa === 'breathe') {
                        openBreatheView();
                    } else if (qa === 'vibe-mvd') {
                        if (!isReadOnly) {
                            runVibeCommand('mvd');
                        }
                    }
                    return;
                }
                var linkTile = e.target.closest('a.cnm-palette-quick-tile');
                if (linkTile) {
                    closePalette();
                }
            });
        }

        // 6. External trigger clicks (e.g. search buttons in header)
        document.addEventListener('click', function(e) {
            var trigger = e.target.closest('[data-action="open-command-palette"], .cnm-header-search-btn, #cnmCommandPaletteTrigger, #cnmOpenCommandPalette');
            if (trigger) {
                e.preventDefault();
                openPalette();
            }
        });

        // Pause pacer when tab hidden to avoid drift; resume restarts cleanly on return.
        document.addEventListener('visibilitychange', function() {
            if (document.hidden && breatheTimer) {
                stopBreatheTimer();
                if (breatheHintEl) breatheHintEl.textContent = 'Paused while you were away — press Restart to continue.';
            }
        });

        // Record this page in the Recent Trail on every load.
        recordCurrentPage();

        // Expose API for external components
        window.cnmCommandPalette = {
            open: openPalette,
            close: closePalette,
            toggle: togglePalette,
            breathe: function() {
                if (!isOpen) openPalette();
                openBreatheView();
            },
            keys: function() {
                if (!isOpen) openPalette();
                openKeysView();
            },
            refreshTelemetry: function() { loadTelemetry(true); }
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCommandPalette);
    } else {
        initCommandPalette();
    }
})();
