<?php
/**
 * Partial: Today Secondary Drawer — 28-Day Consistency Heatmap & Weekly Subject Balance
 */
if (!defined('ABSPATH')) {
    return;
}

$dueReviewCount = count($dto->dueReviewItems ?? []);
$hmRangeStartRaw = !empty($heatmap28d[0]['date']) ? (string) $heatmap28d[0]['date'] : $todayIsoForHm;
$hmRangeEndRaw = !empty($heatmap28d[count($heatmap28d) - 1]['date']) ? (string) $heatmap28d[count($heatmap28d) - 1]['date'] : $todayIsoForHm;
$hmRangeStart = function_exists('wp_date') && strtotime($hmRangeStartRaw) !== false ? wp_date('j M', strtotime($hmRangeStartRaw)) : $hmRangeStartRaw;
$hmRangeEnd = function_exists('wp_date') && strtotime($hmRangeEndRaw) !== false ? wp_date('j M', strtotime($hmRangeEndRaw)) : $hmRangeEndRaw;
$loggedTimerLabel = ($weeklyScheduledHours < 1.0)
    ? ((int) round($weeklyScheduledHours * 60) . 'm logged')
    : (rtrim(rtrim(number_format((float) $weeklyScheduledHours, 1), '0'), '.') . 'h logged');
$targetTimerLabel = ($weeklyDeclaredHours < 1.0)
    ? ((int) round($weeklyDeclaredHours * 60) . 'm/wk')
    : (rtrim(rtrim(number_format((float) $weeklyDeclaredHours, 1), '0'), '.') . 'h/wk');
?>
<section class="cnm-rh-card">
    <div class="cnm-rh-card-eyebrow"><?php echo esc_html(cnm_t('28-DAY MOMENTUM')); ?></div>
    <h3 class="cnm-rh-card-title-sm"><?php echo esc_html(cnm_t('Consistency & Rhythm')); ?></h3>
    <div class="cnm-rh-momentum-grid">
        <div class="cnm-rh-momentum-stat"><span class="cnm-rh-stat-num<?php echo ((int) $streakDays >= 1) ? ' cnm-rh-stat-num--gold' : ''; ?>"><?php echo (int) $streakDays; ?></span><span class="cnm-rh-stat-label"><?php echo esc_html(cnm_t(((int) $streakDays === 1) ? 'Streak Day' : 'Streak Days')); ?></span></div>
        <div class="cnm-rh-momentum-stat"><span class="cnm-rh-stat-num"><?php echo (int) $testsCompleted; ?></span><span class="cnm-rh-stat-label"><?php echo esc_html(cnm_t(((int) $testsCompleted === 1) ? 'Mock' : 'Mocks')); ?></span></div>
        <div class="cnm-rh-momentum-stat"><span class="cnm-rh-stat-num"><?php echo (int) $activeDays28d; ?></span><span class="cnm-rh-stat-label"><?php echo esc_html(cnm_t(((int) $activeDays28d === 1) ? 'Active Day (28d)' : 'Active Days (28d)')); ?></span></div>
        <div class="cnm-rh-momentum-stat"><span class="cnm-rh-stat-num"><?php echo (int) $dueReviewCount; ?></span><span class="cnm-rh-stat-label"><?php echo esc_html(cnm_t(($dueReviewCount === 1) ? 'Due Review' : 'Due Reviews')); ?></span></div>
    </div>

    <div class="cnm-mini-heatmap-box" id="cnmTodayMiniHeatmap">
        <div class="cnm-mini-heatmap-head">
            <span><?php echo esc_html(cnm_t('Last 28 Days')); ?> (<?php echo esc_html($hmRangeStart . ' – ' . $hmRangeEnd); ?>)</span>
            <a class="cnm-mini-heatmap-link cnm-no-underline" href="<?php echo esc_url(site_url('/dashboard/refocus/progress-wins')); ?>"><?php echo esc_html(cnm_t('Progress & Wins')); ?> &rarr;</a>
        </div>
        <div class="cnm-mini-heatmap-weekdays" aria-hidden="true"><span>M</span><span>T</span><span>W</span><span>T</span><span>F</span><span>S</span><span>S</span></div>
        <div class="cnm-mini-heatmap-grid" role="group" aria-label="28-Day Study Consistency Calendar">
            <?php foreach ($heatmap28d as $hmDay):
                $hmDate = (string) ($hmDay['date'] ?? '');
                $hmFocus = (int) ($hmDay['focus_minutes'] ?? 0);
                $hmProbs = (int) ($hmDay['problems_solved'] ?? 0);
                $hmTasks = (int) ($hmDay['tasks_completed'] ?? 0);
                $hmLevel = max(0, min(4, (int) ($hmDay['intensity_level'] ?? 0)));
                $hmIsToday = ($hmDate === $todayIsoForHm);
                $hmIsFuture = !empty($hmDay['is_future']);
                $hmTip = $hmIsFuture ? sprintf('%s · Upcoming', $hmDate) : sprintf('%s · %dm Focus · %d Problems · %d Tasks', $hmDate, $hmFocus, $hmProbs, $hmTasks);
            ?>
                <button type="button" class="cnm-heatmap-cell cnm-heatmap-cell--lvl-<?php echo (int) $hmLevel; ?><?php echo $hmIsToday ? ' cnm-heatmap-cell--today' : ''; ?><?php echo $hmIsFuture ? ' cnm-heatmap-cell--future' : ''; ?>" data-date="<?php echo esc_attr($hmDate); ?>" data-focus-mins="<?php echo (int) $hmFocus; ?>" data-problems="<?php echo (int) $hmProbs; ?>" data-tasks="<?php echo (int) $hmTasks; ?>" data-intensity="<?php echo (int) $hmLevel; ?>" <?php if ($hmIsFuture): ?>disabled<?php endif; ?> title="<?php echo esc_attr($hmTip); ?>" aria-label="<?php echo esc_attr($hmTip); ?>"></button>
            <?php endforeach; ?>
        </div>
        <div class="cnm-mini-heatmap-legend" aria-hidden="true">
            <span class="cnm-hm-legend-scale"><span><?php echo esc_html(cnm_t('Less')); ?></span><span class="cnm-hm-swatch cnm-heatmap-cell--lvl-0"></span><span class="cnm-hm-swatch cnm-heatmap-cell--lvl-1"></span><span class="cnm-hm-swatch cnm-heatmap-cell--lvl-2"></span><span class="cnm-hm-swatch cnm-heatmap-cell--lvl-3"></span><span class="cnm-hm-swatch cnm-heatmap-cell--lvl-4"></span><span><?php echo esc_html(cnm_t('More')); ?></span></span>
            <span class="cnm-hm-legend-today"><span class="cnm-hm-swatch cnm-heatmap-cell--today"></span><span><?php echo esc_html(cnm_t('Today')); ?></span></span>
        </div>
        <div class="cnm-heatmap-readout-mini" id="cnmTodayHeatmapReadout" aria-live="polite"><?php echo esc_html(cnm_t('Tap or hover any day to see your study log.')); ?></div>
    </div>

    <div class="cnm-u-mt-4 cnm-pt-3 cnm-border-t">
        <div class="cnm-rh-progress-bar"><div class="cnm-rh-progress-fill" style="width: <?php echo esc_attr($weeklyPercent); ?>%;"></div></div>
        <div class="cnm-rh-progress-labels">
            <span><?php echo (int) $weeklyCompleted; ?> / <?php echo (int) $weeklyPlanned; ?> sessions (<?php echo (int) round($weeklyPercent); ?>%)</span>
            <span>Focus timer: <?php echo esc_html($loggedTimerLabel . ' · Target ' . $targetTimerLabel); ?></span>
        </div>
        <?php if ($weeklySubjectTotalMins > 0 && !empty($weeklySubjectMix)): ?>
            <div class="cnm-subject-mix-list" aria-label="Weekly Subject Balance">
                <?php
                $subjColors = ['Physics' => 'var(--cnm-subject-physics)', 'Chemistry' => 'var(--cnm-subject-chemistry)', 'Biology' => 'var(--cnm-gold)', 'Mathematics' => 'var(--cnm-gold)'];
                foreach ($weeklySubjectMix as $smRow):
                    $smName = (string) ($smRow['subject'] ?? '');
                    $smMins = (int) ($smRow['minutes'] ?? 0);
                    $smPct = max(0, min(100, (int) ($smRow['pct'] ?? 0)));
                    $smColor = $subjColors[$smName] ?? 'var(--cnm-gold)';
                    $isThirdSlot = in_array($smName, ['Biology', 'Mathematics'], true);
                ?>
                    <div class="cnm-subject-mix-row">
                        <div class="cnm-subject-mix-meta"><span><?php if ($isThirdSlot): ?><span id="cnmStudyRhythmThirdSubject"><?php echo esc_html($smName); ?></span><?php else: ?><?php echo esc_html($smName); ?><?php endif; ?></span><span><?php echo (int) $smMins; ?>m (<?php echo (int) $smPct; ?>%)</span></div>
                        <div class="cnm-subject-mix-track"><div class="cnm-subject-mix-fill" style="width: <?php echo (int) $smPct; ?>%; background: <?php echo esc_attr($smColor); ?>;"></div></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="cnm-rh-card-sub cnm-mt-2 cnm-u-mb-0 cnm-fs-sm cnm-u-color-muted">Log a focus session to see subject balance (Physics · Chemistry · <span id="cnmStudyRhythmThirdSubject"><?php echo $isNeet ? 'Biology' : 'Mathematics'; ?></span>).</p>
        <?php endif; ?>
        <?php if (!$isParentObserver): ?>
            <div class="cnm-u-mt-2"><a class="btn text cnm-fs-md cnm-text-gold" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>"><?php echo esc_html(cnm_t('Open Weekly Planner')); ?> &rarr;</a></div>
        <?php endif; ?>
    </div>
</section>
