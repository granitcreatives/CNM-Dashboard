<?php
/**
 * Partial: Power Planner Review Queue & Schedule Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewItemModal">
    <div class="cnm-modal-dialog cnm-u-x7da948">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title" id="reviewItemModalTitle">⚡ Add Review Item</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewItemModalBtn">&times;</button>
        </div>
        <form id="reviewItemForm" class="cnm-u-xb516f2">
            <input type="hidden" id="rqEditItemUid" value="">
            <input type="hidden" id="rqEditVersion" value="">
            <div id="rqItemConflictAlert" class="cnm-u-hidden cnm-u-x17b4cc cnm-u-x6dbe2f cnm-u-x76ed9a cnm-u-x3ba727 cnm-u-x390758 cnm-u-x7a4594 cnm-u-x8b328e">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between"><strong id="rqConflictMsg">Conflict: This item was modified by another update.</strong><button type="button" id="rqDismissConflictBtn" class="cnm-u-x44a448 cnm-u-x067d8a cnm-u-xbbd2b8 cnm-u-x8410c9 cnm-u-xdf6710">✕</button></div>
                <div class="cnm-u-mt-1 cnm-u-xe9e0e4 cnm-u-x4bc24a">Your unsaved changes below are preserved. Click "Save Review Item" to overwrite with current version.</div>
            </div>
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqConceptTitle">Concept / Topic Title <span class="cnm-u-x38ae72">*</span></label><input type="text" id="rqConceptTitle" class="cnm-select cnm-u-w-full cnm-u-xf83d26" placeholder="e.g. Bernoulli Principle & Continuity Equation" required></div>
                <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-3">
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqSubject">Subject</label><select id="rqSubject" class="cnm-select cnm-u-w-full" required><?php foreach ($activeSubjects as $subj): ?><option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option><?php endforeach; ?></select></div>
                    <div class="cnm-form-group"><label class="cnm-form-label" for="rqNextReviewDate">Next Review Date (Asia/Kolkata)</label><input type="date" id="rqNextReviewDate" class="cnm-select cnm-u-w-full cnm-u-x24a4ec" value="<?php echo esc_attr($defaultReviewDate ?? date('Y-m-d', strtotime('+1 day'))); ?>" required></div>
                </div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqChapterLink">Chapter / Curriculum Link (Optional)</label><input type="text" id="rqChapterLink" class="cnm-select cnm-u-w-full cnm-u-xf83d26" placeholder="e.g. 05 Work Energy Power (or custom topic)"></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqRecallPrompt">Active Recall Prompt / Question (Optional)</label><textarea id="rqRecallPrompt" class="cnm-select cnm-u-w-full cnm-u-x425edc cnm-u-x24a4ec" rows="2" placeholder="e.g. State the assumptions and formula for Bernoulli equation..."></textarea></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="rqShortNote">Saved Note / Answer (Hidden during initial recall attempt)</label><textarea id="rqShortNote" class="cnm-select cnm-u-w-full cnm-u-x071f2a cnm-u-x24a4ec" rows="3" placeholder="e.g. P + 1/2 rho v^2 + rho g h = const."></textarea></div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-mt-5">
                <button type="button" class="cnm-btn-modal-cancel cnm-u-x99cb54 cnm-u-x1a1048 cnm-u-x701142 cnm-u-x76ed9a cnm-u-x8f5f2e cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9" id="cancelReviewItemModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-xc27d19 cnm-u-xeefff2 cnm-u-x8410c9 cnm-u-x751816" id="saveReviewItemSubmitBtn">Save Review Item</button>
            </div>
        </form>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="reviewRecallModal">
    <div class="cnm-modal-dialog cnm-u-x5eb543">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b"><span class="cnm-u-x4ef9d2 cnm-u-x38ae72">🧠</span><div><h3 class="cnm-modal-title cnm-u-m-0 cnm-u-xf11276">Active Recall Review</h3><span id="recallItemMetaSubtitle" class="cnm-u-x556be5 cnm-u-xbf4b67">Concept Review</span></div></div>
            <button type="button" class="cnm-modal-close-btn" id="closeReviewRecallModalBtn">&times;</button>
        </div>
        <div class="cnm-u-xb516f2 cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
            <input type="hidden" id="recallModalItemUid" value=""><input type="hidden" id="recallModalCurrentIndex" value="0"><input type="hidden" id="recallModalSelectedResult" value="">
            <div class="cnm-u-x5ef3be cnm-u-x82d3c8 cnm-u-x420aab cnm-u-xae39ed">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-xa6798b cnm-u-x4feedf"><h4 id="recallModalConceptTitle" class="cnm-u-m-0 cnm-u-xf11276 cnm-u-x1b959d cnm-u-xbbd2b8">Concept Title</h4><span id="recallModalSubjectTag" class="cnm-task-tag cnm-u-xc2bafe">Physics</span></div>
                <div class="cnm-u-flex cnm-u-gap-3 cnm-u-x556be5 cnm-u-x0f6b1e cnm-u-flex-wrap"><span id="recallModalIntervalText">Current Interval: <strong>1 day (Default)</strong></span><span id="recallModalNextDueText">Next Due: <strong>Tomorrow</strong></span></div>
            </div>
            <div class="cnm-u-xe9ab6a cnm-u-x20f4ac cnm-u-x420aab cnm-u-xae39ed">
                <span class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-x38ae72">1. Recall Prompt</span>
                <p id="recallModalPromptText" class="cnm-u-x96d8ce cnm-u-x309466 cnm-u-x1a1048 cnm-u-xda9c52 cnm-u-font-semi">Prompt text...</p>
                <p class="cnm-u-x96d8ce cnm-u-x556be5 cnm-u-xbf4b67 cnm-u-xb99638">Attempt to recall the principle, formula, or steps from memory before revealing the note below.</p>
            </div>
            <div id="rqRevealNoteTriggerWrap" class="cnm-u-text-center"><button type="button" id="rqRevealNoteBtn" class="cnm-u-x0881c5 cnm-u-xbbd2b8 cnm-u-x20f19d cnm-u-x76ed9a cnm-u-x59646f cnm-u-xad2a2a cnm-u-x6b1af0 cnm-u-x8410c9 cnm-u-x4e108a">👁️ Reveal Saved Note / Answer</button></div>
            <div id="rqRevealedNoteSection" class="cnm-u-hidden cnm-u-flex-col cnm-u-x1e4e71">
                <div class="cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-x420aab cnm-u-xae39ed"><span class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x4342a5 cnm-u-x5db9ed cnm-u-x254d0c">2. Saved Explanation / Key Notes</span><p id="recallModalSavedNoteText" class="cnm-u-x96d8ce cnm-u-xeefff2 cnm-u-x1a1048 cnm-u-xc09af2 cnm-u-x17d8c5">Saved note text...</p></div>
                <div>
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2"><span class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-x4342a5 cnm-u-xbbd2b8">3. Record Recall Result (Student-Reported)</span></div>
                    <div id="rqRecallOutcomeChoices" class="cnm-u-grid cnm-u-xbbd9b2 cnm-u-gap-2">
                        <button type="button" class="cnm-recall-choice-btn cnm-u-x4a7a8c cnm-u-xf0c6ea cnm-u-x76ed9a cnm-u-x74f0f7 cnm-u-x8410c9 cnm-u-text-center cnm-u-x4e108a" data-outcome="could_not_recall"><div class="cnm-u-x35868d cnm-u-x6c1e6a">❌</div><div class="cnm-u-x556be5 cnm-u-x6b1af0 cnm-u-x8b328e">Could Not Recall</div><div class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-xaeb83f">Reset to 1d (Index 0)</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-u-x151b67 cnm-u-x1f3c95 cnm-u-x76ed9a cnm-u-x74f0f7 cnm-u-x8410c9 cnm-u-text-center cnm-u-x4e108a" data-outcome="partly_recalled"><div class="cnm-u-x35868d cnm-u-x6c1e6a">⚠️</div><div class="cnm-u-x556be5 cnm-u-x6b1af0 cnm-u-xa13c09">Partly Recalled</div><div class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-xaeb83f">Retain current interval</div></button>
                        <button type="button" class="cnm-recall-choice-btn cnm-u-x042a75 cnm-u-x8add7f cnm-u-x76ed9a cnm-u-x74f0f7 cnm-u-x8410c9 cnm-u-text-center cnm-u-x4e108a" data-outcome="recalled_independently"><div class="cnm-u-x35868d cnm-u-x6c1e6a">✅</div><div class="cnm-u-x556be5 cnm-u-x6b1af0 cnm-u-x254d0c">Recalled Independently</div><div class="cnm-u-xcdc34a cnm-u-xbf4b67 cnm-u-xaeb83f">Advance 1 step (cap 30d)</div></button>
                    </div>
                </div>
                <div id="rqSchedulePreviewSection" class="cnm-u-hidden cnm-u-x5ef3be cnm-u-x20f4ac cnm-u-x76ed9a cnm-u-x3ba727">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-u-gap-2">
                        <div><span class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-xbf4b67 cnm-u-x4342a5">Proposed Next Date</span><div id="rqProposedDateLabel" class="cnm-u-x309466 cnm-u-x6b1af0 cnm-u-x38ae72">2026-10-20 (3 days)</div></div>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2"><label for="rqCustomNextDateInput" class="cnm-u-xe9e0e4 cnm-u-x0f6b1e">Override Date:</label><input type="date" id="rqCustomNextDateInput" class="cnm-select cnm-u-xc19378 cnm-u-x556be5 cnm-u-xb08f71"></div>
                    </div>
                    <p class="cnm-u-x8705c6 cnm-u-x05998e cnm-u-xbf4b67 cnm-u-xc86ad6">Default intervals (1, 3, 7, 14, 30 calendar days) are editable scheduling defaults, not scientifically optimized predictions.</p>
                </div>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-mt-1">
                <button type="button" class="cnm-btn-modal-cancel cnm-u-x99cb54 cnm-u-x1a1048 cnm-u-x701142 cnm-u-x76ed9a cnm-u-x8f5f2e cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9" id="cancelReviewRecallModalBtn">Close</button>
                <button type="button" class="cnm-btn-modal-save cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-xc27d19 cnm-u-xeefff2 cnm-u-xeba8ef cnm-u-xdb9ab8" id="submitRecallOutcomeBtn" disabled>Submit Review</button>
            </div>
        </div>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="scheduleRevisionTaskModal">
    <div class="cnm-modal-dialog cnm-u-xd34b0d">
        <div class="cnm-modal-header">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b"><span class="cnm-u-x35868d cnm-u-x38ae72">📅</span><h3 class="cnm-modal-title cnm-u-m-0 cnm-u-xf11276">Schedule Revision Task</h3></div>
            <button type="button" class="cnm-modal-close-btn" id="closeSchedTaskModalBtn">&times;</button>
        </div>
        <form id="scheduleRevisionTaskForm" class="cnm-u-xb516f2 cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
            <input type="hidden" id="schedTaskItemUid" value="">
            <div id="schedTaskDuplicateAlert" class="cnm-u-hidden cnm-u-xb39f5c cnm-u-xf495aa cnm-u-x76ed9a cnm-u-x96bfe9 cnm-u-x7a4594 cnm-u-xa13c09"><span id="schedTaskDuplicateMsg">A revision task for this concept is already scheduled on this date.</span></div>
            <div class="cnm-u-x5ef3be cnm-u-x82d3c8 cnm-u-x76ed9a cnm-u-x3ba727"><div id="schedTaskConceptTitle" class="cnm-u-xdf6710 cnm-u-x6b1af0 cnm-u-xbbd2b8">Concept Title</div><div id="schedTaskSubject" class="cnm-u-x556be5 cnm-u-x38ae72 cnm-u-xaeb83f">Subject</div></div>
            <div class="cnm-u-grid cnm-u-x80ed41 cnm-u-gap-3">
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDateInput">Date <span class="cnm-u-x38ae72">*</span></label><input type="date" id="schedTaskDateInput" class="cnm-select cnm-u-w-full cnm-u-x24a4ec" required></div>
                <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskSlotSelect">Time Slot <span class="cnm-u-x38ae72">*</span></label><select id="schedTaskSlotSelect" class="cnm-select cnm-u-w-full" required><?php foreach ($timeBlocks as $bName => $bMeta): ?><option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option><?php endforeach; ?></select></div>
            </div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskDurationSelect">Estimated Duration</label><select id="schedTaskDurationSelect" class="cnm-select cnm-u-w-full"><option value="30">30 mins</option><option value="45" selected>45 mins</option><option value="60">60 mins (1 hr)</option><option value="90">90 mins (1.5 hrs)</option></select></div>
            <div class="cnm-form-group"><label class="cnm-form-label" for="schedTaskNotesInput">Task Notes / Objective</label><textarea id="schedTaskNotesInput" class="cnm-select cnm-u-w-full cnm-u-xa51f7f cnm-u-x24a4ec" rows="2"></textarea></div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-x082f6e">
                <button type="button" class="cnm-btn-modal-cancel cnm-u-x99cb54 cnm-u-x1a1048 cnm-u-x701142 cnm-u-x76ed9a cnm-u-x8f5f2e cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9" id="cancelSchedTaskModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-xc27d19 cnm-u-xeefff2 cnm-u-x8410c9 cnm-u-x751816" id="submitSchedTaskBtn">Add to Planner</button>
            </div>
        </form>
    </div>
</div>
