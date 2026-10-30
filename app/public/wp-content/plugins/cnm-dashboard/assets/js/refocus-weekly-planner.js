/**
 * CNM REFOCUS — Weekly Power Planner v1 Frontend Controller
 *
 * Operates strictly against authoritative server endpoints (`/refocus/weekly-planner*`)
 * backed by canonical `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`).
 *
 * Guarantees:
 * - Zero mutations on page load, week/day switching, or suggestion inspection.
 * - Student timezone & selected-day defaults (never defaulting new work to Monday morning).
 * - Never displays "Saved" before server HTTP 200/201 confirmation.
 * - Preserves edits on failed saves with Retry, prevents duplicate creates via `action_id`,
 *   restores confirmed position + shows unsaved-move Retry on failed drag-saves, and
 *   surfaces concurrent 409 conflicts without silently overwriting another session.
 */
(function () {
    'use strict';

    const shell = document.getElementById('cnmWpShell');
    if (!shell) {
        return;
    }

    const plannerStatus = shell.getAttribute('data-planner-status') || 'ok';
    const studentId = parseInt(shell.getAttribute('data-student-id') || '0', 10) || 0;
    const canEdit = shell.getAttribute('data-can-edit') === '1';
    const isParentView = shell.getAttribute('data-is-parent-view') === '1';
    const restBaseUrl = (shell.getAttribute('data-rest-base-url') || '').replace(/\/+$/, '');
    const restNonce = shell.getAttribute('data-rest-nonce') || '';
    const RECOVERY_STORAGE_KEY = 'cnm_wp_recovery_v1_u' + String(studentId);
    const DAYS_OF_WEEK = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    const DAY_SHORT_MAP = {
        Monday: 'Mon',
        Tuesday: 'Tue',
        Wednesday: 'Wed',
        Thursday: 'Thu',
        Friday: 'Fri',
        Saturday: 'Sat',
        Sunday: 'Sun'
    };

    // ─── Mobile Navigation Drawer (Accessible Escape & Focus Return) ───
    const navMenuBtn = document.getElementById('cnmRhMenuBtn');
    const navDrawer = document.getElementById('cnmRhNavDrawer');
    const navCloseBtn = document.getElementById('cnmRhDrawerCloseBtn');
    const navBackdrop = document.getElementById('cnmRhBackdrop');

    function openMobileNav() {
        if (!navDrawer) return;
        navDrawer.classList.add('is-open');
        if (navBackdrop) navBackdrop.classList.add('is-open');
        if (navMenuBtn) navMenuBtn.setAttribute('aria-expanded', 'true');
        if (navCloseBtn) navCloseBtn.focus();
    }

    function closeMobileNav(restoreFocus) {
        if (!navDrawer || !navDrawer.classList.contains('is-open')) return;
        navDrawer.classList.remove('is-open');
        if (navBackdrop) navBackdrop.classList.remove('is-open');
        if (navMenuBtn) {
            navMenuBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) navMenuBtn.focus();
        }
    }

    if (navMenuBtn) navMenuBtn.addEventListener('click', openMobileNav);
    if (navCloseBtn) navCloseBtn.addEventListener('click', function () { closeMobileNav(true); });
    if (navBackdrop) navBackdrop.addEventListener('click', function () { closeMobileNav(true); });

    const initialDataEl = document.getElementById('cnmWpInitialData');
    if (plannerStatus !== 'ok' || !initialDataEl) {
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') closeMobileNav(true);
        });
        return;
    }

    let initialVm = null;
    try {
        initialVm = JSON.parse(initialDataEl.textContent || '{}');
    } catch (e) {
        console.error('[WeeklyPlanner] Failed to parse initial data JSON:', e);
        return;
    }

    const state = {
        viewModel: initialVm,
        revision: typeof initialVm.revision === 'number' ? initialVm.revision : 0,
        selectedDate: (initialVm.week && initialVm.week.selected_date) ? initialVm.week.selected_date : '',
        desktopViewMode: 'week', // 'week' | 'list'
        fullDayRange: !!(initialVm.calendar_grid && initialVm.calendar_grid.is_full_day_range),
        tasksById: {},
        suggestionsById: {},
        drawerMode: 'create', // 'create' | 'edit' | 'suggestion'
        editingTask: null,
        suggestionMeta: null,
        lastTriggerEl: null,
        failedSaveRecord: null,      // { endpoint, payload, description }
        pendingConflictRecord: null, // { endpoint, payload, description }
        unsavedMove: null,           // { taskId, title, payload, targetLabel }
        undoRecord: null,            // { taskId, title, snapshot }
        dragTaskId: null,
        dragDuration: 60,
        inFlight: false
    };

    function generateActionId() {
        return 'wp_act_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 9);
    }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function minutesToHm(mins) {
        const clamped = Math.max(0, Math.min(1440, Math.round(mins)));
        if (clamped === 1440) return '24:00';
        const h = Math.floor(clamped / 60);
        const m = clamped % 60;
        return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
    }

    function parseTimeHmToMinutes(hmStr) {
        const clean = String(hmStr || '').trim();
        const m = /^([01]?\d|2[0-3]):([0-5]\d)$/.exec(clean);
        if (!m) return null;
        return parseInt(m[1], 10) * 60 + parseInt(m[2], 10);
    }

    function validateTimedBlockFitsWithinDay(isUnscheduled, isFlexible, isUntimed, startTimeHm, durationMins) {
        if (isUnscheduled || isFlexible || isUntimed) return null;
        const dur = typeof durationMins === 'number' ? durationMins : parseInt(String(durationMins || '0'), 10);
        if (!dur || dur <= 0) return null;
        const startMin = parseTimeHmToMinutes(startTimeHm);
        if (startMin === null) return null;
        if (startMin + dur > 1440) {
            const maxDur = Math.max(0, 1440 - startMin);
            const latestStartMin = Math.max(0, 1440 - dur);
            const latestStartHm = minutesToHm(latestStartMin);
            const overflowHm = minutesToHm((startMin + dur) - 1440);
            return (
                'Study blocks cannot cross midnight (' + startTimeHm + ' for ' + dur +
                ' min would end at ' + overflowHm + ' the next day). Choose an earlier start time (up to ' +
                latestStartHm + '), shorten the duration to ' + maxDur + ' min or less, or split the block across two days.'
            );
        }
        return null;
    }

    function rebuildIndexes() {
        const vm = state.viewModel || {};
        const map = {};
        (vm.week_days || []).forEach(function (wd) {
            (wd.blocks || []).forEach(function (blk) {
                if (blk && blk.id) map[String(blk.id)] = blk;
            });
            (wd.timed_blocks || []).forEach(function (blk) {
                if (blk && blk.id) map[String(blk.id)] = blk;
            });
            (wd.flexible_blocks || []).forEach(function (blk) {
                if (blk && blk.id) map[String(blk.id)] = blk;
            });
        });
        (vm.unscheduled_tasks || []).forEach(function (blk) {
            if (blk && blk.id) map[String(blk.id)] = blk;
        });
        (vm.unfinished_earlier_tasks || []).forEach(function (blk) {
            if (blk && blk.id && !map[String(blk.id)]) map[String(blk.id)] = blk;
        });
        state.tasksById = map;

        const sugMap = {};
        (vm.suggestions || []).forEach(function (s) {
            if (s && s.suggestion_id) sugMap[String(s.suggestion_id)] = s;
        });
        state.suggestionsById = sugMap;
    }

    rebuildIndexes();

    // ─── Status Pill & Local Recovery Helpers ───
    const statusPill = document.getElementById('cnmWpSaveStatusPill');
    const statusText = document.getElementById('cnmWpSaveStatusText');

    function setGlobalStatus(mode, message) {
        if (!statusPill || !statusText) return;
        statusPill.classList.remove('cnm-wp-status-pill--saving', 'cnm-wp-status-pill--error');
        if (mode === 'saving') {
            statusPill.classList.add('cnm-wp-status-pill--saving');
        } else if (mode === 'error') {
            statusPill.classList.add('cnm-wp-status-pill--error');
        }
        statusText.textContent = message;
    }

    function persistRecoveryRecord(rec) {
        state.failedSaveRecord = rec;
        try {
            if (rec) {
                window.localStorage.setItem(RECOVERY_STORAGE_KEY, JSON.stringify(rec));
            } else {
                window.localStorage.removeItem(RECOVERY_STORAGE_KEY);
            }
        } catch (e) {
            // Storage unavailable
        }
        renderRecoveryBanner();
    }

    function loadPersistedRecoveryRecord() {
        try {
            const raw = window.localStorage.getItem(RECOVERY_STORAGE_KEY);
            if (!raw) return;
            const parsed = JSON.parse(raw);
            if (parsed && parsed.endpoint && parsed.payload) {
                state.failedSaveRecord = parsed;
                renderRecoveryBanner();
            }
        } catch (e) {
            // Ignore malformed storage
        }
    }

    function renderRecoveryBanner() {
        const banner = document.getElementById('cnmWpRecoveryBanner');
        const detail = document.getElementById('cnmWpRecoveryDetail');
        if (!banner) return;
        if (!state.failedSaveRecord) {
            banner.hidden = true;
            return;
        }
        banner.hidden = false;
        if (detail) {
            detail.textContent = state.failedSaveRecord.description || 'Your unsaved edits are preserved locally. Retry when ready.';
        }
    }

    function renderUnsavedMoveBanner() {
        const banner = document.getElementById('cnmWpUnsavedMoveBanner');
        const detail = document.getElementById('cnmWpUnsavedMoveDetail');
        if (!banner) return;
        if (!state.unsavedMove) {
            banner.hidden = true;
            return;
        }
        banner.hidden = false;
        if (detail) {
            detail.textContent = 'Unsaved move for "' + state.unsavedMove.title + '" → ' + state.unsavedMove.targetLabel + '. Confirmed schedule position is shown below.';
        }
    }

    function renderConflictBanner() {
        const banner = document.getElementById('cnmWpConflictBanner');
        const applyBtn = document.getElementById('cnmWpConflictApplyBtn');
        if (!banner) return;
        if (!state.pendingConflictRecord) {
            banner.hidden = true;
            return;
        }
        banner.hidden = false;
        if (applyBtn) {
            applyBtn.hidden = !state.pendingConflictRecord.payload;
        }
    }

    function renderUndoToast() {
        const toast = document.getElementById('cnmWpUndoToast');
        const txt = document.getElementById('cnmWpUndoText');
        if (!toast) return;
        if (!state.undoRecord) {
            toast.hidden = true;
            return;
        }
        toast.hidden = false;
        if (txt) {
            txt.textContent = 'Removed "' + state.undoRecord.title + '" from your weekly plan.';
        }
    }

    // ─── Authoritative REST Client ───
    async function apiRequest(method, subPath, payloadOrQuery) {
        let url = restBaseUrl + (subPath || '');
        const headers = {
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce
        };
        const fetchOpts = {
            method: method,
            headers: headers,
            credentials: 'same-origin'
        };

        if (method === 'GET') {
            const params = new URLSearchParams();
            if (isParentView && studentId > 0) {
                params.set('student_id', String(studentId));
            }
            if (payloadOrQuery && typeof payloadOrQuery === 'object') {
                Object.keys(payloadOrQuery).forEach(function (k) {
                    const v = payloadOrQuery[k];
                    if (v !== undefined && v !== null && v !== '') {
                        params.set(k, String(v));
                    }
                });
            }
            const qs = params.toString();
            if (qs) {
                url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
            }
        } else {
            headers['Content-Type'] = 'application/json';
            const bodyObj = Object.assign({}, payloadOrQuery || {});
            if (state.viewModel && state.viewModel.week) {
                bodyObj.view_week = state.viewModel.week.active_week_key;
            }
            if (state.selectedDate) {
                bodyObj.view_date = state.selectedDate;
            }
            if (state.fullDayRange) {
                bodyObj.view_full_day = 1;
            }
            fetchOpts.body = JSON.stringify(bodyObj);
        }

        const response = await window.fetch(url, fetchOpts);
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        return {
            ok: response.ok,
            status: response.status,
            data: data
        };
    }

    function syncUrlParams() {
        if (!window.history || !window.history.replaceState || !state.viewModel || !state.viewModel.week) {
            return;
        }
        const url = new URL(window.location.href);
        url.searchParams.set('week', state.viewModel.week.active_week_key);
        if (state.selectedDate) {
            url.searchParams.set('date', state.selectedDate);
        }
        if (state.fullDayRange) {
            url.searchParams.set('full_day', '1');
        } else {
            url.searchParams.delete('full_day');
        }
        window.history.replaceState({}, '', url.toString());
    }

    function applyNewViewModel(newVm) {
        if (!newVm || typeof newVm !== 'object') return;
        state.viewModel = newVm;
        if (typeof newVm.revision === 'number') {
            state.revision = newVm.revision;
        }
        if (newVm.week && newVm.week.selected_date) {
            const days = (newVm.week_days || []).map(function (d) { return d.date; });
            if (!state.selectedDate || days.indexOf(state.selectedDate) === -1) {
                state.selectedDate = newVm.week.selected_date;
            }
        }
        if (newVm.calendar_grid) {
            state.fullDayRange = !!newVm.calendar_grid.is_full_day_range;
        }
        rebuildIndexes();
        renderAll();
        syncUrlParams();
    }

    // ─── Full Reactive DOM Renderer ───
    function renderAll() {
        const vm = state.viewModel;
        if (!vm) return;

        renderHeaderAndCapacity(vm);
        renderUnfinishedSection(vm);
        renderDesktopWeekCalendar(vm);
        renderDesktopListView(vm);
        renderUnscheduledSections(vm);
        renderBlueprintAndSuggestions(vm);
        renderMobileAgenda(vm);
    }

    function renderHeaderAndCapacity(vm) {
        const week = vm.week || {};
        const prevBtn = document.getElementById('cnmWpPrevWeekBtn');
        const nextBtn = document.getElementById('cnmWpNextWeekBtn');
        const thisBtn = document.getElementById('cnmWpThisWeekBtn');
        const rangeLbl = document.getElementById('cnmWpWeekRangeLabel');
        const fullDayBtn = document.getElementById('cnmWpToggleFullDayBtn');

        if (prevBtn) prevBtn.setAttribute('data-target-week', week.prev_week_key || '');
        if (nextBtn) nextBtn.setAttribute('data-target-week', week.next_week_key || '');
        if (thisBtn) thisBtn.setAttribute('data-this-week', week.this_week_key || '');
        if (rangeLbl) rangeLbl.textContent = week.range_label || '';
        if (fullDayBtn) {
            fullDayBtn.setAttribute('aria-pressed', state.fullDayRange ? 'true' : 'false');
            fullDayBtn.textContent = state.fullDayRange ? 'Compact hours' : 'Full day (06:00–23:00)';
        }

        const cap = vm.capacity || {};
        const avail = cap.available_study_time || {};
        const alloc = cap.time_allocated || {};
        const buf = cap.buffer || {};
        const unalloc = cap.unallocated_time || {};
        const comp = cap.reported_completed || {};
        const rec = cap.recorded_study_time || {};
        const conflicts = cap.conflicts || {};

        const elAvailVal = document.getElementById('cnmWpCapAvailVal');
        const elAvailSub = document.getElementById('cnmWpCapAvailSub');
        if (elAvailVal) elAvailVal.textContent = avail.label || 'Not set';
        if (elAvailSub) elAvailSub.textContent = avail.sublabel || 'Your chosen weekly self-study budget';

        const elAllocVal = document.getElementById('cnmWpCapAllocVal');
        const elAllocSub = document.getElementById('cnmWpCapAllocSub');
        if (elAllocVal) elAllocVal.textContent = alloc.label || '0h';
        if (elAllocSub) {
            const cnt = alloc.scheduled_blocks_count || 0;
            let html = 'Across ' + cnt + ' scheduled ' + (cnt === 1 ? 'block' : 'blocks') + '.';
            if (alloc.untimed_note) {
                html += ' <span style="color:var(--rh-attention-text); font-weight:600;">' + escapeHtml(alloc.untimed_note) + '</span>';
            }
            elAllocSub.innerHTML = html;
        }

        const elUnallocVal = document.getElementById('cnmWpCapUnallocVal');
        const elUnallocName = document.getElementById('cnmWpCapUnallocName');
        if (elUnallocVal && elUnallocName) {
            if (unalloc.is_overallocated) {
                elUnallocVal.textContent = '+' + (unalloc.overallocated_label || '0h');
                elUnallocVal.classList.add('cnm-wp-cap-metric__val--overload');
                elUnallocName.textContent = 'Over study budget';
                elUnallocName.style.color = 'var(--rh-danger-text)';
            } else {
                elUnallocVal.textContent = unalloc.label || '—';
                elUnallocVal.classList.remove('cnm-wp-cap-metric__val--overload');
                elUnallocName.textContent = 'Unallocated time';
                elUnallocName.style.color = '';
            }
        }

        const elBufVal = document.getElementById('cnmWpCapBufferVal');
        if (elBufVal) elBufVal.textContent = buf.label || '0h';

        const elCompVal = document.getElementById('cnmWpCapCompletedVal');
        if (elCompVal) elCompVal.textContent = comp.label || '0 of 0 blocks';

        const elRecVal = document.getElementById('cnmWpCapRecordedVal');
        if (elRecVal) elRecVal.textContent = rec.label || '0m recorded';

        const barFill = document.getElementById('cnmWpAllocationBarFill');
        const barBuffer = document.getElementById('cnmWpAllocationBarBuffer');
        const barMeta = document.getElementById('cnmWpAllocationBarMeta');
        const barTrack = barFill ? barFill.parentElement : null;

        const fillPct = typeof alloc.bar_fill_pct === 'number' ? alloc.bar_fill_pct : 0;
        const ratioPct = typeof alloc.ratio_pct === 'number' ? alloc.ratio_pct : null;
        const bufPct = typeof buf.ratio_pct === 'number' ? buf.ratio_pct : 0;

        if (barFill) {
            barFill.style.width = fillPct + '%';
            barFill.setAttribute('data-fill-pct', String(fillPct));
            barFill.setAttribute('data-ratio-pct', ratioPct !== null ? String(ratioPct) : '');
            barFill.classList.toggle('is-overallocated', !!unalloc.is_overallocated);
        }
        if (barBuffer) {
            barBuffer.style.width = bufPct + '%';
        }
        if (barTrack) {
            barTrack.setAttribute('aria-valuenow', String(fillPct));
        }
        if (barMeta) {
            if (avail.is_set && ratioPct !== null) {
                let metaTxt = (alloc.label || '0h') + ' of ' + (avail.label || '0h') + ' study budget (' + ratioPct + '%)';
                if ((buf.minutes || 0) > 0) {
                    metaTxt += ' · +' + (buf.label || '') + ' buffer reserved';
                }
                barMeta.textContent = metaTxt;
            } else {
                barMeta.textContent = (alloc.label || '0h') + ' scheduled · Set weekly study budget to track allocation ratio';
            }
        }

        const elOpenStmt = document.getElementById('cnmWpOpenWindowStatement');
        const elCommStmt = document.getElementById('cnmWpCommitmentStatement');
        if (elOpenStmt && avail.open_window_statement) elOpenStmt.textContent = avail.open_window_statement;
        if (elCommStmt) elCommStmt.textContent = avail.fixed_commitment_statement || '';

        const conflictBadge = document.getElementById('cnmWpConflictSummaryBadge');
        const ovCnt = conflicts.overlap_count || 0;
        const winCnt = conflicts.window_count || 0;
        if (conflictBadge) {
            if (ovCnt + winCnt > 0) {
                conflictBadge.hidden = false;
                conflictBadge.textContent = ovCnt + ' overlap · ' + winCnt + ' outside-window';
            } else {
                conflictBadge.hidden = true;
            }
        }
    }

    function renderUnfinishedSection(vm) {
        const sec = document.getElementById('cnmWpUnfinishedSection');
        const cntEl = document.getElementById('cnmWpUnfinishedCount');
        const listEl = document.getElementById('cnmWpUnfinishedList');
        const items = vm.unfinished_earlier_tasks || [];
        if (!sec || !listEl) return;

        if (!items.length) {
            sec.hidden = true;
            listEl.innerHTML = '';
            return;
        }
        sec.hidden = false;
        if (cntEl) cntEl.textContent = String(items.length);

        listEl.innerHTML = items.map(function (t) {
            let btns = '<button type="button" class="cnm-wp-btn" data-wp-open-task="' + escapeHtml(t.id) + '">Open task</button>';
            if (canEdit) {
                btns += '<button type="button" class="cnm-wp-btn cnm-wp-btn--gold" data-wp-move-task="' + escapeHtml(t.id) + '">Reschedule</button>';
                btns += '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-unschedule-task="' + escapeHtml(t.id) + '">Return to unscheduled</button>';
            }
            return (
                '<div class="cnm-wp-unfinished-item" data-unfinished-task-id="' + escapeHtml(t.id) + '">' +
                    '<div>' +
                        '<strong>' + escapeHtml(t.title) + '</strong>' +
                        '<span style="font-size:12.5px; color:var(--rh-muted); margin-left:6px;">' +
                            escapeHtml(t.subject) + ' &middot; Originally ' + escapeHtml(t.scheduled_date) + ' &middot; ' + escapeHtml(t.duration_formatted) +
                        '</span>' +
                    '</div>' +
                    '<div class="cnm-wp-banner__actions">' + btns + '</div>' +
                '</div>'
            );
        }).join('');
    }

    function renderDesktopWeekCalendar(vm) {
        const weekCard = document.getElementById('cnmWpWeekCalendarCard');
        const listCard = document.getElementById('cnmWpDesktopListView');
        const tabWeek = document.getElementById('cnmWpTabWeekBtn');
        const tabList = document.getElementById('cnmWpTabListBtn');

        if (tabWeek && tabList) {
            const isWeek = state.desktopViewMode === 'week';
            tabWeek.classList.toggle('is-active', isWeek);
            tabWeek.setAttribute('aria-selected', isWeek ? 'true' : 'false');
            tabList.classList.toggle('is-active', !isWeek);
            tabList.setAttribute('aria-selected', !isWeek ? 'true' : 'false');
            if (weekCard) weekCard.hidden = !isWeek;
            if (listCard) listCard.hidden = isWeek;
        }

        const headerEl = document.getElementById('cnmWpCalHeader');
        const flexRow = document.getElementById('cnmWpCalFlexRow');
        const calBody = document.getElementById('cnmWpCalBody');
        if (!headerEl || !calBody) return;

        const days = vm.week_days || [];
        const grid = vm.calendar_grid || {};
        const gridHeightPx = grid.total_height_px || 1170;
        const ticks = grid.ticks || [];

        // 1. Header columns
        let headerHtml = '<div class="cnm-wp-cal-corner">Time</div>';
        days.forEach(function (wDay) {
            const isSel = wDay.date === state.selectedDate;
            const cls = 'cnm-wp-cal-day-head' + (wDay.is_today ? ' is-today' : '') + (isSel ? ' is-selected' : '');
            const addBtn = canEdit
                ? '<button type="button" class="cnm-wp-cal-day-add-btn" data-wp-add-on-day="' + escapeHtml(wDay.date) + '" data-suggested-start="' + escapeHtml(wDay.suggested_start_time || '16:00') + '" aria-label="Add study block on ' + escapeHtml(wDay.full_day_label) + '">+</button>'
                : '';
            const untimedSuffix = wDay.untimed_count ? (' · ' + wDay.untimed_count + ' untimed') : '';
            headerHtml += (
                '<div class="' + cls + '" data-day-header="' + escapeHtml(wDay.date) + '">' +
                    '<div class="cnm-wp-cal-day-head__top">' +
                        '<button type="button" class="cnm-wp-cal-day-select-btn" data-wp-select-day="' + escapeHtml(wDay.date) + '" aria-label="Select ' + escapeHtml(wDay.full_day_label) + '">' +
                            '<span class="cnm-wp-cal-day-name">' + escapeHtml(wDay.day_short) + '</span>' +
                            '<span class="cnm-wp-cal-day-date">' + escapeHtml(wDay.header_date_label) + '</span>' +
                        '</button>' +
                        addBtn +
                    '</div>' +
                    '<div class="cnm-wp-cal-day-alloc' + (wDay.has_daily_overload ? ' is-overloaded' : '') + '">' +
                        escapeHtml(wDay.allocated_label) + ' allocated' + escapeHtml(untimedSuffix) +
                    '</div>' +
                '</div>'
            );
        });
        headerEl.innerHTML = headerHtml;

        // 2. Flexible / Duration-needed lane
        const anyFlex = days.some(function (d) { return (d.flexible_blocks || []).length > 0; });
        if (flexRow) {
            flexRow.hidden = !anyFlex;
            if (anyFlex) {
                let flexHtml = '<div class="cnm-wp-cal-flex-label">Flexible / Untimed</div>';
                days.forEach(function (wDay) {
                    const chips = (wDay.flexible_blocks || []).map(function (fb) {
                        return (
                            '<button type="button" class="cnm-wp-flex-chip" data-wp-open-task="' + escapeHtml(fb.id) + '" data-task-id="' + escapeHtml(fb.id) + '" title="' + escapeHtml(fb.title + ' (' + fb.duration_formatted + ')') + '">' +
                                '<span class="cnm-wp-flex-chip__title">' + escapeHtml(fb.title) + '</span>' +
                                '<span class="cnm-wp-flex-chip__meta">' + escapeHtml(fb.subject) + ' &middot; ' + escapeHtml(fb.duration_formatted) + '</span>' +
                            '</button>'
                        );
                    }).join('');
                    flexHtml += '<div class="cnm-wp-cal-flex-cell" data-flex-day="' + escapeHtml(wDay.date) + '">' + chips + '</div>';
                });
                flexRow.innerHTML = flexHtml;
            }
        }

        // 3. Timed grid body
        calBody.setAttribute('data-grid-start-minutes', String(grid.start_minutes || 480));
        calBody.setAttribute('data-grid-end-minutes', String(grid.end_minutes || 1260));
        calBody.setAttribute('data-px-per-minute', String(grid.px_per_minute || 1.5));

        const axisTicksHtml = ticks.map(function (tick, idx) {
            if (!tick.is_hour && ticks.length > 16) return '';
            let cls = 'cnm-wp-cal-time-tick';
            if (idx === 0) cls += ' cnm-wp-cal-time-tick--first';
            else if (idx === ticks.length - 1) cls += ' cnm-wp-cal-time-tick--last';
            return '<span class="' + cls + '" style="top:' + tick.top_px + 'px;">' + escapeHtml(tick.label) + '</span>';
        }).join('');

        const gridlinesHtml = ticks.map(function (tick) {
            return '<div class="cnm-wp-cal-gridline' + (tick.is_hour ? ' cnm-wp-cal-gridline--hour' : '') + '" style="top:' + tick.top_px + 'px;"></div>';
        }).join('');

        let colsHtml = '<div class="cnm-wp-cal-time-axis" id="cnmWpCalTimeAxis" style="height:' + gridHeightPx + 'px;">' + axisTicksHtml + '</div>';

        days.forEach(function (wDay) {
            const unavailHtml = (wDay.unavailable_segments || []).map(function (seg) {
                return '<div class="cnm-wp-cal-unavail-seg" style="top:' + seg.top_px + 'px; height:' + seg.height_px + 'px;"></div>';
            }).join('');

            const openHtml = (wDay.open_windows || []).map(function (ow) {
                return '<div class="cnm-wp-cal-open-seg" style="top:' + ow.top_px + 'px; height:' + ow.height_px + 'px;"></div>';
            }).join('');

            const fixedHtml = (wDay.fixed_commitments || []).map(function (fc) {
                const fcTitleAttr = fc.start_time + '–' + fc.end_time + ' · ' + fc.title + ' · Fixed commitment';
                return (
                    '<div class="cnm-wp-cal-fixed" data-fixed-commitment-id="' + escapeHtml(fc.id) + '" data-start-minutes="' + fc.start_minutes + '" data-duration-minutes="' + fc.duration + '" style="top:' + fc.top_px + 'px; height:' + fc.height_px + 'px;" title="' + escapeHtml(fcTitleAttr) + '">' +
                        '<span class="cnm-wp-cal-fixed__time">' + escapeHtml(fc.start_time) + ' – ' + escapeHtml(fc.end_time) + '</span>' +
                        '<span class="cnm-wp-cal-fixed__title">' + escapeHtml(fc.title) + ' &middot; Fixed</span>' +
                    '</div>'
                );
            }).join('');

            const blocksHtml = (wDay.timed_blocks || []).map(function (tb) {
                const laneCount = Math.max(1, parseInt(tb.lane_count || 1, 10));
                const laneIndex = Math.max(0, parseInt(tb.lane_index || 0, 10));
                const leftCss = laneCount > 1 ? ('calc(' + laneIndex + ' * (100% / ' + laneCount + ') + 2px)') : '3px';
                const widthCss = laneCount > 1 ? ('calc((100% / ' + laneCount + ') - 4px)') : 'calc(100% - 6px)';
                const subjKey = tb.subject_key || 'general';
                let cls = 'cnm-wp-cal-block cnm-wp-cal-block--' + subjKey;
                if (tb.has_overlap_conflict) cls += ' is-conflict-overlap';
                else if (tb.has_window_conflict) cls += ' is-conflict-window';

                const fullAria = tb.title + ', ' + tb.subject + ', ' + tb.start_time + ' to ' + tb.end_time + ', ' + tb.duration_formatted + ', ' + (tb.is_completed ? 'Reported complete' : 'Planned');
                let conflictTag = '';
                if (tb.has_overlap_conflict) {
                    conflictTag = '<span class="cnm-wp-conflict-tag">Overlap</span>';
                } else if (tb.has_window_conflict) {
                    conflictTag = '<span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>';
                }

                return (
                    '<button type="button" class="' + escapeHtml(cls) + '"' +
                        (canEdit ? ' draggable="true"' : '') +
                        ' data-wp-open-task="' + escapeHtml(tb.id) + '"' +
                        ' data-task-id="' + escapeHtml(tb.id) + '"' +
                        ' data-scheduled-date="' + escapeHtml(wDay.date) + '"' +
                        ' data-start-time="' + escapeHtml(tb.start_time) + '"' +
                        ' data-start-minutes="' + tb.start_minutes + '"' +
                        ' data-duration-minutes="' + tb.duration + '"' +
                        ' data-lane-index="' + laneIndex + '"' +
                        ' data-lane-count="' + laneCount + '"' +
                        ' style="top:' + tb.top_px + 'px; height:' + tb.height_px + 'px; left:' + leftCss + '; width:' + widthCss + ';"' +
                        ' title="' + escapeHtml(fullAria) + '"' +
                        ' aria-label="' + escapeHtml(fullAria) + '">' +
                        '<span class="cnm-wp-cal-block__top"><span>' + escapeHtml(tb.start_time) + ' – ' + escapeHtml(tb.end_time) + '</span><span aria-hidden="true">&#8942;</span></span>' +
                        '<span class="cnm-wp-cal-block__subj">' + escapeHtml(tb.subject) + '</span>' +
                        '<span class="cnm-wp-cal-block__title">' + escapeHtml(tb.title) + '</span>' +
                        '<span class="cnm-wp-cal-block__dur">' + escapeHtml(tb.duration_formatted) + '</span>' +
                        conflictTag +
                        '<span class="cnm-wp-cal-block__status ' + (tb.is_completed ? 'cnm-wp-cal-block__status--done' : 'cnm-wp-cal-block__status--planned') + '">' +
                            (tb.is_completed ? '✓ Reported complete' : '○ Planned') +
                        '</span>' +
                    '</button>'
                );
            }).join('');

            colsHtml += (
                '<div class="cnm-wp-cal-day-col' + (wDay.is_today ? ' is-today' : '') + '" data-cal-day="' + escapeHtml(wDay.date) + '" style="height:' + gridHeightPx + 'px;">' +
                    gridlinesHtml +
                    unavailHtml +
                    openHtml +
                    fixedHtml +
                    blocksHtml +
                '</div>'
            );
        });

        calBody.innerHTML = colsHtml;
        attachCalendarDragDropHandlers();
    }

    function renderDesktopListView(vm) {
        const listEl = document.getElementById('cnmWpDesktopListView');
        if (!listEl) return;
        const days = vm.week_days || [];

        listEl.innerHTML = days.map(function (wDay) {
            const items = wDay.agenda_items || [];
            const addBtn = canEdit
                ? '<button type="button" class="cnm-wp-btn" data-wp-add-on-day="' + escapeHtml(wDay.date) + '" data-suggested-start="' + escapeHtml(wDay.suggested_start_time || '16:00') + '">+ Add on ' + escapeHtml(wDay.day_short) + '</button>'
                : '';

            let rowsHtml = '';
            if (!items.length) {
                rowsHtml = '<div style="font-size:13.5px; color:var(--rh-muted);">No blocks scheduled on ' + escapeHtml(wDay.full_day_label) + '.</div>';
            } else {
                rowsHtml = '<div style="display:flex; flex-direction:column; gap:8px;">' + items.map(function (item) {
                    if (item.item_kind === 'fixed_commitment') {
                        return (
                            '<div class="cnm-wp-unscheduled-item" style="background:rgba(51,65,85,0.45); border-color:#64748B;">' +
                                '<div><strong>' + escapeHtml(item.title) + ' &middot; Fixed</strong><div style="font-size:12.5px; color:var(--rh-muted);">' + escapeHtml(item.start_time) + ' – ' + escapeHtml(item.end_time) + ' &middot; ' + item.duration + ' min</div></div>' +
                            '</div>'
                        );
                    }
                    const timeStr = item.start_time ? (item.start_time + (item.end_time ? (' – ' + item.end_time) : '')) : 'Flexible time';
                    const durHtml = item.is_untimed
                        ? '<span class="cnm-wp-duration-needed-pill">Duration needed</span>'
                        : '<span>' + escapeHtml(item.duration_formatted) + '</span>';
                    let actions = '<button type="button" class="cnm-wp-btn" data-wp-open-task="' + escapeHtml(item.id) + '">Open task</button>';
                    if (canEdit) {
                        actions += '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-move-task="' + escapeHtml(item.id) + '">Move / Reschedule</button>';
                    }
                    return (
                        '<div class="cnm-wp-unscheduled-item" data-list-task-id="' + escapeHtml(item.id) + '">' +
                            '<div class="cnm-wp-unscheduled-item__info">' +
                                '<div class="cnm-wp-unscheduled-item__title">' + escapeHtml(item.title) + '</div>' +
                                '<div class="cnm-wp-unscheduled-item__meta">' +
                                    '<span>' + escapeHtml(timeStr) + '</span> &middot; ' +
                                    '<span>' + escapeHtml(item.subject) + '</span> &middot; ' +
                                    durHtml + ' &middot; ' +
                                    '<span>' + escapeHtml(item.source_label || 'Weekly Planner') + '</span>' +
                                '</div>' +
                            '</div>' +
                            '<div class="cnm-wp-banner__actions">' + actions + '</div>' +
                        '</div>'
                    );
                }).join('') + '</div>';
            }

            return (
                '<section class="cnm-wp-list-day-card">' +
                    '<div class="cnm-wp-list-day-head">' +
                        '<div><strong>' + escapeHtml(wDay.full_day_label) + '</strong> <span style="color:var(--rh-muted); font-size:13px; margin-left:8px;">' + escapeHtml(wDay.allocated_label) + ' allocated</span></div>' +
                        addBtn +
                    '</div>' +
                    rowsHtml +
                '</section>'
            );
        }).join('');
    }

    function renderUnscheduledSections(vm) {
        const items = vm.unscheduled_tasks || [];
        const cntEl = document.getElementById('cnmWpUnscheduledCount');
        const listEl = document.getElementById('cnmWpUnscheduledList');
        const mobCntEl = document.getElementById('cnmWpMobileUnschedCount');
        const mobListEl = document.getElementById('cnmWpMobileUnscheduledList');

        if (cntEl) cntEl.textContent = String(items.length);
        if (mobCntEl) mobCntEl.textContent = String(items.length);

        if (listEl) {
            if (!items.length) {
                listEl.innerHTML = '<div style="font-size:13.5px; color:var(--rh-muted); padding:6px 2px;">No unscheduled tasks waiting right now. You can park tasks here without affecting allocated study time.</div>';
            } else {
                listEl.innerHTML = items.map(function (u) {
                    const durHtml = u.is_untimed
                        ? '<span class="cnm-wp-duration-needed-pill">Duration needed</span>'
                        : '<span>' + escapeHtml(u.duration_formatted) + '</span>';
                    let btns = '';
                    if (canEdit) {
                        btns += '<button type="button" class="cnm-wp-btn" data-wp-move-task="' + escapeHtml(u.id) + '">Choose a time &rarr;</button>';
                    }
                    btns += '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-open-task="' + escapeHtml(u.id) + '" aria-label="Open details for ' + escapeHtml(u.title) + '">&#8942; More</button>';
                    return (
                        '<div class="cnm-wp-unscheduled-item" data-unscheduled-task-id="' + escapeHtml(u.id) + '"' + (canEdit ? ' draggable="true"' : '') + '>' +
                            '<div class="cnm-wp-unscheduled-item__info">' +
                                '<div class="cnm-wp-unscheduled-item__title">' + escapeHtml(u.title) + '</div>' +
                                '<div class="cnm-wp-unscheduled-item__meta">' +
                                    '<span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--' + escapeHtml(u.subject_key || 'general') + '">' +
                                        '<span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>' + escapeHtml(u.subject) +
                                    '</span>' +
                                    durHtml +
                                    '<span>&middot; ' + escapeHtml(u.source_label || 'Weekly Planner') + '</span>' +
                                '</div>' +
                            '</div>' +
                            '<div class="cnm-wp-banner__actions">' + btns + '</div>' +
                        '</div>'
                    );
                }).join('');
            }
        }

        if (mobListEl) {
            if (!items.length) {
                mobListEl.innerHTML = '<div style="font-size:13.5px; color:var(--rh-muted);">No unscheduled tasks.</div>';
            } else {
                mobListEl.innerHTML = items.map(function (u) {
                    let btns = '';
                    if (canEdit) {
                        btns += '<button type="button" class="cnm-wp-btn" data-wp-move-task="' + escapeHtml(u.id) + '">Choose a time &rarr;</button>';
                    }
                    btns += '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-open-task="' + escapeHtml(u.id) + '">Open</button>';
                    return (
                        '<div class="cnm-wp-unscheduled-item">' +
                            '<div class="cnm-wp-unscheduled-item__info">' +
                                '<div class="cnm-wp-unscheduled-item__title">' + escapeHtml(u.title) + '</div>' +
                                '<div class="cnm-wp-unscheduled-item__meta"><span>' + escapeHtml(u.subject) + '</span><span>&middot; ' + escapeHtml(u.duration_formatted) + '</span></div>' +
                            '</div>' +
                            '<div class="cnm-wp-banner__actions">' + btns + '</div>' +
                        '</div>'
                    );
                }).join('');
            }
        }

        attachUnscheduledDragHandlers();
    }

    function renderBlueprintAndSuggestions(vm) {
        const sugs = vm.suggestions || [];
        const badgeEl = document.getElementById('cnmWpSuggestionsCountBadge');
        const listEl = document.getElementById('cnmWpSuggestionsList');
        const mobCntEl = document.getElementById('cnmWpMobileSugCount');
        const mobListEl = document.getElementById('cnmWpMobileSuggestionsList');

        if (badgeEl) badgeEl.textContent = String(sugs.length);
        if (mobCntEl) mobCntEl.textContent = String(sugs.length);

        if (listEl) {
            if (!sugs.length) {
                listEl.innerHTML = '<div style="font-size:13px; color:var(--rh-muted);">No unscheduled suggestions right now. Complete a Rank Snapshot chapter or Mock Autopsy to surface targeted recommendations.</div>';
            } else {
                listEl.innerHTML = sugs.map(function (s) {
                    const btn = canEdit
                        ? '<button type="button" class="cnm-wp-btn cnm-wp-btn--link" data-wp-review-suggestion="' + escapeHtml(s.suggestion_id) + '" style="padding:4px 8px;">Review &rarr;</button>'
                        : '';
                    return (
                        '<div class="cnm-wp-suggestion-card" data-suggestion-id="' + escapeHtml(s.suggestion_id) + '">' +
                            '<div class="cnm-wp-suggestion-card__title">' + escapeHtml(s.title) + '</div>' +
                            '<div class="cnm-wp-suggestion-card__source">' + escapeHtml(s.subject) + ' &middot; ' + escapeHtml(s.source_badge) + '</div>' +
                            '<div class="cnm-wp-suggestion-card__foot">' +
                                '<span style="font-size:12px; color:var(--rh-subtle);">' + (s.suggested_duration || 45) + ' min</span>' +
                                btn +
                            '</div>' +
                        '</div>'
                    );
                }).join('');
            }
        }

        if (mobListEl) {
            if (!sugs.length) {
                mobListEl.innerHTML = '<div style="font-size:13.5px; color:var(--rh-muted);">No suggestions right now.</div>';
            } else {
                mobListEl.innerHTML = sugs.map(function (s) {
                    const btn = canEdit
                        ? '<button type="button" class="cnm-wp-btn" data-wp-review-suggestion="' + escapeHtml(s.suggestion_id) + '">Review suggestion &rarr;</button>'
                        : '';
                    return (
                        '<div class="cnm-wp-suggestion-card">' +
                            '<div class="cnm-wp-suggestion-card__title">' + escapeHtml(s.title) + '</div>' +
                            '<div class="cnm-wp-suggestion-card__source">' + escapeHtml(s.subject) + ' &middot; ' + escapeHtml(s.source_badge) + '</div>' +
                            btn +
                        '</div>'
                    );
                }).join('');
            }
        }
    }

    function renderMobileAgenda(vm) {
        const stripEl = document.getElementById('cnmWpMobileDayStrip');
        const titleEl = document.getElementById('cnmWpMobileDayTitle');
        const allocEl = document.getElementById('cnmWpMobileDayAllocated');
        const cardsEl = document.getElementById('cnmWpMobileAgendaCards');

        const days = vm.week_days || [];
        let activeDay = days[0] || null;
        days.forEach(function (d) {
            if (d.date === state.selectedDate) activeDay = d;
        });

        if (stripEl) {
            stripEl.innerHTML = days.map(function (d) {
                const isSel = activeDay && d.date === activeDay.date;
                const cls = 'cnm-wp-mobile-day-pill' + (d.is_today ? ' is-today' : '') + (isSel ? ' is-selected' : '');
                return (
                    '<button type="button" role="tab" aria-selected="' + (isSel ? 'true' : 'false') + '" class="' + cls + '" data-wp-select-day="' + escapeHtml(d.date) + '">' +
                        '<span class="cnm-wp-mobile-day-pill__dow">' + escapeHtml(d.day_short) + '</span>' +
                        '<span class="cnm-wp-mobile-day-pill__num">' + escapeHtml(d.day_number) + '</span>' +
                    '</button>'
                );
            }).join('');
        }

        if (!activeDay) return;
        if (titleEl) titleEl.textContent = activeDay.full_day_label || 'Selected day';
        if (allocEl) {
            let txt = (activeDay.allocated_label || '0h') + ' allocated today';
            if (activeDay.untimed_count) {
                txt += ' · ' + activeDay.untimed_count + ' untimed';
            }
            allocEl.textContent = txt;
        }

        if (!cardsEl) return;
        const items = activeDay.agenda_items || [];
        if (!items.length) {
            cardsEl.innerHTML = (
                '<div class="cnm-wp-agenda-card">' +
                    '<p style="margin:0; color:var(--rh-muted); font-size:14.5px;">No study blocks or fixed commitments scheduled on ' + escapeHtml(activeDay.full_day_label) + '.</p>' +
                '</div>'
            );
            return;
        }

        cardsEl.innerHTML = items.map(function (mItem) {
            if (mItem.item_kind === 'fixed_commitment') {
                return (
                    '<div class="cnm-wp-agenda-card cnm-wp-agenda-card--fixed">' +
                        '<div class="cnm-wp-agenda-card__meta">' +
                            '<span>' + escapeHtml(mItem.start_time) + ' – ' + escapeHtml(mItem.end_time) + '</span>' +
                            '<span>' + mItem.duration + ' min</span>' +
                        '</div>' +
                        '<h3 class="cnm-wp-agenda-card__title">' + escapeHtml(mItem.title) + ' &middot; Fixed</h3>' +
                    '</div>'
                );
            }

            const timeLabel = mItem.start_time ? (mItem.start_time + (mItem.end_time ? (' – ' + mItem.end_time) : '')) : 'Flexible time';
            const durHtml = mItem.is_untimed
                ? '<span class="cnm-wp-duration-needed-pill">Duration needed</span>'
                : '<span>' + escapeHtml(mItem.duration_formatted) + '</span>';

            let conflictsHtml = '';
            if (mItem.has_overlap_conflict) {
                conflictsHtml += '<span class="cnm-wp-conflict-tag">Overlap</span>';
            }
            if (mItem.has_window_conflict) {
                conflictsHtml += '<span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>';
            }

            const critHtml = mItem.completion_criterion
                ? '<div class="cnm-wp-agenda-card__crit"><strong style="color:var(--rh-text);">Done means:</strong> ' + escapeHtml(mItem.completion_criterion) + '</div>'
                : '';

            let actionsHtml = '<button type="button" class="cnm-wp-btn" data-wp-open-task="' + escapeHtml(mItem.id) + '">Open task</button>';
            if (canEdit) {
                actionsHtml += '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-move-task="' + escapeHtml(mItem.id) + '">&#8942; Move</button>';
            }

            return (
                '<article class="cnm-wp-agenda-card cnm-wp-agenda-card--' + escapeHtml(mItem.subject_key || 'general') + '" data-mobile-task-id="' + escapeHtml(mItem.id) + '">' +
                    '<div class="cnm-wp-agenda-card__meta"><span>' + escapeHtml(timeLabel) + '</span>' + durHtml + '</div>' +
                    '<div><span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--' + escapeHtml(mItem.subject_key || 'general') + '"><span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>' + escapeHtml(mItem.subject) + '</span></div>' +
                    '<h3 class="cnm-wp-agenda-card__title">' + escapeHtml(mItem.title) + '</h3>' +
                    '<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; font-size:13px; font-weight:700;">' +
                        '<span style="color:' + (mItem.is_completed ? '#4ADE80' : '#E2E8F0') + ';">' + (mItem.is_completed ? '✓ Reported complete' : '○ Planned') + '</span>' +
                        '<span style="color:var(--rh-subtle); font-weight:500;">&middot; ' + escapeHtml(mItem.source_label || 'Weekly Planner') + '</span>' +
                        conflictsHtml +
                    '</div>' +
                    critHtml +
                    '<div class="cnm-wp-agenda-card__actions">' + actionsHtml + '</div>' +
                '</article>'
            );
        }).join('');
    }

    // ─── Desktop HTML5 Drag-and-Drop & Failed-Drag Recovery ───
    function removeDragPreviews() {
        document.querySelectorAll('.cnm-wp-drag-preview').forEach(function (el) {
            el.remove();
        });
        document.querySelectorAll('.cnm-wp-cal-day-col.is-drag-over, .cnm-wp-unscheduled-tray.is-drag-over').forEach(function (el) {
            el.classList.remove('is-drag-over');
        });
    }

    async function performDragMove(taskId, targetDate, targetStartTime, moveToUnscheduled) {
        if (!canEdit || !taskId) return false;
        const task = state.tasksById[String(taskId)];
        if (!task) return false;

        if (!moveToUnscheduled && !task.is_untimed && task.duration > 0) {
            const crossMidnightErr = validateTimedBlockFitsWithinDay(
                false,
                false,
                false,
                targetStartTime || '16:00',
                task.duration
            );
            if (crossMidnightErr) {
                state.unsavedMove = null;
                renderUnsavedMoveBanner();
                renderAll();
                setGlobalStatus('error', crossMidnightErr);
                return false;
            }
        }

        const blockEl = document.querySelector('.cnm-wp-cal-block[data-task-id="' + CSS.escape(String(taskId)) + '"]');
        if (blockEl) blockEl.classList.add('is-saving-move');

        setGlobalStatus('saving', 'Saving move…');

        const payload = {
            task_id: String(taskId),
            current_date: task.scheduled_date || '',
            expected_revision: state.revision,
            is_drag_move: true
        };
        let targetLabel = 'Unscheduled';

        if (moveToUnscheduled) {
            payload.move_to_unscheduled = true;
        } else {
            payload.new_date = targetDate;
            payload.start_time = targetStartTime || '16:00';
            if (task.is_untimed) {
                // Keep untimed honesty unless it already had duration; if timed grid drop on untimed block, keep untimed
                payload.is_untimed = true;
            }
            targetLabel = targetDate + ' at ' + (targetStartTime || 'Flexible');
        }

        let res;
        try {
            res = await apiRequest('POST', '/task/update', payload);
        } catch (netErr) {
            res = { ok: false, status: 0, data: null };
        }

        if (res.ok && res.data && res.data.status === 'ok') {
            state.unsavedMove = null;
            renderUnsavedMoveBanner();
            if (res.data.planner_view) {
                applyNewViewModel(res.data.planner_view);
            }
            setGlobalStatus('ok', 'Move saved');
            return true;
        }

        if (res.status === 400) {
            state.unsavedMove = null;
            renderUnsavedMoveBanner();
            renderAll();
            setGlobalStatus('error', (res.data && res.data.error) || 'Invalid move time — confirmed position restored');
            return false;
        }

        // Failed drag-save: NEVER show Saved! Restore confirmed position & surface unsaved move with Retry
        if (res.status === 409 && res.data && res.data.planner_view) {
            applyNewViewModel(res.data.planner_view);
        } else {
            renderAll(); // Restores block cleanly to its confirmed server position
        }

        state.unsavedMove = {
            taskId: String(taskId),
            title: task.title || 'Study block',
            payload: Object.assign({}, payload, { expected_revision: state.revision }),
            targetLabel: targetLabel
        };
        renderUnsavedMoveBanner();
        setGlobalStatus('error', 'Move not saved — confirmed position restored');
        return false;
    }

    // Expose deterministic hook for keyboard/automated verification of drag-move pipeline
    window.cnmWpPerformDragMove = performDragMove;

    function attachCalendarDragDropHandlers() {
        if (!canEdit) return;
        const calBody = document.getElementById('cnmWpCalBody');
        if (!calBody) return;

        const gridStart = parseInt(calBody.getAttribute('data-grid-start-minutes') || '480', 10);
        const gridEnd = parseInt(calBody.getAttribute('data-grid-end-minutes') || '1260', 10);
        const pxPerMin = parseFloat(calBody.getAttribute('data-px-per-minute') || '1.5');

        calBody.querySelectorAll('.cnm-wp-cal-block[draggable="true"]').forEach(function (blkEl) {
            blkEl.addEventListener('dragstart', function (ev) {
                const tid = blkEl.getAttribute('data-task-id') || '';
                const dur = parseInt(blkEl.getAttribute('data-duration-minutes') || '60', 10) || 60;
                state.dragTaskId = tid;
                state.dragDuration = dur;
                if (ev.dataTransfer) {
                    ev.dataTransfer.effectAllowed = 'move';
                    ev.dataTransfer.setData('text/plain', tid);
                }
            });
            blkEl.addEventListener('dragend', function () {
                removeDragPreviews();
                state.dragTaskId = null;
            });
        });

        calBody.querySelectorAll('.cnm-wp-cal-day-col').forEach(function (colEl) {
            colEl.addEventListener('dragover', function (ev) {
                ev.preventDefault();
                if (ev.dataTransfer) ev.dataTransfer.dropEffect = 'move';
                colEl.classList.add('is-drag-over');

                const rect = colEl.getBoundingClientRect();
                const relY = Math.max(0, Math.min(rect.height, ev.clientY - rect.top));
                const rawMin = gridStart + (relY / pxPerMin);
                const maxSnapMin = Math.max(gridStart, Math.floor(Math.min(gridEnd - 30, 1440 - Math.max(30, state.dragDuration)) / 30) * 30);
                const snappedMin = Math.max(gridStart, Math.min(maxSnapMin, Math.round(rawMin / 30) * 30));
                const topPx = (snappedMin - gridStart) * pxPerMin;
                const heightPx = Math.max(30, state.dragDuration) * pxPerMin;

                let ghost = colEl.querySelector('.cnm-wp-drag-preview');
                if (!ghost) {
                    ghost = document.createElement('div');
                    ghost.className = 'cnm-wp-drag-preview';
                    colEl.appendChild(ghost);
                }
                ghost.style.top = topPx + 'px';
                ghost.style.height = heightPx + 'px';
                ghost.textContent = 'Drop at ' + minutesToHm(snappedMin);
                colEl.setAttribute('data-drop-snapped-hm', minutesToHm(snappedMin));
            });

            colEl.addEventListener('dragleave', function (ev) {
                if (!colEl.contains(ev.relatedTarget)) {
                    colEl.classList.remove('is-drag-over');
                    const g = colEl.querySelector('.cnm-wp-drag-preview');
                    if (g) g.remove();
                }
            });

            colEl.addEventListener('drop', function (ev) {
                ev.preventDefault();
                const tid = state.dragTaskId || (ev.dataTransfer ? ev.dataTransfer.getData('text/plain') : '');
                const targetDate = colEl.getAttribute('data-cal-day') || '';
                const rect = colEl.getBoundingClientRect();
                const relY = Math.max(0, Math.min(rect.height, ev.clientY - rect.top));
                const rawMin = gridStart + (relY / pxPerMin);
                const maxSnapMin = Math.max(gridStart, Math.floor(Math.min(gridEnd - 30, 1440 - Math.max(30, state.dragDuration)) / 30) * 30);
                const snappedMin = Math.max(gridStart, Math.min(maxSnapMin, Math.round(rawMin / 30) * 30));
                const targetHm = colEl.getAttribute('data-drop-snapped-hm') || minutesToHm(snappedMin);

                removeDragPreviews();
                state.dragTaskId = null;
                if (tid && targetDate) {
                    performDragMove(tid, targetDate, targetHm, false);
                }
            });
        });
    }

    function attachUnscheduledDragHandlers() {
        if (!canEdit) return;
        const tray = document.getElementById('cnmWpUnscheduledSection');
        if (!tray) return;

        tray.querySelectorAll('.cnm-wp-unscheduled-item[draggable="true"]').forEach(function (uEl) {
            uEl.addEventListener('dragstart', function (ev) {
                const tid = uEl.getAttribute('data-unscheduled-task-id') || '';
                const tObj = state.tasksById[tid];
                state.dragTaskId = tid;
                state.dragDuration = (tObj && tObj.duration) ? tObj.duration : 60;
                if (ev.dataTransfer) {
                    ev.dataTransfer.effectAllowed = 'move';
                    ev.dataTransfer.setData('text/plain', tid);
                }
            });
            uEl.addEventListener('dragend', function () {
                removeDragPreviews();
                state.dragTaskId = null;
            });
        });

        if (!tray.hasAttribute('data-drop-bound')) {
            tray.setAttribute('data-drop-bound', '1');
            tray.addEventListener('dragover', function (ev) {
                ev.preventDefault();
                tray.classList.add('is-drag-over');
            });
            tray.addEventListener('dragleave', function (ev) {
                if (!tray.contains(ev.relatedTarget)) {
                    tray.classList.remove('is-drag-over');
                }
            });
            tray.addEventListener('drop', function (ev) {
                ev.preventDefault();
                tray.classList.remove('is-drag-over');
                const tid = state.dragTaskId || (ev.dataTransfer ? ev.dataTransfer.getData('text/plain') : '');
                state.dragTaskId = null;
                if (tid) {
                    const task = state.tasksById[tid];
                    if (task && !task.is_unscheduled) {
                        performDragMove(tid, '', null, true);
                    }
                }
            });
        }
    }

    attachCalendarDragDropHandlers();
    attachUnscheduledDragHandlers();

    // ─── Week & Day Navigation Handlers ───
    async function loadWeekView(weekKey, dateStr, fullDay) {
        setGlobalStatus('saving', 'Loading week…');
        try {
            const res = await apiRequest('GET', '', {
                week: weekKey || '',
                date: dateStr || '',
                full_day: fullDay ? '1' : ''
            });
            if (res.ok && res.data && res.data.planner_view) {
                if (dateStr) {
                    state.selectedDate = dateStr;
                } else if (res.data.planner_view.week && res.data.planner_view.week.selected_date) {
                    state.selectedDate = res.data.planner_view.week.selected_date;
                }
                applyNewViewModel(res.data.planner_view);
                setGlobalStatus('ok', 'Schedule synced · ' + ((state.viewModel.clock && state.viewModel.clock.timezone) || 'Asia/Kolkata'));
            } else {
                setGlobalStatus('error', (res.data && res.data.error) || 'Could not load requested week.');
            }
        } catch (err) {
            setGlobalStatus('error', 'Network error while loading week.');
        }
    }

    function selectDay(dateStr) {
        if (!dateStr) return;
        state.selectedDate = dateStr;
        renderDesktopWeekCalendar(state.viewModel);
        renderMobileAgenda(state.viewModel);
        syncUrlParams();
    }

    function getSuggestedStartForDate(dateStr) {
        const days = (state.viewModel && state.viewModel.week_days) ? state.viewModel.week_days : [];
        for (let i = 0; i < days.length; i++) {
            if (days[i].date === dateStr && days[i].suggested_start_time) {
                return days[i].suggested_start_time;
            }
        }
        return '16:00';
    }

    // ─── Task Drawer / Sheet Controller ───
    const drawer = document.getElementById('cnmWpTaskDrawer');
    const drawerBackdrop = document.getElementById('cnmWpDrawerBackdrop');
    const fieldTaskId = document.getElementById('cnmWpFieldTaskId');
    const fieldCurrentDate = document.getElementById('cnmWpFieldCurrentDate');
    const fieldActionId = document.getElementById('cnmWpFieldActionId');
    const fieldSource = document.getElementById('cnmWpFieldSource');
    const fieldTitle = document.getElementById('cnmWpFieldTitle');
    const fieldSubject = document.getElementById('cnmWpFieldSubject');
    const fieldTaskType = document.getElementById('cnmWpFieldTaskType');
    const fieldChapter = document.getElementById('cnmWpFieldChapter');
    const fieldSubtopic = document.getElementById('cnmWpFieldSubtopic');
    const fieldObjective = document.getElementById('cnmWpFieldObjective');
    const fieldCriterion = document.getElementById('cnmWpFieldCriterion');
    const fieldPlacement = document.getElementById('cnmWpFieldPlacement');
    const fieldDate = document.getElementById('cnmWpFieldDate');
    const fieldStartTime = document.getElementById('cnmWpFieldStartTime');
    const fieldFlexibleTime = document.getElementById('cnmWpFieldFlexibleTime');
    const fieldDuration = document.getElementById('cnmWpFieldDuration');
    const fieldUntimed = document.getElementById('cnmWpFieldUntimed');
    const fieldPriority = document.getElementById('cnmWpFieldPriority');
    const fieldPriorityReason = document.getElementById('cnmWpFieldPriorityReason');
    const fieldNotes = document.getElementById('cnmWpFieldNotes');

    function syncDrawerPlacementAndTimingVisibility() {
        const isUnsched = fieldPlacement && fieldPlacement.value === 'unscheduled';
        const dateWrap = document.getElementById('cnmWpDateFieldWrap');
        const timingWrap = document.getElementById('cnmWpTimingFieldsWrap');
        if (dateWrap) dateWrap.hidden = isUnsched;
        if (timingWrap) {
            if (fieldStartTime) fieldStartTime.disabled = isUnsched || !!(fieldFlexibleTime && fieldFlexibleTime.checked);
            if (fieldFlexibleTime) fieldFlexibleTime.disabled = isUnsched;
        }
        if (fieldDuration && fieldUntimed) {
            fieldDuration.disabled = !canEdit || fieldUntimed.checked;
        }
        document.querySelectorAll('#cnmWpDurationPresets .cnm-wp-preset-btn').forEach(function (btn) {
            const val = btn.getAttribute('data-dur-preset');
            const active = !(fieldUntimed && fieldUntimed.checked) && fieldDuration && String(fieldDuration.value) === val;
            btn.classList.toggle('is-selected', active);
        });
    }

    if (fieldPlacement) fieldPlacement.addEventListener('change', syncDrawerPlacementAndTimingVisibility);
    if (fieldFlexibleTime) fieldFlexibleTime.addEventListener('change', syncDrawerPlacementAndTimingVisibility);
    if (fieldUntimed) fieldUntimed.addEventListener('change', syncDrawerPlacementAndTimingVisibility);
    if (fieldDuration) fieldDuration.addEventListener('input', syncDrawerPlacementAndTimingVisibility);

    document.querySelectorAll('#cnmWpDurationPresets .cnm-wp-preset-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!canEdit) return;
            const mins = btn.getAttribute('data-dur-preset') || '60';
            if (fieldUntimed) fieldUntimed.checked = false;
            if (fieldDuration) fieldDuration.value = mins;
            syncDrawerPlacementAndTimingVisibility();
        });
    });

    function setDrawerControlsReadonly(readonly) {
        [
            fieldTitle, fieldSubject, fieldTaskType, fieldChapter, fieldSubtopic,
            fieldObjective, fieldCriterion, fieldPlacement, fieldDate, fieldStartTime,
            fieldFlexibleTime, fieldDuration, fieldUntimed, fieldPriority,
            fieldPriorityReason, fieldNotes
        ].forEach(function (el) {
            if (el) el.disabled = readonly;
        });
        const notesWrap = document.getElementById('cnmWpNotesFieldWrap');
        if (notesWrap) notesWrap.hidden = isParentView;
    }

    function hideDrawerError() {
        const box = document.getElementById('cnmWpDrawerErrorBox');
        const retryBtn = document.getElementById('cnmWpDrawerRetryBtn');
        if (box) box.hidden = true;
        if (retryBtn) retryBtn.hidden = true;
    }

    function showDrawerError(msg, retryable) {
        const box = document.getElementById('cnmWpDrawerErrorBox');
        const txt = document.getElementById('cnmWpDrawerErrorText');
        const retryBtn = document.getElementById('cnmWpDrawerRetryBtn');
        if (box) box.hidden = false;
        if (txt) txt.textContent = msg;
        if (retryBtn) retryBtn.hidden = !retryable;
    }

    function openDrawerForCreate(preselectedDate, suggestedStart, triggerEl) {
        if (!canEdit || !drawer) return;
        state.lastTriggerEl = triggerEl || document.activeElement;
        state.drawerMode = 'create';
        state.editingTask = null;
        state.suggestionMeta = null;
        hideDrawerError();

        const targetDate = preselectedDate || state.selectedDate || (state.viewModel.clock && state.viewModel.clock.today_date) || '';
        if (targetDate) {
            selectDay(targetDate);
        }
        const startHm = suggestedStart || getSuggestedStartForDate(targetDate);

        document.getElementById('cnmWpDrawerEyebrow').textContent = 'NEW STUDY BLOCK';
        document.getElementById('cnmWpDrawerHeading').textContent = 'Add study block';
        document.getElementById('cnmWpDrawerSourceLabel').textContent = 'Weekly Planner';
        document.getElementById('cnmWpDrawerCanonicalIdLabel').textContent = '';
        const prioReasonEl = document.getElementById('cnmWpDrawerPriorityReasonText');
        if (prioReasonEl) prioReasonEl.hidden = true;
        document.getElementById('cnmWpDrawerDestinationsBox').hidden = true;
        document.getElementById('cnmWpDrawerOutcomeSection').hidden = true;
        document.getElementById('cnmWpCriterionResetNotice').hidden = true;

        fieldTaskId.value = '';
        fieldCurrentDate.value = '';
        fieldActionId.value = generateActionId();
        fieldSource.value = 'planner';
        fieldTitle.value = '';
        fieldSubject.value = 'Physics';
        fieldTaskType.value = 'Study';
        fieldChapter.value = '';
        fieldSubtopic.value = '';
        fieldObjective.value = '';
        fieldCriterion.value = '';
        fieldPlacement.value = 'scheduled';
        fieldDate.value = targetDate;
        fieldStartTime.value = startHm;
        fieldFlexibleTime.checked = false;
        fieldDuration.value = '60';
        fieldUntimed.checked = false;
        fieldPriority.value = 'Medium';
        fieldPriorityReason.value = '';
        fieldNotes.value = '';

        setDrawerControlsReadonly(false);
        syncDrawerPlacementAndTimingVisibility();

        const moveBtn = document.getElementById('cnmWpDrawerMoveBtn');
        const unschedBtn = document.getElementById('cnmWpDrawerUnscheduleBtn');
        const remBtn = document.getElementById('cnmWpDrawerRemoveBtn');
        const saveBtn = document.getElementById('cnmWpDrawerSaveBtn');
        if (moveBtn) moveBtn.hidden = true;
        if (unschedBtn) unschedBtn.hidden = true;
        if (remBtn) remBtn.hidden = true;
        if (saveBtn) saveBtn.textContent = 'Add study block';

        drawerBackdrop.hidden = false;
        drawer.hidden = false;
        fieldTitle.focus();
    }

    function openDrawerForSuggestion(suggestionId, triggerEl) {
        const sug = state.suggestionsById[String(suggestionId)];
        if (!canEdit || !sug || !drawer) return;
        state.lastTriggerEl = triggerEl || document.activeElement;
        state.drawerMode = 'suggestion';
        state.editingTask = null;
        state.suggestionMeta = sug;
        hideDrawerError();

        const targetDate = state.selectedDate || (state.viewModel.clock && state.viewModel.clock.today_date) || '';
        const startHm = getSuggestedStartForDate(targetDate);

        document.getElementById('cnmWpDrawerEyebrow').textContent = 'REVIEW SUGGESTION · NOT SCHEDULED YET';
        document.getElementById('cnmWpDrawerHeading').textContent = sug.title || 'Suggested study block';
        document.getElementById('cnmWpDrawerSourceLabel').textContent = sug.source_badge || 'Suggested work';
        document.getElementById('cnmWpDrawerCanonicalIdLabel').textContent = 'Will schedule only when you save';

        const prioReasonEl = document.getElementById('cnmWpDrawerPriorityReasonText');
        if (prioReasonEl) {
            prioReasonEl.hidden = !sug.priority_reason;
            prioReasonEl.textContent = sug.priority_reason || '';
        }
        document.getElementById('cnmWpDrawerDestinationsBox').hidden = true;
        document.getElementById('cnmWpDrawerOutcomeSection').hidden = true;
        document.getElementById('cnmWpCriterionResetNotice').hidden = true;

        fieldTaskId.value = '';
        fieldCurrentDate.value = '';
        fieldActionId.value = generateActionId();
        fieldSource.value = sug.source || 'planner';
        fieldTitle.value = sug.title || '';
        fieldSubject.value = ['Physics', 'Chemistry', 'Mathematics', 'Biology', 'General'].indexOf(sug.subject) !== -1 ? sug.subject : 'General';
        fieldTaskType.value = sug.task_type || 'Study';
        fieldChapter.value = sug.chapter || '';
        fieldSubtopic.value = '';
        fieldObjective.value = sug.objective || '';
        fieldCriterion.value = sug.completion_criterion || '';
        fieldPlacement.value = 'scheduled';
        fieldDate.value = targetDate;
        fieldStartTime.value = startHm;
        fieldFlexibleTime.checked = false;
        fieldDuration.value = String(sug.suggested_duration || 45);
        fieldUntimed.checked = false;
        fieldPriority.value = 'High';
        fieldPriorityReason.value = sug.priority_reason || '';
        fieldNotes.value = '';

        setDrawerControlsReadonly(false);
        syncDrawerPlacementAndTimingVisibility();

        const moveBtn = document.getElementById('cnmWpDrawerMoveBtn');
        const unschedBtn = document.getElementById('cnmWpDrawerUnscheduleBtn');
        const remBtn = document.getElementById('cnmWpDrawerRemoveBtn');
        const saveBtn = document.getElementById('cnmWpDrawerSaveBtn');
        if (moveBtn) moveBtn.hidden = true;
        if (unschedBtn) unschedBtn.hidden = true;
        if (remBtn) remBtn.hidden = true;
        if (saveBtn) saveBtn.textContent = 'Add to schedule';

        drawerBackdrop.hidden = false;
        drawer.hidden = false;
        fieldDate.focus();
    }

    function openDrawerForTask(taskId, triggerEl) {
        const task = state.tasksById[String(taskId)];
        if (!task || !drawer) return;
        state.lastTriggerEl = triggerEl || document.activeElement;
        state.drawerMode = 'edit';
        state.editingTask = task;
        state.suggestionMeta = null;
        hideDrawerError();

        document.getElementById('cnmWpDrawerEyebrow').textContent = task.is_unscheduled ? 'UNSCHEDULED STUDY BLOCK' : 'SCHEDULED STUDY BLOCK';
        document.getElementById('cnmWpDrawerHeading').textContent = task.title || 'Study block';
        document.getElementById('cnmWpDrawerSourceLabel').textContent = task.source_label || 'Weekly Planner';
        document.getElementById('cnmWpDrawerCanonicalIdLabel').textContent = 'Task ID: ' + task.id;

        const prioReasonEl = document.getElementById('cnmWpDrawerPriorityReasonText');
        if (prioReasonEl) {
            prioReasonEl.hidden = !task.priority_reason;
            prioReasonEl.textContent = task.priority_reason ? ('Priority reason: ' + task.priority_reason) : '';
        }

        // Study destinations (Lesson, Practice/Revision, Focus Block handoff)
        const destBox = document.getElementById('cnmWpDrawerDestinationsBox');
        const destLinks = document.getElementById('cnmWpDrawerDestinationsLinks');
        const dests = Array.isArray(task.study_destinations) ? task.study_destinations : [];
        if (destBox && destLinks) {
            if (!dests.length || isParentView) {
                destBox.hidden = true;
                destLinks.innerHTML = '';
            } else {
                destBox.hidden = false;
                destLinks.innerHTML = dests.map(function (d) {
                    const cls = d.kind === 'focus_block' ? 'cnm-wp-btn cnm-wp-btn--gold' : 'cnm-wp-btn';
                    return '<a class="' + cls + '" href="' + escapeHtml(d.url) + '" data-destination-kind="' + escapeHtml(d.kind) + '">' + escapeHtml(d.short || d.label) + '</a>';
                }).join('');
            }
        }

        fieldTaskId.value = task.id;
        fieldCurrentDate.value = task.scheduled_date || '';
        fieldActionId.value = task.action_id || '';
        fieldSource.value = task.source || 'planner';
        fieldTitle.value = task.title || '';
        fieldSubject.value = ['Physics', 'Chemistry', 'Mathematics', 'Biology', 'General'].indexOf(task.subject) !== -1 ? task.subject : 'General';
        fieldTaskType.value = ['Theory', 'Problem Solving', 'Practice', 'Revision', 'Mock Review', 'Study'].indexOf(task.task_type) !== -1 ? task.task_type : 'Study';
        fieldChapter.value = task.chapter || '';
        fieldSubtopic.value = task.subtopic || '';
        fieldObjective.value = task.objective || '';
        fieldCriterion.value = task.completion_criterion || '';
        fieldPlacement.value = task.is_unscheduled ? 'unscheduled' : 'scheduled';
        fieldDate.value = task.scheduled_date || state.selectedDate || '';
        fieldStartTime.value = task.start_time || getSuggestedStartForDate(task.scheduled_date || state.selectedDate);
        fieldFlexibleTime.checked = !task.is_unscheduled && !task.start_time;
        fieldDuration.value = task.has_duration && task.duration ? String(task.duration) : '60';
        fieldUntimed.checked = !!task.is_untimed;
        fieldPriority.value = ['High', 'Medium', 'Low'].indexOf(task.priority) !== -1 ? task.priority : 'Medium';
        fieldPriorityReason.value = task.priority_reason || '';
        fieldNotes.value = task.notes || '';

        const resetNotice = document.getElementById('cnmWpCriterionResetNotice');
        if (resetNotice) resetNotice.hidden = !task.is_completed;

        // Outcome state & Completion history
        const outSec = document.getElementById('cnmWpDrawerOutcomeSection');
        const outBadge = document.getElementById('cnmWpOutcomeStatusBadge');
        const compCtrls = document.getElementById('cnmWpCompleteControls');
        const reopCtrls = document.getElementById('cnmWpReopenControls');
        const histList = document.getElementById('cnmWpCompletionHistoryList');
        const noteInput = document.getElementById('cnmWpCompletionNoteInput');

        if (outSec) {
            outSec.hidden = false;
            if (outBadge) {
                outBadge.textContent = task.is_completed ? '✓ Reported complete' : '○ Planned (not yet completed)';
                outBadge.style.color = task.is_completed ? '#4ADE80' : '#E2E8F0';
            }
            if (compCtrls) compCtrls.hidden = !!task.is_completed;
            if (reopCtrls) reopCtrls.hidden = !task.is_completed;
            if (noteInput) noteInput.value = task.completion_note || '';

            if (histList) {
                const hist = Array.isArray(task.completion_history) ? task.completion_history : [];
                if (!hist.length || isParentView) {
                    histList.innerHTML = '';
                } else {
                    histList.innerHTML = hist.map(function (h) {
                        let label = h.action || 'updated';
                        if (h.action === 'completed') {
                            label = 'Reported complete' + (h.outcome ? (' — "' + h.outcome + '"') : '');
                        } else if (h.action === 'criterion_changed_reset') {
                            label = 'Completion reset after objective/criterion edit (archived outcome: "' + (h.previous_outcome || 'completed') + '")';
                        } else if (h.action === 'reopened') {
                            label = 'Task reopened';
                        }
                        return '<div class="cnm-wp-history-item"><strong>' + escapeHtml(h.timestamp || '') + '</strong> &middot; ' + escapeHtml(label) + '</div>';
                    }).join('');
                }
            }
        }

        setDrawerControlsReadonly(!canEdit);
        if (canEdit) {
            syncDrawerPlacementAndTimingVisibility();
        }

        const moveBtn = document.getElementById('cnmWpDrawerMoveBtn');
        const unschedBtn = document.getElementById('cnmWpDrawerUnscheduleBtn');
        const remBtn = document.getElementById('cnmWpDrawerRemoveBtn');
        const saveBtn = document.getElementById('cnmWpDrawerSaveBtn');
        if (moveBtn) moveBtn.hidden = false;
        if (unschedBtn) unschedBtn.hidden = !!task.is_unscheduled;
        if (remBtn) remBtn.hidden = false;
        if (saveBtn) saveBtn.textContent = 'Save changes';

        drawerBackdrop.hidden = false;
        drawer.hidden = false;
        const closeBtn = document.getElementById('cnmWpDrawerCloseBtn');
        if (canEdit && fieldTitle) fieldTitle.focus();
        else if (closeBtn) closeBtn.focus();
    }

    function closeTaskDrawer(restoreFocus) {
        if (!drawer || drawer.hidden) return;
        drawer.hidden = true;
        if (drawerBackdrop) drawerBackdrop.hidden = true;
        if (restoreFocus && state.lastTriggerEl && typeof state.lastTriggerEl.focus === 'function') {
            state.lastTriggerEl.focus();
        }
    }

    document.getElementById('cnmWpDrawerCloseBtn')?.addEventListener('click', function () { closeTaskDrawer(true); });
    document.getElementById('cnmWpDrawerDoneReadonlyBtn')?.addEventListener('click', function () { closeTaskDrawer(true); });
    drawerBackdrop?.addEventListener('click', function () { closeTaskDrawer(true); });

    function buildDrawerPayload() {
        const isUnsched = fieldPlacement.value === 'unscheduled';
        const isFlex = fieldFlexibleTime.checked;
        const isUntimed = fieldUntimed.checked;
        const durVal = isUntimed ? null : (parseInt(fieldDuration.value || '60', 10) || 60);

        const base = {
            title: (fieldTitle.value || '').trim(),
            subject: fieldSubject.value || 'General',
            task_type: fieldTaskType.value || 'Study',
            chapter: (fieldChapter.value || '').trim(),
            subtopic: (fieldSubtopic.value || '').trim(),
            objective: (fieldObjective.value || '').trim(),
            completion_criterion: (fieldCriterion.value || '').trim(),
            priority: fieldPriority.value || 'Medium',
            priority_reason: (fieldPriorityReason.value || '').trim(),
            notes: (fieldNotes.value || '').trim(),
            is_untimed: isUntimed,
            duration: durVal,
            expected_revision: state.revision
        };

        if (state.drawerMode === 'edit' && fieldTaskId.value) {
            base.task_id = fieldTaskId.value;
            base.current_date = fieldCurrentDate.value || '';
            if (isUnsched) {
                base.move_to_unscheduled = true;
            } else {
                base.new_date = fieldDate.value || state.selectedDate;
                base.start_time = isFlex ? 'Flexible' : (fieldStartTime.value || '16:00');
            }
            return { endpoint: '/task/update', payload: base };
        }

        // Create or Suggestion confirm
        base.action_id = fieldActionId.value || generateActionId();
        fieldActionId.value = base.action_id;
        base.source = fieldSource.value || 'planner';
        base.is_unscheduled = isUnsched;
        if (!isUnsched) {
            base.date = fieldDate.value || state.selectedDate;
            base.start_time = isFlex ? '' : (fieldStartTime.value || '16:00');
        }
        if (state.suggestionMeta) {
            if (state.suggestionMeta.autopsy_entry_uid) base.autopsy_entry_uid = state.suggestionMeta.autopsy_entry_uid;
            if (state.suggestionMeta.review_item_uid) base.review_item_uid = state.suggestionMeta.review_item_uid;
            if (state.suggestionMeta.mentor_feedback_id) base.mentor_feedback_id = state.suggestionMeta.mentor_feedback_id;
        }
        return { endpoint: '/task/create', payload: base };
    }

    function validateAndBuildDrawerRequest() {
        const titleTrimmed = (fieldTitle.value || '').trim();
        if (!titleTrimmed) {
            showDrawerError('Please enter a title for this study block.', false);
            setGlobalStatus('error', 'Please enter a title for this study block.');
            fieldTitle.focus();
            return null;
        }
        const isUnsched = fieldPlacement.value === 'unscheduled';
        if (!isUnsched && !fieldDate.value) {
            showDrawerError('Please choose a scheduled date or switch to Unscheduled.', false);
            setGlobalStatus('error', 'Please choose a scheduled date or switch to Unscheduled.');
            fieldDate.focus();
            return null;
        }
        const isFlex = fieldFlexibleTime.checked;
        const isUntimed = fieldUntimed.checked;
        const durVal = isUntimed ? null : (parseInt(fieldDuration.value || '60', 10) || 60);
        const crossMidnightErr = validateTimedBlockFitsWithinDay(
            isUnsched,
            isFlex,
            isUntimed,
            fieldStartTime.value || '16:00',
            durVal
        );
        if (crossMidnightErr) {
            showDrawerError(crossMidnightErr, false);
            setGlobalStatus('error', crossMidnightErr);
            if (fieldStartTime && !fieldStartTime.disabled) {
                fieldStartTime.focus();
            }
            return null;
        }
        const built = buildDrawerPayload();
        return {
            endpoint: built.endpoint,
            payload: built.payload,
            titleTrimmed: titleTrimmed
        };
    }

    function applyDraftPayloadToDrawerInputs(p) {
        if (!p) return;
        if (p.title !== undefined) fieldTitle.value = p.title;
        if (p.subject && ['Physics', 'Chemistry', 'Mathematics', 'Biology', 'General'].indexOf(p.subject) !== -1) {
            fieldSubject.value = p.subject;
        }
        if (p.task_type && ['Theory', 'Problem Solving', 'Practice', 'Revision', 'Mock Review', 'Study'].indexOf(p.task_type) !== -1) {
            fieldTaskType.value = p.task_type;
        }
        if (p.chapter !== undefined) fieldChapter.value = p.chapter;
        if (p.subtopic !== undefined) fieldSubtopic.value = p.subtopic;
        if (p.objective !== undefined) fieldObjective.value = p.objective;
        if (p.completion_criterion !== undefined) fieldCriterion.value = p.completion_criterion;
        const isUnsched = !!(p.is_unscheduled || p.move_to_unscheduled);
        fieldPlacement.value = isUnsched ? 'unscheduled' : 'scheduled';
        const dVal = p.new_date || p.date || '';
        if (dVal) fieldDate.value = dVal;
        if (!isUnsched) {
            const rawSt = p.start_time !== undefined ? String(p.start_time || '').trim() : '';
            const isFlex = rawSt === '' || rawSt.toLowerCase() === 'flexible';
            fieldFlexibleTime.checked = isFlex;
            if (!isFlex) fieldStartTime.value = rawSt;
        }
        fieldUntimed.checked = !!p.is_untimed;
        if (!p.is_untimed && p.duration) {
            fieldDuration.value = String(p.duration);
        }
        if (p.priority && ['High', 'Medium', 'Low'].indexOf(p.priority) !== -1) {
            fieldPriority.value = p.priority;
        }
        if (p.priority_reason !== undefined) fieldPriorityReason.value = p.priority_reason || '';
        if (p.notes !== undefined) fieldNotes.value = p.notes || '';
        if (p.source) fieldSource.value = p.source;
        if (p.action_id) fieldActionId.value = p.action_id;
        syncDrawerPlacementAndTimingVisibility();
    }

    function convertCreatePayloadToUpdatePayload(committedTask, createPayload) {
        const isUnsched = !!createPayload.is_unscheduled;
        const upd = {
            task_id: String(committedTask.id),
            current_date: committedTask.scheduled_date || '',
            title: createPayload.title || committedTask.title || '',
            subject: createPayload.subject || committedTask.subject || 'General',
            task_type: createPayload.task_type || committedTask.task_type || 'Study',
            chapter: createPayload.chapter !== undefined ? createPayload.chapter : (committedTask.chapter || ''),
            subtopic: createPayload.subtopic !== undefined ? createPayload.subtopic : (committedTask.subtopic || ''),
            objective: createPayload.objective !== undefined ? createPayload.objective : (committedTask.objective || ''),
            completion_criterion: createPayload.completion_criterion !== undefined ? createPayload.completion_criterion : (committedTask.completion_criterion || ''),
            priority: createPayload.priority || committedTask.priority || 'Medium',
            priority_reason: createPayload.priority_reason !== undefined ? createPayload.priority_reason : (committedTask.priority_reason || ''),
            notes: createPayload.notes !== undefined ? createPayload.notes : (committedTask.notes || ''),
            is_untimed: !!createPayload.is_untimed,
            duration: createPayload.is_untimed ? null : createPayload.duration,
            expected_revision: state.revision
        };
        if (isUnsched) {
            upd.move_to_unscheduled = true;
        } else {
            upd.new_date = createPayload.date || committedTask.scheduled_date || state.selectedDate;
            const rawSt = createPayload.start_time !== undefined ? String(createPayload.start_time || '').trim() : '';
            upd.start_time = (rawSt !== '' && rawSt.toLowerCase() !== 'flexible') ? rawSt : 'Flexible';
        }
        return upd;
    }

    async function executeMutationRecord(endpoint, payload, description, closeOnSuccess) {
        if (state.inFlight) return false;
        state.inFlight = true;
        hideDrawerError();
        setGlobalStatus('saving', 'Saving…');

        const saveBtn = document.getElementById('cnmWpDrawerSaveBtn');
        if (saveBtn) saveBtn.disabled = true;

        let res;
        try {
            res = await apiRequest('POST', endpoint, payload);
        } catch (err) {
            res = { ok: false, status: 0, data: null };
        } finally {
            state.inFlight = false;
            if (saveBtn) saveBtn.disabled = false;
        }

        if (res.ok && res.data && res.data.status === 'ok') {
            persistRecoveryRecord(null);
            state.pendingConflictRecord = null;
            renderConflictBanner();
            if (res.data.planner_view) {
                applyNewViewModel(res.data.planner_view);
            }
            setGlobalStatus('ok', res.data.message || 'Saved');
            if (closeOnSuccess) {
                closeTaskDrawer(true);
            } else if (res.data.task && res.data.task.id) {
                openDrawerForTask(res.data.task.id, state.lastTriggerEl);
            }
            return true;
        }

        if (res.status === 409 && res.data && res.data.error_code === 'create_already_committed_modified_draft') {
            persistRecoveryRecord(null);
            if (res.data.planner_view) {
                applyNewViewModel(res.data.planner_view);
            }
            const committed = res.data.committed_task || null;
            const mismatchMsg = res.data.error ||
                'Your original study block was already saved before the response was lost, so your newer draft edits have not been saved yet. Review and click "Save changes" to update that block.';

            if (committed && committed.id) {
                if (drawer && drawer.hidden) {
                    openDrawerForTask(committed.id, state.lastTriggerEl);
                    applyDraftPayloadToDrawerInputs(payload);
                } else {
                    state.drawerMode = 'edit';
                    state.editingTask = state.tasksById[String(committed.id)] || committed;
                    state.suggestionMeta = null;
                    fieldTaskId.value = String(committed.id);
                    fieldCurrentDate.value = committed.scheduled_date || '';
                    fieldActionId.value = committed.action_id || '';
                    const eyebrowEl = document.getElementById('cnmWpDrawerEyebrow');
                    if (eyebrowEl) eyebrowEl.textContent = committed.is_unscheduled ? 'UNSCHEDULED STUDY BLOCK' : 'SCHEDULED STUDY BLOCK';
                    const idLabelEl = document.getElementById('cnmWpDrawerCanonicalIdLabel');
                    if (idLabelEl) idLabelEl.textContent = 'Task ID: ' + committed.id;
                    const moveBtn = document.getElementById('cnmWpDrawerMoveBtn');
                    const unschedBtn = document.getElementById('cnmWpDrawerUnscheduleBtn');
                    const remBtn = document.getElementById('cnmWpDrawerRemoveBtn');
                    if (moveBtn) moveBtn.hidden = false;
                    if (unschedBtn) unschedBtn.hidden = !!committed.is_unscheduled;
                    if (remBtn) remBtn.hidden = false;
                    if (saveBtn) saveBtn.textContent = 'Save changes';
                }
                const updPayload = convertCreatePayloadToUpdatePayload(committed, payload);
                state.pendingConflictRecord = {
                    endpoint: '/task/update',
                    payload: updPayload,
                    description: 'Apply modified draft onto already-created block "' + (committed.title || 'Study block') + '"'
                };
            } else {
                state.pendingConflictRecord = null;
            }
            renderConflictBanner();
            showDrawerError(mismatchMsg, false);
            setGlobalStatus('error', 'Original block already saved — edits not yet saved');
            return false;
        }

        if (res.status === 409 && res.data) {
            if (res.data.planner_view) {
                applyNewViewModel(res.data.planner_view);
            }
            state.pendingConflictRecord = {
                endpoint: endpoint,
                payload: Object.assign({}, payload, { expected_revision: state.revision }),
                description: description
            };
            renderConflictBanner();
            showDrawerError('Schedule was updated in another tab. Latest schedule loaded—click "Apply my draft on latest schedule" or save again.', false);
            setGlobalStatus('error', 'Concurrent update detected — draft preserved');
            return false;
        }

        if (res.status === 400) {
            const valMsg = (res.data && res.data.error) || 'Please check the required fields.';
            showDrawerError(valMsg, false);
            setGlobalStatus('error', valMsg);
            return false;
        }

        const errMsg = (res.data && res.data.error) || 'Could not save right now. Your edits are preserved—please retry.';
        persistRecoveryRecord({
            endpoint: endpoint,
            payload: payload,
            description: description + ' — ' + errMsg
        });
        showDrawerError(errMsg, true);
        setGlobalStatus('error', 'Save failed — edits preserved');
        return false;
    }

    document.getElementById('cnmWpDrawerSaveBtn')?.addEventListener('click', function () {
        if (!canEdit) return;
        const req = validateAndBuildDrawerRequest();
        if (!req) return;
        executeMutationRecord(req.endpoint, req.payload, 'Unsaved draft for "' + req.titleTrimmed + '"', true);
    });

    document.getElementById('cnmWpTaskForm')?.addEventListener('submit', function (ev) {
        ev.preventDefault();
        document.getElementById('cnmWpDrawerSaveBtn')?.click();
    });

    document.getElementById('cnmWpDrawerRetryBtn')?.addEventListener('click', function () {
        if (!canEdit) return;
        const rec = state.failedSaveRecord;
        if (drawer && !drawer.hidden && (!rec || rec.endpoint === '/task/create' || rec.endpoint === '/task/update')) {
            const req = validateAndBuildDrawerRequest();
            if (!req) return;
            executeMutationRecord(req.endpoint, req.payload, 'Unsaved draft for "' + req.titleTrimmed + '"', true);
            return;
        }
        if (rec) {
            rec.payload.expected_revision = state.revision;
            executeMutationRecord(rec.endpoint, rec.payload, rec.description, true);
        }
    });

    // Mark Complete & Reopen inside Drawer
    document.getElementById('cnmWpMarkCompleteBtn')?.addEventListener('click', async function () {
        if (!canEdit || !state.editingTask) return;
        const note = (document.getElementById('cnmWpCompletionNoteInput')?.value || '').trim();
        const confirmed = !!document.getElementById('cnmWpConfirmCriterionCheckbox')?.checked;
        await executeMutationRecord('/task/complete', {
            task_id: state.editingTask.id,
            date: state.editingTask.scheduled_date || '',
            completion_note: note,
            confirmed_condition: confirmed,
            expected_revision: state.revision
        }, 'Completion update for "' + state.editingTask.title + '"', false);
    });

    document.getElementById('cnmWpReopenTaskBtn')?.addEventListener('click', async function () {
        if (!canEdit || !state.editingTask) return;
        await executeMutationRecord('/task/reopen', {
            task_id: state.editingTask.id,
            date: state.editingTask.scheduled_date || '',
            expected_revision: state.revision
        }, 'Reopen "' + state.editingTask.title + '"', false);
    });

    // Return to Unscheduled & Remove + Undo
    async function returnTaskToUnscheduled(taskId) {
        const task = state.tasksById[String(taskId)];
        if (!canEdit || !task) return;
        await executeMutationRecord('/task/update', {
            task_id: task.id,
            current_date: task.scheduled_date || '',
            move_to_unscheduled: true,
            expected_revision: state.revision
        }, 'Return "' + task.title + '" to unscheduled', true);
    }

    async function removeTaskWithUndo(taskId) {
        const task = state.tasksById[String(taskId)];
        if (!canEdit || !task) return;
        setGlobalStatus('saving', 'Removing study block…');
        try {
            const res = await apiRequest('POST', '/task/remove', {
                task_id: task.id,
                date: task.scheduled_date || '',
                action: 'delete',
                expected_revision: state.revision
            });
            if (res.ok && res.data && res.data.status === 'ok') {
                state.undoRecord = {
                    taskId: task.id,
                    title: task.title || 'Study block',
                    snapshot: res.data.removed_task_snapshot || null
                };
                renderUndoToast();
                closeTaskDrawer(false);
                if (res.data.planner_view) {
                    applyNewViewModel(res.data.planner_view);
                }
                setGlobalStatus('ok', 'Removed study block');
            } else {
                const msg = (res.data && res.data.error) || 'Could not remove task right now.';
                showDrawerError(msg, false);
                setGlobalStatus('error', msg);
            }
        } catch (err) {
            showDrawerError('Network error while removing task.', false);
            setGlobalStatus('error', 'Remove failed');
        }
    }

    document.getElementById('cnmWpDrawerUnscheduleBtn')?.addEventListener('click', function () {
        if (state.editingTask) returnTaskToUnscheduled(state.editingTask.id);
    });

    document.getElementById('cnmWpDrawerRemoveBtn')?.addEventListener('click', function () {
        if (state.editingTask) removeTaskWithUndo(state.editingTask.id);
    });

    document.getElementById('cnmWpDrawerMoveBtn')?.addEventListener('click', function () {
        if (state.editingTask) {
            const tid = state.editingTask.id;
            closeTaskDrawer(false);
            openMoveModal(tid, document.getElementById('cnmWpDrawerMoveBtn'));
        }
    });

    document.getElementById('cnmWpUndoBtn')?.addEventListener('click', async function () {
        if (!canEdit || !state.undoRecord) return;
        const rec = state.undoRecord;
        setGlobalStatus('saving', 'Restoring study block…');
        try {
            const res = await apiRequest('POST', '/task/restore', {
                task_id: rec.taskId,
                snapshot: rec.snapshot,
                expected_revision: state.revision
            });
            if (res.ok && res.data && res.data.status === 'ok') {
                state.undoRecord = null;
                renderUndoToast();
                if (res.data.planner_view) {
                    applyNewViewModel(res.data.planner_view);
                }
                setGlobalStatus('ok', 'Restored "' + rec.title + '"');
            } else {
                setGlobalStatus('error', (res.data && res.data.error) || 'Could not restore task.');
            }
        } catch (err) {
            setGlobalStatus('error', 'Network error while restoring task.');
        }
    });

    document.getElementById('cnmWpUndoCloseBtn')?.addEventListener('click', function () {
        state.undoRecord = null;
        renderUndoToast();
    });

    // ─── Accessible Move / Reschedule Modal Controller ───
    const moveModalWrap = document.getElementById('cnmWpMoveModalWrap');
    const moveDestMode = document.getElementById('cnmWpMoveDestinationMode');
    const moveDateWrap = document.getElementById('cnmWpMoveDateWrap');
    const moveTargetDate = document.getElementById('cnmWpMoveTargetDate');
    const moveTargetTime = document.getElementById('cnmWpMoveTargetTime');
    const moveFlexCheck = document.getElementById('cnmWpMoveFlexibleCheckbox');

    function syncMoveModalFields() {
        const isUnsched = moveDestMode && moveDestMode.value === 'unscheduled';
        if (moveDateWrap) moveDateWrap.hidden = isUnsched;
        if (moveTargetTime && moveFlexCheck) {
            moveTargetTime.disabled = isUnsched || moveFlexCheck.checked;
        }
    }
    moveDestMode?.addEventListener('change', syncMoveModalFields);
    moveFlexCheck?.addEventListener('change', syncMoveModalFields);

    function openMoveModal(taskId, triggerEl) {
        const task = state.tasksById[String(taskId)];
        if (!canEdit || !task || !moveModalWrap) return;
        state.lastTriggerEl = triggerEl || document.activeElement;

        document.getElementById('cnmWpMoveTaskId').value = task.id;
        document.getElementById('cnmWpMoveCurrentDate').value = task.scheduled_date || '';
        document.getElementById('cnmWpMoveTaskSummary').textContent = task.title + ' (' + task.subject + ' · ' + task.duration_formatted + ')';
        document.getElementById('cnmWpMoveErrorBox').hidden = true;

        moveDestMode.value = 'scheduled';
        const defaultTargetDate = task.scheduled_date || state.selectedDate || (state.viewModel.clock && state.viewModel.clock.today_date) || '';
        moveTargetDate.value = defaultTargetDate;
        moveTargetTime.value = task.start_time || getSuggestedStartForDate(defaultTargetDate);
        moveFlexCheck.checked = false;
        syncMoveModalFields();

        moveModalWrap.hidden = false;
        moveTargetDate.focus();
    }

    function closeMoveModal(restoreFocus) {
        if (!moveModalWrap || moveModalWrap.hidden) return;
        moveModalWrap.hidden = true;
        if (restoreFocus && state.lastTriggerEl && typeof state.lastTriggerEl.focus === 'function') {
            state.lastTriggerEl.focus();
        }
    }

    document.getElementById('cnmWpMoveModalCloseBtn')?.addEventListener('click', function () { closeMoveModal(true); });
    document.getElementById('cnmWpMoveCancelBtn')?.addEventListener('click', function () { closeMoveModal(true); });

    document.getElementById('cnmWpMoveConfirmBtn')?.addEventListener('click', async function () {
        if (!canEdit) return;
        const tid = document.getElementById('cnmWpMoveTaskId').value;
        const curDate = document.getElementById('cnmWpMoveCurrentDate').value;
        const isUnsched = moveDestMode.value === 'unscheduled';
        const errBox = document.getElementById('cnmWpMoveErrorBox');
        const errTxt = document.getElementById('cnmWpMoveErrorText');

        const payload = {
            task_id: tid,
            current_date: curDate,
            expected_revision: state.revision
        };
        if (isUnsched) {
            payload.move_to_unscheduled = true;
        } else {
            if (!moveTargetDate.value) {
                errBox.hidden = false;
                errTxt.textContent = 'Please select a target date.';
                return;
            }
            const targetStartHm = moveFlexCheck.checked ? 'Flexible' : (moveTargetTime.value || '16:00');
            const movingTask = state.tasksById[String(tid)];
            if (!moveFlexCheck.checked && movingTask && !movingTask.is_untimed && movingTask.duration > 0) {
                const crossErr = validateTimedBlockFitsWithinDay(false, false, false, targetStartHm, movingTask.duration);
                if (crossErr) {
                    errBox.hidden = false;
                    errTxt.textContent = crossErr;
                    setGlobalStatus('error', crossErr);
                    moveTargetTime.focus();
                    return;
                }
            }
            payload.new_date = moveTargetDate.value;
            payload.start_time = targetStartHm;
        }

        setGlobalStatus('saving', 'Saving reschedule…');
        try {
            const res = await apiRequest('POST', '/task/update', payload);
            if (res.ok && res.data && res.data.status === 'ok') {
                closeMoveModal(true);
                if (res.data.planner_view) {
                    applyNewViewModel(res.data.planner_view);
                }
                setGlobalStatus('ok', res.data.message || 'Task rescheduled');
                return;
            }
            if (res.status === 409 && res.data && res.data.planner_view) {
                applyNewViewModel(res.data.planner_view);
                state.pendingConflictRecord = {
                    endpoint: '/task/update',
                    payload: Object.assign({}, payload, { expected_revision: state.revision }),
                    description: 'Reschedule study block'
                };
                renderConflictBanner();
                closeMoveModal(false);
                setGlobalStatus('error', 'Concurrent update detected — review conflict banner');
                return;
            }
            const msg = (res.data && res.data.error) || 'Could not reschedule right now. Please retry.';
            errBox.hidden = false;
            errTxt.textContent = msg;
            setGlobalStatus('error', msg);
        } catch (err) {
            errBox.hidden = false;
            errTxt.textContent = 'Network error while saving move. Your selection is preserved.';
            setGlobalStatus('error', 'Reschedule failed');
        }
    });

    // ─── Availability, Buffer & Fixed Commitments Modal Controller ───
    const availModalWrap = document.getElementById('cnmWpAvailabilityModalWrap');
    const availWeeklyInput = document.getElementById('cnmWpAvailWeeklyHours');
    const availBufferInput = document.getElementById('cnmWpAvailBufferMinutes');
    const availExclCheck = document.getElementById('cnmWpAvailExcludedCheckbox');
    const openWindowsContainer = document.getElementById('cnmWpOpenWindowsRows');
    const fixedCommitmentsContainer = document.getElementById('cnmWpFixedCommitmentsRows');

    function appendCommitmentRowDom(fc) {
        if (!fixedCommitmentsContainer) return;
        const row = document.createElement('div');
        row.className = 'cnm-wp-commitment-row';
        const selDays = Array.isArray(fc && fc.days) ? fc.days : ['Monday', 'Wednesday', 'Friday'];

        const dayPillsHtml = DAYS_OF_WEEK.map(function (dName) {
            const checked = selDays.indexOf(dName) !== -1 ? ' checked' : '';
            return (
                '<label class="cnm-wp-day-check-pill">' +
                    '<input type="checkbox" value="' + dName + '"' + checked + '> ' +
                    '<span>' + DAY_SHORT_MAP[dName] + '</span>' +
                '</label>'
            );
        }).join('');

        row.innerHTML = (
            '<div style="display:flex; gap:8px; width:100%; flex-wrap:wrap; align-items:center;">' +
                '<input type="text" class="cnm-wp-input cnm-wp-fc-title" style="flex:1; min-width:160px;" placeholder="e.g., Coaching class" value="' + escapeHtml((fc && fc.title) || '') + '">' +
                '<input type="time" class="cnm-wp-input cnm-wp-fc-start" style="width:128px;" value="' + escapeHtml((fc && fc.start_time) || '17:30') + '">' +
                '<span>to</span>' +
                '<input type="time" class="cnm-wp-input cnm-wp-fc-end" style="width:128px;" value="' + escapeHtml((fc && fc.end_time) || '18:30') + '">' +
                '<button type="button" class="cnm-wp-btn cnm-wp-btn--danger cnm-wp-fc-remove-btn" aria-label="Remove fixed commitment">Remove</button>' +
            '</div>' +
            '<div class="cnm-wp-day-checks" style="width:100%; margin-top:4px;">' + dayPillsHtml + '</div>'
        );

        row.querySelector('.cnm-wp-fc-remove-btn')?.addEventListener('click', function () {
            row.remove();
        });
        fixedCommitmentsContainer.appendChild(row);
    }

    function openAvailabilityModal(focusBuffer, triggerEl) {
        if (!canEdit || !availModalWrap) return;
        state.lastTriggerEl = triggerEl || document.activeElement;
        const settings = (state.viewModel && state.viewModel.availability_settings) || {};
        document.getElementById('cnmWpAvailErrorBox').hidden = true;

        availWeeklyInput.value = (settings.is_set && settings.weekly_hours != null) ? String(settings.weekly_hours) : '';
        availBufferInput.value = settings.buffer_minutes != null ? String(settings.buffer_minutes) : '0';
        availExclCheck.checked = settings.commitments_excluded_from_budget !== false;

        if (openWindowsContainer) {
            const winMap = settings.open_windows || {};
            openWindowsContainer.innerHTML = DAYS_OF_WEEK.map(function (dName) {
                const firstWin = (Array.isArray(winMap[dName]) && winMap[dName][0]) ? winMap[dName][0] : null;
                return (
                    '<div class="cnm-wp-window-row" data-window-day="' + dName + '">' +
                        '<strong style="width:94px; font-size:13px;">' + dName + '</strong>' +
                        '<input type="time" class="cnm-wp-input cnm-wp-ow-start" style="width:132px;" aria-label="' + dName + ' open window start" value="' + escapeHtml(firstWin ? firstWin.start : '') + '">' +
                        '<span>to</span>' +
                        '<input type="time" class="cnm-wp-input cnm-wp-ow-end" style="width:132px;" aria-label="' + dName + ' open window end" value="' + escapeHtml(firstWin ? firstWin.end : '') + '">' +
                        '<button type="button" class="cnm-wp-btn cnm-wp-btn--subtle cnm-wp-ow-clear-btn" style="padding:4px 10px; font-size:12.5px;">Clear</button>' +
                    '</div>'
                );
            }).join('');

            openWindowsContainer.querySelectorAll('.cnm-wp-ow-clear-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const r = btn.closest('.cnm-wp-window-row');
                    if (!r) return;
                    const s = r.querySelector('.cnm-wp-ow-start');
                    const e = r.querySelector('.cnm-wp-ow-end');
                    if (s) s.value = '';
                    if (e) e.value = '';
                });
            });
        }

        if (fixedCommitmentsContainer) {
            fixedCommitmentsContainer.innerHTML = '';
            const fcs = Array.isArray(settings.fixed_commitments) ? settings.fixed_commitments : [];
            fcs.forEach(function (fc) {
                appendCommitmentRowDom(fc);
            });
        }

        availModalWrap.hidden = false;
        if (focusBuffer && availBufferInput) {
            availBufferInput.focus();
        } else if (availWeeklyInput) {
            availWeeklyInput.focus();
        }
    }

    function closeAvailabilityModal(restoreFocus) {
        if (!availModalWrap || availModalWrap.hidden) return;
        availModalWrap.hidden = true;
        if (restoreFocus && state.lastTriggerEl && typeof state.lastTriggerEl.focus === 'function') {
            state.lastTriggerEl.focus();
        }
    }

    document.getElementById('cnmWpAddCommitmentRowBtn')?.addEventListener('click', function () {
        appendCommitmentRowDom({ title: '', start_time: '17:30', end_time: '18:30', days: ['Thursday'] });
    });
    document.getElementById('cnmWpAvailCloseBtn')?.addEventListener('click', function () { closeAvailabilityModal(true); });
    document.getElementById('cnmWpAvailCancelBtn')?.addEventListener('click', function () { closeAvailabilityModal(true); });

    document.getElementById('cnmWpAvailSaveBtn')?.addEventListener('click', async function () {
        if (!canEdit) return;
        const errBox = document.getElementById('cnmWpAvailErrorBox');
        const errTxt = document.getElementById('cnmWpAvailErrorText');
        errBox.hidden = true;

        const openWindows = {};
        openWindowsContainer?.querySelectorAll('.cnm-wp-window-row').forEach(function (row) {
            const dName = row.getAttribute('data-window-day') || '';
            const st = (row.querySelector('.cnm-wp-ow-start')?.value || '').trim();
            const en = (row.querySelector('.cnm-wp-ow-end')?.value || '').trim();
            openWindows[dName] = (st && en) ? [{ start: st, end: en }] : [];
        });

        const fixedCommitments = [];
        fixedCommitmentsContainer?.querySelectorAll('.cnm-wp-commitment-row').forEach(function (row) {
            const title = (row.querySelector('.cnm-wp-fc-title')?.value || '').trim();
            if (!title) return;
            const st = (row.querySelector('.cnm-wp-fc-start')?.value || '').trim();
            const en = (row.querySelector('.cnm-wp-fc-end')?.value || '').trim();
            const days = [];
            row.querySelectorAll('.cnm-wp-day-checks input[type="checkbox"]:checked').forEach(function (cb) {
                days.push(cb.value);
            });
            fixedCommitments.push({
                title: title,
                recurrence: 'weekly',
                days: days,
                start_time: st,
                end_time: en
            });
        });

        const rawWeeklyStr = (availWeeklyInput.value || '').trim();
        const payload = {
            weekly_availability_hours: rawWeeklyStr === '' ? null : parseFloat(rawWeeklyStr),
            buffer_minutes: parseInt(availBufferInput.value || '0', 10) || 0,
            commitments_excluded_from_budget: !!availExclCheck.checked,
            open_windows: openWindows,
            fixed_commitments: fixedCommitments,
            expected_revision: state.revision
        };

        setGlobalStatus('saving', 'Saving availability…');
        try {
            const res = await apiRequest('POST', '/availability', payload);
            if (res.ok && res.data && res.data.status === 'ok') {
                closeAvailabilityModal(true);
                if (res.data.planner_view) {
                    applyNewViewModel(res.data.planner_view);
                }
                setGlobalStatus('ok', 'Availability & commitments saved');
                return;
            }
            const msg = (res.data && res.data.error) || 'Could not save availability settings. Your edits are preserved.';
            errBox.hidden = false;
            errTxt.textContent = msg;
            setGlobalStatus('error', msg);
        } catch (err) {
            errBox.hidden = false;
            errTxt.textContent = 'Network error while saving availability. Your edits are preserved.';
            setGlobalStatus('error', 'Availability save failed');
        }
    });

    // ─── Recovery, Unsaved-Move & Conflict Banner Button Handlers ───
    document.getElementById('cnmWpRecoveryRetryBtn')?.addEventListener('click', function () {
        if (!canEdit || !state.failedSaveRecord) return;
        const rec = state.failedSaveRecord;
        if (drawer && !drawer.hidden && (rec.endpoint === '/task/create' || rec.endpoint === '/task/update')) {
            const req = validateAndBuildDrawerRequest();
            if (!req) return;
            executeMutationRecord(req.endpoint, req.payload, 'Unsaved draft for "' + req.titleTrimmed + '"', true);
            return;
        }
        rec.payload.expected_revision = state.revision;
        executeMutationRecord(rec.endpoint, rec.payload, rec.description, true);
    });

    document.getElementById('cnmWpRecoveryReopenBtn')?.addEventListener('click', function () {
        if (!state.failedSaveRecord) return;
        const p = state.failedSaveRecord.payload || {};
        if (p.task_id && state.tasksById[p.task_id]) {
            openDrawerForTask(p.task_id, document.getElementById('cnmWpRecoveryReopenBtn'));
        } else {
            openDrawerForCreate(p.date || state.selectedDate, p.start_time || undefined, document.getElementById('cnmWpRecoveryReopenBtn'));
        }
        applyDraftPayloadToDrawerInputs(p);
    });

    document.getElementById('cnmWpRecoveryDiscardBtn')?.addEventListener('click', function () {
        persistRecoveryRecord(null);
        setGlobalStatus('ok', 'Discarded unsaved local draft');
    });

    document.getElementById('cnmWpRetryMoveBtn')?.addEventListener('click', function () {
        if (!state.unsavedMove) return;
        const um = state.unsavedMove;
        const p = um.payload || {};
        performDragMove(um.taskId, p.new_date || '', p.start_time || '16:00', !!p.move_to_unscheduled);
    });

    document.getElementById('cnmWpDiscardMoveBtn')?.addEventListener('click', function () {
        state.unsavedMove = null;
        renderUnsavedMoveBanner();
        setGlobalStatus('ok', 'Dismissed unsaved move');
    });

    document.getElementById('cnmWpConflictApplyBtn')?.addEventListener('click', function () {
        if (!state.pendingConflictRecord) return;
        const rec = state.pendingConflictRecord;
        rec.payload.expected_revision = state.revision;
        executeMutationRecord(rec.endpoint, rec.payload, rec.description, true);
    });

    document.getElementById('cnmWpConflictDismissBtn')?.addEventListener('click', function () {
        state.pendingConflictRecord = null;
        renderConflictBanner();
    });

    // ─── Top-Level & Delegated Event Wiring ───
    document.getElementById('cnmWpPrevWeekBtn')?.addEventListener('click', function (ev) {
        const wk = ev.currentTarget.getAttribute('data-target-week') || '';
        loadWeekView(wk, '', state.fullDayRange);
    });
    document.getElementById('cnmWpNextWeekBtn')?.addEventListener('click', function (ev) {
        const wk = ev.currentTarget.getAttribute('data-target-week') || '';
        loadWeekView(wk, '', state.fullDayRange);
    });
    document.getElementById('cnmWpThisWeekBtn')?.addEventListener('click', function (ev) {
        const wk = ev.currentTarget.getAttribute('data-this-week') || '';
        const today = (state.viewModel.clock && state.viewModel.clock.today_date) || '';
        loadWeekView(wk, today, state.fullDayRange);
    });
    document.getElementById('cnmWpToggleFullDayBtn')?.addEventListener('click', function () {
        state.fullDayRange = !state.fullDayRange;
        const wk = (state.viewModel.week && state.viewModel.week.active_week_key) || '';
        loadWeekView(wk, state.selectedDate, state.fullDayRange);
    });

    document.getElementById('cnmWpSuggestedJumpBtn')?.addEventListener('click', function () {
        const card = document.getElementById('cnmWpSuggestionsCard');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });

    document.getElementById('cnmWpAddTaskBtn')?.addEventListener('click', function (ev) {
        openDrawerForCreate(state.selectedDate, undefined, ev.currentTarget);
    });
    document.getElementById('cnmWpMobileAddTaskBtn')?.addEventListener('click', function (ev) {
        openDrawerForCreate(state.selectedDate, undefined, ev.currentTarget);
    });

    document.getElementById('cnmWpEditAvailabilityBtn')?.addEventListener('click', function (ev) {
        openAvailabilityModal(false, ev.currentTarget);
    });
    document.getElementById('cnmWpMobileAvailabilityBtn')?.addEventListener('click', function (ev) {
        openAvailabilityModal(false, ev.currentTarget);
    });
    document.getElementById('cnmWpReserveBufferBtn')?.addEventListener('click', function (ev) {
        openAvailabilityModal(true, ev.currentTarget);
    });

    document.querySelectorAll('[data-wp-view-mode]').forEach(function (tabBtn) {
        tabBtn.addEventListener('click', function () {
            state.desktopViewMode = tabBtn.getAttribute('data-wp-view-mode') || 'week';
            renderDesktopWeekCalendar(state.viewModel);
        });
    });

    // Delegated click handler for dynamic calendar blocks, day selectors, quick-add, move, unschedule & suggestions
    shell.addEventListener('click', function (ev) {
        const target = ev.target instanceof Element ? ev.target : null;
        if (!target) return;

        const addDayBtn = target.closest('[data-wp-add-on-day]');
        if (addDayBtn) {
            ev.preventDefault();
            const dStr = addDayBtn.getAttribute('data-wp-add-on-day') || '';
            const sugStart = addDayBtn.getAttribute('data-suggested-start') || undefined;
            openDrawerForCreate(dStr, sugStart, addDayBtn);
            return;
        }

        const selDayBtn = target.closest('[data-wp-select-day]');
        if (selDayBtn) {
            ev.preventDefault();
            selectDay(selDayBtn.getAttribute('data-wp-select-day') || '');
            return;
        }

        const openTaskBtn = target.closest('[data-wp-open-task]');
        if (openTaskBtn) {
            ev.preventDefault();
            openDrawerForTask(openTaskBtn.getAttribute('data-wp-open-task') || '', openTaskBtn);
            return;
        }

        const moveTaskBtn = target.closest('[data-wp-move-task]');
        if (moveTaskBtn) {
            ev.preventDefault();
            openMoveModal(moveTaskBtn.getAttribute('data-wp-move-task') || '', moveTaskBtn);
            return;
        }

        const unschedTaskBtn = target.closest('[data-wp-unschedule-task]');
        if (unschedTaskBtn) {
            ev.preventDefault();
            returnTaskToUnscheduled(unschedTaskBtn.getAttribute('data-wp-unschedule-task') || '');
            return;
        }

        const revSugBtn = target.closest('[data-wp-review-suggestion]');
        if (revSugBtn) {
            ev.preventDefault();
            openDrawerForSuggestion(revSugBtn.getAttribute('data-wp-review-suggestion') || '', revSugBtn);
            return;
        }
    });

    // Global Escape key closes topmost modal/drawer cleanly
    document.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        if (moveModalWrap && !moveModalWrap.hidden) {
            ev.preventDefault();
            closeMoveModal(true);
            return;
        }
        if (availModalWrap && !availModalWrap.hidden) {
            ev.preventDefault();
            closeAvailabilityModal(true);
            return;
        }
        if (drawer && !drawer.hidden) {
            ev.preventDefault();
            closeTaskDrawer(true);
            return;
        }
        closeMobileNav(true);
    });

    // Hydrate Desktop List view & any local unsaved recovery draft (zero network writes!)
    renderDesktopListView(state.viewModel);
    loadPersistedRecoveryRecord();
})();
