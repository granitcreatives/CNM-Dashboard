/**
 * CNM REFOCUS Embedded Dashboard Widget Controllers
 */
function cnmRefocusWidgetReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

/* --- Source: connected-plan.php --- */
cnmRefocusWidgetReady(function () {
(function() {
    var hub = document.getElementById('cnm-refocus-hub');
    if (!hub) return;

    var restNonce = hub.getAttribute('data-rest-nonce') || '';
    var studentId = parseInt(hub.getAttribute('data-student-id'), 10) || 0;
    var activeWeek = hub.getAttribute('data-active-week') || '';
    var todayStr = hub.getAttribute('data-today') || '';

    // ------------------------------------------------------------------
    // 1. Tab Switching
    // ------------------------------------------------------------------
    var tabBtns = document.querySelectorAll('#cnm-refocus-tab-nav button[data-refocus-tab]');
    var tabPanes = document.querySelectorAll('.cnm-refocus-tab-pane');

    function switchRefocusTab(targetTab) {
        tabBtns.forEach(function(b) {
            var isTarget = b.getAttribute('data-refocus-tab') === targetTab;
            b.classList.toggle('active', isTarget);
            b.setAttribute('aria-selected', isTarget ? 'true' : 'false');
        });
        tabPanes.forEach(function(p) {
            p.style.display = (p.id === 'cnm-tab-pane-' + targetTab) ? 'block' : 'none';
        });
    }

    tabBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            var target = btn.getAttribute('data-refocus-tab');
            switchRefocusTab(target);
        });
    });

    try {
        var restoreSubtab = sessionStorage.getItem('cnm_refocus_restore_subtab');
        if (restoreSubtab) {
            sessionStorage.removeItem('cnm_refocus_restore_subtab');
            switchRefocusTab(restoreSubtab);
        } else if (typeof URLSearchParams !== 'undefined') {
            var qParams = new URLSearchParams(window.location.search || '');
            var requestedTab = qParams.get('refocus_tab');
            if (requestedTab && ['today', 'week', 'roadmap', 'review'].indexOf(requestedTab) !== -1) {
                switchRefocusTab(requestedTab);
            }
            if (qParams.get('open_availability') === '1') {
                setTimeout(function() {
                    openDialog('cnm-modal-refocus-availability');
                }, 60);
            }
        }
    } catch (e) {}

    // ------------------------------------------------------------------
    // 2. Modals Management Helpers
    // ------------------------------------------------------------------
    function openDialog(dialogId) {
        var d = document.getElementById(dialogId);
        if (!d) return;
        if (typeof d.showModal === 'function') {
            d.showModal();
        } else {
            d.style.display = 'block';
        }
    }

    function closeDialog(dialogId) {
        var d = document.getElementById(dialogId);
        if (!d) return;
        if (typeof d.close === 'function') {
            d.close();
        } else {
            d.style.display = 'none';
        }
    }

    // ------------------------------------------------------------------
    // 3. Create / Edit Task Modal
    // ------------------------------------------------------------------
    var btnOpenAddTask = document.getElementById('cnm-btn-open-add-task');
    if (btnOpenAddTask) {
        btnOpenAddTask.addEventListener('click', function() {
            document.getElementById('cnm-modal-task-title').textContent = 'Schedule a Task';
            document.getElementById('cnm-task-edit-id').value = '';
            document.getElementById('cnm-task-form-title').value = '';
            document.getElementById('cnm-task-form-duration').value = '25';
            document.getElementById('cnm-task-form-date').value = todayStr;
            document.getElementById('cnm-task-form-criterion').value = 'Complete planned questions and review step explanations';
            document.getElementById('cnm-task-form-priority-link').value = '';
            document.getElementById('cnm-modal-task-error').style.display = 'none';
            openDialog('cnm-modal-refocus-task');
        });
    }

    var btnCancelModalTask = document.getElementById('cnm-btn-cancel-modal-task');
    if (btnCancelModalTask) {
        btnCancelModalTask.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-task');
        });
    }

    var btnSaveModalTask = document.getElementById('cnm-btn-save-modal-task');
    if (btnSaveModalTask) {
        btnSaveModalTask.addEventListener('click', function() {
            var editId = document.getElementById('cnm-task-edit-id').value;
            var title = document.getElementById('cnm-task-form-title').value.trim();
            var subject = document.getElementById('cnm-task-form-subject').value;
            var duration = parseInt(document.getElementById('cnm-task-form-duration').value, 10) || 25;
            var date = document.getElementById('cnm-task-form-date').value.trim();
            var criterion = document.getElementById('cnm-task-form-criterion').value.trim();
            var priorityLink = document.getElementById('cnm-task-form-priority-link').value;
            var errEl = document.getElementById('cnm-modal-task-error');

            if (!title) {
                errEl.textContent = 'Please enter a task title.';
                errEl.style.display = 'block';
                return;
            }
            if (!date) {
                errEl.textContent = 'Please select a scheduled date.';
                errEl.style.display = 'block';
                return;
            }

            btnSaveModalTask.disabled = true;
            btnSaveModalTask.textContent = 'Saving...';
            errEl.style.display = 'none';

            var isEdit = !!editId;
            var url = isEdit ? '/wp-json/cnm-dashboard/v1/plan/task/update' : '/wp-json/cnm-dashboard/v1/plan/task/create';
            var payload = {
                title: title,
                subject: subject,
                chapter: title,
                task_type: 'Study',
                date: date,
                duration: duration,
                completion_criterion: criterion,
                roadmap_priority_id: priorityLink || null,
                action_id: isEdit ? null : ('act_plan_' + studentId + '_' + Date.now())
            };
            if (isEdit) {
                payload.task_id = editId;
            }

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnSaveModalTask.disabled = false;
                btnSaveModalTask.textContent = 'Save Task';
                if (r.ok && r.data && r.data.success) {
                    closeDialog('cnm-modal-refocus-task');
                    window.location.reload();
                } else {
                    errEl.textContent = (r.data && (r.data.message || r.data.error)) || 'Failed to save task.';
                    errEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                btnSaveModalTask.disabled = false;
                btnSaveModalTask.textContent = 'Save Task';
                errEl.textContent = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            });
        });
    }

    // ------------------------------------------------------------------
    // 4. Honest Outcome Recording Modal
    // ------------------------------------------------------------------
    document.addEventListener('click', async function(e) {
        var btn = e.target.closest('.cnm-task-toggle-btn');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;
        var isDone = btn.getAttribute('data-is-done') === '1';

        if (isDone) {
            // Reopening task
            var reopenOk = window.CNMUI
                ? await window.CNMUI.confirm('Reopen this completed task?', {
                    title: 'Reopen Task',
                    confirmText: 'Reopen',
                    cancelText: 'Cancel'
                })
                : false;
            if (!reopenOk) return;
            fetch('/wp-json/cnm-dashboard/v1/plan/task/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ task_id: taskId, date: taskDate })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
            });
            return;
        }

        // Open Complete Modal to record honest self-reported outcome
        var row = btn.closest('.cnm-plan-task-row');
        var title = row ? row.querySelector('.detail strong, .detail a').textContent.trim() : 'Task';
        var criterionBox = row ? row.querySelector('[style*="Done means"]') : null;
        var criterionText = criterionBox ? criterionBox.textContent.replace('Done means:', '').trim() : 'Completion condition specified for this task';

        document.getElementById('cnm-complete-task-id').value = taskId;
        document.getElementById('cnm-complete-task-date').value = taskDate;
        document.getElementById('cnm-complete-display-title').textContent = title;
        document.getElementById('cnm-complete-display-criterion').textContent = 'Done means: ' + criterionText;
        document.getElementById('cnm-complete-confirm-checkbox').checked = true;
        document.getElementById('cnm-complete-note').value = '';
        document.getElementById('cnm-complete-error').style.display = 'none';

        openDialog('cnm-modal-refocus-complete');
    });

    var btnCancelComplete = document.getElementById('cnm-btn-cancel-complete');
    if (btnCancelComplete) {
        btnCancelComplete.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-complete');
        });
    }

    var btnConfirmComplete = document.getElementById('cnm-btn-confirm-complete');
    if (btnConfirmComplete) {
        btnConfirmComplete.addEventListener('click', function() {
            var taskId = document.getElementById('cnm-complete-task-id').value;
            var taskDate = document.getElementById('cnm-complete-task-date').value;
            var confirmed = document.getElementById('cnm-complete-confirm-checkbox').checked;
            var note = document.getElementById('cnm-complete-note').value.trim();
            var errEl = document.getElementById('cnm-complete-error');

            if (!confirmed) {
                errEl.textContent = 'Please confirm that the completion condition was met.';
                errEl.style.display = 'block';
                return;
            }

            btnConfirmComplete.disabled = true;
            btnConfirmComplete.textContent = 'Recording...';
            errEl.style.display = 'none';

            fetch('/wp-json/cnm-dashboard/v1/plan/task/complete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    task_id: taskId,
                    date: taskDate,
                    confirmed_condition: true,
                    completion_note: note
                })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnConfirmComplete.disabled = false;
                btnConfirmComplete.textContent = 'Record Completion →';
                if (r.ok && r.data && r.data.success) {
                    closeDialog('cnm-modal-refocus-complete');
                    window.location.reload();
                } else {
                    errEl.textContent = (r.data && (r.data.message || r.data.error)) || 'Failed to record completion.';
                    errEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                btnConfirmComplete.disabled = false;
                btnConfirmComplete.textContent = 'Record Completion →';
                errEl.textContent = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            });
        });
    }

    // ------------------------------------------------------------------
    // 5. Reschedule Task Modal
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-reschedule-task');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;

        document.getElementById('cnm-resched-task-id').value = taskId;
        document.getElementById('cnm-resched-current-date').value = taskDate;
        document.getElementById('cnm-resched-target-date').value = todayStr;

        openDialog('cnm-modal-refocus-reschedule');
    });

    var btnCancelResched = document.getElementById('cnm-btn-cancel-resched');
    if (btnCancelResched) {
        btnCancelResched.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-reschedule');
        });
    }

    var btnConfirmResched = document.getElementById('cnm-btn-confirm-resched');
    if (btnConfirmResched) {
        btnConfirmResched.addEventListener('click', function() {
            var taskId = document.getElementById('cnm-resched-task-id').value;
            var curDate = document.getElementById('cnm-resched-current-date').value;
            var targetDate = document.getElementById('cnm-resched-target-date').value;

            if (!targetDate) return;

            btnConfirmResched.disabled = true;
            btnConfirmResched.textContent = 'Rescheduling...';

            fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    task_id: taskId,
                    current_date: curDate,
                    target_date: targetDate
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnConfirmResched.disabled = false;
                btnConfirmResched.textContent = 'Reschedule →';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-reschedule');
                    window.location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast(d.message || d.error || 'Failed to reschedule.', 'error');
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // 6. Cancel / Delete Task
    // ------------------------------------------------------------------
    document.addEventListener('click', async function(e) {
        var btn = e.target.closest('.cnm-btn-cancel-task, .cnm-btn-cancel-overdue');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;

        var cancelOk = window.CNMUI
            ? await window.CNMUI.confirm('Cancel this task?', {
                title: 'Cancel Task',
                confirmText: 'Cancel Task',
                cancelText: 'Keep Task',
                danger: true
            })
            : false;
        if (!cancelOk) return;

        fetch('/wp-json/cnm-dashboard/v1/plan/task/cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({ task_id: taskId, date: taskDate, action: 'cancel' })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
        });
    });

    // ------------------------------------------------------------------
    // 7. Overdue Tasks Actions: Move Single / Move All
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-move-overdue');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date');

        btn.disabled = true;
        btn.textContent = 'Moving...';

        fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                task_id: taskId,
                current_date: taskDate,
                target_date: todayStr
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
            else btn.disabled = false;
        });
    });

    var btnReschedAllOverdue = document.getElementById('cnm-btn-reschedule-all-overdue');
    if (btnReschedAllOverdue) {
        btnReschedAllOverdue.addEventListener('click', function() {
            var overdueRows = document.querySelectorAll('.cnm-overdue-item');
            if (!overdueRows.length) return;

            btnReschedAllOverdue.disabled = true;
            btnReschedAllOverdue.textContent = 'Moving all...';

            var promises = [];
            overdueRows.forEach(function(row) {
                var tId = row.getAttribute('data-task-id');
                var tDate = row.getAttribute('data-task-date');
                promises.push(
                    fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify({ task_id: tId, current_date: tDate, target_date: todayStr })
                    })
                );
            });

            Promise.all(promises).then(function() {
                window.location.reload();
            });
        });
    }

    // ------------------------------------------------------------------
    // 8. Quick "Adjust Today" Light-Day Action
    // ------------------------------------------------------------------
    async function handleAdjustToday() {
        var tmrw = new Date();
        tmrw.setDate(tmrw.getDate() + 1);
        var tmrwStr = tmrw.toISOString().slice(0, 10);

        var moveOk = window.CNMUI
            ? await window.CNMUI.confirm('Move uncompleted tasks from today to tomorrow (' + tmrwStr + ') to try a lighter schedule?', {
                title: 'Adjust Today’s Schedule',
                confirmText: 'Move to Tomorrow',
                cancelText: 'Cancel'
            })
            : false;
        if (!moveOk) return;

        fetch('/wp-json/cnm-dashboard/v1/today/reschedule-task', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                task_id: 'all_uncompleted',
                target_date: tmrwStr
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
            else if (window.CNMUI) window.CNMUI.toast(d.error || 'Failed to adjust schedule.', 'error');
        });
    }

    var btnAdjustToday = document.getElementById('cnm-btn-adjust-today');
    if (btnAdjustToday) btnAdjustToday.addEventListener('click', handleAdjustToday);
    var btnAdjustTodaySide = document.getElementById('cnm-btn-adjust-today-side');
    if (btnAdjustTodaySide) btnAdjustTodaySide.addEventListener('click', handleAdjustToday);

    // ------------------------------------------------------------------
    // 9. Day Column "+ Add task" Action in Week View
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-to-day');
        if (!btn) return;

        var targetDate = btn.getAttribute('data-date');
        document.getElementById('cnm-modal-task-title').textContent = 'Schedule Task for ' + targetDate;
        document.getElementById('cnm-task-edit-id').value = '';
        document.getElementById('cnm-task-form-title').value = '';
        document.getElementById('cnm-task-form-duration').value = '25';
        document.getElementById('cnm-task-form-date').value = targetDate;
        document.getElementById('cnm-task-form-criterion').value = 'Complete planned questions and review step explanations';
        document.getElementById('cnm-task-form-priority-link').value = '';
        openDialog('cnm-modal-refocus-task');
    });

    // ------------------------------------------------------------------
    // 10. Roadmap Actions
    // ------------------------------------------------------------------
    var btnEditRoadmapGoal = document.getElementById('cnm-btn-edit-roadmap-goal');
    if (btnEditRoadmapGoal) {
        btnEditRoadmapGoal.addEventListener('click', function() {
            openDialog('cnm-modal-refocus-roadmap');
        });
    }
    var btnCancelRoadmap = document.getElementById('cnm-btn-cancel-roadmap');
    if (btnCancelRoadmap) {
        btnCancelRoadmap.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-roadmap');
        });
    }
    var btnSaveRoadmap = document.getElementById('cnm-btn-save-roadmap');
    if (btnSaveRoadmap) {
        btnSaveRoadmap.addEventListener('click', function() {
            var goal = document.getElementById('cnm-roadmap-form-goal').value.trim();
            var horizon = document.getElementById('cnm-roadmap-form-horizon').value.trim();

            btnSaveRoadmap.disabled = true;
            btnSaveRoadmap.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/plan/roadmap/save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ goal: goal, horizon: horizon })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnSaveRoadmap.disabled = false;
                btnSaveRoadmap.textContent = 'Save Roadmap';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-roadmap');
                    window.location.reload();
                }
            });
        });
    }

    // Create task from priority button
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-create-task-from-priority');
        if (!btn) return;

        var pId = btn.getAttribute('data-priority-id');
        var pTitle = btn.getAttribute('data-priority-title');
        var pOutcome = btn.getAttribute('data-priority-outcome');

        document.getElementById('cnm-modal-task-title').textContent = 'Create Task for ' + pTitle;
        document.getElementById('cnm-task-edit-id').value = '';
        document.getElementById('cnm-task-form-title').value = pTitle + ' - Practice Session';
        document.getElementById('cnm-task-form-duration').value = '45';
        document.getElementById('cnm-task-form-date').value = todayStr;
        document.getElementById('cnm-task-form-criterion').value = pOutcome || 'Complete focused problem solving';
        document.getElementById('cnm-task-form-priority-link').value = pId;

        openDialog('cnm-modal-refocus-task');
    });

    // ------------------------------------------------------------------
    // 11. Weekly Review Actions (Save Draft, Deliberate Mentor Share & Add Suggested Action)
    //     Preserves original action_id AND payload across unresolved network/server retries.
    // ------------------------------------------------------------------
    var MENTOR_PENDING_STORE_KEY = 'cnm_mentor_student_pending:' + studentId;
    var mentorPendingMem = {};

    function mentorPendingReadAll() {
        var map = {};
        try {
            var raw = sessionStorage.getItem(MENTOR_PENDING_STORE_KEY);
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') map = parsed;
            }
        } catch (e) {}
        Object.keys(mentorPendingMem).forEach(function(k) { map[k] = mentorPendingMem[k]; });
        return map;
    }

    function mentorPendingWriteAll(map) {
        mentorPendingMem = map;
        try {
            sessionStorage.setItem(MENTOR_PENDING_STORE_KEY, JSON.stringify(map));
        } catch (e) {}
    }

    function mentorPendingGet(op, scopeKey) {
        var all = mentorPendingReadAll();
        return all[op + ':' + scopeKey] || null;
    }

    function mentorPendingEnsure(op, scopeKey, payload) {
        var k = op + ':' + scopeKey;
        var all = mentorPendingReadAll();
        if (all[k] && all[k].actionId && all[k].payload) {
            return all[k];
        }
        var entry = {
            actionId: op + '_' + studentId + '_' + String(scopeKey).replace(/[^a-zA-Z0-9_-]/g, '') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
            payload: JSON.parse(JSON.stringify(payload))
        };
        all[k] = entry;
        mentorPendingWriteAll(all);
        return entry;
    }

    function mentorPendingClear(op, scopeKey) {
        var k = op + ':' + scopeKey;
        var all = mentorPendingReadAll();
        delete all[k];
        delete mentorPendingMem[k];
        mentorPendingWriteAll(all);
    }

    function collectReviewDraftPayload() {
        var whatWorked = document.getElementById('cnm-review-worked').value.trim();
        var whatGotInWay = document.getElementById('cnm-review-obstacles').value.trim();
        var adj1 = document.getElementById('cnm-review-adj-0').value.trim();
        var adj2 = document.getElementById('cnm-review-adj-1').value.trim();
        var adj3 = document.getElementById('cnm-review-adj-2').value.trim();
        var mentorQ = document.getElementById('cnm-review-mentor-q').value.trim();
        var adjs = [];
        if (adj1) adjs.push(adj1);
        if (adj2) adjs.push(adj2);
        if (adj3) adjs.push(adj3);
        return {
            week_key: activeWeek,
            what_worked: whatWorked,
            what_got_in_way: whatGotInWay,
            adjustments: adjs,
            mentor_question: mentorQ
        };
    }

    function setReviewInputsLocked(locked, frozenPayload) {
        var ids = ['cnm-review-worked', 'cnm-review-obstacles', 'cnm-review-adj-0', 'cnm-review-adj-1', 'cnm-review-adj-2', 'cnm-review-mentor-q'];
        if (frozenPayload) {
            var w = document.getElementById('cnm-review-worked');
            var o = document.getElementById('cnm-review-obstacles');
            var q = document.getElementById('cnm-review-mentor-q');
            if (w) w.value = frozenPayload.what_worked || '';
            if (o) o.value = frozenPayload.what_got_in_way || '';
            if (q) q.value = frozenPayload.mentor_question || '';
            var fa = frozenPayload.adjustments || [];
            for (var i = 0; i < 3; i++) {
                var aEl = document.getElementById('cnm-review-adj-' + i);
                if (aEl) aEl.value = fa[i] || '';
            }
        }
        ids.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.readOnly = !!locked;
        });
        var btnDraft = document.getElementById('cnm-btn-save-review-draft');
        if (btnDraft) btnDraft.disabled = !!locked;
        var btnDiscard = document.getElementById('cnm-btn-discard-pending-share');
        if (btnDiscard) btnDiscard.style.display = locked ? 'inline-block' : 'none';
    }

    function showReviewShareError(msg) {
        var errEl = document.getElementById('cnm-review-share-error');
        if (!errEl) return;
        if (!msg) {
            errEl.style.display = 'none';
            errEl.textContent = '';
            return;
        }
        errEl.textContent = msg;
        errEl.style.display = 'block';
    }

    // Restore unresolved share retry state on load if present
    (function restorePendingShareState() {
        var pendingShare = mentorPendingGet('share', activeWeek);
        var btnShare = document.getElementById('cnm-btn-share-with-mentor');
        if (pendingShare && pendingShare.actionId && pendingShare.payload && btnShare) {
            setReviewInputsLocked(true, pendingShare.payload);
            btnShare.textContent = '↻ Retry Sharing Review';
            showReviewShareError('Unresolved share request preserved. Click "Retry Sharing Review" to resend your exact original submission without duplicates, or "Discard Pending Retry" to unlock editing.');
        }
    })();

    var btnDiscardPendingShare = document.getElementById('cnm-btn-discard-pending-share');
    if (btnDiscardPendingShare) {
        btnDiscardPendingShare.addEventListener('click', function() {
            mentorPendingClear('share', activeWeek);
            setReviewInputsLocked(false, null);
            showReviewShareError('');
            var btnShare = document.getElementById('cnm-btn-share-with-mentor');
            if (btnShare) {
                var mName = btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor';
                btnShare.textContent = 'Share Review with ' + mName;
                btnShare.disabled = false;
            }
        });
    }

    function saveReview() {
        if (mentorPendingGet('share', activeWeek)) {
            showReviewShareError('Please finish or discard your pending mentor share retry before saving new draft edits.');
            return;
        }
        var payload = collectReviewDraftPayload();
        var msgEl = document.getElementById('cnm-review-save-msg');
        var btnDraft = document.getElementById('cnm-btn-save-review-draft');
        if (btnDraft) btnDraft.disabled = true;
        showReviewShareError('');

        fetch('/wp-json/cnm-dashboard/v1/plan/review/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (btnDraft) btnDraft.disabled = false;
            if (d.success) {
                if (msgEl) {
                    msgEl.textContent = '✓ Review draft saved.';
                    msgEl.style.display = 'inline';
                    setTimeout(function() { msgEl.style.display = 'none'; }, 3000);
                }
                window.location.reload();
            } else {
                showReviewShareError(d.message || d.error || 'Failed to save review draft.');
            }
        })
        .catch(function() {
            if (btnDraft) btnDraft.disabled = false;
            showReviewShareError('Network error while saving review draft. Your typed text is still on screen.');
        });
    }

    var btnSaveReviewDraft = document.getElementById('cnm-btn-save-review-draft');
    if (btnSaveReviewDraft) {
        btnSaveReviewDraft.addEventListener('click', function() { saveReview(); });
    }

    function shareReviewWithMentor() {
        var btnShare = document.getElementById('cnm-btn-share-with-mentor');
        if (!btnShare || btnShare.disabled) return;

        var existingPending = mentorPendingGet('share', activeWeek);
        var basePayload = (existingPending && existingPending.payload) ? existingPending.payload : collectReviewDraftPayload();
        var pending = mentorPendingEnsure('share', activeWeek, basePayload);
        var lockedPayload = pending.payload;

        setReviewInputsLocked(true, lockedPayload);
        btnShare.disabled = true;
        btnShare.textContent = 'Sharing with Mentor...';
        showReviewShareError('');

        var reqBody = {
            action_id: pending.actionId,
            week_key: lockedPayload.week_key,
            what_worked: lockedPayload.what_worked,
            what_got_in_way: lockedPayload.what_got_in_way,
            adjustments: lockedPayload.adjustments,
            mentor_question: lockedPayload.mentor_question
        };

        fetch('/wp-json/cnm-dashboard/v1/mentoring/reviews/share', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(reqBody)
        })
        .then(function(res) {
            return res.json().then(function(data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        })
        .then(function(r) {
            var d = r.data || {};
            if (r.ok && d.success && d.status === 'shared' && d.retrievable_by_mentor === true && d.shared_review) {
                // Authoritative confirmation: persisted AND retrievable by assigned mentor
                mentorPendingClear('share', activeWeek);
                setReviewInputsLocked(false, null);
                btnShare.disabled = false;

                var mName = (d.assigned_mentor && d.assigned_mentor.mentor_name) ? d.assigned_mentor.mentor_name : (btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor');
                var ver = d.shared_review.share_version || 1;
                var badge = document.getElementById('cnm-review-status-badge');
                if (badge) {
                    badge.setAttribute('data-review-status', 'shared');
                    badge.style.background = 'rgba(82, 196, 26, 0.16)';
                    badge.style.color = 'var(--green)';
                    badge.style.border = '1px solid rgba(82, 196, 26, 0.4)';
                    badge.textContent = 'Shared \u00b7 Version #' + ver + ' (Retrievable by ' + mName + ')';
                }
                var unsharedBadge = document.getElementById('cnm-review-unshared-changes-badge');
                if (unsharedBadge) unsharedBadge.style.display = 'none';

                btnShare.textContent = 'Re-share Snapshot with ' + mName;
                var msgEl = document.getElementById('cnm-review-save-msg');
                if (msgEl) {
                    msgEl.textContent = '\u2713 Shared Version #' + ver + ' \u2014 retrievable by ' + mName + '.';
                    msgEl.style.display = 'inline';
                }
                return;
            }

            btnShare.disabled = false;
            if (r.status >= 400 && r.status < 500) {
                // Authoritative validation / missing-assignment / conflict rejection: unlock inputs and keep honest Draft state
                mentorPendingClear('share', activeWeek);
                setReviewInputsLocked(false, null);
                var mName4 = btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor';
                btnShare.textContent = 'Share Review with ' + mName4;
                showReviewShareError(d.message || d.error || 'Review could not be shared.');
            } else {
                btnShare.textContent = '↻ Retry Sharing Review';
                showReviewShareError((d.message || 'Server did not confirm sharing.') + ' Your review is NOT marked Shared yet; original submission is locked for safe retry.');
            }
        })
        .catch(function() {
            btnShare.disabled = false;
            btnShare.textContent = '↻ Retry Sharing Review';
            showReviewShareError('Network error: sharing was not confirmed. Your review is NOT marked Shared yet; click "Retry Sharing Review" to resend the preserved submission.');
        });
    }

    var btnShareWithMentor = document.getElementById('cnm-btn-share-with-mentor');
    if (btnShareWithMentor) {
        btnShareWithMentor.addEventListener('click', function() { shareReviewWithMentor(); });
    }

    // Student deliberately adds mentor's suggested next action to canonical planner (idempotent, no duplicates)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-mentor-suggestion');
        if (!btn || btn.disabled || btn.getAttribute('data-added') === '1') return;

        var feedbackId = parseInt(btn.getAttribute('data-feedback-id'), 10) || 0;
        if (!feedbackId) return;

        var card = btn.closest('.cnm-mentor-feedback-item');
        var errBox = card ? card.querySelector('.cnm-mentor-add-error') : null;
        if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }

        var defaultTargetDate = btn.getAttribute('data-target-date') || todayStr;
        var pending = mentorPendingEnsure('add_plan', feedbackId, { target_date: defaultTargetDate });
        var lockedDate = (pending.payload && pending.payload.target_date) ? pending.payload.target_date : defaultTargetDate;

        btn.disabled = true;
        btn.textContent = 'Scheduling in Planner...';

        fetch('/wp-json/cnm-dashboard/v1/mentoring/suggestions/' + feedbackId + '/add-to-plan', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                action_id: pending.actionId,
                target_date: lockedDate
            })
        })
        .then(function(res) {
            return res.json().then(function(data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        })
        .then(function(r) {
            var d = r.data || {};
            if (r.ok && d.success && d.task) {
                mentorPendingClear('add_plan', feedbackId);
                btn.setAttribute('data-added', '1');
                btn.classList.remove('primary');
                btn.disabled = true;
                btn.textContent = '\u2713 Added to Planner (' + (d.task.scheduled_date || lockedDate) + ')';
                try { sessionStorage.setItem('cnm_refocus_restore_subtab', 'review'); } catch (ex) {}
                window.location.reload();
                return;
            }

            btn.disabled = false;
            if (r.status >= 400 && r.status < 500) {
                mentorPendingClear('add_plan', feedbackId);
                btn.textContent = '+ Add Suggested Action to Plan';
                if (errBox) {
                    errBox.textContent = d.message || d.error || 'Could not add action to planner.';
                    errBox.style.display = 'block';
                }
            } else {
                btn.textContent = '↻ Retry Adding to Plan';
                if (errBox) {
                    errBox.textContent = (d.message || 'Server error while scheduling.') + ' Retry will reuse your preserved request without creating duplicate tasks.';
                    errBox.style.display = 'block';
                }
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.textContent = '↻ Retry Adding to Plan';
            if (errBox) {
                errBox.textContent = 'Network error: task confirmation was not received. Click "Retry Adding to Plan" — duplicate tasks will never be created.';
                errBox.style.display = 'block';
            }
        });
    });

    // ------------------------------------------------------------------
    // 12. Availability Modal Actions
    // ------------------------------------------------------------------
    var btnOpenAvail = document.getElementById('cnm-btn-open-availability');
    if (btnOpenAvail) {
        btnOpenAvail.addEventListener('click', function() {
            openDialog('cnm-modal-refocus-availability');
        });
    }
    var btnCancelAvail = document.getElementById('cnm-btn-cancel-avail');
    if (btnCancelAvail) {
        btnCancelAvail.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-availability');
        });
    }
    var btnSaveAvail = document.getElementById('cnm-btn-save-avail');
    if (btnSaveAvail) {
        btnSaveAvail.addEventListener('click', function() {
            var h = parseFloat(document.getElementById('cnm-avail-weekly-hours').value) || 28.5;
            btnSaveAvail.disabled = true;
            btnSaveAvail.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/plan/availability/save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ weekly_availability_hours: h })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnSaveAvail.disabled = false;
                btnSaveAvail.textContent = 'Save Availability';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-availability');
                    window.location.reload();
                }
            });
        });
    }
})();
});



/* --- Source: daily-missions.php --- */
cnmRefocusWidgetReady(function () {
const wrapper = document.getElementById('refocusMissionsWrapper');
var dmBootEl = document.getElementById('cnmDmWidgetBootData');
    if (!wrapper || !dmBootEl) return;
    var dmBoot = {};
    try { dmBoot = JSON.parse(dmBootEl.textContent || '{}') || {}; } catch (e) { dmBoot = {}; }

const studentId = wrapper.getAttribute('data-student-id');

function getCnmKolkataNow() {
    try {
        const kolkataStr = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Kolkata',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
        }).format(new Date());
        const [datePart, timePart] = kolkataStr.split(', ');
        const [year, month, day] = (datePart || '').split('-').map(Number);
        const [hour, minute] = (timePart || '').split(':').map(Number);
        const d = new Date(Date.UTC(year, month - 1, day, 12, 0, 0));
        const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        return {
            isoDate: datePart,
            dayName: dayNames[d.getUTCDay()],
            hour: hour || 0,
            minute: minute || 0
        };
    } catch(e) {
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        const dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        return {
            isoDate: `${year}-${month}-${day}`,
            dayName: dayNames[now.getDay()],
            hour: now.getHours(),
            minute: now.getMinutes()
        };
    }
}

function getTodayDateStr() {
    return getCnmKolkataNow().isoDate || wrapper.getAttribute('data-today-date');
}

const toolManager = typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('power_planner', 'default', studentId) : null;
let allPlannerMap = dmBoot.allPlannerMap || {};
if (!allPlannerMap || Array.isArray(allPlannerMap)) {
    allPlannerMap = {};
}
let currentPlannerRevision = Number(dmBoot.revision || 0);

// Restore locally cached checklist ticks if present (partitioned by student ID and date)
try {
    const todayDateStr = getTodayDateStr();
    const localChecklist = JSON.parse(localStorage.getItem('cnm_daily_checklist_' + studentId + '_' + todayDateStr) || '{}');
    if (localChecklist && Object.keys(localChecklist).length > 0) {
        if (!allPlannerMap[todayDateStr]) allPlannerMap[todayDateStr] = { blocks: [] };
        if (!allPlannerMap[todayDateStr].checklist) allPlannerMap[todayDateStr].checklist = {};
        Object.assign(allPlannerMap[todayDateStr].checklist, localChecklist);
    }
} catch(e) {}

function savePlannerState(previousPlannerMap) {
    if (Array.isArray(allPlannerMap)) allPlannerMap = {};
    const todayDateStr = getTodayDateStr();

    // Persist checklist ticks synchronously in localStorage partitioned by student ID
    if (allPlannerMap[todayDateStr] && allPlannerMap[todayDateStr].checklist) {
        try {
            localStorage.setItem('cnm_daily_checklist_' + studentId + '_' + todayDateStr, JSON.stringify(allPlannerMap[todayDateStr].checklist));
        } catch(e) {}
    }

    const payloadData = {
        schemaVersion: 1,
        planner: allPlannerMap,
        revision: currentPlannerRevision,
        expected_revision: currentPlannerRevision,
        updated_at: new Date().toISOString()
    };

    const nonce = (typeof wpApiSettings !== 'undefined' && wpApiSettings.nonce) ? wpApiSettings.nonce : (dmBoot.restNonce || '');

    fetch('/wp-json/cnm-dashboard/v1/tools/state', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': nonce
        },
        body: JSON.stringify({
            tool_type: 'power_planner',
            tool_key: 'default',
            student_id: studentId,
            data: payloadData,
            expected_revision: currentPlannerRevision,
            status: 'active',
            progress: 0
        })
    })
    .then(res => {
        if (res.status === 409) {
            return res.json().then(conflictData => {
                try {
                    localStorage.setItem('cnm_missions_conflict_recovery_' + studentId, JSON.stringify({
                        saved_at: new Date().toISOString(),
                        expected_revision: currentPlannerRevision,
                        server_revision: conflictData.current_revision,
                        planner: allPlannerMap
                    }));
                } catch(e) {}
                const conflictErr = new Error(conflictData.message || conflictData.error || 'Conflict: A newer plan version exists.');
                conflictErr.isConflict = true;
                conflictErr.conflictData = conflictData;
                throw conflictErr;
            });
        }
        if (!res.ok) {
            return res.json().then(errData => {
                throw new Error(errData.message || errData.error || ('Server returned HTTP ' + res.status));
            }).catch(e => {
                if (e.isConflict) throw e;
                throw new Error('Save failed (HTTP ' + res.status + ')');
            });
        }
        return res.json();
    })
    .then(saveRes => {
        if (saveRes && typeof saveRes.revision !== 'undefined') {
            currentPlannerRevision = saveRes.revision;
        }
        if (saveRes && saveRes.data && saveRes.data.planner) {
            allPlannerMap = saveRes.data.planner;
        }

        // ONLY after confirmed successful persistence:
        if (toolManager && typeof toolManager.showSavedIndicator === 'function') {
            toolManager.showSavedIndicator();
        }

        window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
            detail: {
                planner: allPlannerMap,
                revision: currentPlannerRevision,
                next_best_action: (saveRes && saveRes.next_best_action) ? saveRes.next_best_action : null
            }
        }));
    })
    .catch(err => {
        console.error('[Daily Missions Sync Error]', err);
        if (err.isConflict) {
            if (toolManager && typeof toolManager.showRestoredBanner === 'function') {
                toolManager.showRestoredBanner('Plan update detected: Your checklist completion is saved in local recovery. Please reload.');
            }
            return;
        }
        if (toolManager && typeof toolManager._enqueueOffline === 'function') {
            toolManager._enqueueOffline('power_planner', 'default', payloadData, 'active', 0);
            if (typeof toolManager.showRestoredBanner === 'function') {
                toolManager.showRestoredBanner('Saved offline. Changes will sync when online.');
            }
        } else {
            if (previousPlannerMap) {
                allPlannerMap = previousPlannerMap;
                renderDailyMissionsUI();
            }
            if (window.CNMUI) window.CNMUI.toast('Failed to save study mission: ' + (err.message || 'Please try again.'), 'error');
        }
    });
}

// Dynamic In-Place UI Re-rendering (Zero Page Refresh & Safe DOM Creation)
function renderDailyMissionsUI() {
    const todayDateStr = getTodayDateStr();
    const dateObj = allPlannerMap[todayDateStr] || { blocks: [] };
    const rawBlocks = Array.isArray(dateObj.blocks) ? dateObj.blocks : [];
    const seenIds = {};
    const blocks = [];
    rawBlocks.forEach((rb, rIdx) => {
        if (!rb || typeof rb !== 'object') return;
        const st = String(rb.status || '').trim().toLowerCase();
        if (st === 'cancelled') return;
        const bid = rb.id ? String(rb.id) : ('legacy_' + todayDateStr + '_' + rIdx);
        if (seenIds[bid]) return;
        seenIds[bid] = true;
        blocks.push(rb);
    });
    const checklistState = dateObj.checklist || {};

    let completedCount = 0;
    let todayPlannedMins = 0;
    let todayCompletedMins = 0;
    let hasRevision = false;
    let hasTest = false;
    let hasNotes = false;

    const subjectAggregator = {};

    blocks.forEach(b => {
        const parsedDur = (b.duration !== undefined && b.duration !== null && b.duration !== '' && !isNaN(Number(b.duration)) && Number(b.duration) > 0)
            ? parseInt(b.duration, 10)
            : 0;
        const dur = parsedDur;
        todayPlannedMins += dur;
        const stLow = String(b.status || '').trim().toLowerCase();
        const isDone = (stLow === 'completed' || stLow === 'done' || stLow === 'complete' || !!b.is_completed);
        const ttLower = (b.task_type || '').toLowerCase();
        const subj = b.subject || 'General';

        if (!subjectAggregator[subj]) {
            subjectAggregator[subj] = { planned_mins: 0, completed_mins: 0 };
        }
        subjectAggregator[subj].planned_mins += dur;

        if (isDone) {
            completedCount++;
            todayCompletedMins += dur;
            subjectAggregator[subj].completed_mins += dur;

            if (ttLower.includes('revision')) hasRevision = true;
            if (ttLower.includes('mock') || ttLower.includes('test') || ttLower.includes('pyq')) hasTest = true;
            if (b.notes && b.notes.trim()) hasNotes = true;
        }
    });

    const totalMissions = blocks.length;
    const remainingMissions = Math.max(0, totalMissions - completedCount);
    const missionsPct = (totalMissions > 0) ? Math.round((completedCount / totalMissions) * 100) : 0;
    const hoursPct = (todayPlannedMins > 0) ? Math.round((todayCompletedMins / todayPlannedMins) * 100) : 0;

    // Update Progress Card UI (scoped to wrapper)
    const compTextEl = wrapper.querySelector('#progressCompletedText');
    const compPctEl = wrapper.querySelector('#progressPctText');
    const compBarEl = wrapper.querySelector('#progressBarFill');
    const queueBadge = wrapper.querySelector('#queueBadgeText');

    if (compTextEl) {
        compTextEl.textContent = '';
        const compPrefix = document.createTextNode('Completed: ');
        compTextEl.appendChild(compPrefix);

        const strongCount = document.createElement('strong');
        strongCount.style.color = 'var(--primary-gold)';
        strongCount.textContent = `${completedCount} / ${totalMissions} Missions`;
        compTextEl.appendChild(strongCount);

        const sep = document.createTextNode(' • ');
        compTextEl.appendChild(sep);

        const statusSpan = document.createElement('span');
        if (totalMissions === 0) {
            statusSpan.style.color = 'var(--text-muted)';
            statusSpan.style.fontWeight = '700';
            statusSpan.textContent = 'No missions planned';
        } else if (remainingMissions > 0) {
            statusSpan.style.color = '#f59e0b';
            statusSpan.style.fontWeight = '700';
            statusSpan.textContent = `${remainingMissions} Remaining`;
        } else {
            statusSpan.style.color = '#10b981';
            statusSpan.style.fontWeight = '700';
            statusSpan.textContent = 'All Missions Complete! 🎉';
        }
        compTextEl.appendChild(statusSpan);
    }
    if (compPctEl) compPctEl.textContent = missionsPct + '%';
    if (compBarEl) compBarEl.style.width = missionsPct + '%';
    if (queueBadge) queueBadge.textContent = `${completedCount} / ${totalMissions} Finished`;

    // Update Missions Queue Container using safe DOM elements
    const queueContainer = wrapper.querySelector('#missionsListContainer');
    if (queueContainer) {
        queueContainer.textContent = '';
        if (totalMissions === 0) {
            const emptyWrap = document.createElement('div');
            emptyWrap.style.cssText = 'padding: 40px 20px; text-align: center; color: var(--text-muted); background: rgba(0,0,0,0.2); border-radius: 12px; border: 1px dashed rgba(255,255,255,0.1);';

            const p1 = document.createElement('p');
            p1.style.cssText = 'margin: 0; font-size: 14px; font-weight: 800; color: var(--text-secondary);';
            p1.textContent = 'No Study Missions Scheduled for Today';
            emptyWrap.appendChild(p1);

            const p2 = document.createElement('p');
            p2.style.cssText = 'margin: 6px 0 14px 0; font-size: 12px;';
            p2.textContent = "Add study blocks in the Weekly Power Planner to populate today's mission queue.";
            emptyWrap.appendChild(p2);

            const link = document.createElement('a');
            link.href = '/dashboard#refocus-planner';
            link.className = 'cnm-btn-theme-gold';
            link.style.cssText = 'display: inline-block; padding: 8px 18px; font-size: 12px; text-decoration: none; border-radius: 6px;';
            link.textContent = '+ Open Power Planner';
            emptyWrap.appendChild(link);

            queueContainer.appendChild(emptyWrap);
        } else {
            blocks.forEach((m, idx) => {
                const isDone = (m.status === 'Completed' || !!m.is_completed);
                const isInProg = (!isDone && (m.status === 'In Progress' || m.status === 'Started'));
                let subjColor = '#3B82F6';
                if (m.subject === 'Chemistry') subjColor = '#10B981';
                if (m.subject === 'Mathematics' || m.subject === 'Biology') subjColor = '#8B5CF6';

                const prioColor = (m.priority === 'High') ? '#EF4444' : ((m.priority === 'Medium') ? '#F59E0B' : '#06B6D4');

                const card = document.createElement('div');
                card.className = 'cnm-mission-card' + (isDone ? ' completed' : '');
                card.style.cssText = 'border-left: 4px solid ' + subjColor + '; background: rgba(255,255,255,0.02); border-radius: 10px; padding: 14px 18px; border-top: 1px solid rgba(255,255,255,0.06); border-right: 1px solid rgba(255,255,255,0.06); border-bottom: 1px solid rgba(255,255,255,0.06);';
                card.setAttribute('data-mission-id', m.id);

                const flexRow = document.createElement('div');
                flexRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;';

                const leftCol = document.createElement('div');
                leftCol.style.cssText = 'display: flex; align-items: flex-start; gap: 12px; flex: 1; min-width: 220px;';

                const numBadge = document.createElement('div');
                numBadge.style.cssText = 'width: 32px; height: 32px; border-radius: 8px; background: ' + subjColor + '20; color: ' + subjColor + '; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 900; flex-shrink: 0; margin-top: 2px;';
                numBadge.textContent = '#' + (idx + 1);
                leftCol.appendChild(numBadge);

                const detailsCol = document.createElement('div');

                const badgeRow = document.createElement('div');
                badgeRow.style.cssText = 'display: flex; align-items: center; gap: 8px; margin-bottom: 4px; flex-wrap: wrap;';

                const sBadge = document.createElement('span');
                sBadge.className = 'cnm-badge-gold';
                sBadge.style.cssText = 'font-size: 10px; padding: 2px 7px;';
                sBadge.textContent = m.subject || 'General';
                badgeRow.appendChild(sBadge);

                const ttSpan = document.createElement('span');
                ttSpan.style.cssText = 'font-size: 11px; font-weight: 700; color: ' + subjColor + ';';
                ttSpan.textContent = m.task_type || 'Theory';
                badgeRow.appendChild(ttSpan);

                const prioSpan = document.createElement('span');
                prioSpan.style.cssText = 'font-size: 9.5px; font-weight: 800; color: ' + prioColor + '; background: ' + prioColor + '15; padding: 2px 6px; border-radius: 4px;';
                prioSpan.textContent = (m.priority || 'Medium') + ' Priority';
                badgeRow.appendChild(prioSpan);

                if (m.review_item_uid) {
                    const revBadge = document.createElement('span');
                    revBadge.className = 'cnm-badge-gold';
                    revBadge.style.cssText = 'font-size: 10px; padding: 2px 7px; background: rgba(212, 175, 55, 0.2); color: #FDE047; border: 1px solid rgba(212, 175, 55, 0.4);';
                    revBadge.textContent = '🔁 Review';
                    revBadge.title = 'Linked to Review Queue concept';
                    badgeRow.appendChild(revBadge);
                }

                if (m.is_autopsy_task || m.autopsy_entry_uid) {
                    const autBadge = document.createElement('span');
                    autBadge.className = 'cnm-badge-purple';
                    autBadge.style.cssText = 'font-size: 10px; padding: 2px 7px; background: rgba(168, 85, 247, 0.2); color: #C084FC; border: 1px solid rgba(168, 85, 247, 0.4);';
                    autBadge.textContent = '🔍 Autopsy Task';
                    autBadge.title = 'Targeted corrective task linked to Mock Autopsy mistake';
                    badgeRow.appendChild(autBadge);
                }

                detailsCol.appendChild(badgeRow);

                const titleH4 = document.createElement('h4');
                titleH4.style.cssText = 'font-size: 15px; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0;' + (isDone ? ' text-decoration: line-through; opacity: 0.6;' : '');
                titleH4.textContent = m.title || m.chapter || m.subject || 'Planned Study Mission';
                detailsCol.appendChild(titleH4);

                const metaRow = document.createElement('div');
                metaRow.style.cssText = 'display: flex; gap: 14px; font-size: 11.5px; color: var(--text-secondary); flex-wrap: wrap;';

                const durSpan = document.createElement('span');
                const hasExplicitJsDur = (m.duration !== undefined && m.duration !== null && m.duration !== '' && !isNaN(Number(m.duration)) && Number(m.duration) > 0);
                durSpan.textContent = '⏱️ Duration: ' + (hasExplicitJsDur ? (parseInt(m.duration, 10) + ' mins') : 'Duration not set');
                metaRow.appendChild(durSpan);

                const statusWrap = document.createElement('span');
                statusWrap.textContent = 'Status: ';
                const stStrong = document.createElement('strong');
                stStrong.style.color = isDone ? '#10b981' : (isInProg ? '#60a5fa' : '#f59e0b');
                if (isDone && (m.is_autopsy_task || m.autopsy_entry_uid)) {
                    stStrong.textContent = 'Corrective task completed';
                    stStrong.title = 'Corrective task completed (not mistake resolved)';
                } else {
                    stStrong.textContent = m.status || (isDone ? 'Completed' : 'Not Started');
                }
                statusWrap.appendChild(stStrong);
                metaRow.appendChild(statusWrap);

                detailsCol.appendChild(metaRow);

                if (m.notes && m.notes.trim()) {
                    const notesDiv = document.createElement('div');
                    notesDiv.style.cssText = 'font-size: 11px; color: var(--text-muted); font-style: italic; margin-top: 4px; background: rgba(0,0,0,0.25); padding: 4px 8px; border-radius: 4px; border-left: 2px solid var(--border-color);';
                    notesDiv.textContent = '📝 ' + m.notes;
                    detailsCol.appendChild(notesDiv);
                }

                leftCol.appendChild(detailsCol);
                flexRow.appendChild(leftCol);

                const rightCol = document.createElement('div');
                rightCol.style.cssText = 'display: flex; align-items: center; gap: 8px; flex-shrink: 0;';

                if (m.review_item_uid && isDone) {
                    const revLink = document.createElement('a');
                    revLink.href = (dmBoot.weeklyPlannerUrl || '/dashboard/refocus/weekly-planner/') + '?review_item_uid=' + encodeURIComponent(m.review_item_uid);
                    revLink.className = 'cnm-btn';
                    revLink.style.cssText = 'background: rgba(212, 175, 55, 0.15); color: var(--primary-gold); border: 1px solid rgba(212, 175, 55, 0.35); font-size: 11px; font-weight: 700; padding: 7px 12px; border-radius: 8px; text-decoration: none; display: flex; align-items: center; gap: 4px;';
                    revLink.title = 'Completing this task does not automatically count as recall. Record your recall outcome in Review Queue.';
                    revLink.innerHTML = '<span>⚡</span> Record Recall';
                    rightCol.appendChild(revLink);
                }

                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'cnm-btn cnm-mission-toggle-btn';
                toggleBtn.setAttribute('data-mission-id', m.id);
                toggleBtn.style.cssText = 'background: ' + (isDone ? 'rgba(16, 185, 129, 0.2)' : (isInProg ? 'rgba(59, 130, 246, 0.25)' : subjColor)) + '; color: ' + (isDone ? '#34D399' : '#ffffff') + '; border: 1px solid ' + (isDone ? 'rgba(16, 185, 129, 0.4)' : 'rgba(255,255,255,0.15)') + '; font-weight: 800; padding: 8px 20px; font-size: 12px; border-radius: 8px; cursor: pointer;';
                toggleBtn.textContent = isDone ? 'COMPLETED' : (isInProg ? 'IN PROGRESS' : 'START MISSION');

                toggleBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const mIdx = blocks.findIndex(b => b.id === m.id);
                    if (mIdx !== -1) {
                        const prev = JSON.parse(JSON.stringify(allPlannerMap));
                        const currentStatus = blocks[mIdx].status || 'Not Started';
                        if (currentStatus === 'Not Started') {
                            blocks[mIdx].status = 'In Progress';
                            blocks[mIdx].is_completed = false;
                        } else if (currentStatus === 'In Progress') {
                            blocks[mIdx].status = 'Completed';
                            blocks[mIdx].is_completed = true;
                        } else {
                            blocks[mIdx].status = 'Not Started';
                            blocks[mIdx].is_completed = false;
                        }
                        renderDailyMissionsUI();
                        savePlannerState(prev);
                    }
                });

                rightCol.appendChild(toggleBtn);
                flexRow.appendChild(rightCol);
                card.appendChild(flexRow);
                queueContainer.appendChild(card);
            });
        }
    }

    // Update Interactive Checkboxes
    const chkMissions = wrapper.querySelector('#chkMissions');
    const chkRevision = wrapper.querySelector('#chkRevision');
    const chkTest = wrapper.querySelector('#chkTest');
    const chkNotes = wrapper.querySelector('#chkNotes');

    if (chkMissions) chkMissions.checked = (checklistState.missions !== undefined) ? checklistState.missions : (totalMissions > 0 && completedCount === totalMissions);
    if (chkRevision) chkRevision.checked = (checklistState.revision !== undefined) ? checklistState.revision : hasRevision;
    if (chkTest) chkTest.checked = (checklistState.test !== undefined) ? checklistState.test : hasTest;
    if (chkNotes) chkNotes.checked = (checklistState.notes !== undefined) ? checklistState.notes : hasNotes;

    // Update Hours Gauge UI
    const hrsCircle = wrapper.querySelector('#hrsGaugeCircle');
    const hrsPctText = wrapper.querySelector('#hrsGaugePctText');
    const hrsPlanned = wrapper.querySelector('#hrsPlannedText');
    const hrsComp = wrapper.querySelector('#hrsCompletedText');
    const hrsRem = wrapper.querySelector('#hrsRemainingText');

    if (hrsCircle) hrsCircle.setAttribute('stroke-dashoffset', 213 - (213 * hoursPct / 100));
    if (hrsPctText) hrsPctText.textContent = hoursPct + '%';
    if (hrsPlanned) hrsPlanned.textContent = (todayPlannedMins / 60).toFixed(1) + 'h';
    if (hrsComp) hrsComp.textContent = (todayCompletedMins / 60).toFixed(1) + 'h';
    if (hrsRem) hrsRem.textContent = (Math.max(0, todayPlannedMins - todayCompletedMins) / 60).toFixed(1) + 'h';

    // Update Subject Wise Breakdown UI using safe DOM elements
    const subjWrap = wrapper.querySelector('#subjectBreakdownWrap');
    if (subjWrap) {
        subjWrap.textContent = '';
        const subjs = Object.keys(subjectAggregator);
        if (subjs.length === 0) {
            const emptyDiv = document.createElement('div');
            emptyDiv.style.cssText = 'font-size: 12px; color: var(--text-muted); text-align: center; padding: 10px;';
            emptyDiv.textContent = 'No subjects planned for today.';
            subjWrap.appendChild(emptyDiv);
        } else {
            subjs.forEach(sName => {
                const sData = subjectAggregator[sName];
                const sPlannedHrs = (sData.planned_mins / 60).toFixed(1);
                const sCompHrs = (sData.completed_mins / 60).toFixed(1);
                const sPct = (sData.planned_mins > 0) ? Math.min(100, Math.round((sData.completed_mins / sData.planned_mins) * 100)) : 0;
                let colorHex = '#3B82F6';
                if (sName === 'Chemistry') colorHex = '#10B981';
                if (sName === 'Mathematics' || sName === 'Biology') colorHex = '#8B5CF6';

                const rowDiv = document.createElement('div');

                const headDiv = document.createElement('div');
                headDiv.style.cssText = 'display: flex; justify-content: space-between; font-size: 11.5px; margin-bottom: 4px;';

                const nameSpan = document.createElement('span');
                nameSpan.style.cssText = 'font-weight: 700; color: #ffffff;';
                nameSpan.textContent = sName;
                headDiv.appendChild(nameSpan);

                const statSpan = document.createElement('span');
                statSpan.style.cssText = 'color: var(--text-secondary);';
                statSpan.textContent = `${sCompHrs}h / ${sPlannedHrs}h (${sPct}%)`;
                headDiv.appendChild(statSpan);
                rowDiv.appendChild(headDiv);

                const trackDiv = document.createElement('div');
                trackDiv.style.cssText = 'height: 6px; background: rgba(255,255,255,0.06); border-radius: 3px; overflow: hidden;';

                const fillDiv = document.createElement('div');
                fillDiv.style.cssText = `width: ${sPct}%; height: 100%; background: ${colorHex}; transition: width 0.3s ease;`;
                trackDiv.appendChild(fillDiv);
                rowDiv.appendChild(trackDiv);

                subjWrap.appendChild(rowDiv);
            });
        }
    }
}

// Bind Interactive Checkboxes Save Handlers with previous map capture
wrapper.querySelectorAll('.cnm-chk-input').forEach(chk => {
    chk.addEventListener('change', () => {
        const todayDateStr = getTodayDateStr();
        const prev = JSON.parse(JSON.stringify(allPlannerMap));
        const key = chk.getAttribute('data-key');
        if (!allPlannerMap[todayDateStr]) allPlannerMap[todayDateStr] = { blocks: [] };
        if (!allPlannerMap[todayDateStr].checklist) allPlannerMap[todayDateStr].checklist = {};

        allPlannerMap[todayDateStr].checklist[key] = chk.checked;
        savePlannerState(prev);
    });
});

async function syncPlannerFromServer() {
    try {
        const nonce = (typeof wpApiSettings !== 'undefined' && wpApiSettings.nonce) ? wpApiSettings.nonce : (dmBoot.restNonce || '');
        const res = await fetch('/wp-json/cnm-dashboard/v1/tools/state?tool_type=power_planner&tool_key=default&student_id=' + studentId, {
            headers: { 'X-WP-Nonce': nonce }
        });
        if (res.ok) {
            const j = await res.json();
            if (j && j.data && j.data.planner) {
                allPlannerMap = j.data.planner;
                if (Array.isArray(allPlannerMap)) allPlannerMap = {};
                if (typeof j.revision !== 'undefined') {
                    currentPlannerRevision = j.revision;
                } else if (j.data && typeof j.data.revision !== 'undefined') {
                    currentPlannerRevision = j.data.revision;
                }
                renderDailyMissionsUI();
            }
        }
    } catch(e) {}
}

// Listen to live updates from Weekly Power Planner or other tabs
window.addEventListener('cnm:planner-updated', (e) => {
    if (e.detail && e.detail.planner) {
        allPlannerMap = e.detail.planner;
        if (Array.isArray(allPlannerMap)) allPlannerMap = {};
        if (typeof e.detail.revision !== 'undefined') {
            currentPlannerRevision = e.detail.revision;
        }
        renderDailyMissionsUI();
    } else {
        syncPlannerFromServer();
    }
});

// Listen to SPA tab changes to ensure fresh UI when Daily Missions tab is activated
window.addEventListener('cnm:page:changed', (e) => {
    if (e.detail && (e.detail.targetId === 'daily-missions' || e.detail.targetId === 'missions' || e.detail.targetId === 'refocus-missions')) {
        renderDailyMissionsUI();
        syncPlannerFromServer();
    }
});

// Initial Dynamic UI Render
renderDailyMissionsUI();
});



/* --- Source: focus-block.php --- */
cnmRefocusWidgetReady(function () {
(function() {
    // ═══════════════════════════════════════
    // HARDENED FRONTEND ENGINE (DYNAMIC REST URL & EVENT DELEGATED)
    // ═══════════════════════════════════════
    const fbWrapper = document.getElementById('focusBlockLauncherWrapper');
    const fbBootEl = document.getElementById('cnmFbWidgetBootData');
    if (!fbWrapper || !fbBootEl) return;
    let fbBoot = {};
    try { fbBoot = JSON.parse(fbBootEl.textContent || '{}') || {}; } catch (e) { fbBoot = {}; }
    const restNonce      = String(fbBoot.restNonce || '');
    const siteUrl        = String(fbBoot.siteUrl || '');
    const cnmRestBaseUrl = String(fbBoot.cnmRestBaseUrl || '');
    
    const readinessState = {
        phone: false,
        notebook: false,
        quietPlace: false,
        water: false,
        objectiveCheck: false
    };

    let selectedDurationSeconds = 5400; // 90 mins default (5400s)
    let selectedDurationMins = 90;
    let timerInterval = null;
    let sessionState = 'idle'; // 'idle', 'active', 'paused'
    let remainingSeconds = 5400;
    let plannedSeconds = 5400;

    function getFetchNonce() {
        if (restNonce) return restNonce;
        if (window.cnmApiSettings && window.cnmApiSettings.nonce) return window.cnmApiSettings.nonce;
        if (window.wpApiSettings && window.wpApiSettings.nonce) return window.wpApiSettings.nonce;
        return '';
    }

    function getRestUrl(path) {
        const cleanPath = path.replace(/^\//, '').replace(/^cnm-dashboard\/v1\//, '').replace(/^wp-json\/cnm-dashboard\/v1\//, '');
        if (cnmRestBaseUrl) {
            return cnmRestBaseUrl.replace(/\/$/, '') + '/' + cleanPath;
        }
        if (window.cnmApiSettings && window.cnmApiSettings.root) {
            return window.cnmApiSettings.root.replace(/\/$/, '') + '/cnm-dashboard/v1/' + cleanPath;
        }
        if (window.wpApiSettings && window.wpApiSettings.root) {
            return window.wpApiSettings.root.replace(/\/$/, '') + '/cnm-dashboard/v1/' + cleanPath;
        }
        if (siteUrl) {
            return siteUrl.replace(/\/$/, '') + '/wp-json/cnm-dashboard/v1/' + cleanPath;
        }
        return '/wp-json/cnm-dashboard/v1/' + cleanPath;
    }

    function formatTime(seconds) {
        const mins = Math.floor(seconds / 60);
        const secs = seconds % 60;
        return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
    }

    // ═══════════════════════════════════════
    // 1. REAL DOM CHECKBOX READINESS CALCULATION
    // ═══════════════════════════════════════
    window.updateReadinessState = function() {
        const checkboxes = document.querySelectorAll('.focus-check-item, [data-readiness-check]');
        let checkedCount = 0;
        let totalCount = checkboxes.length || 5;

        checkboxes.forEach(cb => {
            if (cb.checked) checkedCount++;
        });

        const countBadges = document.querySelectorAll('#lblReadinessProgressCount');
        countBadges.forEach(badge => {
            badge.textContent = checkedCount + ' / ' + totalCount + ' Required Checks';
            if (checkedCount === totalCount && totalCount > 0) {
                badge.style.color = '#10B981';
                badge.style.background = 'rgba(16,185,129,0.15)';
            } else {
                badge.style.color = '#94A3B8';
                badge.style.background = 'rgba(255,255,255,0.06)';
            }
        });

        const allReady = (checkedCount === totalCount && totalCount > 0);

        const startBtns = document.querySelectorAll('#btnStartFocusBlock');
        startBtns.forEach(btn => {
            if (sessionState === 'idle') {
                if (allReady) {
                    btn.disabled = false;
                    btn.removeAttribute('disabled');
                    btn.style.opacity = '1';
                    btn.style.cursor = 'pointer';
                    btn.style.background = 'linear-gradient(135deg, #F59E0B 0%, #D97706 100%)';
                    btn.style.color = '#0F172A';
                    btn.style.boxShadow = '0 8px 24px rgba(245,158,11,0.4)';
                } else {
                    btn.disabled = true;
                    btn.setAttribute('disabled', 'disabled');
                    btn.style.opacity = '0.5';
                    btn.style.cursor = 'not-allowed';
                    btn.style.background = '#334155';
                    btn.style.color = '#94A3B8';
                    btn.style.boxShadow = 'none';
                }
            }
        });
    };

    // ═══════════════════════════════════════
    // 2. SINGLE SOURCE OF TRUTH TIMER & RING PREVIEW SYNC
    // ═══════════════════════════════════════
    window.updateTimerPreview = function() {
        const displayEls = document.querySelectorAll('#focusTimerDisplay');
        const arcEls     = document.querySelectorAll('#focusTimerProgressArc');

        displayEls.forEach(el => {
            el.textContent = formatTime(remainingSeconds);
        });

        arcEls.forEach(arc => {
            if (plannedSeconds > 0) {
                const circumference = 722.56;
                let progress = 0;

                if (sessionState === 'active' || sessionState === 'paused') {
                    const elapsed = Math.max(0, plannedSeconds - remainingSeconds);
                    progress = Math.max(0, Math.min(1, elapsed / plannedSeconds));
                }

                const offset = circumference * (1 - progress);
                arc.style.strokeDashoffset = offset;
                
                if (sessionState === 'paused') {
                    arc.style.stroke = '#EF4444';
                } else if (sessionState === 'active') {
                    arc.style.stroke = '#10B981';
                } else {
                    arc.style.stroke = '#F59E0B';
                }
            }
        });
    };

    // ═══════════════════════════════════════
    // 3. DURATION SELECTOR INTERACTION
    // ═══════════════════════════════════════
    window.selectFocusDuration = function(mins) {
        if (sessionState !== 'idle') return;

        document.querySelectorAll('.cnm-duration-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.background = 'rgba(0,0,0,0.4)';
            btn.style.border = '1px solid rgba(255,255,255,0.15)';
            btn.style.color = '#FFF';
            btn.style.boxShadow = 'none';
        });

        const activeBtns = document.querySelectorAll('#btnDuration' + mins);
        activeBtns.forEach(btn => {
            btn.classList.add('active');
            btn.style.background = 'rgba(245,158,11,0.15)';
            btn.style.border = '1.5px solid #F59E0B';
            btn.style.color = '#F59E0B';
            btn.style.boxShadow = '0 0 12px rgba(245,158,11,0.2)';
        });

        selectedDurationMins = mins;
        selectedDurationSeconds = mins * 60;
        plannedSeconds = selectedDurationSeconds;
        remainingSeconds = selectedDurationSeconds;
        
        document.querySelectorAll('#lblSelectedDurationText').forEach(lbl => {
            lbl.textContent = mins + ' Minutes Session';
        });

        document.querySelectorAll('#lblExpectedXpReward').forEach(xpBadge => {
            xpBadge.textContent = '+' + Math.round(mins * 0.55) + ' XP';
        });

        window.updateTimerPreview();
    };

    window.openCustomDurationModal = function() {
        if (sessionState !== 'idle') return;
        document.querySelectorAll('#focusCustomDurationModal').forEach(m => m.style.display = 'flex');
    };

    window.closeCustomDurationModal = function() {
        document.querySelectorAll('#focusCustomDurationModal').forEach(m => m.style.display = 'none');
    };

    window.applyCustomDuration = function() {
        const inputEl = document.querySelector('#focusCustomMinsInput');
        const val = inputEl ? parseInt(inputEl.value, 10) : 45;
        const mins = Math.max(15, Math.min(300, val || 45));

        document.querySelectorAll('.cnm-duration-btn').forEach(btn => {
            btn.classList.remove('active');
            btn.style.background = 'rgba(0,0,0,0.4)';
            btn.style.border = '1px solid rgba(255,255,255,0.15)';
            btn.style.color = '#FFF';
        });

        document.querySelectorAll('#btnDurationCustom').forEach(btnCustom => {
            btnCustom.classList.add('active');
            btnCustom.style.background = 'rgba(245,158,11,0.15)';
            btnCustom.style.border = '1.5px solid #F59E0B';
            btnCustom.style.color = '#F59E0B';
        });

        document.querySelectorAll('#lblCustomDurationValue').forEach(lblVal => {
            lblVal.textContent = mins + 'm';
        });

        selectedDurationMins = mins;
        selectedDurationSeconds = mins * 60;
        plannedSeconds = selectedDurationSeconds;
        remainingSeconds = selectedDurationSeconds;

        document.querySelectorAll('#lblSelectedDurationText').forEach(lbl => {
            lbl.textContent = mins + ' Minutes Custom Session';
        });

        document.querySelectorAll('#lblExpectedXpReward').forEach(xpBadge => {
            xpBadge.textContent = '+' + Math.round(mins * 0.55) + ' XP';
        });

        window.closeCustomDurationModal();
        window.updateTimerPreview();
    };

    // ═══════════════════════════════════════
    // 4. SESSION CONTROLS & REST API WORKFLOW
    // ═══════════════════════════════════════
    window.startFocusBlockSession = function() {
        const checkboxes = document.querySelectorAll('.focus-check-item, [data-readiness-check]');
        let checkedCount = 0;
        checkboxes.forEach(cb => { if (cb.checked) checkedCount++; });

        if (checkedCount < (checkboxes.length || 5)) {
            if (window.CNMUI) window.CNMUI.toast('Please complete all 5 readiness checklist items before starting.', 'warning');
            return;
        }

        const startBtns = document.querySelectorAll('#btnStartFocusBlock');
        startBtns.forEach(btn => {
            btn.disabled = true;
            btn.textContent = 'Starting Block...';
        });

        const objInput = document.querySelector('#focusObjectiveInput');
        const objective = objInput ? objInput.value : 'Focus Block Session';
        const linkedMissionCard = document.querySelector('#focusLinkedMissionCard');
        const canonicalTaskId = linkedMissionCard ? (linkedMissionCard.getAttribute('data-canonical-task-id') || '') : '';

        const payload = {
            planned_duration_seconds: selectedDurationSeconds,
            planned_duration_minutes: selectedDurationMins,
            objective: objective
        };
        if (canonicalTaskId) {
            payload.mission_id = canonicalTaskId;
        }

        const targetUrl = getRestUrl('refocus/session/start');
        console.log('[CNM Focus] Sending Start Session Request:', targetUrl, payload);

        fetch(targetUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(async response => {
            const rawText = await response.text();

            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (jsonErr) {
                console.error('[CNM Focus] Non-JSON start response:', response.status);
                startBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = "I'M READY → START BLOCK";
                });
                if (window.CNMUI) window.CNMUI.toast('Could not save focus block. Please retry.', 'error');
                return;
            }

            if (response.ok && data && data.success) {
                try {
                    sessionState = 'active';
                    const session = data.session || data.active_session || {};
                    plannedSeconds = session.planned_duration_seconds ? parseInt(session.planned_duration_seconds, 10) : selectedDurationSeconds;
                    remainingSeconds = (data.remaining_seconds !== undefined) ? parseInt(data.remaining_seconds, 10) : plannedSeconds;
                    
                    document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'none');
                    document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'flex');
                    document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'none');
                    document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '0.4');

                    document.querySelectorAll('.cnm-duration-btn').forEach(b => {
                        b.style.pointerEvents = 'none';
                        b.style.opacity = '0.5';
                    });
                    
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
                        titleEl.style.color = '#10B981';
                    });

                    startLocalTimer();
                    window.updateTimerPreview();
                } catch (uiErr) {
                    console.error('[CNM Focus] UI Transition Error:', uiErr);
                }
            } else {
                startBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = "I'M READY → START BLOCK";
                });
                const msg = (data && data.error) || (data && data.message) || 'Your focus block could not be started. Please try again.';
                if (window.CNMUI) window.CNMUI.toast(msg, 'error');
            }
        })
        .catch(err => {
            startBtns.forEach(btn => {
                btn.disabled = false;
                btn.textContent = "I'M READY → START BLOCK";
            });
            console.error('[CNM Focus] Start Session Fetch Exception:', err);
            if (window.CNMUI) window.CNMUI.toast('Could not start focus block. Please check your connection and try again.', 'error');
        });
    };

    function startLocalTimer() {
        clearInterval(timerInterval);
        timerInterval = setInterval(function() {
            if (sessionState === 'active') {
                if (remainingSeconds > 0) {
                    remainingSeconds--;
                    window.updateTimerPreview();
                } else {
                    clearInterval(timerInterval);
                    openCompletionModal();
                }
            }
        }, 1000);
    }

    window.togglePauseFocusBlock = function() {
        const nextAction = sessionState === 'active' ? 'pause' : 'resume';

        fetch(getRestUrl('refocus/session/pause'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({ action: nextAction })
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success) {
                if (nextAction === 'pause') {
                    sessionState = 'paused';
                    document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '▶️ RESUME');
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'SESSION PAUSED';
                        titleEl.style.color = '#EF4444';
                    });
                } else {
                    sessionState = 'active';
                    document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '⏸️ PAUSE');
                    document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
                        titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
                        titleEl.style.color = '#10B981';
                    });
                }
                if (data.remaining_seconds !== undefined) remainingSeconds = data.remaining_seconds;
                window.updateTimerPreview();
            }
        });
    };

    window.openDistractionModal = function() {
        document.querySelectorAll('#focusDistractionModal').forEach(m => m.style.display = 'flex');
    };

    window.closeDistractionModal = function() {
        document.querySelectorAll('#focusDistractionModal').forEach(m => m.style.display = 'none');
    };

    window.submitDistractionCategory = function(cat) {
        fetch(getRestUrl('refocus/session/distraction'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({ category: cat })
        })
        .then(res => res.json())
        .then(() => {
            window.closeDistractionModal();
            document.querySelectorAll('#focusNotificationMessage').forEach(msg => msg.textContent = '⚡ Distraction logged: ' + cat);
            document.querySelectorAll('#focusNotificationBanner').forEach(banner => banner.style.display = 'flex');
        });
    };

    function openCompletionModal() {
        const actualMins = Math.round((plannedSeconds - remainingSeconds) / 60);
        const xp = Math.round(actualMins * 0.55);
        
        document.querySelectorAll('#lblCompletionModalSummary').forEach(el => el.textContent = 'Completed ' + actualMins + ' minutes of deep focus!');
        document.querySelectorAll('#lblEarnedXpBadge').forEach(el => el.textContent = '+' + xp + ' XP Earned');
        document.querySelectorAll('#focusCompletionModal').forEach(m => m.style.display = 'flex');
    }

    window.endFocusBlockEarly = async function() {
        const confirmed = window.CNMUI
            ? await window.CNMUI.confirm('End this focus block session early? Recorded focus time will be preserved.', {
                title: 'End Focus Block Early',
                confirmText: 'End Session',
                cancelText: 'Keep Focusing'
            })
            : false;
        if (confirmed) {
            openCompletionModal();
        }
    };

    window.submitSessionCompletionModal = function() {
        const saveBtns = document.querySelectorAll('#btnSaveCompletionModal');
        saveBtns.forEach(btn => {
            btn.disabled = true;
            btn.textContent = 'Saving...';
        });

        const levelSelect = document.querySelector('#focusCompletionLevelSelect');
        const level       = levelSelect ? levelSelect.value : 'fully';
        const attInput    = document.querySelector('#focusQuestionsAttInput');
        const att         = attInput ? (parseInt(attInput.value, 10) || 0) : 0;
        const solvInput   = document.querySelector('#focusQuestionsSolvInput');
        const solv        = solvInput ? (parseInt(solvInput.value, 10) || 0) : 0;
        const notesInput  = document.querySelector('#focusCompletionNotesInput');
        const notes       = notesInput ? notesInput.value : '';

        fetch(getRestUrl('refocus/session/complete'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify({
                planned_duration_seconds: plannedSeconds,
                duration_seconds: plannedSeconds - remainingSeconds,
                completion_level: level,
                completion_status: 'completed',
                questions_attempted: att,
                questions_solved: solv,
                notes: notes
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success) {
                document.querySelectorAll('#focusCompletionModal').forEach(m => m.style.display = 'none');
                saveBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = '🚀 SAVE SESSION';
                });
                if (data.today_execution && data.weekly_execution) {
                    window.updateExecutionSummaryUI(data.today_execution, data.weekly_execution);
                }
                window.refreshExecutionAndHistoryUI();
                window.resetTimerToIdleState();
                window.dispatchEvent(new CustomEvent('cnm:focus-block-completed', { detail: data }));
            } else {
                saveBtns.forEach(btn => {
                    btn.disabled = false;
                    btn.textContent = '🚀 SAVE SESSION';
                });
                if (window.CNMUI) window.CNMUI.toast((data && data.error) || 'Could not save session. Please try again.', 'error');
            }
        });
    };

    window.resetTimerToIdleState = function() {
        if (timerInterval) {
            clearInterval(timerInterval);
            timerInterval = null;
        }
        sessionState = 'idle';
        document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'none');
        document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'inline-block');
        document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'block');
        document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '1');

        document.querySelectorAll('.cnm-duration-btn').forEach(b => {
            b.style.pointerEvents = 'auto';
            b.style.opacity = '1';
        });

        document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
            titleEl.textContent = 'READY TO LAUNCH FOCUS BLOCK';
            titleEl.style.color = '#F59E0B';
        });

        remainingSeconds = plannedSeconds;
        if (typeof window.updateTimerPreview === 'function') {
            window.updateTimerPreview();
        }
    };

    window.updateExecutionSummaryUI = function(todayExec, weekExec) {
        if (todayExec) {
            const tBlocks = parseInt(todayExec.completed_blocks, 10) || 0;
            const tMins   = todayExec.focused_minutes !== undefined ? todayExec.focused_minutes : 0;
            document.querySelectorAll('#todayBlocksVal').forEach(el => el.textContent = tBlocks);
            document.querySelectorAll('#todayBlocksLabel').forEach(el => el.textContent = tBlocks === 1 ? 'Block' : 'Blocks');
            document.querySelectorAll('#todayMinsVal').forEach(el => el.textContent = tMins);
        }
        if (weekExec) {
            const wBlocks = parseInt(weekExec.completed_blocks, 10) || 0;
            const wHours  = weekExec.focused_hours !== undefined ? weekExec.focused_hours : 0;
            document.querySelectorAll('#weekBlocksVal').forEach(el => el.textContent = wBlocks);
            document.querySelectorAll('#weekBlocksLabel').forEach(el => el.textContent = wBlocks === 1 ? 'Block' : 'Blocks');
            document.querySelectorAll('#weekHoursVal').forEach(el => el.textContent = wHours);
        }
    };

    window.refreshExecutionAndHistoryUI = function() {
        fetch(getRestUrl('refocus/history'), {
            headers: { 'X-WP-Nonce': getFetchNonce() },
            credentials: 'same-origin'
        })
        .then(res => res.json())
        .then(data => {
            if (!data || !data.success) return;
            if (data.today_execution && data.weekly_execution) {
                window.updateExecutionSummaryUI(data.today_execution, data.weekly_execution);
            }
            if (Array.isArray(data.history)) {
                window.renderHistoryGrid(data.history);
            }
        })
        .catch(err => console.error('Error refreshing history UI:', err));
    };

    window.renderHistoryGrid = function(items) {
        const badgeEl = document.querySelector('#focusHistoryCountBadge');
        if (badgeEl) {
            badgeEl.textContent = items.length + ' Recorded Sessions';
        }
        const gridEl = document.querySelector('#focusHistoryGrid');
        if (!gridEl) return;

        if (!items || items.length === 0) {
            gridEl.innerHTML = '<div class="cnm-col-span-full cnm-u-text-center cnm-p-8 cnm-text-primary cnm-fs-md">🎯 No focus sessions completed yet. Select your duration above and start your first block!</div>';
            return;
        }

        let html = '';
        items.forEach(item => {
            const status = item.completion_status || 'completed';
            const statusBadge = status === 'completed' 
                ? '<span class="cnm-u-color-emerald cnm-u-font-bold">Completed ✓</span>' 
                : '<span class="cnm-text-gold cnm-u-font-bold">Abandoned / Partial</span>';
            const dateStr = item.completed_at ? item.completed_at.substring(0, 10) : 'Recent';
            const actualMins = Math.round((parseInt(item.duration_seconds, 10) || 0) / 60);
            const rawObj = item.objective || 'Focus Block Session';
            const obj = String(rawObj).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

            html += `
                <div class="cnm-bg-subtle cnm-border cnm-radius-md cnm-p-4 cnm-u-flex cnm-u-flex-col cnm-u-justify-between">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-mb-2">
                        <div>
                            <div class="cnm-u-font-bold cnm-fs-base cnm-text-white cnm-mb-1">${obj}</div>
                            <div class="cnm-fs-sm cnm-text-primary">${dateStr}</div>
                        </div>
                        <div class="cnm-fs-sm cnm-pad-badge cnm-radius-sm cnm-bg-subtle">
                            ${statusBadge}
                        </div>
                    </div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-t cnm-pt-2 cnm-fs-sm cnm-text-primary">
                        <span>⏱️ <strong>${actualMins} mins</strong> focused</span>
                        <span class="cnm-text-gold cnm-u-font-bold">+${item.xp_earned || 0} XP</span>
                    </div>
                </div>
            `;
        });
        gridEl.innerHTML = html;
    };

    window.resumeActiveFocusSession = function() {
        sessionState = 'active';
        document.querySelectorAll('#focusActiveRecoveryBanner').forEach(b => b.style.display = 'none');
        document.querySelectorAll('#btnStartFocusBlock').forEach(b => b.style.display = 'none');
        document.querySelectorAll('#focusActiveControls').forEach(c => c.style.display = 'flex');
        document.querySelectorAll('#focusPreblockCheckSection').forEach(s => s.style.display = 'none');
        document.querySelectorAll('#focusTopConfigGrid').forEach(g => g.style.opacity = '0.4');

        document.querySelectorAll('.cnm-duration-btn').forEach(b => {
            b.style.pointerEvents = 'none';
            b.style.opacity = '0.5';
        });
        
        document.querySelectorAll('#focusSessionStateTitle').forEach(titleEl => {
            titleEl.textContent = 'DEEP WORK SESSION IN PROGRESS';
            titleEl.style.color = '#10B981';
        });
        startLocalTimer();
    };

    window.abandonActiveFocusSession = function() {
        fetch(getRestUrl('refocus/session/abandon'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            }
        })
        .then(() => window.location.reload());
    };

    // ═══════════════════════════════════════
    // 5. GLOBAL EVENT DELEGATION LISTENER
    // ═══════════════════════════════════════
    document.addEventListener('change', function(e) {
        if (e.target && (e.target.classList.contains('focus-check-item') || e.target.hasAttribute('data-readiness-check'))) {
            window.updateReadinessState();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target && e.target.id === 'focusObjectiveInput') {
            window.updateReadinessState();
        }
    });

    document.addEventListener('click', function(e) {
        const durationBtn = e.target.closest('.cnm-duration-btn');
        if (durationBtn) {
            const mins = durationBtn.getAttribute('data-mins');
            if (mins === 'custom') {
                window.openCustomDurationModal();
            } else if (mins) {
                window.selectFocusDuration(parseInt(mins, 10));
            }
            return;
        }

        if (e.target && e.target.id === 'btnStartFocusBlock') {
            window.startFocusBlockSession();
            return;
        }

        if (e.target && e.target.id === 'btnPauseFocusBlock') {
            window.togglePauseFocusBlock();
            return;
        }

        if (e.target && e.target.id === 'btnLogDistraction') {
            window.openDistractionModal();
            return;
        }

        if (e.target && e.target.id === 'btnEndFocusBlock') {
            window.endFocusBlockEarly();
            return;
        }

        const distCatBtn = e.target.closest('.btn-distraction-cat');
        if (distCatBtn) {
            const cat = distCatBtn.getAttribute('data-cat');
            if (cat) window.submitDistractionCategory(cat);
            return;
        }

        if (e.target && e.target.id === 'btnCancelCustomDuration') {
            window.closeCustomDurationModal();
            return;
        }
        if (e.target && e.target.id === 'btnApplyCustomDuration') {
            window.applyCustomDuration();
            return;
        }
        if (e.target && e.target.id === 'btnCloseDistractionModal') {
            window.closeDistractionModal();
            return;
        }
        if (e.target && e.target.id === 'btnSaveCompletionModal') {
            window.submitSessionCompletionModal();
            return;
        }
    });

    // Initial check for active session recovery
    fetch(getRestUrl('refocus/session/active'), {
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': getFetchNonce() }
    })
    .then(res => res.json())
    .then(data => {
        if (data && data.found) {
            const active = data.active_session;
            sessionState = active.session_state;
            remainingSeconds = data.remaining_seconds || 0;
            plannedSeconds = active.planned_duration_seconds || 5400;
            selectedDurationMins = Math.round(plannedSeconds / 60);
            selectedDurationSeconds = plannedSeconds;

            document.querySelectorAll('#focusActiveRecoveryBanner').forEach(b => b.style.display = 'flex');

            document.querySelectorAll('.cnm-duration-btn').forEach(b => {
                b.style.pointerEvents = 'none';
                b.style.opacity = '0.5';
            });
            
            if (sessionState === 'paused') {
                document.querySelectorAll('#btnPauseFocusBlock').forEach(b => b.textContent = '▶️ RESUME');
            }
            window.updateTimerPreview();
        }
    })
    .catch(err => {
        console.error('Active session check error:', err);
    });

    // Pre-select suggested duration from Daily Missions / Weekly Planner handoff when idle (never auto-starting timer)
    const initSuggestedMins = parseInt(fbBoot.initSuggestedMins || 0, 10) || 0;
    if (sessionState === 'idle' && initSuggestedMins >= 15 && initSuggestedMins <= 300) {
        if ([60, 90, 120].includes(initSuggestedMins)) {
            window.selectFocusDuration(initSuggestedMins);
        } else {
            document.querySelectorAll('#focusCustomMinsInput').forEach(inp => { inp.value = String(initSuggestedMins); });
            window.applyCustomDuration();
        }
    }

    window.updateReadinessState();
    window.updateTimerPreview();
})();
});



/* --- Source: mock-autopsy.php --- */
cnmRefocusWidgetReady(function () {
(function() {
    const wrapper = document.getElementById('refocusAutopsyWrapper');
    if (!wrapper) return;

    const studentId = parseInt(wrapper.getAttribute('data-student-id'), 10) || 0;
    let currentScoreId = parseInt(wrapper.getAttribute('data-score-id'), 10) || 0;
    const maBootEl = document.getElementById('cnmMaWidgetBootData');
    let maBoot = {};
    if (maBootEl) {
        try { maBoot = JSON.parse(maBootEl.textContent || '{}') || {}; } catch (e) { maBoot = {}; }
    }
    const restNonce = String(maBoot.restNonce || '');

    // Store state in memory
    let currentItems = Array.isArray(maBoot.items) ? maBoot.items : [];
    let currentFollowups = Array.isArray(maBoot.followups) ? maBoot.followups : [];

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Helper: REST API caller with nonce
    async function apiCall(endpoint, method = 'GET', data = null) {
        const url = '/wp-json/cnm-dashboard/v1' + endpoint;
        const options = {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            }
        };
        if (data && method !== 'GET') {
            options.body = JSON.stringify(data);
        }
        const res = await fetch(url, options);
        if (res.status === 403) {
            throw new Error('Unauthorized student operation (HTTP 403).');
        }
        const json = await res.json();
        if (!res.ok) {
            throw new Error(json.error || json.message || ('Server error ' + res.status));
        }
        return json;
    }

    // Dynamic Marks Math Preview in Entry Modal
    function updateMarksPreview() {
        const hasMarking = document.getElementById('hasMarkingDataInput').checked;
        const markingWrap = document.getElementById('markingFieldsWrap');
        const previewBox = document.getElementById('marksPreviewBox');

        if (!hasMarking) {
            markingWrap.style.display = 'none';
            previewBox.innerHTML = '<em class="cnm-u-color-muted">Marking data omitted for this question. Excluded from numerical aggregates.</em>';
            return;
        }

        markingWrap.style.display = 'grid';
        const maxM = parseFloat(document.getElementById('maxMarksInput').value) || 0;
        const awardedM = parseFloat(document.getElementById('awardedMarksInput').value) || 0;

        const unearned = Math.max(0, maxM - Math.max(0, awardedM));
        const penalty = Math.max(0, -awardedM);
        const diff = maxM - awardedM;

        previewBox.innerHTML = `Preview: <strong class="cnm-u-text-gold">${diff.toFixed(1)} Marks Difference</strong> = ${unearned.toFixed(1)} Unearned + ${penalty.toFixed(1)} Penalty`;
    }

    const maxMInput = document.getElementById('maxMarksInput');
    const awardedMInput = document.getElementById('awardedMarksInput');
    const hasMarkingInput = document.getElementById('hasMarkingDataInput');
    const outcomeInput = document.getElementById('outcomeInput');

    if (maxMInput) maxMInput.addEventListener('input', updateMarksPreview);
    if (awardedMInput) awardedMInput.addEventListener('input', updateMarksPreview);
    if (hasMarkingInput) hasMarkingInput.addEventListener('change', updateMarksPreview);

    if (outcomeInput) {
        outcomeInput.addEventListener('change', () => {
            const val = outcomeInput.value;
            const unattemptedWrap = document.getElementById('unattemptedReasonWrap');
            if (unattemptedWrap) {
                unattemptedWrap.style.display = (val === 'unattempted') ? 'flex' : 'none';
            }
            // Auto preset realistic defaults
            if (val === 'incorrect') {
                if (awardedMInput) awardedMInput.value = '-1.0';
            } else if (val === 'unattempted') {
                if (awardedMInput) awardedMInput.value = '0.0';
            } else if (val === 'correct') {
                if (awardedMInput && maxMInput) awardedMInput.value = maxMInput.value;
            } else if (val === 'partially_correct') {
                if (awardedMInput) awardedMInput.value = '1.0';
            }
            updateMarksPreview();
        });
    }

    // Test Selector Dropdown change
    const testSelect = document.getElementById('cnmAutopsyTestSelect');
    if (testSelect) {
        testSelect.addEventListener('change', async () => {
            const newScoreId = parseInt(testSelect.value, 10);
            if (!newScoreId) return;
            currentScoreId = newScoreId;
            wrapper.setAttribute('data-score-id', newScoreId);
            await reloadAutopsyData(newScoreId);
        });
    }

    // Modal Control: Fast Mistake Entry
    const mistakeModal = document.getElementById('cnmMistakeModal');
    const btnOpenFast = document.getElementById('cnmBtnOpenFastEntry');
    const btnOpenSecondary = document.getElementById('cnmBtnAddMistakeSecondary');
    const btnCloseMistake = document.getElementById('cnmBtnCloseMistakeModal');
    const btnCancelMistake = document.getElementById('cnmBtnCancelMistakeModal');
    const mistakeForm = document.getElementById('cnmMistakeForm');

    function openMistakeModal(entry = null) {
        if (!mistakeModal) return;
        const titleEl = document.getElementById('cnmMistakeModalTitle');
        const entryUidInput = document.getElementById('entryUidInput');
        const refInput = document.getElementById('questionRefInput');
        const subjInput = document.getElementById('subjectInput');
        const chapInput = document.getElementById('chapterLinkInput');
        const typeInput = document.getElementById('questionTypeInput');
        const causeInput = document.getElementById('primaryCauseInput');
        const whatInput = document.getElementById('whatHappenedInput');
        const corrInput = document.getElementById('correctiveActionInput');

        if (entry) {
            titleEl.textContent = '✏️ Edit Reviewed Question';
            entryUidInput.value = entry.entry_uid;
            refInput.value = entry.question_ref;
            subjInput.value = entry.subject;
            chapInput.value = entry.chapter_link || '';
            typeInput.value = entry.question_type || 'MCQ Single';
            outcomeInput.value = entry.outcome;
            causeInput.value = entry.primary_cause;
            whatInput.value = entry.what_happened || '';
            corrInput.value = entry.corrective_action || '';
            if (maxMInput) maxMInput.value = entry.max_marks;
            if (awardedMInput) awardedMInput.value = entry.awarded_marks;
            if (hasMarkingInput) hasMarkingInput.checked = !!entry.has_marking_data;
        } else {
            titleEl.textContent = '⚡ Fast Mistake Entry';
            entryUidInput.value = '';
            refInput.value = 'Q' + (currentItems.length + 1);
            chapInput.value = '';
            outcomeInput.value = 'incorrect';
            causeInput.value = 'Concept gap';
            whatInput.value = '';
            corrInput.value = '';
            if (maxMInput) maxMInput.value = '4.0';
            if (awardedMInput) awardedMInput.value = '-1.0';
            if (hasMarkingInput) hasMarkingInput.checked = true;
        }
        outcomeInput.dispatchEvent(new Event('change'));
        mistakeModal.style.display = 'flex';
    }

    function closeMistakeModal() {
        if (mistakeModal) mistakeModal.style.display = 'none';
    }

    if (btnOpenFast) btnOpenFast.addEventListener('click', () => openMistakeModal());
    if (btnOpenSecondary) btnOpenSecondary.addEventListener('click', () => openMistakeModal());
    if (btnCloseMistake) btnCloseMistake.addEventListener('click', closeMistakeModal);
    if (btnCancelMistake) btnCancelMistake.addEventListener('click', closeMistakeModal);

    // Save Mistake Entry Submit
    if (mistakeForm) {
        mistakeForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const btnSave = document.getElementById('cnmBtnSaveMistake');
            if (btnSave) {
                btnSave.disabled = true;
                btnSave.textContent = 'Saving...';
            }

            const payload = {
                student_id: studentId,
                score_id: currentScoreId,
                entry_uid: document.getElementById('entryUidInput').value || null,
                question_ref: document.getElementById('questionRefInput').value,
                subject: document.getElementById('subjectInput').value,
                chapter_link: document.getElementById('chapterLinkInput').value,
                question_type: document.getElementById('questionTypeInput').value,
                outcome: outcomeInput.value,
                unattempted_reason: (outcomeInput.value === 'unattempted') ? document.getElementById('unattemptedReasonInput').value : null,
                primary_cause: document.getElementById('primaryCauseInput').value,
                what_happened: document.getElementById('whatHappenedInput').value,
                corrective_action: document.getElementById('correctiveActionInput').value,
                has_marking_data: hasMarkingInput.checked ? 1 : 0,
                max_marks: parseFloat(maxMInput.value) || 4.0,
                awarded_marks: parseFloat(awardedMInput.value) || 0.0
            };

            try {
                const res = await apiCall('/mock-autopsy/entry', 'POST', payload);
                closeMistakeModal();
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Error saving mistake entry: ' + (err.message || 'Please try again.'), 'error');
            } finally {
                if (btnSave) {
                    btnSave.disabled = false;
                    btnSave.textContent = '💾 Save Mistake Entry';
                }
            }
        });
    }

    // Modal Control: Schedule Task
    const schedModal = document.getElementById('cnmScheduleTaskModal');
    const schedForm = document.getElementById('cnmScheduleTaskForm');
    const btnCloseSched = document.getElementById('cnmBtnCloseScheduleModal');
    const btnCancelSched = document.getElementById('cnmBtnCancelScheduleModal');

    function openScheduleModal(entryUid, defaultObjective = '', defaultDuration = 45) {
        if (!schedModal) return;
        document.getElementById('schedEntryUidInput').value = entryUid;
        document.getElementById('schedObjectiveInput').value = defaultObjective;
        document.getElementById('schedDurationInput').value = defaultDuration;

        // Default date tomorrow
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const yyyy = tomorrow.getFullYear();
        const mm = String(tomorrow.getMonth() + 1).padStart(2, '0');
        const dd = String(tomorrow.getDate()).padStart(2, '0');
        document.getElementById('schedDateInput').value = `${yyyy}-${mm}-${dd}`;

        schedModal.style.display = 'flex';
    }

    function closeScheduleModal() {
        if (schedModal) schedModal.style.display = 'none';
    }

    if (btnCloseSched) btnCloseSched.addEventListener('click', closeScheduleModal);
    if (btnCancelSched) btnCancelSched.addEventListener('click', closeScheduleModal);

    if (schedForm) {
        schedForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const entryUid = document.getElementById('schedEntryUidInput').value;
            const payload = {
                student_id: studentId,
                entry_uid: entryUid,
                objective: document.getElementById('schedObjectiveInput').value,
                date: document.getElementById('schedDateInput').value,
                slot: document.getElementById('schedSlotInput').value,
                duration: parseInt(document.getElementById('schedDurationInput').value, 10) || 45
            };

            try {
                const res = await apiCall('/mock-autopsy/schedule-task', 'POST', payload);
                closeScheduleModal();
                if (window.CNMUI) window.CNMUI.toast('✓ ' + (res.message || 'Scheduled task successfully.'), 'success');
                
                // Dispatch event so Planner and Daily Missions update dynamically
                window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                    detail: { revision: res.revision, scheduled_task: res.task }
                }));

                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Schedule error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Modal Control: Review Queue
    const reviewModal = document.getElementById('cnmReviewQueueModal');
    const reviewForm = document.getElementById('cnmReviewQueueForm');
    const btnCloseReview = document.getElementById('cnmBtnCloseReviewModal');
    const btnCancelReview = document.getElementById('cnmBtnCancelReviewModal');

    function openReviewModal(entry) {
        if (!reviewModal) return;
        document.getElementById('rqEntryUidInput').value = entry.entry_uid;
        document.getElementById('rqPromptInput').value = 
            `What is the core principle tested in Q${entry.question_ref} (${entry.primary_cause}) and how to solve it correctly?`;
        document.getElementById('rqNoteInput').value = 
            `Question: Q${entry.question_ref} • ${entry.subject}${entry.chapter_link ? ' (' + entry.chapter_link + ')' : ''}\n` +
            `Error: ${entry.what_happened || 'Mistake recorded during mock autopsy.'}\n` +
            `Correction: ${entry.corrective_action || 'Review derivation and re-solve.'}`;

        reviewModal.style.display = 'flex';
    }

    function closeReviewModal() {
        if (reviewModal) reviewModal.style.display = 'none';
    }

    if (btnCloseReview) btnCloseReview.addEventListener('click', closeReviewModal);
    if (btnCancelReview) btnCancelReview.addEventListener('click', closeReviewModal);

    if (reviewForm) {
        reviewForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const entryUid = document.getElementById('rqEntryUidInput').value;
            const payload = {
                student_id: studentId,
                entry_uid: entryUid,
                custom_prompt: document.getElementById('rqPromptInput').value,
                custom_note: document.getElementById('rqNoteInput').value
            };

            try {
                const res = await apiCall('/mock-autopsy/add-to-review-queue', 'POST', payload);
                closeReviewModal();
                if (window.CNMUI) window.CNMUI.toast('✓ ' + (res.message || 'Added to review queue.'), 'success');
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Review Queue error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Modal Control: Follow-Up Practice
    const folModal = document.getElementById('cnmFollowupModal');
    const folForm = document.getElementById('cnmFollowupForm');
    const btnCloseFol = document.getElementById('cnmBtnCloseFollowupModal');
    const btnCancelFol = document.getElementById('cnmBtnCancelFollowupModal');

    function openFollowupModal(entry) {
        if (!folModal) return;
        document.getElementById('folEntryUidInput').value = entry.entry_uid;
        document.getElementById('folTopicInput').value = entry.chapter_link || (entry.subject + ' - Q' + entry.question_ref);
        document.getElementById('folAttemptedInput').value = 1;
        document.getElementById('folCorrectInput').value = 1;
        document.getElementById('folNotesInput').value = '';
        folModal.style.display = 'flex';
    }

    function closeFollowupModal() {
        if (folModal) folModal.style.display = 'none';
    }

    if (btnCloseFol) btnCloseFol.addEventListener('click', closeFollowupModal);
    if (btnCancelFol) btnCancelFol.addEventListener('click', closeFollowupModal);

    if (folForm) {
        folForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const payload = {
                student_id: studentId,
                entry_uid: document.getElementById('folEntryUidInput').value,
                practice_date: document.getElementById('folDateInput').value,
                topic: document.getElementById('folTopicInput').value,
                is_repeat_of_original: parseInt(document.getElementById('folIsRepeatInput').value, 10),
                questions_attempted: parseInt(document.getElementById('folAttemptedInput').value, 10) || 1,
                questions_correct: parseInt(document.getElementById('folCorrectInput').value, 10) || 0,
                notes: document.getElementById('folNotesInput').value
            };

            try {
                const res = await apiCall('/mock-autopsy/followup', 'POST', payload);
                closeFollowupModal();
                if (window.CNMUI) window.CNMUI.toast('✓ Follow-up practice recorded successfully.', 'success');
                await reloadAutopsyData(currentScoreId);
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Follow-up error: ' + (err.message || 'Please try again.'), 'error');
            }
        });
    }

    // Suggested Action button click
    const btnSuggested = document.getElementById('cnmBtnApplySuggestedAction');
    if (btnSuggested) {
        btnSuggested.addEventListener('click', () => {
            const title = btnSuggested.getAttribute('data-title');
            const dur = parseInt(btnSuggested.getAttribute('data-duration'), 10) || 45;
            // Target first mistake entry with this primary cause
            const cause = btnSuggested.getAttribute('data-cause');
            const targetEntry = currentItems.find(i => i.primary_cause === cause);
            const entryUid = targetEntry ? targetEntry.entry_uid : (currentItems[0] ? currentItems[0].entry_uid : '');
            if (!entryUid) {
                if (window.CNMUI) window.CNMUI.toast('Please record at least one question entry first.', 'warning');
                return;
            }
            openScheduleModal(entryUid, title, dur);
        });
    }

    // Question Table Actions Delegation
    const qTable = document.getElementById('cnmQuestionsTable');
    if (qTable) {
        qTable.addEventListener('click', async (e) => {
            const tr = e.target.closest('tr');
            if (!tr) return;
            const entryUid = tr.getAttribute('data-entry-uid');
            if (!entryUid) return;
            const entry = currentItems.find(i => i.entry_uid === entryUid);

            // Schedule Task
            if (e.target.closest('.cnm-btn-schedule-task')) {
                const defaultObj = `Corrective Task: Q${entry.question_ref} (${entry.primary_cause}) — ${entry.corrective_action || 'Review and re-solve'}`;
                openScheduleModal(entryUid, defaultObj, 45);
            }
            // Review Queue
            else if (e.target.closest('.cnm-btn-add-review')) {
                openReviewModal(entry);
            }
            // Follow-Up
            else if (e.target.closest('.cnm-btn-log-followup')) {
                openFollowupModal(entry);
            }
            // Edit
            else if (e.target.closest('.cnm-btn-edit-entry')) {
                openMistakeModal(entry);
            }
            // Delete
            else if (e.target.closest('.cnm-btn-delete-entry')) {
                const ok = window.CNMUI
                    ? await window.CNMUI.confirm(`Delete mistake diagnosis for ${entry.question_ref}?`, {
                        title: 'Delete Mistake Diagnosis',
                        confirmText: 'Delete',
                        cancelText: 'Cancel',
                        danger: true
                    })
                    : false;
                if (ok) {
                    try {
                        await apiCall('/mock-autopsy/entry', 'DELETE', {
                            student_id: studentId,
                            entry_uid: entryUid
                        });
                        await reloadAutopsyData(currentScoreId);
                    } catch (err) {
                        if (window.CNMUI) window.CNMUI.toast('Delete error: ' + (err.message || 'Please try again.'), 'error');
                    }
                }
            }
        });
    }

    // In-Place Data Reloader (Zero Page Refresh)
    async function reloadAutopsyData(scoreId) {
        try {
            const data = await apiCall(`/mock-autopsy/detail?score_id=${scoreId}&student_id=${studentId}`, 'GET');
            currentItems = data.items || [];
            currentFollowups = data.followups || [];

            // Update Reconciliation Banner
            const banner = document.getElementById('cnmReconciliationBanner');
            const rList = document.getElementById('cnmReconciliationList');
            if (banner && rList) {
                if (data.reconciliation && data.reconciliation.has_conflict) {
                    banner.style.display = 'flex';
                    rList.innerHTML = data.reconciliation.conflict_messages.map(m => `<li>${escapeHtml(m)}</li>`).join('');
                } else {
                    banner.style.display = 'none';
                    rList.innerHTML = '';
                }
            }

            // Update Metrics
            const m = data.metrics;
            const covEl = document.getElementById('cnmCoverageVal');
            const covSub = document.getElementById('cnmCoverageSub');
            if (covEl) covEl.textContent = (m.coverage_percentage !== null) ? `${m.coverage_percentage}%` : `${m.reviewed_count} Qs`;
            if (covSub) covSub.textContent = (m.total_paper_questions > 0) ? `${m.reviewed_count} of ${m.total_paper_questions} paper questions reviewed` : 'Paper total not recorded';

            const accEl = document.getElementById('cnmAccuracyVal');
            const accSub = document.getElementById('cnmAccuracySub');
            if (accEl) accEl.innerHTML = (m.fully_correct_rate !== null) ? `${m.fully_correct_rate}%` : '<span class="cnm-fs-lg cnm-u-color-muted">Unavailable</span>';
            if (accSub) accSub.textContent = (m.reviewed_attempted > 0) ? `${m.reviewed_correct} fully correct of ${m.reviewed_attempted} attempted reviewed questions` : '0 attempted questions reviewed (denominator unavailable)';

            const creditVal = document.getElementById('cnmCreditEarnedVal');
            const creditSub = document.getElementById('cnmCreditEarnedSub');
            if (creditVal) creditVal.textContent = (m.credit_earned_on_reviewed_attempts !== null) ? `${m.credit_earned_on_reviewed_attempts}%` : 'Unavailable';
            if (creditSub) creditSub.textContent = `(${m.attempted_awarded_marks_sum || 0} / ${m.attempted_max_marks_sum || 0} marks on marked attempts)`;

            const misEl = document.getElementById('cnmMistakesCountVal');
            const misSub = document.getElementById('cnmMistakesSub');
            const topCEl = document.getElementById('cnmTopCauseVal');
            if (misEl) misEl.textContent = m.mistakes_count;
            if (misSub) misSub.textContent = `${m.reviewed_incorrect} incorrect • ${m.reviewed_partially_correct || 0} partial • ${m.reviewed_unattempted} unattempted`;
            if (topCEl) topCEl.textContent = m.top_primary_cause_display || m.top_primary_cause || 'None recorded';

            const actEl = document.getElementById('cnmActionsVal');
            const actSub = document.getElementById('cnmActionsSub');
            if (actEl) actEl.innerHTML = `${m.published_tasks_count} <span class="cnm-fs-base cnm-u-color-muted">/ ${m.mistakes_count}</span>`;
            if (actSub) actSub.textContent = `${m.published_tasks_count} scheduled in Planner • ${m.linked_review_queue_count} in Review Queue`;

            // Update Outcome Pills
            const pillC = document.getElementById('pillCorrect');
            const pillP = document.getElementById('pillPartial');
            const pillI = document.getElementById('pillIncorrect');
            const pillU = document.getElementById('pillUnattempted');
            const pillK = document.getElementById('pillUnknown');
            if (pillC) pillC.textContent = `✓ Correct: ${m.reviewed_correct}`;
            if (pillP) pillP.textContent = `🌓 Partial Credit: ${m.reviewed_partially_correct}`;
            if (pillI) pillI.textContent = `✗ Incorrect: ${m.reviewed_incorrect}`;
            if (pillU) pillU.textContent = `⏳ Unattempted: ${m.reviewed_unattempted}`;
            if (pillK) pillK.textContent = `❓ Unknown: ${m.reviewed_unknown}`;

            // Update Marks Tiles
            const mk = data.marks;
            const diffEl = document.getElementById('cnmTotalDiffVal');
            const diffSub = document.getElementById('cnmTotalDiffSub');
            const unearnEl = document.getElementById('cnmUnearnedVal');
            const penEl = document.getElementById('cnmPenaltyVal');
            if (diffEl) diffEl.innerHTML = `${mk.total_marks_difference} <span class="cnm-fs-md cnm-u-color-muted">Marks</span>`;
            if (diffSub) diffSub.textContent = `${mk.total_unearned_marks} unearned + ${mk.total_penalty_marks} penalty across ${mk.entries_with_marking} marked questions`;
            if (unearnEl) unearnEl.innerHTML = `${mk.total_unearned_marks} <span class="cnm-fs-md cnm-u-color-muted">Marks</span>`;
            if (penEl) penEl.innerHTML = `${mk.total_penalty_marks} <span class="cnm-fs-md cnm-u-color-muted">Marks</span>`;

            // Update Observations Card
            const obsContainer = document.getElementById('cnmObservationsContainer');
            if (obsContainer && data.observations) {
                if (data.observations.is_sample_sparse) {
                    obsContainer.innerHTML = `
                    <div class="cnm-bg-subtle cnm-border-dashed cnm-radius-ctrl cnm-pad-card cnm-u-text-center cnm-u-color-muted">
                        <div class="cnm-fs-2xl cnm-mb-2">⚖️</div>
                        <strong class="cnm-u-text-warning cnm-fs-md cnm-u-block cnm-u-mb-1">Minimum Sample Size Not Reached</strong>
                        <p class="cnm-fs-sm cnm-u-m-0 cnm-max-w-sm cnm-mx-auto cnm-leading-normal">
                            ${escapeHtml(data.observations.sparse_message)}
                            Recording at least 3 reviewed mistakes with causes provides sufficient evidence to display descriptive student-reported patterns.
                        </p>
                    </div>`;
                } else {
                    obsContainer.innerHTML = `
                    <div class="cnm-u-grid cnm-grid-auto-lg cnm-gap-3 cnm-u-mb-5">
                        ${data.observations.items.map(obs => `
                            <div class="cnm-bg-inset cnm-border cnm-border-l-gold cnm-radius-ctrl cnm-pad-card-sm">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                                    <span class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-u-text-gold cnm-tracking-wider">${escapeHtml(obs.category)}</span>
                                    <span class="cnm-fs-xs cnm-u-color-muted">Scope: ${escapeHtml(obs.scope)}</span>
                                </div>
                                <div class="cnm-fs-md cnm-fw-extrabold cnm-text-white cnm-leading-snug cnm-mb-2">${escapeHtml(obs.title)}</div>
                                <div class="cnm-fs-sm cnm-u-color-secondary cnm-u-leading-14">${escapeHtml(obs.detail)}</div>
                            </div>
                        `).join('')}
                    </div>`;
                }
            }

            // Update Questions Table
            const tbody = document.getElementById('cnmQuestionsTableBody');
            const qHeader = document.getElementById('cnmReviewedCountHeader');
            if (qHeader) qHeader.textContent = currentItems.length;

            if (tbody) {
                if (currentItems.length === 0) {
                    tbody.innerHTML = `
                    <tr id="cnmEmptyQuestionsRow">
                        <td colspan="7" class="cnm-u-text-center cnm-pad-card-lg cnm-u-color-muted">
                            No questions reviewed yet for this test. Click <strong>"Fast Mistake Entry"</strong> to record reviewed questions.
                        </td>
                    </tr>`;
                } else {
                    tbody.innerHTML = currentItems.map(it => {
                        let badgeClass = 'cnm-badge-incorrect';
                        if (it.outcome === 'unattempted') badgeClass = 'cnm-badge-unattempted';
                        if (it.outcome === 'correct') badgeClass = 'cnm-badge-correct';
                        if (it.outcome === 'partially_correct') badgeClass = 'cnm-badge-partial';
                        if (it.outcome === 'unknown') badgeClass = 'cnm-badge-unknown';

                        const isScheduled = !!it.action_task_published;
                        const isReviewQueue = !!it.review_item_uid;
                        const safeEntryUid = escapeHtml(it.entry_uid);

                        return `
                        <tr data-entry-uid="${safeEntryUid}">
                            <td>
                                <strong class="cnm-text-white cnm-fs-md">${escapeHtml(it.question_ref)}</strong>
                                <div class="cnm-fs-xs cnm-u-color-muted">${escapeHtml(it.question_type || 'MCQ')}</div>
                            </td>
                            <td>
                                <strong class="cnm-text-blue">${escapeHtml(it.subject)}</strong>
                                ${it.chapter_link ? `<div class="cnm-fs-xs cnm-u-color-muted">${escapeHtml(it.chapter_link)}</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge ${badgeClass}">
                                    ${escapeHtml((it.outcome || '').replace('_', ' '))}
                                </span>
                                ${(it.outcome === 'unattempted' && it.unattempted_reason) ? `<div class="cnm-fs-xs cnm-u-color-muted cnm-mt-1">(${escapeHtml(String(it.unattempted_reason).replace('_', ' '))})</div>` : ''}
                            </td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-badge-cause">
                                    ${escapeHtml(it.primary_cause)}
                                </span>
                            </td>
                            <td>
                                ${it.has_marking_data ? `
                                    <div class="cnm-fs-sm cnm-fw-extrabold cnm-u-text-gold">Diff: ${escapeHtml(it.marks_difference)}m</div>
                                    <div class="cnm-fs-xs cnm-u-color-muted">Unearned: ${escapeHtml(it.marks_unearned)}m • Pen: ${escapeHtml(it.marks_penalty)}m</div>
                                    <div class="cnm-fs-xs cnm-u-color-secondary">(${escapeHtml(it.awarded_marks)} / ${escapeHtml(it.max_marks)})</div>
                                ` : `<span class="cnm-fs-xs cnm-u-color-muted cnm-italic">Omitted</span>`}
                            </td>
                            <td>
                                ${it.what_happened ? `<div class="cnm-fs-sm cnm-u-color-secondary cnm-u-mb-1"><strong class="cnm-u-color-muted">Happened:</strong> ${escapeHtml(it.what_happened)}</div>` : ''}
                                ${it.corrective_action ? `<div class="cnm-fs-xs cnm-u-text-success"><strong>Fix:</strong> ${escapeHtml(it.corrective_action)}</div>` : ''}
                            </td>
                            <td class="cnm-u-text-right">
                                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-1 cnm-items-end">
                                    ${isScheduled 
                                        ? `<span class="cnm-autopsy-badge cnm-bg-success-soft cnm-u-text-success cnm-border-success">✓ In Planner</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-schedule-task cnm-pad-chip cnm-fs-xs" data-entry-uid="${safeEntryUid}">⚡ Plan Task</button>`}

                                    ${isReviewQueue
                                        ? `<span class="cnm-autopsy-badge cnm-bg-gold-soft cnm-text-gold-strong cnm-border">🔁 In Review</span>`
                                        : `<button type="button" class="cnm-autopsy-btn-secondary cnm-btn-add-review cnm-pad-chip cnm-fs-xs" data-entry-uid="${safeEntryUid}">🔁 Review Queue</button>`}

                                    <div class="cnm-u-flex cnm-u-gap-1 cnm-mt-1">
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-log-followup cnm-pad-badge cnm-u-text-10" data-entry-uid="${safeEntryUid}">🎯 Follow-Up</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-edit-entry cnm-pad-badge cnm-u-text-10" data-entry-uid="${safeEntryUid}">✏️</button>
                                        <button type="button" class="cnm-autopsy-btn-secondary cnm-btn-delete-entry cnm-pad-badge cnm-u-text-10 cnm-u-text-error" data-entry-uid="${safeEntryUid}">🗑️</button>
                                    </div>
                                </div>
                            </td>
                        </tr>
                        `;
                    }).join('');
                }
            }

            // Update Followup Table
            const folBody = document.getElementById('cnmFollowupTableBody');
            const folHeader = document.getElementById('cnmFollowupCountHeader');
            if (folHeader) folHeader.textContent = currentFollowups.length;
            if (folBody) {
                if (currentFollowups.length === 0) {
                    folBody.innerHTML = `
                    <tr id="cnmEmptyFollowupRow">
                        <td colspan="6" class="cnm-u-text-center cnm-pad-card-lg cnm-u-color-muted">
                            No follow-up practice sessions logged yet. Click "Follow-Up" on any reviewed mistake to record follow-up practice.
                        </td>
                    </tr>`;
                } else {
                    folBody.innerHTML = currentFollowups.map(fl => {
                        const pct = (fl.questions_attempted > 0) ? Math.round((fl.questions_correct / fl.questions_attempted) * 100) : 0;
                        return `
                        <tr>
                            <td>${escapeHtml(fl.practice_date)}</td>
                            <td><strong class="cnm-text-white">${escapeHtml(fl.topic)}</strong></td>
                            <td>
                                <span class="cnm-autopsy-badge cnm-bg-info-soft cnm-text-blue cnm-border-info">
                                    ${fl.is_repeat_of_original ? 'Re-solved Original' : 'New Fresh Practice'}
                                </span>
                            </td>
                            <td>${escapeHtml(fl.questions_correct)} / ${escapeHtml(fl.questions_attempted)} Qs</td>
                            <td><strong class="cnm-u-text-success">${pct}%</strong></td>
                            <td class="cnm-u-color-secondary cnm-fs-xs">${escapeHtml(fl.notes || '')}</td>
                        </tr>`;
                    }).join('');
                }
            }

        } catch (err) {
            console.error('[Mock Autopsy Reload Error]', err);
        }
    }

    // Listen to planner updates (e.g. from Daily Missions or Power Planner)
    window.addEventListener('cnm:planner-updated', () => {
        if (currentScoreId) {
            reloadAutopsyData(currentScoreId);
        }
    });

})();
});



/* --- Source: win-vault.php --- */
cnmRefocusWidgetReady(function () {
(function() {
    'use strict';

    if (window.__cnmWinVaultCanonicalInitialized) {
        return;
    }
    window.__cnmWinVaultCanonicalInitialized = true;

    const wvBootEl = document.getElementById('cnmWvWidgetBootData');
    if (!wvBootEl) return;
    let PAYLOAD = {};
    try { PAYLOAD = JSON.parse(wvBootEl.textContent || '{}') || {}; } catch (e) { PAYLOAD = {}; }
    let winsList   = PAYLOAD.wins || [];
    let badgesList = PAYLOAD.badges || [];
    let isExpanded = false;
    let activeFilter = 'all';
    let searchQuery = '';

    // Generate deterministic UUID for personal wins
    function genUUID() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    }

    let activePersonalUuid = genUUID();

    // Toast feedback function
    function showToast(msg, isError = false) {
        const toast = document.getElementById('wvToastNotification');
        if (!toast) return;
        toast.textContent = msg;
        toast.style.background = isError ? 'rgba(239, 68, 68, 0.95)' : 'rgba(16, 185, 129, 0.95)';
        toast.style.display = 'block';
        setTimeout(() => { toast.style.display = 'none'; }, 3000);
    }

    // Icon map
    function getIconForTool(tool, cat) {
        const m = {
            'focus_block': '⏱',
            'daily_missions': '🎯',
            'identity_audit': '🧠',
            'rise_card': '📝',
            'panic_detector': '🛡',
            'brain_dump': '📖',
            'exam_readiness': '⚡',
            'fear_deconstructor': '🏹',
            'bug_tracker': '🐞',
            'power_zone': '⚡',
            'reset_engine': '🔄',
            'emergency_mode': '🚨',
            'personal': '✍️'
        };
        if (m[tool]) return m[tool];
        if (cat === 'FOCUS') return '⏱';
        if (cat === 'IDENTITY') return '🧠';
        if (cat === 'ACCURACY') return '🎯';
        if (cat === 'RESILIENCE') return '🛡';
        if (cat === 'EXAM EXECUTION') return '📝';
        if (cat === 'KNOWLEDGE') return '📖';
        return '🏆';
    }

    // Determine visual hierarchy level (1, 2, or 3)
    function getHierarchyLevel(w) {
        const cat = (w.category || '').toUpperCase();
        const tool = (w.source_tool || '').toLowerCase();
        const winType = (w.win_type || '').toLowerCase();

        if (winType === 'milestone' || cat === 'MILESTONE' || (w.xp >= 60) || w.pinned) {
            return 3;
        }
        if (['bug_tracker', 'identity_audit', 'fear_deconstructor', 'exam_readiness'].includes(tool) || ['ACCURACY', 'RESILIENCE', 'IDENTITY', 'READINESS'].includes(cat)) {
            return 2;
        }
        return 1;
    }

    function formatDateLabel(dateStr) {
        if (!dateStr) return '';
        if (dateStr === PAYLOAD.todayStr) return 'Today';
        const d = new Date(dateStr + 'T00:00:00');
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
    }

    function formatTimeLabel(dateTimeStr) {
        if (!dateTimeStr) return '';
        const d = new Date(dateTimeStr);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit', hour12: true });
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Render Today's Wins Daily Feed
    function renderTodayWinsFeed() {
        const container = document.getElementById('wvTodayWinsFeed');
        if (!container) return;

        const todayItems = winsList.filter(w => (w.date === PAYLOAD.todayStr));
        if (todayItems.length === 0) {
            container.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">🌱</div>
                    <div class="cnm-wv-empty-feed-title">Your first win is waiting.</div>
                    <div class="cnm-wv-empty-feed-sub">Your completed actions today will appear here.</div>
                </div>
            `;
            return;
        }

        container.innerHTML = `<div class="cnm-wv-today-feed-list">${todayItems.map(w => {
            const timeStr = formatTimeLabel(w.created_at) || 'Today';
            return `
                <div class="cnm-wv-today-row">
                    <div class="cnm-wv-today-left">
                        <span class="cnm-wv-today-check">✓</span>
                        <span class="cnm-wv-today-time">${timeStr}</span>
                        <span class="cnm-wv-today-text">${escapeHtml(w.title)}</span>
                    </div>
                    ${w.xp > 0 ? `<span class="cnm-wv-xp-tag">+${w.xp} XP</span>` : ''}
                </div>
            `;
        }).join('')}</div>`;
    }

    // Filter wins array against active filter and search query (EXACTLY 6 FILTERS)
    function getFilteredWins() {
        return winsList.filter(w => {
            // Filter tab check
            if (activeFilter === 'today' && w.date !== PAYLOAD.todayStr) return false;
            if (activeFilter === 'week') {
                const wDate = new Date((w.date || '') + 'T00:00:00');
                const now   = new Date();
                const diff  = (now - wDate) / 86400000;
                if (diff > 7) return false;
            }
            if (activeFilter === 'month') {
                const curMonth = PAYLOAD.todayStr.substring(0, 7);
                if (!(w.date || '').startsWith(curMonth)) return false;
            }
            if (activeFilter === 'auto' && !w.auto) return false;
            if (activeFilter === 'personal' && w.source_tool !== 'personal') return false;

            // Search query check across ALL fields
            if (searchQuery) {
                const q = searchQuery.toLowerCase();
                const hay = [
                    w.title, w.description, w.subject, w.chapter,
                    w.category, w.source_tool, w.source_event, w.date,
                    w.metric_value, w.win_type, w.badge_id
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }

            return true;
        });
    }

    // Render Timeline List (CRITICAL: 2 cards initially vs all cards when expanded)
    function renderRecentWinsTimeline() {
        const listEl = document.getElementById('wvTimelineList');
        const pillEl = document.getElementById('wvTimelineCounterPill');
        const btnTextEl = document.getElementById('wvViewAllBtnText');
        const wrapperEl = document.getElementById('wvTimelineWrapper');
        if (!listEl) return;

        if (winsList.length === 0) {
            if (pillEl) pillEl.textContent = 'Displaying 0 Wins';
            listEl.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">🌱</div>
                    <div class="cnm-wv-empty-feed-title">Your first win is waiting.</div>
                    <div class="cnm-wv-empty-feed-sub">Complete a study session or add a personal achievement to start your record.</div>
                </div>
            `;
            return;
        }

        const filtered = getFilteredWins();
        const totalFiltered = filtered.length;

        // Determine visible slice
        const visibleWins = isExpanded ? filtered : filtered.slice(0, 2);

        if (pillEl) {
            pillEl.textContent = `Displaying ${visibleWins.length} of ${totalFiltered} Wins`;
        }

        if (btnTextEl) {
            btnTextEl.textContent = isExpanded
                ? `↑ Show Less (Viewing All ${totalFiltered} Wins)`
                : `↓ View All ${totalFiltered} Wins`;
        }

        if (wrapperEl) {
            if (isExpanded) {
                wrapperEl.classList.add('expanded');
            } else {
                wrapperEl.classList.remove('expanded');
            }
        }

        if (visibleWins.length === 0) {
            const isSearch = searchQuery.length > 0;
            listEl.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">📭</div>
                    <div class="cnm-wv-empty-feed-title">${isSearch ? 'No matching wins found.' : 'No wins found here yet.'}</div>
                    <div class="cnm-wv-empty-feed-sub">${isSearch ? 'Try clearing your search query.' : 'Try selecting a different filter tab.'}</div>
                </div>
            `;
            return;
        }

        listEl.innerHTML = visibleWins.map(w => {
            const level = getHierarchyLevel(w);
            const icon = getIconForTool(w.source_tool, w.category);
            const dateLabel = formatDateLabel(w.date);
            const timeLabel = formatTimeLabel(w.created_at);
            const dateDisplay = timeLabel ? `${dateLabel} · ${timeLabel}` : dateLabel;
            const catClass = w.category === 'FOCUS' ? 'cnm-wv-cat-focus' : (
                w.category === 'ACCURACY' ? 'cnm-wv-cat-accuracy' : (
                    w.category === 'IDENTITY' ? 'cnm-wv-cat-identity' : 'cnm-wv-cat-milestone'
                )
            );

            return `
                <div class="cnm-wv-win-card-item cnm-wv-level-${level}" data-id="${w.id}">
                    <div class="cnm-wv-card-left">
                        <div class="cnm-wv-card-icon-box">${icon}</div>
                        <div class="cnm-wv-card-content">
                            <div class="cnm-wv-card-top-line">
                                <span class="cnm-wv-cat-tag ${catClass}">${escapeHtml(w.category)}</span>
                                ${level === 3 ? '<span class="cnm-wv-cat-tag cnm-wv-cat-milestone">MAJOR MILESTONE</span>' : ''}
                            </div>
                            <div class="cnm-wv-item-title">${escapeHtml(w.title)}</div>
                            ${w.description ? `<div class="cnm-wv-item-desc">${escapeHtml(w.description)}</div>` : ''}
                            <div class="cnm-wv-item-meta">
                                <span>${dateDisplay}</span>
                                <span class="cnm-wv-meta-dot">•</span>
                                <span class="cnm-wv-tool-tag">${escapeHtml(w.source_tool || 'CNM Tool')}</span>
                                ${w.subject ? `<span class="cnm-wv-meta-dot">•</span><span>${escapeHtml(w.subject)}</span>` : ''}
                            </div>
                        </div>
                    </div>
                    <div class="cnm-wv-card-right">
                        ${w.xp > 0 ? `<span class="cnm-wv-xp-tag">+${w.xp} XP</span>` : ''}
                        ${w.metric_value ? `<span class="cnm-wv-metric-tag">${escapeHtml(w.metric_value)}</span>` : ''}
                        <div class="cnm-wv-action-btn-group">
                            <button class="cnm-wv-pin-btn ${w.pinned ? 'pinned' : ''}" data-id="${w.id}" title="${w.pinned ? 'Unpin' : 'Pin Win'}">
                                ${w.pinned ? '📌' : '📍'}
                            </button>
                        </div>
                    </div>
                </div>
            `;
        }).join('');

        // Wire pin buttons
        listEl.querySelectorAll('.cnm-wv-pin-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                const id = Number(this.dataset.id);
                togglePinWin(id);
            });
        });
    }

    // Render "My Biggest Wins" Grid (Milestones & Pinned)
    function renderBiggestWins() {
        const container = document.getElementById('wvBiggestWinsContainer');
        if (!container) return;

        const milestones = winsList.filter(w => w.pinned || getHierarchyLevel(w) === 3).slice(0, 6);

        if (milestones.length === 0) {
            container.innerHTML = `
                <div class="cnm-wv-empty-feed">
                    <div class="cnm-wv-empty-feed-icon">📌</div>
                    <div class="cnm-wv-empty-feed-title">Your major milestones will appear here as your evidence grows.</div>
                    <div class="cnm-wv-empty-feed-sub">Pin any historical win to keep it featured here permanently.</div>
                </div>
            `;
            return;
        }

        container.innerHTML = `<div class="cnm-wv-biggest-grid">${milestones.map(m => `
            <div class="cnm-wv-biggest-card-item">
                <div class="cnm-wv-biggest-icon">${getIconForTool(m.source_tool, m.category)}</div>
                <div class="cnm-wv-biggest-body">
                    <div class="cnm-wv-biggest-title">${escapeHtml(m.title)}</div>
                    <div class="cnm-wv-biggest-meta">${m.subject ? escapeHtml(m.subject) + ' · ' : ''}${formatDateLabel(m.date)} ${m.xp > 0 ? `· <span class="cnm-text-gold cnm-u-font-bold">+${m.xp} XP</span>` : ''}</div>
                </div>
            </div>
        `).join('')}</div>`;
    }

    // Render Badges Grid with Simplified Student Language Popover Listeners
    function renderBadgesGrid() {
        const grid = document.getElementById('wvBadgesGrid');
        if (!grid) return;

        if (!Array.isArray(badgesList) || badgesList.length === 0) {
            grid.innerHTML = '<div class="cnm-wv-empty-feed"><div class="cnm-wv-empty-feed-sub">Collecting badge progress…</div></div>';
            return;
        }

        grid.innerHTML = badgesList.map(b => `
            <div class="cnm-wv-badge-card-item ${b.unlocked ? 'unlocked' : ''}" data-id="${b.id}">
                <div class="cnm-wv-badge-card-icon">${escapeHtml(b.icon)}</div>
                <div class="cnm-wv-badge-card-name">${escapeHtml(b.name)}</div>
                <div class="cnm-wv-badge-card-level">Level ${b.level || 1} ${b.unlocked ? '✓' : ''}</div>
                <div class="cnm-wv-badge-card-desc">${escapeHtml(b.description || '')}</div>
                <div class="cnm-wv-badge-card-progress">${escapeHtml(b.progress_text)}</div>
            </div>
        `).join('');

        // Wire badge popover modal click
        grid.querySelectorAll('.cnm-wv-badge-card-item').forEach(card => {
            card.addEventListener('click', function() {
                const bId = this.dataset.id;
                const badge = badgesList.find(b => b.id === bId);
                if (badge) openBadgeDetailModal(badge);
            });
        });
    }

    // Open Simplified Badge Detail Modal Popover (NO TECHNICAL DATA EXPOSED)
    function openBadgeDetailModal(b) {
        const modal = document.getElementById('wvBadgeDetailModal');
        const title = document.getElementById('wvBadgeModalTitle');
        const body  = document.getElementById('wvBadgeModalBody');
        if (!modal || !body) return;

        if (title) title.textContent = `${b.icon} ${b.name}`;

        body.innerHTML = `
            <div class="cnm-wv-badge-popover-content">
                <div class="cnm-wv-badge-popover-header">
                    <div class="cnm-wv-badge-popover-icon">${escapeHtml(b.icon)}</div>
                    <div>
                        <div class="cnm-wv-badge-popover-name">${escapeHtml(b.name)}</div>
                        <div class="cnm-wv-badge-popover-level">Level ${b.level} ${b.unlocked ? '· Unlocked' : '· In Progress'}</div>
                    </div>
                </div>
                <div class="cnm-wv-badge-popover-grid">
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">What it means</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.description || 'Complete activities to level up this badge.')}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Your progress</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.progress_text)}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Current level</div>
                        <div class="cnm-wv-badge-popover-val">Level ${b.level}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Next level</div>
                        <div class="cnm-wv-badge-popover-val cnm-text-gold">${escapeHtml(b.next_requirement || 'Max level achieved!')}</div>
                    </div>
                    <div class="cnm-wv-badge-popover-card">
                        <div class="cnm-wv-badge-popover-label">Based on</div>
                        <div class="cnm-wv-badge-popover-val">${escapeHtml(b.evidence_summary || 'Your completed study wins.')}</div>
                    </div>
                </div>
            </div>
        `;

        modal.style.display = 'flex';
    }

    // Toggle Pin state
    function togglePinWin(id) {
        const item = winsList.find(w => w.id === id);
        if (item) {
            item.pinned = !item.pinned;
            renderRecentWinsTimeline();
            renderBiggestWins();
        }
    }

    // Sync from REST API with Error & Skeleton Loading Handlers
    async function syncCanonicalWinVaultFromRest() {
        const errorContainer = document.getElementById('wvErrorContainer');

        try {
            if (errorContainer) errorContainer.style.display = 'none';

            // 1. Fetch Summary
            const sumUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/summary';
            const sumRes = await fetch(sumUrl, {
                method: 'GET',
                headers: { 'X-WP-Nonce': PAYLOAD.restNonce },
                credentials: 'same-origin'
            });
            if (!sumRes.ok) throw new Error('Summary HTTP error ' + sumRes.status);
            const sumData = await sumRes.json();
            const summary = sumData?.summary || {};

            // Update Header Stats
            const totalEl  = document.getElementById('wvMetricTotalWins');
            const xpEl     = document.getElementById('wvMetricTotalXp');
            const monthEl  = document.getElementById('wvMetricMonthWins');
            const streakEl = document.getElementById('wvMetricStreakDays');

            if (totalEl && summary.total_wins !== undefined)  totalEl.textContent = summary.total_wins.toLocaleString();
            if (xpEl && summary.total_xp !== undefined)        xpEl.textContent = '+' + summary.total_xp.toLocaleString() + ' XP';
            if (monthEl && summary.wins_this_month !== undefined) monthEl.textContent = summary.wins_this_month.toLocaleString();
            if (streakEl && summary.streak_days !== undefined) streakEl.textContent = summary.streak_days > 0 ? `${summary.streak_days} Days` : '0 Days';

            if (Array.isArray(summary.badges)) {
                badgesList = summary.badges;
                renderBadgesGrid();
            }

            // 2. Fetch History
            const histUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/history?limit=1000';
            const histRes = await fetch(histUrl, {
                method: 'GET',
                headers: { 'X-WP-Nonce': PAYLOAD.restNonce },
                credentials: 'same-origin'
            });
            if (!histRes.ok) throw new Error('History HTTP error ' + histRes.status);
            const histData = await histRes.json();
            const items = histData?.items || histData?.wins || [];

            if (Array.isArray(items)) {
                const pinnedSet = new Set(winsList.filter(w => w.pinned).map(w => w.id));
                winsList = items.map(hw => {
                    const meta = is_string(hw.metadata_json) ? (JSON.parse(hw.metadata_json || '{}')) : (hw.metadata_json || {});
                    const cAt  = hw.created_at || 'now';
                    return {
                        id: Number(hw.win_id || hw.id),
                        title: hw.title || 'Achievement Unlocked',
                        description: hw.description || '',
                        subject: meta.subject || hw.category || '',
                        chapter: meta.chapter || '',
                        category: (hw.category || 'EXECUTION').toUpperCase(),
                        win_type: hw.win_type || 'standard',
                        date: cAt ? cAt.substring(0, 10) : PAYLOAD.todayStr,
                        created_at: cAt,
                        auto: true,
                        xp: parseInt(hw.xp_earned || 50, 10),
                        source_tool: hw.source_tool || 'general',
                        source_event: hw.source_event || 'action_completed',
                        reference_id: hw.event_key || '',
                        metric_value: hw.metric_value || null,
                        pinned: pinnedSet.has(Number(hw.win_id))
                    };
                });

                renderTodayWinsFeed();
                renderRecentWinsTimeline();
                renderBiggestWins();
            }

        } catch(err) {
            console.error('[CANONICAL WIN VAULT] REST sync error:', err);
            if (errorContainer) errorContainer.style.display = 'block';
        }
    }

    // Wire Event Handlers
    function initHandlers() {
        // Retry Button
        document.getElementById('wvRetryFetchBtn')?.addEventListener('click', () => {
            syncCanonicalWinVaultFromRest();
        });

        // View All / Show Less Toggle
        document.getElementById('wvViewAllToggleBtn')?.addEventListener('click', () => {
            isExpanded = !isExpanded;
            renderRecentWinsTimeline();
        });

        // Filter Tabs (EXACTLY 6 TABS)
        document.querySelectorAll('.cnm-wv-tab').forEach(tab => {
            tab.addEventListener('click', function() {
                document.querySelectorAll('.cnm-wv-tab').forEach(t => t.classList.remove('active'));
                this.classList.add('active');
                activeFilter = this.dataset.filter;
                renderRecentWinsTimeline();
            });
        });

        // Search Input
        document.getElementById('wvSearchInput')?.addEventListener('input', function() {
            searchQuery = this.value.trim();
            renderRecentWinsTimeline();
        });

        // CTA: Plan Tomorrow's Sessions
        document.getElementById('wvPlanTomorrowCtaBtn')?.addEventListener('click', function(e) {
            e.preventDefault();
            const navLink = document.querySelector('.cnm-nav-link[data-target="refocus-power-planner"]');
            if (navLink) {
                navLink.click();
            } else {
                window.location.hash = 'refocus-power-planner';
            }
        });

        // Personal Win Modal Trigger
        const modal = document.getElementById('wvAddPersonalWinModal');
        const openBtn = document.getElementById('wvOpenPersonalModalBtn');
        const closeBtn = document.getElementById('wvClosePersonalModalBtn');
        const cancelBtn = document.getElementById('wvModalCancelBtn');
        const saveBtn = document.getElementById('wvModalSaveBtn');

        if (openBtn && modal) {
            openBtn.addEventListener('click', () => {
                activePersonalUuid = genUUID(); // Generate idempotency UUID ONCE when opening modal
                modal.style.display = 'flex';
            });
        }
        if (closeBtn && modal) {
            closeBtn.addEventListener('click', () => { modal.style.display = 'none'; });
        }
        if (cancelBtn && modal) {
            cancelBtn.addEventListener('click', () => { modal.style.display = 'none'; });
        }

        // Save Personal Win Handler
        if (saveBtn) {
            saveBtn.addEventListener('click', async () => {
                const titleInput = document.getElementById('wvModalInputTitle');
                const catInput   = document.getElementById('wvModalInputCategory');
                const subjInput  = document.getElementById('wvModalInputSubject');
                const dateInput  = document.getElementById('wvModalInputDate');
                const metricInput= document.getElementById('wvModalInputMetric');
                const descInput  = document.getElementById('wvModalInputDesc');
                const errEl      = document.getElementById('wvModalErrorMsg');

                const title = titleInput ? titleInput.value.trim() : '';
                if (!title) {
                    if (errEl) { errEl.textContent = 'Achievement title is required.'; errEl.style.display = 'block'; }
                    return;
                }
                if (errEl) errEl.style.display = 'none';

                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving…';

                // Reuse exact same activePersonalUuid for retries
                const recordPayload = {
                    student_id: PAYLOAD.studentId,
                    title: title,
                    description: descInput ? descInput.value.trim() : '',
                    category: catInput ? catInput.value : 'PERSONAL',
                    subject: subjInput ? subjInput.value : '',
                    metric_value: metricInput ? metricInput.value.trim() : null,
                    win_type: 'personal',
                    source_tool: 'personal',
                    source_event: 'personal_win_created',
                    event_key: `personal_${PAYLOAD.studentId}_${activePersonalUuid}`,
                    xp_earned: 50,
                    created_at: dateInput && dateInput.value ? dateInput.value + ' 12:00:00' : PAYLOAD.todayStr + ' 12:00:00'
                };

                try {
                    const recordUrl = PAYLOAD.restBaseUrl + 'dashboard/win-vault/record';
                    const res = await fetch(recordUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': PAYLOAD.restNonce
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify(recordPayload)
                    });

                    const data = await res.json();
                    if (!data.success) {
                        throw new Error(data.error || 'Failed to save win record.');
                    }

                    // Success lifecycle
                    if (titleInput) titleInput.value = '';
                    if (descInput)  descInput.value = '';
                    if (metricInput) metricInput.value = '';
                    if (modal) modal.style.display = 'none';

                    showToast('✓ Personal Win recorded successfully (+50 XP)!');

                    // Emit Student OS Real-time event
                    window.dispatchEvent(new CustomEvent('cnm:win-recorded', {
                        detail: {
                            winId: data.win?.win_id,
                            studentId: PAYLOAD.studentId,
                            sourceTool: 'personal',
                            sourceEvent: 'personal_win_created'
                        }
                    }));

                    await syncCanonicalWinVaultFromRest();

                } catch(err) {
                    console.error('[PERSONAL WIN] Save error:', err);
                    if (errEl) { errEl.textContent = err.message || 'Error saving personal win.'; errEl.style.display = 'block'; }
                    showToast('Failed to save personal win.', true);
                } finally {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save Win Entry';
                }
            });
        }

        // Close Badge Modal
        document.getElementById('wvCloseBadgeModalBtn')?.addEventListener('click', () => {
            const badgeModal = document.getElementById('wvBadgeDetailModal');
            if (badgeModal) badgeModal.style.display = 'none';
        });

        // Student OS Listeners for real-time reactivity
        window.addEventListener('cnm:win-recorded', function() {
            syncCanonicalWinVaultFromRest();
        });

        window.addEventListener('cnm:planner-updated', function() {
            syncCanonicalWinVaultFromRest();
        });

        window.addEventListener('cnm:page:changed', function(e) {
            const tid = e && e.detail && e.detail.targetId;
            if (!tid || tid.indexOf('win-vault') !== -1) {
                syncCanonicalWinVaultFromRest();
            }
        });

        window.addEventListener('hashchange', function() {
            const h = window.location.hash || '';
            if (h.indexOf('win-vault') !== -1) {
                syncCanonicalWinVaultFromRest();
            }
        });
    }

    function is_string(val) {
        return typeof val === 'string';
    }

    // Initial Execution
    renderTodayWinsFeed();
    renderRecentWinsTimeline();
    renderBiggestWins();
    renderBadgesGrid();
    initHandlers();
})();
});
