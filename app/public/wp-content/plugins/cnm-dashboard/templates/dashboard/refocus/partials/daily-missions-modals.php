<?php
/**
 * Partial: REFOCUS Daily Missions v1 Outcome, Task, Move & Availability Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<?php if ($canEdit): ?>
    <!-- 1. Single Clear Record Outcome Modal (4 Choices: Completed, Partially completed, Blocked, Couldn't start) -->
    <div class="cnm-dm-modal-backdrop" id="cnmDmOutcomeModal" role="dialog" aria-modal="true" aria-labelledby="cnmDmOutcomeModalTitle" hidden>
        <div class="cnm-dm-modal">
            <div class="cnm-dm-modal-header">
                <div>
                    <div class="cnm-dm-eyebrow cnm-dm-eyebrow--gold">RECORD OUTCOME</div>
                    <h2 class="cnm-dm-modal-title" id="cnmDmOutcomeModalTitle">How did this mission go?</h2>
                    <p class="cnm-dm-modal-subtitle" id="cnmDmOutcomeMissionTitle"></p>
                </div>
                <button type="button" class="cnm-dm-icon-close" id="cnmDmOutcomeCloseBtn" aria-label="Close record outcome dialog">&#10005;</button>
            </div>

            <form id="cnmDmOutcomeForm" class="cnm-dm-modal-body" novalidate>
                <input type="hidden" id="cnmDmOutcomeTaskId" name="task_id" value="">

                <fieldset class="cnm-dm-fieldset">
                    <legend class="cnm-dm-label">Choose outcome</legend>
                    <div class="cnm-dm-outcome-choices" role="radiogroup" aria-label="Mission outcome choices">
                        <label class="cnm-dm-choice-card" data-choice-card="completed">
                            <input type="radio" name="outcome" value="completed" id="cnmDmChoiceCompleted" checked>
                            <span class="cnm-dm-choice-title">Completed</span>
                            <span class="cnm-dm-choice-desc">Record your self-reported completion and criterion check.</span>
                        </label>

                        <label class="cnm-dm-choice-card" data-choice-card="partial">
                            <input type="radio" name="outcome" value="partial" id="cnmDmChoicePartial">
                            <span class="cnm-dm-choice-title">Partially completed</span>
                            <span class="cnm-dm-choice-desc">Save progress, adjust remaining effort, and schedule what's left.</span>
                        </label>

                        <label class="cnm-dm-choice-card" data-choice-card="blocked">
                            <input type="radio" name="outcome" value="blocked" id="cnmDmChoiceBlocked">
                            <span class="cnm-dm-choice-title">Blocked</span>
                            <span class="cnm-dm-choice-desc">Note what got in the way (optional) and set a useful next action.</span>
                        </label>

                        <label class="cnm-dm-choice-card" data-choice-card="could_not_start">
                            <input type="radio" name="outcome" value="could_not_start" id="cnmDmChoiceCouldNotStart">
                            <span class="cnm-dm-choice-title">Couldn't start</span>
                            <span class="cnm-dm-choice-desc">Record honestly and reschedule or return to unscheduled work.</span>
                        </label>
                    </div>
                </fieldset>

                <!-- Panel A: Completed -->
                <div class="cnm-dm-outcome-panel" id="cnmDmPanelCompleted">
                    <div class="cnm-dm-criterion-box" id="cnmDmCriterionConfirmWrap" hidden>
                        <label class="cnm-dm-checkbox-label" for="cnmDmConfirmCriterionInput">
                            <input type="checkbox" id="cnmDmConfirmCriterionInput" checked>
                            <span>
                                <strong>Completion criterion met:</strong>
                                <span id="cnmDmCriterionConfirmText"></span>
                            </span>
                        </label>
                    </div>
                    <p class="cnm-dm-honesty-note">
                        Self-reported mission completion updates your execution progress and Win Vault without manufacturing verified test or lesson scores.
                    </p>
                </div>

                <!-- Panel B: Partially Completed -->
                <div class="cnm-dm-outcome-panel" id="cnmDmPanelPartial" hidden>
                    <div class="cnm-dm-field-grid-2">
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmPartialCompletedMins">Effort completed now (min, optional)</label>
                            <input type="number" class="cnm-dm-input" id="cnmDmPartialCompletedMins" min="0" max="480" step="5" placeholder="e.g. 25">
                        </div>
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmPartialRemainingMins">Remaining effort (min)</label>
                            <input type="number" class="cnm-dm-input" id="cnmDmPartialRemainingMins" min="5" max="480" step="5" placeholder="e.g. 35">
                            <label class="cnm-dm-checkbox-inline" for="cnmDmPartialRemainingUntimed">
                                <input type="checkbox" id="cnmDmPartialRemainingUntimed">
                                <span>Leave remaining work untimed</span>
                            </label>
                        </div>
                    </div>
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmPartialNextStep">Next step for remaining work (optional)</label>
                        <input type="text" class="cnm-dm-input" id="cnmDmPartialNextStep" maxlength="220" placeholder="e.g. Finish Q11–Q20 numericals without hints">
                    </div>
                </div>

                <!-- Panel C: Blocked -->
                <div class="cnm-dm-outcome-panel" id="cnmDmPanelBlocked" hidden>
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmBlockedReason">What blocked you? (optional)</label>
                        <input type="text" class="cnm-dm-input" id="cnmDmBlockedReason" maxlength="220" placeholder="e.g. Missing Rotational Kinematics prerequisite">
                    </div>
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmBlockedNextAction">Useful next action</label>
                        <input type="text" class="cnm-dm-input" id="cnmDmBlockedNextAction" maxlength="220" placeholder="e.g. Watch 15m concept recap first, then retry 5 problems">
                        <div class="cnm-dm-chip-suggestions" aria-label="Suggested next actions">
                            <button type="button" class="cnm-dm-suggest-chip" data-fill-blocked-next="Review prerequisite concept first">Review prerequisite concept</button>
                            <button type="button" class="cnm-dm-suggest-chip" data-fill-blocked-next="Log specific doubt for mentor/faculty">Log doubt for mentor</button>
                            <button type="button" class="cnm-dm-suggest-chip" data-fill-blocked-next="Break into a 25-minute starter Focus Block">Break into 25m Focus Block</button>
                        </div>
                    </div>
                </div>

                <!-- Shared Reschedule / Placement Picker for Partial, Blocked & Couldn't Start -->
                <div class="cnm-dm-outcome-panel" id="cnmDmPanelReschedule" hidden>
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmRemainingScheduleMode">Where should the remaining work go?</label>
                        <select class="cnm-dm-select" id="cnmDmRemainingScheduleMode">
                            <option value="date">Schedule on a specific day</option>
                            <option value="keep">Keep on current placement</option>
                            <option value="unscheduled">Leave unscheduled</option>
                        </select>
                    </div>
                    <div class="cnm-dm-field-grid-2" id="cnmDmRemainingDateRow">
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmRemainingTargetDate">Target day (with capacity)</label>
                            <select class="cnm-dm-select" id="cnmDmRemainingTargetDate"></select>
                        </div>
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmRemainingCustomDate">Or pick any calendar date</label>
                            <input type="date" class="cnm-dm-input" id="cnmDmRemainingCustomDate">
                        </div>
                    </div>
                </div>

                <!-- Explicit Study / Completion Date (Independent of Scheduled Task Placement) -->
                <div class="cnm-dm-field cnm-dm-study-date-field">
                    <label class="cnm-dm-label" for="cnmDmOutcomeStudyDate">Study / completion date</label>
                    <input type="date"
                           class="cnm-dm-input"
                           id="cnmDmOutcomeStudyDate"
                           name="study_date"
                           value="<?php echo esc_attr((string) ($clock['today_date'] ?? '')); ?>"
                           max="<?php echo esc_attr((string) ($clock['today_date'] ?? '')); ?>">
                    <span class="cnm-dm-field-hint" id="cnmDmOutcomeStudyDateHint">Defaults to today in your timezone (independent of scheduled task placement).</span>
                </div>

                <!-- Optional Manual Study Time (Kept strictly distinguishable from Focus Blocks) & Optional Reflection -->
                <details class="cnm-dm-optional-details">
                    <summary class="cnm-dm-optional-summary">Optional reflection note &amp; manual off-timer minutes</summary>
                    <div class="cnm-dm-optional-body">
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmOutcomeNote">Reflection note (optional, private to you)</label>
                            <textarea class="cnm-dm-textarea" id="cnmDmOutcomeNote" rows="2" maxlength="500" placeholder="Optional note on what clicked or what needs revisiting..."></textarea>
                        </div>
                        <div class="cnm-dm-field">
                            <label class="cnm-dm-label" for="cnmDmManualMinutes">Off-timer self-reported minutes (optional — kept separate from recorded Focus Blocks)</label>
                            <input type="number" class="cnm-dm-input" id="cnmDmManualMinutes" min="0" max="480" step="5" placeholder="Leave blank if studied in Focus Block">
                        </div>
                    </div>
                </details>

                <div class="cnm-dm-form-error" id="cnmDmOutcomeFormError" role="alert" hidden></div>

                <div class="cnm-dm-modal-footer">
                    <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost" id="cnmDmOutcomeCancelBtn">Cancel</button>
                    <button type="submit" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmOutcomeSubmitBtn">Save outcome</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Add / Edit / Move Mission Modal -->
    <div class="cnm-dm-modal-backdrop" id="cnmDmTaskModal" role="dialog" aria-modal="true" aria-labelledby="cnmDmTaskModalTitle" hidden>
        <div class="cnm-dm-modal">
            <div class="cnm-dm-modal-header">
                <div>
                    <div class="cnm-dm-eyebrow" id="cnmDmTaskModalEyebrow">MISSION DETAILS</div>
                    <h2 class="cnm-dm-modal-title" id="cnmDmTaskModalTitle">Add mission</h2>
                </div>
                <button type="button" class="cnm-dm-icon-close" id="cnmDmTaskCloseBtn" aria-label="Close mission dialog">&#10005;</button>
            </div>

            <form id="cnmDmTaskForm" class="cnm-dm-modal-body" novalidate>
                <input type="hidden" id="cnmDmTaskIdInput" value="">
                <input type="hidden" id="cnmDmTaskCurrentDateInput" value="">

                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmTaskTitleInput">Mission title *</label>
                    <input type="text" class="cnm-dm-input" id="cnmDmTaskTitleInput" required maxlength="240" placeholder="e.g. Rotational Dynamics — Torque & Angular Momentum Sheet">
                </div>

                <div class="cnm-dm-field-grid-2">
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmTaskSubjectInput">Subject</label>
                        <select class="cnm-dm-select" id="cnmDmTaskSubjectInput">
                            <option value="Physics">Physics</option>
                            <option value="Chemistry">Chemistry</option>
                            <option value="Mathematics">Mathematics</option>
                            <option value="Biology">Biology</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmTaskTypeInput">Activity type</label>
                        <select class="cnm-dm-select" id="cnmDmTaskTypeInput">
                            <option value="Study">Study</option>
                            <option value="Theory">Theory / Lesson</option>
                            <option value="Practice">Practice</option>
                            <option value="Revision">Revision</option>
                            <option value="Mock Test">Test / Assessment</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmTaskChapterInput">Chapter / Topic (optional)</label>
                    <input type="text" class="cnm-dm-input" id="cnmDmTaskChapterInput" maxlength="160" placeholder="e.g. Rotational Motion">
                </div>

                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmTaskObjectiveInput">Objective (optional)</label>
                    <input type="text" class="cnm-dm-input" id="cnmDmTaskObjectiveInput" maxlength="240" placeholder="What specific skill or deliverable will you execute?">
                </div>

                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmTaskCriterionInput">Completion criterion ("Done when...", optional)</label>
                    <input type="text" class="cnm-dm-input" id="cnmDmTaskCriterionInput" maxlength="240" placeholder="e.g. Solve 12 problems independently without viewing solutions">
                </div>

                <div class="cnm-dm-field-grid-2">
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmTaskScheduleModeInput">Schedule placement</label>
                        <select class="cnm-dm-select" id="cnmDmTaskScheduleModeInput">
                            <option value="scheduled">Scheduled on date</option>
                            <option value="unscheduled">Leave unscheduled</option>
                        </select>
                    </div>
                    <div class="cnm-dm-field" id="cnmDmTaskDateFieldWrap">
                        <label class="cnm-dm-label" for="cnmDmTaskDateInput">Scheduled date</label>
                        <input type="date" class="cnm-dm-input" id="cnmDmTaskDateInput">
                    </div>
                </div>

                <div class="cnm-dm-field-grid-2">
                    <div class="cnm-dm-field">
                        <label class="cnm-dm-label" for="cnmDmTaskDurationInput">Planned duration (min)</label>
                        <input type="number" class="cnm-dm-input" id="cnmDmTaskDurationInput" min="5" max="480" step="5" value="45">
                        <label class="cnm-dm-checkbox-inline" for="cnmDmTaskUntimedInput">
                            <input type="checkbox" id="cnmDmTaskUntimedInput">
                            <span>Untimed (do not invent duration)</span>
                        </label>
                    </div>
                    <div class="cnm-dm-field" id="cnmDmTaskStartTimeWrap">
                        <label class="cnm-dm-label" for="cnmDmTaskStartTimeInput">Start time (optional, 24h)</label>
                        <input type="time" class="cnm-dm-input" id="cnmDmTaskStartTimeInput">
                        <span class="cnm-dm-field-hint">Leave blank for flexible time on that day. Must finish by 24:00.</span>
                    </div>
                </div>

                <div class="cnm-dm-form-error" id="cnmDmTaskFormError" role="alert" hidden></div>

                <div class="cnm-dm-modal-footer cnm-dm-modal-footer--split">
                    <div>
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--danger-ghost" id="cnmDmTaskDeleteBtn" hidden>Remove mission</button>
                    </div>
                    <div class="cnm-dm-modal-footer-right">
                        <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost" id="cnmDmTaskCancelBtn">Cancel</button>
                        <button type="submit" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmTaskSubmitBtn">Save mission</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Choose Another Day Modal (with Capacity Context) -->
    <div class="cnm-dm-modal-backdrop" id="cnmDmMoveModal" role="dialog" aria-modal="true" aria-labelledby="cnmDmMoveModalTitle" hidden>
        <div class="cnm-dm-modal cnm-dm-modal--compact">
            <div class="cnm-dm-modal-header">
                <div>
                    <div class="cnm-dm-eyebrow">RESCHEDULE MISSION</div>
                    <h2 class="cnm-dm-modal-title" id="cnmDmMoveModalTitle">Choose a day</h2>
                    <p class="cnm-dm-modal-subtitle" id="cnmDmMoveMissionTitle"></p>
                </div>
                <button type="button" class="cnm-dm-icon-close" id="cnmDmMoveCloseBtn" aria-label="Close choose day dialog">&#10005;</button>
            </div>
            <form id="cnmDmMoveForm" class="cnm-dm-modal-body" novalidate>
                <input type="hidden" id="cnmDmMoveTaskIdInput" value="">
                <input type="hidden" id="cnmDmMoveCurrentDateInput" value="">

                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmMoveQuickDaySelect">Upcoming days &amp; capacity</label>
                    <select class="cnm-dm-select" id="cnmDmMoveQuickDaySelect"></select>
                </div>
                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmMoveCustomDateInput">Or choose specific calendar date</label>
                    <input type="date" class="cnm-dm-input" id="cnmDmMoveCustomDateInput">
                </div>

                <div class="cnm-dm-form-error" id="cnmDmMoveFormError" role="alert" hidden></div>

                <div class="cnm-dm-modal-footer">
                    <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost" id="cnmDmMoveCancelBtn">Cancel</button>
                    <button type="submit" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmMoveSubmitBtn">Move mission</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 4. Availability Setup Modal -->
    <div class="cnm-dm-modal-backdrop" id="cnmDmAvailabilityModal" role="dialog" aria-modal="true" aria-labelledby="cnmDmAvailabilityModalTitle" hidden>
        <div class="cnm-dm-modal cnm-dm-modal--compact">
            <div class="cnm-dm-modal-header">
                <div>
                    <div class="cnm-dm-eyebrow">STUDY CAPACITY</div>
                    <h2 class="cnm-dm-modal-title" id="cnmDmAvailabilityModalTitle">Set study availability</h2>
                    <p class="cnm-dm-modal-subtitle">Shared directly with Weekly Planner so capacity checks match everywhere.</p>
                </div>
                <button type="button" class="cnm-dm-icon-close" id="cnmDmAvailabilityCloseBtn" aria-label="Close availability dialog">&#10005;</button>
            </div>
            <form id="cnmDmAvailabilityForm" class="cnm-dm-modal-body" novalidate>
                <div class="cnm-dm-field">
                    <label class="cnm-dm-label" for="cnmDmWeeklyHoursInput">Weekly self-study budget (hours / week)</label>
                    <input type="number" class="cnm-dm-input" id="cnmDmWeeklyHoursInput" min="0.5" max="100" step="0.5" placeholder="e.g. 24">
                    <span class="cnm-dm-field-hint">Only explicit hours you set are used—Daily Missions never invents a budget.</span>
                </div>
                <div class="cnm-dm-form-error" id="cnmDmAvailabilityFormError" role="alert" hidden></div>
                <div class="cnm-dm-modal-footer">
                    <button type="button" class="cnm-dm-btn cnm-dm-btn--ghost" id="cnmDmAvailabilityCancelBtn">Cancel</button>
                    <button type="submit" class="cnm-dm-btn cnm-dm-btn--gold" id="cnmDmAvailabilitySubmitBtn">Save availability</button>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>
