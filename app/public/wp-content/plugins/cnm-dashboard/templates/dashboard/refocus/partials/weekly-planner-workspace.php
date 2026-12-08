<?php
/**
 * Partial: REFOCUS Weekly Planner v1 Desktop Grid, Right Rail & Mobile Agenda
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<!-- 5. DESKTOP WORKSPACE: 7-Day Calendar / List + Bottom Unscheduled Tray + Right Context Rail -->
<div class="cnm-wp-desktop-workspace" id="cnmWpDesktopWorkspace">
    <div class="cnm-wp-board-col">
        <div class="cnm-wp-board-toolbar">
            <div class="cnm-wp-view-tabs" role="tablist" aria-label="Calendar display mode">
                <button type="button" class="cnm-wp-view-tab is-active" id="cnmWpTabWeekBtn" role="tab" aria-selected="true" data-wp-view-mode="week">
                    Week
                </button>
                <button type="button" class="cnm-wp-view-tab" id="cnmWpTabListBtn" role="tab" aria-selected="false" data-wp-view-mode="list">
                    List
                </button>
            </div>

            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                <?php if (((int) ($conflictsCap['overlap_count'] ?? 0) + (int) ($conflictsCap['window_count'] ?? 0)) > 0): ?>
                    <span class="cnm-wp-conflict-tag cnm-pad-chip cnm-fs-sm" id="cnmWpConflictSummaryBadge">
                        <?php echo (int) ($conflictsCap['overlap_count'] ?? 0); ?> overlap &middot; <?php echo (int) ($conflictsCap['window_count'] ?? 0); ?> outside-window
                    </span>
                <?php else: ?>
                    <span class="cnm-wp-conflict-tag cnm-pad-chip cnm-fs-sm" id="cnmWpConflictSummaryBadge" hidden></span>
                <?php endif; ?>

                <button type="button"
                        class="cnm-wp-btn cnm-wp-btn--subtle"
                        id="cnmWpToggleFullDayBtn"
                        aria-pressed="<?php echo !empty($calGrid['is_full_day_range']) ? 'true' : 'false'; ?>">
                    <?php echo !empty($calGrid['is_full_day_range']) ? 'Compact hours' : 'Full day (06:00–23:00)'; ?>
                </button>

                <a class="cnm-wp-btn cnm-wp-btn--subtle"
                   id="cnmWpOpenDailyMissionsLink"
                   href="<?php echo esc_url((string) ($vm['links']['daily_missions_url'] ?? site_url('/dashboard#daily-missions'))); ?>"
                   <?php echo $isParentView ? 'hidden' : ''; ?>>
                    Daily Missions &rarr;
                </a>
            </div>
        </div>

        <!-- 5A. Desktop 7-Day Timed Calendar Card -->
        <div class="cnm-wp-calendar-card" id="cnmWpWeekCalendarCard">
            <!-- 7-Day Column Headers -->
            <div class="cnm-wp-cal-header" id="cnmWpCalHeader">
                <div class="cnm-wp-cal-corner">Time</div>
                <?php foreach ($weekDays as $wDay): ?>
                    <div class="cnm-wp-cal-day-head<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?><?php echo !empty($wDay['is_selected']) ? ' is-selected' : ''; ?>"
                         data-day-header="<?php echo esc_attr((string) $wDay['date']); ?>">
                        <div class="cnm-wp-cal-day-head__top">
                            <button type="button"
                                    class="cnm-wp-cal-day-select-btn"
                                    data-wp-select-day="<?php echo esc_attr((string) $wDay['date']); ?>">
                                <span class="cnm-wp-cal-day-name"><?php echo esc_html((string) $wDay['day_short']); ?></span>
                                <span class="cnm-wp-cal-day-date"><?php echo esc_html((string) $wDay['header_date_label']); ?></span>
                            </button>
                            <?php if ($canEdit): ?>
                                <button type="button"
                                        class="cnm-wp-cal-day-add-btn"
                                        data-wp-add-on-day="<?php echo esc_attr((string) $wDay['date']); ?>"
                                        data-suggested-start="<?php echo esc_attr((string) ($wDay['suggested_start_time'] ?? '16:00')); ?>"
                                        aria-label="Add study block on <?php echo esc_attr((string) $wDay['full_day_label']); ?>">
                                    +
                                </button>
                            <?php endif; ?>
                        </div>
                        <div class="cnm-wp-cal-day-alloc<?php echo !empty($wDay['has_daily_overload']) ? ' is-overloaded' : ''; ?>">
                            <?php echo esc_html((string) $wDay['allocated_label']); ?> allocated<?php echo !empty($wDay['untimed_count']) ? (' · ' . (int) $wDay['untimed_count'] . ' untimed') : ''; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Flexible / Duration-Needed Lane -->
            <div class="cnm-wp-cal-flex-row" id="cnmWpCalFlexRow" <?php echo !$hasAnyFlexibleInWeek ? 'hidden' : ''; ?>>
                <div class="cnm-wp-cal-flex-label">Flexible / Untimed</div>
                <?php foreach ($weekDays as $wDay): ?>
                    <div class="cnm-wp-cal-flex-cell" data-flex-day="<?php echo esc_attr((string) $wDay['date']); ?>">
                        <?php foreach (($wDay['flexible_blocks'] ?? []) as $fb): ?>
                            <button type="button"
                                    class="cnm-wp-flex-chip"
                                    data-wp-open-task="<?php echo esc_attr((string) $fb['id']); ?>"
                                    data-task-id="<?php echo esc_attr((string) $fb['id']); ?>"
                                    title="<?php echo esc_attr((string) $fb['title'] . ' (' . (string) $fb['duration_formatted'] . ')'); ?>">
                                <span class="cnm-wp-flex-chip__title"><?php echo esc_html((string) $fb['title']); ?></span>
                                <span class="cnm-wp-flex-chip__meta">
                                    <?php echo esc_html((string) $fb['subject']); ?> &middot; <?php echo esc_html((string) $fb['duration_formatted']); ?>
                                </span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Unified Time Scale Body (PX_PER_MINUTE = 1.5) -->
            <?php $gridHeightPx = (float) ($calGrid['total_height_px'] ?? 1170); ?>
            <div class="cnm-wp-cal-body"
                 id="cnmWpCalBody"
                 data-grid-start-minutes="<?php echo esc_attr((string) ($calGrid['start_minutes'] ?? 480)); ?>"
                 data-grid-end-minutes="<?php echo esc_attr((string) ($calGrid['end_minutes'] ?? 1260)); ?>"
                 data-px-per-minute="<?php echo esc_attr((string) ($calGrid['px_per_minute'] ?? 1.5)); ?>">
                <div class="cnm-wp-cal-time-axis" id="cnmWpCalTimeAxis" style="height: <?php echo esc_attr((string) $gridHeightPx); ?>px;">
                    <?php
                    $ticks = is_array($calGrid['ticks'] ?? null) ? $calGrid['ticks'] : [];
                    $tickCount = count($ticks);
                    foreach ($ticks as $tIdx => $tick):
                        if (empty($tick['is_hour']) && ($tickCount > 16)) {
                            continue;
                        }
                        $tickCls = 'cnm-wp-cal-time-tick';
                        if ($tIdx === 0) {
                            $tickCls .= ' cnm-wp-cal-time-tick--first';
                        } elseif ($tIdx === $tickCount - 1) {
                            $tickCls .= ' cnm-wp-cal-time-tick--last';
                        }
                    ?>
                        <span class="<?php echo esc_attr($tickCls); ?>" style="top: <?php echo esc_attr((string) $tick['top_px']); ?>px;">
                            <?php echo esc_html((string) $tick['label']); ?>
                        </span>
                    <?php endforeach; ?>
                </div>

                <?php foreach ($weekDays as $wDay): ?>
                    <div class="cnm-wp-cal-day-col<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?>"
                         data-cal-day="<?php echo esc_attr((string) $wDay['date']); ?>"
                         style="height: <?php echo esc_attr((string) $gridHeightPx); ?>px;">
                        <!-- Horizontal Time Gridlines -->
                        <?php foreach ($ticks as $tick): ?>
                            <div class="cnm-wp-cal-gridline<?php echo !empty($tick['is_hour']) ? ' cnm-wp-cal-gridline--hour' : ''; ?>"
                                 style="top: <?php echo esc_attr((string) $tick['top_px']); ?>px;"></div>
                        <?php endforeach; ?>

                        <!-- Unavailable Hatched Segments -->
                        <?php foreach (($wDay['unavailable_segments'] ?? []) as $uSeg): ?>
                            <div class="cnm-wp-cal-unavail-seg"
                                 style="top: <?php echo esc_attr((string) $uSeg['top_px']); ?>px; height: <?php echo esc_attr((string) $uSeg['height_px']); ?>px;"></div>
                        <?php endforeach; ?>

                        <!-- Open Scheduling Windows -->
                        <?php foreach (($wDay['open_windows'] ?? []) as $oWin): ?>
                            <div class="cnm-wp-cal-open-seg"
                                 style="top: <?php echo esc_attr((string) $oWin['top_px']); ?>px; height: <?php echo esc_attr((string) $oWin['height_px']); ?>px;"></div>
                        <?php endforeach; ?>

                        <!-- Fixed Commitments -->
                        <?php foreach (($wDay['fixed_commitments'] ?? []) as $fc): ?>
                            <div class="cnm-wp-cal-fixed"
                                 data-fixed-commitment-id="<?php echo esc_attr((string) $fc['id']); ?>"
                                 data-start-minutes="<?php echo esc_attr((string) $fc['start_minutes']); ?>"
                                 data-duration-minutes="<?php echo esc_attr((string) $fc['duration']); ?>"
                                 style="top: <?php echo esc_attr((string) $fc['top_px']); ?>px; height: <?php echo esc_attr((string) $fc['height_px']); ?>px;"
                                 title="<?php echo esc_attr((string) $fc['start_time'] . '–' . (string) $fc['end_time'] . ' · ' . (string) $fc['title'] . ' · Fixed commitment'); ?>">
                                <span class="cnm-wp-cal-fixed__time"><?php echo esc_html((string) $fc['start_time']); ?> – <?php echo esc_html((string) $fc['end_time']); ?></span>
                                <span class="cnm-wp-cal-fixed__title"><?php echo esc_html((string) $fc['title']); ?> &middot; Fixed</span>
                            </div>
                        <?php endforeach; ?>

                        <!-- Timed Flexible Study Blocks -->
                        <?php foreach (($wDay['timed_blocks'] ?? []) as $tb):
                            $laneCount = max(1, (int) ($tb['lane_count'] ?? 1));
                            $laneIndex = max(0, (int) ($tb['lane_index'] ?? 0));
                            $leftCss = $laneCount > 1
                                ? sprintf('calc(%d * (100%% / %d) + 2px)', $laneIndex, $laneCount)
                                : '3px';
                            $widthCss = $laneCount > 1
                                ? sprintf('calc((100%% / %d) - 4px)', $laneCount)
                                : 'calc(100% - 6px)';
                            $subjKey = (string) ($tb['subject_key'] ?? 'general');
                            $blockCls = 'cnm-wp-cal-block cnm-wp-cal-block--' . $subjKey;
                            if (!empty($tb['has_overlap_conflict'])) {
                                $blockCls .= ' is-conflict-overlap';
                            } elseif (!empty($tb['has_window_conflict'])) {
                                $blockCls .= ' is-conflict-window';
                            }
                            $fullAria = sprintf(
                                '%s, %s, %s to %s, %s, %s',
                                (string) $tb['title'],
                                (string) $tb['subject'],
                                (string) $tb['start_time'],
                                (string) $tb['end_time'],
                                (string) $tb['duration_formatted'],
                                !empty($tb['is_completed']) ? 'Reported complete' : 'Planned'
                            );
                        ?>
                            <button type="button"
                                    class="<?php echo esc_attr($blockCls); ?>"
                                    <?php echo $canEdit ? 'draggable="true"' : ''; ?>
                                    data-wp-open-task="<?php echo esc_attr((string) $tb['id']); ?>"
                                    data-task-id="<?php echo esc_attr((string) $tb['id']); ?>"
                                    data-scheduled-date="<?php echo esc_attr((string) $wDay['date']); ?>"
                                    data-start-time="<?php echo esc_attr((string) $tb['start_time']); ?>"
                                    data-start-minutes="<?php echo esc_attr((string) $tb['start_minutes']); ?>"
                                    data-duration-minutes="<?php echo esc_attr((string) $tb['duration']); ?>"
                                    data-lane-index="<?php echo esc_attr((string) $laneIndex); ?>"
                                    data-lane-count="<?php echo esc_attr((string) $laneCount); ?>"
                                    style="top: <?php echo esc_attr((string) $tb['top_px']); ?>px; height: <?php echo esc_attr((string) $tb['height_px']); ?>px; left: <?php echo esc_attr($leftCss); ?>; width: <?php echo esc_attr($widthCss); ?>;"
                                    title="<?php echo esc_attr($fullAria); ?>"
                                    aria-label="<?php echo esc_attr($fullAria); ?>">
                                <span class="cnm-wp-cal-block__top">
                                    <span><?php echo esc_html((string) $tb['start_time']); ?> – <?php echo esc_html((string) $tb['end_time']); ?></span>
                                    <span aria-hidden="true">&#8942;</span>
                                </span>
                                <span class="cnm-wp-cal-block__subj"><?php echo esc_html((string) $tb['subject']); ?></span>
                                <span class="cnm-wp-cal-block__title"><?php echo esc_html((string) $tb['title']); ?></span>
                                <span class="cnm-wp-cal-block__dur"><?php echo esc_html((string) $tb['duration_formatted']); ?></span>
                                <?php if (!empty($tb['has_overlap_conflict'])): ?>
                                    <span class="cnm-wp-conflict-tag">Overlap</span>
                                <?php elseif (!empty($tb['has_window_conflict'])): ?>
                                    <span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>
                                <?php endif; ?>
                                <span class="cnm-wp-cal-block__status <?php echo !empty($tb['is_completed']) ? 'cnm-wp-cal-block__status--done' : 'cnm-wp-cal-block__status--planned'; ?>">
                                    <?php echo !empty($tb['is_completed']) ? '✓ Reported complete' : '○ Planned'; ?>
                                </span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Explained Calendar Legend -->
            <div class="cnm-wp-cal-legend" aria-label="Calendar visual legend">
                <span class="cnm-wp-legend-item">
                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--unavail" aria-hidden="true"></span>
                    <span>Unavailable (outside your availability)</span>
                </span>
                <span class="cnm-wp-legend-item">
                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--open" aria-hidden="true"></span>
                    <span>Open scheduling window</span>
                </span>
                <span class="cnm-wp-legend-item">
                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--fixed" aria-hidden="true"></span>
                    <span>Fixed commitment</span>
                </span>
                <span class="cnm-wp-legend-item">
                    <span class="cnm-wp-legend-swatch cnm-wp-legend-swatch--conflict" aria-hidden="true"></span>
                    <span>Overlap conflict (tasks never auto-shifted)</span>
                </span>
            </div>
        </div>

        <!-- 5B. Desktop List View (Hidden by Default, Toggled by "List" Tab) -->
        <div class="cnm-wp-list-view" id="cnmWpDesktopListView" hidden></div>

        <!-- 5C. Separate Unscheduled Work Area (Strictly Excluded from Allocated Time) -->
        <section class="cnm-wp-unscheduled-tray" id="cnmWpUnscheduledSection" aria-labelledby="cnmWpUnscheduledHeading">
            <div class="cnm-wp-unscheduled-head">
                <h2 id="cnmWpUnscheduledHeading">
                    <span>Unscheduled this week (<span id="cnmWpUnscheduledCount"><?php echo count($unscheduledTasks); ?></span>)</span>
                    <span class="cnm-wp-unscheduled-note">&middot; Not included in allocated time</span>
                </h2>
                <?php if ($canEdit): ?>
                    <span class="cnm-wp-unscheduled-note">Move with drag or Choose a time &rarr;</span>
                <?php endif; ?>
            </div>

            <div class="cnm-wp-unscheduled-list" id="cnmWpUnscheduledList">
                <?php if (empty($unscheduledTasks)): ?>
                    <div class="cnm-fs-md cnm-text-muted cnm-pad-btn-sm">
                        No unscheduled tasks waiting right now. You can park tasks here without affecting allocated study time.
                    </div>
                <?php else: ?>
                    <?php foreach ($unscheduledTasks as $uTask): ?>
                        <div class="cnm-wp-unscheduled-item"
                             data-unscheduled-task-id="<?php echo esc_attr((string) $uTask['id']); ?>"
                             <?php echo $canEdit ? 'draggable="true"' : ''; ?>>
                            <div class="cnm-wp-unscheduled-item__info">
                                <div class="cnm-wp-unscheduled-item__title"><?php echo esc_html((string) $uTask['title']); ?></div>
                                <div class="cnm-wp-unscheduled-item__meta">
                                    <span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--<?php echo esc_attr((string) ($uTask['subject_key'] ?? 'general')); ?>">
                                        <span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>
                                        <?php echo esc_html((string) $uTask['subject']); ?>
                                    </span>
                                    <?php if (!empty($uTask['is_untimed'])): ?>
                                        <span class="cnm-wp-duration-needed-pill">Duration needed</span>
                                    <?php else: ?>
                                        <span><?php echo esc_html((string) $uTask['duration_formatted']); ?></span>
                                    <?php endif; ?>
                                    <span>&middot; <?php echo esc_html((string) ($uTask['source_label'] ?? 'Weekly Planner')); ?></span>
                                </div>
                            </div>
                            <div class="cnm-wp-banner__actions">
                                <?php if ($canEdit): ?>
                                    <button type="button" class="cnm-wp-btn" data-wp-move-task="<?php echo esc_attr((string) $uTask['id']); ?>">
                                        Choose a time &rarr;
                                    </button>
                                <?php endif; ?>
                                <button type="button"
                                        class="cnm-wp-btn cnm-wp-btn--subtle"
                                        data-wp-open-task="<?php echo esc_attr((string) $uTask['id']); ?>"
                                        aria-label="Open details for <?php echo esc_attr((string) $uTask['title']); ?>">
                                    &#8942; More
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- 5D. Right Rail: Blueprint Milestone Context (with Collapsed Priority Explanations) & Suggested Work -->
    <aside class="cnm-wp-right-rail" aria-label="Blueprint context and suggested work">
        <section class="cnm-wp-side-card" id="cnmWpBlueprintContextCard" aria-labelledby="cnmWpMilestoneHeading">
            <div class="cnm-wp-side-eyebrow">
                <span aria-hidden="true">&#9873;</span>
                <span><?php echo esc_html((string) ($bpContext['eyebrow'] ?? "THIS PHASE'S MILESTONE")); ?></span>
            </div>
            <h2 class="cnm-wp-milestone-title" id="cnmWpMilestoneHeading">
                <?php echo esc_html((string) ($bpContext['milestone_title'] ?? 'No active Blueprint milestone yet')); ?>
            </h2>
            <?php if (!empty($bpContext['target_label'])): ?>
                <div class="cnm-wp-milestone-target" id="cnmWpMilestoneTarget">
                    <?php echo esc_html((string) $bpContext['target_label']); ?>
                </div>
            <?php endif; ?>
            <a class="cnm-wp-btn cnm-wp-btn--link cnm-pl-0 cnm-justify-start"
               id="cnmWpViewBlueprintLink"
               href="<?php echo esc_url((string) ($bpContext['blueprint_url'] ?? site_url('/dashboard/refocus/blueprint'))); ?>"
              >
                View blueprint &rarr;
            </a>

            <?php if (!empty($bpContext['priorities'])): ?>
                <details class="cnm-wp-collapsible" id="cnmWpBlueprintPrioritiesDetails">
                    <summary>
                        <span>Priority explanations (<?php echo count($bpContext['priorities']); ?>)</span>
                        <span aria-hidden="true">&#9662;</span>
                    </summary>
                    <div class="cnm-wp-prio-explain-list">
                        <?php foreach ($bpContext['priorities'] as $bpPrio): ?>
                            <div class="cnm-wp-prio-explain-item">
                                <strong><?php echo esc_html((string) $bpPrio['subject']); ?> &middot; <?php echo esc_html((string) $bpPrio['chapter']); ?></strong>
                                <div class="cnm-text-muted cnm-mt-1"><?php echo esc_html((string) $bpPrio['reason']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </section>

        <section class="cnm-wp-side-card" id="cnmWpSuggestionsCard" aria-labelledby="cnmWpSuggestionsHeading">
            <div class="cnm-wp-side-eyebrow">
                <span aria-hidden="true">&#128161;</span>
                <span id="cnmWpSuggestionsHeading">Suggested work</span>
            </div>
            <p class="cnm-mb-2 cnm-fs-sm cnm-text-muted">
                Informed by Rank Snapshot, Mock Autopsy &amp; due revision. Reviewing never schedules work automatically.
            </p>
            <div class="cnm-wp-suggestions-list" id="cnmWpSuggestionsList">
                <?php if (empty($suggestions)): ?>
                    <div class="cnm-fs-md cnm-text-muted">
                        No unscheduled suggestions right now. Complete a Rank Snapshot chapter or Mock Autopsy to surface targeted recommendations.
                    </div>
                <?php else: ?>
                    <?php foreach ($suggestions as $sug): ?>
                        <div class="cnm-wp-suggestion-card" data-suggestion-id="<?php echo esc_attr((string) $sug['suggestion_id']); ?>">
                            <div class="cnm-wp-suggestion-card__title"><?php echo esc_html((string) $sug['title']); ?></div>
                            <div class="cnm-wp-suggestion-card__source">
                                <?php echo esc_html((string) $sug['subject']); ?> &middot; <?php echo esc_html((string) $sug['source_badge']); ?>
                            </div>
                            <div class="cnm-wp-suggestion-card__foot">
                                <span class="cnm-fs-sm cnm-text-muted"><?php echo (int) ($sug['suggested_duration'] ?? 45); ?> min</span>
                                <?php if ($canEdit): ?>
                                    <button type="button"
                                            class="cnm-wp-btn cnm-wp-btn--link cnm-pad-chip"
                                            data-wp-review-suggestion="<?php echo esc_attr((string) $sug['suggestion_id']); ?>"
                                           >
                                        Review &rarr;
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </aside>
</div>

<!-- 6. MOBILE SELECTED-DAY AGENDA (<= 959px; Readable Agenda Cards, Zero Shrunk 7-Column Grid) -->
<section class="cnm-wp-mobile-agenda" id="cnmWpMobileAgenda" aria-label="Selected day agenda">
    <!-- Compact 7-Day Selector Strip (>= 44x44px Touch Targets) -->
    <div class="cnm-wp-mobile-day-strip" id="cnmWpMobileDayStrip" role="tablist" aria-label="Select day of week">
        <?php foreach ($weekDays as $wDay): ?>
            <button type="button"
                    role="tab"
                    aria-selected="<?php echo !empty($wDay['is_selected']) ? 'true' : 'false'; ?>"
                    class="cnm-wp-mobile-day-pill<?php echo !empty($wDay['is_today']) ? ' is-today' : ''; ?><?php echo !empty($wDay['is_selected']) ? ' is-selected' : ''; ?>"
                    data-wp-select-day="<?php echo esc_attr((string) $wDay['date']); ?>">
                <span class="cnm-wp-mobile-day-pill__dow"><?php echo esc_html((string) $wDay['day_short']); ?></span>
                <span class="cnm-wp-mobile-day-pill__num"><?php echo esc_html((string) $wDay['day_number']); ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <div class="cnm-wp-mobile-day-heading">
        <h2 id="cnmWpMobileDayTitle">
            <?php echo esc_html((string) ($selectedDayModel['full_day_label'] ?? 'Selected day')); ?>
        </h2>
        <span id="cnmWpMobileDayAllocated">
            <?php echo esc_html((string) ($selectedDayModel['allocated_label'] ?? '0h')); ?> allocated today
        </span>
    </div>

    <div class="cnm-wp-agenda-cards" id="cnmWpMobileAgendaCards">
        <?php
        $mobileItems = is_array($selectedDayModel['agenda_items'] ?? null) ? $selectedDayModel['agenda_items'] : [];
        if (empty($mobileItems)):
        ?>
            <div class="cnm-wp-agenda-card">
                <p class="cnm-u-m-0 cnm-text-muted cnm-fs-base">
                    No study blocks or fixed commitments scheduled on <?php echo esc_html((string) ($selectedDayModel['full_day_label'] ?? 'this day')); ?>.
                </p>
            </div>
        <?php else: ?>
            <?php foreach ($mobileItems as $mItem): ?>
                <?php if (($mItem['item_kind'] ?? '') === 'fixed_commitment'): ?>
                    <div class="cnm-wp-agenda-card cnm-wp-agenda-card--fixed">
                        <div class="cnm-wp-agenda-card__meta">
                            <span><?php echo esc_html((string) $mItem['start_time']); ?> – <?php echo esc_html((string) $mItem['end_time']); ?></span>
                            <span><?php echo (int) $mItem['duration']; ?> min</span>
                        </div>
                        <h3 class="cnm-wp-agenda-card__title"><?php echo esc_html((string) $mItem['title']); ?> &middot; Fixed</h3>
                    </div>
                <?php else: ?>
                    <article class="cnm-wp-agenda-card cnm-wp-agenda-card--<?php echo esc_attr((string) ($mItem['subject_key'] ?? 'general')); ?>"
                             data-mobile-task-id="<?php echo esc_attr((string) $mItem['id']); ?>">
                        <div class="cnm-wp-agenda-card__meta">
                            <span>
                                <?php echo !empty($mItem['start_time']) ? esc_html((string) $mItem['start_time'] . (!empty($mItem['end_time']) ? (' – ' . $mItem['end_time']) : '')) : 'Flexible time'; ?>
                            </span>
                            <?php if (!empty($mItem['is_untimed'])): ?>
                                <span class="cnm-wp-duration-needed-pill">Duration needed</span>
                            <?php else: ?>
                                <span><?php echo esc_html((string) $mItem['duration_formatted']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div>
                            <span class="cnm-refocus-subject-badge cnm-refocus-subject-badge--<?php echo esc_attr((string) ($mItem['subject_key'] ?? 'general')); ?>">
                                <span class="cnm-refocus-subject-badge__dot" aria-hidden="true"></span>
                                <?php echo esc_html((string) $mItem['subject']); ?>
                            </span>
                        </div>
                        <h3 class="cnm-wp-agenda-card__title"><?php echo esc_html((string) $mItem['title']); ?></h3>
                        <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-fs-md cnm-u-font-bold">
                            <span class="<?php echo !empty($mItem['is_completed']) ? 'cnm-u-color-emerald' : 'cnm-u-color-primary'; ?>">
                                <?php echo !empty($mItem['is_completed']) ? '✓ Reported complete' : '○ Planned'; ?>
                            </span>
                            <span class="cnm-text-muted cnm-fw-medium">&middot; <?php echo esc_html((string) ($mItem['source_label'] ?? 'Weekly Planner')); ?></span>
                            <?php if (!empty($mItem['has_overlap_conflict'])): ?>
                                <span class="cnm-wp-conflict-tag">Overlap</span>
                            <?php endif; ?>
                            <?php if (!empty($mItem['has_window_conflict'])): ?>
                                <span class="cnm-wp-conflict-tag cnm-wp-conflict-tag--window">Outside window</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($mItem['completion_criterion'])): ?>
                            <div class="cnm-wp-agenda-card__crit">
                                <strong class="cnm-text-primary">Done means:</strong> <?php echo esc_html((string) $mItem['completion_criterion']); ?>
                            </div>
                        <?php endif; ?>
                        <div class="cnm-wp-agenda-card__actions">
                            <button type="button" class="cnm-wp-btn" data-wp-open-task="<?php echo esc_attr((string) $mItem['id']); ?>">
                                Open task
                            </button>
                            <?php if ($canEdit): ?>
                                <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-move-task="<?php echo esc_attr((string) $mItem['id']); ?>">
                                    &#8942; Move
                                </button>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Mobile Collapsible Accordions: Unscheduled, Suggested Work & Blueprint Context -->
    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileUnscheduledDetails">
        <summary>
            <span>Unscheduled this week &middot; <span id="cnmWpMobileUnschedCount"><?php echo count($unscheduledTasks); ?></span> (Not in allocated time)</span>
            <span aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-wp-mobile-accordion__body" id="cnmWpMobileUnscheduledList">
            <?php if (empty($unscheduledTasks)): ?>
                <div class="cnm-fs-md cnm-text-muted">No unscheduled tasks.</div>
            <?php else: ?>
                <?php foreach ($unscheduledTasks as $uTask): ?>
                    <div class="cnm-wp-unscheduled-item">
                        <div class="cnm-wp-unscheduled-item__info">
                            <div class="cnm-wp-unscheduled-item__title"><?php echo esc_html((string) $uTask['title']); ?></div>
                            <div class="cnm-wp-unscheduled-item__meta">
                                <span><?php echo esc_html((string) $uTask['subject']); ?></span>
                                <span>&middot; <?php echo esc_html((string) $uTask['duration_formatted']); ?></span>
                            </div>
                        </div>
                        <div class="cnm-wp-banner__actions">
                            <?php if ($canEdit): ?>
                                <button type="button" class="cnm-wp-btn" data-wp-move-task="<?php echo esc_attr((string) $uTask['id']); ?>">Choose a time &rarr;</button>
                            <?php endif; ?>
                            <button type="button" class="cnm-wp-btn cnm-wp-btn--subtle" data-wp-open-task="<?php echo esc_attr((string) $uTask['id']); ?>">Open</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </details>

    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileSuggestionsDetails">
        <summary>
            <span>Suggested work &middot; <span id="cnmWpMobileSugCount"><?php echo count($suggestions); ?></span> items</span>
            <span aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-wp-mobile-accordion__body" id="cnmWpMobileSuggestionsList">
            <?php if (empty($suggestions)): ?>
                <div class="cnm-fs-md cnm-text-muted">No suggestions right now.</div>
            <?php else: ?>
                <?php foreach ($suggestions as $sug): ?>
                    <div class="cnm-wp-suggestion-card">
                        <div class="cnm-wp-suggestion-card__title"><?php echo esc_html((string) $sug['title']); ?></div>
                        <div class="cnm-wp-suggestion-card__source"><?php echo esc_html((string) $sug['subject']); ?> &middot; <?php echo esc_html((string) $sug['source_badge']); ?></div>
                        <?php if ($canEdit): ?>
                            <button type="button" class="cnm-wp-btn" data-wp-review-suggestion="<?php echo esc_attr((string) $sug['suggestion_id']); ?>">
                                Review suggestion &rarr;
                            </button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </details>

    <details class="cnm-wp-mobile-accordion" id="cnmWpMobileBlueprintDetails">
        <summary>
            <span>Phase milestone &middot; <?php echo esc_html((string) ($bpContext['milestone_title'] ?? '90-Day Blueprint')); ?></span>
            <span aria-hidden="true">&#9662;</span>
        </summary>
        <div class="cnm-wp-mobile-accordion__body">
            <?php if (!empty($bpContext['target_label'])): ?>
                <div class="cnm-fs-md cnm-text-muted"><?php echo esc_html((string) $bpContext['target_label']); ?></div>
            <?php endif; ?>
            <a class="cnm-wp-btn" href="<?php echo esc_url((string) ($bpContext['blueprint_url'] ?? site_url('/dashboard/refocus/blueprint'))); ?>">
                View 90-Day Blueprint &rarr;
            </a>
        </div>
    </details>

    <?php if ($canEdit): ?>
        <button type="button" class="cnm-wp-btn cnm-wp-btn--gold cnm-u-w-full" id="cnmWpMobileAddTaskBtn">
            + Add study block
        </button>
        <button type="button" class="cnm-wp-btn cnm-u-w-full" id="cnmWpMobileAvailabilityBtn">
            Availability &amp; commitments
        </button>
    <?php endif; ?>
</section>
