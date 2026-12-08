<?php
/**
 * Partial: REFOCUS Focus Blocks v1 Picker, Distraction & Mission Outcome Modals
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- MODAL 1: Mission Picker (Scheduled Today / Other Scheduled Days / Unscheduled / Study Something Else) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbPickerModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbPickerTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <h2 id="cnmFbPickerTitle">Choose a mission</h2>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbClosePickerBtn" aria-label="Close mission picker">&#10005;</button>
        </div>
        <div class="cnm-fb-modal-body" id="cnmFbPickerBody"></div>
        <div class="cnm-fb-modal-foot">
            <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbChooseStandaloneFromModalBtn">Study something else (standalone)</button>
            <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelPickerBtn">Cancel</button>
        </div>
    </div>
</div>

<!-- MODAL 2: Quick Distraction Logger (Never silently pauses timer) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbDistractionModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbDistractionTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <div>
                <h2 id="cnmFbDistractionTitle">Log distraction</h2>
                <span class="cnm-fb-running-indicator" id="cnmFbDistractionTimerBadge">&#9679; Timer running</span>
            </div>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbCloseDistractionBtn" aria-label="Close distraction logger">&#10005;</button>
        </div>
        <form id="cnmFbDistractionForm" class="cnm-fb-modal-body">
            <div class="cnm-zen-distract-chips-wrap">
                <span class="cnm-zen-distract-kicker">1-Tap Quick Tag (autofills category &amp; note)</span>
                <div class="cnm-fb-distraction-chips" id="cnmFbDistractionChips" role="group" aria-label="Quick micro-distraction tags">
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="phone" data-chip-note="Phone urge caught &amp; dismissed">&#128241; Phone Urge</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="unrelated_browsing" data-chip-note="Random thought parked for later">&#128173; Random Thought</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="tiredness" data-chip-note="Brief fatigue dip">&#128564; Fatigue</button>
                    <button type="button" class="cnm-zen-distract-chip" data-chip-cat="difficulty" data-chip-note="Stuck on concept — need quick reset">&#10067; Concept Stuck</button>
                </div>
            </div>
            <fieldset class="cnm-fb-fieldset">
                <legend>What pulled your attention?</legend>
                <div class="cnm-fb-radio-list">
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="phone" checked><span>Phone / social media</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="interruption"><span>Noise / interruption</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="unrelated_browsing"><span>Unrelated browsing / wandering thoughts</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="difficulty"><span>Difficulty with the work</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="tiredness"><span>Tiredness</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="distraction_category" value="other"><span>Other</span></label>
                </div>
            </fieldset>
            <div class="cnm-fb-field">
                <label for="cnmFbDistractionNote">Optional note (private, max 200 chars)</label>
                <textarea id="cnmFbDistractionNote" class="cnm-fb-textarea" rows="2" maxlength="200" placeholder="Quick note so you can let it go and return to work..."></textarea>
            </div>
            <div class="cnm-fb-modal-stack-actions">
                <button type="submit" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSubmitDistractionBtn">Log and return</button>
                <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbLogAndPauseBtn">Pause block</button>
            </div>
            <p class="cnm-fb-hint">Logging a distraction does not pause the timer or reduce your rewards.</p>
        </form>
    </div>
</div>

<!-- MODAL 3: Record Linked Daily Mission Outcome (Reuses Daily Missions /task/outcome & recovery contract without double-counting minutes) -->
<div class="cnm-fb-modal-backdrop" id="cnmFbMissionOutcomeModal" hidden role="dialog" aria-modal="true" aria-labelledby="cnmFbMissionOutcomeTitle">
    <div class="cnm-fb-modal">
        <div class="cnm-fb-modal-head">
            <div>
                <h2 id="cnmFbMissionOutcomeTitle">Record mission outcome</h2>
                <p class="cnm-fb-hint" id="cnmFbOutcomeMissionTitle"></p>
            </div>
            <button type="button" class="cnm-fb-icon-close" id="cnmFbCloseMissionOutcomeBtn" aria-label="Close mission outcome modal">&#10005;</button>
        </div>
        <form id="cnmFbMissionOutcomeForm" class="cnm-fb-modal-body" novalidate>
            <p class="cnm-fb-inline-notice">Your timer-recorded Focus Block minutes are already saved separately and will not be double-counted as manual study time.</p>

            <fieldset class="cnm-fb-fieldset">
                <legend>Academic / task outcome</legend>
                <div class="cnm-fb-radio-list" role="radiogroup" aria-label="Mission outcome choices">
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="completed" id="cnmFbChoiceCompleted" checked><span>Completed (met completion criterion)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="partial" id="cnmFbChoicePartial"><span>Partially completed (adjust remaining work)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="blocked" id="cnmFbChoiceBlocked"><span>Blocked (record blocker &amp; next action)</span></label>
                    <label class="cnm-fb-radio-card"><input type="radio" name="mission_outcome" value="could_not_start" id="cnmFbChoiceCouldNotStart"><span>Couldn&rsquo;t start mission work</span></label>
                </div>
            </fieldset>

            <!-- Panel A: Completed -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelCompleted">
                <div class="cnm-fb-criterion-box" id="cnmFbCriterionConfirmWrap" hidden>
                    <label class="cnm-fb-check-row" for="cnmFbConfirmCriterionInput">
                        <input type="checkbox" id="cnmFbConfirmCriterionInput" checked>
                        <span><strong>Completion criterion met:</strong> <span id="cnmFbCriterionConfirmText"></span></span>
                    </label>
                </div>
            </div>

            <!-- Panel B: Partially Completed (No hard-coded 30m remainder; supports any 5..480m or untimed) -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelPartial" hidden>
                <div class="cnm-fb-form-row">
                    <div class="cnm-fb-field">
                        <label for="cnmFbPartialCompletedMins">Effort completed now (min, optional)</label>
                        <input type="number" class="cnm-fb-input" id="cnmFbPartialCompletedMins" min="0" max="480" step="5" placeholder="e.g. 25">
                    </div>
                    <div class="cnm-fb-field">
                        <label for="cnmFbPartialRemainingMins">Remaining effort (min)</label>
                        <input type="number" class="cnm-fb-input" id="cnmFbPartialRemainingMins" min="5" max="480" step="5" placeholder="e.g. 25">
                        <label class="cnm-fb-check-row" for="cnmFbPartialRemainingUntimed">
                            <input type="checkbox" id="cnmFbPartialRemainingUntimed">
                            <span>Leave remaining work untimed</span>
                        </label>
                    </div>
                </div>
                <div class="cnm-fb-field">
                    <label for="cnmFbPartialNextStep">Next step for remaining work (optional)</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbPartialNextStep" maxlength="220" placeholder="e.g. Finish remaining numericals without hints">
                </div>
            </div>

            <!-- Panel C: Blocked -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelBlocked" hidden>
                <div class="cnm-fb-field">
                    <label for="cnmFbBlockedReason">What blocked you? (optional, private)</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbBlockedReason" maxlength="220" placeholder="e.g. Missing prerequisite derivation">
                </div>
                <div class="cnm-fb-field">
                    <label for="cnmFbBlockedNextAction">Useful next action</label>
                    <input type="text" class="cnm-fb-input" id="cnmFbBlockedNextAction" maxlength="220" placeholder="e.g. Watch 15m concept recap first, then retry">
                    <div class="cnm-fb-suggest-chips" aria-label="Suggested next actions">
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Review prerequisite concept first">Review prerequisite concept</button>
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Log specific doubt for mentor/faculty">Log doubt for mentor</button>
                        <button type="button" class="cnm-fb-suggest-chip" data-fb-fill-blocked-next="Break into a 25-minute starter Focus Block">Break into 25m Focus Block</button>
                    </div>
                </div>
            </div>

            <!-- Shared Reschedule / Placement Picker for Partial, Blocked & Couldn't Start -->
            <div class="cnm-fb-outcome-panel" id="cnmFbOutcomePanelReschedule" hidden>
                <div class="cnm-fb-field">
                    <label for="cnmFbRemainingScheduleMode">Where should the remaining work go?</label>
                    <select class="cnm-fb-select" id="cnmFbRemainingScheduleMode">
                        <option value="keep">Keep on current placement</option>
                        <option value="date">Schedule on a specific day</option>
                        <option value="unscheduled">Leave unscheduled</option>
                    </select>
                </div>
                <div class="cnm-fb-form-row" id="cnmFbRemainingDateRow" hidden>
                    <div class="cnm-fb-field">
                        <label for="cnmFbRemainingTargetDate">Target day (with capacity)</label>
                        <select class="cnm-fb-select" id="cnmFbRemainingTargetDate"></select>
                    </div>
                    <div class="cnm-fb-field">
                        <label for="cnmFbRemainingCustomDate">Or pick any calendar date</label>
                        <input type="date" class="cnm-fb-input" id="cnmFbRemainingCustomDate">
                    </div>
                </div>
            </div>

            <div class="cnm-fb-field">
                <label for="cnmFbOutcomeStudyDate">Study / completion date</label>
                <input type="date"
                       class="cnm-fb-input"
                       id="cnmFbOutcomeStudyDate"
                       value="<?php echo esc_attr((string) ($vm['today_date'] ?? '')); ?>"
                       max="<?php echo esc_attr((string) ($vm['today_date'] ?? '')); ?>">
            </div>

            <div class="cnm-fb-field">
                <label for="cnmFbOutcomeNote">Outcome note (optional, private)</label>
                <textarea id="cnmFbOutcomeNote" class="cnm-fb-textarea" rows="2" maxlength="500" placeholder="Summary of problems solved or remaining work..."></textarea>
            </div>

            <div class="cnm-fb-form-error" id="cnmFbOutcomeFormError" role="alert" hidden></div>

            <div class="cnm-fb-modal-foot">
                <button type="submit" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSubmitMissionOutcomeBtn">Save mission outcome</button>
                <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelMissionOutcomeBtn">Cancel</button>
            </div>
        </form>
    </div>
</div>
