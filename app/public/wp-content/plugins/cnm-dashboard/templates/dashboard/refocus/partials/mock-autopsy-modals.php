<?php
/**
 * Partial: REFOCUS Mock Autopsy Entry, Schedule, Review Queue & Follow-up Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- MODAL 1: FAST MISTAKE ENTRY / EDIT MODAL -->
<div id="cnmMistakeModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
    <div class="cnm-autopsy-modal-box">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3">
            <h3 id="cnmMistakeModalTitle" class="cnm-fs-lg cnm-fw-extrabold cnm-u-text-gold cnm-u-m-0">
                ⚡ Fast Mistake Entry
            </h3>
            <button type="button" class="cnm-autopsy-btn-secondary cnm-pad-chip" id="cnmBtnCloseMistakeModal">✕</button>
        </div>

        <form id="cnmMistakeForm">
            <input type="hidden" id="entryUidInput" name="entry_uid" value="">
            
            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3 cnm-u-mb-3">
                <div class="cnm-autopsy-form-row">
                    <label for="questionRefInput">Question Ref / Number *</label>
                    <input type="text" id="questionRefInput" class="cnm-autopsy-input" placeholder="e.g. Q14" required>
                </div>
                <div class="cnm-autopsy-form-row">
                    <label for="subjectInput">Subject *</label>
                    <select id="subjectInput" class="cnm-autopsy-select" required>
                        <option value="Physics">Physics</option>
                        <option value="Chemistry">Chemistry</option>
                        <option value="Mathematics">Mathematics</option>
                        <option value="Biology">Biology</option>
                    </select>
                </div>
            </div>

            <div class="cnm-u-grid cnm-grid-split cnm-u-gap-3 cnm-u-mb-3">
                <div class="cnm-autopsy-form-row">
                    <label for="chapterLinkInput">Canonical Chapter / Topic (Optional)</label>
                    <input type="text" id="chapterLinkInput" class="cnm-autopsy-input" placeholder="e.g. 04 Chemical Kinetics">
                </div>
                <div class="cnm-autopsy-form-row">
                    <label for="questionTypeInput">Question Type</label>
                    <select id="questionTypeInput" class="cnm-autopsy-select">
                        <option value="MCQ Single">MCQ Single</option>
                        <option value="MCQ Multi">MCQ Multi</option>
                        <option value="Numerical">Numerical</option>
                        <option value="Subjective">Subjective</option>
                    </select>
                </div>
            </div>

            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3 cnm-u-mb-3">
                <div class="cnm-autopsy-form-row">
                    <label for="outcomeInput">Outcome *</label>
                    <select id="outcomeInput" class="cnm-autopsy-select" required>
                        <option value="incorrect">Incorrect</option>
                        <option value="unattempted">Unattempted</option>
                        <option value="partially_correct">Partially Correct</option>
                        <option value="correct">Correct</option>
                        <option value="unknown">Unknown</option>
                    </select>
                </div>
                <div class="cnm-autopsy-form-row cnm-u-hidden" id="unattemptedReasonWrap">
                    <label for="unattemptedReasonInput">Unattempted Reason</label>
                    <select id="unattemptedReasonInput" class="cnm-autopsy-select">
                        <option value="skipped">Skipped (Intentional Selection)</option>
                        <option value="not_reached">Not Reached (Ran out of time)</option>
                        <option value="attempted_incorrect">Attempted Incorrect / Abandoned</option>
                        <option value="time_out">Time Out on Question</option>
                        <option value="other">Other</option>
                    </select>
                </div>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label for="primaryCauseInput">Single Primary Cause *</label>
                <select id="primaryCauseInput" class="cnm-autopsy-select" required>
                    <?php foreach (\CNM\Dashboard\Database\MockAutopsyRepository::PRIMARY_CAUSES as $pc): ?>
                        <option value="<?php echo esc_attr($pc); ?>"><?php echo esc_html($pc); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Marks Math Section -->
            <div class="cnm-bg-inset cnm-border cnm-radius-ctrl cnm-p-3 cnm-u-mb-3">
                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                    <span class="cnm-fs-xs cnm-u-font-bold cnm-u-text-gold cnm-uppercase">Marks Accounting</span>
                    <label class="cnm-fs-xs cnm-u-color-muted cnm-u-flex cnm-u-items-center cnm-u-gap-1 cnm-u-cursor-pointer">
                        <input type="checkbox" id="hasMarkingDataInput" checked> Include marking data
                    </label>
                </div>

                <div id="markingFieldsWrap" class="cnm-u-grid cnm-grid-2 cnm-u-gap-3">
                    <div class="cnm-autopsy-form-row">
                        <label for="maxMarksInput">Max Marks</label>
                        <input type="number" step="0.5" id="maxMarksInput" class="cnm-autopsy-input" value="4.0">
                    </div>
                    <div class="cnm-autopsy-form-row">
                        <label for="awardedMarksInput">Awarded Marks</label>
                        <input type="number" step="0.5" id="awardedMarksInput" class="cnm-autopsy-input" value="-1.0">
                    </div>
                </div>
                <div id="marksPreviewBox" class="cnm-fs-xs cnm-u-color-muted cnm-u-mt-2 cnm-border-t cnm-pt-2">
                    Preview: <strong>5.0 Marks Difference</strong> = 4.0 Unearned + 1.0 Negative Penalty
                </div>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label for="whatHappenedInput">What Happened? (Diagnosis / Explanation)</label>
                <textarea id="whatHappenedInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Inverted the numerator/denominator in the rate law calculation..."></textarea>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label for="correctiveActionInput">What Will I Do Differently? (Corrective Action)</label>
                <textarea id="correctiveActionInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Always write down the algebraic expression before plugging in numerical constants."></textarea>
            </div>

            <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2 cnm-u-mt-4 cnm-border-t cnm-pt-3">
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelMistakeModal">Cancel</button>
                <button type="submit" class="cnm-autopsy-btn-gold" id="cnmBtnSaveMistake">
                    💾 Save Mistake Entry
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: SCHEDULE CORRECTIVE TASK IN PLANNER -->
<div id="cnmScheduleTaskModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
    <div class="cnm-autopsy-modal-box">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3">
            <h3 class="cnm-fs-lg cnm-fw-extrabold cnm-u-text-gold cnm-u-m-0">
                ⚡ Schedule Corrective Task in Power Planner
            </h3>
            <button type="button" class="cnm-autopsy-btn-secondary cnm-pad-chip" id="cnmBtnCloseScheduleModal">✕</button>
        </div>

        <form id="cnmScheduleTaskForm">
            <input type="hidden" id="schedEntryUidInput" value="">
            
            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Task Objective</label>
                <input type="text" id="schedObjectiveInput" class="cnm-autopsy-input" required>
            </div>

            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3 cnm-u-mb-3">
                <div class="cnm-autopsy-form-row">
                    <label>Target Date</label>
                    <input type="date" id="schedDateInput" class="cnm-autopsy-input" required>
                </div>
                <div class="cnm-autopsy-form-row">
                    <label>Study Slot</label>
                    <select id="schedSlotInput" class="cnm-autopsy-select">
                        <option value="Morning">Morning</option>
                        <option value="Late Morning">Late Morning</option>
                        <option value="Afternoon">Afternoon</option>
                        <option value="Evening">Evening</option>
                        <option value="Night">Night</option>
                    </select>
                </div>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Duration (Minutes)</label>
                <input type="number" id="schedDurationInput" class="cnm-autopsy-input" value="45" min="15" max="240" step="15" required>
            </div>

            <div class="cnm-bg-success-soft cnm-border-success cnm-radius-ctrl cnm-p-3 cnm-fs-xs cnm-u-color-secondary cnm-u-mb-3">
                📌 <strong>Workflow Rule:</strong> Publishing this task adds it to your Weekly Power Planner and Daily Missions.
                Completing this task records <em>"Corrective task completed"</em> (not "Mistake resolved").
            </div>

            <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelScheduleModal">Cancel</button>
                <button type="submit" class="cnm-autopsy-btn-gold">
                    🚀 Publish to Weekly Planner
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: 1-CLICK ADD TO REVIEW QUEUE -->
<div id="cnmReviewQueueModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
    <div class="cnm-autopsy-modal-box">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3">
            <h3 class="cnm-fs-lg cnm-fw-extrabold cnm-u-text-gold cnm-u-m-0">
                🔁 Add to Review Queue (Active Recall)
            </h3>
            <button type="button" class="cnm-autopsy-btn-secondary cnm-pad-chip" id="cnmBtnCloseReviewModal">✕</button>
        </div>

        <form id="cnmReviewQueueForm">
            <input type="hidden" id="rqEntryUidInput" value="">
            
            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Recall Prompt (Question / Challenge)</label>
                <textarea id="rqPromptInput" rows="2" class="cnm-autopsy-textarea" required></textarea>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Hidden Concept Note (Revealed After Recall)</label>
                <textarea id="rqNoteInput" rows="3" class="cnm-autopsy-textarea" required></textarea>
            </div>

            <div class="cnm-fs-xs cnm-u-color-muted cnm-u-mb-3">
                Default scheduled date: <strong>Tomorrow</strong> in Asia/Kolkata (Interval: 1 day).
            </div>

            <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelReviewModal">Cancel</button>
                <button type="submit" class="cnm-autopsy-btn-gold">
                    ➕ Add to Review Queue
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 4: LOG FOLLOW-UP PRACTICE -->
<div id="cnmFollowupModal" class="cnm-autopsy-modal-backdrop cnm-u-hidden">
    <div class="cnm-autopsy-modal-box">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3">
            <h3 class="cnm-fs-lg cnm-fw-extrabold cnm-u-text-info cnm-u-m-0">
                🎯 Log Follow-Up Practice Attempt
            </h3>
            <button type="button" class="cnm-autopsy-btn-secondary cnm-pad-chip" id="cnmBtnCloseFollowupModal">✕</button>
        </div>

        <form id="cnmFollowupForm">
            <input type="hidden" id="folEntryUidInput" value="">
            
            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Practice Date</label>
                <input type="date" id="folDateInput" class="cnm-autopsy-input" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Topic / Concept</label>
                <input type="text" id="folTopicInput" class="cnm-autopsy-input" required>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Practice Mode</label>
                <select id="folIsRepeatInput" class="cnm-autopsy-select">
                    <option value="1">Re-solving original mistake question</option>
                    <option value="0">New fresh practice problem on same concept</option>
                </select>
            </div>

            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-3 cnm-u-mb-3">
                <div class="cnm-autopsy-form-row">
                    <label>Questions Attempted</label>
                    <input type="number" id="folAttemptedInput" class="cnm-autopsy-input" value="1" min="1" required>
                </div>
                <div class="cnm-autopsy-form-row">
                    <label>Questions Correct</label>
                    <input type="number" id="folCorrectInput" class="cnm-autopsy-input" value="1" min="0" required>
                </div>
            </div>

            <div class="cnm-autopsy-form-row cnm-u-mb-3">
                <label>Observations / Notes</label>
                <textarea id="folNotesInput" rows="2" class="cnm-autopsy-textarea" placeholder="e.g. Re-solved cleanly in 90 seconds without algebra slips."></textarea>
            </div>

            <div class="cnm-u-flex cnm-u-justify-end cnm-gap-2">
                <button type="button" class="cnm-autopsy-btn-secondary" id="cnmBtnCancelFollowupModal">Cancel</button>
                <button type="submit" class="cnm-autopsy-btn-gold">
                    💾 Record Practice Session
                </button>
            </div>
        </form>
    </div>
</div>
