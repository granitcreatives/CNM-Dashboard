<?php
/**
 * Partial: REFOCUS Connected Plan Accessible Dialog Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ==================================================================== -->
<!-- ACCESSIBLE MODALS                                                    -->
<!-- ==================================================================== -->

<!-- Modal 1: Create / Edit Task -->
<dialog id="cnm-modal-refocus-task" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 id="cnm-modal-task-title" class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">Schedule a Task</h2>
    <p class="mini cnm-mb-4 cnm-text-muted">Set a concrete study activity with an explicit completion condition.</p>
    
    <input type="hidden" id="cnm-task-edit-id" value="">

    <label for="cnm-task-form-title" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Task Title / Chapter</label>
    <input type="text" id="cnm-task-form-title" placeholder="e.g. Review 5 integration questions" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-3 cnm-box-border">

    <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3 cnm-u-mb-3">
        <div>
            <label for="cnm-task-form-subject" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Subject</label>
            <select id="cnm-task-form-subject" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-box-border">
                <option value="Physics">Physics</option>
                <option value="Chemistry">Chemistry</option>
                <option value="Mathematics">Mathematics</option>
                <option value="Biology">Biology</option>
                <option value="General">General / Strategy</option>
            </select>
        </div>
        <div>
            <label for="cnm-task-form-duration" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Estimated Minutes</label>
            <input type="number" id="cnm-task-form-duration" value="25" min="5" max="240" step="5" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-box-border">
        </div>
    </div>

    <label for="cnm-task-form-date" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Scheduled Date</label>
    <input type="date" id="cnm-task-form-date" value="<?php echo esc_attr($todayStr); ?>" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-3 cnm-box-border">

    <label for="cnm-task-form-criterion" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Done means... (Explicit Completion Condition)</label>
    <textarea id="cnm-task-form-criterion" rows="2" placeholder="e.g. Solve problems 1 through 5, self-check steps, and log any confusion" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-3 cnm-box-border"></textarea>

    <label for="cnm-task-form-priority-link" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Link to Roadmap Priority (Optional)</label>
    <select id="cnm-task-form-priority-link" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border">
        <option value="">-- No specific priority link --</option>
        <?php foreach ($roadmap['priorities'] ?? [] as $rp): ?>
            <option value="<?php echo esc_attr($rp['id']); ?>"><?php echo esc_html($rp['title']); ?></option>
        <?php endforeach; ?>
    </select>

    <div id="cnm-modal-task-error" class="cnm-u-hidden cnm-u-text-error cnm-fs-sm cnm-u-mb-3"></div>

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-modal-task">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-save-modal-task">Save Task</button>
    </div>
</dialog>

<!-- Modal 2: Honest Outcome Recording -->
<dialog id="cnm-modal-refocus-complete" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">Record Task Outcome</h2>
    <p class="mini cnm-mb-3 cnm-text-muted">Confirm completion condition honestly. Recorded as self-reported execution.</p>

    <input type="hidden" id="cnm-complete-task-id" value="">
    <input type="hidden" id="cnm-complete-task-date" value="">

    <div class="cnm-bg-card cnm-p-3 cnm-radius-sm cnm-border cnm-u-mb-4">
        <div id="cnm-complete-display-title" class="cnm-fs-md cnm-u-font-semi cnm-text-primary">Task</div>
        <div id="cnm-complete-display-criterion" class="cnm-fs-xs cnm-text-gold cnm-u-mt-1">Done means...</div>
    </div>

    <label class="cnm-u-flex cnm-u-items-start cnm-gap-2 cnm-u-cursor-pointer cnm-mb-3">
        <input type="checkbox" id="cnm-complete-confirm-checkbox" class="cnm-mt-1">
        <span class="cnm-fs-sm cnm-text-primary">
            I confirm that the &ldquo;Done means...&rdquo; completion condition was satisfied.
        </span>
    </label>

    <label for="cnm-complete-note" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">
        Self-Reported Outcome Notes (What did you complete or notice?)
    </label>
    <textarea id="cnm-complete-note" rows="2" placeholder="e.g. Completed all 5 questions. Found Q3 tricky on boundary conditions." class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border"></textarea>

    <div id="cnm-complete-error" class="cnm-u-hidden cnm-u-text-error cnm-fs-sm cnm-u-mb-3"></div>

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-complete">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-confirm-complete">Record Completion &rarr;</button>
    </div>
</dialog>

<!-- Modal 3: Reschedule Task -->
<dialog id="cnm-modal-refocus-reschedule" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">&#128197; Reschedule Task</h2>
    <p class="mini cnm-mb-3 cnm-text-muted">Choose a new date for this task.</p>

    <input type="hidden" id="cnm-resched-task-id" value="">
    <input type="hidden" id="cnm-resched-current-date" value="">

    <label for="cnm-resched-target-date" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">New Scheduled Date</label>
    <input type="date" id="cnm-resched-target-date" value="<?php echo esc_attr($todayStr); ?>" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border">

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-resched">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-confirm-resched">Reschedule &rarr;</button>
    </div>
</dialog>

<!-- Modal 4: Edit Roadmap Goal & Priorities -->
<dialog id="cnm-modal-refocus-roadmap" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 id="cnm-modal-roadmap-title" class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">Edit Roadmap</h2>
    
    <label for="cnm-roadmap-form-goal" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Primary Academic Goal</label>
    <input type="text" id="cnm-roadmap-form-goal" value="<?php echo esc_attr($roadmap['goal'] ?? ''); ?>" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-mb-3 cnm-box-border">

    <label for="cnm-roadmap-form-horizon" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Target Horizon</label>
    <input type="text" id="cnm-roadmap-form-horizon" value="<?php echo esc_attr($roadmap['horizon'] ?? ''); ?>" placeholder="e.g. JEE Main 2027 &middot; Class XII" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border">

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-roadmap">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-save-roadmap">Save Roadmap</button>
    </div>
</dialog>

<!-- Modal 5: Edit Priority -->
<dialog id="cnm-modal-refocus-priority" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 id="cnm-priority-modal-heading" class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">Roadmap Priority</h2>
    
    <input type="hidden" id="cnm-priority-edit-id" value="">

    <label for="cnm-priority-form-title" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Priority Title</label>
    <input type="text" id="cnm-priority-form-title" placeholder="e.g. Friction & Free Body Diagrams" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-3 cnm-box-border">

    <label for="cnm-priority-form-outcome" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Explicit Verifiable Target Outcome</label>
    <textarea id="cnm-priority-form-outcome" rows="2" placeholder="e.g. Score >= 80% on 10-question mixed practice set" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-3 cnm-box-border"></textarea>

    <label for="cnm-priority-form-date" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Target Completion Date</label>
    <input type="date" id="cnm-priority-form-date" value="<?php echo esc_attr(date('Y-m-d', strtotime('+14 days'))); ?>" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border">

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-priority">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-save-priority">Save Priority</button>
    </div>
</dialog>

<!-- Modal 6: Declared Availability Hours -->
<dialog id="cnm-modal-refocus-availability" class="cnm-bg-hover cnm-text-primary cnm-border-strong cnm-radius-lg cnm-p-6 cnm-w-full cnm-shadow-md cnm-z-modal">
    <h2 class="cnm-fs-2xl cnm-mb-2 cnm-text-gold">&#9889; Study Availability</h2>
    <p class="mini cnm-mb-3 cnm-text-muted">Set your realistic declared weekly study capacity.</p>

    <label for="cnm-avail-weekly-hours" class="cnm-u-block cnm-fs-sm cnm-text-muted cnm-u-mb-1">Weekly Availability (Hours)</label>
    <input type="number" id="cnm-avail-weekly-hours" value="<?php echo esc_attr($declaredWeeklyHours); ?>" min="5" max="80" step="0.5" class="cnm-u-w-full cnm-bg-card cnm-text-primary cnm-border cnm-radius-sm cnm-p-2 cnm-u-mb-4 cnm-box-border">

    <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
        <button type="button" class="btn text cnm-text-muted" id="cnm-btn-cancel-avail">Cancel</button>
        <button type="button" class="btn primary" id="cnm-btn-save-avail">Save Availability</button>
    </div>
</dialog>
