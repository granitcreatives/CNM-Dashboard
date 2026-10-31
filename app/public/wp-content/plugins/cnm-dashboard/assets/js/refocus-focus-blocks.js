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

    const state = {
        vm: initialVm,
        tabId: resolveTabId(),
        serverOffsetMs: 0,
        readyMode: (initialVm.ready && initialVm.ready.selected_mission) ? 'mission' : 'standalone',
        selectedMissionId: (initialVm.ready && initialVm.ready.selected_mission) ? initialVm.ready.selected_mission.id : '',
        selectedDurationMins: (initialVm.ready && initialVm.ready.suggested_duration_minutes) ? Number(initialVm.ready.suggested_duration_minutes) : 90,
        isCustomDuration: false,
        savedSessionReceipt: null,
        committedConflictSession: null,
        pendingAction: null,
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
        const reflectionEl = document.getElementById('cnmFbReflectionInput');
        const draftSavedOk = verifyAndWriteLocalDraft({
            pending_action: state.pendingAction,
            reflection: reflectionEl ? reflectionEl.value : '',
            session_uuid: (state.vm.active_session && state.vm.active_session.session_uuid) || '',
        });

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
                const modBanner = document.getElementById('cnmFbModifiedDraftBanner');
                if (modBanner) modBanner.hidden = false;
                setConnectionBadge('pending_sync', 'Review reflection conflict');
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
        const presets = [25, 45, 60, 90];
        presets.forEach(function (mins) {
            const btn = document.getElementById('btnDuration' + mins);
            if (!btn) return;
            const isAct = !state.isCustomDuration && Number(state.selectedDurationMins) === mins;
            btn.classList.toggle('active', isAct);
            btn.setAttribute('aria-pressed', isAct ? 'true' : 'false');
        });
        const customBtn = document.getElementById('btnDurationCustom');
        const customWrap = document.getElementById('cnmFbCustomDurationWrap');
        if (customBtn) {
            customBtn.classList.toggle('active', state.isCustomDuration);
            customBtn.setAttribute('aria-pressed', state.isCustomDuration ? 'true' : 'false');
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
                durHint.textContent = selMission.duration_minutes > 0
                    ? (selMission.duration_minutes + ' min suggested from your mission. Adjust anytime.')
                    : '90 min default · Adjust anytime.';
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
            if (durHint) durHint.textContent = '90 min default · Standalone block (no planner task created).';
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

        if (twoTab) twoTab.hidden = true;
        if (unc) unc.hidden = true;

        if (state.savedSessionReceipt) {
            if (readySec) readySec.hidden = true;
            if (activeSec) activeSec.hidden = true;
            if (finishSec) finishSec.hidden = true;
            if (savedSec) savedSec.hidden = false;
            if (!state.pendingAction) setConnectionBadge('saved', 'Saved to workspace');
            renderSavedReceipt();
            return;
        }

        if (activeSec) activeSec.hidden = true;
        if (finishSec) finishSec.hidden = true;
        if (savedSec) savedSec.hidden = true;
        if (readySec) readySec.hidden = false;
        if (!state.pendingAction) setConnectionBadge('saved', 'Saved to workspace');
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
            const act = state.vm && state.vm.active_session;
            const reuseId = (state.pendingAction && state.pendingAction.endpoint === endpoint)
                ? state.pendingAction.action_id
                : makeActionId(actionPrefix || 'act');

            const fullPayload = Object.assign({
                action_id: reuseId,
                tab_id: state.tabId,
                session_uuid: act ? act.session_uuid : undefined,
                expected_revision: act ? act.revision : undefined,
            }, payload || {});

            const retryRecord = { endpoint: endpoint, payload: fullPayload, action_id: reuseId };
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

    // Wire Mobile REFOCUS Navigation Drawer
    const navDrawer = document.getElementById('cnmRhNavDrawer');
    const navBackdrop = document.getElementById('cnmRhBackdrop');
    const menuOpenBtn = document.getElementById('cnmRhMenuBtn');
    const menuCloseBtn = document.getElementById('cnmRhDrawerCloseBtn');

    function setNavDrawerOpen(open) {
        if (!navDrawer) return;
        navDrawer.classList.toggle('is-open', open);
        if (navBackdrop) navBackdrop.classList.toggle('is-open', open);
        if (menuOpenBtn) menuOpenBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (menuOpenBtn) menuOpenBtn.addEventListener('click', function () { setNavDrawerOpen(true); });
    if (menuCloseBtn) menuCloseBtn.addEventListener('click', function () { setNavDrawerOpen(false); });
    if (navBackdrop) navBackdrop.addEventListener('click', function () { setNavDrawerOpen(false); });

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
        });
    }

    const saveSessionBtn = document.getElementById('cnmFbSaveSessionBtn');
    if (saveSessionBtn) {
        saveSessionBtn.addEventListener('click', async function () {
            const refl = reflInput ? reflInput.value.trim() : '';
            const res = await runSessionMutation('/session/save', { reflection: refl }, 'save');
            if (res && res.ok && res.data && res.data.saved_session) {
                clearLocalDraft();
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
                session_id: comm.session_id,
                session_uuid: comm.session_uuid,
                reflection: refl,
                tab_id: state.tabId,
            });
            if (res.ok && res.data && res.data.saved_session) {
                clearLocalDraft();
                state.pendingAction = null;
                state.committedConflictSession = null;
                const modB = document.getElementById('cnmFbModifiedDraftBanner');
                if (modB) modB.hidden = true;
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
            const modB = document.getElementById('cnmFbModifiedDraftBanner');
            if (modB) modB.hidden = true;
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
        if (pa.endpoint === '/session/save' && reflInput) {
            pa.payload.reflection = reflInput.value.trim();
        }
        const res = await apiRequest('POST', pa.endpoint, pa.payload, { retryRecord: pa });
        if (res.ok) {
            clearLocalDraft();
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
            const act = state.vm && state.vm.active_session;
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

    // Saved Session -> Record Mission Outcome & Start Another
    const objAckCheck = document.getElementById('cnmFbObjChangeAckCheck');
    if (objAckCheck) {
        objAckCheck.addEventListener('change', function () {
            const btn = document.getElementById('cnmFbOpenMissionOutcomeBtn');
            if (btn) btn.disabled = !objAckCheck.checked;
        });
    }
    const openOutcomeBtn = document.getElementById('cnmFbOpenMissionOutcomeBtn');
    if (openOutcomeBtn) {
        openOutcomeBtn.addEventListener('click', function () {
            const receipt = state.savedSessionReceipt;
            if (!receipt || !receipt.mission_id) return;
            const align = receipt.mission_alignment || {};
            if (align.state === 'objective_changed' && !(objAckCheck && objAckCheck.checked)) {
                showToast('Review and confirm the updated mission objective first.');
                return;
            }
            const tEl = document.getElementById('cnmFbOutcomeMissionTitle');
            const liveMission = align.live_mission || {};
            if (tEl) tEl.textContent = 'Mission: ' + (liveMission.title || receipt.title) + ' — Objective: ' + (liveMission.objective || receipt.objective);
            openModal('cnmFbMissionOutcomeModal', openOutcomeBtn);
        });
    }
    ['cnmFbCloseMissionOutcomeBtn', 'cnmFbCancelMissionOutcomeBtn'].forEach(function (id) {
        const b = document.getElementById(id);
        if (b) b.addEventListener('click', function () { closeModal('cnmFbMissionOutcomeModal'); });
    });

    const outcomeForm = document.getElementById('cnmFbMissionOutcomeForm');
    if (outcomeForm) {
        outcomeForm.addEventListener('submit', async function (ev) {
            ev.preventDefault();
            const receipt = state.savedSessionReceipt;
            if (!receipt || !receipt.mission_id || !dmRestBaseUrl) return;
            const checked = outcomeForm.querySelector('input[name="mission_outcome"]:checked');
            const noteEl = document.getElementById('cnmFbOutcomeNote');
            const outcomeVal = checked ? checked.value : 'completed';

            // manual_reported_minutes = 0 ensures timer-recorded Focus Block minutes are NEVER double-counted!
            const dmPayload = {
                action_id: makeActionId('fb_dm_out'),
                task_id: receipt.mission_id,
                outcome: outcomeVal,
                study_date: receipt.study_date || (state.vm && state.vm.today_date) || '',
                manual_reported_minutes: 0,
                note: noteEl ? noteEl.value.trim() : '',
                expected_revision: receipt.planner_revision,
            };
            if (outcomeVal === 'partial') {
                dmPayload.remaining_action = 'keep_today';
                dmPayload.remaining_duration_minutes = 30;
            }

            const res = await apiRequest('POST', dmRestBaseUrl + '/task/outcome', dmPayload);
            if (res.ok) {
                closeModal('cnmFbMissionOutcomeModal');
                showToast('Mission outcome recorded in Daily Missions.');
                openOutcomeBtn.hidden = true;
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

    // Escape key closes open modals & mobile drawer
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            ['cnmFbPickerModal', 'cnmFbDistractionModal', 'cnmFbMissionOutcomeModal'].forEach(function (mid) {
                const m = document.getElementById(mid);
                if (m && !m.hidden) closeModal(mid);
            });
            setNavDrawerOpen(false);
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
        }, { silent: true }).then(function (r) {
            if (r.ok) renderAll();
        });
    }, 25000);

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
                uncertain_gap_seconds: seconds,
                uncertain_gap_reason: reason || 'device_sleep',
            });
            renderAll();
            return r;
        },
    };

    // Initial render + check tab_id ownership when an active session already exists
    if ([25, 45, 60, 90].indexOf(state.selectedDurationMins) === -1) {
        state.isCustomDuration = true;
    }
    renderAll();
    if (state.vm && state.vm.active_session) {
        refreshStateFromServer(true);
    }
})();
