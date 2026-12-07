/**
 * CNM Student OS - Interactive Study Planner Client-side Controller & Integrations
 */
document.addEventListener('DOMContentLoaded', () => {
    // 1. Determine Environment & Routing Scope
    const isRefocusPage = window.location.pathname.includes('/refocus');
    const hasStudyPlanner = document.getElementById('page-study-planner');

    if (isRefocusPage) {
        initRefocusIntegration();
    }

    if (hasStudyPlanner) {
        initStudyPlannerModule();
    }
});

/**
 * REFOCUS POMODORO TIMER WORKSPACE INTEGRATION
 */
function initRefocusIntegration() {
    const urlParams = new URLSearchParams(window.location.search);
    const paramSubject = urlParams.get('subject_id');
    const paramTopic = urlParams.get('topic_id');
    const paramSubTopic = urlParams.get('sub_topic_id');
    const paramTaskId = urlParams.get('planner_task_id');

    if (!paramTaskId) return;

    // Grab Refocus dropdown selector elements
    const selectSubject = document.getElementById('subject_id');
    const selectTopic = document.getElementById('topic_id');
    const selectSubTopic = document.getElementById('sub_topic_id');

    // Pre-populate cascading subject/topic selector values from query string
    if (selectSubject && paramSubject) {
        selectSubject.value = paramSubject;
        if (typeof window.filterTopics === 'function') {
            window.filterTopics();
            if (selectTopic && paramTopic) {
                selectTopic.value = paramTopic;
                if (typeof window.filterSubTopics === 'function') {
                    window.filterSubTopics();
                    if (selectSubTopic && paramSubTopic) {
                        selectSubTopic.value = paramSubTopic;
                    }
                }
            }
        }
    }

    // Intercept Refocus REST API post requests to update the Study Planner task metrics
    const originalFetch = window.fetch;
    window.fetch = function(url, options) {
        const isSaveSession = url.includes('/refocus/session') &&
            !url.includes('/sync') &&
            !url.includes('/edit') &&
            !url.includes('/delete') &&
            !url.includes('/active');
        if (isSaveSession && options && options.method === 'POST') {
            try {
                const body = JSON.parse(options.body);
                return originalFetch(url, options).then(response => {
                    if (response.ok) {
                        const wpNonce = options.headers['X-WP-Nonce'] || '';

                        // Send task sync request to Study Planner REST API
                        originalFetch('/wp-json/cnm-dashboard/v1/planner/focus', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': wpNonce
                            },
                            body: JSON.stringify({
                                task_id: parseInt(paramTaskId),
                                focus_seconds: body.duration_seconds || 0,
                                is_completed: true // Standard complete logs completion state
                            })
                        })
                        .then(res => res.json())
                        .then(syncData => {
                            console.log('Study Planner task focus metrics synchronized:', syncData);
                        })
                        .catch(err => {
                            console.error('Failed to sync Study Planner task metrics:', err);
                        });
                    }
                    return response;
                });
            } catch (e) {
                console.error('Error parsing refocus session telemetry intercept:', e);
            }
        }
        return originalFetch(url, options);
    };
}

/**
 * STUDY PLANNER MODULE CLIENT CONTROLLER
 */
function initStudyPlannerModule() {
    let activeFilterSubject = 'All';
    let plannerTasks = [];
    let isSubmitting = false; // Duplicate-submission guard
    let plannerDTF = null;    // CNMDateTimeField instance for this module

    // ─── Initialize DateTimeField ─────────────────────────────────────
    const dtfContainer = document.getElementById('planner-due-datetime-field');
    if (dtfContainer && typeof CNMDateTimeField !== 'undefined') {
        plannerDTF = new CNMDateTimeField({
            container:   dtfContainer,
            dateId:      'planner_due_date',
            timeId:      'planner_due_time',
            required:    true,
            defaultTime: '18:00',
            dateLabel:   'Due Date',
            timeLabel:   'Due Time',
            onChange:    (iso) => {
                // Keep hidden #due_date in sync for any legacy code paths
                const hiddenInput = document.getElementById('due_date');
                if (hiddenInput) hiddenInput.value = iso;
            }
        });
    }

    // ─── Toast Notification System ────────────────────────────────────

    /**
     * Show a dismissable toast notification.
     *
     * @param {string} message
     * @param {'success'|'error'|'info'} type
     * @param {number} [duration=4000]
     */
    function showPlannerToast(message, type = 'success', duration = 4000) {
        const container = document.getElementById('cnm-planner-toast-container');
        if (!container) return;

        const icons = { success: '✓', error: '⚠', info: 'ℹ' };
        const toast = document.createElement('div');
        toast.className = `cnm-toast cnm-toast-${type}`;
        toast.innerHTML = `
            <span class="cnm-toast-icon" aria-hidden="true">${icons[type] || icons.info}</span>
            <span class="cnm-toast-body">${message}</span>
        `;
        toast.setAttribute('role', 'status');
        toast.addEventListener('click', () => dismissToast(toast));

        container.appendChild(toast);

        const timer = setTimeout(() => dismissToast(toast), duration);
        toast._dismissTimer = timer;
    }

    function dismissToast(toast) {
        if (toast._dismissTimer) clearTimeout(toast._dismissTimer);
        toast.classList.add('leaving');
        toast.addEventListener('animationend', () => toast.remove(), { once: true });
    }

    // ─── Button Loading State ─────────────────────────────────────────

    /**
     * Toggle the submit button between active and loading states.
     *
     * @param {boolean} isLoading
     */
    function setSubmitLoading(isLoading) {
        const btn     = document.getElementById('planner-submit-btn');
        const text    = document.getElementById('planner-submit-text');
        const spinner = document.getElementById('planner-submit-spinner');
        if (!btn) return;

        btn.disabled = isLoading;
        if (text)    text.textContent = isLoading ? 'Saving…' : 'Add to Study Planner';
        if (spinner) spinner.style.display = isLoading ? 'inline-block' : 'none';
    }

    // ─── Form Validation ──────────────────────────────────────────────

    /**
     * Show an inline error on a specific field.
     *
     * @param {string} fieldId   — The input element ID
     * @param {string} message   — Error message text
     */
    function showFieldError(fieldId, message) {
        const input = document.getElementById(fieldId);
        const error = document.getElementById(`${fieldId}-error`);
        if (input) input.classList.add('cnm-input-error');
        if (error) {
            error.textContent = message;
            error.classList.add('visible');
        }
        // Auto-clear when the user corrects the field
        if (input) {
            const clearOnce = () => {
                clearFieldError(fieldId);
                input.removeEventListener('input',  clearOnce);
                input.removeEventListener('change', clearOnce);
            };
            input.addEventListener('input',  clearOnce);
            input.addEventListener('change', clearOnce);
        }
    }

    /**
     * Clear inline error state from a specific field.
     *
     * @param {string} fieldId
     */
    function clearFieldError(fieldId) {
        const input = document.getElementById(fieldId);
        const error = document.getElementById(`${fieldId}-error`);
        if (input) input.classList.remove('cnm-input-error');
        if (error) {
            error.textContent = '';
            error.classList.remove('visible');
        }
    }

    /**
     * Clear all inline validation errors from the form.
     */
    function clearAllFieldErrors() {
        ['task_title', 'subject_tag'].forEach(clearFieldError);
        if (plannerDTF) plannerDTF.clearError();
    }

    /**
     * Validate the full planner form client-side.
     * Focuses the first invalid field automatically.
     *
     * @returns {boolean} true if all valid
     */
    function validatePlannerForm() {
        clearAllFieldErrors();
        let firstInvalidEl = null;

        const title   = document.getElementById('task_title');
        const tag     = document.getElementById('subject_tag');

        // 1. Task title
        if (!title || !title.value.trim()) {
            showFieldError('task_title', 'Please enter a task description.');
            firstInvalidEl = firstInvalidEl || title;
        } else if (title.value.trim().length > 255) {
            showFieldError('task_title', 'Task description cannot exceed 255 characters.');
            firstInvalidEl = firstInvalidEl || title;
        }

        // 2. Subject tag
        if (!tag || !tag.value) {
            showFieldError('subject_tag', 'Please select a subject category.');
            firstInvalidEl = firstInvalidEl || tag;
        }

        // 3. Due date/time via DateTimeField component
        if (plannerDTF) {
            const dtfResult = plannerDTF.validate();
            if (!dtfResult.valid) {
                plannerDTF.markError(dtfResult.message, dtfResult.field || 'date');
                if (!firstInvalidEl) {
                    plannerDTF.focus(dtfResult.field || 'date');
                    return false; // DTF will handle focus itself
                }
            }
        } else {
            // Fallback: hidden input check
            const dueDate = document.getElementById('due_date');
            if (!dueDate || !dueDate.value) {
                firstInvalidEl = firstInvalidEl || dueDate;
            }
        }

        // Focus and scroll to first invalid field
        if (firstInvalidEl) {
            firstInvalidEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
            firstInvalidEl.focus();
            return false;
        }

        return true;
    }

    // ─── Form Reset ───────────────────────────────────────────────────

    /**
     * Full form reset including all hidden fields and DateTimeField.
     */
    function clearPlannerForm() {
        const form = document.getElementById('planner-task-form');
        if (form) form.reset();
        // Restore slider display text after native reset
        const durationDisplay = document.getElementById('duration-display');
        if (durationDisplay) durationDisplay.textContent = '30 mins';
        // Clear hidden linking fields
        ['task_subject_id', 'task_topic_id', 'task_sub_topic_id', 'due_date'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.value = '';
        });
        // Reset DateTimeField component
        if (plannerDTF) plannerDTF.reset();
        clearAllFieldErrors();
    }

    // ─── Setup Suggestion Populator ───────────────────────────────────

    window.populateSuggestion = function(title, tag, duration, subjectId, topicId, subTopicId) {
        const titleInput    = document.getElementById('task_title');
        const tagSelect     = document.getElementById('subject_tag');
        const durationSlider = document.getElementById('estimated_minutes');

        if (titleInput) titleInput.value = title;
        if (tagSelect)  tagSelect.value  = tag;
        if (durationSlider) {
            durationSlider.value = duration;
            document.getElementById('duration-display').textContent = duration + ' mins';
        }

        // Set hidden pre-selection keys
        document.getElementById('task_subject_id').value  = subjectId  || '';
        document.getElementById('task_topic_id').value    = topicId    || '';
        document.getElementById('task_sub_topic_id').value = subTopicId || '';

        // Clear any lingering validation errors
        clearAllFieldErrors();

        // Form focus and scroll
        if (titleInput) titleInput.focus();
        const formCard = document.getElementById('planner-form-card');
        if (formCard) {
            formCard.scrollIntoView({ behavior: 'smooth' });
        }
    };

    // ─── Filter selector toggles ──────────────────────────────────────

    window.setPlannerFilter = function(subject, btnElement) {
        activeFilterSubject = subject;
        document.querySelectorAll('.filter-tag-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        if (btnElement) {
            btnElement.classList.add('active');
        }
        renderPlannerTasks();
    };

    // ─── Toggle Task Complete ─────────────────────────────────────────

    window.toggleTaskComplete = function(taskId, currentStatus) {
        const restUrl   = window.cnmPlannerConfig.restUrl;
        const nonce     = window.cnmPlannerConfig.nonce;
        const nextStatus = currentStatus === 'completed' ? 'planned' : 'completed';

        fetch(`${restUrl}/planner/tasks`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify({ task_id: taskId, status: nextStatus })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                const label = nextStatus === 'completed' ? '✓ Task marked complete!' : 'Task moved back to planned.';
                showPlannerToast(label, nextStatus === 'completed' ? 'success' : 'info');
                loadPlannerModuleData();
            } else {
                showPlannerToast('Could not update task: ' + (data.error || 'Unknown error'), 'error');
            }
        })
        .catch(err => {
            console.error('Failed to update task state:', err);
            showPlannerToast('Connection error. Could not update task.', 'error');
        });
    };

    // ─── Delete Task ──────────────────────────────────────────────────

    window.deletePlannerTask = async function(taskId) {
        const confirmed = window.CNMUI
            ? await window.CNMUI.confirm('Are you sure you want to permanently delete this study task?', {
                title: 'Delete Study Task',
                confirmText: 'Delete Task',
                cancelText: 'Cancel',
                danger: true
            })
            : false;
        if (!confirmed) return;

        const restUrl = window.cnmPlannerConfig.restUrl;
        const nonce   = window.cnmPlannerConfig.nonce;

        fetch(`${restUrl}/planner/tasks`, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            },
            body: JSON.stringify({ task_id: taskId })
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                showPlannerToast('Task deleted successfully.', 'info');
                loadPlannerModuleData();
            } else {
                showPlannerToast('Could not delete task: ' + (data.error || 'Unknown error'), 'error');
            }
        })
        .catch(err => {
            console.error('Failed to delete task:', err);
            showPlannerToast('Connection error. Could not delete task.', 'error');
        });
    };

    // ─── Create Study Task ────────────────────────────────────────────

    /**
     * Handle study task submission with:
     *  - duplicate-submission guard (isSubmitting flag + button disable)
     *  - client-side validation with field focus
     *  - loading state on button
     *  - success toast + form clear + immediate task list refresh
     *  - error toast — never silent
     */
    window.submitPlannerTask = function() {
        // Guard: prevent concurrent submissions
        if (isSubmitting) return;

        const restUrl = window.cnmPlannerConfig.restUrl;
        const nonce   = window.cnmPlannerConfig.nonce;

        // Client-side validation (focuses first invalid field)
        if (!validatePlannerForm()) return;

        // Collect field values
        const title    = document.getElementById('task_title').value.trim();
        const tag      = document.getElementById('subject_tag').value;
        const estimated = parseInt(document.getElementById('estimated_minutes').value, 10);
        const desc     = document.getElementById('task_description').value.trim();

        // Get combined ISO datetime from DateTimeField component (or hidden fallback)
        let due = '';
        if (plannerDTF) {
            due = plannerDTF.getISO();
        } else {
            due = (document.getElementById('due_date') || {}).value || '';
        }

        // Collect subject taxonomy linking IDs
        let subjectId  = document.getElementById('task_subject_id').value;
        let topicId    = document.getElementById('task_topic_id').value;
        let subTopicId = document.getElementById('task_sub_topic_id').value;

        // Try mapping manual subject tag to active database taxonomy key
        if (!subjectId && window.cnmAcademicSubjects) {
            const matched = window.cnmAcademicSubjects.find(s =>
                s.subject_name.toLowerCase() === tag.toLowerCase() ||
                ((tag.toLowerCase() === 'mathematics' || tag.toLowerCase() === 'math') &&
                 (s.subject_name.toLowerCase() === 'math' || s.subject_name.toLowerCase() === 'mathematics'))
            );
            if (matched) subjectId = matched.subject_id;
        }

        const payload = {
            task_title:         title,
            subject_tag:        tag,
            estimated_minutes:  estimated,
            due_date:           due,  // combined ISO string → backend remains unchanged
            task_description:   desc,
            subject_id:         subjectId  ? parseInt(subjectId,  10) : null,
            topic_id:           topicId    ? parseInt(topicId,    10) : null,
            sub_topic_id:       subTopicId ? parseInt(subTopicId, 10) : null,
            student_id:         window.cnmPlannerConfig.studentId
        };

        // Lock submission
        isSubmitting = true;
        setSubmitLoading(true);

        fetch(`${restUrl}/planner/tasks`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce':   nonce
            },
            body: JSON.stringify(payload)
        })
        .then(res => {
            if (!res.ok) {
                return res.json().then(errBody => {
                    throw new Error(errBody.error || `Server responded with status ${res.status}.`);
                });
            }
            return res.json();
        })
        .then(data => {
            if (data.success) {
                showPlannerToast('✓ Task added to your Study Planner!', 'success');
                clearPlannerForm();
                loadPlannerModuleData();
            } else {
                throw new Error(data.error || 'The server rejected the task. Please try again.');
            }
        })
        .catch(err => {
            console.error('Study Planner: task creation failed:', err);
            const message = err.message || 'Connection error. Please check your network and try again.';
            showPlannerToast(message, 'error', 6000);
        })
        .finally(() => {
            isSubmitting = false;
            setSubmitLoading(false);
        });
    };

    // ─── Prevent Enter key double-submit ──────────────────────────────
    const plannerForm = document.getElementById('planner-task-form');
    if (plannerForm) {
        plannerForm.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
                if (!isSubmitting) submitPlannerTask();
            }
        });
    }

    // ─── Data Loading ─────────────────────────────────────────────────

    /**
     * Fetch tasks list and metrics.
     */
    function loadPlannerModuleData() {
        document.getElementById('planner-skeleton-loader').style.display = 'flex';
        document.getElementById('agenda-section-overdue').style.display  = 'none';
        document.getElementById('agenda-section-today').style.display    = 'none';
        document.getElementById('agenda-section-upcoming').style.display = 'none';
        document.getElementById('agenda-section-completed').style.display = 'none';
        document.getElementById('planner-empty-state').style.display     = 'none';

        const restUrl   = window.cnmPlannerConfig.restUrl;
        const nonce     = window.cnmPlannerConfig.nonce;
        const studentId = window.cnmPlannerConfig.studentId;

        fetch(`${restUrl}/planner/tasks?student_id=${studentId}`, {
            headers: { 'X-WP-Nonce': nonce }
        })
        .then(res => res.json())
        .then(data => {
            document.getElementById('planner-skeleton-loader').style.display = 'none';
            if (data.success && Array.isArray(data.data)) {
                plannerTasks = data.data;
                renderPlannerTasks();
            }
        })
        .catch(err => {
            document.getElementById('planner-skeleton-loader').style.display = 'none';
            console.error('Error fetching study task lists:', err);
            showPlannerToast('Could not load tasks. Please refresh the page.', 'error');
        });

        loadPlannerMetrics();
    }

    /**
     * Fetch and update metrics cards.
     */
    function loadPlannerMetrics() {
        const restUrl   = window.cnmPlannerConfig.restUrl;
        const nonce     = window.cnmPlannerConfig.nonce;
        const studentId = window.cnmPlannerConfig.studentId;

        fetch(`${restUrl}/planner/metrics?student_id=${studentId}`, {
            headers: { 'X-WP-Nonce': nonce }
        })
        .then(res => res.json())
        .then(data => {
            if (data.success && data.data) {
                const m = data.data;
                document.getElementById('metric-execution-rate').textContent = (m.today_execution_percent || 0) + '%';
                document.getElementById('metric-planned-time').innerHTML = (m.today_planned_minutes || 0) + ' <span style="font-size:12px; color: var(--text-muted);">mins</span>';
                document.getElementById('metric-completed-time').innerHTML = (m.today_completed_minutes || 0) + ' <span style="font-size:12px; color: var(--text-muted);">mins</span>';
                document.getElementById('metric-overdue-tasks').textContent = m.overdue_tasks_count || 0;
                document.getElementById('metric-pending-tasks').textContent = m.pending_tasks_count || 0;
            }
        })
        .catch(err => console.error('Error loading study planner metrics:', err));
    }

    // ─── Task Rendering ───────────────────────────────────────────────

    /**
     * Categorize and render list agenda items.
     */
    function renderPlannerTasks() {
        const overdueCont   = document.getElementById('overdue-items-container');
        const todayCont     = document.getElementById('today-items-container');
        const upcomingCont  = document.getElementById('upcoming-items-container');
        const completedCont = document.getElementById('completed-items-container');

        overdueCont.innerHTML   = '';
        todayCont.innerHTML     = '';
        upcomingCont.innerHTML  = '';
        completedCont.innerHTML = '';

        // Filter list by selected subject
        const filtered = activeFilterSubject === 'All'
            ? plannerTasks
            : plannerTasks.filter(t => t.subject_tag === activeFilterSubject);

        if (filtered.length === 0) {
            document.getElementById('agenda-section-overdue').style.display   = 'none';
            document.getElementById('agenda-section-today').style.display     = 'none';
            document.getElementById('agenda-section-upcoming').style.display  = 'none';
            document.getElementById('agenda-section-completed').style.display = 'none';
            document.getElementById('planner-empty-state').style.display      = 'block';
            return;
        }

        document.getElementById('planner-empty-state').style.display = 'none';

        let countOverdue = 0, countToday = 0, countUpcoming = 0, countCompleted = 0;

        filtered.forEach(task => {
            const html = createTaskCardHtml(task);

            if (task.status === 'completed') {
                completedCont.insertAdjacentHTML('beforeend', html);
                countCompleted++;
            } else {
                const isTaskOverdue = new Date(task.due_date) < new Date() && !isToday(task.due_date);
                if (isTaskOverdue) {
                    overdueCont.insertAdjacentHTML('beforeend', html);
                    countOverdue++;
                } else if (isToday(task.due_date)) {
                    todayCont.insertAdjacentHTML('beforeend', html);
                    countToday++;
                } else {
                    upcomingCont.insertAdjacentHTML('beforeend', html);
                    countUpcoming++;
                }
            }
        });

        // Set section wrapper visibilities
        document.getElementById('agenda-section-overdue').style.display   = countOverdue   > 0 ? 'block' : 'none';
        document.getElementById('agenda-section-today').style.display     = countToday     > 0 ? 'block' : 'none';
        document.getElementById('agenda-section-upcoming').style.display  = countUpcoming  > 0 ? 'block' : 'none';
        document.getElementById('agenda-section-completed').style.display = countCompleted > 0 ? 'block' : 'none';
    }

    // ─── Date Helpers ─────────────────────────────────────────────────

    function isToday(dateStr) {
        const today = new Date();
        const date  = new Date(dateStr);
        return date.getDate()     === today.getDate()     &&
               date.getMonth()    === today.getMonth()    &&
               date.getFullYear() === today.getFullYear();
    }

    function formatDueDate(dateStr) {
        const date    = new Date(dateStr);
        const options = { hour: '2-digit', minute: '2-digit', hour12: true };
        const timePart = date.toLocaleTimeString([], options);

        if (isToday(dateStr)) return `Today, ${timePart}`;

        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        if (date.getDate()     === tomorrow.getDate()     &&
            date.getMonth()    === tomorrow.getMonth()    &&
            date.getFullYear() === tomorrow.getFullYear()) {
            return `Tomorrow, ${timePart}`;
        }

        const yesterday = new Date();
        yesterday.setDate(yesterday.getDate() - 1);
        if (date.getDate()     === yesterday.getDate()     &&
            date.getMonth()    === yesterday.getMonth()    &&
            date.getFullYear() === yesterday.getFullYear()) {
            return `Yesterday, ${timePart}`;
        }

        return `${date.toLocaleDateString([], { month: 'short', day: 'numeric' })}, ${timePart}`;
    }

    // ─── Task Card Rendering ──────────────────────────────────────────

    function getTagBadgeStyle(tag) {
        switch (tag) {
            case 'Math':
            case 'Mathematics':
                return 'background: rgba(212,175,55,0.1); border: 1px solid rgba(212,175,55,0.3); color: var(--primary-gold);';
            case 'Physics':
                return 'background: rgba(139,92,246,0.1); border: 1px solid rgba(139,92,246,0.3); color: var(--primary-purple);';
            case 'Chemistry':
                return 'background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.3); color: var(--primary-emerald);';
            case 'Biology':
                return 'background: rgba(244,63,94,0.1); border: 1px solid rgba(244,63,94,0.3); color: #fb7185;';
            default:
                return 'background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); color: var(--text-secondary);';
        }
    }

    function createTaskCardHtml(task) {
        const badgeStyle    = getTagBadgeStyle(task.subject_tag);
        const formattedDate = formatDueDate(task.due_date);
        const isOverdue     = new Date(task.due_date) < new Date() && !isToday(task.due_date);
        const dateColor     = isOverdue ? 'color: var(--color-danger); font-weight:700;' : 'color: var(--text-secondary);';

        const isCompleted = task.status === 'completed';
        const checkClass  = isCompleted ? 'checked' : '';
        const checkIcon   = isCompleted ? '✓' : '';

        const durationText = `${task.estimated_minutes}m estimated` +
            (task.actual_minutes > 0
                ? ` • ${task.actual_minutes}m focus (${task.focus_sessions_count} block${task.focus_sessions_count > 1 ? 's' : ''})`
                : '');

        // Generate Refocus button link pre-selecting parameters
        let refocusBtnHtml = '';
        if (!isCompleted) {
            const queryParams = new URLSearchParams({
                planner_task_id: task.id,
                subject_id:      task.subject_id  || '',
                topic_id:        task.topic_id    || '',
                sub_topic_id:    task.sub_topic_id || ''
            });
            refocusBtnHtml = `
                <a href="/refocus?${queryParams.toString()}" class="cnm-btn" style="background: rgba(139, 92, 246, 0.1); border: 1px solid rgba(139, 92, 246, 0.3); color: #c084fc; padding: 6px 12px; font-size: 11px; font-weight: 700; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 4px;" onmouseover="this.style.background='rgba(139, 92, 246, 0.2)'" onmouseout="this.style.background='rgba(139, 92, 246, 0.1)'">
                    ⚡ Focus
                </a>
            `;
        }

        return `
            <div class="planner-task-item" id="planner-task-${task.id}">
                <div class="planner-checkbox ${checkClass}" onclick="toggleTaskComplete(${task.id}, '${task.status}')">
                    ${checkIcon}
                </div>
                <div class="planner-task-details">
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong style="color: #fff; font-size: 14px; ${isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : ''}">${task.task_title}</strong>
                        <span class="planner-task-badge" style="${badgeStyle}">${task.subject_tag}</span>
                    </div>
                    ${task.task_description ? `<p style="font-size: 12.5px; color: var(--text-muted); margin: 4px 0 0 0;">${task.task_description}</p>` : ''}
                    <div style="display: flex; gap: 12px; align-items: center; margin-top: 8px; flex-wrap: wrap; font-size: 11.5px;">
                        <span style="${dateColor}">📅 ${formattedDate}</span>
                        <span style="color: var(--text-muted);">•</span>
                        <span style="color: var(--text-muted);">${durationText}</span>
                    </div>
                </div>
                <div class="planner-actions">
                    ${refocusBtnHtml}
                    <button class="planner-action-btn" onclick="deletePlannerTask(${task.id})" title="Delete task" style="color: var(--text-muted); margin-left: 4px;" onmouseover="this.style.color='var(--color-danger)'" onmouseout="this.style.color='var(--text-muted)'">
                        🗑️
                    </button>
                </div>
            </div>
        `;
    }

    // ─── SPA Hash Navigation ──────────────────────────────────────────

    window.addEventListener('hashchange', () => {
        if (window.location.hash === '#study-planner') {
            loadPlannerModuleData();
        }
    });

    if (window.location.hash === '#study-planner') {
        loadPlannerModuleData();
    }

    document.querySelectorAll('.cnm-nav-link[data-target="study-planner"]').forEach(link => {
        link.addEventListener('click', () => {
            loadPlannerModuleData();
        });
    });
}
