/**
 * REFOCUS Focus Blocks v1 — Client Runtime & Recovery Controller
 *
 * - Derives timer display strictly from server-authoritative UTC intervals (never tick counting).
 * - Preserves active session across reloads, background throttling, and linked lesson navigation.
 * - Enforces explicit two-tab controller coordination, action_id retry idempotency,
 *   verified localStorage recovery ("Saved on this device" shown ONLY after verified readback),
 *   uncertain-interval confirmation, and post-save Daily Missions outcome handoff.
 */
(function () {
    'use strict';

    const shell = document.getElementById('cnmFbShell');
    const dataEl = document.getElementById('cnmFbInitialData');
    if (!shell || !dataEl) {
        return;
    }

    let initialVm = null;
    try {
        initialVm = JSON.parse(dataEl.textContent || 'null');
    } catch (e) {
        initialVm = null;
    }
    if (!initialVm) {
        return;
    }

    const studentId = String(shell.dataset.studentId || initialVm.student_id || '0');
    const canEdit = shell.dataset.canEdit === '1' && !!initialVm.can_edit;
    const isParentView = shell.dataset.isParentView === '1' || !!initialVm.is_parent_viewer;
    const restBaseUrl = String(shell.dataset.restBaseUrl || '').replace(/\/+$/, '');
    const dmRestBaseUrl = String(shell.dataset.dailyMissionsApiUrl || '').replace(/\/+$/, '');
    const restNonce = String(shell.dataset.restNonce || '');
    const RECOVERY_KEY = 'cnm_fb_recovery_v1_u' + studentId;
    const OUTCOME_RECOVERY_KEY = 'cnm_fb_dm_outcome_recovery_v1_u' + studentId;
    const TAB_KEY = 'cnm_fb_tab_id_u' + studentId;

    function makeActionId(prefix) {
        const rand = Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
        return (prefix || 'fb') + '_' + rand;
    }

    function resolveTabId() {
        try {
            let existing = window.sessionStorage.getItem(TAB_KEY);
            if (!existing) {
                existing = makeActionId('tab');
                window.sessionStorage.setItem(TAB_KEY, existing);
            }
            return existing;
        } catch (e) {
            return makeActionId('tabmem');
        }
    }

    function resolveInitialPresetMins() {
        try {
            const params = new URLSearchParams(window.location.search || '');
            const raw = parseInt(params.get('preset') || '', 10);
            if (!isNaN(raw) && raw >= 15 && raw <= 180) return raw;
        } catch (e) {}
        if (initialVm.ready && initialVm.ready.requested_preset_minutes && !(initialVm.ready.selected_mission)) {
            const req = Number(initialVm.ready.requested_preset_minutes);
            if (req >= 15 && req <= 180) return req;
        }
        return 0;
    }

    const initialRequestedPreset = resolveInitialPresetMins();
    const initialDurationMins = initialRequestedPreset > 0
        ? initialRequestedPreset
        : ((initialVm.ready && initialVm.ready.suggested_duration_minutes) ? Number(initialVm.ready.suggested_duration_minutes) : 90);

    const state = {
        vm: initialVm,
        tabId: resolveTabId(),
        serverOffsetMs: 0,
        readyMode: (initialVm.ready && initialVm.ready.selected_mission) ? 'mission' : 'standalone',
        selectedMissionId: (initialVm.ready && initialVm.ready.selected_mission) ? initialVm.ready.selected_mission.id : '',
        selectedDurationMins: initialDurationMins,
        requestedPresetMins: initialRequestedPreset,
        isCustomDuration: false,
        savedSessionReceipt: null,
        committedConflictSession: null,
        pendingFinalSaveSnapshot: null,
        pendingAction: null,
        outcomeModal: {
            taskId: '',
            sessionUuid: '',
            sessionId: 0,
            actionId: '',
            isReconcile: false,
            isRecoveredDraft: false,
            authoritativeFetched: false,
            missionMissing: false,
            expectedRevision: null,
            mission: null,
            receipt: null,
        },
        inFlight: false,
        autoFinishingTimerEnd: false,
        lastWallCheckMs: Date.now(),
        lastModalTrigger: null,
    };

    function syncServerClockOffset(vm) {
        if (vm && vm.server_now_utc) {
            const srvMs = Date.parse(vm.server_now_utc);
            if (!Number.isNaN(srvMs)) {
                state.serverOffsetMs = srvMs - Date.now();
            }
        }
    }
    syncServerClockOffset(initialVm);

    function nowServerUtcMs() {
        return Date.now() + state.serverOffsetMs;
    }

    function parseUtcSeconds(sqlOrIso) {
        if (!sqlOrIso) return NaN;
        const iso = String(sqlOrIso).includes('T')
            ? String(sqlOrIso)
            : String(sqlOrIso).replace(' ', 'T') + 'Z';
        const ms = Date.parse(iso);
        return Number.isNaN(ms) ? NaN : Math.floor(ms / 1000);
    }

    function formatClockMMSS(totalSeconds) {
        const s = Math.max(0, Math.floor(totalSeconds));
        const mins = Math.floor(s / 60);
        const secs = s % 60;
        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    function formatElapsedHuman(totalSeconds) {
        const s = Math.max(0, Math.floor(totalSeconds));
        const mins = Math.floor(s / 60);
        const secs = s % 60;
        return mins + 'm ' + String(secs).padStart(2, '0') + 's';
    }

    /**
     * Write recovery payload to localStorage and verify readback before ever claiming "Saved on this device".
     */
    function verifyAndWriteLocalDraft(draftObj) {
        try {
            if (window.__cnmTestForceLocalStorageFail === true) {
                throw new Error('Simulated localStorage write failure');
            }
            const payloadStr = JSON.stringify(Object.assign({}, draftObj, {
                student_id: studentId,
                saved_at_ms: Date.now(),
            }));
            window.localStorage.setItem(RECOVERY_KEY, payloadStr);
            const readBack = window.localStorage.getItem(RECOVERY_KEY);
            return readBack === payloadStr;
        } catch (e) {
            return false;
        }
    }

    function readLocalDraft() {
        try {
            if (window.__cnmTestForceLocalStorageFail === true) {
                return null;
            }
            const raw = window.localStorage.getItem(RECOVERY_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || String(parsed.student_id) !== studentId) return null;
            return parsed;
        } catch (e) {
            return null;
        }
    }

    function clearLocalDraft() {
        try {
            window.localStorage.removeItem(RECOVERY_KEY);
        } catch (e) {
            // Safe no-op
        }
    }

    function writeOutcomeRecoveryDraft(draftObj) {
        try {
            if (window.__cnmTestForceLocalStorageFail === true) {
                throw new Error('Simulated localStorage write failure');
            }
            const payloadStr = JSON.stringify(Object.assign({}, draftObj, {
                student_id: studentId,
                saved_at_ms: Date.now(),
            }));
            window.localStorage.setItem(OUTCOME_RECOVERY_KEY, payloadStr);
            return window.localStorage.getItem(OUTCOME_RECOVERY_KEY) === payloadStr;
        } catch (e) {
            return false;
        }
    }

    function readOutcomeRecoveryDraft() {
        try {
            if (window.__cnmTestForceLocalStorageFail === true) {
                return null;
            }
            const raw = window.localStorage.getItem(OUTCOME_RECOVERY_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || String(parsed.student_id) !== studentId) return null;
            return parsed;
        } catch (e) {
            return null;
        }
    }

    function clearOutcomeRecoveryDraft() {
        try {
            window.localStorage.removeItem(OUTCOME_RECOVERY_KEY);
        } catch (e) {
            // Safe no-op
        }
    }

    function hasValidOutcomeRecoveryDraft(draft) {
        return !!(
            draft
            && typeof draft.taskId === 'string'
            && draft.taskId.trim() !== ''
            && typeof draft.actionId === 'string'
            && draft.actionId.trim() !== ''
            && draft.fields
            && typeof draft.fields === 'object'
        );
    }

    function syncOutcomeRecoveryBanner() {
        const banner = document.getElementById('cnmFbOutcomeRecoveryBanner');
        const titleEl = document.getElementById('cnmFbOutcomeRecoveryTitle');
        const pillEl = document.getElementById('cnmFbOutcomeRecoveryPill');
        const bodyEl = document.getElementById('cnmFbOutcomeRecoveryBody');
        const draft = readOutcomeRecoveryDraft();

        if (!canEdit || isParentView || !hasValidOutcomeRecoveryDraft(draft)) {
            if (banner) banner.hidden = true;
            return false;
        }

        const outcomeLabels = {
            completed: 'Completed',
            partial: 'Partially completed',
            blocked: 'Blocked',
            could_not_start: "Couldn't start",
        };
        const chosenOutcome = outcomeLabels[draft.fields.outcome] || 'Mission outcome';
        const missionTitle = (draft.missionSnapshot && draft.missionSnapshot.title)
            || (draft.receiptSnapshot && draft.receiptSnapshot.title)
            || 'linked mission';

        if (titleEl) {
            titleEl.textContent = draft.isReconcile
                ? 'Edited mission outcome draft awaiting confirmation'
                : 'Pending mission outcome draft';
        }
        if (pillEl) {
            pillEl.textContent = 'Outcome pending';
        }
        if (bodyEl) {
            bodyEl.textContent = 'Saved on this device for "' + missionTitle + '" (' + chosenOutcome + '). Your Focus Block study time is already saved — click Resume outcome draft to review against your latest plan and submit.';
        }
        if (banner) {
            banner.hidden = false;
        }
        return true;
    }

    function buildActiveSessionSnapshot(active) {
        if (!active) return null;
        return {
            session_uuid: active.session_uuid || '',
            revision: Number(active.revision || 1),
            session_state: 'ended_unsaved',
            ui_state: active.ui_state || 'ended_unsaved',
            end_reason: active.end_reason || 'finished_early',
            mode: active.mode || 'mission',
            mission_id: active.mission_id || null,
            subject: active.subject || 'General',
            title: active.title || 'Focus Block',
            chapter: active.chapter || '',
            objective: active.objective || '',
            planned_duration_seconds: Number(active.planned_duration_seconds || 3600),
            planned_duration_minutes: Number(active.planned_duration_minutes || 60),
            confirmed_duration_seconds: Number(active.confirmed_duration_seconds || 0),
            reported_adjustment_seconds: Number(active.reported_adjustment_seconds || 0),
            reported_adjustment_minutes: Number(active.reported_adjustment_minutes || 0),
            distraction_count: Number(active.distraction_count || 0),
            distraction_summary: active.distraction_summary || {},
            draft_reflection: active.draft_reflection || '',
            is_controlling_tab: true,
        };
    }

    function persistCurrentPendingDraft(reflectionText) {
        if (!state.pendingAction && !state.pendingFinalSaveSnapshot) {
            return false;
        }
        const activeUuid = (state.vm && state.vm.active_session && state.vm.active_session.session_uuid)
            || (state.pendingFinalSaveSnapshot && state.pendingFinalSaveSnapshot.session_uuid)
            || (state.pendingAction && state.pendingAction.payload && state.pendingAction.payload.session_uuid)
            || '';
        return verifyAndWriteLocalDraft({
            pending_action: state.pendingAction,
            active_snapshot: state.pendingFinalSaveSnapshot || null,
            reflection: typeof reflectionText === 'string' ? reflectionText : '',
            session_uuid: activeUuid,
        });
    }

    function setConnectionBadge(mode, text) {
        const badge = document.getElementById('cnmFbConnStatusBadge');
        const txt = document.getElementById('cnmFbConnStatusText');
        if (badge) badge.setAttribute('data-state', mode);
        if (txt) txt.textContent = text;
    }

    function showToast(msg) {
        const el = document.getElementById('cnmFbToastBanner');
        if (!el) return;
        if (!msg) {
            el.hidden = true;
            el.textContent = '';
            return;
        }
        el.textContent = msg;
        el.hidden = false;
    }

    function hideRecoveryBanners() {
        const rec = document.getElementById('focusActiveRecoveryBanner');
        const locFail = document.getElementById('cnmFbLocalStorageFailBanner');
        const reauth = document.getElementById('cnmFbReauthLink');
        if (rec) rec.hidden = true;
        if (locFail) locFail.hidden = true;
        if (reauth) reauth.hidden = true;
    }

    function handleSyncFailureRecovery(httpStatus, errorMsg, retryRecord) {
        state.pendingAction = retryRecord || state.pendingAction;
        if (state.pendingAction && state.pendingAction.endpoint === '/session/save') {
            if (state.pendingAction.activeSnapshot) {
                state.pendingFinalSaveSnapshot = state.pendingAction.activeSnapshot;
            } else if (state.vm && state.vm.active_session) {
                state.pendingFinalSaveSnapshot = buildActiveSessionSnapshot(state.vm.active_session);
            }
        }
        const reflectionEl = document.getElementById('cnmFbReflectionInput');
        const draftSavedOk = persistCurrentPendingDraft(reflectionEl ? reflectionEl.value : '');

        const recBanner = document.getElementById('focusActiveRecoveryBanner');
        const recTitle = document.getElementById('cnmFbRecoveryBannerTitle');
        const recPill = document.getElementById('cnmFbRecoveryBannerPill');
        const recBody = document.getElementById('cnmFbRecoveryBannerBody');
        const reauthLink = document.getElementById('cnmFbReauthLink');
        const retryBtn = document.getElementById('cnmFbRetrySyncBtn');
        const locFail = document.getElementById('cnmFbLocalStorageFailBanner');

        if (httpStatus === 401) {
            setConnectionBadge('expired', 'Session expired');
            if (locFail) locFail.hidden = draftSavedOk;
            if (recBanner) {
                recBanner.hidden = false;
                if (recTitle) recTitle.textContent = 'Session expired · Sign in required';
                if (recPill) recPill.textContent = 'Session expired';
                if (recBody) {
                    recBody.textContent = draftSavedOk
                        ? 'Saved on this device · Sign in again to sync your Focus Block without losing your reflection.'
                        : 'Your sign-in expired and local device storage was unavailable. Copy your summary before signing in.';
                }
                if (reauthLink) reauthLink.hidden = false;
                if (retryBtn) retryBtn.hidden = true;
            }
            return;
        }

        if (draftSavedOk) {
            if (locFail) locFail.hidden = true;
            setConnectionBadge('pending_sync', 'Pending sync');
            if (recBanner) {
                recBanner.hidden = false;
                if (recTitle) recTitle.textContent = 'Local save succeeded · Brief connection loss';
                if (recPill) recPill.textContent = 'Pending sync';
                if (recBody) recBody.textContent = (errorMsg || 'Saved on this device · Awaiting server sync.') + ' Mission completion is not automatic.';
                if (reauthLink) reauthLink.hidden = true;
                if (retryBtn) retryBtn.hidden = false;
            }
        } else {
            if (recBanner) recBanner.hidden = true;
            setConnectionBadge('error', "Couldn't save on this device");
            if (locFail) locFail.hidden = false;
        }
    }

    async function apiRequest(method, endpoint, bodyObj, options) {
        const opts = options || {};
        const url = endpoint.startsWith('http') ? endpoint : (restBaseUrl + endpoint);
        const headers = {
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce,
        };
        const fetchOpts = {
            method: method,
            credentials: 'same-origin',
            headers: headers,
        };
        if (method !== 'GET' && bodyObj) {
            headers['Content-Type'] = 'application/json';
            fetchOpts.body = JSON.stringify(bodyObj);
        }

        let resp;
        try {
            resp = await window.fetch(url, fetchOpts);
        } catch (netErr) {
            if (!opts.silent) {
                handleSyncFailureRecovery(0, 'Connection interrupted · Saved on this device · Awaiting sync.', opts.retryRecord);
            }
            return { ok: false, status: 0, data: null };
        }

        let data = null;
        try {
            data = await resp.json();
        } catch (e) {
            data = null;
        }

        if (resp.ok && data && data.status === 'ok') {
            if (!opts.keepPending) {
                state.pendingAction = null;
                hideRecoveryBanners();
            }
            if (data.focus_view) {
                state.vm = data.focus_view;
                syncServerClockOffset(state.vm);
            }
            return { ok: true, status: resp.status, data: data };
        }

        if (resp.status === 401) {
            handleSyncFailureRecovery(401, 'Session expired.', opts.retryRecord);
            return { ok: false, status: 401, data: data };
        }

        if (resp.status === 409 && data) {
            if (data.focus_view) {
                state.vm = data.focus_view;
                syncServerClockOffset(state.vm);
            }
            if (data.error_code === 'final_save_already_committed_modified_draft') {
                state.committedConflictSession = data.committed_session || null;
                hideRecoveryBanners();
                const modBanner = document.getElementById('cnmFbModifiedDraftBanner');
                if (modBanner) modBanner.hidden = false;
                setConnectionBadge('pending_sync', 'Review reflection conflict');
                renderAll();
            } else if (data.error_code === 'controlled_by_other_tab') {
                renderAll();
            } else {
                showToast(data.error || 'Session state updated in another request. Loaded latest state.');
                renderAll();
            }
            return { ok: false, status: 409, data: data };
        }

        if (resp.status >= 500 || resp.status === 0) {
            handleSyncFailureRecovery(
                resp.status,
                (data && data.error) ? data.error : 'Server temporarily unavailable · Saved on this device.',
                opts.retryRecord
            );
            return { ok: false, status: resp.status, data: data };
        }

        if (data && data.error) {
            showToast(data.error);
        }
        return { ok: false, status: resp.status, data: data };
    }

    function computeLiveActiveTiming(active) {
        if (!active) {
            return { confirmedSeconds: 0, remainingSeconds: 0, uiState: 'idle' };
        }
        const planned = Math.max(60, Number(active.planned_duration_seconds || 3600));
        if (active.session_state === 'ended_unsaved' || active.session_state === 'paused' || active.uncertain_interval) {
            const conf = Math.min(planned, Math.max(0, Number(active.confirmed_duration_seconds || 0)));
            return {
                confirmedSeconds: conf,
                remainingSeconds: Math.max(0, planned - conf),
                uiState: active.ui_state || active.session_state,
            };
        }

        const intervals = Array.isArray(active.intervals) ? active.intervals : [];
        if (!intervals.length) {
            const conf = Math.min(planned, Math.max(0, Number(active.confirmed_duration_seconds || 0)));
            return {
                confirmedSeconds: conf,
                remainingSeconds: Math.max(0, planned - conf),
                uiState: conf >= planned ? 'timer_ended' : 'active',
            };
        }

        const nowSec = Math.floor(nowServerUtcMs() / 1000);
        let sum = 0;
        for (let i = 0; i < intervals.length; i++) {
            const iv = intervals[i];
            if (!iv || !iv.start_utc) continue;
            const s = parseUtcSeconds(iv.start_utc);
            if (Number.isNaN(s)) continue;
            if (iv.end_utc) {
                const e = parseUtcSeconds(iv.end_utc);
                if (!Number.isNaN(e) && e > s) sum += (e - s);
            } else if (nowSec > s) {
                sum += (nowSec - s);
            }
        }
        const confirmed = Math.min(planned, Math.max(0, sum));
        const remaining = Math.max(0, planned - confirmed);
        return {
            confirmedSeconds: confirmed,
            remainingSeconds: remaining,
            uiState: remaining <= 0 ? 'timer_ended' : 'active',
        };
    }

    function findAllMissionsMap() {
        const map = {};
        const r = (state.vm && state.vm.ready) || {};
        ['scheduled_today', 'scheduled_other_days', 'unscheduled'].forEach(function (groupKey) {
            const list = Array.isArray(r[groupKey]) ? r[groupKey] : [];
            list.forEach(function (m) {
                if (m && m.id) map[m.id] = m;
            });
        });
        if (r.selected_mission && r.selected_mission.id && !map[r.selected_mission.id]) {
            map[r.selected_mission.id] = r.selected_mission;
        }
        return map;
    }

    function applySubjectPill(el, subject) {
        if (!el) return;
        const subj = subject || 'General';
        el.textContent = subj;
        el.setAttribute('data-subject', subj);
    }

    function updateDurationPresetButtons() {
        const presetBtns = document.querySelectorAll('[data-duration-preset]');
        let matchedPreset = false;
        presetBtns.forEach(function (btn) {
            const mins = Number(btn.getAttribute('data-duration-preset'));
            const isAct = !state.isCustomDuration && Number(state.selectedDurationMins) === mins;
            if (isAct) matchedPreset = true;
            btn.classList.toggle('active', isAct);
            btn.setAttribute('aria-pressed', isAct ? 'true' : 'false');
        });
        const customBtn = document.getElementById('btnDurationCustom');
        const customWrap = document.getElementById('cnmFbCustomDurationWrap');
        const customActive = state.isCustomDuration || (!matchedPreset && Number(state.selectedDurationMins) > 0 && presetBtns.length > 0 && ![25, 45, 50, 60, 90].includes(Number(state.selectedDurationMins)));
        if (customBtn) {
            customBtn.classList.toggle('active', customActive);
            customBtn.setAttribute('aria-pressed', customActive ? 'true' : 'false');
        }
        if (customWrap) {
            customWrap.hidden = !state.isCustomDuration;
        }
    }

    function renderReadyView() {
        const ready = (state.vm && state.vm.ready) || {};
        const missionsMap = findAllMissionsMap();
        const hasMissions = Object.keys(missionsMap).length > 0;
        const selMission = (state.readyMode === 'mission' && state.selectedMissionId && missionsMap[state.selectedMissionId])
            ? missionsMap[state.selectedMissionId]
            : null;

        const missingAlert = document.getElementById('cnmFbMissingMissionAlert');
        if (missingAlert) {
            missingAlert.hidden = !ready.missing_mission_notice;
            missingAlert.textContent = ready.missing_mission_notice || '';
        }

        const noMissionsBox = document.getElementById('cnmFbNoMissionsBox');
        if (noMissionsBox) {
            noMissionsBox.hidden = hasMissions;
        }

        const missionBox = document.getElementById('focusCanonicalMissionBox');
        const standaloneFields = document.getElementById('cnmFbStandaloneFields');
        const toggleBtn = document.getElementById('cnmFbToggleStandaloneBtn');
        const sourceBadge = document.getElementById('focusMissionSourceBadge');
        const subjPill = document.getElementById('cnmFbReadySubjectPill');
        const linkedCard = document.getElementById('focusLinkedMissionCard');
        const titleEl = document.getElementById('focusCanonicalMissionTitle');
        const metaEl = document.getElementById('cnmFbReadyMissionMeta');
        const critBox = document.getElementById('cnmFbReadyCriterionBox');
        const critTxt = document.getElementById('cnmFbReadyCriterionText');
        const objInput = document.getElementById('cnmFbReadyObjectiveInput');
        const objMirror = document.getElementById('focusCanonicalMissionObjective');
        const actLink = document.getElementById('focusCanonicalMissionActivity');
        const durHint = document.getElementById('cnmFbDurationHint');

        if (state.readyMode === 'mission' && selMission) {
            if (missionBox) missionBox.hidden = false;
            if (standaloneFields) standaloneFields.hidden = true;
            if (toggleBtn) toggleBtn.textContent = 'Study something else';
            if (sourceBadge) sourceBadge.textContent = 'From Daily Missions';
            applySubjectPill(subjPill, selMission.subject);
            if (linkedCard) linkedCard.setAttribute('data-canonical-task-id', selMission.id);
            if (titleEl) titleEl.textContent = selMission.title;
            const metaParts = [];
            if (selMission.chapter) metaParts.push(selMission.chapter);
            if (selMission.placement_label) metaParts.push(selMission.placement_label);
            if (selMission.duration_minutes > 0) metaParts.push(selMission.duration_minutes + ' min planned');
            if (metaEl) metaEl.textContent = metaParts.join(' · ');
            if (critBox && critTxt) {
                critBox.hidden = !selMission.completion_criterion;
                critTxt.textContent = selMission.completion_criterion || '';
            }
            if (objMirror) objMirror.textContent = selMission.objective || '';
            if (actLink) {
                if (selMission.linked_activity && selMission.linked_activity.available && selMission.linked_activity.url) {
                    actLink.hidden = false;
                    actLink.href = selMission.linked_activity.url;
                    actLink.textContent = selMission.linked_activity.action_label + ' (' + selMission.linked_activity.activity_title + ')';
                } else {
                    actLink.hidden = true;
                }
            }
            if (durHint) {
                if (selMission.duration_minutes > 0) {
                    durHint.textContent = selMission.duration_minutes + ' min suggested from your mission. Adjust anytime.';
                } else if (state.requestedPresetMins > 0 && Number(state.selectedDurationMins) === state.requestedPresetMins) {
                    durHint.textContent = state.requestedPresetMins + ' min preset selected · Ready to focus.';
                } else {
                    durHint.textContent = ready.duration_suggestion_label || (Number(state.selectedDurationMins) + ' min block · Adjust anytime.');
                }
            }
        } else {
            state.readyMode = 'standalone';
            if (missionBox) missionBox.hidden = true;
            if (standaloneFields) standaloneFields.hidden = false;
            if (toggleBtn) {
                toggleBtn.hidden = !hasMissions;
                toggleBtn.textContent = 'Choose a Daily Mission instead';
            }
            if (sourceBadge) sourceBadge.textContent = 'Standalone session';
            const stSubj = document.getElementById('cnmFbStandaloneSubject');
            applySubjectPill(subjPill, stSubj ? stSubj.value : 'Physics');
            if (actLink) actLink.hidden = true;
            if (durHint) {
                if (state.requestedPresetMins > 0 && Number(state.selectedDurationMins) === state.requestedPresetMins) {
                    durHint.textContent = state.requestedPresetMins + ' min preset selected · Standalone block (no planner task created).';
                } else if (ready.duration_suggestion_label) {
                    durHint.textContent = ready.duration_suggestion_label;
                } else {
                    durHint.textContent = Number(state.selectedDurationMins) + ' min block · Standalone block (no planner task created).';
                }
            }
        }

        if (objInput && objMirror && state.readyMode === 'standalone') {
            objMirror.textContent = objInput.value;
        }
        updateDurationPresetButtons();
    }

    function renderSummaryAndHistory() {
        const summary = (state.vm && state.vm.summary) || {};
        const recToday = summary.recorded_today || {};
        const sevenAvg = summary.seven_day_average || {};

        const todayEl = document.getElementById('cnmFbRecordedTodayVal');
        if (todayEl) todayEl.textContent = recToday.formatted || '0 min';

        const avgLbl = document.getElementById('cnmFbSevenDayPeriodLabel');
        const avgVal = document.getElementById('cnmFbSevenDayAvgVal');
        if (avgLbl && sevenAvg.period_label) avgLbl.textContent = sevenAvg.period_label;
        if (avgVal) avgVal.textContent = sevenAvg.formatted || '0 min / day';

        const listEl = document.getElementById('cnmFbRecentList');
        if (!listEl) return;
        const recent = Array.isArray(state.vm && state.vm.recent_sessions) ? state.vm.recent_sessions : [];
        if (!recent.length) {
            listEl.innerHTML = '<p class="cnm-fb-hint">No saved Focus Blocks yet. Recorded sessions appear here once saved.</p>';
            return;
        }

        listEl.innerHTML = '';
        recent.forEach(function (item) {
            const card = document.createElement('div');
            card.className = 'cnm-fb-history-item';

            const top = document.createElement('div');
            top.className = 'cnm-fb-history-top';
            const subjSpan = document.createElement('span');
            subjSpan.className = 'cnm-fb-subject-pill';
            applySubjectPill(subjSpan, item.subject);
            const dateSpan = document.createElement('span');
            dateSpan.textContent = (item.date || '') + ' · ' + (item.outcome_label || 'Completed');
            top.appendChild(subjSpan);
            top.appendChild(dateSpan);

            const obj = document.createElement('div');
            obj.className = 'cnm-fb-history-obj';
            obj.textContent = item.objective || item.title || 'Focus Block';

            const foot = document.createElement('div');
            foot.className = 'cnm-fb-history-foot';
            const durSpan = document.createElement('span');
            let durText = item.confirmed_formatted || '0 min';
            if (item.reported_adjustment_label) {
                durText += ' (' + item.reported_adjustment_label + ')';
            }
            durSpan.textContent = durText;
            foot.appendChild(durSpan);

            if (item.mission_url && !isParentView) {
                const mLink = document.createElement('a');
                mLink.className = 'cnm-fb-history-link';
                mLink.href = item.mission_url;
                mLink.textContent = item.mission_link_label || 'View mission';
                foot.appendChild(mLink);
            } else {
                const mTxt = document.createElement('span');
                mTxt.textContent = item.mission_link_label || 'Standalone block';
                foot.appendChild(mTxt);
            }

            card.appendChild(top);
            card.appendChild(obj);
            card.appendChild(foot);
            listEl.appendChild(card);
        });
    }

    function renderSavedReceipt() {
        const receipt = state.savedSessionReceipt;
        if (!receipt) return;
        applySubjectPill(document.getElementById('cnmFbSavedSubjectPill'), receipt.subject);

        const sumEl = document.getElementById('cnmFbSavedSummaryText');
        if (sumEl) {
            let line = 'Recorded ' + (receipt.confirmed_formatted || '0 min') + ' of focused study (' + (receipt.outcome_label || 'Saved session') + ').';
            if (receipt.reported_adjustment_label) {
                line += ' ' + receipt.reported_adjustment_label + '.';
            }
            if (receipt.qualifies_for_rewards) {
                line += ' Qualified for +' + (receipt.xp_earned || 100) + ' XP, Win Vault & study consistency.';
            } else {
                line += ' Recorded time added to today (sessions under 25 min do not award full-block XP or streak credit).';
            }
            sumEl.textContent = line;
        }

        const align = receipt.mission_alignment || {};
        const objBox = document.getElementById('cnmFbSavedObjChangedBox');
        const objBody = document.getElementById('cnmFbSavedObjChangedBody');
        const ackCheck = document.getElementById('cnmFbObjChangeAckCheck');
        const missBox = document.getElementById('cnmFbSavedMissingMissionBox');
        const outcomeBtn = document.getElementById('cnmFbOpenMissionOutcomeBtn');

        if (align.state === 'objective_changed') {
            if (objBox) objBox.hidden = false;
            if (objBody) {
                objBody.textContent = (align.explanation || 'The mission objective changed during your session.')
                    + ' Earlier session objective: "' + (align.snapshot_objective || receipt.objective)
                    + '" → Current mission objective: "' + (align.live_objective || '') + '".';
            }
            if (missBox) missBox.hidden = true;
            if (outcomeBtn) {
                outcomeBtn.hidden = !canEdit;
                outcomeBtn.disabled = !(ackCheck && ackCheck.checked);
            }
        } else if (align.state === 'missing') {
            if (objBox) objBox.hidden = true;
            if (missBox) {
                missBox.hidden = false;
                missBox.textContent = align.explanation || 'The linked mission was removed from Daily Missions.';
            }
            if (outcomeBtn) outcomeBtn.hidden = true;
        } else if (align.state === 'standalone' || !receipt.mission_id) {
            if (objBox) objBox.hidden = true;
            if (missBox) missBox.hidden = true;
            if (outcomeBtn) outcomeBtn.hidden = true;
        } else {
            if (objBox) objBox.hidden = true;
            if (missBox) missBox.hidden = true;
            if (outcomeBtn) {
                outcomeBtn.hidden = !canEdit;
                outcomeBtn.disabled = false;
            }
        }
    }

    function renderActiveOrFinishView(active) {
        const timing = computeLiveActiveTiming(active);
        const isControlledElsewhere = canEdit && active.is_controlling_tab === false;

        const twoTabBanner = document.getElementById('cnmFbTwoTabBanner');
        if (twoTabBanner) {
            twoTabBanner.hidden = !isControlledElsewhere;
        }

        const uncBanner = document.getElementById('cnmFbUncertainBanner');
        if (uncBanner) {
            if (active.uncertain_interval && canEdit) {
                uncBanner.hidden = false;
                const rEl = document.getElementById('cnmFbUncertainReason');
                const cEl = document.getElementById('cnmFbUncertainConfirmedVal');
                const gEl = document.getElementById('cnmFbUncertainGapVal');
                const manInput = document.getElementById('cnmFbUncertainManualMins');
                if (rEl) rEl.textContent = (active.uncertain_interval.reason_label || 'Device sleep interrupted reliable timing.') + ' No uncertain time is added automatically.';
                const cMins = Math.floor(Number(active.uncertain_interval.confirmed_seconds_before || timing.confirmedSeconds) / 60);
                const gMins = Math.max(1, Math.round(Number(active.uncertain_interval.uncertain_seconds || 60) / 60));
                if (cEl) cEl.textContent = cMins + ' min';
                if (gEl) gEl.textContent = gMins + ' min';
                if (manInput && !manInput.dataset.touched) {
                    manInput.max = String(gMins);
                    manInput.value = '0';
                }
            } else {
                uncBanner.hidden = true;
            }
        }

        const showFinishCard = (active.session_state === 'ended_unsaved' || timing.uiState === 'timer_ended');
        const activeSec = document.getElementById('cnmFbActiveSection');
        const finishSec = document.getElementById('cnmFbFinishSection');

        if (showFinishCard) {
            if (activeSec) activeSec.hidden = true;
            if (finishSec) finishSec.hidden = false;

            const isEarly = active.end_reason === 'finished_early' && timing.confirmedSeconds < active.planned_duration_seconds;
            const stBadge = document.getElementById('cnmFbFinishStateBadge');
            if (stBadge) {
                stBadge.setAttribute('data-state', isEarly ? 'finished_early' : 'timer_ended');
                stBadge.textContent = isEarly ? 'Finished early' : 'Planned time ended';
            }
            applySubjectPill(document.getElementById('cnmFbFinishSubjectPill'), active.subject);

            const pVal = document.getElementById('cnmFbFinishPlannedVal');
            const rVal = document.getElementById('cnmFbFinishRecordedVal');
            const dVal = document.getElementById('cnmFbFinishDistractionVal');
            const dNote = document.getElementById('cnmFbFinishDistractionNote');
            if (pVal) pVal.textContent = active.planned_duration_minutes + ' min';
            if (rVal) rVal.textContent = formatElapsedHuman(timing.confirmedSeconds);
            if (dVal) dVal.textContent = String(active.distraction_count || 0);
            const sumMap = active.distraction_summary || {};
            const sumKeys = Object.keys(sumMap);
            if (dNote) {
                dNote.textContent = sumKeys.length
                    ? sumKeys.map(function (k) { return k + ' (' + sumMap[k] + ')'; }).join(', ')
                    : 'No penalty for honest logging';
            }

            const repNotice = document.getElementById('cnmFbFinishReportedAdjNotice');
            if (repNotice) {
                if (Number(active.reported_adjustment_seconds || 0) > 0) {
                    repNotice.hidden = false;
                    repNotice.textContent = 'Self-reported adjustment: +' + Math.round(active.reported_adjustment_seconds / 60) + ' min (stored separately from confirmed timer-recorded study time).';
                } else {
                    repNotice.hidden = true;
                }
            }

            const refl = document.getElementById('cnmFbReflectionInput');
            if (refl && !refl.dataset.userEdited) {
                const loc = readLocalDraft();
                refl.value = (loc && loc.reflection) ? loc.reflection : (active.draft_reflection || '');
            }

            const extBox = document.getElementById('cnmFbExtendBox');
            if (extBox) extBox.hidden = isEarly || isControlledElsewhere;
            const saveBtn = document.getElementById('cnmFbSaveSessionBtn');
            if (saveBtn) saveBtn.disabled = isControlledElsewhere;

            if (!state.pendingAction) {
                setConnectionBadge('paused', isEarly ? 'Finished early · Save pending' : 'Timer ended · Save pending');
            }
            return;
        }

        if (finishSec) finishSec.hidden = true;
        if (activeSec) activeSec.hidden = false;

        applySubjectPill(document.getElementById('cnmFbActiveSubjectPill'), active.subject);
        const srcPill = document.getElementById('cnmFbActiveSourcePill');
        if (srcPill) srcPill.textContent = active.mode === 'mission' ? 'From Daily Missions' : 'Standalone session';

        const isPaused = active.session_state === 'paused';
        const stBadge = document.getElementById('cnmFbActiveStateBadge');
        if (stBadge) {
            stBadge.setAttribute('data-state', isPaused ? 'paused' : 'active');
            stBadge.textContent = isPaused ? 'Paused' : 'In progress';
        }
        if (!state.pendingAction) {
            setConnectionBadge(isPaused ? 'paused' : 'in_progress', isPaused ? 'Paused · Saved to workspace' : 'In progress · Saved to workspace');
        }

        const titleEl = document.getElementById('cnmFbActiveTitle');
        const chapEl = document.getElementById('cnmFbActiveChapterMeta');
        const objTxt = document.getElementById('cnmFbActiveObjectiveText');
        if (titleEl) titleEl.textContent = active.title || 'Focus Block';
        if (chapEl) chapEl.textContent = active.chapter ? ('Chapter: ' + active.chapter) : '';
        if (objTxt) objTxt.textContent = active.objective || '';

        const midNotice = document.getElementById('cnmFbMidSessionChangeNotice');
        if (midNotice) {
            const align = active.mission_alignment || {};
            if (align.state === 'objective_changed' || align.state === 'missing') {
                midNotice.hidden = false;
                midNotice.textContent = align.explanation || '';
            } else {
                midNotice.hidden = true;
            }
        }

        const remEl = document.getElementById('cnmFbRemainingClock');
        const planEl = document.getElementById('cnmFbPlannedLabel');
        const elapEl = document.getElementById('cnmFbElapsedLabel');
        const subEl = document.getElementById('cnmFbActiveSubMeta');
        if (remEl) remEl.textContent = formatClockMMSS(timing.remainingSeconds);
        if (planEl) planEl.textContent = 'remaining of ' + active.planned_duration_minutes + ' min';
        if (elapEl) elapEl.textContent = formatElapsedHuman(timing.confirmedSeconds) + ' elapsed · Pauses excluded';
        if (subEl) {
            const parts = [];
            if (active.distraction_count > 0) parts.push(active.distraction_count + (active.distraction_count === 1 ? ' distraction logged' : ' distractions logged'));
            if (active.reported_adjustment_minutes > 0) parts.push('+' + active.reported_adjustment_minutes + 'm self-reported note');
            subEl.textContent = parts.join(' · ');
        }

        const pauseBtn = document.getElementById('cnmFbPauseBtn');
        const resumeBtn = document.getElementById('cnmFbResumeBtn');
        const distBtn = document.getElementById('cnmFbOpenDistractionBtn');
        const finBtn = document.getElementById('cnmFbFinishBtn');
        if (pauseBtn) {
            pauseBtn.hidden = isPaused;
            pauseBtn.disabled = isControlledElsewhere;
        }
        if (resumeBtn) {
            resumeBtn.hidden = !isPaused;
            resumeBtn.disabled = isControlledElsewhere || !!active.uncertain_interval;
        }
        if (distBtn) distBtn.disabled = isControlledElsewhere;
        if (finBtn) {
            finBtn.disabled = isControlledElsewhere;
            finBtn.textContent = isPaused ? 'Finish and record outcome' : 'Finish block';
        }

        const actCard = document.getElementById('cnmFbActiveActivityCard');
        const actTitle = document.getElementById('cnmFbActiveActivityTitle');
        const actLink = document.getElementById('cnmFbActiveActivityLink');
        if (actCard && actLink) {
            if (!isParentView && active.linked_activity && active.linked_activity.available && active.linked_activity.url) {
                actCard.hidden = false;
                if (actTitle) actTitle.textContent = active.linked_activity.activity_title || active.title;
                actLink.href = active.linked_activity.url;
                actLink.textContent = (active.linked_activity.action_label || 'Open lesson') + ' →';
            } else {
                actCard.hidden = true;
            }
        }
    }

    function renderAll() {
        const readySec = document.getElementById('cnmFbReadySection');
        const activeSec = document.getElementById('cnmFbActiveSection');
        const finishSec = document.getElementById('cnmFbFinishSection');
        const savedSec = document.getElementById('cnmFbSavedSection');
        const twoTab = document.getElementById('cnmFbTwoTabBanner');
        const unc = document.getElementById('cnmFbUncertainBanner');

        renderSummaryAndHistory();

        if (state.vm && state.vm.active_session) {
            state.savedSessionReceipt = null;
            if (readySec) readySec.hidden = true;
            if (savedSec) savedSec.hidden = true;
            renderActiveOrFinishView(state.vm.active_session);
            return;
        }

        if (!isParentView && !state.savedSessionReceipt && (state.pendingFinalSaveSnapshot || state.committedConflictSession)) {
            if (twoTab) twoTab.hidden = true;
            if (unc) unc.hidden = true;
            if (readySec) readySec.hidden = true;
            if (savedSec) savedSec.hidden = true;
            const fallbackSnap = state.pendingFinalSaveSnapshot || {
                session_uuid: state.committedConflictSession.session_uuid || '',
                revision: 1,
                session_state: 'ended_unsaved',
                end_reason: state.committedConflictSession.completion_status === 'finished_early' ? 'finished_early' : 'timer_ended',
                subject: state.committedConflictSession.subject || 'General',
                planned_duration_seconds: Number(state.committedConflictSession.planned_duration_seconds || 3600),
                planned_duration_minutes: Number(state.committedConflictSession.planned_duration_minutes || 60),
                confirmed_duration_seconds: Number(state.committedConflictSession.confirmed_duration_seconds || 0),
                reported_adjustment_seconds: Number(state.committedConflictSession.reported_adjustment_seconds || 0),
                distraction_count: Number(state.committedConflictSession.distraction_count || 0),
                distraction_summary: {},
                draft_reflection: state.committedConflictSession.reflection || '',
                is_controlling_tab: true,
            };
            renderActiveOrFinishView(fallbackSnap);
            return;
        }

        if (twoTab) twoTab.hidden = true;
        if (unc) unc.hidden = true;

        const hasPendingOutcome = syncOutcomeRecoveryBanner();

        if (state.savedSessionReceipt) {
            if (readySec) readySec.hidden = true;
            if (activeSec) activeSec.hidden = true;
            if (finishSec) finishSec.hidden = true;
            if (savedSec) savedSec.hidden = false;
            if (!state.pendingAction) {
                setConnectionBadge(hasPendingOutcome ? 'pending_sync' : 'saved', hasPendingOutcome ? 'Outcome draft pending' : 'Saved to workspace');
            }
            renderSavedReceipt();
            return;
        }

        if (activeSec) activeSec.hidden = true;
        if (finishSec) finishSec.hidden = true;
        if (savedSec) savedSec.hidden = true;
        if (readySec) readySec.hidden = false;
        if (!state.pendingAction) {
            setConnectionBadge(hasPendingOutcome ? 'pending_sync' : 'saved', hasPendingOutcome ? 'Outcome draft pending' : 'Saved to workspace');
        }
        renderReadyView();
    }

    function openModal(modalId, triggerEl) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        state.lastModalTrigger = triggerEl || document.activeElement;
        modal.hidden = false;
        const firstFocusable = modal.querySelector('button, input, select, textarea');
        if (firstFocusable) firstFocusable.focus();
    }

    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (!modal) return;
        modal.hidden = true;
        if (state.lastModalTrigger && typeof state.lastModalTrigger.focus === 'function') {
            state.lastModalTrigger.focus();
        }
    }

    function buildPickerModalContents() {
        const body = document.getElementById('cnmFbPickerBody');
        if (!body) return;
        body.innerHTML = '';
        const ready = (state.vm && state.vm.ready) || {};
        const groups = [
            { key: 'scheduled_today', label: 'Scheduled today' },
            { key: 'scheduled_other_days', label: 'Scheduled (other days)' },
            { key: 'unscheduled', label: 'Unscheduled work' },
        ];

        let totalRendered = 0;
        groups.forEach(function (grp) {
            const items = Array.isArray(ready[grp.key]) ? ready[grp.key] : [];
            if (!items.length) return;
            const h = document.createElement('div');
            h.className = 'cnm-fb-picker-group-heading';
            h.textContent = grp.label + ' (' + items.length + ')';
            body.appendChild(h);

            const list = document.createElement('div');
            list.className = 'cnm-fb-picker-group-list';
            items.forEach(function (m) {
                totalRendered++;
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'cnm-fb-picker-option' + (state.selectedMissionId === m.id && state.readyMode === 'mission' ? ' is-selected' : '');
                btn.setAttribute('data-pick-mission-id', m.id);

                const topLine = document.createElement('strong');
                topLine.textContent = '[' + (m.subject || 'General') + '] ' + m.title + (m.completed ? ' (Completed)' : '');
                const subLine = document.createElement('span');
                subLine.className = 'cnm-fb-hint';
                subLine.textContent = (m.placement_label || '') + (m.duration_minutes > 0 ? (' · ' + m.duration_minutes + ' min') : ' · Untimed') + (m.objective ? (' — ' + m.objective) : '');

                btn.appendChild(topLine);
                btn.appendChild(subLine);
                btn.addEventListener('click', function () {
                    state.readyMode = 'mission';
                    state.selectedMissionId = m.id;
                    const dur = m.duration_minutes > 0 ? Number(m.duration_minutes) : Number(ready.default_duration_minutes || 90);
                    state.selectedDurationMins = dur;
                    state.isCustomDuration = [25, 45, 60, 90].indexOf(dur) === -1;
                    const customIn = document.getElementById('cnmFbCustomDurationInput');
                    if (customIn) customIn.value = String(dur);
                    const objIn = document.getElementById('cnmFbReadyObjectiveInput');
                    if (objIn) objIn.value = m.objective || m.title || '';
                    closeModal('cnmFbPickerModal');
                    renderAll();
                });
                list.appendChild(btn);
            });
            body.appendChild(list);
        });

        if (!totalRendered) {
            body.innerHTML = '<p class="cnm-fb-hint">No tasks in Daily Missions yet. Choose "Study something else" below to start a standalone block.</p>';
        }
    }

    async function runSessionMutation(endpoint, payload, actionPrefix) {
        if (state.inFlight) return null;
        state.inFlight = true;
        try {
            const act = (state.vm && state.vm.active_session) || state.pendingFinalSaveSnapshot;
            const matchingPending = (state.pendingAction && state.pendingAction.endpoint === endpoint)
                ? state.pendingAction
                : null;
            const reuseId = matchingPending
                ? matchingPending.action_id
                : makeActionId(actionPrefix || 'act');

            const fallbackUuid = (matchingPending && matchingPending.payload && matchingPending.payload.session_uuid) || undefined;
            const fallbackRev = (matchingPending && matchingPending.payload && matchingPending.payload.expected_revision) || undefined;

            const fullPayload = Object.assign({
                action_id: reuseId,
                tab_id: state.tabId,
                session_uuid: act && act.session_uuid ? act.session_uuid : fallbackUuid,
                expected_revision: act && act.revision ? act.revision : fallbackRev,
            }, payload || {});

            let activeSnapshot = null;
            if (endpoint === '/session/save') {
                activeSnapshot = buildActiveSessionSnapshot(act) || state.pendingFinalSaveSnapshot;
            }

            const retryRecord = {
                endpoint: endpoint,
                payload: fullPayload,
                action_id: reuseId,
                activeSnapshot: activeSnapshot,
            };
            return await apiRequest('POST', endpoint, fullPayload, { retryRecord: retryRecord });
        } finally {
            state.inFlight = false;
        }
    }

    async function refreshStateFromServer(silent) {
        const q = '?tab_id=' + encodeURIComponent(state.tabId);
        const res = await apiRequest('GET', q, null, { silent: !!silent, keepPending: !!state.pendingAction });
        if (res.ok) renderAll();
        return res;
    }

    // Wire Ready Screen Controls
    [25, 45, 60, 90].forEach(function (mins) {
        const b = document.getElementById('btnDuration' + mins);
        if (b) {
            b.addEventListener('click', function () {
                state.isCustomDuration = false;
                state.selectedDurationMins = mins;
                const customIn = document.getElementById('cnmFbCustomDurationInput');
                if (customIn) customIn.value = String(mins);
                updateDurationPresetButtons();
            });
        }
    });
    const customDurBtn = document.getElementById('btnDurationCustom');
    const customDurIn = document.getElementById('cnmFbCustomDurationInput');
    if (customDurBtn) {
        customDurBtn.addEventListener('click', function () {
            state.isCustomDuration = true;
            updateDurationPresetButtons();
            if (customDurIn) customDurIn.focus();
        });
    }
    if (customDurIn) {
        customDurIn.addEventListener('input', function () {
            const v = parseInt(customDurIn.value, 10);
            if (!Number.isNaN(v) && v >= 1 && v <= 300) {
                state.selectedDurationMins = v;
            }
        });
    }

    const toggleStandaloneBtn = document.getElementById('cnmFbToggleStandaloneBtn');
    if (toggleStandaloneBtn) {
        toggleStandaloneBtn.addEventListener('click', function () {
            if (state.readyMode === 'mission') {
                state.readyMode = 'standalone';
                state.selectedDurationMins = 90;
                state.isCustomDuration = false;
                const objIn = document.getElementById('cnmFbReadyObjectiveInput');
                if (objIn) {
                    objIn.value = '';
                    objIn.focus();
                }
            } else {
                const map = findAllMissionsMap();
                const ids = Object.keys(map);
                if (ids.length) {
                    state.readyMode = 'mission';
                    state.selectedMissionId = state.selectedMissionId && map[state.selectedMissionId] ? state.selectedMissionId : ids[0];
                    const m = map[state.selectedMissionId];
                    state.selectedDurationMins = m.duration_minutes > 0 ? m.duration_minutes : 90;
                    state.isCustomDuration = [25, 45, 60, 90].indexOf(state.selectedDurationMins) === -1;
                    const objIn = document.getElementById('cnmFbReadyObjectiveInput');
                    if (objIn) objIn.value = m.objective || m.title || '';
                }
            }
            renderAll();
        });
    }

    const stSubjEl = document.getElementById('cnmFbStandaloneSubject');
    if (stSubjEl) stSubjEl.addEventListener('change', renderReadyView);

    const openPickerBtn = document.getElementById('cnmFbOpenPickerBtn');
    if (openPickerBtn) {
        openPickerBtn.addEventListener('click', function () {
            buildPickerModalContents();
            openModal('cnmFbPickerModal', openPickerBtn);
        });
    }
    ['cnmFbClosePickerBtn', 'cnmFbCancelPickerBtn'].forEach(function (id) {
        const b = document.getElementById(id);
        if (b) b.addEventListener('click', function () { closeModal('cnmFbPickerModal'); });
    });
    const standaloneModalBtn = document.getElementById('cnmFbChooseStandaloneFromModalBtn');
    if (standaloneModalBtn) {
        standaloneModalBtn.addEventListener('click', function () {
            state.readyMode = 'standalone';
            state.selectedDurationMins = 90;
            state.isCustomDuration = false;
            const objIn = document.getElementById('cnmFbReadyObjectiveInput');
            if (objIn) objIn.value = '';
            closeModal('cnmFbPickerModal');
            renderAll();
        });
    }

    const startBtn = document.getElementById('cnmFbStartBtn');
    if (startBtn) {
        startBtn.addEventListener('click', async function () {
            showToast('');
            const dur = state.isCustomDuration && customDurIn
                ? parseInt(customDurIn.value, 10)
                : Number(state.selectedDurationMins);
            const objIn = document.getElementById('cnmFbReadyObjectiveInput');
            const stSubj = document.getElementById('cnmFbStandaloneSubject');
            const stChap = document.getElementById('cnmFbStandaloneChapter');

            const payload = {
                mode: state.readyMode,
                duration_minutes: dur,
                objective: objIn ? objIn.value.trim() : '',
            };
            if (state.readyMode === 'mission') {
                payload.mission_id = state.selectedMissionId;
            } else {
                payload.subject = stSubj ? stSubj.value : 'General';
                payload.chapter = stChap ? stChap.value.trim() : '';
            }

            const res = await runSessionMutation('/session/start', payload, 'start');
            if (res && res.ok) {
                clearLocalDraft();
                renderAll();
            }
        });
    }

    // Active Session Controls
    const pauseBtn = document.getElementById('cnmFbPauseBtn');
    if (pauseBtn) {
        pauseBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/pause', {}, 'pause');
            if (res && res.ok) renderAll();
        });
    }
    const resumeBtn = document.getElementById('cnmFbResumeBtn');
    if (resumeBtn) {
        resumeBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/resume', {}, 'resume');
            if (res && res.ok) renderAll();
        });
    }
    const finishBtn = document.getElementById('cnmFbFinishBtn');
    if (finishBtn) {
        finishBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/finish', { reason: 'finished_early' }, 'finish');
            if (res && res.ok) renderAll();
        });
    }

    // Inline Active Objective Edit
    const editObjBtn = document.getElementById('cnmFbEditActiveObjBtn');
    const objEditWrap = document.getElementById('cnmFbActiveObjEditWrap');
    const objEditInput = document.getElementById('cnmFbActiveObjInput');
    if (editObjBtn && objEditWrap && objEditInput) {
        editObjBtn.addEventListener('click', function () {
            objEditInput.value = (state.vm.active_session && state.vm.active_session.objective) || '';
            objEditWrap.hidden = false;
            objEditInput.focus();
        });
    }
    const cancelObjBtn = document.getElementById('cnmFbCancelActiveObjBtn');
    if (cancelObjBtn && objEditWrap) {
        cancelObjBtn.addEventListener('click', function () { objEditWrap.hidden = true; });
    }
    const saveObjBtn = document.getElementById('cnmFbSaveActiveObjBtn');
    if (saveObjBtn && objEditWrap && objEditInput) {
        saveObjBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/objective', { objective: objEditInput.value.trim() }, 'obj');
            if (res && res.ok) {
                objEditWrap.hidden = true;
                renderAll();
            }
        });
    }

    // Distraction Modal (Never silently pauses timer)
    const openDistBtn = document.getElementById('cnmFbOpenDistractionBtn');
    if (openDistBtn) {
        openDistBtn.addEventListener('click', function () {
            const badge = document.getElementById('cnmFbDistractionTimerBadge');
            const isPaused = state.vm.active_session && state.vm.active_session.session_state === 'paused';
            if (badge) badge.textContent = isPaused ? '● Timer paused' : '● Timer running';
            openModal('cnmFbDistractionModal', openDistBtn);
        });
    }
    const closeDistBtn = document.getElementById('cnmFbCloseDistractionBtn');
    if (closeDistBtn) closeDistBtn.addEventListener('click', function () { closeModal('cnmFbDistractionModal'); });

    const distForm = document.getElementById('cnmFbDistractionForm');
    if (distForm) {
        distForm.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const checked = distForm.querySelector('input[name="distraction_category"]:checked');
            const noteEl = document.getElementById('cnmFbDistractionNote');
            const res = await runSessionMutation('/session/distraction', {
                category: checked ? checked.value : 'other',
                note: noteEl ? noteEl.value.trim() : '',
            }, 'dist');
            if (res && res.ok) {
                if (noteEl) noteEl.value = '';
                closeModal('cnmFbDistractionModal');
                renderAll();
            }
        });
    }
    const logAndPauseBtn = document.getElementById('cnmFbLogAndPauseBtn');
    if (logAndPauseBtn) {
        logAndPauseBtn.addEventListener('click', async function () {
            closeModal('cnmFbDistractionModal');
            const res = await runSessionMutation('/session/pause', {}, 'pause');
            if (res && res.ok) renderAll();
        });
    }

    // Two-Tab Controls
    const takeCtrlBtn = document.getElementById('cnmFbTakeControlBtn');
    if (takeCtrlBtn) {
        takeCtrlBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/claim-control', {}, 'claim');
            if (res && res.ok) renderAll();
        });
    }
    const refreshTabBtn = document.getElementById('cnmFbRefreshTabStateBtn');
    if (refreshTabBtn) {
        refreshTabBtn.addEventListener('click', function () { refreshStateFromServer(false); });
    }

    // Uncertain Interval Controls
    const exclUncBtn = document.getElementById('cnmFbExcludeUncertainBtn');
    if (exclUncBtn) {
        exclUncBtn.addEventListener('click', async function () {
            const res = await runSessionMutation('/session/resolve-uncertain', { decision: 'exclude', resume_after: false }, 'unc');
            if (res && res.ok) renderAll();
        });
    }
    const showUncManualBtn = document.getElementById('cnmFbShowUncertainManualBtn');
    const uncAdjBox = document.getElementById('cnmFbUncertainAdjustBox');
    if (showUncManualBtn && uncAdjBox) {
        showUncManualBtn.addEventListener('click', function () {
            uncAdjBox.hidden = false;
            const inp = document.getElementById('cnmFbUncertainManualMins');
            if (inp) {
                inp.dataset.touched = '1';
                inp.focus();
            }
        });
    }
    const confirmManualUncBtn = document.getElementById('cnmFbConfirmManualUncertainBtn');
    if (confirmManualUncBtn) {
        confirmManualUncBtn.addEventListener('click', async function () {
            const inp = document.getElementById('cnmFbUncertainManualMins');
            const mins = inp ? parseInt(inp.value, 10) : 0;
            const res = await runSessionMutation('/session/resolve-uncertain', {
                decision: 'confirm_adjusted',
                reported_minutes: Number.isNaN(mins) ? 0 : mins,
                resume_after: false,
            }, 'unc');
            if (res && res.ok) {
                if (uncAdjBox) uncAdjBox.hidden = true;
                renderAll();
            }
        });
    }

    // Finish, Extend & Save Session
    document.querySelectorAll('[data-fb-extend]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const mins = parseInt(btn.getAttribute('data-fb-extend'), 10) || 15;
            const res = await runSessionMutation('/session/extend', { extra_minutes: mins }, 'ext');
            if (res && res.ok) renderAll();
        });
    });

    const reflInput = document.getElementById('cnmFbReflectionInput');
    if (reflInput) {
        reflInput.addEventListener('input', function () {
            reflInput.dataset.userEdited = '1';
            if (state.pendingAction && state.pendingAction.endpoint === '/session/save') {
                if (state.pendingAction.payload) {
                    state.pendingAction.payload.reflection = reflInput.value.trim();
                }
                persistCurrentPendingDraft(reflInput.value);
            } else if (state.pendingFinalSaveSnapshot) {
                persistCurrentPendingDraft(reflInput.value);
            }
        });
    }

    const saveSessionBtn = document.getElementById('cnmFbSaveSessionBtn');
    if (saveSessionBtn) {
        saveSessionBtn.addEventListener('click', async function () {
            const refl = reflInput ? reflInput.value.trim() : '';
            const res = await runSessionMutation('/session/save', { reflection: refl }, 'save');
            if (res && res.ok && res.data && res.data.saved_session) {
                clearLocalDraft();
                state.pendingAction = null;
                state.pendingFinalSaveSnapshot = null;
                state.committedConflictSession = null;
                const modB = document.getElementById('cnmFbModifiedDraftBanner');
                if (modB) modB.hidden = true;
                if (reflInput) delete reflInput.dataset.userEdited;
                state.savedSessionReceipt = res.data.saved_session;
                renderAll();
            }
        });
    }

    // Lost Final-Save Modified Draft Reconciliation (409)
    const reconcileBtn = document.getElementById('cnmFbReconcileReflectionBtn');
    if (reconcileBtn) {
        reconcileBtn.addEventListener('click', async function () {
            const comm = state.committedConflictSession;
            if (!comm) return;
            const refl = reflInput ? reflInput.value.trim() : '';
            const res = await apiRequest('POST', '/session/reconcile-draft', {
                action_id: makeActionId('reconcile'),
                session_id: comm.session_id,
                session_uuid: comm.session_uuid,
                reflection: refl,
                tab_id: state.tabId,
            });
            if (res.ok && res.data && res.data.saved_session) {
                clearLocalDraft();
                state.pendingAction = null;
                state.pendingFinalSaveSnapshot = null;
                state.committedConflictSession = null;
                const modB = document.getElementById('cnmFbModifiedDraftBanner');
                if (modB) modB.hidden = true;
                if (reflInput) delete reflInput.dataset.userEdited;
                state.savedSessionReceipt = res.data.saved_session;
                renderAll();
            }
        });
    }
    const keepCommittedBtn = document.getElementById('cnmFbKeepCommittedReflectionBtn');
    if (keepCommittedBtn) {
        keepCommittedBtn.addEventListener('click', function () {
            clearLocalDraft();
            state.pendingAction = null;
            state.pendingFinalSaveSnapshot = null;
            const modB = document.getElementById('cnmFbModifiedDraftBanner');
            if (modB) modB.hidden = true;
            if (reflInput) delete reflInput.dataset.userEdited;
            state.savedSessionReceipt = state.committedConflictSession;
            state.committedConflictSession = null;
            renderAll();
        });
    }

    // Recovery Retry & Copy Summary
    async function retryPendingSync() {
        if (!state.pendingAction) {
            await refreshStateFromServer(false);
            return;
        }
        const pa = state.pendingAction;
        pa.payload = Object.assign({}, pa.payload || {}, { tab_id: state.tabId });
        if (pa.endpoint === '/session/save' && reflInput) {
            pa.payload.reflection = reflInput.value.trim();
        }
        const res = await apiRequest('POST', pa.endpoint, pa.payload, { retryRecord: pa });
        if (res.ok) {
            clearLocalDraft();
            state.pendingAction = null;
            state.pendingFinalSaveSnapshot = null;
            state.committedConflictSession = null;
            const modB = document.getElementById('cnmFbModifiedDraftBanner');
            if (modB) modB.hidden = true;
            if (reflInput) delete reflInput.dataset.userEdited;
            if (res.data && res.data.saved_session) {
                state.savedSessionReceipt = res.data.saved_session;
            }
            renderAll();
        }
    }
    const retrySyncBtn = document.getElementById('cnmFbRetrySyncBtn');
    if (retrySyncBtn) retrySyncBtn.addEventListener('click', retryPendingSync);
    const retryAfterLocalFailBtn = document.getElementById('cnmFbRetrySaveAfterLocalFailBtn');
    if (retryAfterLocalFailBtn) retryAfterLocalFailBtn.addEventListener('click', retryPendingSync);

    const copySumBtn = document.getElementById('cnmFbCopySummaryBtn');
    if (copySumBtn) {
        copySumBtn.addEventListener('click', async function () {
            const act = (state.vm && state.vm.active_session) || state.pendingFinalSaveSnapshot;
            const timing = computeLiveActiveTiming(act);
            const summaryText = [
                'REFOCUS Focus Block Summary',
                'Objective: ' + ((act && act.objective) || ''),
                'Recorded study time: ' + formatElapsedHuman(timing.confirmedSeconds),
                'Reflection: ' + (reflInput ? reflInput.value : ''),
            ].join('\n');
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(summaryText);
                }
                showToast('Session summary copied to clipboard.');
            } catch (e) {
                showToast(summaryText);
            }
        });
    }

    // Saved Session -> Record Mission Outcome (Daily Missions Established Contract & Recovery) & Start Another
    const objAckCheck = document.getElementById('cnmFbObjChangeAckCheck');
    if (objAckCheck) {
        objAckCheck.addEventListener('change', function () {
            const btn = document.getElementById('cnmFbOpenMissionOutcomeBtn');
            if (btn) btn.disabled = !objAckCheck.checked;
        });
    }

    const outcomeForm = document.getElementById('cnmFbMissionOutcomeForm');

    function setOutcomeFormError(msg) {
        const errEl = document.getElementById('cnmFbOutcomeFormError');
        if (!errEl) return;
        if (!msg) {
            errEl.hidden = true;
            errEl.textContent = '';
            return;
        }
        errEl.textContent = msg;
        errEl.hidden = false;
    }

    function getSelectedMissionOutcomeValue() {
        if (!outcomeForm) return 'completed';
        const checked = outcomeForm.querySelector('input[name="mission_outcome"]:checked');
        return checked ? checked.value : 'completed';
    }

    function syncMissionOutcomePanels() {
        const choice = getSelectedMissionOutcomeValue();
        const pComp = document.getElementById('cnmFbOutcomePanelCompleted');
        const pPart = document.getElementById('cnmFbOutcomePanelPartial');
        const pBlk = document.getElementById('cnmFbOutcomePanelBlocked');
        const pRes = document.getElementById('cnmFbOutcomePanelReschedule');
        if (pComp) pComp.hidden = choice !== 'completed';
        if (pPart) pPart.hidden = choice !== 'partial';
        if (pBlk) pBlk.hidden = choice !== 'blocked';
        if (pRes) pRes.hidden = (choice === 'completed');

        const modeSel = document.getElementById('cnmFbRemainingScheduleMode');
        const dateRow = document.getElementById('cnmFbRemainingDateRow');
        if (modeSel && dateRow) {
            dateRow.hidden = modeSel.value !== 'date';
        }
    }

    function populateOutcomeCapacityDates(receipt, preferredDate) {
        const sel = document.getElementById('cnmFbRemainingTargetDate');
        if (!sel) return;
        sel.innerHTML = '';
        const capDays = (receipt && Array.isArray(receipt.capacity_days) && receipt.capacity_days.length)
            ? receipt.capacity_days
            : (Array.isArray(state.vm && state.vm.capacity_days) ? state.vm.capacity_days : []);
        const todayStr = (receipt && receipt.study_date) || (state.vm && state.vm.today_date) || '';

        if (capDays.length) {
            capDays.forEach(function (d) {
                if (!d || !d.date) return;
                const opt = document.createElement('option');
                opt.value = d.date;
                const labelBase = d.day_label || d.label || d.date;
                const capText = d.capacity_label
                    ? (' · ' + d.capacity_label)
                    : (typeof d.remaining_minutes === 'number'
                        ? (' · ' + Math.max(0, d.remaining_minutes) + 'm free')
                        : '');
                opt.textContent = labelBase + ' (' + d.date + ')' + capText;
                sel.appendChild(opt);
            });
        } else if (todayStr) {
            const opt = document.createElement('option');
            opt.value = todayStr;
            opt.textContent = todayStr;
            sel.appendChild(opt);
        }

        if (preferredDate && /^\d{4}-\d{2}-\d{2}$/.test(preferredDate)) {
            let hasPref = Array.from(sel.options).some(function (o) { return o.value === preferredDate; });
            if (!hasPref) {
                const extraOpt = document.createElement('option');
                extraOpt.value = preferredDate;
                extraOpt.textContent = preferredDate;
                sel.appendChild(extraOpt);
                hasPref = true;
            }
            if (hasPref) {
                sel.value = preferredDate;
                return;
            }
        }
        const futureOpt = Array.from(sel.options).find(function (o) { return o.value > todayStr; });
        if (futureOpt) {
            sel.value = futureOpt.value;
        }
    }

    function normalizeAuthoritativeMission(m) {
        if (!m || !m.id) return null;
        const isUntimed = !!m.is_untimed || (m.has_duration === false);
        const rawMins = typeof m.duration_minutes === 'number'
            ? m.duration_minutes
            : (typeof m.duration === 'number' ? m.duration : Number(m.duration_minutes || m.duration || 0));
        const durMins = isUntimed ? 0 : Math.max(0, Number.isFinite(rawMins) ? rawMins : 0);
        const isTimed = typeof m.is_timed_duration === 'boolean'
            ? m.is_timed_duration
            : (!isUntimed && durMins > 0);
        return {
            id: String(m.id),
            title: String(m.title || 'Mission'),
            subject: String(m.subject || 'General'),
            chapter: String(m.chapter || m.topic || ''),
            objective: String(m.objective || m.completion_criterion || m.title || ''),
            completion_criterion: String(m.completion_criterion || ''),
            objective_version: Math.max(1, Number(m.objective_version || 1)),
            duration_minutes: durMins,
            is_timed_duration: isTimed,
            scheduled_date: m.scheduled_date ? String(m.scheduled_date) : null,
            completed: !!(m.completed || m.is_completed || String(m.status || '').toLowerCase() === 'completed'),
            next_step: String(m.next_step || ''),
            blocked_reason: String(m.blocked_reason || ''),
        };
    }

    function extractAuthoritativeFromMissionsView(missionsView, taskId) {
        if (!missionsView || typeof missionsView !== 'object') {
            return { hasView: false, revision: null, capacityDays: null, todayDate: null, mission: null };
        }
        const rev = Number.isInteger(missionsView.revision) ? missionsView.revision : null;
        const capDays = Array.isArray(missionsView.day_capacity_options)
            ? missionsView.day_capacity_options
            : (Array.isArray(missionsView.capacity_days) ? missionsView.capacity_days : null);
        const todayDate = (missionsView.clock && missionsView.clock.today_date)
            ? String(missionsView.clock.today_date)
            : null;

        let matched = null;
        if (taskId) {
            const candidates = [];
            if (missionsView.next_mission) candidates.push(missionsView.next_mission);
            ['remaining_missions', 'overdue_missions', 'unscheduled_missions', 'completed_missions'].forEach(function (k) {
                if (Array.isArray(missionsView[k])) {
                    missionsView[k].forEach(function (item) { candidates.push(item); });
                }
            });
            for (let i = 0; i < candidates.length; i++) {
                const c = candidates[i];
                if (c && String(c.id || '') === String(taskId)) {
                    matched = normalizeAuthoritativeMission(c);
                    break;
                }
            }
        }

        return {
            hasView: true,
            revision: rev,
            capacityDays: capDays,
            todayDate: todayDate,
            mission: matched,
        };
    }

    async function fetchAuthoritativeMissionState(taskId) {
        if (!taskId) {
            return { ok: false, status: 0, plannerRevision: null, mission: null, missionMissing: false, capacityDays: [], todayDate: '' };
        }
        const headers = {
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce,
        };

        try {
            const q = '?tab_id=' + encodeURIComponent(state.tabId) + '&focus_task_id=' + encodeURIComponent(taskId);
            const resp = await window.fetch(restBaseUrl + q, {
                method: 'GET',
                credentials: 'same-origin',
                headers: headers,
            });
            let data = null;
            try { data = await resp.json(); } catch (e) { data = null; }

            if (resp.ok && data && data.status === 'ok' && data.focus_view) {
                state.vm = data.focus_view;
                syncServerClockOffset(state.vm);
                const rev = Number.isInteger(data.focus_view.planner_revision) ? data.focus_view.planner_revision : null;
                const map = findAllMissionsMap();
                const sel = data.focus_view.ready && data.focus_view.ready.selected_mission;
                const rawM = map[taskId] || (sel && String(sel.id) === String(taskId) ? sel : null);
                const normM = rawM ? normalizeAuthoritativeMission(rawM) : null;
                if (rev !== null) {
                    return {
                        ok: true,
                        status: resp.status,
                        plannerRevision: rev,
                        mission: normM,
                        missionMissing: !normM,
                        capacityDays: Array.isArray(data.focus_view.capacity_days) ? data.focus_view.capacity_days : [],
                        todayDate: String(data.focus_view.today_date || ''),
                    };
                }
            }
        } catch (err) {
            // Fall through to Daily Missions endpoint check if Focus Blocks GET threw
        }

        if (dmRestBaseUrl) {
            try {
                const dmResp = await window.fetch(dmRestBaseUrl + '?highlight_task=' + encodeURIComponent(taskId), {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: headers,
                });
                let dmData = null;
                try { dmData = await dmResp.json(); } catch (e) { dmData = null; }
                if (dmResp.ok && dmData && dmData.status === 'ok' && dmData.missions_view) {
                    const ext = extractAuthoritativeFromMissionsView(dmData.missions_view, taskId);
                    if (ext.revision !== null && ext.mission) {
                        if (state.vm) {
                            state.vm.planner_revision = ext.revision;
                            if (ext.capacityDays) state.vm.capacity_days = ext.capacityDays;
                        }
                        return {
                            ok: true,
                            status: dmResp.status,
                            plannerRevision: ext.revision,
                            mission: ext.mission,
                            missionMissing: false,
                            capacityDays: ext.capacityDays || [],
                            todayDate: ext.todayDate || '',
                        };
                    }
                }
            } catch (err2) {
                // Handled below via ok: false
            }
        }

        return { ok: false, status: 0, plannerRevision: null, mission: null, missionMissing: false, capacityDays: [], todayDate: '' };
    }

    function buildReceiptFromOutcomeDraft(draft, authState) {
        const snap = (draft && draft.receiptSnapshot) || {};
        const mSnap = (draft && draft.missionSnapshot) || {};
        const liveM = (authState && authState.mission) || normalizeAuthoritativeMission(mSnap);
        const rev = (authState && authState.ok && Number.isInteger(authState.plannerRevision))
            ? authState.plannerRevision
            : (Number.isInteger(draft && draft.expectedRevision)
                ? draft.expectedRevision
                : Number(snap.planner_revision || (state.vm && state.vm.planner_revision) || 0));
        const capDays = (authState && Array.isArray(authState.capacityDays) && authState.capacityDays.length)
            ? authState.capacityDays
            : (Array.isArray(state.vm && state.vm.capacity_days) ? state.vm.capacity_days : []);
        const studyDate = snap.study_date
            || (draft && draft.fields && draft.fields.study_date)
            || (authState && authState.todayDate)
            || (state.vm && state.vm.today_date)
            || '';
        const confMins = Math.max(0, Number(snap.confirmed_duration_minutes || 0));
        const confSecs = Math.max(0, Number(snap.confirmed_duration_seconds || (confMins * 60)));

        return {
            session_id: Number(draft.sessionId || snap.session_id || 0),
            session_uuid: String(draft.sessionUuid || snap.session_uuid || ''),
            mission_id: String(draft.taskId),
            mission_objective_version: Number(snap.mission_objective_version || mSnap.objective_version || (liveM && liveM.objective_version) || 1),
            mission_alignment: (authState && authState.ok && authState.missionMissing)
                ? { state: 'missing', explanation: 'The linked mission is no longer in Daily Missions.' }
                : { state: 'matched', live_mission: liveM },
            planner_revision: rev,
            capacity_days: capDays,
            title: String((liveM && liveM.title) || snap.title || mSnap.title || 'Mission'),
            objective: String(snap.objective || (liveM && liveM.objective) || mSnap.objective || ''),
            subject: String((liveM && liveM.subject) || snap.subject || mSnap.subject || 'General'),
            chapter: String((liveM && liveM.chapter) || snap.chapter || ''),
            outcome_label: String(snap.outcome_label || 'Saved session'),
            confirmed_duration_seconds: confSecs,
            confirmed_duration_minutes: confMins,
            confirmed_formatted: String(snap.confirmed_formatted || (confMins + ' min')),
            qualifies_for_rewards: !!snap.qualifies_for_rewards,
            xp_earned: Number(snap.xp_earned || 0),
            study_date: studyDate,
        };
    }

    function updateOutcomeModalMissionContext(liveMission, fallbackReceipt) {
        const rec = fallbackReceipt || state.outcomeModal.receipt || state.savedSessionReceipt || {};
        const tEl = document.getElementById('cnmFbOutcomeMissionTitle');
        if (tEl) {
            tEl.textContent = 'Mission: ' + ((liveMission && liveMission.title) || rec.title || 'Mission')
                + ' — Objective: ' + ((liveMission && liveMission.objective) || rec.objective || '');
        }
        const critWrap = document.getElementById('cnmFbCriterionConfirmWrap');
        const critTxt = document.getElementById('cnmFbCriterionConfirmText');
        const hasCrit = !!(liveMission && liveMission.completion_criterion && String(liveMission.completion_criterion).trim() !== '');
        if (critWrap) critWrap.hidden = !hasCrit;
        if (critTxt) critTxt.textContent = hasCrit ? String(liveMission.completion_criterion) : '';
    }

    function persistActiveOutcomeRecoveryDraft(overrides) {
        const ov = overrides || {};
        const rec = ov.receipt || state.outcomeModal.receipt || state.savedSessionReceipt || {};
        const liveM = ov.mission || state.outcomeModal.mission || {};
        const taskId = String(ov.taskId || state.outcomeModal.taskId || rec.mission_id || '');
        const actionId = String(ov.actionId || state.outcomeModal.actionId || '');
        if (!taskId || !actionId) {
            return false;
        }
        const expRev = Number.isInteger(ov.expectedRevision)
            ? ov.expectedRevision
            : (Number.isInteger(state.outcomeModal.expectedRevision)
                ? state.outcomeModal.expectedRevision
                : Number(rec.planner_revision || (state.vm && state.vm.planner_revision) || 0));

        const ok = writeOutcomeRecoveryDraft({
            taskId: taskId,
            sessionUuid: String(ov.sessionUuid !== undefined ? ov.sessionUuid : (state.outcomeModal.sessionUuid || rec.session_uuid || '')),
            sessionId: Number(ov.sessionId !== undefined ? ov.sessionId : (state.outcomeModal.sessionId || rec.session_id || 0)),
            actionId: actionId,
            isReconcile: ov.isReconcile !== undefined ? !!ov.isReconcile : !!state.outcomeModal.isReconcile,
            expectedRevision: expRev,
            receiptSnapshot: {
                session_id: Number(rec.session_id || state.outcomeModal.sessionId || 0),
                session_uuid: String(rec.session_uuid || state.outcomeModal.sessionUuid || ''),
                mission_id: taskId,
                mission_objective_version: Number(rec.mission_objective_version || liveM.objective_version || 1),
                title: String(liveM.title || rec.title || 'Mission'),
                objective: String(rec.objective || liveM.objective || ''),
                subject: String(rec.subject || liveM.subject || 'General'),
                chapter: String(rec.chapter || liveM.chapter || ''),
                confirmed_duration_seconds: Number(rec.confirmed_duration_seconds || 0),
                confirmed_duration_minutes: Number(rec.confirmed_duration_minutes || 0),
                confirmed_formatted: String(rec.confirmed_formatted || ''),
                outcome_label: String(rec.outcome_label || 'Saved session'),
                qualifies_for_rewards: !!rec.qualifies_for_rewards,
                xp_earned: Number(rec.xp_earned || 0),
                study_date: String(rec.study_date || ''),
                planner_revision: expRev,
            },
            missionSnapshot: {
                id: taskId,
                title: String(liveM.title || rec.title || 'Mission'),
                subject: String(liveM.subject || rec.subject || 'General'),
                chapter: String(liveM.chapter || rec.chapter || ''),
                objective: String(liveM.objective || rec.objective || ''),
                objective_version: Math.max(1, Number(liveM.objective_version || rec.mission_objective_version || 1)),
                completion_criterion: String(liveM.completion_criterion || ''),
                duration_minutes: Math.max(0, Number(liveM.duration_minutes || 0)),
                is_timed_duration: !!liveM.is_timed_duration,
                scheduled_date: liveM.scheduled_date ? String(liveM.scheduled_date) : null,
            },
            fields: ov.fields || captureOutcomeModalFields(),
        });
        syncOutcomeRecoveryBanner();
        return ok;
    }

    function captureOutcomeModalFields() {
        const confirmCrit = document.getElementById('cnmFbConfirmCriterionInput');
        const partComp = document.getElementById('cnmFbPartialCompletedMins');
        const partRem = document.getElementById('cnmFbPartialRemainingMins');
        const partUntimed = document.getElementById('cnmFbPartialRemainingUntimed');
        const partNext = document.getElementById('cnmFbPartialNextStep');
        const blkReason = document.getElementById('cnmFbBlockedReason');
        const blkNext = document.getElementById('cnmFbBlockedNextAction');
        const schedMode = document.getElementById('cnmFbRemainingScheduleMode');
        const targetDate = document.getElementById('cnmFbRemainingTargetDate');
        const customDate = document.getElementById('cnmFbRemainingCustomDate');
        const studyDate = document.getElementById('cnmFbOutcomeStudyDate');
        const noteEl = document.getElementById('cnmFbOutcomeNote');

        return {
            outcome: getSelectedMissionOutcomeValue(),
            confirmed_condition: confirmCrit ? !!confirmCrit.checked : true,
            completed_effort_minutes: partComp ? partComp.value : '',
            remaining_duration_minutes: partRem ? partRem.value : '',
            leave_remaining_untimed: partUntimed ? !!partUntimed.checked : false,
            partial_next_step: partNext ? partNext.value : '',
            blocked_reason: blkReason ? blkReason.value : '',
            blocked_next_action: blkNext ? blkNext.value : '',
            remaining_schedule_mode: schedMode ? schedMode.value : 'keep',
            remaining_target_date: targetDate ? targetDate.value : '',
            remaining_custom_date: customDate ? customDate.value : '',
            study_date: studyDate ? studyDate.value : '',
            note: noteEl ? noteEl.value : '',
        };
    }

    function applyOutcomeModalFields(fields) {
        if (!fields || !outcomeForm) return;
        const radio = outcomeForm.querySelector('input[name="mission_outcome"][value="' + (fields.outcome || 'completed') + '"]');
        if (radio) radio.checked = true;

        const confirmCrit = document.getElementById('cnmFbConfirmCriterionInput');
        if (confirmCrit && typeof fields.confirmed_condition === 'boolean') confirmCrit.checked = fields.confirmed_condition;

        const partComp = document.getElementById('cnmFbPartialCompletedMins');
        if (partComp && fields.completed_effort_minutes !== undefined) partComp.value = fields.completed_effort_minutes;

        const partUntimed = document.getElementById('cnmFbPartialRemainingUntimed');
        const partRem = document.getElementById('cnmFbPartialRemainingMins');
        if (partUntimed) partUntimed.checked = !!fields.leave_remaining_untimed;
        if (partRem) {
            partRem.disabled = !!(partUntimed && partUntimed.checked);
            partRem.value = (partUntimed && partUntimed.checked) ? '' : (fields.remaining_duration_minutes || '');
        }

        const partNext = document.getElementById('cnmFbPartialNextStep');
        if (partNext && fields.partial_next_step !== undefined) partNext.value = fields.partial_next_step;

        const blkReason = document.getElementById('cnmFbBlockedReason');
        if (blkReason && fields.blocked_reason !== undefined) blkReason.value = fields.blocked_reason;

        const blkNext = document.getElementById('cnmFbBlockedNextAction');
        if (blkNext && fields.blocked_next_action !== undefined) blkNext.value = fields.blocked_next_action;

        const schedMode = document.getElementById('cnmFbRemainingScheduleMode');
        if (schedMode && fields.remaining_schedule_mode) schedMode.value = fields.remaining_schedule_mode;

        const targetDate = document.getElementById('cnmFbRemainingTargetDate');
        if (targetDate && fields.remaining_target_date) targetDate.value = fields.remaining_target_date;

        const customDate = document.getElementById('cnmFbRemainingCustomDate');
        if (customDate && fields.remaining_custom_date !== undefined) customDate.value = fields.remaining_custom_date;

        const studyDate = document.getElementById('cnmFbOutcomeStudyDate');
        if (studyDate && fields.study_date) studyDate.value = fields.study_date;

        const noteEl = document.getElementById('cnmFbOutcomeNote');
        if (noteEl && fields.note !== undefined) noteEl.value = fields.note;

        syncMissionOutcomePanels();
    }

    function openMissionOutcomeModalForReceipt(receipt, triggerEl, options) {
        if (!receipt || !receipt.mission_id || !outcomeForm) return;
        const opts = options || {};
        const align = receipt.mission_alignment || {};
        const missionsMap = findAllMissionsMap();
        const authState = opts.authState || null;
        const rawLive = (authState && authState.mission)
            || align.live_mission
            || missionsMap[receipt.mission_id]
            || {
                id: receipt.mission_id,
                title: receipt.title || 'Mission',
                subject: receipt.subject || 'General',
                objective: receipt.objective || '',
                completion_criterion: '',
                duration_minutes: 0,
                is_timed_duration: false,
                scheduled_date: null,
            };
        const liveMission = normalizeAuthoritativeMission(rawLive) || rawLive;
        const missionMissing = !!(authState && authState.ok && authState.missionMissing) || align.state === 'missing';
        const verifiedRev = (authState && authState.ok && Number.isInteger(authState.plannerRevision))
            ? authState.plannerRevision
            : (Number.isInteger(receipt.planner_revision) ? receipt.planner_revision : null);

        state.outcomeModal.taskId = String(receipt.mission_id);
        state.outcomeModal.sessionUuid = String(receipt.session_uuid || '');
        state.outcomeModal.sessionId = Number(receipt.session_id || 0);
        state.outcomeModal.mission = liveMission;
        state.outcomeModal.receipt = receipt;
        state.outcomeModal.isReconcile = false;
        state.outcomeModal.isRecoveredDraft = false;
        state.outcomeModal.authoritativeFetched = !!(authState && authState.ok);
        state.outcomeModal.missionMissing = missionMissing;
        state.outcomeModal.expectedRevision = verifiedRev;

        updateOutcomeModalMissionContext(liveMission, receipt);
        const critChk = document.getElementById('cnmFbConfirmCriterionInput');
        if (critChk) critChk.checked = true;

        const defaultRadio = outcomeForm.querySelector('input[name="mission_outcome"][value="completed"]');
        if (defaultRadio) defaultRadio.checked = true;

        const recMins = Math.max(0, Number(receipt.confirmed_duration_minutes || 0));
        const plannedTaskMins = Math.max(0, Number(liveMission.duration_minutes || 0));
        const isTaskTimed = !!(liveMission.is_timed_duration && plannedTaskMins > 0);

        const partComp = document.getElementById('cnmFbPartialCompletedMins');
        const partRem = document.getElementById('cnmFbPartialRemainingMins');
        const partUntimed = document.getElementById('cnmFbPartialRemainingUntimed');
        const partNext = document.getElementById('cnmFbPartialNextStep');

        if (partComp) partComp.value = recMins > 0 ? String(recMins) : '';
        if (isTaskTimed) {
            if (partUntimed) partUntimed.checked = false;
            if (partRem) {
                partRem.disabled = false;
                const estRem = plannedTaskMins - recMins;
                partRem.value = (estRem >= 5 && estRem <= 480) ? String(estRem) : '';
            }
        } else {
            if (partUntimed) partUntimed.checked = true;
            if (partRem) {
                partRem.value = '';
                partRem.disabled = true;
            }
        }
        if (partNext) partNext.value = liveMission.next_step || '';

        const blkReason = document.getElementById('cnmFbBlockedReason');
        const blkNext = document.getElementById('cnmFbBlockedNextAction');
        if (blkReason) blkReason.value = liveMission.blocked_reason || '';
        if (blkNext) blkNext.value = liveMission.next_step || '';

        const schedMode = document.getElementById('cnmFbRemainingScheduleMode');
        if (schedMode) schedMode.value = 'keep';

        const candidateRecovered = opts.recoveredDraft || readOutcomeRecoveryDraft();
        const hasRecoveredForTask = hasValidOutcomeRecoveryDraft(candidateRecovered)
            && String(candidateRecovered.taskId) === String(receipt.mission_id);
        const preferredCapDate = (hasRecoveredForTask && candidateRecovered.fields && candidateRecovered.fields.remaining_target_date)
            ? candidateRecovered.fields.remaining_target_date
            : (liveMission.scheduled_date || '');
        populateOutcomeCapacityDates(receipt, preferredCapDate);

        const customDate = document.getElementById('cnmFbRemainingCustomDate');
        if (customDate) customDate.value = '';

        const todayDate = (authState && authState.todayDate)
            || receipt.study_date
            || (state.vm && state.vm.today_date)
            || '';
        const studyDate = document.getElementById('cnmFbOutcomeStudyDate');
        if (studyDate) {
            studyDate.value = receipt.study_date || todayDate;
            if (todayDate) studyDate.max = todayDate;
        }
        const noteEl = document.getElementById('cnmFbOutcomeNote');
        if (noteEl) noteEl.value = '';

        const submitBtn = document.getElementById('cnmFbSubmitMissionOutcomeBtn');
        if (submitBtn) {
            submitBtn.textContent = 'Save mission outcome';
            submitBtn.disabled = missionMissing;
        }
        setOutcomeFormError('');

        if (hasRecoveredForTask) {
            state.outcomeModal.actionId = candidateRecovered.actionId;
            state.outcomeModal.sessionUuid = String(candidateRecovered.sessionUuid || receipt.session_uuid || '');
            state.outcomeModal.sessionId = Number(candidateRecovered.sessionId || receipt.session_id || 0);
            state.outcomeModal.isReconcile = !!candidateRecovered.isReconcile;
            state.outcomeModal.isRecoveredDraft = true;
            applyOutcomeModalFields(candidateRecovered.fields);
            if (submitBtn && state.outcomeModal.isReconcile) {
                submitBtn.textContent = 'Apply edited draft';
            }

            if (missionMissing) {
                setOutcomeFormError('This mission is no longer in Daily Missions. Your Focus Block study time remains saved; discard this draft to close.');
            } else if (authState && !authState.ok) {
                setOutcomeFormError('Restored your outcome draft from this device, but current mission state could not be fetched yet. Click Save mission outcome when connected to refresh and submit.');
            } else {
                const snapObjVer = Number((candidateRecovered.missionSnapshot && candidateRecovered.missionSnapshot.objective_version) || 0);
                if (snapObjVer > 0 && Number(liveMission.objective_version || 1) > snapObjVer) {
                    setOutcomeFormError('Restored your outcome draft and loaded the updated mission objective ("' + liveMission.objective + '"). Review your choices before submitting.');
                } else {
                    setOutcomeFormError('Restored unsaved mission outcome draft from this device against current mission state. Review and submit to sync.');
                }
            }
        } else {
            state.outcomeModal.actionId = makeActionId('fb_dm_out');
            syncMissionOutcomePanels();
            if (missionMissing) {
                setOutcomeFormError('This mission is no longer in Daily Missions. Your Focus Block study time remains saved.');
            }
        }

        openModal('cnmFbMissionOutcomeModal', triggerEl);
    }

    const openOutcomeBtn = document.getElementById('cnmFbOpenMissionOutcomeBtn');
    if (openOutcomeBtn) {
        openOutcomeBtn.addEventListener('click', async function () {
            if (state.inFlight) return;
            const receipt = state.savedSessionReceipt;
            if (!receipt || !receipt.mission_id) return;
            const align = receipt.mission_alignment || {};
            if (align.state === 'objective_changed' && !(objAckCheck && objAckCheck.checked)) {
                showToast('Review and confirm the updated mission objective first.');
                return;
            }
            openOutcomeBtn.disabled = true;
            let authState = null;
            try {
                authState = await fetchAuthoritativeMissionState(receipt.mission_id);
                if (authState && authState.ok) {
                    receipt.planner_revision = authState.plannerRevision;
                    if (Array.isArray(authState.capacityDays) && authState.capacityDays.length) {
                        receipt.capacity_days = authState.capacityDays;
                    }
                    if (authState.mission && receipt.mission_alignment) {
                        receipt.mission_alignment.live_mission = authState.mission;
                    }
                }
            } finally {
                openOutcomeBtn.disabled = false;
            }
            openMissionOutcomeModalForReceipt(receipt, openOutcomeBtn, { authState: authState });
        });
    }

    const resumeOutcomeDraftBtn = document.getElementById('cnmFbResumeOutcomeDraftBtn');
    if (resumeOutcomeDraftBtn) {
        resumeOutcomeDraftBtn.addEventListener('click', async function () {
            if (state.inFlight) return;
            const draft = readOutcomeRecoveryDraft();
            if (!hasValidOutcomeRecoveryDraft(draft)) {
                clearOutcomeRecoveryDraft();
                renderAll();
                return;
            }
            const origLabel = resumeOutcomeDraftBtn.textContent;
            resumeOutcomeDraftBtn.disabled = true;
            resumeOutcomeDraftBtn.textContent = 'Loading mission…';
            let authState = null;
            try {
                authState = await fetchAuthoritativeMissionState(draft.taskId);
            } finally {
                resumeOutcomeDraftBtn.disabled = false;
                resumeOutcomeDraftBtn.textContent = origLabel;
            }
            const restoredReceipt = buildReceiptFromOutcomeDraft(draft, authState);
            if (!(state.vm && state.vm.active_session) && !state.pendingFinalSaveSnapshot && !state.committedConflictSession) {
                state.savedSessionReceipt = restoredReceipt;
            }
            renderAll();
            openMissionOutcomeModalForReceipt(restoredReceipt, resumeOutcomeDraftBtn, {
                recoveredDraft: draft,
                authState: authState,
            });
        });
    }

    const discardOutcomeDraftBtn = document.getElementById('cnmFbDiscardOutcomeDraftBtn');
    if (discardOutcomeDraftBtn) {
        discardOutcomeDraftBtn.addEventListener('click', function () {
            clearOutcomeRecoveryDraft();
            state.outcomeModal.isRecoveredDraft = false;
            const outModal = document.getElementById('cnmFbMissionOutcomeModal');
            if (outModal && !outModal.hidden) {
                closeModal('cnmFbMissionOutcomeModal');
            }
            renderAll();
            showToast('Discarded local mission outcome draft.');
        });
    }

    ['cnmFbCloseMissionOutcomeBtn', 'cnmFbCancelMissionOutcomeBtn'].forEach(function (id) {
        const b = document.getElementById(id);
        if (b) b.addEventListener('click', function () { closeModal('cnmFbMissionOutcomeModal'); });
    });

    function syncOutcomeDraftFieldsIfPersisted() {
        const existing = readOutcomeRecoveryDraft();
        if (hasValidOutcomeRecoveryDraft(existing) && String(existing.taskId) === String(state.outcomeModal.taskId)) {
            persistActiveOutcomeRecoveryDraft();
        }
    }

    if (outcomeForm) {
        outcomeForm.querySelectorAll('input[name="mission_outcome"]').forEach(function (r) {
            r.addEventListener('change', function () {
                setOutcomeFormError('');
                syncMissionOutcomePanels();
                syncOutcomeDraftFieldsIfPersisted();
            });
        });

        const partUntimedEl = document.getElementById('cnmFbPartialRemainingUntimed');
        const partRemEl = document.getElementById('cnmFbPartialRemainingMins');
        if (partUntimedEl && partRemEl) {
            partUntimedEl.addEventListener('change', function () {
                partRemEl.disabled = partUntimedEl.checked;
                if (partUntimedEl.checked) {
                    partRemEl.value = '';
                }
                syncOutcomeDraftFieldsIfPersisted();
            });
        }

        const schedModeEl = document.getElementById('cnmFbRemainingScheduleMode');
        if (schedModeEl) {
            schedModeEl.addEventListener('change', function () {
                syncMissionOutcomePanels();
                syncOutcomeDraftFieldsIfPersisted();
            });
        }

        outcomeForm.addEventListener('input', syncOutcomeDraftFieldsIfPersisted);
        outcomeForm.addEventListener('change', syncOutcomeDraftFieldsIfPersisted);

        outcomeForm.querySelectorAll('[data-fb-fill-blocked-next]').forEach(function (chip) {
            chip.addEventListener('click', function () {
                const inp = document.getElementById('cnmFbBlockedNextAction');
                if (inp) {
                    inp.value = chip.getAttribute('data-fb-fill-blocked-next') || '';
                    inp.focus();
                    syncOutcomeDraftFieldsIfPersisted();
                }
            });
        });

        outcomeForm.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            if (state.inFlight) return;
            const receipt = state.outcomeModal.receipt || state.savedSessionReceipt;
            if (!receipt || !receipt.mission_id || !dmRestBaseUrl) return;

            const submitBtn = document.getElementById('cnmFbSubmitMissionOutcomeBtn');
            if (state.outcomeModal.missionMissing) {
                setOutcomeFormError('This mission is no longer in Daily Missions. Your Focus Block study time remains saved; discard this draft to close.');
                return;
            }

            setOutcomeFormError('');

            // Ensure authoritative mission & planner revision state was fetched before submission
            if (!state.outcomeModal.authoritativeFetched) {
                state.inFlight = true;
                if (submitBtn) submitBtn.disabled = true;
                let preAuth = null;
                try {
                    preAuth = await fetchAuthoritativeMissionState(receipt.mission_id);
                } finally {
                    state.inFlight = false;
                    if (submitBtn) submitBtn.disabled = false;
                }

                if (!preAuth || !preAuth.ok) {
                    const savedPre = persistActiveOutcomeRecoveryDraft({ receipt: receipt });
                    setOutcomeFormError(savedPre
                        ? 'Unable to fetch current mission state before submitting. Your outcome draft remains saved on this device — retry when reconnected.'
                        : 'Unable to fetch current mission state before submitting. Keep this dialog open and retry when reconnected.');
                    return;
                }

                if (preAuth.missionMissing) {
                    state.outcomeModal.missionMissing = true;
                    state.outcomeModal.authoritativeFetched = true;
                    if (submitBtn) submitBtn.disabled = true;
                    setOutcomeFormError('This mission was removed from Daily Missions before your outcome draft could sync. Your Focus Block study time remains saved; discard this draft to close.');
                    return;
                }

                state.outcomeModal.mission = preAuth.mission;
                state.outcomeModal.expectedRevision = preAuth.plannerRevision;
                state.outcomeModal.authoritativeFetched = true;
                receipt.planner_revision = preAuth.plannerRevision;
                if (Array.isArray(preAuth.capacityDays) && preAuth.capacityDays.length) {
                    receipt.capacity_days = preAuth.capacityDays;
                }
                updateOutcomeModalMissionContext(preAuth.mission, receipt);
            }

            const liveMission = state.outcomeModal.mission || {};
            const outcomeVal = getSelectedMissionOutcomeValue();
            const todayDate = receipt.study_date || (state.vm && state.vm.today_date) || '';
            const studyDateEl = document.getElementById('cnmFbOutcomeStudyDate');
            const studyDateVal = (studyDateEl && studyDateEl.value ? studyDateEl.value.trim() : '') || todayDate;
            if (!/^\d{4}-\d{2}-\d{2}$/.test(studyDateVal) || (todayDate && studyDateVal > todayDate)) {
                setOutcomeFormError('Select a valid study / completion date (today or earlier).');
                return;
            }

            if (!state.outcomeModal.actionId) {
                state.outcomeModal.actionId = makeActionId('fb_dm_out');
            }

            const expectedRevision = Number.isInteger(state.outcomeModal.expectedRevision)
                ? state.outcomeModal.expectedRevision
                : Number(receipt.planner_revision || (state.vm && state.vm.planner_revision) || 0);

            // manual_reported_minutes = 0 ensures timer-recorded Focus Block minutes are NEVER double-counted!
            const dmPayload = {
                action_id: state.outcomeModal.actionId,
                task_id: receipt.mission_id,
                date: liveMission.scheduled_date || '',
                outcome: outcomeVal,
                study_date: studyDateVal,
                manual_reported_minutes: 0,
                note: (document.getElementById('cnmFbOutcomeNote') ? document.getElementById('cnmFbOutcomeNote').value.trim() : ''),
                expected_revision: expectedRevision,
            };

            if (outcomeVal === 'completed') {
                const hasCrit = !!(liveMission.completion_criterion && String(liveMission.completion_criterion).trim() !== '');
                const critChk = document.getElementById('cnmFbConfirmCriterionInput');
                if (hasCrit && critChk && !critChk.checked) {
                    setOutcomeFormError('Confirm the completion criterion, or choose Partially completed if work remains.');
                    return;
                }
                dmPayload.confirmed_condition = true;
            } else {
                const modeSel = document.getElementById('cnmFbRemainingScheduleMode');
                const schedMode = modeSel ? modeSel.value : 'keep';
                dmPayload.remaining_schedule_mode = schedMode;
                if (schedMode === 'date') {
                    const customDateEl = document.getElementById('cnmFbRemainingCustomDate');
                    const targetDateEl = document.getElementById('cnmFbRemainingTargetDate');
                    const pickedDate = (customDateEl && customDateEl.value ? customDateEl.value.trim() : '')
                        || (targetDateEl && targetDateEl.value ? targetDateEl.value.trim() : '');
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(pickedDate)) {
                        setOutcomeFormError('Choose a target calendar date for the remaining work.');
                        return;
                    }
                    dmPayload.remaining_target_date = pickedDate;
                }

                if (outcomeVal === 'partial') {
                    const compRaw = document.getElementById('cnmFbPartialCompletedMins')
                        ? document.getElementById('cnmFbPartialCompletedMins').value.trim()
                        : '';
                    if (compRaw !== '') {
                        const compNum = Number(compRaw);
                        if (!Number.isInteger(compNum) || compNum < 0 || compNum > 480) {
                            setOutcomeFormError('Completed effort must be a whole number between 0 and 480 minutes.');
                            return;
                        }
                        dmPayload.completed_effort_minutes = compNum;
                    }

                    const leaveUntimed = !!(partUntimedEl && partUntimedEl.checked);
                    dmPayload.leave_remaining_untimed = leaveUntimed;
                    if (!leaveUntimed) {
                        const remRaw = partRemEl ? partRemEl.value.trim() : '';
                        if (remRaw === '') {
                            setOutcomeFormError('Enter remaining effort (5–480 min) or check "Leave remaining work untimed".');
                            return;
                        }
                        const remNum = Number(remRaw);
                        if (!Number.isInteger(remNum) || remNum < 5 || remNum > 480) {
                            setOutcomeFormError('Remaining effort must be between 5 and 480 minutes, or check "Leave remaining work untimed".');
                            return;
                        }
                        dmPayload.remaining_duration_minutes = remNum;
                    }

                    const nextRaw = document.getElementById('cnmFbPartialNextStep')
                        ? document.getElementById('cnmFbPartialNextStep').value.trim()
                        : '';
                    if (nextRaw !== '') {
                        dmPayload.next_step = nextRaw;
                    }
                } else if (outcomeVal === 'blocked') {
                    const blkNextRaw = document.getElementById('cnmFbBlockedNextAction')
                        ? document.getElementById('cnmFbBlockedNextAction').value.trim()
                        : '';
                    if (!blkNextRaw) {
                        setOutcomeFormError('Enter a useful next action so you have a clear starting point next time.');
                        return;
                    }
                    dmPayload.next_step = blkNextRaw;
                    const blkReasonRaw = document.getElementById('cnmFbBlockedReason')
                        ? document.getElementById('cnmFbBlockedReason').value.trim()
                        : '';
                    if (blkReasonRaw !== '') {
                        dmPayload.blocked_reason = blkReasonRaw;
                    }
                }
            }

            const savedLocally = persistActiveOutcomeRecoveryDraft({
                receipt: receipt,
                mission: liveMission,
                expectedRevision: expectedRevision,
            });

            state.inFlight = true;
            if (submitBtn) submitBtn.disabled = true;

            try {
                let resp;
                try {
                    resp = await window.fetch(dmRestBaseUrl + '/task/outcome', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': restNonce,
                        },
                        body: JSON.stringify(dmPayload),
                    });
                } catch (netErr) {
                    setOutcomeFormError(savedLocally
                        ? 'Connection interrupted · Outcome draft saved on this device. Retry when ready.'
                        : 'Connection interrupted and local device storage was unavailable. Keep this dialog open and retry.');
                    return;
                }

                let resData = null;
                try {
                    resData = await resp.json();
                } catch (e) {
                    resData = null;
                }

                if (resp.ok && resData && resData.status === 'ok') {
                    const okExt = extractAuthoritativeFromMissionsView(resData.missions_view, receipt.mission_id);
                    const okRev = (okExt.hasView && Number.isInteger(okExt.revision))
                        ? okExt.revision
                        : (Number.isInteger(resData.revision) ? resData.revision : null);
                    if (okRev !== null) {
                        state.outcomeModal.expectedRevision = okRev;
                        receipt.planner_revision = okRev;
                        if (state.vm) state.vm.planner_revision = okRev;
                    }
                    if (okExt.capacityDays && okExt.capacityDays.length) {
                        receipt.capacity_days = okExt.capacityDays;
                        if (state.vm) state.vm.capacity_days = okExt.capacityDays;
                    }
                    clearOutcomeRecoveryDraft();
                    state.outcomeModal.isRecoveredDraft = false;
                    closeModal('cnmFbMissionOutcomeModal');
                    if (openOutcomeBtn && state.savedSessionReceipt && String(state.savedSessionReceipt.mission_id) === String(receipt.mission_id)) {
                        openOutcomeBtn.hidden = true;
                    }
                    renderAll();
                    showToast('Mission outcome recorded in Daily Missions.');
                    return;
                }

                if (resp.status === 409 && resData) {
                    const cExt = extractAuthoritativeFromMissionsView(resData.missions_view, receipt.mission_id);
                    let refreshedRev = (cExt.hasView && Number.isInteger(cExt.revision))
                        ? cExt.revision
                        : (Number.isInteger(resData.current_revision)
                            ? resData.current_revision
                            : (Number.isInteger(resData.revision) ? resData.revision : null));
                    let refreshedMission = (cExt && cExt.mission)
                        ? cExt.mission
                        : (resData.committed_task ? normalizeAuthoritativeMission(resData.committed_task) : null);
                    let conflictMissionMissing = false;

                    if (!refreshedMission || refreshedRev === null) {
                        const fallbackAuth = await fetchAuthoritativeMissionState(receipt.mission_id);
                        if (fallbackAuth.ok) {
                            refreshedRev = fallbackAuth.plannerRevision;
                            refreshedMission = fallbackAuth.mission;
                            conflictMissionMissing = !!fallbackAuth.missionMissing;
                            if (Array.isArray(fallbackAuth.capacityDays) && fallbackAuth.capacityDays.length) {
                                receipt.capacity_days = fallbackAuth.capacityDays;
                            }
                        }
                    }

                    if (cExt && Array.isArray(cExt.capacityDays) && cExt.capacityDays.length) {
                        receipt.capacity_days = cExt.capacityDays;
                        if (state.vm) state.vm.capacity_days = cExt.capacityDays;
                    }

                    const curFields = captureOutcomeModalFields();
                    populateOutcomeCapacityDates(receipt, curFields.remaining_target_date || (refreshedMission && refreshedMission.scheduled_date) || '');
                    if (curFields.remaining_target_date) {
                        const tSel = document.getElementById('cnmFbRemainingTargetDate');
                        if (tSel) tSel.value = curFields.remaining_target_date;
                    }

                    if (refreshedMission) {
                        state.outcomeModal.mission = refreshedMission;
                        updateOutcomeModalMissionContext(refreshedMission, receipt);
                    }

                    const revisionRefreshed = Number.isInteger(refreshedRev) && refreshedRev >= 0;
                    if (revisionRefreshed) {
                        state.outcomeModal.expectedRevision = refreshedRev;
                        receipt.planner_revision = refreshedRev;
                        if (state.vm) state.vm.planner_revision = refreshedRev;
                        state.outcomeModal.authoritativeFetched = !!(refreshedMission || conflictMissionMissing);
                    } else {
                        state.outcomeModal.authoritativeFetched = false;
                    }

                    if (resData.error_code === 'action_already_committed_modified_draft') {
                        state.outcomeModal.actionId = makeActionId('fb_dm_out_rec');
                        state.outcomeModal.isReconcile = true;
                        persistActiveOutcomeRecoveryDraft({
                            receipt: receipt,
                            mission: state.outcomeModal.mission,
                            isReconcile: true,
                            expectedRevision: revisionRefreshed ? refreshedRev : expectedRevision,
                        });
                        if (submitBtn) submitBtn.textContent = 'Apply edited draft';
                        const baseRecMsg = resData.error || 'Your earlier outcome already saved before the connection dropped. Review your edits and click "Apply edited draft" to save your changes.';
                        setOutcomeFormError(revisionRefreshed
                            ? baseRecMsg
                            : (baseRecMsg + ' Latest plan revision will be verified when you submit.'));
                        return;
                    }

                    if (conflictMissionMissing) {
                        state.outcomeModal.missionMissing = true;
                        setOutcomeFormError('This mission was removed in another tab. Your Focus Block study time remains saved; discard this draft to close.');
                        return;
                    }

                    persistActiveOutcomeRecoveryDraft({
                        receipt: receipt,
                        mission: state.outcomeModal.mission,
                        expectedRevision: revisionRefreshed ? refreshedRev : expectedRevision,
                    });

                    if (revisionRefreshed) {
                        setOutcomeFormError('Your plan was updated in another tab. Refreshed latest revision — review your choices and click Save mission outcome again.');
                    } else {
                        setOutcomeFormError('Your plan changed in another tab, and the latest revision could not be loaded yet. Your outcome draft is saved on this device — retry when ready.');
                    }
                    return;
                }

                if (resp.status === 404) {
                    state.outcomeModal.missionMissing = true;
                    setOutcomeFormError((resData && resData.error)
                        ? resData.error
                        : 'This mission is no longer in Daily Missions. Your Focus Block study time remains saved.');
                    return;
                }

                if (resp.status === 401) {
                    setOutcomeFormError(savedLocally
                        ? 'Your sign-in expired · Outcome draft saved on this device. Sign in again to sync.'
                        : 'Your sign-in expired and local device storage was unavailable.');
                    return;
                }

                if (resp.status >= 500) {
                    setOutcomeFormError(savedLocally
                        ? ((resData && resData.error ? resData.error : 'Server temporarily unavailable.') + ' Saved on this device · Retry to sync using the same action identity.')
                        : 'Server temporarily unavailable and local storage failed. Keep this dialog open and retry.');
                    return;
                }

                setOutcomeFormError((resData && resData.error) ? resData.error : 'Unable to save mission outcome.');
            } finally {
                state.inFlight = false;
                if (submitBtn) submitBtn.disabled = !!state.outcomeModal.missionMissing;
            }
        });
    }

    const startAnotherBtn = document.getElementById('cnmFbStartAnotherBtn');
    if (startAnotherBtn) {
        startAnotherBtn.addEventListener('click', async function () {
            state.savedSessionReceipt = null;
            await refreshStateFromServer(true);
            renderAll();
        });
    }

    // Escape key closes open modals
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            ['cnmFbPickerModal', 'cnmFbDistractionModal', 'cnmFbMissionOutcomeModal'].forEach(function (mid) {
                const m = document.getElementById(mid);
                if (m && !m.hidden) closeModal(mid);
            });
        }
    });

    // 1-second timestamp-derived UI clock & device-sleep / wall-clock jump detector
    window.setInterval(function () {
        const nowWall = Date.now();
        const deltaWall = nowWall - state.lastWallCheckMs;
        state.lastWallCheckMs = nowWall;

        const act = state.vm && state.vm.active_session;
        if (!act) return;

        // Detect device sleep or sudden wall-clock jump (>= 120s gap on a 1s interval)
        if (canEdit && act.session_state === 'active' && act.is_controlling_tab !== false && (deltaWall >= 120000 || deltaWall < -60000)) {
            const gapSecs = deltaWall < 0 ? 120 : Math.floor(deltaWall / 1000);
            const gapReason = deltaWall < 0 ? 'clock_change' : 'device_sleep';
            apiRequest('POST', '/session/heartbeat', {
                tab_id: state.tabId,
                session_uuid: act.session_uuid,
                expected_revision: act.revision,
                uncertain_gap_seconds: gapSecs,
                uncertain_gap_reason: gapReason,
            }, { silent: true }).then(function (r) {
                if (r.ok) renderAll();
            });
            return;
        }

        if (act.session_state === 'active' && !act.uncertain_interval) {
            const timing = computeLiveActiveTiming(act);
            const remEl = document.getElementById('cnmFbRemainingClock');
            const elapEl = document.getElementById('cnmFbElapsedLabel');
            if (remEl) remEl.textContent = formatClockMMSS(timing.remainingSeconds);
            if (elapEl) elapEl.textContent = formatElapsedHuman(timing.confirmedSeconds) + ' elapsed · Pauses excluded';

            if (timing.remainingSeconds <= 0 && canEdit && act.is_controlling_tab !== false && !state.autoFinishingTimerEnd) {
                state.autoFinishingTimerEnd = true;
                runSessionMutation('/session/finish', { reason: 'timer_ended' }, 'fin_auto').finally(function () {
                    state.autoFinishingTimerEnd = false;
                    renderAll();
                });
            }
        }
    }, 1000);

    // Periodic 25s heartbeat while active in controlling tab
    window.setInterval(function () {
        const act = state.vm && state.vm.active_session;
        if (!canEdit || !act || act.session_state !== 'active' || act.is_controlling_tab === false || state.inFlight || state.pendingAction) {
            return;
        }
        apiRequest('POST', '/session/heartbeat', {
            tab_id: state.tabId,
            session_uuid: act.session_uuid,
            expected_revision: act.revision,
        }, { silent: true }).then(function (r) {
            if (r.ok) renderAll();
        });
    }, 25000);

    /**
     * Restore pending local recovery draft on page load (including committed `/session/save` whose HTTP response
     * was lost, preserving the exact `session_uuid`, `action_id`, and any edited reflection across full reloads).
     */
    function restorePendingDraftOnLoad() {
        if (!canEdit || isParentView) {
            return;
        }
        const loc = readLocalDraft();
        if (!loc || !loc.pending_action || !loc.pending_action.endpoint || !loc.pending_action.action_id) {
            return;
        }

        const pa = loc.pending_action;
        const draftUuid = loc.session_uuid || (pa.payload && pa.payload.session_uuid) || '';
        const liveActive = state.vm && state.vm.active_session;

        if (pa.endpoint === '/session/save') {
            if (liveActive && liveActive.session_uuid && draftUuid && liveActive.session_uuid !== draftUuid) {
                // An unrelated newer active session exists; discard stale save draft rather than clobbering
                clearLocalDraft();
                return;
            }

            const restoredSnap = liveActive
                ? buildActiveSessionSnapshot(liveActive)
                : (loc.active_snapshot || pa.activeSnapshot || {
                    session_uuid: draftUuid,
                    revision: Number((pa.payload && pa.payload.expected_revision) || 1),
                    session_state: 'ended_unsaved',
                    ui_state: 'ended_unsaved',
                    end_reason: 'finished_early',
                    mode: 'mission',
                    subject: 'General',
                    title: 'Focus Block',
                    planned_duration_seconds: 3600,
                    planned_duration_minutes: 60,
                    confirmed_duration_seconds: 0,
                    reported_adjustment_seconds: 0,
                    distraction_count: 0,
                    distraction_summary: {},
                    draft_reflection: typeof loc.reflection === 'string' ? loc.reflection : '',
                    is_controlling_tab: true,
                });

            const restoredReflection = typeof loc.reflection === 'string'
                ? loc.reflection
                : ((pa.payload && typeof pa.payload.reflection === 'string') ? pa.payload.reflection : '');

            pa.payload = Object.assign({}, pa.payload || {}, {
                action_id: pa.action_id,
                tab_id: state.tabId,
                session_uuid: draftUuid || (restoredSnap && restoredSnap.session_uuid) || undefined,
                expected_revision: Number((pa.payload && pa.payload.expected_revision) || (restoredSnap && restoredSnap.revision) || 1),
                reflection: restoredReflection.trim(),
            });
            pa.activeSnapshot = restoredSnap;

            state.pendingAction = pa;
            state.pendingFinalSaveSnapshot = restoredSnap;

            if (reflInput) {
                reflInput.value = restoredReflection;
                reflInput.dataset.userEdited = '1';
            }

            const recBanner = document.getElementById('focusActiveRecoveryBanner');
            const recTitle = document.getElementById('cnmFbRecoveryBannerTitle');
            const recPill = document.getElementById('cnmFbRecoveryBannerPill');
            const recBody = document.getElementById('cnmFbRecoveryBannerBody');
            const reauthLink = document.getElementById('cnmFbReauthLink');
            const retryBtn = document.getElementById('cnmFbRetrySyncBtn');
            setConnectionBadge('pending_sync', 'Pending sync');
            if (recBanner) {
                recBanner.hidden = false;
                if (recTitle) recTitle.textContent = 'Recovered unsaved final-save draft';
                if (recPill) recPill.textContent = 'Pending sync';
                if (recBody) recBody.textContent = 'Saved on this device · Click Retry sync or Save session to complete server sync using the same session and action identity. Mission completion is not automatic.';
                if (reauthLink) reauthLink.hidden = true;
                if (retryBtn) retryBtn.hidden = false;
            }
            return;
        }

        // Non-save active-session mutation recovery on reload
        if (liveActive && (!draftUuid || liveActive.session_uuid === draftUuid)) {
            pa.payload = Object.assign({}, pa.payload || {}, {
                action_id: pa.action_id,
                tab_id: state.tabId,
                session_uuid: liveActive.session_uuid,
                expected_revision: liveActive.revision,
            });
            state.pendingAction = pa;
            const recBanner = document.getElementById('focusActiveRecoveryBanner');
            const recTitle = document.getElementById('cnmFbRecoveryBannerTitle');
            const recPill = document.getElementById('cnmFbRecoveryBannerPill');
            const recBody = document.getElementById('cnmFbRecoveryBannerBody');
            const reauthLink = document.getElementById('cnmFbReauthLink');
            const retryBtn = document.getElementById('cnmFbRetrySyncBtn');
            setConnectionBadge('pending_sync', 'Pending sync');
            if (recBanner) {
                recBanner.hidden = false;
                if (recTitle) recTitle.textContent = 'Recovered pending session action';
                if (recPill) recPill.textContent = 'Pending sync';
                if (recBody) recBody.textContent = 'Saved on this device · Click Retry sync to sync your pending Focus Block update.';
                if (reauthLink) reauthLink.hidden = true;
                if (retryBtn) retryBtn.hidden = false;
            }
        } else {
            clearLocalDraft();
        }
    }

    /**
     * Detect a pending mission-outcome draft on page load and offer `Resume outcome draft`.
     */
    function restorePendingOutcomeDraftOnLoad() {
        if (!canEdit || isParentView) {
            return;
        }
        const draft = readOutcomeRecoveryDraft();
        if (!draft) {
            return;
        }
        if (!hasValidOutcomeRecoveryDraft(draft)) {
            clearOutcomeRecoveryDraft();
            return;
        }
        syncOutcomeRecoveryBanner();
    }

    // Expose narrow test/diagnostic hook for deterministic browser tests
    window.__cnmFocusBlocksRuntime = {
        getState: function () { return state; },
        refresh: function () { return refreshStateFromServer(false); },
        reportUncertainGap: async function (seconds, reason) {
            const act = state.vm && state.vm.active_session;
            if (!act) return null;
            const r = await apiRequest('POST', '/session/heartbeat', {
                tab_id: state.tabId,
                session_uuid: act.session_uuid,
                expected_revision: act.revision,
                uncertain_gap_seconds: seconds,
                uncertain_gap_reason: reason || 'device_sleep',
            });
            renderAll();
            return r;
        },
    };

    // Initial render + restore pending final-save & mission-outcome drafts + check tab_id ownership
    if ([25, 45, 60, 90].indexOf(state.selectedDurationMins) === -1) {
        state.isCustomDuration = true;
    }
    restorePendingDraftOnLoad();
    restorePendingOutcomeDraftOnLoad();
    renderAll();
    if (state.vm && state.vm.active_session) {
        refreshStateFromServer(true);
    }
})();
