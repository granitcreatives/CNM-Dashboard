<?php
/**
 * Connected REFOCUS Planning Journey
 * My Roadmap -> Weekly Plan -> Today's Work -> Weekly Review
 *
 * Implements canonical task store integration with power_planner in UniversalToolRepository.
 *
 * @var \CNM\Dashboard\DTOs\DashboardDTO $dto
 */

$plan = $dto->refocusPlan ?? [];
$todayTasks = $plan['today_tasks'] ?? $dto->todayPlannedTasks ?? [];
$overdueTasks = $plan['overdue_tasks'] ?? [];
$weekSchedule = $plan['week_schedule'] ?? [];
$weeklyCapacity = $plan['weekly_capacity'] ?? [];
$roadmap = $plan['roadmap'] ?? ['goal' => 'Build stronger foundations.', 'horizon' => 'Target Exam 2027', 'priorities' => []];
$weeklyReview = $plan['weekly_review'] ?? [];
$refocusSessions = $plan['refocus_sessions'] ?? [];
$mentoring = $plan['mentoring'] ?? [];
$assignedMentor = $mentoring['assigned_mentor'] ?? null;
$isReviewShared = !empty($mentoring['is_shared']) && !empty($mentoring['shared_review']);
$sharedReviewMeta = $mentoring['shared_review'] ?? null;
$hasUnsharedDraftChanges = !empty($mentoring['has_unshared_draft_changes']);
$mentorFeedbackItems = is_array($mentoring['feedback_items'] ?? null) ? $mentoring['feedback_items'] : [];

$todayStr = $plan['current_date'] ?? wp_date('Y-m-d');
$activeWeekKey = $plan['active_week_key'] ?? wp_date('o-\WW');
$weekBoundsLabel = $plan['week_bounds']['label'] ?? 'Current Week';

// Weekly capacity calculations
$declaredWeeklyHours = (float)($weeklyCapacity['weekly_availability_hours'] ?? 28.5);
$totalScheduledMinutes = (int)($weeklyCapacity['total_scheduled_minutes'] ?? 0);
$totalScheduledHours = round($totalScheduledMinutes / 60, 1);
$isWeeklyOverloaded = !empty($weeklyCapacity['is_overloaded']);
$capacityPercent = $declaredWeeklyHours > 0 ? min(100, round(($totalScheduledHours / $declaredWeeklyHours) * 100)) : 0;
?>

<div class="cnm-refocus-hub-container" id="cnm-refocus-hub" data-today="<?php echo esc_attr($todayStr); ?>" data-active-week="<?php echo esc_attr($activeWeekKey); ?>" data-student-id="<?php echo esc_attr($dto->studentId); ?>">
    
    <!-- REFOCUS Hub Header -->
    <div class="title-row cnm-u-mb-6 cnm-u-items-start">
        <div>
            <div class="eyebrow cnm-s-c-gold cnm-s-ls-1p5px cnm-u-font-semi cnm-s-tt-uppercase cnm-s-fs-11px">
                REFOCUS &middot; Study Strategy, Planning &amp; Mentorship
            </div>
            <h1 class="cnm-s-m-8px-0-6px-0 cnm-s-fs-32px cnm-u-font-bold">A plan that fits your week.</h1>
            <p class="cnm-u-m-0 cnm-s-c-muted cnm-s-fs-14px">Make room for learning&mdash;and for the rest of your day.</p>
        </div>
        <div class="cnm-u-flex cnm-s-g-10px cnm-u-items-center cnm-u-flex-wrap">
            <a class="btn" id="cnm-btn-back-refocus-overview" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" aria-label="Open REFOCUS Overview">
                &larr; REFOCUS Overview
            </a>
            <button type="button" class="btn" id="cnm-btn-open-availability" aria-label="Set declared study availability">
                &#9889; Availability (<?php echo esc_html($declaredWeeklyHours); ?>h/wk)
            </button>
            <button type="button" class="btn primary" id="cnm-btn-open-add-task" aria-label="Schedule a new task">
                + Add task
            </button>
        </div>
    </div>

    <?php if (!empty($_GET['from']) && $_GET['from'] === 'blueprint'): ?>
    <div id="cnm-plan-blueprint-context-banner" class="cnm-u-mb-4 cnm-s-p-12px-16px cnm-s-rad-10px cnm-s-b-1px-solid-rgba-242-184-75-0p42 cnm-s-bg-rgba-242-184-75-0p10 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-3 cnm-u-flex-wrap">
        <div class="cnm-s-fs-13p5px cnm-s-c-text">
            <strong class="cnm-u-text-gold">90-Day Blueprint Context:</strong>
            Review your weekly commitments below, or return to Blueprint to select and apply suggested tasks. Opening this view never schedules work automatically.
        </div>
        <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="btn text cnm-u-text-gold cnm-u-font-bold cnm-s-fs-13px cnm-s-td-none">
            &larr; Back to 90-Day Blueprint
        </a>
    </div>
    <?php endif; ?>

    <!-- 4 Journey Tabs Matching Prototype -->
    <div class="tabs cnm-u-mb-6 cnm-s-bb-1px-solid-line cnm-s-pb-12px cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap cnm-u-items-center" id="cnm-refocus-tab-nav" role="tablist">
        <button type="button" class="active" data-refocus-tab="today" role="tab" aria-selected="true" aria-controls="cnm-tab-pane-today">Today</button>
        <button type="button" data-refocus-tab="week" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-week">Weekly Plan</button>
        <button type="button" data-refocus-tab="roadmap" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-roadmap">My Roadmap</button>
        <button type="button" data-refocus-tab="review" role="tab" aria-selected="false" aria-controls="cnm-tab-pane-review">Weekly Review</button>
        
        <div class="cnm-u-ml-auto cnm-u-flex cnm-s-g-10px cnm-u-items-center cnm-u-flex-wrap">
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="btn text cnm-s-fs-12px cnm-s-c-gold cnm-s-td-none" id="cnm-btn-open-weekly-planner-v1">
                Weekly Planner &nearr;
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="btn text cnm-s-fs-12px cnm-s-c-gold cnm-s-td-none" id="cnm-btn-open-blueprint-from-plan">
                90-Day Blueprint &nearr;
            </a>
            <button type="button" onclick="window.cnmNavigateTo('revision')" class="btn text cnm-s-fs-12px cnm-s-c-gold">
                Review Queue (<?php echo count($dto->dueReviewItems); ?>) &nearr;
            </button>
            <button type="button" onclick="window.cnmNavigateTo('power-planner')" class="btn text cnm-s-fs-12px cnm-s-c-muted">
                Power Planner Matrix &nearr;
            </button>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 1: TODAY'S WORK                                                  -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-block" id="cnm-tab-pane-today" role="tabpanel">
        <?php
        $planNextTask = null;
        if (is_array($todayTasks)) {
            foreach ($todayTasks as $ptItem) {
                $ptStatus = strtolower((string) ($ptItem['status'] ?? 'pending'));
                if ($ptStatus !== 'completed' && $ptStatus !== 'done' && $ptStatus !== 'cancelled') {
                    $planNextTask = $ptItem;
                    break;
                }
            }
        }
        ?>
        <?php if ($planNextTask !== null): ?>
            <section class="cnm-plan-next-step-hero" id="cnmPlanNextStepHero" aria-labelledby="cnmPlanNextStepTitle">
                <div class="cnm-plan-next-step-head">
                    <div>
                        <span class="cnm-plan-next-step-eyebrow">Your #1 Study Plan Step Right Now</span>
                        <h3 class="cnm-plan-next-step-title" id="cnmPlanNextStepTitle"><?php echo esc_html((string) ($planNextTask['title'] ?? 'Next planned block')); ?></h3>
                    </div>
                    <?php if (!empty($planNextTask['subject']) || !empty($planNextTask['duration_formatted'])): ?>
                        <span class="tag gold"><?php echo esc_html(trim((string) ($planNextTask['subject'] ?? '') . (!empty($planNextTask['duration_formatted']) ? ' · ' . $planNextTask['duration_formatted'] : ''))); ?></span>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
        
        <!-- Overdue Tasks (Displayed Separately if present) -->
        <?php if (!empty($overdueTasks)): ?>
            <div class="card cnm-u-mb-6 cnm-s-bc-rgba-223-193-130-0p4 cnm-s-bg-rgba-35-30-20-0p6" id="cnm-overdue-container">
                <div class="section-head cnm-u-mb-4">
                    <div>
                        <span class="tag gold cnm-u-text-10 cnm-s-ls-0p5px-2">OVERDUE UNFINISHED WORK</span>
                        <h3 class="cnm-s-m-6px-0-0-0 cnm-s-fs-16px">Unfinished tasks from earlier dates</h3>
                    </div>
                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" class="btn sm cnm-s-fs-12px cnm-s-p-6px-12px" id="cnm-btn-reschedule-all-overdue">
                            Move all to Today &rarr;
                        </button>
                    </div>
                </div>
                <p class="mini cnm-s-mt-0 cnm-s-mb-14px cnm-s-c-muted">
                    Unfinished work stays visible honestly. You can reschedule to Today or cancel.
                </p>
                <div class="cnm-overdue-list cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                    <?php foreach ($overdueTasks as $ot): ?>
                        <div class="task cnm-overdue-item cnm-s-p-12px-14px cnm-s-bg-surface-elevated cnm-s-rad-8px cnm-s-b-1px-solid-line cnm-u-flex cnm-u-items-center cnm-u-gap-3" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                            <span class="tag cnm-s-bg-rgba-239-68-68-0p2 cnm-s-c-error-text cnm-u-text-10">
                                Due <?php echo esc_html(date('j M', strtotime($ot['scheduled_date']))); ?>
                            </span>
                            <div class="detail cnm-s-fx-1">
                                <strong class="cnm-s-fs-13px cnm-s-c-text"><?php echo esc_html($ot['title']); ?></strong>
                                <div class="mini cnm-s-c-muted cnm-s-fs-11px">
                                    <?php echo esc_html($ot['subject']); ?> &middot; <?php echo esc_html($ot['duration_formatted']); ?>
                                    <?php if (!empty($ot['completion_criterion'])): ?>
                                        &middot; <span class="cnm-s-c-gold">Done means: <?php echo esc_html($ot['completion_criterion']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cnm-u-flex cnm-s-g-6px">
                                <button type="button" class="btn sm cnm-btn-move-overdue cnm-s-fs-11px cnm-s-p-4px-10px" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                                    Move to Today
                                </button>
                                <button type="button" class="btn sm text cnm-btn-cancel-overdue cnm-s-fs-11px cnm-u-text-error cnm-s-p-4px-8px" data-task-id="<?php echo esc_attr($ot['id']); ?>" data-task-date="<?php echo esc_attr($ot['scheduled_date']); ?>">
                                    Dismiss
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Today's Execution Queue -->
        <div class="grid">
            <div class="card">
                <div class="section-head cnm-u-mb-4">
                    <div>
                        <h2>Today's Execution Queue</h2>
                        <span class="mini cnm-s-c-muted"><?php echo esc_html($dto->configuredDateFormatted); ?></span>
                    </div>
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                        <span class="tag" id="cnm-today-count-tag"><?php echo count($todayTasks); ?> tasks</span>
                        <button type="button" class="btn text cnm-s-fs-12px cnm-s-c-gold" id="cnm-btn-adjust-today">
                            Adjust today &rarr;
                        </button>
                    </div>
                </div>

                <div class="cnm-task-list" id="cnm-refocus-today-task-list">
                    <?php if (!empty($todayTasks)): ?>
                        <?php foreach ($todayTasks as $t): 
                            $isDone = !empty($t['done']) || !empty($t['is_completed']);
                            $taskId = $t['id'] ?? '';
                            $source = $t['source'] ?? 'planner';
                            $sourceUrl = $t['source_url'] ?? null;
                            $criterion = $t['completion_criterion'] ?? '';
                            $note = $t['completion_note'] ?? '';
                            $completedAt = $t['completed_at'] ?? '';
                        ?>
                            <div class="task cnm-plan-task-row <?php echo $isDone ? 'is-completed' : ''; ?> cnm-u-flex cnm-u-items-start cnm-s-g-14px cnm-s-p-16px-0 cnm-s-bt-1px-solid-line" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>">
                                
                                <!-- Checkbox / Complete Button -->
                                <button type="button" 
                                        class="check <?php echo $isDone ? 'done' : ''; ?> cnm-task-toggle-btn" 
                                        data-task-id="<?php echo esc_attr($taskId); ?>" 
                                        data-task-date="<?php echo esc_attr($todayStr); ?>"
                                        data-is-done="<?php echo $isDone ? '1' : '0'; ?>"
                                        aria-label="<?php echo $isDone ? 'Reopen task' : 'Record outcome for'; ?> <?php echo esc_attr($t['title']); ?>">
                                    <?php echo $isDone ? '&#10003;' : ''; ?>
                                </button>

                                <div class="detail cnm-s-fx-1">
                                    <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                        <?php if ($source === 'lesson' && !empty($sourceUrl)): ?>
                                            <a href="<?php echo esc_url($sourceUrl); ?>" class="cnm-task-title-link cnm-s-fs-14px cnm-u-font-semi cnm-s-c-text cnm-s-td-none">
                                                <?php echo esc_html($t['title']); ?> &nearr;
                                            </a>
                                            <span class="tag gold cnm-s-fs-9px">Lesson Activity</span>
                                        <?php elseif ($source === 'review_queue'): ?>
                                            <a href="#revision" onclick="window.cnmNavigateTo('revision')" class="cnm-s-fs-14px cnm-u-font-semi cnm-s-c-text cnm-s-td-none">
                                                <?php echo esc_html($t['title']); ?> &nearr;
                                            </a>
                                            <span class="tag blue cnm-s-fs-9px">Review Queue</span>
                                        <?php elseif ($source === 'blueprint' || (!empty($t['origin']) && $t['origin'] === 'blueprint') || !empty($t['blueprint_task_id'])): ?>
                                            <strong class="cnm-s-fs-14px cnm-s-c-text"><?php echo esc_html($t['title']); ?></strong>
                                            <a href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" class="tag gold cnm-s-fs-9px cnm-s-td-none">90-Day Blueprint</a>
                                        <?php else: ?>
                                            <strong class="cnm-s-fs-14px cnm-s-c-text"><?php echo esc_html($t['title']); ?></strong>
                                            <span class="tag cnm-s-fs-9px cnm-s-bg-surface-hover">External / Study</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="cnm-u-mt-1 cnm-s-fs-12px cnm-s-c-muted">
                                        <?php echo esc_html($t['sub'] ?? ($t['subject'] ?? 'General')); ?>
                                    </div>

                                    <?php if (!empty($criterion)): ?>
                                        <div class="cnm-s-mt-6px cnm-s-fs-11px cnm-s-c-gold cnm-s-bg-rgba-223-193-130-0p08 cnm-s-p-4px-8px cnm-s-rad-4px cnm-u-ib">
                                            <strong>Done means:</strong> <?php echo esc_html($criterion); ?>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($isDone): ?>
                                        <div class="cnm-s-mt-6px cnm-s-fs-11px cnm-s-c-green-2">
                                            &#10003; <strong>Self-reported completion:</strong> <?php echo esc_html($note ?: 'Condition confirmed'); ?>
                                            <?php if ($completedAt): ?> &middot; <?php echo esc_html(date('g:i A', strtotime($completedAt))); ?><?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="task-time cnm-s-fs-12px cnm-s-c-muted"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                                    <button type="button" class="btn sm text cnm-btn-edit-task" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Edit task" aria-label="Edit task">&#9998;</button>
                                    <button type="button" class="btn sm text cnm-btn-reschedule-task" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Reschedule task" aria-label="Reschedule task">&#128197;</button>
                                    <button type="button" class="btn sm text cnm-btn-cancel-task cnm-u-text-error" data-task-id="<?php echo esc_attr($taskId); ?>" data-task-date="<?php echo esc_attr($todayStr); ?>" title="Cancel task" aria-label="Cancel task">&#10005;</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty cnm-u-text-center cnm-s-p-40px-20px">
                            <h3 class="cnm-s-fs-18px cnm-s-m-0-0-8px-0">No tasks scheduled for today.</h3>
                            <p class="mini cnm-u-mb-4">Schedule focused study time or pick from your roadmap priorities.</p>
                            <button type="button" class="btn primary" onclick="document.getElementById('cnm-btn-open-add-task').click()">+ Add your first task</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Side Card: Contextual Support & Targeted Revision -->
            <div class="stack">
                <div class="card">
                    <div class="eyebrow cnm-s-c-gold cnm-u-text-10">ROOM FOR THE UNEXPECTED</div>
                    <h3 class="cnm-s-m-12px-0-8px-0 cnm-s-fs-16px">Flexible pacing</h3>
                    <p class="mini cnm-s-lh-1p6 cnm-u-mb-4">
                        Your unscheduled time stays free. Unfinished tasks won't automatically pile up tomorrow.
                    </p>
                    <button type="button" class="btn cnm-u-w-full" id="cnm-btn-adjust-today-side">
                        Adjust today &rarr;
                    </button>
                </div>

                <div class="card">
                    <div class="eyebrow cnm-s-c-gold cnm-u-text-10">REVIEW QUEUE</div>
                    <h3 class="cnm-s-m-12px-0-8px-0 cnm-s-fs-16px">Due for recall check</h3>
                    <p class="mini cnm-s-lh-1p6 cnm-u-mb-4">
                        <?php echo count($dto->dueReviewItems); ?> items due today from your marked practice and checkpoints.
                    </p>
                    <a class="btn primary cnm-u-block cnm-u-text-center cnm-s-td-none" href="#revision" onclick="window.cnmNavigateTo('revision'); return false;">
                        Open Review Queue &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 2: WEEKLY PLAN                                                   -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-week" role="tabpanel">
        
        <!-- Unified Canonical Weekly Planner Banner -->
        <div class="cnm-s-bg-rgba-242-184-75-0p08 cnm-s-b-1px-solid-rgba-242-184-75-0p35 cnm-s-rad-12px cnm-s-p-16px-20px cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-s-g-14px">
            <div>
                <div class="cnm-u-text-gold cnm-s-fs-11px cnm-u-font-bold cnm-s-tt-uppercase cnm-s-ls-1px-2 cnm-u-mb-1">Study Planner</div>
                <h3 class="cnm-s-m-0-0-4px cnm-s-fs-17px cnm-u-font-bold cnm-u-color-primary">Intelligent Weekly Planner</h3>
                <p class="cnm-u-m-0 cnm-s-fs-13px cnm-s-c-ink-soft">Plan study blocks with strict capacity control, subject distribution analysis, and zero-overload balance.</p>
            </div>
            <a href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" class="btn primary cnm-u-font-bold cnm-s-td-none cnm-s-p-10px-18px cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-gap-2">
                Open Fullscreen Weekly Planner &rarr;
            </a>
        </div>

        <!-- Week Controls & Capacity Header -->
        <div class="card cnm-u-mb-6">
            <div class="section-head cnm-u-mb-4">
                <div class="cnm-u-flex cnm-u-items-center cnm-s-g-14px">
                    <button type="button" class="btn sm" id="cnm-btn-prev-week" aria-label="Previous week">&larr; Previous</button>
                    <h2 id="cnm-week-heading-label" class="cnm-s-fs-18px cnm-u-m-0"><?php echo esc_html($weekBoundsLabel); ?></h2>
                    <button type="button" class="btn sm" id="cnm-btn-next-week" aria-label="Next week">Next &rarr;</button>
                    <button type="button" class="btn sm text cnm-s-fs-12px cnm-s-c-gold" id="cnm-btn-current-week">This Week</button>
                </div>

                <!-- Overload Warning / Capacity Badge -->
                <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px">
                    <?php if ($isWeeklyOverloaded): ?>
                        <span class="tag cnm-s-bg-rgba-239-68-68-0p25 cnm-s-c-error-text cnm-s-b-1px-solid-danger cnm-s-fs-11px">
                            &#9888; Overload: <?php echo esc_html($totalScheduledHours); ?>h scheduled / <?php echo esc_html($declaredWeeklyHours); ?>h available
                        </span>
                    <?php else: ?>
                        <span class="tag cnm-s-bg-surface-hover cnm-s-c-green-2 cnm-s-fs-11px">
                            Scheduled: <?php echo esc_html($totalScheduledHours); ?>h / Available: <?php echo esc_html($declaredWeeklyHours); ?>h
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Capacity Progress Bar -->
            <div class="cnm-s-bg-surface-card cnm-s-rad-4px cnm-s-h-6px cnm-u-w-full cnm-s-ov-hidden cnm-u-mb-2">
                <div style="background: <?php echo $isWeeklyOverloaded ? '#ef4444' : 'var(--gold)'; ?>; height: 100%; width: <?php echo min(100, $capacityPercent); ?>%;"></div>
            </div>
            <div class="mini cnm-s-c-muted cnm-u-flex cnm-u-justify-between">
                <span>Capacity comparison guides realistic planning without compulsory quotas.</span>
                <span><?php echo (int) $capacityPercent; ?>% allocated</span>
            </div>
        </div>

        <!-- 7-Day Matrix Columns (Mon - Sun) -->
        <div class="week seven-days cnm-u-grid cnm-s-gtc-rep-7-mm-140px-1fr cnm-u-gap-3 cnm-s-ovx-auto cnm-s-pb-10px" id="cnm-week-matrix">
            <?php foreach ($weekSchedule as $day): 
                $dDate = $day['date'];
                $isToday = !empty($day['is_today']);
                $dayBlocks = $day['blocks'] ?? [];
                $dayMinutes = (int)($day['total_minutes'] ?? 0);
                $availMins = (int)($day['available_minutes'] ?? 270);
                $isDayOverloaded = !empty($day['is_overloaded']);
            ?>
                <div class="daycol <?php echo $isToday ? 'today' : ''; ?>" data-date="<?php echo esc_attr($dDate); ?>" style="border: 1px solid <?php echo $isToday ? 'var(--gold)' : 'var(--line)'; ?>; border-radius: 8px; min-height: 240px; padding: 12px; background: #161a16; display: flex; flex-direction: column;">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-2">
                        <div>
                            <strong style="font-size: 14px; color: <?php echo $isToday ? 'var(--gold)' : 'var(--text)'; ?>;">
                                <?php echo esc_html($day['day_short']); ?> <span class="subtle cnm-s-fw-400 cnm-s-fs-12px"><?php echo esc_html($day['day_number']); ?></span>
                            </strong>
                            <?php if ($isToday): ?>
                                <span class="tag gold cnm-s-fs-8px cnm-s-p-2px-4px cnm-u-block cnm-s-mt-2px">TODAY</span>
                            <?php endif; ?>
                        </div>
                        <small style="font-size: 10px; color: <?php echo $isDayOverloaded ? '#fca5a5' : 'var(--muted)'; ?>;">
                            <?php echo round($dayMinutes / 60, 1); ?>h / <?php echo round($availMins / 60, 1); ?>h
                        </small>
                    </div>

                    <?php if ($isDayOverloaded): ?>
                        <span class="tag cnm-s-bg-rgba-239-68-68-0p2 cnm-s-c-error-text cnm-s-fs-8px cnm-s-mb-6px">Overload</span>
                    <?php endif; ?>

                    <!-- Task Cards for this day -->
                    <div class="cnm-day-blocks-container cnm-s-fx-1 cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <?php foreach ($dayBlocks as $blk): 
                            $bDone = !empty($blk['is_completed']);
                            $bSub = strtolower($blk['subject'] ?? '');
                            $subClass = str_contains($bSub, 'chem') ? 'chem' : (str_contains($bSub, 'math') ? 'math' : '');
                        ?>
                            <div class="planitem <?php echo esc_attr($subClass); ?> cnm-week-task-card" data-task-id="<?php echo esc_attr($blk['id']); ?>" data-task-date="<?php echo esc_attr($dDate); ?>" style="cursor: pointer; padding: 10px 8px; border-radius: 4px; font-size: 11px; line-height: 1.4; <?php echo $bDone ? 'opacity: 0.65; border-left-color: var(--green);' : ''; ?>">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-1">
                                    <strong class="cnm-s-c-text"><?php echo $bDone ? '&#10003; ' : ''; ?><?php echo esc_html($blk['title']); ?></strong>
                                    <span class="cnm-s-fs-9px cnm-s-c-muted"><?php echo esc_html($blk['duration']); ?>m</span>
                                </div>
                                <div class="mini cnm-u-text-10 cnm-s-c-muted cnm-u-mt-1 cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-1 cnm-u-flex-wrap">
                                    <span><?php echo esc_html($blk['subject']); ?></span>
                                    <?php if (($blk['source'] ?? '') === 'blueprint' || (!empty($blk['origin']) && $blk['origin'] === 'blueprint') || !empty($blk['blueprint_task_id'])): ?>
                                        <span class="tag gold cnm-s-fs-8px cnm-s-p-1px-4px">Blueprint</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <?php if (empty($dayBlocks)): ?>
                            <div class="mini cnm-u-color-muted cnm-s-fs-11px cnm-s-p-10px-0 cnm-u-text-center">
                                Flexible
                            </div>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="btn sm text cnm-btn-add-to-day cnm-u-w-full cnm-u-text-10 cnm-s-p-4px-0 cnm-s-c-gold cnm-s-bt-1px-dashed-line cnm-u-mt-2" data-date="<?php echo esc_attr($dDate); ?>">
                        + Add task
                    </button>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="section-note cnm-u-mt-4 cnm-s-fs-12px cnm-s-c-muted">
            Use Today to record honest completion. Click any card to edit, reschedule, or cancel.
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 3: MY ROADMAP                                                    -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-roadmap" role="tabpanel">
        
        <!-- High-level Goal & Horizon Card -->
        <div class="card cnm-u-mb-6 cnm-s-pos-relative">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-4">
                <div>
                    <span class="tag gold cnm-u-text-10">EDITABLE STUDENT ROADMAP</span>
                    <h2 id="cnm-roadmap-goal-display" class="cnm-s-m-14px-0-6px-0 cnm-s-fs-24px">
                        <?php echo esc_html($roadmap['goal'] ?? 'Build strong foundations.'); ?>
                    </h2>
                    <p class="mini cnm-s-c-muted cnm-u-mb-0" id="cnm-roadmap-horizon-display">
                        Horizon: <strong><?php echo esc_html($roadmap['horizon'] ?? 'Target Exam 2027'); ?></strong>
                    </p>
                </div>
                <button type="button" class="btn" id="cnm-btn-edit-roadmap-goal">
                    &#9998; Edit Goal
                </button>
            </div>
            <p class="section-note cnm-s-mt-14px cnm-u-mb-0 cnm-s-fs-12px cnm-s-c-muted">
                Review this direction weekly. It is a planning proposal, not a prediction of your score or rank.
            </p>
        </div>

        <!-- 3 Current Priorities -->
        <div class="section-head cnm-u-mb-4">
            <div>
                <h3 class="cnm-s-fs-18px cnm-u-m-0">Current Strategic Priorities (Up to 3)</h3>
                <p class="mini cnm-s-c-muted cnm-s-m-4px-0-0-0">Each priority has an explicit, verifiable target outcome.</p>
            </div>
            <?php if (count($roadmap['priorities'] ?? []) < 3): ?>
                <button type="button" class="btn primary sm" id="cnm-btn-add-priority">+ Add Priority</button>
            <?php endif; ?>
        </div>

        <div class="grid cnm-s-gtc-rep-auto-fit-mm-280px-1fr cnm-s-g-18px" id="cnm-priorities-grid">
            <?php 
            $priorities = $roadmap['priorities'] ?? [];
            if (!empty($priorities)):
                foreach ($priorities as $idx => $p): 
                    $pId = $p['id'] ?? ('prio_' . ($idx + 1));
                    $pTitle = $p['title'] ?? 'Priority';
                    $pOutcome = $p['outcome'] ?? '';
                    $pTarget = $p['target_date'] ?? '';
                    $pCount = (int)($p['linked_task_count'] ?? 0);
            ?>
                <div class="card cnm-priority-card cnm-u-flex cnm-u-flex-col cnm-u-justify-between" data-priority-id="<?php echo esc_attr($pId); ?>">
                    <div>
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-10px">
                            <span class="tag gold cnm-s-fs-9px">Priority 0<?php echo $idx + 1; ?></span>
                            <?php if ($pTarget): ?>
                                <span class="mini cnm-s-c-muted cnm-s-fs-11px">Target: <?php echo esc_html(date('j M Y', strtotime($pTarget))); ?></span>
                            <?php endif; ?>
                        </div>

                        <h3 class="cnm-s-fs-16px cnm-s-m-0-0-8px-0 cnm-s-c-text"><?php echo esc_html($pTitle); ?></h3>

                        <div class="cnm-s-bg-surface-card cnm-s-p-10px-12px cnm-s-rad-6px cnm-s-b-1px-solid-line cnm-u-mb-3">
                            <span class="mini cnm-s-c-gold cnm-u-text-10 cnm-u-block cnm-s-mb-2px">CONCRETE OUTCOME</span>
                            <div class="cnm-s-fs-12px cnm-s-lh-1p5 cnm-s-c-text"><?php echo esc_html($pOutcome ?: 'Outcome not yet defined.'); ?></div>
                        </div>

                        <div class="mini cnm-s-c-muted cnm-s-fs-11px cnm-s-mb-14px">
                            &#128197; <?php echo (int) $pCount; ?> weekly task<?php echo $pCount === 1 ? '' : 's'; ?> linked
                        </div>
                    </div>

                    <div class="cnm-u-flex cnm-u-gap-2">
                        <button type="button" class="btn primary sm cnm-btn-create-task-from-priority cnm-s-fx-1 cnm-s-fs-12px" data-priority-id="<?php echo esc_attr($pId); ?>" data-priority-title="<?php echo esc_attr($pTitle); ?>" data-priority-outcome="<?php echo esc_attr($pOutcome); ?>">
                            + Create weekly task
                        </button>
                        <button type="button" class="btn sm cnm-btn-edit-priority" data-priority-id="<?php echo esc_attr($pId); ?>" title="Edit Priority">&#9998;</button>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php else: ?>
                <div class="card cnm-s-gc-1-1 cnm-u-text-center cnm-s-p-40px-20px">
                    <h3 class="cnm-s-fs-18px cnm-s-m-0-0-8px-0">No priorities defined yet.</h3>
                    <p class="mini cnm-u-mb-4">Define up to 3 concrete priorities to guide your weekly planning.</p>
                    <button type="button" class="btn primary" id="cnm-btn-add-first-priority">+ Add your first priority</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- TAB 4: WEEKLY REVIEW                                                 -->
    <!-- ==================================================================== -->
    <div class="cnm-refocus-tab-pane cnm-u-hidden" id="cnm-tab-pane-review" role="tabpanel">
        <?php 
        $summary = $weeklyReview['auto_summary'] ?? [];
        ?>

        <!-- Week Performance Summary live from Canonical Store -->
        <div class="card cnm-u-mb-6">
            <div class="section-head cnm-u-mb-4">
                <div>
                    <span class="tag gold cnm-u-text-10">WEEKLY EVIDENCE</span>
                    <h2 class="cnm-s-fs-20px cnm-s-m-8px-0-0-0">Weekly Summary &middot; <?php echo esc_html($activeWeekKey); ?></h2>
                </div>
                <div class="cnm-u-flex cnm-u-flex-col cnm-s-ai-flex-end cnm-s-g-6px">
                    <?php if ($isReviewShared && $sharedReviewMeta && $assignedMentor): ?>
                        <span id="cnm-review-status-badge" data-review-status="shared" class="tag cnm-s-bg-rgba-82-196-26-0p16 cnm-s-c-green-2 cnm-s-b-1px-solid-rgba-82-196-26-0p4 cnm-s-fs-11px">
                            Shared &middot; Version #<?php echo (int)($sharedReviewMeta['share_version'] ?? 1); ?> (Retrievable by <?php echo esc_html($assignedMentor['mentor_name']); ?>)
                        </span>
                    <?php else: ?>
                        <span id="cnm-review-status-badge" data-review-status="draft" class="tag cnm-s-bg-surface-hover cnm-s-c-muted cnm-s-fs-11px">
                            Draft (Saved to your workspace)
                        </span>
                    <?php endif; ?>
                    <span id="cnm-review-unshared-changes-badge" class="tag" style="background: rgba(240, 179, 107, 0.16); color: #f0b36b; border: 1px solid rgba(240, 179, 107, 0.4); font-size: 10px; <?php echo ($isReviewShared && $hasUnsharedDraftChanges) ? '' : 'display: none;'; ?>">
                        Draft edited since Version #<?php echo (int)($sharedReviewMeta['share_version'] ?? 1); ?> &mdash; earlier shared snapshot is unchanged
                    </span>
                </div>
            </div>

            <!-- 4 Summary Stats -->
            <div class="stats cnm-u-grid cnm-s-gtc-rep-4-1fr cnm-s-g-14px cnm-u-mb-4">
                <div class="card cnm-s-bg-surface-card cnm-s-p-16px">
                    <span class="mini cnm-s-c-muted cnm-s-fs-11px">Scheduled Tasks</span>
                    <div class="cnm-s-fs-24px cnm-u-font-bold cnm-s-c-text cnm-u-mt-1"><?php echo (int)($summary['total_scheduled'] ?? 0); ?></div>
                </div>
                <div class="card cnm-s-bg-surface-card cnm-s-p-16px">
                    <span class="mini cnm-s-c-green-2 cnm-s-fs-11px">Completed (Self-reported)</span>
                    <div class="cnm-s-fs-24px cnm-u-font-bold cnm-s-c-green-2 cnm-u-mt-1"><?php echo (int)($summary['total_completed'] ?? 0); ?></div>
                </div>
                <div class="card cnm-s-bg-surface-card cnm-s-p-16px">
                    <span class="mini cnm-s-c-muted cnm-s-fs-11px">Unfinished</span>
                    <div class="cnm-s-fs-24px cnm-u-font-bold cnm-s-c-muted cnm-u-mt-1"><?php echo (int)($summary['total_unfinished'] ?? 0); ?></div>
                </div>
                <div class="card cnm-s-bg-surface-card cnm-s-p-16px">
                    <span class="mini cnm-s-c-gold cnm-s-fs-11px">Recorded Time</span>
                    <div class="cnm-s-fs-24px cnm-u-font-bold cnm-s-c-gold cnm-u-mt-1"><?php echo round(((int)($summary['total_minutes'] ?? 0)) / 60, 1); ?> hrs</div>
                </div>
            </div>

            <?php if (!empty($summary['covered_sources'])): ?>
                <div class="mini cnm-s-c-muted">
                    <strong>Covered this week:</strong>
                    <?php foreach ($summary['covered_sources'] as $sItem): ?>
                        <span class="tag cnm-s-ml-6px cnm-u-text-10"><?php echo esc_html($sItem['title']); ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Reflection & Adjustment Form -->
        <div class="grid">
            <div class="card">
                <h3 class="cnm-s-fs-18px cnm-s-m-0-0-16px-0">Weekly Reflection</h3>

                <label for="cnm-review-worked" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-s-mb-6px">
                    What worked well this week?
                </label>
                <textarea id="cnm-review-worked" rows="3" placeholder="e.g. Morning physics blocks went smoothly; free-body diagrams were clear." class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-line cnm-s-rad-6px cnm-s-p-12px cnm-s-mb-18px cnm-s-bs-border-box"><?php echo esc_textarea($weeklyReview['what_worked'] ?? ''); ?></textarea>

                <label for="cnm-review-obstacles" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-s-mb-6px">
                    What got in the way?
                </label>
                <textarea id="cnm-review-obstacles" rows="3" placeholder="e.g. Got stuck on rolling friction question on Thursday; lost 45 minutes." class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-line cnm-s-rad-6px cnm-s-p-12px cnm-s-mb-18px cnm-s-bs-border-box"><?php echo esc_textarea($weeklyReview['what_got_in_way'] ?? ''); ?></textarea>

                <label class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-s-mb-6px">
                    Adjustments for next week (1 to 3 concrete actions)
                </label>
                <?php 
                $adjs = $weeklyReview['adjustments'] ?? ['', '', ''];
                for ($aIdx = 0; $aIdx < 3; $aIdx++): 
                    $aVal = $adjs[$aIdx] ?? '';
                ?>
                    <input type="text" class="cnm-review-adj-input cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-line cnm-s-rad-6px cnm-s-p-10px-12px cnm-s-mb-10px cnm-s-bs-border-box" id="cnm-review-adj-<?php echo (int) $aIdx; ?>" value="<?php echo esc_attr($aVal); ?>" placeholder="Action <?php echo $aIdx + 1; ?> (e.g. <?php echo $aIdx === 0 ? 'Spend 10 mins drawing diagram before equations' : ($aIdx === 1 ? 'Take a 5 min break at 45 mins' : 'Optional third action'); ?>)">
                <?php endfor; ?>

                <label for="cnm-review-mentor-q" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-s-mt-10px cnm-s-mb-6px">
                    Question for your mentor (optional)
                </label>
                <textarea id="cnm-review-mentor-q" rows="2" placeholder="e.g. Should I revisit conservation of energy before advancing to rotational dynamics?" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-line cnm-s-rad-6px cnm-s-p-12px cnm-u-mb-5 cnm-s-bs-border-box"><?php echo esc_textarea($weeklyReview['mentor_question'] ?? ''); ?></textarea>

                <div id="cnm-review-share-error" role="alert" class="cnm-u-hidden cnm-u-text-error cnm-s-bg-rgba-239-68-68-0p12 cnm-s-b-1px-solid-rgba-239-68-68-0p35 cnm-s-rad-6px cnm-s-p-10px-12px cnm-s-fs-12px cnm-s-mb-14px"></div>

                <div class="cnm-u-flex cnm-s-g-10px cnm-u-justify-end cnm-u-items-center cnm-u-flex-wrap">
                    <span id="cnm-review-save-msg" class="mini cnm-s-c-gold cnm-u-hidden"></span>
                    <button type="button" class="btn sm text cnm-u-hidden cnm-u-text-error cnm-s-fs-12px" id="cnm-btn-discard-pending-share">
                        Discard Pending Retry
                    </button>
                    <button type="button" class="btn<?php echo $assignedMentor ? '' : ' primary'; ?>" id="cnm-btn-save-review-draft">Save Review Draft</button>
                    <?php if ($assignedMentor): ?>
                        <button type="button" class="btn primary" id="cnm-btn-share-with-mentor" data-mentor-name="<?php echo esc_attr($assignedMentor['mentor_name']); ?>">
                            <?php if ($isReviewShared && $hasUnsharedDraftChanges): ?>
                                Share Updated Snapshot with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                            <?php elseif ($isReviewShared): ?>
                                Re-share Snapshot with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                            <?php else: ?>
                                Share Review with <?php echo esc_html($assignedMentor['mentor_name']); ?>
                            <?php endif; ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Mentor, Feedback & Contextual REFOCUS Live Sessions -->
            <div class="stack">
                <div class="card" id="cnm-study-mentor-card" data-has-mentor="<?php echo $assignedMentor ? '1' : '0'; ?>">
                    <div class="eyebrow cnm-s-c-gold cnm-u-text-10">STUDY MENTOR</div>
                    <?php if ($assignedMentor): ?>
                        <h3 id="cnm-assigned-mentor-name" class="cnm-s-m-12px-0-6px-0 cnm-s-fs-16px">
                            <?php echo esc_html($assignedMentor['mentor_name']); ?>
                        </h3>
                        <p class="mini cnm-s-lh-1p6 cnm-u-mb-3 cnm-s-c-muted">
                            Private drafts stay in your workspace until you deliberately share a snapshot. Later draft edits never alter an already-shared review unless you explicitly share an updated snapshot.
                        </p>
                    <?php else: ?>
                        <h3 id="cnm-assigned-mentor-name" class="cnm-s-m-12px-0-6px-0 cnm-s-fs-16px">
                            No Mentor Assigned Yet
                        </h3>
                        <p class="mini cnm-s-lh-1p6 cnm-u-mb-3 cnm-s-c-muted" id="cnm-no-mentor-notice">
                            No academic mentor is currently assigned to your account. Your weekly review drafts and reflections stay private in your personal workspace.
                        </p>
                    <?php endif; ?>
                    <div class="cnm-s-pt-10px cnm-s-bt-1px-solid-line cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                        <span class="mini cnm-s-c-muted cnm-s-fs-11px">Have a lecture timestamp or practice question doubt?</span>
                        <a class="btn sm text cnm-s-fs-11px cnm-s-p-2px-0 cnm-s-c-gold" href="<?php echo esc_url(home_url('/dashboard/courses')); ?>">
                            Ask in Chapter Workspace &rarr;
                        </a>
                    </div>
                </div>

                <!-- Mentor Feedback & Suggested Next Action Card -->
                <div class="card" id="cnm-mentor-feedback-card" style="<?php echo !empty($mentorFeedbackItems) ? '' : 'display: none;'; ?>">
                    <div class="eyebrow cnm-s-c-gold cnm-u-text-10">MENTOR FEEDBACK &amp; NEXT ACTION</div>
                    <h3 class="cnm-s-m-10px-0-12px-0 cnm-s-fs-16px">Guidance for <?php echo esc_html($activeWeekKey); ?></h3>

                    <div id="cnm-mentor-feedback-list" class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
                        <?php foreach ($mentorFeedbackItems as $fb):
                            $fbId = (int)($fb['id'] ?? 0);
                            $sug = $fb['suggested_action'] ?? [];
                            $isAdded = !empty($fb['is_added_to_plan']);
                            $schedDate = $fb['scheduled_task']['scheduled_date'] ?? ($sug['target_date'] ?? $todayStr);
                        ?>
                            <div class="cnm-mentor-feedback-item cnm-s-bg-surface-card cnm-s-b-1px-solid-line cnm-s-rad-8px cnm-s-p-14px" data-feedback-id="<?php echo esc_attr((string)$fbId); ?>">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-mb-2">
                                    <strong class="cnm-s-fs-13px cnm-s-c-gold"><?php echo esc_html($fb['mentor_name'] ?? 'Assigned Mentor'); ?></strong>
                                    <span class="mini cnm-s-fs-11px cnm-s-c-muted"><?php echo esc_html($fb['created_at'] ?? ''); ?></span>
                                </div>
                                <p class="cnm-mentor-feedback-body cnm-s-fs-13px cnm-s-lh-1p55 cnm-s-c-text cnm-s-m-0-0-12px-0 cnm-s-ws-pre-wrap"><?php echo esc_html($fb['feedback_text'] ?? ''); ?></p>

                                <div class="cnm-mentor-suggested-action cnm-s-bg-surface-elevated cnm-s-b-1px-solid-surface-border cnm-s-rad-6px cnm-s-p-12px">
                                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-gap-2 cnm-s-mb-6px">
                                        <div>
                                            <span class="tag gold cnm-s-fs-9px cnm-u-mb-1 cnm-u-ib">SUGGESTED NEXT ACTION</span>
                                            <div class="cnm-mentor-action-title cnm-s-fs-13px cnm-u-font-bold cnm-s-c-text">
                                                <?php echo esc_html($sug['title'] ?? ''); ?>
                                            </div>
                                        </div>
                                        <span class="mini cnm-s-fs-11px cnm-s-c-muted cnm-s-ws-nowrap">
                                            <?php echo esc_html(($sug['subject'] ?? 'General') . ' · ' . (int)($sug['duration_minutes'] ?? 30) . ' min'); ?>
                                        </span>
                                    </div>
                                    <div class="mini cnm-mentor-action-criterion cnm-s-c-ink-soft cnm-s-fs-11p5px cnm-s-mb-10px">
                                        <strong>Done means:</strong> <?php echo esc_html($sug['completion_criterion'] ?? ''); ?>
                                    </div>
                                    <div class="cnm-mentor-add-error mini cnm-u-hidden cnm-u-text-error cnm-u-mb-2" role="alert"></div>
                                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                        <span class="mini cnm-s-fs-11px cnm-s-c-muted">
                                            Target date: <strong><?php echo esc_html($schedDate); ?></strong>
                                        </span>
                                        <button type="button"
                                                class="btn sm <?php echo $isAdded ? '' : 'primary '; ?>cnm-btn-add-mentor-suggestion"
                                                data-feedback-id="<?php echo esc_attr((string)$fbId); ?>"
                                                data-target-date="<?php echo esc_attr($sug['target_date'] ?? $todayStr); ?>"
                                                data-added="<?php echo $isAdded ? '1' : '0'; ?>"
                                                <?php echo $isAdded ? 'disabled' : ''; ?>>
                                            <?php if ($isAdded): ?>
                                                &#10003; Added to Planner (<?php echo esc_html($schedDate); ?>)
                                            <?php else: ?>
                                                + Add Suggested Action to Plan
                                            <?php endif; ?>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="eyebrow cnm-s-c-gold cnm-u-text-10">LIVE STRATEGY SESSIONS</div>
                    <h3 class="cnm-s-m-12px-0-8px-0 cnm-s-fs-16px">REFOCUS Workshops</h3>
                    
                    <?php if (!empty($refocusSessions)): ?>
                        <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-10px">
                            <?php foreach ($refocusSessions as $rs): ?>
                                <div class="cnm-s-p-10px-12px cnm-s-bg-surface-card cnm-s-rad-6px cnm-s-b-1px-solid-line">
                                    <strong class="cnm-s-fs-13px cnm-s-c-text"><?php echo esc_html($rs['title']); ?></strong>
                                    <div class="mini cnm-s-c-muted cnm-s-mt-2px">
                                        <?php echo esc_html(date('l, j M &middot; g:i A', strtotime($rs['starts_at']))); ?>
                                    </div>
                                    <a class="btn sm text cnm-s-fs-11px cnm-s-p-4px-0 cnm-s-c-gold" href="<?php echo esc_url(site_url('/dashboard/live-sessions/' . $rs['id'])); ?>">
                                        View Session &rarr;
                                    </a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="mini cnm-s-c-muted cnm-u-mb-0">
                            No live REFOCUS strategy sessions are scheduled for this week.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- ==================================================================== -->
    <!-- ACCESSIBLE MODALS                                                    -->
    <!-- ==================================================================== -->

    <!-- Modal 1: Create / Edit Task -->
    <dialog id="cnm-modal-refocus-task" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-520px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 id="cnm-modal-task-title" class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">Schedule a Task</h2>
        <p class="mini cnm-s-m-0-0-16px-0 cnm-s-c-muted">Set a concrete study activity with an explicit completion condition.</p>
        
        <input type="hidden" id="cnm-task-edit-id" value="">

        <label for="cnm-task-form-title" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Task Title / Chapter</label>
        <input type="text" id="cnm-task-form-title" placeholder="e.g. Review 5 integration questions" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-3 cnm-s-bs-border-box">

        <div class="cnm-u-grid cnm-s-gtc-1fr-1fr cnm-u-gap-3 cnm-u-mb-3">
            <div>
                <label for="cnm-task-form-subject" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Subject</label>
                <select id="cnm-task-form-subject" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-s-bs-border-box">
                    <option value="Physics">Physics</option>
                    <option value="Chemistry">Chemistry</option>
                    <option value="Mathematics">Mathematics</option>
                    <option value="Biology">Biology</option>
                    <option value="General">General / Strategy</option>
                </select>
            </div>
            <div>
                <label for="cnm-task-form-duration" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Estimated Minutes</label>
                <input type="number" id="cnm-task-form-duration" value="25" min="5" max="240" step="5" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-s-bs-border-box">
            </div>
        </div>

        <label for="cnm-task-form-date" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Scheduled Date</label>
        <input type="date" id="cnm-task-form-date" value="<?php echo esc_attr($todayStr); ?>" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-3 cnm-s-bs-border-box">

        <label for="cnm-task-form-criterion" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Done means... (Explicit Completion Condition)</label>
        <textarea id="cnm-task-form-criterion" rows="2" placeholder="e.g. Solve problems 1 through 5, self-check steps, and log any confusion" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-3 cnm-s-bs-border-box"></textarea>

        <label for="cnm-task-form-priority-link" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Link to Roadmap Priority (Optional)</label>
        <select id="cnm-task-form-priority-link" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box">
            <option value="">-- No specific priority link --</option>
            <?php foreach ($roadmap['priorities'] ?? [] as $rp): ?>
                <option value="<?php echo esc_attr($rp['id']); ?>"><?php echo esc_html($rp['title']); ?></option>
            <?php endforeach; ?>
        </select>

        <div id="cnm-modal-task-error" class="cnm-u-hidden cnm-u-text-error cnm-s-fs-12px cnm-u-mb-3"></div>

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-modal-task">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-save-modal-task">Save Task</button>
        </div>
    </dialog>

    <!-- Modal 2: Honest Outcome Recording -->
    <dialog id="cnm-modal-refocus-complete" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-480px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">Record Task Outcome</h2>
        <p class="mini cnm-s-m-0-0-14px-0 cnm-s-c-muted">Confirm completion condition honestly. Recorded as self-reported execution.</p>

        <input type="hidden" id="cnm-complete-task-id" value="">
        <input type="hidden" id="cnm-complete-task-date" value="">

        <div class="cnm-s-bg-surface-card cnm-s-p-12px cnm-s-rad-6px cnm-s-b-1px-solid-line cnm-u-mb-4">
            <div id="cnm-complete-display-title" class="cnm-s-fs-13px cnm-u-font-semi cnm-s-c-text">Task</div>
            <div id="cnm-complete-display-criterion" class="cnm-s-fs-11px cnm-s-c-gold cnm-u-mt-1">Done means...</div>
        </div>

        <label class="cnm-u-flex cnm-u-items-start cnm-s-g-10px cnm-u-cursor-pointer cnm-s-mb-14px">
            <input type="checkbox" id="cnm-complete-confirm-checkbox" class="cnm-s-mt-3px">
            <span class="cnm-s-fs-12px cnm-s-c-text">
                I confirm that the &ldquo;Done means...&rdquo; completion condition was satisfied.
            </span>
        </label>

        <label for="cnm-complete-note" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">
            Self-Reported Outcome Notes (What did you complete or notice?)
        </label>
        <textarea id="cnm-complete-note" rows="2" placeholder="e.g. Completed all 5 questions. Found Q3 tricky on boundary conditions." class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box"></textarea>

        <div id="cnm-complete-error" class="cnm-u-hidden cnm-u-text-error cnm-s-fs-12px cnm-u-mb-3"></div>

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-complete">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-confirm-complete">Record Completion &rarr;</button>
        </div>
    </dialog>

    <!-- Modal 3: Reschedule Task -->
    <dialog id="cnm-modal-refocus-reschedule" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-400px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">&#128197; Reschedule Task</h2>
        <p class="mini cnm-s-m-0-0-14px-0 cnm-s-c-muted">Choose a new date for this task.</p>

        <input type="hidden" id="cnm-resched-task-id" value="">
        <input type="hidden" id="cnm-resched-current-date" value="">

        <label for="cnm-resched-target-date" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">New Scheduled Date</label>
        <input type="date" id="cnm-resched-target-date" value="<?php echo esc_attr($todayStr); ?>" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box">

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-resched">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-confirm-resched">Reschedule &rarr;</button>
        </div>
    </dialog>

    <!-- Modal 4: Edit Roadmap Goal & Priorities -->
    <dialog id="cnm-modal-refocus-roadmap" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-540px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 id="cnm-modal-roadmap-title" class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">Edit Roadmap</h2>
        
        <label for="cnm-roadmap-form-goal" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Primary Academic Goal</label>
        <input type="text" id="cnm-roadmap-form-goal" value="<?php echo esc_attr($roadmap['goal'] ?? ''); ?>" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-s-mb-14px cnm-s-bs-border-box">

        <label for="cnm-roadmap-form-horizon" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Target Horizon</label>
        <input type="text" id="cnm-roadmap-form-horizon" value="<?php echo esc_attr($roadmap['horizon'] ?? ''); ?>" placeholder="e.g. JEE Main 2027 &middot; Class XII" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box">

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-roadmap">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-save-roadmap">Save Roadmap</button>
        </div>
    </dialog>

    <!-- Modal 5: Edit Priority -->
    <dialog id="cnm-modal-refocus-priority" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-500px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 id="cnm-priority-modal-heading" class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">Roadmap Priority</h2>
        
        <input type="hidden" id="cnm-priority-edit-id" value="">

        <label for="cnm-priority-form-title" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Priority Title</label>
        <input type="text" id="cnm-priority-form-title" placeholder="e.g. Friction & Free Body Diagrams" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-3 cnm-s-bs-border-box">

        <label for="cnm-priority-form-outcome" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Explicit Verifiable Target Outcome</label>
        <textarea id="cnm-priority-form-outcome" rows="2" placeholder="e.g. Score >= 80% on 10-question mixed practice set" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-3 cnm-s-bs-border-box"></textarea>

        <label for="cnm-priority-form-date" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Target Completion Date</label>
        <input type="date" id="cnm-priority-form-date" value="<?php echo esc_attr(date('Y-m-d', strtotime('+14 days'))); ?>" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box">

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-priority">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-save-priority">Save Priority</button>
        </div>
    </dialog>

    <!-- Modal 6: Declared Availability Hours -->
    <dialog id="cnm-modal-refocus-availability" class="cnm-s-bg-surface-hover cnm-s-c-text cnm-s-b-1px-solid-surface-border-strong cnm-s-rad-14px cnm-s-p-24px cnm-s-w-min-440px-calc-100pct-32px cnm-s-sh-0-20px-60px-rgba-0-0-0-0p8 cnm-s-z-10000">
        <h2 class="cnm-s-fs-20px cnm-s-m-0-0-10px-0 cnm-s-c-gold">&#9889; Study Availability</h2>
        <p class="mini cnm-s-m-0-0-14px-0 cnm-s-c-muted">Set your realistic declared weekly study capacity.</p>

        <label for="cnm-avail-weekly-hours" class="cnm-u-block cnm-s-fs-12px cnm-s-c-muted cnm-u-mb-1">Weekly Availability (Hours)</label>
        <input type="number" id="cnm-avail-weekly-hours" value="<?php echo esc_attr($declaredWeeklyHours); ?>" min="5" max="80" step="0.5" class="cnm-u-w-full cnm-s-bg-surface-card cnm-s-c-text cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-6px cnm-s-p-10px cnm-u-mb-4 cnm-s-bs-border-box">

        <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
            <button type="button" class="btn text cnm-s-c-muted" id="cnm-btn-cancel-avail">Cancel</button>
            <button type="button" class="btn primary" id="cnm-btn-save-avail">Save Availability</button>
        </div>
    </dialog>
</div>

<!-- ==================================================================== -->
<!-- CLIENT-SIDE CONTROLLER SCRIPT                                        -->
<!-- ==================================================================== -->
<script>
(function() {
    var hub = document.getElementById('cnm-refocus-hub');
    if (!hub) return;

    var restNonce = '<?php echo esc_js(wp_create_nonce('wp_rest')); ?>';
    var studentId = parseInt(hub.getAttribute('data-student-id'), 10) || 0;
    var activeWeek = hub.getAttribute('data-active-week') || '';
    var todayStr = hub.getAttribute('data-today') || '';

    // ------------------------------------------------------------------
    // 1. Tab Switching
    // ------------------------------------------------------------------
    var tabBtns = document.querySelectorAll('#cnm-refocus-tab-nav button[data-refocus-tab]');
    var tabPanes = document.querySelectorAll('.cnm-refocus-tab-pane');

    function switchRefocusTab(targetTab) {
        tabBtns.forEach(function(b) {
            var isTarget = b.getAttribute('data-refocus-tab') === targetTab;
            b.classList.toggle('active', isTarget);
            b.setAttribute('aria-selected', isTarget ? 'true' : 'false');
        });
        tabPanes.forEach(function(p) {
            p.style.display = (p.id === 'cnm-tab-pane-' + targetTab) ? 'block' : 'none';
        });
    }

    tabBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            var target = btn.getAttribute('data-refocus-tab');
            switchRefocusTab(target);
        });
    });

    try {
        var restoreSubtab = sessionStorage.getItem('cnm_refocus_restore_subtab');
        if (restoreSubtab) {
            sessionStorage.removeItem('cnm_refocus_restore_subtab');
            switchRefocusTab(restoreSubtab);
        } else if (typeof URLSearchParams !== 'undefined') {
            var qParams = new URLSearchParams(window.location.search || '');
            var requestedTab = qParams.get('refocus_tab');
            if (requestedTab && ['today', 'week', 'roadmap', 'review'].indexOf(requestedTab) !== -1) {
                switchRefocusTab(requestedTab);
            }
            if (qParams.get('open_availability') === '1') {
                setTimeout(function() {
                    openDialog('cnm-modal-refocus-availability');
                }, 60);
            }
        }
    } catch (e) {}

    // ------------------------------------------------------------------
    // 2. Modals Management Helpers
    // ------------------------------------------------------------------
    function openDialog(dialogId) {
        var d = document.getElementById(dialogId);
        if (!d) return;
        if (typeof d.showModal === 'function') {
            d.showModal();
        } else {
            d.style.display = 'block';
        }
    }

    function closeDialog(dialogId) {
        var d = document.getElementById(dialogId);
        if (!d) return;
        if (typeof d.close === 'function') {
            d.close();
        } else {
            d.style.display = 'none';
        }
    }

    // ------------------------------------------------------------------
    // 3. Create / Edit Task Modal
    // ------------------------------------------------------------------
    var btnOpenAddTask = document.getElementById('cnm-btn-open-add-task');
    if (btnOpenAddTask) {
        btnOpenAddTask.addEventListener('click', function() {
            document.getElementById('cnm-modal-task-title').textContent = 'Schedule a Task';
            document.getElementById('cnm-task-edit-id').value = '';
            document.getElementById('cnm-task-form-title').value = '';
            document.getElementById('cnm-task-form-duration').value = '25';
            document.getElementById('cnm-task-form-date').value = todayStr;
            document.getElementById('cnm-task-form-criterion').value = 'Complete planned questions and review step explanations';
            document.getElementById('cnm-task-form-priority-link').value = '';
            document.getElementById('cnm-modal-task-error').style.display = 'none';
            openDialog('cnm-modal-refocus-task');
        });
    }

    var btnCancelModalTask = document.getElementById('cnm-btn-cancel-modal-task');
    if (btnCancelModalTask) {
        btnCancelModalTask.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-task');
        });
    }

    var btnSaveModalTask = document.getElementById('cnm-btn-save-modal-task');
    if (btnSaveModalTask) {
        btnSaveModalTask.addEventListener('click', function() {
            var editId = document.getElementById('cnm-task-edit-id').value;
            var title = document.getElementById('cnm-task-form-title').value.trim();
            var subject = document.getElementById('cnm-task-form-subject').value;
            var duration = parseInt(document.getElementById('cnm-task-form-duration').value, 10) || 25;
            var date = document.getElementById('cnm-task-form-date').value.trim();
            var criterion = document.getElementById('cnm-task-form-criterion').value.trim();
            var priorityLink = document.getElementById('cnm-task-form-priority-link').value;
            var errEl = document.getElementById('cnm-modal-task-error');

            if (!title) {
                errEl.textContent = 'Please enter a task title.';
                errEl.style.display = 'block';
                return;
            }
            if (!date) {
                errEl.textContent = 'Please select a scheduled date.';
                errEl.style.display = 'block';
                return;
            }

            btnSaveModalTask.disabled = true;
            btnSaveModalTask.textContent = 'Saving...';
            errEl.style.display = 'none';

            var isEdit = !!editId;
            var url = isEdit ? '/wp-json/cnm-dashboard/v1/plan/task/update' : '/wp-json/cnm-dashboard/v1/plan/task/create';
            var payload = {
                title: title,
                subject: subject,
                chapter: title,
                task_type: 'Study',
                date: date,
                duration: duration,
                completion_criterion: criterion,
                roadmap_priority_id: priorityLink || null,
                action_id: isEdit ? null : ('act_plan_' + studentId + '_' + Date.now())
            };
            if (isEdit) {
                payload.task_id = editId;
            }

            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnSaveModalTask.disabled = false;
                btnSaveModalTask.textContent = 'Save Task';
                if (r.ok && r.data && r.data.success) {
                    closeDialog('cnm-modal-refocus-task');
                    window.location.reload();
                } else {
                    errEl.textContent = (r.data && (r.data.message || r.data.error)) || 'Failed to save task.';
                    errEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                btnSaveModalTask.disabled = false;
                btnSaveModalTask.textContent = 'Save Task';
                errEl.textContent = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            });
        });
    }

    // ------------------------------------------------------------------
    // 4. Honest Outcome Recording Modal
    // ------------------------------------------------------------------
    document.addEventListener('click', async function(e) {
        var btn = e.target.closest('.cnm-task-toggle-btn');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;
        var isDone = btn.getAttribute('data-is-done') === '1';

        if (isDone) {
            // Reopening task
            var reopenOk = window.CNMUI
                ? await window.CNMUI.confirm('Reopen this completed task?', {
                    title: 'Reopen Task',
                    confirmText: 'Reopen',
                    cancelText: 'Cancel'
                })
                : false;
            if (!reopenOk) return;
            fetch('/wp-json/cnm-dashboard/v1/plan/task/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ task_id: taskId, date: taskDate })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d.success) window.location.reload();
            });
            return;
        }

        // Open Complete Modal to record honest self-reported outcome
        var row = btn.closest('.cnm-plan-task-row');
        var title = row ? row.querySelector('.detail strong, .detail a').textContent.trim() : 'Task';
        var criterionBox = row ? row.querySelector('[style*="Done means"]') : null;
        var criterionText = criterionBox ? criterionBox.textContent.replace('Done means:', '').trim() : 'Completion condition specified for this task';

        document.getElementById('cnm-complete-task-id').value = taskId;
        document.getElementById('cnm-complete-task-date').value = taskDate;
        document.getElementById('cnm-complete-display-title').textContent = title;
        document.getElementById('cnm-complete-display-criterion').textContent = 'Done means: ' + criterionText;
        document.getElementById('cnm-complete-confirm-checkbox').checked = true;
        document.getElementById('cnm-complete-note').value = '';
        document.getElementById('cnm-complete-error').style.display = 'none';

        openDialog('cnm-modal-refocus-complete');
    });

    var btnCancelComplete = document.getElementById('cnm-btn-cancel-complete');
    if (btnCancelComplete) {
        btnCancelComplete.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-complete');
        });
    }

    var btnConfirmComplete = document.getElementById('cnm-btn-confirm-complete');
    if (btnConfirmComplete) {
        btnConfirmComplete.addEventListener('click', function() {
            var taskId = document.getElementById('cnm-complete-task-id').value;
            var taskDate = document.getElementById('cnm-complete-task-date').value;
            var confirmed = document.getElementById('cnm-complete-confirm-checkbox').checked;
            var note = document.getElementById('cnm-complete-note').value.trim();
            var errEl = document.getElementById('cnm-complete-error');

            if (!confirmed) {
                errEl.textContent = 'Please confirm that the completion condition was met.';
                errEl.style.display = 'block';
                return;
            }

            btnConfirmComplete.disabled = true;
            btnConfirmComplete.textContent = 'Recording...';
            errEl.style.display = 'none';

            fetch('/wp-json/cnm-dashboard/v1/plan/task/complete', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    task_id: taskId,
                    date: taskDate,
                    confirmed_condition: true,
                    completion_note: note
                })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnConfirmComplete.disabled = false;
                btnConfirmComplete.textContent = 'Record Completion →';
                if (r.ok && r.data && r.data.success) {
                    closeDialog('cnm-modal-refocus-complete');
                    window.location.reload();
                } else {
                    errEl.textContent = (r.data && (r.data.message || r.data.error)) || 'Failed to record completion.';
                    errEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                btnConfirmComplete.disabled = false;
                btnConfirmComplete.textContent = 'Record Completion →';
                errEl.textContent = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            });
        });
    }

    // ------------------------------------------------------------------
    // 5. Reschedule Task Modal
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-reschedule-task');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;

        document.getElementById('cnm-resched-task-id').value = taskId;
        document.getElementById('cnm-resched-current-date').value = taskDate;
        document.getElementById('cnm-resched-target-date').value = todayStr;

        openDialog('cnm-modal-refocus-reschedule');
    });

    var btnCancelResched = document.getElementById('cnm-btn-cancel-resched');
    if (btnCancelResched) {
        btnCancelResched.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-reschedule');
        });
    }

    var btnConfirmResched = document.getElementById('cnm-btn-confirm-resched');
    if (btnConfirmResched) {
        btnConfirmResched.addEventListener('click', function() {
            var taskId = document.getElementById('cnm-resched-task-id').value;
            var curDate = document.getElementById('cnm-resched-current-date').value;
            var targetDate = document.getElementById('cnm-resched-target-date').value;

            if (!targetDate) return;

            btnConfirmResched.disabled = true;
            btnConfirmResched.textContent = 'Rescheduling...';

            fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    task_id: taskId,
                    current_date: curDate,
                    target_date: targetDate
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnConfirmResched.disabled = false;
                btnConfirmResched.textContent = 'Reschedule →';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-reschedule');
                    window.location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast(d.message || d.error || 'Failed to reschedule.', 'error');
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // 6. Cancel / Delete Task
    // ------------------------------------------------------------------
    document.addEventListener('click', async function(e) {
        var btn = e.target.closest('.cnm-btn-cancel-task, .cnm-btn-cancel-overdue');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date') || todayStr;

        var cancelOk = window.CNMUI
            ? await window.CNMUI.confirm('Cancel this task?', {
                title: 'Cancel Task',
                confirmText: 'Cancel Task',
                cancelText: 'Keep Task',
                danger: true
            })
            : false;
        if (!cancelOk) return;

        fetch('/wp-json/cnm-dashboard/v1/plan/task/cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({ task_id: taskId, date: taskDate, action: 'cancel' })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
        });
    });

    // ------------------------------------------------------------------
    // 7. Overdue Tasks Actions: Move Single / Move All
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-move-overdue');
        if (!btn) return;

        var taskId = btn.getAttribute('data-task-id');
        var taskDate = btn.getAttribute('data-task-date');

        btn.disabled = true;
        btn.textContent = 'Moving...';

        fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                task_id: taskId,
                current_date: taskDate,
                target_date: todayStr
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
            else btn.disabled = false;
        });
    });

    var btnReschedAllOverdue = document.getElementById('cnm-btn-reschedule-all-overdue');
    if (btnReschedAllOverdue) {
        btnReschedAllOverdue.addEventListener('click', function() {
            var overdueRows = document.querySelectorAll('.cnm-overdue-item');
            if (!overdueRows.length) return;

            btnReschedAllOverdue.disabled = true;
            btnReschedAllOverdue.textContent = 'Moving all...';

            var promises = [];
            overdueRows.forEach(function(row) {
                var tId = row.getAttribute('data-task-id');
                var tDate = row.getAttribute('data-task-date');
                promises.push(
                    fetch('/wp-json/cnm-dashboard/v1/plan/task/reschedule', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                        body: JSON.stringify({ task_id: tId, current_date: tDate, target_date: todayStr })
                    })
                );
            });

            Promise.all(promises).then(function() {
                window.location.reload();
            });
        });
    }

    // ------------------------------------------------------------------
    // 8. Quick "Adjust Today" Light-Day Action
    // ------------------------------------------------------------------
    async function handleAdjustToday() {
        var tmrw = new Date();
        tmrw.setDate(tmrw.getDate() + 1);
        var tmrwStr = tmrw.toISOString().slice(0, 10);

        var moveOk = window.CNMUI
            ? await window.CNMUI.confirm('Move uncompleted tasks from today to tomorrow (' + tmrwStr + ') to try a lighter schedule?', {
                title: 'Adjust Today’s Schedule',
                confirmText: 'Move to Tomorrow',
                cancelText: 'Cancel'
            })
            : false;
        if (!moveOk) return;

        fetch('/wp-json/cnm-dashboard/v1/today/reschedule-task', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                task_id: 'all_uncompleted',
                target_date: tmrwStr
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
            else if (window.CNMUI) window.CNMUI.toast(d.error || 'Failed to adjust schedule.', 'error');
        });
    }

    var btnAdjustToday = document.getElementById('cnm-btn-adjust-today');
    if (btnAdjustToday) btnAdjustToday.addEventListener('click', handleAdjustToday);
    var btnAdjustTodaySide = document.getElementById('cnm-btn-adjust-today-side');
    if (btnAdjustTodaySide) btnAdjustTodaySide.addEventListener('click', handleAdjustToday);

    // ------------------------------------------------------------------
    // 9. Day Column "+ Add task" Action in Week View
    // ------------------------------------------------------------------
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-to-day');
        if (!btn) return;

        var targetDate = btn.getAttribute('data-date');
        document.getElementById('cnm-modal-task-title').textContent = 'Schedule Task for ' + targetDate;
        document.getElementById('cnm-task-edit-id').value = '';
        document.getElementById('cnm-task-form-title').value = '';
        document.getElementById('cnm-task-form-duration').value = '25';
        document.getElementById('cnm-task-form-date').value = targetDate;
        document.getElementById('cnm-task-form-criterion').value = 'Complete planned questions and review step explanations';
        document.getElementById('cnm-task-form-priority-link').value = '';
        openDialog('cnm-modal-refocus-task');
    });

    // ------------------------------------------------------------------
    // 10. Roadmap Actions
    // ------------------------------------------------------------------
    var btnEditRoadmapGoal = document.getElementById('cnm-btn-edit-roadmap-goal');
    if (btnEditRoadmapGoal) {
        btnEditRoadmapGoal.addEventListener('click', function() {
            openDialog('cnm-modal-refocus-roadmap');
        });
    }
    var btnCancelRoadmap = document.getElementById('cnm-btn-cancel-roadmap');
    if (btnCancelRoadmap) {
        btnCancelRoadmap.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-roadmap');
        });
    }
    var btnSaveRoadmap = document.getElementById('cnm-btn-save-roadmap');
    if (btnSaveRoadmap) {
        btnSaveRoadmap.addEventListener('click', function() {
            var goal = document.getElementById('cnm-roadmap-form-goal').value.trim();
            var horizon = document.getElementById('cnm-roadmap-form-horizon').value.trim();

            btnSaveRoadmap.disabled = true;
            btnSaveRoadmap.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/plan/roadmap/save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ goal: goal, horizon: horizon })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnSaveRoadmap.disabled = false;
                btnSaveRoadmap.textContent = 'Save Roadmap';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-roadmap');
                    window.location.reload();
                }
            });
        });
    }

    // Create task from priority button
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-create-task-from-priority');
        if (!btn) return;

        var pId = btn.getAttribute('data-priority-id');
        var pTitle = btn.getAttribute('data-priority-title');
        var pOutcome = btn.getAttribute('data-priority-outcome');

        document.getElementById('cnm-modal-task-title').textContent = 'Create Task for ' + pTitle;
        document.getElementById('cnm-task-edit-id').value = '';
        document.getElementById('cnm-task-form-title').value = pTitle + ' - Practice Session';
        document.getElementById('cnm-task-form-duration').value = '45';
        document.getElementById('cnm-task-form-date').value = todayStr;
        document.getElementById('cnm-task-form-criterion').value = pOutcome || 'Complete focused problem solving';
        document.getElementById('cnm-task-form-priority-link').value = pId;

        openDialog('cnm-modal-refocus-task');
    });

    // ------------------------------------------------------------------
    // 11. Weekly Review Actions (Save Draft, Deliberate Mentor Share & Add Suggested Action)
    //     Preserves original action_id AND payload across unresolved network/server retries.
    // ------------------------------------------------------------------
    var MENTOR_PENDING_STORE_KEY = 'cnm_mentor_student_pending:' + studentId;
    var mentorPendingMem = {};

    function mentorPendingReadAll() {
        var map = {};
        try {
            var raw = sessionStorage.getItem(MENTOR_PENDING_STORE_KEY);
            if (raw) {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') map = parsed;
            }
        } catch (e) {}
        Object.keys(mentorPendingMem).forEach(function(k) { map[k] = mentorPendingMem[k]; });
        return map;
    }

    function mentorPendingWriteAll(map) {
        mentorPendingMem = map;
        try {
            sessionStorage.setItem(MENTOR_PENDING_STORE_KEY, JSON.stringify(map));
        } catch (e) {}
    }

    function mentorPendingGet(op, scopeKey) {
        var all = mentorPendingReadAll();
        return all[op + ':' + scopeKey] || null;
    }

    function mentorPendingEnsure(op, scopeKey, payload) {
        var k = op + ':' + scopeKey;
        var all = mentorPendingReadAll();
        if (all[k] && all[k].actionId && all[k].payload) {
            return all[k];
        }
        var entry = {
            actionId: op + '_' + studentId + '_' + String(scopeKey).replace(/[^a-zA-Z0-9_-]/g, '') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
            payload: JSON.parse(JSON.stringify(payload))
        };
        all[k] = entry;
        mentorPendingWriteAll(all);
        return entry;
    }

    function mentorPendingClear(op, scopeKey) {
        var k = op + ':' + scopeKey;
        var all = mentorPendingReadAll();
        delete all[k];
        delete mentorPendingMem[k];
        mentorPendingWriteAll(all);
    }

    function collectReviewDraftPayload() {
        var whatWorked = document.getElementById('cnm-review-worked').value.trim();
        var whatGotInWay = document.getElementById('cnm-review-obstacles').value.trim();
        var adj1 = document.getElementById('cnm-review-adj-0').value.trim();
        var adj2 = document.getElementById('cnm-review-adj-1').value.trim();
        var adj3 = document.getElementById('cnm-review-adj-2').value.trim();
        var mentorQ = document.getElementById('cnm-review-mentor-q').value.trim();
        var adjs = [];
        if (adj1) adjs.push(adj1);
        if (adj2) adjs.push(adj2);
        if (adj3) adjs.push(adj3);
        return {
            week_key: activeWeek,
            what_worked: whatWorked,
            what_got_in_way: whatGotInWay,
            adjustments: adjs,
            mentor_question: mentorQ
        };
    }

    function setReviewInputsLocked(locked, frozenPayload) {
        var ids = ['cnm-review-worked', 'cnm-review-obstacles', 'cnm-review-adj-0', 'cnm-review-adj-1', 'cnm-review-adj-2', 'cnm-review-mentor-q'];
        if (frozenPayload) {
            var w = document.getElementById('cnm-review-worked');
            var o = document.getElementById('cnm-review-obstacles');
            var q = document.getElementById('cnm-review-mentor-q');
            if (w) w.value = frozenPayload.what_worked || '';
            if (o) o.value = frozenPayload.what_got_in_way || '';
            if (q) q.value = frozenPayload.mentor_question || '';
            var fa = frozenPayload.adjustments || [];
            for (var i = 0; i < 3; i++) {
                var aEl = document.getElementById('cnm-review-adj-' + i);
                if (aEl) aEl.value = fa[i] || '';
            }
        }
        ids.forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.readOnly = !!locked;
        });
        var btnDraft = document.getElementById('cnm-btn-save-review-draft');
        if (btnDraft) btnDraft.disabled = !!locked;
        var btnDiscard = document.getElementById('cnm-btn-discard-pending-share');
        if (btnDiscard) btnDiscard.style.display = locked ? 'inline-block' : 'none';
    }

    function showReviewShareError(msg) {
        var errEl = document.getElementById('cnm-review-share-error');
        if (!errEl) return;
        if (!msg) {
            errEl.style.display = 'none';
            errEl.textContent = '';
            return;
        }
        errEl.textContent = msg;
        errEl.style.display = 'block';
    }

    // Restore unresolved share retry state on load if present
    (function restorePendingShareState() {
        var pendingShare = mentorPendingGet('share', activeWeek);
        var btnShare = document.getElementById('cnm-btn-share-with-mentor');
        if (pendingShare && pendingShare.actionId && pendingShare.payload && btnShare) {
            setReviewInputsLocked(true, pendingShare.payload);
            btnShare.textContent = '↻ Retry Sharing Review';
            showReviewShareError('Unresolved share request preserved. Click "Retry Sharing Review" to resend your exact original submission without duplicates, or "Discard Pending Retry" to unlock editing.');
        }
    })();

    var btnDiscardPendingShare = document.getElementById('cnm-btn-discard-pending-share');
    if (btnDiscardPendingShare) {
        btnDiscardPendingShare.addEventListener('click', function() {
            mentorPendingClear('share', activeWeek);
            setReviewInputsLocked(false, null);
            showReviewShareError('');
            var btnShare = document.getElementById('cnm-btn-share-with-mentor');
            if (btnShare) {
                var mName = btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor';
                btnShare.textContent = 'Share Review with ' + mName;
                btnShare.disabled = false;
            }
        });
    }

    function saveReview() {
        if (mentorPendingGet('share', activeWeek)) {
            showReviewShareError('Please finish or discard your pending mentor share retry before saving new draft edits.');
            return;
        }
        var payload = collectReviewDraftPayload();
        var msgEl = document.getElementById('cnm-review-save-msg');
        var btnDraft = document.getElementById('cnm-btn-save-review-draft');
        if (btnDraft) btnDraft.disabled = true;
        showReviewShareError('');

        fetch('/wp-json/cnm-dashboard/v1/plan/review/save', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        })
        .then(function(res) { return res.json(); })
        .then(function(d) {
            if (btnDraft) btnDraft.disabled = false;
            if (d.success) {
                if (msgEl) {
                    msgEl.textContent = '✓ Review draft saved.';
                    msgEl.style.display = 'inline';
                    setTimeout(function() { msgEl.style.display = 'none'; }, 3000);
                }
                window.location.reload();
            } else {
                showReviewShareError(d.message || d.error || 'Failed to save review draft.');
            }
        })
        .catch(function() {
            if (btnDraft) btnDraft.disabled = false;
            showReviewShareError('Network error while saving review draft. Your typed text is still on screen.');
        });
    }

    var btnSaveReviewDraft = document.getElementById('cnm-btn-save-review-draft');
    if (btnSaveReviewDraft) {
        btnSaveReviewDraft.addEventListener('click', function() { saveReview(); });
    }

    function shareReviewWithMentor() {
        var btnShare = document.getElementById('cnm-btn-share-with-mentor');
        if (!btnShare || btnShare.disabled) return;

        var existingPending = mentorPendingGet('share', activeWeek);
        var basePayload = (existingPending && existingPending.payload) ? existingPending.payload : collectReviewDraftPayload();
        var pending = mentorPendingEnsure('share', activeWeek, basePayload);
        var lockedPayload = pending.payload;

        setReviewInputsLocked(true, lockedPayload);
        btnShare.disabled = true;
        btnShare.textContent = 'Sharing with Mentor...';
        showReviewShareError('');

        var reqBody = {
            action_id: pending.actionId,
            week_key: lockedPayload.week_key,
            what_worked: lockedPayload.what_worked,
            what_got_in_way: lockedPayload.what_got_in_way,
            adjustments: lockedPayload.adjustments,
            mentor_question: lockedPayload.mentor_question
        };

        fetch('/wp-json/cnm-dashboard/v1/mentoring/reviews/share', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(reqBody)
        })
        .then(function(res) {
            return res.json().then(function(data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        })
        .then(function(r) {
            var d = r.data || {};
            if (r.ok && d.success && d.status === 'shared' && d.retrievable_by_mentor === true && d.shared_review) {
                // Authoritative confirmation: persisted AND retrievable by assigned mentor
                mentorPendingClear('share', activeWeek);
                setReviewInputsLocked(false, null);
                btnShare.disabled = false;

                var mName = (d.assigned_mentor && d.assigned_mentor.mentor_name) ? d.assigned_mentor.mentor_name : (btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor');
                var ver = d.shared_review.share_version || 1;
                var badge = document.getElementById('cnm-review-status-badge');
                if (badge) {
                    badge.setAttribute('data-review-status', 'shared');
                    badge.style.background = 'rgba(82, 196, 26, 0.16)';
                    badge.style.color = 'var(--green)';
                    badge.style.border = '1px solid rgba(82, 196, 26, 0.4)';
                    badge.textContent = 'Shared \u00b7 Version #' + ver + ' (Retrievable by ' + mName + ')';
                }
                var unsharedBadge = document.getElementById('cnm-review-unshared-changes-badge');
                if (unsharedBadge) unsharedBadge.style.display = 'none';

                btnShare.textContent = 'Re-share Snapshot with ' + mName;
                var msgEl = document.getElementById('cnm-review-save-msg');
                if (msgEl) {
                    msgEl.textContent = '\u2713 Shared Version #' + ver + ' \u2014 retrievable by ' + mName + '.';
                    msgEl.style.display = 'inline';
                }
                return;
            }

            btnShare.disabled = false;
            if (r.status >= 400 && r.status < 500) {
                // Authoritative validation / missing-assignment / conflict rejection: unlock inputs and keep honest Draft state
                mentorPendingClear('share', activeWeek);
                setReviewInputsLocked(false, null);
                var mName4 = btnShare.getAttribute('data-mentor-name') || 'Assigned Mentor';
                btnShare.textContent = 'Share Review with ' + mName4;
                showReviewShareError(d.message || d.error || 'Review could not be shared.');
            } else {
                btnShare.textContent = '↻ Retry Sharing Review';
                showReviewShareError((d.message || 'Server did not confirm sharing.') + ' Your review is NOT marked Shared yet; original submission is locked for safe retry.');
            }
        })
        .catch(function() {
            btnShare.disabled = false;
            btnShare.textContent = '↻ Retry Sharing Review';
            showReviewShareError('Network error: sharing was not confirmed. Your review is NOT marked Shared yet; click "Retry Sharing Review" to resend the preserved submission.');
        });
    }

    var btnShareWithMentor = document.getElementById('cnm-btn-share-with-mentor');
    if (btnShareWithMentor) {
        btnShareWithMentor.addEventListener('click', function() { shareReviewWithMentor(); });
    }

    // Student deliberately adds mentor's suggested next action to canonical planner (idempotent, no duplicates)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-mentor-suggestion');
        if (!btn || btn.disabled || btn.getAttribute('data-added') === '1') return;

        var feedbackId = parseInt(btn.getAttribute('data-feedback-id'), 10) || 0;
        if (!feedbackId) return;

        var card = btn.closest('.cnm-mentor-feedback-item');
        var errBox = card ? card.querySelector('.cnm-mentor-add-error') : null;
        if (errBox) { errBox.style.display = 'none'; errBox.textContent = ''; }

        var defaultTargetDate = btn.getAttribute('data-target-date') || todayStr;
        var pending = mentorPendingEnsure('add_plan', feedbackId, { target_date: defaultTargetDate });
        var lockedDate = (pending.payload && pending.payload.target_date) ? pending.payload.target_date : defaultTargetDate;

        btn.disabled = true;
        btn.textContent = 'Scheduling in Planner...';

        fetch('/wp-json/cnm-dashboard/v1/mentoring/suggestions/' + feedbackId + '/add-to-plan', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                action_id: pending.actionId,
                target_date: lockedDate
            })
        })
        .then(function(res) {
            return res.json().then(function(data) {
                return { ok: res.ok, status: res.status, data: data };
            });
        })
        .then(function(r) {
            var d = r.data || {};
            if (r.ok && d.success && d.task) {
                mentorPendingClear('add_plan', feedbackId);
                btn.setAttribute('data-added', '1');
                btn.classList.remove('primary');
                btn.disabled = true;
                btn.textContent = '\u2713 Added to Planner (' + (d.task.scheduled_date || lockedDate) + ')';
                try { sessionStorage.setItem('cnm_refocus_restore_subtab', 'review'); } catch (ex) {}
                window.location.reload();
                return;
            }

            btn.disabled = false;
            if (r.status >= 400 && r.status < 500) {
                mentorPendingClear('add_plan', feedbackId);
                btn.textContent = '+ Add Suggested Action to Plan';
                if (errBox) {
                    errBox.textContent = d.message || d.error || 'Could not add action to planner.';
                    errBox.style.display = 'block';
                }
            } else {
                btn.textContent = '↻ Retry Adding to Plan';
                if (errBox) {
                    errBox.textContent = (d.message || 'Server error while scheduling.') + ' Retry will reuse your preserved request without creating duplicate tasks.';
                    errBox.style.display = 'block';
                }
            }
        })
        .catch(function() {
            btn.disabled = false;
            btn.textContent = '↻ Retry Adding to Plan';
            if (errBox) {
                errBox.textContent = 'Network error: task confirmation was not received. Click "Retry Adding to Plan" — duplicate tasks will never be created.';
                errBox.style.display = 'block';
            }
        });
    });

    // ------------------------------------------------------------------
    // 12. Availability Modal Actions
    // ------------------------------------------------------------------
    var btnOpenAvail = document.getElementById('cnm-btn-open-availability');
    if (btnOpenAvail) {
        btnOpenAvail.addEventListener('click', function() {
            openDialog('cnm-modal-refocus-availability');
        });
    }
    var btnCancelAvail = document.getElementById('cnm-btn-cancel-avail');
    if (btnCancelAvail) {
        btnCancelAvail.addEventListener('click', function() {
            closeDialog('cnm-modal-refocus-availability');
        });
    }
    var btnSaveAvail = document.getElementById('cnm-btn-save-avail');
    if (btnSaveAvail) {
        btnSaveAvail.addEventListener('click', function() {
            var h = parseFloat(document.getElementById('cnm-avail-weekly-hours').value) || 28.5;
            btnSaveAvail.disabled = true;
            btnSaveAvail.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/plan/availability/save', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ weekly_availability_hours: h })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnSaveAvail.disabled = false;
                btnSaveAvail.textContent = 'Save Availability';
                if (d.success) {
                    closeDialog('cnm-modal-refocus-availability');
                    window.location.reload();
                }
            });
        });
    }
})();
</script>
