/**
 * CNM REFOCUS — Daily Missions v1 Client Controller
 *
 * Operates strictly over `/wp-json/cnm-dashboard/v1/refocus/daily-missions/*`
 * backed by the canonical `power_planner/default` store.
 *
 * Enforces:
 * - Zero database mutations on load, reload, or day navigation.
 * - Student-configured timezone & calendar date navigation (`Previous day`, `Today`, `Next day`)
 *   with midnight rollover detection that never auto-moves yesterday's unfinished work.
 * - Single clear Record Outcome dialog (Completed, Partially completed, Blocked, Couldn't start)
 *   keeping allocated time, actual recorded Focus Block time, manual study time, and completion separate.
 * - Stable `action_id` + SHA-256 payload reconciliation on lost responses (`409` modified-draft
 *   reconciliation), `expected_revision` concurrency protection, distinct `Saving` / `Saved` /
 *   `Not saved` / `Session expired` states, and verified `localStorage` draft recovery.
 */
(function () {
    'use strict';

    const shell = document.getElementById('cnmDmShell');
    if (!shell) {
        return;
    }

    const studentId = parseInt(shell.dataset.studentId || '0', 10) || 0;
    const canEdit = shell.dataset.canEdit === '1';
    const isParentView = shell.dataset.isParentView === '1';
    const restBaseUrl = (shell.dataset.restBaseUrl || '/wp-json/cnm-dashboard/v1/refocus/daily-missions').replace(/\/+$/, '');
    let restNonce = shell.dataset.restNonce || '';
    const storageKey = 'cnm_dm_draft_v1_u' + String(studentId);

    const state = {
        status: shell.dataset.missionsStatus || 'ok',
        vm: null,
        revision: 0,
        selectedDate: '',
        knownTodayDate: '',
        timezone: 'Asia/Kolkata',
        syncState: 'saved',
        isMutating: false,
        pendingRetryFn: null,
        removedSnapshot: null,
        lastFocusedBeforeModal: null,
        taskDraftSession: null,
        outcomeDraftSession: null,
        userToggledOverdueOpen: false,
        missionsIndex: new Map()
    };

    // ─── DOM References ───
    const els = {
        menuBtn: document.getElementById('cnmRhMenuBtn'),
        drawer: document.getElementById('cnmRhNavDrawer'),
        drawerCloseBtn: document.getElementById('cnmRhDrawerCloseBtn'),
        backdrop: document.getElementById('cnmRhBackdrop'),

        unavailableRetryBtn: document.getElementById('cnmDmUnavailableRetryBtn'),

        rolloverBanner: document.getElementById('cnmDmRolloverBanner'),
        rolloverText: document.getElementById('cnmDmRolloverText'),
        rolloverTodayBtn: document.getElementById('cnmDmRolloverTodayBtn'),

        alertBanner: document.getElementById('cnmDmAlertBanner'),
        alertTitle: document.getElementById('cnmDmAlertTitle'),
        alertMessage: document.getElementById('cnmDmAlertMessage'),
        alertRetryBtn: document.getElementById('cnmDmAlertRetryBtn'),
        alertLoginLink: document.getElementById('cnmDmAlertLoginLink'),
        alertDismissBtn: document.getElementById('cnmDmAlertDismissBtn'),

        storageWarningBanner: document.getElementById('cnmDmStorageWarningBanner'),

        draftRecoveryBanner: document.getElementById('cnmDmDraftRecoveryBanner'),
        draftRecoveryText: document.getElementById('cnmDmDraftRecoveryText'),
        resumeDraftBtn: document.getElementById('cnmDmResumeDraftBtn'),
        discardDraftBtn: document.getElementById('cnmDmDiscardDraftBtn'),

        undoBanner: document.getElementById('cnmDmUndoBanner'),
        undoText: document.getElementById('cnmDmUndoText'),
        undoBtn: document.getElementById('cnmDmUndoBtn'),
        undoDismissBtn: document.getElementById('cnmDmUndoDismissBtn'),

        relativeBadge: document.getElementById('cnmDmRelativeBadge'),
        timezoneBadge: document.getElementById('cnmDmTimezoneBadge'),
        streakBadge: document.getElementById('cnmDmStreakBadge'),
        syncStatusPill: document.getElementById('cnmDmSyncStatusPill'),
        dateHeading: document.getElementById('cnmDmDateHeading'),

        prevDayBtn: document.getElementById('cnmDmPrevDayBtn'),
        todayBtn: document.getElementById('cnmDmTodayBtn'),
        nextDayBtn: document.getElementById('cnmDmNextDayBtn'),
        addMissionBtn: document.getElementById('cnmDmAddMissionBtn'),
        openWeeklyPlannerLink: document.getElementById('cnmDmOpenWeeklyPlannerLink'),

        allocatedValue: document.getElementById('cnmDmAllocatedValue'),
        allocatedDetail: document.getElementById('cnmDmAllocatedDetail'),
        recordedValue: document.getElementById('cnmDmRecordedValue'),
        recordedDetail: document.getElementById('cnmDmRecordedDetail'),
        manualTimeDetail: document.getElementById('cnmDmManualTimeDetail'),
        completionPctLabel: document.getElementById('cnmDmCompletionPctLabel'),
        completedValue: document.getElementById('cnmDmCompletedValue'),
        completionProgressbar: document.getElementById('cnmDmCompletionProgressbar'),
        completionBarFill: document.getElementById('cnmDmCompletionBarFill'),
        completedDetail: document.getElementById('cnmDmCompletedDetail'),
        availabilityBtn: document.getElementById('cnmDmAvailabilityBtn'),
        availabilityValue: document.getElementById('cnmDmAvailabilityValue'),
        availabilityDetail: document.getElementById('cnmDmAvailabilityDetail'),

        workspaceBody: document.getElementById('cnmDmWorkspaceBody'),
        overdueSection: document.getElementById('cnmDmOverdueSection'),
        overdueDetails: document.getElementById('cnmDmOverdueDetails'),
        overdueSummaryToggle: document.getElementById('cnmDmOverdueSummaryToggle'),
        overdueCountBadge: document.getElementById('cnmDmOverdueCountBadge'),
        overdueHeading: document.getElementById('cnmDmOverdueHeading'),
        overdueSummaryHint: document.getElementById('cnmDmOverdueSummaryHint'),
        overdueList: document.getElementById('cnmDmOverdueList'),
        screenStateCard: document.getElementById('cnmDmScreenStateCard'),
        nextMissionSection: document.getElementById('cnmDmNextMissionSection'),
        nextMissionContainer: document.getElementById('cnmDmNextMissionContainer'),
        remainingSection: document.getElementById('cnmDmRemainingSection'),
        remainingList: document.getElementById('cnmDmRemainingList'),
        unscheduledSection: document.getElementById('cnmDmUnscheduledSection'),
        unscheduledList: document.getElementById('cnmDmUnscheduledList'),
        completedSection: document.getElementById('cnmDmCompletedSection'),
        completedDetails: document.getElementById('cnmDmCompletedDetails'),
        completedHeading: document.getElementById('cnmDmCompletedHeading'),
        completedList: document.getElementById('cnmDmCompletedList'),
        receiptsList: document.getElementById('cnmDmReceiptsList'),

        // 1. Record Outcome Modal
        outcomeModal: document.getElementById('cnmDmOutcomeModal'),
        outcomeCloseBtn: document.getElementById('cnmDmOutcomeCloseBtn'),
        outcomeCancelBtn: document.getElementById('cnmDmOutcomeCancelBtn'),
        outcomeForm: document.getElementById('cnmDmOutcomeForm'),
        outcomeTaskId: document.getElementById('cnmDmOutcomeTaskId'),
        outcomeMissionTitle: document.getElementById('cnmDmOutcomeMissionTitle'),
        choiceCompleted: document.getElementById('cnmDmChoiceCompleted'),
        choicePartial: document.getElementById('cnmDmChoicePartial'),
        choiceBlocked: document.getElementById('cnmDmChoiceBlocked'),
        choiceCouldNotStart: document.getElementById('cnmDmChoiceCouldNotStart'),
        panelCompleted: document.getElementById('cnmDmPanelCompleted'),
        criterionConfirmWrap: document.getElementById('cnmDmCriterionConfirmWrap'),
        confirmCriterionInput: document.getElementById('cnmDmConfirmCriterionInput'),
        criterionConfirmText: document.getElementById('cnmDmCriterionConfirmText'),
        panelPartial: document.getElementById('cnmDmPanelPartial'),
        partialCompletedMins: document.getElementById('cnmDmPartialCompletedMins'),
        partialRemainingMins: document.getElementById('cnmDmPartialRemainingMins'),
        partialRemainingUntimed: document.getElementById('cnmDmPartialRemainingUntimed'),
        partialNextStep: document.getElementById('cnmDmPartialNextStep'),
        panelBlocked: document.getElementById('cnmDmPanelBlocked'),
        blockedReason: document.getElementById('cnmDmBlockedReason'),
        blockedNextAction: document.getElementById('cnmDmBlockedNextAction'),
        panelReschedule: document.getElementById('cnmDmPanelReschedule'),
        remainingScheduleMode: document.getElementById('cnmDmRemainingScheduleMode'),
        remainingDateRow: document.getElementById('cnmDmRemainingDateRow'),
        remainingTargetDate: document.getElementById('cnmDmRemainingTargetDate'),
        remainingCustomDate: document.getElementById('cnmDmRemainingCustomDate'),
        outcomeStudyDate: document.getElementById('cnmDmOutcomeStudyDate'),
        outcomeNote: document.getElementById('cnmDmOutcomeNote'),
        manualMinutes: document.getElementById('cnmDmManualMinutes'),
        outcomeFormError: document.getElementById('cnmDmOutcomeFormError'),
        outcomeSubmitBtn: document.getElementById('cnmDmOutcomeSubmitBtn'),

        // 2. Add / Edit Mission Modal
        taskModal: document.getElementById('cnmDmTaskModal'),
        taskModalEyebrow: document.getElementById('cnmDmTaskModalEyebrow'),
        taskModalTitle: document.getElementById('cnmDmTaskModalTitle'),
        taskCloseBtn: document.getElementById('cnmDmTaskCloseBtn'),
        taskCancelBtn: document.getElementById('cnmDmTaskCancelBtn'),
        taskForm: document.getElementById('cnmDmTaskForm'),
        taskIdInput: document.getElementById('cnmDmTaskIdInput'),
        taskCurrentDateInput: document.getElementById('cnmDmTaskCurrentDateInput'),
        taskTitleInput: document.getElementById('cnmDmTaskTitleInput'),
        taskSubjectInput: document.getElementById('cnmDmTaskSubjectInput'),
        taskTypeInput: document.getElementById('cnmDmTaskTypeInput'),
        taskChapterInput: document.getElementById('cnmDmTaskChapterInput'),
        taskObjectiveInput: document.getElementById('cnmDmTaskObjectiveInput'),
        taskCriterionInput: document.getElementById('cnmDmTaskCriterionInput'),
        taskScheduleModeInput: document.getElementById('cnmDmTaskScheduleModeInput'),
        taskDateFieldWrap: document.getElementById('cnmDmTaskDateFieldWrap'),
        taskDateInput: document.getElementById('cnmDmTaskDateInput'),
        taskDurationInput: document.getElementById('cnmDmTaskDurationInput'),
        taskUntimedInput: document.getElementById('cnmDmTaskUntimedInput'),
        taskStartTimeWrap: document.getElementById('cnmDmTaskStartTimeWrap'),
        taskStartTimeInput: document.getElementById('cnmDmTaskStartTimeInput'),
        taskFormError: document.getElementById('cnmDmTaskFormError'),
        taskDeleteBtn: document.getElementById('cnmDmTaskDeleteBtn'),
        taskSubmitBtn: document.getElementById('cnmDmTaskSubmitBtn'),

        // 3. Choose Another Day Modal
        moveModal: document.getElementById('cnmDmMoveModal'),
        moveCloseBtn: document.getElementById('cnmDmMoveCloseBtn'),
        moveCancelBtn: document.getElementById('cnmDmMoveCancelBtn'),
        moveForm: document.getElementById('cnmDmMoveForm'),
        moveTaskIdInput: document.getElementById('cnmDmMoveTaskIdInput'),
        moveCurrentDateInput: document.getElementById('cnmDmMoveCurrentDateInput'),
        moveMissionTitle: document.getElementById('cnmDmMoveMissionTitle'),
        moveQuickDaySelect: document.getElementById('cnmDmMoveQuickDaySelect'),
        moveCustomDateInput: document.getElementById('cnmDmMoveCustomDateInput'),
        moveFormError: document.getElementById('cnmDmMoveFormError'),
        moveSubmitBtn: document.getElementById('cnmDmMoveSubmitBtn'),

        // 4. Availability Modal
        availabilityModal: document.getElementById('cnmDmAvailabilityModal'),
        availabilityCloseBtn: document.getElementById('cnmDmAvailabilityCloseBtn'),
        availabilityCancelBtn: document.getElementById('cnmDmAvailabilityCancelBtn'),
        availabilityForm: document.getElementById('cnmDmAvailabilityForm'),
        weeklyHoursInput: document.getElementById('cnmDmWeeklyHoursInput'),
        availabilityFormError: document.getElementById('cnmDmAvailabilityFormError'),
        availabilitySubmitBtn: document.getElementById('cnmDmAvailabilitySubmitBtn')
    };

    // ─── Utilities ───
    function escapeHtml(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function generateActionId(prefix) {
        const rand = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID().replace(/-/g, '')
            : (Date.now().toString(36) + Math.random().toString(36).slice(2, 12));
        return (prefix || 'dm_act') + '_' + rand;
    }

    function formatPct(num) {
        const n = Math.max(0, Math.min(100, Number(num) || 0));
        const fixed = n.toFixed(1).replace(/\.0$/, '');
        return fixed + '%';
    }

    function formatHoursClean(num) {
        const n = Number(num) || 0;
        return n.toFixed(1).replace(/\.0$/, '');
    }

    function parseHmToMinutes(hm) {
        if (!hm || typeof hm !== 'string') {
            return null;
        }
        const m = /^(\d{2}):(\d{2})$/.exec(hm.trim());
        if (!m) {
            return null;
        }
        const hh = parseInt(m[1], 10);
        const mm = parseInt(m[2], 10);
        if (hh < 0 || hh > 23 || mm < 0 || mm > 59) {
            return null;
        }
        return hh * 60 + mm;
    }

    function setSyncState(mode, customLabel) {
        state.syncState = mode;
        if (!els.syncStatusPill) {
            return;
        }
        const labels = {
            saving: 'Saving\u2026',
            saved: 'Saved',
            not_saved: 'Not saved',
            session_expired: 'Session expired'
        };
        els.syncStatusPill.dataset.syncState = mode;
        els.syncStatusPill.textContent = customLabel || labels[mode] || 'Saved';
    }

    // ─── Honest Verified Browser Draft Recovery (Section 8) ───
    function saveDraftToBrowserStorage(draftObj) {
        if (!canEdit || !draftObj) {
            return false;
        }
        try {
            if (window.__cnmDmForceStorageUnavailable === true) {
                throw new Error('Simulated browser storage unavailable');
            }
            if (!window.localStorage) {
                throw new Error('localStorage unavailable');
            }
            const payload = JSON.stringify({
                version: 1,
                student_id: studentId,
                saved_at: new Date().toISOString(),
                draft: draftObj
            });
            window.localStorage.setItem(storageKey, payload);
            const verify = window.localStorage.getItem(storageKey);
            if (verify !== payload) {
                throw new Error('localStorage readback mismatch');
            }
            if (els.storageWarningBanner) {
                els.storageWarningBanner.hidden = true;
            }
            return true;
        } catch (err) {
            if (els.storageWarningBanner) {
                els.storageWarningBanner.hidden = false;
            }
            if (els.draftRecoveryBanner) {
                els.draftRecoveryBanner.hidden = true;
            }
            return false;
        }
    }

    function readDraftFromBrowserStorage() {
        if (!canEdit) {
            return null;
        }
        try {
            if (window.__cnmDmForceStorageUnavailable === true || !window.localStorage) {
                return null;
            }
            const raw = window.localStorage.getItem(storageKey);
            if (!raw) {
                return null;
            }
            const parsed = JSON.parse(raw);
            if (!parsed || parsed.student_id !== studentId || !parsed.draft) {
                return null;
            }
            return parsed.draft;
        } catch (err) {
            return null;
        }
    }

    function clearDraftFromBrowserStorage() {
        try {
            if (window.localStorage) {
                window.localStorage.removeItem(storageKey);
            }
        } catch (err) {
            // Ignore cleanup errors when storage is locked
        }
        if (els.draftRecoveryBanner) {
            els.draftRecoveryBanner.hidden = true;
        }
    }

    function checkPendingBrowserDraftOnLoad() {
        const draft = readDraftFromBrowserStorage();
        if (!draft || !els.draftRecoveryBanner) {
            return;
        }
        let summaryLabel = 'You have an unsaved draft from earlier in this browser. It has not been saved to your canonical plan yet.';
        if (draft.kind === 'task' && draft.fields && draft.fields.title) {
            summaryLabel = 'Unsaved mission draft "' + draft.fields.title + '" recovered locally (not saved to your plan yet).';
        } else if (draft.kind === 'outcome' && draft.missionTitle) {
            summaryLabel = 'Unsaved outcome draft for "' + draft.missionTitle + '" recovered locally (not saved to your plan yet).';
        }
        if (els.draftRecoveryText) {
            els.draftRecoveryText.textContent = summaryLabel;
        }
        els.draftRecoveryBanner.hidden = false;
        setSyncState('not_saved', 'Not saved');
    }

    // ─── Alert / Session Expired / Reconciliation Banner Helpers ───
    function showAlertBanner(opts) {
        if (!els.alertBanner) {
            return;
        }
        const title = opts.title || 'Not saved';
        const message = opts.message || 'Your changes could not be saved yet. Your draft is preserved.';
        const isSessionExpired = Boolean(opts.sessionExpired);
        const retryLabel = opts.retryLabel || 'Retry save';

        if (els.alertTitle) {
            els.alertTitle.textContent = title + ': ';
        }
        if (els.alertMessage) {
            els.alertMessage.textContent = message;
        }
        if (els.alertLoginLink) {
            els.alertLoginLink.hidden = !isSessionExpired;
        }
        if (els.alertRetryBtn) {
            els.alertRetryBtn.hidden = !opts.onRetry;
            els.alertRetryBtn.textContent = retryLabel;
        }
        state.pendingRetryFn = typeof opts.onRetry === 'function' ? opts.onRetry : null;
        els.alertBanner.hidden = false;
    }

    function hideAlertBanner() {
        if (els.alertBanner) {
            els.alertBanner.hidden = true;
        }
        state.pendingRetryFn = null;
    }

    function showFormError(el, msg) {
        if (!el) {
            return;
        }
        el.textContent = msg;
        el.hidden = !msg;
    }

    // ─── REST Client ───
    async function apiRequest(method, path, bodyObj, queryObj) {
        let url = restBaseUrl + (path || '');
        const params = new URLSearchParams();
        if (isParentView && studentId > 0) {
            params.set('student_id', String(studentId));
        }
        if (queryObj && typeof queryObj === 'object') {
            Object.keys(queryObj).forEach(function (k) {
                if (queryObj[k] !== undefined && queryObj[k] !== null && queryObj[k] !== '') {
                    params.set(k, String(queryObj[k]));
                }
            });
        }
        const qs = params.toString();
        if (qs) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
        }

        const headers = {
            'Accept': 'application/json'
        };
        if (restNonce) {
            headers['X-WP-Nonce'] = restNonce;
        }
        const fetchOpts = {
            method: method,
            credentials: 'same-origin',
            headers: headers
        };
        if (method !== 'GET' && bodyObj !== undefined) {
            headers['Content-Type'] = 'application/json';
            fetchOpts.body = JSON.stringify(bodyObj);
        }

        let response;
        try {
            response = await window.fetch(url, fetchOpts);
        } catch (networkErr) {
            return {
                ok: false,
                httpStatus: 0,
                networkError: true,
                data: {
                    error_code: 'network_error',
                    error: 'Network connection interrupted before confirmation arrived. Your draft is preserved.'
                }
            };
        }

        const refreshedNonce = response.headers.get('X-WP-Nonce');
        if (refreshedNonce) {
            restNonce = refreshedNonce;
        }

        let data = {};
        try {
            data = await response.json();
        } catch (parseErr) {
            data = {};
        }

        return {
            ok: response.ok,
            httpStatus: response.status,
            networkError: false,
            data: data || {}
        };
    }

    function isSessionExpiredResponse(res) {
        if (!res) {
            return false;
        }
        if (res.httpStatus === 401) {
            return true;
        }
        if (res.httpStatus === 403) {
            const code = (res.data && (res.data.code || res.data.error_code)) || '';
            if (code === 'rest_cookie_invalid_nonce' || code === 'authentication_required' || code === 'rest_forbidden_context') {
                return true;
            }
        }
        return false;
    }

    // ─── View Model Indexing & Rendering ───
    function indexMissions(vm) {
        state.missionsIndex.clear();
        if (!vm) {
            return;
        }
        const lists = [
            vm.overdue_missions || [],
            vm.next_mission ? [vm.next_mission] : [],
            vm.remaining_missions || [],
            vm.unscheduled_missions || [],
            vm.completed_missions || []
        ];
        lists.forEach(function (arr) {
            arr.forEach(function (m) {
                if (m && m.id) {
                    state.missionsIndex.set(String(m.id), m);
                }
            });
        });
    }

    function renderSubjectBadge(subject, subjectKey) {
        const label = subject || 'General';
        const key = String(subjectKey || label).toLowerCase().replace(/[^a-z]/g, '');
        const allowed = ['physics', 'chemistry', 'mathematics', 'biology'];
        const mod = allowed.indexOf(key) !== -1 ? (' cnm-refocus-subject-badge--' + key) : '';
        return (
            '<span class="cnm-refocus-subject-badge' + mod + '">' +
                '<span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>' +
                '<span>' + escapeHtml(label) + '</span>' +
            '</span>'
        );
    }

    function renderMissionCard(m, context) {
        const taskId = String(m.id || '');
        const isSpotlight = context === 'spotlight';
        const isOverdue = context === 'overdue';
        const isUnscheduled = context === 'unscheduled';
        const isCompleted = context === 'completed' || Boolean(m.is_completed);
        const isHighlighted = state.vm && state.vm.highlight_task_id && String(state.vm.highlight_task_id) === taskId;

        const classes = ['cnm-dm-mission-card'];
        if (isSpotlight) {
            classes.push('cnm-dm-mission-card--spotlight');
        }
        if (isOverdue) {
            classes.push('cnm-dm-mission-card--overdue');
        }
        if (isCompleted) {
            classes.push('cnm-dm-mission-card--completed');
        }
        if (isHighlighted) {
            classes.push('cnm-dm-mission-card--highlighted');
        }

        const badgeInfo = m.outcome_badge || { key: isCompleted ? 'completed' : 'not_started', label: isCompleted ? 'Completed' : 'Not started' };
        const hasDuration = Boolean(m.has_duration && m.duration);
        const durationPillClass = hasDuration ? 'cnm-dm-pill' : 'cnm-dm-pill cnm-dm-pill--untimed';
        const durationText = m.duration_label || (hasDuration ? (m.duration + ' min') : 'Untimed');

        let pillsHtml = renderSubjectBadge(m.subject, m.subject_key);
        if (isOverdue && m.scheduled_date_label) {
            pillsHtml += '<span class="cnm-dm-pill cnm-dm-pill--overdue">Scheduled: ' + escapeHtml(m.scheduled_date_label) + '</span>';
        }
        if (m.scheduled_time_label) {
            pillsHtml += '<span class="cnm-dm-pill cnm-dm-pill--time">' + escapeHtml(m.scheduled_time_label) + '</span>';
        }
        pillsHtml += '<span class="' + durationPillClass + '">' + escapeHtml(durationText) + '</span>';
        if (m.task_type) {
            pillsHtml += '<span class="cnm-dm-pill">' + escapeHtml(m.task_type) + '</span>';
        }
        if (m.focus_sessions && m.focus_sessions.label) {
            const focusUnavail = m.focus_sessions.status === 'unavailable';
            const focusCls = focusUnavail ? 'cnm-dm-pill cnm-dm-pill--overdue' : 'cnm-dm-pill cnm-dm-pill--focus';
            pillsHtml += '<span class="' + focusCls + '" data-focus-status="' + escapeHtml(m.focus_sessions.status || 'ok') + '">' + escapeHtml(m.focus_sessions.label) + '</span>';
        }
        const dayManualMins = (m.day_manual_reported_minutes !== undefined && m.day_manual_reported_minutes !== null)
            ? Number(m.day_manual_reported_minutes)
            : Number(m.manual_reported_minutes || 0);
        if (dayManualMins > 0) {
            pillsHtml += '<span class="cnm-dm-pill">Manual report: ' + escapeHtml(String(dayManualMins)) + 'm</span>';
        }

        const statusBadgeHtml =
            '<span class="cnm-dm-status-badge cnm-dm-status-badge--' + escapeHtml(badgeInfo.key) + '">' +
                escapeHtml(badgeInfo.label) +
            '</span>';

        const titleText = m.title || m.chapter || 'Study mission';
        const chapterText = (m.chapter && m.chapter.trim() !== '' && m.chapter.trim() !== titleText.trim())
            ? m.chapter.trim()
            : '';
        const objectiveText = (m.objective && m.objective.trim() !== '' && m.objective.trim() !== titleText.trim())
            ? m.objective.trim()
            : (isSpotlight ? ('Objective: Complete ' + titleText) : '');

        let bodyExtras = '';
        if (chapterText) {
            bodyExtras += '<div class="cnm-dm-mission-chapter">Chapter: ' + escapeHtml(chapterText) + '</div>';
        }
        if (objectiveText) {
            bodyExtras += '<p class="cnm-dm-mission-objective">' + escapeHtml(objectiveText) + '</p>';
        }
        if (m.completion_criterion) {
            bodyExtras +=
                '<div class="cnm-dm-mission-criterion">' +
                    '<strong>Completion criterion:</strong> ' + escapeHtml(m.completion_criterion) +
                '</div>';
        }
        if (m.priority_reason) {
            bodyExtras +=
                '<div class="cnm-dm-mission-priority-reason">' +
                    '<strong>Why prioritised:</strong> ' + escapeHtml(m.priority_reason) +
                '</div>';
        }
        if (m.outcome_state === 'partial' && (m.next_step || m.completed_effort_minutes)) {
            const parts = [];
            if (m.completed_effort_minutes) {
                parts.push(m.completed_effort_minutes + ' min recorded earlier');
            }
            if (m.next_step) {
                parts.push('Next step: ' + m.next_step);
            }
            bodyExtras += '<div class="cnm-dm-mission-progress-note">' + escapeHtml(parts.join(' \u00B7 ')) + '</div>';
        } else if (m.outcome_state === 'blocked' && (m.blocked_reason || m.next_step)) {
            const bParts = [];
            if (m.blocked_reason) {
                bParts.push('Blocker: ' + m.blocked_reason);
            }
            if (m.next_step) {
                bParts.push('Next action: ' + m.next_step);
            }
            bodyExtras += '<div class="cnm-dm-mission-progress-note">' + escapeHtml(bParts.join(' \u00B7 ')) + '</div>';
        }
        if (!isParentView && isCompleted && m.completion_note) {
            bodyExtras += '<div class="cnm-dm-mission-progress-note"><strong>Reflection:</strong> ' + escapeHtml(m.completion_note) + '</div>';
        }

        // Honest missing destination diagnosis (Section 5: no fake lesson button)
        if (!isParentView && m.destination && !m.destination.available && m.destination.missing_reason) {
            bodyExtras +=
                '<div class="cnm-dm-destination-missing" data-missing-destination="1">' +
                    '<strong>Linked activity unavailable:</strong> ' + escapeHtml(m.destination.missing_reason) +
                '</div>';
        }

        let actionsHtml = '';
        if (canEdit) {
            const curDate = m.scheduled_date || '';
            let leftBtns = '';
            let rightBtns = '';

            if (isCompleted) {
                rightBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="reopen-task" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        'Reopen mission' +
                    '</button>';
            } else if (isOverdue) {
                const todayOpt = findTodayCapacityOption();
                const moveTodayLabel = (todayOpt && state.vm && state.vm.summary && state.vm.summary.availability && state.vm.summary.availability.is_set)
                    ? ('Move to today (' + todayOpt.capacity_label + ')')
                    : 'Move to today';
                leftBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" ' +
                        'data-dm-action="move-to-today" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        escapeHtml(moveTodayLabel) +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--secondary cnm-dm-btn--sm" ' +
                        'data-dm-action="choose-day" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        'Choose another day' +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="leave-unscheduled" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        'Leave unscheduled' +
                    '</button>';
                rightBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--secondary cnm-dm-btn--sm" ' +
                        'data-dm-action="record-outcome" data-task-id="' + escapeHtml(taskId) + '">' +
                        'Record outcome' +
                    '</button>';
            } else if (isUnscheduled) {
                const scheduleTargetLabel = (state.vm && state.vm.selected_day && state.vm.selected_day.is_today)
                    ? 'Move to today'
                    : ('Schedule for ' + ((state.vm && state.vm.selected_day && state.vm.selected_day.day_short) || 'selected day'));
                leftBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--gold cnm-dm-btn--sm" ' +
                        'data-dm-action="schedule-selected-day" data-task-id="' + escapeHtml(taskId) + '">' +
                        escapeHtml(scheduleTargetLabel) +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--secondary cnm-dm-btn--sm" ' +
                        'data-dm-action="choose-day" data-task-id="' + escapeHtml(taskId) + '" data-current-date="">' +
                        'Choose another day' +
                    '</button>';
                if (m.primary_action && m.primary_action.url) {
                    leftBtns +=
                        '<a class="cnm-dm-btn cnm-dm-btn--secondary cnm-dm-btn--sm" ' +
                           'href="' + escapeHtml(m.primary_action.url) + '" ' +
                           'data-dm-activity-kind="' + escapeHtml(m.primary_action.kind || '') + '">' +
                           escapeHtml(m.primary_action.label) +
                        '</a>';
                }
                rightBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="record-outcome" data-task-id="' + escapeHtml(taskId) + '">' +
                        'Record outcome' +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="edit-task" data-task-id="' + escapeHtml(taskId) + '">' +
                        'Edit' +
                    '</button>';
            } else {
                // Active scheduled mission on selected day (Next mission or Remaining mission)
                if (m.primary_action && m.primary_action.url) {
                    leftBtns +=
                        '<a class="cnm-dm-btn cnm-dm-btn--gold" ' +
                           'href="' + escapeHtml(m.primary_action.url) + '" ' +
                           'data-dm-activity-kind="' + escapeHtml(m.primary_action.kind || '') + '">' +
                           escapeHtml(m.primary_action.label) +
                        '</a>';
                }
                if (m.secondary_action && m.secondary_action.url) {
                    leftBtns +=
                        '<a class="cnm-dm-btn cnm-dm-btn--secondary" ' +
                           'href="' + escapeHtml(m.secondary_action.url) + '" ' +
                           'data-dm-activity-kind="' + escapeHtml(m.secondary_action.kind || '') + '">' +
                           escapeHtml(m.secondary_action.label) +
                        '</a>';
                }
                leftBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--secondary" ' +
                        'data-dm-action="record-outcome" data-task-id="' + escapeHtml(taskId) + '">' +
                        'Record outcome' +
                    '</button>';

                rightBtns +=
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="edit-task" data-task-id="' + escapeHtml(taskId) + '">' +
                        'Edit' +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="choose-day" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        'Move day' +
                    '</button>' +
                    '<button type="button" class="cnm-dm-btn cnm-dm-btn--ghost cnm-dm-btn--sm" ' +
                        'data-dm-action="leave-unscheduled" data-task-id="' + escapeHtml(taskId) + '" data-current-date="' + escapeHtml(curDate) + '">' +
                        'Leave unscheduled' +
                    '</button>';
            }

            actionsHtml =
                '<div class="cnm-dm-mission-actions">' +
                    '<div class="cnm-dm-actions-primary">' + leftBtns + '</div>' +
                    '<div class="cnm-dm-actions-secondary">' + rightBtns + '</div>' +
                '</div>';
        }

        return (
            '<article class="' + classes.join(' ') + '" data-mission-id="' + escapeHtml(taskId) + '" data-mission-context="' + escapeHtml(context) + '">' +
                '<div class="cnm-dm-mission-top">' +
                    '<div class="cnm-dm-meta-pills">' + pillsHtml + '</div>' +
                    statusBadgeHtml +
                '</div>' +
                '<div class="cnm-dm-mission-body">' +
                    '<h3 class="cnm-dm-mission-title">' + escapeHtml(titleText) + '</h3>' +
                    bodyExtras +
                '</div>' +
                actionsHtml +
            '</article>'
        );
    }

    function renderReceiptCard(r) {
        const details = [];
        if (r.completed_effort_minutes != null) {
            details.push(r.completed_effort_minutes + ' min completed on this day');
        }
        if (Number(r.manual_reported_minutes || 0) > 0) {
            details.push(r.manual_reported_minutes + 'm manual study time on this day');
        }
        if (r.where_now_label) {
            details.push(r.where_now_label);
        }
        if (r.next_step) {
            details.push('Next step: ' + r.next_step);
        }
        return (
            '<article class="cnm-dm-mission-card" data-receipt-task-id="' + escapeHtml(r.task_id || '') + '">' +
                '<div class="cnm-dm-mission-top">' +
                    '<div class="cnm-dm-meta-pills">' +
                        renderSubjectBadge(r.subject, r.subject_key) +
                        '<span class="cnm-dm-pill">Outcome receipt</span>' +
                    '</div>' +
                    '<span class="cnm-dm-status-badge cnm-dm-status-badge--' + escapeHtml(r.action || 'partial') + '">' +
                        escapeHtml(r.action_label || 'Recorded') +
                    '</span>' +
                '</div>' +
                '<div class="cnm-dm-mission-body">' +
                    '<h3 class="cnm-dm-mission-title">' + escapeHtml(r.title || 'Mission') + '</h3>' +
                    (details.length ? ('<p class="cnm-dm-mission-objective">' + escapeHtml(details.join(' \u00B7 ')) + '</p>') : '') +
                    (!isParentView && r.note ? ('<div class="cnm-dm-mission-progress-note">' + escapeHtml(r.note) + '</div>') : '') +
                '</div>' +
            '</article>'
        );
    }

    function renderStateActionBtn(act, isPrimary) {
        if (!act) {
            return '';
        }
        const cls = isPrimary ? 'cnm-dm-btn cnm-dm-btn--gold' : 'cnm-dm-btn cnm-dm-btn--secondary';
        if (act.kind === 'link' && act.url) {
            return '<a class="' + cls + '" href="' + escapeHtml(act.url) + '">' + escapeHtml(act.label) + '</a>';
        }
        return (
            '<button type="button" class="' + cls + '" data-dm-state-action="' + escapeHtml(act.kind || '') + '" ' +
                (act.url ? ('data-target-anchor="' + escapeHtml(act.url) + '"') : '') + '>' +
                escapeHtml(act.label || 'Continue') +
            '</button>'
        );
    }

    function renderScreenState(ss) {
        if (!els.screenStateCard) {
            return;
        }
        if (!ss || ss.mode === 'active_day') {
            els.screenStateCard.hidden = true;
            els.screenStateCard.innerHTML = '';
            return;
        }

        const isAllCompleted = ss.mode === 'all_completed';
        els.screenStateCard.className = 'cnm-dm-state-card' + (isAllCompleted ? ' cnm-dm-state-card--complete' : '');
        els.screenStateCard.dataset.screenMode = ss.mode || '';

        let extraHtml = '';

        if (Array.isArray(ss.setup_steps) && ss.setup_steps.length > 0) {
            extraHtml += '<div class="cnm-dm-setup-steps">';
            ss.setup_steps.forEach(function (step) {
                extraHtml +=
                    '<div class="cnm-dm-setup-step' + (step.done ? ' is-done' : '') + '">' +
                        '<span class="cnm-dm-setup-step-label">' + escapeHtml(step.label) + '</span>' +
                        '<span class="cnm-dm-setup-step-status">' + escapeHtml(step.status) + '</span>' +
                    '</div>';
            });
            extraHtml += '</div>';
        }

        if (Array.isArray(ss.subjects_guidance) && ss.subjects_guidance.length > 0 && ss.mode === 'no_ratings_no_plan') {
            extraHtml += '<div class="cnm-dm-subject-guidance-grid">';
            ss.subjects_guidance.forEach(function (sg) {
                extraHtml +=
                    '<div class="cnm-dm-subject-guidance-card">' +
                        '<div>' + renderSubjectBadge(sg.subject, sg.subject_key) + '</div>' +
                        '<div class="cnm-dm-subject-guidance-meta">' +
                            (sg.rated_count > 0 ? (escapeHtml(String(sg.rated_count)) + ' topics rated') : 'Not assessed yet') +
                        '</div>' +
                        '<div class="cnm-dm-subject-guidance-copy">' + escapeHtml(sg.guidance || '') + '</div>' +
                    '</div>';
            });
            extraHtml += '</div>';
        }

        if (isAllCompleted && ss.recorded_wins_status === 'unavailable') {
            extraHtml +=
                '<div class="cnm-dm-destination-missing" data-wins-status="unavailable">' +
                    '<strong>Win Vault temporarily unavailable:</strong> Recorded wins could not be loaded right now.' +
                '</div>';
        } else if (isAllCompleted && Array.isArray(ss.recorded_wins) && ss.recorded_wins.length > 0) {
            extraHtml += '<div class="cnm-dm-wins-list" aria-label="Recorded wins for this day">';
            ss.recorded_wins.forEach(function (w) {
                extraHtml +=
                    '<div class="cnm-dm-win-row">' +
                        '<strong>\u2713 ' + escapeHtml(w.title || 'Completed win') + '</strong>' +
                        '<span class="cnm-dm-pill cnm-dm-pill--focus">Recorded in Win Vault</span>' +
                    '</div>';
            });
            extraHtml += '</div>';
        }

        const primaryBtn = renderStateActionBtn(ss.primary_action, true);
        const secondaryBtn = renderStateActionBtn(ss.secondary_action, false);
        const actionsRow = (primaryBtn || secondaryBtn)
            ? ('<div class="cnm-dm-state-actions">' + primaryBtn + secondaryBtn + '</div>')
            : '';

        els.screenStateCard.innerHTML =
            '<div>' +
                '<div class="cnm-dm-eyebrow' + (isAllCompleted ? ' cnm-dm-eyebrow--gold' : '') + '">' + escapeHtml(ss.eyebrow || '') + '</div>' +
                '<h2 class="cnm-dm-state-title" id="cnmDmScreenStateHeading">' + escapeHtml(ss.heading || '') + '</h2>' +
            '</div>' +
            (ss.description ? ('<p class="cnm-dm-state-copy">' + escapeHtml(ss.description) + '</p>') : '') +
            extraHtml +
            actionsRow;

        els.screenStateCard.hidden = false;
    }

    function findTodayCapacityOption() {
        if (!state.vm || !Array.isArray(state.vm.day_capacity_options)) {
            return null;
        }
        for (let i = 0; i < state.vm.day_capacity_options.length; i++) {
            if (state.vm.day_capacity_options[i].is_today) {
                return state.vm.day_capacity_options[i];
            }
        }
        return state.vm.day_capacity_options[0] || null;
    }

    function syncOverdueDisclosureHint() {
        if (!els.overdueDetails || !els.overdueSummaryHint) {
            return;
        }
        els.overdueSummaryHint.textContent = els.overdueDetails.open ? 'Hide \u25B4' : 'Review \u25BE';
    }

    function renderViewModel(vm) {
        if (!vm) {
            return;
        }
        state.vm = vm;
        state.revision = Number(vm.revision || 0);
        if (vm.selected_day && vm.selected_day.date) {
            state.selectedDate = vm.selected_day.date;
        }
        if (vm.clock) {
            if (vm.clock.today_date) {
                state.knownTodayDate = vm.clock.today_date;
            }
            if (vm.clock.timezone) {
                state.timezone = vm.clock.timezone;
            }
        }
        indexMissions(vm);

        // 1. Header & Day Navigation
        const sd = vm.selected_day || {};
        if (els.relativeBadge) {
            els.relativeBadge.textContent = sd.relative_badge || 'Selected day';
        }
        if (els.timezoneBadge && vm.clock && vm.clock.timezone) {
            els.timezoneBadge.textContent = vm.clock.timezone;
        }
        if (els.dateHeading) {
            els.dateHeading.textContent = sd.date_heading || sd.date || '';
        }
        if (els.prevDayBtn) {
            els.prevDayBtn.dataset.targetDate = sd.prev_date || '';
        }
        if (els.todayBtn) {
            els.todayBtn.dataset.targetDate = sd.today_date || state.knownTodayDate || '';
            if (sd.is_today) {
                els.todayBtn.classList.add('is-current-today');
                els.todayBtn.setAttribute('aria-current', 'date');
            } else {
                els.todayBtn.classList.remove('is-current-today');
                els.todayBtn.removeAttribute('aria-current');
            }
        }
        if (els.nextDayBtn) {
            els.nextDayBtn.dataset.targetDate = sd.next_date || '';
        }
        if (els.openWeeklyPlannerLink && vm.links && vm.links.weekly_planner_url) {
            els.openWeeklyPlannerLink.href = vm.links.weekly_planner_url;
        }

        // 2. Summary Strip (4 Separated Metrics + Streak Status + Mathematically Exact Progress Bar)
        const sum = vm.summary || {};
        const alloc = sum.allocated_time || {};
        const rec = sum.recorded_study_time || {};
        const comp = sum.completed_missions || {};
        const avail = sum.availability || {};
        const streak = sum.streak || {};

        if (els.streakBadge) {
            const stStatus = streak.status || 'ok';
            els.streakBadge.dataset.streakStatus = stStatus;
            if (stStatus === 'unavailable') {
                els.streakBadge.textContent = 'Streak: Unavailable';
                els.streakBadge.classList.add('is-unavailable');
            } else {
                const stCount = Number(streak.current_streak || 0);
                const stFmt = streak.formatted || (stCount + (stCount === 1 ? ' day' : ' days'));
                els.streakBadge.textContent = 'Streak: ' + stFmt;
                els.streakBadge.classList.remove('is-unavailable');
            }
        }

        if (els.allocatedValue) {
            els.allocatedValue.textContent = alloc.formatted || '0m';
        }
        if (els.allocatedDetail) {
            els.allocatedDetail.textContent = alloc.detail_label || '';
        }
        if (els.recordedValue) {
            const recUnavail = rec.status === 'unavailable';
            els.recordedValue.textContent = rec.formatted || (recUnavail ? 'Unavailable' : '0m');
            els.recordedValue.dataset.recordedStatus = rec.status || 'ok';
            els.recordedValue.className = 'cnm-dm-summary-value ' + (recUnavail ? 'cnm-dm-summary-value--muted' : 'cnm-dm-summary-value--emerald');
        }
        if (els.recordedDetail) {
            els.recordedDetail.textContent = rec.detail_label || '';
        }
        if (els.manualTimeDetail) {
            if (rec.manual_detail_label) {
                els.manualTimeDetail.textContent = rec.manual_detail_label;
                els.manualTimeDetail.hidden = false;
            } else {
                els.manualTimeDetail.textContent = '';
                els.manualTimeDetail.hidden = true;
            }
        }

        const pctNum = Math.max(0, Math.min(100, Number(comp.completion_pct || 0)));
        const pctCleanStr = pctNum.toFixed(1).replace(/\.0$/, '');
        if (els.completionPctLabel) {
            els.completionPctLabel.textContent = formatPct(pctNum);
        }
        if (els.completedValue) {
            els.completedValue.textContent = comp.label || '0 / 0';
        }
        if (els.completionProgressbar) {
            els.completionProgressbar.setAttribute('aria-valuenow', pctCleanStr);
        }
        if (els.completionBarFill) {
            els.completionBarFill.style.width = pctCleanStr + '%';
        }
        if (els.completedDetail) {
            els.completedDetail.textContent = comp.detail_label || '';
        }

        if (els.availabilityBtn) {
            els.availabilityBtn.textContent = avail.setup_action_label || (avail.is_set ? 'Adjust availability' : 'Set availability');
        }
        if (els.availabilityValue) {
            els.availabilityValue.className = 'cnm-dm-summary-value';
            if (avail.is_set && avail.day_available_hours != null) {
                els.availabilityValue.textContent = formatHoursClean(avail.day_available_hours) + 'h budget';
                if (avail.is_over_capacity) {
                    els.availabilityValue.classList.add('cnm-dm-summary-value--attention');
                }
            } else {
                els.availabilityValue.textContent = 'Availability not set';
                els.availabilityValue.classList.add('cnm-dm-summary-value--muted');
            }
        }
        if (els.availabilityDetail) {
            els.availabilityDetail.textContent = avail.is_set
                ? (avail.label || '')
                : 'Set your study budget to compare planned missions against capacity.';
        }

        // 3. Overdue / Earlier Unfinished Work (Collapsed behind count by default)
        const overdueArr = Array.isArray(vm.overdue_missions) ? vm.overdue_missions : [];
        if (els.overdueSection && els.overdueList) {
            if (overdueArr.length > 0) {
                if (els.overdueCountBadge) {
                    els.overdueCountBadge.textContent = String(overdueArr.length);
                }
                if (els.overdueHeading) {
                    els.overdueHeading.textContent = overdueArr.length === 1
                        ? '1 unfinished mission from an earlier day'
                        : (overdueArr.length + ' unfinished missions from earlier days');
                }
                els.overdueList.innerHTML = overdueArr.map(function (m) {
                    return renderMissionCard(m, 'overdue');
                }).join('');
                els.overdueSection.hidden = false;
                if (els.overdueDetails && !state.userToggledOverdueOpen) {
                    els.overdueDetails.open = false;
                }
                syncOverdueDisclosureHint();
            } else {
                if (els.overdueCountBadge) {
                    els.overdueCountBadge.textContent = '0';
                }
                if (els.overdueHeading) {
                    els.overdueHeading.textContent = 'Earlier unfinished work (0)';
                }
                els.overdueList.innerHTML = '';
                els.overdueSection.hidden = true;
                if (els.overdueDetails) {
                    els.overdueDetails.open = false;
                }
                state.userToggledOverdueOpen = false;
            }
        }

        // 4. Screen State Card (Section 9)
        renderScreenState(vm.screen_state || null);

        // 5. Next Mission Spotlight
        if (els.nextMissionSection && els.nextMissionContainer) {
            if (vm.next_mission) {
                els.nextMissionContainer.innerHTML = renderMissionCard(vm.next_mission, 'spotlight');
                els.nextMissionSection.hidden = false;
            } else {
                els.nextMissionContainer.innerHTML = '';
                els.nextMissionSection.hidden = true;
            }
        }

        // 6. Remaining Scheduled Missions
        const remArr = Array.isArray(vm.remaining_missions) ? vm.remaining_missions : [];
        if (els.remainingSection && els.remainingList) {
            if (remArr.length > 0) {
                els.remainingList.innerHTML = remArr.map(function (m) {
                    return '<li>' + renderMissionCard(m, 'remaining') + '</li>';
                }).join('');
                els.remainingSection.hidden = false;
            } else {
                els.remainingList.innerHTML = '';
                els.remainingSection.hidden = true;
            }
        }

        // 7. Separate Unscheduled Work Section
        const unschArr = Array.isArray(vm.unscheduled_missions) ? vm.unscheduled_missions : [];
        if (els.unscheduledSection && els.unscheduledList) {
            if (unschArr.length > 0) {
                els.unscheduledList.innerHTML = unschArr.map(function (m) {
                    return renderMissionCard(m, 'unscheduled');
                }).join('');
                els.unscheduledSection.hidden = false;
            } else {
                els.unscheduledList.innerHTML = '';
                els.unscheduledSection.hidden = true;
            }
        }

        // 8. Collapsible Completed Work & Recorded Day Receipts
        const compArr = Array.isArray(vm.completed_missions) ? vm.completed_missions : [];
        const recArr = Array.isArray(vm.recorded_day_receipts) ? vm.recorded_day_receipts : [];
        if (els.completedSection && els.completedList && els.receiptsList) {
            const totalItems = compArr.length + recArr.length;
            if (totalItems > 0) {
                if (els.completedHeading) {
                    els.completedHeading.textContent = recArr.length > 0 && compArr.length === 0
                        ? ('Recorded outcomes on this day (' + recArr.length + ')')
                        : ('Completed work (' + compArr.length + ')' + (recArr.length > 0 ? (' + ' + recArr.length + ' moved') : ''));
                }
                els.completedList.innerHTML = compArr.map(function (m) {
                    return renderMissionCard(m, 'completed');
                }).join('');
                els.receiptsList.innerHTML = recArr.map(renderReceiptCard).join('');
                els.completedSection.hidden = false;
            } else {
                els.completedList.innerHTML = '';
                els.receiptsList.innerHTML = '';
                els.completedSection.hidden = true;
            }
        }
    }

    // ─── Day Navigation & Midnight Rollover ───
    function updateBrowserUrlForDate(targetDate, pushHistory) {
        if (!window.history || !window.history.pushState) {
            return;
        }
        const url = new URL(window.location.href);
        if (targetDate) {
            url.searchParams.set('date', targetDate);
        }
        url.searchParams.delete('highlight_task');
        if (pushHistory) {
            window.history.pushState({ date: targetDate }, '', url.toString());
        } else {
            window.history.replaceState({ date: targetDate }, '', url.toString());
        }
    }

    async function navigateToDate(targetDate, pushHistory) {
        if (!targetDate) {
            return;
        }
        hideAlertBanner();
        const res = await apiRequest('GET', '', undefined, { date: targetDate });
        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            showAlertBanner({
                title: 'Session expired',
                message: 'Your login session expired while loading ' + targetDate + '. Sign in again and retry.',
                sessionExpired: true,
                retryLabel: 'Retry loading day',
                onRetry: function () {
                    navigateToDate(targetDate, pushHistory);
                }
            });
            return;
        }
        if (!res.ok || !res.data || !res.data.missions_view) {
            showAlertBanner({
                title: 'Could not load selected day',
                message: (res.data && res.data.error) || 'Daily Missions could not load that date right now. Your saved plan is untouched.',
                retryLabel: 'Retry loading day',
                onRetry: function () {
                    navigateToDate(targetDate, pushHistory);
                }
            });
            return;
        }

        if (els.rolloverBanner && targetDate === res.data.missions_view.clock.today_date) {
            els.rolloverBanner.hidden = true;
        }
        renderViewModel(res.data.missions_view);
        updateBrowserUrlForDate(res.data.missions_view.selected_day.date, pushHistory !== false);
    }

    function getCurrentDateInTimezone(tz) {
        try {
            const nowObj = window.__cnmDmSimulatedClientNowIso
                ? new Date(window.__cnmDmSimulatedClientNowIso)
                : new Date();
            const parts = new Intl.DateTimeFormat('en-CA', {
                timeZone: tz || 'Asia/Kolkata',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit'
            }).formatToParts(nowObj);
            let y = '';
            let m = '';
            let d = '';
            parts.forEach(function (p) {
                if (p.type === 'year') {
                    y = p.value;
                } else if (p.type === 'month') {
                    m = p.value;
                } else if (p.type === 'day') {
                    d = p.value;
                }
            });
            if (y && m && d) {
                return y + '-' + m + '-' + d;
            }
        } catch (err) {
            // Fallback if browser lacks specific IANA zone
        }
        return state.knownTodayDate || '';
    }

    function checkMidnightRollover() {
        if (!state.knownTodayDate || !state.timezone) {
            return false;
        }
        const liveToday = getCurrentDateInTimezone(state.timezone);
        if (!liveToday || liveToday === state.knownTodayDate) {
            return false;
        }
        if (els.todayBtn) {
            els.todayBtn.dataset.targetDate = liveToday;
            els.todayBtn.classList.remove('is-current-today');
            els.todayBtn.removeAttribute('aria-current');
        }
        if (els.rolloverText) {
            els.rolloverText.textContent =
                'It is now ' + liveToday + ' (' + state.timezone + '). Earlier unfinished missions stay on their scheduled date until you choose to move them.';
        }
        if (els.rolloverTodayBtn) {
            els.rolloverTodayBtn.dataset.targetDate = liveToday;
        }
        if (els.rolloverBanner) {
            els.rolloverBanner.hidden = false;
        }
        return true;
    }

    // Expose deterministic hook for bounded browser verification of midnight rollover
    window.__cnmDmCheckRolloverNow = checkMidnightRollover;

    // ─── Mobile Off-Canvas Program Drawer ───
    function openNavDrawer() {
        if (!els.drawer || !els.backdrop) {
            return;
        }
        els.drawer.classList.add('is-open');
        els.backdrop.classList.add('is-open');
        if (els.menuBtn) {
            els.menuBtn.setAttribute('aria-expanded', 'true');
        }
        if (els.drawerCloseBtn) {
            els.drawerCloseBtn.focus();
        }
    }

    function closeNavDrawer(restoreFocus) {
        if (!els.drawer || !els.backdrop) {
            return;
        }
        els.drawer.classList.remove('is-open');
        els.backdrop.classList.remove('is-open');
        if (els.menuBtn) {
            els.menuBtn.setAttribute('aria-expanded', 'false');
            if (restoreFocus) {
                els.menuBtn.focus();
            }
        }
    }

    // ─── Accessible Modal Lifecycle ───
    function openModal(modalEl, initialFocusEl) {
        if (!modalEl) {
            return;
        }
        state.lastFocusedBeforeModal = document.activeElement;
        modalEl.hidden = false;
        if (initialFocusEl && typeof initialFocusEl.focus === 'function') {
            window.requestAnimationFrame(function () {
                initialFocusEl.focus();
            });
        }
    }

    function closeModal(modalEl) {
        if (!modalEl) {
            return;
        }
        modalEl.hidden = true;
        if (state.lastFocusedBeforeModal && typeof state.lastFocusedBeforeModal.focus === 'function') {
            try {
                state.lastFocusedBeforeModal.focus();
            } catch (e) {
                // Ignore detached trigger
            }
        }
    }

    function populateCapacitySelect(selectEl, preferredDate) {
        if (!selectEl) {
            return;
        }
        const options = (state.vm && Array.isArray(state.vm.day_capacity_options)) ? state.vm.day_capacity_options : [];
        selectEl.innerHTML = options.map(function (opt) {
            return (
                '<option value="' + escapeHtml(opt.date) + '">' +
                    escapeHtml(opt.label + ' \u2014 ' + opt.capacity_label) +
                '</option>'
            );
        }).join('');
        if (preferredDate && Array.from(selectEl.options).some(function (o) { return o.value === preferredDate; })) {
            selectEl.value = preferredDate;
        } else if (selectEl.options.length > 0) {
            // Default to Tomorrow if available when rescheduling, else first option
            const tomorrowIdx = options.length > 1 ? 1 : 0;
            selectEl.selectedIndex = tomorrowIdx;
        }
    }

    // ─── 1. Record Outcome Modal (4 Choices) ───
    function syncOutcomePanels() {
        if (!els.outcomeForm) {
            return;
        }
        const selectedRadio = els.outcomeForm.querySelector('input[name="outcome"]:checked');
        const outcome = selectedRadio ? selectedRadio.value : 'completed';

        Array.from(els.outcomeForm.querySelectorAll('.cnm-dm-choice-card')).forEach(function (card) {
            card.classList.toggle('is-selected', card.dataset.choiceCard === outcome);
        });

        if (els.panelCompleted) {
            els.panelCompleted.hidden = (outcome !== 'completed');
        }
        if (els.panelPartial) {
            els.panelPartial.hidden = (outcome !== 'partial');
        }
        if (els.panelBlocked) {
            els.panelBlocked.hidden = (outcome !== 'blocked');
        }
        if (els.panelReschedule) {
            els.panelReschedule.hidden = (outcome === 'completed');
        }

        if (els.remainingScheduleMode && els.remainingDateRow) {
            els.remainingDateRow.hidden = (els.remainingScheduleMode.value !== 'date');
        }
        if (els.partialRemainingUntimed && els.partialRemainingMins) {
            els.partialRemainingMins.disabled = els.partialRemainingUntimed.checked;
        }
    }

    function openOutcomeModal(taskId, restoredDraft) {
        if (!canEdit || !els.outcomeModal) {
            return;
        }
        const m = state.missionsIndex.get(String(taskId)) || null;
        if (!m && !restoredDraft) {
            return;
        }

        const missionTitle = m ? (m.title || 'Study mission') : (restoredDraft.missionTitle || 'Study mission');
        els.outcomeTaskId.value = String(taskId);
        if (els.outcomeMissionTitle) {
            els.outcomeMissionTitle.textContent = missionTitle;
        }
        showFormError(els.outcomeFormError, '');
        if (els.outcomeSubmitBtn) {
            els.outcomeSubmitBtn.textContent = 'Save outcome';
        }

        const criterion = m && m.completion_criterion ? String(m.completion_criterion) : '';
        if (els.criterionConfirmWrap && els.criterionConfirmText && els.confirmCriterionInput) {
            if (criterion) {
                els.criterionConfirmText.textContent = criterion;
                els.confirmCriterionInput.checked = true;
                els.criterionConfirmWrap.hidden = false;
            } else {
                els.criterionConfirmText.textContent = '';
                els.confirmCriterionInput.checked = true;
                els.criterionConfirmWrap.hidden = true;
            }
        }

        populateCapacitySelect(els.remainingTargetDate, null);
        if (els.remainingCustomDate) {
            els.remainingCustomDate.value = '';
        }

        const liveToday = getCurrentDateInTimezone(state.timezone) || state.knownTodayDate || '';
        if (els.outcomeStudyDate && liveToday) {
            els.outcomeStudyDate.max = liveToday;
        }

        if (restoredDraft && restoredDraft.fields) {
            const f = restoredDraft.fields;
            const targetRadio = els.outcomeForm.querySelector('input[name="outcome"][value="' + (f.outcome || 'completed') + '"]');
            if (targetRadio) {
                targetRadio.checked = true;
            }
            if (els.partialCompletedMins) {
                els.partialCompletedMins.value = f.completed_effort_minutes != null ? String(f.completed_effort_minutes) : '';
            }
            if (els.partialRemainingUntimed) {
                els.partialRemainingUntimed.checked = Boolean(f.leave_remaining_untimed);
            }
            if (els.partialRemainingMins) {
                els.partialRemainingMins.value = f.remaining_duration_minutes != null ? String(f.remaining_duration_minutes) : '';
            }
            if (els.partialNextStep) {
                els.partialNextStep.value = f.partial_next_step || '';
            }
            if (els.blockedReason) {
                els.blockedReason.value = f.blocked_reason || '';
            }
            if (els.blockedNextAction) {
                els.blockedNextAction.value = f.blocked_next_step || '';
            }
            if (els.remainingScheduleMode) {
                els.remainingScheduleMode.value = f.remaining_schedule_mode || 'date';
            }
            if (f.remaining_target_date && els.remainingTargetDate) {
                if (Array.from(els.remainingTargetDate.options).some(function (o) { return o.value === f.remaining_target_date; })) {
                    els.remainingTargetDate.value = f.remaining_target_date;
                } else if (els.remainingCustomDate) {
                    els.remainingCustomDate.value = f.remaining_target_date;
                }
            }
            if (els.outcomeStudyDate) {
                els.outcomeStudyDate.value = f.study_date || liveToday;
            }
            if (els.outcomeNote) {
                els.outcomeNote.value = f.note || '';
            }
            if (els.manualMinutes) {
                els.manualMinutes.value = f.manual_reported_minutes != null ? String(f.manual_reported_minutes) : '';
            }
            state.outcomeDraftSession = {
                taskId: String(taskId),
                missionTitle: missionTitle,
                actionId: restoredDraft.actionId || generateActionId('dm_out'),
                needsReconcileApply: false
            };
        } else {
            if (els.choiceCompleted) {
                els.choiceCompleted.checked = true;
            }
            if (els.partialCompletedMins) {
                els.partialCompletedMins.value = '';
            }
            const defaultRem = (m && m.has_duration && m.duration) ? Math.max(15, Math.round(Number(m.duration) / 2 / 5) * 5) : '';
            if (els.partialRemainingUntimed) {
                els.partialRemainingUntimed.checked = Boolean(m && !m.has_duration);
            }
            if (els.partialRemainingMins) {
                els.partialRemainingMins.value = defaultRem !== '' ? String(defaultRem) : '';
            }
            if (els.partialNextStep) {
                els.partialNextStep.value = (m && m.next_step) ? m.next_step : '';
            }
            if (els.blockedReason) {
                els.blockedReason.value = (m && m.blocked_reason) ? m.blocked_reason : '';
            }
            if (els.blockedNextAction) {
                els.blockedNextAction.value = (m && m.next_step) ? m.next_step : '';
            }
            if (els.remainingScheduleMode) {
                els.remainingScheduleMode.value = 'date';
            }
            if (els.outcomeStudyDate) {
                els.outcomeStudyDate.value = liveToday;
            }
            if (els.outcomeNote) {
                els.outcomeNote.value = '';
            }
            if (els.manualMinutes) {
                els.manualMinutes.value = '';
            }
            state.outcomeDraftSession = {
                taskId: String(taskId),
                missionTitle: missionTitle,
                actionId: generateActionId('dm_out'),
                needsReconcileApply: false
            };
        }

        syncOutcomePanels();
        openModal(els.outcomeModal, els.choiceCompleted);
    }

    function collectOutcomePayload() {
        const selectedRadio = els.outcomeForm.querySelector('input[name="outcome"]:checked');
        const outcome = selectedRadio ? selectedRadio.value : 'completed';
        const taskId = els.outcomeTaskId.value.trim();
        const m = state.missionsIndex.get(taskId) || null;

        const payload = {
            task_id: taskId,
            date: m && m.scheduled_date ? m.scheduled_date : '',
            view_date: state.selectedDate,
            outcome: outcome,
            expected_revision: state.revision,
            action_id: state.outcomeDraftSession ? state.outcomeDraftSession.actionId : generateActionId('dm_out'),
            note: els.outcomeNote ? els.outcomeNote.value.trim() : ''
        };

        const liveToday = getCurrentDateInTimezone(state.timezone) || state.knownTodayDate || '';
        if (els.outcomeStudyDate) {
            const studyDateVal = els.outcomeStudyDate.value.trim();
            if (!studyDateVal || !/^\d{4}-\d{2}-\d{2}$/.test(studyDateVal)) {
                return { error: 'Select a valid study / completion date (YYYY-MM-DD).' };
            }
            if (liveToday && studyDateVal > liveToday) {
                return { error: 'Study / completion date cannot be in the future (' + liveToday + ' in your timezone).' };
            }
            payload.study_date = studyDateVal;
        }

        if (els.manualMinutes && els.manualMinutes.value.trim() !== '') {
            const mm = parseInt(els.manualMinutes.value, 10);
            if (!isNaN(mm) && mm >= 0) {
                payload.manual_reported_minutes = mm;
            }
        }

        if (outcome === 'completed') {
            if (els.criterionConfirmWrap && !els.criterionConfirmWrap.hidden && els.confirmCriterionInput) {
                if (!els.confirmCriterionInput.checked) {
                    return { error: 'Confirm the completion criterion—or choose Partially completed if work remains.' };
                }
                payload.criterion_met = true;
            }
        } else {
            const schedMode = els.remainingScheduleMode ? els.remainingScheduleMode.value : 'keep';
            payload.remaining_schedule_mode = schedMode;
            if (schedMode === 'date') {
                const customD = els.remainingCustomDate ? els.remainingCustomDate.value.trim() : '';
                const quickD = els.remainingTargetDate ? els.remainingTargetDate.value.trim() : '';
                const chosenD = customD || quickD;
                if (!chosenD) {
                    return { error: 'Select a target calendar date for the remaining work, or choose Leave unscheduled.' };
                }
                payload.remaining_target_date = chosenD;
            }
        }

        if (outcome === 'partial') {
            if (els.partialCompletedMins && els.partialCompletedMins.value.trim() !== '') {
                const cm = parseInt(els.partialCompletedMins.value, 10);
                if (isNaN(cm) || cm < 0 || cm > 480) {
                    return { error: 'Completed effort minutes must be between 0 and 480.' };
                }
                payload.completed_effort_minutes = cm;
            }
            const leaveUntimed = els.partialRemainingUntimed && els.partialRemainingUntimed.checked;
            payload.leave_remaining_untimed = Boolean(leaveUntimed);
            if (!leaveUntimed) {
                const rmRaw = els.partialRemainingMins ? els.partialRemainingMins.value.trim() : '';
                if (rmRaw !== '') {
                    const rm = parseInt(rmRaw, 10);
                    if (isNaN(rm) || rm < 5 || rm > 480) {
                        return { error: 'Remaining effort must be between 5 and 480 minutes (or check Leave remaining work untimed).' };
                    }
                    payload.remaining_duration_minutes = rm;
                }
            }
            if (els.partialNextStep && els.partialNextStep.value.trim() !== '') {
                payload.next_step = els.partialNextStep.value.trim();
            }
        } else if (outcome === 'blocked') {
            if (els.blockedReason && els.blockedReason.value.trim() !== '') {
                payload.blocked_reason = els.blockedReason.value.trim();
            }
            const nextAct = els.blockedNextAction ? els.blockedNextAction.value.trim() : '';
            if (!nextAct) {
                return { error: 'Provide a useful next action (or select one of the suggested chips) so this blocked mission is actionable.' };
            }
            payload.next_step = nextAct;
        }

        return { payload: payload };
    }

    async function submitOutcomeForm(evt) {
        if (evt) {
            evt.preventDefault();
        }
        if (state.isMutating) {
            return;
        }

        const collected = collectOutcomePayload();
        if (collected.error) {
            showFormError(els.outcomeFormError, collected.error);
            return;
        }
        showFormError(els.outcomeFormError, '');
        hideAlertBanner();

        const payload = collected.payload;
        saveDraftToBrowserStorage({
            kind: 'outcome',
            taskId: payload.task_id,
            missionTitle: state.outcomeDraftSession ? state.outcomeDraftSession.missionTitle : '',
            actionId: payload.action_id,
            fields: {
                outcome: payload.outcome,
                completed_effort_minutes: payload.completed_effort_minutes,
                leave_remaining_untimed: payload.leave_remaining_untimed,
                remaining_duration_minutes: payload.remaining_duration_minutes,
                partial_next_step: els.partialNextStep ? els.partialNextStep.value.trim() : '',
                blocked_reason: payload.blocked_reason,
                blocked_next_step: els.blockedNextAction ? els.blockedNextAction.value.trim() : '',
                remaining_schedule_mode: payload.remaining_schedule_mode,
                remaining_target_date: payload.remaining_target_date,
                study_date: payload.study_date,
                note: payload.note,
                manual_reported_minutes: payload.manual_reported_minutes
            }
        });

        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');
        if (els.outcomeSubmitBtn) {
            els.outcomeSubmitBtn.disabled = true;
        }

        const res = await apiRequest('POST', '/task/outcome', payload);

        state.isMutating = false;
        if (els.outcomeSubmitBtn) {
            els.outcomeSubmitBtn.disabled = false;
        }

        if (res.ok && res.data && res.data.status === 'ok') {
            clearDraftFromBrowserStorage();
            setSyncState('saved', 'Saved');
            closeModal(els.outcomeModal);
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            const msg = 'Your session expired before this outcome was saved. Sign in again, then click Retry save—your draft is preserved.';
            showFormError(els.outcomeFormError, msg);
            showAlertBanner({
                title: 'Session expired',
                message: msg,
                sessionExpired: true,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitOutcomeForm();
                }
            });
            return;
        }

        if (res.httpStatus === 409 && res.data) {
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            } else if (res.data.current_revision != null) {
                state.revision = Number(res.data.current_revision);
            }

            if (res.data.error_code === 'action_already_committed_modified_draft') {
                setSyncState('not_saved', 'Not saved');
                if (state.outcomeDraftSession) {
                    state.outcomeDraftSession.actionId = generateActionId('dm_out_rec');
                    state.outcomeDraftSession.needsReconcileApply = true;
                }
                if (els.outcomeSubmitBtn) {
                    els.outcomeSubmitBtn.textContent = 'Apply edited draft';
                }
                const recMsg = res.data.error ||
                    'Your earlier outcome request already saved before the response was lost, so your newer edits are Not saved yet. Click "Apply edited draft" to save your updated outcome.';
                showFormError(els.outcomeFormError, recMsg);
                showAlertBanner({
                    title: 'Earlier request committed — edited draft Not saved',
                    message: recMsg,
                    retryLabel: 'Apply edited draft',
                    onRetry: function () {
                        submitOutcomeForm();
                    }
                });
                return;
            }

            setSyncState('not_saved', 'Not saved');
            const conflictMsg = res.data.error || 'Your plan changed in another tab. Latest plan loaded—click Save outcome again to apply.';
            showFormError(els.outcomeFormError, conflictMsg);
            showAlertBanner({
                title: 'Schedule updated elsewhere',
                message: conflictMsg,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitOutcomeForm();
                }
            });
            return;
        }

        setSyncState('not_saved', 'Not saved');
        const errMsg = (res.data && res.data.error) || 'Could not save outcome right now. Your draft is preserved.';
        showFormError(els.outcomeFormError, errMsg);
        if (res.httpStatus >= 500 || res.networkError) {
            showAlertBanner({
                title: 'Not saved',
                message: errMsg,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitOutcomeForm();
                }
            });
        }
    }

    // ─── 2. Add / Edit Mission Modal ───
    function syncTaskModalFields() {
        if (!els.taskForm) {
            return;
        }
        const isScheduled = !els.taskScheduleModeInput || els.taskScheduleModeInput.value === 'scheduled';
        if (els.taskDateFieldWrap) {
            els.taskDateFieldWrap.hidden = !isScheduled;
        }
        if (els.taskStartTimeWrap) {
            els.taskStartTimeWrap.hidden = !isScheduled;
        }
        if (els.taskUntimedInput && els.taskDurationInput) {
            els.taskDurationInput.disabled = els.taskUntimedInput.checked;
        }
    }

    function openTaskModal(mode, taskId, restoredDraft) {
        if (!canEdit || !els.taskModal) {
            return;
        }
        showFormError(els.taskFormError, '');
        const isEdit = (mode === 'edit' && taskId);
        const existing = isEdit ? (state.missionsIndex.get(String(taskId)) || null) : null;

        if (els.taskModalEyebrow) {
            els.taskModalEyebrow.textContent = isEdit ? 'EDIT MISSION' : 'NEW MISSION';
        }
        if (els.taskModalTitle) {
            els.taskModalTitle.textContent = isEdit ? 'Edit mission' : 'Add mission';
        }
        if (els.taskSubmitBtn) {
            els.taskSubmitBtn.textContent = isEdit ? 'Save changes' : 'Save mission';
        }
        if (els.taskDeleteBtn) {
            els.taskDeleteBtn.hidden = !isEdit;
        }

        if (restoredDraft && restoredDraft.fields) {
            const f = restoredDraft.fields;
            els.taskIdInput.value = restoredDraft.taskId || '';
            els.taskCurrentDateInput.value = restoredDraft.currentDate || '';
            els.taskTitleInput.value = f.title || '';
            els.taskSubjectInput.value = f.subject || 'Physics';
            els.taskTypeInput.value = f.task_type || 'Study';
            els.taskChapterInput.value = f.chapter || '';
            els.taskObjectiveInput.value = f.objective || '';
            els.taskCriterionInput.value = f.completion_criterion || '';
            els.taskScheduleModeInput.value = f.schedule_mode || 'scheduled';
            els.taskDateInput.value = f.date || state.selectedDate || '';
            els.taskUntimedInput.checked = Boolean(f.untimed);
            els.taskDurationInput.value = f.duration != null ? String(f.duration) : '45';
            els.taskStartTimeInput.value = f.start_time || '';

            state.taskDraftSession = {
                mode: restoredDraft.taskId ? 'edit' : 'create',
                actionId: restoredDraft.actionId || generateActionId('dm_crt'),
                committedTaskId: restoredDraft.taskId || null,
                needsReconcileApply: false
            };
        } else if (isEdit && existing) {
            els.taskIdInput.value = String(existing.id);
            els.taskCurrentDateInput.value = existing.scheduled_date || '';
            els.taskTitleInput.value = existing.title || '';
            els.taskSubjectInput.value = existing.subject || 'Physics';
            els.taskTypeInput.value = existing.task_type || 'Study';
            els.taskChapterInput.value = existing.chapter || '';
            els.taskObjectiveInput.value = existing.objective || '';
            els.taskCriterionInput.value = existing.completion_criterion || '';
            els.taskScheduleModeInput.value = existing.is_unscheduled ? 'unscheduled' : 'scheduled';
            els.taskDateInput.value = existing.scheduled_date || state.selectedDate || '';
            const isUntimed = !existing.has_duration || existing.duration == null;
            els.taskUntimedInput.checked = isUntimed;
            els.taskDurationInput.value = !isUntimed ? String(existing.duration) : '45';
            els.taskStartTimeInput.value = existing.start_time || '';

            state.taskDraftSession = {
                mode: 'edit',
                actionId: null,
                committedTaskId: String(existing.id),
                needsReconcileApply: false
            };
        } else {
            els.taskIdInput.value = '';
            els.taskCurrentDateInput.value = '';
            els.taskTitleInput.value = '';
            els.taskSubjectInput.value = 'Physics';
            els.taskTypeInput.value = 'Study';
            els.taskChapterInput.value = '';
            els.taskObjectiveInput.value = '';
            els.taskCriterionInput.value = '';
            els.taskScheduleModeInput.value = 'scheduled';
            els.taskDateInput.value = state.selectedDate || state.knownTodayDate || '';
            els.taskUntimedInput.checked = false;
            els.taskDurationInput.value = '45';
            els.taskStartTimeInput.value = '';

            state.taskDraftSession = {
                mode: 'create',
                actionId: generateActionId('dm_crt'),
                committedTaskId: null,
                needsReconcileApply: false
            };
        }

        syncTaskModalFields();
        openModal(els.taskModal, els.taskTitleInput);
    }

    function collectAndValidateTaskPayload() {
        const title = els.taskTitleInput.value.trim();
        if (!title) {
            return { error: 'Enter a mission title before saving.' };
        }
        const schedMode = els.taskScheduleModeInput.value;
        const isScheduled = (schedMode === 'scheduled');
        const dateVal = isScheduled ? els.taskDateInput.value.trim() : '';
        if (isScheduled && !/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
            return { error: 'Select a valid scheduled date (YYYY-MM-DD) or switch placement to Leave unscheduled.' };
        }

        const isUntimed = els.taskUntimedInput.checked;
        let durationVal = null;
        if (!isUntimed) {
            const parsedDur = parseInt(els.taskDurationInput.value, 10);
            if (isNaN(parsedDur) || parsedDur < 5 || parsedDur > 480) {
                return { error: 'Planned duration must be between 5 and 480 minutes (or check Untimed).' };
            }
            durationVal = parsedDur;
        }

        const startTimeVal = isScheduled ? els.taskStartTimeInput.value.trim() : '';
        if (startTimeVal !== '') {
            const startMins = parseHmToMinutes(startTimeVal);
            if (startMins === null) {
                return { error: 'Start time must use valid 24-hour HH:MM format.' };
            }
            const checkDur = durationVal !== null ? durationVal : 0;
            if (startMins + checkDur > 1440) {
                return {
                    error: 'A timed mission starting at ' + startTimeVal + ' for ' + checkDur +
                        ' min crosses midnight into the next calendar date. Shorten the duration, choose an earlier start time, or split across two days.'
                };
            }
        }

        const existingTaskId = els.taskIdInput.value.trim();
        const isUpdate = Boolean(existingTaskId);

        const common = {
            title: title,
            subject: els.taskSubjectInput.value,
            task_type: els.taskTypeInput.value,
            chapter: els.taskChapterInput.value.trim(),
            objective: els.taskObjectiveInput.value.trim(),
            completion_criterion: els.taskCriterionInput.value.trim(),
            duration: isUntimed ? null : durationVal,
            has_duration: !isUntimed,
            view_date: state.selectedDate,
            expected_revision: state.revision
        };

        if (isUpdate) {
            common.task_id = existingTaskId;
            common.current_date = els.taskCurrentDateInput.value.trim();
            if (isScheduled) {
                common.new_date = dateVal;
                common.move_to_unscheduled = false;
                common.start_time = startTimeVal;
            } else {
                common.move_to_unscheduled = true;
                common.start_time = '';
            }
            return { endpoint: '/task/update', payload: common, isUpdate: true };
        }

        common.action_id = (state.taskDraftSession && state.taskDraftSession.actionId)
            ? state.taskDraftSession.actionId
            : generateActionId('dm_crt');
        if (isScheduled) {
            common.date = dateVal;
            if (startTimeVal) {
                common.start_time = startTimeVal;
            }
        } else {
            common.date = null;
            common.is_unscheduled = true;
            common.schedule_mode = 'unscheduled';
        }
        return { endpoint: '/task/create', payload: common, isUpdate: false };
    }

    async function submitTaskForm(evt) {
        if (evt) {
            evt.preventDefault();
        }
        if (state.isMutating) {
            return;
        }

        const collected = collectAndValidateTaskPayload();
        if (collected.error) {
            showFormError(els.taskFormError, collected.error);
            return;
        }
        showFormError(els.taskFormError, '');
        hideAlertBanner();

        saveDraftToBrowserStorage({
            kind: 'task',
            taskId: els.taskIdInput.value.trim(),
            currentDate: els.taskCurrentDateInput.value.trim(),
            actionId: state.taskDraftSession ? state.taskDraftSession.actionId : null,
            fields: {
                title: els.taskTitleInput.value.trim(),
                subject: els.taskSubjectInput.value,
                task_type: els.taskTypeInput.value,
                chapter: els.taskChapterInput.value.trim(),
                objective: els.taskObjectiveInput.value.trim(),
                completion_criterion: els.taskCriterionInput.value.trim(),
                schedule_mode: els.taskScheduleModeInput.value,
                date: els.taskDateInput.value.trim(),
                untimed: els.taskUntimedInput.checked,
                duration: els.taskUntimedInput.checked ? null : parseInt(els.taskDurationInput.value, 10),
                start_time: els.taskStartTimeInput.value.trim()
            }
        });

        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');
        if (els.taskSubmitBtn) {
            els.taskSubmitBtn.disabled = true;
        }

        const res = await apiRequest('POST', collected.endpoint, collected.payload);

        state.isMutating = false;
        if (els.taskSubmitBtn) {
            els.taskSubmitBtn.disabled = false;
        }

        if (res.ok && res.data && res.data.status === 'ok') {
            clearDraftFromBrowserStorage();
            setSyncState('saved', 'Saved');
            closeModal(els.taskModal);
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            const msg = 'Your session expired before this mission was saved. Sign in again, then click Retry save—your draft is preserved.';
            showFormError(els.taskFormError, msg);
            showAlertBanner({
                title: 'Session expired',
                message: msg,
                sessionExpired: true,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitTaskForm();
                }
            });
            return;
        }

        if (res.httpStatus === 409 && res.data) {
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            } else if (res.data.current_revision != null) {
                state.revision = Number(res.data.current_revision);
            }

            if (res.data.error_code === 'action_already_committed_modified_draft') {
                setSyncState('not_saved', 'Not saved');
                const committed = res.data.committed_task || null;
                if (committed && committed.id) {
                    els.taskIdInput.value = String(committed.id);
                    els.taskCurrentDateInput.value = committed.scheduled_date || '';
                    if (state.taskDraftSession) {
                        state.taskDraftSession.mode = 'edit';
                        state.taskDraftSession.committedTaskId = String(committed.id);
                        state.taskDraftSession.needsReconcileApply = true;
                    }
                }
                if (els.taskSubmitBtn) {
                    els.taskSubmitBtn.textContent = 'Apply edited draft';
                }
                const recMsg = res.data.error ||
                    'Your earlier create request already saved before the response was lost, so your newer edits are Not saved yet. Click "Apply edited draft" to update that mission without creating a duplicate.';
                showFormError(els.taskFormError, recMsg);
                showAlertBanner({
                    title: 'Earlier request committed — edited draft Not saved',
                    message: recMsg,
                    retryLabel: 'Apply edited draft',
                    onRetry: function () {
                        submitTaskForm();
                    }
                });
                return;
            }

            setSyncState('not_saved', 'Not saved');
            const conflictMsg = res.data.error || 'Your plan was updated in another tab. Latest schedule loaded—click Save again to apply your draft.';
            showFormError(els.taskFormError, conflictMsg);
            showAlertBanner({
                title: 'Schedule updated elsewhere',
                message: conflictMsg,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitTaskForm();
                }
            });
            return;
        }

        setSyncState('not_saved', 'Not saved');
        const errMsg = (res.data && res.data.error) || 'Could not save mission right now. Your draft is preserved.';
        showFormError(els.taskFormError, errMsg);
        if (res.httpStatus >= 500 || res.networkError) {
            showAlertBanner({
                title: 'Not saved',
                message: errMsg,
                retryLabel: 'Retry save',
                onRetry: function () {
                    submitTaskForm();
                }
            });
        }
    }

    // ─── Remove & Undo Restore ───
    async function handleDeleteTaskFromModal() {
        const taskId = els.taskIdInput ? els.taskIdInput.value.trim() : '';
        if (!taskId || state.isMutating) {
            return;
        }
        const curDate = els.taskCurrentDateInput ? els.taskCurrentDateInput.value.trim() : '';

        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');
        const res = await apiRequest('POST', '/task/remove', {
            task_id: taskId,
            date: curDate,
            action: 'delete',
            view_date: state.selectedDate,
            expected_revision: state.revision
        });
        state.isMutating = false;

        if (res.ok && res.data && res.data.status === 'ok') {
            clearDraftFromBrowserStorage();
            setSyncState('saved', 'Saved');
            closeModal(els.taskModal);
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            if (res.data.removed_task_snapshot && els.undoBanner) {
                const rawSnap = res.data.removed_task_snapshot;
                const snapTitle = (rawSnap.block && rawSnap.block.title) || rawSnap.title || 'mission';
                state.removedSnapshot = {
                    snapshot: rawSnap,
                    date: res.data.removed_from_date || rawSnap.scheduled_date || null
                };
                if (els.undoText) {
                    els.undoText.textContent = 'Removed "' + snapTitle + '" from your plan.';
                }
                els.undoBanner.hidden = false;
            }
            return;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            showFormError(els.taskFormError, 'Session expired. Sign in again to remove this mission.');
            return;
        }

        if (res.httpStatus === 409 && res.data && res.data.missions_view) {
            renderViewModel(res.data.missions_view);
        }
        setSyncState('not_saved', 'Not saved');
        showFormError(els.taskFormError, (res.data && res.data.error) || 'Could not remove mission right now.');
    }

    async function handleUndoRemove() {
        if (!state.removedSnapshot || state.isMutating) {
            return;
        }
        const snap = state.removedSnapshot;
        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');

        const res = await apiRequest('POST', '/task/restore', {
            removed_task_snapshot: snap.snapshot,
            task_snapshot: snap.snapshot,
            target_date: snap.date,
            view_date: state.selectedDate,
            expected_revision: state.revision
        });
        state.isMutating = false;

        if (res.ok && res.data && res.data.status === 'ok') {
            state.removedSnapshot = null;
            if (els.undoBanner) {
                els.undoBanner.hidden = true;
            }
            setSyncState('saved', 'Saved');
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return;
        }

        if (res.httpStatus === 409 && res.data && res.data.missions_view) {
            renderViewModel(res.data.missions_view);
        }
        setSyncState('not_saved', 'Not saved');
        showAlertBanner({
            title: 'Could not undo removal',
            message: (res.data && res.data.error) || 'Retry restoring the removed mission.',
            retryLabel: 'Retry undo',
            onRetry: handleUndoRemove
        });
    }

    // ─── 3. Quick Move / Choose Another Day / Reopen Actions ───
    async function executeQuickPlacementUpdate(taskId, currentDate, opts) {
        if (!canEdit || !taskId || state.isMutating) {
            return;
        }
        hideAlertBanner();
        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');

        const body = {
            task_id: taskId,
            current_date: currentDate || '',
            view_date: state.selectedDate,
            expected_revision: state.revision
        };
        if (opts.moveToUnscheduled) {
            body.move_to_unscheduled = true;
        } else if (opts.newDate) {
            body.new_date = opts.newDate;
            body.move_to_unscheduled = false;
        }

        const res = await apiRequest('POST', '/task/update', body);
        state.isMutating = false;

        if (res.ok && res.data && res.data.status === 'ok') {
            setSyncState('saved', 'Saved');
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return true;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            showAlertBanner({
                title: 'Session expired',
                message: 'Your session expired before moving this mission. Sign in again and retry.',
                sessionExpired: true,
                retryLabel: 'Retry move',
                onRetry: function () {
                    executeQuickPlacementUpdate(taskId, currentDate, opts);
                }
            });
            return false;
        }

        if (res.httpStatus === 409 && res.data && res.data.missions_view) {
            renderViewModel(res.data.missions_view);
        }
        setSyncState('not_saved', 'Not saved');
        showAlertBanner({
            title: 'Not saved',
            message: (res.data && res.data.error) || 'Could not move mission right now.',
            retryLabel: 'Retry move',
            onRetry: function () {
                executeQuickPlacementUpdate(taskId, currentDate, opts);
            }
        });
        return false;
    }

    function openMoveModal(taskId, currentDate) {
        if (!canEdit || !els.moveModal) {
            return;
        }
        const m = state.missionsIndex.get(String(taskId)) || null;
        els.moveTaskIdInput.value = String(taskId);
        els.moveCurrentDateInput.value = currentDate || (m && m.scheduled_date ? m.scheduled_date : '');
        if (els.moveMissionTitle) {
            els.moveMissionTitle.textContent = m ? (m.title || 'Mission') : 'Mission';
        }
        populateCapacitySelect(els.moveQuickDaySelect, null);
        if (els.moveCustomDateInput) {
            els.moveCustomDateInput.value = '';
        }
        showFormError(els.moveFormError, '');
        openModal(els.moveModal, els.moveQuickDaySelect);
    }

    async function submitMoveForm(evt) {
        if (evt) {
            evt.preventDefault();
        }
        const taskId = els.moveTaskIdInput.value.trim();
        const curDate = els.moveCurrentDateInput.value.trim();
        const customDate = els.moveCustomDateInput ? els.moveCustomDateInput.value.trim() : '';
        const quickDate = els.moveQuickDaySelect ? els.moveQuickDaySelect.value.trim() : '';
        const targetDate = customDate || quickDate;
        if (!targetDate || !/^\d{4}-\d{2}-\d{2}$/.test(targetDate)) {
            showFormError(els.moveFormError, 'Choose a valid calendar date.');
            return;
        }
        showFormError(els.moveFormError, '');
        const ok = await executeQuickPlacementUpdate(taskId, curDate, { newDate: targetDate });
        if (ok) {
            closeModal(els.moveModal);
        }
    }

    async function executeReopenTask(taskId, currentDate) {
        if (!canEdit || !taskId || state.isMutating) {
            return;
        }
        hideAlertBanner();
        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');

        const res = await apiRequest('POST', '/task/reopen', {
            task_id: taskId,
            date: currentDate || state.selectedDate,
            view_date: state.selectedDate,
            expected_revision: state.revision
        });
        state.isMutating = false;

        if (res.ok && res.data && res.data.status === 'ok') {
            setSyncState('saved', 'Saved');
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            showAlertBanner({
                title: 'Session expired',
                message: 'Your session expired before reopening this mission. Sign in again and retry.',
                sessionExpired: true,
                retryLabel: 'Retry reopen',
                onRetry: function () {
                    executeReopenTask(taskId, currentDate);
                }
            });
            return;
        }

        if (res.httpStatus === 409 && res.data && res.data.missions_view) {
            renderViewModel(res.data.missions_view);
        }
        setSyncState('not_saved', 'Not saved');
        showAlertBanner({
            title: 'Not saved',
            message: (res.data && res.data.error) || 'Could not reopen mission right now.',
            retryLabel: 'Retry reopen',
            onRetry: function () {
                executeReopenTask(taskId, currentDate);
            }
        });
    }

    // ─── 4. Availability Modal ───
    function openAvailabilityModal() {
        if (!canEdit || !els.availabilityModal) {
            return;
        }
        showFormError(els.availabilityFormError, '');
        const avail = (state.vm && state.vm.summary && state.vm.summary.availability) || {};
        if (els.weeklyHoursInput) {
            els.weeklyHoursInput.value = (avail.is_set && avail.weekly_hours != null) ? String(avail.weekly_hours) : '';
        }
        openModal(els.availabilityModal, els.weeklyHoursInput);
    }

    async function submitAvailabilityForm(evt) {
        if (evt) {
            evt.preventDefault();
        }
        if (state.isMutating) {
            return;
        }
        const rawVal = els.weeklyHoursInput ? els.weeklyHoursInput.value.trim() : '';
        const hours = parseFloat(rawVal);
        if (!rawVal || isNaN(hours) || hours <= 0 || hours > 112) {
            showFormError(els.availabilityFormError, 'Enter a valid weekly self-study budget between 0.5 and 112 hours.');
            return;
        }
        showFormError(els.availabilityFormError, '');
        hideAlertBanner();

        state.isMutating = true;
        setSyncState('saving', 'Saving\u2026');
        if (els.availabilitySubmitBtn) {
            els.availabilitySubmitBtn.disabled = true;
        }

        const res = await apiRequest('POST', '/availability', {
            weekly_availability_hours: hours,
            view_date: state.selectedDate,
            expected_revision: state.revision
        });

        state.isMutating = false;
        if (els.availabilitySubmitBtn) {
            els.availabilitySubmitBtn.disabled = false;
        }

        if (res.ok && res.data && res.data.status === 'ok') {
            setSyncState('saved', 'Saved');
            closeModal(els.availabilityModal);
            if (res.data.missions_view) {
                renderViewModel(res.data.missions_view);
            }
            return;
        }

        if (isSessionExpiredResponse(res)) {
            setSyncState('session_expired', 'Session expired');
            showFormError(els.availabilityFormError, 'Your session expired. Sign in again and retry.');
            return;
        }

        if (res.httpStatus === 409 && res.data && res.data.missions_view) {
            renderViewModel(res.data.missions_view);
        }
        setSyncState('not_saved', 'Not saved');
        showFormError(els.availabilityFormError, (res.data && res.data.error) || 'Could not save availability right now.');
    }

    // ─── Event Wiring ───
    function bindEvents() {
        // Mobile navigation drawer
        if (els.menuBtn) {
            els.menuBtn.addEventListener('click', openNavDrawer);
        }
        if (els.drawerCloseBtn) {
            els.drawerCloseBtn.addEventListener('click', function () {
                closeNavDrawer(true);
            });
        }
        if (els.backdrop) {
            els.backdrop.addEventListener('click', function () {
                closeNavDrawer(false);
            });
        }

        // Unavailable card retry
        if (els.unavailableRetryBtn) {
            els.unavailableRetryBtn.addEventListener('click', function () {
                window.location.reload();
            });
        }

        // Calendar day navigation
        if (els.prevDayBtn) {
            els.prevDayBtn.addEventListener('click', function () {
                navigateToDate(els.prevDayBtn.dataset.targetDate, true);
            });
        }
        if (els.todayBtn) {
            els.todayBtn.addEventListener('click', function () {
                const target = els.todayBtn.dataset.targetDate || getCurrentDateInTimezone(state.timezone);
                navigateToDate(target, true);
            });
        }
        if (els.nextDayBtn) {
            els.nextDayBtn.addEventListener('click', function () {
                navigateToDate(els.nextDayBtn.dataset.targetDate, true);
            });
        }
        if (els.rolloverTodayBtn) {
            els.rolloverTodayBtn.addEventListener('click', function () {
                const target = els.rolloverTodayBtn.dataset.targetDate || getCurrentDateInTimezone(state.timezone);
                navigateToDate(target, true);
            });
        }

        window.addEventListener('popstate', function () {
            const url = new URL(window.location.href);
            const d = url.searchParams.get('date') || state.knownTodayDate;
            if (d && d !== state.selectedDate) {
                navigateToDate(d, false);
            }
        });

        // Header & Summary buttons
        if (els.addMissionBtn) {
            els.addMissionBtn.addEventListener('click', function () {
                openTaskModal('create');
            });
        }
        if (els.availabilityBtn) {
            els.availabilityBtn.addEventListener('click', openAvailabilityModal);
        }

        // Alert, Draft Recovery & Undo banners
        if (els.alertRetryBtn) {
            els.alertRetryBtn.addEventListener('click', function () {
                if (typeof state.pendingRetryFn === 'function') {
                    state.pendingRetryFn();
                }
            });
        }
        if (els.alertDismissBtn) {
            els.alertDismissBtn.addEventListener('click', hideAlertBanner);
        }
        if (els.resumeDraftBtn) {
            els.resumeDraftBtn.addEventListener('click', function () {
                const draft = readDraftFromBrowserStorage();
                if (!draft) {
                    if (els.draftRecoveryBanner) {
                        els.draftRecoveryBanner.hidden = true;
                    }
                    return;
                }
                if (draft.kind === 'task') {
                    openTaskModal(draft.taskId ? 'edit' : 'create', draft.taskId || null, draft);
                } else if (draft.kind === 'outcome' && draft.taskId) {
                    openOutcomeModal(draft.taskId, draft);
                }
            });
        }
        if (els.discardDraftBtn) {
            els.discardDraftBtn.addEventListener('click', function () {
                clearDraftFromBrowserStorage();
                setSyncState('saved', 'Saved');
            });
        }
        if (els.undoBtn) {
            els.undoBtn.addEventListener('click', handleUndoRemove);
        }
        if (els.undoDismissBtn) {
            els.undoDismissBtn.addEventListener('click', function () {
                state.removedSnapshot = null;
                if (els.undoBanner) {
                    els.undoBanner.hidden = true;
                }
            });
        }

        if (els.overdueDetails) {
            els.overdueDetails.addEventListener('toggle', function () {
                state.userToggledOverdueOpen = Boolean(els.overdueDetails.open);
                syncOverdueDisclosureHint();
            });
        }

        // Delegated workspace mission & screen-state actions
        if (els.workspaceBody) {
            els.workspaceBody.addEventListener('click', function (evt) {
                const stateBtn = evt.target.closest('[data-dm-state-action]');
                if (stateBtn) {
                    const kind = stateBtn.dataset.dmStateAction;
                    if (kind === 'open_add_mission') {
                        openTaskModal('create');
                    } else if (kind === 'open_availability') {
                        openAvailabilityModal();
                    } else if (kind === 'navigate_next_day' && state.vm && state.vm.selected_day) {
                        navigateToDate(state.vm.selected_day.next_date, true);
                    } else if (kind === 'scroll_existing_work') {
                        const sel = stateBtn.dataset.targetAnchor || '#cnmDmUnscheduledSection';
                        const hasUnsch = els.unscheduledSection && !els.unscheduledSection.hidden;
                        const targetEl = (!hasUnsch && els.overdueSection && !els.overdueSection.hidden)
                            ? els.overdueSection
                            : (document.querySelector(sel) || els.unscheduledSection || els.overdueSection);
                        if (targetEl === els.overdueSection && els.overdueDetails) {
                            els.overdueDetails.open = true;
                            state.userToggledOverdueOpen = true;
                            syncOverdueDisclosureHint();
                        }
                        if (targetEl && typeof targetEl.scrollIntoView === 'function') {
                            targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }
                    return;
                }

                const actionBtn = evt.target.closest('[data-dm-action]');
                if (!actionBtn) {
                    return;
                }
                const act = actionBtn.dataset.dmAction;
                const taskId = actionBtn.dataset.taskId || '';
                const curDate = actionBtn.dataset.currentDate || '';

                if (act === 'record-outcome') {
                    openOutcomeModal(taskId);
                } else if (act === 'edit-task') {
                    openTaskModal('edit', taskId);
                } else if (act === 'move-to-today') {
                    const todayTarget = getCurrentDateInTimezone(state.timezone) || state.knownTodayDate;
                    executeQuickPlacementUpdate(taskId, curDate, { newDate: todayTarget });
                } else if (act === 'schedule-selected-day') {
                    executeQuickPlacementUpdate(taskId, curDate, { newDate: state.selectedDate });
                } else if (act === 'choose-day') {
                    openMoveModal(taskId, curDate);
                } else if (act === 'leave-unscheduled') {
                    executeQuickPlacementUpdate(taskId, curDate, { moveToUnscheduled: true });
                } else if (act === 'reopen-task') {
                    executeReopenTask(taskId, curDate);
                }
            });
        }

        // Outcome modal listeners
        if (els.outcomeForm) {
            els.outcomeForm.addEventListener('change', function (evt) {
                if (
                    evt.target.name === 'outcome' ||
                    evt.target === els.remainingScheduleMode ||
                    evt.target === els.partialRemainingUntimed
                ) {
                    syncOutcomePanels();
                }
            });
            els.outcomeForm.addEventListener('click', function (evt) {
                const chip = evt.target.closest('[data-fill-blocked-next]');
                if (chip && els.blockedNextAction) {
                    els.blockedNextAction.value = chip.dataset.fillBlockedNext || '';
                    els.blockedNextAction.focus();
                }
            });
            els.outcomeForm.addEventListener('submit', submitOutcomeForm);
        }
        if (els.outcomeCloseBtn) {
            els.outcomeCloseBtn.addEventListener('click', function () {
                closeModal(els.outcomeModal);
            });
        }
        if (els.outcomeCancelBtn) {
            els.outcomeCancelBtn.addEventListener('click', function () {
                closeModal(els.outcomeModal);
            });
        }

        // Task modal listeners
        if (els.taskForm) {
            els.taskForm.addEventListener('change', function (evt) {
                if (evt.target === els.taskScheduleModeInput || evt.target === els.taskUntimedInput) {
                    syncTaskModalFields();
                }
            });
            els.taskForm.addEventListener('submit', submitTaskForm);
        }
        if (els.taskDeleteBtn) {
            els.taskDeleteBtn.addEventListener('click', handleDeleteTaskFromModal);
        }
        if (els.taskCloseBtn) {
            els.taskCloseBtn.addEventListener('click', function () {
                closeModal(els.taskModal);
            });
        }
        if (els.taskCancelBtn) {
            els.taskCancelBtn.addEventListener('click', function () {
                closeModal(els.taskModal);
            });
        }

        // Move modal listeners
        if (els.moveForm) {
            els.moveForm.addEventListener('submit', submitMoveForm);
        }
        if (els.moveCloseBtn) {
            els.moveCloseBtn.addEventListener('click', function () {
                closeModal(els.moveModal);
            });
        }
        if (els.moveCancelBtn) {
            els.moveCancelBtn.addEventListener('click', function () {
                closeModal(els.moveModal);
            });
        }

        // Availability modal listeners
        if (els.availabilityForm) {
            els.availabilityForm.addEventListener('submit', submitAvailabilityForm);
        }
        if (els.availabilityCloseBtn) {
            els.availabilityCloseBtn.addEventListener('click', function () {
                closeModal(els.availabilityModal);
            });
        }
        if (els.availabilityCancelBtn) {
            els.availabilityCancelBtn.addEventListener('click', function () {
                closeModal(els.availabilityModal);
            });
        }

        // Backdrop click & Escape key to close active modals or mobile drawer
        [els.outcomeModal, els.taskModal, els.moveModal, els.availabilityModal].forEach(function (modalEl) {
            if (!modalEl) {
                return;
            }
            modalEl.addEventListener('click', function (evt) {
                if (evt.target === modalEl) {
                    closeModal(modalEl);
                }
            });
        });

        document.addEventListener('keydown', function (evt) {
            if (evt.key !== 'Escape') {
                return;
            }
            const openModals = [els.outcomeModal, els.taskModal, els.moveModal, els.availabilityModal].filter(function (m) {
                return m && !m.hidden;
            });
            if (openModals.length > 0) {
                evt.preventDefault();
                closeModal(openModals[openModals.length - 1]);
                return;
            }
            if (els.drawer && els.drawer.classList.contains('is-open')) {
                evt.preventDefault();
                closeNavDrawer(true);
            }
        });

        // Midnight rollover checks on tab focus / visibility & periodic 30s heartbeat
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') {
                checkMidnightRollover();
            }
        });
        window.setInterval(checkMidnightRollover, 30000);
    }

    // ─── Bootstrap ───
    function init() {
        bindEvents();

        const rawScript = document.getElementById('cnmDmInitialEnvelope');
        if (!rawScript) {
            return;
        }
        let envelope = null;
        try {
            envelope = JSON.parse(rawScript.textContent || '{}');
        } catch (err) {
            envelope = null;
        }
        if (!envelope || !envelope.missions_view) {
            return;
        }

        renderViewModel(envelope.missions_view);
        checkPendingBrowserDraftOnLoad();
        checkMidnightRollover();
    }

    init();
})();
