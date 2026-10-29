/**
 * CNM REFOCUS — 90-Day Blueprint v1 Interactive Controller
 *
 * Scope: Standalone `/dashboard/refocus/blueprint` route.
 * Guarantees:
 * - Zero mutations on page load or when opening "Plan this week" / "Adjust blueprint".
 * - Preview-before-overwrite regeneration (`POST /blueprint/draft` with `preview_only: true`).
 * - Concurrency guard (`expected_version`, HTTP 409 conflict banner — no silent overwrites).
 * - User-scoped unsaved recovery draft (`cnm_bp_recovery_v1_u{studentId}`) on save failure with Retry.
 * - Explicit selective handoff to Weekly Planner (`POST /blueprint/publish` with `selected_task_ids`),
 *   preserving identifiers (`blueprint_task_id`) and preventing duplicates on retries/double-clicks.
 * - Accessible modals & mobile drawer (`Escape` closes, focus returned, >= 44px touch targets).
 */
(function () {
    'use strict';

    const shell = document.getElementById('cnmBpShell');
    if (!shell) {
        return;
    }

    // Mobile Program Navigation Drawer (active across ok, restricted, and unavailable states)
    const navDrawer = document.getElementById('cnmRhNavDrawer');
    const menuBtn = document.getElementById('cnmRhMenuBtn');
    const closeDrawerBtn = document.getElementById('cnmRhDrawerCloseBtn');
    const drawerBackdrop = document.getElementById('cnmRhBackdrop');

    function openNavDrawer() {
        if (!navDrawer) return;
        navDrawer.classList.add('is-open');
        if (drawerBackdrop) drawerBackdrop.classList.add('is-open');
        if (menuBtn) menuBtn.setAttribute('aria-expanded', 'true');
        if (closeDrawerBtn) closeDrawerBtn.focus();
    }

    function closeNavDrawer(returnFocus) {
        if (!navDrawer || !navDrawer.classList.contains('is-open')) return;
        navDrawer.classList.remove('is-open');
        if (drawerBackdrop) drawerBackdrop.classList.remove('is-open');
        if (menuBtn) {
            menuBtn.setAttribute('aria-expanded', 'false');
            if (returnFocus) menuBtn.focus();
        }
    }

    if (menuBtn) menuBtn.addEventListener('click', openNavDrawer);
    if (closeDrawerBtn) closeDrawerBtn.addEventListener('click', function () { closeNavDrawer(true); });
    if (drawerBackdrop) drawerBackdrop.addEventListener('click', function () { closeNavDrawer(true); });

    const pageStatus = shell.getAttribute('data-page-status') || 'ok';
    const initialJsonEl = document.getElementById('cnmBpInitialStateJson');
    if (pageStatus !== 'ok' || !initialJsonEl) {
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') closeNavDrawer(true);
        });
        return;
    }

    let initialBlueprint = {};
    try {
        initialBlueprint = JSON.parse(initialJsonEl.textContent || '{}') || {};
    } catch (e) {
        initialBlueprint = {};
    }

    const studentId = parseInt(shell.getAttribute('data-student-id') || '0', 10) || 0;
    const canEdit = shell.getAttribute('data-can-edit') === '1';
    const isParentView = shell.getAttribute('data-is-parent-view') === '1';
    const restBaseUrl = (shell.getAttribute('data-rest-base-url') || '').replace(/\/+$/, '');
    const restNonce = shell.getAttribute('data-rest-nonce') || '';
    const recoveryStorageKey = 'cnm_bp_recovery_v1_u' + String(studentId);

    const state = {
        blueprint: initialBlueprint,
        selectedPhaseNum: resolveInitialPhaseNum(initialBlueprint),
        mobileGoalExpanded: false,
        activeModalId: null,
        lastFocusEl: null,
        inFlightSave: false,
        inFlightPublish: false,
        inFlightPreview: false,
        editingPhaseNum: 1,
        editingPhaseDraft: null,
        previewContextOverrides: {},
        previewResult: null,
        selectedWeekTaskIds: new Set(),
        weekSelectionInitialized: false,
    };

    function resolveInitialPhaseNum(bp) {
        const phases = Array.isArray(bp && bp.phase_plans) ? bp.phase_plans : [];
        for (let i = 0; i < phases.length; i++) {
            if (phases[i] && phases[i].is_current_phase) {
                return parseInt(phases[i].phase_num, 10) || 1;
            }
        }
        return phases[0] ? (parseInt(phases[0].phase_num, 10) || 1) : 1;
    }

    function escHtml(val) {
        return String(val == null ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function deepClone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    /* ------------------------------------------------------------------
     * User-Scoped Unsaved Recovery Storage (`cnm_bp_recovery_v1_u{id}`)
     * ------------------------------------------------------------------ */
    function readRecoveryDraft() {
        if (!canEdit || studentId <= 0) return null;
        try {
            const raw = window.localStorage.getItem(recoveryStorageKey);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object' || parseInt(parsed.student_id, 10) !== studentId) {
                return null;
            }
            return parsed;
        } catch (e) {
            return null;
        }
    }

    function writeRecoveryDraft(kind, payload, errorMessage) {
        if (!canEdit || studentId <= 0) return;
        const record = {
            student_id: studentId,
            kind: kind,
            base_version: getCurrentVersion(),
            saved_at_iso: new Date().toISOString(),
            payload: payload,
            last_error: errorMessage || null,
        };
        try {
            window.localStorage.setItem(recoveryStorageKey, JSON.stringify(record));
        } catch (e) {
            // Keep in-memory fallback if storage quota is restricted
            state.memoryRecoveryFallback = record;
        }
        state.memoryRecoveryFallback = record;
        renderRecoveryBanner();
    }

    function clearRecoveryDraft() {
        state.memoryRecoveryFallback = null;
        try {
            window.localStorage.removeItem(recoveryStorageKey);
        } catch (e) {}
        renderRecoveryBanner();
    }

    function getActiveRecoveryRecord() {
        return state.memoryRecoveryFallback || readRecoveryDraft();
    }

    function renderRecoveryBanner() {
        const banner = document.getElementById('cnmBpRecoveryBanner');
        const titleEl = document.getElementById('cnmBpRecoveryTitle');
        const descEl = document.getElementById('cnmBpRecoveryDesc');
        if (!banner) return;

        const rec = getActiveRecoveryRecord();
        if (!rec || !canEdit) {
            banner.hidden = true;
            return;
        }

        const kindLabel = rec.kind === 'phase'
            ? 'unsaved phase priorities & milestone edits'
            : 'unsaved goal, dates & weekly availability edits';
        if (titleEl) {
            titleEl.textContent = rec.last_error
                ? 'Save failed — unsaved recovery draft preserved'
                : 'Unsaved recovery draft — not yet saved to server';
        }
        if (descEl) {
            descEl.textContent = (rec.last_error ? (rec.last_error + ' ') : '')
                + 'Your ' + kindLabel + ' are preserved locally for your account. Retry saving to persist them to your Blueprint.';
        }
        banner.hidden = false;
    }

    function getCurrentVersion() {
        const meta = (state.blueprint && state.blueprint.meta) || {};
        return typeof meta.version === 'number' ? meta.version : (parseInt(meta.version || '0', 10) || 0);
    }

    /* ------------------------------------------------------------------
     * REST Fetch Helper
     * ------------------------------------------------------------------ */
    async function apiRequest(endpoint, method, bodyObj) {
        let url = restBaseUrl + endpoint;
        if (studentId > 0 && isParentView) {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'student_id=' + encodeURIComponent(String(studentId));
        }
        const opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-WP-Nonce': restNonce,
            },
        };
        if (bodyObj !== undefined && method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(bodyObj);
        }
        let resp;
        try {
            resp = await window.fetch(url, opts);
        } catch (networkErr) {
            return {
                ok: false,
                status: 0,
                data: {
                    error: 'Network connection interrupted while reaching your Blueprint service.',
                    retryable: true,
                },
            };
        }

        let json = {};
        try {
            json = await resp.json();
        } catch (parseErr) {
            json = { error: 'Unexpected response from server (HTTP ' + resp.status + ').' };
        }
        return {
            ok: resp.ok,
            status: resp.status,
            data: json,
        };
    }

    /* ------------------------------------------------------------------
     * Live Feedback & Conflict Banners
     * ------------------------------------------------------------------ */
    function showLiveNotice(title, description) {
        const box = document.getElementById('cnmBpLiveNotice');
        const tEl = document.getElementById('cnmBpLiveNoticeTitle');
        const dEl = document.getElementById('cnmBpLiveNoticeDesc');
        if (!box) return;
        if (tEl) tEl.textContent = title || 'Updated';
        if (dEl) dEl.textContent = description || '';
        box.hidden = false;
    }

    function hideLiveNotice() {
        const box = document.getElementById('cnmBpLiveNotice');
        if (box) box.hidden = true;
    }

    function showConflictBanner(message) {
        const box = document.getElementById('cnmBpConflictBanner');
        const dEl = document.getElementById('cnmBpConflictDesc');
        if (!box) return;
        if (dEl && message) dEl.textContent = message;
        box.hidden = false;
    }

    function hideConflictBanner() {
        const box = document.getElementById('cnmBpConflictBanner');
        if (box) box.hidden = true;
    }

    /* ------------------------------------------------------------------
     * SVG & Pill Render Helpers (Matching PHP SSR 1:1)
     * ------------------------------------------------------------------ */
    function renderSubjectIconSvg(subjectKey) {
        switch (subjectKey) {
            case 'physics':
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(30 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(150 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4.2" transform="rotate(90 12 12)"/></svg>';
            case 'chemistry':
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 2v6.2L4.8 18.5A2 2 0 0 0 6.6 21h10.8a2 2 0 0 0 1.8-2.5L14 8.2V2"/><path d="M8.5 2h7"/><path d="M6.8 15h10.4"/></svg>';
            case 'mathematics':
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19h16"/><path d="M4 15c3-6 5-9 8-9s5 3 8 9"/><circle cx="12" cy="6" r="1.5"/></svg>';
            case 'biology':
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>';
            default:
                return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 12h8"/></svg>';
        }
    }

    function renderCriterionIconSvg(iconKind) {
        if (iconKind === 'document') {
            return '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--doc" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-icon-kind="document"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6"/><path d="M9 12h6"/><path d="M9 16h4"/></svg>';
        }
        if (iconKind === 'verified_check') {
            return '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--verified" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" data-icon-kind="verified_check"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.3 2.3 4.7-5"/></svg>';
        }
        return '<svg class="cnm-bp-crit-icon cnm-bp-crit-icon--empty" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.95" aria-hidden="true" data-icon-kind="circle_empty"><circle cx="12" cy="12" r="8.5"/></svg>';
    }

    function renderStatusPillHtml(planStatus) {
        const pState = (planStatus && planStatus.state) || 'provisional';
        const pillText = (planStatus && planStatus.pill_text) || 'Provisional draft';
        const pillKind = planStatus && planStatus.pill_action_kind;
        const pillTarget = planStatus && planStatus.pill_action_target;
        const isEst = pState === 'established';
        const icon = isEst
            ? '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.3 2.3 4.7-5"/></svg>'
            : '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4.5"/><path d="M12 16h.01"/></svg>';
        const cls = 'cnm-bp-status-pill' + (isEst ? ' cnm-bp-status-pill--established' : '');

        if (!canEdit || !pillKind || isEst) {
            return '<span class="' + escHtml(cls + ' cnm-bp-status-pill--static') + '" data-plan-status-state="' + escHtml(pState) + '">' + icon + '<span>' + escHtml(pillText) + '</span></span>';
        }
        if (pillKind === 'link' && pillTarget) {
            return '<a class="' + escHtml(cls) + '" href="' + escHtml(pillTarget) + '" data-plan-status-state="' + escHtml(pState) + '">' + icon + '<span>' + escHtml(pillText) + '</span></a>';
        }
        if (pillKind === 'modal') {
            return '<button type="button" class="' + escHtml(cls) + '" data-bp-action="open-adjust-modal" data-plan-status-state="' + escHtml(pState) + '">' + icon + '<span>' + escHtml(pillText) + '</span></button>';
        }
        if (pillKind === 'action' && pillTarget === 'save_blueprint') {
            return '<button type="button" class="' + escHtml(cls) + '" data-bp-action="save-provisional-now" data-plan-status-state="' + escHtml(pState) + '">' + icon + '<span>' + escHtml(pillText) + '</span></button>';
        }
        return '<span class="' + escHtml(cls) + '" data-plan-status-state="' + escHtml(pState) + '">' + icon + '<span>' + escHtml(pillText) + '</span></span>';
    }

    function ratingValueClass(code) {
        if (code === 'C') return 'cnm-bp-rating-val--c';
        if (code === 'B') return 'cnm-bp-rating-val--b';
        if (code === 'A') return 'cnm-bp-rating-val--a';
        if (code === 'N/A') return 'cnm-bp-rating-val--na';
        return 'cnm-bp-rating-val--unrated';
    }

    function criterionPillClass(statusKey) {
        let cls = 'cnm-bp-crit-pill';
        if (statusKey === 'independent_verified') cls += ' cnm-bp-crit-pill--verified';
        else if (statusKey === 'self_reported_complete') cls += ' cnm-bp-crit-pill--self';
        else if (statusKey === 'assisted_practice') cls += ' cnm-bp-crit-pill--assisted';
        return cls;
    }

    /* ------------------------------------------------------------------
     * Full Reactive Page Re-Renderer (Desktop + Mobile)
     * ------------------------------------------------------------------ */
    function renderAll() {
        const bp = state.blueprint || {};
        const gh = bp.goal_and_horizon || {};
        const ps = bp.plan_status || {};
        const rs = bp.review_schedule || {};
        const phases = Array.isArray(bp.phase_plans) ? bp.phase_plans : [];
        const cap = bp.capacity_card || {};
        const mentor = bp.mentor_guidance || {};
        const upstream = bp.upstream_changes || {};

        // Update Hero Title & Subtitle
        const h1 = document.getElementById('cnmBpPageHeading');
        const sub = document.getElementById('cnmBpPageSubtitle');
        if (h1 && gh.heading) h1.textContent = gh.heading;
        if (sub && gh.subtitle) sub.textContent = gh.subtitle;

        // Upstream Banner
        const upBanner = document.getElementById('cnmBpUpstreamBanner');
        const upDesc = document.getElementById('cnmBpUpstreamDesc');
        if (upBanner) {
            if (canEdit && upstream.has_changes) {
                if (upDesc) upDesc.textContent = upstream.summary || '';
                upBanner.hidden = false;
            } else {
                upBanner.hidden = true;
            }
        }

        // Resolve active selected phase
        let activePhase = phases[0] || {
            phase_num: 1,
            badge_num: '01',
            title: 'Build foundations',
            summary: '',
            days_label: 'Days 1 – 30',
            date_range_short: '',
            days_count: 30,
            priorities: [],
            milestone: { title: '', target_date_label: '', criteria: [] },
        };
        for (let i = 0; i < phases.length; i++) {
            if (parseInt(phases[i].phase_num, 10) === state.selectedPhaseNum) {
                activePhase = phases[i];
                break;
            }
        }
        const activePrios = Array.isArray(activePhase.priorities) ? activePhase.priorities : [];
        const activeMs = activePhase.milestone || {};
        const activeCrits = Array.isArray(activeMs.criteria) ? activeMs.criteria : [];
        const totalDays = parseInt(gh.total_days || '90', 10) || 90;
        const statusPillHtml = renderStatusPillHtml(ps);
        const plannerUrl = cap.planner_url || '/dashboard?from=blueprint&refocus_tab=week#plan';
        const reviewUrl = rs.weekly_review_url || '/dashboard?refocus_tab=review#plan';

        // 1. Re-render Desktop Root
        const desktopRoot = document.getElementById('cnmBpDesktopRoot');
        if (desktopRoot) {
            let subActionsHtml = '';
            const acts = Array.isArray(ps.actions) ? ps.actions : [];
            if (canEdit && acts.length > 1) {
                subActionsHtml = '<div class="cnm-bp-status-subactions">' + acts.map(function (a) {
                    if (a.kind === 'link' && a.url) {
                        return '<a class="cnm-bp-link-action" href="' + escHtml(a.url) + '">' + escHtml(a.label) + '</a>';
                    }
                    if (a.kind === 'modal') {
                        return '<button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal">' + escHtml(a.label) + '</button>';
                    }
                    return '';
                }).join('') + '</div>';
            }

            let horizonCallout = '';
            if (gh.is_concluded) {
                horizonCallout = '<div class="cnm-bp-horizon-callout"><span>Concluded ' + escHtml(totalDays) + '-day window &middot; Elapsed dates never mark work complete automatically.</span></div>';
            } else if (gh.is_shortened) {
                horizonCallout = '<div class="cnm-bp-horizon-callout"><span>Shortened ' + escHtml(totalDays) + '-day plan before target exam (fewer than 90 days remain).</span></div>';
            }

            const phasesHtml = phases.map(function (ph, idx) {
                const pNum = parseInt(ph.phase_num || (idx + 1), 10);
                const isSel = pNum === parseInt(activePhase.phase_num, 10);
                const dCount = parseInt(ph.days_count || '0', 10);
                const arrow = idx > 0 ? '<div class="cnm-bp-phase-arrow" aria-hidden="true">&rarr;</div>' : '';
                const daysBlock = dCount > 0
                    ? ('<div>' + escHtml(ph.days_label || '') + '</div><div>' + escHtml(ph.date_range_short || '') + '</div>')
                    : ('<div>Not needed in ' + escHtml(totalDays) + '-day window</div>');
                const editBtn = (canEdit && dCount > 0)
                    ? '<button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="' + pNum + '">Edit</button>'
                    : '';
                return arrow + '<article class="cnm-bp-phase-card' + (isSel ? ' is-selected' : '') + '" data-phase-card="' + pNum + '">'
                    + '<div><div class="cnm-bp-phase-top"><span class="cnm-bp-phase-num">' + escHtml(ph.badge_num || ('0' + pNum)) + '</span>'
                    + '<div><h3 class="cnm-bp-phase-title">' + escHtml(ph.title || '') + '</h3><div class="cnm-bp-phase-days">' + daysBlock + '</div></div></div>'
                    + '<p class="cnm-bp-phase-summary">' + escHtml(ph.summary || '') + '</p></div>'
                    + '<div class="cnm-bp-phase-actions">'
                    + '<button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="select-phase" data-phase-num="' + pNum + '" aria-pressed="' + (isSel ? 'true' : 'false') + '">View phase &rarr;</button>'
                    + editBtn + '</div></article>';
            }).join('');

            const priosHtml = activePrios.map(function (prio) {
                const sKey = prio.subject_key || 'general';
                const rCode = prio.rating || 'Unrated';
                const rNote = prio.rating_note ? (' (' + prio.rating_note + ')') : '';
                const ll = prio.learning_link || {};
                const linkHtml = (ll.available && ll.url)
                    ? '<a class="cnm-bp-lesson-link" href="' + escHtml(ll.url) + '">' + escHtml(ll.label || 'Open lesson →') + '</a>'
                    : (ll.gap_label ? '<span class="cnm-bp-lesson-gap">' + escHtml(ll.gap_label) + '</span>' : '');
                return '<div class="cnm-bp-prio-row">'
                    + '<div class="cnm-bp-prio-subj-col cnm-bp-subj--' + escHtml(sKey) + '">'
                    + '<span class="cnm-bp-subj-tile">' + renderSubjectIconSvg(sKey) + '</span>'
                    + '<span class="cnm-bp-subj-label">' + escHtml(prio.subject || 'Physics') + '</span></div>'
                    + '<div class="cnm-bp-prio-main"><h3 class="cnm-bp-prio-topic">' + escHtml(prio.display_topic || prio.chapter || '') + '</h3>'
                    + '<div class="cnm-bp-prio-work">' + escHtml(prio.recommended_work || '') + ' &middot; Your rating: '
                    + '<span class="cnm-bp-rating-val ' + ratingValueClass(rCode) + '">' + escHtml(rCode + rNote) + '</span></div>'
                    + '<div class="cnm-bp-prio-link-row">' + linkHtml + '</div></div>'
                    + '<div class="cnm-bp-prio-reason">' + escHtml(prio.reason || '') + '</div></div>';
            }).join('') || '<p style="margin:0;color:var(--rh-muted);font-size:14px;">No priorities added for this phase yet.</p>';

            const critsHtml = activeCrits.map(function (crit) {
                const sKey = crit.status_key || 'not_attempted';
                return '<div class="cnm-bp-crit-row" data-criterion-status="' + escHtml(sKey) + '">'
                    + '<div class="cnm-bp-crit-left">' + renderCriterionIconSvg(crit.icon_kind || 'circle_empty')
                    + '<div><div class="cnm-bp-crit-text">' + escHtml(crit.text || '') + '</div>'
                    + '<div class="cnm-bp-crit-source">' + escHtml(crit.evidence_source_label || '') + '</div></div></div>'
                    + '<span class="' + criterionPillClass(sKey) + '">' + escHtml(crit.status_label || 'Not attempted') + '</span></div>';
            }).join('');

            const isOver = !!cap.is_overloaded;
            const cBarPct = Number(cap.committed_bar_pct || 0);
            const bBarPct = Number(cap.buffer_bar_pct || 0);
            const compLine = (cap.completed_work && cap.completed_work.summary_line) || '0/0 scheduled tasks self-reported done · 0h Focus Block timer logged (last 7d)';

            let mentorHtml = '';
            if (mentor.visible) {
                const avatarHtml = mentor.mentor_assigned
                    ? '<span class="cnm-bp-mentor-avatar" aria-hidden="true">' + escHtml(mentor.mentor_initials || 'M') + '</span>'
                    : '<span class="cnm-bp-mentor-avatar cnm-bp-mentor-avatar--unassigned" aria-hidden="true"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg></span>';
                const mAction = (mentor.action_label && mentor.action_url)
                    ? '<a class="cnm-bp-link-action" href="' + escHtml(mentor.action_url) + '">' + escHtml(mentor.action_label) + '</a>'
                    : '';
                mentorHtml = '<section class="cnm-bp-card" id="cnmBpDesktopMentorCard" aria-labelledby="cnmBpMentorHeading">'
                    + '<h2 class="cnm-bp-section-title" id="cnmBpMentorHeading">' + escHtml(mentor.heading || 'Mentor guidance') + '</h2>'
                    + '<div class="cnm-bp-mentor-layout">' + avatarHtml + '<div>'
                    + '<span class="cnm-bp-mentor-badge">' + escHtml(mentor.badge_label || 'No mentor assigned') + '</span>'
                    + '<p class="cnm-bp-mentor-text">' + escHtml(mentor.body || '') + '</p>' + mAction + '</div></div></section>';
            }

            const planningActionHtml = canEdit
                ? ('<button type="button" class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full" id="cnmBpDesktopPlanWeekBtn" data-bp-action="open-plan-week-modal"><span>Plan this week</span><span aria-hidden="true">&rarr;</span></button>'
                    + '<p class="cnm-bp-plan-cta-note">Review suggested work before scheduling.</p>')
                : ('<a class="cnm-bp-btn cnm-bp-btn--full" href="' + escHtml(plannerUrl) + '"><span>View Weekly Planner</span><span aria-hidden="true">&rarr;</span></a>'
                    + '<p class="cnm-bp-plan-cta-note">Parent view is read-only.</p>');

            desktopRoot.innerHTML =
                '<section class="cnm-bp-card cnm-bp-goal-card" id="cnmBpDesktopGoalCard" aria-label="Blueprint goal and plan status">'
                + '<div><div class="cnm-bp-eyebrow">YOUR GOAL</div><p class="cnm-bp-goal-text">' + escHtml(gh.goal_statement || '') + '</p>' + horizonCallout + '</div>'
                + '<div class="cnm-bp-goal-meta"><div class="cnm-bp-dates-line">'
                + '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>'
                + '<span>' + escHtml((gh.date_range_label || '') + ' · ' + (gh.exam_preparation_label || 'JEE preparation'))
                + (gh.exam_date_label ? (' &middot; <strong>' + escHtml(gh.exam_date_label) + '</strong>') : '') + '</span></div>'
                + statusPillHtml + '<p class="cnm-bp-status-explain">' + escHtml(ps.explanation || '') + '</p>' + subActionsHtml + '</div></section>'
                + '<div class="cnm-bp-review-line" id="cnmBpDesktopReviewLine">' + escHtml(rs.summary_line || '') + '</div>'
                + '<div class="cnm-bp-desktop-grid"><div class="cnm-bp-col-left">'
                + '<section class="cnm-bp-card" id="cnmBpDesktopRoadmapCard" aria-labelledby="cnmBpRoadmapHeading">'
                + '<div class="cnm-bp-section-head"><h2 class="cnm-bp-section-title" id="cnmBpRoadmapHeading">' + escHtml(gh.roadmap_heading || 'Your roadmap') + '</h2>'
                + '<span class="cnm-bp-section-note">' + escHtml(gh.roadmap_note || '') + '</span></div>'
                + '<div class="cnm-bp-phases-row">' + phasesHtml + '</div></section>'
                + '<section class="cnm-bp-card" id="cnmBpDesktopPrioritiesCard" aria-labelledby="cnmBpPrioritiesHeading">'
                + '<div class="cnm-bp-section-head"><h2 class="cnm-bp-section-title" id="cnmBpPrioritiesHeading">This phase&rsquo;s priorities</h2>'
                + (canEdit
                    ? ('<button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="' + parseInt(activePhase.phase_num, 10) + '">Edit priorities &rarr;</button>')
                    : ('<span class="cnm-bp-section-note">Phase ' + escHtml(activePhase.badge_num || '01') + ' &middot; ' + escHtml(activePhase.days_label || '') + '</span>'))
                + '</div><div class="cnm-bp-prio-list">' + priosHtml + '</div>'
                + '<p class="cnm-bp-assumption-footnote">Exam weightage percentages (model v2025.1) are internal planning assumptions, not verified historical exam analysis. Missing prerequisite or teaching schedule information remains unknown.</p></section>'
                + '<section class="cnm-bp-card" id="cnmBpDesktopMilestoneCard" aria-labelledby="cnmBpMilestoneHeading">'
                + '<div class="cnm-bp-ms-head"><div class="cnm-bp-ms-head-left">'
                + '<svg class="cnm-bp-ms-target-icon" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>'
                + '<div><div class="cnm-bp-ms-eyebrow">Next milestone</div><h2 class="cnm-bp-ms-title" id="cnmBpMilestoneHeading">' + escHtml(activeMs.title || '') + '</h2>'
                + '<div class="cnm-bp-ms-date"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>'
                + '<span>' + escHtml(activeMs.target_date_label || '') + '</span></div></div></div>'
                + '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:12px;">'
                + '<span class="cnm-bp-ms-note"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg><span>Criteria distinguish self-report vs independent reassessment.</span></span>'
                + (canEdit ? ('<button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="' + parseInt(activePhase.phase_num, 10) + '" data-focus-section="milestone">Edit milestone &rarr;</button>') : '')
                + '</div></div><div class="cnm-bp-crit-list">' + critsHtml + '</div></section>'
                + '</div><div class="cnm-bp-col-right">'
                + '<section class="cnm-bp-card" id="cnmBpDesktopCapacityCard" aria-labelledby="cnmBpCapacityHeading">'
                + '<h2 class="cnm-bp-section-title" id="cnmBpCapacityHeading">' + escHtml(cap.heading || 'Your weekly commitment') + '</h2>'
                + '<div class="cnm-bp-cap-numbers"><span class="cnm-bp-cap-committed">' + escHtml(cap.committed_label || '0h') + '</span><span>committed /</span>'
                + '<span class="cnm-bp-cap-available">' + escHtml(cap.available_label || 'Not set') + '</span>' + (cap.has_explicit_availability ? '<span>available</span>' : '') + '</div>'
                + '<p class="cnm-bp-cap-buffer' + (isOver ? ' cnm-bp-cap-buffer--over' : '') + '">' + escHtml(cap.buffer_line || '') + '</p>'
                + '<div class="cnm-bp-meter-track" role="img" aria-label="' + escHtml(cap.graphic_measure_label || '') + '">'
                + '<div class="cnm-bp-meter-fill' + (isOver ? ' cnm-bp-meter-fill--over' : '') + '" data-committed-bar-pct="' + cBarPct + '" style="width:' + cBarPct + '%;"></div>'
                + '<div class="cnm-bp-meter-buffer" style="width:' + bBarPct + '%;"></div></div>'
                + '<p class="cnm-bp-meter-caption">' + escHtml(cap.graphic_measure_label || '') + '</p>'
                + '<div class="cnm-bp-recorded-box"><div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>'
                + '<p class="cnm-bp-recorded-text">' + escHtml(compLine) + '</p></div>'
                + '<div class="cnm-bp-cap-source"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg><span>' + escHtml(cap.source_line || '') + '</span></div>'
                + '<div style="display:flex;align-items:center;flex-wrap:wrap;gap:14px;">'
                + '<a class="cnm-bp-link-action" href="' + escHtml(plannerUrl) + '">Review commitments &rarr;</a>'
                + (canEdit ? ('<button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="open-adjust-modal">' + (cap.has_explicit_availability ? 'Edit hours' : 'Set weekly hours &rarr;') + '</button>') : '')
                + '</div></section>'
                + mentorHtml
                + '<section class="cnm-bp-card" id="cnmBpDesktopPlanningCard" aria-labelledby="cnmBpPlanningHeading">'
                + '<h2 class="cnm-bp-plan-cta-title" id="cnmBpPlanningHeading">Turn your roadmap into this week&rsquo;s plan</h2>'
                + planningActionHtml
                + '<a class="cnm-bp-link-action" href="' + escHtml(reviewUrl) + '">View previous reviews &rarr;</a></section>'
                + '</div></div>';
        }

        // 2. Re-render Mobile Root (preserving open accordions)
        const mobileRoot = document.getElementById('cnmBpMobileRoot');
        if (mobileRoot) {
            const openStates = Array.from(mobileRoot.querySelectorAll('details.cnm-bp-mob-acc')).map(function (d) { return d.open; });

            const mobCritsHtml = activeCrits.map(function (crit) {
                const sKey = crit.status_key || 'not_attempted';
                return '<div class="cnm-bp-mob-crit-card" data-mobile-criterion-card="1">'
                    + '<div class="cnm-bp-mob-crit-top">' + renderCriterionIconSvg(crit.icon_kind || 'circle_empty')
                    + '<div><div class="cnm-bp-crit-text">' + escHtml(crit.text || '') + '</div>'
                    + '<div class="cnm-bp-crit-source">' + escHtml(crit.evidence_source_label || '') + '</div></div></div>'
                    + '<div class="cnm-bp-mob-crit-status-wrap"><span class="' + criterionPillClass(sKey) + '">' + escHtml(crit.status_label || 'Not attempted') + '</span></div></div>';
            }).join('');

            const mobPhasesAccHtml = phases.map(function (ph) {
                const pNum = parseInt(ph.phase_num || 1, 10);
                const dCount = parseInt(ph.days_count || '0', 10);
                return '<div class="cnm-bp-mob-prio-card">'
                    + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;"><strong>' + escHtml((ph.badge_num || '') + ' · ' + (ph.title || '')) + '</strong>'
                    + '<span style="font-size:12.5px;color:var(--rh-muted);">' + escHtml(ph.days_label || '') + '</span></div>'
                    + '<div style="font-size:13px;color:var(--rh-muted);">' + escHtml(ph.date_range_short || '') + '</div>'
                    + '<p style="margin:4px 0;font-size:13.5px;color:var(--rh-text);">' + escHtml(ph.summary || '') + '</p>'
                    + '<div style="display:flex;gap:12px;">'
                    + '<button type="button" class="cnm-bp-link-action cnm-bp-link-action--gold" data-bp-action="select-phase" data-phase-num="' + pNum + '">View phase &rarr;</button>'
                    + ((canEdit && dCount > 0) ? '<button type="button" class="cnm-bp-link-action" data-bp-action="open-phase-modal" data-phase-num="' + pNum + '">Edit</button>' : '')
                    + '</div></div>';
            }).join('');

            const mobPriosAccHtml = activePrios.map(function (prio) {
                const sKey = prio.subject_key || 'general';
                const rNote = prio.rating_note ? (' (' + prio.rating_note + ')') : '';
                const ll = prio.learning_link || {};
                const linkHtml = (ll.available && ll.url)
                    ? '<a class="cnm-bp-lesson-link" href="' + escHtml(ll.url) + '">' + escHtml(ll.label || 'Open lesson →') + '</a>'
                    : (ll.gap_label ? '<span class="cnm-bp-lesson-gap">' + escHtml(ll.gap_label) + '</span>' : '');
                return '<div class="cnm-bp-mob-prio-card">'
                    + '<div style="font-size:12.5px;font-weight:700;" class="cnm-bp-subj--' + escHtml(sKey) + '"><span class="cnm-bp-subj-label">' + escHtml(prio.subject || '') + '</span></div>'
                    + '<strong style="font-size:15.5px;color:var(--rh-text);">' + escHtml(prio.display_topic || prio.chapter || '') + '</strong>'
                    + '<div style="font-size:13.5px;color:var(--rh-muted);">' + escHtml((prio.recommended_work || '') + ' · Your rating: ' + (prio.rating || 'Unrated') + rNote) + '</div>'
                    + '<div style="font-size:13px;color:var(--rh-muted);">' + escHtml(prio.reason || '') + '</div>' + linkHtml + '</div>';
            }).join('');

            const isOver = !!cap.is_overloaded;
            const cBarPct = Number(cap.committed_bar_pct || 0);
            const bBarPct = Number(cap.buffer_bar_pct || 0);
            const compLine = (cap.completed_work && cap.completed_work.summary_line) || '';

            const mobMentorAcc = mentor.visible
                ? ('<details class="cnm-bp-mob-acc"' + (openStates[3] ? ' open' : '') + '><summary><span class="cnm-bp-mob-acc-left">'
                    + '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>'
                    + '<span>Mentor guidance</span></span><span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span></summary>'
                    + '<div class="cnm-bp-mob-acc-body" style="padding-top:12px;"><span class="cnm-bp-mentor-badge" style="align-self:flex-start;">' + escHtml(mentor.badge_label || '') + '</span>'
                    + '<p class="cnm-bp-mentor-text" style="margin:0;">' + escHtml(mentor.body || '') + '</p>'
                    + ((mentor.action_label && mentor.action_url) ? ('<a class="cnm-bp-link-action" href="' + escHtml(mentor.action_url) + '">' + escHtml(mentor.action_label) + '</a>') : '')
                    + '</div></details>')
                : '';

            mobileRoot.innerHTML =
                '<div class="cnm-bp-mob-goal-summary"><div class="cnm-bp-mob-goal-top"><span>' + escHtml(gh.goal_short_mobile || gh.goal_statement || '') + '</span></div>'
                + '<button type="button" class="cnm-bp-link-action" data-bp-action="toggle-mobile-goal" aria-expanded="' + (state.mobileGoalExpanded ? 'true' : 'false') + '">View goal &amp; dates &rarr;</button>'
                + '<div class="cnm-bp-mob-goal-expanded" id="cnmBpMobileGoalDetails"' + (state.mobileGoalExpanded ? '' : ' hidden') + '>'
                + '<p style="margin:0;color:var(--rh-text);font-weight:600;">' + escHtml(gh.goal_statement || '') + '</p>'
                + '<div>' + escHtml((gh.date_range_label || '') + ' · ' + (gh.exam_preparation_label || 'JEE preparation'))
                + (gh.exam_date_label ? (' &middot; <strong>' + escHtml(gh.exam_date_label) + '</strong>') : '') + '</div>'
                + (gh.is_shortened ? ('<div style="color:#FDE68A;font-weight:600;">Shortened ' + escHtml(totalDays) + '-day plan before exam.</div>') : '')
                + '</div></div>'
                + '<p class="cnm-bp-mob-review-line">' + escHtml(rs.summary_line || '') + '</p>'
                + '<div>' + statusPillHtml + '<p class="cnm-bp-status-explain" style="margin-top:8px;">' + escHtml(ps.explanation || '') + '</p></div>'
                + '<section class="cnm-bp-mob-phase-card" aria-label="Current phase">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;"><div class="cnm-bp-eyebrow" style="margin:0;color:var(--rh-muted);">CURRENT PHASE</div>'
                + (canEdit ? ('<button type="button" class="cnm-bp-link-action" style="min-height:44px;padding:0;" data-bp-action="open-phase-modal" data-phase-num="' + parseInt(activePhase.phase_num, 10) + '">Edit phase</button>') : '')
                + '</div><div class="cnm-bp-mob-phase-inner"><div style="display:flex;align-items:center;gap:11px;">'
                + '<span class="cnm-bp-phase-num cnm-bp-phase-num--gold">' + escHtml(activePhase.badge_num || '01') + '</span>'
                + '<div><h2 style="margin:0;font-size:18px;font-weight:700;color:var(--rh-text);">' + escHtml(activePhase.title || '') + '</h2>'
                + '<div style="font-size:13px;color:var(--rh-muted);margin-top:2px;">' + escHtml((activePhase.date_range_short || '') + ' · ' + (activePhase.days_label || '')) + '</div></div></div>'
                + '<p style="margin:10px 0 0;font-size:14.5px;color:var(--rh-text);line-height:1.45;">' + escHtml(activePhase.summary || '') + '</p></div></section>'
                + '<section class="cnm-bp-card" style="padding:16px;" aria-label="Next milestone">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:8px;"><div class="cnm-bp-eyebrow" style="margin:0;color:var(--rh-muted);">NEXT MILESTONE</div>'
                + (canEdit ? ('<button type="button" class="cnm-bp-link-action" style="min-height:44px;padding:0;" data-bp-action="open-phase-modal" data-phase-num="' + parseInt(activePhase.phase_num, 10) + '" data-focus-section="milestone">Edit</button>') : '')
                + '</div><div style="display:flex;align-items:flex-start;gap:11px;margin-bottom:12px;">'
                + '<svg class="cnm-bp-ms-target-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="6"/><circle cx="12" cy="12" r="2"/></svg>'
                + '<div><h2 style="margin:0 0 4px;font-size:17.5px;font-weight:700;color:var(--rh-text);line-height:1.32;">' + escHtml(activeMs.title || '') + '</h2>'
                + '<div class="cnm-bp-ms-date"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>'
                + '<span>' + escHtml(activeMs.target_date_label || '') + '</span></div></div></div>'
                + '<div style="display:flex;flex-direction:column;gap:10px;">' + mobCritsHtml + '</div></section>'
                + '<div>' + (canEdit
                    ? ('<button type="button" class="cnm-bp-btn cnm-bp-btn--gold cnm-bp-btn--full" id="cnmBpMobilePlanWeekBtn" data-bp-action="open-plan-week-modal"><span>Plan this week</span><span aria-hidden="true">&rarr;</span></button>'
                        + '<p style="margin:8px 0 0;text-align:center;font-size:13.5px;color:var(--rh-muted);">Review suggested work before scheduling.</p>')
                    : ('<a class="cnm-bp-btn cnm-bp-btn--full" href="' + escHtml(plannerUrl) + '">View Weekly Planner &rarr;</a>')) + '</div>'
                + '<details class="cnm-bp-mob-acc"' + (openStates[0] ? ' open' : '') + '><summary><span class="cnm-bp-mob-acc-left">'
                + '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M8 2v4"/><path d="M16 2v4"/><path d="M3 10h18"/></svg>'
                + '<span>' + escHtml(gh.roadmap_mobile_label || 'Full 90-day roadmap') + '</span></span><span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span></summary>'
                + '<div class="cnm-bp-mob-acc-body">' + mobPhasesAccHtml + '</div></details>'
                + '<details class="cnm-bp-mob-acc"' + (openStates[1] ? ' open' : '') + '><summary><span class="cnm-bp-mob-acc-left">'
                + '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><circle cx="4.5" cy="6" r="1.5"/><circle cx="4.5" cy="12" r="1.5"/><circle cx="4.5" cy="18" r="1.5"/></svg>'
                + '<span>This phase&rsquo;s priorities &middot; ' + activePrios.length + ' ' + (activePrios.length === 1 ? 'topic' : 'topics') + '</span></span><span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span></summary>'
                + '<div class="cnm-bp-mob-acc-body">' + mobPriosAccHtml + '</div></details>'
                + '<details class="cnm-bp-mob-acc"' + (openStates[2] ? ' open' : '') + '><summary><span class="cnm-bp-mob-acc-left">'
                + '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>'
                + '<span>Weekly commitment &middot; ' + escHtml(cap.mobile_summary_label || '') + '</span></span><span class="cnm-bp-mob-acc-chev" aria-hidden="true">&#9662;</span></summary>'
                + '<div class="cnm-bp-mob-acc-body" style="padding-top:12px;"><p style="margin:0;font-size:14px;color:var(--rh-text);">' + escHtml(cap.buffer_line || '') + '</p>'
                + '<div class="cnm-bp-meter-track" role="img" aria-label="' + escHtml(cap.graphic_measure_label || '') + '">'
                + '<div class="cnm-bp-meter-fill' + (isOver ? ' cnm-bp-meter-fill--over' : '') + '" style="width:' + cBarPct + '%;"></div>'
                + '<div class="cnm-bp-meter-buffer" style="width:' + bBarPct + '%;"></div></div>'
                + '<p class="cnm-bp-meter-caption" style="margin:0;">' + escHtml(cap.graphic_measure_label || '') + '</p>'
                + '<div class="cnm-bp-recorded-box" style="margin:0;"><div class="cnm-bp-recorded-eyebrow">Recorded execution (separate from planned capacity)</div>'
                + '<p class="cnm-bp-recorded-text">' + escHtml(compLine) + '</p></div>'
                + '<a class="cnm-bp-link-action" href="' + escHtml(plannerUrl) + '">Review commitments &rarr;</a></div></details>'
                + mobMentorAcc
                + (canEdit
                    ? '<button type="button" class="cnm-bp-btn cnm-bp-btn--full" id="cnmBpMobileAdjustBtn" data-bp-action="open-adjust-modal"><span>Adjust blueprint</span></button>'
                    : '<div class="cnm-bp-readonly-badge" style="justify-content:center;">Parent read-only view</div>');
        }
    }

    /* ------------------------------------------------------------------
     * Modal Management & Keyboard Accessibility
     * ------------------------------------------------------------------ */
    function openModal(modalId, triggerEl) {
        closeAllModals(false);
        const modal = document.getElementById(modalId);
        if (!modal) return;
        state.lastFocusEl = triggerEl || document.activeElement;
        state.activeModalId = modalId;
        modal.hidden = false;
        const firstFocusable = modal.querySelector('input:not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not(.cnm-bp-modal__close):not([disabled])')
            || modal.querySelector('.cnm-bp-modal__close');
        if (firstFocusable) firstFocusable.focus();
    }

    function closeAllModals(returnFocus) {
        ['cnmBpAdjustModal', 'cnmBpPhaseModal', 'cnmBpPreviewModal', 'cnmBpPlanWeekModal'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.hidden = true;
        });
        state.activeModalId = null;
        if (returnFocus && state.lastFocusEl && typeof state.lastFocusEl.focus === 'function') {
            try { state.lastFocusEl.focus(); } catch (e) {}
        }
    }

    /* ------------------------------------------------------------------
     * Modal 1: Adjust Blueprint (Goal, Exam, Start/Exam/Review Dates, Hours)
     * ------------------------------------------------------------------ */
    function populateAdjustModal(prefillPayload) {
        const bp = state.blueprint || {};
        const assump = bp.assumptions || {};
        const gh = bp.goal_and_horizon || {};
        const rs = bp.review_schedule || {};
        const src = (prefillPayload && prefillPayload.assumptions) ? prefillPayload.assumptions : null;

        const goalIn = document.getElementById('cnmBpInputGoal');
        const examIn = document.getElementById('cnmBpInputExam');
        const hrsIn = document.getElementById('cnmBpInputWeeklyHours');
        const startIn = document.getElementById('cnmBpInputStartDate');
        const examDateIn = document.getElementById('cnmBpInputExamDate');
        const revDateIn = document.getElementById('cnmBpInputReviewDate');
        const bufIn = document.getElementById('cnmBpInputBufferPct');
        const errBox = document.getElementById('cnmBpAdjustModalError');

        if (errBox) errBox.hidden = true;
        if (goalIn) goalIn.value = src ? (src.goal_statement || '') : (gh.goal_statement || '');
        if (examIn) examIn.value = src ? (src.target_exam || 'JEE') : (assump.target_exam || 'JEE');
        if (hrsIn) {
            if (src && src.weekly_availability_total_hours !== undefined && src.weekly_availability_total_hours !== null) {
                hrsIn.value = String(src.weekly_availability_total_hours);
            } else if (assump.has_explicit_availability) {
                hrsIn.value = String(assump.weekly_availability_total_hours || 0);
            } else {
                hrsIn.value = '';
            }
        }
        if (startIn) startIn.value = src ? (src.start_date || gh.start_date || '') : (gh.start_date || assump.start_date || '');
        if (examDateIn) examDateIn.value = src ? (src.exam_date || '') : (assump.exam_date || '');
        if (revDateIn) revDateIn.value = src ? (src.next_review_date || '') : (rs.next_review_date || '');
        if (bufIn) bufIn.value = String(src && src.buffer_pct !== undefined ? src.buffer_pct : (assump.buffer_pct != null ? assump.buffer_pct : 15));

        updateHorizonLivePreview();
    }

    function updateHorizonLivePreview() {
        const startVal = (document.getElementById('cnmBpInputStartDate') || {}).value || '';
        const examVal = (document.getElementById('cnmBpInputExamDate') || {}).value || '';
        const textEl = document.getElementById('cnmBpHorizonLivePreviewText');
        if (!textEl) return;

        if (!/^\d{4}-\d{2}-\d{2}$/.test(startVal)) {
            textEl.textContent = 'Choose a valid start date to calculate your Blueprint horizon.';
            return;
        }
        const sMs = Date.parse(startVal + 'T00:00:00Z');
        if (Number.isNaN(sMs)) return;

        let totalDays = 90;
        let shortened = false;
        if (/^\d{4}-\d{2}-\d{2}$/.test(examVal)) {
            const eMs = Date.parse(examVal + 'T00:00:00Z');
            const diffDays = Math.round((eMs - sMs) / 86400000);
            if (diffDays <= 0) {
                textEl.textContent = 'Target exam date must be after your Blueprint start date.';
                return;
            }
            if (diffDays < 90) {
                totalDays = diffDays;
                shortened = true;
            }
        }
        const endIso = new Date(sMs + (totalDays - 1) * 86400000).toISOString().slice(0, 10);
        if (shortened) {
            textEl.textContent = 'Shortened ' + totalDays + '-day plan: Day 1 (' + startVal + ') to Day ' + totalDays + ' (' + endIso + '), concluding the day before your exam.';
        } else {
            textEl.textContent = '90-day horizon: Day 1 (' + startVal + ') to Day 90 (' + endIso + ') · Phases: Days 1–30, 31–60, 61–90.';
        }
    }

    function collectAdjustFormPayload() {
        const goalVal = ((document.getElementById('cnmBpInputGoal') || {}).value || '').trim();
        const examVal = ((document.getElementById('cnmBpInputExam') || {}).value || 'JEE').trim();
        const hrsRaw = ((document.getElementById('cnmBpInputWeeklyHours') || {}).value || '').trim();
        const startVal = ((document.getElementById('cnmBpInputStartDate') || {}).value || '').trim();
        const examDateVal = ((document.getElementById('cnmBpInputExamDate') || {}).value || '').trim();
        const revDateVal = ((document.getElementById('cnmBpInputReviewDate') || {}).value || '').trim();
        const bufRaw = ((document.getElementById('cnmBpInputBufferPct') || {}).value || '15').trim();

        const assumptions = {
            goal_statement: goalVal,
            target_exam: examVal,
            start_date: startVal,
            exam_date: examDateVal,
            next_review_date: revDateVal,
            buffer_pct: Math.max(0, Math.min(50, parseFloat(bufRaw) || 0)),
        };
        if (hrsRaw !== '' && !Number.isNaN(parseFloat(hrsRaw))) {
            assumptions.weekly_availability_total_hours = Math.max(0, Math.min(98, parseFloat(hrsRaw)));
        }
        return {
            assumptions: assumptions,
            regenerate_draft: true,
        };
    }

    ['cnmBpInputStartDate', 'cnmBpInputExamDate'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', updateHorizonLivePreview);
    });

    async function submitSavePayload(kind, payload, modalErrorBoxId, modalErrorTextId, triggerBtn) {
        if (state.inFlightSave || !canEdit) return;
        state.inFlightSave = true;
        if (triggerBtn) triggerBtn.disabled = true;
        hideConflictBanner();
        hideLiveNotice();

        const requestBody = Object.assign({}, payload, {
            expected_version: getCurrentVersion(),
        });

        const res = await apiRequest('/blueprint/save', 'POST', requestBody);
        state.inFlightSave = false;
        if (triggerBtn) triggerBtn.disabled = false;

        if (res.ok && res.data && res.data.blueprint) {
            state.blueprint = res.data.blueprint;
            state.weekSelectionInitialized = false;
            clearRecoveryDraft();
            closeAllModals(true);
            renderAll();
            showLiveNotice('Blueprint saved', res.data.message || 'Your 90-Day Blueprint has been saved.');
            return true;
        }

        const errMsg = (res.data && (res.data.error || res.data.message)) || 'Unable to save Blueprint right now. Please retry.';
        if (res.status === 409 || (res.data && res.data.conflict)) {
            writeRecoveryDraft(kind, payload, null);
            closeAllModals(true);
            showConflictBanner(errMsg);
            return false;
        }

        // Preserve edits in user-scoped recovery draft and show inline + top-level Retry
        writeRecoveryDraft(kind, payload, errMsg);
        if (modalErrorBoxId) {
            const box = document.getElementById(modalErrorBoxId);
            const txt = document.getElementById(modalErrorTextId);
            if (txt) txt.textContent = errMsg;
            if (box) box.hidden = false;
        }
        return false;
    }

    /* ------------------------------------------------------------------
     * Modal 2: Edit Phase Priorities & Milestone Criteria
     * ------------------------------------------------------------------ */
    function openPhaseEditor(phaseNum, triggerEl, focusMilestone, overridePhasePlans) {
        const bp = state.blueprint || {};
        const sourcePhases = Array.isArray(overridePhasePlans)
            ? deepClone(overridePhasePlans)
            : deepClone(Array.isArray(bp.phase_plans) ? bp.phase_plans : []);
        state.editingPhasePlansAll = sourcePhases;
        state.editingPhaseNum = phaseNum || state.selectedPhaseNum || 1;

        let target = null;
        for (let i = 0; i < sourcePhases.length; i++) {
            if (parseInt(sourcePhases[i].phase_num, 10) === state.editingPhaseNum) {
                target = sourcePhases[i];
                break;
            }
        }
        if (!target && sourcePhases[0]) {
            target = sourcePhases[0];
            state.editingPhaseNum = parseInt(target.phase_num, 10) || 1;
        }
        if (!target) return;

        state.editingPhaseDraft = target;
        const errBox = document.getElementById('cnmBpPhaseModalError');
        if (errBox) errBox.hidden = true;

        const titleEl = document.getElementById('cnmBpPhaseModalTitle');
        const subEl = document.getElementById('cnmBpPhaseModalSub');
        if (titleEl) titleEl.textContent = 'Edit Phase ' + (target.badge_num || ('0' + state.editingPhaseNum)) + ' & Milestone';
        if (subEl) subEl.textContent = (target.days_label || '') + (target.date_range_short ? (' (' + target.date_range_short + ')') : '') + ' — Editable planning window.';

        const pTitleIn = document.getElementById('cnmBpPhaseTitleInput');
        const pSumIn = document.getElementById('cnmBpPhaseSummaryInput');
        const msTitleIn = document.getElementById('cnmBpMsTitleInput');
        const msDateIn = document.getElementById('cnmBpMsDateInput');
        if (pTitleIn) pTitleIn.value = target.title || '';
        if (pSumIn) pSumIn.value = target.summary || '';
        const ms = target.milestone || {};
        if (msTitleIn) msTitleIn.value = ms.title || '';
        if (msDateIn) msDateIn.value = ms.target_date || '';

        populateCatalogSelect();
        renderPhasePrioritiesEditor();
        renderMilestoneCriteriaEditor();
        openModal('cnmBpPhaseModal', triggerEl);

        if (focusMilestone && msTitleIn) {
            msTitleIn.focus();
        }
    }

    function populateCatalogSelect() {
        const sel = document.getElementById('cnmBpCatalogTopicSelect');
        if (!sel) return;
        const catalog = Array.isArray(state.blueprint && state.blueprint.topic_catalog) ? state.blueprint.topic_catalog : [];
        sel.innerHTML = catalog.map(function (item, idx) {
            const rLabel = item.rating || 'Unrated';
            return '<option value="' + idx + '">[' + escHtml(rLabel) + '] ' + escHtml(item.subject + ' — ' + item.display_topic + ' (' + item.class_level + ')') + '</option>';
        }).join('');
    }

    function syncPhaseInputsIntoDraft() {
        if (!state.editingPhaseDraft) return;
        const d = state.editingPhaseDraft;
        const pTitleIn = document.getElementById('cnmBpPhaseTitleInput');
        const pSumIn = document.getElementById('cnmBpPhaseSummaryInput');
        const msTitleIn = document.getElementById('cnmBpMsTitleInput');
        const msDateIn = document.getElementById('cnmBpMsDateInput');
        if (pTitleIn) d.title = pTitleIn.value;
        if (pSumIn) d.summary = pSumIn.value;
        if (!d.milestone) d.milestone = {};
        if (msTitleIn) d.milestone.title = msTitleIn.value;
        if (msDateIn) d.milestone.target_date = msDateIn.value;

        const prioWrap = document.getElementById('cnmBpPhasePriosEditor');
        if (prioWrap && Array.isArray(d.priorities)) {
            prioWrap.querySelectorAll('[data-prio-index]').forEach(function (row) {
                const idx = parseInt(row.getAttribute('data-prio-index'), 10);
                if (!d.priorities[idx]) return;
                const wIn = row.querySelector('[data-prio-field="recommended_work"]');
                const rIn = row.querySelector('[data-prio-field="reason"]');
                if (wIn) d.priorities[idx].recommended_work = wIn.value;
                if (rIn) d.priorities[idx].reason = rIn.value;
            });
        }

        const critWrap = document.getElementById('cnmBpMsCriteriaEditor');
        if (critWrap && d.milestone && Array.isArray(d.milestone.criteria)) {
            critWrap.querySelectorAll('[data-crit-index]').forEach(function (row) {
                const idx = parseInt(row.getAttribute('data-crit-index'), 10);
                if (!d.milestone.criteria[idx]) return;
                const tIn = row.querySelector('[data-crit-field="text"]');
                const eIn = row.querySelector('[data-crit-field="evidence_type"]');
                if (tIn) d.milestone.criteria[idx].text = tIn.value;
                if (eIn) d.milestone.criteria[idx].evidence_type = eIn.value;
            });
        }
    }

    function renderPhasePrioritiesEditor() {
        const wrap = document.getElementById('cnmBpPhasePriosEditor');
        if (!wrap || !state.editingPhaseDraft) return;
        const prios = Array.isArray(state.editingPhaseDraft.priorities) ? state.editingPhaseDraft.priorities : [];
        if (prios.length === 0) {
            wrap.innerHTML = '<div class="cnm-bp-edit-item" style="color:var(--rh-muted);font-size:14px;">No topics in this phase yet. Add a topic from the syllabus below.</div>';
            return;
        }
        wrap.innerHTML = prios.map(function (pr, idx) {
            return '<div class="cnm-bp-edit-item" data-prio-index="' + idx + '">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">'
                + '<div><strong style="color:var(--rh-text);">' + escHtml((pr.subject || 'Physics') + ' · ' + (pr.display_topic || pr.chapter || '')) + '</strong>'
                + ' <span style="font-size:12.5px;color:var(--rh-muted);">(Rating: ' + escHtml(pr.rating || 'Unrated') + ')</span></div>'
                + '<div style="display:flex;gap:6px;">'
                + (idx > 0 ? '<button type="button" class="cnm-bp-btn" style="padding:6px 10px;" data-bp-action="move-prio-up" data-idx="' + idx + '" aria-label="Move priority up">&uarr;</button>' : '')
                + (idx < prios.length - 1 ? '<button type="button" class="cnm-bp-btn" style="padding:6px 10px;" data-bp-action="move-prio-down" data-idx="' + idx + '" aria-label="Move priority down">&darr;</button>' : '')
                + '<button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" style="padding:6px 10px;" data-bp-action="remove-prio" data-idx="' + idx + '">Remove</button>'
                + '</div></div>'
                + '<div class="cnm-bp-form-grid">'
                + '<div class="cnm-bp-field"><label>Recommended work</label><input class="cnm-bp-input" type="text" data-prio-field="recommended_work" value="' + escHtml(pr.recommended_work || '') + '"></div>'
                + '<div class="cnm-bp-field"><label>Why now / reason</label><input class="cnm-bp-input" type="text" data-prio-field="reason" value="' + escHtml(pr.reason || '') + '"></div>'
                + '</div></div>';
        }).join('');
    }

    function renderMilestoneCriteriaEditor() {
        const wrap = document.getElementById('cnmBpMsCriteriaEditor');
        if (!wrap || !state.editingPhaseDraft) return;
        const ms = state.editingPhaseDraft.milestone || {};
        const crits = Array.isArray(ms.criteria) ? ms.criteria : [];
        if (crits.length === 0) {
            wrap.innerHTML = '<div class="cnm-bp-edit-item" style="color:var(--rh-muted);font-size:14px;">Add at least one verifiable milestone criterion.</div>';
            return;
        }
        const evOptions = [
            { val: 'self_report', label: 'Self-reported completion (Weekly Planner)' },
            { val: 'independent_reassessment', label: 'Independent reassessment (without hints/solutions)' },
            { val: 'planned_work', label: 'Planned work (scheduled block)' },
            { val: 'assisted_practice', label: 'Assisted practice (hints/solutions permitted)' },
        ];
        wrap.innerHTML = crits.map(function (cr, idx) {
            const optsHtml = evOptions.map(function (o) {
                return '<option value="' + o.val + '"' + ((cr.evidence_type || 'self_report') === o.val ? ' selected' : '') + '>' + escHtml(o.label) + '</option>';
            }).join('');
            return '<div class="cnm-bp-edit-item" data-crit-index="' + idx + '">'
                + '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">'
                + '<strong style="font-size:13.5px;color:var(--rh-muted);">Criterion ' + (idx + 1) + '</strong>'
                + (crits.length > 1 ? '<button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" style="padding:6px 10px;" data-bp-action="remove-criterion" data-idx="' + idx + '">Remove</button>' : '')
                + '</div>'
                + '<div class="cnm-bp-field"><label>Completion criterion</label><input class="cnm-bp-input" type="text" data-crit-field="text" maxlength="200" value="' + escHtml(cr.text || '') + '"></div>'
                + '<div class="cnm-bp-field"><label>Evidence source</label><select class="cnm-bp-select" data-crit-field="evidence_type">' + optsHtml + '</select></div>'
                + '</div>';
        }).join('');
    }

    /* ------------------------------------------------------------------
     * Modal 3: Review Proposed Changes (`preview_only: true`)
     * ------------------------------------------------------------------ */
    async function openProposedChangesPreview(overridesObj, triggerEl) {
        if (state.inFlightPreview || !canEdit) return;
        state.inFlightPreview = true;
        state.previewContextOverrides = overridesObj || {};
        const bodyEl = document.getElementById('cnmBpPreviewBody');
        const resetCheck = document.getElementById('cnmBpResetCustomPhasesCheck');
        if (resetCheck) resetCheck.checked = false;
        if (bodyEl) {
            bodyEl.innerHTML = '<div class="cnm-bp-recorded-box"><p class="cnm-bp-recorded-text">Calculating proposed Blueprint changes without modifying your saved plan...</p></div>';
        }
        openModal('cnmBpPreviewModal', triggerEl);
        await refreshPreviewContent();
        state.inFlightPreview = false;
    }

    async function refreshPreviewContent() {
        const bodyEl = document.getElementById('cnmBpPreviewBody');
        const resetCheck = document.getElementById('cnmBpResetCustomPhasesCheck');
        const applyBtn = document.getElementById('cnmBpApplyPreviewBtn');
        if (!bodyEl) return;

        const reqPayload = Object.assign({}, (state.previewContextOverrides.assumptions || state.previewContextOverrides || {}), {
            preview_only: true,
            reset_custom_phases: !!(resetCheck && resetCheck.checked),
        });
        // If upstream planner availability changed and no explicit override was entered yet, preview with upstream hours
        const up = (state.blueprint && state.blueprint.upstream_changes) || {};
        if (up.availability_changed && up.proposed_planner_weekly_hours != null && reqPayload.weekly_availability_total_hours === undefined) {
            reqPayload.weekly_availability_total_hours = up.proposed_planner_weekly_hours;
        }

        if (applyBtn) applyBtn.disabled = true;
        const res = await apiRequest('/blueprint/draft', 'POST', reqPayload);
        if (applyBtn) applyBtn.disabled = false;

        if (!res.ok || !res.data || !res.data.blueprint) {
            const msg = (res.data && (res.data.error || res.data.message)) || 'Unable to generate preview right now.';
            bodyEl.innerHTML = '<div class="cnm-bp-banner cnm-bp-banner--recovery" style="margin:0;"><div class="cnm-bp-banner__body"><p class="cnm-bp-banner__title">Preview unavailable</p><p class="cnm-bp-banner__desc">' + escHtml(msg) + '</p></div></div>';
            state.previewResult = null;
            return;
        }

        state.previewResult = {
            requestAssumptions: reqPayload,
            response: res.data,
        };

        const diff = res.data.revision_diff || {};
        const pBp = res.data.blueprint || {};
        const pGh = pBp.goal_and_horizon || {};
        const additions = Array.isArray(diff.additions) ? diff.additions : [];
        const removals = Array.isArray(diff.removals) ? diff.removals : [];
        const moves = Array.isArray(diff.moves) ? diff.moves : [];
        const addedTopics = Array.isArray(diff.added_phase_topics) ? diff.added_phase_topics : [];
        const uncompPast = Array.isArray(diff.uncompleted_past_tasks) ? diff.uncompleted_past_tasks : [];

        let html = '<div class="cnm-bp-recorded-box" style="margin:0;">'
            + '<div class="cnm-bp-recorded-eyebrow">Existing Commitments Preserved</div>'
            + '<p class="cnm-bp-recorded-text">'
            + escHtml(String(diff.preserved_manual_count || 0)) + ' manual Weekly Planner task(s), '
            + escHtml(String(diff.preserved_completed_count || 0)) + ' completed task(s), and '
            + escHtml(String(diff.preserved_custom_phases_count || 0)) + ' customized phase(s) are preserved.'
            + '</p></div>';

        html += '<div class="cnm-bp-edit-item">'
            + '<strong>Proposed horizon &amp; capacity:</strong> '
            + '<span style="font-size:14px;color:var(--rh-muted);">'
            + escHtml((pGh.date_range_label || '') + ' (' + (pGh.total_days || 90) + ' days) · '
                + ((pBp.capacity_card && pBp.capacity_card.available_label) || 'Not set') + ' weekly availability')
            + '</span></div>';

        if (addedTopics.length > 0) {
            html += '<div class="cnm-bp-edit-item"><strong>Updated phase priority topics:</strong>'
                + '<span style="font-size:14px;color:#86EFAC;">+ ' + escHtml(addedTopics.join(', ')) + '</span></div>';
        }

        html += '<div class="cnm-bp-edit-item"><strong>Next 7-day suggested task diff:</strong>'
            + '<div style="font-size:13.5px;color:var(--rh-muted);">'
            + '+' + additions.length + ' new suggested task(s) &middot; '
            + moves.length + ' adjusted slot/duration(s) &middot; '
            + removals.length + ' replaced draft suggestion(s)</div>';
        if (additions.length > 0) {
            html += '<ul style="margin:4px 0 0;padding-left:18px;font-size:13.5px;color:var(--rh-text);">'
                + additions.slice(0, 5).map(function (t) {
                    return '<li>' + escHtml((t.subject || '') + ' — ' + (t.chapter || '') + ' (' + (t.estimated_minutes || 60) + 'm on ' + (t.planned_date || '') + ')') + '</li>';
                }).join('') + '</ul>';
        }
        html += '</div>';

        if (uncompPast.length > 0) {
            html += '<div class="cnm-bp-edit-item" style="border-color:rgba(242,184,75,0.45);">'
                + '<strong style="color:#FDE68A;">Unfinished past scheduled tasks (' + uncompPast.length + ')</strong>'
                + '<span style="font-size:13px;color:var(--rh-muted);">Past uncompleted tasks are surfaced honestly and never marked complete automatically.</span></div>';
        }

        bodyEl.innerHTML = html;
    }

    const resetCustomCheckEl = document.getElementById('cnmBpResetCustomPhasesCheck');
    if (resetCustomCheckEl) {
        resetCustomCheckEl.addEventListener('change', function () {
            if (state.activeModalId === 'cnmBpPreviewModal') {
                refreshPreviewContent();
            }
        });
    }

    /* ------------------------------------------------------------------
     * Modal 4: Plan This Week (Explicit Selection -> Weekly Planner)
     * Opening this modal NEVER mutates state or schedules tasks!
     * ------------------------------------------------------------------ */
    function openPlanThisWeekModal(triggerEl) {
        const errBox = document.getElementById('cnmBpPlanWeekError');
        if (errBox) errBox.hidden = true;

        const tasks = Array.isArray(state.blueprint && state.blueprint.proposed_tasks_next_7_days)
            ? state.blueprint.proposed_tasks_next_7_days
            : [];

        if (!state.weekSelectionInitialized) {
            state.selectedWeekTaskIds = new Set();
            tasks.forEach(function (t) {
                if (t && t.task_id && !t.already_in_planner) {
                    state.selectedWeekTaskIds.add(String(t.task_id));
                }
            });
            state.weekSelectionInitialized = true;
        } else {
            // Remove any task IDs that are now already scheduled in planner
            tasks.forEach(function (t) {
                if (t && t.task_id && t.already_in_planner) {
                    state.selectedWeekTaskIds.delete(String(t.task_id));
                }
            });
        }

        renderPlanThisWeekModalContent();
        openModal('cnmBpPlanWeekModal', triggerEl);
    }

    function renderPlanThisWeekModalContent() {
        const bp = state.blueprint || {};
        const phases = Array.isArray(bp.phase_plans) ? bp.phase_plans : [];
        const cap = bp.capacity_card || {};
        const tasks = Array.isArray(bp.proposed_tasks_next_7_days) ? bp.proposed_tasks_next_7_days : [];

        let activePhase = phases[0] || { badge_num: '01', title: 'Build foundations', days_label: 'Days 1 – 30' };
        for (let i = 0; i < phases.length; i++) {
            if (parseInt(phases[i].phase_num, 10) === state.selectedPhaseNum) {
                activePhase = phases[i];
                break;
            }
        }

        let selectedCount = 0;
        let selectedMinutes = 0;
        tasks.forEach(function (t) {
            if (t && t.task_id && !t.already_in_planner && state.selectedWeekTaskIds.has(String(t.task_id))) {
                selectedCount++;
                selectedMinutes += parseInt(t.estimated_minutes || '60', 10) || 60;
            }
        });

        const phaseCtxEl = document.getElementById('cnmBpPlanWeekPhaseContext');
        const capCtxEl = document.getElementById('cnmBpPlanWeekCapContext');
        const countEl = document.getElementById('cnmBpPlanWeekSelectionCount');
        const listEl = document.getElementById('cnmBpPlanWeekTaskList');
        const applyBtn = document.getElementById('cnmBpApplyWeekTasksBtn');

        if (phaseCtxEl) {
            phaseCtxEl.textContent = 'Blueprint Context · Phase ' + (activePhase.badge_num || '01') + ': ' + (activePhase.title || '') + ' (' + (activePhase.days_label || '') + ')';
        }
        const selHrs = Math.round((selectedMinutes / 60) * 10) / 10;
        if (capCtxEl) {
            capCtxEl.textContent = 'Currently in Weekly Planner: ' + (cap.committed_label || '0h')
                + ' / ' + (cap.available_label || 'Not set') + ' available · Selected to add now: '
                + selectedCount + ' task(s) (' + selHrs + 'h). Existing Weekly Planner tasks are preserved.';
        }
        if (countEl) {
            countEl.textContent = selectedCount + ' of ' + tasks.length + ' suggested task(s) selected to schedule';
        }

        if (listEl) {
            if (tasks.length === 0) {
                listEl.innerHTML = '<div class="cnm-bp-edit-item" style="color:var(--rh-muted);font-size:14px;">No suggested tasks fit the remaining net weekly capacity right now. Increase weekly study hours in Adjust blueprint or open Weekly Planner directly.</div>';
            } else {
                listEl.innerHTML = tasks.map(function (t) {
                    const tid = String(t.task_id || '');
                    const already = !!t.already_in_planner;
                    const checked = !already && state.selectedWeekTaskIds.has(tid);
                    const cleanTopic = String(t.chapter || '').replace(/^\s*\d+\s*[\.\-\:]?\s*/, '');
                    return '<label class="cnm-bp-task-check-row" data-plan-task-id="' + escHtml(tid) + '">'
                        + '<input type="checkbox" data-week-task-checkbox="' + escHtml(tid) + '"'
                        + (checked ? ' checked' : '')
                        + (already ? ' disabled' : '') + '>'
                        + '<div style="flex:1;min-width:0;">'
                        + '<div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;">'
                        + '<strong style="font-size:15px;color:var(--rh-text);">' + escHtml((t.subject || 'General') + ' · ' + cleanTopic) + '</strong>'
                        + (already
                            ? '<span class="cnm-bp-task-scheduled-tag">Already in Weekly Planner</span>'
                            : ('<span style="font-size:13px;color:var(--rh-gold);font-weight:700;">' + escHtml(String(t.estimated_minutes || 60) + ' min') + '</span>'))
                        + '</div>'
                        + '<div style="font-size:13px;color:var(--rh-muted);margin-top:2px;">'
                        + escHtml((t.task_type || 'Study Block') + ' · ' + (t.day_name || '') + ' (' + (t.planned_date || '') + ')')
                        + '</div>'
                        + (t.rationale ? ('<div style="font-size:12.5px;color:var(--rh-subtle);margin-top:2px;">' + escHtml(t.rationale) + '</div>') : '')
                        + '</div></label>';
                }).join('');
            }
        }

        if (applyBtn) {
            applyBtn.disabled = state.inFlightPublish || selectedCount === 0;
            applyBtn.textContent = selectedCount > 0
                ? ('Apply ' + selectedCount + ' selected task' + (selectedCount === 1 ? '' : 's') + ' to Weekly Planner')
                : 'Select tasks to apply';
        }
    }

    async function applySelectedTasksToWeeklyPlanner(triggerBtn) {
        if (state.inFlightPublish || !canEdit) return;
        const selectedIds = Array.from(state.selectedWeekTaskIds);
        if (selectedIds.length === 0) return;

        state.inFlightPublish = true;
        const errBox = document.getElementById('cnmBpPlanWeekError');
        const errTxt = document.getElementById('cnmBpPlanWeekErrorText');
        if (errBox) errBox.hidden = true;
        renderPlanThisWeekModalContent();

        const res = await apiRequest('/blueprint/publish', 'POST', {
            selected_task_ids: selectedIds,
        });

        state.inFlightPublish = false;
        if (res.ok && res.data && res.data.success) {
            if (res.data.blueprint) {
                state.blueprint = res.data.blueprint;
            }
            selectedIds.forEach(function (id) { state.selectedWeekTaskIds.delete(id); });
            renderAll();
            renderPlanThisWeekModalContent();
            const addedCnt = res.data.published_tasks_count != null ? res.data.published_tasks_count : selectedIds.length;
            const dupCnt = res.data.skipped_duplicates || 0;
            const summary = 'Added ' + addedCnt + ' Blueprint task(s) to your Weekly Planner'
                + (dupCnt > 0 ? (' (' + dupCnt + ' already scheduled, duplicates prevented)') : '')
                + '. Existing Weekly Planner tasks remain intact.';
            showLiveNotice('Applied to Weekly Planner', summary);
            return;
        }

        const msg = (res.data && (res.data.error || res.data.message)) || 'Could not apply selected tasks right now. Your selection is preserved — please retry.';
        if (errTxt) errTxt.textContent = msg;
        if (errBox) errBox.hidden = false;
        renderPlanThisWeekModalContent();
    }

    /* ------------------------------------------------------------------
     * Global Event Delegation
     * ------------------------------------------------------------------ */
    document.addEventListener('change', function (ev) {
        const cb = ev.target.closest('[data-week-task-checkbox]');
        if (cb) {
            const tid = cb.getAttribute('data-week-task-checkbox');
            if (tid) {
                if (cb.checked) state.selectedWeekTaskIds.add(tid);
                else state.selectedWeekTaskIds.delete(tid);
                renderPlanThisWeekModalContent();
            }
        }
    });

    document.addEventListener('click', async function (ev) {
        // Close modal when clicking backdrop directly
        if (ev.target && ev.target.classList && ev.target.classList.contains('cnm-bp-modal-backdrop')) {
            closeAllModals(true);
            return;
        }

        const btn = ev.target.closest('[data-bp-action]');
        if (!btn) return;

        const action = btn.getAttribute('data-bp-action');

        if (action === 'select-phase') {
            const pNum = parseInt(btn.getAttribute('data-phase-num') || '1', 10) || 1;
            state.selectedPhaseNum = pNum;
            renderAll();
            return;
        }

        if (action === 'toggle-mobile-goal') {
            state.mobileGoalExpanded = !state.mobileGoalExpanded;
            const details = document.getElementById('cnmBpMobileGoalDetails');
            if (details) details.hidden = !state.mobileGoalExpanded;
            btn.setAttribute('aria-expanded', state.mobileGoalExpanded ? 'true' : 'false');
            return;
        }

        if (action === 'dismiss-live-notice') {
            hideLiveNotice();
            return;
        }

        if (action === 'close-modals') {
            closeAllModals(true);
            return;
        }

        if (action === 'open-adjust-modal') {
            if (!canEdit) return;
            populateAdjustModal(null);
            openModal('cnmBpAdjustModal', btn);
            return;
        }

        if (action === 'save-provisional-now') {
            if (!canEdit) return;
            const gh = (state.blueprint && state.blueprint.goal_and_horizon) || {};
            const assump = (state.blueprint && state.blueprint.assumptions) || {};
            await submitSavePayload('adjust', {
                assumptions: {
                    goal_statement: gh.goal_statement || '',
                    target_exam: assump.target_exam || 'JEE',
                    start_date: gh.start_date || assump.start_date,
                    exam_date: assump.exam_date || '',
                },
            }, null, null, btn);
            return;
        }

        if (action === 'save-adjust-form') {
            const payload = collectAdjustFormPayload();
            await submitSavePayload('adjust', payload, 'cnmBpAdjustModalError', 'cnmBpAdjustModalErrorText', btn);
            return;
        }

        if (action === 'preview-adjust-changes') {
            const payload = collectAdjustFormPayload();
            await openProposedChangesPreview(payload, btn);
            return;
        }

        if (action === 'open-upstream-preview') {
            await openProposedChangesPreview({}, btn);
            return;
        }

        if (action === 'apply-previewed-changes') {
            if (!state.previewResult) return;
            const resetCheck = document.getElementById('cnmBpResetCustomPhasesCheck');
            const savePayload = {
                assumptions: state.previewResult.requestAssumptions,
                regenerate_draft: true,
                reset_custom_phases: !!(resetCheck && resetCheck.checked),
            };
            await submitSavePayload('adjust', savePayload, null, null, btn);
            return;
        }

        if (action === 'open-phase-modal') {
            if (!canEdit) return;
            const pNum = parseInt(btn.getAttribute('data-phase-num') || String(state.selectedPhaseNum), 10) || 1;
            const focusMs = btn.getAttribute('data-focus-section') === 'milestone';
            openPhaseEditor(pNum, btn, focusMs, null);
            return;
        }

        if (action === 'add-catalog-priority') {
            if (!state.editingPhaseDraft) return;
            syncPhaseInputsIntoDraft();
            const sel = document.getElementById('cnmBpCatalogTopicSelect');
            const catalog = Array.isArray(state.blueprint && state.blueprint.topic_catalog) ? state.blueprint.topic_catalog : [];
            const idx = sel ? parseInt(sel.value || '0', 10) : 0;
            const item = catalog[idx];
            if (!item) return;
            if (!Array.isArray(state.editingPhaseDraft.priorities)) {
                state.editingPhaseDraft.priorities = [];
            }
            const defaultWork = item.rating === 'C'
                ? 'Concept repair'
                : (item.rating === 'B' ? 'Advanced application' : (item.rating === 'N/A' ? 'First exposure' : 'Focused practice'));
            state.editingPhaseDraft.priorities.push({
                chapter_id: item.chapter_id,
                subject: item.subject,
                chapter: item.chapter,
                display_topic: item.display_topic,
                rating: item.rating,
                recommended_work: defaultWork,
                reason: 'Added to Phase ' + state.editingPhaseNum + ' priorities.',
            });
            renderPhasePrioritiesEditor();
            return;
        }

        if (action === 'remove-prio') {
            if (!state.editingPhaseDraft) return;
            syncPhaseInputsIntoDraft();
            const idx = parseInt(btn.getAttribute('data-idx') || '-1', 10);
            if (idx >= 0 && Array.isArray(state.editingPhaseDraft.priorities)) {
                state.editingPhaseDraft.priorities.splice(idx, 1);
                renderPhasePrioritiesEditor();
            }
            return;
        }

        if (action === 'move-prio-up' || action === 'move-prio-down') {
            if (!state.editingPhaseDraft) return;
            syncPhaseInputsIntoDraft();
            const idx = parseInt(btn.getAttribute('data-idx') || '-1', 10);
            const arr = state.editingPhaseDraft.priorities || [];
            const swapIdx = action === 'move-prio-up' ? idx - 1 : idx + 1;
            if (idx >= 0 && swapIdx >= 0 && swapIdx < arr.length) {
                const tmp = arr[idx];
                arr[idx] = arr[swapIdx];
                arr[swapIdx] = tmp;
                renderPhasePrioritiesEditor();
            }
            return;
        }

        if (action === 'add-milestone-criterion') {
            if (!state.editingPhaseDraft) return;
            syncPhaseInputsIntoDraft();
            if (!state.editingPhaseDraft.milestone) state.editingPhaseDraft.milestone = {};
            if (!Array.isArray(state.editingPhaseDraft.milestone.criteria)) {
                state.editingPhaseDraft.milestone.criteria = [];
            }
            state.editingPhaseDraft.milestone.criteria.push({
                criterion_id: 'p' + state.editingPhaseNum + '_c' + (state.editingPhaseDraft.milestone.criteria.length + 1),
                text: '',
                evidence_type: 'independent_reassessment',
            });
            renderMilestoneCriteriaEditor();
            return;
        }

        if (action === 'remove-criterion') {
            if (!state.editingPhaseDraft || !state.editingPhaseDraft.milestone) return;
            syncPhaseInputsIntoDraft();
            const idx = parseInt(btn.getAttribute('data-idx') || '-1', 10);
            if (idx >= 0 && Array.isArray(state.editingPhaseDraft.milestone.criteria)) {
                state.editingPhaseDraft.milestone.criteria.splice(idx, 1);
                renderMilestoneCriteriaEditor();
            }
            return;
        }

        if (action === 'save-phase-form') {
            if (!state.editingPhaseDraft || !Array.isArray(state.editingPhasePlansAll)) return;
            syncPhaseInputsIntoDraft();
            state.editingPhaseDraft.is_customized = true;
            await submitSavePayload('phase', {
                phase_plans: state.editingPhasePlansAll,
            }, 'cnmBpPhaseModalError', 'cnmBpPhaseModalErrorText', btn);
            return;
        }

        if (action === 'retry-recovery-save') {
            const rec = getActiveRecoveryRecord();
            if (!rec || !rec.payload) return;
            await submitSavePayload(rec.kind || 'adjust', rec.payload, null, null, btn);
            return;
        }

        if (action === 'inspect-recovery-draft') {
            const rec = getActiveRecoveryRecord();
            if (!rec || !rec.payload) return;
            if (rec.kind === 'phase' && Array.isArray(rec.payload.phase_plans)) {
                openPhaseEditor(state.selectedPhaseNum || 1, btn, false, rec.payload.phase_plans);
            } else {
                populateAdjustModal(rec.payload);
                openModal('cnmBpAdjustModal', btn);
            }
            return;
        }

        if (action === 'discard-recovery-draft') {
            clearRecoveryDraft();
            return;
        }

        if (action === 'reload-latest-state') {
            btn.disabled = true;
            const res = await apiRequest('/blueprint/state', 'GET');
            btn.disabled = false;
            if (res.ok && res.data && res.data.blueprint) {
                state.blueprint = res.data.blueprint;
                state.weekSelectionInitialized = false;
                hideConflictBanner();
                renderAll();
                showLiveNotice('Reloaded latest Blueprint', 'Showing the most recently saved version of your 90-Day Blueprint.');
            } else {
                window.location.reload();
            }
            return;
        }

        if (action === 'open-plan-week-modal') {
            if (!canEdit) return;
            openPlanThisWeekModal(btn);
            return;
        }

        if (action === 'select-all-week-tasks') {
            const tasks = Array.isArray(state.blueprint && state.blueprint.proposed_tasks_next_7_days)
                ? state.blueprint.proposed_tasks_next_7_days
                : [];
            tasks.forEach(function (t) {
                if (t && t.task_id && !t.already_in_planner) {
                    state.selectedWeekTaskIds.add(String(t.task_id));
                }
            });
            renderPlanThisWeekModalContent();
            return;
        }

        if (action === 'clear-all-week-tasks') {
            state.selectedWeekTaskIds.clear();
            renderPlanThisWeekModalContent();
            return;
        }

        if (action === 'apply-selected-week-tasks') {
            await applySelectedTasksToWeeklyPlanner(btn);
            return;
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            if (state.activeModalId) {
                ev.preventDefault();
                closeAllModals(true);
            } else if (navDrawer && navDrawer.classList.contains('is-open')) {
                ev.preventDefault();
                closeNavDrawer(true);
            }
        }
    });

    // Boot: check user-scoped recovery draft without mutating server state
    renderRecoveryBanner();
})();
