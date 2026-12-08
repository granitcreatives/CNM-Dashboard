<?php
/**
 * Partial: REFOCUS Focus Blocks v1 Two-Column Execution Workspace
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- Two-Column Workspace Grid -->
<div class="cnm-fb-grid" id="cnmFbWorkspaceGrid">
    <!-- Primary Focus Column -->
    <div class="cnm-fb-primary-col">

        <!-- 1. READY SCREEN -->
        <section class="cnm-fb-card" id="cnmFbReadySection" aria-labelledby="cnmFbReadyHeading">
            <div class="cnm-fb-card-top">
                <h2 class="cnm-fb-section-title" id="cnmFbReadyHeading"><span id="focusSessionStateTitle">Ready to focus.</span></h2>
                <div class="cnm-fb-pill-group">
                    <span class="cnm-fb-subject-pill" id="cnmFbReadySubjectPill" data-subject="Physics">Physics</span>
                    <span class="cnm-fb-source-pill" id="focusMissionSourceBadge">From Daily Missions</span>
                </div>
            </div>

            <div id="cnmFbMissingMissionAlert" class="cnm-fb-inline-notice" hidden role="status"></div>

            <!-- Selected Mission Box -->
            <div class="cnm-fb-mission-box" id="focusCanonicalMissionBox">
                <div id="focusLinkedMissionCard" data-canonical-task-id="<?php echo esc_attr((string) ($selectedMission['id'] ?? '')); ?>">
                    <div class="cnm-fb-mission-header-row">
                        <span class="cnm-fb-field-kicker" id="cnmFbMissionModeKicker">Mission</span>
                        <?php if ($canEdit): ?>
                            <button type="button" class="cnm-fb-link-btn" id="cnmFbOpenPickerBtn">Change mission &rarr;</button>
                        <?php endif; ?>
                    </div>
                    <h3 class="cnm-fb-mission-title" id="focusCanonicalMissionTitle"><?php echo esc_html((string) ($selectedMission['title'] ?? 'Choose a mission or standalone study objective')); ?></h3>
                    <div class="cnm-fb-mission-meta" id="cnmFbReadyMissionMeta"></div>
                    <div class="cnm-fb-criterion-box" id="cnmFbReadyCriterionBox" hidden>
                        <span class="cnm-fb-criterion-lbl">Done means:</span>
                        <span id="cnmFbReadyCriterionText"></span>
                    </div>
                </div>
            </div>

            <!-- Empty-missions helper when student has no Daily Missions -->
            <div class="cnm-fb-empty-missions-box" id="cnmFbNoMissionsBox" hidden>
                <p>No Daily Missions are scheduled yet. Start a standalone Focus Block below or open Daily Missions to plan today&rsquo;s tasks.</p>
                <div class="cnm-fb-inline-row">
                    <a class="cnm-fb-btn cnm-fb-btn-secondary" href="<?php echo esc_url($dailyMissionsUrl); ?>">Open Daily Missions</a>
                </div>
            </div>

            <!-- Standalone Mode Extra Subject / Chapter Inputs -->
            <div class="cnm-fb-standalone-fields" id="cnmFbStandaloneFields" hidden>
                <div class="cnm-fb-form-row">
                    <div class="cnm-fb-field">
                        <label for="cnmFbStandaloneSubject">Subject</label>
                        <select id="cnmFbStandaloneSubject" class="cnm-fb-select">
                            <option value="Physics">Physics</option>
                            <option value="Chemistry">Chemistry</option>
                            <option value="Mathematics">Mathematics</option>
                            <option value="Biology">Biology</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div class="cnm-fb-field">
                        <label for="cnmFbStandaloneChapter">Chapter / topic (optional)</label>
                        <input type="text" id="cnmFbStandaloneChapter" list="cnmFbCanonicalChaptersList" class="cnm-fb-input" maxlength="160" placeholder="e.g. Rotational Dynamics">
                        <datalist id="cnmFbCanonicalChaptersList">
                            <?php
                            $fbCatalog = \CNM\Dashboard\Services\ChapterWeightageData::getEnrichedCatalogForExam('ALL');
                            foreach ($fbCatalog as $fbSubj => $fbClasses):
                                foreach ($fbClasses as $fbCls => $fbChaps):
                                    foreach ($fbChaps as $fbCh):
                                        $fbLabel = sprintf('%s · %s (%s%s)', $fbSubj, $fbCls, (string) $fbCh['weightage_label'], !empty($fbCh['yield_short']) ? ' · ' . $fbCh['yield_short'] : '');
                            ?>
                                <option value="<?php echo esc_attr((string) $fbCh['clean_title']); ?>" label="<?php echo esc_attr($fbLabel); ?>"></option>
                            <?php
                                    endforeach;
                                endforeach;
                            endforeach;
                            ?>
                        </datalist>
                    </div>
                </div>
                <p class="cnm-fb-hint">Standalone Focus Blocks record study time without creating a planner task.</p>
            </div>

            <!-- Session Objective -->
            <div class="cnm-fb-field">
                <label for="cnmFbReadyObjectiveInput">Your objective</label>
                <input type="text"
                       id="cnmFbReadyObjectiveInput"
                       class="cnm-fb-input"
                       maxlength="250"
                       placeholder="What concretely do you intend to study in this block?"
                       value="<?php echo esc_attr((string) ($selectedMission['objective'] ?? '')); ?>"
                       <?php echo $canEdit ? '' : 'readonly'; ?>>
                <div id="focusCanonicalMissionObjective" class="cnm-fb-sr-mirror"><?php echo esc_html((string) ($selectedMission['objective'] ?? '')); ?></div>
            </div>

            <!-- Customisable Focus Duration -->
            <div class="cnm-fb-field">
                <span class="cnm-fb-label" id="cnmFbDurationGroupLabel">Focus duration</span>
                <div class="cnm-fb-duration-grid" role="group" aria-labelledby="cnmFbDurationGroupLabel">
                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 25 ? ' active' : ''; ?>" id="btnDuration25" data-duration-preset="25">25 min</button>
                    <button type="button" class="cnm-fb-dur-btn<?php echo in_array($suggestedMins, [45, 50], true) ? ' active' : ''; ?>" id="btnDuration45" data-duration-preset="<?php echo $suggestedMins === 50 ? '50' : '45'; ?>"><?php echo $suggestedMins === 50 ? '50 min' : '45 min'; ?></button>
                    <button type="button" class="cnm-fb-dur-btn<?php echo $suggestedMins === 60 ? ' active' : ''; ?>" id="btnDuration60" data-duration-preset="60">60 min</button>
                    <button type="button" class="cnm-fb-dur-btn<?php echo (!in_array($suggestedMins, [25, 45, 50, 60], true) && $suggestedMins === 90) ? ' active' : ''; ?>" id="btnDuration90" data-duration-preset="90">90 min</button>
                    <button type="button" class="cnm-fb-dur-btn<?php echo (!in_array($suggestedMins, [25, 45, 50, 60, 90], true)) ? ' active' : ''; ?>" id="btnDurationCustom" data-duration-preset="custom">Custom</button>
                </div>
                <div class="cnm-fb-custom-dur-wrap" id="cnmFbCustomDurationWrap" hidden>
                    <label for="cnmFbCustomDurationInput">Custom duration (minutes, 5–300)</label>
                    <input type="number" id="cnmFbCustomDurationInput" class="cnm-fb-input" min="1" max="300" value="<?php echo esc_attr((string) $suggestedMins); ?>">
                </div>
                <p class="cnm-fb-hint" id="cnmFbDurationHint"><?php echo esc_html($suggestionLabel); ?></p>
            </div>

            <details class="cnm-fb-prep-details">
                <summary>Prepare your space</summary>
                <ul class="cnm-fb-prep-list">
                    <li>Keep your textbook, notebook, or linked lesson ready before starting.</li>
                    <li>Put your phone out of reach; if something pulls your attention, log it quickly without guilt.</li>
                    <li>Opening your linked lesson preserves your running Focus Block.</li>
                </ul>
            </details>

            <?php if ($canEdit): ?>
                <div class="cnm-fb-cta-row">
                    <button type="button" class="cnm-fb-btn cnm-fb-btn-primary cnm-fb-btn-lg" id="cnmFbStartBtn">
                        Start Focus Block &rarr;
                    </button>
                    <a class="cnm-fb-btn cnm-fb-btn-secondary" id="focusCanonicalMissionActivity" href="#" hidden>
                        Open lesson
                    </a>
                    <button type="button" class="cnm-fb-link-btn" id="cnmFbToggleStandaloneBtn">
                        Study something else
                    </button>
                </div>
            <?php endif; ?>
        </section>

        <!-- 2. ACTIVE & PAUSED SESSION SCREEN (Zero decorative timer ring) -->
        <section class="cnm-fb-card" id="cnmFbActiveSection" hidden aria-labelledby="cnmFbActiveTitle">
            <div class="cnm-fb-card-top">
                <div class="cnm-fb-pill-group">
                    <span class="cnm-fb-subject-pill" id="cnmFbActiveSubjectPill">Physics</span>
                    <span class="cnm-fb-source-pill" id="cnmFbActiveSourcePill">From Daily Missions</span>
                </div>
                <span class="cnm-fb-status-pill" id="cnmFbActiveStateBadge" data-state="active">In progress</span>
            </div>

            <h2 class="cnm-fb-active-title" id="cnmFbActiveTitle">Focus Block</h2>
            <div class="cnm-fb-mission-meta" id="cnmFbActiveChapterMeta"></div>

            <div class="cnm-fb-active-obj-box">
                <div class="cnm-fb-mission-header-row">
                    <span class="cnm-fb-field-kicker">Your objective</span>
                    <?php if ($canEdit): ?>
                        <button type="button" class="cnm-fb-link-btn" id="cnmFbEditActiveObjBtn">Edit objective</button>
                    <?php endif; ?>
                </div>
                <p class="cnm-fb-active-obj-text" id="cnmFbActiveObjectiveText"></p>
                <div class="cnm-fb-inline-edit-obj" id="cnmFbActiveObjEditWrap" hidden>
                    <label class="cnm-fb-sr-only" for="cnmFbActiveObjInput">Edit session objective</label>
                    <input type="text" id="cnmFbActiveObjInput" class="cnm-fb-input" maxlength="250">
                    <div class="cnm-fb-inline-row">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbSaveActiveObjBtn">Save objective</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbCancelActiveObjBtn">Cancel</button>
                    </div>
                </div>
            </div>

            <div id="cnmFbMidSessionChangeNotice" class="cnm-fb-inline-notice" hidden role="status"></div>

            <!-- Typographic Timer Readout & Zen Mode Breathing Radial Progress Ring -->
            <div class="cnm-fb-timer-box" id="cnmFbTimerBox">
                <div class="cnm-zen-momentum-row">
                    <span class="cnm-zen-momentum-badge" id="cnmZenMomentumBadge" data-state="active">
                        <span class="cnm-zen-momentum-dot" aria-hidden="true"></span>
                        <span id="cnmZenMomentumText">Deep Focus Momentum &middot; Locked In</span>
                    </span>
                </div>
                <div class="cnm-zen-ring-stage" id="cnmZenRingStage" aria-hidden="true">
                    <div class="cnm-zen-ring-halo"></div>
                    <svg class="cnm-zen-ring-svg" viewBox="0 0 200 200">
                        <defs>
                            <linearGradient id="cnmZenRingGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                                <stop offset="0%" stop-color="#38BDF8" />
                                <stop offset="55%" stop-color="#D4AF37" />
                                <stop offset="100%" stop-color="#FDE68A" />
                            </linearGradient>
                        </defs>
                        <circle class="cnm-zen-ring-track" cx="100" cy="100" r="86" />
                        <circle class="cnm-zen-ring-progress" id="cnmZenProgressCircle" cx="100" cy="100" r="86"
                                stroke-dasharray="540.35" stroke-dashoffset="0" />
                    </svg>
                    <div class="cnm-zen-ring-center-label">
                        <span class="cnm-zen-ring-pct" id="cnmZenRingPct">100%</span>
                        <span class="cnm-zen-ring-sub">Deep Work</span>
                    </div>
                </div>
                <div class="cnm-fb-timer-main-line">
                    <span class="cnm-fb-clock-digits" id="cnmFbRemainingClock">60:00</span>
                    <span class="cnm-fb-clock-planned" id="cnmFbPlannedLabel">remaining of 60 min</span>
                </div>
                <div class="cnm-fb-clock-elapsed" id="cnmFbElapsedLabel">0m 00s elapsed &middot; Pauses excluded</div>
                <div class="cnm-fb-clock-submeta" id="cnmFbActiveSubMeta"></div>
            </div>

            <?php if ($canEdit): ?>
                <div class="cnm-fb-active-controls" id="cnmFbActiveControls">
                    <div class="cnm-fb-control-pair">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbPauseBtn">&#10074;&#10074; Pause</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbResumeBtn" hidden>&#9654; Resume</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbOpenDistractionBtn">&#9873; Log distraction</button>
                    </div>
                    <button type="button" class="cnm-fb-btn cnm-fb-btn-outline-wide" id="cnmFbFinishBtn">Finish block</button>
                    <p class="cnm-fb-hint" id="cnmFbActiveFooterHint">Record your outcome when you finish. Ending early preserves recorded study time and leaves the mission unfinished.</p>
                </div>
            <?php endif; ?>

            <!-- Supporting Linked Learning Activity -->
            <div class="cnm-fb-linked-activity-card" id="cnmFbActiveActivityCard" hidden>
                <div>
                    <span class="cnm-fb-field-kicker" id="cnmFbActiveActivityKind">Linked learning activity</span>
                    <div class="cnm-fb-activity-title" id="cnmFbActiveActivityTitle"></div>
                </div>
                <a class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbActiveActivityLink" href="#">Open lesson &rarr;</a>
            </div>
        </section>

        <!-- 3. FINISH & RECORD SESSION OUTCOME SCREEN (Timer ended / Finished early) -->
        <section class="cnm-fb-card" id="cnmFbFinishSection" hidden aria-labelledby="cnmFbFinishHeading">
            <div class="cnm-fb-card-top">
                <span class="cnm-fb-status-pill" id="cnmFbFinishStateBadge" data-state="timer_ended">Planned time ended</span>
                <span class="cnm-fb-subject-pill" id="cnmFbFinishSubjectPill">Physics</span>
            </div>

            <h2 class="cnm-fb-section-title" id="cnmFbFinishHeading">Review &amp; save your Focus Block</h2>
            <p class="cnm-fb-hint" id="cnmFbFinishSubcopy">Your mission stays unfinished until you record a mission outcome.</p>

            <div class="cnm-fb-finish-metrics">
                <div class="cnm-fb-stat-tile">
                    <span class="cnm-fb-stat-lbl">Planned duration</span>
                    <strong class="cnm-fb-stat-val" id="cnmFbFinishPlannedVal">60 min</strong>
                </div>
                <div class="cnm-fb-stat-tile">
                    <span class="cnm-fb-stat-lbl">Recorded study time</span>
                    <strong class="cnm-fb-stat-val" id="cnmFbFinishRecordedVal">60 min</strong>
                    <span class="cnm-fb-stat-note" id="cnmFbFinishRecordedNote">Pauses excluded</span>
                </div>
                <div class="cnm-fb-stat-tile">
                    <span class="cnm-fb-stat-lbl">Distractions logged</span>
                    <strong class="cnm-fb-stat-val" id="cnmFbFinishDistractionVal">0</strong>
                    <span class="cnm-fb-stat-note" id="cnmFbFinishDistractionNote">No penalty for honest logging</span>
                </div>
            </div>

            <div id="cnmFbFinishReportedAdjNotice" class="cnm-fb-inline-notice" hidden></div>

            <div class="cnm-fb-field">
                <label for="cnmFbReflectionInput">Optional reflection (private to your workspace)</label>
                <textarea id="cnmFbReflectionInput" class="cnm-fb-textarea" rows="3" maxlength="2000" placeholder="What clicked, what slowed you down, or where should you pick up next?"></textarea>
            </div>

            <?php if ($canEdit): ?>
                <div class="cnm-fb-cta-row">
                    <button type="button" class="cnm-fb-btn cnm-fb-btn-primary cnm-fb-btn-lg" id="cnmFbSaveSessionBtn">Save session</button>
                </div>

                <div class="cnm-fb-extend-box" id="cnmFbExtendBox">
                    <span class="cnm-fb-field-kicker">Continue studying</span>
                    <div class="cnm-fb-inline-row">
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" data-fb-extend="15">+15 min</button>
                        <button type="button" class="cnm-fb-btn cnm-fb-btn-secondary" data-fb-extend="30">+30 min</button>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <!-- 4. SAVED SESSION RECEIPT & MISSION FOLLOW-UP -->
        <section class="cnm-fb-card" id="cnmFbSavedSection" hidden aria-labelledby="cnmFbSavedHeading">
            <div class="cnm-fb-card-top">
                <span class="cnm-fb-status-pill" data-state="saved">Saved session</span>
                <span class="cnm-fb-subject-pill" id="cnmFbSavedSubjectPill">Physics</span>
            </div>

            <h2 class="cnm-fb-section-title" id="cnmFbSavedHeading">Focus Block saved to your workspace</h2>
            <p class="cnm-fb-hint" id="cnmFbSavedSummaryText"></p>

            <div id="cnmFbSavedObjChangedBox" class="cnm-fb-banner cnm-fb-banner-warn" hidden>
                <strong>Mission objective changed during this session</strong>
                <p id="cnmFbSavedObjChangedBody"></p>
                <label class="cnm-fb-check-row" for="cnmFbObjChangeAckCheck">
                    <input type="checkbox" id="cnmFbObjChangeAckCheck">
                    <span>I reviewed the updated mission objective before recording an outcome for the current mission.</span>
                </label>
            </div>

            <div id="cnmFbSavedMissingMissionBox" class="cnm-fb-inline-notice" hidden></div>

            <div class="cnm-fb-cta-row">
                <button type="button" class="cnm-fb-btn cnm-fb-btn-primary" id="cnmFbOpenMissionOutcomeBtn">Record mission outcome</button>
                <a class="cnm-fb-btn cnm-fb-btn-secondary" id="cnmFbBackToMissionsBtn" href="<?php echo esc_url($dailyMissionsUrl); ?>">Back to Daily Missions</a>
                <button type="button" class="cnm-fb-link-btn" id="cnmFbStartAnotherBtn">Start another Focus Block</button>
            </div>
        </section>
    </div>

    <!-- Right Summary & Recent Sessions Column -->
    <aside class="cnm-fb-side-col" aria-label="Recorded study summary and recent Focus Blocks">
        <section class="cnm-fb-card cnm-fb-summary-card">
            <div class="cnm-fb-summary-block">
                <span class="cnm-fb-field-kicker">Recorded today</span>
                <strong class="cnm-fb-big-stat" id="cnmFbRecordedTodayVal"><?php echo esc_html((string) ($recToday['formatted'] ?? '0 min')); ?></strong>
                <span class="cnm-fb-hint"><?php echo esc_html((string) ($recToday['detail_label'] ?? 'Timer-recorded time · Pauses excluded')); ?></span>
            </div>

            <div class="cnm-fb-summary-divider"></div>

            <div class="cnm-fb-summary-block">
                <span class="cnm-fb-field-kicker" id="cnmFbSevenDayPeriodLabel"><?php echo esc_html((string) ($sevenAvg['period_label'] ?? '7-day average (timer-recorded)')); ?></span>
                <strong class="cnm-fb-mid-stat" id="cnmFbSevenDayAvgVal"><?php echo esc_html((string) ($sevenAvg['formatted'] ?? '0 min / day')); ?></strong>
            </div>
        </section>

        <section class="cnm-fb-card cnm-fb-history-card" aria-labelledby="cnmFbHistoryHeading">
            <div class="cnm-fb-mission-header-row">
                <h2 class="cnm-fb-side-heading" id="cnmFbHistoryHeading">Recent sessions</h2>
            </div>
            <div class="cnm-fb-history-list" id="cnmFbRecentList"></div>
        </section>
    </aside>
</div>
