<?php
/**
 * Partial: Power Planner Review Queue & Schedule Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewItemModal">
    <div class="cnm-modal-dialog cnm-max-w-md">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title" id="reviewItemModalTitle">⚡ Add Review Item</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewItemModalBtn">&times;</button>
        </div>
        <form id="reviewItemForm" class="cnm-pad-card">
            <input type="hidden" id="rqEditItemUid" value="">
            <input type="hidden" id="rqEditVersion" value="">
            <div id="rqItemConflictAlert" class="cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-radius-ctrl cnm-pad-card-sm cnm-mb-3 cnm-fs-sm cnm-text-error">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between"><strong id="rqConflictMsg">Conflict: This item was modified by another update.</strong><button type="button" id="rqDismissConflictBtn" class="cnm-bg-transparent cnm-border-none cnm-text-white cnm-u-cursor-pointer cnm-fs-base">✕</button></div>
                <div class="cnm-u-mt-1 cnm-fs-xs cnm-opacity-85">Your unsaved changes below are preserved. Click "Save Review Item" to overwrite with current version.</div>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-gap-3">
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqConceptTitle">Concept / Topic Title <span class="cnm-text-gold">*</span></label><input type="text" id="rqConceptTitle" class="cnm-select cnm-u-w-full cnm-pad-input" placeholder="e.g. Bernoulli Principle & Continuity Equation" required></div>
                <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3">
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqSubject">Subject</label><select id="rqSubject" class="cnm-select cnm-u-w-full" required><?php foreach ($activeSubjects as $subj): ?><option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option><?php endforeach; ?></select></div>
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqNextReviewDate">Next Review Date (Asia/Kolkata)</label><input type="date" id="rqNextReviewDate" class="cnm-select cnm-u-w-full cnm-pad-btn-sm" value="<?php echo esc_attr($defaultReviewDate ?? date('Y-m-d', strtotime('+1 day'))); ?>" required></div>
                </div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqChapterLink">Chapter / Curriculum Link (Optional)</label><input type="text" id="rqChapterLink" class="cnm-select cnm-u-w-full cnm-pad-input" placeholder="e.g. 05 Work Energy Power (or custom topic)"></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqRecallPrompt">Active Recall Prompt / Question (Optional)</label><textarea id="rqRecallPrompt" class="cnm-select cnm-u-w-full cnm-h-avatar-lg cnm-pad-btn-sm" rows="2" placeholder="e.g. State the assumptions and formula for Bernoulli equation..."></textarea></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqShortNote">Saved Note / Answer (Hidden during initial recall attempt)</label><textarea id="rqShortNote" class="cnm-select cnm-u-w-full cnm-h-avatar-lg cnm-pad-btn-sm" rows="3" placeholder="e.g. P + 1/2 rho v^2 + rho g h = const."></textarea></div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-mt-5">
                <button type="button" class="cnm-btn-modal-cancel cnm-bg-subtle cnm-u-color-primary cnm-border cnm-radius-ctrl cnm-pad-btn cnm-fs-sm cnm-u-font-bold cnm-u-cursor-pointer" id="cancelReviewItemModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-ctrl cnm-pad-btn-lg cnm-fs-md cnm-u-cursor-pointer cnm-shadow-sm" id="saveReviewItemSubmitBtn">Save Review Item</button>
            </div>
        </form>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewRecallModal">
    <div class="cnm-modal-dialog cnm-max-w-md">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2"><span class="cnm-fs-2xl cnm-text-gold">🧠</span><div><h3 class="cnm-modal-title cnm-u-m-0 cnm-fs-body">Active Recall Review</h3><span id="recallItemMetaSubtitle" class="cnm-fs-xs cnm-text-muted">Concept Review</span></div></div>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewRecallModalBtn">&times;</button>
        </div>
        <div class="cnm-pad-card cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
            <input type="hidden" id="recallModalItemUid" value=""><input type="hidden" id="recallModalCurrentIndex" value="0"><input type="hidden" id="recallModalSelectedResult" value="">
            <div class="cnm-bg-inset cnm-border cnm-radius-md cnm-pad-card-sm">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-2 cnm-mb-2"><h4 id="recallModalConceptTitle" class="cnm-u-m-0 cnm-fs-body cnm-fw-black cnm-text-white">Concept Title</h4><span id="recallModalSubjectTag" class="cnm-task-tag cnm-u-shrink-0">Physics</span></div>
                <div class="cnm-u-flex cnm-u-gap-3 cnm-fs-xs cnm-text-secondary cnm-u-flex-wrap"><span id="recallModalIntervalText">Current Interval: <strong>1 day (Default)</strong></span><span id="recallModalNextDueText">Next Due: <strong>Tomorrow</strong></span></div>
            </div>
            <div class="cnm-bg-gold-tint cnm-border-gold cnm-radius-md cnm-pad-card-sm">
                <span class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-tracking-wide cnm-text-gold">1. Recall Prompt</span>
                <p id="recallModalPromptText" class="cnm-mt-2 cnm-fs-md cnm-u-color-primary cnm-leading-snug cnm-u-font-semi">Prompt text...</p>
                <p class="cnm-mt-2 cnm-fs-xs cnm-text-muted cnm-italic">Attempt to recall the principle, formula, or steps from memory before revealing the note below.</p>
            </div>
            <div id="rqRevealNoteTriggerWrap" class="cnm-u-text-center"><button type="button" id="rqRevealNoteBtn" class="cnm-bg-subtle cnm-text-white cnm-border cnm-radius-ctrl cnm-pad-btn-lg cnm-fs-sm cnm-fw-extrabold cnm-u-cursor-pointer cnm-transition">👁️ Reveal Saved Note / Answer</button></div>
            <div id="rqRevealedNoteSection" class="cnm-u-hidden cnm-u-flex-col cnm-gap-3">
                <div class="cnm-bg-inset cnm-border cnm-radius-md cnm-pad-card-sm"><span class="cnm-fs-xs cnm-fw-extrabold cnm-uppercase cnm-tracking-wide cnm-u-text-success">2. Saved Explanation / Key Notes</span><p id="recallModalSavedNoteText" class="cnm-mt-2 cnm-fs-md cnm-u-color-primary cnm-leading-normal cnm-pre-wrap">Saved note text...</p></div>
                <div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2"><span class="cnm-fs-sm cnm-fw-extrabold cnm-uppercase cnm-text-white">3. Record Recall Result (Student-Reported)</span></div>
                    <div id="rqRecallOutcomeChoices" class="cnm-u-grid cnm-grid-3 cnm-u-gap-2">
                        <button type="button" class="cnm-recall-choice-btn cnm-bg-error-soft cnm-border-error cnm-radius-ctrl cnm-pad-input cnm-u-cursor-pointer cnm-u-text-center cnm-transition" data-outcome="could_not_recall"><div class="cnm-fs-xl cnm-mb-1">❌</div><div class="cnm-fs-xs cnm-fw-extrabold cnm-text-error">Could Not Recall</div><div class="cnm-u-text-10 cnm-text-muted cnm-mt-1">Reset to 1d (Index 0)</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-bg-gold-soft cnm-border-warning cnm-radius-ctrl cnm-pad-input cnm-u-cursor-pointer cnm-u-text-center cnm-transition" data-outcome="partly_recalled"><div class="cnm-fs-xl cnm-mb-1">⚠️</div><div class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold-strong">Partly Recalled</div><div class="cnm-u-text-10 cnm-text-muted cnm-mt-1">Retain current interval</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-bg-success-soft cnm-border-success cnm-radius-ctrl cnm-pad-input cnm-u-cursor-pointer cnm-u-text-center cnm-transition" data-outcome="recalled_independently"><div class="cnm-fs-xl cnm-mb-1">✅</div><div class="cnm-fs-xs cnm-fw-extrabold cnm-u-text-success">Recalled Independently</div><div class="cnm-u-text-10 cnm-text-muted cnm-mt-1">Advance 1 step (cap 30d)</div></button>
                    </div>
                </div>
                <div id="rqSchedulePreviewSection" class="cnm-u-hidden cnm-bg-inset cnm-border-gold cnm-radius-ctrl cnm-pad-card-sm">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                        <div><span class="cnm-fs-xs cnm-u-font-bold cnm-text-muted cnm-uppercase">Proposed Next Date</span><div id="rqProposedDateLabel" class="cnm-fs-md cnm-fw-extrabold cnm-text-gold">2026-10-20 (3 days)</div></div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><label for="rqCustomNextDateInput" class="cnm-fs-xs cnm-text-secondary">Override Date:</label><input type="date" id="rqCustomNextDateInput" class="cnm-select cnm-pad-chip cnm-fs-xs cnm-radius-sm"></div>
                    </div>
                    <p class="cnm-mt-2 cnm-fs-2xs cnm-text-muted cnm-leading-snug">Default intervals (1, 3, 7, 14, 30 calendar days) are editable scheduling defaults, not scientifically optimized predictions.</p>
                </div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-mt-1">
                <button type="button" class="cnm-btn-modal-cancel cnm-bg-subtle cnm-u-color-primary cnm-border cnm-radius-ctrl cnm-pad-btn cnm-fs-sm cnm-u-font-bold cnm-u-cursor-pointer" id="cancelReviewRecallModalBtn">Close</button>
                <button type="button" class="cnm-btn-modal-save cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-ctrl cnm-pad-btn-lg cnm-fs-md cnm-u-cursor-disabled cnm-opacity-40" id="submitRecallOutcomeBtn" disabled>Submit Review</button>
            </div>
        </div>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="scheduleRevisionTaskModal">
    <div class="cnm-modal-dialog cnm-max-w-sm">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2"><span class="cnm-fs-xl cnm-text-gold">📅</span><h3 class="cnm-modal-title cnm-u-m-0 cnm-fs-body">Schedule Revision Task</h3></div>
            <button type="button" class="cnm-modal-close-btn" id="closeSchedTaskModalBtn">&times;</button>
        </div>
        <form id="scheduleRevisionTaskForm" class="cnm-pad-card cnm-u-flex cnm-u-flex-col cnm-gap-3">
            <input type="hidden" id="schedTaskItemUid" value="">
            <div id="schedTaskDuplicateAlert" class="cnm-u-hidden cnm-bg-gold-soft cnm-border-warning cnm-radius-ctrl cnm-pad-input cnm-fs-sm cnm-text-gold-strong"><span id="schedTaskDuplicateMsg">A revision task for this concept is already scheduled on this date.</span></div>
            <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-pad-card-sm"><div id="schedTaskConceptTitle" class="cnm-fs-base cnm-fw-extrabold cnm-text-white">Concept Title</div><div id="schedTaskSubject" class="cnm-fs-xs cnm-text-gold cnm-mt-1">Subject</div></div>
            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3">
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDateInput">Date <span class="cnm-text-gold">*</span></label><input type="date" id="schedTaskDateInput" class="cnm-select cnm-u-w-full cnm-pad-btn-sm" required></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskSlotSelect">Time Slot <span class="cnm-text-gold">*</span></label><select id="schedTaskSlotSelect" class="cnm-select cnm-u-w-full" required><?php foreach ($timeBlocks as $bName => $bMeta): ?><option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option><?php endforeach; ?></select></div>
            </div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDurationSelect">Estimated Duration</label><select id="schedTaskDurationSelect" class="cnm-select cnm-u-w-full"><option value="30">30 mins</option><option value="45" selected>45 mins</option><option value="60">60 mins (1 hr)</option><option value="90">90 mins (1.5 hrs)</option></select></div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskNotesInput">Task Notes / Objective</label><textarea id="schedTaskNotesInput" class="cnm-select cnm-u-w-full cnm-h-avatar-lg cnm-pad-btn-sm" rows="2"></textarea></div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-mt-2">
                <button type="button" class="cnm-btn-modal-cancel cnm-bg-subtle cnm-u-color-primary cnm-border cnm-radius-ctrl cnm-pad-btn cnm-fs-sm cnm-u-font-bold cnm-u-cursor-pointer" id="cancelSchedTaskModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-bg-gold-soft cnm-text-gold-ink cnm-fw-black cnm-border-none cnm-radius-ctrl cnm-pad-btn-lg cnm-fs-md cnm-u-cursor-pointer cnm-shadow-sm" id="submitSchedTaskBtn">Add to Planner</button>
            </div>
        </form>
    </div>
</div>
