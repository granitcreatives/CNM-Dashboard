<?php
/**
 * Partial: Power Planner Review Queue & Schedule Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewItemModal">
    <div class="cnm-modal-dialog cnm-s-maxw-540px">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title" id="reviewItemModalTitle">⚡ Add Review Item</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewItemModalBtn">&times;</button>
        </div>
        <form id="reviewItemForm" class="cnm-s-p-20px-24px">
            <input type="hidden" id="rqEditItemUid" value="">
            <input type="hidden" id="rqEditVersion" value="">
            <div id="rqItemConflictAlert" class="cnm-u-hidden cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p4 cnm-s-rad-8px cnm-s-p-12px-14px cnm-s-mb-14px cnm-s-fs-12px cnm-s-c-error-text">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between"><strong id="rqConflictMsg">Conflict: This item was modified by another update.</strong><button type="button" id="rqDismissConflictBtn" class="cnm-s-bg-none cnm-s-b-none cnm-s-c-white cnm-u-cursor-pointer cnm-s-fs-14px">✕</button></div>
                <div class="cnm-u-mt-1 cnm-s-fs-11px cnm-s-op-0p9">Your unsaved changes below are preserved. Click "Save Review Item" to overwrite with current version.</div>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqConceptTitle">Concept / Topic Title <span class="cnm-s-c-primary-gold">*</span></label><input type="text" id="rqConceptTitle" class="cnm-select cnm-u-w-full cnm-s-p-9px-12px" placeholder="e.g. Bernoulli Principle & Continuity Equation" required></div>
                <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3">
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqSubject">Subject</label><select id="rqSubject" class="cnm-select cnm-u-w-full" required><?php foreach ($activeSubjects as $subj): ?><option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option><?php endforeach; ?></select></div>
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqNextReviewDate">Next Review Date (Asia/Kolkata)</label><input type="date" id="rqNextReviewDate" class="cnm-select cnm-u-w-full cnm-s-p-8px-10px" value="<?php echo esc_attr($defaultReviewDate ?? date('Y-m-d', strtotime('+1 day'))); ?>" required></div>
                </div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqChapterLink">Chapter / Curriculum Link (Optional)</label><input type="text" id="rqChapterLink" class="cnm-select cnm-u-w-full cnm-s-p-9px-12px" placeholder="e.g. 05 Work Energy Power (or custom topic)"></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqRecallPrompt">Active Recall Prompt / Question (Optional)</label><textarea id="rqRecallPrompt" class="cnm-select cnm-u-w-full cnm-s-h-60px cnm-s-p-8px-10px" rows="2" placeholder="e.g. State the assumptions and formula for Bernoulli equation..."></textarea></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqShortNote">Saved Note / Answer (Hidden during initial recall attempt)</label><textarea id="rqShortNote" class="cnm-select cnm-u-w-full cnm-s-h-75px cnm-s-p-8px-10px" rows="3" placeholder="e.g. P + 1/2 rho v^2 + rho g h = const."></textarea></div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-5">
                <button type="button" class="cnm-btn-modal-cancel cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-rad-8px cnm-s-p-9px-18px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer" id="cancelReviewItemModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-9px-24px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-sh-0-4px-14px-rgba-212-175-55-0p35" id="saveReviewItemSubmitBtn">Save Review Item</button>
            </div>
        </form>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewRecallModal">
    <div class="cnm-modal-dialog cnm-s-maxw-580px">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px"><span class="cnm-s-fs-20px cnm-s-c-primary-gold">🧠</span><div><h3 class="cnm-modal-title cnm-u-m-0 cnm-s-fs-15px">Active Recall Review</h3><span id="recallItemMetaSubtitle" class="cnm-s-fs-11p5px cnm-s-c-text-muted">Concept Review</span></div></div>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewRecallModalBtn">&times;</button>
        </div>
        <div class="cnm-s-p-20px-24px cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
            <input type="hidden" id="recallModalItemUid" value=""><input type="hidden" id="recallModalCurrentIndex" value="0"><input type="hidden" id="recallModalSelectedResult" value="">
            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-10px cnm-s-p-14px-16px">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-s-g-10px cnm-s-mb-6px"><h4 id="recallModalConceptTitle" class="cnm-u-m-0 cnm-s-fs-15px cnm-s-fw-900 cnm-s-c-white">Concept Title</h4><span id="recallModalSubjectTag" class="cnm-task-tag cnm-u-shrink-0">Physics</span></div>
                <div class="cnm-u-flex cnm-u-gap-3 cnm-s-fs-11p5px cnm-s-c-text-secondary cnm-u-flex-wrap"><span id="recallModalIntervalText">Current Interval: <strong>1 day (Default)</strong></span><span id="recallModalNextDueText">Next Due: <strong>Tomorrow</strong></span></div>
            </div>
            <div class="cnm-s-bg-rgba-212-175-55-0p06 cnm-s-b-1px-solid-rgba-212-175-55-0p25 cnm-s-rad-10px cnm-s-p-14px-16px">
                <span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-s-c-primary-gold">1. Recall Prompt</span>
                <p id="recallModalPromptText" class="cnm-s-m-8px-0-0-0 cnm-s-fs-13p5px cnm-u-color-primary cnm-s-lh-1p45 cnm-u-font-semi">Prompt text...</p>
                <p class="cnm-s-m-8px-0-0-0 cnm-s-fs-11p5px cnm-s-c-text-muted cnm-s-fst-italic">Attempt to recall the principle, formula, or steps from memory before revealing the note below.</p>
            </div>
            <div id="rqRevealNoteTriggerWrap" class="cnm-u-text-center"><button type="button" id="rqRevealNoteBtn" class="cnm-s-bg-rgba-255-255-255-0p08 cnm-s-c-white cnm-s-b-1px-solid-rgba-255-255-255-0p2 cnm-s-rad-8px cnm-s-p-10px-24px cnm-s-fs-12p5px cnm-s-fw-800 cnm-u-cursor-pointer cnm-s-tr-all-0p2s-ease">👁️ Reveal Saved Note / Answer</button></div>
            <div id="rqRevealedNoteSection" class="cnm-u-hidden cnm-u-flex-col cnm-s-g-14px">
                <div class="cnm-s-bg-rgba-0-0-0-0p4 cnm-s-b-1px-solid-rgba-255-255-255-0p15 cnm-s-rad-10px cnm-s-p-14px-16px"><span class="cnm-s-fs-11px cnm-s-fw-800 cnm-s-tt-uppercase cnm-s-ls-0p5px-2 cnm-u-text-success">2. Saved Explanation / Key Notes</span><p id="recallModalSavedNoteText" class="cnm-s-m-8px-0-0-0 cnm-s-fs-13px cnm-u-color-primary cnm-s-lh-1p5 cnm-s-ws-pre-wrap">Saved note text...</p></div>
                <div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2"><span class="cnm-s-fs-12px cnm-s-fw-800 cnm-s-tt-uppercase cnm-s-c-white">3. Record Recall Result (Student-Reported)</span></div>
                    <div id="rqRecallOutcomeChoices" class="cnm-u-grid cnm-s-gtc-1fr-1fr-1fr cnm-u-gap-2">
                        <button type="button" class="cnm-recall-choice-btn cnm-s-bg-rgba-239-68-68-0p1 cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-s-rad-8px cnm-s-p-10px-8px cnm-u-cursor-pointer cnm-u-text-center cnm-s-tr-all-0p2s-ease" data-outcome="could_not_recall"><div class="cnm-s-fs-18px cnm-s-mb-3px">❌</div><div class="cnm-s-fs-11p5px cnm-s-fw-800 cnm-s-c-error-text">Could Not Recall</div><div class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-mt-2px">Reset to 1d (Index 0)</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-s-bg-rgba-245-158-11-0p1 cnm-s-b-1px-solid-rgba-245-158-11-0p3 cnm-s-rad-8px cnm-s-p-10px-8px cnm-u-cursor-pointer cnm-u-text-center cnm-s-tr-all-0p2s-ease" data-outcome="partly_recalled"><div class="cnm-s-fs-18px cnm-s-mb-3px">⚠️</div><div class="cnm-s-fs-11p5px cnm-s-fw-800 cnm-s-c-amber-bright">Partly Recalled</div><div class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-mt-2px">Retain current interval</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-s-bg-rgba-16-185-129-0p1 cnm-s-b-1px-solid-rgba-16-185-129-0p3 cnm-s-rad-8px cnm-s-p-10px-8px cnm-u-cursor-pointer cnm-u-text-center cnm-s-tr-all-0p2s-ease" data-outcome="recalled_independently"><div class="cnm-s-fs-18px cnm-s-mb-3px">✅</div><div class="cnm-s-fs-11p5px cnm-s-fw-800 cnm-u-text-success">Recalled Independently</div><div class="cnm-u-text-10 cnm-s-c-text-muted cnm-s-mt-2px">Advance 1 step (cap 30d)</div></button>
                    </div>
                </div>
                <div id="rqSchedulePreviewSection" class="cnm-u-hidden cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-212-175-55-0p25 cnm-s-rad-8px cnm-s-p-12px-14px">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                        <div><span class="cnm-s-fs-11px cnm-u-font-bold cnm-s-c-text-muted cnm-s-tt-uppercase">Proposed Next Date</span><div id="rqProposedDateLabel" class="cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-primary-gold">2026-10-20 (3 days)</div></div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><label for="rqCustomNextDateInput" class="cnm-s-fs-11px cnm-s-c-text-secondary">Override Date:</label><input type="date" id="rqCustomNextDateInput" class="cnm-select cnm-s-p-4px-8px cnm-s-fs-11p5px cnm-s-rad-6px"></div>
                    </div>
                    <p class="cnm-s-m-6px-0-0-0 cnm-s-fs-10p5px cnm-s-c-text-muted cnm-s-lh-1p35">Default intervals (1, 3, 7, 14, 30 calendar days) are editable scheduling defaults, not scientifically optimized predictions.</p>
                </div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-1">
                <button type="button" class="cnm-btn-modal-cancel cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-rad-8px cnm-s-p-9px-18px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer" id="cancelReviewRecallModalBtn">Close</button>
                <button type="button" class="cnm-btn-modal-save cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-9px-24px cnm-s-fs-13px cnm-u-cursor-disabled cnm-s-op-0p5" id="submitRecallOutcomeBtn" disabled>Submit Review</button>
            </div>
        </div>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="scheduleRevisionTaskModal">
    <div class="cnm-modal-dialog cnm-s-maxw-480px">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px"><span class="cnm-s-fs-18px cnm-s-c-primary-gold">📅</span><h3 class="cnm-modal-title cnm-u-m-0 cnm-s-fs-15px">Schedule Revision Task</h3></div>
            <button type="button" class="cnm-modal-close-btn" id="closeSchedTaskModalBtn">&times;</button>
        </div>
        <form id="scheduleRevisionTaskForm" class="cnm-s-p-20px-24px cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
            <input type="hidden" id="schedTaskItemUid" value="">
            <div id="schedTaskDuplicateAlert" class="cnm-u-hidden cnm-s-bg-rgba-245-158-11-0p15 cnm-s-b-1px-solid-rgba-245-158-11-0p4 cnm-s-rad-8px cnm-s-p-10px-12px cnm-s-fs-12px cnm-s-c-amber-bright"><span id="schedTaskDuplicateMsg">A revision task for this concept is already scheduled on this date.</span></div>
            <div class="cnm-s-bg-rgba-0-0-0-0p3 cnm-s-b-1px-solid-rgba-255-255-255-0p1 cnm-s-rad-8px cnm-s-p-12px-14px"><div id="schedTaskConceptTitle" class="cnm-s-fs-14px cnm-s-fw-800 cnm-s-c-white">Concept Title</div><div id="schedTaskSubject" class="cnm-s-fs-11p5px cnm-s-c-primary-gold cnm-s-mt-2px">Subject</div></div>
            <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3">
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDateInput">Date <span class="cnm-s-c-primary-gold">*</span></label><input type="date" id="schedTaskDateInput" class="cnm-select cnm-u-w-full cnm-s-p-8px-10px" required></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskSlotSelect">Time Slot <span class="cnm-s-c-primary-gold">*</span></label><select id="schedTaskSlotSelect" class="cnm-select cnm-u-w-full" required><?php foreach ($timeBlocks as $bName => $bMeta): ?><option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option><?php endforeach; ?></select></div>
            </div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDurationSelect">Estimated Duration</label><select id="schedTaskDurationSelect" class="cnm-select cnm-u-w-full"><option value="30">30 mins</option><option value="45" selected>45 mins</option><option value="60">60 mins (1 hr)</option><option value="90">90 mins (1.5 hrs)</option></select></div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskNotesInput">Task Notes / Objective</label><textarea id="schedTaskNotesInput" class="cnm-select cnm-u-w-full cnm-s-h-55px cnm-s-p-8px-10px" rows="2"></textarea></div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-s-mt-6px">
                <button type="button" class="cnm-btn-modal-cancel cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-rad-8px cnm-s-p-9px-18px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer" id="cancelSchedTaskModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-9px-24px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-sh-0-4px-14px-rgba-212-175-55-0p35" id="submitSchedTaskBtn">Add to Planner</button>
            </div>
        </form>
    </div>
</div>
