/**
 * REFOCUS Progress & Wins v1 Frontend Controller
 *
 * Canonical Route: /dashboard/refocus/progress-wins
 * REST Base: /wp-json/cnm/v1/refocus/progress-wins
 */
(function () {
    'use strict';

    const bootScript = document.getElementById('cnmProgressWinsBootData');
    const shellEl = document.getElementById('cnmPwShell');
    if (!bootScript || !shellEl) {
        return;
    }

    let bootData = {};
    try {
        bootData = JSON.parse(bootScript.textContent || '{}');
    } catch (err) {
        console.error('Failed to parse Progress & Wins boot data:', err);
        return;
    }

    const studentId = Number(bootData.student_id || shellEl.dataset.studentId || 0);
    const canEdit = Boolean(bootData.can_edit);
    const isParentView = Boolean(bootData.is_parent_view);
    const restBaseUrl = String(bootData.rest_base_url || shellEl.dataset.restBaseUrl || '').replace(/\/+$/, '');
    let restNonce = String(bootData.rest_nonce || shellEl.dataset.restNonce || '');
    const basePageUrl = String(bootData.base_page_url || shellEl.dataset.basePageUrl || window.location.pathname);
    const loginUrl = String(bootData.login_url || shellEl.dataset.loginUrl || '/wp-login.php');

    if (typeof window !== 'undefined') {
        window.__cnmPwTestSetNonce = function (n) {
            restNonce = String(n);
        };
        window.__cnmPwTestGetNonce = function () {
            return restNonce;
        };
        window.__cnmPwTestGetState = function () {
            return {
                isMutating: Boolean(state.isMutating),
                hasPendingRecovery: Boolean(state.pendingRecovery),
                pendingActionId: state.pendingRecovery ? state.pendingRecovery.action_id : null,
                authExpired: Boolean(state.pendingRecovery && state.pendingRecovery.auth_expired)
            };
        };
    }

    const STORAGE_KEY = `cnm_pw_pending_op_v1_u${studentId}`;

    const state = {
        workspace: bootData.workspace || null,
        activeTab: (bootData.workspace && bootData.workspace.active_tab) ? bootData.workspace.active_tab : 'overview',
        howCountedOpen: false,
        supportingMissionsOpen: false,
        openCardMenuWinId: null,
        mobileActionSheetWinId: null,
        openPrivateNoteEditors: {},
        privateNoteDrafts: {},
        personalWinModal: null, // { mode: 'create'|'edit', winId: 0, title: '', description: '', why_it_mattered: '', occurrence_date: '', expected_win_version: 1, error: '' }
        deleteConfirmModal: null, // { winId: 0, title: '', expected_win_version: 1 }
        evidenceModal: null, // { loading: false, key: '', data: null, error: '' }
        pendingRecovery: null,
        conflictState: null,
        bannerMessage: null, // { type: 'info'|'success'|'warning'|'error', text: '' }
        isMutating: false,
        isLoadingWorkspace: false
    };

    // Page escape controls & retry
    function initMobileDrawer() {
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                if (state.openCardMenuWinId !== null) {
                    state.openCardMenuWinId = null;
                    renderApp();
                }
                if (state.mobileActionSheetWinId !== null) {
                    state.mobileActionSheetWinId = null;
                    renderApp();
                }
            }
        });

        const retryBtn = document.getElementById('cnmPwRetryLoadBtn');
        if (retryBtn) {
            retryBtn.addEventListener('click', function () {
                window.location.reload();
            });
        }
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

    function generateActionId(prefix) {
        const rand = Math.random().toString(36).substring(2, 10);
        return `${prefix}_${Date.now()}_${rand}`;
    }

    function isMobileViewport() {
        return window.innerWidth <= 640;
    }

    // Durable LocalStorage Recovery Helpers
    function readPendingRecovery() {
        if (!canEdit || isParentView) return null;
        try {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (parsed && typeof parsed === 'object' && parsed.action_id && parsed.endpoint) {
                parsed.saved_local = true;
                return parsed;
            }
        } catch (err) {
            // Storage unavailable
        }
        return null;
    }

    function savePendingRecovery(envelope) {
        if (!canEdit || isParentView) return false;
        const toWrite = Object.assign({}, envelope, { saved_at: new Date().toISOString() });
        let saved = false;
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify(toWrite));
            const verify = window.localStorage.getItem(STORAGE_KEY);
            if (verify) {
                saved = true;
            }
        } catch (err) {
            saved = false;
        }
        toWrite.saved_local = saved;
        state.pendingRecovery = toWrite;
        return saved;
    }

    function clearPendingRecovery() {
        state.pendingRecovery = null;
        try {
            window.localStorage.removeItem(STORAGE_KEY);
        } catch (err) {
            // Ignore
        }
    }

    // URL Query Sync for Deep Linking (Tabs, Range, Filters, Evidence)
    function syncUrlState(overrides) {
        try {
            const url = new URL(window.location.href);
            const params = url.searchParams;
            const ws = state.workspace || {};
            const dr = ws.date_range || {};

            const tab = (overrides && overrides.tab !== undefined) ? overrides.tab : state.activeTab;
            if (tab && tab !== 'overview') {
                params.set('tab', tab);
            } else {
                params.delete('tab');
            }

            if (dr.preset === 'last_week') {
                params.set('range_preset', 'last_week');
                params.delete('start_date');
                params.delete('end_date');
            } else if (dr.preset === 'custom' && dr.start_date && dr.end_date) {
                params.set('range_preset', 'custom');
                params.set('start_date', dr.start_date);
                params.set('end_date', dr.end_date);
            } else {
                params.delete('range_preset');
                params.delete('start_date');
                params.delete('end_date');
            }

            if (overrides && overrides.evidence !== undefined) {
                if (overrides.evidence) {
                    params.set('evidence', overrides.evidence);
                } else {
                    params.delete('evidence');
                    params.delete('evidence_key');
                }
            } else if (state.evidenceModal && state.evidenceModal.key) {
                params.set('evidence', state.evidenceModal.key);
            } else {
                params.delete('evidence');
                params.delete('evidence_key');
            }

            window.history.replaceState({}, '', url.toString());
        } catch (err) {
            // Ignore URL history errors
        }
    }

    // Fetch updated workspace read model via GET /refocus/progress-wins
    async function fetchWorkspaceState(queryOverrides) {
        const ws = state.workspace || {};
        const dr = ws.date_range || {};
        const wvFilters = (ws.win_vault && ws.win_vault.filters) ? ws.win_vault.filters : {};
        const ahFilters = (ws.activity_history && ws.activity_history.filters) ? ws.activity_history.filters : {};

        const params = new URLSearchParams();
        if (isParentView && studentId > 0) {
            params.set('student_id', String(studentId));
        }

        const merged = Object.assign({
            tab: state.activeTab,
            range_preset: dr.preset || 'this_week',
            start_date: dr.start_date || '',
            end_date: dr.end_date || '',
            win_search: wvFilters.search || '',
            win_source: wvFilters.source || 'all',
            win_date_from: wvFilters.date_from || '',
            win_date_to: wvFilters.date_to || '',
            favourites_only: wvFilters.favourites_only ? '1' : '0',
            win_sort: wvFilters.sort || 'recent',
            win_page: (ws.win_vault && ws.win_vault.page) ? String(ws.win_vault.page) : '1',
            history_source: ahFilters.source || 'all',
            history_search: ahFilters.search || '',
            history_range_only: ahFilters.range_only ? '1' : '0',
            history_page: (ws.activity_history && ws.activity_history.page) ? String(ws.activity_history.page) : '1'
        }, queryOverrides || {});

        Object.keys(merged).forEach(function (k) {
            const v = merged[k];
            if (v !== '' && v !== null && v !== undefined && v !== '0' && v !== 'all') {
                params.set(k, String(v));
            } else if (k === 'range_preset' && v) {
                params.set(k, String(v));
            } else if (k === 'tab' && v) {
                params.set(k, String(v));
            }
        });

        state.isLoadingWorkspace = true;
        renderApp();

        try {
            const res = await fetch(`${restBaseUrl}?${params.toString()}`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-WP-Nonce': restNonce,
                    'Accept': 'application/json'
                }
            });

            if (res.status === 401) {
                window.location.href = loginUrl;
                return;
            }

            const json = await res.json();
            if (!res.ok || !json || json.status === 'error' || json.status === 'unavailable') {
                const msg = (json && json.message) ? json.message : 'Could not load Progress & Wins data for that selection.';
                state.bannerMessage = { type: 'error', text: msg };
            } else if (json.workspace) {
                state.workspace = json.workspace;
                if (merged.tab) {
                    state.activeTab = merged.tab;
                }
                syncUrlState({ tab: state.activeTab });
            }
        } catch (err) {
            state.bannerMessage = {
                type: 'error',
                text: 'Network interruption while refreshing Progress & Wins. Your existing view is preserved.'
            };
        } finally {
            state.isLoadingWorkspace = false;
            renderApp();
        }
    }

    // Load Evidence Detail via GET /refocus/progress-wins/evidence
    async function openEvidenceDetail(evidenceKey) {
        if (!evidenceKey) return;
        state.evidenceModal = {
            loading: true,
            key: evidenceKey,
            data: null,
            error: ''
        };
        syncUrlState({ evidence: evidenceKey });
        renderApp();

        try {
            const params = new URLSearchParams({ evidence_key: evidenceKey });
            if (isParentView && studentId > 0) {
                params.set('student_id', String(studentId));
            }
            const res = await fetch(`${restBaseUrl}/evidence?${params.toString()}`, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'X-WP-Nonce': restNonce,
                    'Accept': 'application/json'
                }
            });

            if (res.status === 401) {
                window.location.href = loginUrl;
                return;
            }

            const json = await res.json();
            if (!res.ok || !json || json.status === 'error') {
                state.evidenceModal = {
                    loading: false,
                    key: evidenceKey,
                    data: null,
                    error: (json && json.message) ? json.message : 'Original evidence detail is temporarily unavailable.'
                };
            } else {
                state.evidenceModal = {
                    loading: false,
                    key: evidenceKey,
                    data: json.evidence || null,
                    error: ''
                };
            }
        } catch (err) {
            state.evidenceModal = {
                loading: false,
                key: evidenceKey,
                data: null,
                error: 'Could not load evidence detail right now. Please try again.'
            };
        }

        renderApp();
    }

    function closeEvidenceDetail() {
        state.evidenceModal = null;
        syncUrlState({ evidence: '' });
        renderApp();
    }

    // Execute a write mutation with durable local recovery & 409 conflict handling
    async function executeMutation(endpoint, payload, description, onSuccessCallback) {
        if (!canEdit || isParentView || state.isMutating) return;

        const ws = state.workspace || {};
        const dr = ws.date_range || {};
        const fullPayload = Object.assign({
            expected_version: Number(ws.version || 1),
            range_preset: dr.preset || 'this_week',
            start_date: dr.start_date || '',
            end_date: dr.end_date || '',
            tab: state.activeTab
        }, payload);

        // Prevent ordinary Save, edited resubmission, or another action from replacing an unresolved pending recovery request
        if (state.pendingRecovery && state.pendingRecovery.action_id !== fullPayload.action_id) {
            const pendingMsg = 'An unresolved operation is currently pending. Please retry or discard the pending submission before submitting new changes.';
            state.bannerMessage = {
                type: 'warning',
                text: pendingMsg
            };
            if (state.personalWinModal) {
                state.personalWinModal.error = pendingMsg;
            }
            renderApp();
            return;
        }

        const wasUnresolved = Boolean(state.pendingRecovery && state.pendingRecovery.unresolved);
        const savedLocally = savePendingRecovery({
            action_id: fullPayload.action_id,
            endpoint: endpoint,
            payload: fullPayload,
            description: description,
            failed: false,
            unresolved: true,
            saved_local: true
        });

        state.isMutating = true;
        state.conflictState = null;
        state.bannerMessage = null;
        renderApp();

        try {
            const res = await fetch(`${restBaseUrl}/${endpoint}`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(fullPayload)
            });

            if (res.status === 401) {
                savePendingRecovery({
                    action_id: fullPayload.action_id,
                    endpoint: endpoint,
                    payload: fullPayload,
                    description: description,
                    failed: true,
                    auth_expired: true,
                    unresolved: wasUnresolved,
                    error_message: 'Your WordPress session has expired. Please sign in in another tab, then retry saving.',
                    saved_local: savedLocally
                });
                state.isMutating = false;
                renderApp();
                return;
            }

            let json = null;
            try {
                json = await res.json();
            } catch (parseErr) {
                json = null;
            }

            if (res.status === 403 && json && (json.code === 'rest_cookie_invalid_nonce' || json.code === 'authentication_required')) {
                savePendingRecovery({
                    action_id: fullPayload.action_id,
                    endpoint: endpoint,
                    payload: fullPayload,
                    description: description,
                    failed: true,
                    auth_expired: true,
                    unresolved: wasUnresolved,
                    error_message: 'Your WordPress session or security token has expired. Please sign in in another tab, then retry saving.',
                    saved_local: savedLocally
                });
                state.isMutating = false;
                renderApp();
                return;
            }

            if (res.status === 409) {
                clearPendingRecovery();
                // Version conflict: preserve draft & surface explicit resolution choices
                state.conflictState = {
                    endpoint: endpoint,
                    payload: fullPayload,
                    description: description,
                    message: (json && json.message) ? json.message : 'Progress & Wins was updated in another tab or session.',
                    current_version: Number((json && json.current_version) || (ws.version || 1)),
                    current_win_version: Number((json && json.current_win_version) || 1),
                    workspace: (json && json.workspace) ? json.workspace : null
                };
                if (json && json.workspace) {
                    state.workspace = json.workspace;
                }
                state.isMutating = false;
                renderApp();
                return;
            }

            if (res.status === 400 || res.status === 403 || res.status === 404) {
                const errMsg = (json && json.message) ? json.message : 'Could not complete that request.';
                if (wasUnresolved) {
                    // Never discard a previously ambiguous envelope simply because a later retry returned 401/403/404
                    savePendingRecovery({
                        action_id: fullPayload.action_id,
                        endpoint: endpoint,
                        payload: fullPayload,
                        description: description,
                        failed: true,
                        unresolved: true,
                        error_message: errMsg,
                        saved_local: savedLocally
                    });
                } else {
                    clearPendingRecovery();
                }
                if (state.personalWinModal) {
                    state.personalWinModal.error = errMsg;
                } else {
                    state.bannerMessage = { type: 'error', text: errMsg };
                }
                state.isMutating = false;
                renderApp();
                return;
            }

            if (!res.ok || !json || json.status === 'error') {
                // 503 or server failure: keep recovery envelope for deterministic retry & authoritative lookup
                const failMsg = (json && json.message)
                    ? json.message
                    : 'Progress & Wins could not save your update right now.';
                savePendingRecovery({
                    action_id: fullPayload.action_id,
                    endpoint: endpoint,
                    payload: fullPayload,
                    description: description,
                    failed: true,
                    unresolved: true,
                    error_message: failMsg,
                    saved_local: savedLocally
                });
                state.isMutating = false;
                renderApp();
                return;
            }

            // Success! Clear recovery envelope and update state
            clearPendingRecovery();
            if (json.workspace) {
                state.workspace = json.workspace;
            }
            if (typeof onSuccessCallback === 'function') {
                onSuccessCallback(json);
            }
        } catch (netErr) {
            savePendingRecovery({
                action_id: fullPayload.action_id,
                endpoint: endpoint,
                payload: fullPayload,
                description: description,
                failed: true,
                unresolved: true,
                error_message: 'Network connection interrupted before confirmation arrived.',
                saved_local: savedLocally
            });
        } finally {
            state.isMutating = false;
            renderApp();
        }
    }

    // Icons helper
    function renderBadge(label, variant, extraClass) {
        const v = variant || 'neutral';
        let vClass = 'cnm-pw-badge-neutral';
        if (v === 'recorded_achievement') vClass = 'cnm-pw-badge-recorded';
        else if (v === 'student_reported') vClass = 'cnm-pw-badge-student-reported';
        else if (v === 'neutral_assessment') vClass = 'cnm-pw-badge-assessment';
        else if (v === 'warning') vClass = 'cnm-pw-badge-warning';
        return `<span class="cnm-pw-badge ${vClass} ${extraClass || ''}" data-badge-variant="${escapeHtml(v)}">${escapeHtml(label)}</span>`;
    }

    function renderAssessmentIcon() {
        return `<span class="cnm-pw-icon-assessment" aria-hidden="true" title="Assessment &amp; Practice Evidence">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="4" y="3" width="16" height="18" rx="2"/>
                <path d="M8 8h8"/><path d="M8 12h8"/><path d="M8 16h5"/>
            </svg>
        </span>`;
    }

    function renderCalendarStateIcon(dayState) {
        if (dayState === 'qualifying') {
            return `<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>`;
        }
        if (dayState === 'other_activity') {
            return `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#93C5FD" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="12 2 22 12 12 22 2 12 12 2"/></svg>`;
        }
        if (dayState === 'today_in_progress') {
            return `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#F5C96B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>`;
        }
        if (dayState === 'no_record') {
            return `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="var(--cnm-ink-muted)" stroke-width="2" stroke-linecap="round" aria-hidden="true"><line x1="6" y1="12" x2="18" y2="12"/></svg>`;
        }
        return `<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="1.75" stroke-dasharray="3 3" aria-hidden="true"><circle cx="12" cy="12" r="8"/></svg>`;
    }

    // Render Recovery & Conflict Banners
    function renderTopBanners() {
        let html = '';

        if (isParentView) {
            html += `<div class="cnm-pw-banner cnm-pw-banner-info" id="cnmPwParentReadOnlyBanner" role="status">
                <div>
                    <strong>Parent Read-Only View</strong> &middot; Viewing recorded study consistency, Focus Blocks, Daily Missions, and verified achievements. Student personal wins, favourites, and private notes are private to the student.
                </div>
            </div>`;
        }

        if (state.pendingRecovery && !state.isMutating) {
            const pr = state.pendingRecovery;
            const localClaim = pr.saved_local
                ? 'Saved locally in this browser.'
                : 'Held in memory for this tab (browser local storage unavailable). Do not close or refresh this tab.';
            const statusText = pr.auth_expired
                ? `Your session or security token has expired. ${localClaim}`
                : (pr.failed
                    ? `${escapeHtml(pr.error_message || 'Save did not complete.')} ${localClaim}`
                    : `An earlier change (${escapeHtml(pr.description || 'Pending update')}) was interrupted before confirmation arrived. ${localClaim}`);
            html += `<div class="cnm-pw-banner cnm-pw-banner-warning" id="cnmPwRecoveryBanner" role="alert">
                <div>
                    <strong>${pr.auth_expired ? 'Session Expired:' : 'Unsaved / Interrupted Update:'}</strong> ${statusText}
                </div>
                <div class="cnm-pw-header-actions" style="margin-top:8px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="copy-draft-text">
                        Copy Draft Text
                    </button>
                    ${pr.auth_expired ? `<a href="${escapeHtml(loginUrl)}" target="_blank" rel="noopener noreferrer" class="cnm-pw-btn cnm-pw-btn-secondary">Sign In in New Tab</a>` : ''}
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" data-pw-action="retry-pending-recovery" ${state.isMutating ? 'disabled' : ''}>
                        Retry Save
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-ghost" data-pw-action="discard-pending-recovery" ${state.isMutating ? 'disabled' : ''}>
                        Discard Local Draft
                    </button>
                </div>
            </div>`;
        }

        if (state.conflictState) {
            const cs = state.conflictState;
            html += `<div class="cnm-pw-banner cnm-pw-banner-error" id="cnmPwConflictBanner" role="alert">
                <div>
                    <strong>Version Conflict Detected (409):</strong> ${escapeHtml(cs.message)}
                    Choose whether to keep the latest server state or apply your pending changes on top of version v${escapeHtml(cs.current_version)}.
                </div>
                <div class="cnm-pw-header-actions">
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="resolve-conflict-keep-server">
                        Keep Server Version
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" data-pw-action="resolve-conflict-apply-mine">
                        Apply My Changes
                    </button>
                </div>
            </div>`;
        }

        if (state.bannerMessage && state.bannerMessage.text) {
            const bType = state.bannerMessage.type || 'info';
            html += `<div class="cnm-pw-banner cnm-pw-banner-${escapeHtml(bType)}" id="cnmPwStatusBanner" role="status">
                <div>${escapeHtml(state.bannerMessage.text)}</div>
                <button type="button" class="cnm-pw-btn cnm-pw-btn-ghost" data-pw-action="dismiss-banner">Dismiss</button>
            </div>`;
        }

        const ws = state.workspace || {};
        const failedSources = ws.failed_sources || {};
        const failedKeys = Object.keys(failedSources);
        if (failedKeys.length > 0) {
            const listItems = failedKeys.map(function (k) {
                return `<li>${escapeHtml(failedSources[k])}</li>`;
            }).join('');
            html += `<div class="cnm-pw-banner cnm-pw-banner-warning" id="cnmPwPartialUnavailableBanner" role="alert">
                <div>
                    <strong>Some connected sources could not be loaded:</strong>
                    <ul style="margin:6px 0 0;padding-left:18px;">${listItems}</ul>
                    <div style="margin-top:4px;font-size:12px;">Unavailable metrics are marked explicitly and are never shown as zero.</div>
                </div>
            </div>`;
        }

        return html;
    }

    // Render Overview Tab
    function renderOverviewTab(ws) {
        const ov = ws.overview || {};
        const cons = ov.consistency || {};
        const focus = ov.recorded_focus_time || {};
        const missions = ov.daily_missions || {};
        const suggested = ov.suggested_win || null;
        const wle = ov.work_learning_evidence || {};
        const rewards = ov.rewards_earned || {};
        const wsState = ws.workspace_state || 'ok';

        let stateBannerHtml = '';
        if (wsState === 'first_visit') {
            stateBannerHtml = `<section class="cnm-pw-state-card" id="cnmPwFirstVisitCard">
                <div class="cnm-pw-eyebrow">FIRST VISIT &middot; READY TO RECORD</div>
                <h2 class="cnm-pw-section-title" style="margin-bottom:8px;">Your recorded progress and wins will build here automatically</h2>
                <p class="cnm-pw-page-subtitle" style="margin-bottom:16px;">
                    Progress &amp; Wins connects your completed Focus Blocks, Daily Missions, REINFORCE practice checkpoints, Mock Autopsy corrections, Weekly Reviews, and Strategy Session trialsÃ¢â‚¬â€without inventing scores or combining timer records with manual estimates.
                </p>
                <div class="cnm-pw-header-actions">
                    ${canEdit ? `<button type="button" class="cnm-pw-btn cnm-pw-btn-primary" data-pw-action="open-create-personal-win">+ Log a Personal Win</button>` : ''}
                    <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(focus.focus_blocks_url || '/dashboard/refocus/focus-blocks')}">Start a Focus Block</a>
                    <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(missions.daily_missions_url || '/dashboard/refocus/daily-missions')}">Open Daily Missions</a>
                </div>
            </section>`;
        } else if (wsState === 'activity_no_wins') {
            stateBannerHtml = `<section class="cnm-pw-banner cnm-pw-banner-info" id="cnmPwActivityNoWinsCard">
                <div>
                    <strong>Recorded activity tracked &middot; No Win Vault entries yet:</strong>
                    Your study sessions and outcomes appear in the summaries below. Completed missions, qualifying Focus Blocks, and personal wins you log will populate your Win Vault.
                </div>
                ${canEdit ? `<button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="open-create-personal-win">+ Add Personal Win</button>` : ''}
            </section>`;
        }

        // 1. Primary Summary Card A: Consistency
        const consAvail = cons.status === 'available';
        const streakHero = consAvail && cons.current_streak !== null
            ? `${Number(cons.current_streak)} ${Number(cons.current_streak) === 1 ? 'day' : 'days'}`
            : 'Unavailable';
        const bestStreakTxt = consAvail && cons.best_streak !== null
            ? `${Number(cons.best_streak)} ${Number(cons.best_streak) === 1 ? 'day' : 'days'}`
            : 'Unavailable';
        const qualDaysTxt = consAvail && cons.qualifying_days_total !== null
            ? `${Number(cons.qualifying_days_in_range || 0)} in range (${Number(cons.qualifying_days_total)} total)`
            : 'Unavailable';

        let howCountedHtml = '';
        if (state.howCountedOpen && cons.how_counted) {
            const rulesList = (cons.how_counted.rules || []).map(function (r) {
                return `<li>${escapeHtml(r)}</li>`;
            }).join('');
            const notesList = (cons.how_counted.notes || []).map(function (n) {
                return `<li>${escapeHtml(n)}</li>`;
            }).join('');
            howCountedHtml = `<div class="cnm-pw-disclosure-box" id="cnmPwHowCountedBox">
                <strong>${escapeHtml(cons.how_counted.title || 'How this is counted')}</strong>
                <p style="margin:6px 0;">${escapeHtml(cons.how_counted.summary || '')}</p>
                <ul>${rulesList}</ul>
                <div style="font-size:12px;color:var(--cnm-ink-muted);margin-top:8px;">
                    <strong>Important notes:</strong>
                    <ul>${notesList}</ul>
                </div>
            </div>`;
        }

        // 2. Primary Summary Card B: Recorded Focus Time
        const focusAvail = focus.status === 'available';
        const focusHero = focusAvail && focus.eligible_focus_formatted !== null
            ? escapeHtml(focus.eligible_focus_formatted)
            : 'Unavailable';
        const focusSessionsTxt = focusAvail && focus.eligible_session_count !== null
            ? `${Number(focus.eligible_session_count)} eligible ${Number(focus.eligible_session_count) === 1 ? 'session' : 'sessions'}`
            : 'Unavailable';
        const avgBlockTxt = !focusAvail
            ? 'Unavailable'
            : (focus.average_block_formatted !== null ? escapeHtml(focus.average_block_formatted) : 'No eligible blocks');
        const manualTimeTxt = focus.planner_status === 'available' && focus.manual_reported_formatted !== null
            ? escapeHtml(focus.manual_reported_formatted)
            : 'Unavailable';

        // 3. Primary Summary Card C: Daily Missions
        const missionsAvail = missions.status === 'available';
        const missionsHero = missionsAvail && missions.completed_count !== null
            ? `${Number(missions.completed_count)} completed`
            : 'Unavailable';
        const partialMissionsTxt = missionsAvail && missions.partial_count !== null
            ? `${Number(missions.partial_count)} partly completed`
            : 'Unavailable';
        const supportingCount = missionsAvail
            ? Number(missions.supporting_outcomes_count || 0)
            : 0;

        let supportingMissionsHtml = '';
        if (state.supportingMissionsOpen && missionsAvail) {
            const blockedList = (missions.blocked_items || []).map(function (it) {
                const reasonTxt = it.blocked_reason ? ` Ã¢â‚¬â€ Reason: ${escapeHtml(it.blocked_reason)}` : '';
                return `<li><strong>Blocked (${escapeHtml(it.study_date)}):</strong> ${escapeHtml(it.title)} (${escapeHtml(it.subject)})${reasonTxt}</li>`;
            }).join('');
            const cnsList = (missions.could_not_start_items || []).map(function (it) {
                return `<li><strong>Could not start (${escapeHtml(it.study_date)}):</strong> ${escapeHtml(it.title)} (${escapeHtml(it.subject)})</li>`;
            }).join('');
            const unfinList = (missions.unfinished_scheduled_items || []).map(function (it) {
                return `<li><strong>Unfinished scheduled (${escapeHtml(it.study_date)}):</strong> ${escapeHtml(it.title)} (${escapeHtml(it.subject)})</li>`;
            }).join('');
            const combinedItems = blockedList + cnsList + unfinList;
            supportingMissionsHtml = `<div class="cnm-pw-disclosure-box" id="cnmPwSupportingMissionsBox">
                <strong>Blocked, Could Not Start &amp; Unfinished Scheduled Outcomes</strong>
                <div style="font-size:12px;color:var(--cnm-ink-muted);margin-top:4px;">
                    Blocked Count: ${Number(missions.blocked_count || 0)} &middot;
                    Could Not Start: ${Number(missions.could_not_start_count || 0)} &middot;
                    Unfinished Scheduled: ${Number(missions.unfinished_scheduled_count || 0)}
                </div>
                ${combinedItems ? `<ul>${combinedItems}</ul>` : `<p style="margin:8px 0 0;">No blocked, unstarted, or unfinished past missions in this date range.</p>`}
            </div>`;
        }

        // 4. Consistency Calendar Strip
        const calDays = Array.isArray(cons.calendar_days) ? cons.calendar_days : [];
        const calCellsHtml = calDays.map(function (d) {
            const st = d.state || 'no_record';
            const stateClass = 'is-' + st.replace(/_/g, '-');
            return `<div class="cnm-pw-cal-cell ${escapeHtml(stateClass)}"
                         data-cal-date="${escapeHtml(d.date)}"
                         data-cal-state="${escapeHtml(st)}"
                         title="${escapeHtml(d.detail || '')}">
                <div class="cnm-pw-cal-date">
                    <span>${escapeHtml(d.day_short)} ${escapeHtml(d.day_num)} ${escapeHtml(d.month_short)}</span>
                    ${d.is_today ? `<span class="cnm-pw-badge cnm-pw-badge-week-so-far" style="padding:1px 6px;font-size:10px;">Today</span>` : ''}
                </div>
                <div class="cnm-pw-cal-status">
                    ${renderCalendarStateIcon(st)}
                    <span>${escapeHtml(d.label)}</span>
                </div>
            </div>`;
        }).join('');

        // 5. Deterministic Suggested Win Spotlight
        let suggestedWinHtml = '';
        if (suggested) {
            suggestedWinHtml = `<section class="cnm-pw-suggested-win" id="cnmPwSuggestedWinSpotlight" aria-label="Suggested Win to Revisit">
                <div style="max-width:700px;">
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:6px;">
                        <span class="cnm-pw-eyebrow" style="margin:0;">REVISIT THIS WIN</span>
                        ${renderBadge(suggested.badge_label || 'Recorded achievement', suggested.badge_variant || 'recorded_achievement')}
                        <span style="font-size:12px;color:var(--cnm-ink-muted);">&middot; ${escapeHtml(suggested.selection_reason || 'Selected from your Win Vault')}</span>
                    </div>
                    <h2 class="cnm-pw-section-title" style="margin-bottom:4px;">${escapeHtml(suggested.title)}</h2>
                    <p class="cnm-pw-page-subtitle" style="font-size:13px;">
                        ${escapeHtml(suggested.description)}
                        <span style="color:var(--cnm-ink-muted);">(${escapeHtml(suggested.source_label)} &middot; Study date ${escapeHtml(suggested.occurrence_date)})</span>
                    </p>
                </div>
                <div class="cnm-pw-header-actions">
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="open-evidence" data-evidence-key="${escapeHtml(suggested.evidence_key)}">
                        View Evidence
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" data-pw-action="switch-tab" data-tab="win-vault">
                        Open Win Vault &rarr;
                    </button>
                </div>
            </section>`;
        }

        // 6. Work & Learning Evidence Section
        const ip = wle.independent_practice || {};
        const cr = wle.corrections_reassessments || {};
        const trc = wle.topic_rating_changes || {};
        const sa = wle.strategy_applications || {};
        const bp = wle.blueprint_planning || {};

        const trcItemsHtml = Array.isArray(trc.items) && trc.items.length > 0
            ? `<ul style="margin:8px 0 0;padding-left:18px;font-size:12px;color:var(--cnm-ink-secondary);">` + trc.items.map(function (it) {
                const prev = it.previous_grade ? `${escapeHtml(it.previous_grade)} &rarr; ` : '';
                return `<li><strong>${escapeHtml(it.title)}</strong> (${escapeHtml(it.subject)}): ${prev}${escapeHtml(it.current_grade)} &middot; <button type="button" class="cnm-pw-btn-ghost" style="padding:2px 6px;min-height:auto;font-size:11px;" data-pw-action="open-evidence" data-evidence-key="${escapeHtml(it.evidence_key)}">Evidence</button></li>`;
            }).join('') + `</ul>`
            : `<div style="font-size:12px;color:var(--cnm-ink-muted);margin-top:8px;">No self-reported topic rating updates in this date range.</div>`;

        const saItemsHtml = Array.isArray(sa.items) && sa.items.length > 0
            ? `<ul style="margin:8px 0 0;padding-left:18px;font-size:12px;color:var(--cnm-ink-secondary);">` + sa.items.map(function (it) {
                return `<li><strong>${escapeHtml(it.method_title)}</strong> (${escapeHtml(it.application_status)}) &middot; <button type="button" class="cnm-pw-btn-ghost" style="padding:2px 6px;min-height:auto;font-size:11px;" data-pw-action="open-evidence" data-evidence-key="${escapeHtml(it.evidence_key)}">Evidence</button></li>`;
            }).join('') + `</ul>`
            : `<div style="font-size:12px;color:var(--cnm-ink-muted);margin-top:8px;">No strategy trials or follow-ups recorded in this date range.</div>`;

        // 7. Rewards Earned Section
        const rewardsAvail = rewards.status === 'available';
        const recentTxns = Array.isArray(rewards.transactions) ? rewards.transactions.slice(0, 6) : [];
        const txnRowsHtml = recentTxns.length > 0
            ? `<div style="display:flex;flex-direction:column;gap:8px;margin-top:14px;">` + recentTxns.map(function (tx) {
                const badgeHtml = tx.is_reversal_entry
                    ? renderBadge('Reversal entry', 'warning')
                    : (tx.is_reversed_original ? renderBadge('Reward reversed', 'warning') : renderBadge('Recorded ledger entry', 'recorded_achievement'));
                return `<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;padding:10px 14px;border-radius:8px;background:var(--cnm-surface-inset);border:1px solid var(--cnm-surface-border);" data-xp-txn-id="${Number(tx.transaction_id)}">
                    <div>
                        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                            <strong style="font-size:13px;color:var(--cnm-ink-primary);">${escapeHtml(tx.source_label)}</strong>
                            ${badgeHtml}
                            <span style="font-size:12px;color:var(--cnm-ink-muted);">${escapeHtml(tx.study_date)}</span>
                        </div>
                        <div style="font-size:12px;color:var(--cnm-ink-secondary);margin-top:3px;">
                            Source ID: <code>${escapeHtml(tx.source_id)}</code>
                            ${tx.reversal_reason ? ` &middot; Reason: ${escapeHtml(tx.reversal_reason)}` : ''}
                        </div>
                    </div>
                    <div style="display:flex;align-items:center;gap:10px;">
                        <strong style="font-size:14px;color:${tx.xp_amount < 0 ? '#FCA5A5' : '#F2B84B'};">${escapeHtml(tx.xp_formatted)}</strong>
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" style="min-height:34px;padding:5px 10px;font-size:12px;" data-pw-action="open-evidence" data-evidence-key="${escapeHtml(tx.evidence_key)}">
                            Detail
                        </button>
                    </div>
                </div>`;
            }).join('') + `</div>`
            : `<p style="font-size:13px;color:var(--cnm-ink-muted);margin:10px 0 0;">No XP reward transactions recorded yet.</p>`;

        return `
            ${stateBannerHtml}

            <!-- Three Primary Summary Cards (Section 4) -->
            <section class="cnm-pw-primary-grid" aria-label="Primary Progress Summaries">
                <!-- A. Consistency -->
                <article class="cnm-pw-card" id="cnmPwCardConsistency">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div>
                                <div class="cnm-pw-card-kicker">A &middot; CONSISTENCY</div>
                                <h2 class="cnm-pw-card-title">Qualifying Study Streak</h2>
                            </div>
                            ${renderBadge('Streak Engine', 'recorded_achievement')}
                        </div>
                        <div class="cnm-pw-metric-hero" id="cnmPwCurrentStreakValue">${escapeHtml(streakHero)}</div>
                        <div class="cnm-pw-metric-endpoint" id="cnmPwStreakEndpoint">${escapeHtml(cons.endpoint_label || '')}</div>
                        <div class="cnm-pw-submetrics-list">
                            <div>
                                <div class="cnm-pw-submetric-label">Best streak</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwBestStreakValue">${escapeHtml(bestStreakTxt)}</div>
                            </div>
                            <div>
                                <div class="cnm-pw-submetric-label">Qualifying days</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwQualifyingDaysValue">${escapeHtml(qualDaysTxt)}</div>
                            </div>
                        </div>
                    </div>
                    <div style="margin-top:14px;">
                        <button type="button"
                                class="cnm-pw-btn cnm-pw-btn-secondary"
                                style="width:100%;"
                                id="cnmPwHowCountedBtn"
                                aria-expanded="${state.howCountedOpen ? 'true' : 'false'}"
                                data-pw-action="toggle-how-counted">
                            ${state.howCountedOpen ? 'Hide how this is counted' : 'How this is counted'}
                        </button>
                        ${howCountedHtml}
                    </div>
                </article>

                <!-- B. Recorded Focus Time -->
                <article class="cnm-pw-card" id="cnmPwCardFocusTime">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div>
                                <div class="cnm-pw-card-kicker">B &middot; RECORDED FOCUS TIME</div>
                                <h2 class="cnm-pw-card-title">Eligible Focus Blocks</h2>
                            </div>
                            ${renderBadge('Recorded achievement', 'recorded_achievement')}
                        </div>
                        <div class="cnm-pw-metric-hero" id="cnmPwEligibleFocusTimeValue">${focusHero}</div>
                        <div class="cnm-pw-metric-endpoint">${escapeHtml(focus.daily_average_label || 'Timer-verified Focus Block sessions')}</div>
                        <div class="cnm-pw-submetrics-list">
                            <div>
                                <div class="cnm-pw-submetric-label">Eligible sessions</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwEligibleSessionsValue">${escapeHtml(focusSessionsTxt)}</div>
                            </div>
                            <div>
                                <div class="cnm-pw-submetric-label">Avg Focus Block duration</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwAvgBlockDurationValue">${avgBlockTxt}</div>
                            </div>
                        </div>
                        <div class="cnm-pw-separate-manual-box" id="cnmPwSeparateManualTimeBox">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                                <span><strong>Manually reported time (separate):</strong></span>
                                <span class="cnm-pw-badge cnm-pw-badge-student-reported" id="cnmPwManualReportedValue">${manualTimeTxt}</span>
                            </div>
                            <div style="margin-top:4px;font-size:11px;color:var(--cnm-ink-muted);">
                                ${escapeHtml(focus.manual_separation_note || 'Shown separately from timer-recorded Focus Blocks.')}
                            </div>
                        </div>
                    </div>
                    <div style="margin-top:14px;">
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" style="width:100%;" href="${escapeHtml(focus.focus_blocks_url || '/dashboard/refocus/focus-blocks')}">
                            Open Focus Blocks &rarr;
                        </a>
                    </div>
                </article>

                <!-- C. Daily Missions -->
                <article class="cnm-pw-card" id="cnmPwCardDailyMissions">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div>
                                <div class="cnm-pw-card-kicker">C &middot; DAILY MISSIONS</div>
                                <h2 class="cnm-pw-card-title">Mission Outcomes in Range</h2>
                            </div>
                            ${renderBadge('Study Plan', 'neutral')}
                        </div>
                        <div class="cnm-pw-metric-hero" id="cnmPwMissionsCompletedValue">${escapeHtml(missionsHero)}</div>
                        <div class="cnm-pw-metric-endpoint">Scheduled tasks &amp; daily mission outcomes</div>
                        <div class="cnm-pw-submetrics-list">
                            <div>
                                <div class="cnm-pw-submetric-label">Partly completed</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwMissionsPartialValue">${escapeHtml(partialMissionsTxt)}</div>
                            </div>
                            <div>
                                <div class="cnm-pw-submetric-label">Blocked / unfinished</div>
                                <div class="cnm-pw-submetric-value" id="cnmPwMissionsSupportingCount">${missionsAvail ? `${supportingCount} in range` : 'Unavailable'}</div>
                            </div>
                        </div>
                    </div>
                    <div style="margin-top:14px;display:flex;flex-direction:column;gap:8px;">
                        <button type="button"
                                class="cnm-pw-btn cnm-pw-btn-secondary"
                                style="width:100%;"
                                id="cnmPwSupportingMissionsBtn"
                                aria-expanded="${state.supportingMissionsOpen ? 'true' : 'false'}"
                                data-pw-action="toggle-mission-supporting">
                            ${state.supportingMissionsOpen ? 'Hide blocked & unfinished detail' : `View blocked & unfinished (${supportingCount})`}
                        </button>
                        ${supportingMissionsHtml}
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" style="width:100%;" href="${escapeHtml(missions.daily_missions_url || '/dashboard/refocus/daily-missions')}">
                            Open Dated Daily Missions &rarr;
                        </a>
                    </div>
                </article>
            </section>

            <!-- Consistency Calendar (Section 4) -->
            <section class="cnm-pw-calendar-section" id="cnmPwConsistencyCalendar" aria-label="Consistency Calendar">
                <div class="cnm-pw-calendar-top">
                    <div>
                        <div class="cnm-pw-card-kicker">DAILY STUDY RECORD</div>
                        <h2 class="cnm-pw-card-title">Consistency Calendar (${escapeHtml((ws.date_range && ws.date_range.range_display) || '')})</h2>
                    </div>
                    <div style="font-size:12px;color:var(--cnm-ink-muted);">
                        Timezone: <code>${escapeHtml((ws.date_range && ws.date_range.timezone) || 'Asia/Kolkata')}</code>
                    </div>
                </div>

                ${consAvail ? `<div class="cnm-pw-calendar-grid" id="cnmPwCalendarGrid">${calCellsHtml}</div>` : `<p style="color:var(--cnm-error-text);">Consistency calendar is temporarily unavailable.</p>`}

                <div class="cnm-pw-calendar-legend" id="cnmPwCalendarLegend" aria-label="Calendar state legend">
                    <div class="cnm-pw-legend-item">${renderCalendarStateIcon('qualifying')} <span>Qualifying day</span></div>
                    <div class="cnm-pw-legend-item">${renderCalendarStateIcon('other_activity')} <span>Other recorded activity</span></div>
                    <div class="cnm-pw-legend-item">${renderCalendarStateIcon('no_record')} <span>No record</span></div>
                    <div class="cnm-pw-legend-item">${renderCalendarStateIcon('today_in_progress')} <span>Today in progress</span></div>
                    <div class="cnm-pw-legend-item">${renderCalendarStateIcon('future')} <span>Upcoming</span></div>
                </div>
                <div class="cnm-pw-disclaimer-note" id="cnmPwNoRecordDisclaimer">
                    ${escapeHtml(cons.no_record_disclaimer || 'No recorded activity is not proof of no study.')}
                </div>
            </section>

            ${suggestedWinHtml}

            <!-- Work and Learning Evidence (Section 6) -->
            <div class="cnm-pw-section-heading">
                <h2 class="cnm-pw-section-title">Work &amp; Learning Evidence</h2>
                <span style="font-size:12px;color:var(--cnm-ink-muted);">Grounded in recorded attempts, reviews, and self-reported reflections</span>
            </div>

            <section class="cnm-pw-evidence-grid" id="cnmPwWorkLearningEvidenceGrid">
                <!-- Practice & Question Engagement (Neutral Assessment Icon, never green success tick) -->
                <article class="cnm-pw-card" id="cnmPwEvidencePracticeCard">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div style="display:flex;align-items:center;gap:10px;">
                                ${renderAssessmentIcon()}
                                <div>
                                    <div class="cnm-pw-card-kicker">PRACTICE &amp; CHECKPOINTS</div>
                                    <h3 class="cnm-pw-card-title">${escapeHtml(ip.title || 'Practice & Question Engagement')}</h3>
                                </div>
                            </div>
                            ${renderBadge(ip.badge_label || 'Assessment evidence', 'neutral_assessment')}
                        </div>
                        ${ip.status === 'available' ? `
                            <div style="display:flex;flex-direction:column;gap:8px;margin-top:10px;font-size:13px;">
                                <div style="padding:10px 12px;border-radius:8px;background:var(--cnm-surface-inset);border:1px solid var(--cnm-surface-border);">
                                    <div style="color:var(--cnm-ink-muted);font-size:11px;">Independent practice (no hints or solution before submit)</div>
                                    <strong style="color:var(--cnm-ink-primary);font-size:14px;" id="cnmPwIndependentPracticeLabel">${escapeHtml(ip.independent_summary_label || '0 / 0 independent correct')}</strong>
                                </div>
                                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;">
                                    <div style="padding:10px 12px;border-radius:8px;background:var(--cnm-surface-inset);border:1px solid var(--cnm-surface-border);">
                                        <div style="color:var(--cnm-ink-muted);font-size:11px;">Assisted practice (hints used)</div>
                                        <strong style="color:var(--cnm-ink-primary);" id="cnmPwAssistedPracticeLabel">${escapeHtml(ip.assisted_summary_label || '0 assisted')}</strong>
                                    </div>
                                    <div style="padding:10px 12px;border-radius:8px;background:var(--cnm-surface-inset);border:1px solid var(--cnm-surface-border);">
                                        <div style="color:var(--cnm-ink-muted);font-size:11px;">Solution-viewed items</div>
                                        <strong style="color:var(--cnm-ink-primary);" id="cnmPwSolutionViewedLabel">${escapeHtml(ip.solution_summary_label || '0 solution-viewed')}</strong>
                                    </div>
                                </div>
                                <div style="font-size:11px;color:var(--cnm-ink-muted);margin-top:4px;">
                                    ${escapeHtml(ip.denominator_policy_note || 'Independent accuracy denominator = independent_correct + independent_incorrect.')}
                                </div>
                            </div>
                        ` : `<p style="color:var(--cnm-error-text);">Practice checkpoint evidence is temporarily unavailable.</p>`}
                    </div>
                </article>

                <!-- Corrections & Reassessments -->
                <article class="cnm-pw-card" id="cnmPwEvidenceCorrectionsCard">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div style="display:flex;align-items:center;gap:10px;">
                                ${renderAssessmentIcon()}
                                <div>
                                    <div class="cnm-pw-card-kicker">ERROR ANALYSIS &amp; FOLLOW-UP</div>
                                    <h3 class="cnm-pw-card-title">${escapeHtml(cr.title || 'Corrections & Reassessments')}</h3>
                                </div>
                            </div>
                            ${renderBadge(cr.badge_label || 'Verification & review', 'neutral_assessment')}
                        </div>
                        ${cr.status === 'available' ? `
                            <div class="cnm-pw-submetrics-list" style="margin-top:12px;">
                                <div>
                                    <div class="cnm-pw-submetric-label">Mock Autopsies completed</div>
                                    <div class="cnm-pw-submetric-value">${Number(cr.autopsies_completed_in_range || 0)} in range</div>
                                </div>
                                <div>
                                    <div class="cnm-pw-submetric-label">Autopsies in progress</div>
                                    <div class="cnm-pw-submetric-value">${Number(cr.autopsies_in_progress_count || 0)} open</div>
                                </div>
                                <div>
                                    <div class="cnm-pw-submetric-label">Reassessments verified</div>
                                    <div class="cnm-pw-submetric-value">${Number(cr.reassessments_passed_in_rng || 0)} passed</div>
                                </div>
                                <div>
                                    <div class="cnm-pw-submetric-label">Reassessments pending</div>
                                    <div class="cnm-pw-submetric-value">${Number(cr.reassessments_pending_count || 0)} pending</div>
                                </div>
                            </div>
                        ` : `<p style="color:var(--cnm-error-text);">Mock Autopsy &amp; reassessment records are temporarily unavailable.</p>`}
                    </div>
                    <div style="margin-top:14px;">
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(cr.url || '/dashboard/refocus/mock-autopsy')}">Open Mock Autopsy &rarr;</a>
                    </div>
                </article>

                <!-- Topic Rating Changes (Student-reported) -->
                <article class="cnm-pw-card" id="cnmPwEvidenceRankSnapshotCard">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div>
                                <div class="cnm-pw-card-kicker">RANK SNAPSHOT</div>
                                <h3 class="cnm-pw-card-title">${escapeHtml(trc.title || 'Topic Rating Changes')}</h3>
                            </div>
                            ${renderBadge('Student-reported', 'student_reported')}
                        </div>
                        <div style="font-size:13px;color:var(--cnm-ink-secondary);">
                            <strong>${trc.status === 'available' ? Number(trc.count || 0) : 'Unavailable'}</strong> self-rating update(s) in selected range.
                        </div>
                        ${trcItemsHtml}
                        <div style="font-size:11px;color:var(--cnm-ink-muted);margin-top:8px;">
                            ${escapeHtml(trc.policy_note || 'Topic ratings are student self-assessments and are never treated as verified academic mastery.')}
                        </div>
                    </div>
                    <div style="margin-top:14px;">
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(trc.url || '/dashboard/refocus/rank-snapshot')}">Open Rank Snapshot &rarr;</a>
                    </div>
                </article>

                <!-- Strategy Trials & Blueprint Planning -->
                <article class="cnm-pw-card" id="cnmPwEvidenceStrategyCard">
                    <div>
                        <div class="cnm-pw-card-header">
                            <div>
                                <div class="cnm-pw-card-kicker">STRATEGY SESSIONS &amp; PLANNING</div>
                                <h3 class="cnm-pw-card-title">${escapeHtml(sa.title || 'Strategy Trials & Follow-ups')}</h3>
                            </div>
                            ${renderBadge('Student-reported', 'student_reported')}
                        </div>
                        <div style="font-size:13px;color:var(--cnm-ink-secondary);">
                            <strong>${sa.status === 'available' ? Number(sa.count || 0) : 'Unavailable'}</strong> strategy method application(s) or follow-up(s) in range.
                        </div>
                        ${saItemsHtml}
                        <div style="margin-top:10px;padding-top:10px;border-top:1px solid var(--cnm-surface-border);font-size:11px;color:var(--cnm-ink-muted);">
                            <strong>90-Day Blueprint Note:</strong> ${escapeHtml(bp.limitation_note || '')}
                        </div>
                    </div>
                    <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap;">
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(sa.url || '/dashboard/refocus/strategy-sessions')}">Strategy Sessions &rarr;</a>
                        <a class="cnm-pw-btn cnm-pw-btn-secondary" href="${escapeHtml(bp.url || '/dashboard/refocus/blueprint')}">90-Day Blueprint &rarr;</a>
                    </div>
                </article>
            </section>

            <!-- Rewards Earned Ledger (Section 6 / Section 2) -->
            <section class="cnm-pw-card" id="cnmPwRewardsEarnedSection" aria-label="Rewards Earned Ledger">
                <div class="cnm-pw-card-header">
                    <div>
                        <div class="cnm-pw-card-kicker">ACTIVITY LOG</div>
                        <h2 class="cnm-pw-card-title">Rewards Earned &amp; Reversals</h2>
                    </div>
                    ${renderBadge('XP Ledger', 'recorded_achievement')}
                </div>
                ${rewardsAvail ? `
                    <div class="cnm-pw-submetrics-list" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr));">
                        <div>
                            <div class="cnm-pw-submetric-label">Lifetime net XP</div>
                            <div class="cnm-pw-submetric-value" id="cnmPwLifetimeNetXp">${Number(rewards.lifetime_net_xp || 0)} XP</div>
                        </div>
                        <div>
                            <div class="cnm-pw-submetric-label">Earned in range</div>
                            <div class="cnm-pw-submetric-value" id="cnmPwRangeEarnedXp">+${Number(rewards.range_earned_xp || 0)} XP</div>
                        </div>
                        <div>
                            <div class="cnm-pw-submetric-label">Reversed in range</div>
                            <div class="cnm-pw-submetric-value" id="cnmPwRangeReversedXp">-${Number(rewards.range_reversed_xp || 0)} XP</div>
                        </div>
                        <div>
                            <div class="cnm-pw-submetric-label">Net in range</div>
                            <div class="cnm-pw-submetric-value" id="cnmPwRangeNetXp">${Number(rewards.range_net_xp || 0)} XP</div>
                        </div>
                    </div>
                    ${txnRowsHtml}
                    <div class="cnm-pw-disclaimer-note">${escapeHtml(rewards.policy_note || '')}</div>
                ` : `<p style="color:var(--cnm-error-text);">Rewards ledger is temporarily unavailable.</p>`}
            </section>
        `;
    }

    // Render Win Vault Tab (Section 7, 10, 11)
    function renderWinVaultTab(ws) {
        const wv = ws.win_vault || {};
        const filters = wv.filters || {};
        const items = Array.isArray(wv.items) ? wv.items : [];

        const cardsHtml = items.map(function (w) {
            const winId = Number(w.win_id);
            const isPersonal = Boolean(w.is_personal_win);
            const isFav = Boolean(w.is_favourite);
            const valStatus = w.validity_status || 'valid';
            const noteEditorOpen = Boolean(state.openPrivateNoteEditors[winId]);
            const noteDraftVal = state.privateNoteDrafts[winId] !== undefined
                ? state.privateNoteDrafts[winId]
                : (w.private_note || '');

            let validityBadgeHtml = '';
            if (valStatus !== 'valid') {
                const vVariant = (valStatus === 'reward_reversed' || valStatus === 'evidence_unavailable') ? 'warning' : 'neutral';
                validityBadgeHtml = renderBadge(w.validity_label || valStatus, vVariant);
            }

            let rewardBadgeHtml = '';
            if (w.reward_reversed) {
                rewardBadgeHtml = renderBadge(w.reward_label || 'Reward reversed', 'warning');
            } else if (Number(w.xp_awarded || 0) > 0) {
                rewardBadgeHtml = renderBadge(w.reward_label || `+${Number(w.xp_awarded)} XP recorded`, 'recorded_achievement');
            }

            // Desktop popover menu (opens ABOVE the button so it never covers card text)
            let desktopMenuHtml = '';
            if (w.can_edit_personal && state.openCardMenuWinId === winId && !isMobileViewport()) {
                desktopMenuHtml = `<div class="cnm-pw-card-menu-popover" role="menu" data-pw-menu-for="${winId}">
                    <button type="button" class="cnm-pw-menu-item" role="menuitem" data-pw-action="open-edit-personal-win" data-win-id="${winId}">
                        Edit personal win
                    </button>
                    <button type="button" class="cnm-pw-menu-item cnm-pw-menu-item-danger" role="menuitem" data-pw-action="open-delete-personal-win" data-win-id="${winId}">
                        Delete personal win
                    </button>
                </div>`;
            }

            // Private annotation block (Student only Ã¢â‚¬â€ stripped in Parent View)
            let privateNoteSectionHtml = '';
            if (w.can_annotate && !isParentView) {
                privateNoteSectionHtml = `<div class="cnm-pw-private-note-box" data-pw-private-note-box="${winId}">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                        <div class="cnm-pw-private-note-label">Private note &middot; Why this mattered to me</div>
                        <button type="button"
                                class="cnm-pw-btn-ghost"
                                style="padding:2px 8px;min-height:28px;font-size:11px;"
                                data-pw-action="toggle-private-note-editor"
                                data-win-id="${winId}">
                            ${noteEditorOpen ? 'Cancel' : (w.private_note ? 'Edit note' : '+ Add note')}
                        </button>
                    </div>
                    ${noteEditorOpen ? `
                        <div style="margin-top:8px;">
                            <textarea class="cnm-pw-textarea"
                                      id="cnmPwPrivateNoteInput_${winId}"
                                      data-pw-private-note-input="${winId}"
                                      maxlength="1000"
                                      placeholder="Write a private reflection on why this achievement mattered to you...">${escapeHtml(noteDraftVal)}</textarea>
                            <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:8px;">
                                <button type="button"
                                        class="cnm-pw-btn cnm-pw-btn-primary"
                                        style="min-height:36px;padding:6px 12px;font-size:12px;"
                                        data-pw-action="save-private-note"
                                        data-win-id="${winId}"
                                        data-win-version="${Number(w.version || 1)}"
                                        ${state.isMutating ? 'disabled' : ''}>
                                    Save Private Note
                                </button>
                            </div>
                        </div>
                    ` : `
                        <div style="color:${w.private_note ? '#E2E8F0' : '#64748B'};margin-top:2px;" data-pw-private-note-display="${winId}">
                            ${w.private_note ? escapeHtml(w.private_note) : 'No private note added yet.'}
                        </div>
                    `}
                </div>`;
            }

            return `<article class="cnm-pw-win-card"
                             id="cnmPwWinCard_${winId}"
                             data-win-id="${winId}"
                             data-is-personal="${isPersonal ? '1' : '0'}"
                             data-validity-status="${escapeHtml(valStatus)}">
                <div>
                    <div class="cnm-pw-win-top">
                        <div class="cnm-pw-win-badges">
                            ${renderBadge(w.badge_label, w.badge_variant)}
                            ${renderBadge(w.source_label, 'neutral')}
                            ${validityBadgeHtml}
                            ${rewardBadgeHtml}
                        </div>
                        <div class="cnm-pw-win-controls">
                            ${w.can_annotate && !isParentView ? `
                                <button type="button"
                                        class="cnm-pw-fav-btn ${isFav ? 'is-favourite' : ''}"
                                        aria-label="${isFav ? 'Remove from favourites' : 'Mark as favourite'}"
                                        aria-pressed="${isFav ? 'true' : 'false'}"
                                        title="${isFav ? 'Favourited win' : 'Add to favourites'}"
                                        data-pw-action="toggle-favourite"
                                        data-win-id="${winId}"
                                        data-next-favourite="${isFav ? '0' : '1'}"
                                        data-win-version="${Number(w.version || 1)}"
                                        ${state.isMutating ? 'disabled' : ''}>
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="${isFav ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                                    </svg>
                                </button>
                            ` : ''}
                            ${w.can_edit_personal && !isParentView ? `
                                <button type="button"
                                        class="cnm-pw-menu-trigger"
                                        aria-label="Personal win actions"
                                        aria-expanded="${state.openCardMenuWinId === winId ? 'true' : 'false'}"
                                        data-pw-action="open-personal-win-menu"
                                        data-win-id="${winId}">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/>
                                    </svg>
                                </button>
                                ${desktopMenuHtml}
                            ` : ''}
                        </div>
                    </div>

                    <div style="margin-top:12px;">
                        <h3 class="cnm-pw-win-title">${escapeHtml(w.title)}</h3>
                        <p class="cnm-pw-win-desc">${escapeHtml(w.description)}</p>
                        ${!isParentView && w.why_it_mattered ? `
                            <div style="margin-top:8px;font-size:12px;color:var(--cnm-ink-secondary);">
                                <strong>Why this mattered:</strong> ${escapeHtml(w.why_it_mattered)}
                            </div>
                        ` : ''}
                        ${w.status_note ? `
                            <div style="margin-top:8px;padding:8px 10px;border-radius:7px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.35);font-size:12px;color:#FDE68A;">
                                ${escapeHtml(w.status_note)}
                            </div>
                        ` : ''}
                    </div>
                </div>

                <div style="display:flex;flex-direction:column;gap:10px;">
                    <div class="cnm-pw-win-meta-row">
                        <span>Study date: <strong>${escapeHtml(w.occurrence_date || 'Ã¢â‚¬â€')}</strong></span>
                        ${w.dates_differ ? `<span>Recorded: <strong>${escapeHtml(String(w.recorded_at || '').substring(0, 10))}</strong></span>` : ''}
                        ${w.version_reference ? `<span>Ref: <code>${escapeHtml(w.version_reference)}</code></span>` : ''}
                    </div>

                    ${privateNoteSectionHtml}

                    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding-top:8px;border-top:1px solid var(--cnm-surface-border);">
                        <span style="font-size:12px;color:var(--cnm-ink-muted);overflow-wrap:anywhere;">
                            ${escapeHtml(w.evidence_reference || w.source_label)}
                        </span>
                        <button type="button"
                                class="cnm-pw-btn cnm-pw-btn-secondary"
                                style="min-height:36px;padding:6px 12px;font-size:12px;"
                                data-pw-action="open-evidence"
                                data-evidence-key="${escapeHtml(w.evidence_key)}">
                            View Evidence
                        </button>
                    </div>
                </div>
            </article>`;
        }).join('');

        let emptyWinVaultHtml = '';
        if (items.length === 0) {
            const hasActiveFilters = Boolean(
                (filters.search && filters.search !== '') ||
                (filters.source && filters.source !== 'all') ||
                filters.date_from ||
                filters.date_to ||
                filters.favourites_only
            );
            if (hasActiveFilters) {
                emptyWinVaultHtml = `<section class="cnm-pw-state-card" id="cnmPwWinVaultNoFilterMatches">
                    <div class="cnm-pw-eyebrow">NO FILTER MATCHES</div>
                    <h3 class="cnm-pw-section-title" style="margin-bottom:6px;">No Win Vault achievements match your current filters</h3>
                    <p class="cnm-pw-page-subtitle" style="margin-bottom:14px;">Try clearing your search or source/date filters to view all ${Number(wv.total_all_count || 0)} recorded and personal wins.</p>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="clear-win-filters">Reset Win Vault Filters</button>
                </section>`;
            } else {
                emptyWinVaultHtml = `<section class="cnm-pw-state-card" id="cnmPwWinVaultEmptyState">
                    <div class="cnm-pw-eyebrow">WIN VAULT</div>
                    <h3 class="cnm-pw-section-title" style="margin-bottom:6px;">No achievements recorded in Win Vault yet</h3>
                    <p class="cnm-pw-page-subtitle" style="margin-bottom:14px;">Complete a Daily Mission, finish a 25+ minute Focus Block, complete a Weekly Review or Mock Autopsy, or record a Personal Win to build your vault.</p>
                    ${canEdit ? `<button type="button" class="cnm-pw-btn cnm-pw-btn-primary" data-pw-action="open-create-personal-win">+ Log Your First Personal Win</button>` : ''}
                </section>`;
            }
        }

        return `
            <section class="cnm-pw-filter-bar" id="cnmPwWinVaultFilterBar" aria-label="Win Vault filters">
                <div class="cnm-pw-filter-group">
                    <input type="search"
                           class="cnm-pw-text-input"
                           id="cnmPwWinSearchInput"
                           placeholder="Search wins, notes, or references..."
                           value="${escapeHtml(filters.search || '')}"
                           aria-label="Search Win Vault">
                    <select class="cnm-pw-select" id="cnmPwWinSourceSelect" aria-label="Filter by source">
                        <option value="all" ${filters.source === 'all' ? 'selected' : ''}>All sources (${Number(wv.total_all_count || 0)})</option>
                        <option value="recorded" ${filters.source === 'recorded' ? 'selected' : ''}>Recorded achievements (${Number(wv.recorded_count || 0)})</option>
                        ${!isParentView ? `<option value="personal" ${filters.source === 'personal' ? 'selected' : ''}>Student-reported personal wins (${Number(wv.personal_count || 0)})</option>` : ''}
                        <option value="daily_missions" ${filters.source === 'daily_missions' ? 'selected' : ''}>Daily Missions</option>
                        <option value="focus_blocks" ${filters.source === 'focus_blocks' ? 'selected' : ''}>Focus Blocks</option>
                        <option value="reinforce" ${filters.source === 'reinforce' ? 'selected' : ''}>REINFORCE Practice</option>
                        <option value="mock_autopsy" ${filters.source === 'mock_autopsy' ? 'selected' : ''}>Mock Autopsy</option>
                        <option value="weekly_review" ${filters.source === 'weekly_review' ? 'selected' : ''}>Weekly Review</option>
                    </select>
                    <input type="date"
                           class="cnm-pw-date-input"
                           id="cnmPwWinDateFrom"
                           value="${escapeHtml(filters.date_from || '')}"
                           aria-label="Win Vault from date">
                    <input type="date"
                           class="cnm-pw-date-input"
                           id="cnmPwWinDateTo"
                           value="${escapeHtml(filters.date_to || '')}"
                           aria-label="Win Vault to date">
                    ${!isParentView ? `
                        <button type="button"
                                class="cnm-pw-preset-btn ${filters.favourites_only ? 'is-active' : ''}"
                                id="cnmPwWinFavOnlyBtn"
                                data-pw-action="toggle-win-fav-filter"
                                data-fav-only="${filters.favourites_only ? '0' : '1'}">
                            &#9733; Favourites (${Number(wv.favourites_count || 0)})
                        </button>
                    ` : ''}
                    <select class="cnm-pw-select" id="cnmPwWinSortSelect" aria-label="Sort Win Vault">
                        <option value="recent" ${filters.sort !== 'oldest' ? 'selected' : ''}>Newest first</option>
                        <option value="oldest" ${filters.sort === 'oldest' ? 'selected' : ''}>Oldest first</option>
                    </select>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" id="cnmPwApplyWinFiltersBtn" data-pw-action="apply-win-filters">
                        Apply
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-ghost" id="cnmPwWinClearFiltersBtn" data-pw-action="clear-win-filters">
                        Reset
                    </button>
                </div>
                ${canEdit && !isParentView ? `
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" id="cnmPwAddPersonalWinBtn" data-pw-action="open-create-personal-win">
                        + Add Personal Win
                    </button>
                ` : ''}
            </section>

            ${items.length > 0 ? `<div class="cnm-pw-wins-grid" id="cnmPwWinVaultGrid">${cardsHtml}</div>` : emptyWinVaultHtml}

            ${Number(wv.total_pages || 1) > 1 ? `
                <div class="cnm-pw-pagination" id="cnmPwWinVaultPagination">
                    <span style="font-size:13px;color:var(--cnm-ink-muted);">Page ${Number(wv.page || 1)} of ${Number(wv.total_pages || 1)} (${Number(wv.filtered_count || 0)} matching wins)</span>
                    <div class="cnm-pw-header-actions">
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="win-page" data-page="${Number(wv.page || 1) - 1}" ${Number(wv.page || 1) <= 1 ? 'disabled' : ''}>&larr; Previous</button>
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="win-page" data-page="${Number(wv.page || 1) + 1}" ${Number(wv.page || 1) >= Number(wv.total_pages || 1) ? 'disabled' : ''}>Next &rarr;</button>
                    </div>
                </div>
            ` : ''}
        `;
    }

    // Render Activity History Tab (Section 8)
    function renderActivityHistoryTab(ws) {
        const ah = ws.activity_history || {};
        const filters = ah.filters || {};
        const rows = Array.isArray(ah.items) ? ah.items : [];

        const tableRowsHtml = rows.map(function (r) {
            const recDatePart = String(r.recorded_at || '').substring(0, 10);
            const showRecDate = r.dates_differ && recDatePart && recDatePart !== r.study_date;
            return `<tr data-history-row-id="${escapeHtml(r.row_id)}" data-source-tool="${escapeHtml(r.source_tool)}">
                <td class="cnm-pw-history-col-date">
                    <strong>${escapeHtml(r.study_date || recDatePart || 'Ã¢â‚¬â€')}</strong>
                    ${showRecDate ? `<div style="font-size:11px;color:var(--cnm-ink-muted);margin-top:2px;">Recorded: ${escapeHtml(recDatePart)}</div>` : ''}
                </td>
                <td class="cnm-pw-history-col-activity">
                    <div style="display:flex;align-items:flex-start;gap:8px;">
                        ${r.icon_type === 'neutral_assessment' ? renderAssessmentIcon() : ''}
                        <div>
                            <strong style="color:var(--cnm-ink-primary);">${escapeHtml(r.activity_title)}</strong>
                            ${r.activity_subtitle ? `<div style="font-size:12px;color:var(--cnm-ink-muted);margin-top:2px;">${escapeHtml(r.activity_subtitle)}</div>` : ''}
                        </div>
                    </div>
                </td>
                <td class="cnm-pw-history-col-source">
                    ${renderBadge(r.source_label, 'neutral')}
                </td>
                <td class="cnm-pw-history-col-outcome">
                    ${renderBadge(r.outcome_badge, r.badge_variant)}
                    <span class="cnm-pw-outcome-text">${escapeHtml(r.outcome_label)}</span>
                </td>
                <td class="cnm-pw-history-col-action">
                    <button type="button"
                            class="cnm-pw-btn cnm-pw-btn-secondary"
                            data-pw-action="open-evidence"
                            data-evidence-key="${escapeHtml(r.evidence_key)}">
                        ${escapeHtml(r.action_label || 'View evidence')}
                    </button>
                </td>
            </tr>`;
        }).join('');

        return `
            <section class="cnm-pw-filter-bar" id="cnmPwHistoryFilterBar" aria-label="Activity History filters">
                <div class="cnm-pw-filter-group">
                    <input type="search"
                           class="cnm-pw-text-input"
                           id="cnmPwHistSearchInput"
                           placeholder="Search activity, source, or outcome..."
                           value="${escapeHtml(filters.search || '')}"
                           aria-label="Search Activity History">
                    <select class="cnm-pw-select" id="cnmPwHistSourceSelect" aria-label="Filter history by source">
                        <option value="all" ${filters.source === 'all' ? 'selected' : ''}>All sources (${Number(ah.total_all_count || 0)})</option>
                        <option value="focus_blocks" ${filters.source === 'focus_blocks' ? 'selected' : ''}>Focus Blocks</option>
                        <option value="daily_missions" ${filters.source === 'daily_missions' ? 'selected' : ''}>Daily Missions</option>
                        <option value="reinforce" ${filters.source === 'reinforce' ? 'selected' : ''}>REINFORCE Practice</option>
                        <option value="mock_autopsy" ${filters.source === 'mock_autopsy' ? 'selected' : ''}>Mock Autopsy</option>
                        <option value="weekly_review" ${filters.source === 'weekly_review' ? 'selected' : ''}>Weekly Review</option>
                        <option value="strategy_sessions" ${filters.source === 'strategy_sessions' ? 'selected' : ''}>Strategy Sessions</option>
                        <option value="rank_snapshot" ${filters.source === 'rank_snapshot' ? 'selected' : ''}>Rank Snapshot</option>
                        ${!isParentView ? `<option value="personal" ${filters.source === 'personal' ? 'selected' : ''}>Personal Wins</option>` : ''}
                        <option value="rewards" ${filters.source === 'rewards' ? 'selected' : ''}>Rewards Reversals</option>
                    </select>
                    <button type="button"
                            class="cnm-pw-preset-btn ${filters.range_only ? 'is-active' : ''}"
                            id="cnmPwHistRangeOnlyBtn"
                            data-pw-action="toggle-history-range-only"
                            data-range-only="${filters.range_only ? '0' : '1'}">
                        Selected date range only
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" id="cnmPwApplyHistFiltersBtn" data-pw-action="apply-history-filters">
                        Apply
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-ghost" id="cnmPwClearHistFiltersBtn" data-pw-action="clear-history-filters">
                        Reset
                    </button>
                </div>
            </section>

            <div class="cnm-pw-banner cnm-pw-banner-info" id="cnmPwHistoryOrderingNote" style="margin-bottom:16px;">
                <div>
                    <strong>Ordering &amp; Scope:</strong> ${escapeHtml(ah.ordering_explanation || '')}
                    <span style="color:var(--cnm-ink-muted);">${escapeHtml(ah.exclusion_note || '')}</span>
                </div>
            </div>

            ${rows.length > 0 ? `
                <div class="cnm-pw-history-wrap" id="cnmPwHistoryTableWrap">
                    <table class="cnm-pw-history-table" id="cnmPwHistoryTable">
                        <thead>
                            <tr>
                                <th class="cnm-pw-history-col-date">Date</th>
                                <th class="cnm-pw-history-col-activity">Activity</th>
                                <th class="cnm-pw-history-col-source">Source</th>
                                <th class="cnm-pw-history-col-outcome">Outcome</th>
                                <th class="cnm-pw-history-col-action">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${tableRowsHtml}
                        </tbody>
                    </table>
                </div>
            ` : `
                <section class="cnm-pw-state-card" id="cnmPwHistoryEmptyState">
                    <div class="cnm-pw-eyebrow">ACTIVITY HISTORY</div>
                    <h3 class="cnm-pw-section-title" style="margin-bottom:6px;">No meaningful committed activity matches your current selection</h3>
                    <p class="cnm-pw-page-subtitle">Completed Focus Blocks, Daily Mission outcomes, practice attempts, Mock Autopsies, Weekly Reviews, and Strategy Session trials appear here automatically.</p>
                </section>
            `}

            ${Number(ah.total_pages || 1) > 1 ? `
                <div class="cnm-pw-pagination" id="cnmPwHistoryPagination">
                    <span style="font-size:13px;color:var(--cnm-ink-muted);">Page ${Number(ah.page || 1)} of ${Number(ah.total_pages || 1)} (${Number(ah.filtered_count || 0)} entries)</span>
                    <div class="cnm-pw-header-actions">
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="history-page" data-page="${Number(ah.page || 1) - 1}" ${Number(ah.page || 1) <= 1 ? 'disabled' : ''}>&larr; Previous</button>
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="history-page" data-page="${Number(ah.page || 1) + 1}" ${Number(ah.page || 1) >= Number(ah.total_pages || 1) ? 'disabled' : ''}>Next &rarr;</button>
                    </div>
                </div>
            ` : ''}
        `;
    }

    // Render Modals & Mobile Action Sheet
    function renderModalsAndSheets(ws) {
        let html = '';

        // 1. Mobile Action Sheet for Personal Win Edit/Delete (<= 640px)
        if (state.mobileActionSheetWinId !== null && canEdit && !isParentView) {
            const winId = state.mobileActionSheetWinId;
            html += `<div class="cnm-pw-action-sheet-backdrop" id="cnmPwMobileActionSheet" role="dialog" aria-modal="true" aria-label="Personal win actions">
                <div class="cnm-pw-action-sheet">
                    <div style="font-size:12px;font-weight:700;color:var(--cnm-ink-muted);text-align:center;margin-bottom:4px;">PERSONAL WIN ACTIONS</div>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary cnm-pw-action-sheet-btn" data-pw-action="open-edit-personal-win" data-win-id="${winId}">
                        Edit Personal Win
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-danger cnm-pw-action-sheet-btn" data-pw-action="open-delete-personal-win" data-win-id="${winId}">
                        Delete Personal Win
                    </button>
                    <button type="button" class="cnm-pw-btn cnm-pw-btn-ghost cnm-pw-action-sheet-btn" data-pw-action="close-mobile-action-sheet">
                        Cancel
                    </button>
                </div>
            </div>`;
        }

        // 2. Personal Win Create / Edit Modal (Section 10)
        if (state.personalWinModal && canEdit && !isParentView) {
            const m = state.personalWinModal;
            const todayMax = (ws.date_range && ws.date_range.today_date) ? ws.date_range.today_date : '';
            html += `<div class="cnm-pw-modal-backdrop" id="cnmPwPersonalWinModal" role="dialog" aria-modal="true" aria-labelledby="cnmPwPersonalWinModalTitle">
                <div class="cnm-pw-modal-dialog">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px;">
                        <div>
                            <div class="cnm-pw-eyebrow">STUDENT-REPORTED PERSONAL WIN &middot; 0 XP</div>
                            <h2 class="cnm-pw-section-title" id="cnmPwPersonalWinModalTitle">
                                ${m.mode === 'edit' ? 'Edit Personal Win' : 'Log a Personal Win'}
                            </h2>
                        </div>
                        ${renderBadge('Student-reported', 'student_reported')}
                    </div>

                    ${m.error ? `<div class="cnm-pw-banner cnm-pw-banner-error" id="cnmPwPersonalWinFormError" role="alert">${escapeHtml(m.error)}</div>` : ''}

                    <form id="cnmPwPersonalWinForm" novalidate>
                        <div style="margin-bottom:14px;">
                            <label for="cnmPwFieldTitle" style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--cnm-ink-primary);">
                                What did you do? <span style="color:#F2B84B;">*</span>
                            </label>
                            <input type="text"
                                   class="cnm-pw-text-input"
                                   style="width:100%;"
                                   id="cnmPwFieldTitle"
                                   maxlength="180"
                                   required
                                   placeholder="e.g., Solved 15 Rotational Mechanics problems without checking hints"
                                   value="${escapeHtml(m.title || '')}">
                        </div>

                        <div style="margin-bottom:14px;">
                            <label for="cnmPwFieldWhyItMattered" style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--cnm-ink-primary);">
                                Why did this matter? <span style="font-size:11px;color:var(--cnm-ink-muted);font-weight:400;">(Optional &middot; Private to you)</span>
                            </label>
                            <textarea class="cnm-pw-textarea"
                                      id="cnmPwFieldWhyItMattered"
                                      maxlength="600"
                                      placeholder="Why was this a meaningful step forward for you?">${escapeHtml(m.why_it_mattered || '')}</textarea>
                        </div>

                        <div style="margin-bottom:14px;">
                            <label for="cnmPwFieldDescription" style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--cnm-ink-primary);">
                                Additional details / context <span style="font-size:11px;color:var(--cnm-ink-muted);font-weight:400;">(Optional)</span>
                            </label>
                            <textarea class="cnm-pw-textarea"
                                      style="min-height:64px;"
                                      id="cnmPwFieldDescription"
                                      maxlength="600"
                                      placeholder="Optional notes or context...">${escapeHtml(m.description || '')}</textarea>
                        </div>

                        <div style="margin-bottom:18px;">
                            <label for="cnmPwFieldOccurrenceDate" style="display:block;font-size:13px;font-weight:600;margin-bottom:6px;color:var(--cnm-ink-primary);">
                                When did it happen? <span style="color:#F2B84B;">*</span>
                            </label>
                            <input type="date"
                                   class="cnm-pw-date-input"
                                   id="cnmPwFieldOccurrenceDate"
                                   max="${escapeHtml(todayMax)}"
                                   required
                                   value="${escapeHtml(m.occurrence_date || todayMax)}">
                            <div style="font-size:11px;color:var(--cnm-ink-muted);margin-top:4px;">
                                Must be a valid date in your timezone on or before today (${escapeHtml(todayMax)}). Stored separately from the server recorded timestamp.
                            </div>
                        </div>

                        <div style="display:flex;justify-content:flex-end;gap:10px;">
                            <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="close-personal-win-modal">
                                Cancel
                            </button>
                            <button type="submit" class="cnm-pw-btn cnm-pw-btn-primary" id="cnmPwSubmitPersonalWinBtn" ${state.isMutating ? 'disabled' : ''}>
                                ${m.mode === 'edit' ? 'Save Personal Win Changes' : 'Save Personal Win'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>`;
        }

        // 3. Delete Personal Win Confirmation Modal
        if (state.deleteConfirmModal && canEdit && !isParentView) {
            const dm = state.deleteConfirmModal;
            html += `<div class="cnm-pw-modal-backdrop" id="cnmPwDeleteConfirmModal" role="dialog" aria-modal="true" aria-labelledby="cnmPwDeleteModalTitle">
                <div class="cnm-pw-modal-dialog" style="max-width:480px;">
                    <div class="cnm-pw-eyebrow" style="color:var(--cnm-error-text);">CONFIRM DELETION</div>
                    <h2 class="cnm-pw-section-title" id="cnmPwDeleteModalTitle" style="margin-bottom:8px;">Delete this personal win?</h2>
                    <p class="cnm-pw-page-subtitle" style="margin-bottom:16px;">
                        Are you sure you want to delete <strong>"${escapeHtml(dm.title)}"</strong> from your Win Vault? Recorded achievements from study tools are unaffected.
                    </p>
                    <div style="display:flex;justify-content:flex-end;gap:10px;">
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" data-pw-action="close-delete-modal">
                            Cancel
                        </button>
                        <button type="button"
                                class="cnm-pw-btn cnm-pw-btn-danger"
                                id="cnmPwConfirmDeleteBtn"
                                data-pw-action="confirm-delete-personal-win"
                                data-win-id="${Number(dm.winId)}"
                                data-win-version="${Number(dm.expected_win_version || 1)}"
                                ${state.isMutating ? 'disabled' : ''}>
                            Confirm Delete
                        </button>
                    </div>
                </div>
            </div>`;
        }

        // 4. Evidence Detail Modal (Section 9)
        if (state.evidenceModal) {
            const em = state.evidenceModal;
            const ev = em.data || null;
            html += `<div class="cnm-pw-modal-backdrop" id="cnmPwEvidenceModal" role="dialog" aria-modal="true" aria-labelledby="cnmPwEvidenceModalTitle">
                <div class="cnm-pw-modal-dialog">
                    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:16px;">
                        <div>
                            <div class="cnm-pw-eyebrow">EVIDENCE DETAIL &amp; PROVENANCE</div>
                            <h2 class="cnm-pw-section-title" id="cnmPwEvidenceModalTitle">
                                ${em.loading ? 'Loading Evidence Detail...' : escapeHtml((ev && ev.title) || 'Evidence Detail')}
                            </h2>
                        </div>
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-secondary" id="cnmPwCloseEvidenceModalBtn" data-pw-action="close-evidence-modal">
                            &#10005; Close
                        </button>
                    </div>

                    ${em.loading ? `<p style="color:var(--cnm-ink-secondary);">Fetching original completion snapshot and current source state...</p>` : ''}

                    ${!em.loading && em.error ? `
                        <div class="cnm-pw-banner cnm-pw-banner-error" id="cnmPwEvidenceModalError" role="alert">
                            <div>${escapeHtml(em.error)}</div>
                        </div>
                    ` : ''}

                    ${!em.loading && ev ? renderEvidenceDetailBody(ev) : ''}
                </div>
            </div>`;
        }

        return html;
    }

    function renderEvidenceDetailBody(ev) {
        const orig = ev.original_evidence || null;
        const curr = ev.current_source_state || null;
        const changes = Array.isArray(ev.subsequent_changes) ? ev.subsequent_changes : [];
        const origDetails = (orig && Array.isArray(orig.details)) ? orig.details : [];

        return `
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-bottom:14px;">
                ${ev.badge_label ? renderBadge(ev.badge_label, ev.badge_variant || 'recorded_achievement') : ''}
                ${ev.source_label ? renderBadge(ev.source_label, 'neutral') : ''}
                ${ev.validity_label ? renderBadge(ev.validity_label, ev.validity_status === 'valid' ? 'recorded_achievement' : 'warning') : ''}
                ${ev.reward_label ? renderBadge(ev.reward_label, ev.reward_reversed ? 'warning' : 'recorded_achievement') : ''}
            </div>

            <!-- 1. Original Completion / Attempt Evidence (Immutable Snapshot) -->
            <div class="cnm-pw-evidence-block" id="cnmPwEvidenceOriginalBlock">
                <div class="cnm-pw-evidence-block-title">1 &middot; Original Completion / Attempt Evidence</div>
                ${orig ? `
                    <div style="font-size:14px;font-weight:700;color:var(--cnm-ink-primary);margin-bottom:4px;" id="cnmPwEvidenceOrigTitle">
                        ${escapeHtml(orig.title || ev.title)}
                    </div>
                    <div style="font-size:13px;color:var(--cnm-ink-secondary);margin-bottom:8px;">
                        ${escapeHtml(orig.summary || '')}
                    </div>
                    <div style="display:flex;flex-wrap:wrap;gap:12px;font-size:12px;color:var(--cnm-ink-muted);">
                        ${orig.study_date ? `<span>Study/Activity Date: <strong>${escapeHtml(orig.study_date)}</strong></span>` : ''}
                        ${orig.recorded_at ? `<span>Recorded Timestamp: <strong>${escapeHtml(orig.recorded_at)}</strong></span>` : ''}
                        ${orig.version_reference ? `<span>Version Ref: <code>${escapeHtml(orig.version_reference)}</code></span>` : ''}
                    </div>
                    ${origDetails.length > 0 ? `
                        <ul style="margin:8px 0 0;padding-left:18px;font-size:12px;color:var(--cnm-ink-secondary);">
                            ${origDetails.map(function (d) { return `<li>${escapeHtml(d)}</li>`; }).join('')}
                        </ul>
                    ` : ''}
                ` : `<div style="font-size:13px;color:var(--cnm-error-text);">Original completion snapshot is unavailable.</div>`}
            </div>

            <!-- 2. Current Source State -->
            <div class="cnm-pw-evidence-block" id="cnmPwEvidenceCurrentBlock">
                <div class="cnm-pw-evidence-block-title">2 &middot; Current Source State</div>
                ${curr ? `
                    <div style="font-size:13px;font-weight:600;color:var(--cnm-ink-primary);margin-bottom:4px;" id="cnmPwEvidenceCurrTitle">
                        ${escapeHtml(curr.current_title || curr.status || 'Current state')}
                        ${curr.current_version ? `<span style="font-size:12px;color:var(--cnm-ink-muted);"> (<code>${escapeHtml(curr.current_version)}</code>)</span>` : ''}
                    </div>
                    <div style="font-size:13px;color:var(--cnm-ink-secondary);" id="cnmPwEvidenceCurrSummary">
                        ${escapeHtml(curr.summary || '')}
                    </div>
                ` : `<div style="font-size:13px;color:var(--cnm-ink-muted);">Current source state could not be determined.</div>`}
            </div>

            <!-- 3. Subsequent Corrections or Changes -->
            <div class="cnm-pw-evidence-block" id="cnmPwEvidenceChangesBlock">
                <div class="cnm-pw-evidence-block-title">3 &middot; Subsequent Corrections or Changes</div>
                ${changes.length > 0 ? `
                    <ul style="margin:0;padding-left:18px;font-size:13px;color:var(--cnm-ink-secondary);" id="cnmPwEvidenceChangesList">
                        ${changes.map(function (c) { return `<li>${escapeHtml(c)}</li>`; }).join('')}
                    </ul>
                ` : `<div style="font-size:13px;color:var(--cnm-ink-muted);">No subsequent edits, reopenings, or reversals recorded since completion.</div>`}
            </div>

            ${!isParentView && ev.private_note ? `
                <div class="cnm-pw-private-note-box" style="margin-bottom:14px;">
                    <div class="cnm-pw-private-note-label">Private note &middot; Why this mattered to me</div>
                    <div style="color:#E2E8F0;">${escapeHtml(ev.private_note)}</div>
                </div>
            ` : ''}

            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;margin-top:16px;">
                <span style="font-size:12px;color:var(--cnm-ink-muted);">Source corrections happen in the originating tool.</span>
                <div class="cnm-pw-header-actions">
                    ${ev.source_action && ev.source_action.url ? `
                        <a class="cnm-pw-btn cnm-pw-btn-primary" id="cnmPwEvidenceSourceLink" href="${escapeHtml(ev.source_action.url)}">
                            ${escapeHtml(ev.source_action.label || 'Open Source Tool')} &rarr;
                        </a>
                    ` : ''}
                </div>
            </div>
        `;
    }

    // Main Render Entry
    function renderApp() {
        const root = document.getElementById('cnmPwAppRoot');
        if (!root || !state.workspace) return;

        const ws = state.workspace;
        const dr = ws.date_range || {};
        const wv = ws.win_vault || {};
        const ah = ws.activity_history || {};

        let activeTabContent = '';
        if (state.activeTab === 'win-vault') {
            activeTabContent = renderWinVaultTab(ws);
        } else if (state.activeTab === 'activity-history') {
            activeTabContent = renderActivityHistoryTab(ws);
        } else {
            activeTabContent = renderOverviewTab(ws);
        }

        root.innerHTML = `
            <!-- Page Header -->
            <header class="cnm-pw-page-header">
                <div class="cnm-pw-header-copy">
                    <div class="cnm-pw-eyebrow">REVIEW &amp; IMPROVE &middot; CONNECTED EVIDENCE</div>
                    <h1 class="cnm-pw-page-title">Progress &amp; Wins</h1>
                    <p class="cnm-pw-page-subtitle">
                        What does my recorded work show, and what achievements can I revisit and build on?
                    </p>
                </div>
                <div class="cnm-pw-header-actions">
                    ${canEdit && !isParentView ? `
                        <button type="button" class="cnm-pw-btn cnm-pw-btn-primary" id="cnmPwHeaderAddWinBtn" data-pw-action="open-create-personal-win">
                            + Log Personal Win
                        </button>
                    ` : ''}
                </div>
            </header>

            ${renderTopBanners()}

            <!-- Date Range Selector Bar (Section 4) -->
            <section class="cnm-pw-range-bar" id="cnmPwDateRangeBar" aria-label="Study date range selector">
                <div class="cnm-pw-range-presets">
                    <button type="button"
                            class="cnm-pw-preset-btn ${dr.preset === 'this_week' ? 'is-active' : ''}"
                            id="cnmPwPresetThisWeek"
                            data-pw-action="select-range-preset"
                            data-preset="this_week">
                        This week
                    </button>
                    <button type="button"
                            class="cnm-pw-preset-btn ${dr.preset === 'last_week' ? 'is-active' : ''}"
                            id="cnmPwPresetLastWeek"
                            data-pw-action="select-range-preset"
                            data-preset="last_week">
                        Last week
                    </button>
                    <div class="cnm-pw-custom-range-form">
                        <input type="date"
                               class="cnm-pw-date-input"
                               id="cnmPwCustomStartDate"
                               value="${escapeHtml(dr.start_date || '')}"
                               aria-label="Custom range start date">
                        <span style="color:var(--cnm-ink-muted);font-size:12px;">to</span>
                        <input type="date"
                               class="cnm-pw-date-input"
                               id="cnmPwCustomEndDate"
                               value="${escapeHtml(dr.end_date || '')}"
                               aria-label="Custom range end date">
                        <button type="button"
                                class="cnm-pw-btn cnm-pw-btn-secondary"
                                id="cnmPwApplyCustomRangeBtn"
                                data-pw-action="apply-custom-range">
                            Apply Range
                        </button>
                    </div>
                </div>
                <div class="cnm-pw-range-meta">
                    <span id="cnmPwActiveRangeDisplay"><strong>${escapeHtml(dr.label || 'This week')}:</strong> ${escapeHtml(dr.range_display || '')}</span>
                    ${dr.is_week_so_far && dr.week_so_far_badge ? `
                        <span class="cnm-pw-badge cnm-pw-badge-week-so-far" id="cnmPwWeekSoFarBadge">${escapeHtml(dr.week_so_far_badge)}</span>
                    ` : ''}
                </div>
            </section>

            <!-- Primary Tabs: Overview | Win Vault | Activity history (Section 3) -->
            <div class="cnm-pw-tabs-bar">
                <nav class="cnm-pw-tabs-nav" role="tablist" aria-label="Progress & Wins sections">
                    <button type="button"
                            role="tab"
                            class="cnm-pw-tab-btn ${state.activeTab === 'overview' ? 'is-active' : ''}"
                            id="cnmPwTabOverview"
                            aria-selected="${state.activeTab === 'overview' ? 'true' : 'false'}"
                            data-pw-action="switch-tab"
                            data-tab="overview">
                        <span>Overview</span>
                    </button>
                    <button type="button"
                            role="tab"
                            class="cnm-pw-tab-btn ${state.activeTab === 'win-vault' ? 'is-active' : ''}"
                            id="cnmPwTabWinVault"
                            aria-selected="${state.activeTab === 'win-vault' ? 'true' : 'false'}"
                            data-pw-action="switch-tab"
                            data-tab="win-vault">
                        <span>Win Vault</span>
                        ${wv.total_all_count !== null && wv.total_all_count !== undefined ? `<span class="cnm-pw-tab-count">${Number(wv.total_all_count)}</span>` : ''}
                    </button>
                    <button type="button"
                            role="tab"
                            class="cnm-pw-tab-btn ${state.activeTab === 'activity-history' ? 'is-active' : ''}"
                            id="cnmPwTabActivityHistory"
                            aria-selected="${state.activeTab === 'activity-history' ? 'true' : 'false'}"
                            data-pw-action="switch-tab"
                            data-tab="activity-history">
                        <span>Activity history</span>
                        ${ah.total_all_count !== null && ah.total_all_count !== undefined ? `<span class="cnm-pw-tab-count">${Number(ah.total_all_count)}</span>` : ''}
                    </button>
                </nav>
            </div>

            <!-- Active Tab Panel -->
            <div id="cnmPwTabPanel" role="tabpanel">
                ${activeTabContent}
            </div>

            ${renderModalsAndSheets(ws)}
        `;

        bindDynamicFormListeners();
    }

    function findWinById(winId) {
        const ws = state.workspace || {};
        const items = (ws.win_vault && Array.isArray(ws.win_vault.items)) ? ws.win_vault.items : [];
        for (let i = 0; i < items.length; i++) {
            if (Number(items[i].win_id) === Number(winId)) {
                return items[i];
            }
        }
        if (ws.overview && ws.overview.suggested_win && Number(ws.overview.suggested_win.win_id) === Number(winId)) {
            return ws.overview.suggested_win;
        }
        return null;
    }

    function bindDynamicFormListeners() {
        const pForm = document.getElementById('cnmPwPersonalWinForm');
        if (pForm) {
            pForm.addEventListener('submit', function (ev) {
                ev.preventDefault();
                if (!state.personalWinModal || state.isMutating) return;

                if (state.pendingRecovery) {
                    state.personalWinModal.error = 'An unresolved operation is currently pending. Please retry or discard the pending submission before saving.';
                    renderApp();
                    return;
                }

                const titleEl = document.getElementById('cnmPwFieldTitle');
                const whyEl = document.getElementById('cnmPwFieldWhyItMattered');
                const descEl = document.getElementById('cnmPwFieldDescription');
                const dateEl = document.getElementById('cnmPwFieldOccurrenceDate');

                const titleVal = titleEl ? titleEl.value.trim() : '';
                const whyVal = whyEl ? whyEl.value.trim() : '';
                const descVal = descEl ? descEl.value.trim() : '';
                const dateVal = dateEl ? dateEl.value.trim() : '';

                state.personalWinModal.title = titleVal;
                state.personalWinModal.why_it_mattered = whyVal;
                state.personalWinModal.description = descVal;
                state.personalWinModal.occurrence_date = dateVal;

                if (!titleVal) {
                    state.personalWinModal.error = 'Please enter what you did ("What did you do?").';
                    renderApp();
                    return;
                }
                if (!/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
                    state.personalWinModal.error = 'Please enter a valid date (YYYY-MM-DD) for when it happened.';
                    renderApp();
                    return;
                }
                const todayStr = (state.workspace && state.workspace.date_range && state.workspace.date_range.today_date)
                    ? state.workspace.date_range.today_date
                    : '';
                if (todayStr && dateVal > todayStr) {
                    state.personalWinModal.error = `Personal win date cannot be in the future (today is ${todayStr}).`;
                    renderApp();
                    return;
                }

                const isEdit = state.personalWinModal.mode === 'edit';
                const endpoint = isEdit ? 'personal-win/update' : 'personal-win/create';
                const payload = {
                    action_id: generateActionId(isEdit ? 'pw_upd' : 'pw_add'),
                    title: titleVal,
                    why_it_mattered: whyVal,
                    description: descVal,
                    occurrence_date: dateVal
                };
                if (isEdit) {
                    payload.win_id = Number(state.personalWinModal.winId);
                    payload.expected_win_version = Number(state.personalWinModal.expected_win_version || 1);
                }

                executeMutation(
                    endpoint,
                    payload,
                    isEdit ? `Update personal win "${titleVal}"` : `Log personal win "${titleVal}"`,
                    function () {
                        state.personalWinModal = null;
                        state.bannerMessage = {
                            type: 'success',
                            text: isEdit ? 'Personal win updated.' : 'Personal win saved to your Win Vault.'
                        };
                    }
                );
            });
        }

        // Keep private note drafts synced as user types
        const noteInputs = document.querySelectorAll('[data-pw-private-note-input]');
        noteInputs.forEach(function (ta) {
            ta.addEventListener('input', function () {
                const wId = Number(ta.getAttribute('data-pw-private-note-input'));
                state.privateNoteDrafts[wId] = ta.value;
            });
        });
    }

    // Delegated Click Handler
    document.addEventListener('click', async function (ev) {
        const btn = ev.target.closest('[data-pw-action]');
        if (!btn) {
            // Close desktop personal win menu if clicking outside
            if (state.openCardMenuWinId !== null && !ev.target.closest('.cnm-pw-win-controls')) {
                state.openCardMenuWinId = null;
                renderApp();
            }
            return;
        }

        const action = btn.getAttribute('data-pw-action');

        if (action === 'switch-tab') {
            const nextTab = btn.getAttribute('data-tab') || 'overview';
            state.activeTab = nextTab;
            syncUrlState({ tab: nextTab });
            renderApp();
            return;
        }

        if (action === 'toggle-how-counted') {
            state.howCountedOpen = !state.howCountedOpen;
            renderApp();
            return;
        }

        if (action === 'toggle-mission-supporting') {
            state.supportingMissionsOpen = !state.supportingMissionsOpen;
            renderApp();
            return;
        }

        if (action === 'select-range-preset') {
            const preset = btn.getAttribute('data-preset') || 'this_week';
            fetchWorkspaceState({
                range_preset: preset,
                start_date: '',
                end_date: ''
            });
            return;
        }

        if (action === 'apply-custom-range') {
            const sInput = document.getElementById('cnmPwCustomStartDate');
            const eInput = document.getElementById('cnmPwCustomEndDate');
            const sVal = sInput ? sInput.value.trim() : '';
            const eVal = eInput ? eInput.value.trim() : '';
            if (!sVal || !eVal) {
                state.bannerMessage = { type: 'error', text: 'Please select both a start date and an end date for a custom range.' };
                renderApp();
                return;
            }
            if (sVal > eVal) {
                state.bannerMessage = { type: 'error', text: 'Start date cannot be after end date.' };
                renderApp();
                return;
            }
            fetchWorkspaceState({
                range_preset: 'custom',
                start_date: sVal,
                end_date: eVal
            });
            return;
        }

        if (action === 'apply-win-filters') {
            const searchEl = document.getElementById('cnmPwWinSearchInput');
            const sourceEl = document.getElementById('cnmPwWinSourceSelect');
            const fromEl = document.getElementById('cnmPwWinDateFrom');
            const toEl = document.getElementById('cnmPwWinDateTo');
            const sortEl = document.getElementById('cnmPwWinSortSelect');
            fetchWorkspaceState({
                tab: 'win-vault',
                win_search: searchEl ? searchEl.value.trim() : '',
                win_source: sourceEl ? sourceEl.value : 'all',
                win_date_from: fromEl ? fromEl.value : '',
                win_date_to: toEl ? toEl.value : '',
                win_sort: sortEl ? sortEl.value : 'recent',
                win_page: '1'
            });
            return;
        }

        if (action === 'toggle-win-fav-filter') {
            const nextFavOnly = btn.getAttribute('data-fav-only') === '1';
            fetchWorkspaceState({
                tab: 'win-vault',
                favourites_only: nextFavOnly ? '1' : '0',
                win_page: '1'
            });
            return;
        }

        if (action === 'clear-win-filters') {
            fetchWorkspaceState({
                tab: 'win-vault',
                win_search: '',
                win_source: 'all',
                win_date_from: '',
                win_date_to: '',
                favourites_only: '0',
                win_sort: 'recent',
                win_page: '1'
            });
            return;
        }

        if (action === 'win-page') {
            const page = Math.max(1, Number(btn.getAttribute('data-page') || 1));
            fetchWorkspaceState({
                tab: 'win-vault',
                win_page: String(page)
            });
            return;
        }

        if (action === 'apply-history-filters') {
            const hSearchEl = document.getElementById('cnmPwHistSearchInput');
            const hSourceEl = document.getElementById('cnmPwHistSourceSelect');
            fetchWorkspaceState({
                tab: 'activity-history',
                history_search: hSearchEl ? hSearchEl.value.trim() : '',
                history_source: hSourceEl ? hSourceEl.value : 'all',
                history_page: '1'
            });
            return;
        }

        if (action === 'toggle-history-range-only') {
            const nextRangeOnly = btn.getAttribute('data-range-only') === '1';
            fetchWorkspaceState({
                tab: 'activity-history',
                history_range_only: nextRangeOnly ? '1' : '0',
                history_page: '1'
            });
            return;
        }

        if (action === 'clear-history-filters') {
            fetchWorkspaceState({
                tab: 'activity-history',
                history_search: '',
                history_source: 'all',
                history_range_only: '0',
                history_page: '1'
            });
            return;
        }

        if (action === 'history-page') {
            const page = Math.max(1, Number(btn.getAttribute('data-page') || 1));
            fetchWorkspaceState({
                tab: 'activity-history',
                history_page: String(page)
            });
            return;
        }

        if (action === 'open-evidence') {
            const evKey = btn.getAttribute('data-evidence-key') || '';
            openEvidenceDetail(evKey);
            return;
        }

        if (action === 'close-evidence-modal') {
            closeEvidenceDetail();
            return;
        }

        if (action === 'open-create-personal-win') {
            if (!canEdit || isParentView) return;
            const todayStr = (state.workspace && state.workspace.date_range && state.workspace.date_range.today_date)
                ? state.workspace.date_range.today_date
                : '';
            state.personalWinModal = {
                mode: 'create',
                winId: 0,
                title: '',
                description: '',
                why_it_mattered: '',
                occurrence_date: todayStr,
                expected_win_version: 1,
                error: ''
            };
            renderApp();
            return;
        }

        if (action === 'open-personal-win-menu') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            if (isMobileViewport()) {
                state.mobileActionSheetWinId = winId;
                state.openCardMenuWinId = null;
            } else {
                state.openCardMenuWinId = (state.openCardMenuWinId === winId) ? null : winId;
                state.mobileActionSheetWinId = null;
            }
            renderApp();
            return;
        }

        if (action === 'close-mobile-action-sheet') {
            state.mobileActionSheetWinId = null;
            renderApp();
            return;
        }

        if (action === 'open-edit-personal-win') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const winObj = findWinById(winId);
            state.openCardMenuWinId = null;
            state.mobileActionSheetWinId = null;
            if (!winObj || !winObj.is_personal_win) return;
            state.personalWinModal = {
                mode: 'edit',
                winId: winId,
                title: winObj.title || '',
                description: winObj.description || '',
                why_it_mattered: winObj.why_it_mattered || '',
                occurrence_date: winObj.occurrence_date || '',
                expected_win_version: Number(winObj.version || 1),
                error: ''
            };
            renderApp();
            return;
        }

        if (action === 'close-personal-win-modal') {
            state.personalWinModal = null;
            renderApp();
            return;
        }

        if (action === 'open-delete-personal-win') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const winObj = findWinById(winId);
            state.openCardMenuWinId = null;
            state.mobileActionSheetWinId = null;
            if (!winObj || !winObj.is_personal_win) return;
            state.deleteConfirmModal = {
                winId: winId,
                title: winObj.title || 'Personal win',
                expected_win_version: Number(winObj.version || 1)
            };
            renderApp();
            return;
        }

        if (action === 'close-delete-modal') {
            state.deleteConfirmModal = null;
            renderApp();
            return;
        }

        if (action === 'confirm-delete-personal-win') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const winVer = Number(btn.getAttribute('data-win-version') || 1);
            executeMutation(
                'personal-win/delete',
                {
                    action_id: generateActionId('pw_del'),
                    win_id: winId,
                    expected_win_version: winVer
                },
                `Delete personal win #${winId}`,
                function () {
                    state.deleteConfirmModal = null;
                    state.bannerMessage = { type: 'success', text: 'Personal win deleted.' };
                }
            );
            return;
        }

        if (action === 'toggle-favourite') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const nextFav = btn.getAttribute('data-next-favourite') === '1';
            const winVer = Number(btn.getAttribute('data-win-version') || 1);
            executeMutation(
                'favourite',
                {
                    action_id: generateActionId('pw_fav'),
                    win_id: winId,
                    favourite: nextFav,
                    expected_win_version: winVer
                },
                nextFav ? `Mark win #${winId} as favourite` : `Remove win #${winId} from favourites`
            );
            return;
        }

        if (action === 'toggle-private-note-editor') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const winObj = findWinById(winId);
            const currentlyOpen = Boolean(state.openPrivateNoteEditors[winId]);
            if (currentlyOpen) {
                delete state.openPrivateNoteEditors[winId];
            } else {
                state.openPrivateNoteEditors[winId] = true;
                if (state.privateNoteDrafts[winId] === undefined && winObj) {
                    state.privateNoteDrafts[winId] = winObj.private_note || '';
                }
            }
            renderApp();
            return;
        }

        if (action === 'save-private-note') {
            const winId = Number(btn.getAttribute('data-win-id') || 0);
            const winVer = Number(btn.getAttribute('data-win-version') || 1);
            const inputEl = document.getElementById(`cnmPwPrivateNoteInput_${winId}`);
            const noteVal = inputEl ? inputEl.value.trim() : (state.privateNoteDrafts[winId] || '');
            state.privateNoteDrafts[winId] = noteVal;
            executeMutation(
                'private-note',
                {
                    action_id: generateActionId('pw_note'),
                    win_id: winId,
                    private_note: noteVal,
                    expected_win_version: winVer
                },
                `Save private note on win #${winId}`,
                function () {
                    delete state.openPrivateNoteEditors[winId];
                    state.bannerMessage = { type: 'success', text: 'Private note saved.' };
                }
            );
            return;
        }

        if (action === 'copy-draft-text') {
            const pr = state.pendingRecovery;
            if (!pr || !pr.payload) return;
            const p = pr.payload;
            let textToCopy = '';
            if (p.title) textToCopy += `Title: ${p.title}\n`;
            if (p.occurrence_date) textToCopy += `Date: ${p.occurrence_date}\n`;
            if (p.why_it_mattered) textToCopy += `Why it mattered: ${p.why_it_mattered}\n`;
            if (p.description) textToCopy += `Notes: ${p.description}\n`;
            if (p.private_note) textToCopy += `Private note: ${p.private_note}\n`;
            if (!textToCopy) textToCopy = JSON.stringify(p, null, 2);
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(textToCopy).then(function () {
                    state.bannerMessage = { type: 'success', text: 'Draft text copied to clipboard.' };
                    renderApp();
                }).catch(async function () {
                    if (window.CNMUI) {
                        await window.CNMUI.prompt('Copy your draft text:', {
                            title: 'Copy Draft Text',
                            defaultValue: textToCopy,
                            confirmText: 'Done',
                            cancelText: 'Close'
                        });
                    }
                });
            } else if (window.CNMUI) {
                await window.CNMUI.prompt('Copy your draft text:', {
                    title: 'Copy Draft Text',
                    defaultValue: textToCopy,
                    confirmText: 'Done',
                    cancelText: 'Close'
                });
            }
            return;
        }

        if (action === 'retry-pending-recovery') {
            if (!state.pendingRecovery) return;
            const pr = state.pendingRecovery;

            // Authentication recovery handoff: refresh nonce before retrying save
            if (pr.auth_expired) {
                state.isMutating = true;
                renderApp();
                try {
                    const authRes = await fetch('/dashboard/refocus/progress-wins/auth-session', {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json' }
                    });
                    const authData = await authRes.json();
                    if (!authData || !authData.authenticated) {
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'warning',
                            text: 'Still not signed in. Please sign in in another tab first, then click Retry Save.'
                        };
                        renderApp();
                        return;
                    }
                    if (Number(authData.user_id) !== studentId) {
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'error',
                            text: `Signed in as user #${authData.user_id}, but this pending draft belongs to student #${studentId}. Please sign in to the correct account.`
                        };
                        renderApp();
                        return;
                    }
                    if (authData.nonce) {
                        restNonce = String(authData.nonce);
                    }
                    pr.auth_expired = false;
                    state.isMutating = false;
                } catch (authErr) {
                    state.isMutating = false;
                    state.bannerMessage = {
                        type: 'error',
                        text: 'Could not verify sign-in status. Please check your network connection and retry.'
                    };
                    renderApp();
                    return;
                }
            }

            executeMutation(pr.endpoint, pr.payload, pr.description, function () {
                state.personalWinModal = null;
                state.deleteConfirmModal = null;
                state.bannerMessage = { type: 'success', text: 'Recovered update saved.' };
            });
            return;
        }

        if (action === 'discard-pending-recovery') {
            const pr = state.pendingRecovery;
            if (!pr) {
                clearPendingRecovery();
                renderApp();
                return;
            }

            // Ambiguous Save Disposal: For an unresolved request whose commit status is unknown,
            // query authoritative action status and request server-side cancellation before allowing disposal.
            if (pr.unresolved) {
                state.isMutating = true;
                renderApp();
                try {
                    const statusRes = await fetch(`${restBaseUrl}/action-status?action_id=${encodeURIComponent(pr.action_id)}`, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            'X-WP-Nonce': restNonce,
                            'Accept': 'application/json'
                        }
                    });

                    // 1. Session / Nonce expired (401 or 403 rest_cookie_invalid_nonce)
                    if (statusRes.status === 401) {
                        pr.failed = true;
                        pr.auth_expired = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'warning',
                            text: 'Your WordPress session has expired. Please sign in or refresh your session to reconcile your draft.'
                        };
                        renderApp();
                        return;
                    }

                    let statusJson = null;
                    try {
                        statusJson = await statusRes.json();
                    } catch (parseErr) {
                        statusJson = null;
                    }

                    if (statusRes.status === 403 && statusJson && (statusJson.code === 'rest_cookie_invalid_nonce' || statusJson.code === 'authentication_required')) {
                        pr.failed = true;
                        pr.auth_expired = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'warning',
                            text: 'Your session token has expired. Please refresh your session before discarding.'
                        };
                        renderApp();
                        return;
                    }

                    // 2. HTTP failure, 503, genuine permission 403, or invalid response: PRESERVE envelope!
                    if (!statusRes.ok || !statusJson || statusRes.status === 503 || statusRes.status === 403) {
                        pr.failed = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'error',
                            text: (statusJson && statusJson.message)
                                ? statusJson.message
                                : 'Could not verify whether this update was saved on the server. Your pending draft is preserved.'
                        };
                        renderApp();
                        return;
                    }

                    // 3. Validate response schema
                    if (typeof statusJson.status !== 'string' || statusJson.action_id !== pr.action_id) {
                        pr.failed = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'error',
                            text: 'Received an invalid status confirmation from the server. Your pending draft is preserved.'
                        };
                        renderApp();
                        return;
                    }

                    // 4. Committed: Authoritative result already committed! Reconcile workspace and prevent duplicate submission
                    if (statusJson.status === 'committed') {
                        clearPendingRecovery();
                        if (statusJson.workspace) {
                            state.workspace = statusJson.workspace;
                        }
                        state.personalWinModal = null;
                        state.deleteConfirmModal = null;
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'info',
                            text: 'This update was already recorded on the server. Your workspace has been updated to reflect it.'
                        };
                        renderApp();
                        return;
                    }

                    // 5. Already Cancelled on server: safe to discard local copy
                    if (statusJson.status === 'cancelled') {
                        clearPendingRecovery();
                        state.personalWinModal = null;
                        state.deleteConfirmModal = null;
                        state.isMutating = false;
                        state.bannerMessage = { type: 'info', text: 'Local draft discarded.' };
                        renderApp();
                        return;
                    }

                    // 6. Expired/Unknown: Cannot authoritatively verify commit
                    if (statusJson.status === 'unknown') {
                        pr.failed = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'warning',
                            text: 'Server history expired; cannot verify whether this update committed. Your pending draft is preserved.'
                        };
                        renderApp();
                        return;
                    }

                    // 7. Not Found on server: Invoke dedicated cancellation endpoint POST /action-cancel
                    if (statusJson.status === 'not_found') {
                        const cancelRes = await fetch(`${restBaseUrl}/action-cancel`, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'X-WP-Nonce': restNonce,
                                'Content-Type': 'application/json',
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ action_id: pr.action_id })
                        });

                        if (cancelRes.status === 401) {
                            pr.failed = true;
                            pr.auth_expired = true;
                            pr.unresolved = true;
                            savePendingRecovery(pr);
                            state.isMutating = false;
                            state.bannerMessage = {
                                type: 'warning',
                                text: 'Your WordPress session has expired. Please sign in or refresh your session to reconcile your draft.'
                            };
                            renderApp();
                            return;
                        }

                        let cancelJson = null;
                        try {
                            cancelJson = await cancelRes.json();
                        } catch (parseCancelErr) {
                            cancelJson = null;
                        }

                        if (cancelRes.status === 403 && cancelJson && (cancelJson.code === 'rest_cookie_invalid_nonce' || cancelJson.code === 'authentication_required')) {
                            pr.failed = true;
                            pr.auth_expired = true;
                            pr.unresolved = true;
                            savePendingRecovery(pr);
                            state.isMutating = false;
                            state.bannerMessage = {
                                type: 'warning',
                                text: 'Your session token has expired. Please refresh your session before discarding.'
                            };
                            renderApp();
                            return;
                        }

                        if (!cancelRes.ok || !cancelJson || cancelRes.status === 503 || cancelRes.status === 403) {
                            pr.failed = true;
                            pr.unresolved = true;
                            savePendingRecovery(pr);
                            state.isMutating = false;
                            state.bannerMessage = {
                                type: 'error',
                                text: (cancelJson && cancelJson.message)
                                    ? cancelJson.message
                                    : 'Could not safely cancel this operation on the server. Your pending draft is preserved.'
                            };
                            renderApp();
                            return;
                        }

                        if (cancelJson.status === 'committed') {
                            clearPendingRecovery();
                            if (cancelJson.workspace) {
                                state.workspace = cancelJson.workspace;
                            }
                            state.personalWinModal = null;
                            state.deleteConfirmModal = null;
                            state.isMutating = false;
                            state.bannerMessage = {
                                type: 'info',
                                text: 'This update was already recorded on the server. Your workspace has been updated to reflect it.'
                            };
                            renderApp();
                            return;
                        }

                        if (cancelJson.status === 'cancelled') {
                            clearPendingRecovery();
                            state.personalWinModal = null;
                            state.deleteConfirmModal = null;
                            state.isMutating = false;
                            state.bannerMessage = { type: 'info', text: 'Local draft discarded.' };
                            renderApp();
                            return;
                        }

                        // Unknown or unexpected cancellation response: preserve envelope!
                        pr.failed = true;
                        pr.unresolved = true;
                        savePendingRecovery(pr);
                        state.isMutating = false;
                        state.bannerMessage = {
                            type: 'warning',
                            text: (cancelJson && cancelJson.message) ? cancelJson.message : 'Server could not confirm cancellation. Your pending draft is preserved.'
                        };
                        renderApp();
                        return;
                    }

                    // Unrecognized status: preserve envelope
                    pr.failed = true;
                    pr.unresolved = true;
                    savePendingRecovery(pr);
                    state.isMutating = false;
                    state.bannerMessage = {
                        type: 'error',
                        text: 'Unrecognized server status. Your pending draft is preserved.'
                    };
                    renderApp();
                    return;

                } catch (statusErr) {
                    pr.failed = true;
                    pr.unresolved = true;
                    savePendingRecovery(pr);
                    state.isMutating = false;
                    state.bannerMessage = {
                        type: 'error',
                        text: 'Could not verify whether this update was saved on the server. Your pending draft is preserved.'
                    };
                    renderApp();
                    return;
                }
            }

            clearPendingRecovery();
            state.personalWinModal = null;
            state.deleteConfirmModal = null;
            state.bannerMessage = { type: 'info', text: 'Local draft discarded.' };
            renderApp();
            return;
        }

        if (action === 'resolve-conflict-keep-server') {
            clearPendingRecovery();
            state.conflictState = null;
            state.personalWinModal = null;
            state.deleteConfirmModal = null;
            state.bannerMessage = { type: 'info', text: 'Kept latest server version.' };
            renderApp();
            return;
        }

        if (action === 'resolve-conflict-apply-mine') {
            if (!state.conflictState) return;
            const cs = state.conflictState;
            const retryPayload = Object.assign({}, cs.payload, {
                action_id: generateActionId('pw_conflict_apply'),
                expected_version: Number(cs.current_version || 1),
                expected_win_version: Number(cs.current_win_version || 1)
            });
            clearPendingRecovery();
            state.conflictState = null;
            executeMutation(cs.endpoint, retryPayload, cs.description, function () {
                state.personalWinModal = null;
                state.deleteConfirmModal = null;
                state.bannerMessage = { type: 'success', text: 'Changes applied on latest version.' };
            });
            return;
        }

        if (action === 'dismiss-banner') {
            state.bannerMessage = null;
            renderApp();
            return;
        }
    });

    // Boot Initialization
    initMobileDrawer();
    state.pendingRecovery = readPendingRecovery();
    if (state.workspace && state.workspace.initial_evidence_detail) {
        const initEv = state.workspace.initial_evidence_detail;
        state.evidenceModal = {
            loading: false,
            key: initEv.evidence_key || '',
            data: initEv.status === 'unavailable' ? null : initEv,
            error: initEv.status === 'unavailable' ? (initEv.error_message || 'Evidence unavailable') : ''
        };
    }
    renderApp();
})();
