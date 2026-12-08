document.addEventListener('DOMContentLoaded', () => {
    const ppBootEl = document.getElementById('cnmPowerPlannerBootJson');
    let ppBoot = {};
    if (ppBootEl && ppBootEl.textContent) {
        try { ppBoot = JSON.parse(ppBootEl.textContent) || {}; } catch (e) { ppBoot = {}; }
    }
    const wrapper = document.getElementById('refocusPlannerWrapper');
    if (!wrapper) return;

    const studentId = wrapper.getAttribute('data-student-id');
    const examType = wrapper.getAttribute('data-exam-type');
    const currentClass = wrapper.getAttribute('data-class');

    let allPlannerMap = ppBoot.allPlannerMap || {};
    if (!allPlannerMap || Array.isArray(allPlannerMap)) {
        allPlannerMap = {};
    }
    let currentPlannerRevision = Number(ppBoot.currentPlannerRevision || 0);
    const rankSnapshotGrades = ppBoot.rankSnapshotGrades || {};
    const masterChapters = ppBoot.masterChapters || [];
    const timeBlocks = ppBoot.timeBlocks || {};

    let isMovingTask = false;
    let isCardDragging = false;

    const toolManager = typeof UniversalToolManager !== 'undefined' 
        ? new UniversalToolManager('power_planner', 'default', studentId) 
        : null;

    function showSavingIndicator() {
        let indicator = document.getElementById('cnm-saved-toast');
        if (!indicator) {
            indicator = document.createElement('div');
            indicator.id = 'cnm-saved-toast';
            indicator.style.position = 'fixed';
            indicator.style.top = '20px';
            indicator.style.right = '20px';
            indicator.style.background = 'rgba(212, 175, 55, 0.9)';
            indicator.style.color = '#000';
            indicator.style.padding = '8px 16px';
            indicator.style.borderRadius = '4px';
            indicator.style.fontSize = '12px';
            indicator.style.fontWeight = '700';
            indicator.style.zIndex = '99999';
            indicator.style.transition = 'opacity 0.3s ease';
            indicator.style.fontFamily = 'sans-serif';
            indicator.style.pointerEvents = 'none';
            document.body.appendChild(indicator);
        }
        indicator.textContent = 'Saving... ⏳';
        indicator.style.background = 'rgba(212, 175, 55, 0.9)';
        indicator.style.color = '#000';
        indicator.style.opacity = '1';
    }

    function getCnmKolkataNow() {
        if (typeof window.cnmKolkataNowOverride === 'function') {
            return window.cnmKolkataNowOverride();
        }
        if (window.cnmKolkataNowOverride) {
            return window.cnmKolkataNowOverride;
        }
        const now = new Date();
        const formatter = new Intl.DateTimeFormat('en-CA', {
            timeZone: 'Asia/Kolkata',
            year: 'numeric',
            month: '2-digit',
            day: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false
        });
        const parts = formatter.formatToParts(now);
        const p = {};
        parts.forEach(pt => p[pt.type] = pt.value);
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const kDate = new Date(`${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}:${p.second}Z`);
        const dayOfWeek = days[kDate.getUTCDay()];
        return {
            year: parseInt(p.year, 10),
            month: parseInt(p.month, 10),
            day: parseInt(p.day, 10),
            hour: parseInt(p.hour, 10),
            minute: parseInt(p.minute, 10),
            second: parseInt(p.second, 10),
            isoDate: `${p.year}-${p.month}-${p.day}`,
            dayName: dayOfWeek
        };
    }

    function getCurrentTimeSlot(kolkataHour, kolkataMinute) {
        const timeVal = kolkataHour + (kolkataMinute / 60);
        if (timeVal >= 6 && timeVal < 9) {
            return 'Morning'; // 6 AM - 9 AM
        } else if (timeVal >= 9 && timeVal < 12) {
            return 'Late Morning'; // 9 AM - 12 PM
        } else if (timeVal >= 12 && timeVal < 15) {
            return 'Afternoon'; // 12 PM - 3 PM
        } else if (timeVal >= 15 && timeVal < 18) {
            // Gap between Afternoon and Evening: default to upcoming Evening study slot
            return 'Evening';
        } else if (timeVal >= 18 && timeVal < 19) {
            return 'Evening'; // 6 PM - 7 PM
        } else if (timeVal >= 19 && timeVal < 22) {
            return 'Night'; // 7 PM - 10 PM
        } else {
            // Late night gap (10 PM - 6 AM): default to first upcoming study slot Morning
            return 'Morning';
        }
    }

    function parseIsoDate(isoStr) {
        if (!isoStr || typeof isoStr !== 'string') return new Date();
        const parts = isoStr.split('-');
        if (parts.length < 3) return new Date();
        return new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10), 12, 0, 0);
    }

    // Keep browsing date separate from actual today's date
    let browsingDate = parseIsoDate(getCnmKolkataNow().isoDate);

    function formatIsoDate(d) {
        const yr = d.getFullYear();
        const mo = String(d.getMonth() + 1).padStart(2, '0');
        const dy = String(d.getDate()).padStart(2, '0');
        return `${yr}-${mo}-${dy}`;
    }

    function formatDisplayDate(d) {
        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return `${days[d.getDay()]}, ${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
    }

    function isToday(d) {
        return formatIsoDate(d) === getCnmKolkataNow().isoDate;
    }

    function populateChapterDropdown() {
        const subjSelect = document.getElementById('blockSubject');
        const chapSelect = document.getElementById('blockChapter');
        if (!subjSelect || !chapSelect) return;

        const selectedSubj = subjSelect.value;
        let html = '<option value="">Select Chapter...</option>';

        if (masterChapters[selectedSubj]) {
            const classKey = 'Class ' + currentClass;
            const chapters = masterChapters[selectedSubj][classKey] || masterChapters[selectedSubj]['Class 12'] || [];
            chapters.forEach(ch => {
                html += `<option value="${ch}">${ch}</option>`;
            });
        }
        chapSelect.innerHTML = html;
    }

    const blockSubjectEl = document.getElementById('blockSubject');
    if (blockSubjectEl) blockSubjectEl.addEventListener('change', populateChapterDropdown);

    function calculatePlannerAnalytics(dateStr) {
        const dateObj = allPlannerMap[dateStr] || { blocks: [] };
        const blocks = dateObj.blocks || [];

        let totalPlannedMins = 0;
        let totalCompletedMins = 0;
        let totalProgMins = 0;

        const activeSubjs = (examType === 'NEET') ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];
        const subjMinsMap = {};
        activeSubjs.forEach(s => subjMinsMap[s] = 0);

        let totalCount = blocks.length;
        let compCount = 0;
        let progCount = 0;
        let pendCount = 0;

        blocks.forEach(b => {
            const dur = parseInt(b.duration || 60, 10);
            totalPlannedMins += dur;

            if (b.status === 'Completed') {
                totalCompletedMins += dur;
                compCount++;
            } else if (b.status === 'In Progress') {
                totalProgMins += dur;
                progCount++;
            } else {
                pendCount++;
            }

            if (subjMinsMap[b.subject] !== undefined) subjMinsMap[b.subject] += dur;
        });

        // 1. Sidebar Stats
        const hoursPlannedVal = document.getElementById('hoursPlannedVal');
        const hoursCompletedVal = document.getElementById('hoursCompletedVal');
        const sidebarTotalTasks = document.getElementById('sidebarTotalTasks');
        const sidebarCompTasks = document.getElementById('sidebarCompTasks');
        const sidebarProgTasks = document.getElementById('sidebarProgTasks');
        const sidebarPendTasks = document.getElementById('sidebarPendTasks');
        const sidebarCompRateText = document.getElementById('sidebarCompRateText');
        const sidebarCompRateBar = document.getElementById('sidebarCompRateBar');
        const tableBottomProgressFill = document.getElementById('tableBottomProgressFill');
        const tableBottomProgressText = document.getElementById('tableBottomProgressText');

        const compPct = (totalPlannedMins > 0) ? Math.round((totalCompletedMins / totalPlannedMins) * 100) : 0;
        
        if (hoursPlannedVal) hoursPlannedVal.textContent = (totalPlannedMins / 60).toFixed(1) + 'h';
        if (hoursCompletedVal) hoursCompletedVal.textContent = (totalCompletedMins / 60).toFixed(1) + 'h';
        if (sidebarTotalTasks) sidebarTotalTasks.textContent = totalCount;
        if (sidebarCompTasks) sidebarCompTasks.textContent = compCount;
        if (sidebarProgTasks) sidebarProgTasks.textContent = progCount;
        if (sidebarPendTasks) sidebarPendTasks.textContent = pendCount;
        if (sidebarCompRateText) sidebarCompRateText.textContent = compPct + '%';
        if (sidebarCompRateBar) sidebarCompRateBar.style.width = compPct + '%';
        if (tableBottomProgressFill) tableBottomProgressFill.style.width = compPct + '%';
        if (tableBottomProgressText) tableBottomProgressText.textContent = compPct + '%';

        // 2. Subject Distribution (% Duration - Safe DOM creation)
        const subjWrap = document.getElementById('subjectDistributionWrap');
        if (subjWrap) {
            subjWrap.textContent = '';
            activeSubjs.forEach(subj => {
                const sMins = subjMinsMap[subj];
                const sHrs = (sMins / 60).toFixed(1);
                const pct = (totalPlannedMins > 0) ? Math.round((sMins / totalPlannedMins) * 100) : 0;
                let tagClass = 'tag-physics';
                if (subj === 'Chemistry') tagClass = 'tag-chemistry';
                if (subj === 'Mathematics' || subj === 'Biology') tagClass = 'tag-math';

                const item = document.createElement('div');
                item.className = 'cnm-subject-focus-item ' + tagClass;

                const labelSpan = document.createElement('span');
                labelSpan.textContent = `${subj} (${pct}%)`;
                item.appendChild(labelSpan);

                const hrsStrong = document.createElement('strong');
                hrsStrong.textContent = `${sHrs} hrs`;
                item.appendChild(hrsStrong);

                subjWrap.appendChild(item);
            });
        }

        // 3. Weekly Goal Progress (Mon-Sun)
        const currD = new Date(dateStr + 'T00:00:00');
        const dayOfWeek = (currD.getDay() + 6) % 7;
        const mondayD = new Date(currD);
        mondayD.setDate(currD.getDate() - dayOfWeek);

        let monSunPlannedMins = 0;
        let monSunCompletedMins = 0;

        for (let i = 0; i < 7; i++) {
            const checkD = new Date(mondayD);
            checkD.setDate(mondayD.getDate() + i);
            const dKey = formatIsoDate(checkD);
            const dBlocks = (allPlannerMap[dKey] && allPlannerMap[dKey].blocks) ? allPlannerMap[dKey].blocks : [];
            dBlocks.forEach(b => {
                const dur = parseInt(b.duration || 60, 10);
                monSunPlannedMins += dur;
                if (b.status === 'Completed') monSunCompletedMins += dur;
            });
        }

        const weeklyGoalWrap = document.getElementById('weeklyGoalProgressWrap');
        if (weeklyGoalWrap) {
            if (monSunPlannedMins === 0) {
                weeklyGoalWrap.innerHTML = '<div class="cnm-s-fs-12px cnm-s-c-text-muted">No study blocks scheduled for this week yet.</div>';
            } else {
                const weeklyPct = Math.round((monSunCompletedMins / monSunPlannedMins) * 100);
                const compHrs = (monSunCompletedMins / 60).toFixed(1);
                const remHrs = (Math.max(0, monSunPlannedMins - monSunCompletedMins) / 60).toFixed(1);

                weeklyGoalWrap.innerHTML = `
                    <div class="cnm-u-flex cnm-u-justify-between cnm-s-ai-flex-end cnm-u-mb-2">
                        <div>
                            <span class="cnm-s-fs-24px cnm-s-fw-900 cnm-s-c-primary-gold">${weeklyPct}%</span>
                            <span class="cnm-s-fs-10p5px cnm-s-c-text-muted cnm-u-block">Weekly Goal Execution</span>
                        </div>
                        <div class="cnm-u-text-right cnm-s-fs-11px cnm-s-c-text-secondary">
                            <div>Completed: <strong class="cnm-u-color-emerald">${compHrs}h</strong></div>
                            <div>Remaining: <strong class="cnm-s-c-amber">${remHrs}h</strong></div>
                        </div>
                    </div>
                    <div class="cnm-s-h-6px cnm-s-bg-rgba-255-255-255-0p06 cnm-s-rad-3px cnm-s-ov-hidden">
                        <div style="width: ${weeklyPct}%; height: 100%; background: linear-gradient(90deg, var(--primary-gold) 0%, var(--primary-emerald) 100%);"></div>
                    </div>
                `;
            }
        }
    }

    function generatePlannerIntelligence(dateStr) {
        const dateObj = allPlannerMap[dateStr] || { blocks: [] };
        const blocks = dateObj.blocks || [];
        const insights = [];

        const totalMins = blocks.reduce((acc, b) => acc + parseInt(b.duration || 60, 10), 0);
        const activeSubjs = (examType === 'NEET') ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];

        if (totalMins > 120 && !blocks.some(b => (b.task_type || '').includes('Revision'))) {
            insights.push({ icon: '💡', title: 'Revision Alert', msg: 'No revision block scheduled today. Memory decays rapidly without active recall passes.' });
        }

        activeSubjs.forEach(s => {
            const sMins = blocks.filter(b => b.subject === s).reduce((acc, b) => acc + parseInt(b.duration || 60, 10), 0);
            if (totalMins > 0 && (sMins / totalMins) > 0.70) {
                insights.push({ icon: '⚠️', title: 'Subject Imbalance', msg: `${s} accounts for ${Math.round((sMins / totalMins) * 100)}% of today's plan. Allocate time to other subjects tomorrow.` });
            }
        });

        if (totalMins > 360 && !blocks.some(b => (b.task_type || '').includes('Mock'))) {
            insights.push({ icon: '📝', title: 'Mock Practice Suggestion', msg: 'You have >6h planned today. Consider adding a timed Mock Test or PYQ sprint.' });
        }

        const listEl = document.getElementById('plannerIntelligenceList');
        if (listEl) {
            listEl.textContent = '';
            if (insights.length === 0) {
                listEl.textContent = 'Allocate focus blocks based on subject weakness gravity rather than fixed clock times.';
            } else {
                insights.forEach(item => {
                    const row = document.createElement('div');
                    row.style.cssText = 'font-size: 11.5px; color: var(--text-primary); margin-bottom: 4px;';

                    const st = document.createElement('strong');
                    st.textContent = `${item.icon} ${item.title}: `;
                    row.appendChild(st);

                    const msgSpan = document.createElement('span');
                    msgSpan.textContent = item.msg;
                    row.appendChild(msgSpan);

                    listEl.appendChild(row);
                });
            }
        }
    }

    function renderPlannerTable() {
        const kNow = getCnmKolkataNow();
        const browsingDateStr = formatIsoDate(browsingDate);
        const displayDate = formatDisplayDate(browsingDate);
        const isViewingToday = (browsingDateStr === kNow.isoDate);

        const dateTitleEl = document.getElementById('selectedDateTitle');
        const todayBadgeEl = document.getElementById('selectedTodayBadge');
        if (dateTitleEl) dateTitleEl.textContent = displayDate;
        if (todayBadgeEl) todayBadgeEl.style.display = isViewingToday ? 'inline-block' : 'none';

        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const browsingDayName = days[browsingDate.getDay()];

        // Loop over each day of the week containing browsingDate
        const currD = new Date(browsingDate);
        const dayOfWeek = (currD.getDay() + 6) % 7;
        const mondayD = new Date(currD);
        mondayD.setDate(currD.getDate() - dayOfWeek);
        const sundayD = new Date(mondayD);
        sundayD.setDate(mondayD.getDate() + 6);

        const currentWeekMondayStr = formatIsoDate(mondayD);
        const currentWeekSundayStr = formatIsoDate(sundayD);
        const isCurrentWeek = (kNow.isoDate >= currentWeekMondayStr && kNow.isoDate <= currentWeekSundayStr);

        // Highlight header column
        document.querySelectorAll('.day-col-header').forEach(th => {
            const dayAttr = th.getAttribute('data-day');
            const isBrowsingCol = (dayAttr === browsingDayName);
            if (isBrowsingCol) th.classList.add('today-col');
            else th.classList.remove('today-col');

            const badge = th.querySelector('.col-badge');
            if (badge) badge.style.display = (isCurrentWeek && dayAttr === kNow.dayName) ? 'inline-block' : 'none';
        });

        for (let i = 0; i < 7; i++) {
            const checkD = new Date(mondayD);
            checkD.setDate(mondayD.getDate() + i);
            const dStr = formatIsoDate(checkD);
            const dName = days[checkD.getDay()];
            const isBrowsingCol = (dName === browsingDayName);

            const dBlocks = (allPlannerMap[dStr] && allPlannerMap[dStr].blocks) ? allPlannerMap[dStr].blocks : [];

            Object.keys(timeBlocks).forEach(slotKey => {
                const cellEl = document.getElementById(`cell_${dName}_${slotKey}`);
                const tdEl = cellEl ? cellEl.closest('td') : null;
                if (tdEl) {
                    if (isBrowsingCol) tdEl.classList.add('today-cell');
                    else tdEl.classList.remove('today-cell');

                    tdEl.style.cursor = 'pointer';
                    tdEl.setAttribute('data-day', dName);
                    tdEl.setAttribute('data-slot', slotKey);
                    tdEl.setAttribute('data-date', dStr);

                    // Cell click handler: defaults to that specific cell's date and slot
                    tdEl.onclick = function(e) {
                        if (e.target.closest('.cnm-task-card')) {
                            return;
                        }
                        openModalForCreate({
                            day: dName,
                            slot: slotKey,
                            dateStr: dStr
                        });
                    };

                    // Drag and Drop destination cell event handlers
                    tdEl.ondragover = function(e) {
                        e.preventDefault();
                        if (e.dataTransfer) {
                            e.dataTransfer.dropEffect = 'move';
                        }
                    };

                    tdEl.ondragenter = function(e) {
                        e.preventDefault();
                        tdEl.classList.add('drag-hover');
                    };

                    tdEl.ondragleave = function(e) {
                        if (!tdEl.contains(e.relatedTarget)) {
                            tdEl.classList.remove('drag-hover');
                        }
                    };

                    tdEl.ondrop = function(e) {
                        e.preventDefault();
                        tdEl.classList.remove('drag-hover');
                        document.querySelectorAll('.planner-cell').forEach(c => c.classList.remove('cnm-drop-target-active', 'drag-hover'));

                        let dragData = null;
                        try {
                            const raw = e.dataTransfer ? e.dataTransfer.getData('text/plain') : null;
                            if (raw) dragData = JSON.parse(raw);
                        } catch (err) {}

                        if (!dragData && window._cnmActiveDragBlock) {
                            dragData = window._cnmActiveDragBlock;
                        }

                        if (!dragData || !dragData.blockId) return;

                        const targetDateStr = tdEl.getAttribute('data-date');
                        const targetDay = tdEl.getAttribute('data-day');
                        const targetSlot = tdEl.getAttribute('data-slot');

                        moveTask(dragData.blockId, dragData.fromDate, targetDateStr, targetDay, targetSlot);
                    };
                }

                if (cellEl) {
                    const slotBlocks = dBlocks.filter(b => b.slot === slotKey);
                    cellEl.textContent = '';
                    if (slotBlocks.length === 0) {
                        const emptySpan = document.createElement('span');
                        emptySpan.className = 'empty-cell-text';
                        emptySpan.textContent = 'No Tasks Planned';
                        cellEl.appendChild(emptySpan);
                    } else {
                        slotBlocks.forEach(blk => {
                            const isComp = (blk.status === 'Completed' || !!blk.is_completed);
                            const isInProg = (!isComp && (blk.status === 'In Progress' || blk.status === 'Started'));
                            let tagClass = 'tag-physics';
                            if (blk.subject === 'Chemistry') tagClass = 'tag-chemistry';
                            if (blk.subject === 'Mathematics' || blk.subject === 'Biology') tagClass = 'tag-math';

                            const checkSymbol = isComp ? '✓' : (isInProg ? '⚡' : '○');
                            const checkColor = isComp ? '#10b981' : (isInProg ? '#60a5fa' : 'rgba(255,255,255,0.4)');

                            const card = document.createElement('div');
                            card.className = `cnm-task-card ${tagClass} ${isComp ? 'is-completed-card' : ''}`;
                            card.setAttribute('data-block-id', blk.id);
                            card.setAttribute('data-date', dStr);
                            card.draggable = true;

                            const cardHeader = document.createElement('div');
                            cardHeader.className = 'cnm-task-header';

                            // Drag Handle
                            const dragHandle = document.createElement('span');
                            dragHandle.className = 'cnm-drag-handle';
                            dragHandle.title = 'Drag to move task';
                            dragHandle.setAttribute('aria-hidden', 'true');
                            dragHandle.textContent = '⠿';
                            cardHeader.appendChild(dragHandle);

                            const tagSpan = document.createElement('span');
                            tagSpan.className = 'cnm-task-tag';
                            tagSpan.textContent = blk.subject || '';
                            cardHeader.appendChild(tagSpan);

                            // Accessible Move Task button for keyboard / touch
                            const moveBtn = document.createElement('button');
                            moveBtn.type = 'button';
                            moveBtn.className = 'cnm-task-move-btn';
                            moveBtn.title = 'Move task to another day or slot';
                            moveBtn.setAttribute('aria-label', `Move ${blk.chapter || blk.subject}`);
                            moveBtn.innerHTML = '⇄ Move';
                            cardHeader.appendChild(moveBtn);

                            const statusPill = document.createElement('span');
                            statusPill.className = 'cnm-task-status-pill';
                            statusPill.setAttribute('data-block-id', blk.id);
                            statusPill.style.color = checkColor;
                            statusPill.textContent = checkSymbol;
                            cardHeader.appendChild(statusPill);

                            if (blk.review_item_uid) {
                                const revBadge = document.createElement('span');
                                revBadge.className = 'cnm-task-review-badge';
                                revBadge.textContent = '🔁 Review';
                                revBadge.title = 'Linked to Review Queue concept';
                                cardHeader.appendChild(revBadge);
                            }

                            if (blk.is_autopsy_task || blk.autopsy_entry_uid) {
                                const autBadge = document.createElement('span');
                                autBadge.className = 'cnm-task-autopsy-badge';
                                autBadge.style.cssText = 'font-size: 9px; font-weight: 800; background: rgba(168,85,247,0.2); color: #C084FC; border: 1px solid rgba(168,85,247,0.4); padding: 1px 5px; border-radius: 4px;';
                                autBadge.textContent = '🔍 Autopsy';
                                autBadge.title = 'Mock Autopsy corrective task: completing records Corrective task completed (not mistake resolved)';
                                cardHeader.appendChild(autBadge);
                            }

                            card.appendChild(cardHeader);

                            const titleDiv = document.createElement('div');
                            titleDiv.className = 'cnm-task-title';
                            titleDiv.textContent = blk.chapter || blk.subject || '';
                            card.appendChild(titleDiv);

                            const metaDiv = document.createElement('div');
                            metaDiv.className = 'cnm-task-meta';

                            const typeSpan = document.createElement('span');
                            typeSpan.textContent = blk.task_type || 'Study';
                            metaDiv.appendChild(typeSpan);

                            const durSpan = document.createElement('span');
                            durSpan.textContent = (blk.duration || 60) + 'm';
                            metaDiv.appendChild(durSpan);

                            card.appendChild(metaDiv);

                            if ((blk.is_autopsy_task || blk.autopsy_entry_uid) && (blk.is_completed || blk.status === 'Completed')) {
                                const compLabel = document.createElement('div');
                                compLabel.style.cssText = 'font-size: 9.5px; font-weight: 700; color: #10B981; margin-top: 4px; display: flex; align-items: center; gap: 3px;';
                                compLabel.innerHTML = '<span>✓</span> Corrective task completed';
                                compLabel.title = 'Completing this task records Corrective task completed, not mistake resolved';
                                card.appendChild(compLabel);
                            }

                            if (blk.review_item_uid && (blk.is_completed || blk.status === 'Completed')) {
                                const recallActionBtn = document.createElement('button');
                                recallActionBtn.type = 'button';
                                recallActionBtn.className = 'cnm-btn-record-recall';
                                recallActionBtn.style.cssText = 'background: rgba(16,185,129,0.15); color: #34D399; border: 1px solid rgba(16,185,129,0.35); font-size: 9.5px; font-weight: 800; padding: 3px 6px; border-radius: 4px; cursor: pointer; margin-top: 4px; width: 100%; text-align: center;';
                                recallActionBtn.textContent = '⚡ Record Recall Result';
                                recallActionBtn.addEventListener('click', (ev) => {
                                    ev.stopPropagation();
                                    openReviewRecallModalByUid(blk.review_item_uid);
                                });
                                card.appendChild(recallActionBtn);
                            }

                            // Card Drag Event Listeners
                            card.addEventListener('dragstart', (e) => {
                                isCardDragging = true;
                                window._cnmActiveDragBlock = {
                                    blockId: blk.id,
                                    fromDate: dStr,
                                    fromSlot: slotKey
                                };
                                try {
                                    if (e.dataTransfer) {
                                        e.dataTransfer.setData('text/plain', JSON.stringify(window._cnmActiveDragBlock));
                                        e.dataTransfer.effectAllowed = 'move';
                                    }
                                } catch (err) {}

                                card.classList.add('is-dragging');
                                document.querySelectorAll('.planner-cell').forEach(c => c.classList.add('cnm-drop-target-active'));
                            });

                            card.addEventListener('dragend', () => {
                                card.classList.remove('is-dragging');
                                document.querySelectorAll('.planner-cell').forEach(c => c.classList.remove('cnm-drop-target-active', 'drag-hover'));
                                window._cnmActiveDragBlock = null;
                                setTimeout(() => {
                                    isCardDragging = false;
                                }, 100);
                            });

                            // Click interactions
                            card.addEventListener('click', (e) => {
                                if (isCardDragging) {
                                    e.stopPropagation();
                                    return;
                                }

                                const clickedMove = e.target.closest('.cnm-task-move-btn');
                                if (clickedMove) {
                                    e.stopPropagation();
                                    openMoveTaskModal(blk.id, dStr, blk.chapter || blk.subject);
                                    return;
                                }

                                const pill = e.target.closest('.cnm-task-status-pill');
                                const bId = card.getAttribute('data-block-id');
                                const bDate = card.getAttribute('data-date');

                                if (pill) {
                                    e.stopPropagation();
                                    toggleBlockStatus(bId, bDate);
                                } else {
                                    openEditModal(bId, bDate);
                                }
                            });

                            cellEl.appendChild(card);
                        });
                    }
                }
            });
        }

        calculatePlannerAnalytics(browsingDateStr);
        generatePlannerIntelligence(browsingDateStr);
    }

    function showConflictBanner(conflictData) {
        let banner = document.getElementById('cnm-planner-conflict-banner');
        if (!banner) {
            banner = document.createElement('div');
            banner.id = 'cnm-planner-conflict-banner';
            banner.style.cssText = 'position:fixed;top:20px;left:50%;transform:translateX(-50%);z-index:99999;background:#b91c1c;color:#fff;padding:12px 20px;border-radius:8px;box-shadow:0 10px 25px rgba(0,0,0,0.5);font-size:14px;font-family:inherit;display:flex;align-items:center;gap:14px;';
            document.body.appendChild(banner);
        }
        banner.innerHTML = `<span>⚠️ <strong>Plan conflict detected:</strong> A newer plan was published. Unsaved edits preserved in local recovery.</span>
            <button onclick="location.reload()" class="cnm-s-bg-surface-card cnm-u-text-error cnm-s-b-none cnm-s-p-5px-12px cnm-s-rad-4px cnm-u-cursor-pointer cnm-s-fw-bold cnm-s-fs-12px">Reload Plan</button>
            <button onclick="this.parentElement.remove()" class="cnm-s-bg-transparent cnm-s-c-white cnm-s-b-none cnm-u-cursor-pointer cnm-s-fs-16px">✕</button>`;
    }

    function savePlannerState(previousPlannerMap) {
        if (Array.isArray(allPlannerMap)) allPlannerMap = {};

        showSavingIndicator();

        const payloadData = {
            schemaVersion: 1,
            planner: allPlannerMap,
            revision: currentPlannerRevision,
            expected_revision: currentPlannerRevision,
            updated_at: new Date().toISOString()
        };

        const nonce = (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : (ppBoot.restNonce || '');

        return fetch('/wp-json/cnm-dashboard/v1/tools/state', {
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
                        localStorage.setItem('cnm_planner_conflict_recovery_' + studentId, JSON.stringify({
                            saved_at: new Date().toISOString(),
                            expected_revision: currentPlannerRevision,
                            server_revision: conflictData.current_revision,
                            planner: allPlannerMap
                        }));
                    } catch(e) {}
                    showConflictBanner(conflictData);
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

            // Confirmed successful persistence:
            if (toolManager && typeof toolManager.showSavedIndicator === 'function') {
                toolManager.showSavedIndicator();
            } else {
                let indicator = document.getElementById('cnm-saved-toast');
                if (indicator) {
                    indicator.textContent = 'Saved ✓';
                    indicator.style.background = 'rgba(16, 185, 129, 0.9)';
                    indicator.style.color = '#fff';
                    setTimeout(() => { indicator.style.opacity = '0'; }, 1200);
                }
            }
            const banner = document.getElementById('cnm-restored-banner');
            if (banner) banner.remove();

            window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                detail: {
                    planner: allPlannerMap,
                    revision: currentPlannerRevision,
                    next_best_action: (saveRes && saveRes.next_best_action) ? saveRes.next_best_action : null
                }
            }));

            fetch('/wp-json/cnm-dashboard/v2/refocus/priority', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': nonce
                },
                body: JSON.stringify({})
            }).then(r => r.ok ? r.json() : null).then(res => {
                if (res && res.success) {
                    window.cnmLatestRecommendations = res.recommendations;
                    window.cnmHasBcCandidates = res.has_bc_candidates;
                    if (typeof window.renderCnmAiRecommendations === 'function') {
                        window.renderCnmAiRecommendations(res.recommendations, res.has_bc_candidates);
                    }
                }
            }).catch(err => console.warn('[Power Planner Priority Sync]', err));

            return { success: true, saveRes: saveRes };
        })
        .catch(err => {
            console.error('[Power Planner Sync Error]', err);
            const indicator = document.getElementById('cnm-saved-toast');
            if (indicator) indicator.style.opacity = '0';

            if (err.isConflict) {
                return { success: false, conflict: true, error: err };
            }

            const isNetworkError = (err.message && (
                err.message.includes('Failed to fetch') ||
                err.message.includes('NetworkError') ||
                err.message.includes('net::ERR_')
            ));

            if (isNetworkError) {
                if (toolManager) {
                    toolManager._enqueueOffline('/state', 'POST', {
                        tool_type: 'power_planner',
                        tool_key: 'default',
                        student_id: studentId,
                        data: payloadData,
                        expected_revision: currentPlannerRevision,
                        status: 'active',
                        progress: 0
                    });
                    toolManager.showRestoredBanner('Offline Mode: Server unreachable. Unsynced changes saved locally and will sync when connection returns.');
                }
                window.dispatchEvent(new CustomEvent('cnm:planner-updated', {
                    detail: {
                        planner: allPlannerMap,
                        revision: currentPlannerRevision,
                        next_best_action: null
                    }
                }));
                return { success: false, error: err, isNetworkError: true };
            } else {
                if (previousPlannerMap) {
                    allPlannerMap = previousPlannerMap;
                    renderPlannerTable();
                }
                if (window.CNMUI) window.CNMUI.toast('Failed to save study task: ' + (err.message || 'Please try again.'), 'error');
                return { success: false, error: err, isNetworkError: false };
            }
        });
    }

    async function moveTask(blockId, fromDateStr, toDateStr, toDay, toSlot) {
        if (isMovingTask) {
            console.warn('[moveTask] A move request is already in progress');
            return;
        }

        // 1. Dropping into the original cell is a no-op
        if (fromDateStr === toDateStr) {
            const currentBlocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
            const existingBlock = currentBlocks.find(b => b.id === blockId);
            if (existingBlock && existingBlock.slot === toSlot) {
                return;
            }
        }

        // 2. Find existing task
        const fromBlocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
        const blockIndex = fromBlocks.findIndex(b => b.id === blockId);
        if (blockIndex === -1) {
            console.error('[moveTask] Task not found:', blockId, fromDateStr);
            return;
        }

        const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        const resolvedDay = toDay || days[parseIsoDate(toDateStr).getDay()];

        // Move the existing task; never copy or regenerate its ID.
        // Preserve subject, chapter, task type, duration, priority, completion status, notes and any additional stored fields.
        const taskToMove = { ...fromBlocks[blockIndex] };
        taskToMove.day = resolvedDay;
        taskToMove.slot = toSlot;

        // Save previous snapshot for rollback on failure
        const prev = JSON.parse(JSON.stringify(allPlannerMap));

        // Mutate in-memory store
        fromBlocks.splice(blockIndex, 1);

        if (!allPlannerMap[toDateStr]) {
            allPlannerMap[toDateStr] = { blocks: [] };
        }
        if (!Array.isArray(allPlannerMap[toDateStr].blocks)) {
            allPlannerMap[toDateStr].blocks = [];
        }
        allPlannerMap[toDateStr].blocks.push(taskToMove);

        // Optimistic UI update
        renderPlannerTable();

        // Persist via existing authenticated save path
        isMovingTask = true;
        showSavingIndicator();

        try {
            const result = await savePlannerState(prev);
            if (result && result.success === false && !result.isNetworkError) {
                console.warn('[moveTask] Save failed and was rolled back');
            }
        } catch (err) {
            console.error('[moveTask] Unexpected exception:', err);
            allPlannerMap = prev;
            renderPlannerTable();
            if (window.CNMUI) window.CNMUI.toast('Failed to save study task: ' + (err.message || 'Unknown error'), 'error');
        } finally {
            isMovingTask = false;
        }
    }

    function openMoveTaskModal(blockId, fromDateStr, chapterName) {
        const modal = document.getElementById('moveTaskModal');
        if (!modal) return;

        const idInput = document.getElementById('moveTaskId');
        const fromDateInput = document.getElementById('moveTaskFromDate');
        const titleEl = document.getElementById('moveTaskChapterName');
        const daySelect = document.getElementById('moveTaskDestinationDay');
        const slotSelect = document.getElementById('moveTaskDestinationSlot');

        if (idInput) idInput.value = blockId;
        if (fromDateInput) fromDateInput.value = fromDateStr;
        if (titleEl) titleEl.textContent = chapterName || 'Focus Task';

        // Find current block to pre-select current slot
        const blocks = (allPlannerMap[fromDateStr] && allPlannerMap[fromDateStr].blocks) ? allPlannerMap[fromDateStr].blocks : [];
        const blk = blocks.find(b => b.id === blockId);
        const currentSlot = blk ? blk.slot : 'Morning';

        // Populate destination days for currently displayed week
        if (daySelect) {
            daySelect.textContent = '';
            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            const currD = new Date(browsingDate);
            const dayOfWeek = (currD.getDay() + 6) % 7;
            const mondayD = new Date(currD);
            mondayD.setDate(currD.getDate() - dayOfWeek);

            for (let i = 0; i < 7; i++) {
                const checkD = new Date(mondayD);
                checkD.setDate(mondayD.getDate() + i);
                const dStr = formatIsoDate(checkD);
                const dDayName = days[checkD.getDay()];
                const dDisplay = formatDisplayDate(checkD);

                const opt = document.createElement('option');
                opt.value = dDayName;
                opt.setAttribute('data-date', dStr);
                opt.textContent = `${dDisplay}${dStr === fromDateStr ? ' (Current)' : ''}`;
                if (dStr === fromDateStr) {
                    opt.selected = true;
                }
                daySelect.appendChild(opt);
            }
        }

        if (slotSelect && currentSlot) {
            slotSelect.value = currentSlot;
        }

        modal.style.display = 'flex';
    }

    function closeMoveTaskModal() {
        const modal = document.getElementById('moveTaskModal');
        if (modal) modal.style.display = 'none';
    }

    const closeMoveBtn = document.getElementById('closeMoveTaskModalBtn');
    const cancelMoveBtn = document.getElementById('cancelMoveTaskModalBtn');
    const confirmMoveBtn = document.getElementById('confirmMoveTaskBtn');
    const moveModalBackdrop = document.getElementById('moveTaskModal');

    if (closeMoveBtn) closeMoveBtn.addEventListener('click', closeMoveTaskModal);
    if (cancelMoveBtn) cancelMoveBtn.addEventListener('click', closeMoveTaskModal);
    if (moveModalBackdrop) {
        moveModalBackdrop.addEventListener('click', (e) => {
            if (e.target === moveModalBackdrop) {
                closeMoveTaskModal();
            }
        });
    }

    if (confirmMoveBtn) {
        confirmMoveBtn.addEventListener('click', () => {
            const blockId = document.getElementById('moveTaskId').value;
            const fromDateStr = document.getElementById('moveTaskFromDate').value;
            const daySelect = document.getElementById('moveTaskDestinationDay');
            const slotSelect = document.getElementById('moveTaskDestinationSlot');

            if (!blockId || !fromDateStr || !daySelect || !slotSelect) {
                closeMoveTaskModal();
                return;
            }

            const selectedOpt = daySelect.options[daySelect.selectedIndex];
            const toDateStr = selectedOpt ? selectedOpt.getAttribute('data-date') : fromDateStr;
            const toDay = daySelect.value;
            const toSlot = slotSelect.value;

            closeMoveTaskModal();
            moveTask(blockId, fromDateStr, toDateStr, toDay, toSlot);
        });
    }

    window.addEventListener('cnm:planner-updated', (e) => {
        if (e.detail && e.detail.planner) {
            allPlannerMap = e.detail.planner;
            if (Array.isArray(allPlannerMap)) allPlannerMap = {};
            if (typeof e.detail.revision !== 'undefined') {
                currentPlannerRevision = e.detail.revision;
            }
            renderPlannerTable();
        }
    });

    window.addEventListener('cnm:page:changed', (e) => {
        if (e.detail && (e.detail.targetId === 'refocus-power-planner' || e.detail.targetId === 'power-planner')) {
            // Fresh view check: ensure browsingDate aligns with today if first opening or date rolled over
            renderPlannerTable();
        }
    });

    // Check periodically for midnight date roll-over (Asia/Kolkata)
    setInterval(() => {
        const todayIso = getCnmKolkataNow().isoDate;
        const currentTitleDate = document.getElementById('selectedDateTitle');
        if (isToday(browsingDate)) {
            renderPlannerTable();
        }
    }, 60000);

    function toggleBlockStatus(blockId, dateStr) {
        if (!allPlannerMap[dateStr]) return;

        const blocks = allPlannerMap[dateStr].blocks || [];
        const idx = blocks.findIndex(b => b.id === blockId);
        if (idx !== -1) {
            const prev = JSON.parse(JSON.stringify(allPlannerMap));
            const currentStatus = blocks[idx].status || 'Not Started';
            if (currentStatus === 'Not Started') {
                blocks[idx].status = 'In Progress';
                blocks[idx].is_completed = false;
            } else if (currentStatus === 'In Progress') {
                blocks[idx].status = 'Completed';
                blocks[idx].is_completed = true;
            } else {
                blocks[idx].status = 'Not Started';
                blocks[idx].is_completed = false;
            }

            renderPlannerTable();
            savePlannerState(prev);
        }
    }

    // Navigation Events (Moves viewed week/day, does NOT mutate actual today)
    const prevDayBtn = document.getElementById('prevDayBtn');
    const nextDayBtn = document.getElementById('nextDayBtn');

    if (prevDayBtn) {
        prevDayBtn.addEventListener('click', () => {
            browsingDate.setDate(browsingDate.getDate() - 1);
            renderPlannerTable();
        });
    }

    if (nextDayBtn) {
        nextDayBtn.addEventListener('click', () => {
            browsingDate.setDate(browsingDate.getDate() + 1);
            renderPlannerTable();
        });
    }

    // Modal Controls
    const addBlockModal = document.getElementById('addBlockModal');
    const openAddBtn = document.getElementById('openAddBlockModalBtn');
    const closeAddBtn = document.getElementById('closeBlockModalBtn');
    const cancelAddBtn = document.getElementById('cancelBlockModalBtn');
    const deleteBlockBtn = document.getElementById('deleteBlockBtn');
    const blockForm = document.getElementById('studyBlockForm');
    const modalTitle = document.getElementById('modalTitle');

    function openModalForCreate(defaults = null) {
        if (modalTitle) modalTitle.textContent = '⚡ Add Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';

        const kNow = getCnmKolkataNow();
        let targetDay = (defaults && defaults.day) ? defaults.day : kNow.dayName;
        let targetSlot = (defaults && defaults.slot) ? defaults.slot : getCurrentTimeSlot(kNow.hour, kNow.minute);
        let targetDateStr = (defaults && defaults.dateStr) ? defaults.dateStr : kNow.isoDate;

        if (!defaults && kNow.hour >= 22 && targetSlot === 'Morning') {
            const tomorrowD = parseIsoDate(kNow.isoDate);
            tomorrowD.setDate(tomorrowD.getDate() + 1);
            targetDateStr = formatIsoDate(tomorrowD);
            const days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            targetDay = days[tomorrowD.getDay()];
        }

        document.getElementById('editingBlockDate').value = targetDateStr;
        document.getElementById('blockDay').value = targetDay;
        document.getElementById('blockSlot').value = targetSlot;

        if (defaults && defaults.chapter) {
            if (defaults.subject) document.getElementById('blockSubject').value = defaults.subject;
            populateChapterDropdown();
            document.getElementById('blockChapter').value = defaults.chapter;
        } else {
            populateChapterDropdown();
        }

        if (addBlockModal) addBlockModal.style.display = 'flex';
    }

    function openEditModal(blockId, dateStr) {
        const blocks = (allPlannerMap[dateStr] && allPlannerMap[dateStr].blocks) ? allPlannerMap[dateStr].blocks : [];
        const block = blocks.find(b => b.id === blockId);
        if (!block) return;

        if (modalTitle) modalTitle.textContent = '✏️ Edit Focus Task';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'inline-block';

        document.getElementById('editingBlockId').value = block.id;
        document.getElementById('editingBlockDate').value = dateStr;
        document.getElementById('blockDay').value = block.day || 'Monday';
        document.getElementById('blockSlot').value = block.slot || 'Morning';
        document.getElementById('blockSubject').value = block.subject || 'Physics';

        populateChapterDropdown();
        if (block.chapter) {
            const chapSelect = document.getElementById('blockChapter');
            let found = false;
            for (let opt of chapSelect.options) {
                if (opt.value === block.chapter || opt.textContent === block.chapter) {
                    chapSelect.value = opt.value;
                    found = true;
                    break;
                }
            }
            if (!found) {
                for (let opt of chapSelect.options) {
                    if (opt.value && (opt.value.includes(block.chapter) || block.chapter.includes(opt.value))) {
                        chapSelect.value = opt.value;
                        found = true;
                        break;
                    }
                }
            }
            if (!found) {
                const customOpt = document.createElement('option');
                customOpt.value = block.chapter;
                customOpt.textContent = block.chapter;
                customOpt.selected = true;
                chapSelect.appendChild(customOpt);
            }
        } else {
            document.getElementById('blockChapter').value = '';
        }
        document.getElementById('blockTaskType').value = block.task_type || 'Theory';
        document.getElementById('blockDuration').value = block.duration || 60;
        document.getElementById('blockPriority').value = block.priority || 'Medium';
        document.getElementById('blockStatus').value = block.status || (block.is_completed ? 'Completed' : 'Not Started');
        document.getElementById('blockNotes').value = block.notes || '';

        if (addBlockModal) addBlockModal.style.display = 'flex';
    }

    function closeModal() {
        if (addBlockModal) addBlockModal.style.display = 'none';
        if (blockForm) blockForm.reset();
        document.getElementById('editingBlockId').value = '';
        document.getElementById('editingBlockDate').value = '';
        if (deleteBlockBtn) deleteBlockBtn.style.display = 'none';
    }

    if (openAddBtn) openAddBtn.addEventListener('click', () => openModalForCreate());
    if (closeAddBtn) closeAddBtn.addEventListener('click', closeModal);
    if (cancelAddBtn) cancelAddBtn.addEventListener('click', closeModal);

    if (deleteBlockBtn) {
        deleteBlockBtn.addEventListener('click', () => {
            const editingId = document.getElementById('editingBlockId').value;
            if (!editingId) return;

            const prev = JSON.parse(JSON.stringify(allPlannerMap));
            Object.keys(allPlannerMap).forEach(dKey => {
                if (allPlannerMap[dKey] && Array.isArray(allPlannerMap[dKey].blocks)) {
                    allPlannerMap[dKey].blocks = allPlannerMap[dKey].blocks.filter(b => b.id !== editingId);
                }
            });

            closeModal();
            renderPlannerTable();
            savePlannerState(prev);
        });
    }

    if (blockForm) {
        blockForm.addEventListener('submit', (e) => {
            e.preventDefault();

            const editingId = document.getElementById('editingBlockId').value;
            const dayName = document.getElementById('blockDay').value;
            const slot = document.getElementById('blockSlot').value;
            const subject = document.getElementById('blockSubject').value;
            const chapter = document.getElementById('blockChapter').value || (subject + ' Study');
            const task_type = document.getElementById('blockTaskType').value;
            const duration = parseInt(document.getElementById('blockDuration').value, 10);
            const priority = document.getElementById('blockPriority').value;
            const status = document.getElementById('blockStatus').value;
            const notes = document.getElementById('blockNotes').value;

            const dayNamesMap = { 'Monday': 0, 'Tuesday': 1, 'Wednesday': 2, 'Thursday': 3, 'Friday': 4, 'Saturday': 5, 'Sunday': 6 };
            const refDateStr = document.getElementById('editingBlockDate').value || formatIsoDate(browsingDate);
            const refD = parseIsoDate(refDateStr);
            const refDayOfWeek = (refD.getDay() + 6) % 7;
            const mondayD = new Date(refD);
            mondayD.setDate(refD.getDate() - refDayOfWeek);

            const targetDayOffset = dayNamesMap[dayName] !== undefined ? dayNamesMap[dayName] : refDayOfWeek;
            const targetD = new Date(mondayD);
            targetD.setDate(mondayD.getDate() + targetDayOffset);
            const dateStr = formatIsoDate(targetD);

            const isCompleted = (status === 'Completed');
            const prev = JSON.parse(JSON.stringify(allPlannerMap));

            if (!allPlannerMap[dateStr]) allPlannerMap[dateStr] = { blocks: [] };

            if (editingId) {
                // If editing and day might have changed, remove from old dates first
                Object.keys(allPlannerMap).forEach(dKey => {
                    if (allPlannerMap[dKey] && Array.isArray(allPlannerMap[dKey].blocks)) {
                        allPlannerMap[dKey].blocks = allPlannerMap[dKey].blocks.filter(b => b.id !== editingId);
                    }
                });
                const updatedBlock = {
                    id: editingId,
                    day: dayName,
                    slot,
                    subject,
                    chapter,
                    task_type,
                    duration,
                    priority,
                    status,
                    is_completed: isCompleted,
                    notes
                };
                allPlannerMap[dateStr].blocks.push(updatedBlock);
            } else {
                const newBlock = {
                    id: 'blk_' + Date.now(),
                    day: dayName,
                    slot,
                    subject,
                    chapter,
                    task_type,
                    duration,
                    priority,
                    status,
                    is_completed: isCompleted,
                    notes
                };
                allPlannerMap[dateStr].blocks.push(newBlock);
            }

            closeModal();
            renderPlannerTable();
            savePlannerState(prev);
        });
    }

    function escapeHtmlStr(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Dynamic AI Recommendations Renderer
    window.renderCnmAiRecommendations = function(recs, hasBcCandidates) {
        const container = document.getElementById('aiRecContainer');
        if (!container) return;

        const isBc = (typeof hasBcCandidates !== 'undefined') ? hasBcCandidates : (window.cnmHasBcCandidates || false);

        if (!Array.isArray(recs) || recs.length === 0) {
            const emptyMsg = isBc
                ? "🎯 All current high-priority chapters have been allocated to this week's planner."
                : "🎯 You're currently in maintenance mode. No high-priority B/C chapters require immediate planner allocation.";
            container.innerHTML = `
                <div class="cnm-s-fs-12px cnm-s-c-text-secondary cnm-u-text-center cnm-s-p-14px-10px cnm-s-bg-rgba-0-0-0-0p25 cnm-s-rad-8px cnm-s-b-1px-dashed-rgba-255-255-255-0p1">
                    ${emptyMsg}
                </div>
            `;
            return;
        }

        let html = '';
        recs.forEach((rec, rIdx) => {
            let rBadgeColor = '#f43f5e';
            if (rec.priority_level === 'HIGH') rBadgeColor = '#f59e0b';
            if (rec.priority_level === 'MEDIUM') rBadgeColor = '#3b82f6';
            if (rec.priority_level === 'LOW') rBadgeColor = '#64748b';
            if (rec.priority_level === 'MAINTENANCE') rBadgeColor = '#10b981';

            const pScore = parseFloat(rec.priority_score) || 0;
            const numBlocks = parseInt(rec.recommended_blocks) || 1;
            const blockLabel = numBlocks > 1 ? 'Focus Blocks' : 'Focus Block';

            html += `
                <div class="cnm-rec-item cnm-s-bg-rgba-0-0-0-0p35 cnm-s-b-1px-solid-rgba-255-255-255-0p08 cnm-s-rad-10px cnm-s-p-12px cnm-u-flex cnm-u-flex-col cnm-s-g-6px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2">
                        <div>
                            <div class="cnm-s-fs-12p5px cnm-s-fw-800 cnm-s-c-white cnm-s-lh-1p3">
                                ${rIdx + 1}. ${escapeHtmlStr(rec.chapter)}
                            </div>
                            <div class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-s-mt-2px">
                                ${escapeHtmlStr(rec.subject)} • ${escapeHtmlStr(rec.class_level)} • Grade ${escapeHtmlStr(rec.grade)} • ${escapeHtmlStr(rec.weightage_label)} • Score ${pScore.toFixed(2)}
                            </div>
                        </div>
                        <span style="font-size: 9.5px; font-weight: 800; padding: 2px 7px; border-radius: 4px; background: rgba(0,0,0,0.4); color: ${rBadgeColor}; border: 1px solid ${rBadgeColor}; white-space: nowrap;">
                            ${escapeHtmlStr(rec.priority_level)}
                        </span>
                    </div>

                    <div style="font-size: 11px; color: #d1d5db; line-height: 1.4; font-style: italic; background: rgba(255,255,255,0.03); padding: 6px 8px; border-radius: 6px; border-left: 2px solid ${rBadgeColor};">
                        "${escapeHtmlStr(rec.reason)}"
                    </div>

                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mt-2px">
                        <span class="cnm-s-fs-10p5px cnm-s-c-text-muted">
                            Rec: ${numBlocks} ${blockLabel}
                        </span>
                        <button type="button" class="cnm-btn-schedule-block cnm-s-bg-rgba-212-175-55-0p15 cnm-s-b-1px-solid-primary-gold cnm-s-c-primary-gold cnm-s-fs-10p5px cnm-u-font-bold cnm-s-p-4px-10px cnm-s-rad-6px cnm-u-cursor-pointer cnm-s-tr-all-0p2s-ease" 
                                data-chap-name="${escapeHtmlStr(rec.chapter)}"
                                data-subject="${escapeHtmlStr(rec.subject)}"
                                data-class="${escapeHtmlStr(rec.class_level)}"
                               >
                            + Schedule Block
                        </button>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;

        // Re-attach handlers for + Schedule Block buttons
        container.querySelectorAll('.cnm-btn-schedule-block').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();

                const chapName = btn.getAttribute('data-chap-name');
                const subj = btn.getAttribute('data-subject');

                openModalForCreate({
                    subject: subj,
                    chapter: chapName
                });
            });
        });
    };

    // Attach handlers for AI Recommended Focus "+ Schedule Block" buttons
    wrapper.querySelectorAll('.cnm-btn-schedule-block').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();

            const chapName = btn.getAttribute('data-chap-name');
            const subj = btn.getAttribute('data-subject');

            openModalForCreate({
                subject: subj,
                chapter: chapName
            });
        });
    });

    // =========================================================================
    // REVIEW QUEUE JAVASCRIPT CONTROLLER (ACTIVE RECALL & SPACING)
    // =========================================================================
    const rqRestNonce = (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : (ppBoot.restNonce || '');
    const RQ_INTERVALS = [1, 3, 7, 14, 30];
    let rqState = {
        items: [],
        overdue: [],
        today: [],
        upcoming: [],
        future: [],
        archived: [],
        counts: { overdue: 0, today: 0, upcoming: 0, total_active: 0, archived: 0 }
    };
    let rqActiveTab = 'all';

    // 1. Collapse / Expand toggle
    const rqToggleBtn = document.getElementById('cnmRqToggleBtn');
    const rqToggleHeader = document.getElementById('cnmRqToggleHeader');
    const rqBody = document.getElementById('cnmRqBody');

    if (rqToggleHeader && rqBody && rqToggleBtn) {
        rqToggleHeader.addEventListener('click', (e) => {
            if (e.target.closest('button') && e.target.closest('button').id !== 'cnmRqToggleBtn') {
                return;
            }
            const isCollapsed = rqBody.style.display === 'none';
            rqBody.style.display = isCollapsed ? 'block' : 'none';
            rqToggleBtn.textContent = isCollapsed ? '▾' : '▸';
        });
    }

    // 2. Tab Filter Switching
    const rqTabBtns = wrapper.querySelectorAll('.cnm-rq-tab-btn');
    rqTabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            rqTabBtns.forEach(b => {
                b.classList.remove('active');
                b.style.background = 'rgba(255,255,255,0.05)';
                b.style.color = b.getAttribute('data-tab') === 'archived' ? 'var(--text-muted)' : '#E5E7EB';
                b.style.borderColor = 'rgba(255,255,255,0.1)';
                b.style.fontWeight = '700';
            });
            btn.classList.add('active');
            btn.style.background = 'rgba(212, 175, 55, 0.2)';
            btn.style.color = 'var(--primary-gold)';
            btn.style.borderColor = 'rgba(212, 175, 55, 0.4)';
            btn.style.fontWeight = '800';

            rqActiveTab = btn.getAttribute('data-tab');
            renderReviewQueue();
        });
    });

    // 3. Fetch Items from REST API
    async function fetchReviewQueue() {
        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                headers: {
                    'X-WP-Nonce': rqRestNonce,
                    'Accept': 'application/json'
                }
            });
            if (!resp.ok) {
                console.warn('[ReviewQueue] Error loading items:', resp.status);
                return;
            }
            const res = await resp.json();
            if (res && res.success) {
                const data = res.data || res;
                rqState = data;
                if (!rqState.items || !Array.isArray(rqState.items)) {
                    rqState.items = [
                        ...(rqState.overdue || []),
                        ...(rqState.today || []),
                        ...(rqState.upcoming || []),
                        ...(rqState.future || []),
                        ...(rqState.archived || [])
                    ];
                }
                updateReviewQueueBadges();
                renderReviewQueue();

                // Check URL parameter for auto-opening review recall
                const urlParams = new URLSearchParams(window.location.search);
                const reviewItemUid = urlParams.get('review_item_uid');
                if (reviewItemUid) {
                    window.openReviewRecallModalByUid(reviewItemUid);
                }
            }
        } catch (err) {
            console.error('[ReviewQueue] Fetch error:', err);
        }
    }
    window.cnmFetchReviewQueue = fetchReviewQueue;

    // 4. Update Header Badges & Tab Counters
    function updateReviewQueueBadges() {
        const counts = rqState.counts || { overdue: 0, today: 0, upcoming: 0, total_active: 0, archived: 0 };
        
        const bOverdue = document.getElementById('rqBadgeOverdue');
        const cOverdue = document.getElementById('rqCountOverdue');
        const tOverdue = document.getElementById('rqTabCountOverdue');
        if (cOverdue) cOverdue.textContent = counts.overdue;
        if (tOverdue) tOverdue.textContent = counts.overdue;
        if (bOverdue) bOverdue.style.display = counts.overdue > 0 ? 'inline-block' : 'none';

        const bToday = document.getElementById('rqBadgeToday');
        const cToday = document.getElementById('rqCountToday');
        const tToday = document.getElementById('rqTabCountToday');
        if (cToday) cToday.textContent = counts.today;
        if (tToday) tToday.textContent = counts.today;
        if (bToday) bToday.style.display = counts.today > 0 ? 'inline-block' : 'none';

        const cUpcoming = document.getElementById('rqCountUpcoming');
        const tUpcoming = document.getElementById('rqTabCountUpcoming');
        if (cUpcoming) cUpcoming.textContent = counts.upcoming;
        if (tUpcoming) tUpcoming.textContent = counts.upcoming;

        const cArchived = document.getElementById('rqCountArchived');
        if (cArchived) cArchived.textContent = counts.archived;
    }

    // 5. Render Items List
    function renderReviewQueue() {
        const container = document.getElementById('cnmRqItemsContainer');
        if (!container) return;

        let filtered = [];
        if (rqActiveTab === 'all') {
            filtered = (rqState.items || []).filter(it => !it.is_archived);
        } else if (rqActiveTab === 'overdue') {
            filtered = (rqState.items || []).filter(it => it.is_overdue && !it.is_archived);
        } else if (rqActiveTab === 'today') {
            filtered = (rqState.items || []).filter(it => it.is_today && !it.is_archived);
        } else if (rqActiveTab === 'upcoming') {
            filtered = (rqState.items || []).filter(it => it.is_upcoming_7d && !it.is_archived);
        } else if (rqActiveTab === 'archived') {
            filtered = (rqState.items || []).filter(it => !!it.is_archived);
        }

        if (filtered.length === 0) {
            let emptyMsg = 'No review items in this view. Click "+ Add Review Item" to start tracking spaced retrieval.';
            if (rqActiveTab === 'overdue') emptyMsg = '🎉 No overdue concepts! All scheduled reviews are up to date.';
            if (rqActiveTab === 'today') emptyMsg = '☕ No concepts due for review today. Great pacing!';
            if (rqActiveTab === 'upcoming') emptyMsg = 'No reviews scheduled in the next 7 days.';
            if (rqActiveTab === 'archived') emptyMsg = 'No archived concepts. Active concepts can be archived when fully mastered.';

            container.innerHTML = `
                <div class="cnm-u-text-center cnm-s-p-28px-16px cnm-s-bg-rgba-0-0-0-0p2 cnm-s-rad-8px cnm-s-b-1px-dashed-rgba-255-255-255-0p1 cnm-s-c-text-muted cnm-s-fs-12p5px">
                    ${emptyMsg}
                </div>
            `;
            return;
        }

        let html = '';
        filtered.forEach(it => {
            let subjColor = '#3B82F6';
            if (it.subject === 'Chemistry') subjColor = '#10B981';
            if (it.subject === 'Mathematics' || it.subject === 'Biology') subjColor = '#8B5CF6';

            // Recall Result formatting (Student-reported)
            const recallOutcome = it.latest_recall_result || it.last_recall_result;
            let recallBadgeHtml = '<span class="cnm-s-fs-11px cnm-s-c-text-muted">⚪ Not yet reviewed</span>';
            if (recallOutcome === 'recalled_independently') {
                recallBadgeHtml = '<span class="cnm-s-fs-10p5px cnm-s-fw-800 cnm-u-text-success cnm-s-bg-rgba-16-185-129-0p15 cnm-s-b-1px-solid-rgba-16-185-129-0p3 cnm-s-p-2px-7px cnm-s-rad-4px">✅ Recalled Independently</span>';
            } else if (recallOutcome === 'partly_recalled') {
                recallBadgeHtml = '<span class="cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-c-amber-bright cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-p-2px-7px cnm-s-rad-4px">⚠️ Partly Recalled</span>';
            } else if (recallOutcome === 'could_not_recall') {
                recallBadgeHtml = '<span class="cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-c-error-text cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-s-p-2px-7px cnm-s-rad-4px">❌ Could Not Recall</span>';
            }

            // Relative date badge
            let dateBadge = '';
            if (it.is_archived) {
                dateBadge = '<span class="cnm-s-fs-10p5px cnm-s-c-text-muted cnm-s-bg-rgba-255-255-255-0p06 cnm-s-p-2px-7px cnm-s-rad-4px">Archived</span>';
            } else if (it.is_overdue) {
                dateBadge = `<span class="cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-c-error-text cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p35 cnm-s-p-2px-7px cnm-s-rad-4px">⚠️ Overdue (${escapeHtmlStr(it.relative_label)})</span>`;
            } else if (it.is_today) {
                dateBadge = '<span class="cnm-s-fs-10p5px cnm-s-fw-800 cnm-s-c-amber-bright cnm-s-bg-rgba-212-175-55-0p15 cnm-s-b-1px-solid-rgba-212-175-55-0p4 cnm-s-p-2px-7px cnm-s-rad-4px">⚡ Due Today</span>';
            } else {
                dateBadge = `<span class="cnm-s-fs-10p5px cnm-u-font-bold cnm-s-c-status-info-text cnm-s-bg-rgba-59-130-246-0p12 cnm-s-p-2px-7px cnm-s-rad-4px">📅 ${escapeHtmlStr(it.relative_label)}</span>`;
            }

            const promptSnippet = it.recall_prompt ? `<div style="font-size: 11.5px; color: #d1d5db; font-style: italic; margin-top: 5px; line-height: 1.35; background: rgba(255,255,255,0.02); padding: 5px 8px; border-radius: 4px; border-left: 2px solid ${subjColor};">Prompt: "${escapeHtmlStr(it.recall_prompt)}"</div>` : '';
            const chapterTag = it.chapter_link ? `<span class="cnm-badge-gold cnm-u-text-10 cnm-s-p-2px-6px">${escapeHtmlStr(it.chapter_link)}</span>` : '';

            html += `
                <div class="cnm-card cnm-glass-card" style="padding: 12px 16px; border-left: 4px solid ${subjColor}; background: rgba(255,255,255,0.02); border-radius: 8px; display: flex; flex-direction: column; gap: 8px;" data-item-uid="${escapeHtmlStr(it.item_uid)}">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-3 cnm-u-flex-wrap">
                        <div class="cnm-s-fx-1 cnm-s-minw-240px">
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-mb-1 cnm-u-flex-wrap">
                                <span style="font-size: 10px; font-weight: 800; color: ${subjColor}; background: ${subjColor}20; padding: 2px 7px; border-radius: 4px;">${escapeHtmlStr(it.subject)}</span>
                                ${chapterTag}
                                <span class="cnm-s-fs-10p5px cnm-s-c-text-muted">Interval: <strong>${it.interval_days}d</strong> (Step ${it.interval_index + 1}/5)</span>
                                ${dateBadge}
                            </div>
                            <h4 class="cnm-u-m-0 cnm-s-fs-14p5px cnm-s-fw-800 cnm-s-c-white cnm-s-lh-1p3">
                                ${escapeHtmlStr(it.concept_title)}
                            </h4>
                            ${promptSnippet}
                            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-s-mt-6px cnm-u-flex-wrap">
                                <span class="cnm-s-fs-11px cnm-s-c-text-secondary">Last Recall:</span>
                                ${recallBadgeHtml}
                                <span class="cnm-u-text-10 cnm-s-c-text-muted">(Student-reported)</span>
                                <span class="cnm-s-fs-11px cnm-s-c-text-secondary cnm-s-ml-6px">Next: <strong>${escapeHtmlStr(it.next_review_date)}</strong></span>
                            </div>
                        </div>

                        <div class="cnm-u-flex cnm-u-items-center cnm-s-g-6px cnm-u-flex-wrap cnm-u-shrink-0">
                            ${!it.is_archived ? `
                                <button type="button" class="cnm-btn-theme-gold cnm-rq-action-review cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-6px cnm-s-p-6px-14px cnm-s-fs-11p5px cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-s-g-5px" data-uid="${escapeHtmlStr(it.item_uid)}">
                                    <span>⚡</span> Review
                                </button>
                                <button type="button" class="cnm-rq-action-sched cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-rad-6px cnm-s-p-6px-10px cnm-s-fs-11px cnm-u-font-bold cnm-u-cursor-pointer" data-uid="${escapeHtmlStr(it.item_uid)}">
                                    📅 Schedule Task
                                </button>
                            ` : ''}
                            <button type="button" class="cnm-rq-action-edit cnm-s-bg-rgba-255-255-255-0p04 cnm-u-color-muted cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-6px cnm-s-p-6px-9px cnm-s-fs-11px cnm-u-cursor-pointer" data-uid="${escapeHtmlStr(it.item_uid)}" title="Edit Review Item">
                                ✏️
                            </button>
                            <button type="button" class="cnm-rq-action-archive cnm-s-bg-rgba-255-255-255-0p04 cnm-u-color-muted cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-6px cnm-s-p-6px-9px cnm-s-fs-11px cnm-u-cursor-pointer" data-uid="${escapeHtmlStr(it.item_uid)}" data-archived="${it.is_archived ? '1' : '0'}" title="${it.is_archived ? 'Unarchive Item' : 'Archive Item'}">
                                ${it.is_archived ? '↩️' : '📦'}
                            </button>
                        </div>
                    </div>
                </div>
            `;
        });

        container.innerHTML = html;

        // Attach event handlers to card action buttons
        container.querySelectorAll('.cnm-rq-action-review').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                window.openReviewRecallModalByUid(uid);
            });
        });

        container.querySelectorAll('.cnm-rq-action-sched').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const item = (rqState.items || []).find(it => it.item_uid === uid);
                if (item) window.openScheduleRevisionTaskModal(item);
            });
        });

        container.querySelectorAll('.cnm-rq-action-edit').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const item = (rqState.items || []).find(it => it.item_uid === uid);
                if (item) openReviewItemModal(item);
            });
        });

        container.querySelectorAll('.cnm-rq-action-archive').forEach(btn => {
            btn.addEventListener('click', () => {
                const uid = btn.getAttribute('data-uid');
                const isArchived = btn.getAttribute('data-archived') === '1';
                archiveReviewItem(uid, !isArchived);
            });
        });
    }

    // 6. Add / Edit Review Item Modal Handler
    const reviewItemModal = document.getElementById('reviewItemModal');
    const reviewItemForm = document.getElementById('reviewItemForm');
    const openAddReviewItemBtn = document.getElementById('openAddReviewItemBtn');
    const closeReviewItemModalBtn = document.getElementById('closeReviewItemModalBtn');
    const cancelReviewItemModalBtn = document.getElementById('cancelReviewItemModalBtn');
    const rqConflictDismissBtn = document.getElementById('rqDismissConflictBtn');

    function openReviewItemModal(item) {
        if (!reviewItemModal) return;
        const alertBox = document.getElementById('rqItemConflictAlert');
        if (alertBox) alertBox.style.display = 'none';

        const defaultDate = wrapper.getAttribute('data-default-review-date') || (ppBoot.defaultReviewDate || '');

        if (item) {
            document.getElementById('reviewItemModalTitle').textContent = '✏️ Edit Review Item';
            document.getElementById('rqEditItemUid').value = item.item_uid;
            document.getElementById('rqEditVersion').value = item.version;
            document.getElementById('rqConceptTitle').value = item.concept_title;
            document.getElementById('rqSubject').value = item.subject;
            document.getElementById('rqNextReviewDate').value = item.next_review_date || defaultDate;
            document.getElementById('rqChapterLink').value = item.chapter_link || '';
            document.getElementById('rqRecallPrompt').value = item.recall_prompt || '';
            document.getElementById('rqShortNote').value = item.short_note || '';
        } else {
            document.getElementById('reviewItemModalTitle').textContent = '⚡ Add Review Item';
            document.getElementById('rqEditItemUid').value = '';
            document.getElementById('rqEditVersion').value = '';
            document.getElementById('rqConceptTitle').value = '';
            document.getElementById('rqSubject').value = 'Physics';
            document.getElementById('rqNextReviewDate').value = defaultDate;
            document.getElementById('rqChapterLink').value = '';
            document.getElementById('rqRecallPrompt').value = '';
            document.getElementById('rqShortNote').value = '';
        }
        reviewItemModal.style.display = 'flex';
    }

    if (openAddReviewItemBtn) {
        openAddReviewItemBtn.addEventListener('click', () => openReviewItemModal(null));
    }
    if (closeReviewItemModalBtn) {
        closeReviewItemModalBtn.addEventListener('click', () => { reviewItemModal.style.display = 'none'; });
    }
    if (cancelReviewItemModalBtn) {
        cancelReviewItemModalBtn.addEventListener('click', () => { reviewItemModal.style.display = 'none'; });
    }
    if (rqConflictDismissBtn) {
        rqConflictDismissBtn.addEventListener('click', () => {
            const alertBox = document.getElementById('rqItemConflictAlert');
            if (alertBox) alertBox.style.display = 'none';
        });
    }

    if (reviewItemForm) {
        reviewItemForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('saveReviewItemSubmitBtn');
            const alertBox = document.getElementById('rqItemConflictAlert');
            if (alertBox) alertBox.style.display = 'none';

            const payload = {
                item_uid: document.getElementById('rqEditItemUid').value.trim() || undefined,
                expected_version: document.getElementById('rqEditVersion').value ? parseInt(document.getElementById('rqEditVersion').value, 10) : undefined,
                concept_title: document.getElementById('rqConceptTitle').value.trim(),
                subject: document.getElementById('rqSubject').value,
                next_review_date: document.getElementById('rqNextReviewDate').value,
                chapter_link: document.getElementById('rqChapterLink').value.trim() || null,
                recall_prompt: document.getElementById('rqRecallPrompt').value.trim() || null,
                short_note: document.getElementById('rqShortNote').value.trim() || null
            };

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Saving... ⏳';
            }

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const res = await resp.json();

                if (resp.status === 409) {
                    // Optimistic Concurrency Conflict: preserve user's form inputs and provide recovery!
                    if (alertBox) {
                        document.getElementById('rqConflictMsg').textContent = res.error || 'Conflict: This item was modified by another update.';
                        alertBox.style.display = 'block';
                    }
                    if (res.server_item && res.server_item.version) {
                        document.getElementById('rqEditVersion').value = res.server_item.version;
                    }
                    return;
                }

                if (!resp.ok || !res.success) {
                    if (window.CNMUI) window.CNMUI.toast('Error saving review item: ' + (res.error || 'Unknown error'), 'error');
                    return;
                }

                // Success
                reviewItemModal.style.display = 'none';
                fetchReviewQueue();
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Network error while saving review item: ' + (err.message || 'Please try again.'), 'error');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Save Review Item';
                }
            }
        });
    }

    // 7. Active Recall Review Flow Modal
    const recallModal = document.getElementById('reviewRecallModal');
    const closeRecallModalBtn = document.getElementById('closeReviewRecallModalBtn');
    const cancelRecallModalBtn = document.getElementById('cancelReviewRecallModalBtn');
    const rqRevealNoteBtn = document.getElementById('rqRevealNoteBtn');
    const rqRevealTriggerWrap = document.getElementById('rqRevealNoteTriggerWrap');
    const rqRevealedNoteSection = document.getElementById('rqRevealedNoteSection');
    const rqSchedulePreviewSection = document.getElementById('rqSchedulePreviewSection');
    const rqProposedDateLabel = document.getElementById('rqProposedDateLabel');
    const rqCustomNextDateInput = document.getElementById('rqCustomNextDateInput');
    const submitRecallOutcomeBtn = document.getElementById('submitRecallOutcomeBtn');
    const recallModalItemUid = document.getElementById('recallModalItemUid');
    const recallModalCurrentIndex = document.getElementById('recallModalCurrentIndex');
    const recallModalSelectedResult = document.getElementById('recallModalSelectedResult');

    window.openReviewRecallModal = function(item) {
        if (!recallModal || !item) return;

        recallModalItemUid.value = item.item_uid;
        recallModalCurrentIndex.value = item.interval_index !== undefined ? item.interval_index : 0;
        recallModalSelectedResult.value = '';

        document.getElementById('recallModalConceptTitle').textContent = item.concept_title;
        const subjTag = document.getElementById('recallModalSubjectTag');
        if (subjTag) {
            subjTag.textContent = item.subject;
            let subjColor = '#3B82F6';
            if (item.subject === 'Chemistry') subjColor = '#10B981';
            if (item.subject === 'Mathematics' || item.subject === 'Biology') subjColor = '#8B5CF6';
            subjTag.style.background = subjColor + '20';
            subjTag.style.color = subjColor;
            subjTag.style.border = '1px solid ' + subjColor + '40';
        }

        document.getElementById('recallModalIntervalText').innerHTML = `Current Interval: <strong>${item.interval_days || 1} day${(item.interval_days || 1) > 1 ? 's' : ''} (Step ${(item.interval_index || 0) + 1}/5)</strong>`;
        document.getElementById('recallModalNextDueText').innerHTML = `Next Due: <strong>${escapeHtmlStr(item.next_review_date || 'Today')}</strong>`;

        const promptText = item.recall_prompt && item.recall_prompt.trim() 
            ? item.recall_prompt 
            : `Attempt to recall all definitions, key formulas, assumptions, and principles of "${item.concept_title}" from memory.`;
        document.getElementById('recallModalPromptText').textContent = promptText;

        const noteText = item.short_note && item.short_note.trim() 
            ? item.short_note 
            : 'No saved note recorded for this concept.';
        document.getElementById('recallModalSavedNoteText').textContent = noteText;

        // Reset 4-step recall flow state
        if (rqRevealTriggerWrap) rqRevealTriggerWrap.style.display = 'block';
        if (rqRevealedNoteSection) rqRevealedNoteSection.style.display = 'none';
        if (rqSchedulePreviewSection) rqSchedulePreviewSection.style.display = 'none';

        // Reset choice buttons styling
        recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(b => {
            b.style.boxShadow = 'none';
            b.style.transform = 'none';
            const outcome = b.getAttribute('data-outcome');
            if (outcome === 'could_not_recall') b.style.borderColor = 'rgba(239, 68, 68, 0.3)';
            if (outcome === 'partly_recalled') b.style.borderColor = 'rgba(245, 158, 11, 0.3)';
            if (outcome === 'recalled_independently') b.style.borderColor = 'rgba(16, 185, 129, 0.3)';
        });

        if (submitRecallOutcomeBtn) {
            submitRecallOutcomeBtn.disabled = true;
            submitRecallOutcomeBtn.style.opacity = '0.5';
            submitRecallOutcomeBtn.style.cursor = 'not-allowed';
            submitRecallOutcomeBtn.textContent = 'Submit Review';
        }

        recallModal.style.display = 'flex';
    };

    window.openReviewRecallModalByUid = function(uid) {
        const item = (rqState.items || []).find(it => it.item_uid === uid);
        if (item) {
            window.openReviewRecallModal(item);
        } else {
            fetchReviewQueue().then(() => {
                const lateItem = (rqState.items || []).find(it => it.item_uid === uid);
                if (lateItem) window.openReviewRecallModal(lateItem);
            });
        }
    };

    if (closeRecallModalBtn) {
        closeRecallModalBtn.addEventListener('click', () => { recallModal.style.display = 'none'; });
    }
    if (cancelRecallModalBtn) {
        cancelRecallModalBtn.addEventListener('click', () => { recallModal.style.display = 'none'; });
    }

    if (rqRevealNoteBtn) {
        rqRevealNoteBtn.addEventListener('click', () => {
            if (rqRevealTriggerWrap) rqRevealTriggerWrap.style.display = 'none';
            if (rqRevealedNoteSection) rqRevealedNoteSection.style.display = 'flex';
        });
    }

    // Step 3 Choice Selection & Transparent Interval Preview
    recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const outcome = btn.getAttribute('data-outcome');
            recallModalSelectedResult.value = outcome;

            // Highlight chosen button
            recallModal.querySelectorAll('.cnm-recall-choice-btn').forEach(b => {
                b.style.boxShadow = 'none';
                b.style.transform = 'none';
                const o = b.getAttribute('data-outcome');
                if (o === 'could_not_recall') b.style.borderColor = 'rgba(239, 68, 68, 0.3)';
                if (o === 'partly_recalled') b.style.borderColor = 'rgba(245, 158, 11, 0.3)';
                if (o === 'recalled_independently') b.style.borderColor = 'rgba(16, 185, 129, 0.3)';
            });
            btn.style.boxShadow = '0 0 12px rgba(212, 175, 55, 0.4)';
            btn.style.borderColor = 'var(--primary-gold)';
            btn.style.transform = 'scale(1.02)';

            // Compute next interval according to transparent scheduling defaults
            const currIdx = parseInt(recallModalCurrentIndex.value, 10) || 0;
            let newIdx = 0;
            if (outcome === 'could_not_recall') {
                newIdx = 0; // reset to 1d
            } else if (outcome === 'partly_recalled') {
                newIdx = currIdx; // retain current interval
            } else if (outcome === 'recalled_independently') {
                newIdx = Math.min(currIdx + 1, RQ_INTERVALS.length - 1); // advance 1 index, capped at 30d
            }

            const intervalDays = RQ_INTERVALS[newIdx];

            // Local Asia/Kolkata date computation
            const todayStr = wrapper.getAttribute('data-today-date') || new Date().toISOString().split('T')[0];
            const parts = todayStr.split('-').map(Number);
            const nextDateObj = new Date(parts[0], parts[1] - 1, parts[2] + intervalDays);
            const yyyy = nextDateObj.getFullYear();
            const mm = String(nextDateObj.getMonth() + 1).padStart(2, '0');
            const dd = String(nextDateObj.getDate()).padStart(2, '0');
            const proposedDate = `${yyyy}-${mm}-${dd}`;

            if (rqProposedDateLabel) {
                rqProposedDateLabel.textContent = `${proposedDate} (+${intervalDays} day${intervalDays > 1 ? 's' : ''} • Step ${newIdx + 1}/5)`;
            }
            if (rqCustomNextDateInput) {
                rqCustomNextDateInput.value = proposedDate;
            }
            if (rqSchedulePreviewSection) {
                rqSchedulePreviewSection.style.display = 'block';
            }

            if (submitRecallOutcomeBtn) {
                submitRecallOutcomeBtn.disabled = false;
                submitRecallOutcomeBtn.style.opacity = '1';
                submitRecallOutcomeBtn.style.cursor = 'pointer';
            }
        });
    });

    if (submitRecallOutcomeBtn) {
        submitRecallOutcomeBtn.addEventListener('click', async () => {
            const itemUid = recallModalItemUid.value;
            const outcome = recallModalSelectedResult.value;
            const customNextDate = rqCustomNextDateInput.value;

            if (!itemUid || !outcome) {
                if (window.CNMUI) window.CNMUI.toast('Please select a recall outcome before submitting.', 'warning');
                return;
            }

            // Client-generated unique submission ID for idempotency protection
            const submissionId = 'sub_' + itemUid + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

            submitRecallOutcomeBtn.disabled = true;
            submitRecallOutcomeBtn.textContent = 'Submitting... ⏳';

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/review', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        item_uid: itemUid,
                        submission_id: submissionId,
                        recall_result: outcome,
                        custom_next_date: customNextDate
                    })
                });
                const res = await resp.json();
                if (!resp.ok || !res.success) {
                    if (window.CNMUI) window.CNMUI.toast('Error submitting review: ' + (res.error || 'Unknown error'), 'error');
                    submitRecallOutcomeBtn.disabled = false;
                    submitRecallOutcomeBtn.textContent = 'Submit Review';
                    return;
                }

                recallModal.style.display = 'none';
                fetchReviewQueue();
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Network error while recording review: ' + (err.message || 'Please try again.'), 'error');
                submitRecallOutcomeBtn.disabled = false;
                submitRecallOutcomeBtn.textContent = 'Submit Review';
            }
        });
    }

    // 8. Schedule Revision Task Modal Handler
    const schedTaskModal = document.getElementById('scheduleRevisionTaskModal');
    const schedTaskForm = document.getElementById('scheduleRevisionTaskForm');
    const closeSchedTaskModalBtn = document.getElementById('closeSchedTaskModalBtn');
    const cancelSchedTaskModalBtn = document.getElementById('cancelSchedTaskModalBtn');

    window.openScheduleRevisionTaskModal = function(item) {
        if (!schedTaskModal || !item) return;

        const alertBox = document.getElementById('schedTaskDuplicateAlert');
        if (alertBox) alertBox.style.display = 'none';

        document.getElementById('schedTaskItemUid').value = item.item_uid;
        document.getElementById('schedTaskConceptTitle').textContent = item.concept_title;
        document.getElementById('schedTaskSubject').textContent = item.subject + (item.chapter_link ? ' • ' + item.chapter_link : '');

        const todayStr = wrapper.getAttribute('data-today-date') || new Date().toISOString().split('T')[0];
        const taskDate = (item.next_review_date && item.next_review_date >= todayStr) ? item.next_review_date : todayStr;
        document.getElementById('schedTaskDateInput').value = taskDate;
        document.getElementById('schedTaskDurationSelect').value = '45';
        document.getElementById('schedTaskNotesInput').value = 'Active Recall Revision: ' + item.concept_title;

        schedTaskModal.style.display = 'flex';
    };

    if (closeSchedTaskModalBtn) {
        closeSchedTaskModalBtn.addEventListener('click', () => { schedTaskModal.style.display = 'none'; });
    }
    if (cancelSchedTaskModalBtn) {
        cancelSchedTaskModalBtn.addEventListener('click', () => { schedTaskModal.style.display = 'none'; });
    }

    if (schedTaskForm) {
        schedTaskForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            const submitBtn = document.getElementById('submitSchedTaskBtn');
            const alertBox = document.getElementById('schedTaskDuplicateAlert');
            if (alertBox) alertBox.style.display = 'none';

            const payload = {
                item_uid: document.getElementById('schedTaskItemUid').value,
                date: document.getElementById('schedTaskDateInput').value,
                slot: document.getElementById('schedTaskSlotSelect').value,
                duration: parseInt(document.getElementById('schedTaskDurationSelect').value, 10),
                notes: document.getElementById('schedTaskNotesInput').value.trim()
            };

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Adding to Planner... ⏳';
            }

            try {
                const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/schedule-task', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rqRestNonce,
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify(payload)
                });
                const res = await resp.json();

                if (resp.status === 409) {
                    if (alertBox) {
                        document.getElementById('schedTaskDuplicateMsg').textContent = res.error || 'A revision task for this concept is already scheduled on this date.';
                        alertBox.style.display = 'block';
                    }
                    return;
                }

                if (!resp.ok || !res.success) {
                    if (window.CNMUI) window.CNMUI.toast('Error scheduling task: ' + (res.error || 'Unknown error'), 'error');
                    return;
                }

                // Success: update planner table with new state
                schedTaskModal.style.display = 'none';
                if (res.data && res.data.planner_state) {
                    plannerState = res.data.planner_state;
                    renderPlannerTable();
                }
            } catch (err) {
                if (window.CNMUI) window.CNMUI.toast('Network error while scheduling revision task: ' + (err.message || 'Please try again.'), 'error');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Add to Planner';
                }
            }
        });
    }

    // 9. Archive / Unarchive Handler
    async function archiveReviewItem(itemUid, shouldArchive) {
        try {
            const resp = await fetch('/wp-json/cnm-dashboard/v1/review-queue/archive', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': rqRestNonce,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    item_uid: itemUid,
                    is_archived: shouldArchive ? 1 : 0
                })
            });
            const res = await resp.json();
            if (!resp.ok || !res.success) {
                if (window.CNMUI) window.CNMUI.toast('Error updating archive status: ' + (res.error || 'Unknown error'), 'error');
                return;
            }
            fetchReviewQueue();
        } catch (err) {
            if (window.CNMUI) window.CNMUI.toast('Network error while archiving item: ' + (err.message || 'Please try again.'), 'error');
        }
    }

    // Load Review Queue on initialization
    fetchReviewQueue();

    // Initial Render & cached recommendations check
    if (window.cnmLatestRecommendations && Array.isArray(window.cnmLatestRecommendations)) {
        window.renderCnmAiRecommendations(window.cnmLatestRecommendations);
    }
    populateChapterDropdown();
    renderPlannerTable();
});
