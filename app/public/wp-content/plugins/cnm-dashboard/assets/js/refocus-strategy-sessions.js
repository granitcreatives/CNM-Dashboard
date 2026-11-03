/**
 * REFOCUS Strategy Sessions v1 — Connected Student Journey Frontend
 *
 * Views:
 * 1. Strategy Sessions Home (Sessions tab: Starting point / Continue learning, Relevant to your week, Browse sessions)
 * 2. Individual Session Workspace (16:9 teaching stage, external controls, chapters outline, timestamped bookmark/doubt,
 *    Apply the method exercise, Review task change modal, Notes & downloads)
 * 3. Methods I'm trying (Active & History views, student-reported trial, Record follow-up form, Stop method)
 */
(function () {
    'use strict';

    const bootEl = document.getElementById('cnmStrategySessionsBootData');
    const appRoot = document.getElementById('cnmSsAppRoot');
    const shellEl = document.getElementById('cnmSsShell');

    // Mobile drawer navigation wiring (works even on restricted/unavailable screens)
    function initMobileDrawer() {
        const menuBtn = document.getElementById('cnmRhMenuBtn');
        const closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        const drawer = document.getElementById('cnmRhNavDrawer');
        const backdrop = document.getElementById('cnmRhBackdrop');

        if (!menuBtn || !drawer) {
            return;
        }

        function openDrawer() {
            drawer.classList.add('is-open');
            if (backdrop) backdrop.classList.add('is-visible');
            menuBtn.setAttribute('aria-expanded', 'true');
        }

        function closeDrawer() {
            drawer.classList.remove('is-open');
            if (backdrop) backdrop.classList.remove('is-visible');
            menuBtn.setAttribute('aria-expanded', 'false');
        }

        menuBtn.addEventListener('click', function () {
            const expanded = menuBtn.getAttribute('aria-expanded') === 'true';
            if (expanded) closeDrawer();
            else openDrawer();
        });
        if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
        if (backdrop) backdrop.addEventListener('click', closeDrawer);

        const retryBtn = document.getElementById('cnmSsRetryLoadBtn');
        if (retryBtn) {
            retryBtn.addEventListener('click', function () {
                window.location.reload();
            });
        }
    }

    initMobileDrawer();

    if (!bootEl || !appRoot) {
        return;
    }

    let boot = {};
    try {
        boot = JSON.parse(bootEl.textContent || '{}');
    } catch (e) {
        console.error('Failed to parse Strategy Sessions boot payload', e);
        return;
    }

    const state = {
        canEdit: !!boot.can_edit,
        isParentView: !!boot.is_parent_view,
        studentId: Number(boot.student_id || 0),
        basePageUrl: boot.base_page_url || '/dashboard/refocus/strategy-sessions',
        weeklyPlannerUrl: boot.weekly_planner_url || '/dashboard/refocus/weekly-planner',
        restBaseUrl: (boot.rest_base_url || '/wp-json/cnm-dashboard/v1/refocus/strategy-sessions').replace(/\/$/, ''),
        restNonce: boot.rest_nonce || '',
        loginUrl: boot.login_url || '/wp-login.php',
        workspace: boot.workspace || {},

        // Interactive UI state
        activeTab: (boot.workspace && boot.workspace.active_tab) || 'sessions',
        activeSubtab: (boot.workspace && boot.workspace.active_subtab) || 'active',
        searchQuery: (boot.workspace && boot.workspace.home_view && boot.workspace.home_view.search_query) || '',
        selectedCategory: (boot.workspace && boot.workspace.home_view && boot.workspace.home_view.selected_category) || 'All',

        // Session workspace & real media player state (no simulated timers)
        mountedSessionId: null,
        mountedStreamUrl: null,
        workspaceBottomTab: 'apply', // 'apply' | 'notes'
        isPlaying: false,
        isBuffering: false,
        isEnded: false,
        currentPositionSeconds: 0,
        mediaDurationSeconds: 0,
        pendingResumeSeekSeconds: 0,
        playbackRate: 1.0,
        captionsEnabled: false,
        activeCaptionCueText: '',
        playbackSeq: 1,
        lastTelemetrySentAtMs: 0,

        // Contextual timestamp drawers ('bookmark' | 'doubt' | null)
        activeContextTool: null,
        capturedTimestampSeconds: 0,
        contextActionId: null,
        bookmarkTitleInput: '',
        bookmarkNoteInput: '',
        doubtQuestionInput: '',
        contextSaveState: 'idle', // 'idle' | 'saving' | 'saved' | 'failed'
        contextErrorMsg: '',

        // Exercise draft, version-aware recovery & pending operation envelopes
        exerciseTaskSelect: '',
        exerciseActionText: '',
        exerciseProposedDuration: '',
        exerciseProposedDate: '',
        exerciseSaveMode: 'saved',
        exerciseSaveState: 'idle', // 'idle' | 'unsaved' | 'saving' | 'saved' | 'failed'
        exerciseStatusMessage: '',
        exerciseLocalRecoverySaved: false,
        pendingExerciseActionId: null,
        pendingExercisePayloadKey: null,
        pendingExerciseEnvelope: null,
        pendingExerciseEditedConflict: false,
        draftConflictRecoveryChoice: null, // populated when server version/saved_at differs from browser draft
        storageFailureWarning: false,

        // Task change review modal & pending apply recovery
        reviewModalOpen: false,
        reviewComparison: null,
        reviewConflictBanner: '',
        reviewAcknowledgeRefreshed: false,
        reviewApplyState: 'idle', // 'idle' | 'applying' | 'failed' | 'reconcile_required'
        reviewApplyError: '',
        pendingApplyActionId: null,
        pendingReconcileActionId: null,
        pendingApplyEnvelope: null,
        pendingApplyEditedConflict: false,

        // Follow-up modal state & durable recovery
        followUpAppUid: (boot.workspace && boot.workspace.requested_followup_uid) || null,
        followUpOutcome: '', // Never preselect a positive answer!
        followUpChangeNote: '',
        followUpSelectedEvidence: [],
        followUpSaveState: 'idle', // 'idle' | 'saving' | 'saved' | 'failed'
        followUpErrorMsg: '',
        pendingFollowUpActionId: null,
        pendingFollowUpKey: null,
        pendingFollowUpEnvelope: null,

        // Stop method & mark tried recovery state
        stopModalAppUid: null,
        stopReasonInput: '',
        stopSaveState: 'idle',
        stopErrorMsg: '',
        pendingStopActionId: null,
        pendingTriedEnvelopeByApp: {},

        // Session expiry banner
        authExpiredBanner: false,
    };

    function generateActionId(prefix) {
        const rand = Math.random().toString(36).substring(2, 10) + Date.now().toString(36);
        return (prefix || 'ss_act') + '_' + rand;
    }

    function escapeHtml(val) {
        if (val === null || val === undefined) return '';
        return String(val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatMmSs(totalSeconds) {
        const s = Math.max(0, Math.floor(Number(totalSeconds) || 0));
        const m = Math.floor(s / 60);
        const rem = s % 60;
        return String(m).padStart(2, '0') + ':' + String(rem).padStart(2, '0');
    }

    /* =========================================================================
     * SCOPED BROWSER RECOVERY & PENDING OPERATION ENVELOPES (Finding 4)
     * ========================================================================= */
    function getLocalRecoveryKey(sessionId) {
        return 'cnm_ss_recovery_v1_u' + state.studentId + '_s' + sessionId;
    }

    function getPendingEnvelopeKey(scopeKey) {
        return 'cnm_ss_pending_op_v1_u' + state.studentId + '_' + scopeKey;
    }

    function getFollowUpDraftKey(appUid) {
        return 'cnm_ss_followup_draft_v1_u' + state.studentId + '_' + appUid;
    }

    function tryWritePendingEnvelope(scopeKey, envelopeObj) {
        if (!scopeKey || !state.studentId) return false;
        try {
            const record = Object.assign({}, envelopeObj, {
                student_id: state.studentId,
                scope_key: scopeKey,
                saved_at: envelopeObj.saved_at || new Date().toISOString(),
            });
            window.localStorage.setItem(getPendingEnvelopeKey(scopeKey), JSON.stringify(record));
            state.storageFailureWarning = false;
            return true;
        } catch (err) {
            state.storageFailureWarning = true;
            return false;
        }
    }

    function readPendingEnvelope(scopeKey) {
        if (!scopeKey || !state.studentId) return null;
        try {
            const raw = window.localStorage.getItem(getPendingEnvelopeKey(scopeKey));
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || Number(parsed.student_id) !== state.studentId || parsed.scope_key !== scopeKey) {
                return null;
            }
            if (!parsed.action_id || !parsed.request_payload) {
                return null;
            }
            return parsed;
        } catch (err) {
            return null;
        }
    }

    function clearPendingEnvelope(scopeKey) {
        if (!scopeKey || !state.studentId) return;
        try {
            window.localStorage.removeItem(getPendingEnvelopeKey(scopeKey));
        } catch (err) {
            // ignore
        }
    }

    function tryWriteLocalRecovery(sessionId, draftObj) {
        if (!sessionId || !state.studentId) return false;
        const sw = state.workspace && state.workspace.session_workspace;
        const app = (sw && sw.application) || null;
        const baseVer = draftObj.base_version !== undefined
            ? Number(draftObj.base_version)
            : (app ? Number(app.version || 1) : 0);
        const baseUpdatedAt = draftObj.base_updated_at !== undefined
            ? String(draftObj.base_updated_at || '')
            : (app ? String(app.updated_at || '') : '');
        try {
            window.localStorage.setItem(getLocalRecoveryKey(sessionId), JSON.stringify({
                student_id: state.studentId,
                session_id: Number(sessionId),
                application_uid: (app && app.application_uid) || draftObj.application_uid || null,
                base_version: baseVer,
                base_updated_at: baseUpdatedAt,
                task_id: draftObj.task_id !== undefined ? draftObj.task_id : state.exerciseTaskSelect,
                action_text: draftObj.action_text !== undefined ? draftObj.action_text : state.exerciseActionText,
                proposed_duration: draftObj.proposed_duration !== undefined ? draftObj.proposed_duration : state.exerciseProposedDuration,
                proposed_date: draftObj.proposed_date !== undefined ? draftObj.proposed_date : state.exerciseProposedDate,
                saved_at: draftObj.saved_at || new Date().toISOString(),
            }));
            state.storageFailureWarning = false;
            return true;
        } catch (err) {
            state.storageFailureWarning = true;
            return false;
        }
    }

    function readLocalRecovery(sessionId) {
        if (!sessionId || !state.studentId) return null;
        try {
            const raw = window.localStorage.getItem(getLocalRecoveryKey(sessionId));
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || Number(parsed.student_id) !== state.studentId || Number(parsed.session_id) !== Number(sessionId)) {
                return null;
            }
            return parsed;
        } catch (err) {
            return null;
        }
    }

    function clearLocalRecovery(sessionId) {
        if (!sessionId || !state.studentId) return;
        try {
            window.localStorage.removeItem(getLocalRecoveryKey(sessionId));
        } catch (err) {
            // ignore
        }
    }

    function tryWriteFollowUpDraft(appUid, draftObj) {
        if (!appUid || !state.studentId) return false;
        try {
            window.localStorage.setItem(getFollowUpDraftKey(appUid), JSON.stringify({
                student_id: state.studentId,
                application_uid: appUid,
                feedback_outcome: draftObj.feedback_outcome || '',
                follow_up_change_note: draftObj.follow_up_change_note || '',
                linked_evidence: Array.isArray(draftObj.linked_evidence) ? draftObj.linked_evidence : [],
                base_version: draftObj.base_version !== undefined ? Number(draftObj.base_version) : 0,
                saved_at: new Date().toISOString(),
            }));
            state.storageFailureWarning = false;
            return true;
        } catch (err) {
            state.storageFailureWarning = true;
            return false;
        }
    }

    function readFollowUpDraft(appUid) {
        if (!appUid || !state.studentId) return null;
        try {
            const raw = window.localStorage.getItem(getFollowUpDraftKey(appUid));
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || Number(parsed.student_id) !== state.studentId || parsed.application_uid !== appUid) {
                return null;
            }
            return parsed;
        } catch (err) {
            return null;
        }
    }

    function clearFollowUpDraft(appUid) {
        if (!appUid || !state.studentId) return;
        try {
            window.localStorage.removeItem(getFollowUpDraftKey(appUid));
        } catch (err) {
            // ignore
        }
    }

    function parseTimestampMs(tsStr) {
        if (!tsStr) return 0;
        const normalized = String(tsStr).includes('T') ? String(tsStr) : String(tsStr).replace(' ', 'T') + 'Z';
        const ms = Date.parse(normalized);
        return Number.isNaN(ms) ? 0 : ms;
    }

    function buildExerciseCanonicalKey(sessionId, saveMode, linkedTaskId, createNewTask, actionText, proposedDuration, proposedDate) {
        return JSON.stringify({
            s: Number(sessionId || 0),
            m: String(saveMode || 'saved'),
            t: linkedTaskId ? String(linkedTaskId) : null,
            c: !!createNewTask,
            a: String(actionText || '').trim(),
            d: proposedDuration ? Number(proposedDuration) : null,
            dt: proposedDate ? String(proposedDate).trim() : null,
        });
    }

    // Hydrate session workspace state when opening or reloading a session
    function syncSessionWorkspaceState(sw) {
        if (!sw || !sw.session) return;
        const sess = sw.session;
        const app = sw.application || null;
        const exSpec = sess.exercise_spec || {};
        const appMode = exSpec.application_mode || 'standalone_method';

        const resumeSec = (sess.playback && Number(sess.playback.resume_position_seconds) > 0)
            ? Number(sess.playback.resume_position_seconds)
            : 0;
        state.currentPositionSeconds = resumeSec;
        state.pendingResumeSeekSeconds = resumeSec;
        state.mediaDurationSeconds = Number(sess.duration_seconds) > 0 ? Number(sess.duration_seconds) : 0;
        state.isPlaying = false;
        state.isBuffering = false;
        state.isEnded = false;
        state.captionsEnabled = !!sess.captions_available;
        state.activeCaptionCueText = '';

        const serverTask = app && app.linked_task_id ? String(app.linked_task_id) : (
            app && app.proposed_task_change && (app.proposed_task_change.create_new_task || app.proposed_task_change.mode === 'create_task')
                ? '__create_new__'
                : (appMode === 'create_task' ? '__create_new__' : '')
        );
        const serverActionText = app && app.chosen_action_text ? String(app.chosen_action_text) : '';
        const serverDuration = app && app.proposed_task_change && app.proposed_task_change.proposed_duration_minutes
            ? String(app.proposed_task_change.proposed_duration_minutes)
            : (exSpec.default_proposed_duration ? String(exSpec.default_proposed_duration) : '');
        const serverDate = (app && app.explicit_target_date)
            ? String(app.explicit_target_date)
            : (app && app.proposed_task_change && app.proposed_task_change.proposed_date ? String(app.proposed_task_change.proposed_date) : '');
        const serverVer = app ? Number(app.version || 1) : 0;
        const serverUpdatedAt = app ? String(app.updated_at || '') : '';

        state.exerciseTaskSelect = serverTask;
        state.exerciseActionText = serverActionText;
        state.exerciseProposedDuration = serverDuration;
        state.exerciseProposedDate = serverDate;
        state.exerciseSaveState = app ? 'saved' : 'idle';
        state.exerciseStatusMessage = app
            ? (app.exercise_status === 'saved' ? 'Application saved' : 'Draft saved')
            : '';
        state.exerciseLocalRecoverySaved = false;
        state.draftConflictRecoveryChoice = null;
        state.pendingExerciseEnvelope = null;
        state.pendingExerciseActionId = null;
        state.pendingExercisePayloadKey = null;
        state.pendingExerciseEditedConflict = false;
        state.pendingApplyEnvelope = null;
        state.pendingApplyActionId = null;
        state.pendingApplyEditedConflict = false;

        // 1. Check for unresolved pending exercise save envelope
        const pendingExEnv = readPendingEnvelope('exercise_' + sess.session_id);
        if (pendingExEnv && pendingExEnv.request_payload) {
            const reqP = pendingExEnv.request_payload;
            const reqTask = reqP.linked_task_id
                ? String(reqP.linked_task_id)
                : (reqP.proposed_task_change && reqP.proposed_task_change.create_new_task ? '__create_new__' : '__none__');
            const reqText = String(reqP.chosen_action_text || '');
            const reqDur = reqP.proposed_task_change && reqP.proposed_task_change.proposed_duration_minutes
                ? String(reqP.proposed_task_change.proposed_duration_minutes)
                : serverDuration;
            const reqDate = reqP.proposed_task_change && reqP.proposed_task_change.proposed_date
                ? String(reqP.proposed_task_change.proposed_date)
                : serverDate;

            state.pendingExerciseEnvelope = pendingExEnv;
            state.pendingExerciseActionId = pendingExEnv.action_id;
            state.pendingExercisePayloadKey = pendingExEnv.payload_key || null;
            state.exerciseSaveMode = reqP.save_mode || 'saved';
            state.exerciseTaskSelect = reqTask;
            state.exerciseActionText = reqText;
            state.exerciseProposedDuration = reqDur;
            state.exerciseProposedDate = reqDate;
            state.exerciseSaveState = 'failed';
            state.exerciseStatusMessage = 'Unconfirmed save recovered — click Retry save to verify or complete';
            state.exerciseLocalRecoverySaved = true;
        } else {
            // 2. Compare scoped browser draft against authoritative server version and saved_at
            const localRec = readLocalRecovery(sess.session_id);
            if (localRec && (localRec.action_text || localRec.task_id)) {
                const draftDifferFromServer = (
                    String(localRec.action_text || '') !== serverActionText
                    || (localRec.task_id !== undefined && String(localRec.task_id) !== serverTask)
                    || (localRec.proposed_duration !== undefined && String(localRec.proposed_duration) !== serverDuration)
                    || (localRec.proposed_date !== undefined && String(localRec.proposed_date) !== serverDate)
                );

                if (!draftDifferFromServer) {
                    clearLocalRecovery(sess.session_id);
                } else {
                    const draftBaseVer = Number(localRec.base_version || 0);
                    const draftSavedMs = parseTimestampMs(localRec.saved_at);
                    const serverUpdatedMs = parseTimestampMs(serverUpdatedAt);
                    const isServerNewer = (
                        (serverVer > 0 && draftBaseVer > 0 && serverVer > draftBaseVer)
                        || (serverVer > 0 && draftBaseVer === 0)
                        || (serverUpdatedMs > 0 && draftSavedMs > 0 && serverUpdatedMs > draftSavedMs + 1000)
                    );

                    if (app && (isServerNewer || serverActionText !== '')) {
                        // Do NOT automatically overwrite newer or existing server work with an older/divergent browser draft!
                        // Keep authoritative server values loaded and surface an explicit recovery choice banner.
                        state.draftConflictRecoveryChoice = {
                            draft: localRec,
                            is_server_newer: isServerNewer,
                            server_version: serverVer,
                            draft_base_version: draftBaseVer,
                            draft_saved_at: localRec.saved_at || '',
                        };
                    } else {
                        // Server has no saved application yet: restore unsaved draft and still offer choice to discard
                        state.exerciseTaskSelect = localRec.task_id !== undefined && localRec.task_id !== '' ? String(localRec.task_id) : serverTask;
                        state.exerciseActionText = String(localRec.action_text || '');
                        state.exerciseProposedDuration = localRec.proposed_duration || serverDuration;
                        state.exerciseProposedDate = localRec.proposed_date || serverDate;
                        state.exerciseSaveState = 'unsaved';
                        state.exerciseStatusMessage = 'Restored unsaved recovery draft';
                        state.exerciseLocalRecoverySaved = true;
                    }
                }
            }
        }

        // 3. Check for unresolved pending planner task application (`apply_task`)
        const pendingApplyEnv = readPendingEnvelope('apply_' + sess.session_id);
        if (pendingApplyEnv && pendingApplyEnv.request_payload) {
            state.pendingApplyEnvelope = pendingApplyEnv;
            state.pendingApplyActionId = pendingApplyEnv.action_id;
            state.pendingReconcileActionId = pendingApplyEnv.reconcile_action_id
                || (pendingApplyEnv.request_payload && pendingApplyEnv.request_payload.reconcile_action_id)
                || null;
            if (pendingApplyEnv.ui_snapshot) {
                const snap = pendingApplyEnv.ui_snapshot;
                if (snap.task_select !== undefined && snap.task_select !== '') {
                    state.exerciseTaskSelect = String(snap.task_select);
                }
                if (snap.action_text !== undefined && snap.action_text !== '') {
                    state.exerciseActionText = String(snap.action_text);
                }
                if (snap.proposed_duration !== undefined) {
                    state.exerciseProposedDuration = String(snap.proposed_duration);
                }
                if (snap.proposed_date !== undefined) {
                    state.exerciseProposedDate = String(snap.proposed_date);
                }
            }
            if (pendingApplyEnv.review_comparison) {
                state.reviewComparison = pendingApplyEnv.review_comparison;
            } else if (sw.task_comparison) {
                state.reviewComparison = sw.task_comparison;
            }
            state.reviewAcknowledgeRefreshed = Boolean(
                pendingApplyEnv.acknowledge_refreshed_task
                || (pendingApplyEnv.request_payload && pendingApplyEnv.request_payload.acknowledge_refreshed_task)
            );
            state.reviewModalOpen = true;
            const isReconcilePending = Boolean(
                pendingApplyEnv.reconcile_required
                || (pendingApplyEnv.request_payload && (
                    pendingApplyEnv.request_payload.reconcile_decision === 'apply_edits'
                    || pendingApplyEnv.request_payload.reconcile_decision === 'keep_committed'
                ))
            );
            if (isReconcilePending) {
                state.pendingApplyEditedConflict = true;
                state.reviewApplyState = 'reconcile_required';
                state.reviewApplyError = 'Previous reconciliation response was interrupted. Retry to complete safely without duplicating tasks.';
            } else {
                state.pendingApplyEditedConflict = false;
                state.reviewApplyState = 'failed';
                state.reviewApplyError = 'Previous task application response was interrupted. Retry to verify or complete without duplicating tasks.';
            }
        }

        // 4. Check for unresolved pending bookmark or doubt drawer on this session
        const pendingBmEnv = readPendingEnvelope('bookmark_' + sess.session_id);
        const pendingDtEnv = readPendingEnvelope('doubt_' + sess.session_id);
        if (pendingBmEnv && pendingBmEnv.request_payload) {
            const bp = pendingBmEnv.request_payload;
            state.activeContextTool = 'bookmark';
            state.capturedTimestampSeconds = Number(bp.captured_timestamp_seconds || 0);
            state.contextActionId = pendingBmEnv.action_id;
            state.bookmarkTitleInput = String(bp.title || '');
            state.bookmarkNoteInput = String(bp.note || '');
            state.contextSaveState = 'failed';
            state.contextErrorMsg = 'Previous bookmark save was interrupted. Timestamp (' + formatMmSs(state.capturedTimestampSeconds) + ') and moment details are preserved — click Retry.';
        } else if (pendingDtEnv && pendingDtEnv.request_payload) {
            const dp = pendingDtEnv.request_payload;
            state.activeContextTool = 'doubt';
            state.capturedTimestampSeconds = Number(dp.captured_timestamp_seconds || 0);
            state.contextActionId = pendingDtEnv.action_id;
            state.doubtQuestionInput = String(dp.content || '');
            state.contextSaveState = 'failed';
            state.contextErrorMsg = 'Previous question submission was interrupted. Timestamp (' + formatMmSs(state.capturedTimestampSeconds) + ') and question are preserved — click Retry.';
        }

        // Default task selection if student has not saved an application yet and tasks exist
        if (!app && !state.pendingExerciseEnvelope && state.exerciseTaskSelect === '') {
            if (appMode === 'create_task') {
                state.exerciseTaskSelect = '__create_new__';
            } else if (appMode !== 'standalone_method' && exSpec.supports_task_selector !== false && Array.isArray(sw.available_tasks) && sw.available_tasks.length > 0) {
                state.exerciseTaskSelect = String(sw.available_tasks[0].task_id);
            }
        }
    }

    if (state.workspace && state.workspace.session_workspace) {
        syncSessionWorkspaceState(state.workspace.session_workspace);
    }

    // Initialize follow-up form if requested via URL or recovered from pending envelope
    function initFollowUpModalState(appUid) {
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });
        state.followUpAppUid = appUid;

        const pendingFu = readPendingEnvelope('followup_' + appUid);
        if (pendingFu && pendingFu.request_payload) {
            const fp = pendingFu.request_payload;
            state.pendingFollowUpEnvelope = pendingFu;
            state.pendingFollowUpActionId = pendingFu.action_id;
            state.pendingFollowUpKey = pendingFu.payload_key || null;
            state.followUpOutcome = String(fp.feedback_outcome || '');
            state.followUpChangeNote = String(fp.follow_up_change_note || '');
            state.followUpSelectedEvidence = Array.isArray(fp.linked_evidence) ? fp.linked_evidence : [];
            state.followUpSaveState = 'failed';
            state.followUpErrorMsg = 'Previous follow-up save was interrupted. Your outcome, notes, and evidence links are preserved — click Retry.';
            return;
        }

        const localFuDraft = readFollowUpDraft(appUid);
        if (localFuDraft && (!found || Number(localFuDraft.base_version || 0) >= Number(found.version || 1))) {
            state.followUpOutcome = String(localFuDraft.feedback_outcome || (found && found.feedback_outcome) || '');
            state.followUpChangeNote = String(localFuDraft.follow_up_change_note !== undefined ? localFuDraft.follow_up_change_note : ((found && found.follow_up_change_note) || ''));
            state.followUpSelectedEvidence = Array.isArray(localFuDraft.linked_evidence)
                ? localFuDraft.linked_evidence
                : ((found && Array.isArray(found.linked_evidence))
                    ? found.linked_evidence.filter(function (ev) { return ev.available; }).map(function (ev) { return { type: ev.type, id: String(ev.id) }; })
                    : []);
            state.followUpSaveState = 'idle';
            state.followUpErrorMsg = '';
            state.pendingFollowUpActionId = null;
            state.pendingFollowUpKey = null;
            state.pendingFollowUpEnvelope = null;
            return;
        }

        // Do NOT preselect a positive answer on a new follow-up (Section 8)
        state.followUpOutcome = (found && found.feedback_outcome) ? String(found.feedback_outcome) : '';
        state.followUpChangeNote = (found && found.follow_up_change_note) ? String(found.follow_up_change_note) : '';
        state.followUpSelectedEvidence = (found && Array.isArray(found.linked_evidence))
            ? found.linked_evidence.filter(function (ev) { return ev.available; }).map(function (ev) {
                return { type: ev.type, id: String(ev.id) };
            })
            : [];
        state.followUpSaveState = 'idle';
        state.followUpErrorMsg = '';
        state.pendingFollowUpActionId = null;
        state.pendingFollowUpKey = null;
        state.pendingFollowUpEnvelope = null;
    }

    // Auto-restore any unresolved pending follow-up envelope when loading Methods I'm trying
    if (!state.followUpAppUid && state.activeTab === 'methods') {
        const allAppsInit = getAllApplications();
        for (let i = 0; i < allAppsInit.length; i++) {
            const candidateUid = allAppsInit[i].application_uid;
            if (candidateUid && readPendingEnvelope('follow_up_a' + candidateUid)) {
                state.followUpAppUid = candidateUid;
                break;
            }
        }
    }

    if (state.followUpAppUid) {
        initFollowUpModalState(state.followUpAppUid);
    }

    function getAllApplications() {
        const mv = (state.workspace && state.workspace.methods_view) || {};
        const active = Array.isArray(mv.active_applications) ? mv.active_applications : [];
        const hist = Array.isArray(mv.history_applications) ? mv.history_applications : [];
        return active.concat(hist);
    }

    async function apiRequest(path, method, body) {
        const url = state.restBaseUrl + (path ? path : '');
        const headers = {
            'Accept': 'application/json',
        };
        if (state.restNonce) {
            headers['X-WP-Nonce'] = state.restNonce;
        }
        const opts = {
            method: method || 'GET',
            headers: headers,
            credentials: 'same-origin',
        };
        if (body !== undefined && body !== null && method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }

        try {
            const resp = await fetch(url, opts);
            let data = {};
            try {
                data = await resp.json();
            } catch (e) {
                data = { status: 'error', error: 'Invalid server response.' };
            }

            if (resp.status === 401 || (resp.status === 403 && data && data.code === 'rest_cookie_invalid_nonce')) {
                state.authExpiredBanner = true;
            }

            return {
                ok: resp.ok,
                httpStatus: resp.status,
                data: data,
            };
        } catch (networkErr) {
            return {
                ok: false,
                httpStatus: 0,
                networkError: true,
                data: {
                    status: 'unavailable',
                    retryable: true,
                    error_code: 'network_response_lost',
                    error: 'Connection interrupted before the server response was received. Your request is preserved for safe retry.',
                },
            };
        }
    }

    /* =========================================================================
     * REAL HTML5 VIDEO PLAYER CONTROLLER (Finding 1 — No Simulated Timers)
     * ========================================================================= */
    function getVideoElement() {
        return document.getElementById('cnmSsVideoElement');
    }

    function getEffectiveDurationSeconds() {
        const video = getVideoElement();
        if (video && Number.isFinite(video.duration) && video.duration > 0) {
            return Math.floor(video.duration);
        }
        if (state.mediaDurationSeconds > 0) {
            return state.mediaDurationSeconds;
        }
        const sw = state.workspace && state.workspace.session_workspace;
        const sess = sw && sw.session;
        return (sess && Number(sess.duration_seconds) > 0) ? Number(sess.duration_seconds) : 0;
    }

    function updatePlayerDomTime() {
        const durationSeconds = getEffectiveDurationSeconds();
        const scrubber = document.getElementById('cnmSsScrubber');
        const readout = document.getElementById('cnmSsTimeReadout');
        const playBtn = document.getElementById('cnmSsPlayPauseBtn');
        const speedSelect = document.getElementById('cnmSsSpeedSelect');
        const ccBtn = document.getElementById('cnmSsCaptionsBtn');
        const askBtn = document.getElementById('cnmSsOpenDoubtBtn');
        const bmBtn = document.getElementById('cnmSsOpenBookmarkBtn');
        const sw = state.workspace && state.workspace.session_workspace;
        const mediaAvailable = !!(sw && sw.media_available && sw.playback_session && sw.playback_session.stream_url);

        if (scrubber) {
            if (durationSeconds > 0) {
                scrubber.max = String(durationSeconds);
            }
            scrubber.value = String(Math.floor(state.currentPositionSeconds));
            scrubber.disabled = !mediaAvailable;
        }
        if (readout) {
            readout.textContent = formatMmSs(state.currentPositionSeconds) + ' / ' + formatMmSs(durationSeconds);
        }
        if (playBtn) {
            playBtn.textContent = state.isPlaying ? 'Pause' : 'Play';
            playBtn.disabled = !mediaAvailable;
        }
        if (speedSelect) {
            speedSelect.value = String(state.playbackRate);
            speedSelect.disabled = !mediaAvailable;
        }
        if (ccBtn) {
            ccBtn.className = 'cnm-ss-ctrl-btn ' + (state.captionsEnabled ? 'is-active' : '');
            ccBtn.setAttribute('aria-pressed', state.captionsEnabled ? 'true' : 'false');
            ccBtn.textContent = 'CC ' + (state.captionsEnabled ? 'On' : 'Off');
        }
        if (askBtn && !state.activeContextTool) {
            askBtn.textContent = 'Ask about ' + formatMmSs(state.currentPositionSeconds);
        }
        if (bmBtn && !state.activeContextTool) {
            bmBtn.textContent = 'Save moment (' + formatMmSs(state.currentPositionSeconds) + ')';
        }

        // Update active chapter highlight in outline without re-creating the player DOM
        const sess = sw && sw.session;
        const chapters = (sess && Array.isArray(sess.chapters)) ? sess.chapters : [];
        if (chapters.length > 0) {
            let activeIdx = 0;
            for (let i = 0; i < chapters.length; i++) {
                if (state.currentPositionSeconds >= Number(chapters[i].timestamp_seconds || 0)) {
                    activeIdx = i;
                }
            }
            const chapterBtns = document.querySelectorAll('#cnmSsOutlineCard .cnm-ss-chapter-btn');
            chapterBtns.forEach(function (btn, idx) {
                if (idx === activeIdx) btn.classList.add('is-active');
                else btn.classList.remove('is-active');
            });
        }

        updateCaptionBannerDom();
    }

    function updateCaptionBannerDom() {
        const banner = document.getElementById('cnmSsCaptionBanner');
        if (!banner) return;
        const sw = state.workspace && state.workspace.session_workspace;
        const sess = sw && sw.session;
        const hasCaptions = !!(sess && sess.captions_available);
        if (!hasCaptions || !state.captionsEnabled || !state.activeCaptionCueText) {
            banner.style.display = 'none';
            banner.textContent = '';
            return;
        }
        banner.style.display = 'block';
        banner.textContent = state.activeCaptionCueText;
    }

    function syncActiveCaptionFromMedia() {
        const video = getVideoElement();
        const sw = state.workspace && state.workspace.session_workspace;
        const sess = sw && sw.session;
        if (!sess || !sess.captions_available || !state.captionsEnabled) {
            state.activeCaptionCueText = '';
            updateCaptionBannerDom();
            return;
        }

        // 1. Prefer real HTML5 TextTrack activeCues from the <track kind="captions"> element
        if (video && video.textTracks && video.textTracks.length > 0) {
            const track = video.textTracks[0];
            track.mode = state.captionsEnabled ? 'hidden' : 'disabled';
            if (track.activeCues && track.activeCues.length > 0) {
                const cueTexts = [];
                for (let i = 0; i < track.activeCues.length; i++) {
                    if (track.activeCues[i].text) {
                        cueTexts.push(String(track.activeCues[i].text).trim());
                    }
                }
                if (cueTexts.length > 0) {
                    state.activeCaptionCueText = cueTexts.join(' ');
                    updateCaptionBannerDom();
                    return;
                }
            }
        }

        // 2. Fallback to authored session cues array at current media time if track cues are still loading
        const cues = (sess.captions && Array.isArray(sess.captions.cues)) ? sess.captions.cues : [];
        const pos = video ? Number(video.currentTime || 0) : state.currentPositionSeconds;
        let matchedText = '';
        for (let i = 0; i < cues.length; i++) {
            const c = cues[i];
            const start = Number(c.start_seconds || 0);
            const end = Number(c.end_seconds || 0);
            if (pos >= start && pos <= end && c.text) {
                matchedText = String(c.text).trim();
                break;
            }
        }
        state.activeCaptionCueText = matchedText;
        updateCaptionBannerDom();
    }

    function bindRealVideoPlayerEvents() {
        const video = getVideoElement();
        if (!video || video.getAttribute('data-ss-bound') === '1') {
            return;
        }
        video.setAttribute('data-ss-bound', '1');

        const bindTextTrackEvents = function () {
            if (!video.textTracks || video.textTracks.length === 0) return;
            const track = video.textTracks[0];
            track.mode = state.captionsEnabled ? 'hidden' : 'disabled';
            track.addEventListener('cuechange', function () {
                syncActiveCaptionFromMedia();
            });
        };

        video.addEventListener('loadedmetadata', function () {
            if (Number.isFinite(video.duration) && video.duration > 0) {
                state.mediaDurationSeconds = Math.max(Number(state.mediaDurationSeconds || 0), Math.floor(video.duration));
            }
            if (state.pendingResumeSeekSeconds > 0) {
                const desiredResume = state.pendingResumeSeekSeconds;
                state.pendingResumeSeekSeconds = 0;
                if (Number.isFinite(video.duration) && video.duration > 0 && desiredResume < video.duration - 0.25) {
                    try {
                        video.currentTime = desiredResume;
                        state.currentPositionSeconds = desiredResume;
                    } catch (err) {}
                } else {
                    state.currentPositionSeconds = desiredResume;
                }
            }
            if (state.playbackRate && video.playbackRate !== state.playbackRate) {
                try { video.playbackRate = state.playbackRate; } catch (err) {}
            }
            bindTextTrackEvents();
            syncActiveCaptionFromMedia();
            updatePlayerDomTime();
        });

        video.addEventListener('play', function () {
            state.isPlaying = true;
            state.isEnded = false;
            state.currentPositionSeconds = Number(video.currentTime || 0);
            updatePlayerDomTime();
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw && sw.session && !video.seeking) {
                state.lastTelemetrySentAtMs = Date.now();
                sendPlaybackHeartbeat(sw.session.session_id, video.currentTime, false, 'play');
            }
        });

        video.addEventListener('playing', function () {
            state.isPlaying = true;
            state.isBuffering = false;
            updatePlayerDomTime();
        });

        video.addEventListener('waiting', function () {
            // Buffering media must never manufacture playback coverage
            state.isBuffering = true;
            updatePlayerDomTime();
        });

        video.addEventListener('timeupdate', function () {
            state.currentPositionSeconds = Number(video.currentTime || 0);
            syncActiveCaptionFromMedia();
            updatePlayerDomTime();

            if (!video.paused && !video.seeking && !state.isBuffering) {
                const nowMs = Date.now();
                if (nowMs - state.lastTelemetrySentAtMs >= 2500) {
                    const sw = state.workspace && state.workspace.session_workspace;
                    if (sw && sw.session) {
                        state.lastTelemetrySentAtMs = nowMs;
                        sendPlaybackHeartbeat(sw.session.session_id, video.currentTime, false, 'playback');
                    }
                }
            }
        });

        video.addEventListener('pause', function () {
            state.isPlaying = false;
            state.currentPositionSeconds = Number(video.currentTime || 0);
            updatePlayerDomTime();
            if (!video.seeking && !video.ended) {
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    state.lastTelemetrySentAtMs = Date.now();
                    sendPlaybackHeartbeat(sw.session.session_id, video.currentTime, false, 'pause');
                }
            }
        });

        video.addEventListener('seeked', function () {
            state.currentPositionSeconds = Number(video.currentTime || 0);
            syncActiveCaptionFromMedia();
            updatePlayerDomTime();
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw && sw.session) {
                state.lastTelemetrySentAtMs = Date.now();
                sendPlaybackHeartbeat(sw.session.session_id, video.currentTime, true, 'seek');
            }
        });

        video.addEventListener('ratechange', function () {
            if (Number.isFinite(video.playbackRate) && video.playbackRate > 0) {
                state.playbackRate = Number(video.playbackRate);
                updatePlayerDomTime();
            }
        });

        video.addEventListener('ended', function () {
            state.isPlaying = false;
            state.isEnded = true;
            state.currentPositionSeconds = Number(video.currentTime || video.duration || state.currentPositionSeconds);
            updatePlayerDomTime();
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw && sw.session) {
                state.lastTelemetrySentAtMs = Date.now();
                sendPlaybackHeartbeat(sw.session.session_id, state.currentPositionSeconds, false, 'ended');
            }
        });

        video.addEventListener('error', function () {
            // Honest unavailable state on stream load error without pretending to play
            state.isPlaying = false;
            state.isBuffering = false;
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw) {
                sw.media_available = false;
                sw.media_unavailable_notice = 'The video stream could not be loaded. You can still review the lesson outline and complete the exercise below.';
                state.mountedStreamUrl = null;
                render();
            }
        });

        bindTextTrackEvents();
    }

    async function sendPlaybackHeartbeat(sessionId, positionSeconds, isSeeking, eventType) {
        if (!state.canEdit || !sessionId) return;
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.media_available) {
            return;
        }
        state.playbackSeq += 1;
        const effectiveEvent = eventType || (isSeeking ? 'seek' : 'playback');
        const res = await apiRequest('/playback', 'POST', {
            session_id: Number(sessionId),
            position_seconds: Math.floor(Number(positionSeconds) || 0),
            is_seeking: !!isSeeking,
            event: effectiveEvent,
            playback_rate: state.playbackRate,
            seq: state.playbackSeq,
        });
        if (res.ok && res.data && res.data.playback) {
            const pb = res.data.playback;
            if (state.workspace && state.workspace.session_workspace && state.workspace.session_workspace.session) {
                state.workspace.session_workspace.session.playback.resume_position_seconds = pb.resume_position_seconds;
                state.workspace.session_workspace.session.playback.resume_formatted = pb.resume_formatted;
                state.workspace.session_workspace.session.playback.has_resume = pb.resume_position_seconds > 0;
                state.workspace.session_workspace.session.playback.covered_seconds = pb.covered_seconds;
                const resumeBadge = document.getElementById('cnmSsWorkspaceResumeBadge');
                if (resumeBadge && pb.resume_formatted) {
                    resumeBadge.textContent = 'Resume at ' + pb.resume_formatted;
                }
            }
        }
    }

    /* =========================================================================
     * RENDER HELPERS
     * ========================================================================= */
    function renderTopTabs() {
        const mv = (state.workspace && state.workspace.methods_view) || {};
        const activeCount = Number(mv.active_count || 0);
        const isSessions = state.activeTab === 'sessions';
        const isMethods = state.activeTab === 'methods';

        return `
            <div class="cnm-ss-top-tabs" role="tablist" aria-label="Strategy Sessions views">
                <button type="button"
                        role="tab"
                        id="cnmSsTabSessions"
                        aria-selected="${isSessions ? 'true' : 'false'}"
                        class="cnm-ss-top-tab ${isSessions ? 'is-active' : ''}"
                        data-ss-action="switch-tab"
                        data-tab="sessions">
                    <span>Sessions</span>
                </button>
                <button type="button"
                        role="tab"
                        id="cnmSsTabMethods"
                        aria-selected="${isMethods ? 'true' : 'false'}"
                        class="cnm-ss-top-tab ${isMethods ? 'is-active' : ''}"
                        data-ss-action="switch-tab"
                        data-tab="methods">
                    <span>Methods I’m trying</span>
                    <span class="cnm-ss-tab-count">${activeCount}</span>
                </button>
            </div>
        `;
    }

    function renderAuthExpiredBanner() {
        if (!state.authExpiredBanner) return '';
        return `
            <div class="cnm-ss-card" id="cnmSsAuthExpiredBanner" role="alert" style="border-color:#F2B84B; margin-bottom:18px; background:rgba(242,184,75,0.1);">
                <div class="cnm-ss-eyebrow">SESSION EXPIRED</div>
                <div class="cnm-ss-card-title" style="font-size:16px;">Your login session expired while you were working</div>
                <p class="cnm-ss-card-copy" style="margin-bottom:12px;">
                    Your current exercise input is preserved in this page${state.exerciseLocalRecoverySaved ? ' and in local recovery storage' : ''}. Sign in again to finish saving to your workspace.
                </p>
                <a class="cnm-ss-btn cnm-ss-btn-primary" href="${escapeHtml(state.loginUrl)}">Sign in &amp; return</a>
            </div>
        `;
    }

    function renderHomeView() {
        const hv = (state.workspace && state.workspace.home_view) || {};
        const hasPublished = !!hv.has_published_sessions;
        const isFirstVisit = !!hv.is_first_visit;
        const continueLearning = hv.continue_learning || null;
        const startingPoint = hv.starting_point || null;
        const relevantList = Array.isArray(hv.relevant_to_week) ? hv.relevant_to_week : [];
        const categories = Array.isArray(hv.categories) ? hv.categories : ['All'];
        const allBrowse = Array.isArray(hv.browse_sessions) ? hv.browse_sessions : [];

        // Client-side filter for instant search & category switching
        const filteredSessions = allBrowse.filter(function (s) {
            if (state.selectedCategory && state.selectedCategory !== 'All') {
                if (String(s.category || '').toLowerCase() !== state.selectedCategory.toLowerCase()) {
                    return false;
                }
            }
            if (state.searchQuery && state.searchQuery.trim() !== '') {
                const q = state.searchQuery.trim().toLowerCase();
                const hay = [
                    s.title || '',
                    s.description || '',
                    s.category || '',
                    s.learning_outcome || '',
                    (s.exercise_spec && s.exercise_spec.title) || '',
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        let heroBlockHtml = '';
        if (!hasPublished) {
            const emptyCat = hv.empty_catalogue_state || {
                heading: 'No strategy sessions are published yet',
                copy: 'Your REFOCUS strategy lessons are being prepared. Your planner, focus blocks, and saved study records remain available.',
            };
            heroBlockHtml = `
                <section class="cnm-ss-state-card" id="cnmSsEmptyCatalogueCard">
                    <div class="cnm-ss-eyebrow">STARTING POINT</div>
                    <h2 class="cnm-ss-card-title">${escapeHtml(emptyCat.heading)}</h2>
                    <p class="cnm-ss-card-copy">${escapeHtml(emptyCat.copy)}</p>
                </section>
            `;
        } else if (continueLearning) {
            heroBlockHtml = `
                <section class="cnm-ss-continue-card" id="cnmSsContinueLearningCard" aria-label="Continue learning">
                    <div class="cnm-ss-continue-body">
                        <div class="cnm-ss-meta-pill-row">
                            <span class="cnm-ss-badge cnm-ss-badge-gold">Continue learning</span>
                            <span class="cnm-ss-badge">${escapeHtml(continueLearning.meta_line || continueLearning.category)}</span>
                            <span class="cnm-ss-badge cnm-ss-badge-blue" id="cnmSsContinueResumeBadge">${escapeHtml(continueLearning.resume_label)}</span>
                        </div>
                        <h2 class="cnm-ss-card-title">${escapeHtml(continueLearning.title)}</h2>
                        <p class="cnm-ss-card-copy">${escapeHtml(continueLearning.learning_outcome || '')}</p>
                    </div>
                    <div>
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-primary"
                                id="cnmSsContinueSessionBtn"
                                data-ss-action="open-session"
                                data-session-id="${Number(continueLearning.session_id)}">
                            ${escapeHtml(continueLearning.action_label || 'Continue session')}
                        </button>
                    </div>
                </section>
            `;
        } else if (isFirstVisit && startingPoint) {
            const intro = startingPoint.introductory_session || null;
            heroBlockHtml = `
                <section class="cnm-ss-starting-point-card" id="cnmSsStartingPointCard" aria-label="Start with your starting point">
                    <div class="cnm-ss-continue-body">
                        <div class="cnm-ss-eyebrow">FIRST VISIT GUIDANCE</div>
                        <h2 class="cnm-ss-card-title">${escapeHtml(startingPoint.heading || 'Start with your starting point')}</h2>
                        <p class="cnm-ss-card-copy" style="margin-bottom:${intro ? '10px' : '0'};">${escapeHtml(startingPoint.copy || '')}</p>
                        ${intro ? `
                            <div class="cnm-ss-meta-pill-row" style="margin-top:8px; margin-bottom:0;">
                                <span class="cnm-ss-badge cnm-ss-badge-gold">Recommended starting session</span>
                                <span class="cnm-ss-badge" id="cnmSsIntroSessionName">${escapeHtml(intro.title)}</span>
                                <span class="cnm-ss-badge">${escapeHtml(intro.meta_line || intro.category)}</span>
                            </div>
                        ` : ''}
                    </div>
                    ${intro && startingPoint.has_start_action ? `
                        <div>
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-primary"
                                    id="cnmSsStartIntroSessionBtn"
                                    data-ss-action="open-session"
                                    data-session-id="${Number(intro.session_id)}">
                                Start session
                            </button>
                        </div>
                    ` : ''}
                </section>
            `;
        }

        // Relevant to your week (omitted when empty or on first visit)
        let relevantHtml = '';
        if (relevantList.length > 0) {
            relevantHtml = `
                <section class="cnm-ss-section" id="cnmSsRelevantSection" aria-label="Relevant to your week">
                    <div class="cnm-ss-section-header">
                        <h2 class="cnm-ss-section-title">Relevant to your week</h2>
                        <span class="cnm-ss-section-note">Based on your saved REFOCUS activity</span>
                    </div>
                    <div class="cnm-ss-relevant-grid">
                        ${relevantList.map(function (item) {
                            return `
                                <article class="cnm-ss-relevant-card" data-session-id="${Number(item.session_id)}">
                                    <div>
                                        <div class="cnm-ss-meta-pill-row">
                                            <span class="cnm-ss-badge cnm-ss-badge-gold">${escapeHtml(item.evidence_badge || 'Relevant suggestion')}</span>
                                            <span class="cnm-ss-badge">${escapeHtml(item.meta_line || item.category)}</span>
                                        </div>
                                        <div class="cnm-ss-evidence-reason">${escapeHtml(item.reason_text)}</div>
                                        <h3 class="cnm-ss-card-title">${escapeHtml(item.title)}</h3>
                                        <p class="cnm-ss-card-copy">${escapeHtml(item.learning_outcome || '')}</p>
                                    </div>
                                    <div class="cnm-ss-session-card-footer">
                                        <span class="cnm-ss-section-note">${escapeHtml(item.duration_label || '')}</span>
                                        <button type="button"
                                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                                data-ss-action="open-session"
                                                data-session-id="${Number(item.session_id)}">
                                            ${escapeHtml(item.action_label || 'Open session')}
                                        </button>
                                    </div>
                                </article>
                            `;
                        }).join('')}
                    </div>
                </section>
            `;
        }

        // Browse sessions section
        let browseHtml = '';
        if (hasPublished) {
            browseHtml = `
                <section class="cnm-ss-section" id="cnmSsBrowseSection" aria-label="Browse sessions">
                    <div class="cnm-ss-section-header">
                        <h2 class="cnm-ss-section-title">Browse sessions</h2>
                        <span class="cnm-ss-section-note">${filteredSessions.length} ${filteredSessions.length === 1 ? 'session' : 'sessions'}</span>
                    </div>
                    <div class="cnm-ss-browse-controls">
                        <div class="cnm-ss-search-wrap">
                            <input type="search"
                                   id="cnmSsSearchInput"
                                   class="cnm-ss-search-input"
                                   placeholder="Search strategy sessions..."
                                   aria-label="Search strategy sessions"
                                   value="${escapeHtml(state.searchQuery)}">
                        </div>
                        <div class="cnm-ss-category-pills" role="group" aria-label="Filter by category">
                            ${categories.map(function (cat) {
                                const isActive = String(cat).toLowerCase() === String(state.selectedCategory).toLowerCase();
                                return `
                                    <button type="button"
                                            class="cnm-ss-cat-pill ${isActive ? 'is-active' : ''}"
                                            data-ss-action="filter-category"
                                            data-category="${escapeHtml(cat)}">
                                        ${escapeHtml(cat)}
                                    </button>
                                `;
                            }).join('')}
                        </div>
                    </div>
                    ${filteredSessions.length === 0 ? `
                        <div class="cnm-ss-state-card" id="cnmSsNoSearchResultsCard">
                            <h3 class="cnm-ss-card-title">No matching strategy sessions found</h3>
                            <p class="cnm-ss-card-copy" style="margin-bottom:12px;">
                                No published sessions match "${escapeHtml(state.searchQuery || state.selectedCategory)}". Try clearing your search or switching category filters.
                            </p>
                            <button type="button" class="cnm-ss-btn cnm-ss-btn-secondary" id="cnmSsClearSearchBtn" data-ss-action="clear-filters">
                                Clear filters
                            </button>
                        </div>
                    ` : `
                        <div class="cnm-ss-browse-grid" id="cnmSsBrowseGrid">
                            ${filteredSessions.map(function (sess) {
                                const pb = sess.playback || {};
                                const hasResume = !!pb.has_resume && Number(pb.resume_position_seconds) > 0;
                                return `
                                    <article class="cnm-ss-session-card" data-session-id="${Number(sess.session_id)}">
                                        <div>
                                            <div class="cnm-ss-meta-pill-row">
                                                <span class="cnm-ss-badge">${escapeHtml(sess.meta_line || sess.category)}</span>
                                                ${hasResume ? `<span class="cnm-ss-badge cnm-ss-badge-blue">Resume at ${escapeHtml(pb.resume_formatted)}</span>` : ''}
                                            </div>
                                            <h3 class="cnm-ss-card-title">${escapeHtml(sess.title)}</h3>
                                            <p class="cnm-ss-card-copy">${escapeHtml(sess.learning_outcome || sess.description || '')}</p>
                                        </div>
                                        <div class="cnm-ss-session-card-footer">
                                            <span class="cnm-ss-section-note">Exercise: ${escapeHtml((sess.exercise_spec && sess.exercise_spec.title) || 'Practical application')}</span>
                                            <button type="button"
                                                    class="cnm-ss-btn ${hasResume ? 'cnm-ss-btn-primary' : 'cnm-ss-btn-secondary'}"
                                                    data-ss-action="open-session"
                                                    data-session-id="${Number(sess.session_id)}">
                                                ${hasResume ? ('Resume at ' + escapeHtml(pb.resume_formatted)) : 'Open session'}
                                            </button>
                                        </div>
                                    </article>
                                `;
                            }).join('')}
                        </div>
                    `}
                </section>
            `;
        }

        return `
            <div class="cnm-ss-page-header">
                <div>
                    <div class="cnm-ss-eyebrow">REFOCUS &middot; STRATEGY SESSIONS</div>
                    <h1 class="cnm-ss-page-title">Strategy Sessions</h1>
                    <p class="cnm-ss-page-subtitle">Short practical lessons on study methods, planning, execution, and adjustment.</p>
                </div>
            </div>
            ${renderAuthExpiredBanner()}
            ${renderTopTabs()}
            ${heroBlockHtml}
            ${relevantHtml}
            ${browseHtml}
        `;
    }

    function renderProportionalCapacityBar(capacityObj) {
        // Default or actual proportional capacity bar:
        // Guarantee: If depicting "6h allocated out of 8h available", renders 75% (6 of 8 segments filled).
        const allocHours = capacityObj && capacityObj.allocated_hours_formatted !== undefined
            ? capacityObj.allocated_hours_formatted
            : '6';
        const availHours = capacityObj && capacityObj.available_hours_formatted !== undefined
            ? capacityObj.available_hours_formatted
            : '8';
        const pct = capacityObj && capacityObj.percent_allocated !== undefined
            ? Number(capacityObj.percent_allocated)
            : 75;
        const totalSegs = capacityObj && capacityObj.total_segments
            ? Number(capacityObj.total_segments)
            : 8;
        const filledSegs = capacityObj && capacityObj.filled_segments !== undefined
            ? Number(capacityObj.filled_segments)
            : 6;

        const segs = [];
        for (let i = 0; i < totalSegs; i++) {
            segs.push(`<div class="cnm-ss-segment ${i < filledSegs ? 'is-filled' : ''}" data-seg-index="${i}"></div>`);
        }

        return `
            <div class="cnm-ss-capacity-visual" data-allocated-hours="${escapeHtml(allocHours)}" data-available-hours="${escapeHtml(availHours)}" data-percent="${pct}">
                <div class="cnm-ss-capacity-header">
                    <span>${escapeHtml(allocHours)}h allocated out of ${escapeHtml(availHours)}h available</span>
                    <span class="cnm-ss-capacity-pct">${pct}%</span>
                </div>
                <div class="cnm-ss-segment-bar" style="grid-template-columns: repeat(${totalSegs}, 1fr);" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
                    ${segs.join('')}
                </div>
            </div>
        `;
    }

    function renderStorageWarningBanner() {
        if (!state.storageFailureWarning) return '';
        return `
            <div class="cnm-ss-card" id="cnmSsStorageFailureBanner" role="status" style="border-color:#F2B84B; margin-bottom:14px; background:rgba(242,184,75,0.08);">
                <div class="cnm-ss-eyebrow">BROWSER RECOVERY NOTICE</div>
                <p class="cnm-ss-card-copy" style="margin:0;">
                    Local browser recovery storage is full or unavailable. Your input remains active in this tab — please save directly to the server before closing the page.
                </p>
            </div>
        `;
    }

    function renderSessionWorkspaceView() {
        const sw = state.workspace && state.workspace.session_workspace;
        const sessErr = state.workspace && state.workspace.session_error;

        if (sessErr && !sw) {
            return `
                <button type="button" class="cnm-ss-back-link" data-ss-action="back-to-home">
                    &larr; Back to Strategy Sessions
                </button>
                <section class="cnm-ss-state-card" id="cnmSsSessionErrorCard" role="alert">
                    <div class="cnm-ss-eyebrow">SESSION UNAVAILABLE</div>
                    <h1 class="cnm-ss-page-title">This strategy session is not available</h1>
                    <p class="cnm-ss-card-copy" style="margin-bottom:14px;">${escapeHtml(sessErr.message || 'Session could not be loaded.')}</p>
                    <button type="button" class="cnm-ss-btn cnm-ss-btn-secondary" data-ss-action="back-to-home">
                        &larr; Return to Strategy Sessions
                    </button>
                </section>
            `;
        }

        const sess = sw.session || {};
        const durationSec = getEffectiveDurationSeconds() || (Number(sess.duration_seconds) > 0 ? Number(sess.duration_seconds) : 0);
        const chapters = Array.isArray(sess.chapters) ? sess.chapters : [];
        const supplements = Array.isArray(sess.supplements) ? sess.supplements : [];
        const exSpec = sess.exercise_spec || {};
        const appMode = exSpec.application_mode || 'standalone_method';
        const availableTasks = Array.isArray(sw.available_tasks) ? sw.available_tasks : [];
        const bookmarks = Array.isArray(sw.bookmarks) ? sw.bookmarks : [];
        const doubts = Array.isArray(sw.doubts) ? sw.doubts : [];
        const app = sw.application || null;
        const isMobileViewport = window.innerWidth <= 960;
        const playbackSession = sw.playback_session || null;
        const streamUrl = (sw.media_available && playbackSession && playbackSession.stream_url) ? String(playbackSession.stream_url) : '';
        const captionsTrackUrl = (playbackSession && playbackSession.captions_track_url)
            ? String(playbackSession.captions_track_url)
            : ((sess.captions && sess.captions.track_url) ? String(sess.captions.track_url) : '');
        const mediaAvailable = !!(sw.media_available && streamUrl !== '');

        // Teaching stage capacity example (6h allocated out of 8h available = 75%)
        const stageCap = (sess.stage_capacity_example && Number(sess.stage_capacity_example.allocated_minutes) > 0)
            ? sess.stage_capacity_example
            : {
                allocated_hours_formatted: '6',
                available_hours_formatted: '8',
                percent_allocated: 75,
                total_segments: 8,
                filled_segments: 6,
            };

        // Determine active chapter based on currentPositionSeconds
        let activeChapterIdx = 0;
        for (let i = 0; i < chapters.length; i++) {
            if (state.currentPositionSeconds >= Number(chapters[i].timestamp_seconds || 0)) {
                activeChapterIdx = i;
            }
        }

        // Save status pill
        let savePillHtml = '';
        if (state.exerciseSaveState === 'saving') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-saving" id="cnmSsSaveStatusPill">Saving...</span>`;
        } else if (state.exerciseSaveState === 'saved') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-saved" id="cnmSsSaveStatusPill">${escapeHtml(state.exerciseStatusMessage || 'Draft saved')}</span>`;
        } else if (state.exerciseSaveState === 'failed') {
            const failBase = state.exerciseStatusMessage || 'Couldn’t save';
            const recoverySuffix = state.exerciseLocalRecoverySaved && !failBase.includes('Saved in browser recovery')
                ? ' · Saved in browser recovery'
                : '';
            savePillHtml = `
                <span class="cnm-ss-save-status-pill is-failed" id="cnmSsSaveStatusPill">
                    ${escapeHtml(failBase + recoverySuffix)}
                </span>
            `;
        } else if (state.exerciseSaveState === 'unsaved') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-unsaved" id="cnmSsSaveStatusPill">${escapeHtml(state.exerciseStatusMessage || 'Unsaved changes')}</span>`;
        }

        const allowTaskSelector = exSpec.supports_task_selector !== false && appMode !== 'standalone_method';
        const allowExistingTasks = appMode === 'edit_or_create_task' || appMode === 'edit_existing_task';
        const allowCreateNewTask = appMode === 'edit_or_create_task' || appMode === 'create_task';
        const hasTaskSelected = allowTaskSelector && state.exerciseTaskSelect !== '' && state.exerciseTaskSelect !== '__none__';

        return `
            <button type="button" class="cnm-ss-back-link" id="cnmSsBackToHomeBtn" data-ss-action="back-to-home">
                &larr; Strategy Sessions
            </button>

            <div class="cnm-ss-page-header" id="cnmSsWorkspaceHeaderRegion">
                <div>
                    <div class="cnm-ss-eyebrow">REFOCUS &middot; STRATEGY SESSIONS</div>
                    <h1 class="cnm-ss-page-title" id="cnmSsWorkspaceTitle">${escapeHtml(sess.title)}</h1>
                    <div class="cnm-ss-meta-pill-row" style="margin-top:6px; margin-bottom:0;">
                        <span class="cnm-ss-badge">${escapeHtml(sess.meta_line || sess.category)}</span>
                        <span class="cnm-ss-badge">v${Number(sess.content_version || 1)}.${Number(sess.exercise_version || 1)}</span>
                        ${sess.playback && sess.playback.has_resume ? `
                            <span class="cnm-ss-badge cnm-ss-badge-blue" id="cnmSsWorkspaceResumeBadge">
                                Resume at ${escapeHtml(sess.playback.resume_formatted)}
                            </span>
                        ` : ''}
                    </div>
                </div>
            </div>

            ${renderAuthExpiredBanner()}
            ${renderStorageWarningBanner()}

            <div class="cnm-ss-workspace-top-grid">
                <!-- Left/Top: True 16:9 Teaching Stage + External Controls -->
                <div class="cnm-ss-player-column" id="cnmSsPlayerColumn" data-session-id="${Number(sess.session_id)}" data-stream-url="${escapeHtml(streamUrl)}">
                    <div class="cnm-ss-video-stage" id="cnmSsVideoStage">
                        ${!mediaAvailable ? `
                            <div class="cnm-ss-stage-slide" id="cnmSsMediaUnavailableBanner" style="border-color:#F2B84B;">
                                <div class="cnm-ss-stage-slide-eyebrow">VIDEO STREAM STATUS</div>
                                <div class="cnm-ss-stage-slide-title">Media stream unavailable</div>
                                <p class="cnm-ss-card-copy" style="margin-bottom:12px;">
                                    ${escapeHtml(sw.media_unavailable_notice || 'Video stream is currently unavailable. You can still review the outline and complete the exercise below.')}
                                </p>
                                ${renderProportionalCapacityBar(stageCap)}
                            </div>
                        ` : `
                            <video id="cnmSsVideoElement"
                                   class="cnm-ss-video-element"
                                   playsinline
                                   preload="metadata"
                                   src="${escapeHtml(streamUrl)}">
                                ${sess.captions_available && captionsTrackUrl ? `
                                    <track id="cnmSsCaptionTrack"
                                           kind="captions"
                                           srclang="${escapeHtml((sess.captions && sess.captions.language) || 'en')}"
                                           label="${escapeHtml((sess.captions && sess.captions.label) || 'English')}"
                                           src="${escapeHtml(captionsTrackUrl)}">
                                ` : ''}
                            </video>
                            <div class="cnm-ss-caption-banner"
                                 id="cnmSsCaptionBanner"
                                 style="display:${sess.captions_available && state.captionsEnabled && state.activeCaptionCueText ? 'block' : 'none'};">${escapeHtml(state.activeCaptionCueText)}</div>
                        `}
                    </div>

                    <!-- Controls strictly outside the 16:9 teaching stage -->
                    <div class="cnm-ss-player-controls" id="cnmSsPlayerControls" role="region" aria-label="Session playback controls">
                        <div class="cnm-ss-scrubber-row">
                            <input type="range"
                                   id="cnmSsScrubber"
                                   class="cnm-ss-scrubber"
                                   min="0"
                                   max="${durationSec > 0 ? durationSec : 100}"
                                   step="1"
                                   aria-label="Seek video timeline"
                                   ${!mediaAvailable ? 'disabled' : ''}
                                   value="${Math.floor(state.currentPositionSeconds)}">
                            <span class="cnm-ss-time-readout" id="cnmSsTimeReadout">
                                ${formatMmSs(state.currentPositionSeconds)} / ${formatMmSs(durationSec)}
                            </span>
                        </div>
                        <div class="cnm-ss-control-buttons-row">
                            <div class="cnm-ss-control-left">
                                <button type="button"
                                        class="cnm-ss-ctrl-btn"
                                        id="cnmSsPlayPauseBtn"
                                        ${!mediaAvailable ? 'disabled' : ''}
                                        data-ss-action="toggle-play">
                                    ${state.isPlaying ? 'Pause' : 'Play'}
                                </button>
                                <select id="cnmSsSpeedSelect"
                                        class="cnm-ss-ctrl-select"
                                        aria-label="Playback speed"
                                        ${!mediaAvailable ? 'disabled' : ''}>
                                    <option value="1" ${state.playbackRate === 1 ? 'selected' : ''}>1x</option>
                                    <option value="1.25" ${state.playbackRate === 1.25 ? 'selected' : ''}>1.25x</option>
                                    <option value="1.5" ${state.playbackRate === 1.5 ? 'selected' : ''}>1.5x</option>
                                </select>
                                ${sess.captions_available ? `
                                    <button type="button"
                                            class="cnm-ss-ctrl-btn ${state.captionsEnabled ? 'is-active' : ''}"
                                            id="cnmSsCaptionsBtn"
                                            aria-pressed="${state.captionsEnabled ? 'true' : 'false'}"
                                            data-ss-action="toggle-captions">
                                        CC ${state.captionsEnabled ? 'On' : 'Off'}
                                    </button>
                                ` : ''}
                            </div>
                            <div class="cnm-ss-control-right">
                                <button type="button"
                                        class="cnm-ss-ctrl-btn"
                                        id="cnmSsFullscreenBtn"
                                        data-ss-action="toggle-fullscreen">
                                    Fullscreen
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right/Collapsed on mobile: Compact Authored Outline -->
                <aside class="cnm-ss-outline-card" id="cnmSsOutlineCard" aria-label="Lesson outline">
                    <details ${isMobileViewport ? '' : 'open'} id="cnmSsOutlineDetails">
                        <summary class="cnm-ss-outline-toggle">
                            <span>${isMobileViewport ? 'Lesson outline' : 'Chapters'}</span>
                            <span class="cnm-ss-section-note">${chapters.length} ${chapters.length === 1 ? 'part' : 'parts'}</span>
                        </summary>
                        ${chapters.length === 0 ? `
                            <p class="cnm-ss-card-copy" style="margin-top:10px;">No chapter markers authored for this session.</p>
                        ` : `
                            <ul class="cnm-ss-chapter-list">
                                ${chapters.map(function (ch, idx) {
                                    const isCurrent = idx === activeChapterIdx;
                                    return `
                                        <li>
                                            <button type="button"
                                                    class="cnm-ss-chapter-btn ${isCurrent ? 'is-active' : ''}"
                                                    data-ss-action="seek-chapter"
                                                    data-timestamp="${Number(ch.timestamp_seconds || 0)}">
                                                <span>${escapeHtml(ch.title)}</span>
                                                <span class="cnm-ss-chapter-time">${escapeHtml(ch.formatted_time || formatMmSs(ch.timestamp_seconds || 0))}</span>
                                            </button>
                                        </li>
                                    `;
                                }).join('')}
                            </ul>
                        `}
                    </details>
                </aside>
            </div>

            <div id="cnmSsDynamicRegionsWrap">
                ${renderSessionDynamicRegions(sw)}
            </div>
        `;
    }

    function renderSessionDynamicRegions(sw) {
        const sess = sw.session || {};
        const supplements = Array.isArray(sess.supplements) ? sess.supplements : [];
        const exSpec = sess.exercise_spec || {};
        const appMode = exSpec.application_mode || 'standalone_method';
        const availableTasks = Array.isArray(sw.available_tasks) ? sw.available_tasks : [];
        const bookmarks = Array.isArray(sw.bookmarks) ? sw.bookmarks : [];
        const doubts = Array.isArray(sw.doubts) ? sw.doubts : [];
        const app = sw.application || null;

        const allowTaskSelector = exSpec.supports_task_selector !== false && appMode !== 'standalone_method';
        const allowExistingTasks = appMode === 'edit_or_create_task' || appMode === 'edit_existing_task';
        const allowCreateNewTask = appMode === 'edit_or_create_task' || appMode === 'create_task';
        const hasTaskSelected = allowTaskSelector && state.exerciseTaskSelect !== '' && state.exerciseTaskSelect !== '__none__';

        let savePillHtml = '';
        if (state.exerciseSaveState === 'saving') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-saving" id="cnmSsSaveStatusPill">Saving...</span>`;
        } else if (state.exerciseSaveState === 'saved') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-saved" id="cnmSsSaveStatusPill">${escapeHtml(state.exerciseStatusMessage || 'Draft saved')}</span>`;
        } else if (state.exerciseSaveState === 'failed') {
            const failBase = state.exerciseStatusMessage || 'Couldn’t save';
            const recoverySuffix = state.exerciseLocalRecoverySaved && !failBase.includes('Saved in browser recovery')
                ? ' · Saved in browser recovery'
                : '';
            savePillHtml = `
                <span class="cnm-ss-save-status-pill is-failed" id="cnmSsSaveStatusPill">
                    ${escapeHtml(failBase + recoverySuffix)}
                </span>
            `;
        } else if (state.exerciseSaveState === 'unsaved') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-unsaved" id="cnmSsSaveStatusPill">${escapeHtml(state.exerciseStatusMessage || 'Unsaved changes')}</span>`;
        }

        return `
            <!-- Contextual Timestamp Tools: Ask about mm:ss | Save moment -->
            ${state.canEdit ? `
                <div class="cnm-ss-context-tools-bar" id="cnmSsContextToolsBar">
                    <span class="cnm-ss-section-note">Capture a moment or question at the current timestamp without losing your place:</span>
                    <div class="cnm-ss-context-actions">
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                id="cnmSsOpenDoubtBtn"
                                data-ss-action="open-context-tool"
                                data-tool="doubt">
                            Ask about ${formatMmSs(state.activeContextTool === 'doubt' ? state.capturedTimestampSeconds : state.currentPositionSeconds)}
                        </button>
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                id="cnmSsOpenBookmarkBtn"
                                data-ss-action="open-context-tool"
                                data-tool="bookmark">
                            Save moment (${formatMmSs(state.activeContextTool === 'bookmark' ? state.capturedTimestampSeconds : state.currentPositionSeconds)})
                        </button>
                    </div>
                </div>
            ` : ''}

            ${renderContextToolDrawer(sess.session_id)}

            <!-- Below Teaching Tabs: Apply the method | Notes & downloads -->
            <div class="cnm-ss-workspace-tabs" role="tablist" aria-label="Session application and notes">
                <button type="button"
                        role="tab"
                        id="cnmSsWorkspaceTabApply"
                        aria-selected="${state.workspaceBottomTab === 'apply' ? 'true' : 'false'}"
                        class="cnm-ss-workspace-tab ${state.workspaceBottomTab === 'apply' ? 'is-active' : ''}"
                        data-ss-action="switch-workspace-tab"
                        data-wtab="apply">
                    Apply the method
                </button>
                <button type="button"
                        role="tab"
                        id="cnmSsWorkspaceTabNotes"
                        aria-selected="${state.workspaceBottomTab === 'notes' ? 'true' : 'false'}"
                        class="cnm-ss-workspace-tab ${state.workspaceBottomTab === 'notes' ? 'is-active' : ''}"
                        data-ss-action="switch-workspace-tab"
                        data-wtab="notes">
                    Notes &amp; downloads
                </button>
            </div>

            ${state.workspaceBottomTab === 'apply' ? `
                <section class="cnm-ss-exercise-card" id="cnmSsExerciseCard" aria-label="Apply the method exercise">
                    <div class="cnm-ss-meta-pill-row">
                        <span class="cnm-ss-badge cnm-ss-badge-gold">Practical Exercise</span>
                        ${app && app.application_status ? `<span class="cnm-ss-badge">${escapeHtml(app.status_badge || 'Saved')}</span>` : ''}
                    </div>
                    <h2 class="cnm-ss-card-title" id="cnmSsExerciseTitle">${escapeHtml(exSpec.title || 'Apply this method to your week')}</h2>
                    <p class="cnm-ss-card-copy" style="margin-bottom:18px;">
                        ${escapeHtml(exSpec.prompt || 'Choose one task from your week and write a focused first step.')}
                    </p>

                    ${state.draftConflictRecoveryChoice ? `
                        <div class="cnm-ss-card" id="cnmSsDraftVersionConflictBanner" role="alert" style="border-color:#F2B84B; margin-bottom:16px; background:rgba(242,184,75,0.08);">
                            <div class="cnm-ss-eyebrow">RECOVERY CHOICE REQUIRED</div>
                            <div class="cnm-ss-card-title" style="font-size:15px;">
                                ${state.draftConflictRecoveryChoice.is_server_newer
                                    ? 'A newer version was saved on the server (v' + Number(state.draftConflictRecoveryChoice.server_version) + ') than your local browser draft'
                                    : 'An unsaved browser draft differs from your saved server record'}
                            </div>
                            <p class="cnm-ss-card-copy" style="margin-bottom:10px;">
                                Browser draft text: "${escapeHtml(state.draftConflictRecoveryChoice.draft.action_text || '')}"
                            </p>
                            <div class="cnm-ss-exercise-btn-group">
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-primary"
                                        id="cnmSsKeepServerDraftBtn"
                                        data-ss-action="keep-server-draft">
                                    Keep server version
                                </button>
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-secondary"
                                        id="cnmSsRestoreBrowserDraftBtn"
                                        data-ss-action="restore-browser-draft">
                                    Restore browser draft
                                </button>
                            </div>
                        </div>
                    ` : ''}

                    ${state.pendingExerciseEnvelope && state.pendingExerciseEditedConflict ? `
                        <div class="cnm-ss-card" id="cnmSsPendingExerciseReconcileBanner" role="alert" style="border-color:#F2B84B; margin-bottom:16px; background:rgba(242,184,75,0.08);">
                            <div class="cnm-ss-eyebrow">PENDING SAVE RECONCILIATION</div>
                            <p class="cnm-ss-card-copy" style="margin-bottom:10px;">
                                An earlier save request (${escapeHtml(state.pendingExerciseEnvelope.action_id)}) did not confirm its response before you edited this exercise. Choose whether to retry the original request first or reconcile and save your edited text as a new revision:
                            </p>
                            <div class="cnm-ss-exercise-btn-group">
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-secondary"
                                        id="cnmSsRetryOriginalExerciseBtn"
                                        data-ss-action="retry-original-exercise">
                                    Retry original save
                                </button>
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-primary"
                                        id="cnmSsReconcileEditedExerciseBtn"
                                        data-ss-action="reconcile-edited-exercise">
                                    Reconcile &amp; save edited exercise
                                </button>
                            </div>
                        </div>
                    ` : ''}

                    ${state.isParentView ? `
                        <div class="cnm-ss-method-action-box">
                            Parent read-only view: student exercise drafts and personal reflections are private unless explicitly shared.
                        </div>
                    ` : `
                        ${allowTaskSelector ? `
                            <div class="cnm-ss-field-group">
                                <label class="cnm-ss-label" for="cnmSsTaskSelect">Task from your plan</label>
                                <select id="cnmSsTaskSelect" class="cnm-ss-select">
                                    ${appMode !== 'create_task' ? `
                                        <option value="__none__" ${state.exerciseTaskSelect === '__none__' || state.exerciseTaskSelect === '' ? 'selected' : ''}>
                                            No linked planner task (save method without scheduling)
                                        </option>
                                    ` : ''}
                                    ${allowExistingTasks ? availableTasks.map(function (t) {
                                        const isSel = String(state.exerciseTaskSelect) === String(t.task_id);
                                        return `<option value="${escapeHtml(t.task_id)}" ${isSel ? 'selected' : ''}>${escapeHtml(t.display_label)}</option>`;
                                    }).join('') : ''}
                                    ${allowCreateNewTask ? `
                                        <option value="__create_new__" ${state.exerciseTaskSelect === '__create_new__' ? 'selected' : ''}>
                                            + Create a new planner task from this exercise
                                        </option>
                                    ` : ''}
                                </select>
                            </div>
                        ` : ''}

                        <div class="cnm-ss-field-group">
                            <label class="cnm-ss-label" for="cnmSsActionText">
                                ${escapeHtml(exSpec.action_label || 'Proposed action')}
                            </label>
                            <textarea id="cnmSsActionText"
                                      class="cnm-ss-textarea"
                                      placeholder="${escapeHtml(exSpec.action_placeholder || '25 min · Torque & angular momentum basics (10 PYQs)')}">${escapeHtml(state.exerciseActionText)}</textarea>
                        </div>

                        ${hasTaskSelected ? `
                            <div class="cnm-ss-comparison-grid" style="margin-bottom:14px;">
                                <div class="cnm-ss-field-group" style="margin-bottom:0;">
                                    <label class="cnm-ss-label" for="cnmSsProposedDurationInput">Proposed duration (5–480 min, optional)</label>
                                    <input type="number"
                                           id="cnmSsProposedDurationInput"
                                           class="cnm-ss-input"
                                           min="5"
                                           max="480"
                                           placeholder="${escapeHtml(String(exSpec.default_proposed_duration || '25'))}"
                                           value="${escapeHtml(state.exerciseProposedDuration)}">
                                </div>
                                <div class="cnm-ss-field-group" style="margin-bottom:0;">
                                    <label class="cnm-ss-label" for="cnmSsProposedDateInput">Target date (optional)</label>
                                    <input type="date"
                                           id="cnmSsProposedDateInput"
                                           class="cnm-ss-input"
                                           value="${escapeHtml(state.exerciseProposedDate)}">
                                </div>
                            </div>
                        ` : ''}

                        <div class="cnm-ss-exercise-actions-row">
                            <div class="cnm-ss-exercise-btn-group">
                                ${hasTaskSelected ? `
                                    <button type="button"
                                            class="cnm-ss-btn cnm-ss-btn-primary"
                                            id="cnmSsReviewTaskChangeBtn"
                                            data-ss-action="open-review-task-change">
                                        Review task change
                                    </button>
                                ` : `
                                    <button type="button"
                                            class="cnm-ss-btn cnm-ss-btn-primary"
                                            id="cnmSsSaveApplicationBtn"
                                            data-ss-action="save-exercise"
                                            data-save-mode="saved">
                                        Save application
                                    </button>
                                `}
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-secondary"
                                        id="cnmSsSaveDraftBtn"
                                        data-ss-action="save-exercise"
                                        data-save-mode="draft">
                                    Save exercise draft
                                </button>
                                ${state.exerciseSaveState === 'failed' ? `
                                    <button type="button"
                                            class="cnm-ss-btn cnm-ss-btn-secondary"
                                            id="cnmSsRetrySaveExerciseBtn"
                                            data-ss-action="retry-save-exercise">
                                        Retry save
                                    </button>
                                ` : ''}
                            </div>
                            <div id="cnmSsSaveStatusWrap">
                                ${savePillHtml}
                            </div>
                        </div>

                        <div class="cnm-ss-honesty-notes">
                            <span>${escapeHtml(sw.watching_honesty_note || 'Watching does not mark the method as tried.')}</span>
                            <span>${escapeHtml(sw.plan_confirm_note || 'Your plan changes only after you confirm.')}</span>
                            <span>${escapeHtml(sw.privacy_notice || 'Private unless you choose to share.')}</span>
                        </div>
                    `}
                </section>
            ` : `
                <section class="cnm-ss-card" id="cnmSsNotesCard" aria-label="Notes and downloads">
                    <h2 class="cnm-ss-card-title">Notes &amp; downloads</h2>
                    ${sess.description ? `<p class="cnm-ss-card-copy" style="margin-bottom:14px;">${escapeHtml(sess.description)}</p>` : ''}
                    ${supplements.length === 0 ? `
                        <p class="cnm-ss-card-copy">No supplemental downloads attached to this session.</p>
                    ` : `
                        <ul class="cnm-ss-chapter-list" style="margin-bottom:18px;">
                            ${supplements.map(function (sup) {
                                return `
                                    <li class="cnm-ss-chapter-btn">
                                        <span>${escapeHtml(sup.title)} (${escapeHtml(sup.type || 'Guide')})</span>
                                        ${sup.url ? `<a class="cnm-ss-btn cnm-ss-btn-secondary" href="${escapeHtml(sup.url)}" target="_blank" rel="noopener">Download</a>` : '<span class="cnm-ss-section-note">Reference</span>'}
                                    </li>
                                `;
                            }).join('')}
                        </ul>
                    `}

                    ${!state.isParentView ? `
                        <div style="margin-top:16px; padding-top:14px; border-top:1px solid #1E2D45;">
                            <h3 class="cnm-ss-card-title" style="font-size:15px;">Saved moments (${bookmarks.length}) &amp; Questions (${doubts.length})</h3>
                            ${bookmarks.length === 0 && doubts.length === 0 ? `
                                <p class="cnm-ss-card-copy">Moments and questions you save while watching will appear here.</p>
                            ` : `
                                <ul class="cnm-ss-chapter-list">
                                    ${bookmarks.map(function (bm) {
                                        return `
                                            <li class="cnm-ss-chapter-btn" data-ss-action="seek-chapter" data-timestamp="${Number(bm.timestamp_seconds)}">
                                                <span>Saved moment: ${escapeHtml(bm.title)}${bm.note ? ' — ' + escapeHtml(bm.note) : ''}</span>
                                                <span class="cnm-ss-chapter-time">${escapeHtml(bm.formatted_time)}</span>
                                            </li>
                                        `;
                                    }).join('')}
                                    ${doubts.map(function (dt) {
                                        return `
                                            <li class="cnm-ss-chapter-btn">
                                                <span>Question: ${escapeHtml(dt.content)}</span>
                                                <span class="cnm-ss-chapter-time">${escapeHtml(dt.formatted_time || '00:00')}</span>
                                            </li>
                                        `;
                                    }).join('')}
                                </ul>
                            `}
                        </div>
                    ` : ''}
                </section>
            `}

            ${renderReviewTaskChangeModal()}
        `;
    }

    function renderContextToolDrawer(sessionId) {
        if (!state.activeContextTool || !state.canEdit) return '';
        const tsFormatted = formatMmSs(state.capturedTimestampSeconds);

        if (state.activeContextTool === 'bookmark') {
            return `
                <div class="cnm-ss-context-drawer" id="cnmSsBookmarkDrawer" role="region" aria-label="Save timestamped moment">
                    <div class="cnm-ss-meta-pill-row">
                        <span class="cnm-ss-badge cnm-ss-badge-gold">Save moment at ${tsFormatted}</span>
                    </div>
                    <div class="cnm-ss-field-group">
                        <label class="cnm-ss-label" for="cnmSsBookmarkTitle">Moment label</label>
                        <input type="text"
                               id="cnmSsBookmarkTitle"
                               class="cnm-ss-input"
                               placeholder="Key step at ${tsFormatted}"
                               value="${escapeHtml(state.bookmarkTitleInput)}">
                    </div>
                    <div class="cnm-ss-field-group">
                        <label class="cnm-ss-label" for="cnmSsBookmarkNote">Optional note</label>
                        <input type="text"
                               id="cnmSsBookmarkNote"
                               class="cnm-ss-input"
                               placeholder="Why this moment matters for your plan"
                               value="${escapeHtml(state.bookmarkNoteInput)}">
                    </div>
                    ${state.contextErrorMsg ? `<p class="cnm-ss-card-copy" id="cnmSsBookmarkErrorMsg" style="color:#F87171; margin-bottom:10px;">${escapeHtml(state.contextErrorMsg)}</p>` : ''}
                    <div class="cnm-ss-exercise-btn-group">
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-primary"
                                id="cnmSsSubmitBookmarkBtn"
                                data-ss-action="submit-bookmark"
                                data-session-id="${Number(sessionId)}">
                            ${state.contextSaveState === 'failed' ? 'Retry saving moment' : 'Save moment'}
                        </button>
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-ghost"
                                data-ss-action="close-context-tool">
                            Cancel
                        </button>
                    </div>
                </div>
            `;
        }

        return `
            <div class="cnm-ss-context-drawer" id="cnmSsDoubtDrawer" role="region" aria-label="Ask about timestamp">
                <div class="cnm-ss-meta-pill-row">
                    <span class="cnm-ss-badge cnm-ss-badge-gold">Ask about ${tsFormatted}</span>
                </div>
                <div class="cnm-ss-field-group">
                    <label class="cnm-ss-label" for="cnmSsDoubtQuestion">Your question about ${tsFormatted}</label>
                    <textarea id="cnmSsDoubtQuestion"
                              class="cnm-ss-textarea"
                              placeholder="How should I apply this step if my chapter takes more than 2 blocks?">${escapeHtml(state.doubtQuestionInput)}</textarea>
                </div>
                ${state.contextErrorMsg ? `<p class="cnm-ss-card-copy" id="cnmSsDoubtErrorMsg" style="color:#F87171; margin-bottom:10px;">${escapeHtml(state.contextErrorMsg)}</p>` : ''}
                <div class="cnm-ss-exercise-btn-group">
                    <button type="button"
                            class="cnm-ss-btn cnm-ss-btn-primary"
                            id="cnmSsSubmitDoubtBtn"
                            data-ss-action="submit-doubt"
                            data-session-id="${Number(sessionId)}">
                        ${state.contextSaveState === 'failed' ? 'Retry sending question' : 'Submit question'}
                    </button>
                    <button type="button"
                            class="cnm-ss-btn cnm-ss-btn-ghost"
                            data-ss-action="close-context-tool">
                        Cancel
                    </button>
                </div>
            </div>
        `;
    }

    function renderReviewTaskChangeModal() {
        if (!state.reviewModalOpen || !state.reviewComparison) return '';
        const comp = state.reviewComparison;
        const isEdit = comp.mode === 'edit_task';
        const cur = comp.current || null;
        const prop = comp.proposed || {};
        const capAfter = comp.capacity_after || null;

        return `
            <div class="cnm-ss-modal-backdrop" id="cnmSsReviewTaskModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="cnmSsReviewModalTitle">
                <div class="cnm-ss-modal" id="cnmSsReviewTaskModal">
                    <div class="cnm-ss-eyebrow">PLANNER HANDOFF PREVIEW</div>
                    <h2 class="cnm-ss-card-title" id="cnmSsReviewModalTitle" style="font-size:20px;">Review task change</h2>
                    <p class="cnm-ss-card-copy" style="margin-bottom:14px;">
                        Your study plan in Weekly Planner will update only after you confirm below.
                    </p>

                    ${state.reviewConflictBanner ? `
                        <div class="cnm-ss-evidence-reason" id="cnmSsReviewConflictBanner" role="alert" style="margin-bottom:14px;">
                            ${escapeHtml(state.reviewConflictBanner)}
                        </div>
                    ` : ''}

                    ${!comp.task_available ? `
                        <div class="cnm-ss-state-card" style="margin-bottom:16px;">
                            <p class="cnm-ss-card-copy">${escapeHtml(comp.unavailable_note || 'The selected task is no longer available in your planner.')}</p>
                        </div>
                    ` : `
                        <div class="cnm-ss-comparison-grid">
                            <div class="cnm-ss-comparison-col" id="cnmSsCompareCurrentCol">
                                <div class="cnm-ss-eyebrow" style="color:#94A3B8;">CURRENT IN PLANNER</div>
                                ${isEdit && cur ? `
                                    <div class="cnm-ss-card-title" style="font-size:15px;">${escapeHtml(cur.subject)} &mdash; ${escapeHtml(cur.title)}</div>
                                    <p class="cnm-ss-card-copy" style="margin-top:6px;">
                                        Duration: <strong>${escapeHtml(cur.duration_label)}</strong><br>
                                        Schedule: <strong>${escapeHtml(cur.date_formatted || 'Unscheduled')}</strong>
                                    </p>
                                ` : `
                                    <div class="cnm-ss-card-title" style="font-size:15px;">New planner task</div>
                                    <p class="cnm-ss-card-copy" style="margin-top:6px;">No existing task will be overwritten.</p>
                                `}
                            </div>
                            <div class="cnm-ss-comparison-col is-proposed" id="cnmSsCompareProposedCol">
                                <div class="cnm-ss-eyebrow" style="color:#CBD5E1;">PROPOSED CHANGE</div>
                                <div class="cnm-ss-card-title" style="font-size:15px;" id="cnmSsCompareProposedTitle">${escapeHtml(prop.title || prop.action_step || '')}</div>
                                ${prop.preserved_title_notice ? `
                                    <p class="cnm-ss-card-copy" id="cnmSsPreservedCompletedNotice" style="margin-top:4px; color:#F2B84B; font-size:12px;">
                                        ${escapeHtml(prop.preserved_title_notice)}
                                    </p>
                                ` : ''}
                                <p class="cnm-ss-card-copy" style="margin-top:6px;">
                                    Step: <strong>${escapeHtml(prop.action_step || prop.title || '')}</strong><br>
                                    Duration: <strong>${escapeHtml(prop.duration_label || '')}</strong><br>
                                    Schedule: <strong>${escapeHtml(prop.date_formatted || 'Unscheduled')}</strong>
                                    ${isEdit ? `<br><span style="font-size:12px; color:#94A3B8;">Preserves task ID (${escapeHtml(comp.task_id)}) &amp; completion history</span>` : ''}
                                </p>
                            </div>
                        </div>

                        <div style="margin-bottom:16px;">
                            <div class="cnm-ss-section-note" style="margin-bottom:8px;">
                                Capacity effect: <strong>${escapeHtml(comp.delta_label || '')}</strong>
                            </div>
                            ${capAfter ? renderProportionalCapacityBar(capAfter) : ''}
                        </div>
                    `}

                    ${state.reviewApplyError ? `
                        <p class="cnm-ss-card-copy" id="cnmSsReviewApplyError" style="color:#F87171; margin-bottom:12px;" role="alert">${escapeHtml(state.reviewApplyError)}</p>
                    ` : ''}

                    ${state.reviewApplyState === 'reconcile_required' || state.pendingApplyEditedConflict ? `
                        <div class="cnm-ss-card" id="cnmSsReconcileApplyBanner" role="alert" style="border-color:#F2B84B; margin-bottom:14px; background:rgba(242,184,75,0.08);">
                            <div class="cnm-ss-eyebrow">RECONCILE PENDING TASK CHANGE</div>
                            <p class="cnm-ss-card-copy" style="margin-bottom:10px;">
                                An earlier task application (${escapeHtml(state.pendingApplyActionId || '')}) was already sent or committed with different parameters. Choose how to reconcile:
                            </p>
                            <div class="cnm-ss-exercise-btn-group">
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-secondary"
                                        id="cnmSsKeepCommittedPlanBtn"
                                        ${state.reviewApplyState === 'applying' ? 'disabled' : ''}
                                        data-ss-action="reconcile-apply-task"
                                        data-reconcile-decision="keep_committed">
                                    Keep committed plan change
                                </button>
                                <button type="button"
                                        class="cnm-ss-btn cnm-ss-btn-primary"
                                        id="cnmSsApplyEditedPlanBtn"
                                        ${state.reviewApplyState === 'applying' ? 'disabled' : ''}
                                        data-ss-action="reconcile-apply-task"
                                        data-reconcile-decision="apply_edits">
                                    Reconcile &amp; apply edited change
                                </button>
                            </div>
                        </div>
                    ` : ''}

                    <div class="cnm-ss-exercise-btn-group">
                        ${comp.task_available && state.reviewApplyState !== 'reconcile_required' && !state.pendingApplyEditedConflict ? `
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-primary"
                                    id="cnmSsConfirmTaskChangeBtn"
                                    ${state.reviewApplyState === 'applying' ? 'disabled' : ''}
                                    data-ss-action="confirm-task-change">
                                ${state.reviewApplyState === 'applying'
                                    ? 'Applying to plan...'
                                    : (state.reviewApplyState === 'failed' ? 'Retry confirm task change' : 'Confirm task change')}
                            </button>
                        ` : ''}
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                id="cnmSsCancelTaskChangeBtn"
                                data-ss-action="close-review-modal">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        `;
    }

    function renderMethodsTryingView() {
        const mv = (state.workspace && state.workspace.methods_view) || {};
        const activeApps = Array.isArray(mv.active_applications) ? mv.active_applications : [];
        const historyApps = Array.isArray(mv.history_applications) ? mv.history_applications : [];
        const isHistory = state.activeSubtab === 'history';
        const listToRender = isHistory ? historyApps : activeApps;

        return `
            <div class="cnm-ss-page-header">
                <div>
                    <div class="cnm-ss-eyebrow">REFOCUS &middot; STRATEGY SESSIONS</div>
                    <h1 class="cnm-ss-page-title">Methods I’m trying</h1>
                    <p class="cnm-ss-page-subtitle">${escapeHtml(mv.subtitle || 'Keep track of what you try and what helps.')}</p>
                </div>
            </div>

            ${renderAuthExpiredBanner()}
            ${renderTopTabs()}

            <div class="cnm-ss-subtabs" role="tablist" aria-label="Active and history methods">
                <button type="button"
                        role="tab"
                        id="cnmSsSubtabActive"
                        aria-selected="${!isHistory ? 'true' : 'false'}"
                        class="cnm-ss-subtab ${!isHistory ? 'is-active' : ''}"
                        data-ss-action="switch-subtab"
                        data-subtab="active">
                    Active (${activeApps.length})
                </button>
                <button type="button"
                        role="tab"
                        id="cnmSsSubtabHistory"
                        aria-selected="${isHistory ? 'true' : 'false'}"
                        class="cnm-ss-subtab ${isHistory ? 'is-active' : ''}"
                        data-ss-action="switch-subtab"
                        data-subtab="history">
                    History (${historyApps.length})
                </button>
            </div>

            ${listToRender.length === 0 ? `
                <section class="cnm-ss-state-card" id="cnmSsEmptyMethodsCard">
                    <h2 class="cnm-ss-card-title">
                        ${isHistory ? 'No follow-ups or stopped methods in history yet' : 'No methods chosen yet'}
                    </h2>
                    <p class="cnm-ss-card-copy" style="margin-bottom:14px;">
                        ${isHistory
                            ? 'When you record a follow-up on a tried method or stop an active method, it stays preserved here for reference.'
                            : 'Open a strategy session, save an exercise, and apply a study method to track it here.'}
                    </p>
                    <button type="button"
                            class="cnm-ss-btn cnm-ss-btn-primary"
                            id="cnmSsEmptyBrowseSessionsBtn"
                            data-ss-action="switch-tab"
                            data-tab="sessions">
                        Browse sessions
                    </button>
                </section>
            ` : `
                <div class="cnm-ss-methods-list" id="cnmSsMethodsList">
                    ${listToRender.map(renderMethodCard).join('')}
                </div>
            `}

            <footer class="cnm-ss-honesty-footer" id="cnmSsMethodsHonestyFooter">
                ${escapeHtml(mv.honesty_footer || 'Methods are tracked from your saved exercises and follow-ups, not from watching alone.')}
            </footer>

            ${renderFollowUpModal()}
            ${renderStopMethodModal()}
        `;
    }

    function renderMethodCard(app) {
        const badgeClass = app.application_status === 'tried' || app.application_status === 'follow_up_recorded'
            ? 'cnm-ss-badge-green'
            : (app.application_status === 'planned' ? 'cnm-ss-badge-blue' : 'cnm-ss-badge-gold');

        const lt = app.linked_task || null;
        const next = app.next_action || {};
        const savedEvidence = Array.isArray(app.linked_evidence) ? app.linked_evidence : [];

        return `
            <article class="cnm-ss-method-card"
                     data-application-uid="${escapeHtml(app.application_uid)}"
                     data-application-status="${escapeHtml(app.application_status)}">
                <div class="cnm-ss-method-top">
                    <div>
                        <div class="cnm-ss-meta-pill-row">
                            <span class="cnm-ss-badge ${badgeClass}">${escapeHtml(app.status_badge)}</span>
                            ${app.feedback_label ? `<span class="cnm-ss-badge cnm-ss-badge-gold">Outcome: ${escapeHtml(app.feedback_label)}</span>` : ''}
                            <span class="cnm-ss-badge">${escapeHtml(app.version_label || 'v1.1')}</span>
                        </div>
                        <h2 class="cnm-ss-card-title">${escapeHtml(app.method_title)}</h2>
                        <div class="cnm-ss-method-source">
                            From session:
                            ${app.session_accessible ? `
                                <a href="${escapeHtml(app.session_url || '#')}"
                                   data-ss-action="open-session"
                                   data-session-id="${Number(app.session_id)}"
                                   data-application-uid="${escapeHtml(app.application_uid)}">
                                    ${escapeHtml(app.session_title)}
                                </a>
                            ` : `<span>${escapeHtml(app.session_title)}</span>`}
                        </div>
                    </div>
                </div>

                ${app.private_content_redacted ? `
                    <div class="cnm-ss-method-action-box">
                        Private student action and reflection notes are hidden in parent summary view.
                    </div>
                ` : `
                    <div class="cnm-ss-method-action-box">
                        <strong>Chosen action:</strong> ${escapeHtml(app.chosen_action_text || 'Saved method application')}
                    </div>
                `}

                <div class="cnm-ss-method-meta-grid">
                    ${lt ? `
                        <span>
                            <strong>Linked task:</strong>
                            ${lt.availability === 'available'
                                ? `${escapeHtml(lt.display_label)} (${escapeHtml(lt.date_formatted || 'Unscheduled')})`
                                : `<span style="color:#F87171;">${escapeHtml(lt.status_label || 'Linked task removed')}</span>`
                            }
                        </span>
                    ` : `
                        <span><strong>Linked task:</strong> Applied without a scheduled planner task</span>
                    `}
                    ${app.explicit_date_formatted ? `
                        <span><strong>Target date:</strong> ${escapeHtml(app.explicit_date_formatted)}</span>
                    ` : ''}
                </div>

                ${!app.private_content_redacted && app.follow_up_change_note ? `
                    <div class="cnm-ss-card-copy">
                        <strong>What I would change:</strong> ${escapeHtml(app.follow_up_change_note)}
                    </div>
                ` : ''}

                ${!app.private_content_redacted && app.stopped_reason ? `
                    <div class="cnm-ss-card-copy">
                        <strong>Reason stopped:</strong> ${escapeHtml(app.stopped_reason)}
                    </div>
                ` : ''}

                ${savedEvidence.length > 0 ? `
                    <div class="cnm-ss-meta-pill-row" style="margin-bottom:0;">
                        <span class="cnm-ss-section-note">Linked evidence:</span>
                        ${savedEvidence.map(function (ev) {
                            return `<span class="cnm-ss-badge">${escapeHtml(ev.label)}</span>`;
                        }).join('')}
                    </div>
                ` : ''}

                <div class="cnm-ss-method-footer">
                    <div class="cnm-ss-exercise-btn-group">
                        ${next.can_mark_tried ? `
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-primary"
                                    data-ss-action="mark-method-tried"
                                    data-application-uid="${escapeHtml(app.application_uid)}">
                                I tried this method
                            </button>
                        ` : ''}
                        ${next.can_follow_up ? `
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-primary"
                                    data-ss-action="open-follow-up"
                                    data-application-uid="${escapeHtml(app.application_uid)}">
                                ${escapeHtml(next.primary_label || 'Record follow-up')}
                            </button>
                        ` : ''}
                        ${next.can_open_task && next.open_task_url ? `
                            <a class="cnm-ss-btn cnm-ss-btn-secondary" href="${escapeHtml(next.open_task_url)}">
                                Open linked task
                            </a>
                        ` : ''}
                        ${app.session_accessible ? `
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-secondary"
                                    data-ss-action="open-session"
                                    data-session-id="${Number(app.session_id)}"
                                    data-application-uid="${escapeHtml(app.application_uid)}">
                                View session
                            </button>
                        ` : ''}
                    </div>
                    ${next.can_stop ? `
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-ghost"
                                data-ss-action="open-stop-modal"
                                data-application-uid="${escapeHtml(app.application_uid)}">
                            Stop trying
                        </button>
                    ` : ''}
                </div>
            </article>
        `;
    }

    function renderFollowUpModal() {
        if (!state.followUpAppUid || !state.canEdit) return '';
        const allApps = getAllApplications();
        const app = allApps.find(function (a) { return a.application_uid === state.followUpAppUid; });
        if (!app) return '';

        const outcomes = [
            { key: 'helped', label: 'Helped' },
            { key: 'partly_helped', label: 'Partly helped' },
            { key: 'did_not_help', label: 'Did not help' },
            { key: 'unsure', label: 'Unsure' },
        ];

        const candidates = Array.isArray(app.candidate_evidence) ? app.candidate_evidence : [];

        return `
            <div class="cnm-ss-modal-backdrop" id="cnmSsFollowUpModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="cnmSsFollowUpModalTitle">
                <div class="cnm-ss-modal" id="cnmSsFollowUpModal">
                    <div class="cnm-ss-meta-pill-row">
                        <span class="cnm-ss-badge cnm-ss-badge-green">Tried &middot; Student-reported</span>
                        <span class="cnm-ss-badge">${escapeHtml(app.session_title)}</span>
                    </div>
                    <h2 class="cnm-ss-card-title" id="cnmSsFollowUpModalTitle" style="font-size:20px;">
                        ${escapeHtml(app.method_title)}
                    </h2>
                    <p class="cnm-ss-card-copy" style="margin-bottom:16px;">
                        Chosen action: ${escapeHtml(app.chosen_action_text || '')}
                    </p>

                    <div class="cnm-ss-field-group">
                        <label class="cnm-ss-label">Did this method help?</label>
                        <div class="cnm-ss-outcome-options" role="radiogroup" aria-label="Did this method help?">
                            ${outcomes.map(function (o) {
                                const isSel = state.followUpOutcome === o.key;
                                return `
                                    <button type="button"
                                            role="radio"
                                            aria-checked="${isSel ? 'true' : 'false'}"
                                            class="cnm-ss-outcome-btn ${isSel ? 'is-selected' : ''}"
                                            data-ss-action="select-followup-outcome"
                                            data-outcome="${escapeHtml(o.key)}">
                                        <span>${escapeHtml(o.label)}</span>
                                        ${isSel ? '<span>&#10003;</span>' : ''}
                                    </button>
                                `;
                            }).join('')}
                        </div>
                    </div>

                    <div class="cnm-ss-field-group">
                        <label class="cnm-ss-label" for="cnmSsFollowUpChangeNote">What would you change? (Optional)</label>
                        <textarea id="cnmSsFollowUpChangeNote"
                                  class="cnm-ss-textarea"
                                  placeholder="Example: Keep the 25-minute block, but prepare the formula sheet before starting the timer.">${escapeHtml(state.followUpChangeNote)}</textarea>
                    </div>

                    <details class="cnm-ss-outline-card" style="margin-bottom:16px;" id="cnmSsEvidenceAccordion">
                        <summary class="cnm-ss-outline-toggle" style="font-size:13.5px;">
                            <span>Authorised evidence links (optional)</span>
                            <span class="cnm-ss-section-note" id="cnmSsEvidenceLinkedCount">${state.followUpSelectedEvidence.length} linked</span>
                        </summary>
                        <div style="margin-top:12px;">
                            ${candidates.length === 0 ? `
                                <p class="cnm-ss-card-copy">No recent planner tasks, Focus Blocks, or Mock Autopsies found to attach.</p>
                            ` : candidates.map(function (c) {
                                const checked = state.followUpSelectedEvidence.some(function (ev) {
                                    return ev.type === c.type && String(ev.id) === String(c.id);
                                });
                                return `
                                    <label style="display:flex; align-items:flex-start; gap:10px; padding:8px 0; cursor:pointer; font-size:13px;">
                                        <input type="checkbox"
                                               class="cnm-ss-evidence-checkbox"
                                               data-ev-type="${escapeHtml(c.type)}"
                                               data-ev-id="${escapeHtml(c.id)}"
                                               ${checked ? 'checked' : ''}>
                                        <span>
                                            <strong>${escapeHtml(c.label)}</strong><br>
                                            <span style="color:#94A3B8; font-size:12px;">${escapeHtml(c.detail || '')}</span>
                                        </span>
                                    </label>
                                `;
                            }).join('')}
                        </div>
                    </details>

                    <div class="cnm-ss-section-note" style="margin-bottom:14px;">
                        Private unless you choose to share. Saving or updating this follow-up does not automatically send notes to mentors or parents.
                    </div>

                    ${state.followUpErrorMsg ? `
                        <p class="cnm-ss-card-copy" id="cnmSsFollowUpErrorMsg" style="color:#F87171; margin-bottom:12px;" role="alert">
                            ${escapeHtml(state.followUpErrorMsg)}
                        </p>
                    ` : ''}

                    <div class="cnm-ss-exercise-btn-group">
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-primary"
                                id="cnmSsSaveFollowUpBtn"
                                ${state.followUpSaveState === 'saving' ? 'disabled' : ''}
                                data-ss-action="save-follow-up">
                            ${state.followUpSaveState === 'saving'
                                ? 'Saving follow-up...'
                                : (state.followUpSaveState === 'failed' ? 'Retry save follow-up' : 'Save follow-up')}
                        </button>
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                id="cnmSsCancelFollowUpBtn"
                                data-ss-action="close-follow-up">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        `;
    }

    function renderStopMethodModal() {
        if (!state.stopModalAppUid || !state.canEdit) return '';
        return `
            <div class="cnm-ss-modal-backdrop" id="cnmSsStopMethodModalBackdrop" role="dialog" aria-modal="true" aria-labelledby="cnmSsStopModalTitle">
                <div class="cnm-ss-modal" id="cnmSsStopMethodModal">
                    <div class="cnm-ss-eyebrow">STOP METHOD APPLICATION</div>
                    <h2 class="cnm-ss-card-title" id="cnmSsStopModalTitle" style="font-size:20px;">Stop trying this method?</h2>
                    <p class="cnm-ss-card-copy" style="margin-bottom:14px;">
                        Stopping moves this application to your History tab without deleting any linked planner tasks or past records.
                    </p>
                    <div class="cnm-ss-field-group">
                        <label class="cnm-ss-label" for="cnmSsStopReasonInput">Optional reason</label>
                        <textarea id="cnmSsStopReasonInput"
                                  class="cnm-ss-textarea"
                                  placeholder="Example: Switched to 45-minute problem sets for this chapter.">${escapeHtml(state.stopReasonInput)}</textarea>
                    </div>
                    ${state.stopErrorMsg ? `<p class="cnm-ss-card-copy" style="color:#F87171; margin-bottom:10px;">${escapeHtml(state.stopErrorMsg)}</p>` : ''}
                    <div class="cnm-ss-exercise-btn-group">
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-primary"
                                id="cnmSsConfirmStopMethodBtn"
                                data-ss-action="confirm-stop-method">
                            Move to History
                        </button>
                        <button type="button"
                                class="cnm-ss-btn cnm-ss-btn-secondary"
                                data-ss-action="close-stop-modal">
                            Cancel
                        </button>
                    </div>
                </div>
            </div>
        `;
    }

    function render() {
        const hasSessionWorkspace = !!(state.workspace && (state.workspace.session_workspace || state.workspace.session_error));
        if (hasSessionWorkspace && state.workspace.session_workspace && !state.workspace.session_error) {
            const sw = state.workspace.session_workspace;
            const sess = sw.session || {};
            const pbSession = sw.playback_session || {};
            const mediaAvailable = !!sw.media_available;
            let streamUrl = pbSession.stream_url || '';
            if (streamUrl && state.nonce && streamUrl.indexOf('/wp-json/') !== -1 && streamUrl.indexOf('_wpnonce=') === -1) {
                streamUrl += (streamUrl.indexOf('?') === -1 ? '?' : '&') + '_wpnonce=' + encodeURIComponent(state.nonce);
            }
            const streamKey = mediaAvailable ? streamUrl : '__unavailable__';
            const dynamicWrap = document.getElementById('cnmSsDynamicRegionsWrap');

            // Preserve the <video id="cnmSsVideoElement"> element across unrelated UI updates!
            if (
                state.mountedSessionId === Number(sess.session_id) &&
                state.mountedStreamUrl === streamKey &&
                dynamicWrap
            ) {
                dynamicWrap.innerHTML = renderSessionDynamicRegions(sw);
                const capBtn = document.getElementById('cnmSsCaptionToggleBtn');
                if (capBtn && sess.captions_available) {
                    capBtn.setAttribute('aria-pressed', state.captionsEnabled ? 'true' : 'false');
                    capBtn.textContent = 'CC: ' + (state.captionsEnabled ? 'On' : 'Off');
                }
                bindRealVideoPlayerEvents();
                syncActiveCaptionFromMedia();
                updatePlayerDomTime();
                bindLiveInputs();
                return;
            }

            appRoot.innerHTML = renderSessionWorkspaceView();
            state.mountedSessionId = Number(sess.session_id);
            state.mountedStreamUrl = streamKey;
            bindRealVideoPlayerEvents();
            syncActiveCaptionFromMedia();
            updatePlayerDomTime();
            bindLiveInputs();
            return;
        }

        const existingVideo = getVideoElement();
        if (existingVideo && !existingVideo.paused) {
            try { existingVideo.pause(); } catch (err) {}
        }
        state.mountedSessionId = null;
        state.mountedStreamUrl = null;

        if (hasSessionWorkspace) {
            appRoot.innerHTML = renderSessionWorkspaceView();
        } else if (state.activeTab === 'methods') {
            appRoot.innerHTML = renderMethodsTryingView();
        } else {
            appRoot.innerHTML = renderHomeView();
        }

        bindLiveInputs();
    }

    function checkExercisePendingEditConflict(sessionId) {
        if (!state.pendingExerciseEnvelope) return;
        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const createNewTask = state.exerciseTaskSelect === '__create_new__';
        const currentKey = buildExerciseCanonicalKey(
            sessionId,
            (state.pendingExerciseEnvelope.request_payload && state.pendingExerciseEnvelope.request_payload.save_mode) || 'saved',
            linkedTaskId,
            createNewTask,
            state.exerciseActionText,
            state.exerciseProposedDuration,
            state.exerciseProposedDate
        );
        state.pendingExerciseEditedConflict = (currentKey !== state.pendingExerciseEnvelope.payload_key);
    }

    function bindLiveInputs() {
        const searchInput = document.getElementById('cnmSsSearchInput');
        if (searchInput && searchInput.getAttribute('data-ss-bound') !== '1') {
            searchInput.setAttribute('data-ss-bound', '1');
            searchInput.addEventListener('input', function (e) {
                state.searchQuery = e.target.value || '';
                const cursorPos = e.target.selectionStart || state.searchQuery.length;
                render();
                const restored = document.getElementById('cnmSsSearchInput');
                if (restored) {
                    restored.focus();
                    try { restored.setSelectionRange(cursorPos, cursorPos); } catch (err) {}
                }
            });
        }

        const scrubber = document.getElementById('cnmSsScrubber');
        if (scrubber && scrubber.getAttribute('data-ss-bound') !== '1') {
            scrubber.setAttribute('data-ss-bound', '1');
            scrubber.addEventListener('change', function (e) {
                const newPos = Math.max(0, Number(e.target.value || 0));
                state.currentPositionSeconds = newPos;
                const video = getVideoElement();
                const sw = state.workspace && state.workspace.session_workspace;
                const sess = sw && sw.session;
                if (video && sw && sw.media_available) {
                    try {
                        video.currentTime = newPos;
                    } catch (err) {}
                }
                updatePlayerDomTime();
                syncActiveCaptionFromMedia();
                if (sess && sw && sw.media_available) {
                    state.lastTelemetrySentAtMs = Date.now();
                    sendPlaybackHeartbeat(sess.session_id, newPos, true, 'seek');
                }
            });
        }

        const speedSelect = document.getElementById('cnmSsSpeedSelect');
        if (speedSelect && speedSelect.getAttribute('data-ss-bound') !== '1') {
            speedSelect.setAttribute('data-ss-bound', '1');
            speedSelect.addEventListener('change', function (e) {
                const newRate = Number(e.target.value || 1.0);
                state.playbackRate = newRate;
                const video = getVideoElement();
                if (video) {
                    try { video.playbackRate = newRate; } catch (err) {}
                }
            });
        }

        const taskSelect = document.getElementById('cnmSsTaskSelect');
        if (taskSelect) {
            taskSelect.addEventListener('change', function (e) {
                state.exerciseTaskSelect = e.target.value;
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Unsaved changes';
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    checkExercisePendingEditConflict(sw.session.session_id);
                    state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
                        proposed_duration: state.exerciseProposedDuration,
                        proposed_date: state.exerciseProposedDate,
                    });
                }
                render();
            });
        }

        const actionTextarea = document.getElementById('cnmSsActionText');
        if (actionTextarea) {
            actionTextarea.addEventListener('input', function (e) {
                state.exerciseActionText = e.target.value;
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Unsaved changes';
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    checkExercisePendingEditConflict(sw.session.session_id);
                    state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
                        proposed_duration: state.exerciseProposedDuration,
                        proposed_date: state.exerciseProposedDate,
                    });
                }
                const wrap = document.getElementById('cnmSsSaveStatusWrap');
                if (wrap) {
                    wrap.innerHTML = `<span class="cnm-ss-save-status-pill is-unsaved" id="cnmSsSaveStatusPill">Unsaved changes</span>`;
                }
            });
        }

        const durationInput = document.getElementById('cnmSsProposedDurationInput');
        if (durationInput) {
            durationInput.addEventListener('input', function (e) {
                state.exerciseProposedDuration = e.target.value;
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Unsaved changes';
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    checkExercisePendingEditConflict(sw.session.session_id);
                    tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
                        proposed_duration: state.exerciseProposedDuration,
                        proposed_date: state.exerciseProposedDate,
                    });
                }
            });
        }

        const dateInput = document.getElementById('cnmSsProposedDateInput');
        if (dateInput) {
            dateInput.addEventListener('input', function (e) {
                state.exerciseProposedDate = e.target.value;
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Unsaved changes';
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    checkExercisePendingEditConflict(sw.session.session_id);
                    tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
                        proposed_duration: state.exerciseProposedDuration,
                        proposed_date: state.exerciseProposedDate,
                    });
                }
            });
        }

        const bmTitle = document.getElementById('cnmSsBookmarkTitle');
        if (bmTitle) {
            bmTitle.addEventListener('input', function (e) { state.bookmarkTitleInput = e.target.value; });
        }
        const bmNote = document.getElementById('cnmSsBookmarkNote');
        if (bmNote) {
            bmNote.addEventListener('input', function (e) { state.bookmarkNoteInput = e.target.value; });
        }
        const dtQ = document.getElementById('cnmSsDoubtQuestion');
        if (dtQ) {
            dtQ.addEventListener('input', function (e) { state.doubtQuestionInput = e.target.value; });
        }

        const fuNote = document.getElementById('cnmSsFollowUpChangeNote');
        if (fuNote) {
            fuNote.addEventListener('input', function (e) {
                state.followUpChangeNote = e.target.value;
                if (state.followUpAppUid) {
                    tryWriteFollowUpDraft(state.followUpAppUid, {
                        feedback_outcome: state.followUpOutcome,
                        follow_up_change_note: state.followUpChangeNote,
                        linked_evidence: state.followUpSelectedEvidence,
                    });
                }
            });
        }

        const evCheckboxes = document.querySelectorAll('.cnm-ss-evidence-checkbox');
        evCheckboxes.forEach(function (cb) {
            cb.addEventListener('change', function () {
                const checkedList = [];
                document.querySelectorAll('.cnm-ss-evidence-checkbox:checked').forEach(function (el) {
                    checkedList.push({
                        type: el.getAttribute('data-ev-type'),
                        id: el.getAttribute('data-ev-id'),
                    });
                });
                state.followUpSelectedEvidence = checkedList;
                if (state.followUpAppUid) {
                    tryWriteFollowUpDraft(state.followUpAppUid, {
                        feedback_outcome: state.followUpOutcome,
                        follow_up_change_note: state.followUpChangeNote,
                        linked_evidence: state.followUpSelectedEvidence,
                    });
                }
                const countEl = document.getElementById('cnmSsEvidenceLinkedCount');
                if (countEl) {
                    countEl.textContent = checkedList.length + ' linked';
                }
            });
        });

        const stopReason = document.getElementById('cnmSsStopReasonInput');
        if (stopReason) {
            stopReason.addEventListener('input', function (e) {
                state.stopReasonInput = e.target.value;
                state.pendingStopActionId = null;
            });
        }
    }

    /* =========================================================================
     * ACTION HANDLERS
     * ========================================================================= */
    async function handleOpenSession(sessionId, appUid) {
        if (!sessionId) return;
        const query = appUid ? ('?application_uid=' + encodeURIComponent(appUid)) : '';
        const res = await apiRequest('/session/' + Number(sessionId) + query, 'GET');
        if (res.ok && res.data && res.data.session_workspace) {
            state.workspace.session_workspace = res.data.session_workspace;
            state.workspace.session_error = null;
            state.workspaceBottomTab = 'apply';
            state.mountedSessionId = null;
            state.mountedStreamUrl = null;
            syncSessionWorkspaceState(res.data.session_workspace);
            try {
                window.history.pushState({}, '', state.basePageUrl.replace(/\/$/, '') + '/' + Number(sessionId) + query);
            } catch (e) {}
            render();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            state.workspace.session_workspace = null;
            state.workspace.session_error = {
                message: (res.data && res.data.error) || 'Could not open this strategy session.',
            };
            render();
        }
    }

    function buildProposedTaskChangePayload() {
        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const createNewTask = state.exerciseTaskSelect === '__create_new__';
        const proposed = {
            mode: createNewTask ? 'create_task' : (linkedTaskId ? 'edit_task' : 'none'),
            create_new_task: createNewTask,
        };
        if (state.exerciseProposedDuration !== '' && state.exerciseProposedDuration !== null && state.exerciseProposedDuration !== undefined) {
            proposed.proposed_duration_minutes = Number(state.exerciseProposedDuration);
        }
        if (state.exerciseProposedDate !== '' && state.exerciseProposedDate !== null && state.exerciseProposedDate !== undefined) {
            proposed.proposed_date = String(state.exerciseProposedDate).trim();
        }
        return proposed;
    }

    async function handleSaveExercise(saveMode, isRetry, reconcileMode) {
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.session) return null;
        const sess = sw.session;
        const app = sw.application || null;
        const scopeKey = 'exercise_' + sess.session_id;

        if (reconcileMode === 'use_edited') {
            clearPendingEnvelope(scopeKey);
            state.pendingExerciseEnvelope = null;
            state.pendingExerciseActionId = null;
            state.pendingExercisePayloadKey = '';
            state.pendingExerciseEditedConflict = false;
        }

        // If retrying an unresolved pending envelope and it was edited without explicit reconciliation, prompt first
        if (isRetry && state.pendingExerciseEnvelope && state.pendingExerciseEditedConflict && reconcileMode !== 'retry_original') {
            state.exerciseSaveState = 'failed';
            state.exerciseStatusMessage = 'Resolve modified pending save above before retrying.';
            render();
            return null;
        }

        let requestPayload = null;
        let payloadKey = '';

        if (reconcileMode === 'retry_original' && state.pendingExerciseEnvelope && state.pendingExerciseEnvelope.request_payload) {
            requestPayload = Object.assign({}, state.pendingExerciseEnvelope.request_payload);
            payloadKey = state.pendingExerciseEnvelope.payload_key || '';
            state.pendingExerciseActionId = requestPayload.action_id;
            state.pendingExercisePayloadKey = payloadKey;
            state.pendingExerciseEditedConflict = false;
            if (state.pendingExerciseEnvelope.ui_snapshot) {
                const snap = state.pendingExerciseEnvelope.ui_snapshot;
                state.exerciseTaskSelect = snap.task_select || '__none__';
                state.exerciseActionText = snap.action_text || '';
                state.exerciseProposedDuration = snap.proposed_duration || '';
                state.exerciseProposedDate = snap.proposed_date || '';
            }
        } else if (isRetry && state.pendingExerciseEnvelope && state.pendingExerciseEnvelope.request_payload && !state.pendingExerciseEditedConflict) {
            requestPayload = Object.assign({}, state.pendingExerciseEnvelope.request_payload);
            payloadKey = state.pendingExerciseEnvelope.payload_key || '';
            state.pendingExerciseActionId = requestPayload.action_id;
            state.pendingExercisePayloadKey = payloadKey;
        } else {
            const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
                ? state.exerciseTaskSelect
                : null;
            const createNewTask = state.exerciseTaskSelect === '__create_new__';

            payloadKey = buildExerciseCanonicalKey(
                sess.session_id,
                saveMode,
                linkedTaskId,
                createNewTask,
                state.exerciseActionText,
                state.exerciseProposedDuration,
                state.exerciseProposedDate
            );

            if (!isRetry || !state.pendingExerciseActionId || state.pendingExercisePayloadKey !== payloadKey) {
                state.pendingExerciseActionId = generateActionId('ss_ex');
                state.pendingExercisePayloadKey = payloadKey;
            }

            requestPayload = {
                session_id: Number(sess.session_id),
                application_uid: app ? app.application_uid : null,
                action_id: state.pendingExerciseActionId,
                save_mode: saveMode,
                chosen_action_text: state.exerciseActionText,
                linked_task_id: linkedTaskId,
                expected_version: app ? Number(app.version) : null,
                proposed_task_change: buildProposedTaskChangePayload(),
            };
        }

        const envelope = {
            action_id: requestPayload.action_id,
            payload_key: payloadKey,
            request_payload: requestPayload,
            ui_snapshot: {
                task_select: state.exerciseTaskSelect,
                action_text: state.exerciseActionText,
                proposed_duration: state.exerciseProposedDuration,
                proposed_date: state.exerciseProposedDate,
            },
            saved_at: new Date().toISOString(),
        };
        state.pendingExerciseEnvelope = envelope;
        tryWritePendingEnvelope(scopeKey, envelope);

        state.exerciseSaveState = 'saving';
        render();

        const res = await apiRequest('/exercise/save', 'POST', requestPayload);

        if (res.ok && res.data && res.data.application) {
            if (res.data.workspace) {
                const prevSw = state.workspace && state.workspace.session_workspace;
                const nextSw = res.data.workspace.session_workspace;
                if (prevSw && nextSw && prevSw.playback_session && Number(prevSw.session?.session_id) === Number(nextSw.session?.session_id)) {
                    nextSw.playback_session = prevSw.playback_session;
                    nextSw.media_available = prevSw.media_available;
                }
                state.workspace = res.data.workspace;
            } else {
                state.workspace.session_workspace.application = res.data.application;
                state.workspace.session_workspace.task_comparison = res.data.task_comparison || null;
            }
            clearPendingEnvelope(scopeKey);
            clearLocalRecovery(sess.session_id);
            state.pendingExerciseEnvelope = null;
            state.pendingExerciseActionId = null;
            state.pendingExercisePayloadKey = '';
            state.pendingExerciseEditedConflict = false;
            state.draftConflictRecoveryChoice = null;
            state.exerciseSaveState = 'saved';
            state.exerciseStatusMessage = saveMode === 'saved' ? 'Application saved' : 'Draft saved';
            state.exerciseLocalRecoverySaved = false;
            render();
            return res.data;
        }

        if (res.httpStatus === 409 && res.data) {
            if (res.data.code === 'action_payload_conflict') {
                state.pendingExerciseEditedConflict = true;
                state.exerciseSaveState = 'failed';
                state.exerciseStatusMessage = res.data.error || 'Pending save payload was modified. Reconcile above.';
                render();
                return null;
            }
            if (res.data.application) {
                state.workspace.session_workspace.application = res.data.application;
                clearPendingEnvelope(scopeKey);
                state.pendingExerciseEnvelope = null;
                state.pendingExerciseActionId = null;
                state.exerciseSaveState = 'failed';
                state.exerciseStatusMessage = res.data.error || 'Updated in another tab';
                render();
                return null;
            }
        }

        if (res.httpStatus === 400 || res.httpStatus === 422) {
            clearPendingEnvelope(scopeKey);
            state.pendingExerciseEnvelope = null;
            state.pendingExerciseActionId = null;
        }

        state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sess.session_id, {
            task_id: state.exerciseTaskSelect,
            action_text: state.exerciseActionText,
            proposed_duration: state.exerciseProposedDuration,
            proposed_date: state.exerciseProposedDate,
        });
        state.exerciseSaveState = 'failed';
        state.exerciseStatusMessage = (res.data && res.data.error) || 'Couldn’t save · Retry';
        render();
        return null;
    }

    async function handleOpenReviewTaskChange() {
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.session) return;

        if (!state.exerciseActionText.trim()) {
            state.exerciseSaveState = 'failed';
            state.exerciseStatusMessage = 'Enter a proposed action first';
            render();
            return;
        }

        let appUid = sw.application ? sw.application.application_uid : null;
        if (!state.pendingApplyEnvelope || !state.pendingApplyEnvelope.action_id) {
            // Persist the exercise/application before reviewing when no unresolved apply operation is pending
            const savedData = await handleSaveExercise('saved', false);
            if (!savedData) return;
            appUid = savedData.application ? savedData.application.application_uid : appUid;
        } else {
            state.pendingApplyActionId = state.pendingApplyEnvelope.action_id;
        }

        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const proposedTaskChange = buildProposedTaskChangePayload();

        const prevRes = await apiRequest('/exercise/preview-task-change', 'POST', {
            session_id: Number(sw.session.session_id),
            application_uid: appUid,
            linked_task_id: linkedTaskId,
            chosen_action_text: state.exerciseActionText,
            proposed_task_change: proposedTaskChange,
        });

        if (prevRes.ok && prevRes.data && prevRes.data.task_comparison) {
            state.reviewComparison = prevRes.data.task_comparison;
            state.reviewModalOpen = true;
            state.reviewConflictBanner = '';
            state.reviewAcknowledgeRefreshed = false;
            state.reviewApplyError = '';
            if (!state.pendingApplyEnvelope) {
                state.pendingApplyActionId = null;
                state.pendingReconcileActionId = null;
                state.pendingApplyEditedConflict = false;
                state.reviewApplyState = 'idle';
            } else {
                state.pendingApplyActionId = state.pendingApplyEnvelope.action_id;
                state.reviewApplyState = state.pendingApplyEditedConflict ? 'reconcile_required' : 'idle';
            }
            render();
        } else {
            state.exerciseSaveState = 'failed';
            state.exerciseStatusMessage = (prevRes.data && prevRes.data.error) || 'Could not generate task comparison preview.';
            render();
        }
    }

    async function handleConfirmTaskChange(reconcileDecision) {
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.session || !state.reviewComparison) return;
        if (
            reconcileDecision !== null
            && reconcileDecision !== undefined
            && reconcileDecision !== 'keep_committed'
            && reconcileDecision !== 'apply_edits'
        ) {
            state.reviewApplyError = 'Invalid reconciliation decision. Choose Keep committed plan change or Reconcile & apply edited change.';
            render();
            return;
        }

        const app = sw.application || null;
        const scopeKey = 'apply_' + sw.session.session_id;

        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const proposedTaskChange = buildProposedTaskChangePayload();
        const currentUiSnapshot = {
            task_select: String(state.exerciseTaskSelect || ''),
            action_text: String(state.exerciseActionText || '').trim(),
            proposed_duration: String(state.exerciseProposedDuration || '').trim(),
            proposed_date: String(state.exerciseProposedDate || '').trim(),
        };
        const prevSnap = (state.pendingApplyEnvelope && state.pendingApplyEnvelope.ui_snapshot)
            ? state.pendingApplyEnvelope.ui_snapshot
            : null;
        const isUiUnchangedFromEnvelope = Boolean(
            prevSnap
            && prevSnap.task_select === currentUiSnapshot.task_select
            && prevSnap.action_text === currentUiSnapshot.action_text
            && prevSnap.proposed_duration === currentUiSnapshot.proposed_duration
            && prevSnap.proposed_date === currentUiSnapshot.proposed_date
        );

        let requestPayload = null;
        if (
            state.pendingApplyEnvelope
            && state.pendingApplyEnvelope.request_payload
            && !reconcileDecision
            && isUiUnchangedFromEnvelope
        ) {
            // Authoritative retry using exact persisted envelope from before reload/interruption
            requestPayload = Object.assign({}, state.pendingApplyEnvelope.request_payload);
            state.pendingApplyActionId = requestPayload.action_id;
            if (requestPayload.reconcile_action_id) {
                state.pendingReconcileActionId = requestPayload.reconcile_action_id;
            }
        } else if (
            state.pendingApplyEnvelope
            && state.pendingApplyEnvelope.request_payload
            && reconcileDecision
            && state.pendingApplyEnvelope.request_payload.reconcile_decision === reconcileDecision
            && isUiUnchangedFromEnvelope
            && Number(state.pendingApplyEnvelope.request_payload.expected_planner_revision) === Number(state.reviewComparison.planner_revision)
        ) {
            // Identical retry of an interrupted reconciliation request (`keep_committed` or `apply_edits`) across reload
            requestPayload = Object.assign({}, state.pendingApplyEnvelope.request_payload);
            state.pendingApplyActionId = requestPayload.action_id;
            if (requestPayload.reconcile_action_id) {
                state.pendingReconcileActionId = requestPayload.reconcile_action_id;
            }
        } else {
            if (!state.pendingApplyActionId) {
                state.pendingApplyActionId = (state.pendingApplyEnvelope && state.pendingApplyEnvelope.action_id)
                    ? state.pendingApplyEnvelope.action_id
                    : generateActionId('ss_apply');
            }
            requestPayload = {
                confirmed: true,
                session_id: Number(sw.session.session_id),
                application_uid: app ? app.application_uid : null,
                action_id: state.pendingApplyActionId,
                linked_task_id: linkedTaskId,
                chosen_action_text: state.exerciseActionText,
                expected_version: app ? Number(app.version) : null,
                expected_planner_revision: state.reviewComparison.planner_revision,
                acknowledge_refreshed_task: state.reviewAcknowledgeRefreshed,
                proposed_task_change: proposedTaskChange,
            };
            if (reconcileDecision === 'keep_committed' || reconcileDecision === 'apply_edits') {
                requestPayload.reconcile_decision = reconcileDecision;
                if (reconcileDecision === 'apply_edits') {
                    if (!state.pendingReconcileActionId) {
                        state.pendingReconcileActionId = generateActionId('ss_reconcile');
                    }
                    requestPayload.reconcile_action_id = state.pendingReconcileActionId;
                }
            }
        }

        const envelope = {
            action_id: requestPayload.action_id,
            reconcile_action_id: state.pendingReconcileActionId || requestPayload.reconcile_action_id || null,
            reconcile_required: Boolean(state.pendingApplyEditedConflict || reconcileDecision),
            acknowledge_refreshed_task: Boolean(state.reviewAcknowledgeRefreshed),
            ui_snapshot: currentUiSnapshot,
            request_payload: requestPayload,
            review_comparison: state.reviewComparison,
            saved_at: new Date().toISOString(),
        };
        state.pendingApplyEnvelope = envelope;
        tryWritePendingEnvelope(scopeKey, envelope);

        state.reviewApplyState = 'applying';
        state.reviewApplyError = '';
        render();

        const res = await apiRequest('/exercise/apply-task-change', 'POST', requestPayload);

        if (res.ok && res.data && res.data.application) {
            const updatedApp = res.data.application;
            if (res.data.workspace) {
                const prevSw = state.workspace && state.workspace.session_workspace;
                const nextSw = res.data.workspace.session_workspace;
                if (prevSw && nextSw && prevSw.playback_session && Number(prevSw.session?.session_id) === Number(nextSw.session?.session_id)) {
                    nextSw.playback_session = prevSw.playback_session;
                    nextSw.media_available = prevSw.media_available;
                }
                state.workspace = res.data.workspace;
            } else {
                state.workspace.session_workspace.application = updatedApp;
            }
            const updatedProp = updatedApp.proposed_task_change || {};
            state.exerciseTaskSelect = updatedApp.linked_task_id
                ? String(updatedApp.linked_task_id)
                : (updatedProp.create_new_task ? '__create_new__' : '__none__');
            state.exerciseActionText = String(updatedApp.chosen_action_text || '');
            state.exerciseProposedDuration = updatedProp.proposed_duration_minutes !== undefined && updatedProp.proposed_duration_minutes !== null
                ? String(updatedProp.proposed_duration_minutes)
                : '';
            state.exerciseProposedDate = updatedProp.proposed_date
                ? String(updatedProp.proposed_date)
                : String(updatedApp.explicit_target_date || '');

            clearPendingEnvelope(scopeKey);
            clearLocalRecovery(sw.session.session_id);
            state.pendingApplyEnvelope = null;
            state.pendingApplyActionId = null;
            state.pendingReconcileActionId = null;
            state.pendingApplyEditedConflict = false;
            state.reviewModalOpen = false;
            state.reviewComparison = null;
            state.reviewConflictBanner = '';
            state.reviewAcknowledgeRefreshed = false;
            state.reviewApplyState = 'idle';
            state.exerciseSaveState = 'saved';
            state.exerciseStatusMessage = 'Task change applied to your plan';
            render();
            return;
        }

        if (res.httpStatus === 409 && res.data) {
            if (res.data.application && state.workspace && state.workspace.session_workspace) {
                state.workspace.session_workspace.application = res.data.application;
            }
            if (res.data.refreshed_comparison) {
                state.reviewComparison = res.data.refreshed_comparison;
                state.reviewAcknowledgeRefreshed = true;
            }
            const isReconcileConflict = Boolean(
                res.data.code === 'action_payload_conflict'
                || res.data.reconciliation_required
                || state.pendingApplyEditedConflict
                || reconcileDecision === 'apply_edits'
            );
            if (isReconcileConflict) {
                state.pendingApplyEditedConflict = true;
                state.pendingReconcileActionId = null;
                state.reviewApplyState = 'reconcile_required';
                state.reviewConflictBanner = res.data.error || '';
                state.reviewApplyError = res.data.error || 'A previous task change with this identity already committed with different details.';
                if (state.pendingApplyEnvelope) {
                    if (state.pendingApplyEnvelope.request_payload) {
                        delete state.pendingApplyEnvelope.request_payload.reconcile_decision;
                        delete state.pendingApplyEnvelope.request_payload.reconcile_action_id;
                    }
                    state.pendingApplyEnvelope.reconcile_action_id = null;
                    state.pendingApplyEnvelope.review_comparison = state.reviewComparison;
                    state.pendingApplyEnvelope.reconcile_required = true;
                    state.pendingApplyEnvelope.acknowledge_refreshed_task = state.reviewAcknowledgeRefreshed;
                    tryWritePendingEnvelope(scopeKey, state.pendingApplyEnvelope);
                }
                render();
                return;
            }
            if (res.data.refreshed_comparison) {
                clearPendingEnvelope(scopeKey);
                state.pendingApplyEnvelope = null;
                state.reviewConflictBanner = res.data.error || 'Your planner changed since this preview was generated. Review the refreshed details below.';
                state.pendingApplyActionId = null;
                state.pendingReconcileActionId = null;
            } else {
                state.reviewApplyError = res.data.error || 'Conflict while applying task change.';
            }
            state.reviewApplyState = 'idle';
            render();
            return;
        }

        if (res.httpStatus === 400 || res.httpStatus === 422) {
            clearPendingEnvelope(scopeKey);
            state.pendingApplyEnvelope = null;
            state.pendingApplyActionId = null;
            state.pendingReconcileActionId = null;
            state.pendingApplyEditedConflict = false;
        }

        state.reviewApplyState = state.pendingApplyEditedConflict ? 'reconcile_required' : 'failed';
        state.reviewApplyError = (res.data && res.data.error) || 'Could not apply task change right now. You can retry safely.';
        render();
    }

    async function handleMarkMethodTried(appUid) {
        if (!appUid) return;
        const scopeKey = 'tried_' + appUid;
        const existingEnv = readPendingEnvelope(scopeKey);
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });

        const requestPayload = (existingEnv && existingEnv.request_payload)
            ? existingEnv.request_payload
            : {
                application_uid: appUid,
                action_id: generateActionId('ss_tried'),
                expected_version: found ? Number(found.version) : null,
            };

        tryWritePendingEnvelope(scopeKey, {
            action_id: requestPayload.action_id,
            request_payload: requestPayload,
        });

        const res = await apiRequest('/application/mark-tried', 'POST', requestPayload);

        if (res.ok && res.data) {
            clearPendingEnvelope(scopeKey);
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            }
            state.activeTab = 'methods';
            state.activeSubtab = 'active';
            render();
        }
    }

    async function handleSaveFollowUp() {
        if (!state.followUpAppUid) return;
        if (!state.followUpOutcome) {
            state.followUpErrorMsg = 'Please select whether this method helped before saving.';
            render();
            return;
        }

        const appUid = state.followUpAppUid;
        const scopeKey = 'followup_' + appUid;
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });

        const payloadKey = JSON.stringify({
            u: appUid,
            o: state.followUpOutcome,
            n: state.followUpChangeNote.trim(),
            e: state.followUpSelectedEvidence,
        });

        if (!state.pendingFollowUpActionId || state.pendingFollowUpKey !== payloadKey) {
            state.pendingFollowUpActionId = generateActionId('ss_fu');
            state.pendingFollowUpKey = payloadKey;
        }

        const requestPayload = {
            application_uid: appUid,
            action_id: state.pendingFollowUpActionId,
            feedback_outcome: state.followUpOutcome,
            follow_up_change_note: state.followUpChangeNote,
            linked_evidence: state.followUpSelectedEvidence,
            expected_version: found ? Number(found.version) : null,
        };

        const envelope = {
            action_id: requestPayload.action_id,
            payload_key: payloadKey,
            request_payload: requestPayload,
        };
        state.pendingFollowUpEnvelope = envelope;
        tryWritePendingEnvelope(scopeKey, envelope);
        tryWriteFollowUpDraft(appUid, {
            feedback_outcome: state.followUpOutcome,
            follow_up_change_note: state.followUpChangeNote,
            linked_evidence: state.followUpSelectedEvidence,
        });

        state.followUpSaveState = 'saving';
        state.followUpErrorMsg = '';
        render();

        const res = await apiRequest('/application/follow-up', 'POST', requestPayload);

        if (res.ok && res.data) {
            clearPendingEnvelope(scopeKey);
            clearFollowUpDraft(appUid);
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            }
            state.followUpAppUid = null;
            state.followUpSaveState = 'idle';
            state.followUpErrorMsg = '';
            state.pendingFollowUpActionId = null;
            state.pendingFollowUpEnvelope = null;
            state.activeTab = 'methods';
            state.activeSubtab = 'history';
            render();
            return;
        }

        state.followUpSaveState = 'failed';
        state.followUpErrorMsg = (res.data && res.data.error) || 'Could not save follow-up right now. Your draft is preserved — click Retry.';
        render();
    }

    async function handleConfirmStopMethod() {
        if (!state.stopModalAppUid) return;
        const appUid = state.stopModalAppUid;
        const scopeKey = 'stop_' + appUid;
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });

        if (!state.pendingStopActionId) {
            const existingEnv = readPendingEnvelope(scopeKey);
            state.pendingStopActionId = (existingEnv && existingEnv.action_id) ? existingEnv.action_id : generateActionId('ss_stop');
        }

        const requestPayload = {
            application_uid: appUid,
            action_id: state.pendingStopActionId,
            stopped_reason: state.stopReasonInput,
            expected_version: found ? Number(found.version) : null,
        };
        tryWritePendingEnvelope(scopeKey, {
            action_id: requestPayload.action_id,
            request_payload: requestPayload,
        });

        const res = await apiRequest('/application/stop', 'POST', requestPayload);

        if (res.ok && res.data) {
            clearPendingEnvelope(scopeKey);
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            }
            state.stopModalAppUid = null;
            state.stopReasonInput = '';
            state.pendingStopActionId = null;
            state.activeTab = 'methods';
            state.activeSubtab = 'history';
            render();
            return;
        }

        state.stopErrorMsg = (res.data && res.data.error) || 'Could not stop method right now.';
        render();
    }

    // Event delegation on appRoot
    appRoot.addEventListener('click', async function (e) {
        const target = e.target.closest('[data-ss-action]');
        if (!target) return;
        const action = target.getAttribute('data-ss-action');

        if (action === 'switch-tab') {
            e.preventDefault();
            const tab = target.getAttribute('data-tab') || 'sessions';
            state.activeTab = tab;
            if (state.workspace) {
                state.workspace.session_workspace = null;
                state.workspace.session_error = null;
            }
            try {
                const url = tab === 'methods' ? (state.basePageUrl + '?tab=methods') : state.basePageUrl;
                window.history.pushState({}, '', url);
            } catch (err) {}
            render();
            return;
        }

        if (action === 'switch-subtab') {
            e.preventDefault();
            state.activeSubtab = target.getAttribute('data-subtab') || 'active';
            render();
            return;
        }

        if (action === 'filter-category') {
            e.preventDefault();
            state.selectedCategory = target.getAttribute('data-category') || 'All';
            render();
            return;
        }

        if (action === 'clear-filters') {
            e.preventDefault();
            state.searchQuery = '';
            state.selectedCategory = 'All';
            render();
            return;
        }

        if (action === 'open-session') {
            e.preventDefault();
            const sid = Number(target.getAttribute('data-session-id') || 0);
            const appUid = target.getAttribute('data-application-uid') || null;
            await handleOpenSession(sid, appUid);
            return;
        }

        if (action === 'back-to-home') {
            e.preventDefault();
            const video = getVideoElement();
            if (video && !video.paused) {
                try { video.pause(); } catch (err) {}
            }
            state.isPlaying = false;
            const res = await apiRequest('?tab=' + encodeURIComponent(state.activeTab), 'GET');
            if (res.ok && res.data && res.data.workspace) {
                state.workspace = res.data.workspace;
            } else if (state.workspace) {
                state.workspace.session_workspace = null;
                state.workspace.session_error = null;
            }
            try {
                window.history.pushState({}, '', state.basePageUrl);
            } catch (err) {}
            render();
            return;
        }

        if (action === 'toggle-play') {
            e.preventDefault();
            const sw = state.workspace && state.workspace.session_workspace;
            const sess = sw && sw.session;
            if (!sess || !sw.media_available) return;
            const video = getVideoElement();
            if (!video) return;
            if (video.paused || video.ended) {
                try {
                    if (Number.isFinite(video.duration) && video.duration > 0 && video.currentTime >= video.duration - 0.5) {
                        video.currentTime = 0;
                    }
                    const playPromise = video.play();
                    if (playPromise && typeof playPromise.catch === 'function') {
                        playPromise.catch(function () {
                            state.isPlaying = false;
                            updatePlayerDomTime();
                        });
                    }
                } catch (err) {
                    state.isPlaying = false;
                    updatePlayerDomTime();
                }
            } else {
                try { video.pause(); } catch (err) {}
            }
            return;
        }

        if (action === 'toggle-captions') {
            e.preventDefault();
            const sw = state.workspace && state.workspace.session_workspace;
            const sess = sw && sw.session;
            if (!sess || !sess.captions_available) return;
            state.captionsEnabled = !state.captionsEnabled;
            syncActiveCaptionFromMedia();
            render();
            return;
        }

        if (action === 'toggle-fullscreen') {
            e.preventDefault();
            const playerCol = document.getElementById('cnmSsPlayerColumn');
            if (playerCol && playerCol.requestFullscreen && !document.fullscreenElement) {
                try { await playerCol.requestFullscreen(); } catch (err) {}
            } else if (document.exitFullscreen && document.fullscreenElement) {
                try { await document.exitFullscreen(); } catch (err) {}
            }
            return;
        }

        if (action === 'seek-chapter') {
            e.preventDefault();
            const ts = Math.max(0, Number(target.getAttribute('data-timestamp') || 0));
            state.currentPositionSeconds = ts;
            const sw = state.workspace && state.workspace.session_workspace;
            const sess = sw && sw.session;
            const video = getVideoElement();
            if (video && sw && sw.media_available) {
                try { video.currentTime = ts; } catch (err) {}
            }
            updatePlayerDomTime();
            syncActiveCaptionFromMedia();
            if (sess && sw && sw.media_available) {
                state.lastTelemetrySentAtMs = Date.now();
                await sendPlaybackHeartbeat(sess.session_id, ts, true, 'seek');
            }
            return;
        }

        if (action === 'open-context-tool') {
            e.preventDefault();
            const tool = target.getAttribute('data-tool');
            const video = getVideoElement();
            const exactPos = video ? Number(video.currentTime || state.currentPositionSeconds) : state.currentPositionSeconds;
            // Capture the exact timestamp when the interaction opens and preserve it across retries (Section 5)
            state.activeContextTool = tool;
            state.capturedTimestampSeconds = Math.floor(exactPos);
            state.contextActionId = generateActionId('ss_' + tool);
            state.contextSaveState = 'idle';
            state.contextErrorMsg = '';
            render();
            return;
        }

        if (action === 'close-context-tool') {
            e.preventDefault();
            state.activeContextTool = null;
            state.contextErrorMsg = '';
            render();
            return;
        }

        if (action === 'submit-bookmark') {
            e.preventDefault();
            const sid = Number(target.getAttribute('data-session-id') || 0);
            const scopeKey = 'bookmark_' + sid;
            if (!state.contextActionId) state.contextActionId = generateActionId('ss_bm');
            const requestPayload = {
                session_id: sid,
                action_id: state.contextActionId,
                captured_timestamp_seconds: state.capturedTimestampSeconds,
                title: state.bookmarkTitleInput,
                note: state.bookmarkNoteInput,
            };
            tryWritePendingEnvelope(scopeKey, {
                action_id: state.contextActionId,
                request_payload: requestPayload,
            });
            state.contextSaveState = 'saving';
            state.contextErrorMsg = '';
            const res = await apiRequest('/bookmark', 'POST', requestPayload);
            if (res.ok && res.data && res.data.bookmark) {
                clearPendingEnvelope(scopeKey);
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw) {
                    sw.bookmarks = Array.isArray(sw.bookmarks) ? sw.bookmarks : [];
                    if (!res.data.is_replay) {
                        sw.bookmarks.push(res.data.bookmark);
                    }
                }
                state.activeContextTool = null;
                state.bookmarkTitleInput = '';
                state.bookmarkNoteInput = '';
                state.contextActionId = null;
                state.contextSaveState = 'idle';
                render();
            } else {
                state.contextSaveState = 'failed';
                state.contextErrorMsg = (res.data && res.data.error) || 'Could not save moment. Timestamp is preserved — click Retry.';
                render();
            }
            return;
        }

        if (action === 'submit-doubt') {
            e.preventDefault();
            const sid = Number(target.getAttribute('data-session-id') || 0);
            const scopeKey = 'doubt_' + sid;
            if (!state.contextActionId) state.contextActionId = generateActionId('ss_dt');
            const requestPayload = {
                session_id: sid,
                action_id: state.contextActionId,
                captured_timestamp_seconds: state.capturedTimestampSeconds,
                content: state.doubtQuestionInput,
            };
            tryWritePendingEnvelope(scopeKey, {
                action_id: state.contextActionId,
                request_payload: requestPayload,
            });
            state.contextSaveState = 'saving';
            state.contextErrorMsg = '';
            const res = await apiRequest('/doubt', 'POST', requestPayload);
            if (res.ok && res.data && res.data.doubt) {
                clearPendingEnvelope(scopeKey);
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw) {
                    sw.doubts = Array.isArray(sw.doubts) ? sw.doubts : [];
                    if (!res.data.is_replay) {
                        sw.doubts.unshift(res.data.doubt);
                    }
                }
                state.activeContextTool = null;
                state.doubtQuestionInput = '';
                state.contextActionId = null;
                state.contextSaveState = 'idle';
                render();
            } else {
                state.contextSaveState = 'failed';
                state.contextErrorMsg = (res.data && res.data.error) || 'Could not submit question. Timestamp is preserved — click Retry.';
                render();
            }
            return;
        }

        if (action === 'switch-workspace-tab') {
            e.preventDefault();
            state.workspaceBottomTab = target.getAttribute('data-wtab') || 'apply';
            render();
            return;
        }

        if (action === 'keep-server-draft') {
            e.preventDefault();
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw && sw.session) {
                clearLocalRecovery(sw.session.session_id);
            }
            state.draftConflictRecoveryChoice = null;
            render();
            return;
        }

        if (action === 'restore-browser-draft') {
            e.preventDefault();
            const sw = state.workspace && state.workspace.session_workspace;
            if (sw && sw.session && state.draftConflictRecoveryChoice && state.draftConflictRecoveryChoice.browser_draft) {
                const draft = state.draftConflictRecoveryChoice.browser_draft;
                state.exerciseTaskSelect = draft.task_id || '__none__';
                state.exerciseActionText = draft.action_text || '';
                state.exerciseProposedDuration = draft.proposed_duration || '';
                state.exerciseProposedDate = draft.proposed_date || '';
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Restored local browser draft';
                state.draftConflictRecoveryChoice = null;
                render();
            }
            return;
        }

        if (action === 'retry-original-exercise') {
            e.preventDefault();
            await handleSaveExercise('saved', true, 'retry_original');
            return;
        }

        if (action === 'reconcile-edited-exercise') {
            e.preventDefault();
            await handleSaveExercise('saved', false, 'use_edited');
            return;
        }

        if (action === 'save-exercise') {
            e.preventDefault();
            const mode = target.getAttribute('data-save-mode') || 'draft';
            await handleSaveExercise(mode, false);
            return;
        }

        if (action === 'retry-save-exercise') {
            e.preventDefault();
            await handleSaveExercise('saved', true);
            return;
        }

        if (action === 'open-review-task-change') {
            e.preventDefault();
            await handleOpenReviewTaskChange();
            return;
        }

        if (action === 'close-review-modal') {
            e.preventDefault();
            state.reviewModalOpen = false;
            render();
            return;
        }

        if (action === 'confirm-task-change') {
            e.preventDefault();
            await handleConfirmTaskChange(null);
            return;
        }

        if (action === 'reconcile-apply-task') {
            e.preventDefault();
            const rawDecision = target.getAttribute('data-reconcile-decision');
            const decision = typeof rawDecision === 'string' ? rawDecision.trim() : '';
            if (decision !== 'keep_committed' && decision !== 'apply_edits') {
                state.reviewApplyError = 'Invalid or missing reconciliation decision attribute.';
                render();
                return;
            }
            await handleConfirmTaskChange(decision);
            return;
        }

        if (action === 'mark-method-tried') {
            e.preventDefault();
            const uid = target.getAttribute('data-application-uid');
            await handleMarkMethodTried(uid);
            return;
        }

        if (action === 'open-follow-up') {
            e.preventDefault();
            const uid = target.getAttribute('data-application-uid');
            initFollowUpModalState(uid);
            render();
            return;
        }

        if (action === 'select-followup-outcome') {
            e.preventDefault();
            state.followUpOutcome = target.getAttribute('data-outcome') || '';
            state.followUpErrorMsg = '';
            state.pendingFollowUpActionId = null;
            if (state.followUpAppUid) {
                tryWriteFollowUpDraft(state.followUpAppUid, {
                    feedback_outcome: state.followUpOutcome,
                    follow_up_change_note: state.followUpChangeNote,
                    linked_evidence: state.followUpSelectedEvidence,
                });
            }
            render();
            return;
        }

        if (action === 'save-follow-up') {
            e.preventDefault();
            await handleSaveFollowUp();
            return;
        }

        if (action === 'close-follow-up') {
            e.preventDefault();
            state.followUpAppUid = null;
            state.followUpErrorMsg = '';
            render();
            return;
        }

        if (action === 'open-stop-modal') {
            e.preventDefault();
            state.stopModalAppUid = target.getAttribute('data-application-uid');
            state.stopReasonInput = '';
            state.stopErrorMsg = '';
            state.pendingStopActionId = null;
            render();
            return;
        }

        if (action === 'close-stop-modal') {
            e.preventDefault();
            state.stopModalAppUid = null;
            render();
            return;
        }

        if (action === 'confirm-stop-method') {
            e.preventDefault();
            await handleConfirmStopMethod();
            return;
        }
    });

    render();
})();
