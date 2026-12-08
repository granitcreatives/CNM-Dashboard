<?php
/**
 * Template: Study Planner SPA Panel View
 */
?>
<script>
window.cnmPlannerConfig = {
    nonce: '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>',
    restUrl: '/wp-json/cnm-dashboard/v1',
    studentId: <?php echo (int) $dto->studentId; ?>
};
window.cnmAcademicSubjects = <?php echo json_encode($subjects); ?>;
window.cnmAcademicTopics = <?php echo json_encode($topics); ?>;
</script>

<!-- Toast notification container for Study Planner feedback -->
<div id="cnm-planner-toast-container" aria-live="polite" aria-atomic="true"></div>

<div class="study-planner-container cnm-u-flex cnm-u-flex-col cnm-u-gap-6 cnm-u-w-full">
    
    <!-- 1. DASHBOARD SUMMARY INSIGHTS -->
    <div class="cnm-cards-grid cnm-u-grid cnm-grid-auto-sm cnm-u-gap-5 cnm-u-w-full">
        
        <!-- Execution % Ring Card -->
        <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-h-chart-sm">
            <div>
                <span class="cnm-label-small cnm-u-block">Execution Rate</span>
                <span id="metric-execution-rate" class="cnm-stat-number cnm-gold-purple-gradient cnm-fs-4xl cnm-leading-none">0%</span>
            </div>
            <div class="cnm-w-avatar cnm-h-avatar cnm-radius-full cnm-border-gold cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                <span class="cnm-fs-xl">🎯</span>
            </div>
        </div>

        <!-- Today's Planned Time -->
        <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-h-chart-sm">
            <div>
                <span class="cnm-label-small cnm-u-block">Today's Planned</span>
                <span id="metric-planned-time" class="cnm-stat-number cnm-fs-4xl cnm-leading-none cnm-text-white">0 <span class="cnm-fs-sm cnm-text-muted">mins</span></span>
            </div>
            <div class="cnm-w-avatar cnm-h-avatar cnm-radius-full cnm-border cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                <span class="cnm-fs-xl">📅</span>
            </div>
        </div>

        <!-- Today's Completed Time -->
        <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-h-chart-sm">
            <div>
                <span class="cnm-label-small cnm-u-block">Today's Focused</span>
                <span id="metric-completed-time" class="cnm-stat-number cnm-fs-4xl cnm-leading-none cnm-text-success">0 <span class="cnm-fs-sm cnm-text-muted">mins</span></span>
            </div>
            <div class="cnm-w-avatar cnm-h-avatar cnm-radius-full cnm-border-success cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                <span class="cnm-fs-xl">⚡</span>
            </div>
        </div>

        <!-- Overdue Tasks -->
        <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-h-chart-sm">
            <div>
                <span class="cnm-label-small cnm-u-block">Overdue Tasks</span>
                <span id="metric-overdue-tasks" class="cnm-stat-number cnm-fs-4xl cnm-leading-none cnm-text-error">0</span>
            </div>
            <div class="cnm-w-avatar cnm-h-avatar cnm-radius-full cnm-border cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                <span class="cnm-fs-xl">⚠️</span>
            </div>
        </div>

        <!-- Pending Tasks -->
        <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-h-chart-sm">
            <div>
                <span class="cnm-label-small cnm-u-block">Total Pending</span>
                <span id="metric-pending-tasks" class="cnm-stat-number cnm-fs-4xl cnm-leading-none cnm-text-purple">0</span>
            </div>
            <div class="cnm-w-avatar cnm-h-avatar cnm-radius-full cnm-border-purple cnm-u-flex cnm-u-items-center cnm-u-justify-center">
                <span class="cnm-fs-xl">⏳</span>
            </div>
        </div>
    </div>

    <!-- 2. SMART DIAGNOSTIC TASK RECOMMENDATIONS -->
    <div class="cnm-card cnm-glass-card cnm-p-5 cnm-u-w-full cnm-border-l-purple">
        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-mb-3">
            <span class="cnm-fs-xl">💡</span>
            <h4 class="cnm-fs-md cnm-fw-extrabold cnm-text-purple cnm-u-m-0 cnm-uppercase cnm-tracking-wide">Recommended focus tasks</h4>
        </div>
        
        <div id="smart-recommendations-list" class="cnm-u-flex cnm-u-gap-3 cnm-overflow-x-auto cnm-pb-2 cnm-u-w-full cnm-scrollbar-thin">
            <?php 
            $hasSuggestions = false;
            if (!empty($dto->weaknesses)): 
                foreach (array_slice($dto->weaknesses, 0, 3) as $w): 
                    $hasSuggestions = true;
                    $topic = $w['topic_name'];
                    $title = "Revise " . $topic . " notes";
                    $tag = "Science"; // default fallback for physics/chem/bio
                    $duration = 30;
                    ?>
                    <div class="suggestion-chip cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-min-w-md cnm-u-cursor-pointer cnm-u-shrink-0 cnm-transition" onclick="populateSuggestion('<?php echo esc_js($title); ?>', '<?php echo esc_js($tag); ?>', <?php echo (int) $duration; ?>)" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                        <span class="cnm-u-text-10 cnm-text-purple cnm-u-font-bold cnm-uppercase">⚠️ Weakness repair</span>
                        <strong class="cnm-u-block cnm-fs-md cnm-text-white cnm-u-mt-1"><?php echo esc_html($title); ?></strong>
                        <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-mt-2">🎯 Budget: <?php echo (int) $duration; ?> mins</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Test Analysis suggestions -->
            <?php if (isset($dto->testsCount) && $dto->testsCount > 0): 
                $hasSuggestions = true; ?>
                <div class="suggestion-chip cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-min-w-md cnm-u-cursor-pointer cnm-u-shrink-0 cnm-transition" onclick="populateSuggestion('Complete Mock Test errors analysis', 'Math', 45)" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                    <span class="cnm-u-text-10 cnm-text-gold cnm-u-font-bold cnm-uppercase">📊 Test diagnostic</span>
                    <strong class="cnm-u-block cnm-fs-md cnm-text-white cnm-u-mt-1">Log Mock Test Mistakes Review</strong>
                    <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-mt-2">🎯 Budget: 45 mins</span>
                </div>
            <?php endif; ?>

            <!-- Daily default suggestion -->
            <?php if (!$hasSuggestions): ?>
                <div class="suggestion-chip cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-min-w-md cnm-u-cursor-pointer cnm-u-shrink-0 cnm-transition" onclick="populateSuggestion('Review study syllabus chapters', 'General', 20)" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                    <span class="cnm-u-text-10 cnm-text-blue cnm-u-font-bold cnm-uppercase">💡 Habit task</span>
                    <strong class="cnm-u-block cnm-fs-md cnm-text-white cnm-u-mt-1">Syllabus Planning Check-in</strong>
                    <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-mt-2">🎯 Budget: 20 mins</span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE VIEW GRID (Two Columns) -->
    <div class="planner-layout-grid cnm-u-grid cnm-grid-2 cnm-u-gap-6 cnm-items-start cnm-u-w-full">
        
        <!-- COLUMN 1: TASK CREATION FORM (Left) -->
        <div id="planner-form-card" class="cnm-card cnm-glass-card cnm-u-w-full cnm-max-w-sm cnm-mx-auto">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section cnm-text-gradient cnm-u-m-0 cnm-fs-xl cnm-fw-extrabold">Add Study Task</h3>
            </div>
            
            <form id="planner-task-form" onsubmit="event.preventDefault(); submitPlannerTask();" novalidate class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                <!-- Task Title -->
                <div id="task_title-field">
                    <label for="task_title" class="cnm-label-small cnm-mb-2 cnm-u-block">Task Description / Goal *</label>
                    <input type="text" id="task_title" class="cnm-input cnm-bg-inset cnm-bc-strong cnm-text-white" placeholder="e.g. Solve 15 Electrostatics PYQs" autocomplete="off">
                    <span class="cnm-field-error" id="task_title-error" role="alert"></span>
                </div>

                <!-- Subject Category -->
                <div id="subject_tag-field">
                    <label for="subject_tag" class="cnm-label-small cnm-mb-2 cnm-u-block">Subject Tag *</label>
                    <select id="subject_tag" class="cnm-input cnm-bg-inset cnm-bc-strong cnm-text-white">
                        <option value="">-- Choose Category --</option>
                        <?php 
                        $allowedSubjects = cnm_get_allowed_subjects($dto->studentId);
                        foreach ($allowedSubjects as $sub): 
                            $formatted = cnm_format_subject_name($sub);
                        ?>
                            <option value="<?php echo esc_attr($sub); ?>"><?php echo esc_html($formatted); ?></option>
                        <?php endforeach; ?>
                        <option value="General">General / Routine</option>
                    </select>
                    <span class="cnm-field-error" id="subject_tag-error" role="alert"></span>
                </div>

                <!-- Range Slider for Estimated Duration -->
                <div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2">
                        <label for="estimated_minutes" class="cnm-label-small">Estimated duration</label>
                        <span id="duration-display" class="cnm-fs-sm cnm-u-font-bold cnm-text-gold">30 mins</span>
                    </div>
                    <input type="range" id="estimated_minutes" min="10" max="240" step="5" value="30" oninput="document.getElementById('duration-display').textContent = this.value + ' mins'" class="cnm-u-w-full cnm-accent-gold cnm-bg-subtle cnm-h-bar-sm cnm-radius-xs cnm-u-cursor-pointer">
                </div>

                <!-- Due Date & Time — CNMDateTimeField Component -->
                <div>
                    <div id="planner-due-datetime-field" data-min-date="now" data-default-time="18:00"></div>
                    <!-- Hidden input carries the combined ISO datetime for JS to read -->
                    <input type="hidden" id="due_date" value="">
                </div>

                <!-- Optional Details (For advanced integrations) -->
                <div>
                    <label for="task_description" class="cnm-label-small cnm-mb-2 cnm-u-block">Notes / Details</label>
                    <textarea id="task_description" class="cnm-input cnm-u-w-full cnm-h-avatar-lg cnm-resize-none cnm-bg-inset cnm-bc-strong cnm-text-white cnm-pad-btn-sm cnm-fs-md" placeholder="Add details or book references..."></textarea>
                </div>

                <!-- Hidden inputs for pre-selections linking -->
                <input type="hidden" id="task_subject_id" value="">
                <input type="hidden" id="task_topic_id" value="">
                <input type="hidden" id="task_sub_topic_id" value="">

                <button
                    type="submit"
                    id="planner-submit-btn"
                    class="cnm-btn cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-extrabold cnm-uppercase cnm-tracking-wide cnm-border-none cnm-u-w-full cnm-radius-ctrl cnm-h-avatar cnm-u-mt-2 cnm-u-cursor-pointer cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-u-gap-2 cnm-transition-opacity"
                   
                    aria-label="Add task to Study Planner"
                >
                    <span id="planner-submit-text">Add to Study Planner</span>
                    <span id="planner-submit-spinner" aria-hidden="true" class="cnm-u-hidden cnm-w-icon-sm cnm-h-icon-sm cnm-border cnm-btc-dark cnm-radius-full cnm-animate-spin"></span>
                </button>
            </form>
        </div>

        <!-- COLUMN 2: PLANNER AGENDA CHRONOLOGICAL LISTS (Right) -->
        <div class="cnm-card cnm-glass-card cnm-flex-1 cnm-min-h-panel cnm-u-w-full">
            <div class="cnm-card-header cnm-u-flex-wrap cnm-u-gap-4">
                <h3 class="cnm-title-section cnm-text-gradient cnm-u-m-0 cnm-fs-xl cnm-fw-extrabold">Study Schedule Agenda</h3>
                
                <!-- Subject Filter Buttons -->
                <div class="tag-filters-row cnm-u-flex cnm-gap-2 cnm-overflow-x-auto cnm-max-w-full cnm-scrollbar-none">
                    <button class="filter-tag-btn active" onclick="setPlannerFilter('All', this)">All</button>
                    <?php 
                    foreach ($allowedSubjects as $sub): 
                        $formatted = cnm_format_subject_name($sub);
                    ?>
                        <button class="filter-tag-btn" onclick="setPlannerFilter('<?php echo esc_attr($sub); ?>', this)"><?php echo esc_html($formatted); ?></button>
                    <?php endforeach; ?>
                    <button class="filter-tag-btn" onclick="setPlannerFilter('General', this)">General</button>
                </div>
            </div>

            <!-- Loader / Empty Agendas -->
            <div id="planner-agenda-wrapper" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5 cnm-u-w-full cnm-mt-2">
                
                <!-- OVERDUE SECTION -->
                <div id="agenda-section-overdue" class="cnm-u-hidden">
                    <h4 class="cnm-label-small cnm-text-error cnm-border-b cnm-pb-2 cnm-u-mb-3 cnm-u-flex cnm-u-items-center cnm-gap-2">
                        <span>⚠️ OVERDUE STUDY TASKS</span>
                    </h4>
                    <div class="agenda-items-list cnm-u-flex cnm-u-flex-col cnm-u-gap-3" id="overdue-items-container"></div>
                </div>

                <!-- TODAY SECTION -->
                <div id="agenda-section-today" class="cnm-u-hidden">
                    <h4 class="cnm-label-small cnm-text-gold cnm-border-b-gold cnm-pb-2 cnm-u-mb-3 cnm-u-flex cnm-u-items-center cnm-gap-2">
                        <span>📅 TODAY'S PLAN</span>
                    </h4>
                    <div class="agenda-items-list cnm-u-flex cnm-u-flex-col cnm-u-gap-3" id="today-items-container"></div>
                </div>

                <!-- UPCOMING SECTION -->
                <div id="agenda-section-upcoming" class="cnm-u-hidden">
                    <h4 class="cnm-label-small cnm-text-purple cnm-border-b cnm-pb-2 cnm-u-mb-3 cnm-u-flex cnm-u-items-center cnm-gap-2">
                        <span>⏳ UPCOMING SCHEDULE</span>
                    </h4>
                    <div class="agenda-items-list cnm-u-flex cnm-u-flex-col cnm-u-gap-3" id="upcoming-items-container"></div>
                </div>

                <!-- COMPLETED SECTION -->
                <div id="agenda-section-completed" class="cnm-u-hidden">
                    <h4 class="cnm-label-small cnm-text-success cnm-border-b cnm-pb-2 cnm-u-mb-3 cnm-u-flex cnm-u-items-center cnm-gap-2">
                        <span>✓ COMPLETED REVISIONS</span>
                    </h4>
                    <div class="agenda-items-list cnm-u-flex cnm-u-flex-col cnm-u-gap-3" id="completed-items-container"></div>
                </div>

                <!-- SKELETON LOADER -->
                <div id="planner-skeleton-loader" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                    <div class="cnm-skeleton cnm-h-avatar-lg cnm-radius-ctrl cnm-u-w-full"></div>
                    <div class="cnm-skeleton cnm-h-avatar-lg cnm-radius-ctrl cnm-u-w-full"></div>
                    <div class="cnm-skeleton cnm-h-avatar-lg cnm-radius-ctrl cnm-u-w-full"></div>
                </div>

                <!-- EMPTY STATE VIEW -->
                <div id="planner-empty-state" class="cnm-u-hidden cnm-u-text-center cnm-pad-card-lg cnm-border-dashed cnm-radius-md">
                    <span class="cnm-fs-hero cnm-u-block cnm-u-mb-4">📋</span>
                    <h4 class="cnm-fs-lg cnm-u-font-bold cnm-text-white cnm-u-m-0">Your study agenda is empty</h4>
                    <p class="cnm-fs-md cnm-text-secondary cnm-u-mt-2 cnm-max-w-xs cnm-u-ml-auto cnm-mr-auto">Schedule your first revision task to outline your preparation track and improve your rank!</p>
                </div>

            </div>
        </div>

    </div>

</div>

<!-- Styles override specifically for Study Planner elements -->
<style>
/* ── Spinner keyframes ── */
@keyframes cnm-spin {
    to { transform: rotate(360deg); }
}

/* ── Layout grid ── */
.planner-layout-grid {
    grid-template-columns: 1fr !important;
}
@media (min-width: 1024px) {
    .planner-layout-grid {
        grid-template-columns: 420px 1fr !important;
    }
}

/* ── Field-level validation errors ── */
.cnm-field-error {
    display: none;
    font-size: 11px;
    color: var(--color-danger, #ff4d4f);
    font-weight: 600;
    margin-top: 4px;
    padding-left: 2px;
}
.cnm-field-error.visible {
    display: block;
}
.cnm-input.cnm-input-error {
    border-color: var(--color-danger, #ff4d4f) !important;
    box-shadow: 0 0 0 3px rgba(255, 77, 79, 0.12) !important;
}

/* ── Filter tag buttons ── */
.filter-tag-btn {
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-secondary);
    cursor: pointer;
    transition: all 0.2s;
    outline: none;
    flex-shrink: 0;
}
.filter-tag-btn:hover {
    background: rgba(255,255,255,0.08);
    color: #fff;
}
.filter-tag-btn.active {
    background: var(--primary-purple);
    color: #fff;
    border-color: var(--primary-purple);
    box-shadow: 0 0 12px rgba(139, 92, 246, 0.35);
}

/* ── Task items ── */
.planner-task-item {
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    padding: 16px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    transition: all 0.2s;
    gap: 16px;
}
.planner-task-item:hover {
    border-color: rgba(255,255,255,0.08);
    background: rgba(255,255,255,0.025);
    transform: translateY(-1px);
}
.planner-checkbox {
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 2px solid var(--text-muted);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: all 0.2s;
    flex-shrink: 0;
    user-select: none;
}
.planner-checkbox.checked {
    border-color: var(--primary-emerald);
    background: var(--primary-emerald);
    color: #000;
}
.planner-checkbox:hover {
    border-color: var(--primary-gold);
}
.planner-task-badge {
    font-size: 9px;
    font-weight: 700;
    text-transform: uppercase;
    padding: 3px 8px;
    border-radius: 4px;
}
.planner-task-details {
    display: flex;
    flex-direction: column;
    flex: 1;
}
.planner-actions {
    display: flex;
    align-items: center;
    gap: 12px;
}
.planner-action-btn {
    background: none;
    border: none;
    cursor: pointer;
    font-size: 14px;
    padding: 4px;
    border-radius: 4px;
    transition: all 0.2s;
}
.planner-action-btn:hover {
    background: rgba(255,255,255,0.08);
}

/* ── Submit button disabled state ── */
#planner-submit-btn:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    pointer-events: none;
}

/* ── Toast notification system ── */
#cnm-planner-toast-container {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 99999;
    display: flex;
    flex-direction: column;
    gap: 10px;
    pointer-events: none;
    max-width: 360px;
    width: calc(100vw - 48px);
}
.cnm-toast {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 18px;
    border-radius: 12px;
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    font-size: 13px;
    font-weight: 600;
    line-height: 1.5;
    pointer-events: auto;
    box-shadow: 0 8px 32px rgba(0,0,0,0.4), 0 2px 8px rgba(0,0,0,0.2);
    animation: cnm-toast-in 0.35s cubic-bezier(0.34, 1.56, 0.64, 1) both;
    cursor: pointer;
}
.cnm-toast.leaving {
    animation: cnm-toast-out 0.25s ease-in both;
}
.cnm-toast-success {
    background: rgba(16, 185, 129, 0.15);
    border: 1px solid rgba(16, 185, 129, 0.35);
    color: #6ee7b7;
}
.cnm-toast-error {
    background: rgba(255, 77, 79, 0.15);
    border: 1px solid rgba(255, 77, 79, 0.35);
    color: #fca5a5;
}
.cnm-toast-info {
    background: rgba(139, 92, 246, 0.15);
    border: 1px solid rgba(139, 92, 246, 0.35);
    color: #c4b5fd;
}
.cnm-toast-icon {
    font-size: 16px;
    line-height: 1;
    flex-shrink: 0;
    margin-top: 1px;
}
.cnm-toast-body {
    flex: 1;
}
@keyframes cnm-toast-in {
    from { opacity: 0; transform: translateX(24px) scale(0.96); }
    to   { opacity: 1; transform: translateX(0)   scale(1); }
}
@keyframes cnm-toast-out {
    from { opacity: 1; transform: translateX(0)  scale(1); }
    to   { opacity: 0; transform: translateX(24px) scale(0.96); }
}
</style>
