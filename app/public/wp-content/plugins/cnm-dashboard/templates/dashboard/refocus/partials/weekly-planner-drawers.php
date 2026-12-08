<?php
/**
 * Partial: REFOCUS Weekly Planner v1 Task Drawer & Availability Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- ═════════════════════════════════════════════════════════════════
     7. TASK DRAWER / SHEET (Create, Edit, Outcome, Provenance, Links)
══════════════════════════════════════════════════════════════════ -->
<div class="cnm-wp-overlay-backdrop" id="cnmWpDrawerBackdrop" hidden></div>
<aside class="cnm-wp-drawer"
       id="cnmWpTaskDrawer"
       role="dialog"
       aria-modal="true"
       aria-labelledby="cnmWpDrawerHeading"
       hidden>
    <div class="cnm-wp-drawer__header">
        <div>
            <div class="cnm-wp-drawer__eyebrow" id="cnmWpDrawerEyebrow">STUDY BLOCK</div>
            <h2 class="cnm-wp-drawer__title" id="cnmWpDrawerHeading">Task details</h2>
        </div>
        <button type="button" class="cnm-wp-btn" id="cnmWpDrawerCloseBtn" aria-label="Close task drawer">
            &#10005; Close
        </button>
    </div>

    <div class="cnm-wp-drawer__body">
        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpDrawerErrorBox" role="alert" hidden>
            <div id="cnmWpDrawerErrorText"></div>
            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpDrawerRetryBtn" hidden>Retry</button>
        </div>

        <!-- Provenance / Source & Priority Reason Box -->
        <div class="cnm-wp-info-box" id="cnmWpDrawerProvenanceBox">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-gap-2 cnm-u-flex-wrap">
                <span>Source: <strong id="cnmWpDrawerSourceLabel">Weekly Planner</strong></span>
                <span id="cnmWpDrawerCanonicalIdLabel" class="cnm-fs-sm cnm-text-muted"></span>
            </div>
            <div id="cnmWpDrawerPriorityReasonText" hidden class="cnm-u-mt-1 cnm-text-muted cnm-fs-md"></div>
        </div>

        <!-- Linked Study Destinations (Lesson / Practice / Focus Block) -->
        <div class="cnm-wp-info-box" id="cnmWpDrawerDestinationsBox" hidden>
            <div class="cnm-fs-sm cnm-fw-extrabold cnm-uppercase cnm-tracking-wider cnm-text-gold cnm-u-mb-2">
                Study destinations
            </div>
            <div id="cnmWpDrawerDestinationsLinks" class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap"></div>
        </div>

        <!-- Task Form Fields -->
        <form id="cnmWpTaskForm" novalidate>
            <input type="hidden" id="cnmWpFieldTaskId" value="">
            <input type="hidden" id="cnmWpFieldCurrentDate" value="">
            <input type="hidden" id="cnmWpFieldActionId" value="">
            <input type="hidden" id="cnmWpFieldSource" value="planner">

            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                <div class="cnm-wp-field">
                    <label for="cnmWpFieldTitle">Title *</label>
                    <input type="text" class="cnm-wp-input" id="cnmWpFieldTitle" required maxlength="180" placeholder="e.g., Rotational Motion — Moment of inertia checkpoint">
                </div>

                <div class="cnm-wp-form-grid">
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldSubject">Subject</label>
                        <select class="cnm-wp-select" id="cnmWpFieldSubject">
                            <option value="Physics">Physics</option>
                            <option value="Chemistry">Chemistry</option>
                            <?php if ($isNeet): ?>
                                <option value="Biology" selected>Biology</option>
                            <?php else: ?>
                                <option value="Mathematics" selected>Mathematics</option>
                                <option value="Biology">Biology</option>
                            <?php endif; ?>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldTaskType">Work type</label>
                        <select class="cnm-wp-select" id="cnmWpFieldTaskType">
                            <option value="Theory">Theory / Concept</option>
                            <option value="Problem Solving">Problem Solving</option>
                            <option value="Practice">Practice</option>
                            <option value="Revision">Revision</option>
                            <option value="Mock Review">Mock Review</option>
                            <option value="Study">Study</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-wp-form-grid">
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldChapter">Chapter</label>
                        <input type="text" class="cnm-wp-input" id="cnmWpFieldChapter" list="cnmWpCanonicalChaptersList" maxlength="140" placeholder="e.g., Rotational Motion">
                        <datalist id="cnmWpCanonicalChaptersList">
                            <?php
                            $wpCatalog = \CNM\Dashboard\Services\ChapterWeightageData::getEnrichedCatalogForExam($isNeet ? 'NEET' : 'JEE');
                            foreach ($wpCatalog as $wpSubj => $wpClasses):
                                foreach ($wpClasses as $wpCls => $wpChaps):
                                    foreach ($wpChaps as $wpCh):
                                        $wpLabel = sprintf('%s · %s (%s%s)', $wpSubj, $wpCls, (string) $wpCh['weightage_label'], !empty($wpCh['yield_short']) ? ' · ' . $wpCh['yield_short'] : '');
                            ?>
                                <option value="<?php echo esc_attr((string) $wpCh['clean_title']); ?>" label="<?php echo esc_attr($wpLabel); ?>"></option>
                            <?php
                                    endforeach;
                                endforeach;
                            endforeach;
                            ?>
                        </datalist>
                    </div>
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldSubtopic">Subtopic (optional)</label>
                        <input type="text" class="cnm-wp-input" id="cnmWpFieldSubtopic" maxlength="140" placeholder="e.g., Parallel-axis theorem">
                    </div>
                </div>

                <div class="cnm-wp-field">
                    <label for="cnmWpFieldObjective">Objective</label>
                    <textarea class="cnm-wp-textarea" id="cnmWpFieldObjective" rows="2" placeholder="What specific skill or understanding is this block targeting?"></textarea>
                </div>

                <div class="cnm-wp-field">
                    <label for="cnmWpFieldCriterion">Completion criterion (&ldquo;Done means&rdquo;)</label>
                    <textarea class="cnm-wp-textarea" id="cnmWpFieldCriterion" rows="2" placeholder="e.g., Solve 6 problems independently without looking at worked solutions."></textarea>
                    <div id="cnmWpCriterionResetNotice" hidden class="cnm-fs-sm cnm-text-gold-strong">
                        Note: Changing a completed task&rsquo;s title, objective, or completion criterion requires fresh completion while keeping your prior outcome in history.
                    </div>
                </div>

                <div class="cnm-wp-form-grid">
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldPlacement">Schedule status</label>
                        <select class="cnm-wp-select" id="cnmWpFieldPlacement">
                            <option value="scheduled">Scheduled on a date</option>
                            <option value="unscheduled">Unscheduled (not in allocated time)</option>
                        </select>
                    </div>
                    <div class="cnm-wp-field" id="cnmWpDateFieldWrap">
                        <label for="cnmWpFieldDate">Scheduled date</label>
                        <input type="date" class="cnm-wp-input" id="cnmWpFieldDate">
                    </div>
                </div>

                <div class="cnm-wp-form-grid" id="cnmWpTimingFieldsWrap">
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldStartTime">Start time</label>
                        <input type="time" class="cnm-wp-input" id="cnmWpFieldStartTime" step="900">
                        <label class="cnm-wp-checkbox-row cnm-min-h-touch cnm-fs-md">
                            <input type="checkbox" id="cnmWpFieldFlexibleTime">
                            <span>Flexible time on this day</span>
                        </label>
                    </div>

                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldDuration">Estimated duration (minutes)</label>
                        <input type="number" class="cnm-wp-input" id="cnmWpFieldDuration" min="5" max="480" step="5" value="60">
                        <label class="cnm-wp-checkbox-row cnm-min-h-touch cnm-fs-md">
                            <input type="checkbox" id="cnmWpFieldUntimed">
                            <span>Leave untimed (&ldquo;Duration needed&rdquo;)</span>
                        </label>
                    </div>
                </div>

                <div class="cnm-wp-preset-pills" id="cnmWpDurationPresets" aria-label="Quick duration presets">
                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="30">30m</button>
                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="45">45m</button>
                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="60">60m</button>
                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="90">90m</button>
                    <button type="button" class="cnm-wp-preset-btn" data-dur-preset="120">120m</button>
                </div>

                <div class="cnm-wp-form-grid">
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldPriority">Priority</label>
                        <select class="cnm-wp-select" id="cnmWpFieldPriority">
                            <option value="High">High</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="Low">Low</option>
                        </select>
                    </div>
                    <div class="cnm-wp-field">
                        <label for="cnmWpFieldPriorityReason">Priority reason</label>
                        <input type="text" class="cnm-wp-input" id="cnmWpFieldPriorityReason" maxlength="200" placeholder="Why this matters this week">
                    </div>
                </div>

                <div class="cnm-wp-field" id="cnmWpNotesFieldWrap">
                    <label for="cnmWpFieldNotes">Notes</label>
                    <textarea class="cnm-wp-textarea" id="cnmWpFieldNotes" rows="2" placeholder="Optional study notes"></textarea>
                </div>
            </div>
        </form>

        <!-- Existing Outcome State & Completion History -->
        <section class="cnm-wp-info-box" id="cnmWpDrawerOutcomeSection" aria-labelledby="cnmWpOutcomeHeading" hidden>
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-2">
                <strong id="cnmWpOutcomeHeading">Outcome state (self-reported)</strong>
                <span id="cnmWpOutcomeStatusBadge" class="cnm-fw-extrabold"></span>
            </div>

            <?php if ($canEdit): ?>
                <div id="cnmWpCompleteControls">
                    <div class="cnm-wp-field cnm-u-mb-2">
                        <label for="cnmWpCompletionNoteInput">Outcome note (private to student &amp; mentor)</label>
                        <input type="text" class="cnm-wp-input" id="cnmWpCompletionNoteInput" placeholder="e.g., Solved 6/6 problems cleanly without hints">
                    </div>
                    <label class="cnm-wp-checkbox-row cnm-u-mb-2">
                        <input type="checkbox" id="cnmWpConfirmCriterionCheckbox" checked>
                        <span>I met the completion criterion for this block</span>
                    </label>
                    <button type="button" class="cnm-wp-btn cnm-bc-success cnm-u-color-emerald" id="cnmWpMarkCompleteBtn">
                        ✓ Mark reported complete
                    </button>
                </div>
                <div id="cnmWpReopenControls" hidden>
                    <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpReopenTaskBtn">
                        Reopen task (mark incomplete)
                    </button>
                </div>
            <?php endif; ?>

            <div class="cnm-wp-history-list" id="cnmWpCompletionHistoryList"></div>
        </section>
    </div>

    <div class="cnm-wp-drawer__footer">
        <?php if ($canEdit): ?>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDrawerMoveBtn" hidden>
                    Move / Reschedule
                </button>
                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpDrawerUnscheduleBtn" hidden>
                    Return to unscheduled
                </button>
                <button type="button" class="cnm-wp-btn cnm-wp-btn--danger" id="cnmWpDrawerRemoveBtn" hidden>
                    Remove
                </button>
            </div>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpDrawerSaveBtn">
                    Save study block
                </button>
            </div>
        <?php else: ?>
            <span class="cnm-fs-md cnm-text-muted">Read-only parent view</span>
            <button type="button" class="cnm-wp-btn" id="cnmWpDrawerDoneReadonlyBtn">Close</button>
        <?php endif; ?>
    </div>
</aside>

<!-- ═════════════════════════════════════════════════════════════════
     8. ACCESSIBLE MOVE / RESCHEDULE MODAL (Works on Every Device)
══════════════════════════════════════════════════════════════════ -->
<div class="cnm-wp-modal-wrap" id="cnmWpMoveModalWrap" hidden>
    <div class="cnm-wp-modal cnm-wp-modal--compact" role="dialog" aria-modal="true" aria-labelledby="cnmWpMoveModalTitle">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-2">
            <div>
                <div class="cnm-wp-drawer__eyebrow">RESCHEDULE</div>
                <h2 id="cnmWpMoveModalTitle" class="cnm-mt-1 cnm-fs-xl">Move study block</h2>
            </div>
            <button type="button" class="cnm-wp-btn" id="cnmWpMoveModalCloseBtn" aria-label="Close reschedule dialog">&#10005;</button>
        </div>

        <div id="cnmWpMoveTaskSummary" class="cnm-fs-base cnm-text-muted"></div>
        <input type="hidden" id="cnmWpMoveTaskId" value="">
        <input type="hidden" id="cnmWpMoveCurrentDate" value="">

        <div class="cnm-wp-field">
            <label for="cnmWpMoveDestinationMode">Destination</label>
            <select class="cnm-wp-select" id="cnmWpMoveDestinationMode">
                <option value="scheduled">Schedule on a date</option>
                <option value="unscheduled">Return to unscheduled (exclude from allocated time)</option>
            </select>
        </div>

        <div id="cnmWpMoveDateWrap" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
            <div class="cnm-wp-field">
                <label for="cnmWpMoveTargetDate">Target date</label>
                <input type="date" class="cnm-wp-input" id="cnmWpMoveTargetDate">
            </div>
            <div class="cnm-wp-field">
                <label for="cnmWpMoveTargetTime">Start time</label>
                <input type="time" class="cnm-wp-input" id="cnmWpMoveTargetTime" step="900">
                <label class="cnm-wp-checkbox-row cnm-min-h-touch cnm-fs-md">
                    <input type="checkbox" id="cnmWpMoveFlexibleCheckbox">
                    <span>Flexible time (no specific start hour)</span>
                </label>
            </div>
        </div>

        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpMoveErrorBox" role="alert" hidden>
            <span id="cnmWpMoveErrorText"></span>
        </div>

        <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-flex-wrap">
            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpMoveCancelBtn">Cancel</button>
            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpMoveConfirmBtn">Confirm move</button>
        </div>
    </div>
</div>

<!-- ═════════════════════════════════════════════════════════════════
     9. AVAILABILITY, BUFFER & FIXED COMMITMENTS MODAL
══════════════════════════════════════════════════════════════════ -->
<div class="cnm-wp-modal-wrap" id="cnmWpAvailabilityModalWrap" hidden>
    <div class="cnm-wp-modal" role="dialog" aria-modal="true" aria-labelledby="cnmWpAvailModalTitle">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-gap-2">
            <div>
                <div class="cnm-wp-drawer__eyebrow">HONEST CAPACITY &amp; WINDOWS</div>
                <h2 id="cnmWpAvailModalTitle" class="cnm-mt-1 cnm-fs-2xl">Availability &amp; fixed commitments</h2>
            </div>
            <button type="button" class="cnm-wp-btn" id="cnmWpAvailCloseBtn" aria-label="Close availability settings">&#10005;</button>
        </div>

        <div class="cnm-wp-banner cnm-wp-banner--error" id="cnmWpAvailErrorBox" role="alert" hidden>
            <span id="cnmWpAvailErrorText"></span>
        </div>

        <div class="cnm-wp-form-grid">
            <div class="cnm-wp-field">
                <label for="cnmWpAvailWeeklyHours">Weekly self-study budget (hours)</label>
                <input type="number" class="cnm-wp-input" id="cnmWpAvailWeeklyHours" min="0.5" max="100" step="0.5" value="" placeholder="e.g., 15 (leave blank if unset)">
                <span class="cnm-fs-sm cnm-text-muted">Your declared self-study budget—separate from open scheduling windows.</span>
            </div>
            <div class="cnm-wp-field">
                <label for="cnmWpAvailBufferMinutes">Reserved weekly buffer (minutes)</label>
                <input type="number" class="cnm-wp-input" id="cnmWpAvailBufferMinutes" min="0" max="1200" step="15" value="0">
                <span class="cnm-fs-sm cnm-text-muted">Explicitly reserved capacity for catch-up or overrun.</span>
            </div>
        </div>

        <label class="cnm-wp-checkbox-row">
            <input type="checkbox" id="cnmWpAvailExcludedCheckbox" checked>
            <span>My self-study budget already excludes fixed commitments (do not deduct them twice)</span>
        </label>

        <!-- Open Scheduling Windows (When work can fit — NOT automatically the study budget) -->
        <div class="cnm-wp-info-box">
            <div class="cnm-fw-extrabold cnm-u-mb-1">Open scheduling windows (optional)</div>
            <div class="cnm-fs-sm cnm-text-muted cnm-mb-2">
                Describe when study blocks can fit on each day. Open windows do not automatically increase or set your weekly study budget.
            </div>
            <div id="cnmWpOpenWindowsRows" class="cnm-u-flex cnm-u-flex-col cnm-gap-2"></div>
        </div>

        <!-- Fixed Commitments (Coaching, School, Classes) -->
        <div class="cnm-wp-info-box">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-2">
                <div>
                    <div class="cnm-fw-extrabold">Fixed commitments</div>
                    <div class="cnm-fs-sm cnm-text-muted">Visibly block time windows on the calendar (e.g., Coaching, School lab).</div>
                </div>
                <button type="button" class="cnm-wp-btn" id="cnmWpAddCommitmentRowBtn">+ Add commitment</button>
            </div>
            <div id="cnmWpFixedCommitmentsRows" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2"></div>
        </div>

        <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-flex-wrap">
            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" id="cnmWpAvailCancelBtn">Cancel</button>
            <button type="button" class="cnm-wp-btn cnm-wp-btn--gold" id="cnmWpAvailSaveBtn">Save availability</button>
        </div>
    </div>
</div>
