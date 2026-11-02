/**
 * Client Runtime: REFOCUS Mock Autopsy v1
 *
 * Connected Views:
 * - View A: Mock Autopsy Home (eligible completed REINFORCE & manual test attempts, separate review status vs follow-through)
 * - View B: 3-Step Analysis Workspace (1. Review questions -> 2. Find patterns -> 3. Choose actions)
 * - View C: Saved Analysis Detail (5 strictly separated follow-through states + explicit Edit analysis)
 */
(function () {
    'use strict';

    var bootEl = document.getElementById('cnmMockAutopsyBootData');
    var shellEl = document.getElementById('cnmMaShell');
    if (!bootEl || !shellEl) {
        return;
    }

    var boot = {};
    try {
        boot = JSON.parse(bootEl.textContent || '{}') || {};
    } catch (e) {
        boot = {};
    }

    // Mobile drawer toggle (shared REFOCUS shell rail)
    (function initMobileDrawer() {
        var menuBtn = document.getElementById('cnmRhMenuBtn');
        var closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        var drawer = document.getElementById('cnmRhNavDrawer');
        var backdrop = document.getElementById('cnmRhBackdrop');
        if (!menuBtn || !drawer) return;

        function setOpen(open) {
            drawer.classList.toggle('is-open', open);
            if (backdrop) backdrop.classList.toggle('is-open', open);
            menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        menuBtn.addEventListener('click', function () { setOpen(true); });
        if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });
        if (backdrop) backdrop.addEventListener('click', function () { setOpen(false); });
    })();

    if (boot.status === 'restricted' || boot.status === 'unavailable' || !boot.home_view) {
        return;
    }

    var STUDENT_ID = Number(boot.student_id || 0);
    var CAN_EDIT = Boolean(boot.can_edit);
    var IS_PARENT_VIEW = Boolean(boot.is_parent_view);
    var REST_BASE = String(boot.rest_base_url || '/wp-json/cnm-dashboard/v1/refocus/mock-autopsy').replace(/\/+$/, '');
    var REST_NONCE = String(boot.rest_nonce || '');
    var BASE_PAGE_URL = String(boot.base_page_url || '/dashboard/refocus/mock-autopsy');
    var LOGIN_URL = String(boot.login_url || '/wp-login.php');
    var STORAGE_PREFIX = 'cnm_ma_recovery_v1_s' + STUDENT_ID + '_';
    var LAST_KEY_STORAGE = 'cnm_ma_last_key_v1_s' + STUDENT_ID;

    var state = {
        activeView: 'home', // 'home' | 'workspace' | 'saved_detail' | 'attempt_error'
        homeView: boot.home_view,
        workspace: boot.initial_workspace || null,
        attemptError: boot.attempt_error || null,
        currentStep: 1,
        filters: {
            outcome: 'incorrect', // 'incorrect' | 'unattempted' | 'correct' | 'flagged' | 'all'
            difficulty: 'all',
            topic: 'all'
        },
        selectedQuestionId: null,
        isEditingQuestion: false,
        justSavedQuestionBanner: false,
        questionDraft: null,
        questionDirty: false,
        questionSaveError: null,
        savedQuestionListScrollY: 0,
        reflectionNotesDraft: '',
        correctionsDraft: [],
        workspaceDirty: false,
        inFlight: false,
        liveSessionEditedKeys: {},
        pendingConflictNewActionFn: null,
        aggregateNewEntryDraft: {
            question_ref: 'Q1',
            topic_label: '',
            primary_cause: 'Concept gap',
            note: '',
            proposed_correction_type: 'revisit_concept_lesson',
            proposed_correction_note: ''
        }
    };

    // DOM References
    var els = {
        backAllBtn: document.getElementById('cnmMaBackAllTestsBtn'),
        homeKicker: document.getElementById('cnmMaHomeKicker'),
        saveBadge: document.getElementById('cnmMaSaveStateBadge'),
        saveText: document.getElementById('cnmMaSaveStateText'),
        recoveryBanner: document.getElementById('cnmMaRecoveryBanner'),
        recoveryTitle: document.getElementById('cnmMaRecoveryTitle'),
        recoveryPill: document.getElementById('cnmMaRecoveryPill'),
        recoveryBody: document.getElementById('cnmMaRecoveryBody'),
        recoveryResumeBtn: document.getElementById('cnmMaRecoveryResumeBtn'),
        recoveryDiscardBtn: document.getElementById('cnmMaRecoveryDiscardBtn'),
        reauthLink: document.getElementById('cnmMaReauthLink'),
        conflictBanner: document.getElementById('cnmMaConflictBanner'),
        conflictTitle: document.getElementById('cnmMaConflictTitle'),
        conflictCodePill: document.getElementById('cnmMaConflictCodePill'),
        conflictBody: document.getElementById('cnmMaConflictBody'),
        conflictComparison: document.getElementById('cnmMaConflictComparison'),
        conflictRefreshBtn: document.getElementById('cnmMaConflictRefreshBtn'),
        conflictNewActionBtn: document.getElementById('cnmMaConflictNewActionBtn'),
        globalToast: document.getElementById('cnmMaGlobalToast'),
        globalToastText: document.getElementById('cnmMaGlobalToastText'),
        attemptErrorCard: document.getElementById('cnmMaAttemptErrorCard'),
        attemptErrorText: document.getElementById('cnmMaAttemptErrorText'),
        errorBackHomeBtn: document.getElementById('cnmMaErrorBackHomeBtn'),
        homeView: document.getElementById('cnmMaHomeView'),
        homeSummaryRow: document.getElementById('cnmMaHomeSummaryRow'),
        homeListWrap: document.getElementById('cnmMaHomeListWrap'),
        workspaceView: document.getElementById('cnmMaWorkspaceView'),
        testBadges: document.getElementById('cnmMaTestBadges'),
        testTitle: document.getElementById('cnmMaTestTitle'),
        testMetaSub: document.getElementById('cnmMaTestMetaSub'),
        scoreObtained: document.getElementById('cnmMaScoreObtained'),
        scoreMax: document.getElementById('cnmMaScoreMax'),
        mobileStepMeta: document.getElementById('cnmMaMobileStepMeta'),
        statsStrip: document.getElementById('cnmMaStatsStrip'),
        stepBtn1: document.getElementById('cnmMaStepBtn1'),
        stepBtn2: document.getElementById('cnmMaStepBtn2'),
        stepBtn3: document.getElementById('cnmMaStepBtn3'),
        step1Panel: document.getElementById('cnmMaStep1Panel'),
        step1Heading: document.getElementById('cnmMaStep1Heading'),
        step1SubtleNote: document.getElementById('cnmMaStep1SubtleNote'),
        aggregateWrap: document.getElementById('cnmMaAggregateLimitationWrap'),
        filtersWrap: document.getElementById('cnmMaFiltersWrap'),
        outcomePills: document.getElementById('cnmMaOutcomeFilterPills'),
        difficultyFilter: document.getElementById('cnmMaDifficultyFilter'),
        topicFilter: document.getElementById('cnmMaTopicFilter'),
        desktopTableWrap: document.getElementById('cnmMaQuestionsDesktopTableWrap'),
        mobileListWrap: document.getElementById('cnmMaQuestionsMobileListWrap'),
        detailPanel: document.getElementById('cnmMaQuestionDetailPanel'),
        step1ReturnBtn: document.getElementById('cnmMaStep1ReturnLaterBtn'),
        step1ContinueBtn: document.getElementById('cnmMaStep1ContinueBtn'),
        step2Panel: document.getElementById('cnmMaStep2Panel'),
        step2Content: document.getElementById('cnmMaStep2Content'),
        step2BackBtn: document.getElementById('cnmMaStep2BackBtn'),
        step2ContinueBtn: document.getElementById('cnmMaStep2ContinueBtn'),
        step3Panel: document.getElementById('cnmMaStep3Panel'),
        step3Content: document.getElementById('cnmMaStep3Content'),
        step3BackBtn: document.getElementById('cnmMaStep3BackBtn'),
        step3SaveDraftBtn: document.getElementById('cnmMaStep3SaveDraftBtn'),
        step3ApplyBtn: document.getElementById('cnmMaStep3ApplyBtn'),
        savedDetailView: document.getElementById('cnmMaSavedDetailView'),
        savedDetailContent: document.getElementById('cnmMaSavedDetailContent')
    };

    function escHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function generateActionId(prefix) {
        return prefix + '_s' + STUDENT_ID + '_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 9);
    }

    function fingerprintPayload(obj) {
        try {
            return JSON.stringify(obj);
        } catch (e) {
            return String(Date.now());
        }
    }

    function setSaveStatus(mode, customText) {
        if (!els.saveBadge || !els.saveText) return;
        els.saveBadge.setAttribute('data-state', mode);
        var defaultLabels = {
            saved: IS_PARENT_VIEW ? 'Read-only' : 'Saved',
            saving: 'Saving\u2026',
            unsaved: 'Unsaved change',
            device: 'Saved on this device',
            failed: 'Save failed',
            expired: 'Session expired',
            conflict: 'Conflict detected'
        };
        els.saveText.textContent = customText || defaultLabels[mode] || 'Saved';
    }

    var toastTimer = null;
    function showToast(msg) {
        if (!els.globalToast || !els.globalToastText) return;
        els.globalToastText.textContent = msg;
        els.globalToast.hidden = false;
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            els.globalToast.hidden = true;
        }, 3800);
    }

    // Confirmed device recovery storage ("Saved on this device" ONLY after verified write + read-back)
    function storageKeyForAttempt(attemptKey) {
        return STORAGE_PREFIX + String(attemptKey || 'global');
    }

    function writeRecoveryRecord(attemptKey, record) {
        if (!CAN_EDIT || !attemptKey) return false;
        try {
            var key = storageKeyForAttempt(attemptKey);
            var payloadStr = JSON.stringify(record);
            window.localStorage.setItem(key, payloadStr);
            var readBack = window.localStorage.getItem(key);
            if (readBack === payloadStr) {
                window.localStorage.setItem(LAST_KEY_STORAGE, String(attemptKey));
                return true;
            }
            return false;
        } catch (e) {
            return false;
        }
    }

    function readRecoveryRecord(attemptKey) {
        if (!CAN_EDIT || !attemptKey) return null;
        try {
            var raw = window.localStorage.getItem(storageKeyForAttempt(attemptKey));
            if (!raw) return null;
            var parsed = JSON.parse(raw);
            return (parsed && parsed.attempt_key === attemptKey) ? parsed : null;
        } catch (e) {
            return null;
        }
    }

    function clearRecoveryRecord(attemptKey) {
        if (!attemptKey) return;
        try {
            window.localStorage.removeItem(storageKeyForAttempt(attemptKey));
            if (window.localStorage.getItem(LAST_KEY_STORAGE) === String(attemptKey)) {
                window.localStorage.removeItem(LAST_KEY_STORAGE);
            }
        } catch (e) {}
    }

    function findAnyRecoveryRecord() {
        if (!CAN_EDIT) return null;
        try {
            var lastKey = window.localStorage.getItem(LAST_KEY_STORAGE);
            if (lastKey) {
                var rec = readRecoveryRecord(lastKey);
                if (rec) return rec;
            }
            for (var i = 0; i < window.localStorage.length; i++) {
                var k = window.localStorage.key(i);
                if (k && k.indexOf(STORAGE_PREFIX) === 0) {
                    var parsed = JSON.parse(window.localStorage.getItem(k) || 'null');
                    if (parsed && parsed.attempt_key) return parsed;
                }
            }
        } catch (e) {}
        return null;
    }

    function apiRequest(method, subPath, bodyObj) {
        var url = REST_BASE + (subPath || '');
        var opts = {
            method: method,
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': REST_NONCE,
                'Accept': 'application/json'
            }
        };
        if (method === 'GET' && bodyObj) {
            var qs = Object.keys(bodyObj).filter(function (k) {
                return bodyObj[k] !== null && bodyObj[k] !== undefined && bodyObj[k] !== '';
            }).map(function (k) {
                return encodeURIComponent(k) + '=' + encodeURIComponent(String(bodyObj[k]));
            }).join('&');
            if (qs) url += (url.indexOf('?') === -1 ? '?' : '&') + qs;
        } else if (bodyObj) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(bodyObj);
        }

        return window.fetch(url, opts).then(function (res) {
            return res.text().then(function (txt) {
                var json = null;
                try {
                    json = JSON.parse(txt);
                } catch (e) {
                    json = { status: 'error', error: 'Unexpected server response.' };
                }
                return { ok: res.ok, httpStatus: res.status, data: json || {} };
            });
        }).catch(function (err) {
            return {
                ok: false,
                httpStatus: 0,
                networkError: true,
                data: { status: 'unavailable', error: 'Network connection interrupted (' + (err && err.message ? err.message : 'offline') + ').' }
            };
        });
    }

    function isMobileViewport() {
        return window.innerWidth <= 768;
    }

    function syncUrlAttemptParam(attempt) {
        if (!window.history || !window.history.replaceState) return;
        try {
            var u = new URL(BASE_PAGE_URL, window.location.origin);
            if (attempt) {
                if (attempt.source_type === 'checkpoint_attempt' && attempt.checkpoint_attempt_id) {
                    u.searchParams.set('attempt_id', String(attempt.checkpoint_attempt_id));
                } else if (attempt.score_id) {
                    u.searchParams.set('score_id', String(attempt.score_id));
                }
            }
            window.history.replaceState({}, '', u.pathname + u.search);
        } catch (e) {}
    }

    function difficultyPillClass(diffKey) {
        if (diffKey === 'easy') return 'cnm-ma-pill cnm-ma-pill-green';
        if (diffKey === 'medium') return 'cnm-ma-pill cnm-ma-pill-amber';
        if (diffKey === 'hard') return 'cnm-ma-pill cnm-ma-pill-red';
        return 'cnm-ma-pill cnm-ma-pill-slate';
    }

    function outcomePillClass(outcome) {
        if (outcome === 'correct') return 'cnm-ma-pill cnm-ma-pill-green';
        if (outcome === 'unattempted') return 'cnm-ma-pill cnm-ma-pill-blue';
        return 'cnm-ma-pill cnm-ma-pill-red';
    }

    function reviewStatusPillClass(st) {
        if (st === 'reviewed') return 'cnm-ma-pill cnm-ma-pill-green';
        if (st === 'draft') return 'cnm-ma-pill cnm-ma-pill-amber';
        return 'cnm-ma-pill cnm-ma-pill-slate';
    }

    // Hydrate workspace state from authoritative server payload
    function adoptWorkspace(ws, opts) {
        opts = opts || {};
        state.workspace = ws;
        state.attemptError = null;
        if (!ws || !ws.attempt) return;

        var autopsy = ws.autopsy || {};
        var hasPendingOp = Boolean(autopsy.pending_operation && autopsy.pending_operation.action_id);
        state.currentStep = opts.forceStep || (hasPendingOp ? 3 : Number(autopsy.current_step || 1));
        if (state.currentStep < 1 || state.currentStep > 3) state.currentStep = 1;

        state.reflectionNotesDraft = String(autopsy.notes || '');
        state.correctionsDraft = (ws.corrections || []).map(function (c) {
            return JSON.parse(JSON.stringify(c));
        });
        state.workspaceDirty = false;

        // Default outcome filter: Incorrect if any incorrect exist, else Unanswered, else All
        if (!opts.preserveFilters) {
            var counts = (ws.filters_meta && ws.filters_meta.counts) ? ws.filters_meta.counts : {};
            if (Number(counts.incorrect || 0) > 0) {
                state.filters.outcome = 'incorrect';
            } else if (Number(counts.unattempted || 0) > 0) {
                state.filters.outcome = 'unattempted';
            } else {
                state.filters.outcome = 'all';
            }
            state.filters.difficulty = 'all';
            state.filters.topic = 'all';
        }

        if (!opts.preserveQuestionSelection) {
            state.selectedQuestionId = null;
            state.isEditingQuestion = false;
            state.questionDraft = null;
            state.questionDirty = false;
            state.questionSaveError = null;
            state.justSavedQuestionBanner = false;
            if (els.workspaceView) els.workspaceView.removeAttribute('data-mobile-detail');
        }

        // Choose view: if reviewed and no partial commit awaits recovery, open Saved Analysis Detail (View C); else Workspace (View B)
        if (opts.forceView) {
            state.activeView = opts.forceView;
        } else if (!hasPendingOp && autopsy.review_status === 'reviewed' && !opts.editMode) {
            state.activeView = 'saved_detail';
        } else {
            state.activeView = 'workspace';
        }

        if (hasPendingOp && !IS_PARENT_VIEW) {
            setSaveStatus('unsaved', 'Partial save \u00b7 Recovery needed');
        }

        syncUrlAttemptParam(ws.attempt);
    }

    function renderRecoveryBanner() {
        if (!els.recoveryBanner || !CAN_EDIT) return;
        if (els.conflictBanner && !els.conflictBanner.hidden) {
            els.recoveryBanner.hidden = true;
            return;
        }
        var currentKey = (state.workspace && state.workspace.attempt) ? state.workspace.attempt.attempt_key : null;
        var srvPending = (state.workspace && state.workspace.autopsy && state.workspace.autopsy.pending_operation)
            ? state.workspace.autopsy.pending_operation
            : null;
        var rec = currentKey ? readRecoveryRecord(currentKey) : findAnyRecoveryRecord();

        if (srvPending && !state.inFlight) {
            var attTitle = (state.workspace && state.workspace.attempt && state.workspace.attempt.test_title)
                ? state.workspace.attempt.test_title
                : (currentKey || 'Test analysis');
            var committedTasks = Number(srvPending.tasks_committed_count || 0);
            var totalTasks = Number(srvPending.tasks_total_count || 0);
            var committedRevs = Number(srvPending.revisions_committed_count || 0);
            var totalRevs = Number(srvPending.revisions_total_count || 0);

            els.recoveryBanner.hidden = false;
            els.recoveryTitle.textContent = 'Partial correction save needs recovery (' + attTitle + ')';
            els.recoveryPill.textContent = 'Partial progress: ' + committedTasks + ' of ' + totalTasks + ' tasks saved';
            els.recoveryBody.textContent = 'An earlier save created ' + committedTasks + ' of ' + totalTasks + ' planned tasks' +
                (totalRevs > 0 ? (' and ' + committedRevs + ' of ' + totalRevs + ' revision items') : '') +
                ' before finishing. Retry safely to resume without duplicates, or edit details below to reconcile.';
            els.recoveryResumeBtn.textContent = 'Retry pending save';
            if (els.recoveryDiscardBtn) els.recoveryDiscardBtn.hidden = true;
            return;
        }

        if (els.recoveryDiscardBtn) els.recoveryDiscardBtn.hidden = false;

        if (!rec) {
            els.recoveryBanner.hidden = true;
            return;
        }

        var isPending = Boolean(rec.pending_action && rec.pending_action.action_id && !state.inFlight);
        if (!isPending && state.liveSessionEditedKeys && state.liveSessionEditedKeys[rec.attempt_key]) {
            els.recoveryBanner.hidden = true;
            return;
        }

        els.recoveryBanner.hidden = false;
        els.recoveryTitle.textContent = isPending
            ? 'Unconfirmed save preserved (' + (rec.test_title || rec.attempt_key) + ')'
            : 'Unsaved local draft preserved (' + (rec.test_title || rec.attempt_key) + ')';
        els.recoveryPill.textContent = 'Saved on this device';
        els.recoveryBody.textContent = isPending
            ? 'Your last save did not receive a server confirmation. Retry safely using its original action identity so no duplicate tasks or classifications are created.'
            : 'Your unsaved edits were saved on this device. Resume to restore and save them to your workspace.';
        els.recoveryResumeBtn.textContent = isPending ? 'Retry pending save' : 'Resume draft';
    }

    function hideConflictBanner() {
        if (els.conflictBanner) els.conflictBanner.hidden = true;
        if (els.conflictComparison) {
            els.conflictComparison.hidden = true;
            els.conflictComparison.textContent = '';
        }
        if (els.conflictNewActionBtn) {
            els.conflictNewActionBtn.hidden = true;
            els.conflictNewActionBtn.textContent = 'Save newer edits as new update';
        }
        state.pendingConflictNewActionFn = null;
        state.pendingConflictKeepFn = null;
        state.activeConflictCode = null;
    }

    function showConflictBanner(errCode, message, comparisonHtml, onNewActionFn, opts) {
        opts = opts || {};
        if (!els.conflictBanner) return;
        state.activeConflictCode = errCode || null;
        setSaveStatus('conflict', 'Reconciliation required');
        els.conflictBanner.hidden = false;

        var isPartialReconcile = (errCode === 'partial_commit_reconciliation_required' || errCode === 'linked_task_edit_requires_reconciliation');

        els.conflictCodePill.textContent = errCode === 'planner_revision_conflict'
            ? 'Plan updated'
            : (isPartialReconcile
                ? 'Reconciliation needed'
                : (errCode === 'action_already_committed_modified_draft' ? 'Already committed' : 'Version conflict'));
        els.conflictTitle.textContent = errCode === 'planner_revision_conflict'
            ? 'Your study plan changed before these corrections were added'
            : (isPartialReconcile
                ? 'Partial progress exists with earlier correction details'
                : (errCode === 'action_already_committed_modified_draft'
                    ? 'Earlier save already succeeded on the server'
                    : 'This analysis was updated in another session'));
        els.conflictBody.textContent = message || 'Review the refreshed server state before applying new changes.';

        if (comparisonHtml && els.conflictComparison) {
            els.conflictComparison.innerHTML = comparisonHtml;
            els.conflictComparison.hidden = false;
        } else if (els.conflictComparison) {
            els.conflictComparison.hidden = true;
        }

        state.pendingConflictKeepFn = typeof opts.onKeepFn === 'function' ? opts.onKeepFn : null;

        if (typeof onNewActionFn === 'function' && els.conflictNewActionBtn) {
            state.pendingConflictNewActionFn = onNewActionFn;
            els.conflictNewActionBtn.hidden = false;
            els.conflictNewActionBtn.textContent = opts.newActionLabel || (isPartialReconcile ? 'Apply edited details to plan' : 'Save newer edits as new update');
            els.conflictRefreshBtn.textContent = opts.keepLabel || (isPartialReconcile ? 'Keep committed details & finish' : 'Keep committed server record');
        } else if (els.conflictNewActionBtn) {
            state.pendingConflictNewActionFn = null;
            els.conflictNewActionBtn.hidden = true;
            els.conflictRefreshBtn.textContent = opts.keepLabel || 'Review refreshed state';
        }
    }

    function renderAll() {
        var isHome = (state.activeView === 'home');
        var isWs = (state.activeView === 'workspace');
        var isSaved = (state.activeView === 'saved_detail');
        var isErr = (state.activeView === 'attempt_error');

        if (els.backAllBtn) els.backAllBtn.hidden = isHome;
        if (els.homeKicker) els.homeKicker.hidden = !isHome;

        if (els.attemptErrorCard) {
            els.attemptErrorCard.hidden = !isErr;
            if (isErr && state.attemptError && els.attemptErrorText) {
                els.attemptErrorText.textContent = state.attemptError.message || 'Unable to open requested test attempt.';
            }
        }
        if (els.homeView) els.homeView.hidden = !isHome;
        if (els.workspaceView) els.workspaceView.hidden = !isWs;
        if (els.savedDetailView) els.savedDetailView.hidden = !isSaved;

        renderRecoveryBanner();

        if (isHome) {
            renderHomeView();
        } else if (isWs && state.workspace) {
            renderWorkspaceView();
        } else if (isSaved && state.workspace) {
            renderSavedDetailView();
        }
    }

    // VIEW A: Mock Autopsy Home
    function renderHomeView() {
        var hv = state.homeView || {};
        var counts = hv.counts || {};
        var tests = Array.isArray(hv.eligible_tests) ? hv.eligible_tests : [];

        if (els.homeSummaryRow) {
            els.homeSummaryRow.innerHTML =
                '<div class="cnm-ma-metric-card"><div class="cnm-ma-metric-val">' + Number(counts.total_eligible || 0) + '</div><div class="cnm-ma-metric-lbl">Eligible completed tests</div></div>' +
                '<div class="cnm-ma-metric-card"><div class="cnm-ma-metric-val">' + Number(counts.not_started || 0) + '</div><div class="cnm-ma-metric-lbl">Not started</div></div>' +
                '<div class="cnm-ma-metric-card"><div class="cnm-ma-metric-val">' + Number(counts.draft || 0) + '</div><div class="cnm-ma-metric-lbl">In draft</div></div>' +
                '<div class="cnm-ma-metric-card"><div class="cnm-ma-metric-val">' + Number(counts.reviewed || 0) + '</div><div class="cnm-ma-metric-lbl">Reviewed</div></div>';
        }

        if (!els.homeListWrap) return;

        if (tests.length === 0) {
            var empty = hv.empty_state || {};
            els.homeListWrap.innerHTML =
                '<div class="cnm-ma-state-card" id="cnmMaEmptyHomeState">' +
                    '<span class="cnm-ma-kicker">First-Time Setup · Authoritative Evidence Required</span>' +
                    '<h2>' + escHtml(empty.heading || 'No completed tests ready for Mock Autopsy yet') + '</h2>' +
                    '<p>' + escHtml(empty.description || 'Complete an eligible REINFORCE practice assessment first.') + '</p>' +
                    '<div class="cnm-ma-state-actions">' +
                        '<a class="cnm-ma-btn cnm-ma-btn-gold" href="' + escHtml(empty.reinforce_url || '/dashboard/courses') + '">' +
                            escHtml(empty.reinforce_cta || 'Go to REINFORCE assessments') + ' &rarr;' +
                        '</a>' +
                    '</div>' +
                '</div>';
            return;
        }

        var html = '';
        tests.forEach(function (t) {
            var revStatus = t.review_status || 'not_started';
            var ft = t.follow_through || {};
            var btnClass = revStatus === 'reviewed' ? 'cnm-ma-btn cnm-ma-btn-outline' : 'cnm-ma-btn cnm-ma-btn-gold';
            var actionLabel = IS_PARENT_VIEW
                ? (revStatus === 'not_started' ? 'View test summary' : 'View analysis')
                : (t.primary_action_label || 'Start analysis');

            var sourcePillClass = t.is_self_reported ? 'cnm-ma-pill cnm-ma-pill-amber' : 'cnm-ma-pill cnm-ma-pill-blue';
            var breakdownParts = [];
            if (!t.is_aggregate_only || (t.correct_count + t.incorrect_count + t.unattempted_count) > 0) {
                breakdownParts.push(Number(t.correct_count || 0) + ' correct');
                breakdownParts.push(Number(t.incorrect_count || 0) + ' incorrect');
                breakdownParts.push(Number(t.unattempted_count || 0) + ' unanswered');
            }

            html +=
                '<article class="cnm-ma-test-row-card" data-attempt-key="' + escHtml(t.attempt_key) + '">' +
                    '<div class="cnm-ma-test-row-top">' +
                        '<div class="cnm-ma-test-row-info">' +
                            '<div class="cnm-ma-test-row-badges">' +
                                '<span class="' + sourcePillClass + '">' + escHtml(t.source_badge || 'Assessment') + '</span>' +
                                '<span class="' + reviewStatusPillClass(revStatus) + '" data-role="review-status">' +
                                    'Review: ' + escHtml(t.review_status_label || 'Not started') +
                                '</span>' +
                                (t.is_aggregate_only ? '<span class="cnm-ma-pill cnm-ma-pill-slate">Aggregate-only record</span>' : '') +
                            '</div>' +
                            '<h2 class="cnm-ma-test-row-title">' + escHtml(t.test_title) + '</h2>' +
                            '<div class="cnm-ma-test-row-meta">' +
                                '<span>' + escHtml(t.attempt_date_label || 'Date unavailable') + '</span>' +
                                (t.course_title ? '<span>&middot; ' + escHtml(t.course_title) + '</span>' : '') +
                                (breakdownParts.length ? '<span>&middot; ' + escHtml(breakdownParts.join(' · ')) + '</span>' : '') +
                            '</div>' +
                        '</div>' +
                        '<div class="cnm-ma-test-row-right">' +
                            '<div class="cnm-ma-test-row-score">' +
                                '<strong>' + escHtml(t.score_display || '—') + '</strong>' +
                                '<span>' + Number(t.score_percentage || 0).toFixed(1) + '% &middot; ' + escHtml(t.marking_scheme_label || 'Scheme unavailable') + '</span>' +
                            '</div>' +
                            '<button type="button" class="' + btnClass + ' cnm-ma-open-attempt-btn" ' +
                                'data-attempt-key="' + escHtml(t.attempt_key) + '" ' +
                                'data-primary-action="' + escHtml(t.primary_action_key || 'start') + '">' +
                                escHtml(actionLabel) +
                            '</button>' +
                        '</div>' +
                    '</div>' +
                    '<div class="cnm-ma-test-row-follow" data-role="follow-through">' +
                        '<div><span class="cnm-ma-follow-tag">Correction follow-through:</span>' + escHtml(ft.summary_label || 'No corrections planned yet') + '</div>' +
                        (t.reviewed_questions_count > 0
                            ? '<span>' + Number(t.reviewed_questions_count) + (t.total_questions > 0 ? (' of ' + Number(t.total_questions)) : '') + ' reviewed</span>'
                            : '<span>0 reviewed</span>') +
                    '</div>' +
                '</article>';
        });

        els.homeListWrap.innerHTML = html;
    }

    // VIEW B: 3-Step Analysis Workspace
    function renderWorkspaceView() {
        var ws = state.workspace;
        if (!ws || !ws.attempt) return;
        var att = ws.attempt;
        var aut = ws.autopsy || {};

        // Badges + Title + Score
        var badgesHtml = '<span class="' + (att.is_self_reported ? 'cnm-ma-pill cnm-ma-pill-amber' : 'cnm-ma-pill cnm-ma-pill-blue') + '">' +
            escHtml(att.source_badge || 'Assessment') + '</span>';
        badgesHtml += '<span class="' + reviewStatusPillClass(aut.review_status || 'not_started') + '">' +
            escHtml(aut.review_status_label || 'Not started') + '</span>';
        if (att.is_aggregate_only) {
            badgesHtml += '<span class="cnm-ma-pill cnm-ma-pill-slate">Aggregate-only · Limited reflection</span>';
        }
        if (els.testBadges) els.testBadges.innerHTML = badgesHtml;
        if (els.testTitle) els.testTitle.textContent = att.test_title || 'Test Analysis';

        var metaParts = [att.attempt_date_label || 'Date unavailable'];
        if (att.course_title) metaParts.push(att.course_title);
        if (att.lesson_title && att.lesson_title !== att.test_title) metaParts.push(att.lesson_title);
        if (els.testMetaSub) els.testMetaSub.textContent = metaParts.join(' · ');

        var scoreParts = String(att.score_display || '0 / 0').split('/');
        if (els.scoreObtained) els.scoreObtained.textContent = (scoreParts[0] || '0').trim();
        if (els.scoreMax) els.scoreMax.textContent = scoreParts[1] ? ('/ ' + scoreParts[1].trim()) : '';

        var stepNames = { 1: 'Review questions', 2: 'Find patterns', 3: 'Choose actions' };
        var reviewedCount = Number(aut.reviewed_questions_count || 0);
        var totalQ = Number(att.total_questions || 0);
        if (els.mobileStepMeta) {
            els.mobileStepMeta.textContent = (totalQ > 0 ? (reviewedCount + ' of ' + totalQ + ' reviewed · ') : '') +
                'Step ' + state.currentStep + ' of 3 · ' + (stepNames[state.currentStep] || '');
        }

        // Stats strip matching agreed design
        if (els.statsStrip) {
            var accMain = att.attempted_count > 0 ? (att.correct_count + ' / ' + att.attempted_count) : '0 / 0';
            var accPct = (att.attempted_accuracy_pct !== null && att.attempted_accuracy_pct !== undefined)
                ? (Number(att.attempted_accuracy_pct).toFixed(1) + '%')
                : '—';
            els.statsStrip.innerHTML =
                '<div class="cnm-ma-stat-cell">' +
                    '<div class="cnm-ma-stat-big is-green">' + Number(att.correct_count || 0) + '</div>' +
                    '<div class="cnm-ma-stat-lbl">Correct</div>' +
                '</div>' +
                '<div class="cnm-ma-stat-cell">' +
                    '<div class="cnm-ma-stat-big is-red">' + Number(att.incorrect_count || 0) + '</div>' +
                    '<div class="cnm-ma-stat-lbl">Incorrect</div>' +
                '</div>' +
                '<div class="cnm-ma-stat-cell">' +
                    '<div class="cnm-ma-stat-big is-blue">' + Number(att.unattempted_count || 0) + '</div>' +
                    '<div class="cnm-ma-stat-lbl">Unanswered</div>' +
                '</div>' +
                '<div class="cnm-ma-stat-cell">' +
                    '<div class="cnm-ma-stat-big">' + escHtml(accMain) + '</div>' +
                    '<div class="cnm-ma-stat-lbl">Attempted accuracy</div>' +
                    '<div class="cnm-ma-stat-sub">' + escHtml(accPct) + '</div>' +
                '</div>' +
                '<div class="cnm-ma-stat-cell">' +
                    '<div class="cnm-ma-stat-lbl" style="margin-top:0;">Marking scheme</div>' +
                    '<div class="cnm-ma-stat-sub" style="margin-top:6px;">' + escHtml(att.marking_scheme_label || 'Marking scheme unavailable') + '</div>' +
                '</div>';
        }

        // Stepper buttons
        [1, 2, 3].forEach(function (s) {
            var btn = els['stepBtn' + s];
            if (!btn) return;
            var active = (state.currentStep === s);
            btn.classList.toggle('is-active', active);
            if (active) {
                btn.setAttribute('aria-current', 'step');
            } else {
                btn.removeAttribute('aria-current');
            }
        });

        if (els.step1Panel) els.step1Panel.hidden = (state.currentStep !== 1);
        if (els.step2Panel) els.step2Panel.hidden = (state.currentStep !== 2);
        if (els.step3Panel) els.step3Panel.hidden = (state.currentStep !== 3);

        if (state.currentStep === 1) {
            renderStep1Panel();
        } else if (state.currentStep === 2) {
            renderStep2Panel();
        } else if (state.currentStep === 3) {
            renderStep3Panel();
        }
    }

    // STEP 1: Question List + Filters + Contextual Question Detail (or Honest Aggregate-Only Reflection)
    function renderStep1Panel() {
        var ws = state.workspace;
        var att = ws.attempt;
        var aut = ws.autopsy || {};

        if (att.is_aggregate_only) {
            renderStep1AggregateOnly(ws);
            return;
        }

        if (els.aggregateWrap) els.aggregateWrap.hidden = true;
        if (els.filtersWrap) els.filtersWrap.hidden = false;
        if (els.desktopTableWrap) els.desktopTableWrap.hidden = false;
        if (els.mobileListWrap) els.mobileListWrap.hidden = false;

        var questions = Array.isArray(ws.questions) ? ws.questions : [];
        var reviewedCount = questions.filter(function (q) { return q.review_status === 'reviewed'; }).length;

        if (els.step1Heading) {
            els.step1Heading.innerHTML = 'Review questions <span>(' + reviewedCount + ' of ' + questions.length + ')</span>';
        }

        var prac = att.practice_engagement || {};
        var pracNotes = [];
        if (Number(prac.assisted_correct || 0) > 0) pracNotes.push(prac.assisted_correct + ' assisted correct');
        if (Number(prac.solution_viewed_correct || 0) > 0) pracNotes.push(prac.solution_viewed_correct + ' solution-viewed correct');
        if (els.step1SubtleNote) {
            els.step1SubtleNote.textContent = pracNotes.length
                ? ('Recorded practice context: ' + pracNotes.join(' · ') + ' (not counted as independent success)')
                : 'Original answers and scores are read-only.';
        }

        // Filter pills
        var fCounts = (ws.filters_meta && ws.filters_meta.counts) ? ws.filters_meta.counts : {};
        var pillDefs = [
            { key: 'incorrect', label: 'Incorrect (' + Number(fCounts.incorrect || 0) + ')' },
            { key: 'unattempted', label: 'Unanswered (' + Number(fCounts.unattempted || 0) + ')' },
            { key: 'flagged', label: 'Correct but uncertain' + (Number(fCounts.flagged || 0) > 0 ? (' (' + Number(fCounts.flagged) + ')') : '') },
            { key: 'correct', label: 'Correct (' + Number(fCounts.correct || 0) + ')' },
            { key: 'all', label: 'All (' + Number(fCounts.all || questions.length) + ')' }
        ];
        if (els.outcomePills) {
            els.outcomePills.innerHTML = pillDefs.map(function (p) {
                var act = state.filters.outcome === p.key;
                return '<button type="button" class="cnm-ma-filter-pill' + (act ? ' is-active' : '') + '" data-outcome-filter="' + escHtml(p.key) + '" aria-pressed="' + (act ? 'true' : 'false') + '">' +
                    escHtml(p.label) + '</button>';
            }).join('');
        }

        // Populate Difficulty & Topic selects
        if (els.difficultyFilter) {
            var diffs = (ws.filters_meta && ws.filters_meta.difficulties) ? ws.filters_meta.difficulties : {};
            var dHtml = '<option value="all">All difficulties</option>';
            Object.keys(diffs).forEach(function (dk) {
                dHtml += '<option value="' + escHtml(dk) + '"' + (state.filters.difficulty === dk ? ' selected' : '') + '>' + escHtml(diffs[dk]) + '</option>';
            });
            els.difficultyFilter.innerHTML = dHtml;
        }
        if (els.topicFilter) {
            var tops = (ws.filters_meta && ws.filters_meta.topics) ? ws.filters_meta.topics : {};
            var tHtml = '<option value="all">All subjects &amp; topics</option>';
            Object.keys(tops).forEach(function (tk) {
                tHtml += '<option value="' + escHtml(tk) + '"' + (state.filters.topic === tk ? ' selected' : '') + '>' + escHtml(tops[tk]) + '</option>';
            });
            els.topicFilter.innerHTML = tHtml;
        }

        var filtered = questions.filter(function (q) {
            if (state.filters.outcome === 'incorrect' && q.outcome !== 'incorrect') return false;
            if (state.filters.outcome === 'unattempted' && q.outcome !== 'unattempted') return false;
            if (state.filters.outcome === 'correct' && q.outcome !== 'correct') return false;
            if (state.filters.outcome === 'flagged') {
                var isUncertain = Boolean(q.is_flagged_for_review) || (q.outcome === 'correct' && !q.is_independent_success);
                if (!isUncertain) return false;
            }
            if (state.filters.difficulty !== 'all' && q.difficulty_key !== state.filters.difficulty) return false;
            if (state.filters.topic !== 'all' && q.topic_filter_key !== state.filters.topic) return false;
            return true;
        });

        // Desktop Table
        if (els.desktopTableWrap) {
            if (filtered.length === 0) {
                els.desktopTableWrap.innerHTML = '<div style="padding:22px; color:#94A3B8; font-size:13.5px;">No questions match the selected filter. Switch to <strong>All (' + questions.length + ')</strong> to inspect every question.</div>';
            } else {
                var rowsHtml = filtered.map(function (q) {
                    var isSel = Number(state.selectedQuestionId) === Number(q.question_id);
                    var isRev = q.review_status === 'reviewed';
                    var actionLbl = isRev ? 'View question' : (CAN_EDIT ? 'Review question' : 'View question');
                    var subMeta = [];
                    subMeta.push(q.attempt_context_label || 'Independent attempt');
                    subMeta.push(q.timing_label || 'Timing unavailable');
                    if (q.primary_cause_label) subMeta.push('Cause: ' + q.primary_cause_label);

                    return '<tr class="' + (isSel ? 'is-selected' : '') + '" data-question-row="' + Number(q.question_id) + '">' +
                        '<td class="cnm-ma-q-ref">' + escHtml(q.question_ref) + '</td>' +
                        '<td class="cnm-ma-q-topic-cell">' +
                            '<div class="cnm-ma-q-topic-main">' + escHtml(q.topic_label || 'Topic not mapped') + '</div>' +
                            '<div class="cnm-ma-q-topic-sub">' + escHtml(subMeta.join(' · ')) + '</div>' +
                        '</td>' +
                        '<td><span class="' + difficultyPillClass(q.difficulty_key) + '">' + escHtml(q.difficulty_label || 'Difficulty not tagged') + '</span></td>' +
                        '<td><span class="' + outcomePillClass(q.outcome) + '">' + escHtml(q.outcome_label) + '</span></td>' +
                        '<td class="cnm-ma-points-cell">' + escHtml(q.points_display) + '</td>' +
                        '<td><span class="' + reviewStatusPillClass(q.review_status) + '">' + escHtml(q.review_status_label) + '</span></td>' +
                        '<td><button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm cnm-ma-open-question-btn" data-question-id="' + Number(q.question_id) + '">' +
                            escHtml(actionLbl) +
                        '</button></td>' +
                    '</tr>';
                }).join('');

                els.desktopTableWrap.innerHTML =
                    '<table class="cnm-ma-table">' +
                        '<thead><tr><th>#</th><th>Topic</th><th>Difficulty</th><th>Result</th><th>Points</th><th>Review status</th><th>Action</th></tr></thead>' +
                        '<tbody>' + rowsHtml + '</tbody>' +
                    '</table>';
            }
        }

        // Mobile Stacked Question Cards
        if (els.mobileListWrap) {
            if (filtered.length === 0) {
                els.mobileListWrap.innerHTML = '<div class="cnm-ma-mobile-q-card"><div class="cnm-ma-mobile-q-ctx">No questions match the current filter.</div></div>';
            } else {
                els.mobileListWrap.innerHTML = filtered.map(function (q) {
                    var isRev = q.review_status === 'reviewed';
                    var btnClass = isRev ? 'cnm-ma-btn cnm-ma-btn-outline' : 'cnm-ma-btn cnm-ma-btn-gold';
                    var actionLbl = isRev ? 'View question' : (CAN_EDIT ? 'Review question' : 'View question');
                    return '<div class="cnm-ma-mobile-q-card" data-mobile-question-id="' + Number(q.question_id) + '">' +
                        '<div class="cnm-ma-mobile-q-top">' +
                            '<span class="cnm-ma-mobile-q-ref">' + escHtml(q.question_ref) + '</span>' +
                            '<span class="' + difficultyPillClass(q.difficulty_key) + '">' + escHtml(q.difficulty_label || 'Difficulty not tagged') + '</span>' +
                        '</div>' +
                        '<div class="cnm-ma-mobile-q-topic">' + escHtml(q.topic_label || 'Topic not mapped') + '</div>' +
                        '<div class="cnm-ma-mobile-q-ctx">Authored question &middot; ' + escHtml(q.attempt_context_label || 'Independent attempt') + ' &middot; ' + escHtml(q.timing_label || 'Timing unavailable') + '</div>' +
                        '<div class="cnm-ma-mobile-q-meta">' +
                            '<div><small>Result</small><span class="' + outcomePillClass(q.outcome) + '">' + escHtml(q.outcome_label) + '</span></div>' +
                            '<div><small>Points</small><strong style="font-size:15px;">' + escHtml(q.points_display) + '</strong></div>' +
                            '<div><small>Review status</small><span class="' + reviewStatusPillClass(q.review_status) + '">' + escHtml(q.review_status_label) + '</span></div>' +
                        '</div>' +
                        '<button type="button" class="' + btnClass + ' cnm-ma-open-question-btn" data-question-id="' + Number(q.question_id) + '">' +
                            escHtml(actionLbl) +
                        '</button>' +
                    '</div>';
                }).join('');
            }
        }

        renderQuestionDetailPanel();
    }

    function renderStep1AggregateOnly(ws) {
        var att = ws.attempt;
        var savedEntries = Array.isArray(ws.self_reported_entries) ? ws.self_reported_entries : [];

        if (els.filtersWrap) els.filtersWrap.hidden = true;
        if (els.desktopTableWrap) els.desktopTableWrap.hidden = true;
        if (els.mobileListWrap) els.mobileListWrap.hidden = true;
        if (els.detailPanel) els.detailPanel.hidden = true;
        if (els.step1Heading) els.step1Heading.textContent = 'Self-reported test reflection';
        if (els.step1SubtleNote) els.step1SubtleNote.textContent = 'Aggregate-only manual test record · No authored question paper stored';

        if (!els.aggregateWrap) return;
        els.aggregateWrap.hidden = false;

        var entriesHtml = savedEntries.length === 0
            ? '<p style="color:#94A3B8; font-size:13.5px; margin:10px 0;">No self-reported mistake entries recorded yet for this manual test log.</p>'
            : savedEntries.map(function (e) {
                return '<div class="cnm-ma-cause-row">' +
                    '<div class="cnm-ma-cause-row-head">' +
                        '<strong>' + escHtml(e.question_ref) + ' &middot; ' + escHtml(e.topic_label || 'Topic not mapped') + '</strong>' +
                        '<span class="cnm-ma-pill cnm-ma-pill-amber">' + escHtml(e.primary_cause_label || e.primary_cause) + ' (Self-reported)</span>' +
                    '</div>' +
                    (!IS_PARENT_VIEW && e.note ? '<div style="font-size:13px; color:#CBD5E1; margin-top:4px;">' + escHtml(e.note) + '</div>' : '') +
                '</div>';
            }).join('');

        var formHtml = '';
        if (CAN_EDIT) {
            var causeOpts = (ws.cause_taxonomy || []).map(function (c) {
                return '<option value="' + escHtml(c.code) + '"' + (state.aggregateNewEntryDraft.primary_cause === c.code ? ' selected' : '') + '>' + escHtml(c.label) + '</option>';
            }).join('');

            formHtml =
                '<div class="cnm-ma-classify-box" style="margin-top:16px;">' +
                    '<h3 class="cnm-ma-classify-title">Log a self-reported mistake pattern</h3>' +
                    '<div class="cnm-ma-correction-grid">' +
                        '<div class="cnm-ma-field">' +
                            '<label class="cnm-ma-label" for="cnmMaAggRefInput">Question reference (e.g. Q5)</label>' +
                            '<input type="text" id="cnmMaAggRefInput" class="cnm-ma-input" maxlength="24" value="' + escHtml(state.aggregateNewEntryDraft.question_ref) + '">' +
                        '</div>' +
                        '<div class="cnm-ma-field">' +
                            '<label class="cnm-ma-label" for="cnmMaAggTopicInput">Topic (optional)</label>' +
                            '<input type="text" id="cnmMaAggTopicInput" class="cnm-ma-input" maxlength="120" placeholder="Leave blank if topic not mapped" value="' + escHtml(state.aggregateNewEntryDraft.topic_label) + '">' +
                        '</div>' +
                    '</div>' +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-label" for="cnmMaAggCauseSelect">Self-reported primary error cause</label>' +
                        '<select id="cnmMaAggCauseSelect" class="cnm-ma-select">' + causeOpts + '</select>' +
                    '</div>' +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-label" for="cnmMaAggNoteInput">Optional note (private to you)</label>' +
                        '<textarea id="cnmMaAggNoteInput" class="cnm-ma-textarea" maxlength="200" placeholder="What went wrong on this question?">' + escHtml(state.aggregateNewEntryDraft.note) + '</textarea>' +
                    '</div>' +
                    '<button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaAggSaveEntryBtn">Save self-reported entry</button>' +
                '</div>';
        }

        els.aggregateWrap.innerHTML =
            '<div class="cnm-ma-banner cnm-ma-banner-warn" style="margin-bottom:14px;">' +
                '<div class="cnm-ma-banner-head">' +
                    '<strong>Data limitation · Aggregate-only manual test record</strong>' +
                    '<span class="cnm-ma-pill cnm-ma-pill-amber">Self-reported</span>' +
                '</div>' +
                '<p>' + escHtml(att.data_limitation_notice || 'This manual test record stores aggregate marks only. Question-level authored prompts and independent timing are unavailable and are never fabricated.') +
                ' Timing: <strong>' + escHtml(att.timing_label || 'Timing unavailable') + '</strong>.</p>' +
            '</div>' +
            '<div>' + entriesHtml + '</div>' +
            formHtml;
    }

    function findSelectedQuestion() {
        if (!state.workspace || !Array.isArray(state.workspace.questions) || !state.selectedQuestionId) {
            return null;
        }
        var targetId = Number(state.selectedQuestionId);
        for (var i = 0; i < state.workspace.questions.length; i++) {
            if (Number(state.workspace.questions[i].question_id) === targetId) {
                return state.workspace.questions[i];
            }
        }
        return null;
    }

    function openQuestionDetail(questionId) {
        var ws = state.workspace;
        if (!ws || !Array.isArray(ws.questions)) return;
        var q = null;
        for (var i = 0; i < ws.questions.length; i++) {
            if (Number(ws.questions[i].question_id) === Number(questionId)) {
                q = ws.questions[i];
                break;
            }
        }
        if (!q) return;

        state.savedQuestionListScrollY = window.scrollY || window.pageYOffset || 0;
        state.selectedQuestionId = Number(q.question_id);
        state.justSavedQuestionBanner = false;
        state.questionSaveError = null;
        state.isEditingQuestion = CAN_EDIT && (q.review_status !== 'reviewed');
        state.questionDirty = false;
        state.questionDraft = {
            question_id: Number(q.question_id),
            question_ref: String(q.question_ref || ''),
            primary_cause: String(q.primary_cause || (q.outcome === 'correct' ? '' : 'Concept gap')),
            contributing_causes: Array.isArray(q.contributing_causes) ? q.contributing_causes.slice() : [],
            is_flagged_for_review: Boolean(q.is_flagged_for_review),
            note: String(q.note || ''),
            proposed_correction_type: String(q.proposed_correction_type || ''),
            proposed_correction_note: String(q.proposed_correction_note || ''),
            action_id: null,
            action_fingerprint: null
        };

        if (isMobileViewport() && els.workspaceView) {
            els.workspaceView.setAttribute('data-mobile-detail', '1');
            window.scrollTo(0, 0);
        }

        renderStep1Panel();
        if (!isMobileViewport() && els.detailPanel) {
            els.detailPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function closeQuestionDetail() {
        var restoreY = state.savedQuestionListScrollY || 0;
        state.selectedQuestionId = null;
        state.isEditingQuestion = false;
        state.justSavedQuestionBanner = false;
        state.questionDraft = null;
        state.questionDirty = false;
        state.questionSaveError = null;
        if (els.workspaceView) {
            els.workspaceView.removeAttribute('data-mobile-detail');
        }
        renderStep1Panel();
        window.scrollTo(0, restoreY);
    }

    function renderQuestionDetailPanel() {
        if (!els.detailPanel) return;
        var q = findSelectedQuestion();
        if (!q) {
            els.detailPanel.hidden = true;
            els.detailPanel.innerHTML = '';
            return;
        }

        els.detailPanel.hidden = false;
        var ws = state.workspace;
        var draft = state.questionDraft || {
            primary_cause: q.primary_cause || '',
            contributing_causes: q.contributing_causes || [],
            is_flagged_for_review: Boolean(q.is_flagged_for_review),
            note: q.note || '',
            proposed_correction_type: q.proposed_correction_type || '',
            proposed_correction_note: q.proposed_correction_note || ''
        };

        var savedBannerHtml = state.justSavedQuestionBanner
            ? '<div class="cnm-ma-detail-saved-banner" role="status"><span>&#10003;</span><span>Review saved</span></div>'
            : '';

        var promptSectionHtml = '';
        if (q.content_restricted) {
            promptSectionHtml =
                '<div class="cnm-ma-prompt-box">' +
                    '<div class="cnm-ma-pill cnm-ma-pill-amber" style="margin-bottom:8px;">Source content unavailable</div>' +
                    '<p class="cnm-ma-prompt-text" style="margin-bottom:0; color:#CBD5E1;">' +
                        escHtml(q.restriction_reason || 'Source question prompt and worked solution are unavailable because the assessment content was removed or restricted. Your authoritative score and classification remain intact.') +
                    '</p>' +
                '</div>';
        } else {
            var explHtml = q.explanation
                ? '<details class="cnm-ma-explanation-details">' +
                    '<summary><span>View explanation</span><span aria-hidden="true">&#9662;</span></summary>' +
                    '<div class="cnm-ma-explanation-body">' + escHtml(q.explanation) + '</div>' +
                  '</details>'
                : '<div style="font-size:12px; color:#94A3B8; margin-top:6px;">No authored explanation recorded for this question.</div>';

            promptSectionHtml =
                '<div class="cnm-ma-prompt-box">' +
                    '<p class="cnm-ma-prompt-text">' + escHtml(q.question_text || 'Question prompt unavailable.') + '</p>' +
                    '<div class="cnm-ma-answers-grid">' +
                        '<div class="cnm-ma-answer-col">' +
                            '<small>Your answer</small>' +
                            '<span class="cnm-ma-pill ' + (q.outcome === 'correct' ? 'cnm-ma-pill-green' : 'cnm-ma-pill-slate') + '">' +
                                escHtml(q.user_answer_label || 'Unanswered') +
                            '</span>' +
                        '</div>' +
                        '<div class="cnm-ma-answer-col">' +
                            '<small>Correct answer</small>' +
                            '<span class="cnm-ma-pill cnm-ma-pill-green">' + escHtml(q.correct_answer_label || '—') + '</span>' +
                            (q.solution_released ? '<span class="cnm-ma-released-note">(solution released)</span>' : '') +
                        '</div>' +
                    '</div>' +
                    explHtml +
                '</div>';
        }

        var classifyHtml = '';
        var headingPrompt = q.outcome === 'correct' ? 'Review reasoning or flag for follow-up' : 'What went wrong?';

        if (!CAN_EDIT || (!state.isEditingQuestion && q.review_status === 'reviewed')) {
            // Saved / Read-Only Question Classification View
            var causeBadge = q.primary_cause_label
                ? '<span class="cnm-ma-pill cnm-ma-pill-slate" style="font-size:13px; padding:6px 13px;">&#9678; ' + escHtml(q.primary_cause_label) + '</span>'
                : (q.is_flagged_for_review
                    ? '<span class="cnm-ma-pill cnm-ma-pill-amber">Flagged for uncertain reasoning / review</span>'
                    : '<span class="cnm-ma-pill cnm-ma-pill-slate">Not classified yet</span>');

            var causeLabelMap = {};
            (ws.cause_taxonomy || []).forEach(function (ct) {
                causeLabelMap[ct.code] = ct.label;
            });
            var contribBadges = (Array.isArray(q.contributing_causes) && q.contributing_causes.length > 0)
                ? '<div style="margin-top:8px; font-size:12.5px; color:#94A3B8;">Contributing causes: ' +
                    escHtml(q.contributing_causes.map(function (cc) { return causeLabelMap[cc] || cc; }).join(', ')) + '</div>'
                : '';

            var noteHtml = (!IS_PARENT_VIEW && q.note)
                ? '<div style="margin-top:10px; padding:10px 12px; border-radius:8px; background:#0C1526; border:1px solid #1E2D44; font-size:13.5px; color:#E2E8F0; overflow-wrap:anywhere;">' + escHtml(q.note) + '</div>'
                : '';

            var propMap = ws.action_taxonomy || {};
            var propLabel = (q.proposed_correction_type && propMap[q.proposed_correction_type])
                ? propMap[q.proposed_correction_type].label
                : '';
            var propHtml = (propLabel || q.proposed_correction_note)
                ? '<div style="margin-top:10px; font-size:12.5px; color:#94A3B8;">Proposed correction: <strong style="color:#E2E8F0;">' +
                    escHtml(q.proposed_correction_note || propLabel) + '</strong></div>'
                : '';

            classifyHtml =
                '<div class="cnm-ma-classify-box">' +
                    '<h3 class="cnm-ma-classify-title">' + escHtml(headingPrompt) + '</h3>' +
                    '<div style="display:flex; flex-direction:column; align-items:flex-start; gap:8px;">' +
                        causeBadge +
                        (q.review_status === 'reviewed'
                            ? '<span class="cnm-ma-pill cnm-ma-pill-green">&#10003; Student-confirmed &middot; Saved</span>'
                            : '') +
                    '</div>' +
                    contribBadges +
                    noteHtml +
                    propHtml +
                    (CAN_EDIT
                        ? '<div style="margin-top:14px;">' +
                            '<button type="button" class="cnm-ma-btn cnm-ma-btn-ghost cnm-ma-btn-sm" id="cnmMaEditQuestionReviewBtn">&#9998; Edit review</button>' +
                          '</div>' +
                          '<div class="cnm-ma-info-notice">' +
                              '<span aria-hidden="true">&#9432;</span>' +
                              '<span>Editing this review will create an unsaved change until saved.</span>' +
                          '</div>'
                        : '') +
                    '<div class="cnm-ma-detail-actions is-stacked">' +
                        '<button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaBackToQuestionsBtn">Back to questions</button>' +
                        (!IS_PARENT_VIEW && q.doubt_url
                            ? '<a class="cnm-ma-btn cnm-ma-btn-outline" href="' + escHtml(q.doubt_url) + '">Ask about this question</a>'
                            : '') +
                    '</div>' +
                '</div>';
        } else {
            // Editable Classification Form
            var suggestionHtml = '';
            if (q.suggestion && !q.is_classification_confirmed) {
                suggestionHtml =
                    '<div class="cnm-ma-suggestion-callout">' +
                        '<div><strong>Suggestion: ' + escHtml(q.suggestion.cause_label) + '</strong><div style="color:#94A3B8; margin-top:2px;">' + escHtml(q.suggestion.reason) + '</div></div>' +
                        '<button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" id="cnmMaAcceptSuggestionBtn" data-suggested-cause="' + escHtml(q.suggestion.cause) + '">Use suggestion</button>' +
                    '</div>';
            }

            var causeSelectOpts = (q.outcome === 'correct' ? '<option value="">No error cause (optional for correct answer)</option>' : '') +
                (ws.cause_taxonomy || []).map(function (c) {
                    return '<option value="' + escHtml(c.code) + '"' + (draft.primary_cause === c.code ? ' selected' : '') + '>' + escHtml(c.label) + '</option>';
                }).join('');

            var contribHtml = (ws.cause_taxonomy || []).filter(function (c) {
                return c.code !== draft.primary_cause && c.code !== 'Unsure' && c.code !== 'Other';
            }).map(function (c) {
                var checked = Array.isArray(draft.contributing_causes) && draft.contributing_causes.indexOf(c.code) !== -1;
                return '<label class="cnm-ma-contrib-chip">' +
                    '<input type="checkbox" class="cnm-ma-contrib-cb" value="' + escHtml(c.code) + '"' + (checked ? ' checked' : '') + '>' +
                    '<span>' + escHtml(c.label) + '</span>' +
                '</label>';
            }).join('');

            var actionTax = ws.action_taxonomy || {};
            var propOpts = '<option value="">Auto-suggest in Step 3 based on cause</option>';
            Object.keys(actionTax).forEach(function (ak) {
                propOpts += '<option value="' + escHtml(ak) + '"' + (draft.proposed_correction_type === ak ? ' selected' : '') + '>' + escHtml(actionTax[ak].label) + '</option>';
            });

            var noteLen = String(draft.note || '').length;

            classifyHtml =
                '<div class="cnm-ma-classify-box">' +
                    '<h3 class="cnm-ma-classify-title">' + escHtml(headingPrompt) + '</h3>' +
                    suggestionHtml +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-label" for="cnmMaPrimaryCauseSelect">Primary cause (self-reported)</label>' +
                        '<select id="cnmMaPrimaryCauseSelect" class="cnm-ma-select">' + causeSelectOpts + '</select>' +
                    '</div>' +
                    '<details style="margin-bottom:14px;">' +
                        '<summary style="cursor:pointer; font-size:12.5px; color:#93C5FD; font-weight:600; min-height:36px; display:inline-flex; align-items:center;">Optional contributing causes' +
                            (draft.contributing_causes && draft.contributing_causes.length ? ' (' + draft.contributing_causes.length + ' selected — not double-counted in totals)' : '') +
                        '</summary>' +
                        '<div class="cnm-ma-contrib-chips" style="margin-top:8px;">' + contribHtml + '</div>' +
                    '</details>' +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-contrib-chip" style="width:100%; box-sizing:border-box;">' +
                            '<input type="checkbox" id="cnmMaFlagReviewCb"' + (draft.is_flagged_for_review ? ' checked' : '') + '>' +
                            '<span>Flag question for uncertain reasoning or follow-up review (keeps original ' + escHtml(q.outcome_label) + ' result unchanged)</span>' +
                        '</label>' +
                    '</div>' +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-label" for="cnmMaQuestionNoteInput">Optional note</label>' +
                        '<textarea id="cnmMaQuestionNoteInput" class="cnm-ma-textarea" maxlength="200" placeholder="What specific condition, step, or concept went wrong?">' + escHtml(draft.note || '') + '</textarea>' +
                        '<div class="cnm-ma-char-counter" id="cnmMaNoteCharCounter">' + noteLen + '/200</div>' +
                    '</div>' +
                    '<div class="cnm-ma-field">' +
                        '<label class="cnm-ma-label" for="cnmMaProposedActionSelect">Proposed correction</label>' +
                        '<select id="cnmMaProposedActionSelect" class="cnm-ma-select">' + propOpts + '</select>' +
                    '</div>' +
                    (state.questionDirty
                        ? '<div class="cnm-ma-unsaved-box" id="cnmMaQuestionUnsavedBox" role="status">' +
                            '<span aria-hidden="true">&#9888;</span>' +
                            '<div><strong>Unsaved change</strong><div style="margin-top:2px;">Your changes are not saved yet.</div></div>' +
                          '</div>'
                        : '') +
                    (state.questionSaveError
                        ? '<div class="cnm-ma-error-box" id="cnmMaQuestionErrorBox" role="alert">' +
                            '<strong>Save failed:</strong> ' + escHtml(state.questionSaveError) +
                          '</div>'
                        : '') +
                    '<div class="cnm-ma-detail-actions">' +
                        '<button type="button" class="cnm-ma-btn cnm-ma-btn-outline" id="cnmMaCancelQuestionEditBtn">Cancel changes</button>' +
                        '<button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaSaveQuestionReviewBtn"' + (state.inFlight ? ' disabled' : '') + '>' +
                            (state.questionSaveError ? 'Retry save' : 'Save review') +
                        '</button>' +
                    '</div>' +
                '</div>';
        }

        els.detailPanel.innerHTML =
            savedBannerHtml +
            '<div class="cnm-ma-detail-top">' +
                '<div>' +
                    '<h2 class="cnm-ma-detail-title">' + escHtml(q.question_ref) + ' &nbsp;' + escHtml(q.topic_label || 'Topic not mapped') + '</h2>' +
                    '<div class="cnm-ma-detail-sub">' +
                        '<span>Authored question</span>' +
                        '<span>&middot; ' + escHtml(q.attempt_context_label || 'Independent attempt') + '</span>' +
                        '<span>&middot; ' + escHtml(q.timing_label || 'Timing unavailable') + '</span>' +
                    '</div>' +
                '</div>' +
                '<div style="display:flex; align-items:center; gap:8px;">' +
                    '<span class="' + difficultyPillClass(q.difficulty_key) + '">' + escHtml(q.difficulty_label || 'Difficulty not tagged') + '</span>' +
                    (!isMobileViewport() ? '<button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" id="cnmMaDesktopCloseDetailBtn">Close</button>' : '') +
                '</div>' +
            '</div>' +
            '<div class="cnm-ma-detail-meta-strip">' +
                '<div><span class="cnm-ma-detail-meta-lbl">Original result</span><span class="' + outcomePillClass(q.outcome) + '">' + escHtml(q.outcome_label) + '</span></div>' +
                '<div><span class="cnm-ma-detail-meta-lbl">Points</span><strong style="font-size:16px;">' + escHtml(q.points_display) + '</strong></div>' +
                '<div><span class="cnm-ma-detail-meta-lbl">Review status</span><span class="' + reviewStatusPillClass(q.review_status) + '">' + escHtml(q.review_status_label) + '</span></div>' +
            '</div>' +
            promptSectionHtml +
            classifyHtml;
    }

    // STEP 2: Understand the errors (Find patterns — explicit denominators, no double-counting, no opaque Autopsy score)
    function renderStep2Panel() {
        if (!els.step2Content || !state.workspace) return;
        var ws = state.workspace;
        var ins = ws.insights || {};
        var marksLoss = ins.marks_loss_breakdown || {};
        var causes = Array.isArray(ins.cause_breakdown) ? ins.cause_breakdown : [];
        var topics = Array.isArray(ins.topics_needing_followup) ? ins.topics_needing_followup : [];
        var exceptions = Array.isArray(ins.exceptions) ? ins.exceptions : [];

        var denomCardsHtml =
            '<div class="cnm-ma-patterns-grid">' +
                '<div class="cnm-ma-denom-card">' +
                    '<h3>Classified errors</h3>' +
                    '<div class="cnm-ma-denom-big">' + Number(ins.classified_errors_count || 0) + ' of ' + Number(ins.total_error_questions_count || 0) + '</div>' +
                    '<p class="cnm-ma-denom-desc">' + escHtml(ins.classified_summary_label || '0 of 0 classified errors') + '</p>' +
                '</div>' +
                '<div class="cnm-ma-denom-card">' +
                    '<h3>Unclassified / Unsure (shown separately)</h3>' +
                    '<div class="cnm-ma-denom-big">' + Number(ins.unclassified_questions_count || 0) + ' of ' + Number(ins.total_error_questions_count || 0) + '</div>' +
                    '<p class="cnm-ma-denom-desc">' + escHtml(ins.unclassified_summary_label || '0 unclassified') + '</p>' +
                '</div>' +
                '<div class="cnm-ma-denom-card">' +
                    '<h3>Review coverage</h3>' +
                    '<div class="cnm-ma-denom-big">' + escHtml(ins.reviewed_ratio_label || '0 questions reviewed') + '</div>' +
                    '<p class="cnm-ma-denom-desc">Self-reported classifications reflect your review and do not alter authoritative test marking.</p>' +
                '</div>' +
                '<div class="cnm-ma-denom-card">' +
                    '<h3>Marks lost from actual marking scheme</h3>' +
                    '<div class="cnm-ma-denom-big">' +
                        (marksLoss.available
                            ? (escHtml(marksLoss.missed_positive_marks) + ' missed + ' + escHtml(marksLoss.negative_penalty_marks) + ' penalty')
                            : 'Scheme unavailable') +
                    '</div>' +
                    '<p class="cnm-ma-denom-desc">' + escHtml(marksLoss.label || 'Marks breakdown unavailable.') + '</p>' +
                '</div>' +
            '</div>';

        var causesHtml = causes.length === 0
            ? '<p style="color:#94A3B8; font-size:13.5px; margin:0;">No specific error causes confirmed yet. Classify incorrect or unanswered questions in Step 1 to see recurring patterns.</p>'
            : causes.map(function (c) {
                var denom = Math.max(1, Number(c.denominator || 1));
                var widthPct = Math.min(100, Math.round((Number(c.count || 0) / denom) * 100));
                return '<div class="cnm-ma-cause-row">' +
                    '<div class="cnm-ma-cause-row-head">' +
                        '<strong>' + escHtml(c.cause_label) + '</strong>' +
                        '<span class="cnm-ma-pill cnm-ma-pill-amber">' + escHtml(c.ratio_label) + '</span>' +
                    '</div>' +
                    '<div class="cnm-ma-bar-track"><div class="cnm-ma-bar-fill" style="width:' + widthPct + '%;"></div></div>' +
                    (Array.isArray(c.question_refs) && c.question_refs.length
                        ? '<div style="margin-top:6px; font-size:12px; color:#94A3B8;">Questions: ' + escHtml(c.question_refs.join(', ')) + ' (primary cause only — contributing causes are never double-counted)</div>'
                        : '') +
                '</div>';
            }).join('');

        var topicsHtml = topics.length === 0
            ? '<p style="color:#94A3B8; font-size:13.5px; margin:0;">No topics flagged for follow-up in this test.</p>'
            : topics.map(function (tp) {
                var ratingPill = tp.rank_snapshot_rating
                    ? '<span class="cnm-ma-pill ' + (tp.rank_snapshot_rating === 'C' ? 'cnm-ma-pill-red' : (tp.rank_snapshot_rating === 'N/A' ? 'cnm-ma-pill-slate' : 'cnm-ma-pill-blue')) + '">' +
                        'Rank Snapshot: ' + escHtml(tp.rank_snapshot_rating_label) + '</span>'
                    : '<span class="cnm-ma-pill cnm-ma-pill-slate">' + escHtml(tp.rank_snapshot_rating_label || 'Unrated') + '</span>';

                return '<div class="cnm-ma-topic-row">' +
                    '<div style="flex:1 1 280px; min-width:0;">' +
                        '<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:4px;">' +
                            '<strong style="font-size:15px; color:#FFFFFF;">' + escHtml(tp.topic_label) + '</strong>' +
                            '<span class="cnm-ma-pill cnm-ma-pill-amber">' + escHtml(tp.ratio_label) + '</span>' +
                            ratingPill +
                        '</div>' +
                        '<div style="font-size:12.5px; color:#94A3B8; line-height:1.45;">' + escHtml(tp.priority_reason) + '</div>' +
                    '</div>' +
                    (!IS_PARENT_VIEW && tp.reconsider_rank_snapshot_url
                        ? '<div><a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(tp.reconsider_rank_snapshot_url) + '">Reconsider rating in Rank Snapshot &rarr;</a></div>'
                        : '') +
                '</div>';
            }).join('');

        var exceptionsHtml = exceptions.length === 0
            ? ''
            : '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head"><h2 class="cnm-ma-card-title">Notable exceptions supported by evidence</h2></div>' +
                exceptions.map(function (ex) {
                    return '<div class="cnm-ma-cause-row">' +
                        '<div class="cnm-ma-cause-row-head"><strong>' + escHtml(ex.title) + '</strong></div>' +
                        '<div style="font-size:13px; color:#CBD5E1;">' + escHtml(ex.detail) + '</div>' +
                        (!IS_PARENT_VIEW && ex.action_url
                            ? '<div style="margin-top:8px;"><a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(ex.action_url) + '">' + escHtml(ex.action_label || 'Review') + ' &rarr;</a></div>'
                            : '') +
                    '</div>';
                }).join('') +
              '</div>';

        var notesCardHtml = IS_PARENT_VIEW
            ? ''
            : '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head">' +
                    '<h2 class="cnm-ma-card-title">Overall test takeaway (optional, private)</h2>' +
                    '<span class="cnm-ma-subtle-note">Hidden from parent view</span>' +
                '</div>' +
                '<textarea id="cnmMaOverallReflectionInput" class="cnm-ma-textarea" maxlength="1200" placeholder="What one adjustment will you carry into your next practice block or test?"' + (!CAN_EDIT ? ' readonly' : '') + '>' +
                    escHtml(state.reflectionNotesDraft || '') +
                '</textarea>' +
              '</div>';

        els.step2Content.innerHTML =
            denomCardsHtml +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head"><h2 class="cnm-ma-card-title">Most frequent classified error patterns</h2></div>' +
                causesHtml +
            '</div>' +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head">' +
                    '<h2 class="cnm-ma-card-title">Topics needing follow-up</h2>' +
                    '<span class="cnm-ma-subtle-note">Studied concept gaps (C) rank ahead of untouched topics (N/A) · Ratings remain student-owned</span>' +
                '</div>' +
                topicsHtml +
            '</div>' +
            exceptionsHtml +
            notesCardHtml;
    }

    // STEP 3: Choose corrections & Canonical Planner connection
    function renderStep3Panel() {
        if (!els.step3Content || !state.workspace) return;
        var ws = state.workspace;
        var planCtx = ws.planner_context || {};
        var upcoming = planCtx.upcoming_days || {};
        var dayKeys = Object.keys(upcoming).slice(0, 5);
        var actionTax = ws.action_taxonomy || {};

        var planStripHtml = dayKeys.map(function (dk) {
            var d = upcoming[dk];
            return '<div class="cnm-ma-plan-day-chip">' +
                '<strong>' + escHtml(d.label || dk) + '</strong>' +
                '<span>' + Number(d.tasks_count || 0) + ' ' + (Number(d.tasks_count || 0) === 1 ? 'task' : 'tasks') + ' &middot; ' + Number(d.planned_minutes || 0) + ' min</span>' +
            '</div>';
        }).join('');

        var hasPendingServerOp = Boolean(ws.autopsy && ws.autopsy.pending_operation && ws.autopsy.pending_operation.action_id);
        var selectedNewCount = 0;
        var cardsHtml = state.correctionsDraft.map(function (c, idx) {
            if (c.already_added && c.linked_task && !c.partially_committed) {
                var lt = c.linked_task;
                return '<div class="cnm-ma-correction-card is-already-added" data-correction-uid="' + escHtml(c.correction_uid) + '">' +
                    '<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">' +
                        '<div>' +
                            '<div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:6px;">' +
                                '<span class="cnm-ma-pill cnm-ma-pill-green">&#10003; Already added</span>' +
                                '<span class="cnm-ma-pill ' + (lt.is_completed ? 'cnm-ma-pill-green' : 'cnm-ma-pill-slate') + '">Task state: ' + escHtml(lt.status || 'Not Started') + '</span>' +
                                (c.already_in_revision ? '<span class="cnm-ma-pill cnm-ma-pill-blue">In Revision Queue</span>' : '') +
                            '</div>' +
                            '<strong style="font-size:15.5px; color:#FFFFFF;">' + escHtml(lt.title || c.title) + '</strong>' +
                            '<div style="font-size:12.5px; color:#94A3B8; margin-top:4px;">Source: ' + escHtml(c.source_context) + ' &middot; ' +
                                (lt.is_unscheduled ? 'Unscheduled' : ('Scheduled ' + escHtml(lt.scheduled_date))) + ' &middot; ' + escHtml(lt.duration_label) +
                            '</div>' +
                        '</div>' +
                        (lt.destination_url
                            ? '<a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(lt.destination_url) + '">' + escHtml(lt.destination_label || 'View in planner') + ' &rarr;</a>'
                            : '') +
                    '</div>' +
                '</div>';
            }

            if (c.schedule_choice !== 'skip') {
                selectedNewCount++;
            }

            var typeOpts = Object.keys(actionTax).map(function (ak) {
                return '<option value="' + escHtml(ak) + '"' + (c.action_type === ak ? ' selected' : '') + '>' + escHtml(actionTax[ak].label) + '</option>';
            }).join('');

            var resourceHtml = c.is_resource_mapped && c.destination_url
                ? '<a href="' + escHtml(c.destination_url) + '" style="color:#93C5FD; text-decoration:underline;">' + escHtml(c.resource_label) + ' &nearr;</a>'
                : '<span style="color:#CBD5E1;">' + escHtml(c.resource_label || 'Student-defined action') + '</span>';

            var partialStripHtml = '';
            if (c.partially_committed && c.linked_task) {
                var plt = c.linked_task;
                partialStripHtml = '<div style="margin-top:8px; padding:8px 10px; border-radius:8px; background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.35); font-size:12.5px; color:#FDE68A;">' +
                    '<strong>Saved in plan right now:</strong> &ldquo;' + escHtml(plt.title || c.title) + '&rdquo; &middot; ' +
                    (plt.is_unscheduled ? 'Unscheduled' : ('Scheduled ' + escHtml(plt.scheduled_date))) + ' &middot; ' + escHtml(plt.duration_label || 'Saved') +
                    ' <span style="color:#CBD5E1;">(edit below only if you want to reconcile changes)</span>' +
                '</div>';
            }

            return '<div class="cnm-ma-correction-card' + (c.schedule_choice === 'skip' ? ' is-skipped' : '') + (c.partially_committed ? ' is-partially-committed' : '') + '" data-correction-idx="' + idx + '" data-correction-uid="' + escHtml(c.correction_uid) + '">' +
                '<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">' +
                    '<div>' +
                        '<span class="cnm-ma-kicker">' + escHtml(c.source_context || 'Test follow-up') + '</span>' +
                        '<div style="font-size:12.5px; color:#94A3B8; margin-top:2px;">Why suggested: ' + escHtml(c.why_suggested) + '</div>' +
                    '</div>' +
                    '<div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">' +
                        (c.partially_committed && c.linked_task
                            ? '<span class="cnm-ma-pill cnm-ma-pill-amber">Partial save: currently in plan (' + escHtml(c.linked_task.duration_label || 'saved') + ')</span>'
                            : '') +
                        '<span class="cnm-ma-pill ' + (c.schedule_choice === 'skip' ? 'cnm-ma-pill-slate' : 'cnm-ma-pill-amber') + '">' +
                            (c.schedule_choice === 'skip' ? 'Skipped' : (c.schedule_choice === 'unscheduled' ? 'Unscheduled' : ('Scheduled: ' + escHtml(c.scheduled_date || ws.today_date)))) +
                        '</span>' +
                    '</div>' +
                '</div>' +
                partialStripHtml +
                '<div class="cnm-ma-correction-grid">' +
                    '<div>' +
                        '<label class="cnm-ma-label">What to do (editable)</label>' +
                        '<input type="text" class="cnm-ma-input cnm-ma-cor-title" data-idx="' + idx + '" maxlength="180" value="' + escHtml(c.title || '') + '"' + (!CAN_EDIT ? ' readonly' : '') + '>' +
                    '</div>' +
                    '<div>' +
                        '<label class="cnm-ma-label">Correction type</label>' +
                        '<select class="cnm-ma-select cnm-ma-cor-type" data-idx="' + idx + '"' + ((!CAN_EDIT || c.partially_committed) ? ' disabled' : '') + '>' + typeOpts + '</select>' +
                    '</div>' +
                '</div>' +
                '<div style="margin-top:10px; font-size:12.5px; color:#94A3B8;">Available destination / resource: ' + resourceHtml + '</div>' +
                '<div class="cnm-ma-sched-row">' +
                    '<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">' +
                        '<label class="cnm-ma-label" style="margin:0;">Scheduling:</label>' +
                        '<select class="cnm-ma-select cnm-ma-select-compact cnm-ma-cor-sched" data-idx="' + idx + '"' + (!CAN_EDIT ? ' disabled' : '') + '>' +
                            '<option value="dated"' + (c.schedule_choice === 'dated' ? ' selected' : '') + '>Choose a date</option>' +
                            '<option value="unscheduled"' + (c.schedule_choice === 'unscheduled' ? ' selected' : '') + '>Leave unscheduled</option>' +
                            '<option value="skip"' + (c.schedule_choice === 'skip' ? ' selected' : '') + '>Skip suggestion</option>' +
                        '</select>' +
                        (c.schedule_choice === 'dated'
                            ? '<input type="date" class="cnm-ma-input cnm-ma-cor-date" data-idx="' + idx + '" style="width:auto;" value="' + escHtml(c.scheduled_date || ws.today_date) + '"' + (!CAN_EDIT ? ' readonly' : '') + '>'
                            : '') +
                    '</div>' +
                    (c.schedule_choice !== 'skip'
                        ? '<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-left:auto;">' +
                            '<label class="cnm-ma-label" style="margin:0;">Estimated effort (editable):</label>' +
                            (!c.is_untimed
                                ? '<input type="number" min="5" max="480" step="5" class="cnm-ma-input cnm-ma-cor-mins" data-idx="' + idx + '" style="width:88px;" value="' + Number(c.estimated_minutes || 25) + '"' + (!CAN_EDIT ? ' readonly' : '') + '> <span style="font-size:12.5px; color:#94A3B8;">min</span>'
                                : '') +
                            '<label class="cnm-ma-contrib-chip" style="min-height:38px; padding:4px 10px;">' +
                                '<input type="checkbox" class="cnm-ma-cor-untimed" data-idx="' + idx + '"' + (c.is_untimed ? ' checked' : '') + (!CAN_EDIT ? ' disabled' : '') + '>' +
                                '<span>Untimed</span>' +
                            '</label>' +
                          '</div>'
                        : '') +
                '</div>' +
                (c.reassessment_eligible && c.schedule_choice !== 'skip'
                    ? '<div style="margin-top:10px;">' +
                        (c.already_in_revision
                            ? '<span class="cnm-ma-pill cnm-ma-pill-blue">&#10003; Already linked to Revision Queue &amp; Reassessment (' + escHtml(c.reassessment_status) + ')</span>'
                            : '<label class="cnm-ma-contrib-chip" style="width:100%; box-sizing:border-box;">' +
                                '<input type="checkbox" class="cnm-ma-cor-revision" data-idx="' + idx + '"' + (c.enqueue_revision ? ' checked' : '') + (!CAN_EDIT ? ' disabled' : '') + '>' +
                                '<span>Also add ' + escHtml(c.question_ref) + ' to Revision Queue &amp; schedule a later independent reassessment (kept separate from task completion)</span>' +
                              '</label>') +
                      '</div>'
                    : '') +
            '</div>';
        }).join('');

        if (els.step3ApplyBtn) {
            if (hasPendingServerOp) {
                els.step3ApplyBtn.textContent = selectedNewCount > 0
                    ? ('Resume or reconcile ' + selectedNewCount + ' ' + (selectedNewCount === 1 ? 'action' : 'actions') + ' & complete')
                    : 'Finish pending analysis save';
            } else {
                els.step3ApplyBtn.textContent = selectedNewCount > 0
                    ? ('Add ' + selectedNewCount + ' ' + (selectedNewCount === 1 ? 'action' : 'actions') + ' to plan & complete')
                    : 'Complete analysis without adding tasks';
            }
        }

        els.step3Content.innerHTML =
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head">' +
                    '<h2 class="cnm-ma-card-title">Current canonical study plan workload</h2>' +
                    '<span class="cnm-ma-subtle-note">Revision #' + Number(planCtx.planner_revision || 0) + ' &middot; ' + Number(planCtx.unscheduled_count || 0) + ' unscheduled &middot; Existing tasks are preserved</span>' +
                '</div>' +
                '<div class="cnm-ma-plan-preview-strip">' + planStripHtml + '</div>' +
            '</div>' +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head">' +
                    '<h2 class="cnm-ma-card-title">Choose correction actions</h2>' +
                    (CAN_EDIT ? '<button type="button" class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" id="cnmMaAddCustomCorrectionBtn">+ Add custom correction</button>' : '') +
                '</div>' +
                (cardsHtml || '<p style="color:#94A3B8; font-size:13.5px;">No automatic correction proposals generated. You can add a custom correction or complete this analysis without adding tasks.</p>') +
            '</div>';
    }

    // VIEW C: Saved Analysis Detail (Original Reflection Separated from 5-State Follow-Through)
    function renderSavedDetailView() {
        if (!els.savedDetailContent || !state.workspace) return;
        var ws = state.workspace;
        var att = ws.attempt || {};
        var aut = ws.autopsy || {};
        var ft = ws.follow_through || {};
        var ins = ws.insights || {};
        var causes = Array.isArray(ins.cause_breakdown) ? ins.cause_breakdown : [];
        var linkedCorrections = (ws.corrections || []).filter(function (c) { return Boolean(c.already_added && c.linked_task); });

        var followGridHtml =
            '<div class="cnm-ma-follow-grid" id="cnmMaFollowThroughStates">' +
                '<div class="cnm-ma-follow-step-card ' + (ft.analysis_reviewed ? 'is-done' : 'is-pending') + '" data-follow-state="analysis_reviewed">' +
                    '<div class="cnm-ma-follow-kicker">1. Analysis</div>' +
                    '<div class="cnm-ma-follow-title">' + escHtml(ft.analysis_state_label || 'Analysis reviewed') + '</div>' +
                    '<div class="cnm-ma-follow-desc">Reflection saved. Reviewing errors does not mark topics mastered.</div>' +
                '</div>' +
                '<div class="cnm-ma-follow-step-card ' + (ft.correction_planned_count > 0 ? 'is-done' : '') + '" data-follow-state="correction_planned">' +
                    '<div class="cnm-ma-follow-kicker">2. Plan linkage</div>' +
                    '<div class="cnm-ma-follow-title">' + (ft.correction_planned_count > 0 ? 'Correction planned' : 'No tasks planned') + '</div>' +
                    '<div class="cnm-ma-follow-desc">' + escHtml(ft.correction_planned_label || '') + '</div>' +
                '</div>' +
                '<div class="cnm-ma-follow-step-card ' + (ft.correction_completed_count > 0 ? 'is-done' : '') + '" data-follow-state="correction_completed">' +
                    '<div class="cnm-ma-follow-kicker">3. Task execution</div>' +
                    '<div class="cnm-ma-follow-title">' + (ft.correction_completed_count > 0 ? 'Correction task completed' : 'Tasks not completed yet') + '</div>' +
                    '<div class="cnm-ma-follow-desc">' + escHtml(ft.correction_completed_label || '') + '</div>' +
                '</div>' +
                '<div class="cnm-ma-follow-step-card ' + (ft.reassessment_pending_count > 0 ? 'is-pending' : '') + '" data-follow-state="reassessment_pending">' +
                    '<div class="cnm-ma-follow-kicker">4. Reassessment queue</div>' +
                    '<div class="cnm-ma-follow-title">' + (!ft.reassessment_available ? 'Reassessment unavailable' : (ft.reassessment_pending_count > 0 ? 'Reassessment pending' : 'None pending')) + '</div>' +
                    '<div class="cnm-ma-follow-desc">' + escHtml(ft.reassessment_pending_label || '') + '</div>' +
                '</div>' +
                '<div class="cnm-ma-follow-step-card ' + (ft.reassessment_independent_passed_count > 0 ? 'is-done' : '') + '" data-follow-state="reassessment_recorded">' +
                    '<div class="cnm-ma-follow-kicker">5. Later verification</div>' +
                    '<div class="cnm-ma-follow-title">' + (!ft.reassessment_available ? 'Unavailable' : (ft.reassessment_recorded_count > 0 ? 'Reassessment recorded' : 'Not recorded yet')) + '</div>' +
                    '<div class="cnm-ma-follow-desc">' + escHtml(ft.reassessment_recorded_label || '') + '</div>' +
                '</div>' +
            '</div>';

        var savedQuestions = Array.isArray(ws.questions)
            ? ws.questions.filter(function (q) { return q.review_status === 'reviewed' || q.is_flagged_for_review; })
            : [];

        var classificationsListHtml = att.is_aggregate_only
            ? ((ws.self_reported_entries || []).map(function (e) {
                return '<div class="cnm-ma-cause-row">' +
                    '<div class="cnm-ma-cause-row-head"><strong>' + escHtml(e.question_ref) + ' &middot; ' + escHtml(e.topic_label) + '</strong><span class="cnm-ma-pill cnm-ma-pill-amber">' + escHtml(e.primary_cause_label) + '</span></div>' +
                    (!IS_PARENT_VIEW && e.note ? '<div style="font-size:13px; color:#CBD5E1; margin-top:4px;">' + escHtml(e.note) + '</div>' : '') +
                '</div>';
            }).join('') || '<p style="color:#94A3B8; font-size:13.5px;">No self-reported entries saved on this aggregate test log.</p>')
            : (savedQuestions.map(function (q) {
                return '<div class="cnm-ma-cause-row">' +
                    '<div class="cnm-ma-cause-row-head">' +
                        '<div><strong>' + escHtml(q.question_ref) + ' &middot; ' + escHtml(q.topic_label) + '</strong> <span class="' + outcomePillClass(q.outcome) + '" style="margin-left:6px;">' + escHtml(q.outcome_label) + '</span></div>' +
                        '<span class="cnm-ma-pill cnm-ma-pill-slate">' + escHtml(q.primary_cause_label || 'Flagged for review') + '</span>' +
                    '</div>' +
                    (!IS_PARENT_VIEW && q.note ? '<div style="font-size:13px; color:#CBD5E1; margin-top:4px;">' + escHtml(q.note) + '</div>' : '') +
                '</div>';
            }).join('') || '<p style="color:#94A3B8; font-size:13.5px;">No individual questions were classified in this review.</p>');

        var linkedTasksHtml = linkedCorrections.length === 0
            ? '<p style="color:#94A3B8; font-size:13.5px; margin:0;">This analysis was completed with 0 correction tasks added to the study plan.</p>'
            : linkedCorrections.map(function (c) {
                var lt = c.linked_task;
                return '<div class="cnm-ma-topic-row">' +
                    '<div>' +
                        '<div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-bottom:4px;">' +
                            '<strong>' + escHtml(lt.title) + '</strong>' +
                            '<span class="cnm-ma-pill ' + (lt.is_completed ? 'cnm-ma-pill-green' : 'cnm-ma-pill-slate') + '">' + escHtml(lt.status) + '</span>' +
                        '</div>' +
                        '<div style="font-size:12.5px; color:#94A3B8;">' +
                            (lt.is_unscheduled ? 'Unscheduled in Weekly Planner' : ('Scheduled for ' + escHtml(lt.scheduled_date))) +
                            ' &middot; ' + escHtml(lt.duration_label) +
                        '</div>' +
                    '</div>' +
                    (lt.destination_url ? '<a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(lt.destination_url) + '">' + escHtml(lt.destination_label) + ' &rarr;</a>' : '') +
                '</div>';
            }).join('');

        els.savedDetailContent.innerHTML =
            '<div class="cnm-ma-test-header-card">' +
                '<div class="cnm-ma-test-title-row">' +
                    '<div class="cnm-ma-test-title-wrap">' +
                        '<div class="cnm-ma-test-badges">' +
                            '<span class="' + (att.is_self_reported ? 'cnm-ma-pill cnm-ma-pill-amber' : 'cnm-ma-pill cnm-ma-pill-blue') + '">' + escHtml(att.source_badge) + '</span>' +
                            '<span class="cnm-ma-pill cnm-ma-pill-green">Reviewed</span>' +
                        '</div>' +
                        '<h1 class="cnm-ma-test-title">' + escHtml(att.test_title) + '</h1>' +
                        '<div class="cnm-ma-test-meta-sub">Attempt date: ' + escHtml(att.attempt_date_label) + ' &middot; Score: ' + escHtml(att.score_display) + ' (' + Number(att.score_percentage || 0).toFixed(1) + '%)</div>' +
                    '</div>' +
                    '<div style="display:flex; gap:10px; flex-wrap:wrap;">' +
                        (CAN_EDIT ? '<button type="button" class="cnm-ma-btn cnm-ma-btn-outline" id="cnmMaSavedEditAnalysisBtn">&#9998; Edit analysis</button>' : '') +
                        (CAN_EDIT ? '<button type="button" class="cnm-ma-btn cnm-ma-btn-gold" id="cnmMaSavedAddCorrectionsBtn">+ Add or adjust corrections</button>' : '') +
                    '</div>' +
                '</div>' +
            '</div>' +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head">' +
                    '<h2 class="cnm-ma-card-title">Current follow-through (separate from original analysis)</h2>' +
                    '<div style="display:flex; gap:8px; flex-wrap:wrap;">' +
                        '<a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(ws.daily_missions_url || boot.daily_missions_url) + '">Daily Missions &rarr;</a>' +
                        '<a class="cnm-ma-btn cnm-ma-btn-outline cnm-ma-btn-sm" href="' + escHtml(ws.weekly_planner_url || boot.weekly_planner_url) + '">Weekly Planner &rarr;</a>' +
                    '</div>' +
                '</div>' +
                followGridHtml +
            '</div>' +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head"><h2 class="cnm-ma-card-title">Selected correction actions in canonical plan</h2></div>' +
                linkedTasksHtml +
            '</div>' +
            '<div class="cnm-ma-card">' +
                '<div class="cnm-ma-card-head"><h2 class="cnm-ma-card-title">Saved classifications &amp; patterns (' + escHtml(ins.classified_summary_label || '0 classified') + ')</h2></div>' +
                (causes.length ? '<div style="margin-bottom:14px;">' + causes.map(function (c) {
                    return '<span class="cnm-ma-pill cnm-ma-pill-amber" style="margin:0 8px 8px 0;">' + escHtml(c.cause_label) + ': ' + escHtml(c.ratio_label) + '</span>';
                }).join('') + '</div>' : '') +
                classificationsListHtml +
                (!IS_PARENT_VIEW && aut.notes
                    ? '<div style="margin-top:14px; padding-top:14px; border-top:1px solid #22324A;">' +
                        '<span class="cnm-ma-kicker">Saved reflection</span>' +
                        '<p style="margin:6px 0 0; font-size:13.5px; color:#E2E8F0; line-height:1.5; overflow-wrap:anywhere;">' + escHtml(aut.notes) + '</p>' +
                      '</div>'
                    : '') +
            '</div>';
    }

    function saveLocalDraftSnapshot(extraFields) {
        if (!CAN_EDIT || !state.workspace || !state.workspace.attempt) return false;
        var att = state.workspace.attempt;
        state.liveSessionEditedKeys[att.attempt_key] = true;
        var existing = readRecoveryRecord(att.attempt_key) || {};
        var rec = {
            attempt_key: att.attempt_key,
            test_title: att.test_title || att.attempt_key,
            current_step: state.currentStep,
            selected_question_id: state.selectedQuestionId,
            question_draft: state.questionDraft || null,
            reflection_notes: state.reflectionNotesDraft,
            corrections_draft: state.correctionsDraft,
            pending_action: existing.pending_action || null,
            saved_at: Date.now()
        };
        if (extraFields) {
            Object.keys(extraFields).forEach(function (k) {
                rec[k] = extraFields[k];
            });
        }
        var ok = writeRecoveryRecord(att.attempt_key, rec);
        if (ok) {
            setSaveStatus('device', 'Saved on this device');
        } else {
            setSaveStatus('unsaved', 'Unsaved change');
        }
        renderRecoveryBanner();
        return ok;
    }

    function updateHomeRowFromWorkspace(ws) {
        if (!ws || !ws.attempt || !state.homeView || !Array.isArray(state.homeView.eligible_tests)) return;
        var key = ws.attempt.attempt_key;
        var aut = ws.autopsy || {};
        var found = false;
        state.homeView.eligible_tests.forEach(function (t) {
            if (t.attempt_key === key) {
                found = true;
                t.review_status = aut.review_status || t.review_status;
                t.review_status_label = aut.review_status_label || t.review_status_label;
                t.reviewed_questions_count = Number(aut.reviewed_questions_count || 0);
                t.current_step = Number(aut.current_step || 1);
                t.follow_through = ws.follow_through || t.follow_through;
                t.primary_action_key = t.review_status === 'reviewed' ? 'view' : (t.review_status === 'draft' ? 'continue' : 'start');
                t.primary_action_label = t.review_status === 'reviewed' ? 'View analysis' : (t.review_status === 'draft' ? 'Continue analysis' : 'Start analysis');
            }
        });
        if (found) {
            var counts = { total_eligible: state.homeView.eligible_tests.length, not_started: 0, draft: 0, reviewed: 0 };
            state.homeView.eligible_tests.forEach(function (t) {
                if (t.review_status === 'reviewed') counts.reviewed++;
                else if (t.review_status === 'draft') counts.draft++;
                else counts.not_started++;
            });
            state.homeView.counts = counts;
        }
    }

    function handleMutationFailure(res, attemptKey, pendingAction, onNewActionCallback) {
        if (res.httpStatus === 401 || (res.httpStatus === 403 && res.data && res.data.code === 'rest_cookie_invalid_nonce')) {
            setSaveStatus('expired', 'Session expired');
            if (els.reauthLink) {
                var returnUrl = window.location.href;
                els.reauthLink.href = LOGIN_URL;
                els.reauthLink.hidden = false;
            }
            saveLocalDraftSnapshot({ pending_action: pendingAction });
            renderRecoveryBanner();
            return 'Your session expired. Your draft is preserved — sign in again to save.';
        }

        if (res.httpStatus === 409) {
            var errCode = (res.data && res.data.error_code) ? res.data.error_code : 'version_conflict';
            var errMsg = (res.data && res.data.error) ? res.data.error : 'Conflict with latest server state.';
            var latestWs = (res.data && res.data.workspace) ? res.data.workspace : null;

            if (errCode === 'planner_revision_conflict') {
                var prevRev = (state.workspace && state.workspace.planner_context) ? state.workspace.planner_context.planner_revision : '?';
                var nextRev = (latestWs && latestWs.planner_context) ? latestWs.planner_context.planner_revision : (res.data.current_planner_revision || '?');
                var compHtml = '<strong>Refreshed canonical plan comparison:</strong> Planner revision #' + escHtml(prevRev) + ' &rarr; #' + escHtml(nextRev) + '.';
                if (latestWs && latestWs.planner_context && latestWs.planner_context.upcoming_days) {
                    var uDays = latestWs.planner_context.upcoming_days;
                    var summaries = Object.keys(uDays).slice(0, 3).map(function (dk) {
                        var d = uDays[dk];
                        return escHtml(d.label) + ': ' + Number(d.tasks_count || 0) + ' tasks (' + Number(d.planned_minutes || 0) + ' min)';
                    });
                    compHtml += '<div style="margin-top:4px;">' + summaries.join(' &middot; ') + '</div>';
                    state.workspace.planner_context = latestWs.planner_context;
                    // Also refresh already_added flags if any task was added concurrently
                    if (Array.isArray(latestWs.corrections)) {
                        var linkedByUid = {};
                        latestWs.corrections.forEach(function (lc) {
                            if (lc.already_added) linkedByUid[lc.correction_uid] = lc;
                        });
                        state.correctionsDraft = state.correctionsDraft.map(function (dc) {
                            return linkedByUid[dc.correction_uid] ? JSON.parse(JSON.stringify(linkedByUid[dc.correction_uid])) : dc;
                        });
                    }
                    // Clear stale pending_action so next submit uses a fresh action_id with refreshed expected_planner_revision
                    saveLocalDraftSnapshot({ pending_action: null });
                    renderWorkspaceView();
                }
                showConflictBanner(errCode, errMsg, compHtml, null);
                return errMsg;
            }

            if (errCode === 'partial_commit_reconciliation_required' || errCode === 'linked_task_edit_requires_reconciliation') {
                if (latestWs) {
                    state.workspace.autopsy = latestWs.autopsy || state.workspace.autopsy;
                    state.workspace.planner_context = latestWs.planner_context || state.workspace.planner_context;
                }
                var pendingActId = (res.data && res.data.pending_action_id)
                    ? String(res.data.pending_action_id)
                    : ((state.workspace && state.workspace.autopsy && state.workspace.autopsy.pending_operation && state.workspace.autopsy.pending_operation.action_id)
                        ? String(state.workspace.autopsy.pending_operation.action_id)
                        : '');
                var pOp = (res.data && res.data.pending_operation)
                    ? res.data.pending_operation
                    : ((state.workspace && state.workspace.autopsy) ? state.workspace.autopsy.pending_operation : null);

                var diffRows = [];
                if (latestWs && Array.isArray(latestWs.corrections)) {
                    var srvByUid = {};
                    latestWs.corrections.forEach(function (sc) { srvByUid[sc.correction_uid] = sc; });
                    (state.correctionsDraft || []).forEach(function (dc) {
                        var sc = srvByUid[dc.correction_uid];
                        if (!sc || !sc.linked_task) return;
                        var lt = sc.linked_task;
                        var curMins = lt.is_untimed ? 'Untimed' : (Number(lt.duration || 0) + ' min');
                        var newMins = dc.is_untimed ? 'Untimed' : (Number(dc.estimated_minutes || 0) + ' min');
                        var curSched = lt.is_unscheduled ? 'Unscheduled' : ('Scheduled ' + lt.scheduled_date);
                        var newSched = dc.schedule_choice === 'skip'
                            ? 'Remove / Skip'
                            : (dc.schedule_choice === 'unscheduled' ? 'Unscheduled' : ('Scheduled ' + dc.scheduled_date));
                        if (String(lt.title || '').trim() !== String(dc.title || '').trim() || curMins !== newMins || curSched !== newSched) {
                            diffRows.push(
                                '<div><strong>' + escHtml(dc.question_ref || 'Correction') + ':</strong> ' +
                                'Currently in plan: &ldquo;' + escHtml(lt.title) + '&rdquo; (' + escHtml(curSched) + ', ' + escHtml(curMins) + ') &rarr; ' +
                                'Your edited draft: &ldquo;' + escHtml(dc.title) + '&rdquo; (' + escHtml(newSched) + ', ' + escHtml(newMins) + ')</div>'
                            );
                        }
                    });
                }

                var reconcileHtml = '';
                if (pOp) {
                    reconcileHtml += '<div><strong>Partial progress on server:</strong> ' +
                        Number(pOp.tasks_committed_count || 0) + ' of ' + Number(pOp.tasks_total_count || 0) + ' planned tasks saved' +
                        (Number(pOp.revisions_total_count || 0) > 0
                            ? (' &middot; ' + Number(pOp.revisions_committed_count || 0) + ' of ' + Number(pOp.revisions_total_count || 0) + ' revision items linked')
                            : '') +
                        '.</div>';
                }
                if (diffRows.length > 0) {
                    reconcileHtml += '<div style="margin-top:6px; display:grid; gap:4px;">' + diffRows.join('') + '</div>';
                }

                showConflictBanner(
                    errCode,
                    errMsg,
                    reconcileHtml || 'Choose whether to update the committed planner task with your edited details or keep the committed details and finish.',
                    function () {
                        saveLocalDraftSnapshot({ pending_action: null });
                        hideConflictBanner();
                        submitApplyCorrections(true, {
                            reconcile_action_id: pendingActId,
                            reconcile_resolution: 'apply_edits'
                        });
                    },
                    {
                        newActionLabel: 'Apply edited details to plan',
                        keepLabel: pendingActId ? 'Keep committed details & finish' : 'Keep committed task details',
                        onKeepFn: function () {
                            saveLocalDraftSnapshot({ pending_action: null });
                            if (pendingActId) {
                                submitApplyCorrections(true, {
                                    reconcile_action_id: pendingActId,
                                    reconcile_resolution: 'keep_committed'
                                });
                            } else if (state.workspace && state.workspace.attempt) {
                                openAttemptByKey(state.workspace.attempt.attempt_key, {
                                    forceView: 'workspace',
                                    forceStep: 3,
                                    editMode: true
                                });
                            }
                        }
                    }
                );
                return errMsg;
            }

            if (errCode === 'action_already_committed_modified_draft') {
                if (latestWs) {
                    state.workspace.autopsy = latestWs.autopsy || state.workspace.autopsy;
                    state.workspace.planner_context = latestWs.planner_context || state.workspace.planner_context;
                }
                showConflictBanner(
                    errCode,
                    errMsg,
                    '<strong>Committed server version:</strong> #' + escHtml(res.data.current_version || (latestWs && latestWs.autopsy ? latestWs.autopsy.version : '?')) +
                    '. Choose whether to keep the committed server record or save your newer edits as an explicit new update.',
                    function () {
                        saveLocalDraftSnapshot({ pending_action: null });
                        hideConflictBanner();
                        if (typeof onNewActionCallback === 'function') {
                            onNewActionCallback(true);
                        }
                    }
                );
                return errMsg;
            }

            // Standard autopsy version_conflict
            if (latestWs) {
                state.workspace.autopsy = latestWs.autopsy;
                state.workspace.questions = latestWs.questions || state.workspace.questions;
                state.workspace.insights = latestWs.insights || state.workspace.insights;
                state.workspace.follow_through = latestWs.follow_through || state.workspace.follow_through;
                state.workspace.planner_context = latestWs.planner_context || state.workspace.planner_context;
            }
            showConflictBanner(
                errCode,
                errMsg,
                '<strong>Latest server version:</strong> #' + escHtml(res.data.current_version || (latestWs && latestWs.autopsy ? latestWs.autopsy.version : '?')),
                typeof onNewActionCallback === 'function' ? function () {
                    saveLocalDraftSnapshot({ pending_action: null });
                    hideConflictBanner();
                    onNewActionCallback(true);
                } : null
            );
            return errMsg;
        }

        if (res.httpStatus === 400 || res.httpStatus === 403 || res.httpStatus === 404) {
            saveLocalDraftSnapshot({ pending_action: null });
            setSaveStatus('failed', res.httpStatus === 403 ? 'Action restricted' : 'Validation error');
            return (res.data && res.data.error) ? res.data.error : 'Please check your input and try again.';
        }

        // 503 or network interruption: preserve pending_action with ambiguous=true for idempotent retry
        pendingAction.ambiguous = true;
        var savedLocal = saveLocalDraftSnapshot({ pending_action: pendingAction });
        setSaveStatus('failed', savedLocal ? 'Save failed · Saved on this device' : 'Save failed');
        return (res.data && res.data.error) ? res.data.error : 'Temporary connection failure. Your draft is preserved — retry when ready.';
    }

    function resolveActionIdForMutation(attemptKey, op, contentObj, forceNewAction) {
        var fp = fingerprintPayload({ op: op, attempt_key: attemptKey, content: contentObj });
        var rec = readRecoveryRecord(attemptKey);
        var prev = (rec && rec.pending_action) ? rec.pending_action : null;

        if (!forceNewAction && prev && prev.op === op) {
            if (prev.fingerprint === fp) {
                return { action_id: prev.action_id, fingerprint: fp, modifiedAfterAmbiguous: false };
            }
            if (prev.ambiguous) {
                return { action_id: prev.action_id, fingerprint: fp, modifiedAfterAmbiguous: true, previousAction: prev };
            }
        }
        return { action_id: generateActionId('ma_' + op), fingerprint: fp, modifiedAfterAmbiguous: false };
    }

    // Mutation 1: Save Question Review (or Aggregate Self-Reported Entry)
    function submitQuestionSave(customPayload, forceNewAction) {
        if (!CAN_EDIT || !state.workspace || !state.workspace.attempt || state.inFlight) return;
        var ws = state.workspace;
        var att = ws.attempt;
        var aut = ws.autopsy || {};

        var content = customPayload || {
            question_id: state.questionDraft ? Number(state.questionDraft.question_id || 0) : 0,
            question_ref: state.questionDraft ? String(state.questionDraft.question_ref || '') : '',
            primary_cause: state.questionDraft ? String(state.questionDraft.primary_cause || '') : '',
            contributing_causes: (state.questionDraft && Array.isArray(state.questionDraft.contributing_causes)) ? state.questionDraft.contributing_causes.slice().sort() : [],
            is_flagged_for_review: Boolean(state.questionDraft && state.questionDraft.is_flagged_for_review),
            note: state.questionDraft ? String(state.questionDraft.note || '').trim() : '',
            proposed_correction_type: state.questionDraft ? String(state.questionDraft.proposed_correction_type || '') : '',
            proposed_correction_note: state.questionDraft ? String(state.questionDraft.proposed_correction_note || '').trim() : ''
        };

        if (content.primary_cause.toLowerCase() === 'silly mistake') {
            state.questionSaveError = 'Avoid "silly mistake" as the only explanation. Choose the specific failure (e.g. Calculation or algebra error, or Misread question).';
            renderStep1Panel();
            return;
        }
        if (!att.is_aggregate_only) {
            var qObj = findSelectedQuestion();
            if (qObj && qObj.outcome !== 'correct' && !content.primary_cause) {
                state.questionSaveError = 'Select a primary error cause (or choose Unsure / not classified yet) before saving.';
                renderStep1Panel();
                return;
            }
        }

        var idInfo = resolveActionIdForMutation(att.attempt_key, 'qsave', content, Boolean(forceNewAction));
        if (idInfo.modifiedAfterAmbiguous) {
            // Never silently reuse one action_id for modified content! Fetch authoritative attempt state to reconcile.
            state.inFlight = true;
            setSaveStatus('saving', 'Checking server state\u2026');
            apiRequest('GET', '/attempt', { attempt_key: att.attempt_key }).then(function (chkRes) {
                state.inFlight = false;
                if (chkRes.ok && chkRes.data && chkRes.data.workspace) {
                    var srvWs = chkRes.data.workspace;
                    var srvVer = srvWs.autopsy ? Number(srvWs.autopsy.version || 0) : 0;
                    if (srvVer > Number(aut.version || 0)) {
                        state.workspace.autopsy = srvWs.autopsy;
                        showConflictBanner(
                            'action_already_committed_modified_draft',
                            'Your earlier save already succeeded on the server before you edited this draft. Keep the committed server record or save your newer edits as an explicit new update.',
                            '<strong>Committed server version:</strong> #' + srvVer,
                            function () {
                                saveLocalDraftSnapshot({ pending_action: null });
                                hideConflictBanner();
                                submitQuestionSave(content, true);
                            }
                        );
                        return;
                    }
                }
                // Earlier attempt did NOT commit on server: safe to mint a fresh action_id for the new content
                submitQuestionSave(content, true);
            });
            return;
        }

        var reqBody = {
            action_id: idInfo.action_id,
            attempt_key: att.attempt_key,
            expected_version: Number(aut.version || 0),
            question_id: content.question_id,
            question_ref: content.question_ref,
            primary_cause: content.primary_cause,
            contributing_causes: content.contributing_causes,
            is_flagged_for_review: content.is_flagged_for_review ? 1 : 0,
            note: content.note,
            proposed_correction_type: content.proposed_correction_type,
            proposed_correction_note: content.proposed_correction_note
        };

        var pendingRecord = {
            op: 'qsave',
            action_id: idInfo.action_id,
            fingerprint: idInfo.fingerprint,
            payload: reqBody,
            content: content,
            ambiguous: true
        };
        saveLocalDraftSnapshot({ pending_action: pendingRecord });

        state.inFlight = true;
        state.questionSaveError = null;
        hideConflictBanner();
        setSaveStatus('saving');
        renderStep1Panel();

        apiRequest('POST', '/question/save', reqBody).then(function (res) {
            state.inFlight = false;
            if (res.ok && res.data && res.data.workspace) {
                clearRecoveryRecord(att.attempt_key);
                setSaveStatus('saved');
                var keepQId = content.question_id;
                adoptWorkspace(res.data.workspace, {
                    forceView: 'workspace',
                    forceStep: 1,
                    preserveFilters: true,
                    preserveQuestionSelection: !att.is_aggregate_only,
                    editMode: true
                });
                updateHomeRowFromWorkspace(res.data.workspace);
                if (!att.is_aggregate_only && keepQId) {
                    state.selectedQuestionId = keepQId;
                    state.isEditingQuestion = false;
                    state.questionDirty = false;
                    state.justSavedQuestionBanner = true;
                } else if (att.is_aggregate_only) {
                    state.aggregateNewEntryDraft.question_ref = 'Q' + ((res.data.workspace.self_reported_entries || []).length + 1);
                    state.aggregateNewEntryDraft.note = '';
                    showToast('Self-reported entry saved');
                }
                renderAll();
                return;
            }

            var errMsg = handleMutationFailure(res, att.attempt_key, pendingRecord, function () {
                submitQuestionSave(content, true);
            });
            state.questionSaveError = errMsg;
            renderStep1Panel();
        });
    }

    // Mutation 2: Save Workspace Draft (Step progression / Notes / Step 3 Draft)
    function submitDraftSave(nextStep, afterSuccessFn, forceNewAction) {
        if (!CAN_EDIT || !state.workspace || !state.workspace.attempt) {
            if (typeof afterSuccessFn === 'function') afterSuccessFn();
            return;
        }
        if (state.inFlight) return;

        var ws = state.workspace;
        var att = ws.attempt;
        var aut = ws.autopsy || {};
        var targetStep = nextStep || state.currentStep;

        var content = {
            current_step: targetStep,
            notes: state.reflectionNotesDraft,
            corrections: state.correctionsDraft
        };
        var idInfo = resolveActionIdForMutation(att.attempt_key, 'draft', content, Boolean(forceNewAction));
        if (idInfo.modifiedAfterAmbiguous) {
            idInfo = { action_id: generateActionId('ma_draft'), fingerprint: idInfo.fingerprint, modifiedAfterAmbiguous: false };
        }

        var reqBody = {
            action_id: idInfo.action_id,
            attempt_key: att.attempt_key,
            expected_version: Number(aut.version || 0),
            current_step: targetStep,
            notes: state.reflectionNotesDraft,
            corrections: state.correctionsDraft
        };

        var pendingRecord = {
            op: 'draft',
            action_id: idInfo.action_id,
            fingerprint: idInfo.fingerprint,
            payload: reqBody,
            content: content,
            ambiguous: true
        };
        saveLocalDraftSnapshot({ pending_action: pendingRecord });

        state.inFlight = true;
        hideConflictBanner();
        setSaveStatus('saving');

        apiRequest('POST', '/draft/save', reqBody).then(function (res) {
            state.inFlight = false;
            if (res.ok && res.data && res.data.workspace) {
                clearRecoveryRecord(att.attempt_key);
                setSaveStatus('saved');
                adoptWorkspace(res.data.workspace, {
                    forceView: 'workspace',
                    forceStep: targetStep,
                    preserveFilters: true,
                    editMode: true
                });
                updateHomeRowFromWorkspace(res.data.workspace);
                renderAll();
                if (typeof afterSuccessFn === 'function') {
                    afterSuccessFn();
                } else {
                    showToast('Draft saved');
                }
                return;
            }

            var errMsg = handleMutationFailure(res, att.attempt_key, pendingRecord, function () {
                submitDraftSave(targetStep, afterSuccessFn, true);
            });
            showToast('Save failed: ' + errMsg);
            renderAll();
        });
    }

    // Mutation 3: Apply Corrections to Canonical Planner & Complete Analysis
    function submitApplyCorrections(forceNewAction, reconcileOpts) {
        if (!CAN_EDIT || !state.workspace || !state.workspace.attempt || state.inFlight) return;
        var ws = state.workspace;
        var att = ws.attempt;
        var aut = ws.autopsy || {};
        var planCtx = ws.planner_context || {};
        var srvPending = (aut && aut.pending_operation && aut.pending_operation.action_id) ? aut.pending_operation : null;

        var content = {
            complete_analysis: 1,
            notes: state.reflectionNotesDraft,
            corrections: state.correctionsDraft
        };

        var idInfo = resolveActionIdForMutation(att.attempt_key, 'apply', content, Boolean(forceNewAction));
        if (!reconcileOpts && idInfo.modifiedAfterAmbiguous) {
            state.inFlight = true;
            setSaveStatus('saving', 'Checking server commit\u2026');
            apiRequest('GET', '/attempt', { attempt_key: att.attempt_key }).then(function (chkRes) {
                state.inFlight = false;
                if (chkRes.ok && chkRes.data && chkRes.data.workspace) {
                    var srvWs = chkRes.data.workspace;
                    var srvVer = srvWs.autopsy ? Number(srvWs.autopsy.version || 0) : 0;
                    if (srvWs.autopsy && srvWs.autopsy.pending_operation && srvWs.autopsy.pending_operation.action_id) {
                        state.workspace.autopsy = srvWs.autopsy;
                        state.workspace.planner_context = srvWs.planner_context || state.workspace.planner_context;
                        saveLocalDraftSnapshot({ pending_action: null });
                        submitApplyCorrections(true);
                        return;
                    }
                    if (srvVer > Number(aut.version || 0)) {
                        state.workspace.autopsy = srvWs.autopsy;
                        state.workspace.planner_context = srvWs.planner_context || state.workspace.planner_context;
                        showConflictBanner(
                            'action_already_committed_modified_draft',
                            'Your earlier completion already committed on the server before these newer edits were made. Keep the committed record or apply your newer edits as an explicit new update.',
                            '<strong>Committed server version:</strong> #' + srvVer,
                            function () {
                                saveLocalDraftSnapshot({ pending_action: null });
                                hideConflictBanner();
                                submitApplyCorrections(true);
                            }
                        );
                        return;
                    }
                }
                submitApplyCorrections(true);
            });
            return;
        }

        var effectiveActionId = reconcileOpts
            ? generateActionId('ma_apply')
            : (srvPending ? String(srvPending.action_id) : idInfo.action_id);

        var reqBody = {
            action_id: effectiveActionId,
            attempt_key: att.attempt_key,
            expected_version: Number(aut.version || 0),
            expected_planner_revision: (planCtx.planner_revision !== undefined && planCtx.planner_revision !== null)
                ? Number(planCtx.planner_revision)
                : null,
            complete_analysis: 1,
            notes: state.reflectionNotesDraft,
            corrections: state.correctionsDraft
        };
        if (reconcileOpts && reconcileOpts.reconcile_resolution) {
            reqBody.reconcile_resolution = String(reconcileOpts.reconcile_resolution);
            if (reconcileOpts.reconcile_action_id) {
                reqBody.reconcile_action_id = String(reconcileOpts.reconcile_action_id);
            }
        }

        var pendingRecord = {
            op: 'apply',
            action_id: effectiveActionId,
            fingerprint: idInfo.fingerprint,
            payload: reqBody,
            content: content,
            ambiguous: true
        };
        saveLocalDraftSnapshot({ pending_action: pendingRecord });

        state.inFlight = true;
        hideConflictBanner();
        setSaveStatus('saving');
        if (els.step3ApplyBtn) els.step3ApplyBtn.disabled = true;

        apiRequest('POST', '/corrections/apply', reqBody).then(function (res) {
            state.inFlight = false;
            if (els.step3ApplyBtn) els.step3ApplyBtn.disabled = false;

            if (res.ok && res.data && res.data.workspace) {
                clearRecoveryRecord(att.attempt_key);
                setSaveStatus('saved');
                adoptWorkspace(res.data.workspace, { forceView: 'saved_detail' });
                updateHomeRowFromWorkspace(res.data.workspace);
                var sum = res.data.summary || {};
                var toastMsg = res.data.idempotent_replay
                    ? 'Confirmed earlier completed analysis (no duplicate tasks created)'
                    : ('Analysis saved · ' + Number(sum.tasks_created_count || 0) + ' added to plan');
                showToast(toastMsg);
                renderAll();
                window.scrollTo(0, 0);
                return;
            }

            handleMutationFailure(res, att.attempt_key, pendingRecord, function () {
                submitApplyCorrections(true);
            });
            renderAll();
        });
    }

    function openAttemptByKey(attemptKey, opts) {
        opts = opts || {};
        if (!attemptKey || state.inFlight) return;
        state.inFlight = true;
        hideConflictBanner();
        setSaveStatus('saving', 'Loading test\u2026');

        apiRequest('GET', '/attempt', { attempt_key: attemptKey }).then(function (res) {
            state.inFlight = false;
            if (res.ok && res.data && res.data.workspace) {
                setSaveStatus('saved');
                adoptWorkspace(res.data.workspace, opts);
                renderAll();
                if (typeof opts.afterLoad === 'function') {
                    opts.afterLoad(res.data.workspace);
                }
                return;
            }

            if (res.httpStatus === 404 || res.httpStatus === 403 || res.httpStatus === 400) {
                state.attemptError = {
                    http_status: res.httpStatus,
                    message: (res.data && res.data.error) ? res.data.error : 'Cannot open this test attempt.'
                };
                state.activeView = 'attempt_error';
                setSaveStatus('failed', 'Cannot open');
                renderAll();
                return;
            }

            setSaveStatus('failed', 'Unavailable');
            showToast((res.data && res.data.error) ? res.data.error : 'Temporary failure loading test analysis.');
        });
    }

    function goHomeView() {
        hideConflictBanner();
        state.activeView = 'home';
        state.workspace = null;
        state.attemptError = null;
        if (els.workspaceView) els.workspaceView.removeAttribute('data-mobile-detail');
        syncUrlAttemptParam(null);
        setSaveStatus('saved');
        renderAll();
        // Refresh Home view asynchronously to keep follow-through & review status live
        apiRequest('GET', '', null).then(function (res) {
            if (res.ok && res.data && res.data.home_view) {
                state.homeView = res.data.home_view;
                if (state.activeView === 'home') renderHomeView();
            }
        });
    }

    function resumeOrRetryRecovery() {
        var currentKey = (state.workspace && state.workspace.attempt) ? state.workspace.attempt.attempt_key : null;
        var srvPending = (state.workspace && state.workspace.autopsy && state.workspace.autopsy.pending_operation)
            ? state.workspace.autopsy.pending_operation
            : null;
        var rec = currentKey ? readRecoveryRecord(currentKey) : findAnyRecoveryRecord();
        if (!rec) {
            if (srvPending) {
                state.activeView = 'workspace';
                state.currentStep = 3;
                renderAll();
                submitApplyCorrections(false);
            }
            return;
        }

        var applyRecoveredState = function () {
            if (rec.current_step) state.currentStep = Number(rec.current_step);
            if (typeof rec.reflection_notes === 'string') state.reflectionNotesDraft = rec.reflection_notes;
            if (Array.isArray(rec.corrections_draft) && rec.corrections_draft.length > 0) {
                var srvMap = {};
                (state.workspace.corrections || []).forEach(function (sc) { srvMap[sc.correction_uid] = sc; });
                state.correctionsDraft = rec.corrections_draft.map(function (dc) {
                    if (srvMap[dc.correction_uid] && srvMap[dc.correction_uid].already_added && !srvMap[dc.correction_uid].partially_committed) {
                        return JSON.parse(JSON.stringify(srvMap[dc.correction_uid]));
                    }
                    return dc;
                });
            }
            if (rec.selected_question_id && rec.question_draft) {
                state.selectedQuestionId = Number(rec.selected_question_id);
                state.questionDraft = rec.question_draft;
                state.isEditingQuestion = true;
                state.questionDirty = true;
            }
            state.liveSessionEditedKeys[rec.attempt_key] = true;
            state.activeView = 'workspace';
            renderAll();

            if (rec.pending_action && rec.pending_action.op) {
                var op = rec.pending_action.op;
                if (op === 'qsave') {
                    submitQuestionSave(rec.pending_action.content, false);
                } else if (op === 'draft') {
                    submitDraftSave(state.currentStep, null, false);
                } else if (op === 'apply') {
                    state.currentStep = 3;
                    renderAll();
                    submitApplyCorrections(false);
                }
            } else if (state.workspace && state.workspace.autopsy && state.workspace.autopsy.pending_operation) {
                state.currentStep = 3;
                renderAll();
                submitApplyCorrections(false);
            } else {
                setSaveStatus('device', 'Draft restored');
                showToast('Restored unsaved draft from this device');
            }
        };

        if (!state.workspace || !state.workspace.attempt || state.workspace.attempt.attempt_key !== rec.attempt_key) {
            openAttemptByKey(rec.attempt_key, {
                forceView: 'workspace',
                editMode: true,
                afterLoad: applyRecoveredState
            });
        } else {
            applyRecoveredState();
        }
    }

    // Event Delegation & Bindings
    document.addEventListener('click', function (e) {
        var openAttBtn = e.target.closest('.cnm-ma-open-attempt-btn');
        if (openAttBtn) {
            var aKey = openAttBtn.getAttribute('data-attempt-key');
            var pAct = openAttBtn.getAttribute('data-primary-action');
            openAttemptByKey(aKey, {
                forceView: (pAct === 'view') ? 'saved_detail' : 'workspace',
                editMode: (pAct !== 'view')
            });
            return;
        }

        var filterPill = e.target.closest('[data-outcome-filter]');
        if (filterPill) {
            state.filters.outcome = filterPill.getAttribute('data-outcome-filter') || 'all';
            renderStep1Panel();
            return;
        }

        var openQBtn = e.target.closest('.cnm-ma-open-question-btn');
        if (openQBtn) {
            openQuestionDetail(Number(openQBtn.getAttribute('data-question-id')));
            return;
        }

        if (e.target.closest('#cnmMaBackToQuestionsBtn') || e.target.closest('#cnmMaDesktopCloseDetailBtn')) {
            closeQuestionDetail();
            return;
        }

        if (e.target.closest('#cnmMaEditQuestionReviewBtn')) {
            var q = findSelectedQuestion();
            if (q && CAN_EDIT) {
                state.isEditingQuestion = true;
                state.justSavedQuestionBanner = false;
                state.questionDirty = false;
                state.questionDraft = {
                    question_id: Number(q.question_id),
                    question_ref: String(q.question_ref || ''),
                    primary_cause: String(q.primary_cause || 'Concept gap'),
                    contributing_causes: Array.isArray(q.contributing_causes) ? q.contributing_causes.slice() : [],
                    is_flagged_for_review: Boolean(q.is_flagged_for_review),
                    note: String(q.note || ''),
                    proposed_correction_type: String(q.proposed_correction_type || ''),
                    proposed_correction_note: String(q.proposed_correction_note || '')
                };
                renderQuestionDetailPanel();
            }
            return;
        }

        var suggBtn = e.target.closest('#cnmMaAcceptSuggestionBtn');
        if (suggBtn && state.questionDraft) {
            state.questionDraft.primary_cause = suggBtn.getAttribute('data-suggested-cause') || 'Not studied yet';
            state.questionDirty = true;
            saveLocalDraftSnapshot();
            renderQuestionDetailPanel();
            return;
        }

        if (e.target.closest('#cnmMaCancelQuestionEditBtn')) {
            var qCur = findSelectedQuestion();
            state.questionDirty = false;
            state.questionSaveError = null;
            if (state.workspace && state.workspace.attempt) {
                clearRecoveryRecord(state.workspace.attempt.attempt_key);
            }
            setSaveStatus('saved');
            if (qCur && qCur.review_status === 'reviewed') {
                state.isEditingQuestion = false;
                renderQuestionDetailPanel();
            } else {
                closeQuestionDetail();
            }
            return;
        }

        if (e.target.closest('#cnmMaSaveQuestionReviewBtn')) {
            submitQuestionSave(null, false);
            return;
        }

        if (e.target.closest('#cnmMaAggSaveEntryBtn')) {
            submitQuestionSave({
                question_id: 0,
                question_ref: state.aggregateNewEntryDraft.question_ref || 'Q1',
                primary_cause: state.aggregateNewEntryDraft.primary_cause || 'Concept gap',
                contributing_causes: [],
                is_flagged_for_review: false,
                note: state.aggregateNewEntryDraft.note || '',
                proposed_correction_type: 'revisit_concept_lesson',
                proposed_correction_note: state.aggregateNewEntryDraft.topic_label ? ('Follow-up: ' + state.aggregateNewEntryDraft.topic_label) : ''
            }, false);
            return;
        }

        if (e.target.closest('#cnmMaAddCustomCorrectionBtn') && CAN_EDIT && state.workspace) {
            var att = state.workspace.attempt;
            var newUid = 'cor_' + (att.source_type === 'checkpoint_attempt' ? ('chk_' + att.checkpoint_attempt_id) : ('score_' + att.score_id)) +
                '_custom_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 6);
            state.correctionsDraft.push({
                correction_uid: newUid,
                action_type: 'targeted_independent_practice',
                action_type_label: 'Attempt targeted independent practice',
                title: 'Targeted follow-up practice: ' + (att.test_title || 'Test review'),
                why_suggested: 'Student-defined correction added during Mock Autopsy.',
                source_context: (att.test_title || 'Test') + ' · Student-defined action',
                subject_name: 'General',
                topic_label: 'Student-defined action',
                topic_id: null,
                sub_topic_id: null,
                question_id: null,
                question_ref: 'Custom',
                is_untimed: false,
                estimated_minutes: 30,
                schedule_choice: 'dated',
                scheduled_date: state.workspace.today_date,
                is_resource_mapped: false,
                resource_label: 'Student-defined action',
                destination_url: null,
                lesson_id: null,
                reassessment_eligible: false,
                enqueue_revision: false,
                already_in_revision: false,
                already_added: false,
                linked_task: null,
                is_custom: true
            });
            state.workspaceDirty = true;
            saveLocalDraftSnapshot();
            renderStep3Panel();
            return;
        }

        if (e.target.closest('#cnmMaSavedEditAnalysisBtn')) {
            state.activeView = 'workspace';
            state.currentStep = 1;
            renderAll();
            return;
        }

        if (e.target.closest('#cnmMaSavedAddCorrectionsBtn')) {
            state.activeView = 'workspace';
            state.currentStep = 3;
            renderAll();
            return;
        }
    });

    // Form input & change delegation
    document.addEventListener('input', function (e) {
        if (e.target.id === 'cnmMaQuestionNoteInput' && state.questionDraft) {
            var hadDirty = state.questionDirty;
            state.questionDraft.note = e.target.value;
            state.questionDirty = true;
            var counter = document.getElementById('cnmMaNoteCharCounter');
            if (counter) counter.textContent = e.target.value.length + '/200';
            saveLocalDraftSnapshot();
            if (!hadDirty) {
                renderQuestionDetailPanel();
                var noteEl = document.getElementById('cnmMaQuestionNoteInput');
                if (noteEl) {
                    noteEl.focus();
                    noteEl.setSelectionRange(noteEl.value.length, noteEl.value.length);
                }
            }
            return;
        }

        if (e.target.id === 'cnmMaOverallReflectionInput') {
            state.reflectionNotesDraft = e.target.value;
            state.workspaceDirty = true;
            saveLocalDraftSnapshot();
            return;
        }

        if (e.target.id === 'cnmMaAggRefInput') { state.aggregateNewEntryDraft.question_ref = e.target.value; return; }
        if (e.target.id === 'cnmMaAggTopicInput') { state.aggregateNewEntryDraft.topic_label = e.target.value; return; }
        if (e.target.id === 'cnmMaAggNoteInput') { state.aggregateNewEntryDraft.note = e.target.value; return; }

        if (e.target.classList.contains('cnm-ma-cor-title')) {
            var idx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[idx]) {
                state.correctionsDraft[idx].title = e.target.value;
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
            }
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-mins')) {
            var mIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[mIdx]) {
                state.correctionsDraft[mIdx].estimated_minutes = Math.max(5, Math.min(480, Number(e.target.value || 25)));
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
            }
        }
    });

    document.addEventListener('change', function (e) {
        if (e.target.id === 'cnmMaDifficultyFilter') {
            state.filters.difficulty = e.target.value || 'all';
            renderStep1Panel();
            return;
        }
        if (e.target.id === 'cnmMaTopicFilter') {
            state.filters.topic = e.target.value || 'all';
            renderStep1Panel();
            return;
        }
        if (e.target.id === 'cnmMaAggCauseSelect') {
            state.aggregateNewEntryDraft.primary_cause = e.target.value;
            return;
        }

        if (e.target.id === 'cnmMaPrimaryCauseSelect' && state.questionDraft) {
            state.questionDraft.primary_cause = e.target.value;
            state.questionDraft.contributing_causes = (state.questionDraft.contributing_causes || []).filter(function (c) {
                return c !== e.target.value;
            });
            state.questionDirty = true;
            saveLocalDraftSnapshot();
            renderQuestionDetailPanel();
            return;
        }

        if (e.target.classList.contains('cnm-ma-contrib-cb') && state.questionDraft) {
            var val = e.target.value;
            var list = Array.isArray(state.questionDraft.contributing_causes) ? state.questionDraft.contributing_causes.slice() : [];
            var pos = list.indexOf(val);
            if (e.target.checked && pos === -1) list.push(val);
            if (!e.target.checked && pos !== -1) list.splice(pos, 1);
            state.questionDraft.contributing_causes = list;
            state.questionDirty = true;
            saveLocalDraftSnapshot();
            renderQuestionDetailPanel();
            return;
        }

        if (e.target.id === 'cnmMaFlagReviewCb' && state.questionDraft) {
            state.questionDraft.is_flagged_for_review = Boolean(e.target.checked);
            state.questionDirty = true;
            saveLocalDraftSnapshot();
            renderQuestionDetailPanel();
            return;
        }

        if (e.target.id === 'cnmMaProposedActionSelect' && state.questionDraft) {
            state.questionDraft.proposed_correction_type = e.target.value;
            state.questionDirty = true;
            saveLocalDraftSnapshot();
            renderQuestionDetailPanel();
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-type')) {
            var tIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[tIdx]) {
                var corItem = state.correctionsDraft[tIdx];
                var nextType = e.target.value;
                corItem.action_type = nextType;
                var actionTax = (state.workspace && state.workspace.action_taxonomy) ? state.workspace.action_taxonomy : {};
                if (actionTax[nextType] && actionTax[nextType].label) {
                    corItem.action_type_label = actionTax[nextType].label;
                }
                if (!corItem.is_custom && !corItem.partially_committed && corItem.question_id && state.workspace && state.workspace.attempt && state.workspace.attempt.checkpoint_attempt_id) {
                    corItem.correction_uid = 'cor_chk_' + state.workspace.attempt.checkpoint_attempt_id + '_q' + corItem.question_id + '_' + nextType;
                    corItem.lesson_id = null;
                    corItem.destination_url = null;
                    corItem.is_resource_mapped = false;
                }
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
                renderStep3Panel();
            }
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-sched')) {
            var sIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[sIdx]) {
                state.correctionsDraft[sIdx].schedule_choice = e.target.value;
                if (e.target.value === 'dated' && !state.correctionsDraft[sIdx].scheduled_date) {
                    state.correctionsDraft[sIdx].scheduled_date = state.workspace.today_date;
                }
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
                renderStep3Panel();
            }
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-date')) {
            var dIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[dIdx]) {
                state.correctionsDraft[dIdx].scheduled_date = e.target.value;
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
                renderStep3Panel();
            }
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-untimed')) {
            var uIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[uIdx]) {
                state.correctionsDraft[uIdx].is_untimed = Boolean(e.target.checked);
                if (!e.target.checked && !state.correctionsDraft[uIdx].estimated_minutes) {
                    state.correctionsDraft[uIdx].estimated_minutes = 25;
                }
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
                renderStep3Panel();
            }
            return;
        }

        if (e.target.classList.contains('cnm-ma-cor-revision')) {
            var rIdx = Number(e.target.getAttribute('data-idx'));
            if (state.correctionsDraft[rIdx]) {
                state.correctionsDraft[rIdx].enqueue_revision = Boolean(e.target.checked);
                state.workspaceDirty = true;
                saveLocalDraftSnapshot();
            }
        }
    });

    // Top-level Navigation & Stepper Buttons
    if (els.backAllBtn) {
        els.backAllBtn.addEventListener('click', function () {
            if (isMobileViewport() && els.workspaceView && els.workspaceView.getAttribute('data-mobile-detail') === '1') {
                closeQuestionDetail();
                return;
            }
            goHomeView();
        });
    }
    if (els.errorBackHomeBtn) {
        els.errorBackHomeBtn.addEventListener('click', goHomeView);
    }

    [1, 2, 3].forEach(function (stepNum) {
        var btn = els['stepBtn' + stepNum];
        if (!btn) return;
        btn.addEventListener('click', function () {
            if (els.workspaceView) els.workspaceView.removeAttribute('data-mobile-detail');
            state.currentStep = stepNum;
            renderWorkspaceView();
        });
    });

    if (els.step1ReturnBtn) {
        els.step1ReturnBtn.addEventListener('click', function () {
            if (CAN_EDIT && (state.workspaceDirty || (state.workspace && state.workspace.autopsy && state.workspace.autopsy.reviewed_questions_count > 0 && state.workspace.autopsy.review_status === 'not_started'))) {
                submitDraftSave(1, goHomeView, false);
            } else {
                goHomeView();
            }
        });
    }
    if (els.step1ContinueBtn) {
        els.step1ContinueBtn.addEventListener('click', function () {
            if (CAN_EDIT) {
                submitDraftSave(2, function () {
                    state.currentStep = 2;
                    renderWorkspaceView();
                    window.scrollTo(0, 0);
                }, false);
            } else {
                state.currentStep = 2;
                renderWorkspaceView();
                window.scrollTo(0, 0);
            }
        });
    }
    if (els.step2BackBtn) {
        els.step2BackBtn.addEventListener('click', function () {
            state.currentStep = 1;
            renderWorkspaceView();
            window.scrollTo(0, 0);
        });
    }
    if (els.step2ContinueBtn) {
        els.step2ContinueBtn.addEventListener('click', function () {
            if (CAN_EDIT) {
                submitDraftSave(3, function () {
                    state.currentStep = 3;
                    renderWorkspaceView();
                    window.scrollTo(0, 0);
                }, false);
            } else {
                state.currentStep = 3;
                renderWorkspaceView();
                window.scrollTo(0, 0);
            }
        });
    }
    if (els.step3BackBtn) {
        els.step3BackBtn.addEventListener('click', function () {
            state.currentStep = 2;
            renderWorkspaceView();
            window.scrollTo(0, 0);
        });
    }
    if (els.step3SaveDraftBtn) {
        els.step3SaveDraftBtn.addEventListener('click', function () {
            submitDraftSave(3, null, false);
        });
    }
    if (els.step3ApplyBtn) {
        els.step3ApplyBtn.addEventListener('click', function () {
            submitApplyCorrections(false);
        });
    }

    if (els.recoveryResumeBtn) {
        els.recoveryResumeBtn.addEventListener('click', resumeOrRetryRecovery);
    }
    if (els.recoveryDiscardBtn) {
        els.recoveryDiscardBtn.addEventListener('click', function () {
            var currentKey = (state.workspace && state.workspace.attempt) ? state.workspace.attempt.attempt_key : null;
            var rec = currentKey ? readRecoveryRecord(currentKey) : findAnyRecoveryRecord();
            if (rec && rec.attempt_key) {
                clearRecoveryRecord(rec.attempt_key);
            }
            if (els.reauthLink) els.reauthLink.hidden = true;
            setSaveStatus('saved');
            renderRecoveryBanner();
        });
    }

    if (els.conflictRefreshBtn) {
        els.conflictRefreshBtn.addEventListener('click', function () {
            if (typeof state.pendingConflictKeepFn === 'function') {
                var keepFn = state.pendingConflictKeepFn;
                hideConflictBanner();
                keepFn();
                return;
            }
            var wasPlannerConflict = (state.activeConflictCode === 'planner_revision_conflict');
            var preservedCorrections = wasPlannerConflict && Array.isArray(state.correctionsDraft)
                ? JSON.parse(JSON.stringify(state.correctionsDraft))
                : null;
            var preservedNotes = wasPlannerConflict ? state.reflectionNotesDraft : null;
            var keepStep = state.currentStep;

            hideConflictBanner();
            if (state.workspace && state.workspace.attempt) {
                clearRecoveryRecord(state.workspace.attempt.attempt_key);
                openAttemptByKey(state.workspace.attempt.attempt_key, {
                    forceView: 'workspace',
                    forceStep: keepStep,
                    editMode: true,
                    afterLoad: function (freshWs) {
                        if (wasPlannerConflict && preservedCorrections && freshWs) {
                            var srvLinked = {};
                            (freshWs.corrections || []).forEach(function (sc) {
                                if (sc.already_added) srvLinked[sc.correction_uid] = sc;
                            });
                            state.correctionsDraft = preservedCorrections.map(function (dc) {
                                return srvLinked[dc.correction_uid]
                                    ? JSON.parse(JSON.stringify(srvLinked[dc.correction_uid]))
                                    : dc;
                            });
                            if (typeof preservedNotes === 'string') {
                                state.reflectionNotesDraft = preservedNotes;
                            }
                            renderWorkspaceView();
                        }
                    }
                });
            }
        });
    }
    if (els.conflictNewActionBtn) {
        els.conflictNewActionBtn.addEventListener('click', function () {
            if (typeof state.pendingConflictNewActionFn === 'function') {
                var fn = state.pendingConflictNewActionFn;
                fn();
            }
        });
    }

    // Boot Initial State
    setSaveStatus('saved');
    if (state.attemptError) {
        state.activeView = 'attempt_error';
    } else if (state.workspace) {
        adoptWorkspace(state.workspace, {});
    } else {
        state.activeView = 'home';
    }
    renderAll();
})();
