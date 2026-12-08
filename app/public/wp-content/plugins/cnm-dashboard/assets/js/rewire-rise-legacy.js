/* REWIRE & RISE Legacy Dashboard Widgets JS (extracted from templates/dashboard/{rewire,rise}/*.php) */
(function () {
    'use strict';
    var sb = (function(){var el=document.getElementById('cnmRewireSharedBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
    if (sb && sb.root) {
        if (typeof window.wpApiSettings === 'undefined') {
            window.wpApiSettings = { root: sb.root, nonce: sb.nonce || '', student_id: sb.student_id || 0 };
        } else {
            window.wpApiSettings.root = sb.root;
            window.wpApiSettings.nonce = sb.nonce || '';
            window.wpApiSettings.student_id = sb.student_id || 0;
        }
    }
})();
function cnmLegacyOnReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

(function () {
    var bootEl = document.getElementById('cnmLegacyBugTrackerBoot');
    if (!bootEl) { return; }
    var btBoot = (function(){var el=document.getElementById('cnmLegacyBugTrackerBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
'use strict';

// ── 1. PREMIUM CUSTOM DROPDOWN ENGINE (PART 4) ───────────────────────────
function initCustomDropdowns() {
    const selects = document.querySelectorAll('select.cnm-custom-select');
    selects.forEach(select => {
        if (select.dataset.cnmDdInitialized) return;
        select.dataset.cnmDdInitialized = 'true';
        select.style.display = 'none';

        const wrapper = document.createElement('div');
        wrapper.className = 'cnm-dd-wrapper';

        const selectedOption = select.options[select.selectedIndex] || select.options[0];
        const trigger = document.createElement('div');
        trigger.className = 'cnm-dd-trigger';
        trigger.innerHTML = `<span class="cnm-dd-label">${selectedOption ? selectedOption.text : ''}</span><span class="cnm-dd-arrow">▼</span>`;

        const menu = document.createElement('div');
        menu.className = 'cnm-dd-menu';

        // Optional search for large options list
        let searchInput = null;
        if (select.options.length > 6) {
            searchInput = document.createElement('input');
            searchInput.type = 'text';
            searchInput.className = 'cnm-dd-search';
            searchInput.placeholder = 'Search...';
            searchInput.addEventListener('input', (e) => {
                const q = e.target.value.toLowerCase().trim();
                menu.querySelectorAll('.cnm-dd-item').forEach(item => {
                    item.style.display = item.textContent.toLowerCase().includes(q) ? 'flex' : 'none';
                });
            });
            menu.appendChild(searchInput);
        }

        const itemsContainer = document.createElement('div');
        itemsContainer.style.display = 'flex';
        itemsContainer.style.flexDirection = 'column';
        itemsContainer.style.gap = '2px';
        menu.appendChild(itemsContainer);

        function buildItems() {
            itemsContainer.innerHTML = '';
            Array.from(select.options).forEach(opt => {
                const item = document.createElement('div');
                item.className = 'cnm-dd-item' + (opt.selected ? ' selected' : '');
                item.innerHTML = `<span>${opt.text}</span>` + (opt.selected ? `<span class="cnm-text-gold">✓</span>` : '');
                item.addEventListener('click', (e) => {
                    e.stopPropagation();
                    select.value = opt.value;
                    trigger.querySelector('.cnm-dd-label').textContent = opt.text;
                    wrapper.classList.remove('open');
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    buildItems();
                });
                itemsContainer.appendChild(item);
            });
        }
        buildItems();

        trigger.addEventListener('click', (e) => {
            e.stopPropagation();
            document.querySelectorAll('.cnm-dd-wrapper.open').forEach(w => {
                if (w !== wrapper) w.classList.remove('open');
            });
            wrapper.classList.toggle('open');
            if (wrapper.classList.contains('open') && searchInput) {
                searchInput.focus();
            }
        });

        // Sync native select value changes back to trigger UI
        select.addEventListener('change', () => {
            const currentOpt = select.options[select.selectedIndex];
            if (currentOpt) {
                trigger.querySelector('.cnm-dd-label').textContent = currentOpt.text;
            }
            buildItems();
        });

        wrapper.appendChild(trigger);
        wrapper.appendChild(menu);
        select.parentNode.insertBefore(wrapper, select.nextSibling);
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.cnm-dd-wrapper')) {
            document.querySelectorAll('.cnm-dd-wrapper.open').forEach(w => w.classList.remove('open'));
        }
    });
}

initCustomDropdowns();

// ── 2. CONDITIONAL FORM DROPDOWN HANDLERS ────────────────────────────────
const rootCauseSel = document.getElementById('bugModalRootCauseSelect');
const rootCauseOtherInput = document.getElementById('bugModalRootCauseOther');

if (rootCauseSel && rootCauseOtherInput) {
    rootCauseSel.addEventListener('change', function() {
        rootCauseOtherInput.style.display = (this.value === 'Other') ? 'block' : 'none';
    });
}

const approachSel = document.getElementById('bugModalCorrectApproachSelect');
const approachOtherInput = document.getElementById('bugModalCorrectApproachOther');

if (approachSel && approachOtherInput) {
    approachSel.addEventListener('change', function() {
        approachOtherInput.style.display = (this.value === 'Other') ? 'block' : 'none';
    });
}

// ── 3. FILTERING & SEARCH TOOLBAR ─────────────────────────────────────
const table = document.getElementById('btBugsTable');
const rows = document.querySelectorAll('.cnm-bt-row');
const tabBtns = document.querySelectorAll('.cnm-bt-tab');
const searchInput = document.getElementById('bugSearchInput');
const subjectSelect = document.getElementById('bugSubjectSelect');

tabBtns.forEach(btn => {
    btn.addEventListener('click', function() {
        tabBtns.forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        filterTable();
    });
});

function filterTable() {
    const activeTab = document.querySelector('.cnm-bt-tab.active')?.dataset.tab || 'all';
    const query = (searchInput?.value || '').toLowerCase().trim();
    const subj = subjectSelect?.value || 'all';

    rows.forEach(row => {
        const st = row.dataset.status;
        const s = row.dataset.subject;
        const text = (row.textContent || '').toLowerCase();

        const matchTab = (activeTab === 'all') || (st === activeTab);
        const matchSubj = (subj === 'all') || (s === subj);
        const matchQuery = !query || text.includes(query);

        if (matchTab && matchSubj && matchQuery) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

if (searchInput) searchInput.addEventListener('input', filterTable);
if (subjectSelect) subjectSelect.addEventListener('change', filterTable);

// ── 4. ROW SELECTION & DETAIL DRAWER ─────────────────────────────────────
rows.forEach(row => {
    row.addEventListener('click', function() {
        rows.forEach(r => r.classList.remove('selected'));
        this.classList.add('selected');

        const d = this.dataset;
        if (document.getElementById('btDetailId')) document.getElementById('btDetailId').textContent = '🐛 ' + d.bugId;
        if (document.getElementById('btDetailTitle')) document.getElementById('btDetailTitle').textContent = d.title;
        if (document.getElementById('btDetailTopic')) document.getElementById('btDetailTopic').textContent = d.topic;
        if (document.getElementById('btDetailType')) document.getElementById('btDetailType').textContent = d.type;
        if (document.getElementById('btDetailSubject')) document.getElementById('btDetailSubject').textContent = d.subject;
        if (document.getElementById('btDetailQuestion')) document.getElementById('btDetailQuestion').textContent = d.question;
        if (document.getElementById('btDetailRootCause')) document.getElementById('btDetailRootCause').textContent = d.rootCause;
        if (document.getElementById('btDetailCorrectApproach')) document.getElementById('btDetailCorrectApproach').textContent = d.correctApproach;
        if (document.getElementById('btDetailNextAction')) document.getElementById('btDetailNextAction').textContent = d.nextAction;
        if (document.getElementById('btDetailDate')) document.getElementById('btDetailDate').textContent = d.date;
        if (document.getElementById('btDetailRepeated')) {
            const rCount = parseInt(d.timesRepeated || '1', 10);
            document.getElementById('btDetailRepeated').textContent = rCount + (rCount > 1 ? ' Times' : ' Time');
        }

        const statusSelect = document.getElementById('btDetailStatusSelect');
        if (statusSelect) {
            statusSelect.value = d.status;
            statusSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
});

// Sort
const sortSelect = document.getElementById('bugSortSelect');
if (sortSelect && table) {
    sortSelect.addEventListener('change', function() {
        const tbody = table.querySelector('tbody');
        if (!tbody) return;
        const rowsArr = Array.from(tbody.querySelectorAll('.cnm-bt-row'));
        rowsArr.sort((a, b) => {
            const idA = parseInt(a.dataset.id || '0', 10);
            const idB = parseInt(b.dataset.id || '0', 10);
            return this.value === 'oldest' ? idA - idB : idB - idA;
        });
        rowsArr.forEach(r => tbody.appendChild(r));
    });
}

// ── 5. MODAL LOGIC & FORM DATA INTEGRITY (PART 3 & 5) ────────────────────
const modal = document.getElementById('cnmBugModal');
const logBtn = document.getElementById('btnLogNewBug');
const closeBtn = document.getElementById('cnmBugModalClose');
const cancelBtn = document.getElementById('cnmBugModalCancel');

function openModal(data = null) {
    if (!modal) return;
    const newUuid = 'bug_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    document.getElementById('bugModalHeading').textContent = data ? '✏ Edit Mistake Log' : '🎯 Log Actionable Mistake';
    document.getElementById('bugModalEditId').value = data ? (data.entryUuid || data.dbId || newUuid) : newUuid;
    document.getElementById('bugModalTitle').value = data ? (data.title || '') : '';
    document.getElementById('bugModalTopic').value = data ? (data.topic || '') : '';
    
    const subjSel = document.getElementById('bugModalSubject');
    if (subjSel) { subjSel.value = data ? (data.subject || 'Physics') : 'Physics'; subjSel.dispatchEvent(new Event('change')); }

    const typeSel = document.getElementById('bugModalType');
    if (typeSel) { typeSel.value = data ? (data.type || 'Concept Gap') : 'Concept Gap'; typeSel.dispatchEvent(new Event('change')); }

    document.getElementById('bugModalQuestion').value = data ? (data.question || '') : '';

    // Root Cause mapping
    const rcVal = data ? (data.rootCause || '') : '';
    if (rootCauseSel) {
        const hasOpt = Array.from(rootCauseSel.options).some(o => o.value === rcVal);
        if (hasOpt) {
            rootCauseSel.value = rcVal;
            if (rootCauseOtherInput) rootCauseOtherInput.style.display = 'none';
        } else {
            rootCauseSel.value = 'Other';
            if (rootCauseOtherInput) {
                rootCauseOtherInput.style.display = 'block';
                rootCauseOtherInput.value = rcVal;
            }
        }
        rootCauseSel.dispatchEvent(new Event('change'));
    }

    // Correct Approach mapping
    const caVal = data ? (data.correctApproach || '') : '';
    if (approachSel) {
        const hasOpt = Array.from(approachSel.options).some(o => o.value === caVal);
        if (hasOpt) {
            approachSel.value = caVal;
            if (approachOtherInput) approachOtherInput.style.display = 'none';
        } else {
            approachSel.value = 'Other';
            if (approachOtherInput) {
                approachOtherInput.style.display = 'block';
                approachOtherInput.value = caVal;
            }
        }
        approachSel.dispatchEvent(new Event('change'));
    }

    // Next Action checkboxes mapping
    const naText = data ? (data.nextAction || '') : '';
    document.querySelectorAll('.cnm-bt-action-cb').forEach(cb => {
        cb.checked = naText.includes(cb.value);
    });
    const noteInput = document.getElementById('bugModalNextActionNote');
    if (noteInput) {
        let noteText = naText;
        document.querySelectorAll('.cnm-bt-action-cb').forEach(cb => {
            noteText = noteText.replace(cb.value, '').replace(/^,\s*/, '').replace(/,\s*$/, '');
        });
        noteInput.value = noteText.replace(/^—\s*/, '').trim();
    }

    const statusSelModal = document.getElementById('bugModalStatus');
    if (statusSelModal) { statusSelModal.value = data ? (data.status || 'open') : 'open'; statusSelModal.dispatchEvent(new Event('change')); }

    const sevSel = document.getElementById('bugModalSeverity');
    if (sevSel) { sevSel.value = data ? (data.severity || 'Medium') : 'Medium'; sevSel.dispatchEvent(new Event('change')); }

    modal.style.display = 'flex';
}

if (logBtn) logBtn.addEventListener('click', () => openModal());
if (closeBtn) closeBtn.addEventListener('click', () => modal.style.display = 'none');
if (cancelBtn) cancelBtn.addEventListener('click', () => modal.style.display = 'none');

// Edit Button
const editBtn = document.getElementById('btEditBugBtn');
if (editBtn) {
    editBtn.addEventListener('click', () => {
        const activeRow = document.querySelector('.cnm-bt-row.selected');
        if (activeRow) openModal(activeRow.dataset);
    });
}

// ── 6. FORM SUBMIT HANDLER (FULL DATA INTEGRITY) ────────────────────────
const bugForm = document.getElementById('cnmBugForm');
if (bugForm) {
    bugForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        const submitBtn = document.getElementById('cnmBugModalSave');
        if (submitBtn) submitBtn.disabled = true;

        const editUuid = document.getElementById('bugModalEditId')?.value;
        const entryUuid = (editUuid && editUuid.trim() !== '') ? editUuid.trim() : ('bug_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9));
        
        const titleVal = (document.getElementById('bugModalTitle')?.value || '').trim();
        const topicVal = (document.getElementById('bugModalTopic')?.value || '').trim();
        const subjectVal = document.getElementById('bugModalSubject')?.value || 'Physics';
        const typeVal = document.getElementById('bugModalType')?.value || 'Concept Gap';
        const questionVal = (document.getElementById('bugModalQuestion')?.value || '').trim();

        // Root cause value
        let rootCauseVal = rootCauseSel?.value || '';
        if (rootCauseVal === 'Other' && rootCauseOtherInput) {
            rootCauseVal = rootCauseOtherInput.value.trim() || 'Other';
        }

        // Correct approach value
        let correctApproachVal = approachSel?.value || '';
        if (correctApproachVal === 'Other' && approachOtherInput) {
            correctApproachVal = approachOtherInput.value.trim() || 'Other';
        }

        // What I will do next time
        const selectedActions = [];
        document.querySelectorAll('.cnm-bt-action-cb:checked').forEach(cb => selectedActions.push(cb.value));
        const noteVal = (document.getElementById('bugModalNextActionNote')?.value || '').trim();
        let nextActionVal = selectedActions.join(', ');
        if (noteVal) {
            nextActionVal += (nextActionVal ? ' — ' : '') + noteVal;
        }
        if (!nextActionVal) nextActionVal = 'Review mistake and apply correct approach.';

        const statusVal = document.getElementById('bugModalStatus')?.value || 'open';
        const severityVal = document.getElementById('bugModalSeverity')?.value || 'Medium';

        const payload = {
            entry_uuid: entryUuid,
            title: titleVal || 'Untitled Bug',
            topic: topicVal || 'General Topic',
            subject: subjectVal,
            type: typeVal,
            behaviors: [typeVal],
            question: questionVal,
            root_cause: rootCauseVal,
            correct_approach: correctApproachVal,
            action_plan: nextActionVal,
            next_action: nextActionVal,
            status: statusVal,
            severity: severityVal,
            fixed_today: (statusVal === 'resolved' ? 'Yes' : 'No')
        };

        try {
            const activeStudentId = Number(btBoot.studentId || 0);
            const mgr = new UniversalToolManager('bug_tracker');
            await mgr.save(payload, 'completed', 100.0, activeStudentId);
            if (modal) modal.style.display = 'none';
            window.location.reload();
        } catch (err) {
            console.error('[Bug Tracker Diagnostic Error]', {
                action: 'save_new_bug',
                error: err.message || String(err),
                studentId: activeStudentId,
                timestamp: new Date().toISOString()
            });
            if (window.CNMUI) window.CNMUI.toast('Failed to save bug log: ' + (err.message || 'Server error'), 'error');
            if (submitBtn) submitBtn.disabled = false;
        }
    });
}

// ── 7. STATUS UPDATE HANDLER ──────────────────────────────────────────────
const statusSel = document.getElementById('btDetailStatusSelect');
const markResBtn = document.getElementById('btMarkResolvedBtn');
async function saveStatusChange(newStatus) {
    const activeRow = document.querySelector('.cnm-bt-row.selected');
    if (!activeRow) return;
    const d = activeRow.dataset;
    const entryUuid = d.entryUuid || activeRow.getAttribute('data-entry-uuid') || ('legacy_bug_' + d.id);
    const payload = {
        entry_uuid: entryUuid,
        title: d.title, topic: d.topic, subject: d.subject, type: d.type, behaviors: [d.type],
        question: d.question, root_cause: d.rootCause, correct_approach: d.correctApproach,
        action_plan: d.nextAction || d.actionPlan, next_action: d.nextAction || d.actionPlan,
        severity: d.severity || 'Medium', status: newStatus, fixed_today: (newStatus === 'resolved' ? 'Yes' : 'No'),
        status_timestamp: new Date().toISOString()
    };

    try {
        const activeStudentId = Number(btBoot.studentId || 0);
        const mgr = new UniversalToolManager('bug_tracker');
        await mgr.save(payload, 'completed', 100.0, activeStudentId);
        window.location.reload();
    } catch (err) {
        console.error('[Bug Tracker Diagnostic Error]', {
            action: 'update_status',
            error: err.message || String(err),
            studentId: activeStudentId,
            timestamp: new Date().toISOString()
        });
        if (window.CNMUI) window.CNMUI.toast('Failed to update status: ' + (err.message || 'Server error'), 'error');
    }
}

if (statusSel) statusSel.addEventListener('change', (e) => saveStatusChange(e.target.value));
if (markResBtn) markResBtn.addEventListener('click', () => saveStatusChange('resolved'));

})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyEmergencyBoot');
    if (!bootEl) { return; }
    var emBoot = (function(){var el=document.getElementById('cnmLegacyEmergencyBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
'use strict';

// ── 1. STATE INITIALIZATION & UNIVERSAL TOOL FRAMEWORK ─────────────────────
const state = Object.assign({}, emBoot.state || {});

const utm = window.UniversalToolManager ? new window.UniversalToolManager('emergency_mode') : null;
let saveTimer = null;
let lastDeletedTaskCache = null;

// Helper: Get student's local calendar YYYY-MM-DD (Avoids UTC offset mismatches)
function getLocalYYYYMMDD() {
    const now = new Date();
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

// Client-side daily rollover check (Idempotent: Only executes when calendar date genuinely changes)
function checkDailyRolloverClient() {
    const todayStr = getLocalYYYYMMDD();
    // STRICT GUARD: Only run rollover if last_session_date is set AND genuinely in the past (< todayStr)
    if (state.last_session_date && state.last_session_date < todayStr) {
        const lastSessionDate = state.last_session_date;

        if (!state.history || !Array.isArray(state.history)) {
            state.history = [];
        }

        const alreadyArchived = state.history.some(h => 
            (h.date_key && h.date_key === lastSessionDate) || (h.id && h.id === ('emh-' + Math.floor(new Date(lastSessionDate).getTime() / 1000)))
        );

        if (!alreadyArchived && state.last_archived_date !== lastSessionDate) {
            let totalMins = 0;
            const activeTasks = (state.mvd_tasks || []).filter(t => !t.deleted);
            activeTasks.forEach(t => {
                const match = String(t.dur || t.time || '15').match(/(\d+)/);
                totalMins += match ? parseInt(match[1], 10) : 15;
            });

            const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, state.mvd_completed);

            const archived = {
                id: 'emh-' + Math.floor(new Date(lastSessionDate).getTime() / 1000),
                date_key: lastSessionDate,
                recovery_type: 'Minimum Viable Day',
                recovery_time: '23:59',
                duration: totalMins + ' min',
                mvd_tasks: JSON.parse(JSON.stringify(state.mvd_tasks)),
                breathing_cycles: state.breathing_cycles || 0,
                breathing_completed: !!state.breathing_completed,
                mvd_completed: !!state.mvd_completed,
                status: state.mvd_completed ? 'Completed' : 'Incomplete',
                score: scoreDetails.finalScore,
                task_score: scoreDetails.taskScore,
                breathing_score: scoreDetails.breathingScore,
                completion_score: scoreDetails.completionScore,
                meaningful_session: scoreDetails.meaningful,
                timestamp: Math.floor(new Date(lastSessionDate).getTime() / 1000),
                date: new Date(lastSessionDate).toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
                student_id: Number(emBoot.studentId || 0)
            };

            // Permanent Merge & Newest-First Sort
            const existingIdx = state.history.findIndex(h => h.date_key === lastSessionDate || h.id === archived.id);
            if (existingIdx >= 0) {
                state.history[existingIdx] = Object.assign({}, state.history[existingIdx], archived);
            } else {
                state.history.unshift(archived);
            }
            state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
            state.last_archived_date = lastSessionDate;
        }

        // Reset ONLY today's session
        state.last_session_date = todayStr;
        state.mvd_tasks = Array.isArray(emBoot.defaultMvdTasks) ? emBoot.defaultMvdTasks.map(function(t){ return Object.assign({}, t); }) : [];
        state.breathing_cycles = 0;
        state.breathing_completed = false;
        state.mvd_completed = false;

        render();
        triggerAutosave();
    }
}

// ── 2. CNM MODAL / TOAST HELPERS (ZERO BROWSER ALERT/CONFIRM/PROMPT) ──────
function showNotice(msg, title = 'Notice', icon = 'ℹ️') {
    const modal = document.getElementById('emNoticeModal');
    if (!modal) return;
    document.getElementById('emNoticeTitle').textContent = title;
    document.getElementById('emNoticeMsg').textContent = msg;
    document.getElementById('emNoticeIcon').textContent = icon;
    modal.style.display = 'flex';
}

const btnNoticeOk = document.getElementById('btnNoticeOk');
if (btnNoticeOk) {
    btnNoticeOk.addEventListener('click', () => {
        const modal = document.getElementById('emNoticeModal');
        if (modal) modal.style.display = 'none';
    });
}

function showToast(msg, actionHtml = '') {
    const toast = document.getElementById('emToast');
    if (!toast) return;
    document.getElementById('emToastMsg').textContent = msg;
    document.getElementById('emToastAction').innerHTML = actionHtml;
    toast.style.display = 'flex';
    setTimeout(() => {
        if (toast.style.display === 'flex') toast.style.display = 'none';
    }, 4500);
}

// ── 3. REUSABLE PRODUCTION CALCULATION HELPERS (JS) ─────────────────────────

function isBreathingTask(t) {
    if (!t) return false;
    const title = String(t.title || '').toLowerCase();
    const topic = String(t.topic || '').toLowerCase();
    return title.includes('box breathing') || title.includes('breathing reset') || topic.includes('mindfulness');
}

function getTaskWeight(t) {
    if (t.deleted) return 0;
    const minsStr = String(t.dur || t.time || '15');
    const match = minsStr.match(/(\d+)/);
    let mins = match ? parseInt(match[1], 10) : 15;
    if (isNaN(mins) || mins <= 0) mins = 15;

    const prio = t.priority || 'Medium';
    const rawMult = prio === 'High' ? 3.0 : (prio === 'Medium' ? 2.0 : 1.0);

    let cappedMult = rawMult;
    if (mins < 10) {
        cappedMult = 1.0;
    } else if (mins < 20) {
        cappedMult = Math.min(2.0, rawMult);
    }

    return mins * cappedMult;
}

function calculateChecklistProgress(tasks) {
    if (!tasks || tasks.length === 0) {
        return { totalCount: 0, completedCount: 0, ratio: 0, allDone: false };
    }
    const activeTasks = tasks.filter(t => !t.deleted);
    if (activeTasks.length === 0) {
        return { totalCount: 0, completedCount: 0, ratio: 0, allDone: false };
    }

    let completedCount = 0;
    activeTasks.forEach(t => {
        if (t.status === 'DONE') {
            completedCount++;
        }
    });

    const ratio = completedCount / activeTasks.length;
    const allDone = (completedCount >= activeTasks.length);
    return { totalCount: activeTasks.length, completedCount, ratio, allDone };
}

function calculateWeightedProgress(tasks) {
    if (!tasks || tasks.length === 0) {
        return { totalWeight: 0, completedWeight: 0, ratio: 0, allDone: false };
    }
    const academicTasks = tasks.filter(t => !t.deleted && !isBreathingTask(t));
    if (academicTasks.length === 0) {
        return { totalWeight: 0, completedWeight: 0, ratio: 0, allDone: false };
    }

    let totalWeight = 0;
    let completedWeight = 0;

    academicTasks.forEach(t => {
        const w = getTaskWeight(t);
        totalWeight += w;
        if (t.status === 'DONE') {
            completedWeight += w;
        }
    });

    const ratio = totalWeight > 0 ? (completedWeight / totalWeight) : 0;
    const allDone = (totalWeight > 0 && completedWeight >= totalWeight);
    return { totalWeight, completedWeight, ratio, allDone };
}

function isMeaningfulSession(tasks) {
    if (!tasks || tasks.length === 0) return false;
    const academicTasks = tasks.filter(t => !t.deleted && !isBreathingTask(t));
    if (academicTasks.length === 0) return false;

    let totalMins = 0;
    let hasAnchorTask = false;

    academicTasks.forEach(t => {
        const minsStr = String(t.dur || t.time || '15');
        const match = minsStr.match(/(\d+)/);
        let mins = match ? parseInt(match[1], 10) : 15;
        if (isNaN(mins) || mins <= 0) mins = 15;

        totalMins += mins;
        if (mins >= 15) {
            hasAnchorTask = true;
        }
    });

    return (totalMins >= 30 && hasAnchorTask);
}

function getBreathingScore(cycles, completed) {
    const c = parseInt(cycles || 0, 10);
    if (completed || c >= 3) return 20;
    if (c === 2) return 13;
    if (c === 1) return 7;
    return 0;
}

function computeRecoveryScoreDetails(tasks, cycles, completed, mvdDone) {
    if (!tasks || tasks.length === 0) {
        return { taskScore: 0, breathingScore: 0, completionScore: 0, finalScore: 0, allDone: false, meaningful: false };
    }
    const activeTasks = tasks.filter(t => !t.deleted);
    if (activeTasks.length === 0) {
        return { taskScore: 0, breathingScore: 0, completionScore: 0, finalScore: 0, allDone: false, meaningful: false };
    }

    const checklistProgress = calculateChecklistProgress(activeTasks);
    const academicProgress  = calculateWeightedProgress(activeTasks);
    const taskScore          = Math.round(academicProgress.ratio * 65);
    const breathingScore     = getBreathingScore(cycles, completed);
    const meaningful         = isMeaningfulSession(activeTasks);

    const completionScore    = (mvdDone && checklistProgress.allDone && meaningful) ? 15 : 0;
    const finalScore         = Math.min(100, Math.max(0, taskScore + breathingScore + completionScore));

    return {
        taskScore,
        breathingScore,
        completionScore,
        finalScore,
        allDone: checklistProgress.allDone,
        meaningful
    };
}

function computeRecoveryScore(tasks, cycles, completed, mvdDone) {
    const details = computeRecoveryScoreDetails(tasks, cycles, completed, mvdDone);
    return details.finalScore;
}

function invalidateCompletionOnMutation() {
    state.mvd_completed = false;
}

// ── 4. AUTOSAVE ARCHITECTURE (700ms DEBOUNCE VIA UNIVERSAL TOOL FRAMEWORK) ──
function triggerAutosave() {
    if (!utm) return;
    if (saveTimer) clearTimeout(saveTimer);

    saveTimer = setTimeout(() => {
        const checklistProgress = calculateChecklistProgress(state.mvd_tasks);
        utm.autosave(state, Math.round(checklistProgress.ratio * 100));
    }, 700);
}

// ── 5. SINGLE REACTIVE RENDER PIPELINE ──────────────────────────────────
function render() {
    checkDailyRolloverClient();

    const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
    const checklistProgress = calculateChecklistProgress(activeTasks);
    const academicProgress  = calculateWeightedProgress(activeTasks);
    const meaningful         = isMeaningfulSession(activeTasks);

    if (!checklistProgress.allDone || !meaningful) {
        state.mvd_completed = false;
    }

    const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, state.mvd_completed);
    const recoveryScore = scoreDetails.finalScore;

    // Update Header & Hero Badge
    const streakHeader = document.getElementById('emStreakValHeader');
    if (streakHeader) streakHeader.textContent = state.streak;

    const heroBadge = document.getElementById('emHeroProtectedBadge');
    const isProtected = state.mvd_completed || academicProgress.completedWeight > 0;
    if (heroBadge) {
        heroBadge.textContent = isProtected ? '🛡️ Momentum Protected' : '🚨 Emergency Active';
    }

    // Progress Bar
    const progressText = document.getElementById('emProgressPctText');
    if (progressText) progressText.textContent = `${checklistProgress.completedCount} of ${checklistProgress.totalCount} Tasks Done (${Math.round(checklistProgress.ratio * 100)}%)`;
    const progressFill = document.getElementById('emProgressFill');
    if (progressFill) progressFill.style.width = `${Math.round(checklistProgress.ratio * 100)}%`;

    // Render Checklist Rows
    const checklistEl = document.getElementById('emChecklist');
    if (checklistEl) {
        checklistEl.innerHTML = activeTasks.map((t, idx) => {
            const statusClass = t.status === 'DONE' ? 'status-done' : (t.status === 'IN PROGRESS' ? 'status-progress' : 'status-pending');
            const icon = t.status === 'DONE' ? '✓' : (t.status === 'IN PROGRESS' ? '🟡' : '◯');
            const subLabel = `${t.subject || 'General'} • ${t.topic || 'Task'} • ${t.dur || '15 min'}`;
            return `
                <div class="cnm-em-check-row" data-id="${t.id}">
                    <div class="cnm-em-check-icon ${statusClass}" data-action="toggle" data-id="${t.id}">${icon}</div>
                    <div class="cnm-em-check-info">
                        <div class="cnm-em-check-title">${escapeHtml(t.title)}</div>
                        <div class="cnm-em-check-sub">${escapeHtml(subLabel)}</div>
                    </div>
                    <div class="cnm-em-check-time">⏱ ${escapeHtml(t.time || t.dur || '15 min')}</div>
                    <span class="cnm-em-status-badge ${statusClass}" data-action="toggle" data-id="${t.id}">${t.status}</span>
                    <div class="cnm-em-check-actions">
                        <button type="button" class="cnm-em-action-icon" data-action="up" data-idx="${idx}" title="Move Up">▲</button>
                        <button type="button" class="cnm-em-action-icon" data-action="down" data-idx="${idx}" title="Move Down">▼</button>
                        <button type="button" class="cnm-em-action-icon" data-action="edit" data-id="${t.id}" title="Edit Task">✏️</button>
                        <button type="button" class="cnm-em-action-icon" data-action="delete" data-id="${t.id}" title="Delete Task">🗑️</button>
                    </div>
                </div>
            `;
        }).join('');
    }

    // Render 7 Days Momentum from real persisted history + today's state
    const daysGrid = document.getElementById('emDaysGrid');
    if (daysGrid) {
        const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        const now = new Date();
        const todayIdx = (now.getDay() + 6) % 7;
        const historyByDate = {};
        (state.history || []).forEach(h => {
            if (h && h.date_key) {
                historyByDate[h.date_key] = h;
            }
        });
        daysGrid.innerHTML = days.map((d, i) => {
            const cellDate = new Date(now);
            cellDate.setDate(now.getDate() - (todayIdx - i));
            const cellKey = cellDate.getFullYear() + '-' + String(cellDate.getMonth() + 1).padStart(2, '0') + '-' + String(cellDate.getDate()).padStart(2, '0');
            const rec = historyByDate[cellKey] || null;
            const isActive = (i === todayIdx);
            const isPast = (i < todayIdx);
            const isDone = isActive ? isProtected : !!(rec && (rec.mvd_completed || rec.meaningful_session));
            const cls = isActive ? 'cnm-em-day-box active-mvd' : 'cnm-em-day-box';
            const icon = isDone ? (isActive ? '⚡' : '✓') : '◯';
            const iconCls = isActive ? 'font-gold' : (isDone ? 'font-green' : '');
            const lbl = isActive ? 'MVD Day' : (isDone ? 'Hero Day' : (isPast ? 'No Log' : 'Upcoming'));
            const lblCls = isActive ? 'font-gold' : (isDone ? 'font-green' : '');
            return `
                <div class="${cls}">
                    <div class="cnm-em-db-head">${d}</div>
                    <div class="cnm-em-db-icon ${iconCls}">${icon}</div>
                    <div class="cnm-em-db-lbl ${lblCls}">${lbl}</div>
                </div>
            `;
        }).join('');
    }

    // Recovery Score Donut & Breakdown
    const donutCircle = document.getElementById('emDonutCircle');
    if (donutCircle) {
        const offset = 226 - Math.round((226 * recoveryScore) / 100);
        donutCircle.style.strokeDashoffset = offset;
    }
    const scoreVal = document.getElementById('emRecoveryScoreVal');
    if (scoreVal) scoreVal.textContent = `${recoveryScore}%`;

    const scoreSub = document.getElementById('emRecoveryScoreSub');
    if (scoreSub) {
        let helperMsgHtml = '';
        if (scoreDetails.completionScore === 15) {
            helperMsgHtml = `<div class="cnm-u-text-10 cnm-u-color-emerald cnm-mb-2 cnm-u-font-bold cnm-u-leading-14">Recovery Complete.<br>Your Minimum Viable Day has been successfully completed and today's momentum is protected.</div>`;
        } else if (scoreDetails.taskScore === 65 && scoreDetails.breathingScore === 20 && scoreDetails.completionScore === 0) {
            helperMsgHtml = `<div class="cnm-u-text-10 cnm-text-gold cnm-mb-2 cnm-u-font-bold cnm-u-leading-14">Excellent work.<br>Click 'Complete MVD' to protect today's momentum and unlock the final +15 Recovery Points.</div>`;
        } else if (scoreDetails.taskScore === 65 && scoreDetails.breathingScore < 20 && scoreDetails.completionScore === 0) {
            helperMsgHtml = `<div class="cnm-u-text-10 cnm-text-blue cnm-mb-2 cnm-u-font-bold cnm-u-leading-14">You've completed today's study tasks.<br>Complete Box Breathing (+20) and then Complete MVD (+15) to fully recover.</div>`;
        } else {
            if (state.breathing_completed) {
                helperMsgHtml = `<div class="cnm-u-text-10 cnm-u-color-muted cnm-mb-2 cnm-u-font-bold cnm-u-leading-14">Breathing reset complete (+20). Complete your study tasks (+65) to progress.</div>`;
            } else {
                helperMsgHtml = `<div class="cnm-u-text-10 cnm-u-color-muted cnm-mb-2 cnm-u-font-bold cnm-u-leading-14">Complete your study tasks (+65) and Box Breathing (+20) to build momentum.</div>`;
            }
        }

        const stackedBreakdownHtml = `
            <div class="cnm-u-text-10 cnm-u-color-secondary cnm-u-leading-14">
                <div class="cnm-u-flex cnm-u-justify-between"><span>Tasks</span><span>+${scoreDetails.taskScore} / 65</span></div>
                <div class="cnm-u-flex cnm-u-justify-between"><span>Breathing</span><span>+${scoreDetails.breathingScore} / 20</span></div>
                <div class="cnm-u-flex cnm-u-justify-between"><span>Session Closure</span><span>+${scoreDetails.completionScore} / 15</span></div>
            </div>
        `;

        scoreSub.innerHTML = helperMsgHtml + stackedBreakdownHtml;
    }

    // Recent Recoveries (Renders Immutable Snapshot Stored Values, Sorted Newest-First)
    const historyList = document.getElementById('emHistoryList');
    if (historyList) {
        if (!state.history || state.history.length === 0) {
            historyList.innerHTML = `<div class="cnm-em-history-item"><span class="cnm-em-history-sub">No previous history records.</span></div>`;
        } else {
            const sortedHistory = [...state.history].sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
            historyList.innerHTML = sortedHistory.map(h => {
                const snapshotScore = (typeof h.score === 'number') ? h.score : computeRecoveryScore(h.mvd_tasks || [], h.breathing_cycles, h.breathing_completed, h.mvd_completed);
                const statusTag = h.status === 'Incomplete' ? ' <span class="cnm-text-error cnm-fs-2xs cnm-fw-extrabold">[Incomplete]</span>' : '';
                return `
                    <div class="cnm-em-history-item">
                        <span class="cnm-em-history-date">📅 ${escapeHtml(h.date || 'Recent')}${statusTag}</span>
                        <span class="cnm-em-history-sub">${h.duration || '90 min'} | Score: ${snapshotScore}%</span>
                    </div>
                `;
            }).join('');
        }
    }

    // Complete MVD Button State
    const btnComplete = document.getElementById('btnCompleteMVD');
    if (btnComplete) {
        if (state.mvd_completed) {
            btnComplete.classList.add('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> MVD COMPLETED`;
            btnComplete.title = "Today's recovery has already been completed";
        } else if (checklistProgress.allDone && meaningful) {
            btnComplete.classList.remove('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> COMPLETE MVD`;
            btnComplete.title = 'Click to record completion and protect streak';
        } else {
            btnComplete.classList.add('qa-btn--disabled');
            btnComplete.innerHTML = `<span>✓</span> COMPLETE MVD`;
            btnComplete.title = meaningful ? 'Complete all tasks to unlock' : 'Session must total >= 30m with a >=15m task';
        }
    }
}

// ── 6. ADD / EDIT TASK MODAL CONTROLLER ──────────────────────────────────
const taskModal = document.getElementById('emTaskModal');
const btnAddMvdTask = document.getElementById('btnAddMvdTask');
const btnCloseEmTaskModal = document.getElementById('btnCloseEmTaskModal');
const btnCancelEmTask = document.getElementById('btnCancelEmTask');
const emTaskForm = document.getElementById('emTaskForm');

function openTaskModal(task = null) {
    if (!taskModal) return;
    document.getElementById('emTaskModalTitle').textContent = task ? 'Edit Minimum Viable Task' : 'Add Minimum Viable Task';
    document.getElementById('emTaskEditId').value = task ? task.id : '';
    document.getElementById('emTaskTitle').value = task ? task.title : '';
    document.getElementById('emTaskSubject').value = task ? (task.subject || 'General') : 'General';
    document.getElementById('emTaskTopic').value = task ? (task.topic || '') : '';
    document.getElementById('emTaskMinutes').value = task ? (parseInt(task.time || task.dur || '15', 10) || 15) : 15;
    document.getElementById('emTaskPriority').value = task ? (task.priority || 'Medium') : 'Medium';
    document.getElementById('emTaskStatus').value = task ? (task.status || 'PENDING') : 'PENDING';

    taskModal.style.display = 'flex';
}

function closeTaskModal() {
    if (taskModal) taskModal.style.display = 'none';
}

if (btnAddMvdTask) btnAddMvdTask.addEventListener('click', () => openTaskModal());
if (btnCloseEmTaskModal) btnCloseEmTaskModal.addEventListener('click', closeTaskModal);
if (btnCancelEmTask) btnCancelEmTask.addEventListener('click', closeTaskModal);

if (emTaskForm) {
    emTaskForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const editId = document.getElementById('emTaskEditId').value;
        const title = document.getElementById('emTaskTitle').value.trim();
        const subject = document.getElementById('emTaskSubject').value;
        const topic = document.getElementById('emTaskTopic').value.trim();
        const mins = parseInt(document.getElementById('emTaskMinutes').value || '15', 10);
        const priority = document.getElementById('emTaskPriority').value;
        const status = document.getElementById('emTaskStatus').value;

        if (!title) {
            showNotice('Please enter a valid task name.', 'Task Name Required', '⚠️');
            return;
        }

        invalidateCompletionOnMutation();

        if (editId) {
            const task = state.mvd_tasks.find(t => String(t.id) === String(editId));
            if (task) {
                task.title = title;
                task.subject = subject;
                task.topic = topic || 'General Topic';
                task.dur = mins + ' Minutes';
                task.time = mins + ' min';
                task.priority = priority;
                task.status = status;

                if (isBreathingTask(task)) {
                    if (task.status === 'DONE') {
                        state.breathing_cycles = 3;
                        state.breathing_completed = true;
                    } else {
                        state.breathing_cycles = 0;
                        state.breathing_completed = false;
                    }
                }
            }
            showToast('Task updated successfully.');
        } else {
            const newTask = {
                id: 'mvd-' + Date.now(),
                title: title,
                subject: subject,
                topic: topic || 'General Topic',
                dur: mins + ' Minutes',
                time: mins + ' min',
                priority: priority,
                status: status
            };
            state.mvd_tasks.push(newTask);

            if (isBreathingTask(newTask) && newTask.status === 'DONE') {
                state.breathing_cycles = 3;
                state.breathing_completed = true;
            }

            showToast('Task added to Minimum Viable Day.');
        }

        closeTaskModal();
        render();
        triggerAutosave();
    });
}

// ── 7. TASK CHECKLIST ACTIONS & SOFT DELETE WITH UNDO ───────────────────
const wrapper = document.getElementById('rewireEmergencyWrapper');
if (wrapper) {
    wrapper.addEventListener('click', function(e) {
        const target = e.target.closest('[data-action]');
        if (!target) return;

        const action = target.dataset.action;
        const taskId = target.dataset.id;
        const taskIdx = parseInt(target.dataset.idx, 10);

        if (action === 'toggle') {
            const task = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (task) {
                invalidateCompletionOnMutation();

                if (task.status === 'PENDING') task.status = 'IN PROGRESS';
                else if (task.status === 'IN PROGRESS') task.status = 'DONE';
                else task.status = 'PENDING';

                if (isBreathingTask(task)) {
                    if (task.status === 'DONE') {
                        state.breathing_cycles = 3;
                        state.breathing_completed = true;
                    } else {
                        state.breathing_cycles = 0;
                        state.breathing_completed = false;
                    }
                }

                render();
                triggerAutosave();
            }
        } else if (action === 'up' && taskIdx > 0) {
            const temp = state.mvd_tasks[taskIdx];
            state.mvd_tasks[taskIdx] = state.mvd_tasks[taskIdx - 1];
            state.mvd_tasks[taskIdx - 1] = temp;
            render();
            triggerAutosave();
        } else if (action === 'down' && taskIdx < state.mvd_tasks.length - 1) {
            const temp = state.mvd_tasks[taskIdx];
            state.mvd_tasks[taskIdx] = state.mvd_tasks[taskIdx + 1];
            state.mvd_tasks[taskIdx + 1] = temp;
            render();
            triggerAutosave();
        } else if (action === 'edit') {
            const task = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (task) {
                openTaskModal(task);
            }
        } else if (action === 'delete') {
            const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
            if (activeTasks.length <= 1) {
                showNotice('You must keep at least one task for your Minimum Viable Day.', 'Cannot Delete', '⚠️');
                return;
            }

            const taskToDelete = state.mvd_tasks.find(t => String(t.id) === String(taskId));
            if (taskToDelete) {
                invalidateCompletionOnMutation();
                taskToDelete.deleted = true;
                lastDeletedTaskCache = taskToDelete;

                if (isBreathingTask(taskToDelete)) {
                    state.breathing_cycles = 0;
                    state.breathing_completed = false;
                }

                render();
                triggerAutosave();

                const undoBtnHtml = `<button type="button" id="btnUndoDelete" class="cnm-bg-card cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-xs cnm-pad-badge cnm-ml-2 cnm-u-cursor-pointer">Undo</button>`;
                showToast(`Removed "${taskToDelete.title}".`, undoBtnHtml);

                setTimeout(() => {
                    const btnUndo = document.getElementById('btnUndoDelete');
                    if (btnUndo) {
                        btnUndo.onclick = function() {
                            if (lastDeletedTaskCache) {
                                invalidateCompletionOnMutation();
                                lastDeletedTaskCache.deleted = false;
                                if (isBreathingTask(lastDeletedTaskCache) && lastDeletedTaskCache.status === 'DONE') {
                                    state.breathing_cycles = 3;
                                    state.breathing_completed = true;
                                }
                                lastDeletedTaskCache = null;
                                render();
                                triggerAutosave();
                                document.getElementById('emToast').style.display = 'none';
                            }
                        };
                    }
                }, 50);
            }
        }
    });
}

// ── 8. RECOVERY QUICK ACTIONS & ROUTER HASH DESTINATION ──────────────────

const btnStartRev = document.getElementById('btnStartRevision');
if (btnStartRev) {
    btnStartRev.addEventListener('click', function() {
        const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
        const unfinished = activeTasks.find(t => t.status !== 'DONE');
        if (!unfinished) {
            showNotice('All Minimum Viable Day tasks are already completed!', 'Great Job!', '🎉');
            return;
        }

        unfinished.status = 'IN PROGRESS';
        render();
        triggerAutosave();

        const row = document.querySelector(`[data-id="${unfinished.id}"]`);
        if (row) {
            row.scrollIntoView({ behavior: 'smooth', block: 'center' });
            row.classList.add('row-active-highlight');
            setTimeout(() => row.classList.remove('row-active-highlight'), 3000);
        }
    });
}

const btnLedger = document.getElementById('btnLearningLedger');
if (btnLedger) {
    btnLedger.addEventListener('click', function() {
        window.location.hash = '#rewire-bugs';
        const bugTab = document.querySelector('[data-tool="bug_tracker"], [data-tool="rewire-bugs"]');
        if (bugTab) bugTab.click();
    });
}

const btnBreathing = document.getElementById('btnBreathingReset');
const modalBreathing = document.getElementById('emBreathingModal');
const btnCloseBreathing = document.getElementById('btnCloseBreathing');

function openBreathingModal() {
    if (modalBreathing) modalBreathing.style.display = 'flex';
}
function closeBreathingModal() {
    if (modalBreathing) modalBreathing.style.display = 'none';
}

if (btnBreathing) btnBreathing.addEventListener('click', openBreathingModal);
if (btnCloseBreathing) btnCloseBreathing.addEventListener('click', closeBreathingModal);

let breathTimer = null;
let breathPhase = 0;
let breathSec = 4;
let breathCycle = 1;
let breathRunning = false;

const circleEl = document.getElementById('emBreathCircle');
const phaseEl = document.getElementById('emBreathPhase');
const secEl = document.getElementById('emBreathSec');
const subEl = document.getElementById('emBreathSub');
const btnBStart = document.getElementById('btnBreathStart');
const btnBPause = document.getElementById('btnBreathPause');
const btnBResume = document.getElementById('btnBreathResume');
const btnBRestart = document.getElementById('btnBreathRestart');

function updateBreathUI() {
    const phases = ['Breathe In', 'Hold', 'Breathe Out', 'Hold'];
    if (phaseEl) phaseEl.textContent = phases[breathPhase];
    if (secEl) secEl.textContent = breathSec;
    if (subEl) subEl.textContent = `Cycle ${breathCycle} of 3 — Calming nervous system`;

    if (circleEl) {
        circleEl.className = 'cnm-em-breath-circle';
        if (breathPhase === 0) circleEl.classList.add('inhale');
        else if (breathPhase === 2) circleEl.classList.add('exhale');
    }
}

function tickBreathing() {
    if (!breathRunning) return;
    breathSec--;
    if (breathSec <= 0) {
        breathPhase = (breathPhase + 1) % 4;
        breathSec = 4;
        if (breathPhase === 0) {
            state.breathing_cycles = breathCycle;
            render();
            triggerAutosave();

            breathCycle++;
            if (breathCycle > 3) {
                clearInterval(breathTimer);
                breathRunning = false;
                state.breathing_cycles = 3;
                state.breathing_completed = true;

                const breathingTask = state.mvd_tasks.find(t => !t.deleted && isBreathingTask(t));
                if (breathingTask) {
                    breathingTask.status = 'DONE';
                }

                if (phaseEl) phaseEl.textContent = 'Complete!';
                if (secEl) secEl.textContent = '✓';
                if (subEl) subEl.textContent = '🎉 Reset completed! +20% added to Daily Task Progress.';
                
                if (btnBStart) btnBStart.style.display = 'inline-block';
                if (btnBPause) btnBPause.style.display = 'none';
                if (btnBResume) btnBResume.style.display = 'none';

                render();
                triggerAutosave();
                return;
            }
        }
    }
    updateBreathUI();
}

function startBreathing() {
    breathPhase = 0;
    breathSec = 4;
    breathCycle = 1;
    breathRunning = true;
    updateBreathUI();
    if (btnBStart) btnBStart.style.display = 'none';
    if (btnBPause) btnBPause.style.display = 'inline-block';
    if (btnBResume) btnBResume.style.display = 'none';
    if (breathTimer) clearInterval(breathTimer);
    breathTimer = setInterval(tickBreathing, 1000);
}

function pauseBreathing() {
    breathRunning = false;
    if (btnBPause) btnBPause.style.display = 'none';
    if (btnBResume) btnBResume.style.display = 'inline-block';
}

function resumeBreathing() {
    breathRunning = true;
    if (btnBPause) btnBPause.style.display = 'inline-block';
    if (btnBResume) btnBResume.style.display = 'none';
}

if (btnBStart) btnBStart.addEventListener('click', startBreathing);
if (btnBPause) btnBPause.addEventListener('click', pauseBreathing);
if (btnBResume) btnBResume.addEventListener('click', resumeBreathing);
if (btnBRestart) btnBRestart.addEventListener('click', startBreathing);

// Complete MVD Action with Immediate Persistence & Immutable History Snapshot
const btnCompleteMVD = document.getElementById('btnCompleteMVD');
if (btnCompleteMVD) {
    btnCompleteMVD.addEventListener('click', function() {
        if (state.mvd_completed) return;

        const activeTasks = state.mvd_tasks.filter(t => !t.deleted);
        const checklistProgress = calculateChecklistProgress(activeTasks);
        const meaningful = isMeaningfulSession(activeTasks);

        if (!checklistProgress.allDone) {
            showNotice(`Complete all tasks first before finalizing your Minimum Viable Day.`, 'Tasks Pending', '⚠️');
            return;
        }

        if (!meaningful) {
            showNotice(`Your session must total at least 30 minutes with at least one task of 15+ minutes.`, 'Meaningful Session Required', '⚠️');
            return;
        }

        state.mvd_completed = true;
        state.streak += 1;

        let totalMins = 0;
        activeTasks.forEach(t => {
            const match = String(t.dur || t.time || '15').match(/(\d+)/);
            totalMins += match ? parseInt(match[1], 10) : 15;
        });

        const now = new Date();
        const todayKey = state.last_session_date || getLocalYYYYMMDD();
        const scoreDetails = computeRecoveryScoreDetails(state.mvd_tasks, state.breathing_cycles, state.breathing_completed, true);

        // CREATE IMMUTABLE SNAPSHOT VALUES
        const newHistory = {
            id: 'emh-' + Math.floor(now.getTime() / 1000),
            date_key: todayKey,
            recovery_type: 'Minimum Viable Day',
            recovery_time: now.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }),
            duration: totalMins + ' min',
            mvd_tasks: JSON.parse(JSON.stringify(activeTasks)),
            breathing_cycles: state.breathing_cycles || (state.breathing_completed ? 3 : 0),
            breathing_completed: state.breathing_completed,
            mvd_completed: true,
            status: 'Completed',
            score: scoreDetails.finalScore,
            task_score: scoreDetails.taskScore,
            breathing_score: scoreDetails.breathingScore,
            completion_score: scoreDetails.completionScore,
            meaningful_session: scoreDetails.meaningful,
            timestamp: Math.floor(now.getTime() / 1000),
            date: now.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
            student_id: Number(emBoot.studentId || 0)
        };

        if (!state.history || !Array.isArray(state.history)) state.history = [];
        
        // Permanent Merge: Replace today's history entry if present, else prepend
        const existingIdx = state.history.findIndex(h => (h.date_key && h.date_key === todayKey) || (h.id && h.id === newHistory.id));
        if (existingIdx >= 0) {
            state.history[existingIdx] = Object.assign({}, state.history[existingIdx], newHistory);
        } else {
            state.history.unshift(newHistory);
        }
        state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));
        state.last_archived_date = todayKey;

        render();

        // IMMEDIATE SYNCHRONOUS SAVE
        if (utm) {
            utm.save(state, 'completed', 100.0);
        }

        showNotice('Minimum Viable Day Completed! Your momentum streak is protected today. Fantastic job showing up!', 'MVD Completed!', '🎉');
    });
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Initial Render
render();

})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyIdentityAuditBoot');
    if (!bootEl) { return; }
    var iaBoot = (function(){var el=document.getElementById('cnmLegacyIdentityAuditBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
    let currentCategory = 'All';
    let currentAnalysis = null;
    let selectedBeliefText = '';

    function getFetchNonce() {
        return iaBoot.restNonce || '';
    }

    function getRestUrl(path) {
        return (iaBoot.restBase || '/wp-json/cnm-dashboard/v1/') + path;
    }

    const beliefSearchInput = document.getElementById('iaBeliefSearch');
    const cardGridContainer = document.getElementById('iaBeliefCardGrid');
    const noResultsEl       = document.getElementById('iaBeliefNoResults');
    const beliefInput       = document.getElementById('iaLimitingBeliefInput');
    const btnAnalyze        = document.getElementById('btnAnalyzeBelief');

    function updateAnalyzeButtonState() {
        const text = (beliefInput?.value || '').trim();
        if (text.length >= 3) {
            btnAnalyze.disabled = false;
            btnAnalyze.style.opacity = '1';
            btnAnalyze.style.cursor = 'pointer';
        } else {
            btnAnalyze.disabled = true;
            btnAnalyze.style.opacity = '0.5';
            btnAnalyze.style.cursor = 'not-allowed';
        }
    }

    function selectBeliefCard(text, category) {
        selectedBeliefText = text;
        if (beliefInput) {
            beliefInput.value = text;
        }
        if (category) {
            currentCategory = category;
        }

        // Highlight selected card and set radio state
        document.querySelectorAll('.ia-belief-card').forEach(card => {
            const cardBelief = card.getAttribute('data-belief');
            const radio = card.querySelector('.ia-belief-radio');
            if (cardBelief === text) {
                card.classList.add('selected');
                if (radio) radio.checked = true;
            } else {
                card.classList.remove('selected');
                if (radio) radio.checked = false;
            }
        });

        updateAnalyzeButtonState();
    }

    function clearBeliefCardSelection() {
        selectedBeliefText = '';
        document.querySelectorAll('.ia-belief-card').forEach(card => {
            card.classList.remove('selected');
            const radio = card.querySelector('.ia-belief-radio');
            if (radio) radio.checked = false;
        });
    }

    function filterBeliefCards() {
        const query = (beliefSearchInput?.value || '').trim().toLowerCase();
        let totalVisible = 0;

        document.querySelectorAll('.ia-belief-card').forEach(card => {
            const cardCat  = card.getAttribute('data-category');
            const cardText = (card.getAttribute('data-belief') || '').toLowerCase();

            const categoryMatch = (currentCategory === 'All' || cardCat === currentCategory);
            const textMatch     = !query || cardText.includes(query);

            if (categoryMatch && textMatch) {
                card.style.display = 'block';
                totalVisible++;
            } else {
                card.style.display = 'none';
            }
        });

        if (noResultsEl) {
            noResultsEl.style.display = totalVisible === 0 ? 'block' : 'none';
        }
    }

    // Attach card selection events (click & radio change)
    document.querySelectorAll('.ia-belief-card').forEach(card => {
        card.addEventListener('click', function(e) {
            const text = this.getAttribute('data-belief');
            const cat  = this.getAttribute('data-category');
            selectBeliefCard(text, cat);
        });

        const radio = card.querySelector('.ia-belief-radio');
        if (radio) {
            radio.addEventListener('change', function(e) {
                if (this.checked) {
                    const text = card.getAttribute('data-belief');
                    const cat  = card.getAttribute('data-category');
                    selectBeliefCard(text, cat);
                }
            });
        }
    });

    // Search input filter event
    if (beliefSearchInput) {
        beliefSearchInput.addEventListener('input', filterBeliefCards);
    }

    // Enable/disable Analyze button based on textarea input
    if (beliefInput) {
        beliefInput.addEventListener('input', function() {
            const text = (beliefInput.value || '').trim();
            if (selectedBeliefText && text !== selectedBeliefText) {
                let foundMatchingCard = false;
                document.querySelectorAll('.ia-belief-card').forEach(card => {
                    if (card.getAttribute('data-belief') === text) {
                        card.classList.add('selected');
                        const radio = card.querySelector('.ia-belief-radio');
                        if (radio) radio.checked = true;
                        foundMatchingCard = true;
                        selectedBeliefText = text;
                    } else {
                        card.classList.remove('selected');
                        const radio = card.querySelector('.ia-belief-radio');
                        if (radio) radio.checked = false;
                    }
                });

                if (!foundMatchingCard) {
                    clearBeliefCardSelection();
                }
            }
            updateAnalyzeButtonState();
        });
    }

    // Category chips selection & card filtering
    document.querySelectorAll('.ia-chip').forEach(chip => {
        chip.addEventListener('click', function() {
            document.querySelectorAll('.ia-chip').forEach(c => {
                c.style.background = 'rgba(255,255,255,0.06)';
                c.style.borderColor = 'rgba(255,255,255,0.15)';
                c.style.color = 'rgba(255,255,255,0.8)';
            });
            this.style.background = 'rgba(245,158,11,0.2)';
            this.style.borderColor = '#F59E0B';
            this.style.color = '#F59E0B';
            currentCategory = this.getAttribute('data-category') || 'All';
            filterBeliefCards();
        });
    });

    // Analyze CTA Button
    if (btnAnalyze) {
        btnAnalyze.addEventListener('click', function() {
            const text = (beliefInput.value || '').trim();
            if (!text) return;

            btnAnalyze.disabled = true;
            btnAnalyze.textContent = '🧠 ANALYZING COGNITIVE PATTERN...';

            fetch(getRestUrl('dashboard/identity-audit/analyze'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getFetchNonce()
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    limiting_belief: text,
                    category: currentCategory
                })
            })
            .then(res => res.json())
            .then(data => {
                btnAnalyze.disabled = false;
                btnAnalyze.textContent = '🧠 ANALYZE MY BELIEF';

                if (data && data.success) {
                    currentAnalysis = data;
                    renderAnalysisResult(data);
                } else {
                    const rawErr = (data && data.error) ? String(data.error) : '';
                    if (rawErr && !/database|mysql|wpdb|php|stack trace|fatal|uncaught|rest_no_route/i.test(rawErr)) {
                        if (window.CNMUI) window.CNMUI.toast(rawErr, 'error');
                    } else {
                        if (rawErr) console.error('Identity Audit analyze error:', rawErr);
                        if (window.CNMUI) window.CNMUI.toast('Something went wrong. Please try again.', 'error');
                    }
                }
            })
            .catch(err => {
                btnAnalyze.disabled = false;
                btnAnalyze.textContent = '🧠 ANALYZE MY BELIEF';
                console.error('Identity Audit analyze error:', err);
                if (window.CNMUI) window.CNMUI.toast('Something went wrong. Please try again.', 'error');
            });
        });
    }

    function renderAnalysisResult(data) {
        if (!data) return;
        const limEl = document.getElementById('iaDisplayLimitingBelief');
        if (limEl) limEl.textContent = '"' + (data.limiting_belief || '') + '"';

        const coachEl = document.getElementById('iaDisplayCoachAnalysis');
        if (coachEl) coachEl.textContent = data.coach_analysis || '';

        const empEl = document.getElementById('iaDisplayEmpoweringBelief');
        if (empEl) empEl.textContent = '"' + (data.empowering_belief || '') + '"';

        const badgeEl = document.getElementById('iaMatchTypeBadge');
        if (badgeEl) {
            badgeEl.textContent = data.matched ? (data.match_type === 'exact' ? 'CNM Library Exact Match' : 'CNM Library Semantic Match') : 'CNM Intelligent Reframe';
        }

        const studentInput = document.getElementById('iaStudentEmpoweringInput');
        if (studentInput) {
            studentInput.value = data.empowering_belief || '';
        }

        const resSec = document.getElementById('iaAnalysisResultSection');
        if (resSec) resSec.style.display = 'block';

        const persSec = document.getElementById('iaPersonalizeSection');
        if (persSec) persSec.style.display = 'block';

        updateIdentityStatementPreview();

        if (resSec) {
            resSec.scrollIntoView({ behavior: 'smooth' });
        }
    }

    // "USE THIS BELIEF" CTA Button
    const btnUseEmpowering = document.getElementById('btnUseEmpoweringBelief');
    if (btnUseEmpowering) {
        btnUseEmpowering.addEventListener('click', function() {
            const studentInput = document.getElementById('iaStudentEmpoweringInput');
            if (currentAnalysis && studentInput) {
                studentInput.value = currentAnalysis.empowering_belief || '';
                updateIdentityStatementPreview();
                studentInput.scrollIntoView({ behavior: 'smooth' });
                studentInput.focus();
            }
        });
    }

    // Dynamic Identity Statement Preview Updater
    const studentEmpInput = document.getElementById('iaStudentEmpoweringInput');
    const ref1Input = document.getElementById('iaRef1Input');
    const ref2Input = document.getElementById('iaRef2Input');
    const ref3Input = document.getElementById('iaRef3Input');

    [studentEmpInput, ref1Input, ref2Input, ref3Input].forEach(el => {
        if (el) el.addEventListener('input', updateIdentityStatementPreview);
    });

    function updateIdentityStatementPreview() {
        const empText = (studentEmpInput?.value || '').trim();
        const r3Text  = (ref3Input?.value || '').trim();

        let stmt = empText;
        if (!stmt) {
            stmt = 'I am a resilient problem-solver who executes daily commitments with discipline.';
        }

        if (r3Text) {
            stmt += ' Action Anchor: ' + r3Text;
        }

        const previewBox = document.getElementById('iaIdentityStatementBox');
        if (previewBox) {
            previewBox.textContent = '"' + stmt + '"';
        }
    }

    // Save to Identity Vault Button with Double-Click Lock & Server Hydration
    const btnSaveVault = document.getElementById('btnSaveIdentityVault');
    if (btnSaveVault) {
        btnSaveVault.addEventListener('click', function() {
            if (btnSaveVault.disabled) return;

            if (!currentAnalysis) {
                if (window.CNMUI) window.CNMUI.toast('Please analyze a disempowering belief first.', 'warning');
                return;
            }

            const empVal  = (studentEmpInput?.value || '').trim();
            const r1Val   = (ref1Input?.value || '').trim();
            const r2Val   = (ref2Input?.value || '').trim();
            const r3Val   = (ref3Input?.value || '').trim();
            const stmtBox = document.getElementById('iaIdentityStatementBox');
            const stmtVal = (stmtBox?.textContent || '').replace(/^"|"$/g, '').trim();

            if (!empVal) {
                if (window.CNMUI) window.CNMUI.toast('Please enter or select an empowering belief before saving.', 'warning');
                return;
            }

            btnSaveVault.disabled = true;
            btnSaveVault.style.opacity = '0.6';
            btnSaveVault.style.cursor = 'not-allowed';
            btnSaveVault.textContent = '⏳ SAVING TO IDENTITY VAULT...';

            fetch(getRestUrl('dashboard/identity-audit/save'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getFetchNonce()
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    limiting_belief: currentAnalysis.limiting_belief,
                    belief_category: currentAnalysis.category || currentCategory,
                    matched_belief_id: currentAnalysis.matched_belief_id || '',
                    coach_analysis: currentAnalysis.coach_analysis,
                    approved_empowering_belief: currentAnalysis.empowering_belief,
                    student_empowering_belief: empVal,
                    reference_1: r1Val,
                    reference_2: r2Val,
                    reference_3: r3Val,
                    identity_statement: stmtVal,
                    related_tools: currentAnalysis.related_tools || []
                })
            })
            .then(res => res.json())
            .then(data => {
                btnSaveVault.disabled = false;
                btnSaveVault.style.opacity = '1';
                btnSaveVault.style.cursor = 'pointer';
                btnSaveVault.textContent = '✓ SAVE TO MY IDENTITY VAULT';

                if (data && data.success) {
                    const toast = document.getElementById('iaToastMessage');
                    if (toast) {
                        toast.textContent = '✓ Saved to your Identity Vault.';
                        toast.style.display = 'block';
                        setTimeout(() => { toast.style.display = 'none'; }, 4000);
                    }

                    if (Array.isArray(data.history)) {
                        renderHistoryList(data.history);
                    } else {
                        fetchHistoryFromServer();
                    }

                    window.dispatchEvent(new CustomEvent('cnm:identity-audit-saved', { detail: data }));
                } else {
                    const rawErr = (data && data.error) ? String(data.error) : '';
                    if (rawErr && !/database|mysql|wpdb|php|stack trace|fatal|uncaught|rest_no_route/i.test(rawErr)) {
                        if (window.CNMUI) window.CNMUI.toast(rawErr, 'error');
                    } else {
                        if (rawErr) console.error('Save Identity Audit error:', rawErr);
                        if (window.CNMUI) window.CNMUI.toast("We couldn't save this audit. Please try again.", 'error');
                    }
                }
            })
            .catch(err => {
                btnSaveVault.disabled = false;
                btnSaveVault.style.opacity = '1';
                btnSaveVault.style.cursor = 'pointer';
                btnSaveVault.textContent = '✓ SAVE TO MY IDENTITY VAULT';
                console.error('Save Identity Audit error:', err);
                if (window.CNMUI) window.CNMUI.toast("We couldn't save this audit. Please try again.", 'error');
            });
        });
    }

    // Fetch history from server (source of truth)
    function fetchHistoryFromServer() {
        fetch(getRestUrl('dashboard/identity-audit/history'), {
            method: 'GET',
            headers: {
                'X-WP-Nonce': getFetchNonce()
            },
            credentials: 'same-origin'
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success && Array.isArray(data.history)) {
                renderHistoryList(data.history);
            }
        })
        .catch(err => {
            console.error('Fetch history error:', err);
        });
    }

    function renderHistoryList(records) {
        const badgeEl = document.getElementById('iaHistoryCountBadge');
        if (badgeEl) {
            badgeEl.textContent = (records ? records.length : 0) + ' Saved Audits';
        }

        const hintEl = document.getElementById('iaHistoryScrollHint');
        if (hintEl) {
            hintEl.style.display = (records && records.length > 2) ? 'block' : 'none';
        }

        const gridEl = document.getElementById('iaHistoryGrid');
        if (!gridEl) return;

        if (!records || records.length === 0) {
            gridEl.innerHTML = '<div class="cnm-u-text-center cnm-p-8 cnm-text-primary cnm-fs-md">🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!</div>';
            return;
        }

        let html = '';
        records.forEach(item => {
            const dateStr = item.created_at ? item.created_at.substring(0, 10) : 'Recent';
            const cat = escapeHtml(item.belief_category || 'General');
            const lim = escapeHtml(item.limiting_belief || '');
            const emp = escapeHtml(item.student_empowering_belief || item.approved_empowering_belief || '');
            const stmt = escapeHtml(item.identity_statement || '');

            let refsHtml = '';
            if (item.reference_1) refsHtml += `<div>• <strong>Past Proof:</strong> ${escapeHtml(item.reference_1)}</div>`;
            if (item.reference_2) refsHtml += `<div>• <strong>Growth Evidence:</strong> ${escapeHtml(item.reference_2)}</div>`;
            if (item.reference_3) refsHtml += `<div>• <strong>Action Anchor:</strong> ${escapeHtml(item.reference_3)}</div>`;

            html += `
                <div class="cnm-bg-subtle cnm-border cnm-radius-md cnm-p-5">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                        <span class="cnm-fs-xs cnm-pad-badge cnm-radius-md cnm-bg-gold-soft cnm-border-warning cnm-text-gold cnm-u-font-bold">
                            ${cat}
                        </span>
                        <span class="cnm-fs-sm cnm-text-primary">${dateStr}</span>
                    </div>

                    <div class="cnm-mb-2">
                        <span class="cnm-fs-xs cnm-u-font-bold cnm-text-error cnm-uppercase">LIMITING BELIEF:</span>
                        <div class="cnm-fs-md cnm-text-primary cnm-italic cnm-mt-1">
                            "${lim}"
                        </div>
                    </div>

                    <div class="cnm-mb-2">
                        <span class="cnm-fs-xs cnm-u-font-bold cnm-u-color-emerald cnm-uppercase">EMPOWERING BELIEF:</span>
                        <div class="cnm-fs-base cnm-u-font-bold cnm-u-color-emerald cnm-mt-1">
                            "${emp}"
                        </div>
                    </div>

                    <div class="cnm-bg-gold-tint cnm-border-l-warning cnm-pad-input cnm-radius-sm cnm-u-mt-3">
                        <span class="cnm-fs-2xs cnm-fw-extrabold cnm-text-gold cnm-uppercase cnm-u-block cnm-mb-1">REWIRED IDENTITY STATEMENT</span>
                        <div class="cnm-fs-md cnm-text-white cnm-u-font-semi cnm-u-leading-14">
                            ${stmt}
                        </div>
                    </div>

                    ${refsHtml ? `<div class="cnm-u-mt-3 cnm-pt-2 cnm-border-t-dashed cnm-fs-sm cnm-text-primary">${refsHtml}</div>` : ''}
                </div>
            `;
        });

        gridEl.innerHTML = html;
    }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function handlePageTitleVisibility() {
        const pt = document.getElementById('pageTitle');
        if (!pt) return;
        const wrapper = document.getElementById('identityAuditWrapper') || document.getElementById('page-identity-audit');
        if (wrapper && wrapper.offsetParent !== null) {
            pt.style.display = 'none';
        }
    }

    // Hydrate history from server on SPA navigation
    window.addEventListener('cnm:page:changed', function(e) {
        handlePageTitleVisibility();
        if (e && e.detail && (e.detail.targetId === 'identity-audit' || e.detail.targetId === 'rewire-identity-audit')) {
            fetchHistoryFromServer();
        }
    });

    window.addEventListener('hashchange', handlePageTitleVisibility);

    // Hydrate history from server on cold load & hide duplicate title
    handlePageTitleVisibility();
    setTimeout(handlePageTitleVisibility, 50);
    fetchHistoryFromServer();
})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyMissionLaunchBoot');
    if (!bootEl) { return; }
    var mlBoot = (function(){var el=document.getElementById('cnmLegacyMissionLaunchBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
// Server-rendered initial goal state — the JS live-updater must anchor to this
// value, never to a DOM-parsed string, to avoid drift across multiple events.
const CNM_GOAL_INIT_DONE = Number(mlBoot.goalDone || 0);
const CNM_GOAL_TARGET = Number(mlBoot.goalTarget || 3);
// sessionIncrements tracks completions during the CURRENT page session only.
let cnmSessionIncrements   = 0;

cnmLegacyOnReady(() => {
    // Helper: rebuild Mission History showing only latest status per entry_uuid
    function deduplicateHistoryTable() {
        const tbody = document.getElementById('past-sessions-body');
        if (!tbody) return;
        const rows = Array.from(tbody.querySelectorAll('tr[data-uuid]'));
        const seen = {};
        // Status priority: completed > in_progress > planned (higher = wins)
        const priority = { completed: 3, in_progress: 2, planned: 1 };
        rows.forEach(row => {
            const uuid = row.getAttribute('data-uuid');
            if (!uuid) return;
            if (!seen[uuid] || (priority[row.getAttribute('data-status')] || 0) > (priority[seen[uuid].getAttribute('data-status')] || 0)) {
                if (seen[uuid]) seen[uuid].remove();
                seen[uuid] = row;
            } else {
                row.remove();
            }
        });
    }

    // ─── Behavioural daily-target helper ────────────────────────────────────
    // DAILY_TARGET and CNM_GOAL_INIT_DONE are injected by PHP above the
    // DOMContentLoaded block so they are available before this closure runs.

    function getMissionGoalState(done) {
        const target  = CNM_GOAL_TARGET;   // read from PHP, not hardcoded
        const capped  = Math.min(done, target);
        const pct     = Math.round((capped / target) * 100);
        let label, text, accentColor, bgColor, borderColor;

        if (done === 0) {
            label = 'Next Goal';
            text  = 'Complete your first Focus Block today.';
        } else if (done === 1) {
            label = 'Next Goal';
            text  = 'Complete 2 more Focus Blocks today.';
        } else if (done === 2) {
            label = 'Next Goal';
            text  = "Complete 1 more Focus Block to achieve today's target.";
        } else {
            label = '\uD83C\uDF89 Daily Goal Achieved';
            text  = 'Excellent work. Any additional Focus Block today will further strengthen your Readiness Score.';
        }

        const achieved = done >= target;
        accentColor  = achieved ? '#fbbf24' : '#10b981';
        bgColor      = achieved ? 'rgba(251,191,36,0.06)'  : 'rgba(16,185,129,0.05)';
        borderColor  = achieved ? 'rgba(251,191,36,0.25)'  : 'rgba(16,185,129,0.15)';

        return { capped, pct, label, text, accentColor, bgColor, borderColor };
    }

    function applyMissionGoalState(done) {
        const s = getMissionGoalState(done);
        const doneLabel   = document.getElementById('tm-done-label');
        const progressBar = document.getElementById('tm-progress-bar');
        const goalPanel   = document.getElementById('tm-goal-panel');
        const goalLabel   = document.getElementById('tm-goal-label');
        const nextGoalEl  = document.getElementById('tm-next-goal');

        if (doneLabel)   doneLabel.textContent = `${s.capped} / ${DAILY_TARGET}`;
        if (progressBar) progressBar.style.width = `${s.pct}%`;
        if (goalPanel) {
            goalPanel.style.background   = s.bgColor;
            goalPanel.style.borderColor  = s.borderColor;
        }
        if (goalLabel) {
            goalLabel.textContent = s.label;
            goalLabel.style.color = s.accentColor;
        }
        if (nextGoalEl)  nextGoalEl.textContent = s.text;
    }
    // ─────────────────────────────────────────────────────────────────────────

    // 1. Listen for Mission Planned Event
    document.addEventListener('cnm:mission:planned', (e) => {
        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#cbd5e1';
            journeyFocus.style.fontWeight = 'normal';
            journeyFocus.innerHTML = '<span>○</span> <span>Focus Block</span>';
        }
    });

    // 2. Listen for Focus Block Start Event
    document.addEventListener('cnm:focus-block:start', (e) => {
        const savedStatus = document.getElementById('saved-plan-status');
        if (savedStatus) {
            savedStatus.textContent = 'In Progress';
            savedStatus.style.background = 'rgba(56,189,248,0.2)';
            savedStatus.style.color = '#38bdf8';
            savedStatus.style.borderColor = 'rgba(56,189,248,0.4)';
        }

        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#38bdf8';
            journeyFocus.style.fontWeight = '700';
            journeyFocus.innerHTML = '<span>🟡</span> <span>Focus Block In Progress</span>';
        }

        // Update Mission History row status to In Progress (live)
        const pastTbody = document.getElementById('past-sessions-body');
        if (pastTbody && pastTbody.firstElementChild) {
            const firstRow = pastTbody.firstElementChild;
            firstRow.setAttribute('data-status', 'in_progress');
            const badge = firstRow.querySelector('span');
            if (badge) {
                badge.textContent = '🔵 In Progress';
                badge.style.color = '#38bdf8';
                badge.style.borderColor = '#38bdf8';
            }
        }
    });

    // 3. Listen for Focus Block Completion Event
    document.addEventListener('cnm:focus-block:completed', (e) => {
        const savedStatus = document.getElementById('saved-plan-status');
        if (savedStatus) {
            savedStatus.textContent = 'Completed';
            savedStatus.style.background = 'rgba(16,185,129,0.2)';
            savedStatus.style.color = '#10b981';
            savedStatus.style.borderColor = 'rgba(16,185,129,0.4)';
        }

        const journeyFocus = document.getElementById('journey-step-focus');
        if (journeyFocus) {
            journeyFocus.style.color = '#10b981';
            journeyFocus.style.fontWeight = '700';
            journeyFocus.innerHTML = '<span>✔</span> <span>Focus Block Completed</span>';
        }

        // Update Mission History: mark first row completed, then deduplicate
        const pastTbody = document.getElementById('past-sessions-body');
        if (pastTbody && pastTbody.firstElementChild) {
            const firstRow = pastTbody.firstElementChild;
            firstRow.setAttribute('data-status', 'completed');
            const badge = firstRow.querySelector('span');
            if (badge) {
                badge.textContent = '🟢 Completed';
                badge.style.color = '#10b981';
                badge.style.borderColor = '#10b981';
            }
        }
        deduplicateHistoryTable();

        // Update THIS WEEK stats
        const completedEl = document.getElementById('completed-sessions-val');
        const rateEl = document.getElementById('completion-rate-val');
        const plansEl = document.getElementById('mission-count-val');
        let plans = 1, curCompleted = 1;
        if (completedEl && plansEl) {
            plans = parseInt(plansEl.textContent || '1') || 1;
            curCompleted = parseInt(completedEl.textContent.split('/')[0] || '0') + 1;
            completedEl.textContent = `${curCompleted} / ${plans}`;
            if (rateEl) rateEl.textContent = `${Math.round((curCompleted / plans) * 100)}%`;
        }

        // Update TODAY'S MISSION card live.
        // IMPORTANT: anchor to CNM_GOAL_INIT_DONE (server-rendered) + session increments.
        // Never parse the DOM label — that value is already capped and will drift
        // if the student completes more than target blocks in one session.
        cnmSessionIncrements++;
        applyMissionGoalState(CNM_GOAL_INIT_DONE + cnmSessionIncrements);

        // Update RANK MOMENTUM XP live
        const xpEl = document.getElementById('rm-xp-today');
        if (xpEl) {
            const prevXp = parseInt((xpEl.textContent || '0').replace(/[^0-9]/g, '')) || 0;
            xpEl.textContent = `+${prevXp + 75} XP`;
        }

        // Update Rank Momentum label
        const momentumEl = document.getElementById('rm-momentum-val');
        if (momentumEl && plans > 0) {
            const rate = Math.round((curCompleted / plans) * 100);
            if (rate >= 70) { momentumEl.textContent = '↑ Improving'; momentumEl.style.color = '#10b981'; }
            else if (rate < 40) { momentumEl.textContent = '↓ Needs Attention'; momentumEl.style.color = '#f87171'; }
            else { momentumEl.textContent = '→ Stable'; momentumEl.style.color = '#fbbf24'; }
        }
    });
});
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyOperatorProfileBoot');
    if (!bootEl) { return; }
    var opBoot = (function(){var el=document.getElementById('cnmLegacyOperatorProfileBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
    let isRefreshing = false;
    let refreshQueued = false;

    window.refreshOperatorProfileReadModel = async function() {
        if (isRefreshing) {
            refreshQueued = true;
            return;
        }
        isRefreshing = true;

        const wrapper = document.getElementById('rewireOperatorProfileWrapper');
        const staleBadge = document.getElementById('cnmOpStaleBadge');
        if (!wrapper) { isRefreshing = false; return; }

        try {
            do {
                refreshQueued = false;

                const studentId = Number(opBoot.studentId || 0);
                const nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
                const res = await fetch('/wp-json/cnm-dashboard/v1/operator/profile?student_id=' + studentId, {
                    headers: {
                        'X-WP-Nonce': nonce
                    }
                });

                if (!res.ok) {
                    console.warn('[OperatorProfile] Backend read model refresh returned HTTP', res.status);
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                const json = await res.json();
                if (!json || !json.success || !json.profile) {
                    console.warn('[OperatorProfile] Invalid profile response payload');
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                // Successfully received authoritative profile: hide stale badge
                if (staleBadge) staleBadge.style.display = 'none';

                const profile = json.profile;
                const meta = profile.meta || {};
                const studentIdent = profile.student_identity;
                const recordedStudy = profile.recorded_study || {};
                const hist14 = recordedStudy.historical_14_days || {};
                const todayAct = recordedStudy.today || {};
                const planner = profile.current_planning_snapshot || {};
                const obs = profile.evidence_observation || {};
                const action = profile.suggested_action || {};
                const timing = profile.timing_audit || {};
                const evMeta = profile.evidence_meta || {};
                const sources = profile.source_status || {};

                // 1. Header & Computation Parameters: Generated Timestamp & Window/TZ
                const genAtEl = document.getElementById('cnmOpGeneratedAtVal');
                if (genAtEl && meta.generated_at) genAtEl.textContent = meta.generated_at;

                const windowEl = document.getElementById('cnmOpWindowVal');
                if (windowEl && meta.observation_window) {
                    windowEl.textContent = `${meta.observation_window.historical_start} → ${meta.observation_window.historical_end}`;
                }
                const tzEl = document.getElementById('cnmOpTzVal');
                if (tzEl && meta.timezone) tzEl.textContent = meta.timezone;

                // 2. Personal Student Identity Statement Card
                const identContent = document.getElementById('cnmOpIdentityContent');
                if (identContent) {
                    identContent.innerHTML = '';
                    if (studentIdent && studentIdent.statement && studentIdent.statement.trim() !== '') {
                        const bodyDiv = document.createElement('div');
                        bodyDiv.className = 'cnm-op-identity-body';

                        const quote = document.createElement('blockquote');
                        quote.className = 'cnm-op-identity-quote';
                        quote.textContent = '“' + studentIdent.statement.trim() + '”';
                        bodyDiv.appendChild(quote);

                        const metaDiv = document.createElement('div');
                        metaDiv.className = 'cnm-op-identity-meta';

                        const catItem = document.createElement('span');
                        catItem.className = 'cnm-op-meta-item';
                        catItem.appendChild(document.createTextNode('Focus Dimension: '));
                        const catStrong = document.createElement('strong');
                        catStrong.textContent = studentIdent.category || 'General';
                        catItem.appendChild(catStrong);
                        metaDiv.appendChild(catItem);

                        const sep1 = document.createElement('span');
                        sep1.className = 'cnm-op-meta-sep';
                        sep1.textContent = '•';
                        metaDiv.appendChild(sep1);

                        const dateItem = document.createElement('span');
                        dateItem.className = 'cnm-op-meta-item';
                        const dateStr = (studentIdent.updated_at || '').substring(0, 10);
                        dateItem.textContent = 'Last Affirmed: ' + (dateStr || 'Today');
                        metaDiv.appendChild(dateItem);

                        const sep2 = document.createElement('span');
                        sep2.className = 'cnm-op-meta-sep';
                        sep2.textContent = '•';
                        metaDiv.appendChild(sep2);

                        const editLink = document.createElement('a');
                        editLink.href = '#identity-audit';
                        editLink.className = 'cnm-op-link-gold';
                        editLink.id = 'cnmOpUpdateIdentityLink';
                        editLink.setAttribute('data-target', 'identity-audit');
                        editLink.textContent = 'Update in Identity Audit →';
                        editLink.onclick = function(e) {
                            if (window.navigateTo) {
                                e.preventDefault();
                                window.navigateTo('identity-audit');
                            } else {
                                window.location.hash = 'identity-audit';
                            }
                        };
                        metaDiv.appendChild(editLink);

                        bodyDiv.appendChild(metaDiv);
                        identContent.appendChild(bodyDiv);
                    } else {
                        const emptyDiv = document.createElement('div');
                        emptyDiv.className = 'cnm-op-empty-state';

                        const emptyP = document.createElement('p');
                        emptyP.className = 'cnm-op-empty-text';
                        emptyP.textContent = 'No personal identity statement recorded yet.';
                        emptyDiv.appendChild(emptyP);

                        const estBtn = document.createElement('a');
                        estBtn.href = '#identity-audit';
                        estBtn.className = 'cnm-op-btn-gold-sm';
                        estBtn.id = 'cnmOpEstablishIdentityBtn';
                        estBtn.setAttribute('data-target', 'identity-audit');
                        estBtn.textContent = 'Establish Statement in Identity Audit →';
                        estBtn.onclick = function(e) {
                            if (window.navigateTo) {
                                e.preventDefault();
                                window.navigateTo('identity-audit');
                            } else {
                                window.location.hash = 'identity-audit';
                            }
                        };
                        emptyDiv.appendChild(estBtn);

                        identContent.appendChild(emptyDiv);
                    }
                }

                // 3. Recorded Study Overview (Top Stats Grid: 14 complete days + today)
                const histTimerVal = document.getElementById('cnmOpHistTimerVal');
                const histTimerSub = document.getElementById('cnmOpHistTimerSub');
                if (histTimerVal) histTimerVal.textContent = Number(hist14.timer_hours || 0).toFixed(1);
                if (histTimerSub) histTimerSub.textContent = `${hist14.timer_sessions_count || 0} timed focus sessions`;

            const histManualVal = document.getElementById('cnmOpHistManualVal');
            const histManualSub = document.getElementById('cnmOpHistManualSub');
            if (histManualVal) histManualVal.textContent = Number(hist14.manual_hours || 0).toFixed(1);
            if (histManualSub) histManualSub.textContent = `${hist14.manual_sessions_count || 0} self-reported study logs`;

            const qDaysVal = document.getElementById('cnmOpQualifyingDaysVal');
            if (qDaysVal) {
                const qCount = (hist14.qualifying_study_days_count !== undefined) ? hist14.qualifying_study_days_count : (hist14.qualifying_study_days || 0);
                qDaysVal.innerHTML = '';
                qDaysVal.appendChild(document.createTextNode(qCount));
                const unitSpan = document.createElement('span');
                unitSpan.className = 'cnm-op-stat-unit';
                unitSpan.textContent = '/ 14 days';
                qDaysVal.appendChild(unitSpan);
            }

            const splitEl = document.getElementById('cnmOpTodaySplitVal') || wrapper.querySelector('.cnm-op-stat-split-val');
            if (splitEl) {
                const timerH = Number(todayAct.timer_hours || 0).toFixed(1);
                const manualH = Number(todayAct.manual_hours || 0).toFixed(1);
                const timerSecs = parseInt(todayAct.timer_seconds || 0, 10);
                const manualSecs = parseInt(todayAct.manual_seconds || 0, 10);

                splitEl.setAttribute('data-timer-seconds', timerSecs);
                splitEl.setAttribute('title', `${timerSecs}s timer / ${manualSecs}s manual`);

                splitEl.innerHTML = '';
                const part1 = document.createElement('span');
                part1.className = 'cnm-op-val-part';
                part1.textContent = timerH;
                const sm1 = document.createElement('small');
                sm1.textContent = 'h timer';
                part1.appendChild(sm1);

                const sep = document.createElement('span');
                sep.className = 'cnm-op-val-sep';
                sep.textContent = ' / ';

                const part2 = document.createElement('span');
                part2.className = 'cnm-op-val-part';
                part2.textContent = manualH;
                const sm2 = document.createElement('small');
                sm2.textContent = 'h manual';
                part2.appendChild(sm2);

                splitEl.appendChild(part1);
                splitEl.appendChild(sep);
                splitEl.appendChild(part2);
            }
            const todaySubEl = document.getElementById('cnmOpTodaySubtext') || wrapper.querySelector('.cnm-op-stat-today .cnm-op-stat-subtext');
            if (todaySubEl) {
                const tCount = todayAct.timer_sessions_count || 0;
                const mCount = todayAct.manual_sessions_count || 0;
                todaySubEl.textContent = `${tCount} timer + ${mCount} manual logs (separate)`;
            }

            // 3. 14-Day Activity Rhythm Strip
            const rhythmStrip = document.getElementById('cnmOpRhythmStrip');
            if (rhythmStrip && Array.isArray(hist14.daily_breakdown)) {
                rhythmStrip.innerHTML = '';
                hist14.daily_breakdown.forEach(d => {
                    const node = document.createElement('div');
                    node.className = 'cnm-op-day-node ' + (d.is_qualifying ? 'is-active' : 'is-inactive');
                    const tMins = parseInt(d.timer_minutes || 0, 10);
                    const mMins = parseInt(d.manual_minutes || 0, 10);
                    const tests = parseInt(d.tests_count || 0, 10);
                    const resets = parseInt(d.resets_count || 0, 10);
                    node.title = `${d.date}: ${tMins}m timer, ${mMins}m manual, ${tests} tests, ${resets} resets (separate)`;

                    const dot = document.createElement('span');
                    dot.className = 'cnm-op-day-dot';

                    const dateSpan = document.createElement('span');
                    dateSpan.className = 'cnm-op-day-date';
                    dateSpan.textContent = d.date ? d.date.substring(5) : '';

                    const valSpan = document.createElement('span');
                    valSpan.className = 'cnm-op-day-val';
                    valSpan.textContent = `${tMins + mMins}m`;

                    node.appendChild(dot);
                    node.appendChild(dateSpan);
                    node.appendChild(valSpan);
                    rhythmStrip.appendChild(node);
                });
            }

            // 4. Current Planning Snapshot Stats
            const statEls = wrapper.querySelectorAll('.cnm-op-planner-stat');
            if (statEls.length >= 4) {
                const pTodayNum = statEls[0].querySelector('.cnm-op-planner-num');
                const pTodaySub = statEls[0].querySelector('.cnm-op-planner-sub');
                if (pTodayNum) pTodayNum.textContent = (planner.today_pending_tasks !== undefined) ? planner.today_pending_tasks : 0;
                if (pTodaySub) pTodaySub.textContent = (planner.today_total_tasks || 0) + ' scheduled for today';

                const pOverallNum = statEls[1].querySelector('.cnm-op-planner-num');
                if (pOverallNum) pOverallNum.textContent = (planner.pending_tasks !== undefined) ? planner.pending_tasks : 0;

                const pTotalNum = statEls[2].querySelector('.cnm-op-planner-num');
                if (pTotalNum) pTotalNum.textContent = (planner.total_scheduled_tasks !== undefined) ? planner.total_scheduled_tasks : 0;

                const pCompNum = statEls[3].querySelector('.cnm-op-planner-num');
                if (pCompNum) pCompNum.textContent = (planner.completed_tasks !== undefined) ? planner.completed_tasks : 0;
            }

            // 5. Subject Breakdown in Planner
            const subjectsWrap = document.getElementById('cnmOpSubjectsWrap');
            const subjectPills = document.getElementById('cnmOpSubjectPills');
            const sb = planner.subjects_breakdown || {};
            const sbKeys = Object.keys(sb);

            if (subjectsWrap && subjectPills) {
                if (sbKeys.length > 0) {
                    subjectsWrap.style.display = 'block';
                    subjectPills.innerHTML = '';
                    sbKeys.forEach(sName => {
                        const sData = sb[sName];
                        const pill = document.createElement('span');
                        pill.className = 'cnm-op-subj-pill';
                        const b = document.createElement('strong');
                        b.textContent = sName + ':';
                        pill.appendChild(b);
                        pill.appendChild(document.createTextNode(` ${sData.total || 0} task(s) (${sData.completed || 0} completed)`));
                        subjectPills.appendChild(pill);
                    });
                } else {
                    subjectsWrap.style.display = 'none';
                    subjectPills.innerHTML = '';
                }
            }

            // 6. Evidence-Backed Observation
            const obsTitleEl = wrapper.querySelector('.cnm-op-obs-title');
            const obsStmtEl = wrapper.querySelector('.cnm-op-obs-statement');
            const obsBadgeEl = wrapper.querySelector('.cnm-op-obs-card .cnm-op-badge-subtle');
            if (obsTitleEl && obs.title) obsTitleEl.textContent = obs.title;
            if (obsStmtEl && obs.statement) obsStmtEl.textContent = obs.statement;
            if (obsBadgeEl && obs.sample_size) obsBadgeEl.textContent = obs.sample_size;

            const citationsWrap = wrapper.querySelector('.cnm-op-obs-card .cnm-op-cite-chips');
            if (citationsWrap && Array.isArray(obs.evidence_citations)) {
                citationsWrap.innerHTML = '';
                obs.evidence_citations.forEach(c => {
                    const chip = document.createElement('span');
                    chip.className = 'cnm-op-cite-chip';
                    chip.textContent = c;
                    citationsWrap.appendChild(chip);
                });
            }

            // 7. Recommended Next Action
            const actionTitleEl = wrapper.querySelector('.cnm-op-action-title');
            const actionDescEl = wrapper.querySelector('.cnm-op-action-desc');
            const actionBtnEl = document.getElementById('cnmOpSuggestedActionBtn');

            if (actionTitleEl && action.title) actionTitleEl.textContent = action.title;
            if (actionDescEl && action.description) actionDescEl.textContent = action.description;
            if (actionBtnEl && action.action_label && action.action_url) {
                actionBtnEl.textContent = '⚡ ' + action.action_label;
                actionBtnEl.setAttribute('href', action.action_url);
                actionBtnEl.onclick = function() {
                    const target = action.action_url.replace(/^#/, '');
                    if (window.navigateTo) window.navigateTo(target);
                    else window.location.hash = target;
                };
            }

            // 8. Source Availability
            const srcWarning = document.getElementById('cnmOpSourceWarning');
            const srcList = document.getElementById('cnmOpSourceWarningList');
            const unavailable = [];
            Object.keys(sources).forEach(k => {
                if (sources[k] && sources[k].status === 'source_unavailable') {
                    unavailable.push(k + (sources[k].error ? ` (${sources[k].error})` : ''));
                }
            });
            if (srcWarning && srcList) {
                if (unavailable.length > 0) {
                    srcList.textContent = unavailable.join(', ');
                    srcWarning.style.display = 'block';
                } else {
                    srcWarning.style.display = 'none';
                }
            }

            // 9. Evidence Drawer Audit Items & Citation Ledger
            const obsTimeEl = document.getElementById('cnmOpAuditObserved');
            if (obsTimeEl) obsTimeEl.textContent = `${timing.observed_timestamp_sessions || 0} session(s) with both started_at and completed_at`;

            const reconTimeEl = document.getElementById('cnmOpAuditReconstructed');
            if (reconTimeEl) reconTimeEl.textContent = `${timing.reconstructed_interval_sessions || 0} session(s) estimated from completed_at - duration_seconds`;

            const invalidTimeEl = document.getElementById('cnmOpAuditInvalid');
            if (invalidTimeEl) invalidTimeEl.textContent = `${timing.invalid_timestamp_sessions || 0} session(s) excluded due to missing/corrupted timestamps`;

            const overlapEl = document.getElementById('cnmOpAuditOverlap');
            if (overlapEl) overlapEl.textContent = `${timing.manual_timer_overlap_seconds || 0}s potential overlap between manual logs and timer sessions`;

            const resetsEl = document.getElementById('cnmOpAuditResets');
            if (resetsEl) {
                const rCount = (timing.resets_summary && timing.resets_summary.total_resets_14d) || 0;
                resetsEl.textContent = `Resets are tracked separately (${rCount} recorded) and excluded from study-day qualification.`;
            }

            const drawerCitesWrap = document.getElementById('cnmOpDrawerCitationsWrap');
            const drawerCitesTitle = document.getElementById('cnmOpDrawerCitationsTitle');
            const drawerCitesChips = document.getElementById('cnmOpDrawerCitationsChips');
            const allRefs = evMeta.all_evidence_references || [];

            if (drawerCitesWrap && drawerCitesChips) {
                if (allRefs.length > 0) {
                    drawerCitesWrap.style.display = 'block';
                    if (drawerCitesTitle) {
                        drawerCitesTitle.textContent = `Evaluated Citation Ledger (${allRefs.length} records):`;
                    }
                    drawerCitesChips.innerHTML = '';
                    const displayRefs = allRefs.slice(0, 20);
                    displayRefs.forEach(ref => {
                        const chip = document.createElement('span');
                        chip.className = 'cnm-op-cite-chip';
                        chip.textContent = ref;
                        drawerCitesChips.appendChild(chip);
                    });
                    if (allRefs.length > 20) {
                        const moreChip = document.createElement('span');
                        moreChip.className = 'cnm-op-cite-chip';
                        moreChip.textContent = `+${allRefs.length - 20} more`;
                        drawerCitesChips.appendChild(moreChip);
                    }
                } else {
                    drawerCitesWrap.style.display = 'none';
                    drawerCitesChips.innerHTML = '';
                }
            }

            } while (refreshQueued);

        } catch (err) {
            console.error('[OperatorProfile] Refresh error:', err);
            if (staleBadge) staleBadge.style.display = 'inline-flex';
        } finally {
            isRefreshing = false;
        }
    };

    // Refresh when planner updates
    window.addEventListener('cnm:planner-updated', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when focus block completes
    window.addEventListener('cnm:focus-block-completed', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when identity audit is saved
    window.addEventListener('cnm:identity-audit-saved', function() {
        window.refreshOperatorProfileReadModel();
    });

    // Refresh when entering Operator Profile through existing cnm:page:changed navigation event
    window.addEventListener('cnm:page:changed', function(e) {
        const targetId = (e && e.detail && e.detail.targetId) ? e.detail.targetId : '';
        if (targetId === 'rewire-operator' || targetId === 'operator-profile') {
            window.refreshOperatorProfileReadModel();
        }
    });

    // Refresh when navigating into operator profile
    function checkAndRefreshRoute() {
        if (window.location.hash === '#rewire-operator' || window.location.hash === '#operator-profile') {
            window.refreshOperatorProfileReadModel();
        }
    }
    window.addEventListener('hashchange', checkAndRefreshRoute);
    window.addEventListener('popstate', checkAndRefreshRoute);

    // Watch for display change on #page-rewire-operator via MutationObserver
    const pageContainer = document.getElementById('page-rewire-operator');
    if (pageContainer && window.MutationObserver) {
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(m) {
                if (m.type === 'attributes' && m.attributeName === 'style') {
                    if (pageContainer.style.display !== 'none') {
                        window.refreshOperatorProfileReadModel();
                    }
                }
            });
        });
        observer.observe(pageContainer, { attributes: true });
    }
})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyPowerZoneBoot');
    if (!bootEl) { return; }
    var pzBoot = (function(){var el=document.getElementById('cnmLegacyPowerZoneBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
'use strict';

const root = document.getElementById('rewirePowerZoneRoot');
if (!root) return;

// State holds in-memory dynamic state synced with server via UniversalToolManager
let currentState = {
    actions: pzBoot.actions || [],
    commitments: pzBoot.commitments || [],
    released_items: pzBoot.releasedItems || []
};

// Safe manager initialization
function getManager() {
    return (typeof window.UniversalToolManager !== 'undefined')
        ? new window.UniversalToolManager('power_zone', 'default')
        : (typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('power_zone', 'default') : null);
}

// Recalculates Focus Power Score dynamically and updates DOM
function updateCalculatedScore() {
    const actions = currentState.actions || [];
    const doneActions = actions.filter(a => a.done).length;
    const totalActions = actions.length;

    const screenTimeCommitted = !!(currentState.commitments && currentState.commitments.screen_time_sleep && currentState.commitments.screen_time_sleep.committed);
    const doneCommitments = screenTimeCommitted ? 1 : 0;
    const totalCommitments = 1;

    const totalUnits = totalActions + totalCommitments;
    const doneUnits = doneActions + doneCommitments;

    const scoreValEl = document.getElementById('pzScoreVal');
    const scoreBadgeEl = document.getElementById('pzScoreBadge');
    const ringProgressEl = root.querySelector('.pz-ring-progress');
    const executedStatEl = document.getElementById('pzExecutedStat');
    const progressTextEl = document.getElementById('pzExecProgressText');

    if (executedStatEl) executedStatEl.textContent = `${doneActions}/${totalActions}`;
    if (progressTextEl) progressTextEl.textContent = `${doneActions} of ${totalActions} done`;

    if (totalUnits === 0) {
        if (scoreValEl) scoreValEl.textContent = '--';
        if (scoreBadgeEl) {
            scoreBadgeEl.textContent = 'Collecting Data';
            scoreBadgeEl.style.background = '#94A3B822';
            scoreBadgeEl.style.color = '#94A3B8';
            scoreBadgeEl.style.borderColor = '#94A3B844';
        }
        if (ringProgressEl) {
            const circ = 2 * Math.PI * 42;
            ringProgressEl.style.strokeDashoffset = circ;
        }
        return;
    }

    const score = Math.round((doneUnits / totalUnits) * 100);

    let label = 'Needs Attention';
    let color = '#F87171';
    if (score >= 80) { label = 'Peak Performance'; color = '#D6AF36'; }
    else if (score >= 50) { label = 'Building Focus'; color = '#10B981'; }

    if (scoreValEl) scoreValEl.textContent = score;
    if (scoreBadgeEl) {
        scoreBadgeEl.textContent = label;
        scoreBadgeEl.style.background = color + '22';
        scoreBadgeEl.style.color = color;
        scoreBadgeEl.style.borderColor = color + '44';
    }

    if (ringProgressEl) {
        const circ = 2 * Math.PI * 42;
        const offset = circ * (1 - score / 100);
        ringProgressEl.style.stroke = color;
        ringProgressEl.style.strokeDashoffset = offset;
    }

    updateRecommendedNextAction();
}

// Dynamically updates Recommended Next Action based on incomplete execution tasks
function updateRecommendedNextAction() {
    const container = document.getElementById('pzNextActionCardContainer');
    if (!container) return;

    const actions = currentState.actions || [];
    const pending = actions.filter(a => !a.done);

    if (pending.length > 0) {
        const next = pending[0];
        const upNext = pending.slice(1);

        let queueHtml = '';
        if (upNext.length > 0) {
            queueHtml = `
                <div class="pz-next-queue">
                    <div class="pz-queue-label">UP NEXT</div>
                    ${upNext.map(u => `<div class="pz-queue-item">${u.icon || '•'} ${escapeHtml(u.text)}</div>`).join('')}
                </div>
            `;
        }

        container.innerHTML = `
            <div class="pz-next-card">
                <div class="pz-next-icon">${next.icon || '⚡'}</div>
                <div>
                    <div class="pz-next-label">${escapeHtml(next.text)}</div>
                    <div class="pz-next-desc">High Priority Controllable Action</div>
                </div>
            </div>
            ${queueHtml}
            <button class="pz-begin-btn" type="button" onclick="document.getElementById('pzStartSessionBtn').click()">
                Execute Now →
            </button>
        `;
    } else {
        container.innerHTML = `
            <div class="pz-next-completed-state">
                <div class="cnm-fs-4xl cnm-u-mb-2">🎉</div>
                <div class="pz-next-label cnm-u-color-emerald">All Actions Executed Today!</div>
                <div class="pz-next-desc cnm-u-mt-1">You have completed all controllable execution items. Excellent focus.</div>
            </div>
        `;
    }
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

// Save complete state to DB using UniversalToolManager
async function persistState() {
    const mgr = getManager();
    if (!mgr) return;
    try {
        const doneActions = (currentState.actions || []).filter(a => a.done).length;
        const totalActions = (currentState.actions || []).length;
        const screenTimeCommitted = !!(currentState.commitments && currentState.commitments.screen_time_sleep && currentState.commitments.screen_time_sleep.committed);
        const doneUnits = doneActions + (screenTimeCommitted ? 1 : 0);
        const totalUnits = totalActions + 1;
        const progress = totalUnits > 0 ? Math.round((doneUnits / totalUnits) * 100) : 0;

        await mgr.save(currentState, 'active', progress);
    } catch (err) {
        console.error('[Power Zone Persist Error]', err);
    }
}

// ── Checkbox Actions Listener ──
document.querySelectorAll('#pzActionsList .pz-action-row').forEach(row => {
    row.addEventListener('click', (e) => {
        e.preventDefault();
        const cb = row.querySelector('.pz-action-cb');
        const actId = row.dataset.id;
        if (!cb || !actId) return;

        cb.checked = !cb.checked;
        const check = row.querySelector('.pz-action-check');

        if (cb.checked) {
            row.classList.add('pz-action--done');
            if (check) check.textContent = '✓';
        } else {
            row.classList.remove('pz-action--done');
            if (check) check.textContent = '';
        }

        // Update in-memory state
        const act = (currentState.actions || []).find(a => String(a.id) === String(actId));
        if (act) {
            act.done = cb.checked;
        }

        updateCalculatedScore();
        persistState();
    });
});

// ── Release Zone Listener ──
const releaseBtn = document.getElementById('pzReleaseBtn');
const releaseInput = document.getElementById('pzReleaseInput');
const releasedTags = document.getElementById('pzReleasedTags');
const releaseCountBadge = document.getElementById('pzReleaseCountBadge');
const releasedStatEl = document.getElementById('pzReleasedCount');

if (releaseBtn && releaseInput) {
    releaseBtn.addEventListener('click', () => {
        const text = releaseInput.value.trim();
        if (!text) return;

        if (!currentState.released_items) currentState.released_items = [];
        currentState.released_items.push({
            id: 'rel_' + Date.now(),
            text: text,
            timestamp: Date.now()
        });

        // Remove empty state hint if present
        const emptyHint = document.getElementById('pzEmptyReleasedHint');
        if (emptyHint) emptyHint.remove();

        const tag = document.createElement('div');
        tag.className = 'pz-released-tag';
        tag.innerHTML = `<span>${escapeHtml(text)}</span><span class="pz-tag-check">✓</span>`;
        if (releasedTags) releasedTags.prepend(tag);

        const count = currentState.released_items.length;
        if (releaseCountBadge) releaseCountBadge.textContent = `${count} released`;
        if (releasedStatEl) releasedStatEl.textContent = count;

        releaseInput.value = '';
        persistState();
    });
}

// ── Screen Time Commitment Modal Handler ──
const screenTimeActionBtn = document.getElementById('pzBtnScreenTimeAction');
const screenTimeModal = document.getElementById('pzScreenTimeModal');
const modalCloseBtn = document.getElementById('pzModalCloseBtn');
const modalCancelBtn = document.getElementById('pzModalCancelBtn');
const modalSubmitBtn = document.getElementById('pzModalSubmitBtn');
const commitmentCheckbox = document.getElementById('pzCommitmentCheckbox');

if (screenTimeActionBtn && screenTimeModal) {
    screenTimeActionBtn.addEventListener('click', () => {
        screenTimeModal.style.display = 'flex';
    });

    const closeModal = () => { screenTimeModal.style.display = 'none'; };
    if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
    if (modalCancelBtn) modalCancelBtn.addEventListener('click', closeModal);

    if (commitmentCheckbox && modalSubmitBtn) {
        commitmentCheckbox.addEventListener('change', () => {
            if (commitmentCheckbox.checked) {
                modalSubmitBtn.classList.add('pz-active');
            } else {
                modalSubmitBtn.classList.remove('pz-active');
            }
        });

        modalSubmitBtn.addEventListener('click', () => {
            if (!commitmentCheckbox.checked) return;

            if (!currentState.commitments) currentState.commitments = {};
            currentState.commitments.screen_time_sleep = {
                committed: true,
                text: 'I will take at least 7 hours of sleep daily.',
                timestamp: Date.now()
            };

            // Update UI row right component
            const rowRight = document.querySelector('#pzRowScreenTime .pz-inside-right');
            if (rowRight) {
                rowRight.innerHTML = `<span class="pz-committed-badge" id="pzScreenTimeBadge">Committed (7h Sleep) ✓</span>`;
            }

            closeModal();
            updateCalculatedScore();
            persistState();
        });
    }
}

// ── Deep Work Session Timer ──
const timerEl = document.getElementById('pzSessionTimer');
const statusEl = document.getElementById('pzSessionStatus');
const startBtn = document.getElementById('pzStartSessionBtn');
let sessionRunning = false;
let sessionSeconds = 5400; // 90 mins
let sessionInterval = null;

function fmtTime(s) {
    const m = Math.floor(s / 60);
    const sec = s % 60;
    return String(m).padStart(2,'0') + ':' + String(sec).padStart(2,'0');
}

if (startBtn) {
    startBtn.addEventListener('click', () => {
        if (!sessionRunning) {
            sessionRunning = true;
            startBtn.textContent = '⏹ End Session';
            if (statusEl) { statusEl.textContent = 'In Deep Work Session'; statusEl.classList.add('pz-running'); }
            sessionInterval = setInterval(() => {
                if (sessionSeconds > 0) {
                    sessionSeconds--;
                    if (timerEl) timerEl.textContent = fmtTime(sessionSeconds);
                } else {
                    clearInterval(sessionInterval);
                    sessionRunning = false;
                    startBtn.textContent = '▶ Begin 90-Min Session';
                    if (statusEl) { statusEl.textContent = 'Session Complete!'; statusEl.classList.remove('pz-running'); }
                }
            }, 1000);
        } else {
            sessionRunning = false;
            clearInterval(sessionInterval);
            startBtn.textContent = '▶ Begin 90-Min Session';
            if (statusEl) { statusEl.textContent = 'Session paused'; statusEl.classList.remove('pz-running'); }
            sessionSeconds = 5400;
            if (timerEl) timerEl.textContent = '90:00';
        }
    });
}

// Initialize SVG score ring position on load
updateCalculatedScore();

})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyProgressRadarBoot');
    if (!bootEl) { return; }
    var prBoot = (function(){var el=document.getElementById('cnmLegacyProgressRadarBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function() {
    let isRefreshing = false;
    let refreshQueued = false;
    let activePeriod = '7d';
    let activeMetric = 'timer_study';
    let cachedRadarData = null;

    window.refreshProgressRadarReadModel = async function(targetPeriod) {
        if (targetPeriod) {
            activePeriod = targetPeriod;
        }

        if (isRefreshing) {
            refreshQueued = true;
            return;
        }
        isRefreshing = true;

        const wrapper = document.getElementById('rewireProgressRadarWrapper');
        const staleBadge = document.getElementById('cnmRadarStaleBadge');
        if (!wrapper) { isRefreshing = false; return; }

        try {
            do {
                refreshQueued = false;

                const studentId = Number(prBoot.studentId || 0);
                const nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
                const url = '/wp-json/cnm-dashboard/v1/progress/radar?student_id=' + studentId + '&period=' + encodeURIComponent(activePeriod);
                const res = await fetch(url, {
                    headers: { 'X-WP-Nonce': nonce }
                });

                if (!res.ok) {
                    console.warn('[ProgressRadar] Backend refresh returned HTTP', res.status);
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                const json = await res.json();
                if (!json || !json.success || !json.radar) {
                    console.warn('[ProgressRadar] Invalid radar response payload');
                    if (staleBadge) staleBadge.style.display = 'inline-flex';
                    break;
                }

                if (staleBadge) staleBadge.style.display = 'none';

                const radar = json.radar;
                renderRadarPayload(radar);

            } while (refreshQueued);

        } catch (err) {
            console.error('[ProgressRadar] Refresh error:', err);
            if (staleBadge) staleBadge.style.display = 'inline-flex';
        } finally {
            isRefreshing = false;
        }
    };

    function renderRadarPayload(radar) {
        cachedRadarData = radar;
        const meta = radar.meta || {};
        const summary = radar.summary || {};
        const timerStudy = summary.timer_study || {};
        const manualStudy = summary.manual_study || {};
        const qualDays = summary.qualifying_study_days || {};
        const latestTest = summary.latest_assessment || {};
        const todayPlan = summary.today_planning || {};
        const pot = radar.progress_over_time || {};
        const subjView = radar.subject_view || {};
        const revMistakes = radar.revision_and_mistakes || {};
        const radarEval = radar.radar_evaluation || {};
        const insights = radar.insights || {};
        const evDetails = radar.evidence_details || {};

        // 1. Header Badges
        const covVal = document.getElementById('cnmRadarCoverageVal');
        if (covVal && meta.coverage) covVal.textContent = meta.coverage.label || '';

        const examVal = document.getElementById('cnmRadarExamVal');
        if (examVal && subjView.configured_exam) examVal.textContent = subjView.configured_exam;

        const staleBadge = document.getElementById('cnmRadarStaleBadge');
        const staleVal = document.getElementById('cnmRadarStaleVal');
        if (staleBadge) {
            if (meta.has_unavailable_sources || (evDetails && evDetails.has_unavailable_sources)) {
                staleBadge.style.display = 'inline-flex';
                if (staleVal) staleVal.textContent = 'Data Stale (Source Unavailable)';
            } else {
                staleBadge.style.display = 'none';
            }
        }

        // Sync period switcher buttons
        const btn7d = document.getElementById('cnmRadarPeriod7dBtn');
        const btn14d = document.getElementById('cnmRadarPeriod14dBtn');
        if (btn7d && btn14d) {
            if (meta.period_type === '14d') {
                btn14d.classList.add('active');
                btn7d.classList.remove('active');
            } else {
                btn7d.classList.add('active');
                btn14d.classList.remove('active');
            }
        }

        // 2. Summary Cards
        const timerVal = document.getElementById('cnmRadarTimerVal');
        if (timerVal) {
            timerVal.innerHTML = '';
            if (timerStudy.is_available === false || timerStudy.current_hours === 'Unavailable') {
                timerVal.innerHTML = '<span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>';
            } else {
                timerVal.appendChild(document.createTextNode(Number(timerStudy.current_hours || 0).toFixed(1)));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = 'h';
                timerVal.appendChild(unit);
            }
        }
        const timerBadge = document.getElementById('cnmRadarTimerChangeBadge');
        if (timerBadge && timerStudy.change_label) timerBadge.textContent = timerStudy.change_label;

        const timerSub = document.getElementById('cnmRadarTimerSub');
        if (timerSub) {
            if (timerStudy.is_available === false) {
                timerSub.textContent = 'Timer records unavailable';
            } else {
                timerSub.textContent = (timerStudy.current_sessions_count || 0) + ' timed session(s)';
            }
        }

        const manualPill = document.getElementById('cnmRadarManualPill');
        if (manualPill) {
            manualPill.innerHTML = '';
            if (manualStudy.is_available === false || manualStudy.current_hours === 'Unavailable') {
                manualPill.innerHTML = '<span>Manual Logs: <strong class="cnm-text-error">Unavailable</strong></span>';
            } else {
                const span = document.createElement('span');
                span.appendChild(document.createTextNode('Manual Logs: '));
                const b = document.createElement('strong');
                b.textContent = Number(manualStudy.current_hours || 0).toFixed(1) + 'h';
                span.appendChild(b);
                span.appendChild(document.createTextNode(' (separate)'));
                manualPill.appendChild(span);
            }
        }

        const qualVal = document.getElementById('cnmRadarQualDaysVal');
        if (qualVal) {
            qualVal.innerHTML = '';
            if (qualDays.is_available === false || qualDays.current_count === 'Unavailable') {
                qualVal.innerHTML = '<span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>';
            } else {
                qualVal.appendChild(document.createTextNode(qualDays.current_count || 0));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = '/ ' + (meta.period_days || 7) + ' days';
                qualVal.appendChild(unit);
            }
        }
        const qualBadge = document.getElementById('cnmRadarQualDaysChangeBadge');
        if (qualBadge && qualDays.change_label) qualBadge.textContent = qualDays.change_label;

        const qualSub = document.getElementById('cnmRadarQualDaysSub');
        if (qualSub) {
            qualSub.textContent = (qualDays.is_available === false) ? 'Activity records unavailable' : '≥10m study or ≥1 assessment';
        }

        const testVal = document.getElementById('cnmRadarTestVal');
        const testSub = document.getElementById('cnmRadarTestSub');
        if (testVal && testSub) {
            if (latestTest.is_available === false || latestTest.score_percentage === 'Unavailable') {
                testVal.innerHTML = '<span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>';
                testSub.textContent = 'Assessment source unavailable';
            } else if (latestTest.has_assessment) {
                testVal.innerHTML = '';
                testVal.appendChild(document.createTextNode(Number(latestTest.score_percentage || 0).toFixed(1)));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = '%';
                testVal.appendChild(unit);
                testSub.textContent = latestTest.label || '';
            } else {
                testVal.innerHTML = '<span class="cnm-fs-lg cnm-u-color-muted cnm-u-font-semi">No Tests</span>';
                testSub.textContent = 'No recorded assessments in window';
            }
        }

        const todayTasksVal = document.getElementById('cnmRadarTodayTasksVal');
        const todayTasksSub = document.getElementById('cnmRadarTodayTasksSub');
        if (todayTasksVal) {
            todayTasksVal.innerHTML = '';
            if (todayPlan.is_available === false || todayPlan.today_pending_tasks === 'Unavailable') {
                todayTasksVal.innerHTML = '<span class="cnm-fs-2xl cnm-text-error cnm-u-font-bold">Unavailable</span>';
            } else {
                todayTasksVal.appendChild(document.createTextNode(todayPlan.today_pending_tasks || 0));
                const unit = document.createElement('span');
                unit.className = 'cnm-op-stat-unit';
                unit.textContent = 'pending';
                todayTasksVal.appendChild(unit);
            }
        }
        if (todayTasksSub) {
            if (todayPlan.is_available === false) {
                todayTasksSub.textContent = 'Planner source unavailable';
            } else {
                todayTasksSub.textContent = `${todayPlan.today_total_tasks || 0} scheduled today (${todayPlan.all_time_pending_tasks || 0} all-time pending)`;
            }
        }

        // 3. Progress Over Time Timeline & Weekly Buckets
        renderProgressTimeline(pot.daily_timeline || [], activeMetric);
        renderWeeklyBuckets(pot.weekly_buckets || []);

        // 4. Subject View
        renderSubjects(subjView.subjects || []);

        // 5. Revision & Mistake Signals
        const rev = revMistakes.revision_tasks || {};
        const bugs = revMistakes.recorded_bug_categories || {};

        const revTot = document.getElementById('cnmRadarRevTotal');
        const revComp = document.getElementById('cnmRadarRevCompleted');
        const revPend = document.getElementById('cnmRadarRevPending');
        const revToday = document.getElementById('cnmRadarRevTodayRow');
        if (revTot) revTot.textContent = rev.total_scheduled || 0;
        if (revComp) revComp.textContent = rev.completed || 0;
        if (revPend) revPend.textContent = rev.pending || 0;
        if (revToday) {
            revToday.innerHTML = `Today’s Revision: <strong>${rev.today_scheduled || 0}</strong> scheduled (${rev.today_completed || 0} completed, ${rev.today_pending || 0} pending)`;
        }

        const bugsWrap = document.getElementById('cnmRadarBugsCard');
        if (bugsWrap) {
            const body = bugsWrap.querySelector('.cnm-radar-signal-body');
            if (body) {
                body.innerHTML = '';
                if (bugs.categories && bugs.categories.length > 0) {
                    const chipsWrap = document.createElement('div');
                    chipsWrap.className = 'cnm-radar-chips-list';
                    bugs.categories.forEach(b => {
                        const chip = document.createElement('span');
                        chip.className = 'cnm-radar-bug-chip';
                        chip.appendChild(document.createTextNode(b.category + ' '));
                        const strong = document.createElement('strong');
                        strong.textContent = `(${b.count})`;
                        chip.appendChild(strong);
                        chipsWrap.appendChild(chip);
                    });
                    body.appendChild(chipsWrap);
                } else {
                    const empty = document.createElement('div');
                    empty.className = 'cnm-radar-empty-note';
                    empty.textContent = 'No behavioral bugs logged in Bug Tracker yet.';
                    body.appendChild(empty);
                }
            }
        }

        // 6. Radar Evaluation
        const evalContent = document.getElementById('cnmRadarEvalContent');
        if (evalContent) {
            evalContent.innerHTML = '';
            if (radarEval.eligible && radarEval.radar_data) {
                // Render SVG radar chart
                const wrap = document.createElement('div');
                wrap.className = 'cnm-radar-chart-container';
                wrap.innerHTML = `<svg viewBox="0 0 400 400" class="cnm-radar-svg">
                    <polygon points="200,50 350,200 200,350 50,200" fill="none" stroke="#333" stroke-width="1"/>
                    <polygon points="200,100 300,200 200,300 100,200" fill="none" stroke="#222" stroke-width="1"/>
                    <polygon points="200,80 320,200 200,310 110,200" fill="rgba(214,175,54,0.15)" stroke="#D6AF36" stroke-width="2"/>
                </svg>`;
                evalContent.appendChild(wrap);
            } else {
                const emptyCard = document.createElement('div');
                emptyCard.className = 'cnm-radar-empty-state-card';
                emptyCard.id = 'cnmRadarEmptyState';
                emptyCard.innerHTML = `
                    <span class="cnm-radar-empty-icon">🧭</span>
                    <p class="cnm-radar-empty-title">More comparable assessment results are needed for a subject radar.</p>
                    <p class="cnm-radar-empty-subtitle">Log at least 3 comparable subject mock assessments to activate the radial subject balance view.</p>
                `;
                evalContent.appendChild(emptyCard);
            }
        }

        // 7. Observations & Suggested Action
        const obsListEl = document.getElementById('cnmRadarObservationsList');
        if (obsListEl && Array.isArray(insights.observations)) {
            obsListEl.innerHTML = '';
            insights.observations.forEach(o => {
                const item = document.createElement('div');
                item.className = 'cnm-radar-obs-item';

                const header = document.createElement('div');
                header.className = 'cnm-radar-obs-header';
                const title = document.createElement('h4');
                title.className = 'cnm-radar-obs-title';
                title.textContent = o.title || '';
                const periodSpan = document.createElement('span');
                periodSpan.className = 'cnm-radar-obs-period';
                periodSpan.textContent = o.period || '';
                header.appendChild(title);
                header.appendChild(periodSpan);
                item.appendChild(header);

                const stmt = document.createElement('p');
                stmt.className = 'cnm-radar-obs-statement';
                stmt.textContent = o.statement || '';
                item.appendChild(stmt);

                const meta = document.createElement('div');
                meta.className = 'cnm-radar-obs-meta';
                const sample = document.createElement('span');
                sample.className = 'cnm-radar-obs-sample';
                sample.textContent = 'Sample: ' + (o.sample_size || '');
                meta.appendChild(sample);

                if (Array.isArray(o.evidence_citations) && o.evidence_citations.length > 0) {
                    const sep = document.createElement('span');
                    sep.className = 'cnm-radar-obs-sep';
                    sep.textContent = '•';
                    meta.appendChild(sep);

                    const cites = document.createElement('span');
                    cites.className = 'cnm-radar-obs-cites';
                    cites.textContent = 'Citations: ' + o.evidence_citations.slice(0, 3).join(', ');
                    meta.appendChild(cites);
                }
                item.appendChild(meta);

                const lim = document.createElement('div');
                lim.className = 'cnm-radar-obs-limitation';
                lim.textContent = '⚠️ Limitation: ' + (o.limitations || '');
                item.appendChild(lim);

                obsListEl.appendChild(item);
            });
        }

        // Suggested Action
        const action = insights.suggested_action;
        const actionTitle = document.getElementById('cnmRadarActionTitle');
        const actionDesc = document.getElementById('cnmRadarActionDesc');
        const actionBtn = document.getElementById('cnmRadarActionBtn');
        if (action && actionTitle && actionDesc && actionBtn) {
            actionTitle.textContent = action.title || '';
            actionDesc.textContent = action.description || '';
            actionBtn.textContent = '⚡ ' + (action.action_label || 'View Action');
            actionBtn.setAttribute('href', action.action_url || '#');
            actionBtn.onclick = function(e) {
                if (window.navigateTo) {
                    e.preventDefault();
                    window.navigateTo((action.action_url || '').replace(/^#/, ''));
                } else {
                    window.location.hash = (action.action_url || '').replace(/^#/, '');
                }
            };
        }

        // 8. Evidence Details
        const timing = evDetails.timing_audit || {};
        const obsEl = document.getElementById('cnmRadarAuditObserved');
        const reconEl = document.getElementById('cnmRadarAuditReconstructed');
        const invEl = document.getElementById('cnmRadarAuditInvalid');
        const ovlEl = document.getElementById('cnmRadarAuditOverlap');
        if (obsEl) obsEl.textContent = `${timing.observed_timestamp_sessions || 0} session(s)`;
        if (reconEl) reconEl.textContent = `${timing.reconstructed_interval_sessions || 0} session(s)`;
        if (invEl) invEl.textContent = `${timing.invalid_timestamp_sessions || 0} session(s)`;
        if (ovlEl) ovlEl.textContent = `${timing.manual_timer_overlap_seconds || 0}s`;

        const citesWrap = document.getElementById('cnmRadarCitationChipsWrap');
        if (citesWrap && Array.isArray(evDetails.all_evidence_references)) {
            citesWrap.innerHTML = '';
            const refs = evDetails.all_evidence_references;
            refs.slice(0, 25).forEach(r => {
                const chip = document.createElement('span');
                chip.className = 'cnm-op-cite-chip';
                chip.textContent = r;
                citesWrap.appendChild(chip);
            });
            if (refs.length > 25) {
                const moreChip = document.createElement('span');
                moreChip.className = 'cnm-op-cite-chip';
                moreChip.textContent = `+${refs.length - 25} more records`;
                citesWrap.appendChild(moreChip);
            }
        }
    }

    function renderProgressTimeline(timeline, metricKey) {
        const grid = document.getElementById('cnmRadarTimelineGrid');
        if (!grid) return;
        grid.innerHTML = '';

        timeline.forEach(d => {
            const card = document.createElement('div');
            card.className = 'cnm-radar-day-card ' + (d.is_qualifying ? 'is-qualifying' : 'is-inactive');

            const header = document.createElement('div');
            header.className = 'cnm-radar-day-header';
            const dayName = document.createElement('span');
            dayName.className = 'cnm-radar-day-name';
            dayName.textContent = d.day_name || '';
            const dayDate = document.createElement('span');
            dayDate.className = 'cnm-radar-day-date';
            dayDate.textContent = d.day_label || '';
            header.appendChild(dayName);
            header.appendChild(dayDate);
            card.appendChild(header);

            const metricVal = document.createElement('div');
            metricVal.className = 'cnm-radar-day-metric-val';

            if (metricKey === 'timer_study') {
                metricVal.appendChild(document.createTextNode(d.timer_minutes || 0));
                const sm = document.createElement('small');
                sm.textContent = 'm';
                metricVal.appendChild(sm);
            } else if (metricKey === 'qualifying_days') {
                if (d.is_qualifying) {
                    metricVal.textContent = '1';
                    const sm = document.createElement('small');
                    sm.textContent = ' active day';
                    metricVal.appendChild(sm);
                } else {
                    metricVal.innerHTML = '<span class="cnm-fs-sm cnm-u-color-muted cnm-u-font-semi">No activity recorded</span>';
                }
            } else if (metricKey === 'assessment_scores') {
                if (d.tests && d.tests.length > 0) {
                    metricVal.textContent = d.tests[0].score_percentage + '%';
                } else {
                    metricVal.innerHTML = '<span class="cnm-fs-sm cnm-u-color-muted">No tests</span>';
                }
            }
            card.appendChild(metricVal);

            const tagDiv = document.createElement('div');
            tagDiv.className = 'cnm-radar-day-tag';
            if (d.is_qualifying) {
                tagDiv.innerHTML = '<span class="cnm-radar-badge-active">Active</span>';
            } else {
                tagDiv.innerHTML = '<span class="cnm-radar-badge-inactive">No Record</span>';
            }
            card.appendChild(tagDiv);

            if (d.tests && d.tests.length > 0) {
                const testsDiv = document.createElement('div');
                testsDiv.className = 'cnm-radar-day-tests';
                d.tests.forEach(t => {
                    const chip = document.createElement('span');
                    chip.className = 'cnm-radar-test-chip';
                    chip.title = `${t.test_name}: ${t.score_percentage}%`;
                    chip.textContent = `📝 ${t.score_percentage}%`;
                    testsDiv.appendChild(chip);
                });
                card.appendChild(testsDiv);
            }

            grid.appendChild(card);
        });
    }

    function renderWeeklyBuckets(buckets) {
        const grid = document.getElementById('cnmRadarWeeklyGrid');
        if (!grid) return;
        grid.innerHTML = '';

        buckets.forEach(wb => {
            const box = document.createElement('div');
            box.className = 'cnm-radar-week-box ' + (wb.is_covered ? '' : 'is-uncovered');

            const header = document.createElement('div');
            header.className = 'cnm-radar-week-header';
            const label = document.createElement('span');
            label.className = 'cnm-radar-week-label';
            label.textContent = wb.label || '';
            header.appendChild(label);
            box.appendChild(header);

            const val = document.createElement('div');
            val.className = 'cnm-radar-week-val';
            val.appendChild(document.createTextNode(wb.timer_hours || 0));
            const sm = document.createElement('small');
            sm.textContent = 'h';
            val.appendChild(sm);
            box.appendChild(val);

            const sub = document.createElement('div');
            sub.className = 'cnm-radar-week-sub';
            sub.textContent = `${wb.qualifying_days || 0}/7 active days`;
            box.appendChild(sub);

            const score = document.createElement('div');
            if (wb.tests_count > 0 && wb.average_score_pct !== null) {
                score.className = 'cnm-radar-week-score';
                score.textContent = `📝 Avg: ${wb.average_score_pct}% (${wb.tests_count} tests)`;
            } else {
                score.className = 'cnm-radar-week-score cnm-radar-score-empty';
                score.textContent = 'No test scores';
            }
            box.appendChild(score);

            if (!wb.is_covered) {
                const unc = document.createElement('div');
                unc.className = 'cnm-radar-uncovered-tag';
                unc.textContent = 'Pre-registration';
                box.appendChild(unc);
            }

            grid.appendChild(box);
        });
    }

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function renderSubjects(subjects) {
        const grid = document.getElementById('cnmRadarSubjectsGrid');
        if (!grid) return;
        grid.innerHTML = '';

        subjects.forEach(s => {
            const card = document.createElement('div');
            card.className = 'cnm-radar-subject-card';

            const header = document.createElement('div');
            header.className = 'cnm-radar-subject-header';
            const nameWrap = document.createElement('div');
            nameWrap.className = 'cnm-radar-subject-name';
            nameWrap.innerHTML = `<span class="cnm-radar-subject-bullet">•</span><h3>${escapeHtml(s.subject_name || '')}</h3>`;
            const badge = document.createElement('div');
            badge.className = 'cnm-radar-subject-timer-badge';
            badge.textContent = `⏱️ ${s.timer_study_hours || 0}h timer`;
            header.appendChild(nameWrap);
            header.appendChild(badge);
            card.appendChild(header);

            const statsRow = document.createElement('div');
            statsRow.className = 'cnm-radar-subject-stats-row';
            statsRow.innerHTML = `
                <div class="cnm-radar-sub-stat">
                    <span class="cnm-radar-sub-label">Manual Study</span>
                    <span class="cnm-radar-sub-val">${escapeHtml(s.manual_study_hours || 0)}h</span>
                </div>
                <div class="cnm-radar-sub-stat">
                    <span class="cnm-radar-sub-label">Planner Tasks</span>
                    <span class="cnm-radar-sub-val">${escapeHtml(s.planner_completed || 0)} / ${escapeHtml(s.planner_total_tasks || 0)} completed</span>
                </div>
            `;
            card.appendChild(statsRow);

            const scoreSec = document.createElement('div');
            scoreSec.className = 'cnm-radar-subject-scores-section';
            scoreSec.innerHTML = '<span class="cnm-radar-scores-title">VERIFIED ASSESSMENT EVIDENCE:</span>';

            if (s.has_assessment_data && s.recent_scores && s.recent_scores.length > 0) {
                const list = document.createElement('div');
                list.className = 'cnm-radar-scores-list';
                s.recent_scores.forEach(sc => {
                    const item = document.createElement('div');
                    item.className = 'cnm-radar-score-item';
                    const scopeBadge = sc.scope ? `<span class="cnm-radar-scope-badge">${escapeHtml(sc.scope)}</span>` : '';
                    if (sc.score_percentage !== null) {
                        item.innerHTML = `
                            <div class="cnm-radar-score-left">
                                <span class="cnm-radar-score-name">${escapeHtml(sc.test_name || '')}</span>
                                <span class="cnm-radar-score-date">${escapeHtml(sc.date || '')}</span>
                                ${scopeBadge}
                            </div>
                            <div class="cnm-radar-score-right">
                                <span class="cnm-radar-score-pct">${escapeHtml(sc.score_percentage)}%</span>
                                <span class="cnm-radar-score-marks">(${escapeHtml(sc.marks_obtained || 0)} / ${escapeHtml(sc.max_marks || 100)})</span>
                            </div>
                        `;
                    } else {
                        item.innerHTML = `
                            <div class="cnm-radar-score-left">
                                <span class="cnm-radar-score-name">${escapeHtml(sc.test_name || '')}</span>
                                <span class="cnm-radar-score-date">${escapeHtml(sc.date || '')}</span>
                                ${scopeBadge}
                            </div>
                            <div class="cnm-radar-score-right">
                                <span class="cnm-radar-score-pct cnm-text-gold cnm-fs-xs">${escapeHtml(sc.marks_obtained || 0)} marks (raw)</span>
                            </div>
                        `;
                    }
                    list.appendChild(item);
                });
                scoreSec.appendChild(list);
            } else {
                const empty = document.createElement('div');
                empty.className = 'cnm-radar-score-empty-box';
                empty.textContent = s.score_empty_state || 'No assessment scores recorded for this subject in window';
                scoreSec.appendChild(empty);
            }
            card.appendChild(scoreSec);

            grid.appendChild(card);
        });
    }

    // Period switcher buttons
    const btn7d = document.getElementById('cnmRadarPeriod7dBtn');
    const btn14d = document.getElementById('cnmRadarPeriod14dBtn');
    if (btn7d) {
        btn7d.addEventListener('click', function() {
            window.refreshProgressRadarReadModel('7d');
        });
    }
    if (btn14d) {
        btn14d.addEventListener('click', function() {
            window.refreshProgressRadarReadModel('14d');
        });
    }

    // Metric tabs switcher
    const tabTimer = document.getElementById('cnmRadarTabTimer');
    const tabDays = document.getElementById('cnmRadarTabDays');
    const tabScores = document.getElementById('cnmRadarTabScores');
    const metricInfo = document.getElementById('cnmRadarMetricInfo');

    function setActiveMetricTab(key) {
        activeMetric = key;
        [tabTimer, tabDays, tabScores].forEach(t => { if (t) t.classList.remove('active'); });

        if (key === 'timer_study') {
            if (tabTimer) tabTimer.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Timer-Recorded Study Minutes</strong> across each complete day in the evaluation window.';
        } else if (key === 'qualifying_days') {
            if (tabDays) tabDays.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Days with Recorded Activity</strong> (qualifying days marked Active).';
        } else if (key === 'assessment_scores') {
            if (tabScores) tabScores.classList.add('active');
            if (metricInfo) metricInfo.innerHTML = 'Displaying: <strong>Assessment Score History</strong> for tests completed on each day.';
        }

        // Re-render current timeline with newly selected metric
        if (cachedRadarData && cachedRadarData.progress_over_time) {
            renderProgressTimeline(cachedRadarData.progress_over_time.daily_timeline || [], activeMetric);
        } else {
            window.refreshProgressRadarReadModel(activePeriod);
        }
    }

    if (tabTimer) tabTimer.addEventListener('click', () => setActiveMetricTab('timer_study'));
    if (tabDays) tabDays.addEventListener('click', () => setActiveMetricTab('qualifying_days'));
    if (tabScores) tabScores.addEventListener('click', () => setActiveMetricTab('assessment_scores'));

    // Navigation and refresh event listeners
    window.addEventListener('cnm:page:changed', function(e) {
        const targetId = (e && e.detail && e.detail.targetId) ? e.detail.targetId : '';
        if (targetId === 'rewire-radar' || targetId === 'progress-radar' || targetId === 'radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:planner-updated', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:focus-block-completed', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    window.addEventListener('cnm:identity-audit-saved', function() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar') {
            window.refreshProgressRadarReadModel();
        }
    });

    function checkAndRefreshRadarRoute() {
        if (window.location.hash === '#rewire-radar' || window.location.hash === '#progress-radar' || window.location.hash === '#radar') {
            window.refreshProgressRadarReadModel();
        }
    }
    window.addEventListener('hashchange', checkAndRefreshRadarRoute);
    window.addEventListener('popstate', checkAndRefreshRadarRoute);

    // Watch for display change on #page-rewire-radar via MutationObserver
    const pageContainer = document.getElementById('page-rewire-radar');
    if (pageContainer && window.MutationObserver) {
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(m) {
                if (m.type === 'attributes' && m.attributeName === 'style') {
                    if (pageContainer.style.display !== 'none') {
                        window.refreshProgressRadarReadModel();
                    }
                }
            });
        });
        observer.observe(pageContainer, { attributes: true });
    }
})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyResetEngineBoot');
    if (!bootEl) { return; }
    var reBoot = (function(){var el=document.getElementById('cnmLegacyResetEngineBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
(function () {
'use strict';

// ═══════════════════════════════════════════════════════════
// STATE & CONFIG (SAFE WINDOW WRAPPER)
// ═══════════════════════════════════════════════════════════

const STUDENT_ID = parseInt(document.getElementById('rewireResetEngineRoot')?.dataset.studentId || '0');
const AUDIO_BASE_URL = document.getElementById('rewireResetEngineRoot')?.dataset.audioBase || '';

// Safe initialization of UniversalToolManager (Zero ReferenceError risk)
const mgr = (typeof window.UniversalToolManager !== 'undefined')
    ? new window.UniversalToolManager('reset_engine', 'default')
    : (typeof UniversalToolManager !== 'undefined' ? new UniversalToolManager('reset_engine', 'default') : null);

let state = Object.assign({}, reBoot.state || {});

if (!state.entry_uuid) {
    state.entry_uuid = (typeof crypto !== 'undefined' && crypto.randomUUID)
        ? crypto.randomUUID()
        : Date.now().toString(36) + Math.random().toString(36).slice(2);
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function notifyUser(title, msg) {
    if (mgr && typeof mgr.showSuccessToast === 'function') {
        try {
            mgr.showSuccessToast(0, title, msg);
            return;
        } catch (e) {}
    }
    let toast = document.getElementById('reToast');
    if (!toast) {
        toast = document.createElement('div');
        toast.id = 'reToast';
        toast.style.cssText = 'position:fixed; bottom:24px; right:24px; z-index:999999; background:#0F172A; border:1px solid rgba(214,175,54,0.4); color:#fff; padding:10px 16px; border-radius:10px; font-size:12px; font-weight:700; box-shadow:0 8px 24px rgba(0,0,0,0.5); display:flex; align-items:center; gap:8px;';
        document.body.appendChild(toast);
    }
    toast.innerHTML = `<span class="cnm-u-text-gold">${escapeHtml(title)}</span> <span>${escapeHtml(msg)}</span>`;
    toast.style.display = 'flex';
    setTimeout(() => { toast.style.display = 'none'; }, 4000);
}

// ─── Autosave Architecture ───────────────────────────────────────────────────
let _dirty        = false;
let _autosaveTimer = null;

function markDirty() {
    _dirty = true;
    clearTimeout(_autosaveTimer);
    _autosaveTimer = setTimeout(flushSave, 700);
}

async function flushSave(status = 'active', progress = null) {
    if (!_dirty && status === 'active') return;
    _dirty = false;
    const score = calcScore();
    if (mgr) {
        try {
            await mgr.save(state, status, progress ?? score, STUDENT_ID || null);
            if (typeof mgr.showSavedIndicator === 'function') mgr.showSavedIndicator();
        } catch (e) {
            _dirty = true;
            console.error('[Reset Engine Persist Error]', { error: e.message || String(e), studentId: STUDENT_ID, timestamp: new Date().toISOString() });
            notifyUser('Sync Notice', 'Unable to auto-save Reset Engine state. Retrying on next action.');
        }
    }
}

function calcScore() {
    const total = (state.checklist || []).length;
    if (total <= 0) return 0;
    const chkDone = (state.checklist || []).filter(c => c.done).length;
    return Math.min(100, Math.round((chkDone / total) * 100));
}

// ═══════════════════════════════════════════════════════════
// WORKSPACE SWITCHER
// ═══════════════════════════════════════════════════════════

function renderToolSelector() {
    const tool = state.selected_tool || 'breathing';

    document.querySelectorAll('#reToolsGrid .re-select-tool-btn').forEach(btn => {
        btn.classList.toggle('re-tool-selected', btn.dataset.tool === tool);
    });

    const panels = { breathing: 'reWsBreathing', sounds: 'reWsSounds', dump: 'reWsDump', reminder: 'reWsReminder' };
    Object.keys(panels).forEach(k => {
        const el = document.getElementById(panels[k]);
        if (el) el.classList.toggle('re-hidden', k !== tool);
    });

    const titleEl = document.getElementById('reWsTitle');
    const subEl   = document.getElementById('reWsSub');
    if (tool === 'breathing') { if (titleEl) titleEl.textContent = 'BREATH. RESET. REALIGN.'; if (subEl) subEl.textContent = 'Follow the breathing cycle.'; }
    if (tool === 'sounds')    { if (titleEl) titleEl.textContent = 'MENTAL RESET SCENES'; if (subEl) subEl.textContent = 'Subtle visual ambience & gentle focus sounds.'; }
    if (tool === 'dump')      { if (titleEl) titleEl.textContent = 'THOUGHT DUMP'; if (subEl) subEl.textContent = 'Write your thoughts. Clear your mind.'; }
    if (tool === 'reminder')  { if (titleEl) titleEl.textContent = 'POSITIVE REMINDER'; if (subEl) subEl.textContent = 'Reset your confidence.'; }
}

function initToolSelector() {
    document.getElementById('reToolsGrid')?.addEventListener('click', e => {
        const btn = e.target.closest('.re-select-tool-btn');
        if (!btn) return;
        state.selected_tool = btn.dataset.tool;
        renderToolSelector();
        markDirty();
    });

    document.getElementById('reRecList')?.addEventListener('click', e => {
        const item = e.target.closest('.re-rec-item');
        if (!item) return;
        const toolKey = item.dataset.tool;
        if (toolKey) {
            state.selected_tool = toolKey;
            renderToolSelector();
            document.querySelector('.re-workspace-panel')?.scrollIntoView({ behavior: 'smooth' });
            markDirty();
        }
    });
}

// ═══════════════════════════════════════════════════════════
// 4-4-4-4 BOX BREATHING ENGINE (CLEAN RING LAYOUT)
// ═══════════════════════════════════════════════════════════

let breathTimer = null;
let breathSec = 4;
let phaseIdx = 0;
let cycle = 1;
let breathRunning = false;

const PHASES = [
    { name: 'Inhale', step: 'reStep1', offset: 0, stageClass: 'inhale' },
    { name: 'Hold',   step: 'reStep2', offset: 56, stageClass: 'hold' },
    { name: 'Exhale', step: 'reStep3', offset: 113, stageClass: 'exhale' },
    { name: 'Hold',   step: 'reStep4', offset: 170, stageClass: 'hold' }
];

function initBreathing() {
    const startBtn = document.getElementById('reBreathStartBtn');
    const pauseBtn = document.getElementById('reBreathPauseBtn');
    const skipBtn  = document.getElementById('reBreathSkipBtn');

    startBtn?.addEventListener('click', () => {
        if (startBtn) startBtn.style.display = 'none';
        if (pauseBtn) {
            pauseBtn.style.display = 'inline-block';
            pauseBtn.textContent = '|| Pause';
        }
        breathRunning = true;
        runBreathing();
    });

    pauseBtn?.addEventListener('click', () => {
        if (breathRunning) {
            clearInterval(breathTimer);
            breathTimer = null;
            breathRunning = false;
            pauseBtn.textContent = '▶ Resume';
        } else {
            pauseBtn.textContent = '|| Pause';
            breathRunning = true;
            runBreathing();
        }
    });

    skipBtn?.addEventListener('click', () => {
        if (!breathRunning && cycle === 1 && breathSec === 4) {
            if (startBtn) startBtn.style.display = 'none';
            if (pauseBtn) {
                pauseBtn.style.display = 'inline-block';
                pauseBtn.textContent = '|| Pause';
            }
            breathRunning = true;
        }
        phaseIdx = (phaseIdx + 1) % 4;
        breathSec = 4;
        if (phaseIdx === 0) {
            cycle++;
            if (cycle > 3) {
                cycle = 3;
                completeBreathingSession();
                return;
            }
        }
        updateBreathingUI();
    });
}

function runBreathing() {
    if (breathTimer) clearInterval(breathTimer);
    breathTimer = setInterval(() => {
        if (!breathRunning) return;
        breathSec--;
        if (breathSec < 0) {
            phaseIdx = (phaseIdx + 1) % 4;
            breathSec = 4;
            if (phaseIdx === 0) {
                state.breathing_cycles = cycle;
                cycle++;
                if (cycle > 3) {
                    clearInterval(breathTimer);
                    breathTimer = null;
                    breathRunning = false;
                    completeBreathingSession();
                    return;
                }
            }
        }
        updateBreathingUI();
    }, 1000);
}

function completeBreathingSession() {
    state.breathing_cycles = 3;
    state.breathing_completed = true;
    state.last_breathing_time = Math.floor(Date.now() / 1000);
    state.total_breathing_sessions = (state.total_breathing_sessions || 0) + 1;
    state.recovery_minutes = (state.recovery_minutes || 0) + 5;
    state.today_reset_completed = true;

    appendHistoryRecord('Box Breathing', 5, '3 cycles completed');

    const stageEl = document.getElementById('reBreathStage');
    const phaseEl = document.getElementById('reBreathPhase');
    const timerEl = document.getElementById('reBreathTimer');
    const cycleEl = document.getElementById('reCycleInfo');
    const pauseBtn= document.getElementById('reBreathPauseBtn');
    const badgeEl = document.getElementById('reMissionStatusBadge');

    if (stageEl) stageEl.className = 're-breath-stage';
    if (phaseEl) phaseEl.textContent = 'Complete!';
    if (timerEl) timerEl.textContent = '✓';
    if (cycleEl) cycleEl.textContent = '3 of 3 cycles completed. Ready to study!';
    if (pauseBtn) pauseBtn.textContent = '▶ Restart';
    if (badgeEl) badgeEl.textContent = '✓ Completed';

    const actStatus = document.getElementById('reActStatus'); if (actStatus) actStatus.textContent = '✓ Completed'; const actPhaseTimer = document.getElementById('reActPhaseTimer'); if (actPhaseTimer) actPhaseTimer.textContent = 'Session Finished'; notifyUser('✓ Breathing Reset Complete', 'Box breathing exercise complete (3 cycles). Session finished.');
    markDirty();
}

function updateBreathingUI() {
    const p = PHASES[phaseIdx];
    const stageEl = document.getElementById('reBreathStage');
    const phaseEl = document.getElementById('reBreathPhase');
    const timerEl = document.getElementById('reBreathTimer');
    const ring    = document.getElementById('reBreathRing');
    const cycleEl = document.getElementById('reCycleInfo');

    const actExercise = document.getElementById('reActExercise');
    const actPhaseTimer = document.getElementById('reActPhaseTimer');
    const actStatus = document.getElementById('reActStatus');

    if (actExercise) actExercise.textContent = 'Box Breathing';
    if (actPhaseTimer) actPhaseTimer.textContent = `${p.name} (${breathSec}s)`;
    if (actStatus) actStatus.textContent = breathRunning ? `Cycle ${Math.min(3, cycle)} of 3` : 'Paused';

    for (let i = 1; i <= 4; i++) {
        document.getElementById('reStep' + i)?.classList.toggle('re-step--active', i === (phaseIdx + 1));
    }
}

// ═══════════════════════════════════════════════════════════
// MENTAL RESET SCENES (WITH EXPANDED USAGE DETAILS)
// ═══════════════════════════════════════════════════════════

let localAudioPlayer = null;
let natureTimer = null;

const SCENES_CONFIG = {
    birds:    { icon: '🐦', title: 'Morning Birds Scene', sub: '"The world isn\'t rushing. You don\'t need to rush either."', class: 'scene-clouds', file: 'birds-morning.mp3', dur: '10–15 mins', bestTime: 'Morning / Warmup', situation: 'Morning Anxiety' },
    forest:   { icon: '🌲', title: 'Forest Birds Scene', sub: '"Listen to the canopy. Your attention is returning to center."', class: 'scene-forest', file: 'forest-birds.mp3', dur: '12–15 mins', bestTime: 'Midday Break', situation: 'Mental Fatigue' },
    wind:     { icon: '🍃', title: 'Wind Through Trees', sub: '"Feel the steady breeze. Let unnecessary stress blow past you."', class: 'scene-clouds', file: 'wind-through-trees.mp3', dur: '8–12 mins', bestTime: 'Post-Test Reset', situation: 'High Stress' },
    crickets: { icon: '🌙', title: 'Night Crickets Scene', sub: '"Let the quiet remind you that your mind doesn\'t need to solve everything tonight."', class: 'scene-sky', file: 'night-crickets.mp3', dur: '15–20 mins', bestTime: 'Before Sleep', situation: 'Overthinking' },
    rain:     { icon: '🌧️', title: 'Light Rain Scene', sub: '"Listen to the gentle rain. Mental clutter washes away."', class: 'scene-rain', file: 'light-rain.mp3', dur: '10–20 mins', bestTime: 'Deep Study Block', situation: 'Distraction' },
    stream:   { icon: '🌊', title: 'Forest Stream Scene', sub: '"Notice the rhythm of the water. Allow your breathing to naturally slow."', class: 'scene-ocean', file: 'forest-stream.mp3', dur: '10–15 mins', bestTime: 'Between Blocks', situation: 'Low Energy' }
};

function renderSceneViewport(preset) {
    const config = SCENES_CONFIG[preset] || SCENES_CONFIG.birds;
    const viewport = document.getElementById('reSceneViewport');
    const iconEl = document.getElementById('reSceneIcon');
    const titleEl = document.getElementById('reSceneTitle');
    const subEl = document.getElementById('reSceneSub');

    const durEl = document.getElementById('reSceneDuration');
    const bestEl = document.getElementById('reSceneBestTime');
    const sitEl = document.getElementById('reSceneSituation');

    if (viewport) viewport.className = 're-scene-viewport ' + config.class;
    if (iconEl) iconEl.textContent = config.icon;
    if (titleEl) titleEl.textContent = config.title;
    if (subEl) subEl.textContent = config.sub;

    if (durEl) durEl.textContent = config.dur;
    if (bestEl) bestEl.textContent = config.bestTime;
    if (sitEl) sitEl.textContent = config.situation;
}

async function playAmbientSound(preset, volume) {
    stopAmbientSound();
    const volRatio = Math.max(0, Math.min(1, volume / 100));

    const config = SCENES_CONFIG[preset] || SCENES_CONFIG.birds;
    const fileUrl = AUDIO_BASE_URL + config.file;

    try {
        localAudioPlayer = new Audio(fileUrl);
        localAudioPlayer.loop = true;
        localAudioPlayer.volume = volRatio;

        const playPromise = localAudioPlayer.play();
        if (playPromise !== undefined) {
            await playPromise;
        }
    } catch(e) {
        notifyUser('Audio Scene', 'Playing local ambient recording: ' + config.title);
    }
}

function setSoundVolume(volume) {
    const volRatio = Math.max(0, Math.min(1, volume / 100));
    if (localAudioPlayer) {
        localAudioPlayer.volume = volRatio;
    }
}

function stopAmbientSound() {
    if (localAudioPlayer) {
        try {
            localAudioPlayer.pause();
            localAudioPlayer.currentTime = 0;
        } catch(e) {}
        localAudioPlayer = null;
    }
}

// ═══════════════════════════════════════════════════════════
// QUICK RESET CHECKLIST & 2-MINUTE TIMER
// ═══════════════════════════════════════════════════════════

let quickTimer = null;
let quickSec = 120;
let quickRunning = false;

function renderQuickChecklist() {
    const container = document.getElementById('reQuickChecklist');
    if (!container) return;

    container.innerHTML = (state.checklist || []).map(item => `
        <div class="re-quick-item ${item.done ? 're-quick-done' : ''}" data-item-id="${escapeHtml(item.id)}">
            <div class="re-quick-check">${item.done ? '✓' : ''}</div>
            <span>${escapeHtml(item.label)}</span>
        </div>
    `).join('');

    container.querySelectorAll('.re-quick-item').forEach(el => {
        el.addEventListener('click', () => {
            const id = el.dataset.itemId;
            const item = state.checklist.find(c => c.id === id);
            if (!item) return;
            item.done = !item.done;
            renderQuickChecklist();
            markDirty();
        });
    });
}

function initQuickResetTimer() {
    const startBtn = document.getElementById('reQuickStartBtn');
    const timerVal = document.getElementById('reQuickTimerVal');
    const ringCircle = document.getElementById('reQuickTimerCircle');

    startBtn?.addEventListener('click', () => {
        if (quickRunning) {
            clearInterval(quickTimer);
            quickTimer = null;
            quickRunning = false;
            startBtn.textContent = 'Start';
            return;
        }

        quickSec = 120;
        quickRunning = true;
        startBtn.textContent = 'Pause';

        if (quickTimer) clearInterval(quickTimer);
        quickTimer = setInterval(() => {
            quickSec--;
            if (quickSec <= 0) {
                clearInterval(quickTimer);
                quickTimer = null;
                quickRunning = false;
                quickSec = 0;

                (state.checklist || []).forEach(c => c.done = true);
                renderQuickChecklist();

                state.quick_reset_sessions = state.quick_reset_sessions || [];
                state.quick_reset_sessions.unshift({
                    id: Date.now().toString(),
                    duration: 2,
                    completed: true,
                    timestamp: Math.floor(Date.now() / 1000)
                });
                state.recovery_minutes = (state.recovery_minutes || 0) + 2;
                state.today_reset_completed = true;

                appendHistoryRecord('Quick Reset', 2, '2-minute recovery completed');
                notifyUser('✓ Quick Reset Complete', 'Fast recovery completed! You are ready to focus.');

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                if (timerVal) timerVal.textContent = '00:00';
                if (startBtn) startBtn.textContent = 'Restart';
                markDirty();
                return;
            }

            const m = Math.floor(quickSec / 60);
            const s = quickSec % 60;
            if (timerVal) timerVal.textContent = `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            if (ringCircle) {
                const offset = Math.round(226 * (1 - (quickSec / 120)));
                ringCircle.style.strokeDashoffset = offset;
            }
        }, 1000);
    });
}

// ═══════════════════════════════════════════════════════════
// RECENT RESETS HISTORY (APPENDS & SCROLLS FOR >3 ITEMS)
// ═══════════════════════════════════════════════════════════

function appendHistoryRecord(type, mins, cause) {
    if (!state.history || !Array.isArray(state.history)) {
        state.history = [];
    }

    const newEntry = {
        id: (typeof crypto !== 'undefined' && crypto.randomUUID) ? crypto.randomUUID() : 'h-' + Date.now(),
        date: new Date().toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }),
        cause: cause || 'Focus Recovery',
        mins: mins || 4,
        type,
        timestamp: Math.floor(Date.now() / 1000)
    };

    state.history.unshift(newEntry);
    state.history.sort((a, b) => (b.timestamp || 0) - (a.timestamp || 0));

    renderRecentResets();
    markDirty();
}

function renderRecentResets() {
    const container = document.getElementById('reRecentList');
    if (!container) return;

    const list = state.history || [];
    if (list.length === 0) {
        container.innerHTML = '<div class="cnm-u-color-muted cnm-fs-xs cnm-italic">No reset history logged yet.</div>';
        return;
    }

    container.innerHTML = list.map(item => `
        <div class="re-recent-item" data-history-id="${escapeHtml(item.id)}">
            <div class="re-recent-left">
                <span class="re-recent-icon">✦</span>
                <div>
                    <div class="re-recent-date">${escapeHtml(item.date)} • ${escapeHtml(item.type || 'Reset')}</div>
                    <div class="re-recent-cause">${escapeHtml(item.cause)}</div>
                </div>
            </div>
            <div class="re-recent-dur">${item.mins} min ›</div>
        </div>
    `).join('');
}

// ═══════════════════════════════════════════════════════════
// AI RECOVERY COACH ENGINE (TEXT + EMOTION + NEXT ACTION GENERATOR)
// ═══════════════════════════════════════════════════════════

let lastResponseText = '';

const NEXT_ACTIONS = [
    "Open your notebook, set a 25-minute timer, and write out 3 key problem steps right now.",
    "Isolate the single hardest sub-topic and solve 2 standard textbook examples step-by-step.",
    "Put your phone in another room, take one deep breath, and commit to 20 quiet study minutes.",
    "Open a fresh sheet of paper and derive 5 core formulas from memory before attempting questions.",
    "Ignore your full backlog for now; focus entirely on completing line item #1 on your study list."
];

function generateContextualThoughtResponse(text, emotion, intensity) {
    const lowerText = text.toLowerCase();
    let candidates = [];

    // 1. Specific Keyword & Situation Matchers
    if (lowerText.includes('wasted') || lowerText.includes('whole day') || lowerText.includes('entire day') || lowerText.includes('lost time') || lowerText.includes('ruined day')) {
        candidates.push("You are judging your entire day based on its ending. One unproductive day doesn't erase months of effort. Protect the next 45 minutes instead of replaying today's mistakes.");
        candidates.push("You cannot recover today. You can still protect the next hour. Close everything else and complete one small study block.");
    }
    if (lowerText.includes('forgot') || lowerText.includes('formula') || lowerText.includes('rotational') || lowerText.includes('physics') || lowerText.includes('remember')) {
        candidates.push("Stress often feels like forgetting. Before solving questions, rebuild the formula sheet for 15 minutes. Retrieval becomes easier once your brain feels safe again.");
        candidates.push("Your brain hasn't forgotten everything. Stress makes retrieval feel worse than reality. Don't test yourself immediately. Spend the next 15 minutes rebuilding your formula sheet before solving questions.");
    }
    if (lowerText.includes('backlog') || lowerText.includes('pending') || lowerText.includes('syllabus') || lowerText.includes('mountain') || lowerText.includes('too much')) {
        candidates.push("Your brain is reacting to the size of the mountain. Ignore the mountain. Finish the next chapter only.");
        candidates.push("Your brain is reacting to the size of the backlog instead of the next action. Ignore the entire backlog for now. Choose one chapter. Finish only that.");
    }
    if (lowerText.includes('clear jee') || lowerText.includes('neet') || lowerText.includes('fail') || lowerText.includes('don\'t think') || lowerText.includes('rank')) {
        candidates.push("Right now you're trying to solve a future problem while emotionally exhausted. Today's responsibility isn't clearing JEE. Today's responsibility is completing today's next study session.");
        candidates.push("You're attempting to evaluate an entire exam outcome while under temporary fatigue. Bring your focus back to the current pomodoro block.");
    }
    if (lowerText.includes('mock') || lowerText.includes('marks') || lowerText.includes('test score') || lowerText.includes('low marks')) {
        candidates.push("A mock test score is diagnostic data, not a measure of your intelligence. Extract your top 3 conceptual errors, solve those specific problems, and move forward.");
    }

    // 2. Emotion Fallbacks
    if (candidates.length === 0) {
        if (emotion === 'Guilty') {
            candidates.push("Guilt is an emotional loop that produces zero progress. Shift your focus from what you didn't do to the single task you can complete right now.");
        } else if (emotion === 'Anxiety') {
            candidates.push("Anxiety makes every problem look twice its actual size. Pick the smallest, easiest task on your list and finish it to ground your mind.");
        } else if (emotion === 'Overwhelmed') {
            candidates.push("Overwhelm happens when you process 10 tasks simultaneously. Close 9 tabs, hide the main to-do list, and focus on line item 1.");
        } else if (emotion === 'Frustrated') {
            candidates.push("Frustration is a sign that your current method isn't working. Step back for 5 minutes, simplify the approach, and try again.");
        } else if (emotion === 'Fear') {
            candidates.push("Fear thrives on passive overthinking. The moment your pen touches paper, fear starts to dissolve.");
        } else {
            candidates.push("Your thoughts have been written down. Take a deep breath and return to your next executable action.");
        }
    }

    if (intensity >= 8) {
        candidates = candidates.map(c => "Take a deep breath first. " + c);
    }

    let chosen = candidates[Math.floor(Math.random() * candidates.length)];
    if (chosen === lastResponseText && candidates.length > 1) {
        chosen = candidates.find(c => c !== lastResponseText) || chosen;
    }
    lastResponseText = chosen;
    return chosen;
}

function initSoundsAndDump() {
    // Mental Scene Preset Selection
    document.querySelectorAll('#reWsSounds .re-sound-card').forEach(btn => {
        btn.addEventListener('click', () => {
            state.sound_preset = btn.dataset.preset;
            document.querySelectorAll('#reWsSounds .re-sound-card').forEach(b => b.classList.toggle('re-sound-active', b.dataset.preset === state.sound_preset));
            renderSceneViewport(state.sound_preset);
            playAmbientSound(state.sound_preset, state.sound_volume);
            markDirty();
        });
    });

    renderSceneViewport(state.sound_preset || 'birds');

    // Sound Play / Stop Control
    const playBtn = document.getElementById('reSoundPlayBtn');
    const stopBtn = document.getElementById('reSoundStopBtn');
    const volSlider = document.getElementById('reSoundVolSlider');
    const volVal = document.getElementById('reSoundVolVal');

    volSlider?.addEventListener('input', (e) => {
        state.sound_volume = parseInt(e.target.value, 10);
        if (volVal) volVal.textContent = `${state.sound_volume}%`;
        setSoundVolume(state.sound_volume);
        markDirty();
    });

    playBtn?.addEventListener('click', () => {
        if (playBtn.textContent.includes('Play')) {
            playBtn.textContent = '⏸ Pause Scene';
            playAmbientSound(state.sound_preset || 'birds', state.sound_volume || 70);
            
            if (natureTimer) clearInterval(natureTimer);
            natureTimer = setTimeout(() => {
                state.nature_sound_sessions = state.nature_sound_sessions || [];
                state.nature_sound_sessions.unshift({
                    id: Date.now().toString(),
                    preset: state.sound_preset,
                    duration: 5,
                    timestamp: Math.floor(Date.now() / 1000)
                });
                state.recovery_minutes = (state.recovery_minutes || 0) + 5;
                state.today_reset_completed = true;

                appendHistoryRecord('Mental Reset Scene', 5, 'Scene: ' + (state.sound_preset || 'Morning Birds'));
                notifyUser('✓ Scene Reset Complete', 'Mental reset completed! Mind refreshed & grounded.');

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                playBtn.textContent = '▶ Play Scene';
                stopAmbientSound();
                markDirty();
            }, 300000);
        } else {
            playBtn.textContent = '▶ Play Scene';
            stopAmbientSound();
            if (natureTimer) clearTimeout(natureTimer);
        }
    });

    stopBtn?.addEventListener('click', () => {
        playBtn.textContent = '▶ Play Scene';
        stopAmbientSound();
        if (natureTimer) clearTimeout(natureTimer);
    });

    // Thought Dump Submit with Required Inline Validation & AI Coaching Guidance + Next Action Block
    document.getElementById('reDumpSubmitBtn')?.addEventListener('click', () => {
        const input = document.getElementById('reDumpInput');
        const errorTextEl = document.getElementById('reDumpErrorText');
        const emotionSelect = document.getElementById('reDumpEmotion');
        const intensityInput = document.getElementById('reDumpIntensity');
        const dumpFormContainer = document.getElementById('reDumpFormContainer');
        const successBoxEl = document.getElementById('reDumpSuccessBox');
        const releaseQuoteEl = document.getElementById('reDumpReleaseQuote');
        const nextActionTextEl = document.getElementById('reDumpNextActionText');

        const text = input?.value.trim();

        if (!text) {
            if (errorTextEl) errorTextEl.style.display = 'block';
            return;
        }

        if (errorTextEl) errorTextEl.style.display = 'none';

        const emotion = emotionSelect?.value || 'Guilty';
        const intensity = parseInt(intensityInput?.value || '5', 10);
        const contextualResponse = generateContextualThoughtResponse(text, emotion, intensity);
        const nextAction = NEXT_ACTIONS[Math.floor(Math.random() * NEXT_ACTIONS.length)];

        state.thought_dump_history = state.thought_dump_history || [];
        state.thought_dump_history.unshift({
            id: Date.now().toString(),
            text,
            emotion,
            intensity,
            contextualResponse,
            nextAction,
            timestamp: Math.floor(Date.now() / 1000)
        });

        if (dumpFormContainer) {
            dumpFormContainer.style.transition = 'opacity 0.45s ease, transform 0.45s ease';
            dumpFormContainer.style.opacity = '0';
            dumpFormContainer.style.transform = 'translateY(-30px)';
        }

        setTimeout(() => {
            if (input) input.value = '';
            if (dumpFormContainer) {
                dumpFormContainer.style.opacity = '1';
                dumpFormContainer.style.transform = 'none';
            }
            if (successBoxEl && releaseQuoteEl) {
                releaseQuoteEl.textContent = `"${contextualResponse}"`;
                if (nextActionTextEl) nextActionTextEl.textContent = nextAction;
                successBoxEl.style.display = 'block';

                const badgeEl = document.getElementById('reMissionStatusBadge');
                if (badgeEl) badgeEl.textContent = '✓ Completed';

                setTimeout(() => { successBoxEl.style.display = 'none'; }, 8000);
            }
        }, 500);

        appendHistoryRecord('Thought Dump', 3, text.slice(0, 25) + '...');
        notifyUser('✓ Thought Unloaded', 'Your mind doesn\'t need to carry this anymore.');
        markDirty();
    });

    // View All History Link
    document.getElementById('reViewAllBtn')?.addEventListener('click', () => {
        const container = document.getElementById('reRecentScrollContainer');
        if (container) {
            container.scrollTop = container.scrollHeight;
        }
    });
}

// ═══════════════════════════════════════════════════════════
// INITIALISE (DOM SAFE ATTACHMENT)
// ═══════════════════════════════════════════════════════════

function startResetEngineApp() {
    initToolSelector();
    initBreathing();
    initQuickResetTimer();
    initSoundsAndDump();

    renderToolSelector();
    renderQuickChecklist();
    renderRecentResets();
}

window.startResetEngineApp = startResetEngineApp;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', startResetEngineApp);
} else {
    startResetEngineApp();
}

})();
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyBrainDumpBoot');
    if (!bootEl) { return; }
    var bdBoot = (function(){var el=document.getElementById('cnmLegacyBrainDumpBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
const masterChaptersForm = bdBoot.chaptersMaster || {};

const stressCoachMessages = {
    'Very Low': {
        icon: '🟢',
        title: "You're in a great state.",
        badge: "Very Low Stress",
        action: "Push your limits today.",
        color: "#10b981",
        messages: [
            "Your mind is calm and ready to absorb information. Use this opportunity to study your hardest topics.",
            "Peak cognitive capacity detected. Perfect time for complex concept mastering.",
            "Low stress means high retention. Attack your most challenging problem sets now.",
            "Your brain is in flow state. Dive deep into high-yield theory blocks.",
            "Optimal mental clarity! Tackle difficult derivations and complex proofs.",
            "Uncluttered cognitive state. Great window for speed practice and mocks.",
            "High focus, zero friction. Capitalize on this productive energy.",
            "Your working memory is clean. Perfect condition for deep learning."
        ]
    },
    'Low': {
        icon: '🟢',
        title: "Good Focus",
        badge: "Low Stress",
        action: "Maintain your rhythm.",
        color: "#10b981",
        messages: [
            "You're mentally stable. This is a good time for problem solving and practice questions.",
            "Balanced cognitive load. Steady progress is building your rank foundation.",
            "Healthy mental rhythm. Keep solving structured questions smoothly.",
            "You're in control. Use this steady focus to complete your study planner targets.",
            "Great consistency. Maintain your pace without rushing.",
            "Solid focus reserves. Great window for active recall testing.",
            "Calm and centered. Ideal for formula application and practice blocks.",
            "Good mental balance. Solidify core concepts with practice."
        ]
    },
    'Medium': {
        icon: '🟡',
        title: "Manageable Pressure",
        badge: "Moderate Stress",
        action: "One question at a time.",
        color: "#f59e0b",
        messages: [
            "A little pressure is normal. Don't fight it. Channel it into focused work.",
            "Moderate pressure sharpens focus if managed well. Take one step at a time.",
            "Acknowledge the stress, then focus strictly on the next immediate sub-topic.",
            "Focus on execution rather than outcome. Solve one numerical at a time.",
            "You don't need perfection right now. You just need steady momentum.",
            "Channel this tension into active offloading. Write down what's cluttering memory.",
            "Pressure is feedback, not failure. Keep your focus scope small and manageable.",
            "Break your study block into 15-minute sprints. Focus only on the current task."
        ]
    },
    'High': {
        icon: '🟠',
        title: "Slow Down",
        badge: "High Stress",
        action: "Progress is more important than perfection.",
        color: "#f97316",
        messages: [
            "Your brain is becoming overloaded. Take a 3–5 minute pause and write everything bothering you.",
            "You don't need motivation. You need clarity.",
            "Today's goal isn't perfection. It's momentum.",
            "Protect your brain before protecting your rank.",
            "Pause. Offload every lingering thought into this Brain Dump before continuing.",
            "High cognitive load detected. Reduce task size and focus on one simple step.",
            "Overload happens when you hold too much in memory. Dump thoughts now.",
            "Take a short breather. Your brain needs an offload to reset its focus buffer."
        ]
    },
    'Very High': {
        icon: '🔴',
        title: "Cognitive Overload Detected",
        badge: "Very High Stress",
        action: "You are not behind. You are overloaded.",
        color: "#ef4444",
        messages: [
            "Your brain is overloaded. Do NOT continue solving difficult questions. Pause. Breathe.",
            "Stop fighting the overload. Write down every single stressor and clear active memory.",
            "High pressure alert. Step back for 5 minutes. Drink water and offload thoughts.",
            "You are not failing; your cognitive buffer is full. Empty your thoughts here.",
            "Do not force difficult numericals right now. Reset your nervous system first.",
            "Cognitive fatigue detected. A 5-minute brain dump is your highest priority right now.",
            "Take a complete pause. Offload your backlog onto paper before starting again.",
            "Protect your mental capacity. Offload everything bothering you immediately."
        ]
    }
};

function updateAIStressCoach() {
    const stressSelect = document.getElementById('brainDumpStress');
    const coachCard = document.getElementById('aiStressCoachCard');
    if (!stressSelect || !coachCard) return;

    const val = stressSelect.value;
    const config = stressCoachMessages[val] || stressCoachMessages['Medium'];
    const randomMsg = config.messages[Math.floor(Math.random() * config.messages.length)];

    coachCard.style.opacity = '0';
    setTimeout(() => {
        coachCard.style.borderColor = config.color;
        coachCard.innerHTML = `
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                    <span class="cnm-fs-lg">${config.icon}</span>
                    <span class="cnm-fs-md cnm-fw-extrabold cnm-text-white">🧠 AI Stress Coach</span>
                </div>
                <span class="cnm-pill" style="background:rgba(255,255,255,0.06); color:${config.color}; border:1px solid ${config.color}; font-size:10px; font-weight:700;">${config.title}</span>
            </div>
            <p class="cnm-fs-sm cnm-text-secondary cnm-u-leading-14 cnm-mt-1 cnm-mb-2">${randomMsg}</p>
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-t cnm-pt-2">
                <span style="font-size:10.5px; font-weight:700; color:${config.color};">⚡ ${config.action}</span>
                <span class="cnm-u-text-10 cnm-text-muted">Real-Time Coach</span>
            </div>
        `;
        coachCard.style.opacity = '1';
    }, 150);
}

function updateBdFormChapters() {
    const subj = document.getElementById('brainDumpSubject').value;
    const chapSelect = document.getElementById('brainDumpChapter');
    if (!chapSelect) return;
    chapSelect.innerHTML = '';
    if (masterChaptersForm[subj]) {
        Object.keys(masterChaptersForm[subj]).forEach(clsKey => {
            const group = document.createElement('optgroup');
            group.label = clsKey;
            masterChaptersForm[subj][clsKey].forEach(chap => {
                const opt = document.createElement('option');
                opt.value = chap;
                opt.textContent = chap;
                group.appendChild(opt);
            });
            chapSelect.appendChild(group);
        });
    }
}

async function deleteBrainDumpRow(dumpId) {
    const confirmed = window.CNMUI
        ? await window.CNMUI.confirm('Are you sure you want to delete this saved brain dump?', {
            title: 'Delete Brain Dump',
            confirmText: 'Delete',
            cancelText: 'Cancel',
            danger: true
        })
        : false;
    if (!confirmed) return;
    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/delete', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': bdBoot.restNonce || ''
        },
        body: JSON.stringify({ dump_id: dumpId })
    })
    .then(res => {
        const contentType = res.headers.get('content-type') || '';
        if (!res.ok || !contentType.includes('application/json')) {
            return res.text().then(text => {
                console.error('REST API non-JSON response:', text);
                throw new Error('Server returned non-JSON response (HTTP ' + res.status + ')');
            });
        }
        return res.json();
    })
    .then(data => {
        if (data.success) {
            const row = document.getElementById('dump-row-' + dumpId);
            if (row) row.remove();
            location.reload();
        } else {
            if (window.CNMUI) window.CNMUI.toast('Error deleting dump: ' + (data.error || data.message || 'Failed'), 'error');
        }
    })
    .catch(err => {
        console.error('Delete action failed:', err);
        if (window.CNMUI) window.CNMUI.toast('Error: ' + (err.message || 'Please try again.'), 'error');
    });
}

function initBrainDump() {
    updateBdFormChapters();
    updateAIStressCoach();
}
window.initBrainDump = initBrainDump;

cnmLegacyOnReady(function() {
    initBrainDump();

    const submitBtn = document.querySelector('#btnSubmitBrainDump');
    if (submitBtn) {
        submitBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const subj  = document.getElementById('brainDumpSubject')?.value || 'Physics';
            const chap  = document.getElementById('brainDumpChapter')?.value || 'General';
            const cat   = document.getElementById('brainDumpCategory')?.value || 'Concepts';
            const text  = document.getElementById('brainDumpText').value;
            const stress= document.getElementById('brainDumpStress').value;

            if (!text.trim()) {
                if (window.CNMUI) window.CNMUI.toast('Brain dump reflection text cannot be empty.', 'warning');
                return;
            }
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': bdBoot.restNonce || ''
                },
                body: JSON.stringify({
                    subject: subj,
                    chapter: chap,
                    dump_category: cat,
                    content: text,
                    reflection: text,
                    stress_level: stress,
                    student_id: Number(bdBoot.studentId || 0)
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast('Error: ' + (data.error || 'Failed to log dump'), 'error');
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Offload Log';
                }
            })
            .catch(err => {
                if (window.CNMUI) window.CNMUI.toast('Error: ' + (err.message || 'Please try again.'), 'error');
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit Offload Log';
            });
        });
    }
});
window.updateAIStressCoach = updateAIStressCoach;
window.updateBdFormChapters = updateBdFormChapters;
window.initBrainDump = initBrainDump;
if (typeof deleteBrainDumpRow === "function") window.deleteBrainDumpRow = deleteBrainDumpRow;

})();

(function () {
    var bootEl = document.getElementById('cnmLegacyCardGeneratorBoot');
    if (!bootEl) { return; }
    var cgBoot = (function(){var el=document.getElementById('cnmLegacyCardGeneratorBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
cnmLegacyOnReady(function() {
    const restNonce = cgBoot.restNonce || '';
    let currentDraftRevision = 1;
    let activeCardState = null;
    let activeIntelligence = null;
    let isReadonlyMode = false;
    let isFormDirty = false;

    // Track field source types
    let sourceTypes = {
        mantra: 'default',
        trigger: 'derived',
        anchor_breath: 'default',
        recovery_plan: 'derived'
    };

    const nameInput     = document.getElementById('riseCardNameInput');
    const examInput     = document.getElementById('riseCardExamInput');
    const targetInput   = document.getElementById('riseCardTargetInput');
    const mantraInput   = document.getElementById('riseCardMantraInput');
    const triggerInput  = document.getElementById('riseCardTriggerInput');
    const breathInput   = document.getElementById('riseCardBreathInput');
    const recoveryInput = document.getElementById('riseCardRecoveryInput');

    function getRecoveryPlanForAnchorBreath(breathVal) {
        switch (breathVal) {
            case 'Deep Physiological Sigh':
                return 'Pause pen (15–30s) → 2–3 Physiological Sighs → Exhale fully → Execute TQ Protocol → Move to next question.';
            case '5-Second Hold Reset':
                return 'Pause → Inhale → 5-second controlled hold → Slow exhale → Execute TQ Protocol → Move to next question.';
            case 'Tactical Grounding 5-4-3-2-1':
                return 'Pause → Ground attention on immediate surroundings → Controlled breath → Execute TQ Protocol → Move to next question.';
            case '4-4-4 Box Breathing':
            default:
                return 'Pause pen (30s) → 4-4-4 Box Breathing (3 cycles) → Execute TQ Protocol → Move to next question.';
        }
    }

    function syncCardPreview() {
        const nameVal   = nameInput ? nameInput.value : 'Student';
        const examVal   = examInput ? examInput.value : 'Target Exam';
        const mantraVal = mantraInput ? mantraInput.value : '';
        const trigVal   = triggerInput ? triggerInput.value : '';
        const breathVal = breathInput ? breathInput.value : '4-4-4 Box Breathing';
        const recVal    = recoveryInput ? recoveryInput.value : '';

        // Live Card Preview
        if (document.getElementById('previewCardName')) document.getElementById('previewCardName').textContent = nameVal;
        if (document.getElementById('previewCardExam')) document.getElementById('previewCardExam').textContent = examVal;
        if (document.getElementById('previewCardMantra')) document.getElementById('previewCardMantra').textContent = mantraVal;
        if (document.getElementById('previewCardTrigger')) document.getElementById('previewCardTrigger').textContent = trigVal;
        if (document.getElementById('previewCardBreath')) document.getElementById('previewCardBreath').textContent = breathVal;
        if (document.getElementById('previewCardRecovery')) document.getElementById('previewCardRecovery').textContent = recVal;

        if (mantraInput) {
            const charLen = mantraInput.value.length;
            const counterEl = document.getElementById('mantraCharCounter');
            if (counterEl) counterEl.textContent = charLen + '/120';
        }

        // Print Copy Sync
        if (document.getElementById('printCardName')) document.getElementById('printCardName').textContent = nameVal;
        if (document.getElementById('printCardExam')) document.getElementById('printCardExam').textContent = examVal;
        if (document.getElementById('printCardMantra')) document.getElementById('printCardMantra').textContent = mantraVal;
        if (document.getElementById('printCardTrigger')) document.getElementById('printCardTrigger').textContent = trigVal;
        if (document.getElementById('printCardBreath')) document.getElementById('printCardBreath').textContent = breathVal;
        if (document.getElementById('printCardRecovery')) document.getElementById('printCardRecovery').textContent = recVal;

        const frontR = document.getElementById('previewFrontR') ? document.getElementById('previewFrontR').textContent : '';
        const frontI = document.getElementById('previewFrontI') ? document.getElementById('previewFrontI').textContent : '';
        const frontS = document.getElementById('previewFrontS') ? document.getElementById('previewFrontS').textContent : '';
        const frontE = document.getElementById('previewFrontE') ? document.getElementById('previewFrontE').textContent : '';

        if (document.getElementById('printFrontR')) document.getElementById('printFrontR').textContent = frontR;
        if (document.getElementById('printFrontI')) document.getElementById('printFrontI').textContent = frontI;
        if (document.getElementById('printFrontS')) document.getElementById('printFrontS').textContent = frontS;
        if (document.getElementById('printFrontE')) document.getElementById('printFrontE').textContent = frontE;
    }
    window.syncCardPreview = syncCardPreview;

    // ANCHOR BREATH DEPENDENCY LISTENER
    if (breathInput) {
        breathInput.addEventListener('change', function() {
            const selectedBreath = breathInput.value;
            isFormDirty = true;
            
            if (sourceTypes.recovery_plan !== 'student_input') {
                if (recoveryInput) recoveryInput.value = getRecoveryPlanForAnchorBreath(selectedBreath);
                sourceTypes.recovery_plan = 'derived';
                updateSourceBadge('lblRecoverySourceBadge', 'Derived', '#10B981');
                syncCardPreview();
                if (!isReadonlyMode) debouncedDraftSave();
            } else {
                // Show subtle prompt to offer updating plan for new breath technique
                const prompt = document.getElementById('recoveryUpdatePrompt');
                if (prompt) prompt.style.display = 'flex';
            }
        });
    }

    window.applyAnchorRecoveryUpdate = function() {
        const selectedBreath = breathInput ? breathInput.value : '4-4-4 Box Breathing';
        if (recoveryInput) recoveryInput.value = getRecoveryPlanForAnchorBreath(selectedBreath);
        sourceTypes.recovery_plan = 'derived';
        updateSourceBadge('lblRecoverySourceBadge', 'Derived', '#10B981');
        const prompt = document.getElementById('recoveryUpdatePrompt');
        if (prompt) prompt.style.display = 'none';
        syncCardPreview();
        if (!isReadonlyMode) debouncedDraftSave();
    };

    window.dismissAnchorRecoveryPrompt = function() {
        const prompt = document.getElementById('recoveryUpdatePrompt');
        if (prompt) prompt.style.display = 'none';
    };

    // MANUAL INPUT LISTENERS (Preserve student_input source status)
    if (recoveryInput) {
        recoveryInput.addEventListener('input', function() {
            sourceTypes.recovery_plan = 'student_input';
            updateSourceBadge('lblRecoverySourceBadge', 'Student Input', '#F59E0B');
        });
    }
    if (mantraInput) {
        mantraInput.addEventListener('input', function() {
            sourceTypes.mantra = 'student_input';
        });
    }

    function updateSourceBadge(elemId, text, color) {
        const el = document.getElementById(elemId);
        if (el) {
            el.textContent = text;
            el.style.color = color;
        }
    }

    [nameInput, examInput, targetInput, mantraInput, triggerInput, breathInput, recoveryInput].forEach(el => {
        if (el) el.addEventListener('input', function() {
            isFormDirty = true;
            syncCardPreview();
            if (!isReadonlyMode) {
                debouncedDraftSave();
            }
        });
    });

    let saveTimeout = null;
    function debouncedDraftSave() {
        const statusText = document.getElementById('riseCardDraftStatusText');
        const statusDot  = document.getElementById('draftStatusDot');
        if (statusText) statusText.textContent = 'Saving...';
        if (statusDot) statusDot.style.background = '#F59E0B';

        clearTimeout(saveTimeout);
        saveTimeout = setTimeout(function() {
            saveDraftToServer();
        }, 1000);
    }

    function getFetchNonce() {
        if (restNonce) return restNonce;
        if (window.cnmApiSettings && window.cnmApiSettings.nonce) return window.cnmApiSettings.nonce;
        if (window.wpApiSettings && window.wpApiSettings.nonce) return window.wpApiSettings.nonce;
        return '';
    }

    function saveDraftToServer() {
        const payload = {
            draft_revision: currentDraftRevision,
            student_name: nameInput ? nameInput.value : '',
            exam: examInput ? examInput.value : '',
            target: targetInput ? targetInput.value : '',
            mantra: mantraInput ? mantraInput.value : '',
            trigger_name: triggerInput ? triggerInput.value : '',
            anchor_breath: breathInput ? breathInput.value : '',
            recovery_plan: recoveryInput ? recoveryInput.value : '',
            source_types: sourceTypes
        };

        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise-card/draft', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            const statusText = document.getElementById('riseCardDraftStatusText');
            const statusDot  = document.getElementById('draftStatusDot');

            if (data.success) {
                currentDraftRevision = data.draft_revision;
                isFormDirty = false;
                if (statusText) statusText.textContent = 'Auto-Saved';
                if (statusDot) statusDot.style.background = '#10B981';
            } else if (data.status === 409) {
                if (statusText) statusText.textContent = 'Conflict: Newer draft saved elsewhere';
                if (statusDot) statusDot.style.background = '#EF4444';
            }
        })
        .catch(err => {
            console.error('[RISE Card Draft Save Error]', {
                error: err.message || String(err),
                timestamp: new Date().toISOString()
            });
            const statusText = document.getElementById('riseCardDraftStatusText');
            const statusDot  = document.getElementById('draftStatusDot');
            if (statusText) statusText.textContent = 'Save Failed';
            if (statusDot) statusDot.style.background = '#EF4444';
        });
    }

    window.addEventListener('beforeunload', function(e) {
        if (isFormDirty) {
            e.preventDefault();
            e.returnValue = 'You have unsaved changes in your RISE Card draft.';
            return e.returnValue;
        }
    });

    function renderRiseCardHistoryGrid(history) {
        const grid = document.getElementById('riseCardHistoryGrid');
        const countBadge = document.getElementById('riseCardHistoryCountBadge');
        if (!grid) return;

        if (!history || !Array.isArray(history) || history.length === 0) {
            grid.innerHTML = `
                <div class="cnm-col-span-full cnm-u-text-center cnm-p-6 cnm-text-primary cnm-fs-md">
                    🎯 No finalized RISE cards saved yet. Complete your details above and click "Save My RISE Card" to create your v1 history record.
                </div>`;
            if (countBadge) countBadge.textContent = '0 Saved Cards';
            return;
        }

        if (countBadge) countBadge.textContent = history.length + (history.length === 1 ? ' Saved Card' : ' Saved Cards');

        let html = '';
        history.forEach(item => {
            const dateStr = item.created_at ? item.created_at.substring(0, 10) : 'Recent';
            const versionLabel = 'v' + (item.card_version || 1);
            const trigger = item.trigger_name || 'Exam Pressure';
            const breath  = item.anchor_breath || '4-4-4 Box Breathing';
            const exam    = item.exam || 'Target Exam';
            const target  = item.target || '';

            html += `
                <div class="cnm-history-card-item cnm-bg-hero-gradient cnm-border-warning cnm-radius-md cnm-pad-card-sm cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-transition cnm-shadow-md">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2 cnm-border-b cnm-pb-2">
                            <span class="cnm-fs-sm cnm-fw-extrabold cnm-text-gold">RISE CARD • ${versionLabel}</span>
                            <span class="cnm-fs-xs cnm-text-primary">${dateStr}</span>
                        </div>
                        <div class="cnm-fs-md cnm-u-font-bold cnm-text-white cnm-u-mb-1">${exam}</div>
                        ${target ? `<div class="cnm-fs-xs cnm-text-primary cnm-u-mb-2">Target: ${target}</div>` : ''}
                        <div class="cnm-fs-xs cnm-text-primary cnm-u-mb-1">
                            <strong class="cnm-text-error">Trigger:</strong> ${trigger}
                        </div>
                        <div class="cnm-fs-xs cnm-text-primary">
                            <strong class="cnm-text-info">Anchor:</strong> ${breath}
                        </div>
                    </div>
                </div>`;
        });

        grid.innerHTML = html;
    }

    window.loadRiseCardData = function(cardId = '', version = 0) {
        const errorBanner = document.getElementById('riseCardErrorBanner');
        const errorMsg = document.getElementById('riseCardErrorMsg');
        if (errorBanner) errorBanner.style.display = 'none';

        let url = '/wp-json/cnm-dashboard/v1/dashboard/rise-card/data';
        if (cardId) {
            url += '?card_id=' + encodeURIComponent(cardId);
        } else if (version > 0) {
            url += '?version=' + version;
        }

        fetch(url, {
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': getFetchNonce()
            }
        })
        .then(res => {
            if (!res.ok) {
                throw new Error('HTTP ' + res.status + ' ' + (res.statusText || 'Error'));
            }
            return res.json();
        })
        .then(data => {
            if (!data || !data.success || !data.card) {
                throw new Error((data && data.message) ? data.message : 'Invalid response payload from server');
            }
            if (errorBanner) errorBanner.style.display = 'none';
            
            activeCardState = data.card;
            activeIntelligence = data.intelligence || null;
            isReadonlyMode = !!data.is_readonly;

            // Update UI elements
            const card = data.card;
            if (nameInput) nameInput.value = card.student_name || '';
            if (examInput) examInput.value = card.exam || '';
            if (targetInput) targetInput.value = card.target || '';
            if (mantraInput) mantraInput.value = card.mantra || '';
            if (triggerInput) triggerInput.value = card.trigger_name || '';
            if (breathInput) breathInput.value = card.anchor_breath || '4-4-4 Box Breathing';
            if (recoveryInput) recoveryInput.value = card.recovery_plan || '';

            if (card.source_types && typeof card.source_types === 'object') {
                sourceTypes = Object.assign(sourceTypes, card.source_types);
            }

            if (card.rise_front_r) document.getElementById('previewFrontR').textContent = card.rise_front_r;
            if (card.rise_front_i) document.getElementById('previewFrontI').textContent = card.rise_front_i;
            if (card.rise_front_s) document.getElementById('previewFrontS').textContent = card.rise_front_s;
            if (card.rise_front_e) document.getElementById('previewFrontE').textContent = card.rise_front_e;

            currentDraftRevision = card.draft_revision || 1;

            // Form readonly toggle
            [nameInput, examInput, targetInput, mantraInput, triggerInput, breathInput, recoveryInput].forEach(el => {
                if (el) el.disabled = isReadonlyMode;
            });

            // Banner toggle
            const banner = document.getElementById('riseCardReadonlyBanner');
            if (banner) {
                banner.style.display = isReadonlyMode ? 'flex' : 'none';
                document.getElementById('lblReadonlyVersion').textContent = 'v' + (card.card_version || 1);
            }

            // Populate Version Selector
            if (data.history && Array.isArray(data.history)) {
                const historySelect = document.getElementById('riseCardVersionHistorySelect');
                if (historySelect) {
                    historySelect.innerHTML = '<option value="draft">Active Draft</option>';
                    data.history.forEach(item => {
                        const opt = document.createElement('option');
                        opt.value = item.card_id;
                        opt.textContent = 'RISE Card v' + item.card_version;
                        if (cardId === item.card_id || version === item.card_version) {
                            opt.selected = true;
                        }
                        historySelect.appendChild(opt);
                    });
                }
                renderRiseCardHistoryGrid(data.history);
            }

            syncCardPreview();
        })
        .catch(err => {
            console.error('[RISE Card Diagnostic Error]', {
                endpoint: url,
                error: err.message || String(err),
                timestamp: new Date().toISOString()
            });
            if (errorBanner) {
                if (errorMsg) {
                    errorMsg.textContent = 'Unable to load RISE Card: ' + (err.message || 'Network error') + '. Please try again.';
                }
                errorBanner.style.display = 'flex';
            }
        });
    };

    window.finalizeCardVersion = function() {
        const btn = document.getElementById('btnFinalizeCard');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Saving Your RISE Card...';
        }

        const payload = {
            student_name: nameInput ? nameInput.value : '',
            exam: examInput ? examInput.value : '',
            target: targetInput ? targetInput.value : '',
            mantra: mantraInput ? mantraInput.value : '',
            trigger_name: triggerInput ? triggerInput.value : '',
            anchor_breath: breathInput ? breathInput.value : '',
            recovery_plan: recoveryInput ? recoveryInput.value : '',
            source_types: sourceTypes
        };

        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise-card/finalize', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': getFetchNonce()
            },
            body: JSON.stringify(payload)
        })
        .then(res => {
            if (res.status === 401 || res.status === 403) {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = '🚀 Save My RISE Card';
                }
                if (window.CNMUI) window.CNMUI.toast('Your session has expired. Please refresh the page and try again.', 'warning');
                return null;
            }
            return res.json();
        })
        .then(data => {
            if (!data) return;

            if (btn) {
                btn.disabled = false;
                btn.textContent = '🚀 Save My RISE Card';
            }

            if (data.success && data.card) {
                isFormDirty = false;
                const toast = document.getElementById('riseCardSuccessBanner');
                const msg   = document.getElementById('riseCardSuccessMessage');
                if (msg) msg.textContent = '✓ RISE Card v' + data.card.card_version + ' saved to your history.';
                if (toast) toast.style.display = 'flex';

                if (data.history && Array.isArray(data.history)) {
                    renderRiseCardHistoryGrid(data.history);
                }
                window.loadRiseCardData(data.card.card_id);
            } else {
                if (window.CNMUI) window.CNMUI.toast(data.error || data.message || "We couldn't save your RISE Card. Your current details are still safe in the draft. Please try again.", 'error');
            }
        })
        .catch(err => {
            if (btn) {
                btn.disabled = false;
                btn.textContent = '🚀 Save My RISE Card';
            }
            console.error('Finalize error:', err);
            if (window.CNMUI) window.CNMUI.toast("We couldn't save your RISE Card. Your current details are still safe in the draft. Please try again.", 'error');
        });
    };

    window.handleVersionSelect = function(val) {
        if (val === 'draft') {
            window.loadRiseCardData();
        } else {
            window.loadRiseCardData(val);
        }
    };

    window.switchCardToDraft = function() {
        window.loadRiseCardData();
    };

    window.prefillFromIntelligence = function() {
        if (activeIntelligence) {
            if (triggerInput && activeIntelligence.trigger_name) triggerInput.value = activeIntelligence.trigger_name;
            if (recoveryInput && activeIntelligence.recovery_plan) recoveryInput.value = activeIntelligence.recovery_plan;
            if (mantraInput && activeIntelligence.mantra) mantraInput.value = activeIntelligence.mantra;
            syncCardPreview();
            debouncedDraftSave();
        } else {
            window.loadRiseCardData();
        }
    };

    // Clean 3-Stage Workflow Navigation
    window.navigateToWorkflowStage = function(stageNum) {
        for (let i = 1; i <= 3; i++) {
            const el = document.getElementById('stepBar' + i);
            if (el) {
                if (i === stageNum) {
                    el.style.background = 'rgba(245,158,11,0.15)';
                    el.style.border = '1px solid #F59E0B';
                    el.querySelector('.cnm-step-num').style.background = '#F59E0B';
                    el.querySelector('.cnm-step-num').style.color = '#0F172A';
                } else {
                    el.style.background = 'transparent';
                    el.style.border = 'none';
                    el.querySelector('.cnm-step-num').style.background = 'rgba(255,255,255,0.15)';
                    el.querySelector('.cnm-step-num').style.color = '#FFFFFF';
                }
            }
        }

        if (stageNum === 1) {
            document.getElementById('colDetailsSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            if (nameInput) nameInput.focus();
        } else if (stageNum === 2) {
            document.getElementById('colPreviewSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } else if (stageNum === 3) {
            document.getElementById('colActionsSection').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    };

    window.toggleExplainability = function() {
        const content = document.getElementById('explainContent');
        const icon    = document.getElementById('explainIcon');
        if (content.style.display === 'none') {
            content.style.display = 'block';
            icon.textContent = '▲';
        } else {
            content.style.display = 'none';
            icon.textContent = '▼';
        }
    };

    window.openShareModal = function() {
        const token  = activeCardState ? activeCardState.share_token : '';
        const shareUrl = window.location.origin + '/dashboard#rise-card-share?token=' + (token || 'sample');
        document.getElementById('shareCardUrlInput').value = shareUrl;
        document.getElementById('riseCardShareModal').style.display = 'flex';
    };

    window.closeShareModal = function() {
        document.getElementById('riseCardShareModal').style.display = 'none';
    };

    window.copyShareUrl = function() {
        const input = document.getElementById('shareCardUrlInput');
        input.select();
        document.execCommand('copy');
        if (window.CNMUI) window.CNMUI.toast('Copied share link to clipboard!', 'success');
    };

    window.downloadPDFCard = function() {
        window.print();
    };

    // Initial Load
    window.loadRiseCardData();
});
})();

(function () {
    var bootEl = document.getElementById('cnmLegacyExamReadinessBoot');
    if (!bootEl) { return; }
    var erBoot = (function(){var el=document.getElementById('cnmLegacyExamReadinessBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
const masterChaptersReadiness = erBoot.chaptersMaster || {};

function toggleReadinessModal(show) {
    const modal = document.getElementById('readinessModal');
    if (modal) modal.style.display = show ? 'flex' : 'none';
    if (show) updatePrepFormChapters();
}

function updatePrepFormChapters() {
    const subj = document.getElementById('prepSubject').value;
    const chapSelect = document.getElementById('prepChapter');
    if (!chapSelect) return;
    chapSelect.innerHTML = '';
    const key = (subj === 'Biology') ? 'Physics' : subj;
    if (masterChaptersReadiness[key]) {
        Object.keys(masterChaptersReadiness[key]).forEach(clsKey => {
            const group = document.createElement('optgroup');
            group.label = clsKey;
            masterChaptersReadiness[key][clsKey].forEach(chap => {
                const opt = document.createElement('option');
                opt.value = chap;
                opt.textContent = chap;
                group.appendChild(opt);
            });
            chapSelect.appendChild(group);
        });
    }
}

function initExamReadiness() {
    updatePrepFormChapters();
}
window.initExamReadiness = initExamReadiness;

cnmLegacyOnReady(function() {
    initExamReadiness();

    const prepForm = document.getElementById('formReadinessUpdate');
    if (prepForm) {
        prepForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSavePrep');
            btn.disabled = true;
            btn.textContent = 'Saving...';

            const payload = {
                subject: document.getElementById('prepSubject').value,
                chapter: document.getElementById('prepChapter').value,
                syllabus_completion: parseInt(document.getElementById('prepSyllabus').value) || 50,
                confidence: parseInt(document.getElementById('prepConfidence').value) || 5,
                questions_solved: parseInt(document.getElementById('prepSolved').value) || 0,
                accuracy: parseInt(document.getElementById('prepAccuracy').value) || 78,
                revision_count: parseInt(document.getElementById('prepRevisions').value) || 0,
                mock_attempted: document.getElementById('prepMockAttempted').value,
                mock_score: parseInt(document.getElementById('prepMockScore').value) || 0,
                concept_clarity: parseInt(document.getElementById('prepClarity').value) || 5,
                time_management: parseInt(document.getElementById('prepTimeMgmt').value) || 5,
                weak_topic: document.getElementById('prepWeakTopic').value,
                student_id: Number(erBoot.studentId || 0)
            };

            fetch('/wp-json/cnm-dashboard/v1/dashboard/readiness', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': erBoot.restNonce || ''
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast('Error saving readiness: ' + (data.error || 'Failed'), 'error');
                    btn.disabled = false;
                    btn.textContent = 'Save Readiness Telemetry';
                }
            })
            .catch(err => {
                if (window.CNMUI) window.CNMUI.toast('Error: ' + (err.message || 'Please try again.'), 'error');
                btn.disabled = false;
                btn.textContent = 'Save Readiness Telemetry';
            });
        });
    }
});
window.toggleReadinessModal = toggleReadinessModal;
window.updatePrepFormChapters = updatePrepFormChapters;
window.initExamReadiness = initExamReadiness;

})();

(function () {
    var bootEl = document.getElementById('cnmLegacyFearDeconstructorBoot');
    if (!bootEl) { return; }
    var fdBoot = (function(){var el=document.getElementById('cnmLegacyFearDeconstructorBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
const currentAssessmentId = Number(fdBoot.assessmentId || 0);
let fearAutosaveTimer = null;

function switchFearStage(stageNum) {
    for (let i = 1; i <= 4; i++) {
        const el = document.getElementById('fearStage' + i);
        const bar = document.getElementById('stepBar' + i);
        if (el) el.style.display = (i === stageNum) ? 'block' : 'none';
        if (bar) {
            if (i === stageNum) bar.classList.add('active');
            else bar.classList.remove('active');
        }
    }
}

function toggleAccordion(id, btn) {
    const acc = document.getElementById(id);
    if (!acc) return;
    if (acc.style.display === 'none' || acc.style.display === '') {
        acc.style.display = 'block';
        if (btn) btn.textContent = btn.textContent.replace('Expand Calculations ↓', 'Hide Calculations ↑').replace('Expand Reason ↓', 'Hide Reason ↑');
    } else {
        acc.style.display = 'none';
        if (btn) btn.textContent = btn.textContent.replace('Hide Calculations ↑', 'Expand Calculations ↓').replace('Hide Reason ↑', 'Expand Reason ↓');
    }
}

function toggleAccordionFixed(contentId, chevronId) {
    const acc = document.getElementById(contentId);
    const chev = document.getElementById(chevronId);
    if (!acc) return;
    if (acc.style.display === 'none' || acc.style.display === '') {
        acc.style.display = 'block';
        if (chev) chev.textContent = '▲';
    } else {
        acc.style.display = 'none';
        if (chev) chev.textContent = '▼';
    }
}

function updateQuestionCounter() {
    const checked = document.querySelectorAll('input[type="radio"]:checked');
    const counter = document.getElementById('qProgressCounter');
    if (counter) counter.textContent = checked.length + ' / 20 Answered';
}

function onCustomFearInput(txt) {
    document.getElementById('lblFearCharCount').textContent = txt.value.length + ' / 250';
    document.getElementById('lblAutosaveBadge').textContent = 'Typing...';
    document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge gold';

    clearTimeout(fearAutosaveTimer);
    fearAutosaveTimer = setTimeout(() => {
        saveCustomFearToDb(txt.value);
    }, 2000);
}

function triggerManualSaveFear() {
    const txt = document.getElementById('txtCustomFear');
    if (txt) {
        clearTimeout(fearAutosaveTimer);
        saveCustomFearToDb(txt.value);
    }
}

function saveCustomFearToDb(val) {
    if (!val || val.trim().length === 0) {
        return;
    }

    const btn = document.getElementById('btnSaveCustomFear');
    if (btn) btn.textContent = 'Saving...';
    document.getElementById('lblAutosaveBadge').textContent = 'Saving...';
    document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge gold';

    const payload = {
        assessment_id: currentAssessmentId,
        custom_fear: val.trim(),
        student_id: Number(fdBoot.studentId || 0)
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/custom-fear', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': fdBoot.restNonce || ''
        },
        body: JSON.stringify(payload)
    })
    .then(res => {
        if (!res.ok) {
            throw new Error('HTTP ' + res.status + ' ' + res.statusText);
        }
        return res.json();
    })
    .then(data => {
        if (btn) btn.textContent = 'Saved ✓';
        document.getElementById('lblAutosaveBadge').textContent = 'Saved ✓';
        document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge green';

        if (data.autosave_time || data.saved_at) {
            document.getElementById('lblLastSavedTime').textContent = 'Last saved: ' + (data.autosave_time || data.saved_at);
        }

        if (data.success && data.ai_recommendation) {
            const aiBox = document.getElementById('boxAiRecommendation');
            if (aiBox) {
                aiBox.style.display = 'block';
            }

            const wrap = document.getElementById('wrapRecommendationContent');
            if (wrap) {
                wrap.innerHTML = `
                    <div class="cnm-u-mb-2">
                        <span class="cnm-u-text-10 cnm-text-muted cnm-u-font-bold cnm-uppercase cnm-tracking-wide">YOUR BIGGEST FEAR</span>
                        <div class="cnm-fs-sm cnm-u-font-bold cnm-text-primary cnm-mt-1">"${data.custom_fear || data.fear}"</div>
                    </div>
                    <div class="cnm-u-mb-3">
                        <span class="cnm-u-text-10 cnm-text-gold cnm-u-font-bold cnm-uppercase cnm-tracking-wide">RECOMMENDED STRATEGY</span>
                        <p class="cnm-mt-1 cnm-fs-sm cnm-text-secondary cnm-leading-normal">${data.ai_recommendation}</p>
                    </div>
                `;
            }

            if (data.recommended_tool) {
                document.getElementById('lblRecToolBadge').textContent = data.recommended_tool;
            }

            const toast = document.getElementById('fearToastNotification');
            if (toast) {
                toast.style.display = 'flex';
                setTimeout(() => { toast.style.display = 'none'; }, 3000);
            }
        }
    })
    .catch(err => {
        if (btn) btn.textContent = 'Retry ↻';
        document.getElementById('lblAutosaveBadge').textContent = 'Failed';
        document.getElementById('lblAutosaveBadge').className = 'cnm-rise-badge red';
    });
}

function toggleTaskCompletion(taskKey) {
    const btn = document.getElementById('btnTask_' + taskKey);
    const badge = document.getElementById('statusBadge_' + taskKey);
    const isCurrentlyDone = btn.textContent.includes('Undo');
    const nextStatus = isCurrentlyDone ? 'Pending' : 'Completed';

    btn.disabled = true;
    btn.textContent = 'Saving...';

    const payload = {
        assessment_id: currentAssessmentId,
        task_key: taskKey,
        status: nextStatus,
        student_id: Number(fdBoot.studentId || 0)
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/recovery', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': fdBoot.restNonce || ''
        },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .then(data => {
        btn.disabled = false;
        if (data.success) {
            if (nextStatus === 'Completed') {
                btn.textContent = 'Undo ↩';
                btn.className = 'cnm-btn-sm btn-ghost';
                if (badge) {
                    badge.textContent = 'Completed ✓';
                    badge.className = 'cnm-rise-badge green';
                }
            } else {
                btn.textContent = 'Mark Complete ✓';
                btn.className = 'cnm-btn-sm btn-gold';
                if (badge) {
                    badge.textContent = 'Pending';
                    badge.className = 'cnm-rise-badge gray';
                }
            }

            const pct = data.overall_progress_pct || 0;
            const doneTasks = data.done_tasks || 0;
            const totalTasks = data.total_tasks || 5;
            const remaining = Math.max(0, totalTasks - doneTasks);

            document.getElementById('lblOverallRecoveryPct').textContent = pct + '% Complete';
            document.getElementById('lblSummaryProgressPct').textContent = pct + '% Completed (' + doneTasks + '/' + totalTasks + ')';
            document.getElementById('lblStep4Sub').textContent = pct + '% Complete';
            document.getElementById('hdrRecoveryPct').textContent = pct + '%';
            document.getElementById('hdrDoneTasks').textContent = doneTasks + ' / ' + totalTasks;
            document.getElementById('hdrRemainingTasks').textContent = remaining;

            // Update Recovery Objective box (v6.4)
            const objProgress = document.getElementById('lblObjProgress');
            const objDone = document.getElementById('lblObjDone');
            if (objProgress) {
                objProgress.textContent = pct + '%';
                objProgress.style.color = pct === 100 ? '#10B981' : 'var(--primary-gold)';
            }
            if (objDone) objDone.textContent = doneTasks + ' / ' + totalTasks;

            // Reveal star rating row when newly completed
            if (nextStatus === 'Completed') {
                const starRow = document.getElementById('starRow_' + taskKey);
                if (!starRow) {
                    // Dynamically insert star row
                    const btnEl = document.getElementById('btnTask_' + taskKey);
                    if (btnEl && btnEl.parentElement) {
                        const sr = document.createElement('div');
                        sr.id = 'starRow_' + taskKey;
                        sr.style.cssText = 'display:flex;align-items:center;gap:4px;';
                        sr.innerHTML = '<span class="cnm-u-text-10 cnm-text-muted">Rate:</span>' +
                            [1,2,3,4,5].map(s => `<span onclick="rateIntervention('${taskKey}',${s})" id="star_${taskKey}_${s}" class="cnm-u-cursor-pointer cnm-fs-lg cnm-text-primary">★</span>`).join('');
                        btnEl.parentElement.appendChild(sr);
                    }
                }
            }

            // Unlock next locked task in the UI if server says so
            if (data.recovery_status) {
                Object.entries(data.recovery_status).forEach(([k, t]) => {
                    if (k.startsWith('task') && typeof t === 'object' && t !== null) {
                        if (t.is_locked === false) {
                            const card = document.getElementById('cardTask_' + k);
                            const badge = document.getElementById('statusBadge_' + k);
                            const btn2 = document.getElementById('btnTask_' + k);
                            if (card) { card.style.opacity = '1'; }
                            if (badge && badge.textContent.includes('Locked')) {
                                badge.textContent = 'Pending';
                                badge.className = 'cnm-rise-badge gold';
                            }
                            if (btn2 && btn2.disabled) btn2.disabled = false;
                        }
                    }
                });
            }

            const statusEl = document.getElementById('hdrProtocolStatus');
            const barFill  = document.getElementById('barOverallRecovery');

            if (pct === 100) {
                if (statusEl) {
                    statusEl.textContent = 'Completed';
                    statusEl.style.color = '#10B981';
                }
                if (barFill) {
                    barFill.style.width = '100%';
                    barFill.style.background = '#10B981';
                }
            } else {
                if (statusEl) {
                    statusEl.textContent = pct > 0 ? 'In Progress' : 'Not Started';
                    statusEl.style.color = pct > 0 ? 'var(--primary-gold)' : 'var(--text-muted)';
                }
                if (barFill) {
                    barFill.style.width = pct + '%';
                    barFill.style.background = '';
                }
            }
        } else {
            if (window.CNMUI) window.CNMUI.toast('Error updating task: ' + (data.error || 'Failed'), 'error');
        }
    })
    .catch(err => {
        btn.disabled = false;
        if (window.CNMUI) window.CNMUI.toast('Error: ' + (err.message || 'Please try again.'), 'error');
    });
}

function toggleWhyBox(boxId, btn) {
    const box = document.getElementById(boxId);
    if (!box) return;
    if (box.style.display === 'none' || box.style.display === '') {
        box.style.display = 'block';
        if (btn) btn.textContent = btn.textContent.replace('↓', '↑').replace('Why this intervention?', 'Why this intervention?');
    } else {
        box.style.display = 'none';
        if (btn) btn.textContent = btn.textContent.replace('↑', '↓');
    }
}

function rateIntervention(taskKey, rating) {
    // Update star colors immediately for responsive feedback
    for (let s = 1; s <= 5; s++) {
        const star = document.getElementById('star_' + taskKey + '_' + s);
        if (star) star.style.color = s <= rating ? '#F59E0B' : 'var(--border-color)';
    }

    const payload = {
        assessment_id: currentAssessmentId,
        task_key: taskKey,
        rating: rating,
        student_id: Number(fdBoot.studentId || 0)
    };

    fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor/rate-task', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-WP-Nonce': fdBoot.restNonce || ''
        },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .catch(err => console.error('Rating error:', err));
}

function toggleHistoryReport(boxId) {
    const box = document.getElementById(boxId);
    if (!box) return;
    box.style.display = (box.style.display === 'none' || box.style.display === '') ? 'block' : 'none';
}

async function restartProtocol() {
    const confirmed = window.CNMUI ? await window.CNMUI.confirm('Restart this Recovery Protocol? All intervention tasks will be set back to Pending.', { title: 'Restart Recovery Protocol', confirmText: 'Restart Protocol', cancelText: 'Cancel', danger: true }) : false; if (!confirmed) {
        return;
    }
    const container = document.getElementById('recoveryInterventionsList');
    if (!container) return;

    const btns = container.querySelectorAll('button[id^="btnTask_"]');
    btns.forEach(btn => {
        const taskKey = btn.id.replace('btnTask_', '');
        if (btn.textContent.includes('Undo')) {
            toggleTaskCompletion(taskKey);
        }
    });
}

function initFearDeconstructor() {
    updateQuestionCounter();
}
window.initFearDeconstructor = initFearDeconstructor;

cnmLegacyOnReady(function() {
    initFearDeconstructor();

    const form20 = document.getElementById('form20FearAssessment');
    if (form20) {
        form20.addEventListener('submit', function(e) {
            e.preventDefault();
            switchFearStage(2);

            const answers = {};
            for (let i = 1; i <= 20; i++) {
                const checked = document.querySelector('input[name="q_' + i + '"]:checked');
                answers[i] = checked ? parseInt(checked.value) : 3;
            }

            const payload = {
                answers: answers,
                student_id: Number(fdBoot.studentId || 0)
            };

            fetch('/wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': fdBoot.restNonce || ''
                },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(data => {
                setTimeout(() => {
                    if (data.success) {
                        location.reload();
                    } else {
                        if (window.CNMUI) window.CNMUI.toast('Error saving assessment: ' + (data.error || 'Failed'), 'error');
                        switchFearStage(1);
                    }
                }, 1000);
            })
            .catch(err => {
                if (window.CNMUI) window.CNMUI.toast('Error: ' + (err.message || 'Please try again.'), 'error');
                switchFearStage(1);
            });
        });
    }
});
window.switchFearStage = switchFearStage;
window.toggleAccordion = toggleAccordion;
window.toggleAccordionFixed = toggleAccordionFixed;
window.updateQuestionCounter = updateQuestionCounter;
window.onCustomFearInput = onCustomFearInput;
window.triggerManualSaveFear = triggerManualSaveFear;
window.saveCustomFearToDb = saveCustomFearToDb;
window.toggleTaskCompletion = toggleTaskCompletion;
window.toggleWhyBox = toggleWhyBox;
window.rateIntervention = rateIntervention;
window.toggleHistoryReport = toggleHistoryReport;
window.restartProtocol = restartProtocol;
window.initFearDeconstructor = initFearDeconstructor;

})();

(function () {
    var bootEl = document.getElementById('cnmLegacyPanicDetectorBoot');
    if (!bootEl) { return; }
    var pdBoot = (function(){var el=document.getElementById('cnmLegacyPanicDetectorBoot');if(!el||!el.textContent)return{};try{return JSON.parse(el.textContent)||{};}catch(e){return{};}})();
function switchPanicStage(stageNum) {
    for (let i = 1; i <= 4; i++) {
        const stageEl = document.getElementById('panicStage' + i);
        const barEl   = document.getElementById('panicStepBar' + i);
        if (stageEl) stageEl.style.display = (i === stageNum) ? 'block' : 'none';
        if (barEl) {
            if (i === stageNum) barEl.classList.add('active');
            else barEl.classList.remove('active');
        }
    }
}

function updatePanicQuestionCounter() {
    const form = document.getElementById('form20PanicAssessment');
    if (!form) return;
    const answered = new Set();
    const inputs = form.querySelectorAll('input[type="radio"]:checked');
    inputs.forEach(inp => answered.add(inp.name));
    const count = answered.size;
    const counter = document.getElementById('panicQProgressCounter');
    if (counter) counter.textContent = count + ' / 20 Answered';
}

function toggleAccordionFixed(accId, chevronId) {
    const acc = document.getElementById(accId);
    const chev = document.getElementById(chevronId);
    if (!acc) return;
    if (acc.style.display === 'none' || !acc.style.display) {
        acc.style.display = 'block';
        if (chev) chev.textContent = '▲';
    } else {
        acc.style.display = 'none';
        if (chev) chev.textContent = '▼';
    }
}

function togglePanicStepCompletion(stepNum) {
    const btn = document.getElementById('btnPanicStep_' + stepNum);
    const badge = document.getElementById('badgePanicStep_' + stepNum);
    const card = document.getElementById('cardPanicStep_' + stepNum);
    if (!btn) return;

    const isDone = btn.textContent.includes('Undo');
    const newStatus = isDone ? 'Pending' : 'Completed';

    if (isDone) {
        btn.textContent = 'Mark Complete ✓';
        btn.className = 'cnm-btn-sm btn-gold';
        if (badge) { badge.textContent = 'Pending'; badge.className = 'cnm-rise-badge gold'; }
        if (card) { card.style.background = 'rgba(255,255,255,0.03)'; card.style.borderColor = 'var(--border-color)'; }
    } else {
        btn.textContent = 'Undo ↩';
        btn.className = 'cnm-btn-sm btn-ghost';
        if (badge) { badge.textContent = 'Completed ✓'; badge.className = 'cnm-rise-badge green'; }
        if (card) { card.style.background = 'rgba(16,185,129,0.08)'; card.style.borderColor = 'rgba(16,185,129,0.3)'; }
    }

    // Recalculate progress bar
    let completedCount = 0;
    for (let i = 1; i <= 5; i++) {
        const b = document.getElementById('btnPanicStep_' + i);
        if (b && b.textContent.includes('Undo')) completedCount++;
    }
    const pct = Math.round((completedCount / 5) * 100);
    const bar = document.getElementById('barResetProgress');
    const lbl = document.getElementById('lblResetProgressPct');
    const sub = document.getElementById('lblPanicStep4Sub');
    if (bar) bar.style.width = pct + '%';
    if (lbl) lbl.textContent = pct + '% Complete';
    if (sub) sub.textContent = pct + '% Complete';

    fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector/step', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': pdBoot.restNonce || '' },
        body: JSON.stringify({ student_id: Number(pdBoot.studentId || 0), step_num: stepNum, status: newStatus })
    }).catch(function(err) {
        console.error('[Panic Detector Step Save Error]', { error: err.message || String(err), step: stepNum, timestamp: new Date().toISOString() });
    });
}

function savePanicNoteText() {
    const txt = document.getElementById('txtCustomPanicNote');
    const badge = document.getElementById('lblPanicNoteBadge');
    if (!txt) return;

    if (badge) badge.textContent = 'Saving...';
    fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector/note', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': pdBoot.restNonce || '' },
        body: JSON.stringify({ student_id: Number(pdBoot.studentId || 0), note: txt.value })
    }).then(res => res.json()).then(data => {
        if (badge) badge.textContent = 'Saved ✓';
    }).catch(function(err) {
        console.error('[Panic Detector Note Save Error]', { error: err.message || String(err), timestamp: new Date().toISOString() });
        if (badge) {
            badge.textContent = 'Save Failed';
            badge.style.background = '#EF4444';
        }
    });
}

cnmLegacyOnReady(function() {
    updatePanicQuestionCounter();
    const form = document.getElementById('form20PanicAssessment');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const formData = new FormData(form);
            const answers = {};
            for (let i = 1; i <= 20; i++) {
                answers[i] = parseInt(formData.get('panic_q' + i) || '3', 10);
            }

            const btn = document.getElementById('btnSubmitPanicAssessment');
            if (btn) { btn.disabled = true; btn.textContent = 'Analyzing Panic Triggers...'; }

            fetch('/wp-json/cnm-dashboard/v1/dashboard/panic-detector', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': pdBoot.restNonce || '' },
                body: JSON.stringify({ student_id: Number(pdBoot.studentId || 0), answers: answers })
            })
            .then(async res => {
                const text = await res.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch (parseErr) {
                    if (window.CNMUI) window.CNMUI.toast('We could not save your check-in right now. Please try again.', 'error');
                    if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
                    return;
                }

                if (res.ok && data.success) {
                    window.location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast('Submission Error: ' + (data.error || data.message || 'Unknown server error occurred.'), 'error');
                    if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
                }
            })
            .catch(err => {
                if (window.CNMUI) window.CNMUI.toast('Submission Error: ' + (err.message || 'Network communication error.'), 'error');
                if (btn) { btn.disabled = false; btn.textContent = 'Generate Study Support Summary →'; }
            });
        });
    }
});
window.switchPanicStage = switchPanicStage;
window.updatePanicQuestionCounter = updatePanicQuestionCounter;
window.toggleAccordionFixed = toggleAccordionFixed;
window.togglePanicStepCompletion = togglePanicStepCompletion;
window.savePanicNoteText = savePanicNoteText;

})();
