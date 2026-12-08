<?php
/**
 * Partial: REFOCUS 90-Day Blueprint Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ========================================================= -->
<!-- MODAL 1: ADJUST BLUEPRINT (Goal, Dates, Exam & Hours)     -->
<!-- ========================================================= -->
<div class="cnm-bp-modal-backdrop" id="cnmBpAdjustModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpAdjustModalTitle" hidden>
    <div class="cnm-bp-modal">
        <div class="cnm-bp-modal__head">
            <div>
                <h2 class="cnm-bp-modal__title" id="cnmBpAdjustModalTitle">Adjust 90-Day Blueprint</h2>
                <p class="cnm-bp-modal__sub">Set your exam goal, start date, realistic weekly study hours, and next review date.</p>
            </div>
            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
        </div>

        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpAdjustModalError" role="alert" hidden>
            <div class="cnm-bp-banner__body">
                <p class="cnm-bp-banner__title">Save failed — your edits are preserved as an unsaved recovery draft</p>
                <p class="cnm-bp-banner__desc" id="cnmBpAdjustModalErrorText"></p>
            </div>
        </div>

        <form id="cnmBpAdjustForm" class="cnm-bp-form-grid" novalidate>
            <div class="cnm-bp-field cnm-bp-field--full">
                <label for="cnmBpInputGoal">Your 90-day goal</label>
                <textarea class="cnm-bp-textarea" id="cnmBpInputGoal" maxlength="260" placeholder="e.g. Strengthen priority concepts and independent problem solving across Physics and Chemistry."></textarea>
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputExam">Target exam</label>
                <select class="cnm-bp-select" id="cnmBpInputExam">
                    <option value="JEE">JEE</option>
                    <option value="NEET">NEET</option>
                </select>
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputWeeklyHours">Weekly available study hours</label>
                <input class="cnm-bp-input" type="number" id="cnmBpInputWeeklyHours" min="0" max="98" step="0.5" placeholder="e.g. 15">
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputStartDate">Blueprint start date (Day 1)</label>
                <input class="cnm-bp-input" type="date" id="cnmBpInputStartDate" required>
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputExamDate">Target exam date (optional)</label>
                <input class="cnm-bp-input" type="date" id="cnmBpInputExamDate">
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputReviewDate">Next review date</label>
                <input class="cnm-bp-input" type="date" id="cnmBpInputReviewDate">
            </div>

            <div class="cnm-bp-field">
                <label for="cnmBpInputBufferPct">Catch-up &amp; rest buffer (%)</label>
                <input class="cnm-bp-input" type="number" id="cnmBpInputBufferPct" min="0" max="50" step="5" value="15">
            </div>

            <div class="cnm-bp-field cnm-bp-field--full">
                <div class="cnm-bp-recorded-box cnm-u-m-0" id="cnmBpHorizonLivePreview">
                    <div class="cnm-bp-recorded-eyebrow">Calculated Horizon</div>
                    <p class="cnm-bp-recorded-text" id="cnmBpHorizonLivePreviewText">Day 1 to Day 90 calculated from your chosen start date.</p>
                </div>
            </div>
        </form>

        <div class="cnm-bp-modal__foot">
            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Cancel</button>
            <button type="button" class="cnm-bp-btn" id="cnmBpPreviewAdjustBtn" data-bp-action="preview-adjust-changes">
                Preview proposed changes
            </button>
            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpSaveAdjustBtn" data-bp-action="save-adjust-form">
                Save blueprint
            </button>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- MODAL 2: EDIT PHASE PRIORITIES & MILESTONE CRITERIA       -->
<!-- ========================================================= -->
<div class="cnm-bp-modal-backdrop" id="cnmBpPhaseModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPhaseModalTitle" hidden>
    <div class="cnm-bp-modal">
        <div class="cnm-bp-modal__head">
            <div>
                <h2 class="cnm-bp-modal__title" id="cnmBpPhaseModalTitle">Edit Phase &amp; Milestone</h2>
                <p class="cnm-bp-modal__sub" id="cnmBpPhaseModalSub">Phases are flexible planning windows — editing priorities preserves your Weekly Planner commitments.</p>
            </div>
            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
        </div>

        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpPhaseModalError" role="alert" hidden>
            <div class="cnm-bp-banner__body">
                <p class="cnm-bp-banner__title">Save failed — your phase &amp; milestone edits are preserved</p>
                <p class="cnm-bp-banner__desc" id="cnmBpPhaseModalErrorText"></p>
            </div>
        </div>

        <div class="cnm-bp-form-grid">
            <div class="cnm-bp-field">
                <label for="cnmBpPhaseTitleInput">Phase title</label>
                <input class="cnm-bp-input" type="text" id="cnmBpPhaseTitleInput" maxlength="80">
            </div>
            <div class="cnm-bp-field">
                <label for="cnmBpPhaseSummaryInput">Phase focus summary</label>
                <input class="cnm-bp-input" type="text" id="cnmBpPhaseSummaryInput" maxlength="200">
            </div>
        </div>

        <div>
            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-flex-wrap cnm-u-gap-2 cnm-u-mb-2">
                <strong class="cnm-fs-body">Phase priorities</strong>
            </div>
            <div id="cnmBpPhasePriosEditor" class="cnm-u-flex cnm-u-flex-col cnm-gap-2"></div>

            <div class="cnm-mt-2 cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-items-center">
                <label for="cnmBpCatalogTopicSelect" class="cnm-fs-md cnm-text-muted cnm-u-w-full">Add topic from syllabus:</label>
                <select class="cnm-bp-select cnm-flex-min-md" id="cnmBpCatalogTopicSelect"></select>
                <button type="button" class="cnm-bp-btn" id="cnmBpAddCatalogTopicBtn" data-bp-action="add-catalog-priority">+ Add topic</button>
            </div>
        </div>

        <div id="cnmBpMilestoneEditorSection" class="cnm-pt-3 cnm-border-t">
            <strong class="cnm-fs-body cnm-u-block cnm-mb-2">Phase milestone &amp; completion criteria</strong>
            <div class="cnm-bp-form-grid cnm-u-mb-3">
                <div class="cnm-bp-field">
                    <label for="cnmBpMsTitleInput">Milestone goal</label>
                    <input class="cnm-bp-input" type="text" id="cnmBpMsTitleInput" maxlength="140">
                </div>
                <div class="cnm-bp-field">
                    <label for="cnmBpMsDateInput">Target date</label>
                    <input class="cnm-bp-input" type="date" id="cnmBpMsDateInput">
                </div>
            </div>

            <div id="cnmBpMsCriteriaEditor" class="cnm-u-flex cnm-u-flex-col cnm-gap-2"></div>
            <div class="cnm-mt-2">
                <button type="button" class="cnm-bp-btn" id="cnmBpAddCriterionBtn" data-bp-action="add-milestone-criterion">+ Add criterion</button>
            </div>
            <p class="cnm-mt-2 cnm-fs-sm cnm-text-muted">
                Completion status is evaluated server-side from Weekly Planner self-reports and independent reassessments. Watching lectures or running timers never automatically marks mastery.
            </p>
        </div>

        <div class="cnm-bp-modal__foot">
            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Cancel</button>
            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpSavePhaseBtn" data-bp-action="save-phase-form">
                Save phase &amp; milestone
            </button>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- MODAL 3: REVIEW PROPOSED CHANGES (Preview Before Saving)  -->
<!-- ========================================================= -->
<div class="cnm-bp-modal-backdrop" id="cnmBpPreviewModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPreviewModalTitle" hidden>
    <div class="cnm-bp-modal">
        <div class="cnm-bp-modal__head">
            <div>
                <h2 class="cnm-bp-modal__title" id="cnmBpPreviewModalTitle">Review proposed Blueprint changes</h2>
                <p class="cnm-bp-modal__sub">Your existing Weekly Planner commitments and completed work remain preserved unless you explicitly change them.</p>
            </div>
            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
        </div>

        <div id="cnmBpPreviewBody" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3"></div>

        <label class="cnm-bp-task-check-row cnm-u-minh-44">
            <input type="checkbox" id="cnmBpResetCustomPhasesCheck">
            <span class="cnm-fs-base cnm-text-primary">
                Replace my customized phase priorities with fresh recommendations from Rank Snapshot (leave unchecked to preserve custom phase edits).
            </span>
        </label>

        <div class="cnm-bp-modal__foot">
            <button type="button" class="cnm-bp-btn cnm-bp-btn--ghost" data-bp-action="close-modals">Keep current saved Blueprint</button>
            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpApplyPreviewBtn" data-bp-action="apply-previewed-changes">
                Apply &amp; save updated Blueprint
            </button>
        </div>
    </div>
</div>

<!-- ========================================================= -->
<!-- MODAL 4: PLAN THIS WEEK (Explicit Selection -> Planner)   -->
<!-- ========================================================= -->
<div class="cnm-bp-modal-backdrop" id="cnmBpPlanWeekModal" role="dialog" aria-modal="true" aria-labelledby="cnmBpPlanWeekModalTitle" hidden>
    <div class="cnm-bp-modal">
        <div class="cnm-bp-modal__head">
            <div>
                <h2 class="cnm-bp-modal__title" id="cnmBpPlanWeekModalTitle">Plan this week from your Blueprint</h2>
                <p class="cnm-bp-modal__sub">Opening this planner never schedules work automatically. Choose the specific tasks you want to add to your Weekly Planner.</p>
            </div>
            <button type="button" class="cnm-bp-modal__close" data-bp-action="close-modals" aria-label="Close modal">&#10005;</button>
        </div>

        <div class="cnm-bp-banner cnm-bp-banner--recovery" id="cnmBpPlanWeekError" role="alert" hidden>
            <div class="cnm-bp-banner__body">
                <p class="cnm-bp-banner__title">Could not apply tasks right now — your selection is preserved</p>
                <p class="cnm-bp-banner__desc" id="cnmBpPlanWeekErrorText"></p>
            </div>
        </div>

        <div class="cnm-bp-recorded-box cnm-u-m-0">
            <div class="cnm-bp-recorded-eyebrow" id="cnmBpPlanWeekPhaseContext">Current Phase Context</div>
            <p class="cnm-bp-recorded-text" id="cnmBpPlanWeekCapContext"></p>
        </div>

        <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-flex-wrap cnm-u-gap-2">
            <strong id="cnmBpPlanWeekSelectionCount" class="cnm-fs-base">Suggested tasks for next 7 days</strong>
            <div class="cnm-u-flex cnm-gap-2">
                <button type="button" class="cnm-bp-link-action" data-bp-action="select-all-week-tasks">Select unscheduled</button>
                <button type="button" class="cnm-bp-link-action" data-bp-action="clear-all-week-tasks">Clear selection</button>
            </div>
        </div>

        <div id="cnmBpPlanWeekTaskList" class="cnm-u-flex cnm-u-flex-col cnm-gap-2"></div>

        <div class="cnm-bp-modal__foot">
            <a class="cnm-bp-btn" id="cnmBpOpenWeeklyPlannerLink" href="<?php echo esc_url($weeklyPlannerUrl); ?>">
                Open Weekly Planner &rarr;
            </a>
            <button type="button" class="cnm-bp-btn cnm-bp-btn--gold" id="cnmBpApplyWeekTasksBtn" data-bp-action="apply-selected-week-tasks">
                Apply selected to Weekly Planner
            </button>
        </div>
    </div>
</div>
