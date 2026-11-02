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

        // Session workspace interactive state
        workspaceBottomTab: 'apply', // 'apply' | 'notes'
        isPlaying: false,
        currentPositionSeconds: 0,
        playbackRate: 1.0,
        captionsEnabled: false,
        playTimer: null,
        playbackSeq: 1,

        // Contextual timestamp drawers ('bookmark' | 'doubt' | null)
        activeContextTool: null,
        capturedTimestampSeconds: 0,
        contextActionId: null,
        bookmarkTitleInput: '',
        bookmarkNoteInput: '',
        doubtQuestionInput: '',
        contextSaveState: 'idle', // 'idle' | 'saving' | 'saved' | 'failed'
        contextErrorMsg: '',

        // Exercise draft & save state
        exerciseTaskSelect: '',
        exerciseActionText: '',
        exerciseProposedDuration: '',
        exerciseProposedDate: '',
        exerciseSaveState: 'idle', // 'idle' | 'unsaved' | 'saving' | 'saved' | 'failed'
        exerciseStatusMessage: '',
        exerciseLocalRecoverySaved: false,
        pendingExerciseActionId: null,
        pendingExercisePayloadKey: null,

        // Task change review modal
        reviewModalOpen: false,
        reviewComparison: null,
        reviewConflictBanner: '',
        reviewAcknowledgeRefreshed: false,
        reviewApplyState: 'idle', // 'idle' | 'applying' | 'failed'
        reviewApplyError: '',
        pendingApplyActionId: null,

        // Follow-up modal state
        followUpAppUid: (boot.workspace && boot.workspace.requested_followup_uid) || null,
        followUpOutcome: '', // Never preselect a positive answer!
        followUpChangeNote: '',
        followUpSelectedEvidence: [],
        followUpSaveState: 'idle', // 'idle' | 'saving' | 'saved' | 'failed'
        followUpErrorMsg: '',
        pendingFollowUpActionId: null,
        pendingFollowUpKey: null,

        // Stop method modal state
        stopModalAppUid: null,
        stopReasonInput: '',
        stopSaveState: 'idle',
        stopErrorMsg: '',
        pendingStopActionId: null,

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

    function getLocalRecoveryKey(sessionId) {
        return 'cnm_ss_recovery_v1_u' + state.studentId + '_s' + sessionId;
    }

    function tryWriteLocalRecovery(sessionId, draftObj) {
        if (!sessionId || !state.studentId) return false;
        try {
            window.localStorage.setItem(getLocalRecoveryKey(sessionId), JSON.stringify({
                student_id: state.studentId,
                session_id: sessionId,
                task_id: draftObj.task_id || '',
                action_text: draftObj.action_text || '',
                proposed_duration: draftObj.proposed_duration || '',
                proposed_date: draftObj.proposed_date || '',
                saved_at: new Date().toISOString(),
            }));
            return true;
        } catch (err) {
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

    // Hydrate session workspace state when opening or reloading a session
    function syncSessionWorkspaceState(sw) {
        if (!sw || !sw.session) return;
        const sess = sw.session;
        const app = sw.application || null;

        state.currentPositionSeconds = (sess.playback && Number(sess.playback.resume_position_seconds) > 0)
            ? Number(sess.playback.resume_position_seconds)
            : 0;
        state.isPlaying = false;
        stopPlaybackTimer();

        const serverTask = app && app.linked_task_id ? String(app.linked_task_id) : (
            app && app.proposed_task_change && app.proposed_task_change.create_new_task ? '__create_new__' : ''
        );
        const serverActionText = app && app.chosen_action_text ? String(app.chosen_action_text) : '';
        const serverDuration = app && app.proposed_task_change && app.proposed_task_change.proposed_duration_minutes
            ? String(app.proposed_task_change.proposed_duration_minutes)
            : '';
        const serverDate = (app && app.explicit_target_date)
            ? String(app.explicit_target_date)
            : (app && app.proposed_task_change && app.proposed_task_change.proposed_date ? String(app.proposed_task_change.proposed_date) : '');

        // Check scoped local recovery draft if newer or if server has no saved text yet
        const localRec = readLocalRecovery(sess.session_id);
        if (localRec && localRec.action_text && localRec.action_text !== serverActionText) {
            state.exerciseTaskSelect = localRec.task_id !== undefined ? String(localRec.task_id) : serverTask;
            state.exerciseActionText = String(localRec.action_text);
            state.exerciseProposedDuration = localRec.proposed_duration || serverDuration;
            state.exerciseProposedDate = localRec.proposed_date || serverDate;
            state.exerciseSaveState = 'unsaved';
            state.exerciseStatusMessage = 'Restored unsaved recovery draft';
            state.exerciseLocalRecoverySaved = true;
        } else {
            state.exerciseTaskSelect = serverTask;
            state.exerciseActionText = serverActionText;
            state.exerciseProposedDuration = serverDuration;
            state.exerciseProposedDate = serverDate;
            state.exerciseSaveState = app ? 'saved' : 'idle';
            state.exerciseStatusMessage = app
                ? (app.exercise_status === 'saved' ? 'Application saved' : 'Draft saved')
                : '';
            state.exerciseLocalRecoverySaved = false;
        }

        // Default task selection if student has not saved an application yet and tasks exist
        if (!app && !localRec && state.exerciseTaskSelect === '' && Array.isArray(sw.available_tasks) && sw.available_tasks.length > 0) {
            const exSpec = sess.exercise_spec || {};
            if (exSpec.supports_task_selector !== false) {
                state.exerciseTaskSelect = String(sw.available_tasks[0].task_id);
            }
        }
    }

    if (state.workspace && state.workspace.session_workspace) {
        syncSessionWorkspaceState(state.workspace.session_workspace);
    }

    // Initialize follow-up form if requested via URL
    function initFollowUpModalState(appUid) {
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });
        state.followUpAppUid = appUid;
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
    }

    function stopPlaybackTimer() {
        if (state.playTimer) {
            clearInterval(state.playTimer);
            state.playTimer = null;
        }
    }

    function startPlaybackTimer(durationSeconds, sessionId) {
        stopPlaybackTimer();
        state.playTimer = setInterval(function () {
            if (!state.isPlaying) return;
            const maxDur = Number(durationSeconds) > 0 ? Number(durationSeconds) : 600;
            state.currentPositionSeconds = Math.min(maxDur, state.currentPositionSeconds + state.playbackRate);
            updatePlayerDomTime(maxDur);
            if (state.currentPositionSeconds >= maxDur) {
                state.isPlaying = false;
                stopPlaybackTimer();
                sendPlaybackHeartbeat(sessionId, state.currentPositionSeconds, false);
                render();
            }
        }, 1000);
    }

    function updatePlayerDomTime(durationSeconds) {
        const scrubber = document.getElementById('cnmSsScrubber');
        const readout = document.getElementById('cnmSsTimeReadout');
        const askBtn = document.getElementById('cnmSsOpenDoubtBtn');
        if (scrubber) {
            scrubber.value = String(Math.floor(state.currentPositionSeconds));
        }
        if (readout) {
            readout.textContent = formatMmSs(state.currentPositionSeconds) + ' / ' + formatMmSs(durationSeconds);
        }
        if (askBtn && !state.activeContextTool) {
            askBtn.textContent = 'Ask about ' + formatMmSs(state.currentPositionSeconds);
        }
    }

    async function sendPlaybackHeartbeat(sessionId, positionSeconds, isSeeking) {
        if (!state.canEdit || !sessionId) return;
        state.playbackSeq += 1;
        const res = await apiRequest('/playback', 'POST', {
            session_id: Number(sessionId),
            position_seconds: Math.floor(Number(positionSeconds) || 0),
            is_seeking: !!isSeeking,
            event: isSeeking ? 'seek' : 'playback',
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
        const durationSec = Number(sess.duration_seconds) > 0 ? Number(sess.duration_seconds) : 480;
        const chapters = Array.isArray(sess.chapters) ? sess.chapters : [];
        const supplements = Array.isArray(sess.supplements) ? sess.supplements : [];
        const exSpec = sess.exercise_spec || {};
        const availableTasks = Array.isArray(sw.available_tasks) ? sw.available_tasks : [];
        const bookmarks = Array.isArray(sw.bookmarks) ? sw.bookmarks : [];
        const doubts = Array.isArray(sw.doubts) ? sw.doubts : [];
        const app = sw.application || null;
        const isMobileViewport = window.innerWidth <= 960;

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
            savePillHtml = `
                <span class="cnm-ss-save-status-pill is-failed" id="cnmSsSaveStatusPill">
                    Couldn’t save &middot; ${state.exerciseLocalRecoverySaved ? 'Saved in browser recovery' : 'Input preserved'}
                </span>
            `;
        } else if (state.exerciseSaveState === 'unsaved') {
            savePillHtml = `<span class="cnm-ss-save-status-pill is-unsaved" id="cnmSsSaveStatusPill">${escapeHtml(state.exerciseStatusMessage || 'Unsaved changes')}</span>`;
        }

        const hasTaskSelected = state.exerciseTaskSelect !== '' && state.exerciseTaskSelect !== '__none__';

        return `
            <button type="button" class="cnm-ss-back-link" id="cnmSsBackToHomeBtn" data-ss-action="back-to-home">
                &larr; Strategy Sessions
            </button>

            <div class="cnm-ss-page-header">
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

            <div class="cnm-ss-workspace-top-grid">
                <!-- Left/Top: True 16:9 Teaching Stage + External Controls -->
                <div class="cnm-ss-player-column" id="cnmSsPlayerColumn">
                    <div class="cnm-ss-video-stage" id="cnmSsVideoStage">
                        ${!sw.media_available ? `
                            <div class="cnm-ss-stage-slide" id="cnmSsMediaUnavailableBanner" style="border-color:#F2B84B;">
                                <div class="cnm-ss-stage-slide-eyebrow">VIDEO STREAM STATUS</div>
                                <div class="cnm-ss-stage-slide-title">Media stream unavailable</div>
                                <p class="cnm-ss-card-copy" style="margin-bottom:12px;">
                                    ${escapeHtml(sw.media_unavailable_notice || 'Video stream is currently unavailable. You can still review the outline and complete the exercise below.')}
                                </p>
                                ${renderProportionalCapacityBar(stageCap)}
                            </div>
                        ` : `
                            <div class="cnm-ss-stage-slide" id="cnmSsTeachingStageSlide">
                                <div class="cnm-ss-stage-slide-eyebrow">${escapeHtml(sess.category || 'STRATEGY METHOD')}</div>
                                <div class="cnm-ss-stage-slide-title">${escapeHtml(sess.title)}</div>
                                <p class="cnm-ss-card-copy" style="margin-bottom:12px;">${escapeHtml(sess.learning_outcome || '')}</p>
                                ${renderProportionalCapacityBar(stageCap)}
                                ${sess.captions_available && state.captionsEnabled ? `
                                    <div class="cnm-ss-caption-banner" id="cnmSsCaptionBanner">
                                        [Captions] Break one heavy chapter into a focused 25-minute first step before scheduling the rest of your week.
                                    </div>
                                ` : ''}
                            </div>
                        `}
                    </div>

                    <!-- Controls strictly outside the 16:9 teaching stage -->
                    <div class="cnm-ss-player-controls" id="cnmSsPlayerControls" role="region" aria-label="Session playback controls">
                        <div class="cnm-ss-scrubber-row">
                            <input type="range"
                                   id="cnmSsScrubber"
                                   class="cnm-ss-scrubber"
                                   min="0"
                                   max="${durationSec}"
                                   step="1"
                                   aria-label="Seek video timeline"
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
                                        data-ss-action="toggle-play">
                                    ${state.isPlaying ? 'Pause' : 'Play'}
                                </button>
                                <select id="cnmSsSpeedSelect"
                                        class="cnm-ss-ctrl-select"
                                        aria-label="Playback speed">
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

                    ${state.isParentView ? `
                        <div class="cnm-ss-method-action-box">
                            Parent read-only view: student exercise drafts and personal reflections are private unless explicitly shared.
                        </div>
                    ` : `
                        ${exSpec.supports_task_selector !== false ? `
                            <div class="cnm-ss-field-group">
                                <label class="cnm-ss-label" for="cnmSsTaskSelect">Task from your plan</label>
                                <select id="cnmSsTaskSelect" class="cnm-ss-select">
                                    <option value="__none__" ${state.exerciseTaskSelect === '__none__' || state.exerciseTaskSelect === '' ? 'selected' : ''}>
                                        No linked planner task (save method without scheduling)
                                    </option>
                                    ${availableTasks.map(function (t) {
                                        const isSel = String(state.exerciseTaskSelect) === String(t.task_id);
                                        return `<option value="${escapeHtml(t.task_id)}" ${isSel ? 'selected' : ''}>${escapeHtml(t.display_label)}</option>`;
                                    }).join('')}
                                    ${(exSpec.application_mode === 'edit_or_create_task' || exSpec.application_mode === 'create_task') ? `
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
                    ${state.contextErrorMsg ? `<p class="cnm-ss-card-copy" style="color:#F87171; margin-bottom:10px;">${escapeHtml(state.contextErrorMsg)}</p>` : ''}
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
                ${state.contextErrorMsg ? `<p class="cnm-ss-card-copy" style="color:#F87171; margin-bottom:10px;">${escapeHtml(state.contextErrorMsg)}</p>` : ''}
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
                                <div class="cnm-ss-card-title" style="font-size:15px;">${escapeHtml(prop.action_step || prop.title || '')}</div>
                                <p class="cnm-ss-card-copy" style="margin-top:6px;">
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
                        <p class="cnm-ss-card-copy" style="color:#F87171; margin-bottom:12px;" role="alert">${escapeHtml(state.reviewApplyError)}</p>
                    ` : ''}

                    <div class="cnm-ss-exercise-btn-group">
                        ${comp.task_available ? `
                            <button type="button"
                                    class="cnm-ss-btn cnm-ss-btn-primary"
                                    id="cnmSsConfirmTaskChangeBtn"
                                    ${state.reviewApplyState === 'applying' ? 'disabled' : ''}
                                    data-ss-action="confirm-task-change">
                                ${state.reviewApplyState === 'applying' ? 'Applying to plan...' : 'Confirm task change'}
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
        if (hasSessionWorkspace) {
            appRoot.innerHTML = renderSessionWorkspaceView();
        } else if (state.activeTab === 'methods') {
            appRoot.innerHTML = renderMethodsTryingView();
        } else {
            appRoot.innerHTML = renderHomeView();
        }

        bindLiveInputs();
    }

    function bindLiveInputs() {
        const searchInput = document.getElementById('cnmSsSearchInput');
        if (searchInput) {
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
        if (scrubber) {
            scrubber.addEventListener('change', function (e) {
                const newPos = Math.max(0, Number(e.target.value || 0));
                state.currentPositionSeconds = newPos;
                const sw = state.workspace && state.workspace.session_workspace;
                const sess = sw && sw.session;
                if (sess) {
                    updatePlayerDomTime(sess.duration_seconds || 480);
                    sendPlaybackHeartbeat(sess.session_id, newPos, true);
                }
            });
        }

        const speedSelect = document.getElementById('cnmSsSpeedSelect');
        if (speedSelect) {
            speedSelect.addEventListener('change', function (e) {
                state.playbackRate = Number(e.target.value || 1.0);
            });
        }

        const taskSelect = document.getElementById('cnmSsTaskSelect');
        if (taskSelect) {
            taskSelect.addEventListener('change', function (e) {
                state.exerciseTaskSelect = e.target.value;
                state.exerciseSaveState = 'unsaved';
                state.exerciseStatusMessage = 'Unsaved changes';
                state.pendingExerciseActionId = null;
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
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
                state.pendingExerciseActionId = null;
                const sw = state.workspace && state.workspace.session_workspace;
                if (sw && sw.session) {
                    state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sw.session.session_id, {
                        task_id: state.exerciseTaskSelect,
                        action_text: state.exerciseActionText,
                    });
                }
                const wrap = document.getElementById('cnmSsSaveStatusWrap');
                if (wrap) {
                    wrap.innerHTML = `<span class="cnm-ss-save-status-pill is-unsaved" id="cnmSsSaveStatusPill">Unsaved changes</span>`;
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
                state.pendingFollowUpActionId = null;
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
                state.pendingFollowUpActionId = null;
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

    async function handleSaveExercise(saveMode, isRetry) {
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.session) return null;
        const sess = sw.session;
        const app = sw.application || null;

        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const createNewTask = state.exerciseTaskSelect === '__create_new__';

        const payloadKey = JSON.stringify({
            s: sess.session_id,
            m: saveMode,
            t: linkedTaskId,
            c: createNewTask,
            a: state.exerciseActionText.trim(),
        });

        if (!isRetry || !state.pendingExerciseActionId || state.pendingExercisePayloadKey !== payloadKey) {
            state.pendingExerciseActionId = generateActionId('ss_ex');
            state.pendingExercisePayloadKey = payloadKey;
        }

        state.exerciseSaveState = 'saving';
        render();

        const res = await apiRequest('/exercise/save', 'POST', {
            session_id: Number(sess.session_id),
            application_uid: app ? app.application_uid : null,
            action_id: state.pendingExerciseActionId,
            save_mode: saveMode,
            chosen_action_text: state.exerciseActionText,
            linked_task_id: linkedTaskId,
            expected_version: app ? Number(app.version) : null,
            proposed_task_change: {
                mode: createNewTask ? 'create_task' : (linkedTaskId ? 'edit_task' : 'none'),
                create_new_task: createNewTask,
            },
        });

        if (res.ok && res.data && res.data.application) {
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            } else {
                state.workspace.session_workspace.application = res.data.application;
                state.workspace.session_workspace.task_comparison = res.data.task_comparison || null;
            }
            clearLocalRecovery(sess.session_id);
            state.exerciseSaveState = 'saved';
            state.exerciseStatusMessage = saveMode === 'saved' ? 'Application saved' : 'Draft saved';
            state.exerciseLocalRecoverySaved = false;
            render();
            return res.data;
        }

        // Handle 409 concurrent version conflict
        if (res.httpStatus === 409 && res.data && res.data.application) {
            state.workspace.session_workspace.application = res.data.application;
            state.exerciseSaveState = 'failed';
            state.exerciseStatusMessage = res.data.error || 'Updated in another tab';
            render();
            return null;
        }

        state.exerciseLocalRecoverySaved = tryWriteLocalRecovery(sess.session_id, {
            task_id: state.exerciseTaskSelect,
            action_text: state.exerciseActionText,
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

        // Persist the exercise/application before reviewing or leaving workspace (Section 6)
        const savedData = await handleSaveExercise('saved', false);
        if (!savedData) return;

        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const createNewTask = state.exerciseTaskSelect === '__create_new__';

        const prevRes = await apiRequest('/exercise/preview-task-change', 'POST', {
            session_id: Number(sw.session.session_id),
            application_uid: savedData.application ? savedData.application.application_uid : null,
            linked_task_id: linkedTaskId,
            chosen_action_text: state.exerciseActionText,
            proposed_task_change: {
                mode: createNewTask ? 'create_task' : 'edit_task',
                create_new_task: createNewTask,
            },
        });

        if (prevRes.ok && prevRes.data && prevRes.data.task_comparison) {
            state.reviewComparison = prevRes.data.task_comparison;
            state.reviewModalOpen = true;
            state.reviewConflictBanner = '';
            state.reviewAcknowledgeRefreshed = false;
            state.reviewApplyState = 'idle';
            state.reviewApplyError = '';
            state.pendingApplyActionId = null;
            render();
        }
    }

    async function handleConfirmTaskChange() {
        const sw = state.workspace && state.workspace.session_workspace;
        if (!sw || !sw.session || !state.reviewComparison) return;
        const app = sw.application || null;

        if (!state.pendingApplyActionId) {
            state.pendingApplyActionId = generateActionId('ss_apply');
        }

        state.reviewApplyState = 'applying';
        state.reviewApplyError = '';
        render();

        const linkedTaskId = (state.exerciseTaskSelect && state.exerciseTaskSelect !== '__none__' && state.exerciseTaskSelect !== '__create_new__')
            ? state.exerciseTaskSelect
            : null;
        const createNewTask = state.exerciseTaskSelect === '__create_new__';

        const res = await apiRequest('/exercise/apply-task-change', 'POST', {
            confirmed: true,
            session_id: Number(sw.session.session_id),
            application_uid: app ? app.application_uid : null,
            action_id: state.pendingApplyActionId,
            linked_task_id: linkedTaskId,
            chosen_action_text: state.exerciseActionText,
            expected_version: app ? Number(app.version) : null,
            expected_planner_revision: state.reviewComparison.planner_revision,
            acknowledge_refreshed_task: state.reviewAcknowledgeRefreshed,
            proposed_task_change: {
                mode: createNewTask ? 'create_task' : 'edit_task',
                create_new_task: createNewTask,
            },
        });

        if (res.ok && res.data && res.data.application) {
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            } else {
                state.workspace.session_workspace.application = res.data.application;
            }
            state.reviewModalOpen = false;
            state.reviewComparison = null;
            state.reviewApplyState = 'idle';
            state.pendingApplyActionId = null;
            state.exerciseSaveState = 'saved';
            state.exerciseStatusMessage = 'Task change applied to your plan';
            render();
            return;
        }

        if (res.httpStatus === 409 && res.data) {
            if (res.data.refreshed_comparison) {
                state.reviewComparison = res.data.refreshed_comparison;
                state.reviewConflictBanner = res.data.error || 'Your planner changed since this preview was generated. Review the refreshed details below.';
                state.reviewAcknowledgeRefreshed = true;
                state.pendingApplyActionId = null;
            } else {
                state.reviewApplyError = res.data.error || 'Conflict while applying task change.';
            }
            state.reviewApplyState = 'idle';
            render();
            return;
        }

        state.reviewApplyState = 'failed';
        state.reviewApplyError = (res.data && res.data.error) || 'Could not apply task change right now. You can retry safely.';
        render();
    }

    async function handleMarkMethodTried(appUid) {
        if (!appUid) return;
        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === appUid; });

        const res = await apiRequest('/application/mark-tried', 'POST', {
            application_uid: appUid,
            action_id: generateActionId('ss_tried'),
            expected_version: found ? Number(found.version) : null,
        });

        if (res.ok && res.data && res.data.workspace) {
            state.workspace = res.data.workspace;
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

        const allApps = getAllApplications();
        const found = allApps.find(function (a) { return a.application_uid === state.followUpAppUid; });

        const payloadKey = JSON.stringify({
            u: state.followUpAppUid,
            o: state.followUpOutcome,
            n: state.followUpChangeNote.trim(),
            e: state.followUpSelectedEvidence,
        });

        if (!state.pendingFollowUpActionId || state.pendingFollowUpKey !== payloadKey) {
            state.pendingFollowUpActionId = generateActionId('ss_fu');
            state.pendingFollowUpKey = payloadKey;
        }

        state.followUpSaveState = 'saving';
        state.followUpErrorMsg = '';
        render();

        const res = await apiRequest('/application/follow-up', 'POST', {
            application_uid: state.followUpAppUid,
            action_id: state.pendingFollowUpActionId,
            feedback_outcome: state.followUpOutcome,
            follow_up_change_note: state.followUpChangeNote,
            linked_evidence: state.followUpSelectedEvidence,
            expected_version: found ? Number(found.version) : null,
        });

        if (res.ok && res.data) {
            if (res.data.workspace) {
                state.workspace = res.data.workspace;
            }
            state.followUpAppUid = null;
            state.followUpSaveState = 'idle';
            state.followUpErrorMsg = '';
            state.pendingFollowUpActionId = null;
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
        if (!state.pendingStopActionId) {
            state.pendingStopActionId = generateActionId('ss_stop');
        }

        const res = await apiRequest('/application/stop', 'POST', {
            application_uid: state.stopModalAppUid,
            action_id: state.pendingStopActionId,
            stopped_reason: state.stopReasonInput,
        });

        if (res.ok && res.data) {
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
            stopPlaybackTimer();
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
            if (!sess) return;
            state.isPlaying = !state.isPlaying;
            if (state.isPlaying) {
                startPlaybackTimer(sess.duration_seconds || 480, sess.session_id);
            } else {
                stopPlaybackTimer();
                await sendPlaybackHeartbeat(sess.session_id, state.currentPositionSeconds, false);
            }
            render();
            return;
        }

        if (action === 'toggle-captions') {
            e.preventDefault();
            state.captionsEnabled = !state.captionsEnabled;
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
            if (sess) {
                await sendPlaybackHeartbeat(sess.session_id, ts, true);
            }
            render();
            return;
        }

        if (action === 'open-context-tool') {
            e.preventDefault();
            const tool = target.getAttribute('data-tool');
            // Capture the exact timestamp when the interaction opens and preserve it across retries (Section 5)
            state.activeContextTool = tool;
            state.capturedTimestampSeconds = Math.floor(state.currentPositionSeconds);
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
            if (!state.contextActionId) state.contextActionId = generateActionId('ss_bm');
            state.contextSaveState = 'saving';
            state.contextErrorMsg = '';
            const res = await apiRequest('/bookmark', 'POST', {
                session_id: sid,
                action_id: state.contextActionId,
                captured_timestamp_seconds: state.capturedTimestampSeconds,
                title: state.bookmarkTitleInput,
                note: state.bookmarkNoteInput,
            });
            if (res.ok && res.data && res.data.bookmark) {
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
            if (!state.contextActionId) state.contextActionId = generateActionId('ss_dt');
            state.contextSaveState = 'saving';
            state.contextErrorMsg = '';
            const res = await apiRequest('/doubt', 'POST', {
                session_id: sid,
                action_id: state.contextActionId,
                captured_timestamp_seconds: state.capturedTimestampSeconds,
                content: state.doubtQuestionInput,
            });
            if (res.ok && res.data && res.data.doubt) {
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
            await handleConfirmTaskChange();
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
