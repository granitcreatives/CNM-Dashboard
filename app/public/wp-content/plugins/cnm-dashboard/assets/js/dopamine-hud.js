/**
 * CNM Student OS — Tactile Dopamine Feedback & Live Pulse Hydration Engine
 *
 * Powers:
 * 1. Interactive Dream Rank & College Customizer (POST /pulse/dream-target)
 * 2. 1-Tap Daily Energy / Vibe Mode Switcher (POST /pulse/vibe-mode) + Queue Adaptation
 * 3. Live Telemetry Hydration (GET /pulse/telemetry) for Unlock Vault & Error DNA
 * 4. 84-Day & 28-Day Neon Consistency Heatmap Interactive Readouts
 * 5. WebAudio Harmonic Chime Synthesizer + Floating +XP Pill & Confetti Burst
 */
(function () {
    'use strict';

    var SOUND_STORAGE_KEY = 'cnm_dopamine_sound_fx';
    var VIBE_STORAGE_KEY = 'cnm_daily_vibe_mode_cache';
    var TARGET_STORAGE_KEY = 'cnm_dream_target_cache';

    function getConfig() {
        var cfg = window.CNM_PULSE_CONFIG || {};
        return {
            restBase: cfg.restBase || '/wp-json/cnm-dashboard/v1',
            nonce: cfg.nonce || (window.wpApiSettings && window.wpApiSettings.nonce) || '',
            isReadOnly: Boolean(cfg.isReadOnly),
            targetStudentId: parseInt(cfg.targetStudentId, 10) || 0,
            currentUserId: parseInt(cfg.currentUserId, 10) || 0
        };
    }

    function normalizeExamTarget(rawExam, rawYear, rawLabel) {
        var str = String(rawExam || 'JEE ADVANCED').toUpperCase().trim();
        var year = parseInt(rawYear, 10) || 2027;
        var m = str.match(/^(.*?)\s*(20\d{2})$/);
        if (m) {
            str = m[1].trim();
            if (!rawYear) {
                year = parseInt(m[2], 10) || 2027;
            }
        }
        if (str === 'JEE') str = 'JEE ADVANCED';
        if (str === 'NEET') str = 'NEET UG';
        var validExams = ['JEE ADVANCED', 'JEE MAIN', 'NEET UG'];
        if (validExams.indexOf(str) === -1) {
            str = str.indexOf('NEET') !== -1 ? 'NEET UG' : (str.indexOf('MAIN') !== -1 ? 'JEE MAIN' : 'JEE ADVANCED');
        }
        var label = rawLabel ? String(rawLabel).toUpperCase().trim() : (str + ' ' + year);
        return {
            examType: str,
            targetYear: year,
            examLabel: label
        };
    }

    function isSoundEnabled() {
        try {
            return window.localStorage.getItem(SOUND_STORAGE_KEY) === 'on';
        } catch (e) {
            return false;
        }
    }

    function setSoundEnabled(enabled) {
        try {
            window.localStorage.setItem(SOUND_STORAGE_KEY, enabled ? 'on' : 'off');
        } catch (e) {}
        updateSoundToggleUi(enabled);
    }

    function updateSoundToggleUi(enabled) {
        var btn = document.getElementById('cnmSoundFxToggle');
        if (btn) {
            btn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            btn.classList.toggle('is-active', Boolean(enabled));
            var label = btn.querySelector('.cnm-sound-fx-label');
            if (label) {
                label.textContent = enabled ? 'Sound FX: On' : 'Sound FX: Off';
            } else {
                btn.textContent = enabled ? '🔔 Sound FX: On' : '🔕 Sound FX: Off';
            }
        }
        var settingsSoundBtn = document.getElementById('cnmSettingsSoundFxToggle');
        if (settingsSoundBtn) {
            settingsSoundBtn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
            settingsSoundBtn.classList.toggle('is-active', Boolean(enabled));
            settingsSoundBtn.textContent = enabled ? '🔊 Sound FX: ON' : '🔕 Sound FX: OFF';
        }
    }

    /**
     * Synthesize a warm harmonic arpeggio chime using WebAudio API (zero external audio files).
     */
    function playHarmonicChime(kind) {
        if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.sound_chimes === false) {
            return;
        }
        if (!isSoundEnabled()) return;
        var AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) return;

        try {
            var ctx = new AudioCtx();
            var now = ctx.currentTime;
            var notes = kind === 'levelup'
                ? [523.25, 659.25, 783.99, 1046.50]
                : [587.33, 880.00, 1174.66];

            notes.forEach(function (freq, idx) {
                var osc = ctx.createOscillator();
                var gain = ctx.createGain();
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(freq, now + idx * 0.055);

                gain.gain.setValueAtTime(0.0001, now + idx * 0.055);
                gain.gain.exponentialRampToValueAtTime(0.08, now + idx * 0.055 + 0.02);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.055 + 0.36);

                osc.connect(gain);
                gain.connect(ctx.destination);

                osc.start(now + idx * 0.055);
                osc.stop(now + idx * 0.055 + 0.38);
            });

            setTimeout(function () {
                if (ctx && typeof ctx.close === 'function') {
                    ctx.close().catch(function () {});
                }
            }, 650);
        } catch (err) {
            // Ignore WebAudio autoplay restrictions silently
        }
    }

    /**
     * Spawn a lightweight floating +XP pill and gold-emerald confetti burst near target element.
     */
    function triggerDopamineBurst(anchorEl, xpText) {
        var rect = anchorEl && typeof anchorEl.getBoundingClientRect === 'function'
            ? anchorEl.getBoundingClientRect()
            : { left: window.innerWidth / 2, top: window.innerHeight / 2, width: 40, height: 20 };

        var originX = Math.max(40, Math.min(window.innerWidth - 60, rect.left + rect.width / 2));
        var originY = Math.max(40, Math.min(window.innerHeight - 60, rect.top + rect.height / 2));

        var container = document.createElement('div');
        container.className = 'cnm-dopamine-burst-layer';
        container.setAttribute('aria-hidden', 'true');
        document.body.appendChild(container);

        var pill = document.createElement('div');
        pill.className = 'cnm-floating-xp-pill';
        pill.textContent = xpText || '✓ Saved';
        pill.style.left = originX + 'px';
        pill.style.top = originY + 'px';
        container.appendChild(pill);

        var colors = ['#F2B84B', '#4ADE80', '#38BDF8', '#A855F7', '#FFCA66'];
        var particleCount = 22;
        for (var i = 0; i < particleCount; i++) {
            var p = document.createElement('span');
            p.className = 'cnm-confetti-particle';
            var angle = (Math.PI * 2 * i) / particleCount + (Math.random() * 0.35 - 0.175);
            var dist = 36 + Math.random() * 58;
            var dx = Math.cos(angle) * dist;
            var dy = Math.sin(angle) * dist - 18;
            p.style.left = originX + 'px';
            p.style.top = originY + 'px';
            p.style.backgroundColor = colors[i % colors.length];
            p.style.setProperty('--cnm-dx', dx.toFixed(1) + 'px');
            p.style.setProperty('--cnm-dy', dy.toFixed(1) + 'px');
            p.style.setProperty('--cnm-rot', Math.round(Math.random() * 260 - 130) + 'deg');
            container.appendChild(p);
        }

        setTimeout(function () {
            if (container && container.parentNode) {
                container.parentNode.removeChild(container);
            }
        }, 950);
    }

    function showToast(msg) {
        var toastEl = document.getElementById('toast');
        if (!toastEl) return;
        toastEl.textContent = msg;
        toastEl.classList.add('show');
        clearTimeout(toastEl._cnmTimer);
        toastEl._cnmTimer = setTimeout(function () {
            toastEl.classList.remove('show');
        }, 2800);
    }

    /**
     * Apply Daily Energy / Vibe Mode ('beast' | 'flow' | 'mvd') to #page-today and Today's Queue.
     */
    function applyVibeModeToDom(mode, options) {
        var opts = options || {};
        var validModes = ['beast', 'flow', 'mvd'];
        var cleanMode = validModes.indexOf(mode) !== -1 ? mode : 'flow';

        var pageToday = document.getElementById('page-today');
        if (pageToday) {
            pageToday.setAttribute('data-active-vibe', cleanMode);
        }

        var pills = document.querySelectorAll('[data-vibe-mode]');
        pills.forEach(function (btn) {
            var isMatch = btn.getAttribute('data-vibe-mode') === cleanMode;
            btn.classList.toggle('is-active', isMatch);
            btn.setAttribute('aria-checked', isMatch ? 'true' : 'false');
        });

        var mvdBanner = document.getElementById('cnmVibeMvdBanner');
        var beastBonus = document.getElementById('cnmVibeBeastBonusCard');
        var vibeStatusBadge = document.getElementById('cnmActiveVibeBadge');

        if (mvdBanner) {
            mvdBanner.hidden = cleanMode !== 'mvd';
            mvdBanner.style.display = cleanMode === 'mvd' ? 'flex' : 'none';
            if (cleanMode === 'mvd') {
                var taskListForMvd = document.getElementById('todayTaskList');
                var allTasks = taskListForMvd ? taskListForMvd.querySelectorAll('.cnm-rh-task-item') : [];
                var doneTasks = taskListForMvd ? taskListForMvd.querySelectorAll('.cnm-rh-task-item .check.done') : [];
                var mvdStrong = mvdBanner.querySelector('strong');
                var mvdSpan = mvdBanner.querySelector('.cnm-vibe-mvd-copy span');
                if (mvdStrong && mvdSpan) {
                    if (allTasks.length === 1 && doneTasks.length === 1) {
                        mvdStrong.textContent = 'Priority task complete for today.';
                        mvdSpan.textContent = 'You can stop here or add another short block later.';
                    } else if (allTasks.length <= 1) {
                        mvdStrong.textContent = 'Light Day plan: complete this 1 priority task (15–25 min).';
                        mvdSpan.textContent = 'Finish this single task to keep your daily study habit going.';
                    } else {
                        mvdStrong.textContent = 'Light Day plan: focus on your top priority task (15–25 min).';
                        mvdSpan.textContent = 'Other tasks are dimmed below so you can finish one task cleanly.';
                    }
                }
            }
        }
        if (beastBonus) {
            beastBonus.hidden = cleanMode !== 'beast';
            beastBonus.style.display = cleanMode === 'beast' ? 'flex' : 'none';
        }
        if (vibeStatusBadge) {
            var labels = {
                beast: 'High Focus',
                flow: 'Balanced',
                mvd: 'Light Day'
            };
            vibeStatusBadge.textContent = labels[cleanMode] || labels.flow;
        }

        // Adapt Today's Strategic Queue tasks
        var taskList = document.getElementById('todayTaskList');
        if (taskList) {
            var tasks = Array.prototype.slice.call(taskList.querySelectorAll('.cnm-rh-task-item'));
            var anchorAssigned = false;

            tasks.forEach(function (row, idx) {
                row.classList.remove('is-mvd-anchor', 'is-mvd-dimmed', 'is-beast-boosted');
                var oldBadge = row.querySelector('.cnm-mvd-anchor-pill');
                if (oldBadge && oldBadge.parentNode) {
                    oldBadge.parentNode.removeChild(oldBadge);
                }

                var checkBtn = row.querySelector('.check');
                var isDone = checkBtn && checkBtn.classList.contains('done');

                if (cleanMode === 'mvd') {
                    if (!anchorAssigned && (!isDone || idx === 0)) {
                        anchorAssigned = true;
                        row.classList.add('is-mvd-anchor');
                        var detail = row.querySelector('.detail');
                        if (detail) {
                            var badge = document.createElement('span');
                            badge.className = 'cnm-mvd-anchor-pill';
                            badge.textContent = 'Priority Task (15–25m)';
                            detail.insertBefore(badge, detail.firstChild);
                        }
                    } else {
                        row.classList.add('is-mvd-dimmed');
                    }
                } else if (cleanMode === 'beast') {
                    row.classList.add('is-beast-boosted');
                }
            });
        }

        try {
            window.localStorage.setItem(VIBE_STORAGE_KEY, cleanMode);
        } catch (e) {}

        if (opts.persist) {
            persistVibeMode(cleanMode, opts.triggerEl);
        }
    }

    function persistVibeMode(mode, triggerEl) {
        var cfg = getConfig();
        if (cfg.isReadOnly) {
            showToast('Read-only observer view.');
            return;
        }

        playHarmonicChime('chime');
        if (triggerEl) {
            var xpLabels = {
                beast: 'High Focus selected',
                flow: 'Balanced pace selected',
                mvd: 'Light Day selected'
            };
            triggerDopamineBurst(triggerEl, xpLabels[mode] || 'Pace updated');
        }

        fetch(cfg.restBase.replace(/\/$/, '') + '/pulse/vibe-mode', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': cfg.nonce
            },
            body: JSON.stringify({ vibe_mode: mode })
        })
            .then(function (res) { return res.json().catch(function () { return {}; }); })
            .then(function (data) {
                if (data && data.vibe_mode) {
                    showToast('Daily vibe synced: ' + mode.toUpperCase());
                } else {
                    showToast('Vibe mode set to ' + mode.toUpperCase());
                }
            })
            .catch(function () {
                showToast('Vibe mode saved locally (' + mode.toUpperCase() + ')');
            });
    }

    /**
     * Update Dream Rank & College HUD elements in real time.
     */
    function applyDreamTargetToDom(target) {
        if (!target || typeof target !== 'object') return;
        var norm = normalizeExamTarget(target.exam_type, target.target_year, target.exam_label);
        var dreamCollege = String(target.dream_college || 'IIT BOMBAY (CSE)').toUpperCase();
        var targetAir = parseInt(target.target_air, 10);
        if (isNaN(targetAir) || targetAir < 1) targetAir = 500;
        var isNeet = norm.examType.indexOf('NEET') !== -1;

        var examEl = document.getElementById('cnmHudTargetExam');
        var collegeEl = document.getElementById('cnmHudDreamCollege');
        var airEl = document.getElementById('cnmHudProjectedAir');
        var targetBadgeEl = document.getElementById('cnmHudTargetAirBadge');
        var pageToday = document.getElementById('page-today');
        var isCalibrating = (airEl && airEl.getAttribute('data-calibrating') === '1')
            || (pageToday && pageToday.getAttribute('data-calibrating') === '1');

        if (examEl) examEl.textContent = norm.examLabel;
        if (collegeEl) collegeEl.textContent = dreamCollege;
        if (airEl && !isCalibrating) {
            if (target.projected_air_label) {
                airEl.textContent = String(target.projected_air_label);
            } else if (targetAir > 0) {
                var low = Math.max(1, Math.round(targetAir * 0.7));
                var high = Math.max(low + 50, Math.round(targetAir * 1.25));
                airEl.textContent = low + ' - ' + high;
            }
        }
        if (targetBadgeEl) {
            targetBadgeEl.textContent = 'Goal: AIR ≤ ' + targetAir;
        }

        // Keep header exam tag and Study Rhythm 3rd subject label in NEET/JEE parity
        var headerExamTags = document.querySelectorAll('.cnm-header-target-tag');
        headerExamTags.forEach(function (tagEl) {
            tagEl.textContent = norm.examLabel;
        });
        var thirdSubjEl = document.getElementById('cnmStudyRhythmThirdSubject');
        if (thirdSubjEl) {
            thirdSubjEl.textContent = isNeet ? 'Biology' : 'Mathematics';
        }
        var sidebarMetaEl = document.getElementById('cnmSidebarProfileMeta');
        if (sidebarMetaEl) {
            var cls = (sidebarMetaEl.getAttribute('data-academic-class') || '').trim();
            sidebarMetaEl.textContent = cls ? (norm.examLabel + ' · ' + cls) : norm.examLabel;
        }

        var examInput = document.getElementById('cnmTargetExamInput');
        var yearInput = document.getElementById('cnmTargetYearInput');
        var collegeInput = document.getElementById('cnmDreamCollegeInput');
        var airInput = document.getElementById('cnmTargetAirInput');
        if (examInput) examInput.value = norm.examType;
        if (yearInput) yearInput.value = String(norm.targetYear);
        if (collegeInput) collegeInput.value = dreamCollege;
        if (airInput) airInput.value = String(targetAir);
    }

    function initDreamTargetCustomizer() {
        var openBtn = document.getElementById('cnmCustomizeTargetBtn');
        var modal = document.getElementById('cnmDreamTargetModal');
        var closeBtn = document.getElementById('cnmCloseDreamTargetModal');
        var cancelBtn = document.getElementById('cnmCancelDreamTargetBtn');
        var form = document.getElementById('cnmDreamTargetForm');
        var examInput = document.getElementById('cnmTargetExamInput');
        var yearInput = document.getElementById('cnmTargetYearInput');
        var collegeInput = document.getElementById('cnmDreamCollegeInput');
        var airInput = document.getElementById('cnmTargetAirInput');
        var lastFocusedOpener = null;

        if (!openBtn || !modal) return;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');

        function getModalFocusables() {
            var box = modal.querySelector('.cnm-target-customizer-box') || modal;
            return Array.prototype.slice.call(
                box.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')
            ).filter(function (el) { return el.offsetParent !== null; });
        }

        function openModal(triggerEl) {
            if (getConfig().isReadOnly) {
                showToast('Read-only observer view.');
                return;
            }
            lastFocusedOpener = triggerEl || document.activeElement || openBtn;
            if (modal.parentElement !== document.body) {
                document.body.appendChild(modal);
            }
            modal.hidden = false;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            if (collegeInput) {
                collegeInput.focus();
            } else {
                var focusables = getModalFocusables();
                if (focusables.length) focusables[0].focus();
            }
        }

        function closeModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            modal.hidden = true;
            document.body.style.overflow = '';
            var restoreTarget = (lastFocusedOpener && lastFocusedOpener.offsetParent !== null) ? lastFocusedOpener : openBtn;
            if (restoreTarget && restoreTarget.offsetParent !== null) {
                restoreTarget.focus();
            }
        }

        openBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (getConfig().isReadOnly) {
                showToast('Read-only observer view.');
                return;
            }
            if (modal.classList.contains('is-open')) {
                closeModal();
            } else {
                openModal(openBtn);
            }
        });

        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeModal();
        });

        document.addEventListener('keydown', function (e) {
            if (!modal.classList.contains('is-open')) return;
            if (e.key === 'Escape') {
                e.preventDefault();
                closeModal();
                return;
            }
            if (e.key === 'Tab') {
                var focusables = getModalFocusables();
                if (!focusables.length) return;
                var first = focusables[0];
                var last = focusables[focusables.length - 1];
                if (e.shiftKey && document.activeElement === first) {
                    e.preventDefault();
                    last.focus();
                } else if (!e.shiftKey && document.activeElement === last) {
                    e.preventDefault();
                    first.focus();
                }
            }
        });

        var presets = modal.querySelectorAll('[data-dream-preset]');
        presets.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var college = chip.getAttribute('data-dream-college') || '';
                var air = chip.getAttribute('data-dream-air') || '500';
                var rawExam = chip.getAttribute('data-dream-exam') || 'JEE ADVANCED';
                var rawYear = chip.getAttribute('data-dream-year') || '2027';
                var norm = normalizeExamTarget(rawExam, rawYear);
                if (collegeInput) collegeInput.value = college;
                if (airInput) airInput.value = air;
                if (examInput) examInput.value = norm.examType;
                if (yearInput) yearInput.value = String(norm.targetYear);
                presets.forEach(function (c) { c.classList.remove('is-selected'); });
                chip.classList.add('is-selected');
            });
        });

        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var cfg = getConfig();
                if (cfg.isReadOnly) {
                    showToast('Read-only observer view.');
                    return;
                }

                var norm = normalizeExamTarget(
                    examInput ? examInput.value : 'JEE ADVANCED',
                    yearInput ? yearInput.value : 2027
                );
                var payload = {
                    exam_type: norm.examType,
                    target_year: norm.targetYear,
                    dream_college: collegeInput ? collegeInput.value.trim().slice(0, 80) : 'IIT BOMBAY (CSE)',
                    target_air: airInput ? Math.max(1, Math.min(50000, parseInt(airInput.value, 10) || 500)) : 500
                };

                if (!payload.dream_college) {
                    payload.dream_college = 'IIT BOMBAY (CSE)';
                }

                applyDreamTargetToDom(payload);
                try {
                    window.localStorage.setItem(TARGET_STORAGE_KEY, JSON.stringify(payload));
                } catch (err) {}

                var saveBtn = document.getElementById('cnmSaveDreamTargetBtn') || openBtn;
                playHarmonicChime('levelup');
                triggerDopamineBurst(saveBtn, '🎯 Dream Target saved');
                closeModal();

                fetch(cfg.restBase.replace(/\/$/, '') + '/pulse/dream-target', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': cfg.nonce
                    },
                    body: JSON.stringify(payload)
                })
                    .then(function (res) { return res.json().catch(function () { return {}; }); })
                    .then(function (data) {
                        if (data && data.dream_target) {
                            applyDreamTargetToDom(data.dream_target);
                        }
                        showToast('Dream target updated: ' + payload.dream_college + ' (AIR ≤ ' + payload.target_air + ')');
                    })
                    .catch(function () {
                        showToast('Dream target saved: ' + payload.dream_college);
                    });
            });
        }
    }

    /**
     * Wire up 84-Day and 28-Day Neon Consistency Heatmap interactive cell tooltips.
     */
    function initHeatmapTooltips() {
        var cells = document.querySelectorAll('.cnm-heatmap-cell');
        var mainReadout = document.getElementById('cnmHeatmapTooltipReadout');
        var todayReadout = document.getElementById('cnmTodayHeatmapReadout');

        function formatCellSummary(cell) {
            var date = cell.getAttribute('data-date') || '';
            if (cell.classList.contains('cnm-heatmap-cell--future')) {
                return date + ' · Upcoming';
            }
            var mins = parseInt(cell.getAttribute('data-focus-mins') || '0', 10);
            var probs = parseInt(cell.getAttribute('data-problems') || '0', 10);
            var tasks = parseInt(cell.getAttribute('data-tasks') || '0', 10);
            return date + ' · ' + mins + 'm Focus · ' + probs + ' Problems · ' + tasks + ' Tasks';
        }

        cells.forEach(function (cell) {
            function onInspect() {
                var summary = formatCellSummary(cell);
                if (cell.closest('#cnmTodayMiniHeatmap') && todayReadout) {
                    todayReadout.textContent = summary;
                } else if (mainReadout) {
                    mainReadout.textContent = summary;
                }
            }
            cell.addEventListener('mouseenter', onInspect);
            cell.addEventListener('focus', onInspect);
            cell.addEventListener('click', onInspect);
        });
    }

    /**
     * Attach tactile dopamine feedback when Today tasks are checked off.
     */
    function initTaskCompletionDopamine() {
        var taskList = document.getElementById('todayTaskList');
        if (!taskList) return;

        taskList.addEventListener('click', function (e) {
            if (getConfig().isReadOnly) return;
            var checkBtn = e.target.closest('.check');
            if (!checkBtn || checkBtn.disabled) return;
            var wasDone = checkBtn.classList.contains('done');
            if (!wasDone) {
                playHarmonicChime('levelup');
                triggerDopamineBurst(checkBtn, '✓ Done');
            }
        });
    }

    /**
     * Hydrate live telemetry from GET /wp-json/cnm-dashboard/v1/pulse/telemetry
     * and synchronize Unlockable Marks, Smart Next Move, Vibe Mode, and Error DNA.
     */
    function hydrateFromLiveTelemetry() {
        var cfg = getConfig();
        var url = cfg.restBase.replace(/\/$/, '') + '/pulse/telemetry';
        if (cfg.targetStudentId > 0 && (cfg.isReadOnly || cfg.targetStudentId !== cfg.currentUserId)) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'target_student_id=' + encodeURIComponent(String(cfg.targetStudentId));
        }

        fetch(url, {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': cfg.nonce
            }
        })
            .then(function (res) {
                if (!res.ok) return null;
                return res.json().catch(function () { return null; });
            })
            .then(function (payload) {
                var snap = (payload && payload.data) ? payload.data : payload;
                if (!snap || typeof snap !== 'object') return;

                if (snap.is_calibrating === true) {
                    var ptEl = document.getElementById('page-today');
                    var airNode = document.getElementById('cnmHudProjectedAir');
                    if (ptEl) ptEl.setAttribute('data-calibrating', '1');
                    if (airNode) {
                        airNode.setAttribute('data-calibrating', '1');
                        airNode.textContent = String(snap.calibration_message || 'Calibrating — complete 1 mock or 3 study days to unlock trajectory');
                    }
                }
                if (snap.dream_target) {
                    applyDreamTargetToDom(snap.dream_target);
                }
                if (snap.vibe_mode) {
                    applyVibeModeToDom(snap.vibe_mode, { persist: false });
                }

                // Update Unlockable Marks badge if present
                var unlockBadge = document.getElementById('cnmUnlockableMarksBadge');
                if (unlockBadge && snap.unlockable_marks !== undefined) {
                    var marksVal = typeof snap.unlockable_marks === 'object'
                        ? (snap.unlockable_marks.recoverable_marks || snap.unlockable_marks.total_marks || snap.unlockable_marks.marks || 0)
                        : parseInt(snap.unlockable_marks, 10) || 0;
                    if (marksVal > 0) {
                        unlockBadge.textContent = '+' + marksVal + ' Marks Recoverable';
                    }
                }

                // Update Smart Next Move if present
                if (snap.smart_next_move && typeof snap.smart_next_move === 'object') {
                    var sm = snap.smart_next_move;
                    var smTitle = document.getElementById('cnmSmartMoveTitle');
                    var smReason = document.getElementById('cnmSmartMoveReason');
                    var smRoi = document.getElementById('cnmSmartMoveRoi');
                    var smCta = document.getElementById('cnmSmartNextMoveCta');
                    if (smTitle && sm.title) smTitle.textContent = sm.title;
                    if (smReason && sm.reason) smReason.textContent = sm.reason;
                    if (smRoi && sm.roi_marks_label) smRoi.textContent = sm.roi_marks_label;
                    if (smCta && sm.url) smCta.setAttribute('href', sm.url);
                }
            })
            .catch(function () {
                // Silent fallback to server-rendered snapshot
            });
    }

    /**
     * Wave 2: Refresh the Tactical Coach Briefing card from
     * GET /wp-json/cnm-dashboard/v1/pulse/tactical-briefing (DOM-safe rendering, textContent only).
     */
    function safeHref(raw) {
        var url = String(raw || '').trim();
        var spaMatch = url.match(/^(?:https?:\/\/[^\/]+)?\/dashboard(\#[a-z0-9_-]+)$/i);
        if (spaMatch) {
            return spaMatch[1];
        }
        if (/^https?:\/\//i.test(url) || url.charAt(0) === '/' || url.charAt(0) === '#') {
            return url;
        }
        return '#';
    }

    function buildTelemetryUrl(path) {
        var cfg = getConfig();
        var url = cfg.restBase.replace(/\/$/, '') + path;
        if (cfg.targetStudentId > 0 && (cfg.isReadOnly || cfg.targetStudentId !== cfg.currentUserId)) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'target_student_id=' + encodeURIComponent(String(cfg.targetStudentId));
        }
        return url;
    }

    function renderTacticalBriefing(data) {
        var card = document.getElementById('cnmTacticalBriefingCard');
        var list = document.getElementById('cnmTbMoves');
        if (!card || !list || !data || typeof data !== 'object') return;

        var allowed = ['REINFORCE', 'RECONNECT', 'REFOCUS', 'REWIRE', 'RISE'];
        var moves = Array.isArray(data.three_moves) ? data.three_moves.filter(function (m) {
            return m && typeof m === 'object' && String(m.title || '').trim() !== '';
        }).slice(0, 3) : [];
        if (moves.length === 0) return;
        moves.sort(function (a, b) { return (parseInt(a.rank, 10) || 0) - (parseInt(b.rank, 10) || 0); });

        var headline = document.getElementById('cnmTbHeadline');
        var sub = document.getElementById('cnmTbSubheadline');
        var trend = document.getElementById('cnmTbTrend');
        var due = document.getElementById('cnmTbForgettingDue');
        var total = document.getElementById('cnmTbTotalMins');
        if (headline && data.headline) headline.textContent = String(data.headline);
        if (sub && data.subheadline) sub.textContent = String(data.subheadline);
        if (trend && data.readiness_trend_label) {
            var tone = String(data.readiness_tone || '').toLowerCase();
            if (!tone) {
                tone = /calibrat|0%/i.test(String(data.readiness_trend_label)) ? 'neutral' : 'positive';
            }
            trend.classList.remove('cnm-tb-pill--trend', 'cnm-tb-pill--neutral', 'cnm-tb-pill--amber');
            if (tone === 'neutral') {
                trend.classList.add('cnm-tb-pill--neutral');
                trend.textContent = String(data.readiness_trend_label);
            } else if (tone === 'amber') {
                trend.classList.add('cnm-tb-pill--amber');
                trend.textContent = '📈 ' + String(data.readiness_trend_label);
            } else {
                trend.classList.add('cnm-tb-pill--trend');
                trend.textContent = '📈 ' + String(data.readiness_trend_label);
            }
        }
        if (due && data.forgetting_curve_due !== undefined) {
            due.textContent = '🧠 ' + Math.max(0, parseInt(data.forgetting_curve_due, 10) || 0) + ' due before you forget';
        }

        var sumMins = 0;
        var frag = document.createDocumentFragment();
        moves.forEach(function (m, idx) {
            var program = String(m.program || 'REFOCUS').toUpperCase();
            if (allowed.indexOf(program) === -1) program = 'REFOCUS';
            var mins = Math.max(0, parseInt(m.est_minutes, 10) || 0);
            sumMins += mins;

            var li = document.createElement('li');
            li.className = 'cnm-tb-move cnm-tb-move--' + program.toLowerCase() + (idx === 0 ? ' is-primary' : '');
            li.setAttribute('data-rank', String(parseInt(m.rank, 10) || (idx + 1)));

            var rank = document.createElement('span');
            rank.className = 'cnm-tb-rank';
            rank.setAttribute('aria-hidden', 'true');
            rank.textContent = String(idx + 1);

            var body = document.createElement('div');
            body.className = 'cnm-tb-move-body';
            if (idx === 1) {
                var mvdHint = document.createElement('div');
                mvdHint.className = 'cnm-tb-mvd-optional-hint';
                mvdHint.textContent = 'Optional if energy returns';
                body.appendChild(mvdHint);
            }
            var tags = document.createElement('div');
            tags.className = 'cnm-tb-move-tags';
            var prog = document.createElement('span');
            prog.className = 'cnm-tb-program';
            prog.textContent = program;
            tags.appendChild(prog);
            if (mins > 0) {
                var minsEl = document.createElement('span');
                minsEl.className = 'cnm-tb-mins';
                minsEl.textContent = '⏱ ' + mins + ' min';
                tags.appendChild(minsEl);
            }
            if (m.roi_badge) {
                var roi = document.createElement('span');
                roi.className = 'cnm-tb-roi';
                roi.textContent = String(m.roi_badge);
                tags.appendChild(roi);
            }
            var title = document.createElement('h3');
            title.className = 'cnm-tb-move-title';
            title.textContent = String(m.title);
            body.appendChild(tags);
            body.appendChild(title);
            if (m.reason) {
                var reason = document.createElement('p');
                reason.className = 'cnm-tb-move-reason';
                reason.textContent = String(m.reason);
                body.appendChild(reason);
            }

            var launch = document.createElement('a');
            launch.className = 'cnm-tb-launch';
            launch.href = safeHref(m.url);
            launch.setAttribute('aria-label', (idx === 0 ? 'Start #1' : 'Go') + ' — move ' + (idx + 1) + ': ' + String(m.title));
            launch.textContent = idx === 0 ? 'Start #1 →' : 'Go →';

            li.appendChild(rank);
            li.appendChild(body);
            li.appendChild(launch);
            frag.appendChild(li);
        });
        while (list.firstChild) list.removeChild(list.firstChild);
        list.appendChild(frag);
        if (total) total.textContent = '⏱ ~' + sumMins + ' min total';
        card.setAttribute('data-hydrated', '1');
    }

    function hydrateTacticalBriefing() {
        if (!document.getElementById('cnmTacticalBriefingCard')) return;
        var cfg = getConfig();
        fetch(buildTelemetryUrl('/pulse/tactical-briefing'), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': cfg.nonce }
        })
            .then(function (res) {
                if (!res.ok) return null;
                return res.json().catch(function () { return null; });
            })
            .then(function (payload) {
                var data = (payload && payload.data && payload.data.three_moves) ? payload.data : payload;
                renderTacticalBriefing(data);
            })
            .catch(function () {
                // Keep server-rendered briefing
            });

        var list = document.getElementById('cnmTbMoves');
        if (list) {
            list.addEventListener('click', function (e) {
                var link = e.target.closest ? e.target.closest('.cnm-tb-launch') : null;
                if (link && link.closest('.is-primary')) {
                    playHarmonicChime('chime');
                }
            });
        }
    }

    /**
     * Wave 3 & Wave 4: Operator Settings Hub & Unified Sub-Pane Router
     * (#profile-settings, #settings, #add-test, #test-history, #test-analysis, #learn, #practice, #support, #doubts).
     */
    function initOperatorSettingsHub() {
        var SPEED_STORAGE_KEY = 'cnm_reconnect_playback_speed';
        var SUBPANE_MAP = {
            'today': { pageId: 'page-today', hash: '#today', bc: 'Workspace / Today' },
            'learn': { pageId: 'page-learn', hash: '#learn', bc: 'Workspace / Learn' },
            'practice': { pageId: 'page-practice', hash: '#practice', bc: 'Workspace / Practice & tests' },
            'plan': { pageId: 'page-plan', hash: '#plan', bc: 'Workspace / Plan & revise' },
            'progress': { pageId: 'page-progress', hash: '#progress', bc: 'Workspace / Progress' },
            'support': { pageId: 'page-support', hash: '#support', bc: 'Workspace / Support' },
            'doubts': { redirectUrl: '/dashboard/courses/doubts' },
            'programs': { pageId: 'page-programs', hash: '#programs', bc: 'Workspace / My programs' },
            'revision': { pageId: 'page-revision', hash: '#revision', bc: 'Workspace / Plan & revise' },
            'add-test': { pageId: 'page-add-test', hash: '#add-test', bc: 'Workspace / Practice & tests / Log Test Result' },
            'test-history': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History' },
            'test-analysis': { pageId: 'page-test-history', hash: '#test-history', bc: 'Workspace / Practice & tests / Test History' },
            'study-planner': { pageId: 'page-study-planner', hash: '#study-planner', bc: 'Workspace / Plan & revise / Study Planner' },
            'profile-settings': { pageId: 'page-settings', hash: '#profile-settings', bc: 'Workspace / Profile & Settings' },
            'settings': { pageId: 'page-settings', hash: '#settings', bc: 'Workspace / Profile & Settings' }
        };

        function activateSubPane(routeVal) {
            if (typeof window.cnmActivateSpaPane === 'function') {
                return window.cnmActivateSpaPane(routeVal);
            }
            var key = String(routeVal || '').trim().replace(/^.*#/, '').toLowerCase();
            var cfg = SUBPANE_MAP[key];
            if (cfg && cfg.redirectUrl) {
                window.location.assign(cfg.redirectUrl);
                return true;
            }
            var pageId = cfg ? cfg.pageId : ('page-' + key);
            var targetEl = document.getElementById(pageId);
            if (!targetEl) return false;
            document.querySelectorAll('.cnm-content-page').forEach(function (el) {
                if (el.id === pageId) {
                    el.classList.add('active');
                    el.style.display = 'block';
                } else {
                    el.classList.remove('active');
                    el.style.display = 'none';
                }
            });
            var bc = document.getElementById('breadcrumb');
            if (bc) bc.textContent = cfg ? cfg.bc : ('Workspace / ' + key.replace(/-/g, ' '));
            var targetHash = cfg ? cfg.hash : ('#' + key);
            if (window.location.hash !== targetHash && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', targetHash);
            }
            return true;
        }

        // Ensure window.cnmNavigateTo is always available for inline onclick handlers
        if (typeof window.cnmNavigateTo !== 'function') {
            window.cnmNavigateTo = activateSubPane;
        } else if (!window.cnmNavigateTo.__cnmSubpaneWrapped) {
            var origNav = window.cnmNavigateTo;
            var wrappedNav = function (pageId) {
                var clean = String(pageId || '').replace(/^.*#/, '').toLowerCase();
                if (SUBPANE_MAP[clean]) {
                    return activateSubPane(clean);
                }
                return origNav.apply(this, arguments);
            };
            wrappedNav.__cnmSubpaneWrapped = true;
            window.cnmNavigateTo = wrappedNav;
        }

        // Check initial hash captured before app.js ran or current location.hash
        var initKey = String(window.__cnmInitialSettingsHash || window.location.hash || '').replace(/^.*#/, '').toLowerCase();
        if (initKey && SUBPANE_MAP[initKey]) {
            setTimeout(function () { activateSubPane(initKey); }, 0);
            setTimeout(function () { activateSubPane(initKey); }, 60);
        }

        // Dream Target shortcut button inside Operator Settings
        var openDreamBtn = document.getElementById('cnmSettingsOpenDreamTargetBtn');
        if (openDreamBtn) {
            openDreamBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var customBtn = document.getElementById('cnmCustomizeTargetBtn');
                if (customBtn) {
                    customBtn.click();
                }
            });
        }

        // Sound FX toggle inside Operator Settings
        var settingsSoundBtn = document.getElementById('cnmSettingsSoundFxToggle');
        if (settingsSoundBtn) {
            settingsSoundBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var nextState = !isSoundEnabled();
                setSoundEnabled(nextState);
                if (nextState) {
                    playHarmonicChime('chime');
                    triggerDopamineBurst(settingsSoundBtn, '🔊 Sound FX ON');
                }
                showToast(nextState ? 'Harmonic sound FX enabled' : 'Sound FX muted');
            });
        }

        // Default Lecture Playback Speed pills synced with RECONNECT ('cnm_reconnect_playback_speed')
        var speedBar = document.getElementById('cnmSettingsPlaybackSpeedBar');
        if (speedBar) {
            var pills = speedBar.querySelectorAll('[data-playback-speed]');
            var savedSpeed = '1';
            try {
                savedSpeed = window.localStorage.getItem(SPEED_STORAGE_KEY) || '1';
            } catch (err) {}

            function syncSpeedPills(activeVal) {
                pills.forEach(function (pill) {
                    var val = pill.getAttribute('data-playback-speed') || '1';
                    var active = val === String(activeVal);
                    pill.classList.toggle('is-active', active);
                    pill.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            }
            syncSpeedPills(savedSpeed);

            pills.forEach(function (pill) {
                pill.addEventListener('click', function (e) {
                    e.preventDefault();
                    var speed = pill.getAttribute('data-playback-speed') || '1';
                    try {
                        window.localStorage.setItem(SPEED_STORAGE_KEY, speed);
                    } catch (err) {}
                    syncSpeedPills(speed);
                    playHarmonicChime('chime');
                    showToast('Default RECONNECT lecture speed set to ' + speed + 'x');
                });
            });
        }
    }

    /**
     * Wave 3: Tactile Active-Recall Deck (#page-revision) keyboard shortcuts & interval pills.
     */
    function initRevisionRecallDeck() {
        var pageRev = document.getElementById('page-revision');
        if (!pageRev) return;

        var intervalMap = [
            { cls: 'cnm-recall-rate-btn--easy', pill: '+7d+ Interval', key: '1' },
            { cls: 'cnm-recall-rate-btn--good', pill: '+3d Interval', key: '2' },
            { cls: 'cnm-recall-rate-btn--again', pill: '+1d Tomorrow', key: '3' }
        ];

        function decorateRevisionButtons() {
            var btns = pageRev.querySelectorAll('[data-action="record-recall"]');
            btns.forEach(function (btn, idx) {
                var meta = intervalMap[idx] || intervalMap[0];
                btn.classList.add('cnm-recall-rate-btn', meta.cls);
                if (!btn.querySelector('.cnm-recall-interval-pill')) {
                    var rawLabel = (btn.textContent || '').trim();
                    btn.textContent = '';
                    var mainSpan = document.createElement('span');
                    mainSpan.className = 'cnm-recall-btn-main';
                    mainSpan.textContent = rawLabel;
                    var pillSpan = document.createElement('span');
                    pillSpan.className = 'cnm-recall-interval-pill';
                    pillSpan.textContent = meta.pill + ' ';
                    var kbd = document.createElement('kbd');
                    kbd.textContent = meta.key;
                    pillSpan.appendChild(kbd);
                    btn.appendChild(mainSpan);
                    btn.appendChild(pillSpan);
                }
            });
        }

        decorateRevisionButtons();

        var revCard = document.getElementById('revisionCard');
        if (revCard && typeof MutationObserver !== 'undefined') {
            var obs = new MutationObserver(function () {
                decorateRevisionButtons();
            });
            obs.observe(revCard, { childList: true, subtree: true });
        }

        document.addEventListener('keydown', function (e) {
            var isRevActive = pageRev.classList.contains('active') || pageRev.offsetParent !== null;
            if (!isRevActive) return;
            var tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable)) {
                return;
            }
            if (document.querySelector('.cnm-target-modal.is-open, .cnm-flex-card-modal.is-open')) {
                return;
            }

            if (e.code === 'Space' || e.key === ' ') {
                var revealBtn = document.getElementById('btnRevealExplanation');
                if (revealBtn && revealBtn.style.display !== 'none' && revealBtn.offsetParent !== null) {
                    e.preventDefault();
                    revealBtn.click();
                    playHarmonicChime('chime');
                }
            } else if (e.key === '1' || e.key === '2' || e.key === '3') {
                var idx = parseInt(e.key, 10) - 1;
                var btns = pageRev.querySelectorAll('[data-action="record-recall"]');
                if (btns[idx]) {
                    e.preventDefault();
                    playHarmonicChime('chime');
                    triggerDopamineBurst(btns[idx], idx === 0 ? '+7d+ Interval' : (idx === 1 ? '+3d Interval' : '+1d Interval'));
                    btns[idx].click();
                }
            }
        });
    }

    /**
     * Wave 3: Shareable Gen-Z "Operator Study Flex Card" 1080x1350 PNG Generator.
     */
    function initStudyFlexCardGenerator() {
        var openBtn = document.getElementById('cnmShareFlexCardBtn');
        var modal = document.getElementById('cnmFlexCardModal');
        var closeBtn = document.getElementById('cnmCloseFlexCardModal');
        var canvas = document.getElementById('cnmFlexCanvas');
        var downloadBtn = document.getElementById('cnmDownloadFlexPngBtn');
        var copyBtn = document.getElementById('cnmCopyFlexSummaryBtn');
        var statusEl = document.getElementById('cnmFlexCopyStatus');

        if (!openBtn || !modal || !canvas) return;

        function getFlexTelemetry() {
            var nameInput = document.getElementById('settings_display_name');
            var rawName = (nameInput && nameInput.value) ? nameInput.value.trim().split(/\s+/)[0] : (openBtn.getAttribute('data-student-name') || 'Student');
            var examEl = document.getElementById('cnmHudTargetExam');
            var collegeEl = document.getElementById('cnmHudDreamCollege');
            return {
                studentName: String(rawName || 'Student').toUpperCase(),
                targetExam: String((examEl && examEl.textContent) || openBtn.getAttribute('data-target-exam') || 'JEE ADVANCED 2027').trim().toUpperCase(),
                dreamCollege: String((collegeEl && collegeEl.textContent) || openBtn.getAttribute('data-dream-college') || 'IIT BOMBAY (CSE)').trim().toUpperCase(),
                targetAir: parseInt(openBtn.getAttribute('data-target-air'), 10) || 500,
                streak: parseInt(openBtn.getAttribute('data-streak'), 10) || 0,
                level: parseInt(openBtn.getAttribute('data-level'), 10) || 1,
                xp: parseInt(openBtn.getAttribute('data-xp'), 10) || 0,
                focusMins: parseInt(openBtn.getAttribute('data-focus-mins'), 10) || 0,
                activeDays: parseInt(openBtn.getAttribute('data-active-days'), 10) || 0,
                consistency: parseInt(openBtn.getAttribute('data-consistency'), 10) || 0
            };
        }

        function drawRoundedRect(ctx, x, y, w, h, r) {
            ctx.beginPath();
            ctx.moveTo(x + r, y);
            ctx.lineTo(x + w - r, y);
            ctx.quadraticCurveTo(x + w, y, x + w, y + r);
            ctx.lineTo(x + w, y + h - r);
            ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
            ctx.lineTo(x + r, y + h);
            ctx.quadraticCurveTo(x, y + h, x, y + h - r);
            ctx.lineTo(x, y + r);
            ctx.quadraticCurveTo(x, y, x + r, y);
            ctx.closePath();
        }

        function renderStudyFlexCanvas() {
            var ctx = canvas.getContext('2d');
            if (!ctx) return;
            var t = getFlexTelemetry();
            var W = 1080;
            var H = 1350;

            // 1. Deep Obsidian Navy background gradient
            var bgGrad = ctx.createLinearGradient(0, 0, W, H);
            bgGrad.addColorStop(0, '#050912');
            bgGrad.addColorStop(0.5, '#0C1526');
            bgGrad.addColorStop(1, '#070C17');
            ctx.fillStyle = bgGrad;
            ctx.fillRect(0, 0, W, H);

            // Radial Gold & Cyan Aura
            var goldGlow = ctx.createRadialGradient(W * 0.82, H * 0.16, 20, W * 0.82, H * 0.16, 460);
            goldGlow.addColorStop(0, 'rgba(242, 184, 75, 0.22)');
            goldGlow.addColorStop(1, 'rgba(242, 184, 75, 0)');
            ctx.fillStyle = goldGlow;
            ctx.fillRect(0, 0, W, H);

            var cyanGlow = ctx.createRadialGradient(W * 0.18, H * 0.82, 20, W * 0.18, H * 0.82, 460);
            cyanGlow.addColorStop(0, 'rgba(56, 189, 248, 0.16)');
            cyanGlow.addColorStop(1, 'rgba(56, 189, 248, 0)');
            ctx.fillStyle = cyanGlow;
            ctx.fillRect(0, 0, W, H);

            // Outer Frame
            drawRoundedRect(ctx, 48, 48, W - 96, H - 96, 36);
            ctx.strokeStyle = 'rgba(242, 184, 75, 0.38)';
            ctx.lineWidth = 3;
            ctx.stroke();

            // 2. Top Brand Header
            var tr = function (str) {
                return (window.CNM_I18N && typeof window.CNM_I18N.t === 'function') ? window.CNM_I18N.t(str) : str;
            };
            ctx.fillStyle = '#F2B84B';
            ctx.font = '800 22px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('⚡ CNM EXAM PREP · STUDY SUMMARY CARD'), 96, 122);

            ctx.fillStyle = '#93A3B8';
            ctx.font = '600 20px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            var dateStr = new Date().toISOString().slice(0, 10);
            ctx.fillText(tr('STUDY SNAPSHOT · ' + dateStr), 96, 156);

            // 3. Hero Identity Banner
            drawRoundedRect(ctx, 96, 195, W - 192, 275, 28);
            ctx.fillStyle = 'rgba(17, 26, 43, 0.92)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(242, 184, 75, 0.35)';
            ctx.lineWidth = 2;
            ctx.stroke();

            ctx.fillStyle = '#38BDF8';
            ctx.font = '800 21px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('TARGET EXAM // ' + t.targetExam), 136, 252);

            ctx.fillStyle = '#F4F7FC';
            ctx.font = '900 64px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr(t.studentName.slice(0, 18)), 136, 332);

            ctx.fillStyle = '#F2B84B';
            ctx.font = '700 28px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('🎯 TARGET: ' + t.dreamCollege.slice(0, 28) + ' (AIR ≤ ' + t.targetAir + ')'), 136, 392);

            ctx.fillStyle = '#BBC7D8';
            ctx.font = '600 22px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('Level ' + t.level + '  ·  ' + t.xp + ' XP Earned  ·  ' + t.streak + '-Day Streak'), 136, 436);

            // 4. 2x2 Stat Cards
            var cards = [
                { x: 96, y: 510, kicker: '🔥 STUDY STREAK', val: t.streak + ' DAYS', sub: t.activeDays + ' Active Study Days (84d)', accent: '#F2B84B' },
                { x: 556, y: 510, kicker: '⏱ FOCUS TIME LOGGED', val: t.focusMins + ' MINS', sub: 'Recorded Focus Blocks', accent: '#38BDF8' },
                { x: 96, y: 790, kicker: '🏆 PROGRESS LEVEL', val: 'LVL ' + t.level, sub: t.xp + ' Total XP Earned', accent: '#4ADE80' },
                { x: 556, y: 790, kicker: '🚀 TARGET BENCHMARK', val: 'AIR ≤ ' + t.targetAir, sub: t.targetExam, accent: '#C084FC' }
            ];

            cards.forEach(function (c) {
                drawRoundedRect(ctx, c.x, c.y, 428, 245, 24);
                ctx.fillStyle = 'rgba(13, 21, 38, 0.94)';
                ctx.fill();
                ctx.strokeStyle = 'rgba(255, 255, 255, 0.1)';
                ctx.lineWidth = 2;
                ctx.stroke();

                ctx.fillStyle = c.accent;
                ctx.font = '800 20px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
                ctx.fillText(tr(c.kicker), c.x + 34, c.y + 54);

                ctx.fillStyle = '#F4F7FC';
                ctx.font = '900 58px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
                ctx.fillText(tr(c.val), c.x + 34, c.y + 142);

                ctx.fillStyle = '#93A3B8';
                ctx.font = '600 21px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
                ctx.fillText(tr(c.sub), c.x + 34, c.y + 198);
            });

            // 5. 5-Program Footer Strip
            drawRoundedRect(ctx, 96, 1080, W - 192, 130, 22);
            ctx.fillStyle = 'rgba(242, 184, 75, 0.1)';
            ctx.fill();
            ctx.strokeStyle = 'rgba(242, 184, 75, 0.3)';
            ctx.lineWidth = 1.5;
            ctx.stroke();

            ctx.fillStyle = '#F2B84B';
            ctx.font = '800 22px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('RECONNECT  →  REINFORCE  →  REFOCUS  →  REWIRE  →  RISE'), 136, 1136);

            ctx.fillStyle = '#BBC7D8';
            ctx.font = '600 19px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('Five Programs · One Study Workspace'), 136, 1176);

            ctx.fillStyle = '#64748B';
            ctx.font = '600 18px Inter, "Noto Sans Devanagari", "Nirmala UI", system-ui, sans-serif';
            ctx.fillText(tr('CNM EXAM PREP · STUDY SUMMARY ONLY (ZERO PRIVATE REFLECTIONS)'), 96, 1262);
        }

        function openFlexModal() {
            renderStudyFlexCanvas();
            modal.hidden = false;
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            playHarmonicChime('chime');
        }

        function closeFlexModal() {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            modal.hidden = true;
            openBtn.focus();
        }

        openBtn.addEventListener('click', function (e) {
            e.preventDefault();
            openFlexModal();
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closeFlexModal();
            });
        }

        modal.addEventListener('click', function (e) {
            if (e.target === modal) closeFlexModal();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal.classList.contains('is-open')) {
                closeFlexModal();
            }
        });

        if (downloadBtn) {
            downloadBtn.addEventListener('click', function (e) {
                e.preventDefault();
                renderStudyFlexCanvas();
                try {
                    var dataUrl = canvas.toDataURL('image/png');
                    var a = document.createElement('a');
                    a.href = dataUrl;
                    a.download = 'cnm-operator-study-flex.png';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    if (statusEl) statusEl.textContent = '✅ Exported 1080×1350 PNG Study Flex Card!';
                    playHarmonicChime('levelup');
                    showToast('Downloaded cnm-operator-study-flex.png');
                } catch (err) {
                    if (statusEl) statusEl.textContent = 'Canvas rendered — right-click image to save PNG.';
                }
            });
        }

        if (copyBtn) {
            copyBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var t = getFlexTelemetry();
                var summary = '⚡ CNM Study Summary — ' + t.studentName +
                    ' | 🎯 ' + t.targetExam + ' → ' + t.dreamCollege + ' (AIR ≤ ' + t.targetAir + ')' +
                    ' | 🔥 ' + t.streak + 'd Streak | ⏱ ' + t.focusMins + 'm Focus | 🏆 LVL ' + t.level + ' (' + t.xp + ' XP)';
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(summary).then(function () {
                        if (statusEl) statusEl.textContent = '📋 Copied study summary to clipboard!';
                        showToast('Study summary copied!');
                    }).catch(function () {
                        if (statusEl) statusEl.textContent = summary;
                    });
                } else {
                    if (statusEl) statusEl.textContent = summary;
                    showToast('Study Flex summary ready!');
                }
                playHarmonicChime('chime');
            });
        }
    }

    function init() {
        updateSoundToggleUi(isSoundEnabled());

        var soundBtn = document.getElementById('cnmSoundFxToggle');
        if (soundBtn) {
            soundBtn.addEventListener('click', function (e) {
                e.preventDefault();
                var nextState = !isSoundEnabled();
                setSoundEnabled(nextState);
                if (nextState) {
                    playHarmonicChime('chime');
                    triggerDopamineBurst(soundBtn, '🔔 Chimes Active');
                }
                showToast(nextState ? 'Harmonic sound FX enabled' : 'Sound FX muted');
            });
        }

        // Bind Vibe Mode Switcher buttons
        var vibeBtns = document.querySelectorAll('[data-vibe-mode]');
        vibeBtns.forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (getConfig().isReadOnly) {
                    showToast('Read-only observer view.');
                    return;
                }
                var mode = btn.getAttribute('data-vibe-mode') || 'flow';
                applyVibeModeToDom(mode, { persist: true, triggerEl: btn });
            });
        });

        // Apply initial vibe mode from server attribute or local cache
        var pageToday = document.getElementById('page-today');
        var initialVibe = (pageToday && pageToday.getAttribute('data-active-vibe')) || 'flow';
        applyVibeModeToDom(initialVibe, { persist: false });

        initDreamTargetCustomizer();
        initHeatmapTooltips();
        initTaskCompletionDopamine();
        initOperatorSettingsHub();
        initRevisionRecallDeck();
        initStudyFlexCardGenerator();

        // Focus Sprint Preset Selector (25m | 50m | 90m) -> updates single CTA label & href
        var focusPresetBtns = document.querySelectorAll('[data-focus-preset]');
        var launchFocusBtn = document.getElementById('cnmLaunchFocusBlockBtn');
        if (focusPresetBtns.length && launchFocusBtn) {
            focusPresetBtns.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var mins = String(btn.getAttribute('data-focus-preset') || '50');
                    focusPresetBtns.forEach(function (b) {
                        var active = b === btn;
                        b.classList.toggle('is-selected', active);
                        b.setAttribute('aria-checked', active ? 'true' : 'false');
                    });
                    var baseUrl = launchFocusBtn.getAttribute('data-base-url') || launchFocusBtn.getAttribute('href') || '/dashboard/refocus/focus-blocks';
                    var focusTopic = launchFocusBtn.getAttribute('data-focus-topic') || '';
                    try {
                        var parsedUrl = new URL(baseUrl, window.location.origin);
                        parsedUrl.searchParams.set('preset', mins);
                        if (focusTopic) {
                            parsedUrl.searchParams.set('topic', focusTopic);
                        } else {
                            var curHref = launchFocusBtn.getAttribute('href') || '';
                            var curParsed = new URL(curHref, window.location.origin);
                            if (curParsed.searchParams.get('topic')) {
                                parsedUrl.searchParams.set('topic', curParsed.searchParams.get('topic'));
                            }
                        }
                        launchFocusBtn.setAttribute('href', parsedUrl.pathname + parsedUrl.search + parsedUrl.hash);
                    } catch (err) {
                        var sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
                        var rebuilt = baseUrl.replace(/([?&])preset=\d+(&?)/, function (m, p1, p2) { return p2 ? p1 : ''; }) + sep + 'preset=' + encodeURIComponent(mins);
                        if (focusTopic && rebuilt.indexOf('topic=') === -1) {
                            rebuilt += '&topic=' + encodeURIComponent(focusTopic);
                        }
                        launchFocusBtn.setAttribute('href', rebuilt);
                    }
                    launchFocusBtn.textContent = 'Launch ' + mins + 'm Focus Block \u2192';
                });
            });
        }

        hydrateFromLiveTelemetry();
        hydrateTacticalBriefing();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
