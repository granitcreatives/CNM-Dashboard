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

<div class="study-planner-container" style="display: flex; flex-direction: column; gap: 24px; width: 100%;">
    
    <!-- 1. DASHBOARD SUMMARY INSIGHTS -->
    <div class="cnm-cards-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 20px; width: 100%;">
        
        <!-- Execution % Ring Card -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 100px;">
            <div>
                <span class="cnm-label-small" style="display: block;">Execution Rate</span>
                <span id="metric-execution-rate" class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; line-height: 1;">0%</span>
            </div>
            <div style="width: 50px; height: 50px; border-radius: 50%; border: 3px solid rgba(212, 175, 55, 0.15); display: flex; align-items: center; justify-content: center;">
                <span style="font-size: 18px;">🎯</span>
            </div>
        </div>

        <!-- Today's Planned Time -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 100px;">
            <div>
                <span class="cnm-label-small" style="display: block;">Today's Planned</span>
                <span id="metric-planned-time" class="cnm-stat-number" style="font-size: 28px; line-height: 1; color: #fff;">0 <span style="font-size:12px; color: var(--text-muted);">mins</span></span>
            </div>
            <div style="width: 50px; height: 50px; border-radius: 50%; border: 3px solid rgba(255,255,255,0.05); display: flex; align-items: center; justify-content: center;">
                <span style="font-size: 18px;">📅</span>
            </div>
        </div>

        <!-- Today's Completed Time -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 100px;">
            <div>
                <span class="cnm-label-small" style="display: block;">Today's Focused</span>
                <span id="metric-completed-time" class="cnm-stat-number" style="font-size: 28px; line-height: 1; color: var(--primary-emerald);">0 <span style="font-size:12px; color: var(--text-muted);">mins</span></span>
            </div>
            <div style="width: 50px; height: 50px; border-radius: 50%; border: 3px solid rgba(16, 185, 129, 0.15); display: flex; align-items: center; justify-content: center;">
                <span style="font-size: 18px;">⚡</span>
            </div>
        </div>

        <!-- Overdue Tasks -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 100px;">
            <div>
                <span class="cnm-label-small" style="display: block;">Overdue Tasks</span>
                <span id="metric-overdue-tasks" class="cnm-stat-number" style="font-size: 28px; line-height: 1; color: var(--color-danger);">0</span>
            </div>
            <div style="width: 50px; height: 50px; border-radius: 50%; border: 3px solid rgba(255, 77, 79, 0.15); display: flex; align-items: center; justify-content: center;">
                <span style="font-size: 18px;">⚠️</span>
            </div>
        </div>

        <!-- Pending Tasks -->
        <div class="cnm-card cnm-glass-card" style="padding: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; height: 100px;">
            <div>
                <span class="cnm-label-small" style="display: block;">Total Pending</span>
                <span id="metric-pending-tasks" class="cnm-stat-number" style="font-size: 28px; line-height: 1; color: var(--primary-purple);">0</span>
            </div>
            <div style="width: 50px; height: 50px; border-radius: 50%; border: 3px solid rgba(139, 92, 246, 0.15); display: flex; align-items: center; justify-content: center;">
                <span style="font-size: 18px;">⏳</span>
            </div>
        </div>
    </div>

    <!-- 2. SMART DIAGNOSTIC TASK RECOMMENDATIONS -->
    <div class="cnm-card cnm-glass-card" style="padding: 20px; width: 100%; border-left: 4px solid var(--primary-purple);">
        <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
            <span style="font-size: 18px;">💡</span>
            <h4 style="font-size: 13px; font-weight: 800; color: var(--primary-purple); margin: 0; text-transform: uppercase; letter-spacing: 0.5px;">Recommended focus tasks</h4>
        </div>
        
        <div id="smart-recommendations-list" style="display: flex; gap: 12px; overflow-x: auto; padding-bottom: 8px; width: 100%; scrollbar-width: thin;">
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
                    <div class="suggestion-chip" onclick="populateSuggestion('<?php echo esc_js($title); ?>', '<?php echo esc_js($tag); ?>', <?php echo (int) $duration; ?>)" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; padding: 12px 16px; min-width: 260px; cursor: pointer; flex-shrink: 0; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                        <span style="font-size: 10px; color: var(--primary-purple); font-weight: 700; text-transform: uppercase;">⚠️ Weakness repair</span>
                        <strong style="display: block; font-size: 13px; color: #fff; margin-top: 4px;"><?php echo esc_html($title); ?></strong>
                        <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 6px;">🎯 Budget: <?php echo (int) $duration; ?> mins</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <!-- Test Analysis suggestions -->
            <?php if (isset($dto->testsCount) && $dto->testsCount > 0): 
                $hasSuggestions = true; ?>
                <div class="suggestion-chip" onclick="populateSuggestion('Complete Mock Test errors analysis', 'Math', 45)" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; padding: 12px 16px; min-width: 260px; cursor: pointer; flex-shrink: 0; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                    <span style="font-size: 10px; color: var(--primary-gold); font-weight: 700; text-transform: uppercase;">📊 Test diagnostic</span>
                    <strong style="display: block; font-size: 13px; color: #fff; margin-top: 4px;">Log Mock Test Mistakes Review</strong>
                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 6px;">🎯 Budget: 45 mins</span>
                </div>
            <?php endif; ?>

            <!-- Daily default suggestion -->
            <?php if (!$hasSuggestions): ?>
                <div class="suggestion-chip" onclick="populateSuggestion('Review study syllabus chapters', 'General', 20)" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px; padding: 12px 16px; min-width: 260px; cursor: pointer; flex-shrink: 0; transition: all 0.2s;" onmouseover="this.style.borderColor='var(--primary-purple)'" onmouseout="this.style.borderColor='var(--border-color)'">
                    <span style="font-size: 10px; color: var(--primary-blue); font-weight: 700; text-transform: uppercase;">💡 Habit task</span>
                    <strong style="display: block; font-size: 13px; color: #fff; margin-top: 4px;">Syllabus Planning Check-in</strong>
                    <span style="font-size: 11px; color: var(--text-muted); display: block; margin-top: 6px;">🎯 Budget: 20 mins</span>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE VIEW GRID (Two Columns) -->
    <div style="display: grid; grid-template-columns: 1fr; gap: 24px; align-items: start; width: 100%;" class="planner-layout-grid">
        
        <!-- COLUMN 1: TASK CREATION FORM (Left) -->
        <div id="planner-form-card" class="cnm-card cnm-glass-card" style="width: 100%; max-width: 480px; margin: 0 auto;">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px; font-weight: 800;">Add Study Task</h3>
            </div>
            
            <form id="planner-task-form" onsubmit="event.preventDefault(); submitPlannerTask();" novalidate style="display: flex; flex-direction: column; gap: 16px;">
                <!-- Task Title -->
                <div id="task_title-field">
                    <label for="task_title" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Task Description / Goal *</label>
                    <input type="text" id="task_title" class="cnm-input" placeholder="e.g. Solve 15 Electrostatics PYQs" style="background: rgba(0,0,0,0.3); border-color: var(--border-color); color: #fff;" autocomplete="off">
                    <span class="cnm-field-error" id="task_title-error" role="alert"></span>
                </div>

                <!-- Subject Category -->
                <div id="subject_tag-field">
                    <label for="subject_tag" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Subject Tag *</label>
                    <select id="subject_tag" class="cnm-input" style="background: rgba(0,0,0,0.3); border-color: var(--border-color); color: #fff;">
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
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
                        <label for="estimated_minutes" class="cnm-label-small">Estimated duration</label>
                        <span id="duration-display" style="font-size: 12px; font-weight: 700; color: var(--primary-gold);">30 mins</span>
                    </div>
                    <input type="range" id="estimated_minutes" min="10" max="240" step="5" value="30" oninput="document.getElementById('duration-display').textContent = this.value + ' mins'" style="width: 100%; accent-color: var(--primary-gold); background: rgba(255,255,255,0.05); height: 6px; border-radius: 3px; cursor: pointer;">
                </div>

                <!-- Due Date & Time — CNMDateTimeField Component -->
                <div>
                    <div id="planner-due-datetime-field" data-min-date="now" data-default-time="18:00"></div>
                    <!-- Hidden input carries the combined ISO datetime for JS to read -->
                    <input type="hidden" id="due_date" value="">
                </div>

                <!-- Optional Details (For advanced integrations) -->
                <div>
                    <label for="task_description" class="cnm-label-small" style="margin-bottom: 6px; display: block;">Notes / Details</label>
                    <textarea id="task_description" class="cnm-input" style="width: 100%; height: 60px; resize: none; background: rgba(0,0,0,0.3); border-color: var(--border-color); color: #fff; padding: 8px 12px; font-size:13px;" placeholder="Add details or book references..."></textarea>
                </div>

                <!-- Hidden inputs for pre-selections linking -->
                <input type="hidden" id="task_subject_id" value="">
                <input type="hidden" id="task_topic_id" value="">
                <input type="hidden" id="task_sub_topic_id" value="">

                <button
                    type="submit"
                    id="planner-submit-btn"
                    class="cnm-btn"
                    style="background: linear-gradient(135deg, var(--primary-gold), var(--primary-purple)); color: #000; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; border: none; width: 100%; border-radius: 8px; height: 46px; margin-top: 8px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: opacity 0.2s;"
                    aria-label="Add task to Study Planner"
                >
                    <span id="planner-submit-text">Add to Study Planner</span>
                    <span id="planner-submit-spinner" style="display:none; width:16px; height:16px; border:2px solid rgba(0,0,0,0.3); border-top-color:#000; border-radius:50%; animation: cnm-spin 0.7s linear infinite;" aria-hidden="true"></span>
                </button>
            </form>
        </div>

        <!-- COLUMN 2: PLANNER AGENDA CHRONOLOGICAL LISTS (Right) -->
        <div class="cnm-card cnm-glass-card" style="flex: 1; min-height: 480px; width: 100%;">
            <div class="cnm-card-header" style="flex-wrap: wrap; gap: 16px;">
                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px; font-weight: 800;">Study Schedule Agenda</h3>
                
                <!-- Subject Filter Buttons -->
                <div style="display: flex; gap: 6px; overflow-x: auto; max-width: 100%; scrollbar-width: none;" class="tag-filters-row">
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
            <div id="planner-agenda-wrapper" style="display: flex; flex-direction: column; gap: 20px; width: 100%; margin-top: 10px;">
                
                <!-- OVERDUE SECTION -->
                <div id="agenda-section-overdue" style="display: none;">
                    <h4 class="cnm-label-small" style="color: var(--color-danger); border-bottom: 1px solid rgba(255, 77, 79, 0.15); padding-bottom: 6px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>⚠️ OVERDUE STUDY TASKS</span>
                    </h4>
                    <div class="agenda-items-list" id="overdue-items-container" style="display: flex; flex-direction: column; gap: 12px;"></div>
                </div>

                <!-- TODAY SECTION -->
                <div id="agenda-section-today" style="display: none;">
                    <h4 class="cnm-label-small" style="color: var(--primary-gold); border-bottom: 1px solid rgba(212, 175, 55, 0.15); padding-bottom: 6px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>📅 TODAY'S PLAN</span>
                    </h4>
                    <div class="agenda-items-list" id="today-items-container" style="display: flex; flex-direction: column; gap: 12px;"></div>
                </div>

                <!-- UPCOMING SECTION -->
                <div id="agenda-section-upcoming" style="display: none;">
                    <h4 class="cnm-label-small" style="color: var(--primary-purple); border-bottom: 1px solid rgba(139, 92, 246, 0.15); padding-bottom: 6px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>⏳ UPCOMING SCHEDULE</span>
                    </h4>
                    <div class="agenda-items-list" id="upcoming-items-container" style="display: flex; flex-direction: column; gap: 12px;"></div>
                </div>

                <!-- COMPLETED SECTION -->
                <div id="agenda-section-completed" style="display: none;">
                    <h4 class="cnm-label-small" style="color: var(--primary-emerald); border-bottom: 1px solid rgba(16, 185, 129, 0.15); padding-bottom: 6px; margin-bottom: 12px; display: flex; align-items: center; gap: 6px;">
                        <span>✓ COMPLETED REVISIONS</span>
                    </h4>
                    <div class="agenda-items-list" id="completed-items-container" style="display: flex; flex-direction: column; gap: 12px;"></div>
                </div>

                <!-- SKELETON LOADER -->
                <div id="planner-skeleton-loader" style="display: flex; flex-direction: column; gap: 12px;">
                    <div class="cnm-skeleton" style="height: 60px; border-radius: 8px; width: 100%;"></div>
                    <div class="cnm-skeleton" style="height: 60px; border-radius: 8px; width: 100%;"></div>
                    <div class="cnm-skeleton" style="height: 60px; border-radius: 8px; width: 100%;"></div>
                </div>

                <!-- EMPTY STATE VIEW -->
                <div id="planner-empty-state" style="display: none; text-align: center; padding: 48px 24px; border: 1px dashed var(--border-color); border-radius: 12px;">
                    <span style="font-size: 48px; display: block; margin-bottom: 16px;">📋</span>
                    <h4 style="font-size: 16px; font-weight: 700; color: #fff; margin: 0;">Your study agenda is empty</h4>
                    <p style="font-size: 13px; color: var(--text-secondary); margin-top: 8px; max-width: 320px; margin-left: auto; margin-right: auto;">Schedule your first revision task to outline your preparation track and improve your rank!</p>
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
