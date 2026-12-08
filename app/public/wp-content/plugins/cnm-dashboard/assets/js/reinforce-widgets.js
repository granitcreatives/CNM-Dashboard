/**
 * CNM REINFORCE Workspace & Practice Hub Interactive Modules
 *
 * Extracted from inline <script> blocks across `templates/reinforce/*.php`.
 * Config is read from `<script type="application/json">` islands and `data-*` attributes.
 */
(function (root) {
    'use strict';

    function parseJsonEl(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (e) {
            return null;
        }
    }

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str).replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[m];
        });
    }

    function genAid(prefix) {
        return prefix + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    onReady(function () {
        // =====================================================================
        // 1. REINFORCE Home (`#cnmReinforceHome`)
        // =====================================================================
        (function initHome() {
            var homeRoot = document.getElementById('cnmReinforceHome');
            if (!homeRoot) return;

            var tabs = homeRoot.querySelectorAll('.cnm-tab-btn');
            var cards = homeRoot.querySelectorAll('#cnm-published-sets-grid .cnm-practice-card');
            tabs.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    tabs.forEach(function (t) { t.classList.remove('active'); });
                    this.classList.add('active');
                    var targetSubject = this.getAttribute('data-subject-filter');
                    cards.forEach(function (card) {
                        card.style.display = (targetSubject === 'all' || card.getAttribute('data-subject') === targetSubject) ? '' : 'none';
                    });
                });
            });

            var hmTiles = homeRoot.querySelectorAll('#cnmChapterMasteryHeatmap .cnm-sl-chapter-tile');
            var hmFocus = document.getElementById('cnmHomeHeatmapFocus');
            if (hmTiles.length && hmFocus) {
                hmTiles.forEach(function (tile) {
                    var updateReadout = function () {
                        var meta = tile.getAttribute('data-ch-meta');
                        if (meta) hmFocus.textContent = meta;
                    };
                    tile.addEventListener('mouseenter', updateReadout);
                    tile.addEventListener('focus', updateReadout);
                    tile.addEventListener('click', updateReadout);
                });
            }

            homeRoot.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var drawer = this.closest('.cnm-progressive-drawer');
                    if (!drawer) return;
                    var isOpen = drawer.classList.toggle('is-open');
                    this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                    var icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
                    if (icon) icon.textContent = isOpen ? '\u25B4' : '\u25BE';
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    var sidebar = document.querySelector('.cnm-sidebar');
                    if (sidebar && (sidebar.classList.contains('sidebar-open') || sidebar.classList.contains('is-open'))) {
                        sidebar.classList.remove('sidebar-open', 'is-open');
                        document.body.classList.remove('menu-open');
                        var backdrop = document.querySelector('.cnm-sidebar-backdrop');
                        if (backdrop) backdrop.classList.remove('is-open');
                    }
                }
            });
        })();

        // =====================================================================
        // 2. REINFORCE Topic Map (`#cnmReinforceMapCfgJson`)
        // =====================================================================
        (function initMap() {
            var cfg = parseJsonEl('cnmReinforceMapCfgJson');
            var searchInput = document.getElementById('cnm-map-search-input');
            if (!cfg && !searchInput) return;
            cfg = cfg || {};

            var examSelect = document.getElementById('cnm-filter-exam');
            var subjectSelect = document.getElementById('cnm-filter-subject');
            var chapterSelect = document.getElementById('cnm-filter-chapter');
            var skillSelect = document.getElementById('cnm-filter-skill');
            var statusSelect = document.getElementById('cnm-filter-status');
            var resetBtn = document.getElementById('cnm-btn-reset-filters');
            var noMatchResetBtn = document.getElementById('cnm-btn-no-match-reset');
            var activeChipBar = document.getElementById('cnmMapActiveFilterChip');
            var activeChipText = document.getElementById('cnmMapActiveFilterText');
            var activeChipResetBtn = document.getElementById('cnmMapActiveFilterResetBtn');
            var mapResetBaseUrl = cfg.mapResetUrl || '';
            var serverSubjectFilter = cfg.activeSubjNorm || 'all';
            var weeklyPlannerUrl = cfg.weeklyPlannerUrl || '/dashboard/refocus/weekly-planner';
            var subjectLabels = { physics: 'Physics', chemistry: 'Chemistry', mathematics: 'Mathematics', biology: 'Biology' };

            function syncActiveFilterChip(subjKey) {
                if (!activeChipBar) return;
                var clean = String(subjKey || 'all').toLowerCase().trim();
                if (!clean || clean === 'all') {
                    activeChipBar.classList.add('cnm-hidden');
                    activeChipBar.setAttribute('data-active-subject', 'all');
                    return;
                }
                var label = subjectLabels[clean] || (clean.charAt(0).toUpperCase() + clean.slice(1));
                if (activeChipText) {
                    activeChipText.innerHTML = '';
                    activeChipText.appendChild(document.createTextNode('Showing: '));
                    var strong = document.createElement('strong');
                    strong.textContent = label;
                    activeChipText.appendChild(strong);
                }
                activeChipBar.setAttribute('data-active-subject', clean);
                activeChipBar.classList.remove('cnm-hidden');
            }

            function navigateWithSubject(subjKey) {
                if (!mapResetBaseUrl) return;
                var sep = mapResetBaseUrl.indexOf('?') !== -1 ? '&' : '?';
                root.location.href = (subjKey && subjKey !== 'all')
                    ? (mapResetBaseUrl + sep + 'subject=' + encodeURIComponent(subjKey))
                    : mapResetBaseUrl;
            }

            function applyFilters() {
                var q = (searchInput ? searchInput.value : '').toLowerCase().trim();
                var exam = (examSelect ? examSelect.value : 'all').toLowerCase();
                var subj = (subjectSelect ? subjectSelect.value : 'all').toLowerCase();
                var chap = (chapterSelect ? chapterSelect.value : 'all').toLowerCase();
                var skill = (skillSelect ? skillSelect.value : 'all').toLowerCase();
                var status = (statusSelect ? statusSelect.value : 'all').toLowerCase();
                syncActiveFilterChip(subj);

                var rows = document.querySelectorAll('.cnm-map-set-row');
                var visibleCount = 0;
                rows.forEach(function (row) {
                    var rowExam = (row.getAttribute('data-exam') || '').toLowerCase();
                    var rowSubj = (row.getAttribute('data-subject') || '').toLowerCase();
                    var rowChap = (row.getAttribute('data-chapter') || '').toLowerCase();
                    var rowSkill = (row.getAttribute('data-skill') || '').toLowerCase();
                    var rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
                    var rowText = row.textContent.toLowerCase();
                    var match = true;
                    if (q && rowText.indexOf(q) === -1) match = false;
                    if (exam !== 'all' && rowExam !== exam) match = false;
                    if (subj !== 'all' && rowSubj !== subj) match = false;
                    if (chap !== 'all' && rowChap !== chap) match = false;
                    if (skill !== 'all' && rowSkill !== skill) match = false;
                    if (status !== 'all' && rowStatus !== status) match = false;
                    row.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });

                document.querySelectorAll('.cnm-chapter-card').forEach(function (chapCard) {
                    var visibleSets = chapCard.querySelectorAll('.cnm-map-set-row:not([style*="display: none"])');
                    chapCard.style.display = visibleSets.length > 0 ? '' : 'none';
                });
                document.querySelectorAll('.cnm-subject-block').forEach(function (sBlock) {
                    var visibleChaps = sBlock.querySelectorAll('.cnm-chapter-card:not([style*="display: none"])');
                    sBlock.style.display = visibleChaps.length > 0 ? '' : 'none';
                });
                var noMatchCard = document.getElementById('cnm-reinforce-no-match-card');
                if (noMatchCard) noMatchCard.style.display = visibleCount === 0 ? '' : 'none';
                var totalCountEl = document.getElementById('cnm-total-sets-count');
                if (totalCountEl) totalCountEl.textContent = visibleCount + ' Matching Practice Sets';
            }

            if (searchInput) searchInput.addEventListener('input', applyFilters);
            if (examSelect) examSelect.addEventListener('change', applyFilters);
            if (subjectSelect) {
                subjectSelect.addEventListener('change', function () {
                    var chosen = (subjectSelect.value || 'all').toLowerCase();
                    if (serverSubjectFilter !== 'all' && chosen !== serverSubjectFilter) {
                        navigateWithSubject(chosen);
                        return;
                    }
                    applyFilters();
                });
            }
            if (chapterSelect) chapterSelect.addEventListener('change', applyFilters);
            if (skillSelect) skillSelect.addEventListener('change', applyFilters);
            if (statusSelect) statusSelect.addEventListener('change', applyFilters);

            function resetAll() {
                var params = new URLSearchParams(root.location.search || '');
                var hasServerFilters = serverSubjectFilter !== 'all'
                    || (params.get('subject') && params.get('subject').toLowerCase() !== 'all')
                    || (params.get('exam') && params.get('exam').toLowerCase() !== 'all')
                    || (params.get('chapter') && params.get('chapter').toLowerCase() !== 'all')
                    || (params.get('skill') && params.get('skill').toLowerCase() !== 'all')
                    || (params.get('status') && params.get('status').toLowerCase() !== 'all')
                    || !!params.get('q') || !!params.get('search');
                if (hasServerFilters && mapResetBaseUrl) { root.location.href = mapResetBaseUrl; return; }
                if (searchInput) searchInput.value = '';
                if (examSelect) examSelect.value = 'all';
                if (subjectSelect) subjectSelect.value = 'all';
                if (chapterSelect) chapterSelect.value = 'all';
                if (skillSelect) skillSelect.value = 'all';
                if (statusSelect) statusSelect.value = 'all';
                applyFilters();
            }

            if (resetBtn) resetBtn.addEventListener('click', resetAll);
            if (noMatchResetBtn) noMatchResetBtn.addEventListener('click', resetAll);
            if (activeChipResetBtn) activeChipResetBtn.addEventListener('click', resetAll);

            var initUrlSubject = new URLSearchParams(root.location.search || '').get('subject');
            if (initUrlSubject && subjectSelect) {
                var normUrlSubj = initUrlSubject.trim().toLowerCase();
                if (normUrlSubj === 'math' || normUrlSubj === 'maths') normUrlSubj = 'mathematics';
                if (normUrlSubj === 'bio') normUrlSubj = 'biology';
                var hasOpt = Array.prototype.some.call(subjectSelect.options, function (o) { return o.value.toLowerCase() === normUrlSubj; });
                if (hasOpt) subjectSelect.value = normUrlSubj;
                applyFilters();
            } else if (serverSubjectFilter !== 'all') {
                syncActiveFilterChip(serverSubjectFilter);
            }

            var mapHmFocus = document.getElementById('cnmMapHeatmapFocus');
            document.querySelectorAll('#cnmChapterMasteryHeatmap [data-jump-lesson-id]').forEach(function (tile) {
                tile.addEventListener('click', function () {
                    var targetId = this.getAttribute('data-jump-lesson-id');
                    var meta = this.getAttribute('data-ch-meta') || '';
                    if (mapHmFocus && meta) mapHmFocus.textContent = 'Focused: ' + meta;
                    if (!targetId) return;
                    var row = document.getElementById('cnm-map-row-' + targetId);
                    if (row && row.style.display === 'none') {
                        resetAll();
                        row = document.getElementById('cnm-map-row-' + targetId);
                    }
                    if (row) {
                        document.querySelectorAll('.cnm-map-row-pulse').forEach(function (el) { el.classList.remove('cnm-map-row-pulse'); });
                        row.classList.add('cnm-map-row-pulse');
                        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        setTimeout(function () { row.classList.remove('cnm-map-row-pulse'); }, 2400);
                    }
                });
            });

            document.querySelectorAll('.cnm-add-to-plan-btn').forEach(function (btn) {
                btn.addEventListener('click', async function (e) {
                    e.preventDefault();
                    if (btn.disabled || btn.dataset.added === '1') return;
                    var title = btn.getAttribute('data-task-title') || 'Practice';
                    var subject = btn.getAttribute('data-task-subject') || 'physics';
                    var duration = Math.max(10, parseInt(btn.getAttribute('data-task-duration'), 10) || 30);
                    var sourceId = btn.getAttribute('data-source-id') || '';
                    var sourceUrl = btn.getAttribute('data-source-url') || '';
                    var completionCriterion = btn.getAttribute('data-completion-criterion') || ('Complete ' + title);
                    if (!btn.dataset.actionId) btn.dataset.actionId = 'plan_practice_' + (sourceId || subject) + '_' + duration;
                    var originalText = btn.textContent;
                    btn.disabled = true;
                    btn.textContent = 'Adding...';
                    var wpRoot = (root.wpApiSettings && root.wpApiSettings.root) ? root.wpApiSettings.root : '/wp-json/';
                    var nonce = (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : (cfg.nonce || '');
                    try {
                        var res = await fetch(wpRoot + 'cnm-dashboard/v1/plan/task/create', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                            body: JSON.stringify({ title: title, subject: subject, duration: duration, action_id: btn.dataset.actionId, source: 'practice', source_id: sourceId, source_url: sourceUrl, completion_criterion: completionCriterion })
                        });
                        if (res.ok) {
                            btn.dataset.added = '1';
                            btn.textContent = '\u2713 Added to Plan';
                            btn.classList.add('cnm-btn-success');
                        } else {
                            btn.textContent = originalText;
                            btn.disabled = false;
                            root.location.href = weeklyPlannerUrl + '?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                        }
                    } catch (err) {
                        btn.textContent = originalText;
                        btn.disabled = false;
                        root.location.href = weeklyPlannerUrl + '?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                    }
                });
            });

            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape') {
                    var sidebar = document.querySelector('.cnm-sidebar');
                    if (sidebar && (sidebar.classList.contains('sidebar-open') || sidebar.classList.contains('is-open'))) {
                        sidebar.classList.remove('sidebar-open', 'is-open');
                        document.body.classList.remove('menu-open');
                        var backdrop = document.querySelector('.cnm-sidebar-backdrop');
                        if (backdrop) backdrop.classList.remove('is-open');
                    }
                }
            });
        })();

        // =====================================================================
        // 3. REINFORCE Drills (`#cnmReinforceDrills`)
        // =====================================================================
        (function initDrills() {
            var drillsRoot = document.getElementById('cnmReinforceDrills');
            var cfg = parseJsonEl('cnmReinforceDrillsCfgJson');
            if (!drillsRoot || !cfg || cfg.disabled) return;

            var API = '/wp-json/cnm-dashboard/v1/reinforce/drills';
            var restNonce = (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : (cfg.nonce || '');
            var extraQs = cfg.extraQs || '';
            var drillLessonId = parseInt(drillsRoot.getAttribute('data-lesson-id') || '0', 10) || 0;
            var drillBenchSec = parseInt(drillsRoot.getAttribute('data-benchmark-seconds') || '90', 10) || 90;

            function call(method, url, body) {
                return fetch(url, {
                    method: method,
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: body ? JSON.stringify(body) : undefined
                }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, status: r.status, data: d }; }); });
            }
            function show(id) { var e = document.getElementById(id); if (e) e.classList.remove('cnm-drill-hidden'); }

            var drillToastEl = document.getElementById('cnmDrillSpeedLabToast');
            var drillToastTimer = null;
            function showDrillToast(msg) {
                if (!drillToastEl || !msg) return;
                drillToastEl.textContent = msg;
                drillToastEl.classList.add('is-visible');
                if (drillToastTimer) clearTimeout(drillToastTimer);
                drillToastTimer = setTimeout(function () { drillToastEl.classList.remove('is-visible'); }, 3200);
            }

            function renderDnaTaggerHtml(qid, qLabel) {
                var idNum = parseInt(qid, 10) || 0;
                if (!idNum || !drillLessonId) return '';
                return '<div class="cnm-dna-tagger-bar cnm-dna-tagger-compact" data-question-id="' + idNum + '" data-lesson-id="' + drillLessonId + '" data-q-label="' + escapeHtml(qLabel) + '">' +
                    '<div class="cnm-dna-tagger-head"><span class="cnm-dna-tagger-label">\uD83E\uDDEC Tag Error DNA</span><span class="cnm-dna-tagger-state" aria-live="polite">1-tap classify</span></div>' +
                    '<div class="cnm-dna-pills-row" role="group" aria-label="Tag Error DNA">' +
                        '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-purple" data-dna-type="concept_gap" data-dna-label="Concept Gap" aria-pressed="false">\uD83E\uDDE0 Concept Gap</button>' +
                        '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-cyan" data-dna-type="formula_slip" data-dna-label="Formula Slip" aria-pressed="false">\uD83D\uDCD0 Formula Slip</button>' +
                        '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-amber" data-dna-type="calc_trap" data-dna-label="Calc Trap" aria-pressed="false">\uD83D\uDD22 Calc Trap</button>' +
                        '<button type="button" class="cnm-dna-pill-btn cnm-dna-tone-rose" data-dna-type="time_panic" data-dna-label="Time Panic" aria-pressed="false">\u23F1\uFE0F Time Panic</button>' +
                    '</div></div>';
            }

            drillsRoot.addEventListener('click', function (e) {
                var pill = e.target && e.target.closest ? e.target.closest('.cnm-dna-pill-btn') : null;
                if (!pill) return;
                var bar = pill.closest('.cnm-dna-tagger-bar');
                if (!bar) return;
                var qid = parseInt(bar.getAttribute('data-question-id') || '0', 10);
                var lsnId = parseInt(bar.getAttribute('data-lesson-id') || '0', 10) || drillLessonId;
                var dnaType = pill.getAttribute('data-dna-type') || '';
                var dnaLabel = pill.getAttribute('data-dna-label') || dnaType;
                var qLabel = bar.getAttribute('data-q-label') || ('Q' + qid);
                if (!qid || !lsnId || !dnaType) return;

                var siblingPills = bar.querySelectorAll('.cnm-dna-pill-btn');
                Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = true; });
                var stateEl = bar.querySelector('.cnm-dna-tagger-state');
                if (stateEl) stateEl.textContent = 'Saving Error DNA...';

                call('POST', '/wp-json/cnm-dashboard/v1/reinforce/quick-dna-tag', {
                    question_id: qid, lesson_id: lsnId, dna_type: dnaType
                }).then(function (res) {
                    Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
                    if (res.ok && res.data && res.data.status === 'success') {
                        Array.prototype.forEach.call(siblingPills, function (btn) {
                            var active = (btn === pill);
                            btn.classList.toggle('is-selected', active);
                            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                        });
                        if (stateEl) stateEl.textContent = 'Logged: ' + dnaLabel + ' \u2713';
                        showDrillToast('\uD83E\uDDEC Tagged ' + dnaLabel + ' for ' + qLabel + ' \u2014 Error DNA updated');
                    } else {
                        if (stateEl) stateEl.textContent = (res.data && res.data.message) ? res.data.message : 'Tag failed \u2014 retry';
                    }
                }).catch(function () {
                    Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
                    if (stateEl) stateEl.textContent = 'Offline \u2014 tap to retry';
                });
            });

            Array.prototype.forEach.call(document.querySelectorAll('.cnm-drill-start'), function (btn) {
                btn.addEventListener('click', function () {
                    btn.disabled = true;
                    call('POST', API + '/start', {
                        lesson_id: parseInt(btn.getAttribute('data-lesson-id'), 10),
                        drill_type: btn.getAttribute('data-type'),
                        action_id: genAid('start')
                    }).then(function (res) {
                        if (res.ok && res.data && res.data.drill) {
                            root.location.href = '/dashboard/reinforce/drills?drill=' + encodeURIComponent(res.data.drill.drill_uid) + (extraQs ? '&' + extraQs : '');
                        } else {
                            btn.disabled = false;
                            var n = document.getElementById('cnm-drill-error');
                            if (n) n.textContent = (res.data && res.data.message) || 'Could not start drill.';
                        }
                    }).catch(function () { btn.disabled = false; });
                });
            });

            var run = document.getElementById('cnmDrillRun');
            if (run) {
                var uid = run.getAttribute('data-drill-uid');
                var version = parseInt(run.getAttribute('data-version'), 10);
                var remaining = parseInt(run.getAttribute('data-remaining'), 10);
                var timerEl = document.getElementById('cnm-drill-timer');
                var saveEl = document.getElementById('cnm-drill-save-state');
                var anchor = performance.now();
                var anchorRemaining = remaining;
                var finished = false;
                var chain = Promise.resolve();

                function fmt(s) { s = Math.max(0, s); var m = Math.floor(s / 60), x = s % 60; return (m < 10 ? '0' : '') + m + ':' + (x < 10 ? '0' : '') + x; }
                function settle() {
                    call('GET', API + '/' + encodeURIComponent(uid)).then(function () {
                        root.location.href = '/dashboard/reinforce/drills?drill=' + encodeURIComponent(uid) + (extraQs ? '&' + extraQs : '');
                    });
                }
                function tick() {
                    if (finished) return;
                    var left = Math.max(0, Math.ceil(anchorRemaining - (performance.now() - anchor) / 1000));
                    timerEl.textContent = fmt(left);
                    timerEl.setAttribute('data-low', left <= 60 ? '1' : '0');
                    if (left <= 0) { finished = true; settle(); }
                }
                function resync() {
                    call('GET', API + '/' + encodeURIComponent(uid)).then(function (res) {
                        if (!res.ok || !res.data || !res.data.drill) return;
                        var d = res.data.drill;
                        if (d.status !== 'in_progress') { finished = true; settle(); return; }
                        anchor = performance.now();
                        anchorRemaining = d.remaining_seconds;
                        version = d.version;
                    });
                }
                tick();
                setInterval(tick, 500);
                setInterval(resync, 20000);
                document.addEventListener('visibilitychange', function () { if (!document.hidden) resync(); });

                var drillFields = Array.prototype.slice.call(run.querySelectorAll('.cnm-drill-q[data-question-id]'));
                var drillQIdxById = {}, drillElapsedByQ = {}, drillActiveQ = 0;
                drillFields.forEach(function (fs, idx) {
                    var qid = parseInt(fs.getAttribute('data-question-id') || '0', 10);
                    if (qid > 0) {
                        drillQIdxById[qid] = idx + 1;
                        drillElapsedByQ[qid] = 0;
                        if (!drillActiveQ) drillActiveQ = qid;
                    }
                });
                var dGauge = document.getElementById('cnmDrillPaceGauge');
                var dActiveQEl = document.getElementById('cnmDrillPaceActiveQ');
                var dClockEl = document.getElementById('cnmDrillPaceClock');
                var dChipEl = document.getElementById('cnmDrillPaceStatusChip');
                var dFillEl = document.getElementById('cnmDrillPaceFill');

                function renderDrillPace() {
                    if (finished || !drillActiveQ || !dGauge) return;
                    var sec = drillElapsedByQ[drillActiveQ] || 0;
                    var aura = sec > Math.round(drillBenchSec * 1.35) ? 'crimson' : (sec > drillBenchSec ? 'amber' : 'emerald');
                    dGauge.setAttribute('data-aura', aura);
                    if (dActiveQEl) dActiveQEl.textContent = 'Q' + (drillQIdxById[drillActiveQ] || 1) + ' Active';
                    if (dClockEl) dClockEl.textContent = sec + 's';
                    if (dChipEl) dChipEl.textContent = aura === 'crimson' ? 'Time Trap Risk' : (aura === 'amber' ? 'Pace Warning' : 'On Target');
                    if (dFillEl) dFillEl.style.width = Math.min(100, Math.max(4, Math.round((sec / (drillBenchSec * 1.5)) * 100))) + '%';
                }

                var calmToggle = document.getElementById('cnmDrillCalmToggle');
                var speedHud = document.getElementById('cnmDrillSpeedLabHud');
                if (calmToggle && speedHud) {
                    if (root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.prefs && root.CNM_STUDENT_PREFS.prefs.tools && root.CNM_STUDENT_PREFS.prefs.tools.calm_timers) {
                        calmToggle.setAttribute('data-calm', '1');
                        calmToggle.textContent = 'Show Live Pace';
                        speedHud.style.display = 'none';
                    }
                    calmToggle.addEventListener('click', function () {
                        var isCalm = calmToggle.getAttribute('data-calm') !== '1';
                        calmToggle.setAttribute('data-calm', isCalm ? '1' : '0');
                        calmToggle.textContent = isCalm ? 'Show Live Pace' : 'Calm Mode (Hide Pace)';
                        speedHud.style.display = isCalm ? 'none' : 'flex';
                    });
                    root.addEventListener('cnm:prefs-changed', function (ev) {
                        var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                        if (!p || !p.tools || typeof p.tools.calm_timers === 'undefined') return;
                        var isCalm = !!p.tools.calm_timers;
                        calmToggle.setAttribute('data-calm', isCalm ? '1' : '0');
                        calmToggle.textContent = isCalm ? 'Show Live Pace' : 'Calm Mode (Hide Pace)';
                        speedHud.style.display = isCalm ? 'none' : 'flex';
                    });
                }

                if (drillActiveQ && dGauge) {
                    renderDrillPace();
                    setInterval(function () {
                        if (finished || document.hidden || !drillActiveQ) return;
                        drillElapsedByQ[drillActiveQ] = (drillElapsedByQ[drillActiveQ] || 0) + 1;
                        renderDrillPace();
                    }, 1000);
                    run.addEventListener('focusin', function (e) {
                        var qFs = e.target && e.target.closest ? e.target.closest('.cnm-drill-q[data-question-id]') : null;
                        if (qFs) { drillActiveQ = parseInt(qFs.getAttribute('data-question-id') || '0', 10) || drillActiveQ; renderDrillPace(); }
                    });
                    run.addEventListener('pointerdown', function (e) {
                        var qFs = e.target && e.target.closest ? e.target.closest('.cnm-drill-q[data-question-id]') : null;
                        if (qFs) { drillActiveQ = parseInt(qFs.getAttribute('data-question-id') || '0', 10) || drillActiveQ; renderDrillPace(); }
                    });
                }

                document.getElementById('cnmDrillForm').addEventListener('change', function (e) {
                    var t = e.target;
                    if (!t || t.type !== 'radio') return;
                    var q = t.closest('.cnm-drill-q');
                    var qid = parseInt(q.getAttribute('data-question-id'), 10);
                    var choice = t.value;
                    saveEl.textContent = 'Saving\u2026';
                    chain = chain.then(function () {
                        return call('POST', API + '/' + encodeURIComponent(uid) + '/answer', {
                            question_id: qid, choice_id: choice, action_id: genAid('ans_' + qid), expected_version: version
                        }).then(function (res) {
                            if (res.ok && res.data && res.data.drill) {
                                version = res.data.drill.version;
                                saveEl.textContent = 'Saved';
                            } else if (res.status === 409) {
                                saveEl.textContent = '';
                                show('cnm-drill-stale');
                            } else {
                                saveEl.textContent = (res.data && res.data.message) || 'Could not save';
                            }
                        }).catch(function () { saveEl.textContent = 'Offline \u2014 retry'; });
                    });
                });

                document.getElementById('cnm-drill-submit').addEventListener('click', function (e) {
                    e.target.disabled = true;
                    chain.then(function () {
                        return call('POST', API + '/' + encodeURIComponent(uid) + '/submit', { action_id: genAid('submit') });
                    }).then(function (res) {
                        if (res.ok) { finished = true; settle(); }
                        else if (res.status === 409) { show('cnm-drill-stale'); e.target.disabled = false; }
                        else { e.target.disabled = false; saveEl.textContent = (res.data && res.data.message) || 'Could not submit'; }
                    });
                });
            }

            var reload = document.getElementById('cnm-drill-reload');
            if (reload) reload.addEventListener('click', function () { root.location.reload(); });

            var fbBtn = document.getElementById('cnm-drill-open-feedback');
            if (fbBtn) {
                var resultsEl = document.getElementById('cnm-drill-results');
                var fbUid = resultsEl.getAttribute('data-drill-uid');
                fbBtn.addEventListener('click', function () {
                    fbBtn.disabled = true;
                    call('GET', API + '/' + encodeURIComponent(fbUid) + '/review').then(function (res) {
                        var box = document.getElementById('cnm-drill-feedback');
                        if (!res.ok) { box.textContent = (res.data && res.data.message) || 'Feedback unavailable.'; box.classList.remove('cnm-drill-hidden'); fbBtn.disabled = false; return; }
                        var f = res.data.feedback;
                        var html = '<h3 class="cnm-drill-fb-title">Assisted feedback <span class="cnm-drill-badge cnm-drill-assisted">NOT COUNTED AS INDEPENDENT</span></h3>';
                        f.items.forEach(function (it, idx) {
                            html += '<div class="cnm-drill-fb-item"><p class="cnm-drill-fb-q" data-no-i18n="1">' + escapeHtml(it.question_text) + '</p>';
                            html += '<p class="cnm-meta-text">Your answer: ' + escapeHtml(it.selected_choice_id || 'unanswered') + ' \u00B7 Correct: <strong>' + escapeHtml(it.correct_choice_id) + '</strong></p>';
                            if (it.explanation) html += '<p class="cnm-drill-fb-exp" data-no-i18n="1">' + escapeHtml(it.explanation) + '</p>';
                            html += renderDnaTaggerHtml(it.question_id || it.id || 0, 'Q' + (idx + 1));
                            html += '</div>';
                        });
                        box.innerHTML = html;
                        box.classList.remove('cnm-drill-hidden');
                        if (typeof root.cnmRenderMath === 'function') root.cnmRenderMath(box);
                    });
                });
            }

            var presetBar = document.getElementById('cnmDrillPresetBar');
            if (presetBar) {
                var presetBtns = Array.prototype.slice.call(presetBar.querySelectorAll('.cnm-drill-preset-btn[data-preset]'));
                var presetStatus = document.getElementById('cnmDrillPresetStatus');
                var presetEmpty = document.getElementById('cnmDrillPresetEmpty');
                var presetReset = document.getElementById('cnmDrillPresetReset');
                var cardsList = document.getElementById('cnmDrillCardsList');
                var drillCards = cardsList ? Array.prototype.slice.call(cardsList.querySelectorAll('.cnm-drill-card[data-lesson-id]')) : [];

                function applyDrillPreset(preset) {
                    presetBtns.forEach(function (btn) {
                        var active = btn.getAttribute('data-preset') === preset;
                        btn.classList.toggle('is-active', active);
                        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                    });
                    var visible = 0;
                    drillCards.forEach(function (card) {
                        var secM = parseInt(card.getAttribute('data-sectional-mins') || '0', 10) || 0;
                        var spdM = parseInt(card.getAttribute('data-speed-mins') || '0', 10) || 0;
                        var secBtn = card.querySelector('.cnm-drill-start[data-type="sectional"]');
                        var spdBtn = card.querySelector('.cnm-drill-start[data-type="speed"]');
                        card.classList.remove('is-preset-highlight', 'is-preset-quick', 'is-preset-accuracy', 'is-preset-speed', 'cnm-drill-hidden');
                        if (secBtn) secBtn.classList.remove('is-preset-recommended', 'is-preset-dim');
                        if (spdBtn) spdBtn.classList.remove('is-preset-recommended', 'is-preset-dim');
                        if (preset === 'quick') {
                            var fitsQuick = (spdM > 0 && spdM <= 15) || (secM > 0 && secM <= 15);
                            if (!fitsQuick) { card.classList.add('cnm-drill-hidden'); return; }
                            card.classList.add('is-preset-highlight', 'is-preset-quick');
                            if (spdM > 0 && spdM <= 15 && spdBtn) spdBtn.classList.add('is-preset-recommended');
                            if (secM > 0 && secM <= 15 && secBtn) secBtn.classList.add('is-preset-recommended');
                        } else if (preset === 'accuracy') {
                            card.classList.add('is-preset-highlight', 'is-preset-accuracy');
                            if (secBtn) secBtn.classList.add('is-preset-recommended');
                            if (spdBtn) spdBtn.classList.add('is-preset-dim');
                        } else if (preset === 'speed') {
                            card.classList.add('is-preset-highlight', 'is-preset-speed');
                            if (spdBtn) spdBtn.classList.add('is-preset-recommended');
                            if (secBtn) secBtn.classList.add('is-preset-dim');
                        }
                        visible++;
                    });
                    if (presetEmpty) presetEmpty.classList.toggle('cnm-drill-hidden', visible > 0 || drillCards.length === 0);
                    if (presetStatus) {
                        if (preset === 'quick') presetStatus.textContent = visible + ' quick drill' + (visible === 1 ? '' : 's') + ' (<=15m)';
                        else if (preset === 'accuracy') presetStatus.textContent = visible + ' set' + (visible === 1 ? '' : 's') + ' \u00B7 Sectional Accuracy focus';
                        else if (preset === 'speed') presetStatus.textContent = visible + ' set' + (visible === 1 ? '' : 's') + ' \u00B7 45s/Q Speed Pressure focus';
                        else presetStatus.textContent = visible + ' drill set' + (visible === 1 ? '' : 's') + ' ready';
                    }
                }
                presetBar.addEventListener('click', function (e) {
                    var btn = e.target && e.target.closest ? e.target.closest('.cnm-drill-preset-btn[data-preset]') : null;
                    if (btn) applyDrillPreset(btn.getAttribute('data-preset') || 'all');
                });
                if (presetReset) presetReset.addEventListener('click', function () { applyDrillPreset('all'); });
            }
        })();

        // =====================================================================
        // 4. REINFORCE Reassessments (`#cnmReinforceQueue`)
        // =====================================================================
        (function initReassessments() {
            var qRoot = document.getElementById('cnmReinforceQueue');
            var cfg = parseJsonEl('cnmReinforceQueueCfgJson');
            if (!qRoot || !cfg || cfg.disabled) return;

            var restNonce = (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : (cfg.nonce || '');
            var msg = document.getElementById('cnm-queue-message');
            function getCardActionId(item, choiceId) {
                if (!item) return genAid('reassess');
                var key = String(choiceId || '');
                if (item.dataset.pendingChoiceId !== key || !item.dataset.pendingActionId) {
                    item.dataset.pendingChoiceId = key;
                    item.dataset.pendingActionId = 'reassess_' + (item.getAttribute('data-reassessment-id') || '0') + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
                }
                return item.dataset.pendingActionId;
            }
            function say(t, redeemed) {
                if (!msg) return;
                msg.textContent = t;
                msg.classList.toggle('is-redeemed', !!redeemed);
                msg.classList.remove('cnm-drill-hidden');
            }

            var filterPills = qRoot.querySelectorAll('#cnmReassessFilters .cnm-arena-filter-pill');
            var queueItems = Array.prototype.slice.call(qRoot.querySelectorAll('.cnm-queue-item'));
            var filterEmpty = document.getElementById('cnm-queue-filter-empty');
            var filterReset = document.getElementById('cnm-queue-filter-reset');
            var batchCapBtn = document.getElementById('cnmReassessBatchCapToggle');
            var capLimit = 5;
            var isBatchCapped = (batchCapBtn && queueItems.length > 5);
            if (root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.prefs && root.CNM_STUDENT_PREFS.prefs.study_rhythm) {
                var prefCap = root.CNM_STUDENT_PREFS.prefs.study_rhythm.batch_cap;
                if (typeof prefCap !== 'undefined') {
                    capLimit = parseInt(prefCap, 10);
                    isBatchCapped = (capLimit > 0 && queueItems.length > capLimit);
                }
            }
            var activeFilterKey = 'all';

            function applyQueueFilter(filterKey) {
                activeFilterKey = filterKey || 'all';
                var visible = 0, matchCount = 0;
                Array.prototype.forEach.call(filterPills, function (p) {
                    var active = (p.getAttribute('data-filter') === activeFilterKey);
                    p.classList.toggle('is-active', active);
                    p.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                queueItems.forEach(function (card) {
                    var st = card.getAttribute('data-status') || '';
                    var isDue = card.getAttribute('data-due') === '1';
                    var match = true;
                    if (activeFilterKey === 'due') match = (st !== 'passed' && isDue);
                    else if (activeFilterKey === 'failed') match = (st === 'failed');
                    else if (activeFilterKey === 'upcoming') match = (st !== 'passed' && !isDue);
                    else if (activeFilterKey === 'passed') match = (st === 'passed');
                    if (match) {
                        matchCount++;
                        if (isBatchCapped && capLimit > 0 && matchCount > capLimit) card.style.display = 'none';
                        else { card.style.display = ''; visible++; }
                    } else card.style.display = 'none';
                });
                if (filterEmpty) filterEmpty.classList.toggle('cnm-drill-hidden', visible > 0 || queueItems.length === 0);
            }

            if (batchCapBtn) {
                batchCapBtn.addEventListener('click', function () {
                    isBatchCapped = !isBatchCapped;
                    batchCapBtn.setAttribute('data-capped', isBatchCapped ? '1' : '0');
                    batchCapBtn.textContent = isBatchCapped ? ('Focus on Top ' + capLimit + ' Today (Calm Mode)') : 'Show All Due Mistakes';
                    applyQueueFilter(activeFilterKey);
                });
                root.addEventListener('cnm:prefs-changed', function (ev) {
                    var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                    if (!p || !p.study_rhythm || typeof p.study_rhythm.batch_cap === 'undefined') return;
                    capLimit = parseInt(p.study_rhythm.batch_cap, 10);
                    isBatchCapped = (capLimit > 0 && queueItems.length > capLimit);
                    batchCapBtn.setAttribute('data-capped', isBatchCapped ? '1' : '0');
                    batchCapBtn.textContent = isBatchCapped ? ('Focus on Top ' + capLimit + ' Today (Calm Mode)') : 'Show All Due Mistakes';
                    applyQueueFilter(activeFilterKey);
                });
            }

            var warmupBtn = document.getElementById('cnmBtnReassessWarmup');
            if (warmupBtn) {
                warmupBtn.addEventListener('click', function () {
                    var targetId = warmupBtn.getAttribute('data-target-id');
                    var targetEl = qRoot.querySelector('.cnm-queue-item[data-reassessment-id="' + targetId + '"]');
                    if (targetEl) {
                        targetEl.style.display = '';
                        targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        targetEl.classList.add('cnm-card-pulse');
                        var firstChoice = targetEl.querySelector('.cnm-queue-choice:not(:disabled)');
                        if (firstChoice) firstChoice.focus();
                    }
                });
            }
            Array.prototype.forEach.call(filterPills, function (pill) {
                pill.addEventListener('click', function () { applyQueueFilter(pill.getAttribute('data-filter') || 'all'); });
            });
            if (filterReset) filterReset.addEventListener('click', function () { applyQueueFilter('all'); });

            var streakEl = document.getElementById('cnmArenaStreak');
            var basePassed = parseInt(cfg.passedCount || 0, 10) || 0;
            var sessionStreak = 0;
            try { sessionStreak = parseInt(root.sessionStorage.getItem('cnm_reassess_streak') || '0', 10) || 0; } catch (e) { sessionStreak = 0; }
            if (streakEl && sessionStreak > 0) {
                streakEl.textContent = '\uD83D\uDD25 ' + basePassed + ' Redeemed \u00B7 ' + sessionStreak + 'x Session Streak';
            }

            var activeCard = null;
            qRoot.addEventListener('focusin', function (e) {
                var card = e.target && e.target.closest ? e.target.closest('.cnm-queue-item') : null;
                if (card) activeCard = card;
            });
            document.addEventListener('keydown', function (e) {
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                var ae = document.activeElement;
                if (ae) {
                    var tag = (ae.tagName || '').toUpperCase();
                    if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || ae.isContentEditable) return;
                    if (ae.closest && ae.closest('.cnm-cmdk-backdrop.is-active')) return;
                }
                var mapIdx = { '1': 0, '2': 1, '3': 2, '4': 3, 'a': 0, 'b': 1, 'c': 2, 'd': 3 };
                var key = String(e.key || '').toLowerCase();
                if (!Object.prototype.hasOwnProperty.call(mapIdx, key)) return;
                var idx = mapIdx[key];
                var targetCard = (activeCard && activeCard.style.display !== 'none' && activeCard.querySelector('.cnm-queue-choice:not(:disabled)')) ? activeCard : null;
                if (!targetCard) {
                    for (var i = 0; i < queueItems.length; i++) {
                        if (queueItems[i].style.display !== 'none' && queueItems[i].querySelector('.cnm-queue-choice:not(:disabled)')) { targetCard = queueItems[i]; break; }
                    }
                }
                if (!targetCard) return;
                var choices = targetCard.querySelectorAll('.cnm-queue-choice:not(:disabled)');
                if (!choices || !choices[idx]) return;
                e.preventDefault();
                Array.prototype.forEach.call(qRoot.querySelectorAll('.cnm-queue-choice.is-kbd-selected'), function (el) { el.classList.remove('is-kbd-selected'); });
                choices[idx].classList.add('is-kbd-selected');
                choices[idx].focus();
            });

            var confBar = document.getElementById('cnmReassessConfidenceBar');
            var confPills = confBar ? Array.prototype.slice.call(confBar.querySelectorAll('.cnm-conf-pill[data-confidence]')) : [];
            var calInsightBox = document.getElementById('cnmReassessCalibrationInsight');
            var calBadgeEl = document.getElementById('cnmCalBadge');
            var calDetailEl = document.getElementById('cnmCalDetail');
            var confSid = confBar ? (confBar.getAttribute('data-student-id') || '0') : '0';
            var CONF_KEY = 'cnm_reassess_conf_' + confSid, CAL_KEY = 'cnm_reassess_cal_' + confSid;
            var activeConfidence = '';
            var confLabels = { high: '\uD83C\uDFAF High Confidence', medium: '\uD83E\uDD14 50-50 Educated', low: '\uD83C\uDFB2 Unsure' };

            function renderCalibrationInsight(verdict) {
                if (!calInsightBox || !calBadgeEl || !calDetailEl || !verdict) return;
                calInsightBox.classList.remove('is-confirmed', 'is-lucky', 'is-blindspot');
                if (verdict.tone) calInsightBox.classList.add('is-' + verdict.tone);
                calBadgeEl.className = 'cnm-cal-badge is-' + (verdict.tone || 'neutral');
                calBadgeEl.textContent = verdict.label || 'Calibration Insight';
                calDetailEl.textContent = verdict.detail || '';
            }
            function setActiveConfidence(level, updateNote) {
                activeConfidence = (level === 'high' || level === 'medium' || level === 'low') ? level : '';
                confPills.forEach(function (pill) {
                    var match = pill.getAttribute('data-confidence') === activeConfidence;
                    pill.classList.toggle('is-active', match);
                    pill.setAttribute('aria-pressed', match ? 'true' : 'false');
                });
                try {
                    if (activeConfidence) root.sessionStorage.setItem(CONF_KEY, activeConfidence);
                    else root.sessionStorage.removeItem(CONF_KEY);
                } catch (e) {}
                if (updateNote && activeConfidence && calBadgeEl && calDetailEl) {
                    renderCalibrationInsight({ tone: 'neutral', label: 'Confidence Set: ' + (confLabels[activeConfidence] || activeConfidence), detail: 'Submit a due reassessment answer to measure your live calibration accuracy.' });
                }
            }
            if (confBar) {
                try {
                    var savedConf = root.sessionStorage.getItem(CONF_KEY) || '';
                    if (savedConf) setActiveConfidence(savedConf, false);
                    var savedVerdictRaw = root.sessionStorage.getItem(CAL_KEY);
                    if (savedVerdictRaw) {
                        var savedVerdict = JSON.parse(savedVerdictRaw);
                        if (savedVerdict && savedVerdict.label) renderCalibrationInsight(savedVerdict);
                    }
                } catch (e) {}
                confPills.forEach(function (pill) {
                    pill.addEventListener('click', function () { setActiveConfidence(pill.getAttribute('data-confidence') || '', true); });
                });
            }
            function buildCalibrationVerdict(conf, passed) {
                if (passed) {
                    if (conf === 'low' || conf === 'medium') {
                        return { tone: 'lucky', label: 'Lucky Hit \u2014 Review Formula', detail: (conf === 'low' ? 'Unsure guess' : '50-50 educated choice') + ' passed \u2014 quickly review the underlying formula so you own it under exam pressure.' };
                    }
                    return { tone: 'confirmed', label: 'Confirmed Mastery', detail: conf === 'high' ? 'High confidence matched an independent pass \u2014 genuine retrieval mastery confirmed.' : 'Independent pass recorded \u2014 tag confidence before submitting to sharpen calibration.' };
                }
                return { tone: 'blindspot', label: 'Blind Spot Caught', detail: conf === 'high' ? 'High confidence missed \u2014 dangerous illusion of competence caught safely before exam day.' : 'Blind spot surfaced \u2014 revise the concept & formula before this question reopens.' };
            }

            Array.prototype.forEach.call(document.querySelectorAll('.cnm-queue-choice'), function (btn) {
                btn.addEventListener('click', function () {
                    var item = btn.closest('.cnm-queue-item');
                    var id = item.getAttribute('data-reassessment-id');
                    var lessonId = parseInt(item.getAttribute('data-lesson-id'), 10) || 0;
                    var group = item.querySelectorAll('.cnm-queue-choice');
                    var choiceId = btn.getAttribute('data-choice-id');
                    var actionId = getCardActionId(item, choiceId);
                    Array.prototype.forEach.call(group, function (b) { b.disabled = true; });
                    fetch('/wp-json/cnm-dashboard/v1/reinforce/reassessments/' + encodeURIComponent(id) + '/answer', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify({ choice_id: choiceId, action_id: actionId, confidence_level: activeConfidence || 'unspecified' })
                    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                        .then(function (res) {
                            if (!res.ok) {
                                say((res.data && res.data.message) || 'Could not record your answer.', false);
                                Array.prototype.forEach.call(group, function (b) { b.disabled = false; });
                                return;
                            }
                            delete item.dataset.pendingActionId;
                            delete item.dataset.pendingChoiceId;
                            var passed = !!(res.data.result && (res.data.result.is_correct || res.data.result.status === 'passed'));
                            var verdict = buildCalibrationVerdict(activeConfidence, passed);
                            renderCalibrationInsight(verdict);
                            try { root.sessionStorage.setItem(CAL_KEY, JSON.stringify(verdict)); } catch (e) {}

                            item.setAttribute('data-status', passed ? 'passed' : 'failed');
                            item.setAttribute('data-due', '0');
                            var badge = item.querySelector('.cnm-drill-badge');
                            if (badge) {
                                badge.className = 'cnm-drill-badge ' + (passed ? 'cnm-queue-status-passed' : 'cnm-queue-status-failed');
                                badge.textContent = passed ? 'PASSED' : 'NEEDS REVISION';
                            }
                            var choicesWrap = item.querySelector('.cnm-queue-choices');
                            if (choicesWrap) choicesWrap.style.display = 'none';
                            var feedbackWrap = item.querySelector('.cnm-queue-inline-feedback');
                            if (!feedbackWrap) { feedbackWrap = document.createElement('div'); feedbackWrap.className = 'cnm-queue-inline-feedback'; item.appendChild(feedbackWrap); }

                            var explanationText = (res.data.result && res.data.result.explanation) ? String(res.data.result.explanation) : '';
                            var safeExplanationHtml = explanationText ? escapeHtml(explanationText) : '';
                            if (passed) {
                                item.classList.add('is-redeemed-flash');
                                basePassed += 1;
                                try { sessionStreak += 1; root.sessionStorage.setItem('cnm_reassess_streak', String(sessionStreak)); } catch (e) {}
                                if (streakEl) streakEl.textContent = '\uD83D\uDD25 ' + basePassed + ' Redeemed \u00B7 ' + sessionStreak + 'x Session Streak';
                                say('\uD83C\uDFC6 Mistake Redeemed! ' + verdict.label + ' \u2014 Passed independently; no mission was auto-completed.', true);
                                if (typeof root.cnmCelebrateWin === 'function') {
                                    root.cnmCelebrateWin({ title: '+4 Marks Redeemed \u2713', subtext: 'Past mistake solved independently \u2014 loop closed!', badge: 'REINFORCE', tone: 'emerald' });
                                }
                                feedbackWrap.innerHTML = '<div class="cnm-u-mt-3 cnm-p-3 cnm-radius-ctrl cnm-bg-success-soft cnm-border-success cnm-u-text-success"><strong>\u2713 Passed Independently!</strong>' + (safeExplanationHtml ? '<div data-no-i18n="1" class="cnm-fs-md cnm-u-color-primary cnm-u-mt-1">' + safeExplanationHtml + '</div>' : '') + '</div>';
                            } else {
                                sessionStreak = 0;
                                try { root.sessionStorage.setItem('cnm_reassess_streak', '0'); } catch (e) {}
                                say('\u26A0\uFE0F ' + verdict.label + ' \u2014 Review the idea and try again when the question reopens.', false);
                                var lessonLinkHtml = lessonId > 0 ? '<div class="cnm-u-mt-2"><a href="/dashboard/courses/lesson/' + lessonId + '" class="cnm-btn cnm-btn-sm cnm-bg-gold-soft cnm-border-warning cnm-text-gold-strong">\uD83D\uDCD6 Revise Source Lesson \u2192</a></div>' : '';
                                feedbackWrap.innerHTML = '<div class="cnm-u-mt-3 cnm-p-3 cnm-radius-ctrl cnm-bg-error-soft cnm-border-error cnm-u-text-error"><strong>\u26A0\uFE0F Needs Revision</strong><div data-no-i18n="1" class="cnm-fs-md cnm-u-color-primary cnm-u-mt-1">' + (safeExplanationHtml || 'Blind spot captured. Review the concept and formula before this question re-opens for your next spaced attempt.') + '</div>' + lessonLinkHtml + '</div>';
                            }
                            if (typeof root.cnmRenderMath === 'function') root.cnmRenderMath(feedbackWrap);

                            var nextItem = null;
                            for (var k = 0; k < queueItems.length; k++) {
                                if (queueItems[k] !== item && queueItems[k].style.display !== 'none' && queueItems[k].querySelector('.cnm-queue-choice:not(:disabled)')) { nextItem = queueItems[k]; break; }
                            }
                            if (nextItem) {
                                var nextBtn = document.createElement('button');
                                nextBtn.type = 'button';
                                nextBtn.className = 'cnm-btn cnm-btn-primary cnm-btn-sm';
                                nextBtn.style.marginTop = '10px';
                                nextBtn.textContent = 'Next Question \u2192';
                                nextBtn.addEventListener('click', function () {
                                    nextItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                                    var fc = nextItem.querySelector('.cnm-queue-choice:not(:disabled)');
                                    if (fc) fc.focus();
                                });
                                feedbackWrap.appendChild(nextBtn);
                            }
                            var dueEl = document.getElementById('cnm-queue-due');
                            if (dueEl) dueEl.textContent = String(Math.max(0, (parseInt(dueEl.textContent, 10) || 0) - 1));
                            if (passed) {
                                var passedEl = document.getElementById('cnm-queue-passed');
                                if (passedEl) passedEl.textContent = String((parseInt(passedEl.textContent, 10) || 0) + 1);
                            }
                        })
                        .catch(function () {
                            say('Network error. Please retry.', false);
                            Array.prototype.forEach.call(group, function (b) { b.disabled = false; });
                        });
                });
            });
        })();

        // =====================================================================
        // 5. REINFORCE Resources (`#cnmReinforceResources`)
        // =====================================================================
        (function initResources() {
            var resRoot = document.getElementById('cnmReinforceResources');
            var cfg = parseJsonEl('cnmReinforceResourcesCfgJson');
            if (!resRoot || !cfg) return;

            var restBase = cfg.restBase || '';
            var nonce = cfg.nonce || '';
            var isParentView = !!cfg.isParentView;
            var searchInput = document.getElementById('cnm-resource-search');
            var typeTabs = resRoot.querySelectorAll('.cnm-type-tab');
            var subjPills = resRoot.querySelectorAll('#cnmResSubjectPills .cnm-res-subj-pill');
            var subjectSelect = document.getElementById('cnm-filter-subject');
            var chapterSelect = document.getElementById('cnm-filter-chapter');
            var cards = resRoot.querySelectorAll('.cnm-resource-card');
            var visibleCountEl = document.getElementById('cnmResVisibleCount');
            var resetBtn = document.getElementById('cnmResResetFilters');
            var occlusionToggle = document.getElementById('cnmResourceOcclusionToggle');
            var recallCounter = document.getElementById('cnmResRecallCounter');
            var revealPills = resRoot.querySelectorAll('.cnm-res-reveal-pill');

            var currentType = cfg.filterType || 'all';
            var currentSubject = cfg.filterSubject || 'all';
            var currentChapter = cfg.filterChapter || 'all';
            var currentQuery = cfg.filterQ || '';
            var occlusionOn = false;

            function syncSubjectControls(val) {
                var cleanVal = (val || 'all').toLowerCase();
                currentSubject = cleanVal;
                if (subjectSelect && subjectSelect.value.toLowerCase() !== cleanVal) subjectSelect.value = cleanVal === 'all' ? 'all' : val;
                subjPills.forEach(function (pill) {
                    pill.classList.toggle('is-active', (pill.getAttribute('data-subject') || 'all').toLowerCase() === cleanVal);
                });
            }
            function updateRecallCounter() {
                if (!recallCounter) return;
                recallCounter.textContent = resRoot.querySelectorAll('.cnm-resource-card.is-card-revealed').length + ' / ' + cards.length + ' cards recalled';
            }
            function applyClientFilters() {
                var q = currentQuery.toLowerCase().trim(), visibleCount = 0;
                cards.forEach(function (card) {
                    var cType = card.getAttribute('data-type') || '';
                    var cSubj = (card.getAttribute('data-subject') || '').toLowerCase();
                    var cChap = card.getAttribute('data-chapter') || '';
                    var cText = card.getAttribute('data-search-blob') || card.innerText.toLowerCase();
                    var match = true;
                    if (currentType !== 'all' && cType !== currentType) match = false;
                    if (currentSubject !== 'all' && cSubj !== currentSubject) match = false;
                    if (currentChapter !== 'all' && cChap !== currentChapter) match = false;
                    if (q && cText.indexOf(q) === -1) match = false;
                    card.style.display = match ? '' : 'none';
                    if (match) visibleCount++;
                });
                if (visibleCountEl) visibleCountEl.textContent = 'Showing ' + visibleCount + ' / ' + cards.length + ' cards';
                var emptyEl = document.getElementById('cnm-empty-resources');
                if (emptyEl) emptyEl.style.display = visibleCount === 0 ? 'block' : 'none';
            }

            if (searchInput) searchInput.addEventListener('input', function (e) { currentQuery = e.target.value; applyClientFilters(); });
            typeTabs.forEach(function (tab) {
                tab.addEventListener('click', function () {
                    typeTabs.forEach(function (t) { t.classList.remove('is-active'); });
                    this.classList.add('is-active');
                    currentType = this.getAttribute('data-type') || 'all';
                    applyClientFilters();
                });
            });
            subjPills.forEach(function (pill) {
                pill.addEventListener('click', function () { syncSubjectControls(this.getAttribute('data-subject') || 'all'); applyClientFilters(); });
            });
            if (subjectSelect) subjectSelect.addEventListener('change', function (e) { syncSubjectControls(e.target.value); applyClientFilters(); });
            if (chapterSelect) chapterSelect.addEventListener('change', function (e) { currentChapter = e.target.value; applyClientFilters(); });
            if (resetBtn) {
                resetBtn.addEventListener('click', function () {
                    currentType = 'all'; currentChapter = 'all'; currentQuery = '';
                    if (searchInput) searchInput.value = '';
                    if (chapterSelect) chapterSelect.value = 'all';
                    typeTabs.forEach(function (t) { t.classList.toggle('is-active', (t.getAttribute('data-type') || 'all') === 'all'); });
                    syncSubjectControls('all'); applyClientFilters();
                });
            }
            if (occlusionToggle) {
                occlusionToggle.addEventListener('click', function () {
                    occlusionOn = !occlusionOn;
                    resRoot.classList.toggle('is-occlusion-active', occlusionOn);
                    this.classList.toggle('is-active', occlusionOn);
                    this.setAttribute('aria-pressed', occlusionOn ? 'true' : 'false');
                    this.textContent = occlusionOn ? '\uD83E\uDDE0 Flash-Quiz Occlusion: ON' : '\uD83E\uDDE0 Flash-Quiz Occlusion: OFF';
                    if (recallCounter) { recallCounter.classList.toggle('cnm-hidden', !occlusionOn); updateRecallCounter(); }
                });
            }
            revealPills.forEach(function (pill) {
                pill.addEventListener('click', function () {
                    var card = this.closest('.cnm-resource-card');
                    if (!card) return;
                    var revealed = card.classList.toggle('is-card-revealed');
                    this.setAttribute('aria-expanded', revealed ? 'true' : 'false');
                    this.textContent = revealed ? '\uD83D\uDE48 Hide Recall' : '\uD83D\uDC41\uFE0F Tap to Reveal Recall';
                    updateRecallCounter();
                });
            });

            var modal = document.getElementById('cnmResourceModal');
            var modalTitle = document.getElementById('cnm-modal-title');
            var modalDesc = document.getElementById('cnm-modal-desc');
            var modalContentArea = document.getElementById('cnm-modal-content-area');
            var modalClose = document.getElementById('cnm-modal-close');
            var modalDismiss = document.getElementById('cnm-modal-dismiss');

            function isSafeResourceUrl(url) {
                if (!url || typeof url !== 'string') return false;
                var trimmed = url.trim();
                return /^(https?:\/\/|\/)/i.test(trimmed) && !/^\/\//.test(trimmed);
            }
            function renderModalResourceDetail(resource) {
                if (!modalContentArea) return;
                var html = '<div class="cnm-resource-detail-view cnm-u-flex cnm-u-flex-col cnm-gap-5 cnm-py-2"><div class="cnm-u-flex cnm-u-flex-wrap cnm-gap-2 cnm-u-items-center">';
                if (resource.subject_label) html += '<span class="cnm-chip cnm-bg-gold-soft cnm-text-gold cnm-border cnm-pad-chip cnm-radius-pill cnm-fs-sm cnm-u-font-semi">' + escapeHtml(resource.subject_label) + '</span>';
                if (resource.chapter_title) html += '<span class="cnm-chip cnm-bg-subtle cnm-text-bright cnm-pad-chip cnm-radius-pill cnm-fs-sm">' + escapeHtml(resource.chapter_title) + '</span>';
                if (resource.resource_type) html += '<span class="cnm-chip cnm-bg-subtle cnm-text-muted cnm-pad-chip cnm-radius-pill cnm-fs-sm cnm-capitalize">' + escapeHtml(resource.resource_type.replace(/_/g, ' ')) + '</span>';
                html += '</div>';
                var content = resource.content || {};
                if (typeof content === 'string') {
                    html += '<div class="cnm-resource-prose cnm-leading-relaxed cnm-text-bright cnm-pre-wrap">' + escapeHtml(content) + '</div>';
                } else if (Array.isArray(content.formulas) && content.formulas.length > 0) {
                    html += '<div class="cnm-formulas-grid cnm-u-grid cnm-gap-3">';
                    content.formulas.forEach(function (f) {
                        var fLatex = f.latex || f.formula || '';
                        html += '<div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm">';
                        if (f.label) html += '<strong class="cnm-u-block cnm-text-gold cnm-fs-base cnm-mb-1">' + escapeHtml(f.label) + '</strong>';
                        if (fLatex) html += '<div class="cnm-latex-box cnm-fs-lg cnm-py-1">$' + escapeHtml(fLatex.replace(/^\$+|\$+$/g, '')) + '$</div>';
                        if (f.notes) html += '<p class="cnm-fs-md cnm-text-muted cnm-mt-1">' + escapeHtml(f.notes) + '</p>';
                        html += '</div>';
                    });
                    html += '</div>';
                } else if (Array.isArray(content.sections) && content.sections.length > 0) {
                    content.sections.forEach(function (s) {
                        html += '<div class="cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm">';
                        if (s.heading) html += '<h4 class="cnm-text-gold cnm-mb-2 cnm-fs-body">' + escapeHtml(s.heading) + '</h4>';
                        if (s.text) html += '<p class="cnm-u-m-0 cnm-leading-relaxed cnm-text-bright cnm-fs-base">' + escapeHtml(s.text) + '</p>';
                        html += '</div>';
                    });
                } else if (Array.isArray(content.points) && content.points.length > 0) {
                    html += '<ul class="cnm-u-m-0 cnm-pl-4 cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-leading-relaxed cnm-text-bright">';
                    content.points.forEach(function (p) { html += '<li>' + escapeHtml(typeof p === 'string' ? p : JSON.stringify(p)) + '</li>'; });
                    html += '</ul>';
                } else if (resource.summary) {
                    html += '<p class="cnm-leading-relaxed cnm-text-bright cnm-u-m-0">' + escapeHtml(resource.summary) + '</p>';
                }
                if (resource.file_url && isSafeResourceUrl(resource.file_url)) {
                    html += '<div class="cnm-mt-2"><a href="' + escapeHtml(resource.file_url.trim()) + '" target="_blank" rel="noopener noreferrer" class="cnm-btn cnm-btn-secondary cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-fs-base"><span>\uD83D\uDCC4</span> Open Verified Attachment / Sheet \u2192</a></div>';
                }
                html += '</div>';
                modalContentArea.innerHTML = html;
                if (typeof root.cnmRenderMath === 'function') root.cnmRenderMath(modalContentArea);
            }
            async function openModal(title, summary, type, uid) {
                if (!modal) return;
                modalTitle.textContent = title;
                modalDesc.textContent = summary || 'Formula and reference cards verified for competitive exam rigor.';
                modal.style.display = 'flex';
                modal.setAttribute('aria-hidden', 'false');
                if (modalContentArea) modalContentArea.innerHTML = '<div class="cnm-loading-skeleton cnm-p-10 cnm-u-text-center cnm-text-muted"><div class="cnm-spinner cnm-u-ib cnm-w-icon-lg cnm-h-icon-lg cnm-border cnm-btc-gold cnm-radius-full cnm-animate-spin cnm-mb-3"></div><div class="cnm-fs-base">Fetching verified learning asset...</div></div>';
                if (!uid) { if (modalContentArea) modalContentArea.innerHTML = '<p class="cnm-text-muted cnm-p-4">Preview content loaded from summary.</p>'; return; }
                try {
                    var res = await fetch(restBase + '/reinforce/resources/' + encodeURIComponent(uid), { method: 'GET', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce } });
                    var data = await res.json();
                    if (res.ok && data && data.resource) renderModalResourceDetail(data.resource);
                    else throw new Error((data && data.message) || 'Resource unavailable');
                } catch (err) {
                    if (modalContentArea) modalContentArea.innerHTML = '<div class="cnm-p-6 cnm-my-4 cnm-radius-ctrl cnm-bg-error-soft cnm-border-error cnm-text-error"><strong class="cnm-u-block cnm-mb-1">Unable to display full resource preview</strong><span>' + escapeHtml((err && err.message) ? err.message : 'Please check your connection and try again.') + '</span></div>';
                }
            }
            function closeModal() { if (modal) { modal.style.display = 'none'; modal.setAttribute('aria-hidden', 'true'); } }
            if (modalClose) modalClose.addEventListener('click', closeModal);
            if (modalDismiss) modalDismiss.addEventListener('click', closeModal);
            resRoot.querySelectorAll('.cnm-btn-view-resource').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    openModal(this.getAttribute('data-title'), this.getAttribute('data-summary'), this.getAttribute('data-type'), this.getAttribute('data-uid'));
                });
            });

            if (!isParentView) {
                resRoot.querySelectorAll('.cnm-btn-bookmark').forEach(function (btn) {
                    btn.addEventListener('click', async function () {
                        var uid = this.getAttribute('data-uid');
                        var isBookmarked = this.classList.contains('is-bookmarked');
                        try {
                            var res = await fetch(restBase + '/reinforce/resources/' + encodeURIComponent(uid) + '/bookmark', {
                                method: isBookmarked ? 'DELETE' : 'POST',
                                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                                body: isBookmarked ? null : JSON.stringify({ action_id: genAid('bm') })
                            });
                            if (res.ok) {
                                this.classList.toggle('is-bookmarked');
                                var nowBm = this.classList.contains('is-bookmarked');
                                var icon = this.querySelector('.cnm-bookmark-icon'), txt = this.querySelector('.cnm-bookmark-text');
                                if (icon) icon.textContent = nowBm ? '\u2605' : '\u2606';
                                if (txt) txt.textContent = nowBm ? 'Saved' : 'Save';
                                var statEl = document.getElementById('cnm-stat-bookmarks');
                                if (statEl) statEl.textContent = String(Math.max(0, (parseInt(statEl.textContent, 10) || 0) + (nowBm ? 1 : -1)));
                            }
                        } catch (e) {}
                    });
                });

                var drawer = document.getElementById('cnmDoubtDrawer');
                var drawerClose = document.getElementById('cnm-drawer-close');
                var doubtResUidInput = document.getElementById('cnm-doubt-res-uid');
                var doubtTargetTitle = document.getElementById('cnm-doubt-target-title');
                var btnSaveDraft = document.getElementById('cnm-btn-save-draft');
                var btnSubmitDoubt = document.getElementById('cnm-btn-submit-doubt');
                var doubtStatus = document.getElementById('cnm-doubt-status');
                function closeDrawer() { if (drawer) { drawer.style.display = 'none'; drawer.setAttribute('aria-hidden', 'true'); } }
                if (drawerClose) drawerClose.addEventListener('click', closeDrawer);
                resRoot.querySelectorAll('.cnm-btn-ask-doubt').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (!drawer) return;
                        if (doubtResUidInput) doubtResUidInput.value = this.getAttribute('data-uid') || '';
                        if (doubtTargetTitle) doubtTargetTitle.textContent = this.getAttribute('data-title') || '';
                        drawer.style.display = 'block';
                        drawer.setAttribute('aria-hidden', 'false');
                        if (doubtStatus) doubtStatus.textContent = '';
                    });
                });
                if (btnSubmitDoubt) {
                    btnSubmitDoubt.addEventListener('click', async function () {
                        var title = document.getElementById('cnm-doubt-title').value.trim();
                        var content = document.getElementById('cnm-doubt-content').value.trim();
                        var note = document.getElementById('cnm-doubt-note').value.trim();
                        var resUid = doubtResUidInput ? doubtResUidInput.value : '';
                        if (!title || !content) { if (doubtStatus) doubtStatus.textContent = 'Please fill out both the question title and explanation.'; return; }
                        if (doubtStatus) doubtStatus.textContent = 'Submitting doubt...';
                        try {
                            var res = await fetch(restBase + '/reinforce/doubts', {
                                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                                body: JSON.stringify({ title: title, content: content, context_note: note, resource_uid: resUid, action_id: genAid('dbt') })
                            });
                            var data = await res.json();
                            if (res.ok) { if (doubtStatus) doubtStatus.textContent = 'Doubt submitted successfully! Your mentor will respond shortly.'; setTimeout(closeDrawer, 1500); }
                            else if (doubtStatus) doubtStatus.textContent = data.message || 'Error submitting doubt.';
                        } catch (e) { if (doubtStatus) doubtStatus.textContent = 'Network error while submitting doubt.'; }
                    });
                }
                if (btnSaveDraft) {
                    btnSaveDraft.addEventListener('click', async function () {
                        var title = document.getElementById('cnm-doubt-title').value.trim();
                        var content = document.getElementById('cnm-doubt-content').value.trim();
                        var note = document.getElementById('cnm-doubt-note').value.trim();
                        if (!title && !content && !note) { if (doubtStatus) doubtStatus.textContent = 'Enter text before saving draft.'; return; }
                        if (doubtStatus) doubtStatus.textContent = 'Saving draft...';
                        try {
                            var res = await fetch(restBase + '/reinforce/doubts/drafts', {
                                method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                                body: JSON.stringify({ title: title, content: content, context_note: note, action_id: 'drf_' + Date.now() })
                            });
                            var data = await res.json();
                            if (doubtStatus) doubtStatus.textContent = res.ok ? 'Draft saved.' : (data.message || 'Error saving draft.');
                        } catch (e) { if (doubtStatus) doubtStatus.textContent = 'Network error while saving draft.'; }
                    });
                }
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeDrawer(); });
            }
            document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
        })();

        // =====================================================================
        // 6. REINFORCE Execution Doubts (`#cnmReinforceDoubtsCfgJson`)
        // =====================================================================
        (function initDoubts() {
            var cfg = parseJsonEl('cnmReinforceDoubtsCfgJson');
            if (!cfg) return;
            var REST_NONCE = cfg.nonce || '';
            var SITE_URL = cfg.siteUrl || '';
            var prefillLid = parseInt(cfg.prefillLid || 0, 10) || 0;

            document.addEventListener('click', function (e) {
                var toggleBtn = e.target.closest('[data-thread-toggle]');
                if (toggleBtn) {
                    var pane = document.getElementById('cnm-thread-' + toggleBtn.getAttribute('data-thread-toggle'));
                    if (pane) pane.style.display = (pane.style.display === 'none' || pane.style.display === '') ? 'block' : 'none';
                }
            });

            var openBtn = document.getElementById('cnmBtnOpenExecutionDoubt');
            var modal = document.getElementById('cnmExecutionDoubtModal');
            var closeBtn = document.getElementById('cnmBtnCloseExecModal');
            var cancelBtn = document.getElementById('cnmBtnCancelExecModal');
            var form = document.getElementById('cnmExecutionDoubtForm');

            function openModal() {
                if (!modal) return;
                modal.hidden = false;
                modal.style.display = 'flex';
                var titleInp = document.getElementById('cnmExecTitleInput');
                if (titleInp) titleInp.focus();
            }
            function closeModal() {
                if (!modal) return;
                modal.hidden = true;
                modal.style.display = 'none';
            }
            if (openBtn) openBtn.addEventListener('click', openModal);
            if (closeBtn) closeBtn.addEventListener('click', closeModal);
            if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
            if (modal) modal.addEventListener('click', function (e) { if (e.target === modal) closeModal(); });
            if (prefillLid > 0) openModal();

            if (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var select = document.getElementById('cnmExecLessonSelect');
                    var opt = select ? select.options[select.selectedIndex] : null;
                    var lessonId = select ? parseInt(select.value, 10) : 1;
                    var courseId = opt ? parseInt(opt.getAttribute('data-course-id') || '1', 10) : 1;
                    var title = (document.getElementById('cnmExecTitleInput').value || '').trim();
                    var content = (document.getElementById('cnmExecContentInput').value || '').trim();
                    if (!title || !content) {
                        if (root.CNMUI) root.CNMUI.toast('Please enter both a summary title and detailed question.', 'warning');
                        return;
                    }
                    var subBtn = document.getElementById('cnmBtnSubmitExecDoubt');
                    if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Submitting...'; }
                    fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/reinforce/doubts', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                        body: JSON.stringify({ course_id: courseId, lesson_id: lessonId, title: title, content: content, action_id: genAid('act_exec'), doubt_type: 'execution', programme: 'reinforce', reference_type: 'general' })
                    })
                        .then(function (res) { return res.json(); })
                        .then(function (data) {
                            if (data.status === 'ok' || data.success || data.doubt) {
                                if (typeof root.cnmCelebrateWin === 'function') root.cnmCelebrateWin({ title: 'Execution Doubt Logged \u2713', subtext: 'Your working steps were recorded for faculty feedback.', tone: 'emerald' });
                                closeModal();
                                root.location.reload();
                            } else {
                                if (root.CNMUI) root.CNMUI.toast(data.error || data.message || 'Failed to submit execution doubt.', 'error');
                                if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Execution Doubt \u2192'; }
                            }
                        })
                        .catch(function () {
                            if (root.CNMUI) root.CNMUI.toast('Network error submitting execution doubt.', 'error');
                            if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Execution Doubt \u2192'; }
                        });
                });
            }

            document.addEventListener('submit', function (e) {
                var replyForm = e.target.closest('.cnm-doubt-reply-form');
                if (!replyForm) return;
                e.preventDefault();
                var doubtId = replyForm.getAttribute('data-doubt-id');
                var textarea = replyForm.querySelector('.cnm-reply-input');
                var text = (textarea ? textarea.value : '').trim();
                if (!text) return;
                var subBtn = replyForm.querySelector('button[type="submit"]');
                if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Posting...'; }
                fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ content: text, action_id: genAid('rep') })
                })
                    .then(function (r) { return r.json(); })
                    .then(function (data) {
                        if (data.success || data.reply) {
                            var list = document.getElementById('cnm-replies-' + doubtId);
                            if (list) {
                                var card = document.createElement('div');
                                card.className = 'cnm-bg-inset cnm-border cnm-radius-md cnm-p-3';
                                var header = document.createElement('div');
                                header.className = 'cnm-u-flex cnm-u-justify-between cnm-mb-1';
                                var author = document.createElement('strong');
                                author.className = 'cnm-fs-xs cnm-text-muted';
                                author.textContent = 'You';
                                var time = document.createElement('span');
                                time.className = 'cnm-fs-xs cnm-text-muted';
                                time.textContent = 'Just now';
                                header.appendChild(author); header.appendChild(time);
                                var body = document.createElement('div');
                                body.className = 'cnm-fs-md cnm-text-secondary cnm-leading-normal cnm-pre-wrap';
                                body.setAttribute('data-no-i18n', '1');
                                body.textContent = text;
                                card.appendChild(header); card.appendChild(body);
                                list.appendChild(card);
                                if (typeof root.cnmRenderMath === 'function') root.cnmRenderMath(card);
                            }
                            if (textarea) textarea.value = '';
                        } else if (root.CNMUI) root.CNMUI.toast(data.error || 'Failed to post reply.', 'error');
                        if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
                    })
                    .catch(function () {
                        if (root.CNMUI) root.CNMUI.toast('Network error.', 'error');
                        if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
                    });
            });

            document.addEventListener('click', function (e) {
                var resBtn = e.target.closest('.cnm-resolve-doubt-btn');
                if (resBtn) {
                    fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + resBtn.getAttribute('data-doubt-id') + '/resolve', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE }, body: JSON.stringify({ action_id: genAid('res') })
                    }).then(function () { root.location.reload(); });
                    return;
                }
                var reoBtn = e.target.closest('.cnm-reopen-doubt-btn');
                if (reoBtn) {
                    fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + reoBtn.getAttribute('data-doubt-id') + '/reopen', {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE }, body: JSON.stringify({ action_id: genAid('reo') })
                    }).then(function () { root.location.reload(); });
                }
            });
        })();

        // =====================================================================
        // 7. REINFORCE Workspace (`#cnmReinforceWorkspace`)
        // =====================================================================
        (function initWorkspace() {
            var container = document.getElementById('cnmReinforceWorkspace');
            if (!container) return;
            var lessonId = parseInt(container.getAttribute('data-lesson-id'), 10);
            if (!lessonId) return;

            var cfg = parseJsonEl('cnmReinforceWorkspaceCfgJson') || {};
            var isParentView = container.getAttribute('data-parent-view') === '1';
            var benchmarkSec = parseInt(container.getAttribute('data-benchmark-seconds') || '90', 10) || 90;
            var initialCombo = parseInt(container.getAttribute('data-initial-combo') || '0', 10) || 0;
            var restNonce = (root.wpApiSettings && root.wpApiSettings.nonce) ? root.wpApiSettings.nonce : (cfg.nonce || '');

            function syncCalmTimers(isCalm) {
                var hud = document.getElementById('cnmSpeedLabHud');
                if (hud) hud.style.display = isCalm ? 'none' : '';
                document.querySelectorAll('.cnm-q-live-timer').forEach(function (t) { t.style.display = isCalm ? 'none' : ''; });
            }
            if (root.CNM_STUDENT_PREFS && root.CNM_STUDENT_PREFS.prefs && root.CNM_STUDENT_PREFS.prefs.tools && root.CNM_STUDENT_PREFS.prefs.tools.calm_timers) syncCalmTimers(true);
            root.addEventListener('cnm:prefs-changed', function (ev) {
                var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                if (p && p.tools && typeof p.tools.calm_timers !== 'undefined') syncCalmTimers(!!p.tools.calm_timers);
            });

            var slToastEl = document.getElementById('cnmSpeedLabToast');
            var slToastTimer = null;
            function showSlToast(msg) {
                if (!slToastEl || !msg) return;
                slToastEl.textContent = msg;
                slToastEl.classList.add('is-visible');
                if (slToastTimer) clearTimeout(slToastTimer);
                slToastTimer = setTimeout(function () { slToastEl.classList.remove('is-visible'); }, 3200);
            }

            var qBlocks = Array.prototype.slice.call(container.querySelectorAll('.cnm-question-block[data-question-id]'));
            var qIndexById = {}, elapsedByQ = {}, activeQId = 0;
            qBlocks.forEach(function (blk, i) {
                var qid = parseInt(blk.getAttribute('data-question-id'), 10);
                if (qid > 0) { qIndexById[qid] = i + 1; elapsedByQ[qid] = 0; if (!activeQId) activeQId = qid; }
            });

            var isSetLocked = !!document.getElementById('cnmCompletedBar');
            var paceGaugeEl = document.getElementById('cnmPaceGauge');
            var paceActiveQEl = document.getElementById('cnmPaceActiveQ');
            var paceClockEl = document.getElementById('cnmPaceClock');
            var paceChipEl = document.getElementById('cnmPaceStatusChip');
            var paceFillEl = document.getElementById('cnmPaceFill');
            var comboHudEl = document.getElementById('cnmComboHud');
            var comboCountEl = document.getElementById('cnmComboCount');
            var paceInterval = null;

            function getPaceAura(sec) { return sec > Math.round(benchmarkSec * 1.35) ? 'crimson' : (sec > benchmarkSec ? 'amber' : 'emerald'); }
            function renderPaceHud() {
                if (isParentView || isSetLocked || !activeQId || !paceGaugeEl) return;
                var sec = elapsedByQ[activeQId] || 0;
                var aura = getPaceAura(sec);
                paceGaugeEl.setAttribute('data-aura', aura);
                if (paceActiveQEl) paceActiveQEl.textContent = 'Q' + (qIndexById[activeQId] || 1) + ' Active';
                if (paceClockEl) paceClockEl.textContent = sec + 's';
                if (paceChipEl) paceChipEl.textContent = aura === 'crimson' ? 'Time Trap Risk' : (aura === 'amber' ? 'Pace Warning' : 'On Target');
                if (paceFillEl) paceFillEl.style.width = Math.min(100, Math.max(4, Math.round((sec / (benchmarkSec * 1.5)) * 100))) + '%';
                var qTimerEl = container.querySelector('[data-q-timer="' + activeQId + '"]');
                if (qTimerEl) qTimerEl.textContent = '\u23F1 ' + sec + 's';
            }
            function setActiveQuestion(qid) {
                if (isParentView || isSetLocked || !qid || !Object.prototype.hasOwnProperty.call(elapsedByQ, qid)) return;
                if (activeQId !== qid) { activeQId = qid; renderPaceHud(); }
            }
            if (!isParentView && !isSetLocked && activeQId) {
                renderPaceHud();
                paceInterval = setInterval(function () { if (document.hidden || isSetLocked || !activeQId) return; elapsedByQ[activeQId] = (elapsedByQ[activeQId] || 0) + 1; renderPaceHud(); }, 1000);
                container.addEventListener('focusin', function (e) { var blk = e.target && e.target.closest ? e.target.closest('.cnm-question-block[data-question-id]') : null; if (blk) setActiveQuestion(parseInt(blk.getAttribute('data-question-id'), 10)); });
                container.addEventListener('pointerdown', function (e) { var blk = e.target && e.target.closest ? e.target.closest('.cnm-question-block[data-question-id]') : null; if (blk) setActiveQuestion(parseInt(blk.getAttribute('data-question-id'), 10)); });
            }

            function slRevealDnaTagger(qid, isMissed) {
                var bar = document.getElementById('dna-tagger-' + qid);
                if (!bar) return;
                bar.classList.remove('cnm-hidden');
                if (isMissed) bar.classList.add('is-missed');
            }
            function slOnWorkspaceSubmitted(breakdown) {
                isSetLocked = true;
                if (paceInterval) { clearInterval(paceInterval); paceInterval = null; }
                var liveCombo = initialCombo, totalSec = 0, counted = 0;
                qBlocks.forEach(function (blk) {
                    var qid = parseInt(blk.getAttribute('data-question-id'), 10);
                    if (!qid) return;
                    totalSec += (elapsedByQ[qid] || 0); counted++;
                    var bInfo = breakdown ? breakdown[String(qid)] : null;
                    if (bInfo) {
                        if (bInfo.is_correct) { liveCombo++; slRevealDnaTagger(qid, false); }
                        else { liveCombo = 0; slRevealDnaTagger(qid, true); }
                    } else slRevealDnaTagger(qid, false);
                });
                if (comboCountEl) comboCountEl.textContent = liveCombo + 'x';
                if (comboHudEl) comboHudEl.classList.toggle('is-hot', liveCombo >= 2);
                if (paceGaugeEl) {
                    var avgSec = counted > 0 ? Math.max(1, Math.round(totalSec / counted)) : 0;
                    if (avgSec > 0) {
                        paceGaugeEl.setAttribute('data-aura', getPaceAura(avgSec));
                        if (paceClockEl) paceClockEl.textContent = avgSec + 's / Q';
                        if (paceFillEl) paceFillEl.style.width = Math.min(100, Math.max(6, Math.round((avgSec / (benchmarkSec * 1.5)) * 100))) + '%';
                    } else if (paceClockEl) paceClockEl.textContent = 'Completed';
                    if (paceActiveQEl) paceActiveQEl.textContent = 'Set Completed';
                    if (paceChipEl) paceChipEl.textContent = 'Submitted';
                }
            }

            if (!isParentView) {
                container.addEventListener('click', function (e) {
                    var pill = e.target && e.target.closest ? e.target.closest('.cnm-dna-pill-btn') : null;
                    if (!pill) return;
                    var bar = pill.closest('.cnm-dna-tagger-bar');
                    if (!bar) return;
                    var qid = parseInt(bar.getAttribute('data-question-id'), 10);
                    var barLessonId = parseInt(bar.getAttribute('data-lesson-id'), 10) || lessonId;
                    var dnaType = pill.getAttribute('data-dna-type') || '';
                    var dnaLabel = pill.getAttribute('data-dna-label') || dnaType;
                    if (!qid || !barLessonId || !dnaType) return;
                    var siblingPills = bar.querySelectorAll('.cnm-dna-pill-btn');
                    Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = true; });
                    var stateEl = bar.querySelector('.cnm-dna-tagger-state');
                    if (stateEl) stateEl.textContent = 'Saving Error DNA...';
                    fetch('/wp-json/cnm-dashboard/v1/reinforce/quick-dna-tag', {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify({ question_id: qid, lesson_id: barLessonId, dna_type: dnaType })
                    }).then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
                        .then(function (res) {
                            Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
                            if (res.ok && res.data && res.data.status === 'success') {
                                Array.prototype.forEach.call(siblingPills, function (btn) {
                                    var active = (btn === pill);
                                    btn.classList.toggle('is-selected', active);
                                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                                });
                                if (stateEl) stateEl.textContent = 'Logged: ' + dnaLabel + ' \u2713';
                                showSlToast('\uD83E\uDDEC Tagged ' + dnaLabel + ' for Q' + (qIndexById[qid] || qid) + ' \u2014 Error DNA updated');
                            } else if (stateEl) stateEl.textContent = (res.data && res.data.message) ? res.data.message : 'Tag failed \u2014 tap to retry';
                        }).catch(function () {
                            Array.prototype.forEach.call(siblingPills, function (btn) { btn.disabled = false; });
                            if (stateEl) stateEl.textContent = 'Network hiccup \u2014 tap to retry';
                        });
                });
            }

            function postRest(endpoint, payload) {
                return fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/' + endpoint, {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce }, body: JSON.stringify(payload)
                }).then(function (res) { return res.json().then(function (data) { return { ok: res.ok, status: res.status, data: data }; }); });
            }

            var form = document.getElementById('cnmPracticeForm');
            if (form) {
                form.addEventListener('change', function (e) {
                    var target = e.target;
                    if (target && target.matches('input[type="radio"]')) {
                        var qBlock = target.closest('.cnm-question-block');
                        if (!qBlock) return;
                        var qId = parseInt(qBlock.getAttribute('data-question-id'), 10);
                        postRest('answer', { question_id: qId, choice_id: target.value, action_id: genAid('ans_' + qId) }).then(function (res) {
                            if (res.ok && res.data && res.data.success) {
                                var mode = res.data.engagement_mode || 'independent';
                                qBlock.setAttribute('data-engagement-mode', mode);
                                var badge = qBlock.querySelector('.cnm-mode-badge');
                                if (badge) { badge.className = 'cnm-mode-badge mode-' + mode; badge.textContent = mode.replace('_', ' ').toUpperCase(); }
                            }
                        }).catch(function () {});
                    }
                });
            }

            document.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-action="reveal-hint"]');
                if (btn) {
                    var qId = parseInt(btn.getAttribute('data-question-id'), 10);
                    var qBlock = document.getElementById('question-block-' + qId);
                    btn.disabled = true;
                    postRest('hint', { question_id: qId, action_id: genAid('hint_' + qId) }).then(function (res) {
                        if (res.ok && res.data && res.data.success) {
                            btn.textContent = '\uD83D\uDCA1 Hint Unlocked';
                            var hintEl = document.getElementById('hint-' + qId);
                            if (hintEl) { var span = hintEl.querySelector('span'); if (span) span.textContent = res.data.hint_text || ''; hintEl.classList.remove('cnm-hidden'); }
                            if (qBlock) { qBlock.setAttribute('data-engagement-mode', 'assisted'); var badge = qBlock.querySelector('.cnm-mode-badge'); if (badge) { badge.className = 'cnm-mode-badge mode-assisted'; badge.textContent = 'ASSISTED'; } }
                        } else btn.disabled = false;
                    }).catch(function () { btn.disabled = false; });
                    return;
                }
                var solBtn = e.target.closest('[data-action="reveal-solution"]');
                if (solBtn) {
                    var sQId = parseInt(solBtn.getAttribute('data-question-id'), 10);
                    var sBlock = document.getElementById('question-block-' + sQId);
                    solBtn.disabled = true;
                    postRest('solution', { question_id: sQId, action_id: genAid('sol_' + sQId) }).then(function (res) {
                        if (res.ok && res.data && res.data.success) {
                            solBtn.textContent = '\uD83D\uDCD6 Solution Exposed';
                            var solEl = document.getElementById('solution-' + sQId);
                            if (solEl) { var p = solEl.querySelector('p'); if (p) p.textContent = res.data.solution_text || ''; solEl.classList.remove('cnm-hidden'); }
                            slRevealDnaTagger(sQId, false);
                            if (sBlock) { sBlock.setAttribute('data-engagement-mode', 'solution_viewed'); var badge = sBlock.querySelector('.cnm-mode-badge'); if (badge) { badge.className = 'cnm-mode-badge mode-solution_viewed'; badge.textContent = 'SOLUTION VIEWED'; } }
                        } else solBtn.disabled = false;
                    }).catch(function () { solBtn.disabled = false; });
                    return;
                }
                var submitBtn = e.target.closest('#cnmBtnSubmitPractice');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.textContent = 'Evaluating Practice Set...';
                    var answers = {};
                    var radios = form ? form.querySelectorAll('input[type="radio"]:checked') : [];
                    for (var i = 0; i < radios.length; i++) {
                        var name = radios[i].getAttribute('name');
                        if (name && name.indexOf('choice_') === 0) answers[name.replace('choice_', '')] = radios[i].value;
                    }
                    postRest('submit', { action_id: genAid('sub'), answers: answers, timing_by_q: elapsedByQ }).then(function (res) {
                        if (res.ok && res.data && res.data.success) {
                            var allRadios = form ? form.querySelectorAll('input[type="radio"]') : [];
                            for (var j = 0; j < allRadios.length; j++) allRadios[j].disabled = true;
                            var submitBar = document.getElementById('cnmSubmitBar');
                            if (submitBar) {
                                var scorePct = res.data.score_percentage || 0, isPassed = !!res.data.is_passed, lessonUrl = '/dashboard/courses/lesson/' + lessonId;
                                submitBar.outerHTML = '<div class="cnm-completed-bar" id="cnmCompletedBar"><div class="cnm-score-summary"><strong>Practice Set Completed</strong><span>Score: ' + scorePct + '%</span><span>Status: ' + (isPassed ? '\u2705 Passed' : '\u26A0\uFE0F Keep Practising') + '</span></div><div class="cnm-closed-loop-actions cnm-mt-3 cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2"><a href="' + lessonUrl + '" class="cnm-btn cnm-btn-sm cnm-bg-subtle cnm-border cnm-u-color-primary">\uD83D\uDCD6 Source Lesson</a><a href="/dashboard/reinforce/reassessments" class="cnm-btn cnm-btn-sm cnm-bg-error-soft cnm-border-error cnm-text-error">\uD83C\uDFAF Mistake Queue</a><a href="/dashboard/refocus/mock-autopsy" class="cnm-btn cnm-btn-sm cnm-bg-gold-soft cnm-border-warning cnm-text-gold-strong">\uD83D\uDD2C Mock Autopsy</a><a href="/dashboard/reinforce/map" class="cnm-btn cnm-btn-sm cnm-bg-inset cnm-border cnm-text-teal">\uD83D\uDDFA\uFE0F Practice Map</a></div></div>';
                            }
                            var statusPill = document.querySelector('.cnm-attempt-status-pill');
                            if (statusPill) { statusPill.className = 'cnm-attempt-status-pill status-completed'; statusPill.textContent = 'Attempt #' + (res.data.attempt_number || 1) + ': Completed'; }
                            slOnWorkspaceSubmitted(res.data.breakdown || null);
                            if (res.data.breakdown) {
                                for (var qKey in res.data.breakdown) {
                                    var bInfo = res.data.breakdown[qKey], block = document.getElementById('question-block-' + qKey);
                                    if (block && bInfo.correct_choice_id) {
                                        var cr = block.querySelector('input[value="' + bInfo.correct_choice_id + '"]');
                                        if (cr && cr.closest('.cnm-choice-option')) cr.closest('.cnm-choice-option').classList.add('choice-correct');
                                        if (!bInfo.is_correct && bInfo.selected_choice) {
                                            var wr = block.querySelector('input[value="' + bInfo.selected_choice + '"]');
                                            if (wr && wr.closest('.cnm-choice-option')) wr.closest('.cnm-choice-option').classList.add('choice-incorrect');
                                        }
                                    }
                                }
                            }
                        } else {
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Submit DPP Practice Set';
                            if (root.CNMUI) root.CNMUI.toast(res.data && res.data.message ? res.data.message : 'Error submitting practice set. Please try again.', 'error');
                        }
                    }).catch(function () { submitBtn.disabled = false; submitBtn.textContent = 'Submit DPP Practice Set'; });
                }
            });

            if (!isParentView) {
                var rpToggleBtn = document.getElementById('cnmRoughPadToggleBtn');
                var rpCloseBtn = document.getElementById('cnmRoughPadCloseBtn');
                var rpDrawer = document.getElementById('cnmRoughPadDrawer');
                var rpWrap = document.getElementById('cnmRoughCanvasWrap');
                var rpCanvas = document.getElementById('cnmRoughPadCanvas');
                var rpEraserBtn = document.getElementById('cnmRoughPadEraserBtn');
                var rpUndoBtn = document.getElementById('cnmRoughPadUndoBtn');
                var rpUndoCount = document.getElementById('cnmRoughUndoCount');
                var rpClearBtn = document.getElementById('cnmRoughPadClearBtn');
                var rpSyncStatusEl = document.getElementById('cnmRoughPadSyncStatus');
                var rpSwatchBtns = rpDrawer ? Array.prototype.slice.call(rpDrawer.querySelectorAll('.cnm-rough-swatch-btn[data-ink-color]')) : [];
                var rpInitialData = cfg.roughPad || { strokes: [], base_image: '' };

                if (rpToggleBtn && rpDrawer && rpWrap && rpCanvas && rpCanvas.getContext) {
                    var rpCtx = rpCanvas.getContext('2d'), MAX_UNDO_STROKES = 10, rpInkColor = '#F2B84B', rpIsEraser = false, rpIsDrawing = false, rpActivePointerId = null;
                    var rpUndoStrokes = Array.isArray(rpInitialData && rpInitialData.strokes) ? rpInitialData.strokes.slice() : [];
                    var rpCurrentStroke = null, rpCssWidth = 0, rpCssHeight = 0;
                    var rpBaseCanvas = document.createElement('canvas'), rpBaseCtx = rpBaseCanvas.getContext('2d'), rpHasBase = false;
                    var rpPendingBaseUrl = (rpInitialData && typeof rpInitialData.base_image === 'string' && rpInitialData.base_image.indexOf('data:image/png;base64,') === 0) ? rpInitialData.base_image : '';
                    var rpSaveTimer = null, rpIsDirty = false, rpSaveSeq = 0;

                    function setRoughSyncStatus(label) { if (rpSyncStatusEl) rpSyncStatusEl.textContent = 'HiDPI grid \u00B7 ' + label; }
                    function buildRoughPadPayload() {
                        var baseImg = '';
                        if (rpPendingBaseUrl) baseImg = rpPendingBaseUrl;
                        else if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) { try { baseImg = rpBaseCanvas.toDataURL('image/png'); } catch (e) { baseImg = ''; } }
                        return { strokes: rpUndoStrokes.slice(), base_image: baseImg };
                    }
                    function saveRoughPadToServer(keepAlive) {
                        if (!rpIsDirty && !keepAlive) return;
                        rpSaveSeq++; var mySeq = rpSaveSeq; rpIsDirty = false;
                        setRoughSyncStatus('Saving\u2026');
                        fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/rough-pad', {
                            method: 'POST', credentials: 'same-origin', keepalive: !!keepAlive,
                            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                            body: JSON.stringify(buildRoughPadPayload())
                        }).then(function (r) {
                            if (mySeq !== rpSaveSeq) return;
                            if (r.ok) setRoughSyncStatus('Saved to account');
                            else { rpIsDirty = true; setRoughSyncStatus('Save failed \u2014 local draft kept'); }
                        }).catch(function () { if (mySeq === rpSaveSeq) { rpIsDirty = true; setRoughSyncStatus('Offline \u2014 local draft kept'); } });
                    }
                    function scheduleRoughPadSave() {
                        rpIsDirty = true; setRoughSyncStatus('Unsaved\u2026');
                        if (rpSaveTimer) clearTimeout(rpSaveTimer);
                        rpSaveTimer = setTimeout(function () { rpSaveTimer = null; saveRoughPadToServer(false); }, 450);
                    }
                    function clearRoughPadOnServer() {
                        if (rpSaveTimer) { clearTimeout(rpSaveTimer); rpSaveTimer = null; }
                        rpSaveSeq++; var mySeq = rpSaveSeq; rpIsDirty = false; setRoughSyncStatus('Clearing\u2026');
                        fetch('/wp-json/cnm-dashboard/v1/reinforce/workspace/' + lessonId + '/rough-pad', {
                            method: 'DELETE', credentials: 'same-origin', headers: { 'X-WP-Nonce': restNonce }
                        }).then(function (r) { if (mySeq === rpSaveSeq) setRoughSyncStatus(r.ok ? 'Cleared' : 'Clear failed'); })
                            .catch(function () { if (mySeq === rpSaveSeq) setRoughSyncStatus('Offline \u2014 clear pending'); });
                    }
                    function drawStrokeSegment(ctx, stroke, w, h) {
                        if (!ctx || !stroke || !stroke.points || stroke.points.length === 0) return;
                        ctx.save(); ctx.lineCap = 'round'; ctx.lineJoin = 'round';
                        if (stroke.eraser) { ctx.globalCompositeOperation = 'destination-out'; ctx.strokeStyle = 'rgba(0,0,0,1)'; ctx.fillStyle = 'rgba(0,0,0,1)'; ctx.lineWidth = stroke.width || 18; }
                        else { ctx.globalCompositeOperation = 'source-over'; ctx.strokeStyle = stroke.color || '#F2B84B'; ctx.fillStyle = stroke.color || '#F2B84B'; ctx.lineWidth = stroke.width || 2.6; }
                        var pts = stroke.points;
                        if (pts.length === 1) { ctx.beginPath(); ctx.arc(pts[0].x * w, pts[0].y * h, ctx.lineWidth * 0.5, 0, Math.PI * 2); ctx.fill(); }
                        else { ctx.beginPath(); ctx.moveTo(pts[0].x * w, pts[0].y * h); for (var i = 1; i < pts.length; i++) ctx.lineTo(pts[i].x * w, pts[i].y * h); ctx.stroke(); }
                        ctx.restore();
                    }
                    function redrawRoughCanvas() {
                        if (!rpCtx || !rpCssWidth || !rpCssHeight) return;
                        var dpr = Math.max(1, root.devicePixelRatio || 1);
                        rpCtx.setTransform(dpr, 0, 0, dpr, 0, 0);
                        rpCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                        if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) { rpCtx.save(); rpCtx.globalCompositeOperation = 'source-over'; rpCtx.drawImage(rpBaseCanvas, 0, 0, rpCssWidth, rpCssHeight); rpCtx.restore(); }
                        for (var i = 0; i < rpUndoStrokes.length; i++) drawStrokeSegment(rpCtx, rpUndoStrokes[i], rpCssWidth, rpCssHeight);
                        if (rpCurrentStroke) drawStrokeSegment(rpCtx, rpCurrentStroke, rpCssWidth, rpCssHeight);
                    }
                    function hydratePendingBaseImage() {
                        if (!rpPendingBaseUrl || !rpBaseCtx || !rpCssWidth || !rpCssHeight) return;
                        var img = new Image();
                        img.onload = function () {
                            if (!rpBaseCtx || !rpCssWidth || !rpCssHeight) return;
                            rpBaseCtx.save(); rpBaseCtx.globalCompositeOperation = 'source-over'; rpBaseCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                            rpBaseCtx.drawImage(img, 0, 0, rpCssWidth, rpCssHeight); rpBaseCtx.restore();
                            rpHasBase = true; rpPendingBaseUrl = ''; redrawRoughCanvas();
                        };
                        img.src = rpPendingBaseUrl;
                    }
                    function sizeRoughCanvas() {
                        if (rpDrawer.hidden) return;
                        var rect = rpWrap.getBoundingClientRect();
                        var targetW = Math.max(120, Math.round(rect.width || rpWrap.clientWidth || 280));
                        var targetH = root.innerWidth <= 420 ? 220 : 270;
                        var dpr = Math.max(1, root.devicePixelRatio || 1);
                        var nextPxW = Math.round(targetW * dpr), nextPxH = Math.round(targetH * dpr);
                        if (rpCssWidth === targetW && rpCssHeight === targetH && rpCanvas.width === nextPxW && rpCanvas.height === nextPxH) return;
                        var prevBase = null;
                        if (rpHasBase && rpBaseCanvas.width > 0 && rpBaseCanvas.height > 0) {
                            prevBase = document.createElement('canvas'); prevBase.width = rpBaseCanvas.width; prevBase.height = rpBaseCanvas.height;
                            var prevCtx = prevBase.getContext('2d'); if (prevCtx) prevCtx.drawImage(rpBaseCanvas, 0, 0);
                        }
                        rpCssWidth = targetW; rpCssHeight = targetH; rpCanvas.width = nextPxW; rpCanvas.height = nextPxH;
                        rpCanvas.style.width = '100%'; rpCanvas.style.height = targetH + 'px';
                        rpBaseCanvas.width = rpCanvas.width; rpBaseCanvas.height = rpCanvas.height;
                        if (rpBaseCtx) {
                            rpBaseCtx.setTransform(dpr, 0, 0, dpr, 0, 0); rpBaseCtx.clearRect(0, 0, targetW, targetH);
                            if (prevBase) rpBaseCtx.drawImage(prevBase, 0, 0, targetW, targetH);
                        }
                        redrawRoughCanvas(); hydratePendingBaseImage();
                    }
                    function bakeOldestStrokeIfNeeded() {
                        if (rpUndoStrokes.length <= MAX_UNDO_STROKES) return;
                        var oldest = rpUndoStrokes.shift();
                        if (oldest && rpBaseCtx && rpCssWidth && rpCssHeight) { drawStrokeSegment(rpBaseCtx, oldest, rpCssWidth, rpCssHeight); rpHasBase = true; }
                    }
                    function pointFromPointerEvent(e) {
                        var rect = rpCanvas.getBoundingClientRect();
                        var w = Math.max(1, rect.width || rpCssWidth || 1), h = Math.max(1, rect.height || rpCssHeight || 1);
                        return { x: Math.max(0, Math.min(1, (e.clientX - rect.left) / w)), y: Math.max(0, Math.min(1, (e.clientY - rect.top) / h)) };
                    }
                    function syncUndoState() {
                        if (rpUndoBtn) rpUndoBtn.disabled = rpUndoStrokes.length === 0;
                        if (rpUndoCount) rpUndoCount.textContent = rpUndoStrokes.length > 0 ? '(' + rpUndoStrokes.length + ')' : '';
                    }
                    function setRoughPadOpen(open) {
                        rpDrawer.hidden = !open; rpDrawer.classList.toggle('is-open', open);
                        rpToggleBtn.classList.toggle('is-active', open); rpToggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
                        rpCanvas.style.touchAction = open ? 'none' : '';
                        if (open) { sizeRoughCanvas(); syncUndoState(); }
                    }
                    root.addEventListener('pagehide', function () { if (rpIsDirty) saveRoughPadToServer(true); });
                    rpToggleBtn.addEventListener('click', function () { setRoughPadOpen(rpDrawer.hidden); });
                    if (rpCloseBtn) rpCloseBtn.addEventListener('click', function () { setRoughPadOpen(false); });
                    rpSwatchBtns.forEach(function (btn) {
                        btn.addEventListener('click', function () {
                            rpInkColor = btn.getAttribute('data-ink-color') || '#F2B84B'; rpIsEraser = false;
                            rpSwatchBtns.forEach(function (s) { var a = (s === btn); s.classList.toggle('is-active', a); s.setAttribute('aria-pressed', a ? 'true' : 'false'); });
                            if (rpEraserBtn) { rpEraserBtn.classList.remove('is-active'); rpEraserBtn.setAttribute('aria-pressed', 'false'); }
                        });
                    });
                    if (rpEraserBtn) {
                        rpEraserBtn.addEventListener('click', function () {
                            rpIsEraser = !rpIsEraser; rpEraserBtn.classList.toggle('is-active', rpIsEraser); rpEraserBtn.setAttribute('aria-pressed', rpIsEraser ? 'true' : 'false');
                            rpSwatchBtns.forEach(function (s) {
                                var match = !rpIsEraser && (s.getAttribute('data-ink-color') === rpInkColor);
                                s.classList.toggle('is-active', match); s.setAttribute('aria-pressed', match ? 'true' : 'false');
                            });
                        });
                    }
                    if (rpUndoBtn) rpUndoBtn.addEventListener('click', function () { if (rpUndoStrokes.length) { rpUndoStrokes.pop(); syncUndoState(); redrawRoughCanvas(); scheduleRoughPadSave(); } });
                    if (rpClearBtn) rpClearBtn.addEventListener('click', function () {
                        rpUndoStrokes = []; rpCurrentStroke = null; rpHasBase = false; rpPendingBaseUrl = '';
                        if (rpBaseCtx && rpCssWidth && rpCssHeight) rpBaseCtx.clearRect(0, 0, rpCssWidth, rpCssHeight);
                        syncUndoState(); redrawRoughCanvas(); clearRoughPadOnServer();
                    });
                    rpCanvas.addEventListener('pointerdown', function (e) {
                        if (rpDrawer.hidden || (e.pointerType === 'mouse' && e.button !== 0)) return;
                        e.preventDefault(); sizeRoughCanvas(); rpIsDrawing = true; rpActivePointerId = e.pointerId;
                        try { if (rpCanvas.setPointerCapture) rpCanvas.setPointerCapture(e.pointerId); } catch (err) {}
                        rpCurrentStroke = { color: rpInkColor, eraser: rpIsEraser, width: rpIsEraser ? 18 : 2.6, points: [pointFromPointerEvent(e)] };
                        redrawRoughCanvas();
                    });
                    rpCanvas.addEventListener('pointermove', function (e) {
                        if (!rpIsDrawing || !rpCurrentStroke || (rpActivePointerId !== null && e.pointerId !== rpActivePointerId)) return;
                        e.preventDefault(); rpCurrentStroke.points.push(pointFromPointerEvent(e)); redrawRoughCanvas();
                    });
                    function finishRoughStroke(e) {
                        if (!rpIsDrawing || (e && rpActivePointerId !== null && e.pointerId !== undefined && e.pointerId !== rpActivePointerId)) return;
                        var hadStroke = !!(rpCurrentStroke && rpCurrentStroke.points.length > 0);
                        if (hadStroke) { rpUndoStrokes.push(rpCurrentStroke); bakeOldestStrokeIfNeeded(); }
                        rpCurrentStroke = null; rpIsDrawing = false; rpActivePointerId = null;
                        syncUndoState(); redrawRoughCanvas(); if (hadStroke) scheduleRoughPadSave();
                    }
                    rpCanvas.addEventListener('pointerup', finishRoughStroke);
                    rpCanvas.addEventListener('pointercancel', finishRoughStroke);
                    root.addEventListener('pointerup', finishRoughStroke);
                    root.addEventListener('resize', function () { if (!rpDrawer.hidden) sizeRoughCanvas(); });
                    if (root.ResizeObserver) { new root.ResizeObserver(function () { if (!rpDrawer.hidden) sizeRoughCanvas(); }).observe(rpWrap); }
                }
            }
            if (typeof root.cnmRenderMath === 'function') root.cnmRenderMath();
        })();
    });
})(window);
