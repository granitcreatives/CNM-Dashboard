/**
 * CNM REFOCUS — Rank Snapshot ("Topic readiness assessment") Interactive Controller
 *
 * Responsibilities:
 * - Subject tabs / mobile selectors, chapter navigation, and live chapter search.
 * - Per-item authoritative server save (N/A -> C -> B -> A), Clear rating -> Unrated, and Undo.
 * - Request ordering, per-item optimistic concurrency (409 conflict resolution), and
 *   retry-stable `action_id` + payload preservation across network/503 failures.
 * - Student-and-item scoped temporary browser recovery (`cnm_rs_recovery_v1_u{studentId}`).
 * - Collapsible Rating Guide and zero-reload Next-unrated / Next-chapter keyboard focus navigation.
 * - Accessible Evidence Drawer and strictly read-only Review Priorities Preview Drawer
 *   with deliberate canonical planner task scheduling.
 */
(function () {
    'use strict';

    const bootNode = document.getElementById('cnmRsBootPayload');
    if (!bootNode) {
        return;
    }

    let initialState = null;
    try {
        initialState = JSON.parse(bootNode.textContent || '{}');
    } catch (err) {
        console.error('[CNM Rank Snapshot] Failed to parse boot payload:', err);
        return;
    }

    if (!initialState || initialState.status !== 'ok') {
        initMobileSidebarOnly();
        return;
    }

    const shell = document.getElementById('cnmRsShell');
    const restBaseUrl = (shell && shell.dataset.restBaseUrl) ? shell.dataset.restBaseUrl.replace(/\/$/, '') : '/wp-json/cnm-dashboard/v1/refocus/rank-snapshot';
    const restPlanUrl = (shell && shell.dataset.restPlanUrl) ? shell.dataset.restPlanUrl : '/wp-json/cnm-dashboard/v1/plan/task/create';
    const restNonce = (shell && shell.dataset.restNonce) ? shell.dataset.restNonce : '';
    const studentId = Number(initialState.student && initialState.student.id ? initialState.student.id : 0);
    const canEdit = Boolean(initialState.can_edit);
    const RECOVERY_STORAGE_KEY = studentId > 0 ? ('cnm_rs_recovery_v1_u' + String(studentId)) : null;

    const RATING_ORDER = ['N/A', 'C', 'B', 'A'];
    const RATING_META = {
        'N/A': { tone: 'na', shortLabel: 'N/A — Not started' },
        'C':   { tone: 'c',  shortLabel: 'C — Concept gap' },
        'B':   { tone: 'b',  shortLabel: 'B — Application gap' },
        'A':   { tone: 'a',  shortLabel: 'A — Strong readiness' }
    };

    const state = {
        subjects: Array.isArray(initialState.subjects) ? initialState.subjects : [],
        coverageTotals: initialState.coverage_totals || {},
        documentRevision: Number(initialState.document_revision || 0),
        activeSubjectKey: initialState.active_subject_key || (initialState.subjects && initialState.subjects[0] ? initialState.subjects[0].subject_key : 'physics'),
        activeChapId: initialState.active_chap_id || null,
        chapterSearch: '',
        guideExpanded: Boolean(initialState.rating_guide && initialState.rating_guide.expanded_by_default),
        evidenceUnavailable: Boolean(initialState.evidence_unavailable),
        // Per-item transient UI state keyed by `${itemScope}:${itemId}`
        // { status: 'saving'|'failed'|'conflict', op: 'rate'|'clear', intendedRating, previousRating, previousRatedDate, actionId, payload, expectedRevision, requestSeq, conflictServerItem, message }
        pendingItems: {},
        itemSeqCounters: {},
        // Active Undo bar state: { itemScope, itemId, chapId, topicTitle, restoredRating, expectedRevision, actionId, status: 'ready'|'saving'|'failed', errorMessage }
        undoBanner: null,
        // Evidence drawer state
        evidenceDrawer: {
            open: false,
            loading: false,
            error: null,
            itemScope: null,
            itemId: null,
            data: null,
            returnFocusEl: null
        },
        // Priorities preview drawer state
        prioritiesDrawer: {
            open: false,
            loading: false,
            error: null,
            data: null,
            schedulingByKey: {},
            returnFocusEl: null
        },
        // Global top save badge: 'idle' | 'saving' | 'saved' | 'error' | 'recovered'
        globalSaveState: 'idle',
        globalSaveText: (initialState.coverage_totals && Number(initialState.coverage_totals.total_explicit_ratings || 0) > 0)
            ? 'Saved to your workspace.'
            : 'Ready to save ratings'
    };

    initMobileSidebarOnly();
    hydrateScopedRecoveryState();
    ensureValidActiveSelection();
    bindStaticControls();
    renderAll();

    // -------------------------------------------------------------------------
    // Scoped Temporary Browser Recovery (Strictly Student + Item Scoped)
    // -------------------------------------------------------------------------

    function makeItemKey(itemScope, itemId) {
        return String(itemScope) + ':' + String(itemId);
    }

    function generateActionId(prefix) {
        const rand = (window.crypto && typeof window.crypto.randomUUID === 'function')
            ? window.crypto.randomUUID()
            : (Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10));
        return prefix + '_' + String(studentId) + '_' + rand;
    }

    function readScopedRecoveryMap() {
        if (!RECOVERY_STORAGE_KEY || !canEdit) {
            return {};
        }
        try {
            const raw = window.localStorage.getItem(RECOVERY_STORAGE_KEY);
            if (!raw) {
                return {};
            }
            const parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object' || Number(parsed.student_id) !== studentId || typeof parsed.items !== 'object') {
                return {};
            }
            return parsed.items || {};
        } catch (e) {
            return {};
        }
    }

    function persistScopedRecoveryMap() {
        if (!RECOVERY_STORAGE_KEY || !canEdit) {
            return;
        }
        try {
            const toStore = {};
            Object.keys(state.pendingItems).forEach(function (k) {
                const entry = state.pendingItems[k];
                if (!entry || (entry.status !== 'failed' && entry.status !== 'conflict')) {
                    return;
                }
                toStore[k] = {
                    status: entry.status,
                    op: entry.op,
                    itemScope: entry.itemScope,
                    itemId: entry.itemId,
                    chapId: entry.chapId,
                    intendedRating: entry.intendedRating,
                    previousRating: entry.previousRating,
                    previousRatedDate: entry.previousRatedDate,
                    actionId: entry.actionId,
                    payload: entry.payload,
                    expectedRevision: entry.expectedRevision,
                    conflictServerItem: entry.conflictServerItem || null,
                    message: entry.message || 'Couldn’t save this rating — Retry.'
                };
            });

            if (Object.keys(toStore).length === 0) {
                window.localStorage.removeItem(RECOVERY_STORAGE_KEY);
            } else {
                window.localStorage.setItem(RECOVERY_STORAGE_KEY, JSON.stringify({
                    student_id: studentId,
                    updated_at: Date.now(),
                    items: toStore
                }));
            }
        } catch (e) {
            // Ignore storage quota errors cleanly
        }
    }

    function hydrateScopedRecoveryState() {
        const storedItems = readScopedRecoveryMap();
        const keys = Object.keys(storedItems);
        if (keys.length === 0) {
            return;
        }

        let recoveredCount = 0;
        keys.forEach(function (key) {
            const rec = storedItems[key];
            if (!rec || !rec.itemScope || !rec.itemId || !rec.actionId || !rec.payload) {
                return;
            }
            const liveFound = findItemInTree(rec.itemScope, rec.itemId);
            if (!liveFound) {
                return;
            }
            const serverItem = liveFound.item;
            // If server already persisted the exact intended value at >= revision, clear stale recovery
            if (
                (rec.op === 'rate' && serverItem.rating === rec.intendedRating && Number(serverItem.item_revision) > Number(rec.expectedRevision || 0)) ||
                (rec.op === 'clear' && serverItem.rating === null && Number(serverItem.item_revision) > Number(rec.expectedRevision || 0))
            ) {
                return;
            }

            // If server revision advanced to a DIFFERENT value while offline/reloading, surface deliberate conflict
            if (rec.expectedRevision !== null && rec.expectedRevision !== undefined && Number(serverItem.item_revision) !== Number(rec.expectedRevision)) {
                state.pendingItems[key] = {
                    status: 'conflict',
                    op: rec.op,
                    itemScope: rec.itemScope,
                    itemId: rec.itemId,
                    chapId: liveFound.chapter.chap_id,
                    intendedRating: rec.intendedRating,
                    previousRating: serverItem.rating,
                    previousRatedDate: serverItem.rated_date_label,
                    actionId: rec.actionId,
                    payload: rec.payload,
                    expectedRevision: Number(rec.expectedRevision),
                    conflictServerItem: {
                        rating: serverItem.rating,
                        rated_date_label: serverItem.rated_date_label,
                        item_revision: serverItem.item_revision
                    },
                    message: 'A newer rating exists on the server. Choose which rating to keep.'
                };
            } else {
                state.pendingItems[key] = {
                    status: 'failed',
                    op: rec.op,
                    itemScope: rec.itemScope,
                    itemId: rec.itemId,
                    chapId: liveFound.chapter.chap_id,
                    intendedRating: rec.intendedRating,
                    previousRating: serverItem.rating,
                    previousRatedDate: serverItem.rated_date_label,
                    actionId: rec.actionId,
                    payload: rec.payload,
                    expectedRevision: Number(serverItem.item_revision),
                    conflictServerItem: null,
                    message: 'Recovered unsaved rating — Retry to save.'
                };
            }
            recoveredCount++;
        });

        persistScopedRecoveryMap();
        if (recoveredCount > 0) {
            state.globalSaveState = 'error';
            state.globalSaveText = 'Couldn’t save this rating — Retry.';
        }
    }

    function countUnresolvedItems() {
        let count = 0;
        Object.keys(state.pendingItems).forEach(function (k) {
            const p = state.pendingItems[k];
            if (p && (p.status === 'failed' || p.status === 'conflict' || p.status === 'saving')) {
                count++;
            }
        });
        return count;
    }

    function getFirstFailedItemKey() {
        const keys = Object.keys(state.pendingItems);
        for (let i = 0; i < keys.length; i++) {
            const p = state.pendingItems[keys[i]];
            if (p && p.status === 'failed') {
                return keys[i];
            }
        }
        return null;
    }

    // -------------------------------------------------------------------------
    // Tree Lookup & Authoritative Merge Helpers
    // -------------------------------------------------------------------------

    function getActiveSubject() {
        for (let i = 0; i < state.subjects.length; i++) {
            if (state.subjects[i].subject_key === state.activeSubjectKey) {
                return state.subjects[i];
            }
        }
        return state.subjects[0] || null;
    }

    function getActiveChapter() {
        const subj = getActiveSubject();
        if (!subj || !Array.isArray(subj.chapters)) {
            return null;
        }
        for (let i = 0; i < subj.chapters.length; i++) {
            if (subj.chapters[i].chap_id === state.activeChapId) {
                return subj.chapters[i];
            }
        }
        return subj.chapters[0] || null;
    }

    function ensureValidActiveSelection() {
        const subj = getActiveSubject();
        if (!subj) {
            return;
        }
        state.activeSubjectKey = subj.subject_key;
        const chap = getActiveChapter();
        if (chap) {
            state.activeChapId = chap.chap_id;
        }
    }

    function findItemInTree(itemScope, itemId) {
        const idStr = String(itemId);
        for (let s = 0; s < state.subjects.length; s++) {
            const subj = state.subjects[s];
            const chaps = subj.chapters || [];
            for (let c = 0; c < chaps.length; c++) {
                const chap = chaps[c];
                if (itemScope === 'chapter' && chap.chapter_item && String(chap.chapter_item.item_id) === idStr) {
                    return { subject: subj, chapter: chap, item: chap.chapter_item };
                }
                if (itemScope === 'subtopic' && Array.isArray(chap.subtopics)) {
                    for (let k = 0; k < chap.subtopics.length; k++) {
                        if (String(chap.subtopics[k].item_id) === idStr) {
                            return { subject: subj, chapter: chap, item: chap.subtopics[k] };
                        }
                    }
                }
            }
        }
        return null;
    }

    function applyServerMutationPayload(resp) {
        if (!resp || typeof resp !== 'object') {
            return;
        }
        if (resp.document_revision !== undefined) {
            state.documentRevision = Math.max(state.documentRevision, Number(resp.document_revision || 0));
        }
        if (resp.coverage_totals && typeof resp.coverage_totals === 'object') {
            state.coverageTotals = resp.coverage_totals;
        }
        if (resp.chapter && resp.chap_id) {
            for (let s = 0; s < state.subjects.length; s++) {
                const subj = state.subjects[s];
                if (resp.subject_summary && subj.subject_key === resp.subject_summary.subject_key) {
                    subj.fully_rated_chapters = resp.subject_summary.fully_rated_chapters;
                    subj.partially_rated_chapters = resp.subject_summary.partially_rated_chapters;
                    subj.unrated_chapters = resp.subject_summary.unrated_chapters;
                    subj.fully_rated_label = resp.subject_summary.fully_rated_label;
                    subj.partly_rated_label = resp.subject_summary.partly_rated_label;
                }
                const chaps = subj.chapters || [];
                for (let c = 0; c < chaps.length; c++) {
                    if (chaps[c].chap_id === resp.chap_id) {
                        chaps[c] = resp.chapter;
                        break;
                    }
                }
            }
        }
    }

    function applyAuthoritativeConflictServerItem(itemScope, itemId, serverItem) {
        const found = findItemInTree(itemScope, itemId);
        if (!found || !serverItem) {
            return;
        }
        found.item.rating = serverItem.rating !== undefined ? serverItem.rating : null;
        found.item.is_rated = (found.item.rating !== null);
        found.item.rated_at = serverItem.rated_at || null;
        found.item.rated_date_label = serverItem.rated_date_label || null;
        if (serverItem.item_revision !== undefined) {
            found.item.item_revision = Number(serverItem.item_revision);
        }
        // Recompute chapter local counts cleanly if subtopic
        if (itemScope === 'subtopic' && found.chapter.subtopics_configured) {
            let ratedCnt = 0;
            found.chapter.subtopics.forEach(function (st) {
                if (st.rating !== null) {
                    ratedCnt++;
                }
            });
            const reqCnt = found.chapter.subtopics.length;
            found.chapter.rated_subtopics_count = ratedCnt;
            found.chapter.header_progress_label = ratedCnt + ' of ' + reqCnt + ' subtopics rated';
            if (ratedCnt === reqCnt && reqCnt > 0) {
                found.chapter.coverage_state = 'fully_rated';
                found.chapter.status_label = 'All ' + reqCnt + ' subtopics rated';
            } else if (ratedCnt > 0 || found.chapter.legacy_chapter_rating) {
                found.chapter.coverage_state = 'partially_rated';
                found.chapter.status_label = ratedCnt > 0
                    ? (ratedCnt + ' of ' + reqCnt + ' subtopics rated')
                    : ('Chapter rated ' + found.chapter.legacy_chapter_rating + ' · 0 of ' + reqCnt + ' subtopics rated');
            } else {
                found.chapter.coverage_state = 'unrated';
                found.chapter.status_label = 'Not rated';
            }
        }
    }

    // -------------------------------------------------------------------------
    // Server Requests (Rate, Clear, Undo, Evidence, Priorities, Schedule Task)
    // -------------------------------------------------------------------------

    async function apiFetch(path, options) {
        const opts = options || {};
        const headers = Object.assign({
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce
        }, opts.headers || {});
        if (opts.body && !headers['Content-Type']) {
            headers['Content-Type'] = 'application/json';
        }
        const url = path.startsWith('http') ? path : (restBaseUrl + path);
        const response = await window.fetch(url, {
            method: opts.method || 'GET',
            credentials: 'same-origin',
            headers: headers,
            body: opts.body
        });
        let data = null;
        try {
            data = await response.json();
        } catch (e) {
            data = null;
        }
        return { ok: response.ok, status: response.status, data: data };
    }

    function nextRequestSeq(key) {
        const next = (state.itemSeqCounters[key] || 0) + 1;
        state.itemSeqCounters[key] = next;
        return next;
    }

    function updateGlobalSaveIndicatorAfterResponse(justConfirmedSaved) {
        const savingKeys = Object.keys(state.pendingItems).filter(function (k) {
            return state.pendingItems[k] && state.pendingItems[k].status === 'saving';
        });
        const errorKeys = Object.keys(state.pendingItems).filter(function (k) {
            return state.pendingItems[k] && (state.pendingItems[k].status === 'failed' || state.pendingItems[k].status === 'conflict');
        });

        if (savingKeys.length > 0) {
            state.globalSaveState = 'saving';
            state.globalSaveText = 'Saving…';
        } else if (errorKeys.length > 0) {
            state.globalSaveState = 'error';
            state.globalSaveText = 'Couldn’t save this rating — Retry.';
        } else if (justConfirmedSaved) {
            state.globalSaveState = 'saved';
            state.globalSaveText = 'Saved to your workspace.';
        }
    }

    async function handleRateItem(itemScope, itemId, rating, existingRetryEntry, forceConflictOverwrite) {
        if (!canEdit) {
            return;
        }
        const found = findItemInTree(itemScope, itemId);
        if (!found) {
            return;
        }

        const key = makeItemKey(itemScope, itemId);
        // If clicking the already-confirmed rating with no pending failure, do nothing
        if (!existingRetryEntry && !forceConflictOverwrite && !state.pendingItems[key] && found.item.rating === rating) {
            return;
        }

        const reqSeq = nextRequestSeq(key);
        const actionId = (existingRetryEntry && !forceConflictOverwrite)
            ? existingRetryEntry.actionId
            : generateActionId('rs_rate');
        const expectedRevision = forceConflictOverwrite
            ? Number(found.item.item_revision)
            : (existingRetryEntry ? existingRetryEntry.expectedRevision : Number(found.item.item_revision));

        const payload = (existingRetryEntry && !forceConflictOverwrite)
            ? existingRetryEntry.payload
            : {
                action_id: actionId,
                item_scope: itemScope,
                item_id: String(itemId),
                rating: rating,
                expected_item_revision: expectedRevision,
                force_resolve_conflict: Boolean(forceConflictOverwrite)
            };

        state.pendingItems[key] = {
            status: 'saving',
            op: 'rate',
            itemScope: itemScope,
            itemId: String(itemId),
            chapId: found.chapter.chap_id,
            intendedRating: rating,
            previousRating: found.item.rating,
            previousRatedDate: found.item.rated_date_label,
            actionId: actionId,
            payload: payload,
            expectedRevision: expectedRevision,
            requestSeq: reqSeq,
            conflictServerItem: null,
            message: 'Saving…'
        };

        // If user explicitly rates the same item that was in Undo banner, dismiss superseded Undo banner
        if (state.undoBanner && state.undoBanner.itemScope === itemScope && String(state.undoBanner.itemId) === String(itemId)) {
            state.undoBanner = null;
        }

        updateGlobalSaveIndicatorAfterResponse(false);
        renderGlobalSavePill();
        renderMainChapterPanel();

        try {
            const res = await apiFetch('/rate', {
                method: 'POST',
                body: JSON.stringify(payload)
            });

            // Ignore out-of-order stale response if a newer request on this item was launched
            if (!state.pendingItems[key] || state.pendingItems[key].requestSeq !== reqSeq) {
                return;
            }

            if (res.ok && res.data && res.data.success) {
                delete state.pendingItems[key];
                applyServerMutationPayload(res.data);
                persistScopedRecoveryMap();
                updateGlobalSaveIndicatorAfterResponse(true);
                renderAll();
                return;
            }

            if (res.status === 409 && res.data && res.data.server_item) {
                applyAuthoritativeConflictServerItem(itemScope, itemId, res.data.server_item);
                state.pendingItems[key] = {
                    status: 'conflict',
                    op: 'rate',
                    itemScope: itemScope,
                    itemId: String(itemId),
                    chapId: found.chapter.chap_id,
                    intendedRating: rating,
                    previousRating: res.data.server_item.rating,
                    previousRatedDate: res.data.server_item.rated_date_label,
                    actionId: actionId,
                    payload: payload,
                    expectedRevision: expectedRevision,
                    requestSeq: reqSeq,
                    conflictServerItem: res.data.server_item,
                    message: res.data.message || 'A newer rating was saved in another tab. Choose which rating to keep.'
                };
                persistScopedRecoveryMap();
                updateGlobalSaveIndicatorAfterResponse(false);
                renderAll();
                return;
            }

            // Failed save: preserve exact actionId and payload for retry
            state.pendingItems[key].status = 'failed';
            state.pendingItems[key].message = 'Couldn’t save this rating — Retry.';
            persistScopedRecoveryMap();
            updateGlobalSaveIndicatorAfterResponse(false);
            renderAll();
        } catch (netErr) {
            if (!state.pendingItems[key] || state.pendingItems[key].requestSeq !== reqSeq) {
                return;
            }
            state.pendingItems[key].status = 'failed';
            state.pendingItems[key].message = 'Couldn’t save this rating — Retry.';
            persistScopedRecoveryMap();
            updateGlobalSaveIndicatorAfterResponse(false);
            renderAll();
        }
    }

    async function handleClearItem(itemScope, itemId, existingRetryEntry) {
        if (!canEdit) {
            return;
        }
        const found = findItemInTree(itemScope, itemId);
        if (!found) {
            return;
        }

        const key = makeItemKey(itemScope, itemId);
        const reqSeq = nextRequestSeq(key);
        const actionId = existingRetryEntry ? existingRetryEntry.actionId : generateActionId('rs_clear');
        const expectedRevision = existingRetryEntry ? existingRetryEntry.expectedRevision : Number(found.item.item_revision);
        const payload = existingRetryEntry
            ? existingRetryEntry.payload
            : {
                action_id: actionId,
                item_scope: itemScope,
                item_id: String(itemId),
                expected_item_revision: expectedRevision
            };

        const topicTitle = found.item.title || found.chapter.display_title;
        const previousRating = found.item.rating;

        state.pendingItems[key] = {
            status: 'saving',
            op: 'clear',
            itemScope: itemScope,
            itemId: String(itemId),
            chapId: found.chapter.chap_id,
            intendedRating: null,
            previousRating: previousRating,
            previousRatedDate: found.item.rated_date_label,
            actionId: actionId,
            payload: payload,
            expectedRevision: expectedRevision,
            requestSeq: reqSeq,
            conflictServerItem: null,
            message: 'Saving…'
        };

        updateGlobalSaveIndicatorAfterResponse(false);
        renderGlobalSavePill();
        renderMainChapterPanel();

        try {
            const res = await apiFetch('/clear', {
                method: 'POST',
                body: JSON.stringify(payload)
            });

            if (!state.pendingItems[key] || state.pendingItems[key].requestSeq !== reqSeq) {
                return;
            }

            if (res.ok && res.data && res.data.success) {
                delete state.pendingItems[key];
                applyServerMutationPayload(res.data);
                persistScopedRecoveryMap();

                const clearedFrom = res.data.cleared_rating || previousRating;
                if (clearedFrom) {
                    state.undoBanner = {
                        itemScope: itemScope,
                        itemId: String(itemId),
                        chapId: found.chapter.chap_id,
                        topicTitle: topicTitle,
                        restoredRating: clearedFrom,
                        expectedRevision: Number(res.data.undo_expected_revision || (res.data.item ? res.data.item.item_revision : 1)),
                        actionId: generateActionId('rs_undo'),
                        status: 'ready',
                        errorMessage: null
                    };
                }

                updateGlobalSaveIndicatorAfterResponse(true);
                renderAll();
                return;
            }

            if (res.status === 409 && res.data && res.data.server_item) {
                applyAuthoritativeConflictServerItem(itemScope, itemId, res.data.server_item);
                state.pendingItems[key] = {
                    status: 'conflict',
                    op: 'clear',
                    itemScope: itemScope,
                    itemId: String(itemId),
                    chapId: found.chapter.chap_id,
                    intendedRating: null,
                    previousRating: res.data.server_item.rating,
                    previousRatedDate: res.data.server_item.rated_date_label,
                    actionId: actionId,
                    payload: payload,
                    expectedRevision: expectedRevision,
                    requestSeq: reqSeq,
                    conflictServerItem: res.data.server_item,
                    message: res.data.message || 'This topic changed in another tab before clearing.'
                };
                persistScopedRecoveryMap();
                updateGlobalSaveIndicatorAfterResponse(false);
                renderAll();
                return;
            }

            state.pendingItems[key].status = 'failed';
            state.pendingItems[key].message = 'Couldn’t clear this rating — Retry.';
            persistScopedRecoveryMap();
            updateGlobalSaveIndicatorAfterResponse(false);
            renderAll();
        } catch (err) {
            if (!state.pendingItems[key] || state.pendingItems[key].requestSeq !== reqSeq) {
                return;
            }
            state.pendingItems[key].status = 'failed';
            state.pendingItems[key].message = 'Couldn’t clear this rating — Retry.';
            persistScopedRecoveryMap();
            updateGlobalSaveIndicatorAfterResponse(false);
            renderAll();
        }
    }

    async function handleUndoClear() {
        if (!canEdit || !state.undoBanner || state.undoBanner.status === 'saving') {
            return;
        }
        const undo = state.undoBanner;
        undo.status = 'saving';
        undo.errorMessage = null;
        renderUndoBanner();

        const payload = {
            action_id: undo.actionId,
            item_scope: undo.itemScope,
            item_id: String(undo.itemId),
            expected_item_revision: undo.expectedRevision,
            restore_rating: undo.restoredRating
        };

        try {
            const res = await apiFetch('/undo', {
                method: 'POST',
                body: JSON.stringify(payload)
            });

            if (res.ok && res.data && res.data.success) {
                applyServerMutationPayload(res.data);
                state.undoBanner = null;
                updateGlobalSaveIndicatorAfterResponse(true);
                renderAll();
                return;
            }

            if (res.status === 409 && res.data) {
                if (res.data.server_item) {
                    applyAuthoritativeConflictServerItem(undo.itemScope, undo.itemId, res.data.server_item);
                }
                undo.status = 'superseded';
                undo.errorMessage = res.data.message || 'Undo was skipped because a newer rating already exists on this topic.';
                renderAll();
                return;
            }

            undo.status = 'failed';
            undo.errorMessage = 'Couldn’t restore cleared rating — Retry Undo.';
            renderUndoBanner();
        } catch (err) {
            undo.status = 'failed';
            undo.errorMessage = 'Couldn’t restore cleared rating — Retry Undo.';
            renderUndoBanner();
        }
    }

    function handleRetryPendingItem(key) {
        const entry = state.pendingItems[key];
        if (!entry) {
            return;
        }
        if (entry.op === 'clear') {
            handleClearItem(entry.itemScope, entry.itemId, entry);
        } else {
            handleRateItem(entry.itemScope, entry.itemId, entry.intendedRating, entry, false);
        }
    }

    function handleKeepServerConflictValue(key) {
        delete state.pendingItems[key];
        persistScopedRecoveryMap();
        updateGlobalSaveIndicatorAfterResponse(false);
        if (countUnresolvedItems() === 0) {
            state.globalSaveState = 'saved';
            state.globalSaveText = 'Saved to your workspace.';
        }
        renderAll();
    }

    function handleApplyMyConflictValue(key) {
        const entry = state.pendingItems[key];
        if (!entry) {
            return;
        }
        if (entry.op === 'clear') {
            delete state.pendingItems[key];
            handleClearItem(entry.itemScope, entry.itemId, null);
        } else {
            handleRateItem(entry.itemScope, entry.itemId, entry.intendedRating, null, true);
        }
    }

    // -------------------------------------------------------------------------
    // Next-Unrated & Next-Chapter Focus Navigation (Zero Full-Page Reload)
    // -------------------------------------------------------------------------

    function computeNextNavigationTarget() {
        const activeChap = getActiveChapter();
        const activeSubj = getActiveSubject();
        if (!activeChap || !activeSubj) {
            return { kind: 'review_priorities', label: 'Review priorities', caption: 'All applicable topics reviewed' };
        }

        // 1. Check unrated items inside current chapter
        if (activeChap.subtopics_configured && Array.isArray(activeChap.subtopics)) {
            for (let i = 0; i < activeChap.subtopics.length; i++) {
                const sub = activeChap.subtopics[i];
                const pKey = makeItemKey('subtopic', sub.item_id);
                const effectiveRated = sub.rating !== null || (state.pendingItems[pKey] && state.pendingItems[pKey].intendedRating !== null);
                if (!effectiveRated) {
                    return {
                        kind: 'subtopic',
                        label: 'Next unrated subtopic',
                        caption: 'Next: ' + sub.title,
                        itemScope: 'subtopic',
                        itemId: sub.item_id,
                        chapId: activeChap.chap_id,
                        subjectKey: activeSubj.subject_key
                    };
                }
            }
        } else if (activeChap.chapter_item) {
            const pKey = makeItemKey('chapter', activeChap.chapter_item.item_id);
            const effectiveRated = activeChap.chapter_item.rating !== null || (state.pendingItems[pKey] && state.pendingItems[pKey].intendedRating !== null);
            if (!effectiveRated) {
                return {
                    kind: 'chapter_item',
                    label: 'Rate this chapter',
                    caption: 'Next: ' + activeChap.display_title,
                    itemScope: 'chapter',
                    itemId: activeChap.chapter_item.item_id,
                    chapId: activeChap.chap_id,
                    subjectKey: activeSubj.subject_key
                };
            }
        }

        // 2. Current chapter is fully rated -> look for next chapter with unrated/partial items in current subject, then other subjects
        const chapIdx = activeSubj.chapters.findIndex(function (c) { return c.chap_id === activeChap.chap_id; });
        for (let offset = 1; offset < activeSubj.chapters.length; offset++) {
            const cand = activeSubj.chapters[(chapIdx + offset) % activeSubj.chapters.length];
            if (cand.coverage_state !== 'fully_rated') {
                return {
                    kind: 'next_chapter',
                    label: 'Next chapter',
                    caption: 'Next: ' + cand.display_title,
                    chapId: cand.chap_id,
                    subjectKey: activeSubj.subject_key
                };
            }
        }

        // Check remaining subjects in syllabus order
        const subjIdx = state.subjects.findIndex(function (s) { return s.subject_key === activeSubj.subject_key; });
        for (let sOff = 1; sOff < state.subjects.length; sOff++) {
            const sCand = state.subjects[(subjIdx + sOff) % state.subjects.length];
            for (let c = 0; c < sCand.chapters.length; c++) {
                if (sCand.chapters[c].coverage_state !== 'fully_rated') {
                    return {
                        kind: 'next_chapter',
                        label: 'Next chapter',
                        caption: 'Next: ' + sCand.subject_name + ' · ' + sCand.chapters[c].display_title,
                        chapId: sCand.chapters[c].chap_id,
                        subjectKey: sCand.subject_key
                    };
                }
            }
        }

        // 3. Entire applicable syllabus is rated -> offer Review priorities
        return {
            kind: 'review_priorities',
            label: 'Review priorities',
            caption: 'All chapters in your syllabus are rated'
        };
    }

    function executeNextNavigation(triggerEl) {
        const target = computeNextNavigationTarget();
        if (target.kind === 'review_priorities') {
            openPrioritiesDrawer(triggerEl);
            return;
        }

        if (target.kind === 'next_chapter') {
            state.activeSubjectKey = target.subjectKey;
            state.activeChapId = target.chapId;
            state.chapterSearch = '';
            const searchInput = document.getElementById('cnmRsChapterSearch');
            if (searchInput) {
                searchInput.value = '';
            }
            renderAll();
            // Focus first unrated row's first rating button in the newly selected chapter
            window.requestAnimationFrame(function () {
                const newTarget = computeNextNavigationTarget();
                if (newTarget.itemId) {
                    focusAssessmentRow(newTarget.itemScope, newTarget.itemId);
                }
            });
            return;
        }

        if (target.itemId) {
            focusAssessmentRow(target.itemScope, target.itemId);
        }
    }

    function focusAssessmentRow(itemScope, itemId) {
        const selector = '[data-rs-row-key="' + cssEscape(makeItemKey(itemScope, itemId)) + '"]';
        const rows = document.querySelectorAll(selector);
        let visibleRow = null;
        for (let i = 0; i < rows.length; i++) {
            if (rows[i].offsetParent !== null) {
                visibleRow = rows[i];
                break;
            }
        }
        if (!visibleRow && rows.length > 0) {
            visibleRow = rows[0];
        }
        if (!visibleRow) {
            return;
        }
        visibleRow.classList.add('is-focus-highlighted');
        setTimeout(function () {
            visibleRow.classList.remove('is-focus-highlighted');
        }, 1600);

        if (typeof visibleRow.scrollIntoView === 'function') {
            visibleRow.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        const firstBtn = visibleRow.querySelector('button[data-rs-rate-btn]');
        if (firstBtn) {
            firstBtn.focus({ preventScroll: true });
        }
    }

    // -------------------------------------------------------------------------
    // Accessible Evidence Drawer & Read-Only Priorities Preview Drawer
    // -------------------------------------------------------------------------

    async function openEvidenceDrawer(itemScope, itemId, triggerEl) {
        state.evidenceDrawer.open = true;
        state.evidenceDrawer.loading = true;
        state.evidenceDrawer.error = null;
        state.evidenceDrawer.itemScope = itemScope;
        state.evidenceDrawer.itemId = String(itemId);
        state.evidenceDrawer.data = null;
        if (triggerEl) {
            state.evidenceDrawer.returnFocusEl = triggerEl;
        }
        renderEvidenceDrawer();

        const closeBtn = document.getElementById('cnmRsEvidenceCloseTop');
        if (closeBtn) {
            closeBtn.focus();
        }

        try {
            const qs = '?item_scope=' + encodeURIComponent(itemScope) + '&item_id=' + encodeURIComponent(String(itemId));
            const res = await apiFetch('/evidence' + qs, { method: 'GET' });
            if (res.ok && res.data && res.data.status === 'ok') {
                state.evidenceDrawer.loading = false;
                state.evidenceDrawer.data = res.data;
                state.evidenceDrawer.error = null;
            } else {
                state.evidenceDrawer.loading = false;
                state.evidenceDrawer.error = (res.data && res.data.error_message)
                    ? res.data.error_message
                    : 'Test evidence is temporarily unavailable. Please retry.';
            }
        } catch (err) {
            state.evidenceDrawer.loading = false;
            state.evidenceDrawer.error = 'Test evidence is temporarily unavailable. Please retry.';
        }
        renderEvidenceDrawer();
    }

    function closeEvidenceDrawer() {
        if (!state.evidenceDrawer.open) {
            return;
        }
        const returnEl = state.evidenceDrawer.returnFocusEl;
        state.evidenceDrawer.open = false;
        state.evidenceDrawer.loading = false;
        renderEvidenceDrawer();
        if (returnEl && typeof returnEl.focus === 'function' && document.contains(returnEl)) {
            returnEl.focus();
        }
    }

    async function retryInlineEvidenceReload() {
        try {
            const qs = '?subject=' + encodeURIComponent(state.activeSubjectKey) + '&chapter=' + encodeURIComponent(state.activeChapId || '');
            const res = await apiFetch(qs, { method: 'GET' });
            if (res.ok && res.data && res.data.status === 'ok') {
                state.subjects = res.data.subjects || state.subjects;
                state.coverageTotals = res.data.coverage_totals || state.coverageTotals;
                state.evidenceUnavailable = Boolean(res.data.evidence_unavailable);
                renderAll();
            }
        } catch (e) {
            // Keep retry UI visible
        }
    }

    async function openPrioritiesDrawer(triggerEl) {
        state.prioritiesDrawer.open = true;
        state.prioritiesDrawer.loading = true;
        state.prioritiesDrawer.error = null;
        state.prioritiesDrawer.data = null;
        if (triggerEl) {
            state.prioritiesDrawer.returnFocusEl = triggerEl;
        }
        renderPrioritiesDrawer();

        const closeBtn = document.getElementById('cnmRsPrioritiesCloseTop');
        if (closeBtn) {
            closeBtn.focus();
        }

        try {
            const res = await apiFetch('/priorities-preview', { method: 'GET' });
            if (res.ok && res.data && res.data.status === 'ok') {
                state.prioritiesDrawer.loading = false;
                state.prioritiesDrawer.data = res.data;
                state.prioritiesDrawer.error = null;
            } else {
                state.prioritiesDrawer.loading = false;
                state.prioritiesDrawer.error = (res.data && res.data.error_message)
                    ? res.data.error_message
                    : 'Suggested priorities could not be loaded right now. Your ratings are saved.';
            }
        } catch (err) {
            state.prioritiesDrawer.loading = false;
            state.prioritiesDrawer.error = 'Suggested priorities could not be loaded right now. Your ratings are saved.';
        }
        renderPrioritiesDrawer();
    }

    function closePrioritiesDrawer() {
        if (!state.prioritiesDrawer.open) {
            return;
        }
        const returnEl = state.prioritiesDrawer.returnFocusEl;
        state.prioritiesDrawer.open = false;
        state.prioritiesDrawer.loading = false;
        renderPrioritiesDrawer();
        if (returnEl && typeof returnEl.focus === 'function' && document.contains(returnEl)) {
            returnEl.focus();
        }
    }

    async function handleDeliberateAddToWeeklyPlan(itemIndex) {
        if (!canEdit || !state.prioritiesDrawer.data) {
            return;
        }
        const list = state.prioritiesDrawer.data.recommended_focus || [];
        const cand = list[itemIndex];
        if (!cand) {
            return;
        }
        const sKey = makeItemKey(cand.item_scope, cand.item_id);
        const existingSched = state.prioritiesDrawer.schedulingByKey[sKey];
        if (existingSched && (existingSched.status === 'saving' || existingSched.status === 'scheduled')) {
            return;
        }

        const actionId = (existingSched && existingSched.actionId)
            ? existingSched.actionId
            : generateActionId('rs_plan_add');
        const schedDate = state.prioritiesDrawer.data.scheduled_today_date || new Date().toISOString().slice(0, 10);

        state.prioritiesDrawer.schedulingByKey[sKey] = {
            status: 'saving',
            actionId: actionId,
            message: 'Adding to Weekly Plan…'
        };
        renderPrioritiesDrawerBody();

        const payload = {
            action_id: actionId,
            title: cand.topic_title + (cand.item_scope === 'subtopic' ? (' (' + cand.chapter_title + ')') : ''),
            subject: cand.subject_name,
            chapter: cand.raw_chapter || cand.chapter_title,
            task_type: cand.task_type || 'Study',
            date: schedDate,
            scheduled_date: schedDate,
            duration: 45,
            completion_criterion: cand.completion_criterion || 'Complete focused study block and verify understanding.',
            source: 'rank_snapshot_priority',
            priority_reason: cand.action_category + ' · Rating ' + cand.rating
        };

        try {
            const res = await apiFetch(restPlanUrl, {
                method: 'POST',
                body: JSON.stringify(payload)
            });
            if (res.ok && res.data && (res.data.success || res.data.task)) {
                cand.already_scheduled = true;
                state.prioritiesDrawer.schedulingByKey[sKey] = {
                    status: 'scheduled',
                    actionId: actionId,
                    message: 'Added to Weekly Plan'
                };
            } else {
                state.prioritiesDrawer.schedulingByKey[sKey] = {
                    status: 'failed',
                    actionId: actionId,
                    message: 'Couldn’t schedule — Retry'
                };
            }
        } catch (err) {
            state.prioritiesDrawer.schedulingByKey[sKey] = {
                status: 'failed',
                actionId: actionId,
                message: 'Couldn’t schedule — Retry'
            };
        }
        renderPrioritiesDrawerBody();
    }

    // -------------------------------------------------------------------------
    // Rendering
    // -------------------------------------------------------------------------

    function renderAll() {
        ensureValidActiveSelection();
        renderGlobalSavePill();
        renderSubjectNavigation();
        renderChapterNavigation();
        renderCoverageBox();
        renderRatingGuideState();
        renderMainChapterPanel();
        renderFooterStatus();
        renderUndoBanner();
        renderEvidenceDrawer();
        renderPrioritiesDrawer();
    }

    function renderGlobalSavePill() {
        const pill = document.getElementById('cnmRsGlobalSavePill');
        const textEl = document.getElementById('cnmRsGlobalSaveText');
        const retryBtn = document.getElementById('cnmRsGlobalRetryBtn');
        if (!pill || !textEl) {
            return;
        }

        pill.className = 'cnm-rs-save-pill cnm-rs-save-pill--' + state.globalSaveState;
        textEl.textContent = state.globalSaveText;

        if (retryBtn) {
            const failedKey = getFirstFailedItemKey();
            if (state.globalSaveState === 'error' && failedKey) {
                retryBtn.hidden = false;
                retryBtn.onclick = function () {
                    handleRetryPendingItem(failedKey);
                };
            } else {
                retryBtn.hidden = true;
            }
        }
    }

    function renderSubjectNavigation() {
        const tabsEl = document.getElementById('cnmRsSubjectTabs');
        const mobileSubjSelect = document.getElementById('cnmRsMobileSubjectSelect');

        if (tabsEl) {
            let html = '';
            state.subjects.forEach(function (subj) {
                const isSelected = subj.subject_key === state.activeSubjectKey;
                html += '<button type="button" role="tab"'
                    + ' class="cnm-rs-subject-tab cnm-rs-subject-tab--' + escAttr(subj.subject_key) + (isSelected ? ' is-active' : '') + '"'
                    + ' aria-selected="' + (isSelected ? 'true' : 'false') + '"'
                    + ' data-rs-subject-tab="' + escAttr(subj.subject_key) + '">'
                    + '<span class="cnm-rs-subject-tab__icon" aria-hidden="true">' + subjectIconSvg(subj.subject_key) + '</span>'
                    + '<span>' + escHtml(subj.subject_name) + '</span>'
                    + '<span class="cnm-rs-subject-tab__count">' + escHtml(String(subj.fully_rated_chapters) + '/' + String(subj.total_chapters)) + '</span>'
                    + '</button>';
            });
            tabsEl.innerHTML = html;
        }

        if (mobileSubjSelect) {
            let opts = '';
            state.subjects.forEach(function (subj) {
                const sel = subj.subject_key === state.activeSubjectKey ? ' selected' : '';
                opts += '<option value="' + escAttr(subj.subject_key) + '"' + sel + '>'
                    + escHtml(subj.subject_name + ' (' + subj.fully_rated_chapters + ' of ' + subj.total_chapters + ' fully rated)')
                    + '</option>';
            });
            mobileSubjSelect.innerHTML = opts;
        }
    }

    function renderChapterNavigation() {
        const activeSubj = getActiveSubject();
        const headingEl = document.getElementById('cnmRsChapterRailHeading');
        const listEl = document.getElementById('cnmRsChapterList');
        const mobileChapSelect = document.getElementById('cnmRsMobileChapterSelect');

        if (!activeSubj) {
            return;
        }
        if (headingEl) {
            headingEl.textContent = activeSubj.subject_name + ' chapters';
        }

        const query = state.chapterSearch.trim().toLowerCase();
        const chapters = activeSubj.chapters || [];

        if (listEl) {
            const filtered = chapters.filter(function (ch) {
                if (!query) {
                    return true;
                }
                return ch.display_title.toLowerCase().indexOf(query) !== -1
                    || ch.raw_title.toLowerCase().indexOf(query) !== -1
                    || ch.class_level.toLowerCase().indexOf(query) !== -1;
            });

            if (filtered.length === 0) {
                listEl.innerHTML = '<div class="cnm-rs-chapter-empty">No chapters match “' + escHtml(state.chapterSearch) + '”.</div>';
            } else {
                let html = '';
                filtered.forEach(function (ch) {
                    const isActive = ch.chap_id === state.activeChapId;
                    html += '<button type="button"'
                        + ' class="cnm-rs-chapter-item cnm-rs-chapter-item--' + escAttr(ch.coverage_state) + (isActive ? ' is-active' : '') + '"'
                        + ' data-rs-chap-btn="' + escAttr(ch.chap_id) + '"'
                        + (isActive ? ' aria-current="true"' : '') + '>'
                        + '<span class="cnm-rs-chapter-item__status-icon" aria-hidden="true">' + coverageStatusIconSvg(ch.coverage_state) + '</span>'
                        + '<span class="cnm-rs-chapter-item__body">'
                        + '<span class="cnm-rs-chapter-item__title">' + escHtml(ch.display_title) + '</span>'
                        + '<span class="cnm-rs-chapter-item__meta">' + escHtml(ch.status_label) + '</span>'
                        + '</span>'
                        + '<span class="cnm-rs-chapter-item__chevron" aria-hidden="true">&rsaquo;</span>'
                        + '</button>';
                });
                listEl.innerHTML = html;
                const activeBtn = listEl.querySelector('.cnm-rs-chapter-item.is-active');
                if (activeBtn) {
                    const itemTop = activeBtn.offsetTop - listEl.offsetTop;
                    const itemBottom = itemTop + activeBtn.offsetHeight;
                    if (itemBottom > listEl.scrollTop + listEl.clientHeight) {
                        listEl.scrollTop = Math.max(0, itemBottom - listEl.clientHeight + 12);
                    } else if (itemTop < listEl.scrollTop) {
                        listEl.scrollTop = Math.max(0, itemTop - 12);
                    }
                }
            }
        }

        if (mobileChapSelect) {
            let cOpts = '';
            chapters.forEach(function (ch) {
                const sel = ch.chap_id === state.activeChapId ? ' selected' : '';
                cOpts += '<option value="' + escAttr(ch.chap_id) + '"' + sel + '>'
                    + escHtml(ch.display_title + ' — ' + ch.status_label)
                    + '</option>';
            });
            mobileChapSelect.innerHTML = cOpts;
        }
    }

    function renderCoverageBox() {
        const activeSubj = getActiveSubject();
        const subjFullyEl = document.getElementById('cnmRsCoverageSubjectFully');
        const subjPartlyEl = document.getElementById('cnmRsCoverageSubjectPartly');
        const totalLineEl = document.getElementById('cnmRsCoverageOverallLine');

        if (activeSubj && subjFullyEl && subjPartlyEl) {
            subjFullyEl.textContent = activeSubj.fully_rated_label;
            subjPartlyEl.textContent = activeSubj.partly_rated_label;
        }
        if (totalLineEl && state.coverageTotals) {
            totalLineEl.textContent = 'Overall syllabus: '
                + (state.coverageTotals.fully_rated_label || '0 of 0 chapters fully rated')
                + ' · '
                + (state.coverageTotals.partly_rated_label || '0 partly rated');
        }
    }

    function renderRatingGuideState() {
        const toggleBtn = document.getElementById('cnmRsGuideToggle');
        const panelEl = document.getElementById('cnmRsGuidePanel');
        if (!toggleBtn || !panelEl) {
            return;
        }
        toggleBtn.setAttribute('aria-expanded', state.guideExpanded ? 'true' : 'false');
        panelEl.hidden = !state.guideExpanded;
    }

    function renderMainChapterPanel() {
        const activeSubj = getActiveSubject();
        const activeChap = getActiveChapter();
        const titleEl = document.getElementById('cnmRsActiveChapterTitle');
        const badgeWrap = document.getElementById('cnmRsActiveChapterBadges');
        const subCountEl = document.getElementById('cnmRsActiveChapterProgress');
        const nextBtn = document.getElementById('cnmRsNextUnratedBtn');
        const nextBtnLabel = document.getElementById('cnmRsNextUnratedBtnLabel');
        const nextCaption = document.getElementById('cnmRsNextUnratedCaption');
        const mobileNextBtnLabel = document.getElementById('cnmRsMobileNextUnratedBtnLabel');
        const mobileNextCaption = document.getElementById('cnmRsMobileNextUnratedCaption');
        const noticesEl = document.getElementById('cnmRsChapterNotices');
        const tableBodyEl = document.getElementById('cnmRsTableBody');
        const mobileCardsEl = document.getElementById('cnmRsMobileCards');

        if (!activeSubj || !activeChap) {
            return;
        }

        if (titleEl) {
            titleEl.textContent = activeChap.display_title;
        }
        if (badgeWrap) {
            badgeWrap.innerHTML = '<span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--' + escAttr(activeSubj.subject_key) + '">'
                + '<span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>'
                + '<span>' + escHtml(activeSubj.subject_name) + '</span>'
                + '</span>'
                + '<span class="cnm-rs-class-pill">' + escHtml(activeChap.class_level) + '</span>';
        }
        if (subCountEl) {
            subCountEl.textContent = activeChap.header_progress_label || '';
        }

        const nextTarget = computeNextNavigationTarget();
        if (nextBtnLabel) {
            nextBtnLabel.textContent = nextTarget.label;
        }
        if (nextCaption) {
            nextCaption.textContent = nextTarget.caption || '';
        }
        if (mobileNextBtnLabel) {
            mobileNextBtnLabel.textContent = nextTarget.label;
        }
        if (mobileNextCaption) {
            mobileNextCaption.textContent = nextTarget.caption || '';
        }
        if (nextBtn) {
            nextBtn.dataset.nextKind = nextTarget.kind;
        }

        // Chapter-level notices (Preserved legacy chapter grade notice OR honest "Subtopics not configured" banner)
        let noticesHtml = '';
        if (!canEdit) {
            noticesHtml += '<div class="cnm-rs-notice cnm-rs-notice--readonly">'
                + '<strong>Read-only view:</strong> Only the student can update or clear topic readiness ratings.'
                + '</div>';
        }
        if (activeChap.legacy_notice) {
            noticesHtml += '<div class="cnm-rs-notice cnm-rs-notice--legacy" data-rs-legacy-notice="1">'
                + '<strong>Preserved chapter-level grade (' + escHtml(activeChap.legacy_chapter_rating || '') + '):</strong> '
                + escHtml(activeChap.legacy_notice)
                + '</div>';
        }
        if (!activeChap.subtopics_configured) {
            noticesHtml += '<div class="cnm-rs-notice cnm-rs-notice--taxonomy-gap" data-rs-subtopics-unconfigured="1">'
                + '<strong>Subtopics not configured:</strong> Required subtopics have not been authored for '
                + escHtml(activeChap.display_title)
                + ' yet. Chapter-level readiness assessment remains available below without fabricated subtopics.'
                + '</div>';
        }
        if (noticesEl) {
            noticesEl.innerHTML = noticesHtml;
        }

        const rowsToRender = activeChap.subtopics_configured
            ? (activeChap.subtopics || [])
            : (activeChap.chapter_item ? [activeChap.chapter_item] : []);

        if (tableBodyEl) {
            tableBodyEl.innerHTML = rowsToRender.map(function (item) {
                return buildDesktopRowHtml(item);
            }).join('');
        }

        if (mobileCardsEl) {
            mobileCardsEl.innerHTML = rowsToRender.map(function (item) {
                return buildMobileCardHtml(item);
            }).join('');
        }
    }

    function buildRatingControlsAndStatusHtml(item, idPrefix) {
        const key = makeItemKey(item.item_scope, item.item_id);
        const pending = state.pendingItems[key] || null;
        const confirmedRating = item.rating; // null when unrated — NEVER defaults to N/A

        let btnsHtml = '<div class="cnm-rs-rating-group" role="group" aria-label="Readiness rating for ' + escAttr(item.title) + '">';
        RATING_ORDER.forEach(function (code) {
            const meta = RATING_META[code];
            const isConfirmedSelected = (!pending || pending.status === 'conflict') && confirmedRating === code;
            const isPendingIntended = pending && pending.op === 'rate' && pending.intendedRating === code;
            const isSelectedVisual = isConfirmedSelected || (isPendingIntended && pending.status !== 'conflict');
            const isUnsavedOutline = isPendingIntended && (pending.status === 'failed' || pending.status === 'conflict');

            let cls = 'cnm-rs-rate-btn cnm-rs-rate-btn--' + meta.tone;
            if (isConfirmedSelected) {
                cls += ' is-selected';
            } else if (isSelectedVisual && pending && pending.status === 'saving') {
                cls += ' is-saving-target';
            }
            if (isUnsavedOutline) {
                cls += ' is-unsaved-intended';
            }

            const disabledAttr = (!canEdit || (pending && pending.status === 'saving')) ? ' disabled' : '';
            btnsHtml += '<button type="button"'
                + ' class="' + cls + '"'
                + ' data-rs-rate-btn="' + escAttr(code) + '"'
                + ' data-rs-item-scope="' + escAttr(item.item_scope) + '"'
                + ' data-rs-item-id="' + escAttr(item.item_id) + '"'
                + ' aria-pressed="' + (isConfirmedSelected ? 'true' : 'false') + '"'
                + ' aria-label="Rate ' + escAttr(item.title) + ' as ' + escAttr(code) + '"'
                + disabledAttr + '>'
                + (isConfirmedSelected
                    ? '<span class="cnm-rs-rate-btn__check" aria-hidden="true">&#10003;</span>'
                    : (isUnsavedOutline ? '<span class="cnm-rs-rate-btn__unsaved-dot" aria-hidden="true">!</span>' : ''))
                + '<span class="cnm-rs-rate-btn__code">' + escHtml(code) + '</span>'
                + '</button>';
        });
        btnsHtml += '</div>';

        // Row status, date & Clear / Retry / Conflict controls (strictly inside row!)
        let statusHtml = '<div class="cnm-rs-row-status">';

        if (pending && pending.status === 'saving') {
            statusHtml += '<div class="cnm-rs-status-saving">Saving…</div>';
        } else if (pending && pending.status === 'failed') {
            const intendedLabel = pending.op === 'clear'
                ? 'Clear to Unrated'
                : ('Rating ' + pending.intendedRating);
            const prevLabel = confirmedRating
                ? ('Confirmed: ' + confirmedRating + (item.rated_date_label ? (' · ' + item.rated_date_label) : ''))
                : 'Confirmed: Unrated';
            statusHtml += '<div class="cnm-rs-unsaved-box" role="alert">'
                + '<div class="cnm-rs-unsaved-box__text">'
                + '<span class="cnm-rs-unsaved-badge">Unsaved: ' + escHtml(intendedLabel) + '</span> '
                + '<span class="cnm-rs-confirmed-prev">(' + escHtml(prevLabel) + ')</span>'
                + '<div class="cnm-rs-unsaved-err">' + escHtml(pending.message || 'Couldn’t save this rating — Retry.') + '</div>'
                + '</div>'
                + '<div class="cnm-rs-unsaved-box__actions">'
                + '<button type="button" class="cnm-rs-inline-action cnm-rs-inline-action--retry" data-rs-retry-key="' + escAttr(key) + '">Retry</button>'
                + '<button type="button" class="cnm-rs-inline-action cnm-rs-inline-action--discard" data-rs-discard-key="' + escAttr(key) + '">Discard</button>'
                + '</div>'
                + '</div>';
        } else if (pending && pending.status === 'conflict') {
            const srvRating = confirmedRating ? confirmedRating : 'Unrated';
            const myIntent = pending.op === 'clear' ? 'Unrated (clear)' : pending.intendedRating;
            statusHtml += '<div class="cnm-rs-conflict-box" role="alert">'
                + '<div class="cnm-rs-conflict-box__title">Newer rating found on server</div>'
                + '<div class="cnm-rs-conflict-box__detail">'
                + 'Current server value: <strong>' + escHtml(srvRating) + '</strong>'
                + (item.rated_date_label ? (' (' + escHtml(item.rated_date_label) + ')') : '')
                + ' &middot; Your unsaved choice: <strong>' + escHtml(String(myIntent)) + '</strong>'
                + '</div>'
                + '<div class="cnm-rs-conflict-box__actions">'
                + '<button type="button" class="cnm-rs-inline-action" data-rs-conflict-keep="' + escAttr(key) + '">Keep ' + escHtml(srvRating) + '</button>'
                + '<button type="button" class="cnm-rs-inline-action cnm-rs-inline-action--apply" data-rs-conflict-apply="' + escAttr(key) + '">Apply ' + escHtml(String(myIntent)) + '</button>'
                + '</div>'
                + '</div>';
        } else if (confirmedRating && RATING_META[confirmedRating]) {
            const rMeta = RATING_META[confirmedRating];
            statusHtml += '<div class="cnm-rs-confirmed-meta">'
                + '<span class="cnm-rs-confirmed-tag cnm-rs-confirmed-tag--' + rMeta.tone + '">' + escHtml(rMeta.shortLabel) + '</span>'
                + '<div class="cnm-rs-confirmed-date-row">'
                + '<span class="cnm-rs-rated-date">' + escHtml(item.rated_date_label || 'Rated') + '</span>'
                + (canEdit
                    ? ('<button type="button" class="cnm-rs-clear-btn"'
                        + ' data-rs-clear-btn="1"'
                        + ' data-rs-item-scope="' + escAttr(item.item_scope) + '"'
                        + ' data-rs-item-id="' + escAttr(item.item_id) + '"'
                        + ' aria-label="Clear rating for ' + escAttr(item.title) + '">Clear rating</button>')
                    : '')
                + '</div>'
                + '</div>';
        } else {
            statusHtml += '<div class="cnm-rs-unrated-label">Not rated</div>';
        }

        if (item.discrepancy_prompt) {
            statusHtml += '<div class="cnm-rs-discrepancy-note">' + escHtml(item.discrepancy_prompt) + '</div>';
        }

        statusHtml += '</div>';
        return btnsHtml + statusHtml;
    }

    function buildEvidenceCellHtml(item) {
        const ev = item.evidence || {};
        if (ev.unavailable || state.evidenceUnavailable) {
            return '<div class="cnm-rs-ev-unavailable">'
                + '<span>Test evidence unavailable</span>'
                + '<button type="button" class="cnm-rs-ev-retry-btn" data-rs-retry-inline-evidence="1">Retry</button>'
                + '</div>';
        }
        if (!ev.has_evidence) {
            return '<div class="cnm-rs-ev-empty">' + escHtml(ev.empty_label || 'No recorded evidence yet') + '</div>';
        }

        let html = '<div class="cnm-rs-ev-summary">';
        html += '<div class="cnm-rs-ev-primary">' + escHtml(ev.primary_line || '') + '</div>';
        if (ev.assisted_line) {
            html += '<div class="cnm-rs-ev-assisted">Separate assisted: ' + escHtml(ev.assisted_line) + '</div>';
        }
        if (ev.meta_line) {
            html += '<div class="cnm-rs-ev-meta">' + escHtml(ev.meta_line) + '</div>';
        }
        html += '<button type="button" class="cnm-rs-ev-open-btn"'
            + ' data-rs-open-evidence="1"'
            + ' data-rs-item-scope="' + escAttr(item.item_scope) + '"'
            + ' data-rs-item-id="' + escAttr(item.item_id) + '">'
            + '<span>' + escHtml(ev.view_label || 'View questions') + '</span>'
            + '<span aria-hidden="true">&rarr;</span>'
            + '</button>';
        html += '</div>';
        return html;
    }

    function buildDesktopRowHtml(item) {
        const rowKey = makeItemKey(item.item_scope, item.item_id);
        return '<tr class="cnm-rs-row" data-rs-row-key="' + escAttr(rowKey) + '">'
            + '<td class="cnm-rs-cell cnm-rs-cell--topic">'
            + '<div class="cnm-rs-topic-title">' + escHtml(item.title) + '</div>'
            + '</td>'
            + '<td class="cnm-rs-cell cnm-rs-cell--rating">'
            + buildRatingControlsAndStatusHtml(item, 'desk')
            + '</td>'
            + '<td class="cnm-rs-cell cnm-rs-cell--evidence">'
            + buildEvidenceCellHtml(item)
            + '</td>'
            + '</tr>';
    }

    function buildMobileCardHtml(item) {
        const rowKey = makeItemKey(item.item_scope, item.item_id);
        return '<article class="cnm-rs-mobile-card" data-rs-row-key="' + escAttr(rowKey) + '">'
            + '<h3 class="cnm-rs-mobile-card__title">' + escHtml(item.title) + '</h3>'
            + '<div class="cnm-rs-mobile-card__rating">'
            + buildRatingControlsAndStatusHtml(item, 'mob')
            + '</div>'
            + '<div class="cnm-rs-mobile-card__evidence">'
            + buildEvidenceCellHtml(item)
            + '</div>'
            + '</article>';
    }

    function renderFooterStatus() {
        const unsavedNotice = document.getElementById('cnmRsFooterUnsavedNotice');
        if (!unsavedNotice) {
            return;
        }
        const unresolved = countUnresolvedItems();
        if (unresolved > 0) {
            unsavedNotice.hidden = false;
            unsavedNotice.textContent = unresolved === 1
                ? '1 rating change is not yet saved to the server. It is preserved on this device until you retry or discard it.'
                : (String(unresolved) + ' rating changes are not yet saved to the server. They are preserved on this device until you retry or discard them.');
        } else {
            unsavedNotice.hidden = true;
            unsavedNotice.textContent = '';
        }
    }

    function renderUndoBanner() {
        const bar = document.getElementById('cnmRsUndoBar');
        const textEl = document.getElementById('cnmRsUndoText');
        const undoBtn = document.getElementById('cnmRsUndoActionBtn');
        if (!bar || !textEl || !undoBtn) {
            return;
        }

        if (!state.undoBanner) {
            bar.hidden = true;
            return;
        }

        bar.hidden = false;
        const u = state.undoBanner;

        if (u.status === 'saving') {
            textEl.textContent = 'Restoring rating ' + u.restoredRating + ' for ' + u.topicTitle + '…';
            undoBtn.hidden = false;
            undoBtn.disabled = true;
            undoBtn.textContent = 'Restoring…';
        } else if (u.status === 'failed') {
            textEl.textContent = u.errorMessage || 'Couldn’t restore cleared rating — Retry Undo.';
            undoBtn.hidden = false;
            undoBtn.disabled = false;
            undoBtn.textContent = 'Retry Undo';
        } else if (u.status === 'superseded') {
            textEl.textContent = u.errorMessage || 'Undo skipped: a newer rating already exists on this topic.';
            undoBtn.hidden = true;
        } else {
            textEl.textContent = 'Rating cleared (' + u.topicTitle + ')';
            undoBtn.hidden = false;
            undoBtn.disabled = false;
            undoBtn.textContent = 'Undo';
        }
    }

    function renderEvidenceDrawer() {
        const backdrop = document.getElementById('cnmRsEvidenceBackdrop');
        const drawer = document.getElementById('cnmRsEvidenceDrawer');
        const body = document.getElementById('cnmRsEvidenceBody');
        const titleEl = document.getElementById('cnmRsEvidenceTitle');
        if (!drawer || !backdrop || !body) {
            return;
        }

        if (!state.evidenceDrawer.open) {
            drawer.hidden = true;
            backdrop.hidden = true;
            return;
        }

        drawer.hidden = false;
        backdrop.hidden = false;

        if (state.evidenceDrawer.loading) {
            if (titleEl) {
                titleEl.textContent = 'Loading test evidence…';
            }
            body.innerHTML = '<div class="cnm-rs-drawer-loading">Loading authorised REINFORCE question evidence…</div>';
            return;
        }

        if (state.evidenceDrawer.error) {
            if (titleEl) {
                titleEl.textContent = 'Test evidence unavailable';
            }
            body.innerHTML = '<div class="cnm-rs-drawer-error" role="alert">'
                + '<p>' + escHtml(state.evidenceDrawer.error) + '</p>'
                + '<button type="button" class="cnm-rs-btn cnm-rs-btn--outline" id="cnmRsEvidenceRetryBtn">Retry loading evidence</button>'
                + '</div>';
            const rBtn = document.getElementById('cnmRsEvidenceRetryBtn');
            if (rBtn) {
                rBtn.onclick = function () {
                    openEvidenceDrawer(state.evidenceDrawer.itemScope, state.evidenceDrawer.itemId, null);
                };
            }
            return;
        }

        const d = state.evidenceDrawer.data;
        if (!d) {
            return;
        }

        if (titleEl) {
            titleEl.textContent = d.item_title || 'Test evidence';
        }

        let html = '<div class="cnm-rs-ev-drawer-meta">';
        if (d.latest_practice_name) {
            html += '<div class="cnm-rs-ev-drawer-practice">'
                + escHtml(d.latest_practice_name)
                + (d.latest_attempt_date ? (' &middot; ' + escHtml(d.latest_attempt_date)) : '')
                + '</div>';
        }
        if (d.summary) {
            html += '<div class="cnm-rs-ev-drawer-ind">' + escHtml(d.summary.independent_label || '') + '</div>';
            if (d.summary.assisted_note) {
                html += '<div class="cnm-rs-ev-drawer-ass">Separate assisted / solution-viewed: ' + escHtml(d.summary.assisted_note) + '</div>';
            }
        }
        if (d.self_rating) {
            html += '<div class="cnm-rs-ev-drawer-self">Your self-assessment: <strong>' + escHtml(d.self_rating) + '</strong>'
                + (d.self_rated_date ? (' &middot; ' + escHtml(d.self_rated_date)) : '')
                + ' (kept separate from test scores)</div>';
        }
        if (d.discrepancy_prompt) {
            html += '<div class="cnm-rs-notice cnm-rs-notice--legacy" style="margin-top:10px;">' + escHtml(d.discrepancy_prompt) + '</div>';
        }
        html += '</div>';

        if (!d.has_evidence || !Array.isArray(d.questions) || d.questions.length === 0) {
            html += '<div class="cnm-rs-drawer-empty">No recorded evidence yet for this topic.</div>';
        } else {
            html += '<div class="cnm-rs-ev-qtable-wrap">'
                + '<table class="cnm-rs-ev-qtable">'
                + '<thead><tr><th>Question</th><th>Classification</th><th>Result</th><th>Action</th></tr></thead>'
                + '<tbody>';
            d.questions.forEach(function (q) {
                let resBadgeCls = 'cnm-rs-qres--pending';
                if (q.attempt_status === 'completed') {
                    resBadgeCls = q.is_correct ? 'cnm-rs-qres--correct' : 'cnm-rs-qres--incorrect';
                }
                html += '<tr>'
                    + '<td><strong>' + escHtml(q.question_label) + '</strong>'
                    + (q.prompt_snippet ? ('<div class="cnm-rs-qsnippet">' + escHtml(q.prompt_snippet) + '</div>') : '')
                    + '</td>'
                    + '<td><span class="cnm-rs-qmode">' + escHtml(q.mode_label) + '</span></td>'
                    + '<td><span class="cnm-rs-qres ' + resBadgeCls + '">' + escHtml(q.result_label) + '</span></td>'
                    + '<td><a class="cnm-rs-qlink" href="' + escAttr(q.view_url) + '">View question &rarr;</a></td>'
                    + '</tr>';
            });
            html += '</tbody></table></div>';
        }

        html += '<div class="cnm-rs-ev-preserve-note">' + escHtml(d.preservation_note || 'Keeps your selected chapter, scroll position, and pending ratings.') + '</div>';
        body.innerHTML = html;
    }

    function renderPrioritiesDrawer() {
        const backdrop = document.getElementById('cnmRsPrioritiesBackdrop');
        const drawer = document.getElementById('cnmRsPrioritiesDrawer');
        if (!drawer || !backdrop) {
            return;
        }
        if (!state.prioritiesDrawer.open) {
            drawer.hidden = true;
            backdrop.hidden = true;
            return;
        }
        drawer.hidden = false;
        backdrop.hidden = false;
        renderPrioritiesDrawerBody();
    }

    function renderPrioritiesDrawerBody() {
        const body = document.getElementById('cnmRsPrioritiesBody');
        if (!body) {
            return;
        }

        if (state.prioritiesDrawer.loading) {
            body.innerHTML = '<div class="cnm-rs-drawer-loading">Building your read-only priorities preview from assessed topics…</div>';
            return;
        }

        if (state.prioritiesDrawer.error) {
            body.innerHTML = '<div class="cnm-rs-drawer-error" role="alert">'
                + '<p>' + escHtml(state.prioritiesDrawer.error) + '</p>'
                + '<button type="button" class="cnm-rs-btn cnm-rs-btn--outline" id="cnmRsPrioritiesRetryBtn">Retry preview</button>'
                + '</div>';
            const rBtn = document.getElementById('cnmRsPrioritiesRetryBtn');
            if (rBtn) {
                rBtn.onclick = function () {
                    openPrioritiesDrawer(null);
                };
            }
            return;
        }

        const d = state.prioritiesDrawer.data;
        if (!d) {
            return;
        }

        let html = '<div class="cnm-rs-prio-banners">';
        html += '<div class="cnm-rs-prio-note"><strong>Read-only preview:</strong> Opening this preview creates or reschedules zero tasks. '
            + escHtml(d.partial_assessment_note || 'Recommendations use assessed topics. Unrated topics remain unassessed.')
            + '</div>';
        html += '<div class="cnm-rs-prio-weightage-note">' + escHtml(d.weightage_model_note || '') + '</div>';
        if (d.deadline_context_note) {
            html += '<div class="cnm-rs-prio-deadline-note">' + escHtml(d.deadline_context_note) + '</div>';
        }
        html += '</div>';

        const focusList = Array.isArray(d.recommended_focus) ? d.recommended_focus : [];
        const maintList = Array.isArray(d.maintenance_reassessment) ? d.maintenance_reassessment : [];

        if (focusList.length === 0 && maintList.length === 0) {
            html += '<div class="cnm-rs-drawer-empty">'
                + 'Rate at least one topic or chapter (N/A, C, B, or A) to preview suggested priorities. Unrated topics remain unassessed.'
                + '</div>';
        } else {
            if (focusList.length > 0) {
                html += '<h3 class="cnm-rs-prio-section-title">Suggested next priorities</h3>';
                html += '<div class="cnm-rs-prio-list">';
                focusList.forEach(function (item, idx) {
                    const sKey = makeItemKey(item.item_scope, item.item_id);
                    const schedState = state.prioritiesDrawer.schedulingByKey[sKey] || null;
                    const tone = RATING_META[item.rating] ? RATING_META[item.rating].tone : 'na';

                    html += '<article class="cnm-rs-prio-card" data-rs-prio-card="' + escAttr(String(idx)) + '">'
                        + '<div class="cnm-rs-prio-card__top">'
                        + '<div class="cnm-rs-prio-card__badges">'
                        + '<span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--' + escAttr(item.subject_key) + '">'
                        + '<span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span><span>' + escHtml(item.subject_name) + '</span></span>'
                        + '<span class="cnm-rs-confirmed-tag cnm-rs-confirmed-tag--' + tone + '">Your rating: ' + escHtml(item.rating) + '</span>'
                        + '<span class="cnm-rs-prio-cat">' + escHtml(item.action_category) + '</span>'
                        + '</div>'
                        + '<span class="cnm-rs-prio-weight">' + escHtml(item.weightage_label) + '</span>'
                        + '</div>'
                        + '<h4 class="cnm-rs-prio-card__title">' + escHtml(item.topic_title) + '</h4>'
                        + '<div class="cnm-rs-prio-card__chap">Chapter: ' + escHtml(item.chapter_title) + '</div>'
                        + '<p class="cnm-rs-prio-card__action">' + escHtml(item.recommended_action) + '</p>';

                    if (item.deadline_note) {
                        html += '<div class="cnm-rs-prio-card__extra">' + escHtml(item.deadline_note) + '</div>';
                    }
                    if (item.prerequisite_note) {
                        html += '<div class="cnm-rs-prio-card__extra">' + escHtml(item.prerequisite_note) + '</div>';
                    }

                    html += '<div class="cnm-rs-prio-card__footer">';
                    if (item.already_scheduled || (schedState && schedState.status === 'scheduled')) {
                        html += '<span class="cnm-rs-prio-scheduled-pill">&#10003; Scheduled in this week’s plan</span>';
                    } else if (canEdit) {
                        const saving = schedState && schedState.status === 'saving';
                        const label = saving
                            ? 'Adding…'
                            : ((schedState && schedState.status === 'failed') ? 'Couldn’t add — Retry' : 'Add to today’s plan');
                        html += '<button type="button" class="cnm-rs-btn cnm-rs-btn--outline cnm-rs-btn--sm"'
                            + ' data-rs-prio-schedule="' + escAttr(String(idx)) + '"'
                            + (saving ? ' disabled' : '') + '>'
                            + escHtml(label)
                            + '</button>';
                    }
                    if (item.linked_lesson_url) {
                        html += '<a class="cnm-rs-qlink" href="' + escAttr(item.linked_lesson_url) + '">Open lesson &rarr;</a>';
                    }
                    html += '</div></article>';
                });
                html += '</div>';
            }

            if (maintList.length > 0) {
                html += '<h3 class="cnm-rs-prio-section-title" style="margin-top:20px;">Maintenance &amp; reassessment (Rated A)</h3>';
                html += '<div class="cnm-rs-prio-list">';
                maintList.forEach(function (m) {
                    html += '<div class="cnm-rs-prio-maint-row">'
                        + '<div><strong>' + escHtml(m.topic_title) + '</strong> <span class="cnm-rs-prio-maint-sub">(' + escHtml(m.subject_name + ' · ' + m.chapter_title) + ')</span></div>'
                        + '<div class="cnm-rs-prio-maint-note">' + escHtml(m.recommended_action) + '</div>'
                        + '</div>';
                });
                html += '</div>';
            }
        }

        body.innerHTML = html;
    }

    // -------------------------------------------------------------------------
    // Event Delegation & Keyboard Accessibility
    // -------------------------------------------------------------------------

    function bindStaticControls() {
        // Delegated clicks inside main shell
        document.addEventListener('click', function (ev) {
            const target = ev.target;
            if (!target || typeof target.closest !== 'function') {
                return;
            }

            const subjTab = target.closest('[data-rs-subject-tab]');
            if (subjTab) {
                const sKey = subjTab.getAttribute('data-rs-subject-tab');
                if (sKey && sKey !== state.activeSubjectKey) {
                    state.activeSubjectKey = sKey;
                    state.activeChapId = null;
                    state.chapterSearch = '';
                    const sIn = document.getElementById('cnmRsChapterSearch');
                    if (sIn) {
                        sIn.value = '';
                    }
                    ensureValidActiveSelection();
                    renderAll();
                }
                return;
            }

            const chapBtn = target.closest('[data-rs-chap-btn]');
            if (chapBtn) {
                const cId = chapBtn.getAttribute('data-rs-chap-btn');
                if (cId && cId !== state.activeChapId) {
                    state.activeChapId = cId;
                    renderAll();
                }
                return;
            }

            const rateBtn = target.closest('[data-rs-rate-btn]');
            if (rateBtn) {
                const code = rateBtn.getAttribute('data-rs-rate-btn');
                const scope = rateBtn.getAttribute('data-rs-item-scope');
                const id = rateBtn.getAttribute('data-rs-item-id');
                if (code && scope && id) {
                    handleRateItem(scope, id, code, null, false);
                }
                return;
            }

            const clearBtn = target.closest('[data-rs-clear-btn]');
            if (clearBtn) {
                const scope = clearBtn.getAttribute('data-rs-item-scope');
                const id = clearBtn.getAttribute('data-rs-item-id');
                if (scope && id) {
                    handleClearItem(scope, id, null);
                }
                return;
            }

            const retryInlineBtn = target.closest('[data-rs-retry-key]');
            if (retryInlineBtn) {
                handleRetryPendingItem(retryInlineBtn.getAttribute('data-rs-retry-key'));
                return;
            }

            const discardBtn = target.closest('[data-rs-discard-key]');
            if (discardBtn) {
                handleKeepServerConflictValue(discardBtn.getAttribute('data-rs-discard-key'));
                return;
            }

            const conflictKeepBtn = target.closest('[data-rs-conflict-keep]');
            if (conflictKeepBtn) {
                handleKeepServerConflictValue(conflictKeepBtn.getAttribute('data-rs-conflict-keep'));
                return;
            }

            const conflictApplyBtn = target.closest('[data-rs-conflict-apply]');
            if (conflictApplyBtn) {
                handleApplyMyConflictValue(conflictApplyBtn.getAttribute('data-rs-conflict-apply'));
                return;
            }

            const openEvBtn = target.closest('[data-rs-open-evidence]');
            if (openEvBtn) {
                openEvidenceDrawer(
                    openEvBtn.getAttribute('data-rs-item-scope'),
                    openEvBtn.getAttribute('data-rs-item-id'),
                    openEvBtn
                );
                return;
            }

            const retryEvInline = target.closest('[data-rs-retry-inline-evidence]');
            if (retryEvInline) {
                retryInlineEvidenceReload();
                return;
            }

            const schedBtn = target.closest('[data-rs-prio-schedule]');
            if (schedBtn) {
                handleDeliberateAddToWeeklyPlan(Number(schedBtn.getAttribute('data-rs-prio-schedule')));
                return;
            }
        });

        // Search input
        const searchInput = document.getElementById('cnmRsChapterSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                state.chapterSearch = searchInput.value || '';
                renderChapterNavigation();
            });
        }

        // Mobile subject & chapter selects
        const mobileSubjSelect = document.getElementById('cnmRsMobileSubjectSelect');
        if (mobileSubjSelect) {
            mobileSubjSelect.addEventListener('change', function () {
                state.activeSubjectKey = mobileSubjSelect.value;
                state.activeChapId = null;
                ensureValidActiveSelection();
                renderAll();
            });
        }

        const mobileChapSelect = document.getElementById('cnmRsMobileChapterSelect');
        if (mobileChapSelect) {
            mobileChapSelect.addEventListener('change', function () {
                state.activeChapId = mobileChapSelect.value;
                renderAll();
            });
        }

        // Collapsible rating guide
        const guideToggle = document.getElementById('cnmRsGuideToggle');
        if (guideToggle) {
            guideToggle.addEventListener('click', function () {
                state.guideExpanded = !state.guideExpanded;
                renderRatingGuideState();
            });
        }

        // Next unrated buttons (desktop & mobile)
        const nextBtn = document.getElementById('cnmRsNextUnratedBtn');
        if (nextBtn) {
            nextBtn.addEventListener('click', function () {
                executeNextNavigation(nextBtn);
            });
        }
        const mobileNextBtn = document.getElementById('cnmRsMobileNextUnratedBtn');
        if (mobileNextBtn) {
            mobileNextBtn.addEventListener('click', function () {
                executeNextNavigation(mobileNextBtn);
            });
        }

        // Review priorities primary CTAs
        const reviewBtn = document.getElementById('cnmRsReviewPrioritiesBtn');
        if (reviewBtn) {
            reviewBtn.addEventListener('click', function () {
                openPrioritiesDrawer(reviewBtn);
            });
        }

        // Continue later CTA (preserves unresolved recovery work and warns/explains if unsaved changes exist)
        const continueBtn = document.getElementById('cnmRsContinueLaterBtn');
        const unsavedModal = document.getElementById('cnmRsUnsavedLeaveModal');
        const unsavedStayBtn = document.getElementById('cnmRsUnsavedStayBtn');
        const unsavedLeaveBtn = document.getElementById('cnmRsUnsavedConfirmLeaveBtn');

        if (continueBtn) {
            continueBtn.addEventListener('click', function (ev) {
                persistScopedRecoveryMap();
                if (countUnresolvedItems() > 0 && unsavedModal) {
                    ev.preventDefault();
                    unsavedModal.hidden = false;
                    if (unsavedStayBtn) {
                        unsavedStayBtn.focus();
                    }
                }
            });
        }
        if (unsavedStayBtn && unsavedModal) {
            unsavedStayBtn.addEventListener('click', function () {
                unsavedModal.hidden = true;
                if (continueBtn) {
                    continueBtn.focus();
                }
            });
        }
        if (unsavedLeaveBtn) {
            unsavedLeaveBtn.addEventListener('click', function () {
                persistScopedRecoveryMap();
            });
        }

        // Undo bar buttons
        const undoActionBtn = document.getElementById('cnmRsUndoActionBtn');
        const undoDismissBtn = document.getElementById('cnmRsUndoDismissBtn');
        if (undoActionBtn) {
            undoActionBtn.addEventListener('click', function () {
                handleUndoClear();
            });
        }
        if (undoDismissBtn) {
            undoDismissBtn.addEventListener('click', function () {
                state.undoBanner = null;
                renderUndoBanner();
            });
        }

        // Evidence drawer close buttons & backdrop
        ['cnmRsEvidenceCloseTop', 'cnmRsEvidenceCloseBottom', 'cnmRsEvidenceBackdrop'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('click', closeEvidenceDrawer);
            }
        });

        // Priorities drawer close buttons & backdrop
        ['cnmRsPrioritiesCloseTop', 'cnmRsPrioritiesCloseBottom', 'cnmRsPrioritiesBackdrop'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                el.addEventListener('click', closePrioritiesDrawer);
            }
        });

        // Keyboard dismissal (Escape) & focus trap for open dialogs
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                if (unsavedModal && !unsavedModal.hidden) {
                    ev.preventDefault();
                    unsavedModal.hidden = true;
                    if (continueBtn) {
                        continueBtn.focus();
                    }
                    return;
                }
                if (state.evidenceDrawer.open) {
                    ev.preventDefault();
                    closeEvidenceDrawer();
                    return;
                }
                if (state.prioritiesDrawer.open) {
                    ev.preventDefault();
                    closePrioritiesDrawer();
                    return;
                }
            }

            if (ev.key === 'Tab') {
                if (state.evidenceDrawer.open) {
                    trapFocusInContainer(ev, document.getElementById('cnmRsEvidenceDrawer'));
                } else if (state.prioritiesDrawer.open) {
                    trapFocusInContainer(ev, document.getElementById('cnmRsPrioritiesDrawer'));
                }
            }
        });
    }

    function initMobileSidebarOnly() {
        const menuBtn = document.getElementById('cnmRhMenuBtn');
        const closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        const drawer = document.getElementById('cnmRhNavDrawer');
        const backdrop = document.getElementById('cnmRhBackdrop');
        const retryPageBtn = document.getElementById('cnmRsUnavailableRetryBtn');

        if (retryPageBtn) {
            retryPageBtn.addEventListener('click', function () {
                window.location.reload();
            });
        }

        if (!menuBtn || !drawer || !backdrop) {
            return;
        }

        function openNav() {
            drawer.classList.add('is-open');
            backdrop.classList.add('is-open');
            menuBtn.setAttribute('aria-expanded', 'true');
            if (closeBtn) {
                closeBtn.focus();
            }
        }
        function closeNav() {
            drawer.classList.remove('is-open');
            backdrop.classList.remove('is-open');
            menuBtn.setAttribute('aria-expanded', 'false');
            menuBtn.focus();
        }

        menuBtn.addEventListener('click', openNav);
        if (closeBtn) {
            closeBtn.addEventListener('click', closeNav);
        }
        backdrop.addEventListener('click', closeNav);
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && drawer.classList.contains('is-open')) {
                ev.preventDefault();
                closeNav();
            }
        });
    }

    function trapFocusInContainer(ev, container) {
        if (!container) {
            return;
        }
        const focusable = container.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
        const visible = Array.prototype.filter.call(focusable, function (el) {
            return !el.hidden && el.offsetParent !== null;
        });
        if (visible.length === 0) {
            return;
        }
        const first = visible[0];
        const last = visible[visible.length - 1];
        if (ev.shiftKey && document.activeElement === first) {
            ev.preventDefault();
            last.focus();
        } else if (!ev.shiftKey && document.activeElement === last) {
            ev.preventDefault();
            first.focus();
        }
    }

    // -------------------------------------------------------------------------
    // Formatting & Inline SVG Helpers
    // -------------------------------------------------------------------------

    function escHtml(str) {
        return String(str === null || str === undefined ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function escAttr(str) {
        return escHtml(str);
    }

    function cssEscape(str) {
        if (window.CSS && typeof window.CSS.escape === 'function') {
            return window.CSS.escape(str);
        }
        return String(str).replace(/["\\]/g, '\\$&');
    }

    function subjectIconSvg(subjectKey) {
        if (subjectKey === 'physics') {
            return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="2.2"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(30 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(-30 12 12)"/></svg>';
        }
        if (subjectKey === 'chemistry') {
            return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 2v6l-5.5 9.5A2 2 0 0 0 6.2 20h11.6a2 2 0 0 0 1.7-2.5L14 8V2"/><path d="M8.5 2h7"/><path d="M7 15h10"/></svg>';
        }
        if (subjectKey === 'biology') {
            return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3c3 4 7 4 10 8s-7 6-10 10"/><path d="M17 3c-3 4-7 4-10 8s7 6 10 10"/></svg>';
        }
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 4H6l6 8-6 8h12"/></svg>';
    }

    function coverageStatusIconSvg(stateCode) {
        if (stateCode === 'fully_rated') {
            return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" fill="#14532D" stroke="#4ADE80" stroke-width="2"/><path d="m8 12.2 2.6 2.6L16.2 9" stroke="#DCFCE7" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        }
        if (stateCode === 'partially_rated') {
            return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="#3B4F6B" stroke-width="2"/><path d="M12 2.5A9.5 9.5 0 1 1 3.8 16.8" stroke="#F2B84B" stroke-width="2.4" stroke-linecap="round"/></svg>';
        }
        return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.5" stroke="#64748B" stroke-width="1.8"/></svg>';
    }
})();
