/**
 * REFOCUS Weekly Review & Mentorship v1 Frontend Controller
 *
 * Implements:
 * - Views: Weekly Review home/history, 3-step workspace (1. Review your week -> 2. Reflect -> 3. Adjust next week),
 *   completed review detail & dated amendments, controlled mentor sharing preview, and mentor feedback actions
 *   (Accept / Edit / Discuss / Skip) with explicit plan comparison and revision guards.
 * - Mobile & desktop plan-history limitation notice ("Based on the current saved plan; original commitment history unavailable.").
 * - Mobile adjustment card stacking (selection -> subject -> title -> description -> reason) + expandable supporting evidence.
 * - Single checkbox + plain "Selected" text (no duplicate tick); skipped proposals unchecked; applied proposals linked to task.
 * - Actual count buttons ("Review N changes" / "Apply N changes").
 * - Verified local draft recovery in localStorage ("Saved on this device" only when verified).
 */
(function () {
    'use strict';

    var boot = window.CNM_WEEKLY_REVIEW_BOOT || {};
    var restBaseUrl = (boot.rest_base_url || '/wp-json/cnm-dashboard/v1/refocus/weekly-review').replace(/\/$/, '');
    var restNonce = boot.rest_nonce || '';
    var studentId = parseInt(boot.student_id, 10) || 0;
    var canEdit = !!boot.can_edit;
    var isParentView = !!boot.is_parent_view;
    var loginUrl = boot.login_url || '/wp-login.php';

    var state = {
        workspace: boot.workspace || null,
        activeStep: (boot.workspace && boot.workspace.active_step) || 1,
        showHistoryPanel: false,
        showCustomForm: false,
        expandedEvidence: {},
        confirmModalOpen: false,
        shareModalOpen: false,
        mentorProposalModal: null, // { feedbackId, feedbackVersion, proposalId, proposal, mode: 'accept'|'edit', alreadyApplied: bool }
        banner: null, // { type: 'info'|'warning'|'error'|'success', text: string, actions: [] }
        reconcileConflict: null, // { errorCode, message, actionId, completeWithoutChanges, options }
        stalePlanConflict: false,
        pendingActionId: (boot.workspace && boot.workspace.review && boot.workspace.review.pending_operation && boot.workspace.review.pending_operation.action_id) || null,
        pendingActionPayloadHash: null,
        pendingMentorAction: null,
        deviceSaveVerified: false,
        shareForm: {
            includeReflections: true,
            includeDistractionNotes: false,
            mentorQuestion: (boot.workspace && boot.workspace.reflections && boot.workspace.reflections.mentor_question) || ''
        },
        sharePreview: (boot.workspace && boot.workspace.mentorship && boot.workspace.mentorship.share_preview) || null,
        sharePreviewPromise: null,
        shareStaleConflict: null
    };

    function initMobileNavDrawer() {
        var menuBtn = document.getElementById('cnmRhMenuBtn');
        var closeBtn = document.getElementById('cnmRhDrawerCloseBtn');
        var drawer = document.getElementById('cnmRhNavDrawer');
        var backdrop = document.getElementById('cnmRhBackdrop');

        function setOpen(open) {
            if (!drawer || !backdrop) return;
            if (open) {
                drawer.classList.add('is-open');
                backdrop.classList.add('is-open');
                if (menuBtn) menuBtn.setAttribute('aria-expanded', 'true');
            } else {
                drawer.classList.remove('is-open');
                backdrop.classList.remove('is-open');
                if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
            }
        }

        if (menuBtn) menuBtn.addEventListener('click', function () { setOpen(true); });
        if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });
        if (backdrop) backdrop.addEventListener('click', function () { setOpen(false); });
    }

    function initUnavailableRetry() {
        var retryBtn = document.getElementById('cnmWrRetryLoadBtn');
        if (retryBtn) {
            retryBtn.addEventListener('click', function () {
                window.location.reload();
            });
        }
    }

    function getDraftStorageKey(weekKey) {
        return 'cnm_wr_draft_v1_' + studentId + '_' + (weekKey || 'current');
    }

    function getPendingShareStorageKey(weekKey) {
        return 'cnm_wr_pending_share_v1_' + studentId + '_' + (weekKey || 'current');
    }

    function buildShareSelectionKey(weekKey, includeReflections, includeDistractionNotes, mentorQuestion) {
        return JSON.stringify({
            week_key: weekKey || 'current',
            include_reflections: !!includeReflections,
            include_distraction_notes: !!includeDistractionNotes,
            mentor_question: String(mentorQuestion || '').trim()
        });
    }

    function loadPendingShareRecord(weekKey) {
        if (!canEdit) return null;
        try {
            var raw = window.localStorage.getItem(getPendingShareStorageKey(weekKey));
            if (!raw) return null;
            var parsed = JSON.parse(raw);
            if (!parsed || parsed.week_key !== (weekKey || 'current') || !parsed.action_id) return null;
            return parsed;
        } catch (err) {
            return null;
        }
    }

    function savePendingShareRecord(weekKey, record) {
        if (!canEdit) return;
        try {
            window.localStorage.setItem(getPendingShareStorageKey(weekKey), JSON.stringify(record));
        } catch (err) {}
    }

    function clearPendingShareRecord(weekKey) {
        try {
            window.localStorage.removeItem(getPendingShareStorageKey(weekKey));
        } catch (err) {}
    }

    function saveLocalRecoveryDraft() {
        if (!canEdit || !state.workspace) return false;
        var wk = state.workspace.week_key || 'current';
        var key = getDraftStorageKey(wk);
        var payload = {
            week_key: wk,
            base_version: (state.workspace.review && state.workspace.review.version) || 0,
            saved_at: new Date().toISOString(),
            pending_action_id: state.pendingActionId || null,
            reflections: state.workspace.reflections || {},
            proposals: state.workspace.proposals || []
        };
        try {
            var serialized = JSON.stringify(payload);
            window.localStorage.setItem(key, serialized);
            var readBack = window.localStorage.getItem(key);
            if (readBack === serialized) {
                state.deviceSaveVerified = true;
                updateDeviceSaveBadge();
                return true;
            }
        } catch (err) {
            state.deviceSaveVerified = false;
        }
        state.deviceSaveVerified = false;
        updateDeviceSaveBadge();
        return false;
    }

    function clearLocalRecoveryDraft(weekKey) {
        try {
            window.localStorage.removeItem(getDraftStorageKey(weekKey));
        } catch (err) {}
        state.deviceSaveVerified = false;
    }

    function checkAndRestoreLocalDraft() {
        if (!canEdit || !state.workspace) return;
        var wk = state.workspace.week_key || 'current';
        var rev = state.workspace.review || {};
        if (rev.pending_operation && rev.pending_operation.action_id) {
            state.pendingActionId = rev.pending_operation.action_id;
            state.activeStep = 3;
        }
        if (state.workspace.mentorship && state.workspace.mentorship.share_preview) {
            state.sharePreview = state.workspace.mentorship.share_preview;
        }
        var pendingShare = loadPendingShareRecord(wk);
        if (pendingShare) {
            state.shareForm.includeReflections = !!pendingShare.include_reflections;
            state.shareForm.includeDistractionNotes = !!pendingShare.include_distraction_notes;
            state.shareForm.mentorQuestion = pendingShare.mentor_question || '';
        }
        try {
            var raw = window.localStorage.getItem(getDraftStorageKey(wk));
            if (!raw) return;
            var parsed = JSON.parse(raw);
            if (!parsed || parsed.week_key !== wk) return;
            var serverVer = rev.version || 0;
            if (parsed.base_version === serverVer && rev.review_status !== 'completed') {
                if (parsed.reflections) {
                    state.workspace.reflections = parsed.reflections;
                }
                if (parsed.pending_action_id && !state.pendingActionId) {
                    state.pendingActionId = parsed.pending_action_id;
                }
                state.deviceSaveVerified = true;
            }
        } catch (err) {
            state.deviceSaveVerified = false;
        }
    }

    function updateDeviceSaveBadge() {
        var node = document.getElementById('cnmWrDeviceSaveStatus');
        if (!node) return;
        if (state.deviceSaveVerified) {
            node.textContent = 'Saved on this device';
            node.style.display = 'inline-flex';
        } else {
            node.textContent = '';
            node.style.display = 'none';
        }
    }

    function formatMinutes(mins) {
        var m = parseInt(mins, 10) || 0;
        var abs = Math.abs(m);
        var sign = m < 0 ? '-' : '';
        if (abs < 60) return sign + abs + 'm';
        var h = Math.floor(abs / 60);
        var rem = abs % 60;
        return sign + (rem > 0 ? (h + 'h ' + rem + 'm') : (h + 'h'));
    }

    function pluralChanges(count, verb) {
        var n = parseInt(count, 10) || 0;
        return verb + ' ' + n + ' ' + (n === 1 ? 'change' : 'changes');
    }

    function getSelectedEditableProposals() {
        if (!state.workspace || !Array.isArray(state.workspace.proposals)) return [];
        return state.workspace.proposals.filter(function (p) {
            return !!p.selected && p.status !== 'applied';
        });
    }

    /**
     * Client-side live plan comparison arithmetic matching WeeklyReviewService::buildPlanComparison:
     * - Moving 45m within target week adds 0m weekly allocated time.
     * - Adding 20m unscheduled changes unscheduled work, not allocated time.
     */
    function computeLiveComparison() {
        var ws = state.workspace || {};
        var base = ws.plan_comparison || {};
        var allocBefore = parseInt(base.allocated_minutes_before, 10) || 0;
        var unschTasksBefore = parseInt(base.unscheduled_tasks_before, 10) || 0;
        var unschMinsBefore = parseInt(base.unscheduled_minutes_before, 10) || 0;

        var allocAfter = allocBefore;
        var unschTasksAfter = unschTasksBefore;
        var unschMinsAfter = unschMinsBefore;

        var beforeAfterChanges = [];
        var newTasks = [];

        var selected = getSelectedEditableProposals();
        selected.forEach(function (prop) {
            var pType = prop.proposal_type || 'custom';
            var sChoice = prop.schedule_choice || 'date';
            var dur = prop.is_untimed ? 0 : Math.max(0, parseInt(prop.duration_minutes, 10) || 0);
            var origDur = Math.max(0, parseInt(prop.original_duration_minutes || dur, 10) || 0);
            var tDate = sChoice === 'date' ? (prop.target_date || ws.next_week_start || '') : '';
            var srcInNext = !!prop.source_in_next_week;

            if (pType === 'move_task') {
                if (srcInNext) {
                    if (sChoice === 'date') {
                        // Moving within target week adds 0 weekly allocated minutes
                        beforeAfterChanges.push({
                            proposal_id: prop.proposal_id,
                            task_id: prop.target_task_id || '',
                            title: prop.title,
                            subject: prop.subject,
                            change_type: 'move_within_week',
                            before_summary: 'Scheduled on ' + (prop.source_date || 'current day') + ' (' + origDur + 'm)',
                            after_summary: 'Moved to ' + tDate + ' (' + dur + 'm) — 0m net weekly change',
                            net_allocated_delta_minutes: dur - origDur
                        });
                        allocAfter += (dur - origDur);
                    } else {
                        allocAfter = Math.max(0, allocAfter - origDur);
                        unschTasksAfter += 1;
                        unschMinsAfter += dur;
                        beforeAfterChanges.push({
                            proposal_id: prop.proposal_id,
                            task_id: prop.target_task_id || '',
                            title: prop.title,
                            subject: prop.subject,
                            change_type: 'move_to_unscheduled',
                            before_summary: 'Scheduled on ' + (prop.source_date || 'current day') + ' (' + origDur + 'm)',
                            after_summary: 'Moved to unscheduled list (' + dur + 'm)',
                            net_allocated_delta_minutes: -origDur
                        });
                    }
                } else {
                    if (sChoice === 'date') {
                        allocAfter += dur;
                        beforeAfterChanges.push({
                            proposal_id: prop.proposal_id,
                            task_id: prop.target_task_id || '',
                            title: prop.title,
                            subject: prop.subject,
                            change_type: 'move_into_next_week',
                            before_summary: 'Unfinished on ' + (prop.source_date || 'reviewed week') + ' (' + origDur + 'm)',
                            after_summary: 'Scheduled on ' + tDate + ' (' + dur + 'm)',
                            net_allocated_delta_minutes: dur
                        });
                    } else {
                        unschTasksAfter += 1;
                        unschMinsAfter += dur;
                        beforeAfterChanges.push({
                            proposal_id: prop.proposal_id,
                            task_id: prop.target_task_id || '',
                            title: prop.title,
                            subject: prop.subject,
                            change_type: 'move_to_unscheduled',
                            before_summary: 'Unfinished on ' + (prop.source_date || 'reviewed week') + ' (' + origDur + 'm)',
                            after_summary: 'Added to unscheduled list (' + dur + 'm)',
                            net_allocated_delta_minutes: 0
                        });
                    }
                }
            } else if (pType === 'reduce_scope') {
                var delta = dur - origDur;
                if (srcInNext && sChoice === 'date') {
                    allocAfter = Math.max(0, allocAfter + delta);
                } else if (!srcInNext && sChoice === 'date') {
                    allocAfter += dur;
                    delta = dur;
                } else if (sChoice === 'unscheduled') {
                    unschTasksAfter += 1;
                    unschMinsAfter += dur;
                    delta = 0;
                }
                beforeAfterChanges.push({
                    proposal_id: prop.proposal_id,
                    task_id: prop.target_task_id || '',
                    title: prop.title,
                    subject: prop.subject,
                    change_type: 'reduce_scope',
                    before_summary: 'Original scope: ' + origDur + 'm',
                    after_summary: 'Reduced scope: ' + dur + 'm (' + (sChoice === 'date' ? ('on ' + tDate) : 'unscheduled') + ')',
                    net_allocated_delta_minutes: delta
                });
            } else if (pType === 'rebalance_availability' && prop.target_task_id) {
                beforeAfterChanges.push({
                    proposal_id: prop.proposal_id,
                    task_id: prop.target_task_id,
                    title: prop.title,
                    subject: prop.subject,
                    change_type: 'rebalance_within_week',
                    before_summary: 'Scheduled on ' + (prop.source_date || 'heaviest day') + ' (' + origDur + 'm)',
                    after_summary: 'Rebalanced to ' + tDate + ' (' + dur + 'm) — 0m net weekly change',
                    net_allocated_delta_minutes: 0
                });
            } else {
                // New task proposal (add_concept, add_practice, schedule_correction, custom)
                if (sChoice === 'date') {
                    allocAfter += dur;
                } else {
                    unschTasksAfter += 1;
                    unschMinsAfter += dur;
                }
                newTasks.push({
                    proposal_id: prop.proposal_id,
                    title: prop.title,
                    subject: prop.subject,
                    task_type: prop.task_type || 'Practice',
                    duration_minutes: dur,
                    is_untimed: !!prop.is_untimed,
                    schedule_choice: sChoice,
                    target_date: sChoice === 'date' ? tDate : null,
                    schedule_summary: sChoice === 'date'
                        ? ('Scheduled on ' + tDate + ' (' + (prop.is_untimed ? 'Untimed' : (dur + 'm')) + ')')
                        : ('Unscheduled work (' + (prop.is_untimed ? 'Untimed' : (dur + 'm')) + ') — adds 0m to scheduled time')
                });
            }
        });

        return {
            target_week_key: base.target_week_key || ws.next_week_key || '',
            selected_changes_count: selected.length,
            before_after_changes: beforeAfterChanges,
            new_tasks: newTasks,
            allocated_minutes_before: allocBefore,
            allocated_minutes_after: allocAfter,
            allocated_minutes_delta: allocAfter - allocBefore,
            unscheduled_tasks_before: unschTasksBefore,
            unscheduled_tasks_after: unschTasksAfter,
            unscheduled_minutes_before: unschMinsBefore,
            unscheduled_minutes_after: unschMinsAfter,
            unscheduled_minutes_delta: unschMinsAfter - unschMinsBefore,
            availability_is_set: !!base.availability_is_set,
            weekly_available_minutes: base.weekly_available_minutes,
            availability_label: base.availability_label || 'Availability not set'
        };
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                var v = attrs[k];
                if (v === undefined || v === null) return;
                if (k === 'className') node.className = v;
                else if (k === 'style') node.style.cssText = v;
                else if (k === 'checked') node.checked = !!v;
                else if (k === 'disabled') node.disabled = !!v;
                else if (k === 'hidden') node.hidden = !!v;
                else if (k === 'value') node.value = String(v);
                else node.setAttribute(k, String(v));
            });
        }
        if (children !== undefined && children !== null) {
            if (Array.isArray(children)) {
                children.forEach(function (c) {
                    if (c === undefined || c === null) return;
                    node.appendChild(c instanceof Node ? c : document.createTextNode(String(c)));
                });
            } else if (children instanceof Node) {
                node.appendChild(children);
            } else {
                node.textContent = String(children);
            }
        }
        return node;
    }

    function apiRequest(path, method, bodyObj) {
        var url = restBaseUrl + (path ? ('/' + path.replace(/^\//, '')) : '');
        if (isParentView && studentId > 0 && method === 'GET') {
            url += (url.indexOf('?') === -1 ? '?' : '&') + 'student_id=' + encodeURIComponent(String(studentId));
        }
        var opts = {
            method: method || 'GET',
            headers: {
                'X-WP-Nonce': restNonce,
                'Accept': 'application/json'
            },
            credentials: 'same-origin'
        };
        if (bodyObj && method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(bodyObj);
        }
        return fetch(url, opts).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        });
    }

    function generateActionId(prefix) {
        return (prefix || 'wr_act') + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
    }

    function loadWeekWorkspace(weekKey) {
        state.banner = { type: 'info', text: 'Loading Weekly Review for ' + weekKey + '...' };
        renderApp();
        var q = '?week_key=' + encodeURIComponent(weekKey);
        if (isParentView && studentId > 0) {
            q += '&student_id=' + encodeURIComponent(String(studentId));
        }
        fetch(restBaseUrl + q, {
            method: 'GET',
            headers: { 'X-WP-Nonce': restNonce, 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function (r) {
            if (r.status === 401) {
                state.banner = {
                    type: 'error',
                    text: 'Your session has expired. Your inputs on this device are preserved — please sign in again.',
                    loginLink: true
                };
                renderApp();
                return;
            }
            if (!r.ok || !r.data || !r.data.workspace) {
                state.banner = {
                    type: 'error',
                    text: (r.data && r.data.error) || 'Weekly Review data is temporarily unavailable. Your saved reviews and study records are untouched.',
                    retryWeek: weekKey
                };
                renderApp();
                return;
            }
            state.workspace = r.data.workspace;
            state.banner = null;
            state.reconcileConflict = null;
            state.stalePlanConflict = false;
            checkAndRestoreLocalDraft();
            renderApp();
        })
        .catch(function () {
            state.banner = {
                type: 'error',
                text: 'Network interruption while loading Weekly Review. Your saved reviews are safe — please retry.',
                retryWeek: weekKey
            };
            renderApp();
        });
    }

    function renderApp() {
        var root = document.getElementById('cnmWrAppRoot');
        if (!root || !state.workspace) return;
        root.textContent = '';

        var ws = state.workspace;
        var rev = ws.review || {};
        var ment = ws.mentorship || {};
        var pHist = ws.plan_history || {};

        // 1. Top Header Bar (Title, Week Selector, Separate Review & Mentorship Status Badges)
        var header = el('header', { className: 'cnm-wr-top-header', id: 'cnmWrTopHeader' });
        var hLeft = el('div', { className: 'cnm-wr-header-left' });
        var eyeRow = el('div', { className: 'cnm-wr-eyebrow-row' });
        eyeRow.appendChild(el('span', { className: 'cnm-wr-eyebrow' }, 'REVIEW & IMPROVE \u00b7 WEEKLY REVIEW'));
        if (ws.is_week_so_far) {
            eyeRow.appendChild(el('span', {
                className: 'cnm-wr-badge cnm-wr-badge-gold',
                id: 'cnmWrWeekSoFarBadge'
            }, ws.week_status_badge || 'Week so far'));
        }
        if (isParentView) {
            eyeRow.appendChild(el('span', {
                className: 'cnm-wr-badge cnm-wr-badge-blue',
                id: 'cnmWrParentReadOnlyBadge'
            }, 'Parent Read-Only Summary'));
        }
        hLeft.appendChild(eyeRow);
        hLeft.appendChild(el('h1', { className: 'cnm-wr-page-title' }, 'Weekly Review \u2014 ' + (ws.week_label || ws.week_key)));
        hLeft.appendChild(el('p', { className: 'cnm-wr-subtitle' },
            'Inspect real task, study-time, and learning evidence (' + (ws.timezone || 'Asia/Kolkata') + '), reflect on what worked, and make targeted adjustments to next week\u2019s plan.'));
        header.appendChild(hLeft);

        var hRight = el('div', { className: 'cnm-wr-header-controls' });
        var pills = el('div', { className: 'cnm-wr-status-pills' });
        var revBadgeClass = rev.review_status === 'completed'
            ? 'cnm-wr-badge cnm-wr-badge-green'
            : (rev.review_status === 'draft' ? 'cnm-wr-badge cnm-wr-badge-amber' : 'cnm-wr-badge');
        pills.appendChild(el('span', {
            className: revBadgeClass,
            id: 'cnmWrReviewStatusBadge',
            'data-review-status': rev.review_status || 'not_started'
        }, 'Review: ' + (rev.review_status_label || 'Not started')));

        if (!isParentView && ment.mentorship_status) {
            var mBadgeClass = ment.mentorship_status === 'feedback_available'
                ? 'cnm-wr-badge cnm-wr-badge-gold'
                : (ment.mentorship_status === 'awaiting_feedback' ? 'cnm-wr-badge cnm-wr-badge-blue' : 'cnm-wr-badge');
            pills.appendChild(el('span', {
                className: mBadgeClass,
                id: 'cnmWrMentorshipStatusBadge',
                'data-mentorship-status': ment.mentorship_status || 'not_shared'
            }, 'Mentorship: ' + (ment.mentorship_status_label || 'Not shared')));
        }

        var devBadge = el('span', {
            className: 'cnm-wr-badge cnm-wr-badge-green',
            id: 'cnmWrDeviceSaveStatus',
            style: state.deviceSaveVerified ? 'display:inline-flex;' : 'display:none;'
        }, state.deviceSaveVerified ? 'Saved on this device' : '');
        pills.appendChild(devBadge);
        hRight.appendChild(pills);

        // Week selector + Home/History toggle
        var pickerRow = el('div', { className: 'cnm-wr-week-picker-row' });
        pickerRow.appendChild(el('label', { className: 'cnm-wr-week-label', 'for': 'cnmWrWeekSelect' }, 'Week:'));
        var sel = el('select', { className: 'cnm-wr-select', id: 'cnmWrWeekSelect' });
        var weeksList = Array.isArray(ws.available_weeks) ? ws.available_weeks : [];
        weeksList.forEach(function (w) {
            var optText = w.week_key + ' \u00b7 ' + (w.week_label || '') +
                (w.is_week_so_far ? ' (Week so far)' : '') +
                ' [' + (w.review_status_label || 'Not started') + ']';
            var opt = el('option', { value: w.week_key }, optText);
            if (w.week_key === ws.week_key) opt.selected = true;
            sel.appendChild(opt);
        });
        sel.addEventListener('change', function (e) {
            loadWeekWorkspace(e.target.value);
        });
        pickerRow.appendChild(sel);

        var histBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary',
            id: 'cnmWrToggleHistoryBtn',
            'aria-expanded': state.showHistoryPanel ? 'true' : 'false'
        }, state.showHistoryPanel ? 'Hide Review History' : 'Review Home & History');
        histBtn.addEventListener('click', function () {
            state.showHistoryPanel = !state.showHistoryPanel;
            renderApp();
        });
        pickerRow.appendChild(histBtn);

        if (canEdit && !isParentView) {
            var shareBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-secondary',
                id: 'cnmWrOpenShareModalBtn'
            }, 'Preview & share with mentor');
            shareBtn.addEventListener('click', function () {
                openMentorShareModal(ws);
            });
            pickerRow.appendChild(shareBtn);
        }

        hRight.appendChild(pickerRow);
        header.appendChild(hRight);
        root.appendChild(header);

        // 2. Plan History Notice (MUST appear on desktop AND mobile whenever original commitment history is unavailable)
        if (pHist && pHist.original_history_available === false) {
            var noticeText = pHist.notice || 'Based on the current saved plan; original commitment history unavailable.';
            var planNotice = el('div', {
                className: 'cnm-wr-plan-history-notice',
                id: 'cnmWrPlanHistoryNotice',
                role: 'status'
            }, [
                el('span', { 'aria-hidden': 'true' }, '\u24d8'),
                el('span', null, noticeText)
            ]);
            root.appendChild(planNotice);
        }

        // 3. Global Status / Error / Reconciliation Banner
        if (state.banner) {
            var bClass = 'cnm-wr-banner cnm-wr-banner-' + (state.banner.type || 'info');
            var bNode = el('div', { className: bClass, id: 'cnmWrStatusBanner', role: 'alert' });
            bNode.appendChild(el('span', null, state.banner.text));
            var bActs = el('div', { style: 'display:flex; gap:10px; flex-wrap:wrap;' });
            if (state.banner.retryWeek) {
                var rBtn = el('button', { type: 'button', className: 'cnm-wr-btn cnm-wr-btn-primary' }, 'Retry');
                rBtn.addEventListener('click', function () { loadWeekWorkspace(state.banner.retryWeek); });
                bActs.appendChild(rBtn);
            }
            if (state.banner.loginLink) {
                bActs.appendChild(el('a', { className: 'cnm-wr-btn cnm-wr-btn-primary', href: loginUrl }, 'Sign in again'));
            }
            bNode.appendChild(bActs);
            root.appendChild(bNode);
        }

        if (state.reconcileConflict) {
            root.appendChild(renderReconcileBanner(state.reconcileConflict));
        } else if (rev.pending_operation && rev.review_status !== 'completed' && canEdit && !isParentView) {
            var pendOp = rev.pending_operation;
            var appliedMap = (pendOp.progress && pendOp.progress.applied_by_proposal) || {};
            var appliedSoFarCount = Object.keys(appliedMap).length;
            var pendBanner = el('div', {
                className: 'cnm-wr-banner cnm-wr-banner-warning',
                id: 'cnmWrPendingOperationBanner',
                role: 'alert'
            });
            pendBanner.appendChild(el('div', null, [
                el('strong', { style: 'display:block; margin-bottom:4px;' }, 'Interrupted Plan Application Detected'),
                el('span', null, appliedSoFarCount + ' adjustment(s) from your previous submission were committed before the connection was interrupted. Click below to finish the remaining selected adjustments without duplicating tasks, or edit any proposal first to reconcile.')
            ]));
            var pendBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-primary',
                id: 'cnmWrRetryPendingApplyBtn'
            }, 'Complete interrupted plan application');
            pendBtn.addEventListener('click', function () {
                state.pendingActionId = pendOp.action_id || state.pendingActionId;
                executeApplyAdjustments(ws, false, pendBtn);
            });
            pendBanner.appendChild(pendBtn);
            root.appendChild(pendBanner);
        }

        // 4. Optional Home & History Overview Panel (View A & C)
        if (state.showHistoryPanel) {
            root.appendChild(renderHomeHistoryPanel(ws));
        }

        // 5. Completed Review Summary & Dated Amendments Panel (when review is Completed)
        if (rev.review_status === 'completed') {
            root.appendChild(renderCompletedReviewCard(ws));
        }

        // 6. Mentor Feedback & Proposals Panel (when shared or feedback available, never shown to parent viewer)
        if (!isParentView && ment && (ment.shared_snapshot || (Array.isArray(ment.feedback_history) && ment.feedback_history.length > 0))) {
            root.appendChild(renderMentorFeedbackPanel(ws));
        }

        // 7. Three-Step Workspace Stepper Bar (for students/admins; parents see read-only summary)
        if (!isParentView) {
            var stepper = el('nav', {
                className: 'cnm-wr-stepper-bar',
                id: 'cnmWrStepperBar',
                'aria-label': 'Weekly Review steps'
            });
            var stepsList = el('div', { className: 'cnm-wr-steps-list' });
            var stepDefs = [
                { num: 1, label: 'Review your week' },
                { num: 2, label: 'Reflect' },
                { num: 3, label: 'Adjust next week' }
            ];
            stepDefs.forEach(function (sd) {
                var isAct = state.activeStep === sd.num;
                var tab = el('button', {
                    type: 'button',
                    className: 'cnm-wr-step-tab' + (isAct ? ' is-active' : ''),
                    'data-wr-step': String(sd.num),
                    'aria-current': isAct ? 'step' : null
                }, [
                    el('span', { className: 'cnm-wr-step-num' }, String(sd.num)),
                    el('span', null, sd.label)
                ]);
                tab.addEventListener('click', function () {
                    state.activeStep = sd.num;
                    renderApp();
                });
                stepsList.appendChild(tab);
            });
            stepper.appendChild(stepsList);
            root.appendChild(stepper);
        }

        // 8. Active Step Content
        if (isParentView || state.activeStep === 1) {
            root.appendChild(renderStep1ReviewWeek(ws));
        } else if (state.activeStep === 2) {
            root.appendChild(renderStep2Reflect(ws));
        } else if (state.activeStep === 3) {
            root.appendChild(renderStep3AdjustNextWeek(ws));
        }

        // 9. Modals (Pre-Application Confirmation Modal, Mentor Share Preview Modal, Mentor Proposal Comparison Modal)
        if (state.confirmModalOpen) {
            root.appendChild(renderConfirmApplyModal(ws));
        }
        if (state.shareModalOpen) {
            root.appendChild(renderMentorShareModal(ws));
        }
        if (state.mentorProposalModal) {
            root.appendChild(renderMentorProposalConfirmModal(ws, state.mentorProposalModal));
        }
    }

    function renderHomeHistoryPanel(ws) {
        var card = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrHomeHistoryPanel' });
        var head = el('div', { className: 'cnm-wr-section-head' });
        head.appendChild(el('h2', { className: 'cnm-wr-section-title' }, 'Weekly Review Home & Past Reviews'));
        card.appendChild(head);

        var weeks = Array.isArray(ws.available_weeks) ? ws.available_weeks : [];
        var grid = el('div', { className: 'cnm-wr-context-grid' });
        weeks.forEach(function (w) {
            var box = el('div', {
                className: 'cnm-wr-context-box',
                'data-history-week': w.week_key
            });
            var top = el('div', { style: 'display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;' });
            top.appendChild(el('strong', null, w.week_key + ' \u2014 ' + (w.week_label || '')));
            if (w.is_week_so_far) {
                top.appendChild(el('span', { className: 'cnm-wr-badge cnm-wr-badge-gold' }, 'Week so far'));
            }
            box.appendChild(top);

            var badges = el('div', { style: 'display:flex; gap:8px; flex-wrap:wrap;' });
            badges.appendChild(el('span', { className: 'cnm-wr-badge' }, 'Review: ' + (w.review_status_label || 'Not started')));
            if (!isParentView && w.mentorship_status_label) {
                badges.appendChild(el('span', { className: 'cnm-wr-badge' }, 'Mentorship: ' + w.mentorship_status_label));
            }
            box.appendChild(badges);

            var openBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-secondary',
                style: 'align-self:flex-start;'
            }, w.week_key === ws.week_key ? 'Currently Open' : ('Open ' + w.week_key));
            if (w.week_key === ws.week_key) openBtn.disabled = true;
            openBtn.addEventListener('click', function () {
                loadWeekWorkspace(w.week_key);
            });
            box.appendChild(openBtn);
            grid.appendChild(box);
        });
        card.appendChild(grid);
        return card;
    }

    function renderCompletedReviewCard(ws) {
        var rev = ws.review || {};
        var card = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrCompletedDetailCard' });
        var head = el('div', { className: 'cnm-wr-section-head' });
        head.appendChild(el('div', null, [
            el('div', { className: 'cnm-wr-eyebrow' }, 'COMPLETED WEEKLY REVIEW'),
            el('h2', { className: 'cnm-wr-section-title' }, 'Completed on ' + (rev.completed_at || 'recorded date'))
        ]));
        head.appendChild(el('span', { className: 'cnm-wr-badge cnm-wr-badge-green', id: 'cnmWrFrozenSnapshotBadge' },
            rev.is_frozen_snapshot ? 'Frozen historical snapshot' : 'Completed'));
        card.appendChild(head);

        card.appendChild(el('p', { className: 'cnm-wr-secondary-copy' },
            'Completed weekly reviews preserve their historical evidence snapshot. Later activity in other weeks does not rewrite this completed review. You may add an explicit dated amendment below.'));

        var appliedAdjs = Array.isArray(rev.applied_adjustments) ? rev.applied_adjustments : [];
        if (appliedAdjs.length > 0) {
            var appSummaryBox = el('div', { className: 'cnm-wr-context-box', id: 'cnmWrCompletedAppliedList' });
            appSummaryBox.appendChild(el('strong', null, 'Applied adjustments (' + appliedAdjs.length + ')'));
            var appUl = el('ul', { className: 'cnm-wr-context-list' });
            appliedAdjs.forEach(function (adj) {
                appUl.appendChild(el('li', null, (adj.title || 'Task') + ' (' + (adj.subject || 'General') + ') \u2014 ' +
                    (adj.is_unscheduled ? 'Unscheduled' : (adj.scheduled_date || 'Scheduled')) +
                    (adj.duration_minutes ? (' \u00b7 ' + adj.duration_minutes + ' min') : '')));
            });
            appSummaryBox.appendChild(appUl);
            card.appendChild(appSummaryBox);
        }

        var amendments = Array.isArray(rev.amendments) ? rev.amendments : [];
        if (amendments.length > 0) {
            var amList = el('div', { className: 'cnm-wr-proposals-list', id: 'cnmWrAmendmentsList' });
            amendments.forEach(function (am) {
                var amBox = el('div', { className: 'cnm-wr-context-box' });
                amBox.appendChild(el('strong', { style: 'color:#dfc182;' }, 'Amendment recorded on ' + (am.amended_at || '')));
                amBox.appendChild(el('p', { className: 'cnm-wr-body-copy' }, am.amendment_note || ''));
                amList.appendChild(amBox);
            });
            card.appendChild(amList);
        }

        if (canEdit && !isParentView) {
            var amForm = el('div', { className: 'cnm-wr-field-group', id: 'cnmWrAmendmentForm' });
            amForm.appendChild(el('label', { className: 'cnm-wr-field-label', 'for': 'cnmWrAmendmentInput' }, 'Add a dated amendment to this completed review'));
            var amInput = el('textarea', {
                className: 'cnm-wr-textarea',
                id: 'cnmWrAmendmentInput',
                rows: '2',
                placeholder: 'Record an explicit follow-up note or amendment without overwriting the original snapshot...'
            });
            amForm.appendChild(amInput);
            var amBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-secondary',
                id: 'cnmWrSubmitAmendmentBtn',
                style: 'align-self:flex-start;'
            }, 'Save dated amendment');
            amBtn.addEventListener('click', function () {
                var note = amInput.value.trim();
                if (!note) {
                    state.banner = { type: 'warning', text: 'Please enter an amendment note before saving.' };
                    renderApp();
                    return;
                }
                amBtn.disabled = true;
                apiRequest('amend', 'POST', {
                    week_key: ws.week_key,
                    expected_version: (ws.review && ws.review.version) || 0,
                    action_id: generateActionId('wr_amend'),
                    amendment_note: note
                }).then(function (r) {
                    amBtn.disabled = false;
                    if (r.ok && r.data && r.data.workspace) {
                        state.workspace = r.data.workspace;
                        state.banner = { type: 'success', text: 'Dated amendment recorded on your completed review.' };
                        renderApp();
                    } else {
                        state.banner = { type: 'error', text: (r.data && r.data.error) || 'Could not save amendment right now.' };
                        renderApp();
                    }
                });
            });
            amForm.appendChild(amBtn);
            card.appendChild(amForm);
        }

        return card;
    }

    /**
     * STEP 1 — REVIEW YOUR WEEK
     * Three compact summaries (Task outcomes, Study time, Learning results) + Contextual evidence.
     */
    function renderStep1ReviewWeek(ws) {
        var wrap = el('div', { className: 'cnm-wr-app-root', id: 'cnmWrStep1Container' });
        var ev = ws.evidence || {};
        var tasks = ev.task_outcomes || {};
        var sTime = ev.study_time || {};
        var learn = ev.learning_results || {};
        var ctx = ev.contextual_evidence || {};

        // Three compact summaries
        var sumGrid = el('section', { className: 'cnm-wr-summary-grid', id: 'cnmWrThreeSummariesGrid' });

        // 1. Task Outcomes
        var tCard = el('article', { className: 'cnm-wr-summary-card', id: 'cnmWrSummaryTasks' });
        tCard.appendChild(el('div', { className: 'cnm-wr-eyebrow' }, '1. TASK OUTCOMES'));
        tCard.appendChild(el('h2', { className: 'cnm-wr-section-title' },
            (tasks.completed_count || 0) + ' / ' + (tasks.total_committed_tasks || 0) + ' tasks completed'));
        var tMetrics = el('div', { className: 'cnm-wr-metric-grid' });
        tMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Completed'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrTasksCompletedVal' },
                (tasks.completed_count || 0) + ' / ' + (tasks.total_committed_tasks || 0))
        ]));
        tMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Partial'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrTasksPartialVal' },
                (tasks.partial_count || 0) + ' / ' + (tasks.total_committed_tasks || 0))
        ]));
        tMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Blocked'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrTasksBlockedVal' },
                (tasks.blocked_count || 0) + ' / ' + (tasks.total_committed_tasks || 0))
        ]));
        tMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Unfinished'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrTasksUnfinishedVal' },
                (tasks.unfinished_count || 0) + ' / ' + (tasks.total_committed_tasks || 0))
        ]));
        tCard.appendChild(tMetrics);
        tCard.appendChild(el('div', { className: 'cnm-wr-policy-note' },
            tasks.mutually_exclusive_note || 'Each committed task is counted in exactly one outcome category with a clear denominator. Task completion is self-reported and never equated with mastery.'));
        sumGrid.appendChild(tCard);

        // 2. Study Time (Timer-recorded vs Manually reported separately)
        var stCard = el('article', { className: 'cnm-wr-summary-card', id: 'cnmWrSummaryTime' });
        stCard.appendChild(el('div', { className: 'cnm-wr-eyebrow' }, '2. STUDY TIME'));
        stCard.appendChild(el('h2', { className: 'cnm-wr-section-title' }, 'Timer vs Manually Reported'));
        var stMetrics = el('div', { className: 'cnm-wr-metric-grid' });
        stMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Timer-recorded (Focus Blocks)'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrTimerMinutesVal' },
                sTime.timer_recorded_formatted || formatMinutes(sTime.timer_recorded_minutes || 0))
        ]));
        stMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Manually reported'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrManualMinutesVal' },
                sTime.manually_reported_formatted || formatMinutes(sTime.manually_reported_minutes || 0))
        ]));
        stCard.appendChild(stMetrics);
        stCard.appendChild(el('div', { className: 'cnm-wr-policy-note', id: 'cnmWrStudyTimeNote' },
            sTime.missing_timer_notice || sTime.separation_note || 'Missing timer data does not mean you did not study. Timer-recorded Focus Block minutes and manually reported task minutes are shown separately and never combined into duplicate minutes.'));
        sumGrid.appendChild(stCard);

        // 3. Learning Results (Independent correctness on independently answered questions + separate coverage + separate assisted/solution views)
        var lrCard = el('article', { className: 'cnm-wr-summary-card', id: 'cnmWrSummaryLearning' });
        lrCard.appendChild(el('div', { className: 'cnm-wr-eyebrow' }, '3. LEARNING RESULTS'));
        lrCard.appendChild(el('h2', { className: 'cnm-wr-section-title' },
            'Independent: ' + (learn.independent_label || '0 / 0')));
        var lrMetrics = el('div', { className: 'cnm-wr-metric-grid' });
        lrMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Independent correctness (independent answers)'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrIndependentVal' },
                (learn.independent_correct || 0) + ' / ' + (learn.independent_denominator || 0))
        ]));
        lrMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Question coverage (independent / all questions)'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrIndependentCoverageVal' },
                (learn.independent_coverage_count !== undefined ? learn.independent_coverage_count : (learn.independent_correct || 0)) +
                ' / ' +
                (learn.independent_coverage_denominator !== undefined ? learn.independent_coverage_denominator : (learn.total_questions_evaluated || 0)))
        ]));
        lrMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Assisted attempts'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrAssistedVal' },
                String(learn.assisted_attempts_count || 0))
        ]));
        lrMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Solution views'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrSolutionViewsVal' },
                String(learn.solution_views_count || 0))
        ]));
        lrMetrics.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Reassessments passed'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrReassessVal' },
                (learn.reassessments_passed || 0) + ' / ' + (learn.reassessments_total || 0))
        ]));
        lrCard.appendChild(lrMetrics);
        lrCard.appendChild(el('div', { className: 'cnm-wr-policy-note', id: 'cnmWrLearningOverlapNote' },
            learn.activity_overlap_explanation || 'Independent correctness counts only questions answered independently without hints or solution views. Assisted attempts and solution views are separate activity measures that may overlap with each other and must not be added together or treated as independent mastery.'));
        sumGrid.appendChild(lrCard);

        wrap.appendChild(sumGrid);

        // Contextual Evidence Section
        var ctxCard = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrContextualEvidence' });
        ctxCard.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'CONTEXTUAL EVIDENCE'),
                el('h2', { className: 'cnm-wr-section-title' }, 'Focus Blocks, Mock Autopsy Follow-Through, Topic Ratings, Wins & Blocked Work')
            ])
        ]));

        var ctxGrid = el('div', { className: 'cnm-wr-context-grid' });

        // Focus Blocks
        var fbBox = el('div', { className: 'cnm-wr-context-box' });
        var fbData = ctx.focus_blocks || {};
        fbBox.appendChild(el('strong', null, 'Focus Blocks (' + (fbData.session_count || 0) + ' sessions \u00b7 ' + (fbData.total_minutes || 0) + 'm)'));
        var fbItems = Array.isArray(fbData.items) ? fbData.items : [];
        if (fbItems.length > 0) {
            var fbUl = el('ul', { className: 'cnm-wr-context-list' });
            fbItems.forEach(function (it) {
                fbUl.appendChild(el('li', null, (it.title || 'Focus Block') + ' \u2014 ' + (it.minutes_in_week || 0) + 'm'));
            });
            fbBox.appendChild(fbUl);
        } else {
            fbBox.appendChild(el('p', { className: 'cnm-wr-secondary-copy' }, 'No Focus Block timer sessions recorded for this week.'));
        }
        ctxGrid.appendChild(fbBox);

        // Mock Autopsy Follow-Through
        var maBox = el('div', { className: 'cnm-wr-context-box' });
        var maData = ctx.mock_autopsy || {};
        maBox.appendChild(el('strong', null, 'Mock Autopsy Follow-Through (' + (maData.autopsies_count || 0) + ' reviews \u00b7 ' + (maData.pending_reassessments_count || 0) + ' pending reassessments)'));
        var maItems = Array.isArray(maData.autopsies) ? maData.autopsies : [];
        if (maItems.length > 0) {
            var maUl = el('ul', { className: 'cnm-wr-context-list' });
            maItems.forEach(function (au) {
                maUl.appendChild(el('li', null, (au.test_title || 'Mock Test') + ' (' + (au.status || 'draft') + ')'));
            });
            maBox.appendChild(maUl);
        } else {
            maBox.appendChild(el('p', { className: 'cnm-wr-secondary-copy' }, 'No Mock Autopsy reviews recorded during this week.'));
        }
        ctxGrid.appendChild(maBox);

        // Topic-Rating Changes & Wins
        var trBox = el('div', { className: 'cnm-wr-context-box' });
        var trData = ctx.topic_rating_changes || {};
        var winData = ctx.wins || {};
        trBox.appendChild(el('strong', null, 'Topic-Rating Changes (' + (trData.count || 0) + ') & Wins (' + (winData.count || 0) + ')'));
        var trItems = Array.isArray(trData.items) ? trData.items : [];
        var winItems = Array.isArray(winData.items) ? winData.items : [];
        if (trItems.length > 0 || winItems.length > 0) {
            var twUl = el('ul', { className: 'cnm-wr-context-list' });
            trItems.forEach(function (tr) {
                twUl.appendChild(el('li', null, (tr.subject || 'Topic') + ' \u00b7 ' + (tr.topic_label || tr.topic_key) + ': ' + (tr.previous_rating ? (tr.previous_rating + ' \u2192 ') : '') + tr.rating));
            });
            winItems.forEach(function (wn) {
                twUl.appendChild(el('li', null, 'Win: ' + (wn.title || 'Recorded win')));
            });
            trBox.appendChild(twUl);
        } else {
            trBox.appendChild(el('p', { className: 'cnm-wr-secondary-copy' }, 'No topic-rating changes or wins recorded during this week.'));
        }
        ctxGrid.appendChild(trBox);

        // Blocked Work
        var blBox = el('div', { className: 'cnm-wr-context-box' });
        var blData = ctx.blocked_work || {};
        blBox.appendChild(el('strong', null, 'Relevant Blocked Work (' + (blData.count || 0) + ')'));
        var blItems = Array.isArray(blData.items) ? blData.items : [];
        if (blItems.length > 0) {
            var blUl = el('ul', { className: 'cnm-wr-context-list' });
            blItems.forEach(function (bt) {
                blUl.appendChild(el('li', null, (bt.title || 'Task') + ' (' + (bt.subject || 'General') + ')' + (bt.outcome_note ? (' \u2014 ' + bt.outcome_note) : '')));
            });
            blBox.appendChild(blUl);
        } else {
            blBox.appendChild(el('p', { className: 'cnm-wr-secondary-copy' }, 'No blocked tasks reported this week.'));
        }
        ctxGrid.appendChild(blBox);

        ctxCard.appendChild(ctxGrid);
        wrap.appendChild(ctxCard);

        // Step 1 Action Footer (only for interactive student/admin view)
        if (!isParentView) {
            var footer = el('footer', { className: 'cnm-wr-action-footer', id: 'cnmWrStep1Footer' });
            var primaryBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-primary cnm-wr-footer-primary-btn',
                id: 'cnmWrStep1ContinueBtn'
            }, 'Save & continue to Reflect');
            primaryBtn.addEventListener('click', function () {
                state.activeStep = 2;
                renderApp();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });

            var secondaryBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-secondary cnm-wr-footer-secondary-btn',
                id: 'cnmWrStep1SkipToAdjustBtn'
            }, 'Skip to Adjust next week');
            secondaryBtn.addEventListener('click', function () {
                state.activeStep = 3;
                renderApp();
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });

            footer.appendChild(primaryBtn);
            footer.appendChild(secondaryBtn);
            wrap.appendChild(footer);
        }

        return wrap;
    }

    /**
     * STEP 2 — REFLECT
     * Optional prompts, optional blockers, and authorised student-owned evidence attachments.
     */
    function renderStep2Reflect(ws) {
        var wrap = el('div', { className: 'cnm-wr-app-root', id: 'cnmWrStep2Container' });
        var refl = ws.reflections || {
            what_worked: '',
            what_got_in_way: '',
            what_will_change: '',
            selected_blockers: [],
            other_blocker_note: '',
            evidence_attachments: []
        };
        ws.reflections = refl;

        var card = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrReflectCard' });
        card.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'STEP 2 \u00b7 REFLECT (OPTIONAL & PRIVATE BY DEFAULT)'),
                el('h2', { className: 'cnm-wr-section-title' }, 'Reflect on your week')
            ]),
            el('span', { className: 'cnm-wr-badge' }, 'Student report \u2014 not an automatic diagnosis')
        ]));
        card.appendChild(el('p', { className: 'cnm-wr-secondary-copy' },
            'All reflection fields and blockers are optional and may be left blank. Your reflections remain private unless you explicitly opt in when sharing with a mentor.'));

        var promptsGrid = el('div', { className: 'cnm-wr-prompts-grid' });

        var promptDefs = [
            { key: 'what_worked', id: 'cnmWrWhatWorked', label: 'What worked?', placeholder: 'Optional: Which study blocks, problem sets, or routines worked well this week?' },
            { key: 'what_got_in_way', id: 'cnmWrWhatGotInWay', label: 'What got in the way?', placeholder: 'Optional: Where did tasks get blocked, rushed, or interrupted?' },
            { key: 'what_will_change', id: 'cnmWrWhatWillChange', label: 'What will you change?', placeholder: 'Optional: What concrete adjustment will make next week more realistic?' }
        ];

        promptDefs.forEach(function (pd) {
            var fg = el('div', { className: 'cnm-wr-field-group' });
            fg.appendChild(el('label', { className: 'cnm-wr-field-label', 'for': pd.id }, pd.label));
            var ta = el('textarea', {
                className: 'cnm-wr-textarea',
                id: pd.id,
                rows: '3',
                placeholder: pd.placeholder
            });
            ta.value = refl[pd.key] || '';
            ta.addEventListener('input', function (e) {
                refl[pd.key] = e.target.value;
                saveLocalRecoveryDraft();
            });
            fg.appendChild(ta);
            promptsGrid.appendChild(fg);
        });
        card.appendChild(promptsGrid);

        // Optional Blockers
        var blockerGroup = el('div', { className: 'cnm-wr-field-group' });
        blockerGroup.appendChild(el('div', { className: 'cnm-wr-field-label' }, 'Optional blockers (Student report)'));
        blockerGroup.appendChild(el('div', { className: 'cnm-wr-field-hint' }, 'Select any factors that affected your week. These are recorded as your self-report, never as an automated diagnosis.'));

        var bGrid = el('div', { className: 'cnm-wr-blocker-grid', id: 'cnmWrBlockersGrid' });
        var catalog = ws.blocker_catalog || {
            workload: 'Workload',
            concept_difficulty: 'Concept difficulty',
            practice_gap: 'Practice gap',
            distractions_interruptions: 'Distractions/interruptions',
            tiredness: 'Tiredness',
            schedule_changes: 'Schedule changes',
            other: 'Other'
        };
        var selBlockers = Array.isArray(refl.selected_blockers) ? refl.selected_blockers : [];

        Object.keys(catalog).forEach(function (bKey) {
            var isSel = selBlockers.indexOf(bKey) !== -1;
            var chip = el('label', {
                className: 'cnm-wr-blocker-chip' + (isSel ? ' is-selected' : ''),
                'data-blocker-key': bKey
            });
            var cb = el('input', {
                type: 'checkbox',
                className: 'cnm-wr-checkbox-input',
                checked: isSel
            });
            cb.addEventListener('change', function (e) {
                var idx = selBlockers.indexOf(bKey);
                if (e.target.checked && idx === -1) selBlockers.push(bKey);
                else if (!e.target.checked && idx !== -1) selBlockers.splice(idx, 1);
                refl.selected_blockers = selBlockers;
                saveLocalRecoveryDraft();
                renderApp();
            });
            chip.appendChild(cb);
            chip.appendChild(el('span', null, catalog[bKey]));
            bGrid.appendChild(chip);
        });
        blockerGroup.appendChild(bGrid);

        if (selBlockers.indexOf('other') !== -1) {
            var otherInput = el('input', {
                type: 'text',
                className: 'cnm-wr-input',
                id: 'cnmWrOtherBlockerNote',
                placeholder: 'Optional: Describe other blocker...',
                value: refl.other_blocker_note || ''
            });
            otherInput.addEventListener('input', function (e) {
                refl.other_blocker_note = e.target.value;
                saveLocalRecoveryDraft();
            });
            blockerGroup.appendChild(otherInput);
        }
        card.appendChild(blockerGroup);

        // Authorised Evidence Attachments
        var availAtt = Array.isArray(ws.available_attachments) ? ws.available_attachments : [];
        var attGroup = el('div', { className: 'cnm-wr-field-group' });
        attGroup.appendChild(el('div', { className: 'cnm-wr-field-label' }, 'Attach authorised evidence from this week (Optional)'));
        attGroup.appendChild(el('div', { className: 'cnm-wr-field-hint' }, 'Link specific tasks, Focus Blocks, Mock Autopsies, topic ratings, or wins to your reflection report.'));

        if (availAtt.length > 0) {
            var attList = el('div', { className: 'cnm-wr-attachments-list', id: 'cnmWrAttachmentsList' });
            var currAtts = Array.isArray(refl.evidence_attachments) ? refl.evidence_attachments : [];
            availAtt.forEach(function (att) {
                var isAttached = currAtts.some(function (a) {
                    return a.type === att.type && String(a.id) === String(att.id);
                });
                var item = el('label', {
                    className: 'cnm-wr-attachment-item' + (isAttached ? ' is-selected' : ''),
                    'data-attachment-id': att.type + ':' + att.id
                });
                var cb = el('input', {
                    type: 'checkbox',
                    className: 'cnm-wr-checkbox-input',
                    checked: isAttached
                });
                cb.addEventListener('change', function (e) {
                    if (e.target.checked) {
                        currAtts.push({
                            type: att.type,
                            id: String(att.id),
                            label: att.label,
                            reported_as: 'student_report'
                        });
                    } else {
                        currAtts = currAtts.filter(function (a) {
                            return !(a.type === att.type && String(a.id) === String(att.id));
                        });
                    }
                    refl.evidence_attachments = currAtts;
                    saveLocalRecoveryDraft();
                    renderApp();
                });
                item.appendChild(cb);
                item.appendChild(el('div', null, [
                    el('div', { style: 'font-weight:600;' }, att.label),
                    el('div', { className: 'cnm-wr-secondary-copy' }, 'Student report attachment (' + att.type.replace('_', ' ') + ')')
                ]));
                attList.appendChild(item);
            });
            attGroup.appendChild(attList);
        } else {
            attGroup.appendChild(el('p', { className: 'cnm-wr-secondary-copy' }, 'No attachable items recorded for this week yet.'));
        }
        card.appendChild(attGroup);
        wrap.appendChild(card);

        // Step 2 Action Footer (Equivalent treatment to mobile Save & continue)
        var footer = el('footer', { className: 'cnm-wr-action-footer', id: 'cnmWrStep2Footer' });
        var saveBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary cnm-wr-footer-primary-btn',
            id: 'cnmWrSaveReflectBtn'
        }, 'Save & continue');
        saveBtn.addEventListener('click', function () {
            saveReflectionAndContinue(ws, saveBtn);
        });

        var skipBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary cnm-wr-footer-secondary-btn',
            id: 'cnmWrSkipReflectBtn'
        }, 'Continue without saving');
        skipBtn.addEventListener('click', function () {
            state.activeStep = 3;
            renderApp();
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });

        footer.appendChild(saveBtn);
        footer.appendChild(skipBtn);
        wrap.appendChild(footer);

        return wrap;
    }

    function saveReflectionAndContinue(ws, btnNode) {
        if (btnNode) btnNode.disabled = true;
        var refl = ws.reflections || {};
        var actId = state.pendingActionId || generateActionId('wr_refl');
        state.pendingActionId = actId;

        apiRequest('reflect', 'POST', {
            week_key: ws.week_key,
            expected_version: (ws.review && ws.review.version) || 0,
            action_id: actId,
            what_worked: refl.what_worked || '',
            what_got_in_way: refl.what_got_in_way || '',
            what_will_change: refl.what_will_change || '',
            selected_blockers: refl.selected_blockers || [],
            other_blocker_note: refl.other_blocker_note || '',
            evidence_attachments: refl.evidence_attachments || []
        }).then(function (r) {
            if (btnNode) btnNode.disabled = false;
            if (r.status === 401) {
                saveLocalRecoveryDraft();
                state.banner = {
                    type: 'error',
                    text: 'Your session has expired. Your reflection draft is preserved — please sign in again.',
                    loginLink: true
                };
                renderApp();
                return;
            }
            if (r.ok && r.data && r.data.workspace) {
                state.pendingActionId = null;
                clearLocalRecoveryDraft(ws.week_key);
                state.workspace = r.data.workspace;
                state.activeStep = 3;
                state.banner = { type: 'success', text: 'Reflection saved.' };
                renderApp();
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            if (r.status === 409 && r.data && r.data.workspace) {
                state.pendingActionId = null;
                state.workspace = r.data.workspace;
                state.banner = {
                    type: 'warning',
                    text: r.data.error || 'This Weekly Review was updated in another tab. Please review the refreshed workspace and save again.'
                };
                renderApp();
                return;
            }
            saveLocalRecoveryDraft();
            state.banner = {
                type: 'error',
                text: (r.data && r.data.error) || 'Could not save your reflection right now. Your inputs are preserved.'
            };
            renderApp();
        }).catch(function () {
            if (btnNode) btnNode.disabled = false;
            saveLocalRecoveryDraft();
            state.banner = {
                type: 'error',
                text: 'Network interruption while saving reflection. Your inputs are preserved — please retry.'
            };
            renderApp();
        });
    }

    /**
     * STEP 3 — ADJUST NEXT WEEK
     * Stacked adjustment cards, expandable supporting evidence, single checkbox + plain "Selected",
     * skipped unchecked, applied linked to task, actual count buttons, and mobile footer corrections.
     */
    function renderStep3AdjustNextWeek(ws) {
        var wrap = el('div', { className: 'cnm-wr-app-root', id: 'cnmWrStep3Container' });
        var proposals = Array.isArray(ws.proposals) ? ws.proposals : [];
        var liveComp = computeLiveComparison();
        var selectedCount = liveComp.selected_changes_count;

        var headCard = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrAdjustHeaderCard' });
        headCard.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'STEP 3 \u00b7 ADJUST NEXT WEEK (' + (ws.next_week_key || '') + ')'),
                el('h2', { className: 'cnm-wr-section-title' }, 'Evidence-supported adjustments for ' + (ws.next_week_label || ws.next_week_key))
            ]),
            el('span', { className: 'cnm-wr-badge cnm-wr-badge-gold', id: 'cnmWrAvailabilityBadge' },
                liveComp.availability_label || 'Availability not set')
        ]));
        headCard.appendChild(el('p', { className: 'cnm-wr-secondary-copy' },
            'Select only the adjustments you want to apply to next week\u2019s canonical plan. Unrelated commitments are preserved. You may also complete your review without applying any proposal.'));

        // Live Summary Bar
        var sumBar = el('div', { className: 'cnm-wr-comparison-grid', id: 'cnmWrLiveSummaryBar' });
        sumBar.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Time allocated (Before \u2192 After)'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrLiveAllocatedSummary' },
                formatMinutes(liveComp.allocated_minutes_before) + ' \u2192 ' + formatMinutes(liveComp.allocated_minutes_after))
        ]));
        sumBar.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Unscheduled work (Before \u2192 After)'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrLiveUnscheduledSummary' },
                liveComp.unscheduled_tasks_before + ' (' + formatMinutes(liveComp.unscheduled_minutes_before) + ') \u2192 ' +
                liveComp.unscheduled_tasks_after + ' (' + formatMinutes(liveComp.unscheduled_minutes_after) + ')')
        ]));
        sumBar.appendChild(el('div', { className: 'cnm-wr-metric-box' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Selected changes'),
            el('span', { className: 'cnm-wr-metric-value', id: 'cnmWrLiveSelectedCount' }, String(selectedCount))
        ]));
        headCard.appendChild(sumBar);
        wrap.appendChild(headCard);

        // Proposals List
        var propList = el('div', { className: 'cnm-wr-proposals-list', id: 'cnmWrProposalsList' });
        proposals.forEach(function (prop, idx) {
            propList.appendChild(renderProposalCard(ws, prop, idx));
        });
        wrap.appendChild(propList);

        // Student-defined custom action builder
        var customCard = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrCustomProposalSection' });
        var toggleCustomBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary',
            id: 'cnmWrToggleCustomProposalBtn',
            style: 'align-self:flex-start;'
        }, state.showCustomForm ? 'Cancel custom adjustment' : '+ Add student-defined adjustment');
        toggleCustomBtn.addEventListener('click', function () {
            state.showCustomForm = !state.showCustomForm;
            renderApp();
        });
        customCard.appendChild(toggleCustomBtn);

        if (state.showCustomForm) {
            customCard.appendChild(renderCustomProposalForm(ws));
        }
        wrap.appendChild(customCard);

        // IMPORTANT FINAL FOOTER CORRECTION:
        // Primary "Review N changes" button: minimum 48px height.
        // Secondary "Complete without changes": separate row with minimum 44px touch target.
        // At least 8px between actions.
        var footer = el('footer', { className: 'cnm-wr-action-footer', id: 'cnmWrStep3Footer' });
        var reviewBtnText = pluralChanges(selectedCount, 'Review');
        var reviewBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary cnm-wr-footer-primary-btn',
            id: 'cnmWrReviewChangesBtn'
        }, reviewBtnText);
        reviewBtn.addEventListener('click', function () {
            state.confirmModalOpen = true;
            renderApp();
        });

        var completeNoChangesBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary cnm-wr-footer-secondary-btn',
            id: 'cnmWrCompleteWithoutChangesBtn'
        }, 'Complete without changes');
        completeNoChangesBtn.addEventListener('click', function () {
            executeApplyAdjustments(ws, true, completeNoChangesBtn);
        });

        footer.appendChild(reviewBtn);
        footer.appendChild(completeNoChangesBtn);
        wrap.appendChild(footer);

        return wrap;
    }

    /**
     * Renders an individual adjustment card following the exact stacking order:
     * 1. Selection (one checkbox + plain "Selected" text; no duplicate tick; skipped unchecked; applied links to task)
     * 2. Subject
     * 3. Title
     * 4. Description (what_changes)
     * 5. Reason (why)
     * 6. Supporting evidence behind an accessible expandable control
     */
    function renderProposalCard(ws, prop, idx) {
        var isApplied = prop.status === 'applied';
        // Skipped proposals are unchecked
        var isSelected = !isApplied && !!prop.selected && prop.status !== 'skipped';
        prop.selected = isSelected;

        var cardClass = 'cnm-wr-proposal-card' +
            (isSelected ? ' is-selected' : '') +
            (isApplied ? ' is-applied' : '');
        var card = el('article', {
            className: cardClass,
            'data-proposal-id': prop.proposal_id,
            'data-proposal-type': prop.proposal_type || 'custom',
            'data-proposal-status': prop.status || (isSelected ? 'selected' : 'skipped')
        });

        // 1. Selection row (One checkbox plus plain "Selected" text; NO duplicate tick)
        var selRow = el('div', { className: 'cnm-wr-proposal-select-row' });
        if (isApplied) {
            var appLeft = el('div', { style: 'display:flex; align-items:center; gap:10px; flex-wrap:wrap;' });
            appLeft.appendChild(el('span', { className: 'cnm-wr-badge cnm-wr-badge-green' }, 'Already applied'));
            if (prop.applied_task_link) {
                var taskHref = prop.applied_task_link.daily_missions_url || prop.applied_task_link.weekly_planner_url || '#';
                appLeft.appendChild(el('a', {
                    className: 'cnm-wr-btn cnm-wr-btn-secondary cnm-wr-applied-task-link',
                    href: taskHref,
                    style: 'min-height:38px; padding:6px 12px;'
                }, 'View existing task in Planner \u2192'));
            }
            selRow.appendChild(appLeft);
        } else {
            var cbLabel = el('label', { className: 'cnm-wr-checkbox-label' });
            var cbInput = el('input', {
                type: 'checkbox',
                className: 'cnm-wr-checkbox-input',
                checked: isSelected,
                'data-proposal-checkbox': prop.proposal_id
            });
            cbInput.addEventListener('change', function (e) {
                prop.selected = !!e.target.checked;
                prop.status = prop.selected ? 'selected' : 'skipped';
                if (prop.selected && (!prop.schedule_choice || prop.schedule_choice === 'skip')) {
                    prop.schedule_choice = 'date';
                }
                saveLocalRecoveryDraft();
                renderApp();
            });
            cbLabel.appendChild(cbInput);
            // Plain "Selected" text when checked, "Select" when unchecked — no duplicate tick character!
            cbLabel.appendChild(el('span', { className: 'cnm-wr-select-status-text' }, isSelected ? 'Selected' : 'Skipped'));
            selRow.appendChild(cbLabel);
        }

        var effortBadgeText = prop.is_untimed
            ? 'Untimed'
            : ((parseInt(prop.duration_minutes, 10) || 0) + ' min');
        var effortQualifier = prop.is_student_defined
            ? ' (Student estimate)'
            : (prop.effort_is_editable_estimate ? (' (' + (prop.effort_estimate_label || 'Editable estimate') + ')') : '');
        selRow.appendChild(el('span', { className: 'cnm-wr-badge', 'data-effort-estimate-badge': prop.proposal_id },
            effortBadgeText + effortQualifier));
        card.appendChild(selRow);

        // 2. Subject row
        var subjRow = el('div', { className: 'cnm-wr-proposal-subject-row' });
        subjRow.appendChild(el('span', { className: 'cnm-wr-subject-pill' }, prop.subject || 'General'));
        subjRow.appendChild(el('span', { className: 'cnm-wr-badge' }, formatProposalTypeLabel(prop.proposal_type)));
        if (prop.is_student_defined) {
            subjRow.appendChild(el('span', { className: 'cnm-wr-badge cnm-wr-badge-gold' }, 'Student-defined action'));
        }
        card.appendChild(subjRow);

        // 3. Title
        card.appendChild(el('h3', { className: 'cnm-wr-proposal-title' }, prop.title || 'Adjustment proposal'));

        // 4. Description (what_changes)
        card.appendChild(el('p', { className: 'cnm-wr-proposal-desc' }, prop.what_changes || ''));

        // 5. Reason (why)
        card.appendChild(el('div', { className: 'cnm-wr-proposal-reason' }, 'Why: ' + (prop.why || '')));

        // 6. Supporting evidence behind an accessible expandable control
        var evPanelId = 'cnmWrEvidencePanel_' + idx;
        var isEvOpen = !!state.expandedEvidence[prop.proposal_id];
        var evToggle = el('button', {
            type: 'button',
            className: 'cnm-wr-evidence-toggle',
            'aria-expanded': isEvOpen ? 'true' : 'false',
            'aria-controls': evPanelId,
            'data-evidence-toggle': prop.proposal_id
        }, [
            el('span', null, 'Supporting evidence & impact on existing work'),
            el('span', { 'aria-hidden': 'true' }, isEvOpen ? 'Hide \u25b2' : 'Show \u25bc')
        ]);
        evToggle.addEventListener('click', function () {
            state.expandedEvidence[prop.proposal_id] = !state.expandedEvidence[prop.proposal_id];
            renderApp();
        });
        card.appendChild(evToggle);

        var evPanel = el('div', {
            className: 'cnm-wr-evidence-panel',
            id: evPanelId,
            hidden: !isEvOpen
        });
        var supEv = prop.supporting_evidence || {};
        evPanel.appendChild(el('div', null, 'Evidence: ' + (supEv.summary || 'Derived from this week\u2019s recorded activity.')));
        evPanel.appendChild(el('div', null, 'Impact on existing work: ' + (prop.impact_on_existing_work || 'Preserves unrelated scheduled commitments.')));
        card.appendChild(evPanel);

        // Editable controls when not applied (or while review is still in draft / partial-application recovery)
        var isReviewCompleted = ws.review && ws.review.review_status === 'completed';
        var hasPendingRecoveryOp = !!(ws.review && ws.review.pending_operation);
        if ((!isApplied || !isReviewCompleted) && canEdit) {
            var ctrls = el('div', { className: 'cnm-wr-proposal-controls' });

            if (isApplied || hasPendingRecoveryOp) {
                var titleGroup = el('div', { className: 'cnm-wr-field-group' });
                titleGroup.appendChild(el('label', { className: 'cnm-wr-field-hint' }, 'Proposed task title'));
                var titleInput = el('input', {
                    type: 'text',
                    className: 'cnm-wr-input',
                    value: prop.title || '',
                    'data-proposal-title': prop.proposal_id
                });
                titleInput.addEventListener('change', function (e) {
                    var nt = e.target.value.trim();
                    if (nt) {
                        prop.title = nt;
                    }
                    saveLocalRecoveryDraft();
                    renderApp();
                });
                titleGroup.appendChild(titleInput);
                ctrls.appendChild(titleGroup);
            }

            // Scheduling choice (Scheduled date vs Unscheduled)
            var schGroup = el('div', { className: 'cnm-wr-field-group' });
            schGroup.appendChild(el('label', { className: 'cnm-wr-field-hint' }, 'Scheduling choice'));
            var schSel = el('select', {
                className: 'cnm-wr-select',
                'data-proposal-schedule-choice': prop.proposal_id
            });
            schSel.appendChild(el('option', { value: 'date', selected: prop.schedule_choice !== 'unscheduled' }, 'Schedule on specific date'));
            schSel.appendChild(el('option', { value: 'unscheduled', selected: prop.schedule_choice === 'unscheduled' }, 'Add to unscheduled work'));
            schSel.value = prop.schedule_choice === 'unscheduled' ? 'unscheduled' : 'date';
            schSel.addEventListener('change', function (e) {
                prop.schedule_choice = e.target.value;
                saveLocalRecoveryDraft();
                renderApp();
            });
            schGroup.appendChild(schSel);
            ctrls.appendChild(schGroup);

            // Target date picker (when schedule_choice === 'date')
            var dtGroup = el('div', { className: 'cnm-wr-field-group' });
            dtGroup.appendChild(el('label', { className: 'cnm-wr-field-hint' }, 'Target date (' + (ws.next_week_key || '') + ')'));
            var dtInput = el('input', {
                type: 'date',
                className: 'cnm-wr-input',
                value: prop.target_date || prop.scheduled_date || ws.next_week_start || '',
                min: ws.next_week_start || '',
                max: ws.next_week_end || '',
                disabled: prop.schedule_choice === 'unscheduled',
                'data-proposal-target-date': prop.proposal_id
            });
            dtInput.addEventListener('change', function (e) {
                prop.target_date = e.target.value;
                prop.scheduled_date = e.target.value;
                saveLocalRecoveryDraft();
                renderApp();
            });
            dtGroup.appendChild(dtInput);
            ctrls.appendChild(dtGroup);

            // Effort estimate (minutes)
            var durGroup = el('div', { className: 'cnm-wr-field-group' });
            durGroup.appendChild(el('label', { className: 'cnm-wr-field-hint' },
                'Effort estimate (minutes)' + (prop.effort_is_editable_estimate ? ' \u00b7 Editable estimate' : '')));
            var durInput = el('input', {
                type: 'number',
                className: 'cnm-wr-input',
                min: '5',
                max: '240',
                step: '5',
                value: String(parseInt(prop.duration_minutes, 10) || 30),
                disabled: !!prop.is_untimed,
                'data-proposal-duration': prop.proposal_id
            });
            durInput.addEventListener('change', function (e) {
                var v = Math.max(5, Math.min(240, parseInt(e.target.value, 10) || 30));
                prop.duration_minutes = v;
                prop.estimated_minutes = v;
                saveLocalRecoveryDraft();
                renderApp();
            });
            durGroup.appendChild(durInput);
            ctrls.appendChild(durGroup);

            card.appendChild(ctrls);
        }

        return card;
    }

    function formatProposalTypeLabel(pType) {
        switch (pType) {
            case 'move_task': return 'Move existing work';
            case 'reduce_scope': return 'Reduce scope';
            case 'add_concept': return 'Add concept work';
            case 'add_practice': return 'Add independent practice';
            case 'schedule_correction': return 'Schedule correction / reassessment';
            case 'rebalance_availability': return 'Rebalance around availability';
            default: return 'Student-defined adjustment';
        }
    }

    function renderCustomProposalForm(ws) {
        var box = el('div', { className: 'cnm-wr-context-box', id: 'cnmWrAddCustomProposalForm' });
        box.appendChild(el('strong', null, 'Add student-defined action (Clearly labelled as student estimate)'));

        var titleIn = el('input', {
            type: 'text',
            className: 'cnm-wr-input',
            id: 'cnmWrCustomTitleInput',
            placeholder: 'Task title (e.g., Revise Rotational Dynamics summary notes)'
        });
        var subjSel = el('select', { className: 'cnm-wr-select', id: 'cnmWrCustomSubjectSelect' }, [
            el('option', { value: 'Physics' }, 'Physics'),
            el('option', { value: 'Chemistry' }, 'Chemistry'),
            el('option', { value: 'Mathematics' }, 'Mathematics'),
            el('option', { value: 'Biology' }, 'Biology'),
            el('option', { value: 'General' }, 'General')
        ]);
        var choiceSel = el('select', { className: 'cnm-wr-select', id: 'cnmWrCustomScheduleChoice' }, [
            el('option', { value: 'date' }, 'Schedule on date (' + (ws.next_week_start || '') + ')'),
            el('option', { value: 'unscheduled' }, 'Add to unscheduled work')
        ]);
        var durIn = el('input', {
            type: 'number',
            className: 'cnm-wr-input',
            id: 'cnmWrCustomDurationInput',
            value: '20',
            min: '5',
            max: '240',
            step: '5'
        });

        box.appendChild(titleIn);
        var row = el('div', { className: 'cnm-wr-proposal-controls' }, [subjSel, choiceSel, durIn]);
        box.appendChild(row);

        var addBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary',
            id: 'cnmWrAddCustomSubmitBtn',
            style: 'align-self:flex-start;'
        }, 'Add proposal to list');
        addBtn.addEventListener('click', function () {
            var t = titleIn.value.trim();
            if (!t) return;
            var dur = Math.max(5, Math.min(240, parseInt(durIn.value, 10) || 20));
            var sc = choiceSel.value;
            var newProp = {
                proposal_id: 'prop_custom_' + Date.now(),
                proposal_type: 'custom',
                status: 'selected',
                selected: true,
                subject: subjSel.value,
                title: t,
                what_changes: sc === 'unscheduled'
                    ? ('Add a ' + dur + '-minute unscheduled student-defined task for ' + ws.next_week_key + '.')
                    : ('Schedule a ' + dur + '-minute student-defined task on ' + ws.next_week_start + '.'),
                why: 'Student-defined action added during Weekly Review.',
                supporting_evidence: {
                    source: 'student_defined',
                    summary: 'Student-defined action and effort estimate (' + dur + 'm).'
                },
                duration_minutes: dur,
                original_duration_minutes: dur,
                is_untimed: false,
                is_student_defined: true,
                is_student_defined_estimate: true,
                schedule_choice: sc,
                target_date: sc === 'date' ? ws.next_week_start : null,
                task_type: 'Practice',
                completion_criterion: 'Complete student-defined study block and record outcome.',
                impact_on_existing_work: sc === 'unscheduled'
                    ? ('Adds 1 unscheduled task (' + dur + 'm); adds 0 minutes to scheduled time.')
                    : ('Adds +' + dur + ' minutes to ' + ws.next_week_key + ' scheduled time.')
            };
            ws.proposals = ws.proposals || [];
            ws.proposals.push(newProp);
            state.showCustomForm = false;
            saveLocalRecoveryDraft();
            renderApp();
        });
        box.appendChild(addBtn);
        return box;
    }

    /**
     * Pre-application confirmation modal showing exact before/after task details,
     * new tasks separately, time allocated before/after, unscheduled work before/after,
     * and known availability or "Availability not set".
     */
    function renderConfirmApplyModal(ws) {
        var comp = computeLiveComparison();
        var count = comp.selected_changes_count;

        var backdrop = el('div', {
            className: 'cnm-wr-modal-backdrop',
            id: 'cnmWrConfirmModal',
            role: 'dialog',
            'aria-modal': 'true',
            'aria-labelledby': 'cnmWrConfirmModalTitle'
        });
        var dialog = el('div', { className: 'cnm-wr-modal-dialog' });

        dialog.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'CONFIRM PLAN ADJUSTMENTS \u00b7 ' + (comp.target_week_key || '')),
                el('h2', { className: 'cnm-wr-section-title', id: 'cnmWrConfirmModalTitle' },
                    pluralChanges(count, 'Review') + ' before applying')
            ]),
            el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-ghost',
                id: 'cnmWrCloseConfirmModalBtn'
            }, '\u2715 Close')
        ]));

        if (state.stalePlanConflict) {
            dialog.appendChild(el('div', { className: 'cnm-wr-banner cnm-wr-banner-warning', id: 'cnmWrStalePlanConflictNotice' },
                'Your Weekly Planner was updated since this review opened. The before/after comparison below has been refreshed against the latest plan revision — please review and confirm to apply.'));
        }

        // Summary metrics (Time allocated before/after, Unscheduled work before/after, Availability)
        var grid = el('div', { className: 'cnm-wr-comparison-grid' });
        grid.appendChild(el('div', { className: 'cnm-wr-comparison-row', id: 'cnmWrModalAllocatedBox' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Time allocated (Before \u2192 After)'),
            el('strong', { style: 'font-size:18px;' },
                formatMinutes(comp.allocated_minutes_before) + ' \u2192 ' + formatMinutes(comp.allocated_minutes_after) +
                ' (' + (comp.allocated_minutes_delta >= 0 ? '+' : '') + comp.allocated_minutes_delta + 'm)')
        ]));
        grid.appendChild(el('div', { className: 'cnm-wr-comparison-row', id: 'cnmWrModalUnscheduledBox' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Unscheduled work (Before \u2192 After)'),
            el('strong', { style: 'font-size:18px;' },
                comp.unscheduled_tasks_before + ' (' + formatMinutes(comp.unscheduled_minutes_before) + ') \u2192 ' +
                comp.unscheduled_tasks_after + ' (' + formatMinutes(comp.unscheduled_minutes_after) + ')')
        ]));
        grid.appendChild(el('div', { className: 'cnm-wr-comparison-row', id: 'cnmWrModalAvailabilityBox' }, [
            el('span', { className: 'cnm-wr-metric-label' }, 'Weekly availability'),
            el('strong', { style: 'font-size:16px; color:#dfc182;' }, comp.availability_label || 'Availability not set')
        ]));
        dialog.appendChild(grid);

        // 1. Exact before/after changes to existing tasks
        var baBlock = el('div', { className: 'cnm-wr-field-group', id: 'cnmWrModalBeforeAfterList' });
        baBlock.appendChild(el('strong', null, 'Existing task modifications (' + comp.before_after_changes.length + ')'));
        if (comp.before_after_changes.length > 0) {
            comp.before_after_changes.forEach(function (ch) {
                baBlock.appendChild(el('div', { className: 'cnm-wr-comparison-row' }, [
                    el('strong', null, (ch.title || 'Task') + ' (' + (ch.subject || 'General') + ')'),
                    el('div', { className: 'cnm-wr-secondary-copy' }, 'Before: ' + ch.before_summary),
                    el('div', { style: 'color:#86efac;' }, 'After: ' + ch.after_summary)
                ]));
            });
        } else {
            baBlock.appendChild(el('div', { className: 'cnm-wr-secondary-copy' }, 'No existing tasks are modified or moved.'));
        }
        dialog.appendChild(baBlock);

        // 2. New tasks separately
        var ntBlock = el('div', { className: 'cnm-wr-field-group', id: 'cnmWrModalNewTasksList' });
        ntBlock.appendChild(el('strong', null, 'New tasks to add (' + comp.new_tasks.length + ')'));
        if (comp.new_tasks.length > 0) {
            comp.new_tasks.forEach(function (nt) {
                ntBlock.appendChild(el('div', { className: 'cnm-wr-comparison-row' }, [
                    el('strong', null, (nt.title || 'New task') + ' (' + (nt.subject || 'General') + ')'),
                    el('div', { style: 'color:#f3dc99;' }, nt.schedule_summary || '')
                ]));
            });
        } else {
            ntBlock.appendChild(el('div', { className: 'cnm-wr-secondary-copy' }, 'No new tasks will be created.'));
        }
        dialog.appendChild(ntBlock);

        var actions = el('div', { style: 'display:flex; justify-content:flex-end; gap:12px; flex-wrap:wrap;' });
        var cancelBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary',
            id: 'cnmWrCancelConfirmModalBtn'
        }, 'Back to proposals');
        cancelBtn.addEventListener('click', function () {
            state.confirmModalOpen = false;
            renderApp();
        });

        var hasPendingOrApplied = !!(ws.review && ws.review.pending_operation) ||
            (Array.isArray(ws.proposals) && ws.proposals.some(function (p) { return p && p.status === 'applied'; }));
        var applyBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary',
            id: 'cnmWrApplyConfirmBtn'
        }, count > 0 ? pluralChanges(count, 'Apply') : (hasPendingOrApplied ? 'Finalize applied changes' : 'Complete without changes'));
        applyBtn.addEventListener('click', function () {
            executeApplyAdjustments(ws, count === 0 && !hasPendingOrApplied, applyBtn);
        });

        actions.appendChild(cancelBtn);
        actions.appendChild(applyBtn);
        dialog.appendChild(actions);
        backdrop.appendChild(dialog);

        setTimeout(function () {
            var closeBtn = document.getElementById('cnmWrCloseConfirmModalBtn');
            if (closeBtn) {
                closeBtn.addEventListener('click', function () {
                    state.confirmModalOpen = false;
                    renderApp();
                });
            }
        }, 0);

        return backdrop;
    }

    function executeApplyAdjustments(ws, completeWithoutChanges, btnNode) {
        if (btnNode) btnNode.disabled = true;
        var actId = state.pendingActionId ||
            (ws.review && ws.review.pending_operation && ws.review.pending_operation.action_id) ||
            generateActionId('wr_apply');
        state.pendingActionId = actId;
        saveLocalRecoveryDraft();

        apiRequest('apply', 'POST', {
            week_key: ws.week_key,
            expected_version: (ws.review && ws.review.version) || 0,
            expected_planner_revision: ws.planner_revision || 0,
            action_id: actId,
            complete_without_changes: !!completeWithoutChanges,
            proposals: ws.proposals || []
        }).then(function (r) {
            if (btnNode) btnNode.disabled = false;
            if (r.status === 401) {
                saveLocalRecoveryDraft();
                state.confirmModalOpen = false;
                state.banner = {
                    type: 'error',
                    text: 'Your session has expired. Your selected adjustments are preserved — please sign in again.',
                    loginLink: true
                };
                renderApp();
                return;
            }
            if (r.ok && r.data && r.data.workspace) {
                state.pendingActionId = null;
                state.confirmModalOpen = false;
                state.stalePlanConflict = false;
                state.reconcileConflict = null;
                clearLocalRecoveryDraft(ws.week_key);
                state.workspace = r.data.workspace;
                var summaryObj = r.data.apply_summary || r.data.summary || {};
                var appliedCount = summaryObj.applied_count || 0;
                state.banner = {
                    type: 'success',
                    text: completeWithoutChanges || appliedCount === 0
                        ? 'Weekly Review completed without modifying next week\u2019s plan.'
                        : ('Weekly Review completed and ' + appliedCount + ' adjustment(s) applied to ' + ws.next_week_key + '.')
                };
                renderApp();
                window.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }

            if (r.status === 409 && r.data) {
                var errCode = r.data.error_code || '';
                if (r.data.workspace) {
                    // Preserve user's current proposal edits in memory while updating planner_revision & review version
                    var latestWs = r.data.workspace;
                    latestWs.proposals = ws.proposals;
                    if (r.data.refreshed_comparison || r.data.plan_comparison) {
                        latestWs.plan_comparison = r.data.refreshed_comparison || r.data.plan_comparison;
                    }
                    state.workspace = latestWs;
                }
                if (errCode === 'planner_revision_conflict') {
                    if (!(state.workspace && state.workspace.review && state.workspace.review.pending_operation)) {
                        state.pendingActionId = null;
                    }
                    state.stalePlanConflict = true;
                    state.confirmModalOpen = true;
                    renderApp();
                    return;
                }
                if (errCode === 'partial_commit_reconciliation_required' || errCode === 'action_already_committed_modified_draft') {
                    state.confirmModalOpen = false;
                    var inProgId = r.data.in_progress_action_id || actId;
                    state.pendingActionId = inProgId;
                    state.reconcileConflict = {
                        errorCode: errCode,
                        message: r.data.error || 'Part of your previous Weekly Review plan application already committed before the connection was interrupted, and your draft has since been edited. Choose how to reconcile:',
                        actionId: inProgId,
                        remainingOriginalCount: r.data.remaining_original_count !== undefined ? r.data.remaining_original_count : 0,
                        options: r.data.reconciliation_options || [],
                        completeWithoutChanges: !!completeWithoutChanges
                    };
                    renderApp();
                    return;
                }
                state.pendingActionId = null;
                state.confirmModalOpen = false;
                state.banner = {
                    type: 'warning',
                    text: r.data.error || 'Review version conflict detected. Workspace refreshed.'
                };
                renderApp();
                return;
            }

            saveLocalRecoveryDraft();
            state.banner = {
                type: 'error',
                text: (r.data && r.data.error) || 'Could not apply adjustments right now. Your selections are preserved — please retry.'
            };
            renderApp();
        }).catch(function () {
            if (btnNode) btnNode.disabled = false;
            saveLocalRecoveryDraft();
            state.banner = {
                type: 'error',
                text: 'Network interruption before confirmation was received. Click Apply again to safely retry without duplicating tasks.'
            };
            renderApp();
        });
    }

    function renderReconcileBanner(conflict) {
        var box = el('div', {
            className: 'cnm-wr-banner cnm-wr-banner-warning',
            id: 'cnmWrReconcileBanner',
            role: 'alert'
        });
        var remCount = conflict.remainingOriginalCount || 0;
        box.appendChild(el('div', null, [
            el('strong', { style: 'display:block; margin-bottom:4px;' }, 'Explicit Partial-Application Reconciliation Required'),
            el('div', null, conflict.message),
            el('div', { className: 'cnm-wr-secondary-copy', style: 'margin-top:6px;' },
                'Choose "Apply edited details" to update already-applied tasks in place (preserving task IDs) and finish remaining selected work, or choose "Keep committed details" and specify whether the ' +
                remCount + ' remaining original operation(s) should finish or be cancelled.')
        ]));

        var acts = el('div', { style: 'display:flex; gap:10px; flex-wrap:wrap; margin-top:8px;' });
        var applyEditsBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary',
            id: 'cnmWrReconcileApplyEditsBtn',
            'data-wr-reconcile': 'apply_edits'
        }, 'Apply edited details');
        applyEditsBtn.addEventListener('click', function () {
            sendReconcileDecision('apply_edits');
        });

        var keepCommittedBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary',
            id: 'cnmWrReconcileKeepCommittedBtn',
            'data-wr-reconcile': 'keep_committed'
        }, 'Keep committed details & finish remaining');
        keepCommittedBtn.addEventListener('click', function () {
            sendReconcileDecision('keep_committed');
        });

        var keepCancelBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-ghost',
            id: 'cnmWrReconcileKeepCancelRemainingBtn',
            'data-wr-reconcile': 'keep_committed_cancel_remaining'
        }, 'Keep committed details & cancel remaining');
        keepCancelBtn.addEventListener('click', function () {
            sendReconcileDecision('keep_committed_cancel_remaining');
        });

        acts.appendChild(applyEditsBtn);
        acts.appendChild(keepCommittedBtn);
        acts.appendChild(keepCancelBtn);
        box.appendChild(acts);
        return box;
    }

    function sendReconcileDecision(decision) {
        var ws = state.workspace;
        var conflict = state.reconcileConflict;
        if (!ws || !conflict) return;

        var reconcileActionId = decision === 'apply_edits'
            ? generateActionId('wr_reconcile_edit')
            : conflict.actionId;

        apiRequest('apply', 'POST', {
            week_key: ws.week_key,
            expected_version: (ws.review && ws.review.version) || 0,
            expected_planner_revision: ws.planner_revision || 0,
            action_id: reconcileActionId,
            reconcile_decision: decision,
            reconcile_resolution: decision,
            complete_without_changes: conflict.completeWithoutChanges,
            proposals: ws.proposals || []
        }).then(function (r) {
            if (r.ok && r.data && r.data.workspace) {
                state.pendingActionId = null;
                state.reconcileConflict = null;
                state.stalePlanConflict = false;
                clearLocalRecoveryDraft(ws.week_key);
                state.workspace = r.data.workspace;
                var summaryObj = r.data.apply_summary || r.data.summary || {};
                var explanation = summaryObj.reconciliation_explanation || (
                    decision === 'keep_committed_cancel_remaining'
                        ? 'Kept committed task details and cancelled remaining unapplied operations.'
                        : (decision === 'keep_committed' || decision === 'keep_committed_finish_remaining'
                            ? 'Kept committed task details and finished remaining original selected operations.'
                            : 'Applied your edited details (preserving task IDs) and finished remaining selected adjustments.')
                );
                state.banner = {
                    type: 'success',
                    text: explanation
                };
                renderApp();
            } else if (r.status === 409 && r.data) {
                if (r.data.workspace) {
                    var latestWs = r.data.workspace;
                    latestWs.proposals = ws.proposals;
                    if (r.data.refreshed_comparison || r.data.plan_comparison) {
                        latestWs.plan_comparison = r.data.refreshed_comparison || r.data.plan_comparison;
                    }
                    state.workspace = latestWs;
                }
                if (r.data.error_code === 'planner_revision_conflict') {
                    state.stalePlanConflict = true;
                    state.banner = {
                        type: 'warning',
                        text: r.data.error || 'Your Weekly Planner was edited externally before recovery. The comparison has been refreshed against the latest planner revision — click your reconciliation choice again to confirm.'
                    };
                    renderApp();
                    return;
                }
                state.banner = {
                    type: 'warning',
                    text: r.data.error || 'Conflict detected during reconciliation. Workspace refreshed.'
                };
                renderApp();
            } else {
                state.banner = {
                    type: 'error',
                    text: (r.data && r.data.error) || 'Could not complete reconciliation.'
                };
                renderApp();
            }
        });
    }

    function openMentorShareModal(ws) {
        state.shareModalOpen = true;
        state.shareStaleConflict = null;
        var pendingShare = loadPendingShareRecord(ws.week_key);
        if (pendingShare) {
            state.shareForm.includeReflections = !!pendingShare.include_reflections;
            state.shareForm.includeDistractionNotes = !!pendingShare.include_distraction_notes;
            state.shareForm.mentorQuestion = pendingShare.mentor_question || '';
        } else if (ws.mentorship && ws.mentorship.share_preview) {
            state.sharePreview = ws.mentorship.share_preview;
        }
        renderApp();
        refreshSharePreview(ws);
    }

    function refreshSharePreview(ws) {
        if (!ws) return Promise.resolve(null);
        var reqBody = {
            week_key: ws.week_key,
            include_reflections: !!state.shareForm.includeReflections,
            include_distraction_notes: !!state.shareForm.includeDistractionNotes,
            mentor_question: state.shareForm.mentorQuestion || ''
        };
        var p = apiRequest('share-preview', 'POST', reqBody).then(function (r) {
            if (r.ok && r.data && r.data.share_preview) {
                state.sharePreview = r.data.share_preview;
                var prevContainer = document.getElementById('cnmWrShareSnapshotPreview');
                if (prevContainer && state.shareModalOpen) {
                    populateShareSnapshotPreviewDom(prevContainer, ws, state.sharePreview);
                }
                return state.sharePreview;
            }
            return state.sharePreview;
        }).catch(function () {
            return state.sharePreview;
        }).finally(function () {
            if (state.sharePreviewPromise === p) {
                state.sharePreviewPromise = null;
            }
        });
        state.sharePreviewPromise = p;
        return p;
    }

    function populateShareSnapshotPreviewDom(prevBox, ws, sharePrev) {
        prevBox.textContent = '';
        var snap = (sharePrev && sharePrev.snapshot) || {};
        var s1 = snap.step1_summary || ws.step1_review || {};
        var ev = ws.evidence || {};
        var tasks = s1.task_outcomes || ev.task_outcomes || {};
        var sTime = s1.study_time || ev.study_time || {};
        var learn = s1.learning_results || ev.learning_results || {};
        var ctx = s1.contextual_evidence || (ws.step1_review && ws.step1_review.contextual_evidence) || {};
        var refl = snap.reflections !== undefined ? snap.reflections : (state.shareForm.includeReflections ? (ws.reflections || {}) : null);
        var blockers = Array.isArray(snap.blockers) ? snap.blockers : (state.shareForm.includeReflections ? ((ws.reflections && ws.reflections.selected_blockers) || []) : []);
        var attEv = Array.isArray(snap.attached_evidence) ? snap.attached_evidence : (state.shareForm.includeReflections ? ((ws.reflections && ws.reflections.attached_evidence) || []) : []);
        var appAdj = Array.isArray(snap.applied_adjustments) ? snap.applied_adjustments : ((ws.review && ws.review.applied_adjustments) || []);
        var selProps = Array.isArray(snap.selected_proposals) ? snap.selected_proposals : [];
        var planComp = snap.plan_comparison || ws.plan_comparison || {};
        var snapAmendments = Array.isArray(snap.amendments) ? snap.amendments : ((ws.review && ws.review.amendments) || []);
        var snapQuestion = snap.mentor_question !== undefined ? snap.mentor_question : (state.shareForm.mentorQuestion || '');
        var snapHash = (sharePrev && sharePrev.snapshot_hash) || '';

        prevBox.setAttribute('data-snapshot-hash', snapHash);
        prevBox.setAttribute('data-preview-version', String((sharePrev && sharePrev.review_version) !== undefined ? sharePrev.review_version : ((ws.review && ws.review.version) || 0)));
        prevBox.setAttribute('data-preview-mentor-id', String((sharePrev && sharePrev.recipient_mentor_id) || ((ws.mentorship && ws.mentorship.mentor_id) || 0)));

        var headRow = el('div', { style: 'display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;' });
        headRow.appendChild(el('div', { className: 'cnm-wr-eyebrow' }, 'SERVER-BUILT SHAREABLE SNAPSHOT PREVIEW (ALL INCLUDED SECTIONS)'));
        if (snapHash) {
            headRow.appendChild(el('span', { className: 'cnm-wr-badge', id: 'cnmWrSharePreviewHashBadge' }, 'Snapshot ID: ' + snapHash.slice(0, 12)));
        }
        prevBox.appendChild(headRow);

        var totalTasks = tasks.total_scheduled !== undefined ? tasks.total_scheduled : (tasks.total_committed_tasks || 0);
        prevBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy' },
            'Tasks: ' + (tasks.completed_count || 0) + '/' + totalTasks + ' completed \u00b7 ' +
            'Timer: ' + (sTime.timer_recorded_label || sTime.timer_recorded_formatted || '0m') + ' (Manual: ' + (sTime.manual_reported_label || sTime.manually_reported_formatted || '0m') + ') \u00b7 ' +
            'Independent correctness: ' + ((learn.independent_correct_count !== undefined ? learn.independent_correct_count : (learn.independent_correct || 0)) + ' / ' + (learn.independent_denominator || 0)) +
            ' (Coverage: ' + (learn.independent_coverage_count !== undefined ? learn.independent_coverage_count : (learn.independent_correct || 0)) + '/' + (learn.independent_coverage_denominator !== undefined ? learn.independent_coverage_denominator : (learn.total_questions_evaluated || 0)) + ')'));

        prevBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy', id: 'cnmWrSharePreviewReflectionsLine' },
            state.shareForm.includeReflections && refl
                ? ('Personal reflections included: "' + (refl.what_worked || '\u2014') + '" / "' + (refl.what_got_in_way || '\u2014') + '" / "' + (refl.what_will_change || '\u2014') + '" \u00b7 Blockers: ' + (blockers.length || 0) + ' \u00b7 Attached evidence: ' + (attEv.length || 0))
                : 'Personal reflections, self-reported blockers & attached evidence: Excluded (kept private)'));

        prevBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy', id: 'cnmWrSharePreviewDistractionsLine' },
            state.shareForm.includeDistractionNotes
                ? 'Focus Block distraction notes: Included'
                : 'Focus Block distraction notes: Excluded'));

        prevBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy', id: 'cnmWrSharePreviewQuestionLine' },
            'Mentor question: ' + (snapQuestion ? ('"' + snapQuestion + '"') : 'None')));

        // Expandable Section 1: Task Outcomes & Study Time
        var det1 = el('details', { 'data-share-preview-section': 'tasks_and_time', style: 'margin-top:6px;' });
        det1.appendChild(el('summary', { style: 'cursor:pointer; font-weight:600; font-size:14px;' },
            'Included Section 1: Task Outcomes (' + totalTasks + ') & Study Time Breakdown'));
        var det1Body = el('div', { className: 'cnm-wr-secondary-copy', style: 'padding:6px 0 6px 12px;' });
        det1Body.appendChild(el('div', null,
            'Completed: ' + (tasks.completed_count || 0) + ' \u00b7 Partial: ' + (tasks.partial_count || 0) +
            ' \u00b7 Blocked: ' + (tasks.blocked_count || 0) + ' \u00b7 Unfinished: ' + (tasks.unfinished_count || 0)));
        var allTaskBuckets = [].concat(tasks.completed_tasks || [], tasks.partial_tasks || [], tasks.blocked_tasks || [], tasks.unfinished_tasks || []);
        allTaskBuckets.forEach(function (tItem) {
            det1Body.appendChild(el('div', null, '\u2022 ' + (tItem.title || 'Task') + ' (' + (tItem.subject || 'General') + ') \u2014 ' + (tItem.outcome_bucket || tItem.status || 'recorded')));
        });
        det1.appendChild(det1Body);
        prevBox.appendChild(det1);

        // Expandable Section 2: Learning Results & Contextual Evidence
        var det2 = el('details', { 'data-share-preview-section': 'learning_and_context', style: 'margin-top:4px;' });
        var fbArr = Array.isArray(ctx.focus_blocks) ? ctx.focus_blocks : ((ctx.focus_blocks && ctx.focus_blocks.items) || []);
        var maArr = Array.isArray(ctx.mock_autopsies) ? ctx.mock_autopsies : ((ctx.mock_autopsy && ctx.mock_autopsy.autopsies) || []);
        det2.appendChild(el('summary', { style: 'cursor:pointer; font-weight:600; font-size:14px;' },
            'Included Section 2: Learning Results, Focus Blocks (' + fbArr.length + '), Mock Autopsies (' + maArr.length + ') & Context'));
        var det2Body = el('div', { className: 'cnm-wr-secondary-copy', style: 'padding:6px 0 6px 12px;' });
        det2Body.appendChild(el('div', null,
            'Assisted attempts: ' + (learn.assisted_attempts_count || 0) + ' \u00b7 Solution views: ' + (learn.solution_views_count || 0) +
            ' \u00b7 Reassessments passed: ' + (learn.reassessments_passed || 0) + '/' + (learn.reassessments_total || 0)));
        fbArr.forEach(function (fbItem) {
            var dNotes = Array.isArray(fbItem.distraction_notes) && fbItem.distraction_notes.length > 0
                ? (' [Distraction notes: ' + JSON.stringify(fbItem.distraction_notes) + ']')
                : ' [Distraction notes omitted]';
            det2Body.appendChild(el('div', null, '\u2022 Focus Block: ' + (fbItem.objective || fbItem.title || 'Session') + ' (' + (fbItem.duration_minutes || fbItem.minutes_in_week || 0) + 'm)' + dNotes));
        });
        det2.appendChild(det2Body);
        prevBox.appendChild(det2);

        // Expandable Section 3: Next-Week Adjustments, Plan Comparison & Amendments
        var det3 = el('details', { 'data-share-preview-section': 'adjustments_and_amendments', style: 'margin-top:4px;' });
        det3.appendChild(el('summary', { style: 'cursor:pointer; font-weight:600; font-size:14px;' },
            'Included Section 3: Applied Adjustments (' + appAdj.length + '), Selected Proposals (' + selProps.length + ') & Amendments (' + snapAmendments.length + ')'));
        var det3Body = el('div', { className: 'cnm-wr-secondary-copy', style: 'padding:6px 0 6px 12px;' });
        det3Body.appendChild(el('div', null,
            'Next-week allocated time: ' + formatMinutes(planComp.allocated_minutes_before || 0) + ' \u2192 ' + formatMinutes(planComp.allocated_minutes_after || 0)));
        appAdj.forEach(function (adj) {
            det3Body.appendChild(el('div', null, '\u2022 Applied: ' + (adj.title || 'Adjustment') + ' (' + (adj.subject || 'General') + ')'));
        });
        selProps.forEach(function (sp) {
            det3Body.appendChild(el('div', null, '\u2022 Proposal: ' + (sp.title || 'Proposal') + ' (' + (sp.subject || 'General') + ')'));
        });
        snapAmendments.forEach(function (am) {
            det3Body.appendChild(el('div', null, '\u2022 Amendment (' + (am.created_at || am.amended_at || '') + '): ' + (am.note || am.amendment_note || '')));
        });
        det3.appendChild(det3Body);
        prevBox.appendChild(det3);

        prevBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy', style: 'margin-top:6px;' },
            'Submission is cryptographically bound to this review version, recipient mentor, privacy selection, and snapshot hash. Later private edits will not alter this shared snapshot.'));
    }

    /**
     * Controlled Mentor Sharing Modal ("Preview & share with mentor")
     * - Uses one server-built shareable snapshot for preview and submission.
     * - Binds submission to review_version, recipient_mentor_id, privacy_flags, and snapshot_hash.
     * - Previews all included sections with expandable details.
     * - Keeps a stable share action_id through failure, reload, and retry.
     */
    function renderMentorShareModal(ws) {
        var ment = ws.mentorship || {};
        var sharePrev = state.sharePreview || ment.share_preview || null;

        var backdrop = el('div', {
            className: 'cnm-wr-modal-backdrop',
            id: 'cnmWrShareModal',
            role: 'dialog',
            'aria-modal': 'true',
            'aria-labelledby': 'cnmWrShareModalTitle'
        });
        var dialog = el('div', { className: 'cnm-wr-modal-dialog' });

        dialog.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'OPTIONAL MENTORSHIP \u00b7 IMMUTABLE SNAPSHOT'),
                el('h2', { className: 'cnm-wr-section-title', id: 'cnmWrShareModalTitle' }, 'Preview & share with mentor')
            ]),
            el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-ghost',
                id: 'cnmWrCloseShareModalBtn'
            }, '\u2715 Close')
        ]));

        if (state.shareStaleConflict) {
            dialog.appendChild(el('div', {
                className: 'cnm-wr-banner cnm-wr-banner-warning',
                id: 'cnmWrShareStaleBanner',
                role: 'alert'
            }, state.shareStaleConflict));
        }

        if (!ment.has_assigned_mentor) {
            dialog.appendChild(el('div', {
                className: 'cnm-wr-banner cnm-wr-banner-info',
                id: 'cnmWrNoMentorAssignedNotice'
            }, ment.honest_no_mentor_notice || 'No mentor is currently assigned to your account. You can complete your Weekly Review and adjust next week\u2019s plan independently.'));
        } else {
            dialog.appendChild(el('div', {
                className: 'cnm-wr-comparison-row',
                id: 'cnmWrAssignedMentorBox'
            }, [
                el('span', { className: 'cnm-wr-metric-label' }, 'Assigned Mentor'),
                el('strong', { style: 'font-size:18px; color:#dfc182;', id: 'cnmWrAssignedMentorName' },
                    (sharePrev && sharePrev.recipient_mentor_name) || ment.mentor_name || 'Assigned Mentor')
            ]));
        }

        // Opt-in privacy controls
        var optBox = el('div', { className: 'cnm-wr-field-group' });
        optBox.appendChild(el('strong', null, 'Privacy & Sharing Controls'));

        var reflOptLabel = el('label', { className: 'cnm-wr-checkbox-label' });
        var reflOptCb = el('input', {
            type: 'checkbox',
            className: 'cnm-wr-checkbox-input',
            id: 'cnmWrShareIncludeReflections',
            checked: state.shareForm.includeReflections
        });
        reflOptCb.addEventListener('change', function (e) {
            state.shareForm.includeReflections = !!e.target.checked;
            state.shareStaleConflict = null;
            renderApp();
            refreshSharePreview(ws);
        });
        reflOptLabel.appendChild(reflOptCb);
        reflOptLabel.appendChild(el('span', null, 'Include my personal reflections & self-reported blockers (Opt-in)'));
        optBox.appendChild(reflOptLabel);

        var distOptLabel = el('label', { className: 'cnm-wr-checkbox-label' });
        var distOptCb = el('input', {
            type: 'checkbox',
            className: 'cnm-wr-checkbox-input',
            id: 'cnmWrShareIncludeDistractions',
            checked: state.shareForm.includeDistractionNotes
        });
        distOptCb.addEventListener('change', function (e) {
            state.shareForm.includeDistractionNotes = !!e.target.checked;
            state.shareStaleConflict = null;
            renderApp();
            refreshSharePreview(ws);
        });
        distOptLabel.appendChild(distOptCb);
        distOptLabel.appendChild(el('span', null, 'Include Focus Block distraction notes (Excluded by default unless checked)'));
        optBox.appendChild(distOptLabel);

        var qInput = el('textarea', {
            className: 'cnm-wr-textarea',
            id: 'cnmWrShareMentorQuestion',
            rows: '2',
            placeholder: 'Optional: Ask your mentor a specific question about this week or next week\u2019s plan...'
        });
        qInput.value = state.shareForm.mentorQuestion || '';
        qInput.addEventListener('input', function (e) {
            state.shareForm.mentorQuestion = e.target.value;
            state.shareStaleConflict = null;
            var qLine = document.getElementById('cnmWrSharePreviewQuestionLine');
            if (qLine) {
                var trimmed = String(state.shareForm.mentorQuestion || '').trim();
                qLine.textContent = 'Mentor question: ' + (trimmed ? ('"' + trimmed + '"') : 'None');
            }
            refreshSharePreview(ws);
        });
        optBox.appendChild(qInput);
        dialog.appendChild(optBox);

        // Full Server-Built Snapshot Preview Box
        var prevBox = el('div', { className: 'cnm-wr-context-box', id: 'cnmWrShareSnapshotPreview' });
        populateShareSnapshotPreviewDom(prevBox, ws, sharePrev);
        dialog.appendChild(prevBox);

        var actions = el('div', { style: 'display:flex; justify-content:flex-end; gap:12px; flex-wrap:wrap;' });
        var closeBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-secondary',
            id: 'cnmWrCancelShareBtn'
        }, 'Cancel');
        closeBtn.addEventListener('click', function () {
            state.shareModalOpen = false;
            state.shareStaleConflict = null;
            renderApp();
        });
        actions.appendChild(closeBtn);

        var confirmShareBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary',
            id: 'cnmWrConfirmShareBtn',
            disabled: !ment.has_assigned_mentor
        }, ment.has_assigned_mentor ? ('Share snapshot with ' + ((sharePrev && sharePrev.recipient_mentor_name) || ment.mentor_name || 'mentor')) : 'No mentor assigned');
        confirmShareBtn.addEventListener('click', function () {
            confirmShareBtn.disabled = true;
            var waitForPreview = state.sharePreviewPromise ? state.sharePreviewPromise : Promise.resolve(state.sharePreview || ment.share_preview);
            waitForPreview.then(function (activePreview) {
                var curSelectionKey = buildShareSelectionKey(
                    ws.week_key,
                    state.shareForm.includeReflections,
                    state.shareForm.includeDistractionNotes,
                    state.shareForm.mentorQuestion
                );
                var existingPending = loadPendingShareRecord(ws.week_key);
                var shareActionId;
                var expVer;
                var expMentorId;
                var expHash;

                if (existingPending && existingPending.selection_key === curSelectionKey) {
                    shareActionId = existingPending.action_id;
                    expVer = existingPending.expected_version !== undefined
                        ? existingPending.expected_version
                        : ((activePreview && activePreview.review_version !== undefined) ? activePreview.review_version : ((ws.review && ws.review.version) || 0));
                    expMentorId = existingPending.expected_mentor_id || (activePreview && activePreview.recipient_mentor_id) || ment.mentor_id || 0;
                    expHash = existingPending.expected_snapshot_hash || (activePreview && activePreview.snapshot_hash) || '';
                } else {
                    shareActionId = generateActionId('wr_share');
                    expVer = (activePreview && activePreview.review_version !== undefined)
                        ? activePreview.review_version
                        : ((ws.review && ws.review.version) || 0);
                    expMentorId = (activePreview && activePreview.recipient_mentor_id) || ment.mentor_id || 0;
                    expHash = (activePreview && activePreview.snapshot_hash) || '';
                    savePendingShareRecord(ws.week_key, {
                        week_key: ws.week_key,
                        action_id: shareActionId,
                        selection_key: curSelectionKey,
                        include_reflections: !!state.shareForm.includeReflections,
                        include_distraction_notes: !!state.shareForm.includeDistractionNotes,
                        mentor_question: String(state.shareForm.mentorQuestion || '').trim(),
                        expected_version: expVer,
                        expected_mentor_id: expMentorId,
                        expected_snapshot_hash: expHash
                    });
                }

                return apiRequest('share', 'POST', {
                    week_key: ws.week_key,
                    expected_version: expVer,
                    expected_mentor_id: expMentorId,
                    expected_snapshot_hash: expHash,
                    action_id: shareActionId,
                    include_reflections: !!state.shareForm.includeReflections,
                    include_distraction_notes: !!state.shareForm.includeDistractionNotes,
                    mentor_question: state.shareForm.mentorQuestion || ''
                });
            }).then(function (r) {
                confirmShareBtn.disabled = false;
                if (r.ok && r.data && r.data.workspace) {
                    clearPendingShareRecord(ws.week_key);
                    state.shareModalOpen = false;
                    state.shareStaleConflict = null;
                    state.workspace = r.data.workspace;
                    if (state.workspace.mentorship && state.workspace.mentorship.share_preview) {
                        state.sharePreview = state.workspace.mentorship.share_preview;
                    }
                    state.banner = {
                        type: 'success',
                        text: r.data.idempotent_replay
                            ? ('Confirmed your previously submitted weekly review snapshot with ' + (ment.mentor_name || 'your mentor') + ' (no duplicate created).')
                            : ('Immutable weekly review snapshot shared with ' + (ment.mentor_name || 'your mentor') + '.')
                    };
                    renderApp();
                    return;
                }
                if (r.status === 409 && r.data) {
                    clearPendingShareRecord(ws.week_key);
                    if (r.data.workspace) {
                        state.workspace = r.data.workspace;
                    }
                    if (r.data.share_preview) {
                        state.sharePreview = r.data.share_preview;
                    }
                    state.shareStaleConflict = r.data.error || 'Your review, mentor assignment, or selected content changed since this preview was generated. Please review the refreshed preview below and confirm to share.';
                    renderApp();
                    return;
                }
                state.banner = {
                    type: 'error',
                    text: (r.data && r.data.error) || 'Could not share snapshot right now. Your pending share is preserved — click Share again to retry.'
                };
                renderApp();
            }).catch(function () {
                confirmShareBtn.disabled = false;
                state.banner = {
                    type: 'error',
                    text: 'Network interruption while sharing snapshot. Click Share again to safely retry without creating a duplicate share.'
                };
                renderApp();
            });
        });
        actions.appendChild(confirmShareBtn);
        dialog.appendChild(actions);
        backdrop.appendChild(dialog);

        setTimeout(function () {
            var topClose = document.getElementById('cnmWrCloseShareModalBtn');
            if (topClose) {
                topClose.addEventListener('click', function () {
                    state.shareModalOpen = false;
                    state.shareStaleConflict = null;
                    renderApp();
                });
            }
        }, 0);

        return backdrop;
    }

    /**
     * Mentor Feedback, Proposals (Accept / Edit / Discuss / Skip) & Contextual Discussion Thread.
     */
    function renderMentorFeedbackPanel(ws) {
        var ment = ws.mentorship || {};
        var fbList = Array.isArray(ment.feedback_history) ? ment.feedback_history : [];
        var sharedSnap = ment.shared_snapshot || null;

        var card = el('section', { className: 'cnm-wr-section-card', id: 'cnmWrMentorFeedbackSection' });
        card.appendChild(el('div', { className: 'cnm-wr-section-head' }, [
            el('div', null, [
                el('div', { className: 'cnm-wr-eyebrow' }, 'MENTORSHIP & FEEDBACK'),
                el('h2', { className: 'cnm-wr-section-title' },
                    ment.mentor_name ? ('Mentor: ' + ment.mentor_name) : 'Mentorship Thread')
            ]),
            el('span', { className: 'cnm-wr-badge cnm-wr-badge-gold' }, ment.mentorship_status_label || 'Shared')
        ]));

        if (sharedSnap) {
            card.appendChild(el('div', { className: 'cnm-wr-secondary-copy' },
                'Shared Snapshot v' + sharedSnap.share_version + ' (' + sharedSnap.shared_at + ') \u2014 ' +
                (sharedSnap.privacy_flags && sharedSnap.privacy_flags.include_reflections !== false ? 'Reflections included' : 'Reflections kept private') + ', ' +
                (sharedSnap.privacy_flags && sharedSnap.privacy_flags.include_distraction_notes ? 'Distraction notes included' : 'Distraction notes excluded') + '.'));
        }

        fbList.forEach(function (fb) {
            var fbBox = el('div', {
                className: 'cnm-wr-context-box',
                'data-mentor-feedback-id': String(fb.id),
                'data-mentor-feedback-version': String(fb.version || 1)
            });
            fbBox.appendChild(el('strong', { style: 'color:#dfc182;' },
                'Feedback from ' + (fb.mentor_name || 'Mentor') + ' \u00b7 ' + (fb.created_at || '')));
            fbBox.appendChild(el('p', { className: 'cnm-wr-body-copy' }, fb.feedback_text || ''));
            if (fb.clarification_question) {
                fbBox.appendChild(el('div', { className: 'cnm-wr-policy-note' },
                    'Mentor clarification question: ' + fb.clarification_question));
            }

            var props = Array.isArray(fb.proposals) && fb.proposals.length > 0
                ? fb.proposals
                : (fb.suggested_action ? [fb.suggested_action] : []);
            var decisions = fb.student_decisions || {};

            props.forEach(function (mp) {
                var pId = mp.proposal_id || ('mp_' + fb.id);
                var dec = decisions[pId] || mp.student_decision || null;
                var linkedTaskId = (dec && (dec.scheduled_task_id || dec.task_id)) || mp.applied_task_id || null;
                var isAppliedProposal = !!mp.already_applied || !!linkedTaskId;
                var histArr = Array.isArray(mp.decision_history)
                    ? mp.decision_history
                    : (dec && Array.isArray(dec.decision_history) ? dec.decision_history : []);

                var pCard = el('div', {
                    className: 'cnm-wr-comparison-row',
                    'data-mentor-proposal-id': pId,
                    'data-mentor-applied-task-id': linkedTaskId || ''
                });
                pCard.appendChild(el('strong', null,
                    'Mentor Proposal: ' + (mp.title || 'Suggested Action') + ' (' + (mp.subject || 'General') + ', ' + (mp.duration_minutes || mp.estimated_minutes || 35) + 'm on ' + (mp.target_date || mp.scheduled_date || ws.next_week_start) + ')'));
                pCard.appendChild(el('div', { className: 'cnm-wr-secondary-copy' },
                    'Done means: ' + (mp.completion_criterion || 'Complete action and record outcome.')));

                if ((dec && (dec.decision === 'accepted' || dec.decision === 'edited')) || isAppliedProposal) {
                    var decLabel = dec && dec.decision ? dec.decision.toUpperCase() : 'ACCEPTED';
                    pCard.appendChild(el('span', { className: 'cnm-wr-badge cnm-wr-badge-green', 'data-mentor-decision-badge': pId },
                        'Decision: ' + decLabel + (linkedTaskId ? (' \u00b7 Task ' + linkedTaskId) : '')));
                } else if (dec && dec.decision === 'skipped') {
                    pCard.appendChild(el('span', { className: 'cnm-wr-badge', 'data-mentor-decision-badge': pId }, 'Decision: Skipped'));
                }

                if (histArr.length > 0) {
                    pCard.appendChild(el('div', { className: 'cnm-wr-secondary-copy', 'data-mentor-decision-history-count': String(histArr.length) },
                        'Durable action history: ' + histArr.length + ' recorded decision(s)'));
                }

                if (canEdit) {
                    var btnRow = el('div', { style: 'display:flex; gap:8px; flex-wrap:wrap; margin-top:6px;' });
                    var acceptBtn = el('button', {
                        type: 'button',
                        className: 'cnm-wr-btn cnm-wr-btn-primary',
                        'data-mentor-action': 'accept',
                        style: 'min-height:38px; padding:6px 12px;'
                    }, 'Accept');
                    acceptBtn.addEventListener('click', function () {
                        state.mentorProposalModal = {
                            feedbackId: fb.id,
                            feedbackVersion: fb.version || 1,
                            proposalId: pId,
                            proposal: JSON.parse(JSON.stringify(mp)),
                            mode: 'accept',
                            alreadyApplied: isAppliedProposal
                        };
                        renderApp();
                    });

                    var editBtn = el('button', {
                        type: 'button',
                        className: 'cnm-wr-btn cnm-wr-btn-secondary',
                        'data-mentor-action': 'edit',
                        style: 'min-height:38px; padding:6px 12px;'
                    }, isAppliedProposal ? 'Edit Applied Task' : 'Edit & Accept');
                    editBtn.addEventListener('click', function () {
                        state.mentorProposalModal = {
                            feedbackId: fb.id,
                            feedbackVersion: fb.version || 1,
                            proposalId: pId,
                            proposal: JSON.parse(JSON.stringify(mp)),
                            mode: 'edit',
                            alreadyApplied: isAppliedProposal
                        };
                        renderApp();
                    });

                    var discussBtn = el('button', {
                        type: 'button',
                        className: 'cnm-wr-btn cnm-wr-btn-secondary',
                        'data-mentor-action': 'discuss',
                        style: 'min-height:38px; padding:6px 12px;'
                    }, 'Discuss');
                    discussBtn.addEventListener('click', function () {
                        var note = window.prompt('Enter your question or comment for your mentor about this proposal:', 'Could we adjust the scope of this task?');
                        if (!note) return;
                        submitMentorProposalDecision(ws, fb.id, fb.version || 1, pId, 'discuss', mp, note);
                    });

                    var skipBtn = el('button', {
                        type: 'button',
                        className: 'cnm-wr-btn cnm-wr-btn-ghost',
                        'data-mentor-action': 'skip',
                        style: 'min-height:38px; padding:6px 12px;'
                    }, 'Skip');
                    skipBtn.addEventListener('click', function () {
                        submitMentorProposalDecision(ws, fb.id, fb.version || 1, pId, 'skip', mp, '');
                    });

                    btnRow.appendChild(acceptBtn);
                    btnRow.appendChild(editBtn);
                    btnRow.appendChild(discussBtn);
                    btnRow.appendChild(skipBtn);
                    pCard.appendChild(btnRow);
                }
                fbBox.appendChild(pCard);
            });
            card.appendChild(fbBox);
        });

        // Discussion Thread
        var thread = Array.isArray(ment.discussion_thread) ? ment.discussion_thread : [];
        var discBox = el('div', { className: 'cnm-wr-context-box', id: 'cnmWrDiscussionThreadBox' });
        discBox.appendChild(el('strong', null, 'Contextual Review Discussion'));
        if (thread.length > 0) {
            thread.forEach(function (msg) {
                discBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy' },
                    '[' + (msg.author_name || msg.author_role || 'User') + ']: ' + (msg.message || '')));
            });
        } else {
            discBox.appendChild(el('div', { className: 'cnm-wr-secondary-copy' }, 'No discussion messages yet.'));
        }

        if (canEdit && sharedSnap && ment.mentorship_status !== 'discussion_closed') {
            var dForm = el('div', { style: 'display:flex; gap:10px; flex-wrap:wrap; margin-top:8px;', id: 'cnmWrDiscussionForm' });
            var dIn = el('input', {
                type: 'text',
                className: 'cnm-wr-input',
                id: 'cnmWrDiscussionInput',
                style: 'flex:1; min-width:220px;',
                placeholder: 'Reply to your mentor on this review...'
            });
            var sendBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-secondary',
                id: 'cnmWrSendDiscussionBtn'
            }, 'Send reply');
            sendBtn.addEventListener('click', function () {
                var txt = dIn.value.trim();
                if (!txt) return;
                apiRequest('discussion', 'POST', {
                    week_key: ws.week_key,
                    message: txt,
                    close_discussion: false
                }).then(function (r) {
                    if (r.ok && r.data && r.data.workspace) {
                        state.workspace = r.data.workspace;
                        renderApp();
                    }
                });
            });
            var closeDiscBtn = el('button', {
                type: 'button',
                className: 'cnm-wr-btn cnm-wr-btn-ghost',
                id: 'cnmWrCloseDiscussionBtn'
            }, 'Close discussion');
            closeDiscBtn.addEventListener('click', function () {
                apiRequest('discussion', 'POST', {
                    week_key: ws.week_key,
                    message: dIn.value.trim() || 'Discussion marked closed by student.',
                    close_discussion: true
                }).then(function (r) {
                    if (r.ok && r.data && r.data.workspace) {
                        state.workspace = r.data.workspace;
                        renderApp();
                    }
                });
            });
            dForm.appendChild(dIn);
            dForm.appendChild(sendBtn);
            dForm.appendChild(closeDiscBtn);
            discBox.appendChild(dForm);
        }
        card.appendChild(discBox);

        return card;
    }

    /**
     * Explicit plan comparison modal when a student clicks Accept or Edit on a Mentor Proposal.
     */
    function renderMentorProposalConfirmModal(ws, modalCfg) {
        var mp = modalCfg.proposal || {};
        var isEdit = modalCfg.mode === 'edit';
        var baseComp = ws.plan_comparison || {};
        var dur = parseInt(mp.duration_minutes || mp.estimated_minutes, 10) || 35;

        var backdrop = el('div', {
            className: 'cnm-wr-modal-backdrop',
            id: 'cnmWrMentorProposalModal',
            role: 'dialog',
            'aria-modal': 'true'
        });
        var dialog = el('div', { className: 'cnm-wr-modal-dialog' });
        dialog.appendChild(el('h2', { className: 'cnm-wr-section-title' },
            (isEdit ? 'Edit & Accept' : 'Accept') + ' Mentor Proposal \u2014 Plan Comparison'));

        if (isEdit) {
            var editFields = el('div', { className: 'cnm-wr-prompts-grid' });
            var tIn = el('input', {
                type: 'text',
                className: 'cnm-wr-input',
                id: 'cnmWrMentorPropEditTitle',
                value: mp.title || ''
            });
            tIn.addEventListener('input', function (e) { mp.title = e.target.value; });
            var dIn = el('input', {
                type: 'number',
                className: 'cnm-wr-input',
                id: 'cnmWrMentorPropEditDuration',
                value: String(dur),
                min: '5',
                max: '240'
            });
            dIn.addEventListener('change', function (e) {
                mp.duration_minutes = parseInt(e.target.value, 10) || 35;
                mp.estimated_minutes = mp.duration_minutes;
                renderApp();
            });
            var dtIn = el('input', {
                type: 'date',
                className: 'cnm-wr-input',
                id: 'cnmWrMentorPropEditDate',
                value: mp.target_date || mp.scheduled_date || ws.next_week_start || ''
            });
            dtIn.addEventListener('change', function (e) {
                mp.target_date = e.target.value;
                mp.scheduled_date = e.target.value;
            });
            editFields.appendChild(tIn);
            editFields.appendChild(dIn);
            editFields.appendChild(dtIn);
            dialog.appendChild(editFields);
        }

        var allocBefore = parseInt(baseComp.allocated_minutes_before, 10) || 0;
        var allocAfter = modalCfg.alreadyApplied
            ? allocBefore
            : (allocBefore + (parseInt(mp.duration_minutes || mp.estimated_minutes, 10) || 35));
        dialog.appendChild(el('div', { className: 'cnm-wr-comparison-row' }, [
            el('strong', null, 'Before \u2192 After Allocated Time (' + (ws.next_week_key || '') + ')'),
            el('div', null, formatMinutes(allocBefore) + ' \u2192 ' + formatMinutes(allocAfter) + ' (+' + (allocAfter - allocBefore) + 'm)')
        ]));

        var acts = el('div', { style: 'display:flex; justify-content:flex-end; gap:10px;' });
        var cancelBtn = el('button', { type: 'button', className: 'cnm-wr-btn cnm-wr-btn-secondary' }, 'Cancel');
        cancelBtn.addEventListener('click', function () {
            state.mentorProposalModal = null;
            renderApp();
        });
        var confirmBtn = el('button', {
            type: 'button',
            className: 'cnm-wr-btn cnm-wr-btn-primary',
            id: 'cnmWrConfirmMentorProposalBtn'
        }, modalCfg.alreadyApplied && isEdit ? 'Confirm & Update Linked Task' : 'Confirm & Add to Plan');
        confirmBtn.addEventListener('click', function () {
            submitMentorProposalDecision(ws, modalCfg.feedbackId, modalCfg.feedbackVersion || 1, modalCfg.proposalId, modalCfg.mode, mp, '');
        });
        acts.appendChild(cancelBtn);
        acts.appendChild(confirmBtn);
        dialog.appendChild(acts);
        backdrop.appendChild(dialog);
        return backdrop;
    }

    function submitMentorProposalDecision(ws, feedbackId, feedbackVersion, proposalId, decision, mp, discussionNote) {
        var durVal = parseInt(mp.duration_minutes || mp.estimated_minutes, 10) || 35;
        var tDate = mp.target_date || mp.scheduled_date || ws.next_week_start || '';
        apiRequest('mentor-proposal-action', 'POST', {
            week_key: ws.week_key,
            feedback_id: feedbackId,
            feedback_version: feedbackVersion || 1,
            proposal_id: proposalId,
            decision: decision,
            reconcile_decision: decision === 'edit' ? 'update_existing' : undefined,
            expected_planner_revision: ws.planner_revision || 0,
            action_id: generateActionId('wr_mp_' + decision),
            title: mp.title || '',
            subject: mp.subject || 'General',
            task_type: mp.task_type || 'Practice',
            duration_minutes: durVal,
            estimated_minutes: durVal,
            target_date: tDate,
            scheduled_date: tDate,
            schedule_choice: mp.schedule_choice || 'date',
            completion_criterion: mp.completion_criterion || '',
            discussion_note: discussionNote || ''
        }).then(function (r) {
            state.mentorProposalModal = null;
            if (r.ok && r.data && r.data.workspace) {
                state.workspace = r.data.workspace;
                state.banner = {
                    type: 'success',
                    text: r.data.idempotent_replay
                        ? ('Mentor proposal already applied to Task ' + (r.data.task_id || '') + ' (existing task preserved).')
                        : (r.data.updated_existing_task
                            ? ('Updated existing linked task (' + (r.data.task_id || '') + ') for mentor proposal.')
                            : ('Mentor proposal decision (' + decision + ') recorded.'))
                };
                renderApp();
            } else if (r.status === 409 && r.data && r.data.workspace) {
                state.workspace = r.data.workspace;
                state.banner = {
                    type: 'warning',
                    text: r.data.error || 'Planner revision changed; please review the refreshed comparison and confirm again.'
                };
                renderApp();
            } else {
                state.banner = {
                    type: 'error',
                    text: (r.data && r.data.error) || 'Could not record mentor proposal decision.'
                };
                renderApp();
            }
        });
    }

    // Boot
    document.addEventListener('DOMContentLoaded', function () {
        initMobileNavDrawer();
        initUnavailableRetry();
        document.addEventListener('focusin', function (e) {
            if (window.innerWidth > 767) return;
            var target = e.target;
            if (!target || !target.tagName) return;
            var tag = target.tagName.toUpperCase();
            if (tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') return;
            var footer = document.querySelector('.cnm-wr-action-footer');
            if (!footer) return;
            var fRect = footer.getBoundingClientRect();
            var tRect = target.getBoundingClientRect();
            if (tRect.bottom > fRect.top - 16) {
                window.scrollBy({ top: (tRect.bottom - fRect.top) + 32, behavior: 'smooth' });
            }
        });
        if (state.workspace) {
            checkAndRestoreLocalDraft();
            renderApp();
        }
    });
})();
