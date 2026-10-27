<?php
/**
 * CNM Student OS - Student Dashboard Overview View Layout
 * Mapped to DashboardDTO View Model.
 */
?>
<div class="cnm-app-wrapper">
<?php
$authz = cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class);
$targetStudentId = (int) ($dto->studentId ?? $dto->userId ?? get_current_user_id());
$showRise = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rise') : false;
$showRewire = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'rewire') : false;
$showRefocus = $authz ? $authz->hasStudentProductAccess($targetStudentId, 'refocus') : false;

$switchedStudentId = isset($_COOKIE['cnm_admin_switched_student_id']) ? (int) $_COOKIE['cnm_admin_switched_student_id'] : 0;
if (current_user_can('manage_options') && $switchedStudentId):
?>
<div style="background: rgba(255, 193, 7, 0.15); border-bottom: 1px solid var(--primary-gold); padding: 10px 20px; display: flex; justify-content: space-between; align-items: center; width: 100%; position: absolute; top:0; left:0; right:0; z-index: 9999; backdrop-filter: blur(10px);">
    <p style="margin:0; color: var(--primary-gold); font-size:12px; font-weight:700; font-family: monospace;">👁 ADMIN VIEWING: <?php echo esc_html($dto->userName); ?>'S STUDENT PROFILE</p>
    <form method="POST" action="<?php echo esc_url(home_url('/admin/switch')); ?>" style="margin:0;">
        <input type="hidden" name="student_id" value="0">
        <button type="submit" class="cnm-btn" style="height:26px; padding: 0 12px; font-size:10px; background: var(--primary-gold); color: #000; border: none; font-weight:700; border-radius: 4px; cursor: pointer;">Exit Switched View</button>
    </form>
</div>
<style>
/* Add top spacing when admin switcher is visible to prevent layout overlapping */
.cnm-sidebar, .cnm-main-content {
    margin-top: 47px !important;
}
</style>
<?php endif; ?>
    <!-- Sidebar -->
    <?php echo cnm_view('components/sidebar', ['dto' => $dto, 'active_target' => 'dashboard']); ?>

    <!-- Workspace Panel -->
    <div class="cnm-workspace">
        <!-- Top Navbar -->
        <header>
            <button id="menu" aria-label="Toggle navigation">☰</button>
            <span id="breadcrumb">Workspace / Today</span>
            <div class="header-right">
                <?php if (!empty($switchedStudentId)): ?>
                    <span class="sample" style="color: var(--gold);">ADMIN PREVIEW · <?php echo esc_html($dto->userName); ?></span>
                <?php else: ?>
                    <span class="sample">STUDENT OS · ACTIVE WORKSPACE</span>
                <?php endif; ?>
                <a href="#profile-settings" class="btn text" style="font-size: 11px;">Account ↗</a>
            </div>
        </header>

        <!-- Dynamic Content Body -->
        <main class="cnm-main-content">
            <!-- ==========================================
                 PHASE 1: APPROVED PROTOTYPE STUDENT VIEWS
                 ========================================== -->

            <!-- 1. TODAY SCREEN -->
            <div class="cnm-content-page active" id="page-today">
                <?php
                $isFirstUse = (
                    empty($dto->dueReviewItems) &&
                    empty($dto->recentReviewedItem) &&
                    empty($dto->savedLessonProgress) &&
                    ($dto->testsCount === 0) &&
                    ($dto->todayMissionsAssigned === 0 && empty($dto->todayPlannedTasks))
                );

                if ($isFirstUse):
                ?>
                    <div class="title-row">
                        <div>
                            <div class="eyebrow">YOUR FIRST STEP</div>
                            <h1>Welcome to CNM, <?php echo esc_html($dto->userName); ?>.</h1>
                            <p>You don’t need a perfect plan to begin.</p>
                        </div>
                        <div class="date">
                            <?php echo esc_html($dto->configuredDateFormatted); ?><br>
                            <span class="tag">Your pace. Your progress.</span>
                        </div>
                    </div>

                    <div class="grid">
                        <div class="card hero">
                            <div class="eyebrow">RECONNECT · START HERE</div>
                            <h2>Start with one concept.<br>Build from there.</h2>
                            <p>Your first lesson introduces core foundations. Explore the explanation, then try a short checkpoint.</p>
                            <a class="btn primary" href="/dashboard/courses">Explore your first lesson →</a>
                            <div class="orbit"></div>
                        </div>

                        <div class="card">
                            <h2>You’re ready to begin</h2>
                            <div class="listrow">
                                <span>Account and program access</span>
                                <span class="tag">Ready</span>
                            </div>
                            <div class="listrow">
                                <span>Exam details</span>
                                <span><?php echo esc_html($dto->targetExam ?? 'JEE Main 2027'); ?></span>
                            </div>
                            <div class="listrow">
                                <span>Mentor introduction</span>
                                <span class="tag gold">Pending</span>
                            </div>
                            <p class="section-note">We’ll arrange your introduction. You can start learning now.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php
                    $dueReview = !empty($dto->dueReviewItems) ? $dto->dueReviewItems[0] : null;
                    $recentReview = $dto->recentReviewedItem ?? null;
                    $isDueReviewDone = ($dueReview && !empty($dueReview['latest_recall_result'])) || !empty($recentReview);
                    $completedTasks = count(array_filter($dto->todayPlannedTasks, fn($t) => !empty($t['done'])));
                    $totalTasks = count($dto->todayPlannedTasks);
                    $hasPlannedSessions = !empty($dto->weeklyPlannedSessions) && $dto->weeklyPlannedSessions > 0;
                    if ($hasPlannedSessions) {
                        $weeklyCompleted = (int)$dto->weeklyCompletedSessions;
                        $weeklyPlanned   = (int)$dto->weeklyPlannedSessions;
                        $weeklyPercent   = min(100, round(($weeklyCompleted / $weeklyPlanned) * 100, 1));
                    } else {
                        $weeklyCompleted = (int)($dto->weeklyPracticeDays ?? 0);
                        $weeklyPlanned   = 7;
                        $weeklyPercent   = min(100, round(($weeklyCompleted / 7) * 100, 1));
                    }
                    ?>
                    <div class="title-row">
                        <div>
                            <div class="eyebrow">MAKE ROOM FOR WHAT MATTERS</div>
                            <h1>A clear next step, <?php echo esc_html($dto->userName); ?>.</h1>
                            <p>A little revision, one new concept. That’s enough to move forward.</p>
                        </div>
                        <div class="date">
                            <?php echo esc_html($dto->configuredDateFormatted); ?><br>
                            <span class="tag">Your pace. Your progress.</span>
                        </div>
                    </div>

                    <div class="grid">
                        <div class="stack">
                            <!-- Hero Card: Suggested Next Action with Evidence -->
                            <section class="card hero">
                                <?php
                                $isYesterdayMistake = !empty($dueReview['is_yesterday_attempt']);
                                ?>
                                <?php if ($dueReview && empty($dueReview['latest_recall_result'])): ?>
                                    <div class="eyebrow">YOUR NEXT STEP · REFOCUS</div>
                                    <?php if ($recentReview): ?>
                                        <div style="margin-bottom: 8px;"><span class="tag">Review recorded</span></div>
                                    <?php endif; ?>
                                    <h2><?php echo $isYesterdayMistake ? 'Turn yesterday’s mistake<br>into today’s understanding.' : 'Turn your practice mistake<br>into today’s understanding.'; ?></h2>
                                    <p>You missed a practice question<?php echo $isYesterdayMistake ? ' yesterday' : ''; ?> in <?php echo esc_html($dueReview['subject']); ?> (<?php echo esc_html($dueReview['concept_title']); ?>). A short review will help you test the idea again.</p>
                                    <a class="btn primary" href="#revision">Review <?php echo esc_html($dueReview['subject']); ?> limits →</a>
                                <?php elseif ($recentReview || ($dueReview && !empty($dueReview['latest_recall_result']))): 
                                    $revDisplay = $recentReview ?: $dueReview;
                                    $rawNextDate = $revDisplay['scheduled_next_date'] ?? $revDisplay['next_review_date'] ?? '';
                                    $formattedNextDate = '3 days';
                                    if (!empty($rawNextDate)) {
                                        $nextTs = strtotime($rawNextDate);
                                        $formattedNextDate = ($nextTs !== false) ? wp_date('j F', $nextTs) : $rawNextDate;
                                    }
                                ?>
                                    <div class="eyebrow">YOUR NEXT STEP · REFOCUS</div>
                                    <h2>Review recorded.<br>Keep the learning going.</h2>
                                    <p>You reviewed <?php echo esc_html($revDisplay['concept_title']); ?>. Your next review is scheduled for <?php echo esc_html($formattedNextDate); ?>. Continue your learning when you’re ready.</p>
                                    <a class="btn primary" href="<?php echo !empty($dto->savedLessonProgress) ? '/dashboard/courses/lesson/' . (int)$dto->savedLessonProgress['lesson_id'] : '/dashboard/courses'; ?>">Continue learning →</a>
                                <?php elseif (!empty($dto->savedLessonProgress)): 
                                    $isLessonCompleted = !empty($dto->savedLessonProgress['is_completed']);
                                ?>
                                    <div class="eyebrow">YOUR NEXT STEP · RECONNECT</div>
                                    <?php if ($isLessonCompleted): ?>
                                        <h2>Completed <?php echo esc_html($dto->savedLessonProgress['lesson_title']); ?>.<br>Keep advancing.</h2>
                                        <p>You completed this lecture in <?php echo esc_html($dto->savedLessonProgress['course_title']); ?>. Continue with your course or review the lesson.</p>
                                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$dto->savedLessonProgress['lesson_id']; ?>">Review lesson →</a>
                                    <?php else: ?>
                                        <h2>Continue <?php echo esc_html($dto->savedLessonProgress['lesson_title']); ?></h2>
                                        <p>Resume where you left off in <?php echo esc_html($dto->savedLessonProgress['course_title']); ?>.</p>
                                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$dto->savedLessonProgress['lesson_id']; ?>">Continue lesson →</a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <div class="eyebrow">YOUR NEXT STEP · RECONNECT</div>
                                    <h2>Start with one concept.<br>Build from there.</h2>
                                    <p>Explore your course outline, then try a short checkpoint.</p>
                                    <a class="btn primary" href="/dashboard/courses">Explore outline →</a>
                                <?php endif; ?>
                                <div class="orbit"></div>
                            </section>

                            <!-- Today's Plan -->
                            <section class="card">
                                <div class="section-head">
                                    <h2>Your plan for today</h2>
                                    <button type="button" class="btn text" data-action="adjust">Adjust today</button>
                                </div>
                                <div class="cnm-task-list" id="todayTaskList">
                                    <?php if (!empty($dto->todayPlannedTasks)): ?>
                                        <?php foreach ($dto->todayPlannedTasks as $idx => $t): ?>
                                            <div class="task" data-task-wrapper="<?php echo esc_attr($t['id']); ?>">
                                                <button type="button" 
                                                        class="check <?php echo !empty($t['done']) ? 'done' : ''; ?>" 
                                                        data-task-id="<?php echo esc_attr($t['id']); ?>" 
                                                        data-task-source="<?php echo esc_attr($t['source'] ?? 'planner'); ?>"
                                                        <?php if (!empty($t['item_uid'])): ?>data-item-uid="<?php echo esc_attr($t['item_uid']); ?>"<?php endif; ?>
                                                        <?php if (isset($t['slot'])): ?>data-slot="<?php echo esc_attr($t['slot']); ?>"<?php endif; ?>
                                                        aria-label="<?php echo !empty($t['done']) ? 'Reopen' : 'Complete'; ?> <?php echo esc_attr($t['title']); ?>">
                                                    <?php echo !empty($t['done']) ? '✓' : ''; ?>
                                                </button>
                                                <div class="detail">
                                                    <a href="#<?php echo esc_attr($t['route'] ?? 'today'); ?>">
                                                        <?php echo esc_html($t['title']); ?>
                                                    </a>
                                                    <small><?php echo esc_html($t['sub'] ?? ''); ?></small>
                                                </div>
                                                <span class="task-time"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                                                <a class="btn text" href="#<?php echo esc_attr($t['route'] ?? 'today'); ?>" aria-label="Open <?php echo esc_attr($t['title']); ?>">↗</a>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="empty" style="padding: 24px 0;">
                                            <p class="mini">No tasks scheduled for today. Use Adjust Today or Weekly Planner to add tasks.</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="section-note" id="todayTaskSummary">
                                    <span id="taskCompletedCount"><?php echo (int)$completedTasks; ?></span> of <span id="taskTotalCount"><?php echo (int)$totalTasks; ?></span> tasks completed · Plans can change. Your progress stays.
                                </div>
                            </section>
                        </div>

                        <div class="stack">
                            <!-- This week, so far -->
                            <section class="card">
                                <div class="section-head">
                                    <h3>This week, so far</h3>
                                    <a class="btn text" href="#progress">Details ↗</a>
                                </div>
                                <?php if ($hasPlannedSessions): ?>
                                    <div class="metric"><?php echo $weeklyCompleted; ?> <span>of <?php echo $weeklyPlanned; ?> planned <?php echo $weeklyPlanned === 1 ? 'session' : 'sessions'; ?></span></div>
                                    <div class="bar"><i style="width: <?php echo esc_attr($weeklyPercent); ?>%"></i></div>
                                    <p class="mini">You completed <?php echo $weeklyCompleted; ?> of <?php echo $weeklyPlanned; ?> planned <?php echo $weeklyPlanned === 1 ? 'session' : 'sessions'; ?> across <?php echo (int)$dto->weeklyPracticeDays; ?> practice <?php echo $dto->weeklyPracticeDays === 1 ? 'day' : 'days'; ?> this week.<br>That’s recorded activity, not a mastery score.</p>
                                <?php else: ?>
                                    <div class="metric"><?php echo $weeklyCompleted; ?> <span>of 7 practice <?php echo $weeklyCompleted === 1 ? 'day' : 'days'; ?></span></div>
                                    <div class="bar"><i style="width: <?php echo esc_attr($weeklyPercent); ?>%"></i></div>
                                    <p class="mini">You returned to practice on <?php echo $weeklyCompleted; ?> <?php echo $weeklyCompleted === 1 ? 'day' : 'days'; ?> this week.<br>That’s recorded activity, not a mastery score.</p>
                                <?php endif; ?>
                                <?php
                                $revCount = count($dto->dueReviewItems);
                                if ($revCount === 0) {
                                    $revTagLabel = 'No revision items in queue';
                                } elseif ($revCount === 1) {
                                    $revTagLabel = '1 revision item in queue';
                                } else {
                                    $revTagLabel = "{$revCount} revision items in queue";
                                }
                                ?>
                                <span class="tag"><?php echo esc_html($revTagLabel); ?></span>
                            </section>

                            <!-- Next Live Session -->
                            <section class="card">
                                <div class="eyebrow">YOUR NEXT LIVE SESSION</div>
                                <?php if (!empty($dto->nextLiveSession)): 
                                    $sess = $dto->nextLiveSession;
                                    $monthShort = !empty($sess['presentation_month']) ? strtoupper($sess['presentation_month']) : strtoupper(date('M', strtotime($sess['start_time_utc'] ?? 'now')));
                                    $dayNum = !empty($sess['presentation_day']) ? $sess['presentation_day'] : date('j', strtotime($sess['start_time_utc'] ?? 'now'));
                                    $formattedTime = !empty($sess['presentation_formatted_time']) ? $sess['presentation_formatted_time'] : ($sess['formatted_session_time'] ?? date('l, g:i A', strtotime($sess['start_time_utc'] ?? 'now')));
                                ?>
                                    <div class="session-date">
                                        <div class="daytile">
                                            <small><?php echo esc_html($monthShort); ?></small>
                                            <?php echo esc_html($dayNum); ?>
                                        </div>
                                        <div>
                                            <h3><?php echo esc_html($sess['title']); ?></h3>
                                            <small><?php echo esc_html($formattedTime); ?></small>
                                            <small>With <?php echo esc_html($sess['tutor_name'] ?? 'Faculty'); ?></small>
                                        </div>
                                    </div>
                                    <a class="btn text" href="/dashboard/live-sessions">View session →</a>
                                <?php else: ?>
                                    <p class="mini" style="margin: 20px 0;">No upcoming live sessions scheduled.</p>
                                    <a class="btn text" href="/dashboard/live-sessions">Browse schedule →</a>
                                <?php endif; ?>
                            </section>

                            <!-- Support Link -->
                            <div class="support-link">
                                <h3>Not the day you planned?</h3>
                                <div class="mini">Make it lighter, or find a way to get unstuck.</div>
                                <a class="btn text" href="#support">Find support →</a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. REVISION SCREEN (Mistake-Linked Recall Journey) -->
            <div class="cnm-content-page" id="page-revision">
                <?php
                $revItem = null;
                if (!empty($dto->dueReviewItems)) {
                    foreach ($dto->dueReviewItems as $di) {
                        if (empty($di['latest_recall_result'])) {
                            $revItem = $di;
                            break;
                        }
                    }
                    if (!$revItem) {
                        $revItem = $dto->dueReviewItems[0];
                    }
                }
                if (!$revItem && !empty($dto->recentReviewedItem)) {
                    $revItem = [
                        'item_uid'             => $dto->recentReviewedItem['item_uid'],
                        'concept_title'        => $dto->recentReviewedItem['concept_title'],
                        'subject'              => $dto->recentReviewedItem['subject'],
                        'recall_prompt'        => 'Static friction limits and applied forces.',
                        'short_note'           => 'Static friction adjusts to oppose slipping, up to its maximum μₛN.',
                        'latest_recall_result' => $dto->recentReviewedItem['recall_result'],
                        'next_review_date'     => $dto->recentReviewedItem['scheduled_next_date']
                    ];
                }
                $isAlreadyReviewed = $revItem && !empty($revItem['latest_recall_result']);
                ?>
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REFOCUS / REVISION</div>
                        <h1>Bring it back to mind.</h1>
                        <p>One focused review. Then move on.</p>
                    </div>
                    <div class="date">
                        <?php echo esc_html($dto->configuredDateFormatted); ?><br>
                        <span class="tag">Active Recall</span>
                    </div>
                </div>

                <?php if ($revItem): ?>
                    <script>
                        window.cnmInitialDueReviewItems = <?php echo json_encode(array_values($dto->dueReviewItems ?? [])); ?>;
                    </script>
                    <div class="grid">
                        <div class="card" id="revisionCard" data-item-uid="<?php echo esc_attr($revItem['item_uid']); ?>" data-due-date="<?php echo esc_attr($revItem['next_review_date']); ?>">
                            <span class="tag gold" id="revisionSubjectTag">DUE TODAY · <?php echo esc_html(strtoupper($revItem['subject'])); ?></span>
                            <h2 id="revisionConceptTitle" style="margin-top: 24px;"><?php echo esc_html($revItem['concept_title']); ?></h2>
                            <p id="revisionPrompt" style="margin: 16px 0 24px; font-size: 15px; color: var(--text);">
                                Before looking at the explanation: <?php echo esc_html($revItem['recall_prompt']); ?>
                            </p>

                            <div id="revisionRevealContainer">
                                <?php if ($isAlreadyReviewed): ?>
                                    <div class="feedback">
                                        <?php
                                        $readableNextDate = !empty($revItem['next_review_date']) ? wp_date('j F', strtotime($revItem['next_review_date'])) : 'in spaced interval';
                                        ?>
                                        Review recorded as self-reported recall. Next review date: <strong><?php echo esc_html($readableNextDate); ?></strong>.
                                    </div>
                                    <a class="btn primary" href="#today" style="margin-top: 14px;">Back to your day →</a>
                                <?php else: ?>
                                    <button type="button" class="btn primary" id="btnRevealExplanation" data-action="reveal">Reveal explanation</button>
                                    <div id="revealedExplanation" style="display: none; margin-top: 20px;">
                                        <div class="feedback" id="revisionShortNote">
                                            <?php echo esc_html($revItem['short_note'] ?: 'Static friction adjusts to oppose slipping, up to its maximum μₛN. If the force needed for equilibrium is smaller, friction is smaller too.'); ?>
                                        </div>
                                        <p class="mini" style="margin-top: 16px;">How did your recall go? This is your own assessment.</p>
                                        <div class="cnm-recall-actions">
                                            <button type="button" class="btn primary" data-action="record-recall" data-result="recalled_independently" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">I recalled it</button>
                                            <button type="button" class="btn" data-action="record-recall" data-result="partly_recalled" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">Partly recalled</button>
                                            <button type="button" class="btn" data-action="record-recall" data-result="could_not_recall" data-uid="<?php echo esc_attr($revItem['item_uid']); ?>">Needed the explanation</button>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="card">
                            <h3>Why this is here</h3>
                            <p class="mini">
                                Created from practice question review. Scheduled using transparent spaced repetition intervals [1, 3, 7, 14, 30] calendar days.
                            </p>
                            <?php if (!empty($revItem['chapter_link'])): ?>
                                <a class="btn text" href="<?php echo esc_url($revItem['chapter_link']); ?>" target="_blank" rel="noopener">See original lesson / question ↗</a>
                            <?php endif; ?>
                            <details style="margin-top: 20px;">
                                <summary>About this review</summary>
                                Recall ratings are self-reported. They guide review scheduling and are not a verified mastery score.
                            </details>
                        </div>
                    </div>

                    <!-- Remaining Review Queue List -->
                    <div class="card" id="remainingReviewQueueCard" style="margin-top: 24px;">
                        <div class="section-head" style="margin-bottom: 12px;">
                            <h3>Remaining Review Queue</h3>
                            <?php 
                            $remainingItems = array_values(array_filter($dto->dueReviewItems ?? [], fn($it) => $it['item_uid'] !== ($revItem['item_uid'] ?? '')));
                            ?>
                            <span class="tag gold" id="remainingQueueBadge"><?php echo count($remainingItems); ?> remaining</span>
                        </div>
                        <div id="remainingQueueItemsList">
                            <?php if (!empty($remainingItems)): ?>
                                <div style="display: flex; flex-direction: column; gap: 10px;" id="remainingQueueItemsInnerWrap">
                                    <?php foreach ($remainingItems as $rem): ?>
                                        <div class="task cnm-due-queue-item" data-item-uid="<?php echo esc_attr($rem['item_uid']); ?>" data-due-date="<?php echo esc_attr($rem['next_review_date']); ?>" style="padding: 12px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                                            <div style="display: flex; gap: 10px; align-items: center; min-width: 0;">
                                                <span class="tag"><?php echo esc_html(strtoupper($rem['subject'])); ?></span>
                                                <div class="detail" style="min-width: 0;">
                                                    <strong><?php echo esc_html($rem['concept_title']); ?></strong>
                                                    <small style="display: block; color: var(--text-muted); font-size: 11px; margin-top: 2px;">
                                                        Due: <?php echo esc_html($rem['next_review_date']); ?> · <?php echo esc_html($rem['recall_prompt'] ?? 'Concept review'); ?>
                                                    </small>
                                                </div>
                                            </div>
                                            <button type="button" class="btn primary cnm-btn-load-review" data-action="load-review" data-uid="<?php echo esc_attr($rem['item_uid']); ?>" style="font-size: 12px; padding: 6px 12px; white-space: nowrap;">Review now →</button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="mini" id="noRemainingQueueNotice" style="margin: 0; color: var(--muted);">No other review items due today. You are all caught up!</p>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card empty">
                        <div class="eyebrow">REVISION QUEUE</div>
                        <h2>No items due for review right now.</h2>
                        <p>When you complete practice sets or identify questions to revisit, they will appear here automatically.</p>
                        <a class="btn primary" href="#today">Back to Today →</a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 3. LEARN SCREEN (RECONNECT Hub) -->
            <div class="cnm-content-page" id="page-learn">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">RECONNECT</div>
                        <h1>Understand the idea.</h1>
                        <p>Pick up where you left off, or explore a chapter.</p>
                    </div>
                    <div class="date">
                        <a class="btn primary" href="/dashboard/courses">Browse full catalogue →</a>
                    </div>
                </div>

                <?php if (!empty($dto->savedLessonProgress)): 
                    $slp = $dto->savedLessonProgress;
                    $lPct = min(100, max(0, (float)($slp['progress_percent'] ?? 0)));
                ?>
                    <section class="card hero" style="margin-bottom: 24px;">
                        <div class="eyebrow">CONTINUE LEARNING</div>
                        <h2><?php echo esc_html($slp['lesson_title'] ?? 'Resume Lesson'); ?></h2>
                        <p><?php echo esc_html($slp['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int)($slp['lesson_index'] ?? 1); ?> of <?php echo (int)($slp['total_lessons'] ?? 1); ?> · <?php echo round($lPct); ?>% completed</p>
                        <div class="bar" style="max-width: 400px; margin: 12px 0;"><i style="width: <?php echo esc_attr($lPct); ?>%"></i></div>
                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$slp['lesson_id']; ?>">Resume lesson →</a>
                    </section>
                <?php elseif (!empty($dto->startingLesson)): 
                    $stl = $dto->startingLesson;
                ?>
                    <section class="card hero" style="margin-bottom: 24px;">
                        <div class="eyebrow">START LEARNING</div>
                        <h2><?php echo esc_html($stl['lesson_title'] ?? 'First Lesson'); ?></h2>
                        <p><?php echo esc_html($stl['course_title'] ?? 'Course'); ?> · Lesson <?php echo (int)($stl['lesson_index'] ?? 1); ?> of <?php echo (int)($stl['total_lessons'] ?? 1); ?></p>
                        <p class="mini" style="margin: 8px 0 16px 0;">Begin your curriculum with your first entitled lesson.</p>
                        <a class="btn primary" href="/dashboard/courses/lesson/<?php echo (int)$stl['lesson_id']; ?>">Start lesson →</a>
                    </section>
                <?php endif; ?>

                <div class="title-row" style="margin-top: 16px; margin-bottom: 12px;">
                    <div>
                        <h2 style="font-size: 16px; font-weight: 700; margin: 0;">Enrolled Courses</h2>
                        <p class="mini" style="margin: 2px 0 0 0;">Browse modules and explore course outlines.</p>
                    </div>
                </div>

                <div class="courses">
                    <?php if (!empty($dto->accessibleCourses)): ?>
                        <?php 
                        $titleCounts = array_count_values(array_map(fn($c) => trim(is_array($c) ? ($c['title'] ?? '') : ($c->title ?? '')), $dto->accessibleCourses));
                        foreach (array_slice($dto->accessibleCourses, 0, 6) as $crs): 
                            $crsId = is_array($crs) ? (int)($crs['id'] ?? 0) : (int)($crs->id ?? 0);
                            $rawTitle = trim(is_array($crs) ? ($crs['title'] ?? 'Course') : ($crs->title ?? 'Course'));
                            $hasCollision = ($titleCounts[$rawTitle] ?? 0) > 1;
                            $crsTitle = $hasCollision ? "{$rawTitle} (#{$crsId})" : $rawTitle;
                            $prodCode = is_array($crs) ? ($crs['product_code'] ?? 'RECONNECT') : ($crs->product_code ?? 'RECONNECT');
                            $prodName = strtoupper($prodCode);
                            $subjName = is_array($crs) ? ($crs['subject_name'] ?? null) : ($crs->subject_name ?? null);
                            $subj = !empty($subjName) ? $subjName : $prodName;
                            $clsLvl = is_array($crs) ? ($crs['class_level'] ?? null) : ($crs->class_level ?? null);
                            $subText = !empty($clsLvl) ? "{$subj} · Class {$clsLvl}" : $subj;
                            $slug = is_array($crs) ? ($crs['slug'] ?? '') : ($crs->slug ?? '');
                            if ($hasCollision && !empty($slug)) {
                                $subText .= " · " . esc_html($slug);
                            }
                            $rawProg = is_array($crs) ? ($crs['progress_percent'] ?? 0) : ($crs->progress_percent ?? 0);
                            $prog = isset($rawProg) ? min(100, max(0, (float)$rawProg)) : 0;
                            $initials = mb_substr($rawTitle, 0, 3);
                        ?>
                            <article class="card course">
                                <div class="course-art"><?php echo esc_html($initials); ?></div>
                                <small><?php echo esc_html($subText); ?></small>
                                <h3><?php echo esc_html($crsTitle); ?></h3>
                                <p class="mini"><?php echo $prog > 0 ? esc_html(round($prog) . '% completed') : 'Ready when you are'; ?></p>
                                <div class="bar"><i style="width: <?php echo esc_attr($prog); ?>%"></i></div>
                                <a class="btn <?php echo $prog > 0 ? 'primary' : ''; ?>" href="/dashboard/courses/<?php echo esc_attr($crsId); ?>">
                                    <?php echo $prog > 0 ? 'Continue course →' : 'Explore outline →'; ?>
                                </a>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="card empty" style="grid-column: 1 / -1; padding: 32px; text-align: center;">
                            <div class="eyebrow" style="margin-bottom: 8px;">COURSE CATALOGUE</div>
                            <h3>No courses are currently assigned or published for your enrolled programs.</h3>
                            <p class="mini" style="max-width: 500px; margin: 8px auto 20px auto;">When courses are published in RECONNECT, they will appear here with your real lesson progress.</p>
                            <a class="btn primary" href="/dashboard/courses">Browse full catalogue →</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 4. PRACTICE & TESTS SCREEN (REINFORCE Hub) -->
            <div class="cnm-content-page" id="page-practice">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REINFORCE</div>
                        <h1>Practise. Notice. Improve.</h1>
                        <p>Your results are useful when they lead to a better next attempt.</p>
                    </div>
                    <div class="date">
                        <a class="btn primary" href="/tests/add">+ Log test result</a>
                    </div>
                </div>

                <div class="tabs">
                    <button type="button" class="active" onclick="window.cnmNavigateTo('practice')">Overview</button>
                    <button type="button" onclick="window.cnmNavigateTo('smart-practice')">Smart Practice</button>
                    <button type="button" onclick="window.cnmNavigateTo('question-lab')">Question Lab</button>
                    <button type="button" onclick="window.cnmNavigateTo('test-analysis')">Test Analysis</button>
                    <button type="button" onclick="window.cnmNavigateTo('rise-score')">Exam Readiness (RISE)</button>
                    <button type="button" onclick="window.cnmNavigateTo('rise-card')">RISE Card</button>
                    <a class="btn text" href="/tests/history" style="margin-left: auto;">Test History ↗</a>
                </div>

                <div class="grid">
                    <section class="card hero">
                        <div class="eyebrow">YOUR LATEST PRACTICE</div>
                        <h2>Independent problem solving</h2>
                        <p><?php echo (int)$dto->testsCount; ?> tests recorded · Real performance baseline</p>
                        <a class="btn primary" href="#test-analysis">Review test analysis →</a>
                    </section>
                    <section class="card">
                        <div class="eyebrow">QUESTION LAB</div>
                        <h2 style="margin-top: 20px;">Targeted question sets</h2>
                        <p class="mini">Curated practice problems across Physics, Chemistry, and Mathematics.</p>
                        <a class="btn primary" href="#question-lab">Open Question Lab →</a>
                    </section>
                    <section class="card">
                        <div class="eyebrow">RISE • EXAM PREPARATION</div>
                        <h2 style="margin-top: 20px;">Exam-Day Strategy &amp; Execution</h2>
                        <p class="mini">Personalized execution protocol, readiness metrics, and mental preparation for test day.</p>
                        <div style="display: flex; gap: 10px; margin-top: 14px; flex-wrap: wrap;">
                            <a class="btn primary" href="#exam-readiness">Exam Readiness Meter ↗</a>
                            <a class="btn" href="#rise-card">RISE Card Generator ↗</a>
                            <a class="btn text" href="#support">Exam Pressure Support ↗</a>
                        </div>
                    </section>
                </div>
            </div>

            <!-- 5. PLAN & REVISE SCREEN (REFOCUS Hub) -->
            <div class="cnm-content-page" id="page-plan">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REFOCUS</div>
                        <h1>A plan that fits your week.</h1>
                        <p>Make room for learning—and for the rest of your day.</p>
                    </div>
                    <div class="date">
                        <button type="button" class="btn primary" data-action="adjust">+ Adjust today</button>
                    </div>
                </div>

                <div class="tabs">
                    <button type="button" class="active" onclick="window.cnmNavigateTo('plan')">Today</button>
                    <button type="button" onclick="window.cnmNavigateTo('power-planner')">Weekly Power Planner</button>
                    <button type="button" onclick="window.cnmNavigateTo('journey')">Learning Ledger</button>
                    <button type="button" onclick="window.cnmNavigateTo('refocus-rank-snapshot')">Rank Snapshot</button>
                    <button type="button" onclick="window.cnmNavigateTo('revision')">Review Queue (<?php echo count($dto->dueReviewItems); ?>)</button>
                </div>

                <div class="grid">
                    <div class="card">
                        <div class="section-head">
                            <h2>Today's Execution Queue</h2>
                            <span class="tag"><?php echo count($dto->todayPlannedTasks); ?> tasks</span>
                        </div>
                        <?php if (!empty($dto->todayPlannedTasks)): ?>
                            <?php foreach ($dto->todayPlannedTasks as $t): ?>
                                <div class="task">
                                    <span class="check <?php echo !empty($t['done']) ? 'done' : ''; ?>"><?php echo !empty($t['done']) ? '✓' : ''; ?></span>
                                    <div class="detail">
                                        <strong><?php echo esc_html($t['title']); ?></strong>
                                        <small><?php echo esc_html($t['sub'] ?? ''); ?></small>
                                    </div>
                                    <span class="task-time"><?php echo esc_html($t['time'] ?? '25 min'); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="mini">No tasks scheduled for today.</p>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <div class="eyebrow">REVIEW QUEUE</div>
                        <h2 style="margin-top: 16px;">Due for review</h2>
                        <p class="mini"><?php echo count($dto->dueReviewItems); ?> items due today or overdue.</p>
                        <a class="btn primary" href="#revision">Open Review Queue →</a>
                    </div>
                </div>

                <!-- Navigation destinations into existing planner and Learning Ledger -->
                <div class="grid" style="margin-top: 24px;">
                    <div class="card" style="display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div class="eyebrow">REFOCUS · FULL SCHEDULE</div>
                            <h3 style="font-size: 18px; margin: 8px 0;">Weekly Power Planner</h3>
                            <p class="mini">Access your 7-day focus block matrix, schedule revision sessions, and align weak node recovery.</p>
                        </div>
                        <button type="button" class="btn primary" onclick="window.cnmNavigateTo('power-planner')" style="margin-top: 14px; width: 100%;">
                            Open Weekly Power Planner →
                        </button>
                    </div>

                    <div class="card" style="display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div class="eyebrow">INTELLIGENCE LEDGER</div>
                            <h3 style="font-size: 18px; margin: 8px 0;">Learning Ledger</h3>
                            <p class="mini">Review your complete mastery logs, study streaks, concept history, and recall milestones across weeks.</p>
                        </div>
                        <button type="button" class="btn" onclick="window.cnmNavigateTo('journey')" style="margin-top: 14px; width: 100%;">
                            Open Learning Ledger →
                        </button>
                    </div>
                </div>
            </div>

            <!-- 6. PROGRESS SCREEN -->
            <div class="cnm-content-page" id="page-progress">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">YOUR LEARNING, IN CONTEXT</div>
                        <h1>Progress you can understand.</h1>
                        <p>A weekly view of what happened—and where to go next.</p>
                    </div>
                </div>

                <div class="tabs">
                    <button type="button" class="active" onclick="window.cnmNavigateTo('progress')">Overview</button>
                    <button type="button" onclick="window.cnmNavigateTo('journey')">Learning Ledger</button>
                    <button type="button" onclick="window.cnmNavigateTo('exam-readiness')">Exam Readiness (RISE)</button>
                    <button type="button" onclick="window.cnmNavigateTo('progress-radar')">Progress Radar (REWIRE)</button>
                    <button type="button" onclick="window.cnmNavigateTo('weakness-radar')">Weakness Radar</button>
                </div>

                <div class="stats">
                    <div class="card">
                        <div class="mini">Active study days</div>
                        <div class="metric"><?php echo (int)$dto->activeStudyDays; ?></div>
                        <div class="mini">Recorded study activity</div>
                    </div>
                    <div class="card">
                        <div class="mini">Tests completed</div>
                        <div class="metric"><?php echo (int)$dto->testsCount; ?></div>
                        <div class="mini">Verified attempts</div>
                    </div>
                    <div class="card">
                        <div class="mini">Revision items</div>
                        <div class="metric"><?php echo count($dto->dueReviewItems); ?></div>
                        <div class="mini">Due in review queue</div>
                    </div>
                </div>
            </div>

            <!-- 7. SUPPORT SCREEN (REWIRE + RISE Hub) -->
            <div class="cnm-content-page" id="page-support">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">REWIRE + RISE</div>
                        <h1>What would help right now?</h1>
                        <p>Choose what you need. These tools are optional, and private reflection stays private.</p>
                    </div>
                </div>

                <div class="support-grid">
                    <div class="card support-card">
                        <div class="support-number">01 · REWIRE</div>
                        <h2>Getting started feels difficult</h2>
                        <p>When starting feels heavy or energy is low, choose a low-friction action.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                            <button type="button" class="btn text" data-action="adjust">Make today lighter →</button>
                            <a class="btn text" href="#emergency-mode">Emergency Mode ↗</a>
                            <a class="btn text" href="#power-zone">Power Zone ↗</a>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">02 · REWIRE</div>
                        <h2>Something keeps getting in the way</h2>
                        <p>Identify recurring study friction, unhelpful habits, or mindset blocks.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                            <button type="button" class="btn text" data-action="barrier">Explore barrier →</button>
                            <a class="btn text" href="#bug-tracker">Bug Tracker ↗</a>
                            <a class="btn text" href="#identity-audit">Identity Audit ↗</a>
                            <a class="btn text" href="#operator-profile">Operator Profile ↗</a>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">03 · REWIRE &amp; RISE</div>
                        <h2>I need a moment to reset</h2>
                        <p>Take a quiet pause, decompress, or clear mental clutter before continuing.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                            <button type="button" class="btn text" data-action="reset">Take a pause →</button>
                            <a class="btn text" href="#reset-engine">Reset Engine ↗</a>
                            <a class="btn text" href="#brain-dump">Brain Dump ↗</a>
                            <a class="btn text" href="#win-vault">Win Vault ↗</a>
                        </div>
                    </div>
                    <div class="card support-card">
                        <div class="support-number">04 · RISE</div>
                        <h2>Managing exam pressure &amp; strategy</h2>
                        <p>Prepare for exam conditions, manage test anxiety, and build your execution protocol.</p>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px;">
                            <a class="btn text" href="#fear-deconstructor">Fear Deconstructor ↗</a>
                            <a class="btn text" href="#panic-detector">Panic Detector ↗</a>
                            <a class="btn text" href="#rise-card">RISE Card ↗</a>
                            <a class="btn text" href="#exam-readiness">Exam Readiness ↗</a>
                        </div>
                    </div>
                </div>

                <div class="notice" style="margin-top: 24px;">
                    Your personal reflections aren’t included in the parent academic view. You decide whether to share a specific concern with your mentor.
                </div>
            </div>

            <!-- 8. DOUBTS SCREEN -->
            <div class="cnm-content-page" id="page-doubts">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">YOUR QUESTIONS MATTER</div>
                        <h1>Clarity starts with a question.</h1>
                        <p>Faculty answers with full academic context from your active courses.</p>
                    </div>
                    <div class="cnm-title-action">
                        <button type="button" class="btn primary" id="btnOpenAskDoubt" data-action="ask">+ Ask a question</button>
                    </div>
                </div>

                <div class="card" id="myDoubtsCard">
                    <div class="section-head">
                        <h2>Your doubts</h2>
                        <span class="tag gold" id="doubtsHeaderBadge">Academic Support</span>
                    </div>
                    <div id="doubtsListContainer">
                        <div class="empty" style="padding: 40px 20px; text-align: center;">
                            <div class="eyebrow">A CLEAR START</div>
                            <h2>No open questions.</h2>
                            <p>When something is unclear, ask from the lesson or question you’re working on so faculty has full context.</p>
                            <button type="button" class="btn primary" data-action="ask" style="margin-top: 10px;">+ Ask a question now</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 9. PROGRAMS SCREEN (5 Canonical Programs) -->
            <div class="cnm-content-page" id="page-programs">
                <div class="title-row">
                    <div>
                        <div class="eyebrow">FIVE PROGRAMS. ONE WORKSPACE.</div>
                        <h1>Your CNM programs.</h1>
                        <p>Each program has a distinct job. Your learning stays connected.</p>
                    </div>
                </div>

                <div style="display: flex; flex-direction: column; gap: 16px;">
                    <!-- RECONNECT -->
                    <div class="card program-card" style="padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <strong style="font-size: 18px; color: var(--text);">RECONNECT</strong>
                                <p style="margin: 4px 0 0; color: var(--muted); font-size: 13px;">Understand concepts through structured lectures and interactive checkpoints.</p>
                            </div>
                            <div>
                                <?php echo !empty($dto->entitledPrograms['reconnect']) ? '<span class="tag">Active</span>' : '<span class="tag gold">Restricted</span>'; ?>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; margin-top: 12px;">
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Theory Lectures</strong>
                                    <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                        <a class="btn text" href="/dashboard/courses" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Syllabus-aligned video lessons and theory explanations.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Checkpoints &amp; Notes</strong>
                                    <?php if (!empty($dto->entitledPrograms['reconnect'])): ?>
                                        <a class="btn text" href="/dashboard/courses" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Interactive checkpoint questions and personal notes during playback.</span>
                            </div>
                        </div>
                    </div>

                    <!-- REINFORCE -->
                    <div class="card program-card" style="padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <strong style="font-size: 18px; color: var(--text);">REINFORCE</strong>
                                <p style="margin: 4px 0 0; color: var(--muted); font-size: 13px;">Practise independently, analyse errors, and learn from mistakes.</p>
                            </div>
                            <div>
                                <?php echo !empty($dto->entitledPrograms['reinforce']) ? '<span class="tag">Active</span>' : '<span class="tag gold">Restricted</span>'; ?>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; margin-top: 12px;">
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Practice &amp; Diagnostic Tests</strong>
                                    <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                        <a class="btn text" href="#practice" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Independent problem solving and test score tracking.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Mistake Revision Queue</strong>
                                    <?php if (!empty($dto->entitledPrograms['reinforce'])): ?>
                                        <a class="btn text" href="#revision" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Spaced recall schedule for questions missed during practice.</span>
                            </div>
                        </div>
                    </div>

                    <!-- REFOCUS -->
                    <div class="card program-card" style="padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <strong style="font-size: 18px; color: var(--text);">REFOCUS</strong>
                                <p style="margin: 4px 0 0; color: var(--muted); font-size: 13px;">Plan, execute study sessions, and revisit what matters.</p>
                            </div>
                            <div>
                                <?php echo !empty($dto->entitledPrograms['refocus']) ? '<span class="tag">Active</span>' : '<span class="tag gold">Restricted</span>'; ?>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; margin-top: 12px;">
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Weekly Power Planner</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#power-planner" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Structured time blocks and weekly study pacing.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">90-Day Blueprint</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#blueprint" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Longitudinal exam roadmap and milestone tracking.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Daily Missions</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#daily-missions" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Focused daily high-impact study objectives.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Mock Autopsy</strong>
                                    <?php if (!empty($dto->entitledPrograms['refocus'])): ?>
                                        <a class="btn text" href="#autopsy" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Systematic post-mock test review and gap classification.</span>
                            </div>
                        </div>
                    </div>

                    <!-- REWIRE -->
                    <div class="card program-card" style="padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <strong style="font-size: 18px; color: var(--text);">REWIRE</strong>
                                <p style="margin: 4px 0 0; color: var(--muted); font-size: 13px;">Overcome recurring barriers to studying and build sustainable mental momentum.</p>
                            </div>
                            <div>
                                <?php echo !empty($dto->entitledPrograms['rewire']) ? '<span class="tag">Active</span>' : '<span class="tag gold">Restricted</span>'; ?>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; margin-top: 12px;">
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Bug Tracker</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#bug-tracker" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Log errors, identify root causes, and prevent recurrence.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Reset Engine</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#reset-engine" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Quiet recovery protocols and breathing pauses when overwhelmed.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Emergency Mode</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#emergency-mode" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Minimum viable study day to protect momentum when energy is low.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Power Zone</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#power-zone" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Structured 90-minute deep work command center.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Identity Audit</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#identity-audit" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Examine and rewrite limiting beliefs quietly controlling performance.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Operator Profile</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#operator-profile" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Evidence-based study style and behavioral archetype.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Progress Radar</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#progress-radar" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Longitudinal multi-axial consistency and growth intelligence.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Mission Launch</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#mission-launch" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Daily behavioral launch and mission slot setup.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Victory / Win Vault</strong>
                                    <?php if (!empty($dto->entitledPrograms['rewire'])): ?>
                                        <a class="btn text" href="#win-vault" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Evidence bank of milestone breakthroughs and achievements.</span>
                            </div>
                        </div>
                    </div>

                    <!-- RISE -->
                    <div class="card program-card" style="padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 12px;">
                            <div>
                                <strong style="font-size: 18px; color: var(--text);">RISE</strong>
                                <p style="margin: 4px 0 0; color: var(--muted); font-size: 13px;">Prepare, rehearse, and build calm execution under exam pressure.</p>
                            </div>
                            <div>
                                <?php echo !empty($dto->entitledPrograms['rise']) ? '<span class="tag">Active</span>' : '<span class="tag gold">Restricted</span>'; ?>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 10px; margin-top: 12px;">
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Exam Readiness Meter</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#exam-readiness" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Track syllabus coverage, accuracy, and subject readiness score.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">RISE Card Generator</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#rise-card" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Personal pocket exam-day operating system and anchor protocol.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Brain Dump</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#brain-dump" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Cognitive offload and active recall reflection workspace.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Fear Deconstructor</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#fear-deconstructor" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Deconstruct exam fears into actionable counter-protocols.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Panic Trigger Detector</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#panic-detector" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Identify exam panic triggers and specific in-test resets.</span>
                            </div>
                            <div style="padding: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 6px;">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <strong style="font-size: 13px;">Daily Preparation Checklist</strong>
                                    <?php if (!empty($dto->entitledPrograms['rise'])): ?>
                                        <a class="btn text" href="#rise" style="font-size: 11px;">Open ↗</a>
                                    <?php else: ?><span class="mini" style="color: var(--muted);">Locked</span><?php endif; ?>
                                </div>
                                <span class="mini" style="display: block; color: var(--muted); margin-top: 4px;">Optional morning, study, and evening routines for exam readiness.</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="section-note" style="margin-top: 16px;">
                    <?php echo (int)($dto->entitledCount ?? 5); ?> of 5 canonical programs active for this student account.
                </div>
            </div>

            <h1 class="cnm-title-dashboard" id="pageTitle">Dashboard</h1>

            <!-- Dashboard Page View -->
            <div class="cnm-content-page" id="page-dashboard">
                <div class="cnm-cards-grid">
                    
                    <!-- Section A. Command Center Header & Core Snapshot -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%; flex-wrap: wrap; gap: 12px;">
                            <div>
                                <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 4px; flex-wrap: wrap;">
                                    <h2 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome back, <?php echo esc_html($dto->userName); ?></h2>
                                    <?php
                                    $sysStatus = $dto->system_status ?? 'DATA COLLECTION';
                                    $statusStyle = 'background: rgba(148, 163, 184, 0.1); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.3);';
                                    if ($sysStatus === 'ON TRACK') {
                                        $statusStyle = 'background: rgba(52, 211, 153, 0.15); color: #34d399; border: 1px solid rgba(52, 211, 153, 0.4);';
                                    } elseif ($sysStatus === 'ATTENTION REQUIRED') {
                                        $statusStyle = 'background: rgba(245, 158, 11, 0.15); color: #f59e0b; border: 1px solid rgba(245, 158, 11, 0.4);';
                                    } elseif ($sysStatus === 'RECOVERY REQUIRED') {
                                        $statusStyle = 'background: rgba(239, 68, 68, 0.15); color: #ef4444; border: 1px solid rgba(239, 68, 68, 0.4);';
                                    }
                                    ?>
                                    <span style="padding: 4px 10px; border-radius: 4px; font-size: 11px; font-weight: 700; text-transform: uppercase; <?php echo $statusStyle; ?>">
                                        ● SYSTEM STATUS: <?php echo esc_html($sysStatus); ?>
                                    </span>
                                </div>
                                <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: 4px;"><?php echo esc_html($dto->userRoleLabel); ?></span>
                            </div>
                        </div>

                        <!-- Core Performance Snapshot -->
                        <div style="margin-top: 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; width: 100%;">
                            <!-- Exam Readiness -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Exam Readiness</span>
                                <?php
                                    global $wpdb;
                                    $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $dto->studentId));
                                    if ($realTestsCount === 0) {
                                        $realTestsCount = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}cnm_exam_readiness WHERE student_id = %d", $dto->studentId));
                                    }
                                    $isReadinessUnlocked = !empty($dto->readiness_unlocked) || !empty($dto->isReadinessCalculated) || $realTestsCount >= 3;
                                    $scoreVal = (int)($dto->readiness_score ?? ($dto->readinessScore ?? 0));
                                ?>
                                <?php if ($isReadinessUnlocked && $scoreVal > 0): ?>
                                    <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $scoreVal; ?>%</span>
                                    <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo esc_html($dto->readiness_tier ?? 'Target Track'); ?> (<?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged)</span>
                                <?php elseif ($realTestsCount > 0): ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--primary-gold); margin: 4px 0;">Baseline Established</span>
                                    <span style="font-size: 11px; color: var(--text-muted);"><?php echo $realTestsCount; ?> Test<?php echo $realTestsCount > 1 ? 's' : ''; ?> Logged • Complete <?php echo max(1, 3 - $realTestsCount); ?> more test<?php echo (3 - $realTestsCount) > 1 ? 's' : ''; ?> to unlock score</span>
                                <?php else: ?>
                                    <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 4px 0;">Collecting Data</span>
                                    <span style="font-size: 11px; color: var(--text-muted);">Log your first test result to establish your baseline</span>
                                <?php endif; ?>
                            </div>

                            <!-- Rank / Trajectory -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Rank Snapshot</span>
                                <?php if (!empty($dto->predicted_rank_unlocked) && !empty($dto->current_band)): ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-primary); margin: 4px 0;"><?php echo esc_html($dto->current_band); ?></span>
                                <span style="font-size: 11px; color: var(--primary-gold); font-weight: 600;"><?php echo esc_html($dto->predicted_rank_trajectory); ?></span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Prediction Locked</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Complete diagnostic sessions</span>
                                <?php endif; ?>
                            </div>

                            <!-- Execution Rate -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Execution Rate</span>
                                <?php
                                $execRate = (int) ($dto->consistencyRate ?? 0);
                                $hasExecution = ($execRate > 0 || (int)$dto->focusCount > 0 || (int)$dto->missionsCount > 0);
                                if ($hasExecution):
                                    $rateVal = $execRate > 0 ? $execRate : min(100, (int)((($dto->focusCount ?? 0) * 25) + (($dto->missionsCount ?? 0) * 15)));
                                ?>
                                <span class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 28px; margin: 0;"><?php echo $rateVal; ?>%</span>
                                <span style="font-size: 11px; color: var(--primary-emerald); font-weight: 600;"><?php echo (int)$dto->focusCount; ?> Focus Sessions | <?php echo (int)$dto->missionsCount; ?> Missions</span>
                                <?php else: ?>
                                <span style="font-size: 18px; font-weight: 700; color: var(--text-secondary); margin: 6px 0;">Execution Data Collecting</span>
                                <span style="font-size: 11px; color: var(--text-muted);"><?php echo (int)($dto->missions_count ?? 0); ?> Missions logged</span>
                                <?php endif; ?>
                            </div>

                            <!-- Consecutive Streak -->
                            <div style="padding: 16px; background: rgba(255, 255, 255, 0.015); border: 1px solid var(--border-color); border-radius: 8px; display: flex; flex-direction: column; gap: 4px;">
                                <span class="cnm-label-small">Study Streak</span>
                                <span class="cnm-stat-number" style="font-size: 28px; margin: 0; color: var(--primary-gold);"><?php echo (int)($dto->streakCount); ?> Days</span>
                                <span style="font-size: 11px; color: var(--text-muted);">Consecutive Active Study Days</span>
                            </div>
                        </div>

                        <!-- CNM Mentor / Next Best Action -->
                        <div id="dashboardMentorCard" style="margin-top: 16px; padding: 16px; border: 1px solid rgba(212, 175, 55, 0.4); background: linear-gradient(135deg, rgba(212, 175, 55, 0.05) 0%, rgba(139, 92, 246, 0.05) 100%); border-radius: var(--card-radius);">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;">
                                <div style="flex: 1; min-width: 280px;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 6px;">
                                        <span style="font-size: 16px;">💡</span>
                                        <span class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700; font-size: 11px; letter-spacing: 0.5px;">CNM MENTOR — YOUR NEXT BEST ACTION</span>
                                    </div>
                                    <h3 id="mentorActionTitle" style="margin: 0 0 4px 0; font-size: 18px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->next_best_action['action_title'] ?? 'Complete System Setup'); ?></h3>
                                    <p id="mentorActionReason" style="margin: 0 0 10px 0; font-size: 13px; color: var(--text-secondary); line-height: 1.4;"><?php echo esc_html($dto->next_best_action['reason'] ?? 'Initial telemetry is being gathered to calibrate your study plan.'); ?></p>
                                    <div style="display: flex; align-items: center; gap: 8px; font-size: 11px; color: var(--text-muted);">
                                        <span id="mentorActionSignal" style="padding: 2px 8px; background: rgba(255,255,255,0.05); border-radius: 4px; border: 1px solid rgba(255,255,255,0.1);">Signal: <?php echo esc_html($dto->next_best_action['supporting_signal'] ?? 'Telemetry Active'); ?></span>
                                        <?php if (!empty($dto->next_best_action['evidence_tool'])): ?>
                                        <span id="mentorActionTool" style="padding: 2px 8px; background: rgba(139, 92, 246, 0.15); color: #a78bfa; border-radius: 4px; border: 1px solid rgba(139, 92, 246, 0.3); text-transform: uppercase; font-weight: 700;">Tool: <?php echo esc_html($dto->next_best_action['evidence_tool']); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div style="display: flex; align-items: center; align-self: center;">
                                    <a id="mentorActionLink" href="<?php echo esc_url($dto->next_best_action['action_url'] ?? '#'); ?>" class="cnm-btn-theme-gold" style="display: inline-block; padding: 8px 16px; font-size: 12px; text-decoration: none; border-radius: 6px; font-weight: 700; white-space: nowrap;"><?php echo esc_html($dto->next_best_action['action_label'] ?? 'Take Action'); ?></a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section A2. Student Onboarding & Activation Checklist -->
                    <?php echo cnm_view('dashboard/onboarding-checklist-card', ['dto' => $dto]); ?>

                    <!-- Section A3. Upcoming Live Sessions & Masterclasses Widget -->
                    <div id="dashboardLiveSessionsWidget" class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; border: 1px solid rgba(59, 130, 246, 0.3); background: linear-gradient(135deg, rgba(30, 58, 138, 0.1) 0%, rgba(15, 23, 42, 0.4) 100%);">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span style="font-size: 18px;">📡</span>
                                <h3 class="cnm-title-section" style="margin: 0; font-size: 15px; color: #60a5fa;">Upcoming Live Sessions & Webinars</h3>
                            </div>
                            <a href="<?php echo esc_url(site_url('/dashboard/live-sessions')); ?>" style="font-size: 12px; color: var(--primary-gold, #f59e0b); text-decoration: none; font-weight: 700;">
                                View All Sessions →
                            </a>
                        </div>
                        <div id="overviewLiveSessionSummary" style="font-size: 12px; color: #94a3b8;">
                            Check upcoming cohort webinars, live doubt workshops, and interactive mentoring check-ins.
                        </div>
                    </div>

                    <?php if ($showRise): ?>
                    <!-- Section B. Predicted Rank Card -->
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->predictedRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">Keep building data to unlock your predicted rank</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 7 tests, 10 focus sessions, and 14 active study days first.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 7 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 7 ? '✓' : '○'; ?> 7 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/7</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 10 ? '✓' : '○'; ?> 10 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 14 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 14 ? '✓' : '○'; ?> 14 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/14</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Predicted Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Current Band</span>
                                <p class="cnm-text-body cnm-gold-purple-gradient" style="font-size: 18px; font-weight: 700; margin-top: 4px;"><?php echo esc_html($dto->currentBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Confidence</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankConfidence); ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Trajectory</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-top: 2px;"><?php echo esc_html($dto->predictedRankTrajectory); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section C. Potential Rank Card -->
                    <div class="cnm-card cnm-glass-card" style="position: relative; overflow: hidden;">
                        <?php if (!$dto->potentialRankUnlocked): ?>
                        <!-- Lock Overlay -->
                        <div style="position: absolute; inset: 0; background: rgba(10, 10, 15, 0.9); backdrop-filter: blur(4px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 24px; text-align: center; z-index: 10;">
                            <div style="width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.05); border: 1px solid rgba(255,255,255,0.1); margin-bottom: 12px; font-size: 16px;">
                                🔒
                            </div>
                            <h4 style="margin: 0; font-size: 15px; font-weight: 700; color: var(--text-primary);">A little more data is needed</h4>
                            <p style="margin: 6px 0 16px 0; font-size: 12px; color: var(--text-secondary); max-width: 240px; line-height: 1.4;">Complete 10 tests, 20 focus sessions, and 21 active study days to unlock.</p>
                            <div style="width: 100%; max-width: 220px; display: flex; flex-direction: column; gap: 6px; text-align: left; font-size: 11px;">
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->testsCount >= 10 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->testsCount >= 10 ? '✓' : '○'; ?> 10 Test Attempts</span>
                                    <span><?php echo esc_html($dto->testsCount); ?>/10</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->focusCount >= 20 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->focusCount >= 20 ? '✓' : '○'; ?> 20 Focus Sessions</span>
                                    <span><?php echo esc_html($dto->focusCount); ?>/20</span>
                                </div>
                                <div style="display: flex; justify-content: space-between; color: <?php echo $dto->activeStudyDays >= 21 ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                    <span><?php echo $dto->activeStudyDays >= 21 ? '✓' : '○'; ?> 21 Active Study Days</span>
                                    <span><?php echo esc_html($dto->activeStudyDays); ?>/21</span>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Potential Rank</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 16px;">
                            <div>
                                <span class="cnm-label-small">Potential Band</span>
                                <p class="cnm-text-body" style="font-size: 18px; font-weight: 700; color: var(--primary-emerald); margin-top: 4px;"><?php echo esc_html($dto->potentialBand); ?></p>
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <div>
                                    <span class="cnm-label-small">Potential Upgrade</span>
                                    <p class="cnm-text-body" style="font-weight: 700; color: var(--primary-gold); margin-top: 2px;"><?php echo esc_html($dto->potentialUpgrade); ?></p>
                                </div>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 4px;">
                                <span class="cnm-label-small">Biggest Unlock Factor</span>
                                <p class="cnm-text-body" style="margin-top: 4px; font-size: 13px; font-style: italic; line-height: 1.5; color: var(--text-secondary);"><?php echo esc_html($dto->biggestUnlockFactor); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Study Streak Card -->
                    <div class="cnm-card cnm-glass-card" style="border: 1px solid rgba(212, 175, 55, 0.2); background: linear-gradient(145deg, rgba(212, 175, 55, 0.05), transparent);">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Study Streak</h3>
                            <span class="cnm-label-small cnm-badge-gold"><?php echo esc_html($dto->freezeCardsLeft); ?> Freezes Left</span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 24px; padding: 8px 0;">
                            <div style="font-size: 48px; font-weight: 800; font-family: 'Outfit'; color: var(--primary-gold);"><?php echo esc_html($dto->streakCount); ?></div>
                            <div>
                                <p class="cnm-text-body" style="font-weight: 700; color: var(--text-primary); margin-bottom: 4px;">Days in a row</p>
                                <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0;">Keep studying every day to protect your streak.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Brain Dump Preview Card -->
                    <div class="cnm-card cnm-glass-card">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Brain Dump</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <div>
                                <span class="cnm-label-small">Last Reflection</span>
                                <?php 
                                    $latestDump = !empty($dto->recentBrainDumps) ? $dto->recentBrainDumps[0] : null;
                                    $latestDumpText = $latestDump ? esc_html($latestDump['reflection_text']) : 'No reflection written yet.';
                                    $latestDumpStress = $latestDump ? esc_html($latestDump['stress_level']) : 'N/A';
                                ?>
                                <p class="cnm-text-body" style="font-size: 14px; margin-top: 4px; line-height: 1.5; color: var(--text-secondary);">"<?php echo $latestDumpText; ?>"</p>
                            </div>
                            <div style="border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px; display: flex; justify-content: space-between;">
                                <div>
                                    <span class="cnm-label-small">Stress level</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: var(--primary-purple); margin-top: 2px;"><?php echo $latestDumpStress; ?></p>
                                </div>
                                <div style="text-align: right;">
                                    <span class="cnm-label-small">Mental Health</span>
                                    <p class="cnm-text-body" style="font-weight: 600; color: <?php echo $latestDump ? (($latestDumpStress === 'High') ? 'var(--color-danger)' : 'var(--primary-emerald)') : 'var(--text-muted)'; ?>; margin-top: 2px;"><?php echo $latestDump ? (($latestDumpStress === 'High') ? 'Stressed' : 'Healthy') : 'N/A'; ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section D. Today's Actions / Daily Missions -->
                    <div id="dashboardTodaysActionsCard" class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <?php
                            $realMissions = $dto->dailyMissions ?? [];
                            $hasRealMissions = !empty($realMissions);
                            $completedCount = 0;
                            $inProgressCount = 0;
                            $pendingCount = 0;

                            if ($hasRealMissions) {
                                foreach ($realMissions as $m) {
                                    $st = strtolower($m['mission_status'] ?? '');
                                    $isDone = !empty($m['is_completed']) || $st === 'completed';
                                    if ($isDone) {
                                        $completedCount++;
                                    } elseif ($st === 'in progress' || $st === 'started') {
                                        $inProgressCount++;
                                    } else {
                                        $pendingCount++;
                                    }
                                }
                            }
                        ?>
                        <div class="cnm-card-header" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Today's Actions</h3>
                                <p id="todaysActionsSummaryText" style="font-size: 11px; color: var(--text-muted); margin: 2px 0 0 0; <?php echo $hasRealMissions ? '' : 'display:none;'; ?>">
                                    <?php echo sprintf("%d Mission(s) Today • %d Completed • %d In Progress • %d Pending", count($realMissions), $completedCount, $inProgressCount, $pendingCount); ?>
                                </p>
                            </div>
                            <span id="todaysActionsBadge" class="cnm-label-small cnm-badge-gold" style="padding: 4px 10px; border-radius: var(--button-radius);">
                                <?php echo $hasRealMissions ? sprintf("%d Today's Missions", count($realMissions)) : "No Mission Planned"; ?>
                            </span>
                        </div>

                        <div id="todaysActionsList" style="display: flex; flex-direction: column; gap: 12px; margin-top: 14px; width: 100%;">
                            <?php if ($hasRealMissions): ?>
                                <?php foreach ($realMissions as $mission): ?>
                                    <?php
                                        $mStatus = $mission['mission_status'] ?? 'Pending';
                                        $mStatusLower = strtolower($mStatus);
                                        $isCompleted = !empty($mission['is_completed']) || $mStatusLower === 'completed';
                                        $isInProgress = !$isCompleted && ($mStatusLower === 'in progress' || $mStatusLower === 'started');

                                        $icon = $isCompleted ? '✓' : ($isInProgress ? '→' : '○');
                                        $statusLabel = $isCompleted ? 'COMPLETED' : ($isInProgress ? 'IN PROGRESS' : 'PENDING');
                                        $statusBg = $isCompleted ? 'rgba(16, 185, 129, 0.1)' : ($isInProgress ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                        $statusColor = $isCompleted ? 'var(--primary-emerald)' : ($isInProgress ? 'var(--primary-gold)' : 'var(--text-muted)');
                                        $borderAccent = $isCompleted ? 'rgba(16, 185, 129, 0.25)' : ($isInProgress ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                        $subjName = $mission['subject'] ?? ($mission['mission_category'] ?? 'General');
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div style="display: flex; align-items: center; gap: 14px;">
                                            <span style="font-size: 16px; font-weight: 800; color: <?php echo $statusColor; ?>; width: 20px; text-align: center;"><?php echo $icon; ?></span>
                                            <div>
                                                <p class="cnm-text-body" style="font-weight: 700; font-size: 14.5px; margin: 0; <?php echo $isCompleted ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);'; ?>"><?php echo esc_html($mission['mission_title'] ?? $mission['title'] ?? 'Planned Study Mission'); ?></p>
                                                <p class="cnm-label-small" style="font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html($subjName); ?><?php echo !empty($mission['description']) ? ' · ' . esc_html($mission['description']) : ''; ?></p>
                                            </div>
                                        </div>
                                        <div style="text-align: right;">
                                            <span class="cnm-label-small" style="color: <?php echo $statusColor; ?>; font-weight: 800; background: <?php echo $statusBg; ?>; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;"><?php echo $statusLabel; ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div style="padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);">
                                    <div style="font-size: 24px; margin-bottom: 8px;">📌</div>
                                    <p class="cnm-text-body" style="color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;">No mission has been planned for today yet.</p>
                                    <p class="cnm-label-small" style="max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.</p>
                                    <span class="cnm-label-small" style="color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;">STATUS: WAITING FOR TODAY'S MISSION</span>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section E. Weakness Radar Map -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Weakness Radar</h3>
                            <span class="cnm-label-small cnm-badge-purple" style="padding: 4px 10px; border-radius: var(--button-radius); background: rgba(139, 92, 246, 0.15); border: 1px solid rgba(139, 92, 246, 0.3); color: var(--primary-purple);">FEATURE COMING SOON</span>
                        </div>
                        <div style="padding: 32px; text-align: center; border: 1px dashed rgba(139, 92, 246, 0.3); border-radius: var(--card-radius); background: rgba(139, 92, 246, 0.02); margin-top: 8px;">
                            <div style="font-size: 28px; margin-bottom: 8px;">📡</div>
                            <p class="cnm-text-body" style="color: var(--primary-purple); font-weight: 700; font-size: 15px; margin-bottom: 6px; letter-spacing: 0.5px;">FEATURE COMING SOON</p>
                            <p class="cnm-label-small" style="max-width: 480px; margin: 0 auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;">The Weakness Radar will identify recurring subject and chapter-level weakness patterns from your diagnostic activity.</p>
                            <div style="margin-top: 14px;">
                                <span class="cnm-label-small" style="background: rgba(255, 255, 255, 0.05); border: 1px solid var(--border-color); padding: 4px 12px; border-radius: 99px; color: var(--text-muted);">COMING SOON</span>
                            </div>
                        </div>
                    </div>



                    <!-- Section G. System Command Progress (REFOCUS + REWIRE + RISE) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Cross-Module System Telemetry</h3>
                        </div>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-top: 16px;">
                            
                            <!-- REFOCUS Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(212, 175, 55, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🎯</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-gold); letter-spacing: 0.5px; text-transform: uppercase;">REFOCUS EXECUTION</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Rank Trajectory:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo esc_html($dto->predictedRankTrajectory ?? 'Stable'); ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Focus Sessions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Completed</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Daily Missions:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->missionsCount ?? 0); ?> Logged</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Win Vault Total:</span>
                                        <span style="font-weight: 700; color: var(--primary-gold);"><?php echo (int)($dto->totalWinsCount ?? 0); ?> Wins (<?php echo (int)($dto->totalXpSum ?? 0); ?> XP)</span>
                                    </div>
                                </div>
                            </div>

                            <!-- REWIRE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(139, 92, 246, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">🧠</span>
                                    <span style="font-weight: 700; font-size: 13px; color: #a78bfa; letter-spacing: 0.5px; text-transform: uppercase;">REWIRE DIAGNOSTICS</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Cognitive Bugs:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->cognitiveBugsCount === null) {
                                                echo ($dto->availability['cognitive_bugs'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->cognitiveBugsCount . ' Logged';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Power Zone:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php echo (int)($dto->focusCount ?? 0); ?> Sessions</span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Recovery Status:</span>
                                        <span style="font-weight: 700; color: var(--primary-emerald);"><?php echo esc_html($dto->systemHealthStatus ?? 'STABLE'); ?></span>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 2px;">
                                        <span style="color: var(--text-secondary); font-size: 11px;">Identity Audit:</span>
                                        <span style="font-size: 11px; font-style: italic; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"><?php echo esc_html($dto->identityStatement ?? 'Initial Assessment Pending'); ?></span>
                                    </div>
                                </div>
                            </div>

                            <!-- RISE Progress Card -->
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid rgba(52, 211, 153, 0.2); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 12px;">
                                    <span style="font-size: 14px;">⚡</span>
                                    <span style="font-weight: 700; font-size: 13px; color: var(--primary-emerald); letter-spacing: 0.5px; text-transform: uppercase;">RISE PERFORMANCE</span>
                                </div>
                                <div style="display: flex; flex-direction: column; gap: 8px; font-size: 13px;">
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Exam Readiness:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->readinessScore === null) {
                                                echo ($dto->availability['readiness_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->readinessScore . '% (' . esc_html($dto->readiness_tier ?? 'Building') . ')';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Panic Score:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->panicScore === null) {
                                                echo ($dto->availability['panic_score'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->panicScore . '/100';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; border-bottom: 1px dashed rgba(255,255,255,0.05); padding-bottom: 6px;">
                                        <span style="color: var(--text-secondary);">Active Fears:</span>
                                        <span style="font-weight: 700; color: var(--text-primary);"><?php 
                                            if ($dto->fearCount === null) {
                                                echo ($dto->availability['fear_count'] ?? '') === 'redacted' ? 'Private' : 'Unavailable';
                                            } else {
                                                echo (int)$dto->fearCount . ' Deconstructed';
                                            }
                                        ?></span>
                                    </div>
                                    <div style="display: flex; justify-content: space-between;">
                                        <span style="color: var(--text-secondary);">Brain Dump Stress:</span>
                                        <span style="font-weight: 700; color: var(--primary-purple);"><?php echo esc_html($dto->stressLevel ?? 'Medium'); ?></span>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                    <?php endif; ?>

                    <?php if (!$showRise): ?>
                    <!-- Welcome Box for REWIRE/REFOCUS only students -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; padding: 40px 28px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 16px; min-height: 250px;">
                        <span style="font-size: 48px;">🚀</span>
                        <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 0;">Welcome to CNM Student OS</h3>
                        <p class="cnm-text-body" style="color: var(--text-secondary); max-width: 500px; line-height: 1.6; margin: 0; font-size: 14px;">
                            Your learning profile is initialized. Use the sidebar to access your provisioned modules:
                            <?php 
                            $prods = [];
                            if ($showRewire) $prods[] = '<strong style="color: var(--primary-gold);">REWIRE</strong>';
                            if ($showRefocus) $prods[] = '<strong style="color: var(--primary-purple);">REFOCUS</strong>';
                            echo implode(' and ', $prods);
                            ?>.
                        </p>
                    </div>
                    <?php endif; ?>


                    <!-- Academic Progress & Course Lectures Card -->
                    <div class="cnm-card cnm-course-progress-card" id="cnm-student-course-progress-card" style="grid-column: span 2; width: 100%; background: var(--card-bg, #161c24); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: var(--card-radius, 10px); padding: 20px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px;">
                            <div style="display: flex; align-items: center; gap: 8px;">
                              <span style="font-size: 18px;">🎆</span>
                             <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #fff;">Academic Progress & Course Lectures</h3>
                        </div>
                        <span id="cnm-student-completed-lectures-badge" style="font-size: 12px; color: var(--primary-gold, #D6AF36); font-weight: 600;">
                            <?php echo (int)(($dto->courseProgress['completed_lectures_count'] ?? 0)); ?> Lectures Completed
                        </span>
                    </div>
                    <?php 
                    $rcL = $dto->courseProgress['recent_lesson'] ?? null;
                    if ($rcL): 
                    ?>
                    <div style="background: var(--sidebar-bg, #0f141a); border: 1px solid var(--border-color, rgba(255,255,255,0.08)); border-radius: 6px; padding: 12px 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div>
                           <div style="font-size: 11px; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.5px;">Recent Lesson</div>
                            <div id="cnm-student-recent-lesson-title" style="color: #fff; font-weight: 600; font-size: 13.5px;"><?php echo esc_html($rcL['title'] ??  'Lesson'); ?></div>
                            <div style="color: #64748b; font-size: 12px;"><?php echo esc_html($rcL['course_title'] ?? 'Course'); ?></div>
                        </div>
                        <a id="cnm-btn-resume-recent-lesson" href="<?php echo esc_url($rcL['player_url'] ?? site_url('/dashboard/courses/lesson/' . ($rcL['id'] ?? ''))); ?>" style="background: var(--primary-gold, #D6AF36); color: #000; text-decoration: none; padding: 7px 16px; border-radius: 4px; font-size: 12.5px; font-weight: 700;">
                            Resume &rarr;
                        </a>
                    </div>
                    <?php else: ?>
                    <div style="color: #94a3b8; font-size: 13px;">No recent lesson in progress. Explore syllabus to begin.</div>
                   <?php endif; ?>
                    </div>


                  <!-- Journey Timeline Widget -->
                  <div style="grid-column: span 2; width: 100%;">
                        <?php echo cnm_view('dashboard/journey-widget', ['dto' => $dto]); ?>
                    </div>



                </div>
            </div>

            <!-- REFOCUS -> Learning Ledger Page View (Version 2) -->
            <div class="cnm-content-page" id="page-refocus-ledger" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>
            <!-- Alias container for hash compatibility -->
            <div class="cnm-content-page" id="page-journey" style="display:none;">
                <?php echo cnm_view('dashboard/journey-page', ['dto' => $dto]); ?>
            </div>

            <!-- REFOCUS Tools Containers -->
            <div class="cnm-content-page" id="page-refocus-rank-snapshot" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-snapshot', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-blueprint" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/blueprint', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-power-planner" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/power-planner', ['dto' => $dto]); ?>
            </div>

            <!-- Daily Missions page container -->
            <div class="cnm-content-page" id="page-daily-missions" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/daily-missions', ['dto' => $dto]); ?>
            </div>

            <!-- Route alias container for #refocus-missions -->
            <div class="cnm-content-page" id="page-refocus-missions" style="display:none;">
                <!-- Alias container for #refocus-missions route -->
            </div>

            <!-- REFOCUS Focus Block Launcher Container -->
            <div class="cnm-content-page" id="page-refocus" style="display:none;">
                <!-- Alias container for #refocus route -->
            </div>

            <div class="cnm-content-page" id="page-focus-block" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/focus-block', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-autopsy" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/mock-autopsy', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-streak" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/streak-engine', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-confidence" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/confidence-dashboard', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-xp" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/rank-xp', ['dto' => $dto]); ?>
            </div>

            <div class="cnm-content-page" id="page-refocus-win-vault" style="display:none;">
                <?php echo cnm_view('dashboard/refocus/win-vault', ['dto' => $dto]); ?>
            </div>


            <!-- RISE Score Page -->
            <div class="cnm-content-page" id="page-rise-score" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Progress Overview
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/exam-readiness', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Exam Readiness requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This capability is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}">Back to Progress</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Brain Dump Page -->
            <div class="cnm-content-page" id="page-brain-dump" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/brain-dump', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Brain Dump requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This cognitive offload tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Fear Deconstructor Page -->
            <div class="cnm-content-page" id="page-rise-fear" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/fear-deconstructor', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Fear Deconstructor requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This protocol tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Panic Trigger Detector Page -->
            <div class="cnm-content-page" id="page-rise-panic" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/panic-detector', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Panic Trigger Detector requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This diagnostic tool is part of the RISE exam-readiness and mental preparation curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- Weakness Radar Page -->
            <div class="cnm-content-page" id="page-weakness-radar" style="display:none;">
                <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                        &larr; Back to Progress Overview
                    </a>
                    <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                        My Programs &nearr;
                    </a>
                </div>
                <div class="cnm-cards-grid">
                    
                    <!-- Radar Polygon graph visualization -->
                    <?php if ($dto->testsCount === 0) : ?>
                        <!-- State 1: No Tests -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🎯</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(245, 158, 11, 0.1); border: 1px solid rgba(245, 158, 11, 0.25); color: var(--primary-gold); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">Status: Collecting Data</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Take your first test to generate your personalized weakness map.
                            </p>
                        </div>
                    <?php elseif (empty($dto->activeWeaknesses)) : ?>
                        <!-- State 2: Tests Logged but No Weaknesses -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%; text-align: center; padding: 48px 24px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px dashed var(--border-color); border-radius: 16px;">
                            <span style="font-size: 40px; margin-bottom: 16px; display: block;">🌟</span>
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Weakness Radar</h3>
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 16px; justify-content: center;">
                                <span style="font-size: 11px; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.25); color: var(--primary-emerald); padding: 4px 10px; border-radius: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;">No Active Knowledge Gaps Detected</span>
                            </div>
                            <p class="cnm-text-body" style="font-size: 15px; color: var(--text-secondary); max-w-md; line-height: 1.6; margin: 0; text-align: center;">
                                Great job! Your subject nodes are optimal. Keep taking mock tests to monitor performance.
                            </p>
                        </div>
                    <?php else : ?>
                        <!-- State 3: Weaknesses Exist -->
                        <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: row; align-items: center; justify-content: space-between; grid-column: span 2; width: 100%; gap: 32px;">
                            <div style="flex: 1;">
                                <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 8px;">Academic Gap Sweep</h3>
                                <p class="cnm-text-body" style="font-size: 15px; line-height: 1.6;">The Weakness Radar sweeps performance ratios across syllabus nodes. Critical categories highlight gravity values that require immediate focus sessions.</p>
                                <div style="margin-top: 16px; display: flex; gap: 12px;">
                                <?php
                                $criticalGapCount = count(array_filter($dto->activeWeaknesses, fn($w) => in_array($w['severity'] ?? '', ['Critical', 'High'])));
                                ?>
                                <span class="cnm-trend-indicator cnm-trend-down" style="color: var(--color-danger); background-color: rgba(255,77,79,0.1);"><?php echo $criticalGapCount; ?> Critical Gap<?php echo $criticalGapCount !== 1 ? 's' : ''; ?></span>
                                <span class="cnm-trend-indicator cnm-badge-purple">Remediation Active</span>
                                </div>
                            </div>
                            <div style="width: 160px; height: 160px; display: flex; align-items: center; justify-content: center; background: rgba(255,255,255,0.01); border-radius: 50%; border: 1px solid var(--border-color); position: relative;">
                                <svg viewBox="0 0 100 100" style="width: 120px; height: 120px; transform: rotate(18deg);">
                                    <polygon points="50,10 90,38 75,85 25,85 10,38" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                    <polygon points="50,20 82,42 70,80 30,80 18,42" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1" />
                                    <polygon points="50,10 70,80 25,85 18,42 50,30" fill="rgba(139, 92, 246, 0.2)" stroke="var(--primary-purple)" stroke-width="2" />
                                </svg>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- active weaknesses nodes list -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Academic Remediation Queue</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 32px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255,255,255,0.01);">
                                        <p class="cnm-text-body" style="color: var(--primary-emerald); font-weight: 600; margin-bottom: 4px;">Radar Sweep Clean</p>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $weakness): ?>
                                    <?php
                                        $severity = $weakness['severity'] ?? 'Medium';
                                        $color = 'var(--text-muted)';
                                        $borderAccent = 'var(--border-color)';
                                        if ($severity === 'Critical' || $severity === 'High') {
                                            $color = 'var(--color-danger)';
                                            $borderAccent = 'rgba(255, 77, 79, 0.15)';
                                        } elseif ($severity === 'Medium') {
                                            $color = 'var(--color-warning)';
                                            $borderAccent = 'rgba(245, 158, 11, 0.15)';
                                        }
                                    ?>
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 18px; background: rgba(255,255,255,0.01); border: 1px solid <?php echo $borderAccent; ?>; border-radius: var(--input-radius); width: 100%;">
                                        <div>
                                            <p class="cnm-text-body" style="font-weight: 600; color: var(--text-primary); margin-bottom: 0;"><?php echo esc_html($weakness['sub_topic_name'] ?? ''); ?></p>
                                            <p class="cnm-label-small" style="font-size: 11px; margin-top: 4px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);"><?php echo esc_html(($weakness['subject_name'] ?? '') . ' > ' . ($weakness['topic_name'] ?? '')); ?></p>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 24px;">
                                            <div style="text-align: right;">
                                                <span class="cnm-label-small">Node Gravity</span>
                                                <p style="font-size: 13px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($weakness['gravity'] ?? 0); ?> / 10</p>
                                            </div>
                                            <div style="text-align: right; min-width: 80px;">
                                                <span class="cnm-label-small">Gaps Severity</span>
                                                <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; color: <?php echo $color; ?>; margin-bottom: 0; margin-top: 2px;"><?php echo esc_html($severity); ?></p>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Improvement Recommendations (dynamically generated from active weaknesses) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Improvement Recommendations</h3>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-muted); font-weight: 600; margin-bottom: 4px;">Weakness Radar Not Generated Yet</p>
                                        <p class="cnm-label-small" style="margin-top: 0; text-transform: none; letter-spacing: 0; color: var(--text-muted);">Take your first diagnostic test to generate your academic weakness map.</p>
                                    </div>
                                <?php else: ?>
                                    <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005);">
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--primary-emerald); font-weight: 600;">No active gaps to remediate. Keep your streak going.</p>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $index => $w): ?>
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: 8px; background: rgba(255,255,255,0.005); display: flex; flex-direction: column; gap: 6px;">
                                        <span class="cnm-label-small" style="color: var(--primary-gold);">Remediation Step <?php echo $index + 1; ?></span>
                                        <p class="cnm-text-body" style="font-size: 14px; color: var(--text-primary); line-height: 1.5; font-weight: 600;">Resolve <?php echo esc_html($w['subject_name'] ?? ''); ?> &rsaquo; <?php echo esc_html($w['sub_topic_name'] ?? ''); ?> diagnostic node gaps</p>
                                        <p class="cnm-label-small" style="text-transform: none; letter-spacing: 0; color: var(--text-secondary); margin-top: 2px;">Severity: <?php echo esc_html($w['severity'] ?? 'Medium'); ?> &mdash; Node Gravity: <?php echo esc_html($w['gravity'] ?? 0); ?>/10. Completing focused practice sessions on this sub-topic will help unlock your potential rank upgrade.</p>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- REWIRE Page: Mission Launch Command Center -->
            <div class="cnm-content-page" id="page-rewire" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/mission-launch', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Mission Launch requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This daily execution command center is part of the REWIRE cognitive and psychological conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Win Vault -->
            <div class="cnm-content-page" id="page-win-vault" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/win-vault', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Victory Vault requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This evidence repository is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- REWIRE Page: Identity Audit™ -->
            <div class="cnm-content-page" id="page-identity-audit" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/identity-audit', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Identity Audit requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This self-concept diagnostic tool is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Bug Tracker Software Issue Engine -->
            <div class="cnm-content-page" id="page-rewire-bugs" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/bug-tracker', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Bug Tracker requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This behavioral barrier diagnostic system is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Power Zone Mental OS -->
            <div class="cnm-content-page" id="page-rewire-power-zone" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/power-zone', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Power Zone requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This state-regulation mental OS is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Reset Engine Mental Recovery Room -->
            <div class="cnm-content-page" id="page-rewire-reset" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/reset-engine', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Reset Engine requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This mental recovery room and somatic reset tool is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Operator Profile Identity Dashboard -->
            <div class="cnm-content-page" id="page-rewire-operator" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/operator-profile', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Operator Profile requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This self-regulation profile and readiness telemetry dashboard is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Progress Radar Growth Intelligence -->
            <div class="cnm-content-page" id="page-rewire-radar" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Progress Overview
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/progress-radar', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Progress Radar requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This effort distribution and focus telemetry system is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#progress" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('progress');return false;}">Back to Progress</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- REWIRE Page: Emergency Mode Momentum Protection System -->
            <div class="cnm-content-page" id="page-rewire-emergency" style="display:none;">
                <?php if ($showRewire): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to Support
                        </a>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rewire/emergency-mode', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Emergency Mode requires active REWIRE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This momentum protection protocol is part of the REWIRE cognitive conditioning curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>


            <!-- RISE Page -->
            <div class="cnm-content-page" id="page-rise" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                            &larr; Back to My Programs
                        </a>
                        <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            Support &nearr;
                        </a>
                    </div>
                <?php
                global $wpdb;
                $table_rise = $wpdb->prefix . 'cnm_rise_logs';
                $today_date = date('Y-m-d');
                $has_completed_rise_today = false;
                $today_rise_entry = null;

                try {
                    $today_rise_entry = $wpdb->get_row($wpdb->prepare(
                        "SELECT * FROM {$table_rise} WHERE student_id = %d AND logged_date = %s LIMIT 1",
                        $dto->studentId,
                        $today_date
                    ));
                    if ($today_rise_entry) {
                        $has_completed_rise_today = true;
                    }
                } catch (\Exception $e) {
                    error_log("Failed to query RISE completion: " . $e->getMessage());
                }
                ?>

                <div class="cnm-cards-grid" style="grid-template-columns: repeat(3, 1fr); gap: 24px; width: 100%;">
                    
                    <!-- Section A. Progress Summary Card (span 2) -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; display: flex; flex-direction: column; gap: 16px; justify-content: center; width: 100%;">
                        <div style="display: flex; align-items: center; justify-content: space-between; width: 100%;">
                            <div>
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px;">RISE Habit Compliance</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Track your daily routines and check off habits to build momentum.</p>
                            </div>
                            <div style="font-size: 32px; filter: drop-shadow(0 0 10px rgba(212,175,55,0.4));">🔥</div>
                        </div>

                        <!-- Progress Summary -->
                        <div style="margin-top: 8px; width: 100%;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                <span class="cnm-label-small" style="color: var(--text-primary);">Routines Completed</span>
                                <span id="rise-routines-ratio" class="cnm-label-small" style="color: var(--primary-gold); font-weight: 700;">
                                    <?php
                                    $completedCount = 0;
                                    if ($has_completed_rise_today && $today_rise_entry) {
                                        if ($today_rise_entry->morning_routine_completed) $completedCount++;
                                        if ($today_rise_entry->study_routine_completed) $completedCount++;
                                        if ($today_rise_entry->evening_routine_completed) $completedCount++;
                                    }
                                    echo $completedCount;
                                    ?> / 3 Routines Done
                                </span>
                            </div>
                            <div class="cnm-progress-bar" style="height: 8px; background: rgba(255,255,255,0.05); border-radius: 4px; overflow: hidden; width: 100%;">
                                <div id="rise-progress-fill" class="cnm-progress-fill" style="width: <?php echo ($completedCount / 3) * 100; ?>%; background: var(--primary-gold); height: 100%; transition: width 0.3s ease;"></div>
                            </div>
                        </div>

                        <div style="display: flex; gap: 16px; margin-top: 8px;">
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->consistencyRate); ?>% Weekly Compliance</span>
                            <?php if ($dto->streakCount > 0): ?>
                                <span class="cnm-trend-indicator cnm-badge-gold">Streak Active</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Section C. Streak Metrics Card (span 1) -->
                    <div class="cnm-card cnm-glass-card" style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; gap: 12px; width: 100%;">
                        <span class="cnm-label-small">Current Consecutive Streak</span>
                        <div class="cnm-stat-number cnm-gold-purple-gradient" style="font-size: 40px; font-weight: 800; line-height: 1; margin: 4px 0;">
                            <?php echo esc_html($dto->streakCount); ?> Days
                        </div>
                        <p class="cnm-text-body" style="font-size: 11px; margin: 0; color: var(--text-secondary); line-height: 1.4;">
                            <?php echo $dto->freezeCardsLeft; ?> Streak Freezes left. Logs protect streaks from resets.
                        </p>
                    </div>

                    <!-- Daily Tracker Forms -->
                    <div style="grid-column: span 3; width: 100%;">
                        
                        <?php if ($has_completed_rise_today && $today_rise_entry): ?>
                            <!-- Completion State -->
                            <div class="cnm-card cnm-glass-card" style="padding: 40px; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 20px; width: 100%;">
                                <div style="width: 70px; height: 70px; border-radius: 50%; background: rgba(16, 185, 129, 0.1); border: 2px solid var(--primary-emerald); display: flex; align-items: center; justify-content: center; box-shadow: 0 0 20px rgba(16, 185, 129, 0.2);">
                                    <svg viewBox="0 0 24 24" style="width: 36px; height: 36px; fill: var(--primary-emerald);">
                                        <path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 20px; font-weight: 800;">RISE Tracker Logged</h3>
                                    <p class="cnm-text-body" style="font-size: 14px; margin-top: 8px; color: var(--text-secondary);">Your daily preparation metrics for <?php echo esc_html($today_date); ?> have been saved.</p>
                                </div>

                                <div style="display: flex; gap: 16px; margin-top: 8px;">
                                    <button id="btn-toggle-rise-review" class="cnm-btn cnm-btn-secondary" style="font-size: 13px; height: 40px;">Review Checklist Log</button>
                                    <button id="btn-edit-rise" class="cnm-btn cnm-btn-primary" style="font-size: 13px; height: 40px;">Update Tracker</button>
                                </div>

                                <!-- Review Log Details -->
                                <div id="rise-log-review" style="display: none; width: 100%; border-top: 1px solid var(--border-color); padding-top: 24px; margin-top: 12px; text-align: left; flex-direction: column; gap: 20px;">
                                    <!-- Routines Checks -->
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; width: 100%;">
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Morning Routine</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->morning_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->morning_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Study Habits</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->study_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->study_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                        <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                            <span class="cnm-label-small">Evening Reflection</span>
                                            <p class="cnm-text-body" style="font-size: 14px; font-weight: 700; margin-top: 6px; color: <?php echo $today_rise_entry->evening_routine_completed ? 'var(--primary-emerald)' : 'var(--text-muted)'; ?>;">
                                                <?php echo $today_rise_entry->evening_routine_completed ? '✓ Completed' : '✗ Missed'; ?>
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Sliders Summary -->
                                    <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; width: 100%; border: 1px solid var(--border-color); padding: 20px; border-radius: var(--input-radius); background: rgba(0,0,0,0.15);">
                                        <div style="text-align: center;">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Confidence</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->confidence_score; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Readiness</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->self_reported_readiness; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Study Rating</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo (int) $today_rise_entry->study_performance_rating; ?>/10</p>
                                        </div>
                                        <div style="text-align: center; border-left: 1px solid var(--border-color);">
                                            <span class="cnm-label-small" style="font-size: 9px; display: block; margin-bottom: 4px;">Manual Focus</span>
                                            <p class="cnm-text-body" style="font-size: 16px; font-weight: 800; color: var(--primary-gold); margin: 0;"><?php echo number_format((float) $today_rise_entry->focus_hours_manual, 1); ?>h</p>
                                        </div>
                                    </div>

                                    <div>
                                        <span class="cnm-label-small">Preparation State</span>
                                        <p class="cnm-text-body" style="font-size: 15px; font-weight: 700; color: var(--text-primary); margin-top: 4px;"><?php echo esc_html($today_rise_entry->exam_state); ?></p>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Form Wrapper -->
                        <div id="rise-form-card" class="cnm-card cnm-glass-card" style="padding: 28px; display: <?php echo $has_completed_rise_today ? 'none' : 'flex'; ?>; flex-direction: column; gap: 24px; width: 100%;">
                            <div style="border-bottom: 1px solid var(--border-color); padding-bottom: 16px; width: 100%;">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin: 0; font-size: 18px; font-weight: 700;">RISE Daily Preparation Check-in</h3>
                                <p class="cnm-text-body" style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;">Log checklist updates and state ratings for today's routines.</p>
                            </div>

                            <form id="rise-tracker-form" style="display: flex; flex-direction: column; gap: 24px; width: 100%;">
                                <!-- Checklist Sections (Grid) -->
                                <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; width: 100%;">
                                    <!-- Morning Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Morning Routine</span>
                                            <input type="checkbox" id="morning_routine_completed" name="morning_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->morning_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Review daily study plan & tasks</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Organize study desk & clear clutter</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete morning mindfulness/breathing</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Study Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Study Habits</span>
                                            <input type="checkbox" id="study_routine_completed" name="study_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->study_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete at least 1 focus/Pomodoro block</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Block phone notifications & distractors</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Log academic practice quiz questions</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Evening Routine Card -->
                                    <div style="padding: 16px; border: 1px solid var(--border-color); border-radius: var(--input-radius); background: rgba(0,0,0,0.2); display: flex; flex-direction: column; gap: 12px; width: 100%;">
                                        <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">Evening Reflection</span>
                                            <input type="checkbox" id="evening_routine_completed" name="evening_routine_completed" style="accent-color: var(--primary-gold); cursor: pointer;" <?php echo ($has_completed_rise_today && $today_rise_entry && $today_rise_entry->evening_routine_completed) ? 'checked' : ''; ?>>
                                        </div>
                                        <div style="display: flex; flex-direction: column; gap: 8px; font-size: 12px; color: var(--text-secondary); line-height: 1.4; width: 100%;">
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Complete daily REWIRE framing check-in</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Plan tomorrow's study syllabus schedule</span>
                                            </label>
                                            <label style="display: flex; align-items: flex-start; gap: 6px; cursor: pointer; width: 100%;">
                                                <input type="checkbox" class="rise-sub-check" style="accent-color: var(--primary-emerald); margin-top: 2px;">
                                                <span>Clear study area and power down setup</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- State Ratings Form Controls -->
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 24px; width: 100%;">
                                    
                                    <!-- Left Column: Sliders -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Confidence Score -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="confidence_score" class="cnm-label-small" style="color: var(--text-primary);">Confidence Rating (1 - 10)</label>
                                                <span id="confidence_score_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="confidence_score" name="confidence_score" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->confidence_score : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Self Reported Readiness -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="self_reported_readiness" class="cnm-label-small" style="color: var(--text-primary);">Readiness Rating (1 - 10)</label>
                                                <span id="self_reported_readiness_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="self_reported_readiness" name="self_reported_readiness" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->self_reported_readiness : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>

                                        <!-- Study Performance Rating -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <div style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                                                <label for="study_performance_rating" class="cnm-label-small" style="color: var(--text-primary);">Study Performance Rating (1 - 10)</label>
                                                <span id="study_performance_rating_val" style="font-weight: 700; color: var(--primary-gold); font-size: 14px;">
                                                    <?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>
                                                </span>
                                            </div>
                                            <input type="range" id="study_performance_rating" name="study_performance_rating" min="1" max="10" value="<?php echo $has_completed_rise_today ? (int)$today_rise_entry->study_performance_rating : 5; ?>" class="rewire-slider" style="width: 100%; height: 6px; background: rgba(255,255,255,0.08); border-radius: 3px; outline: none; cursor: pointer; -webkit-appearance: none;">
                                        </div>
                                    </div>

                                    <!-- Right Column: Focus Hours & Exam State -->
                                    <div style="display: flex; flex-direction: column; gap: 20px; width: 100%;">
                                        <!-- Focus Hours -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="focus_hours_manual" class="cnm-label-small" style="color: var(--text-primary);">Manual Focus Session (Hours)</label>
                                            <input type="number" id="focus_hours_manual" name="focus_hours_manual" min="0" max="24" step="0.1" value="<?php echo $has_completed_rise_today ? number_format((float)$today_rise_entry->focus_hours_manual, 1) : '1.0'; ?>" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                        </div>

                                        <!-- Exam State -->
                                        <div style="display: flex; flex-direction: column; gap: 8px; width: 100%;">
                                            <label for="exam_state" class="cnm-label-small" style="color: var(--text-primary);">Current Exam State / Status</label>
                                            <select id="exam_state" name="exam_state" class="cnm-input" style="background: rgba(0,0,0,0.2);" required>
                                                <?php
                                                $activeState = $has_completed_rise_today ? $today_rise_entry->exam_state : 'On Track';
                                                $states = ['Optimal', 'On Track', 'Needs Review', 'Struggling'];
                                                foreach ($states as $state) {
                                                    $selected = ($activeState === $state) ? 'selected' : '';
                                                    echo "<option value='{$state}' {$selected}>{$state}</option>";
                                                }
                                                ?>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <button type="submit" id="rise-submit-btn" class="cnm-btn cnm-btn-primary" style="margin-top: 8px; width: 100%; font-size: 14px; font-weight: 700; height: 48px;">
                                    Save Daily Prep Tracker
                                </button>
                            </form>
                        </div>
                    </div>

                <!-- RISE Prep Log History Archive -->
                <div class="cnm-card cnm-glass-card" style="margin-top: 24px; width: 100%;">
                    <div class="cnm-card-header">
                        <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Routines History Logs Archive</h3>
                    </div>
                    <div id="rise-history-container" style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px; width: 100%;"></div>
                    <div id="rise-history-pagination" style="display: none; padding-top: 12px; margin-top: 12px; border-top: 1px solid var(--border-color);"></div>
                </div>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', () => {
                // Range display bindings
                const formSliders = [
                    { input: 'confidence_score', display: 'confidence_score_val' },
                    { input: 'self_reported_readiness', display: 'self_reported_readiness_val' },
                    { input: 'study_performance_rating', display: 'study_performance_rating_val' }
                ];

                formSliders.forEach(s => {
                    const inp = document.getElementById(s.input);
                    const disp = document.getElementById(s.display);
                    if (inp && disp) {
                        inp.addEventListener('input', () => {
                            disp.textContent = inp.value;
                        });
                    }
                });

                // Toggles for reviews & edits
                const btnReview = document.getElementById('btn-toggle-rise-review');
                const reviewBox = document.getElementById('rise-log-review');
                const btnEdit = document.getElementById('btn-edit-rise');
                const formCard = document.getElementById('rise-form-card');

                if (btnReview && reviewBox) {
                    btnReview.addEventListener('click', () => {
                        if (reviewBox.style.display === 'none') {
                            reviewBox.style.display = 'flex';
                            btnReview.textContent = 'Hide Review';
                        } else {
                            reviewBox.style.display = 'none';
                            btnReview.textContent = 'Review Checklist Log';
                        }
                    });
                }

                if (btnEdit && formCard) {
                    btnEdit.addEventListener('click', () => {
                        formCard.style.display = 'flex';
                        btnEdit.style.display = 'none';
                    });
                }

                // Form Submit Handler
                const form = document.getElementById('rise-tracker-form');
                const submitBtn = document.getElementById('rise-submit-btn');

                if (form) {
                    form.addEventListener('submit', (e) => {
                        e.preventDefault();

                        const payload = {
                            confidence_score: parseInt(document.getElementById('confidence_score').value),
                            self_reported_readiness: parseInt(document.getElementById('self_reported_readiness').value),
                            exam_state: document.getElementById('exam_state').value,
                            study_performance_rating: parseInt(document.getElementById('study_performance_rating').value),
                            focus_hours_manual: parseFloat(document.getElementById('focus_hours_manual').value),
                            morning_routine_completed: document.getElementById('morning_routine_completed').checked ? 1 : 0,
                            study_routine_completed: document.getElementById('study_routine_completed').checked ? 1 : 0,
                            evening_routine_completed: document.getElementById('evening_routine_completed').checked ? 1 : 0,
                            student_id: <?php echo $dto->studentId; ?>,
                            logged_date: '<?php echo $today_date; ?>'
                        };

                        if (isNaN(payload.focus_hours_manual) || payload.focus_hours_manual < 0) {
                            alert('Please enter a valid amount of focus hours (0 or greater).');
                            return;
                        }

                        submitBtn.disabled = true;
                        submitBtn.textContent = 'Synchronizing...';

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/rise', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Failed to submit RISE log.');
                            return data;
                        }))
                        .then(data => {
                            alert('RISE daily preparation tracker saved successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Sync failure: ' + err.message);
                            submitBtn.disabled = false;
                            submitBtn.textContent = 'Save Daily Prep Tracker';
                        });
                    });
                }
            });
            </script>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">Daily Preparation Tracker requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This daily routine tracking protocol is part of the RISE exam-readiness curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}">Back to Support</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- RISE Card Page -->
            <div class="cnm-content-page" id="page-rise-card" style="display:none;">
                <?php if ($showRise): ?>
                    <div class="cnm-tool-return-bar" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <div style="display: flex; gap: 12px; align-items: center; flex-wrap: wrap;">
                            <a href="#practice" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('practice');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600;">
                                &larr; Back to Practice &amp; Tests
                            </a>
                            <a href="#support" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('support');return false;}" class="btn text" style="display: inline-flex; align-items: center; gap: 6px; font-size: 13px;">
                                Support &rarr;
                            </a>
                        </div>
                        <a href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}" class="btn text" style="font-size: 12px; color: var(--muted, rgba(255,255,255,0.6));">
                            My Programs &nearr;
                        </a>
                    </div>
                    <?php echo cnm_view('dashboard/rise/card-generator', ['dto' => $dto]); ?>
                <?php else: ?>
                    <div class="cnm-card cnm-glass-card" style="padding: 48px 24px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; max-width: 640px; margin: 40px auto; border: 1px dashed var(--line, rgba(255,255,255,0.15)); border-radius: 16px;">
                        <span style="font-size: 36px; margin-bottom: 12px; display: block;">🔒</span>
                        <div class="eyebrow" style="color: var(--primary-gold, #d4af37); font-weight: 700; letter-spacing: 1px;">PROGRAM ACCESS REQUIRED</div>
                        <h3 style="margin: 12px 0 8px; font-size: 20px; font-weight: 700;">RISE Card Generator requires active RISE enrollment</h3>
                        <p class="mini" style="color: var(--muted, rgba(255,255,255,0.6)); max-width: 440px; line-height: 1.5; margin: 0 0 20px;">This personal pocket exam-day operating system is part of the RISE curriculum. Your student account does not currently have this program assigned.</p>
                        <div style="display: flex; gap: 10px; justify-content: center; flex-wrap: wrap;">
                            <a class="btn primary" href="#programs" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('programs');return false;}">View My Programs →</a>
                            <a class="btn text" href="#practice" onclick="if(window.cnmNavigateTo){window.cnmNavigateTo('practice');return false;}">Back to Practice</a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Study Planner Page -->
            <div class="cnm-content-page" id="page-study-planner" style="display:none;">
                <?php echo cnm_view('study-planner/index', [
                    'dto' => $dto,
                    'subjects' => $subjects,
                    'topics' => $topics,
                    'sub_topics' => $sub_topics ?? []
                ]); ?>
            </div>

            <!-- Log Test Result Page -->
            <div class="cnm-content-page" id="page-add-test" style="display:none;">
                <?php echo cnm_view('test-management/add-test', ['dto' => $dto, 'student_id' => $dto->studentId]); ?>
            </div>

            <!-- Test History Page -->
            <div class="cnm-content-page" id="page-test-history" style="display:none;">
                <?php
                    $testRepo = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class);
                    $testService = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
                    $historyList = $testService ? $testService->getStudentHistory($dto->studentId) : ($testRepo ? $testRepo->getHistory($dto->studentId) : []);
                    $testSummary = $testService ? $testService->getStudentSummary($dto->studentId) : (object)[
                        'totalTestsTaken' => 0,
                        'averagePercentage' => 0,
                        'highestScore' => 0,
                        'latestTestDate' => 'N/A'
                    ];
                    echo cnm_view('test-management/history', [
                        'dto' => $dto,
                        'history' => $historyList,
                        'summary' => $testSummary
                    ]);
                ?>
            </div>

            <!-- Parent Dashboard Page -->
            <div class="cnm-content-page" id="page-parent-dashboard" style="display:none;">
                <div class="cnm-cards-grid">
                    
                    <!-- Readiness Summary -->
                    <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                        <div class="cnm-card-header">
                            <h3 class="cnm-title-page cnm-text-gradient" style="margin-bottom: 4px;">Parent Sponsor Workspace</h3>
                            <span class="cnm-label-small cnm-badge-gold">Sponsor View</span>
                        </div>
                        <p class="cnm-text-body">Currently monitoring: <strong><?php echo esc_html($dto->userName); ?></strong>
                        <?php
                        $parentTargetExam = get_user_meta($dto->studentId, 'cnm_target_exam', true);
                        if ($parentTargetExam): ?> (Syllabus domain: <?php echo esc_html($parentTargetExam); ?>)<?php endif; ?></p>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-top: 16px;">
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Readiness Score</span>
                                <p class="cnm-stat-number cnm-purple-blue-gradient" style="margin-top: 4px; margin-bottom: 0; font-size: <?php echo $dto->readinessUnlocked ? '28px' : '13px'; ?>; line-height: 1.2;"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : 'Collecting Data'; ?></p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Daily Checklist</span>
                                <?php
                                $completedCountParent = 0;
                                foreach ($dto->dailyMissions as $m) {
                                    if (!empty($m['is_completed'])) {
                                        $completedCountParent++;
                                    }
                                }
                                $totalMissionsParent = count($dto->dailyMissions);
                                ?>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--primary-gold);"><?php echo $completedCountParent; ?>/<?php echo $totalMissionsParent; ?> Done</p>
                            </div>
                            <div style="padding: 16px; background: rgba(255,255,255,0.01); border-radius: 8px; border: 1px solid var(--border-color);">
                                <span class="cnm-label-small">Active Gaps</span>
                                <p class="cnm-stat-number" style="margin-top: 4px; margin-bottom: 0; color: var(--color-danger);"><?php echo count($dto->activeWeaknesses); ?> Nodes</p>
                            </div>
                        </div>
                    </div>

                    <!-- Progress trend -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Diagnostics Trajectory</h4>
                        <div style="display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid var(--border-color); padding-bottom: 12px; margin-top: 8px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Current Predicted Band:</span>
                            <span class="cnm-label-small cnm-badge-purple" style="text-transform: none; letter-spacing:0; font-size:12px; font-weight:700;"><?php echo esc_html($dto->currentBand); ?></span>
                        </div>
                        <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 12px;">
                            <span class="cnm-text-body" style="font-size: 14px;">Upgrade trajectory:</span>
                            <span class="cnm-trend-indicator cnm-trend-up"><?php echo esc_html($dto->predictedRankTrajectory); ?></span>
                        </div>
                    </div>

                    <!-- Weakness Summary -->
                    <div class="cnm-card cnm-glass-card">
                        <h4 class="cnm-title-section cnm-text-gradient">Active Diagnostics Gaps</h4>
                        <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 8px; width: 100%;">
                            <?php if (empty($dto->activeWeaknesses)): ?>
                                <?php if (!$dto->telemetryExists): ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--text-muted);">No diagnostics completed yet.</p>
                                <?php else: ?>
                                    <p class="cnm-text-body" style="font-size:13px; color: var(--primary-emerald);">All subject nodes optimal.</p>
                                <?php endif; ?>
                            <?php else: ?>
                                <?php foreach ($dto->activeWeaknesses as $w): ?>
                                    <div style="display:flex; justify-content: space-between; font-size: 13px;">
                                        <span class="cnm-text-body" style="font-size:13px; color: var(--text-primary); font-weight: 600;"><?php echo esc_html($w['sub_topic_name']); ?></span>
                                        <span class="cnm-label-small" style="color: var(--color-danger); text-transform:none; letter-spacing:0; font-weight:700;">Gravity: <?php echo esc_html($w['gravity']); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>

            <!-- Settings Page -->
            <div class="cnm-content-page" id="page-settings" style="display:none;">
                <?php
                $meta_email_digests = get_user_meta($dto->studentId, 'cnm_settings_email_digests', true);
                $meta_sponsor_alerts = get_user_meta($dto->studentId, 'cnm_settings_sponsor_alerts', true);
                $meta_radar_alerts = get_user_meta($dto->studentId, 'cnm_settings_radar_alerts', true);
                $meta_mission_pings = get_user_meta($dto->studentId, 'cnm_settings_mission_pings', true);

                $checked_email_digests = ($meta_email_digests !== '') ? (int)$meta_email_digests : 1;
                $checked_sponsor_alerts = ($meta_sponsor_alerts !== '') ? (int)$meta_sponsor_alerts : 1;
                $checked_radar_alerts = ($meta_radar_alerts !== '') ? (int)$meta_radar_alerts : 1;
                $checked_mission_pings = ($meta_mission_pings !== '') ? (int)$meta_mission_pings : 0;
                ?>
                <form id="cnm-settings-form" style="width: 100%;">
                    <div class="cnm-cards-grid">
                        
                        <!-- Profile section -->
                        <div class="cnm-card cnm-glass-card" style="grid-column: span 2; width: 100%;">
                            <div class="cnm-card-header">
                                <h3 class="cnm-title-section cnm-text-gradient" style="margin-bottom: 0;">Student Profile Settings</h3>
                            </div>
                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; width: 100%;">
                                <div>
                                    <span class="cnm-label-small">Full Name</span>
                                    <input id="settings_display_name" class="cnm-input" type="text" value="<?php echo esc_attr($dto->userName); ?>" style="margin-top: 6px;" required>
                                </div>
                                <div>
                                    <span class="cnm-label-small">Target Exam Syllabus</span>
                                    <input class="cnm-input" type="text" readonly value="<?php echo esc_attr(get_user_meta($dto->studentId, 'cnm_target_exam', true) ?: '—'); ?>" style="margin-top: 6px; background: rgba(0,0,0,0.1); cursor:not-allowed;">
                                </div>
                            </div>
                        </div>

                        <!-- Preferences Section -->
                        <div class="cnm-card cnm-glass-card">
                            <h4 class="cnm-title-section cnm-text-gradient">Daily digest updates</h4>
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Email progress digests</span>
                                <input id="settings_email_digests" type="checkbox" <?php checked($checked_email_digests, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Sponsor updates alerts</span>
                                <input id="settings_sponsor_alerts" type="checkbox" <?php checked($checked_sponsor_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                        </div>

                        <!-- Notification settings -->
                        <div class="cnm-card cnm-glass-card">
                            <h4 class="cnm-title-section cnm-text-gradient">Notification Toggles</h4>
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-top: 8px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Weakness radar sweeps alerts</span>
                                <input id="settings_radar_alerts" type="checkbox" <?php checked($checked_radar_alerts, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                            <div style="display: flex; align-items: center; justify-content: space-between; border-top: 1px solid var(--border-color); padding-top: 12px; margin-top: 4px;">
                                <span class="cnm-text-body" style="font-size: 14px;">Missions reminder pings</span>
                                <input id="settings_mission_pings" type="checkbox" <?php checked($checked_mission_pings, 1); ?> style="accent-color: var(--primary-gold); width: 16px; height: 16px;">
                            </div>
                        </div>

                        <!-- Save Action Button -->
                        <div style="grid-column: span 2; display: flex; justify-content: flex-end; width: 100%; margin-top: 12px;">
                            <button type="submit" class="cnm-btn cnm-btn-primary" style="padding: 10px 24px; font-size: 14px; font-weight: 600;">Save Changes</button>
                        </div>
                    </div>
                </form>
            </div>

            <script>
            document.addEventListener('DOMContentLoaded', function() {
                window.cnmCompleteMission = function(missionSlot, missionTitle) {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/mission/complete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            mission_slot: missionSlot,
                            mission_title: missionTitle,
                            student_id: <?php echo $dto->studentId; ?>
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to mark mission as completed.');
                        return res.json();
                    })
                    .then(() => {
                        window.location.reload();
                    })
                    .catch(err => alert(err.message));
                };

                // Settings Form Submission
                const settingsForm = document.getElementById('cnm-settings-form');
                if (settingsForm) {
                    settingsForm.addEventListener('submit', function(e) {
                        e.preventDefault();

                        const displayName = document.getElementById('settings_display_name').value.trim();
                        const emailDigests = document.getElementById('settings_email_digests').checked ? 1 : 0;
                        const sponsorAlerts = document.getElementById('settings_sponsor_alerts').checked ? 1 : 0;
                        const radarAlerts = document.getElementById('settings_radar_alerts').checked ? 1 : 0;
                        const missionPings = document.getElementById('settings_mission_pings').checked ? 1 : 0;

                        if (!displayName) {
                            alert('Display name cannot be empty.');
                            return;
                        }

                        const payload = {
                            display_name: displayName,
                            cnm_settings_email_digests: emailDigests,
                            cnm_settings_sponsor_alerts: sponsorAlerts,
                            cnm_settings_radar_alerts: radarAlerts,
                            cnm_settings_mission_pings: missionPings,
                            student_id: <?php echo $dto->studentId; ?>
                        };

                        fetch('/wp-json/cnm-dashboard/v1/dashboard/settings', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                            },
                            body: JSON.stringify(payload)
                        })
                        .then(res => res.json().then(data => {
                            if (!res.ok) throw new Error(data.error || 'Server error occurred.');
                            return data;
                        }))
                        .then(data => {
                            alert('Settings updated successfully!');
                            window.location.reload();
                        })
                        .catch(err => {
                            alert('Failed to save settings: ' + err.message);
                        });
                    });
                }

                // Escape JS quotes helper
                function escapeJsOverview(str) {
                    return str ? str.replace(/'/g, "\\'").replace(/\n/g, "\\n").replace(/\r/g, "") : '';
                }

                // 1. Brain Dump History Loader
                window.cnmBrainDumpPageChange = function(page) {
                    loadBrainDumpHistory(page);
                };

                window.loadBrainDumpHistory = function(page = 1) {
                    const container = document.getElementById('braindump-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading reflection logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/braindump/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No reflection logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('braindump-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(dump => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-purple);">${dump.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-gold); margin-left: 12px;">Stress: ${dump.stress_level}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditBrainDump(${dump.dump_id}, '${escapeJsOverview(dump.reflection_text)}', '${dump.stress_level}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteBrainDump(${dump.dump_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <p class="cnm-text-body" style="font-size: 14px; line-height: 1.5; color: var(--text-primary); margin: 0;">"${dump.reflection_text || ''}"</p>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('braindump-history-pagination', pag.current_page, pag.total_pages, 'cnmBrainDumpPageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditBrainDump = function(id, text, stress) {
                    document.getElementById('edit-dump-id').value = id;
                    document.getElementById('edit-dump-text').value = text;
                    document.getElementById('edit-dump-stress').value = stress;
                    document.getElementById('editBrainDumpModal').style.display = 'flex';
                };

                window.closeEditBrainDumpModal = function() {
                    document.getElementById('editBrainDumpModal').style.display = 'none';
                };

                window.submitEditBrainDump = function() {
                    const id = document.getElementById('edit-dump-id').value;
                    const text = document.getElementById('edit-dump-text').value;
                    const stress = document.getElementById('edit-dump-stress').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            dump_id: id,
                            content: text,
                            stress_level: stress
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update brain dump.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditBrainDumpModal();
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteBrainDump = function(id) {
                    if (!confirm('Are you sure you want to delete this brain dump log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ dump_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete brain dump log.');
                        return res.json();
                    })
                    .then(() => {
                        loadBrainDumpHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 2. REWIRE History Loader
                window.cnmRewirePageChange = function(page) {
                    loadRewireHistory(page);
                };

                window.loadRewireHistory = function(page = 1) {
                    const container = document.getElementById('rewire-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading workouts...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rewire/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No REWIRE workouts logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rewire-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_at}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Category: ${row.challenge_category}</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="openEditRewire(${row.log_id}, '${escapeJsOverview(row.challenge_category)}', '${escapeJsOverview(row.challenge_text)}', '${escapeJsOverview(row.fixed_thought)}', '${escapeJsOverview(row.growth_reframe)}', '${escapeJsOverview(row.action_plan)}')" style="background: none; border: none; color: var(--primary-gold); cursor: pointer; font-size: 13px;" title="Edit">✏️</button>
                                            <button onclick="deleteRewire(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: flex; flex-direction: column; gap: 4px; font-size: 13px;">
                                        <p style="margin: 0; color: var(--text-primary);"><strong>Challenge:</strong> "${row.challenge_text || ''}"</p>
                                        <p style="margin: 0; color: var(--primary-emerald);"><strong>Growth Reframe:</strong> "${row.growth_reframe || ''}"</p>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rewire-history-pagination', pag.current_page, pag.total_pages, 'cnmRewirePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.openEditRewire = function(id, category, challenge, fixed, growth, action) {
                    document.getElementById('edit-rewire-id').value = id;
                    document.getElementById('edit-rewire-category').value = category;
                    document.getElementById('edit-rewire-challenge').value = challenge;
                    document.getElementById('edit-rewire-fixed').value = fixed;
                    document.getElementById('edit-rewire-growth').value = growth;
                    document.getElementById('edit-rewire-action').value = action;
                    document.getElementById('editRewireModal').style.display = 'flex';
                };

                window.closeEditRewireModal = function() {
                    document.getElementById('editRewireModal').style.display = 'none';
                };

                window.submitEditRewire = function() {
                    const id = document.getElementById('edit-rewire-id').value;
                    const category = document.getElementById('edit-rewire-category').value;
                    const challenge = document.getElementById('edit-rewire-challenge').value;
                    const fixed = document.getElementById('edit-rewire-fixed').value;
                    const growth = document.getElementById('edit-rewire-growth').value;
                    const action = document.getElementById('edit-rewire-action').value;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/edit', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({
                            log_id: id,
                            challenge_category: category,
                            challenge_text: challenge,
                            fixed_thought: fixed,
                            growth_reframe: growth,
                            action_plan: action
                        })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to update Rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        closeEditRewireModal();
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                window.deleteRewire = function(id) {
                    if (!confirm('Are you sure you want to delete this REWIRE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rewire/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete rewire log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRewireHistory(1);
                    })
                    .catch(err => alert(err.message));
                };


                // 3. RISE History Loader
                window.cnmRisePageChange = function(page) {
                    loadRiseHistory(page);
                };

                window.loadRiseHistory = function(page = 1) {
                    const container = document.getElementById('rise-history-container');
                    if (!container) return;

                    container.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 16px;">Loading prep logs...</p>';

                    fetch(`/wp-json/cnm-dashboard/v1/dashboard/rise/history?page=${page}`, {
                        headers: {
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(res => res.json())
                    .then(res => {
                        const data = res.data || [];
                        const pag = res.pagination || { current_page: 1, total_pages: 1 };

                        if (data.length === 0) {
                            container.innerHTML = `
                                <div style="padding: 16px; border: 1px dashed var(--border-color); border-radius: var(--input-radius); text-align: center;">
                                    <p class="cnm-text-body" style="color: var(--text-muted);">No RISE logs logged yet.</p>
                                </div>
                            `;
                            document.getElementById('rise-history-pagination').style.display = 'none';
                            return;
                        }

                        let html = '';
                        data.forEach(row => {
                            const morning = parseInt(row.morning_routine_completed) ? '✅ Done' : '❌ Missed';
                            const study = parseInt(row.study_routine_completed) ? '✅ Done' : '❌ Missed';
                            const evening = parseInt(row.evening_routine_completed) ? '✅ Done' : '❌ Missed';

                            html += `
                                <div style="padding: 16px; background: rgba(255,255,255,0.01); border: 1px solid var(--border-color); border-radius: var(--input-radius); display: flex; flex-direction: column; gap: 8px;">
                                    <div style="display: flex; justify-content: space-between; align-items: center;">
                                        <div>
                                            <span class="cnm-label-small" style="color: var(--primary-gold);">${row.logged_date}</span>
                                            <span class="cnm-label-small" style="color: var(--primary-purple); margin-left: 12px;">Confidence: ${row.confidence_score}/10</span>
                                        </div>
                                        <div style="display: flex; gap: 8px; align-items: center;">
                                            <button onclick="deleteRise(${row.log_id})" style="background: none; border: none; color: #f44336; cursor: pointer; font-size: 13px;" title="Delete">🗑️</button>
                                        </div>
                                    </div>
                                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; font-size: 12.5px; color: var(--text-secondary); margin-top: 4px;">
                                        <div>🌅 Morning: ${morning}</div>
                                        <div>📚 Study: ${study}</div>
                                        <div>🌃 Evening: ${evening}</div>
                                    </div>
                                </div>
                            `;
                        });
                        container.innerHTML = html;

                        // Render Pagination
                        window.cnmRenderPagination('rise-history-pagination', pag.current_page, pag.total_pages, 'cnmRisePageChange');
                    })
                    .catch(err => {
                        container.innerHTML = `<p style="text-align: center; color: #ff5252; padding: 16px;">Error loading logs: ${err.message}</p>`;
                    });
                };

                window.deleteRise = function(id) {
                    if (!confirm('Are you sure you want to delete this RISE log?')) return;

                    fetch('/wp-json/cnm-dashboard/v1/dashboard/rise/delete', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        },
                        body: JSON.stringify({ log_id: id })
                    })
                    .then(res => {
                        if (!res.ok) throw new Error('Failed to delete RISE log.');
                        return res.json();
                    })
                    .then(() => {
                        loadRiseHistory(1);
                    })
                    .catch(err => alert(err.message));
                };

                // Trigger Initial dynamic history renders on load
                loadBrainDumpHistory(1);
                loadRewireHistory(1);
                loadRiseHistory(1);

                // Helper to authoritatively update CNM Mentor Card DOM elements
                function updateCnmMentorCard(rec) {
                    if (!rec) return;
                    var mentorTitle = document.getElementById('mentorActionTitle');
                    var mentorReason = document.getElementById('mentorActionReason');
                    var mentorSignal = document.getElementById('mentorActionSignal');
                    var mentorTool = document.getElementById('mentorActionTool');
                    var mentorLink = document.getElementById('mentorActionLink');

                    if (mentorTitle && rec.action_title) mentorTitle.textContent = rec.action_title;
                    if (mentorReason && rec.reason) mentorReason.textContent = rec.reason;
                    if (mentorSignal && rec.supporting_signal) mentorSignal.textContent = 'Signal: ' + rec.supporting_signal;
                    if (mentorTool) {
                        if (rec.evidence_tool) {
                            mentorTool.textContent = 'Tool: ' + rec.evidence_tool;
                            mentorTool.style.display = 'inline-block';
                        } else {
                            mentorTool.style.display = 'none';
                        }
                    }
                    if (mentorLink) {
                        if (rec.action_url) mentorLink.href = rec.action_url;
                        if (rec.action_label) mentorLink.textContent = rec.action_label;
                    }
                }

                function getCnmKolkataDate() {
                    try {
                        var kolkataStr = new Intl.DateTimeFormat('en-CA', {
                            timeZone: 'Asia/Kolkata',
                            year: 'numeric',
                            month: '2-digit',
                            day: '2-digit'
                        }).format(new Date());
                        return kolkataStr;
                    } catch(e) {
                        var now = new Date();
                        var y = now.getFullYear();
                        var m = String(now.getMonth() + 1).padStart(2, '0');
                        var d = String(now.getDate()).padStart(2, '0');
                        return y + '-' + m + '-' + d;
                    }
                }

                var lastPlannerMap = null;

                function renderTodaysActionsFromPlanner(planner) {
                    if (!planner) return;
                    var todayStr = getCnmKolkataDate();
                    var todayData = planner[todayStr] || { blocks: [] };
                    var blocks = Array.isArray(todayData.blocks) ? todayData.blocks : [];

                    var summaryText = document.getElementById('todaysActionsSummaryText');
                    var badge = document.getElementById('todaysActionsBadge');
                    var list = document.getElementById('todaysActionsList');

                    var completed = 0;
                    var inProgress = 0;
                    var pending = 0;
                    blocks.forEach(function(b) {
                        var isDone = (b.status === 'Completed' || !!b.is_completed);
                        var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                        if (isDone) completed++;
                        else if (isInProg) inProgress++;
                        else pending++;
                    });

                    if (summaryText) {
                        if (blocks.length > 0) {
                            summaryText.style.display = 'block';
                            summaryText.textContent = blocks.length + " Mission(s) Today • " + completed + " Completed • " + inProgress + " In Progress • " + pending + " Pending";
                        } else {
                            summaryText.style.display = 'none';
                        }
                    }
                    if (badge) {
                        badge.textContent = blocks.length > 0 ? (blocks.length + " Today's Missions") : "No Mission Planned";
                    }
                    if (list) {
                        list.textContent = '';
                        if (blocks.length === 0) {
                            var emptyBox = document.createElement('div');
                            emptyBox.style.cssText = 'padding: 28px; text-align: center; border: 1px dashed var(--border-color); border-radius: var(--card-radius); background: rgba(255, 255, 255, 0.01);';

                            var emptyIcon = document.createElement('div');
                            emptyIcon.style.cssText = 'font-size: 24px; margin-bottom: 8px;';
                            emptyIcon.textContent = '📌';
                            emptyBox.appendChild(emptyIcon);

                            var emptyHeading = document.createElement('p');
                            emptyHeading.className = 'cnm-text-body';
                            emptyHeading.style.cssText = 'color: var(--text-primary); font-weight: 700; font-size: 15px; margin-bottom: 6px;';
                            emptyHeading.textContent = "No mission has been planned for today yet.";
                            emptyBox.appendChild(emptyHeading);

                            var emptyDesc = document.createElement('p');
                            emptyDesc.className = 'cnm-label-small';
                            emptyDesc.style.cssText = 'max-width: 500px; margin: 0 auto 12px auto; text-transform: none; letter-spacing: 0; color: var(--text-secondary); line-height: 1.6; font-size: 13px;';
                            emptyDesc.textContent = "Open Weekly Power Planner and add today's mission. Once you save it, your selected mission will appear here automatically.";
                            emptyBox.appendChild(emptyDesc);

                            var emptyBadge = document.createElement('span');
                            emptyBadge.className = 'cnm-label-small';
                            emptyBadge.style.cssText = 'color: var(--text-muted); font-weight: 700; background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); padding: 4px 14px; border-radius: 99px; display: inline-block;';
                            emptyBadge.textContent = "STATUS: WAITING FOR TODAY'S MISSION";
                            emptyBox.appendChild(emptyBadge);

                            list.appendChild(emptyBox);
                        } else {
                            blocks.forEach(function(b) {
                                var isDone = (b.status === 'Completed' || !!b.is_completed);
                                var isInProg = (!isDone && (b.status === 'In Progress' || b.status === 'Started'));
                                var icon = isDone ? '✓' : (isInProg ? '→' : '○');
                                var statusLabel = isDone ? 'COMPLETED' : (isInProg ? 'IN PROGRESS' : 'PENDING');
                                var statusBg = isDone ? 'rgba(16, 185, 129, 0.1)' : (isInProg ? 'rgba(212, 175, 55, 0.15)' : 'rgba(255, 255, 255, 0.04)');
                                var statusColor = isDone ? 'var(--primary-emerald)' : (isInProg ? 'var(--primary-gold)' : 'var(--text-muted)');
                                var borderAccent = isDone ? 'rgba(16, 185, 129, 0.25)' : (isInProg ? 'rgba(212, 175, 55, 0.25)' : 'var(--border-color)');
                                var subjName = b.subject || b.task_type || 'General';
                                var title = b.chapter || b.title || 'Planned Study Mission';
                                var desc = b.notes ? (' · ' + b.notes) : (b.duration ? (' · ' + b.duration + 'm') : '');

                                var itemCard = document.createElement('div');
                                itemCard.style.cssText = 'display: flex; align-items: center; justify-content: space-between; padding: 16px 18px; background: rgba(255,255,255,0.015); border: 1px solid ' + borderAccent + '; border-radius: var(--input-radius); width: 100%;';

                                var leftCol = document.createElement('div');
                                leftCol.style.cssText = 'display: flex; align-items: center; gap: 14px;';

                                var iconSpan = document.createElement('span');
                                iconSpan.style.cssText = 'font-size: 16px; font-weight: 800; color: ' + statusColor + '; width: 20px; text-align: center;';
                                iconSpan.textContent = icon;
                                leftCol.appendChild(iconSpan);

                                var textBlock = document.createElement('div');

                                var titleP = document.createElement('p');
                                titleP.className = 'cnm-text-body';
                                titleP.style.cssText = 'font-weight: 700; font-size: 14.5px; margin: 0; ' + (isDone ? 'text-decoration: line-through; color: var(--text-muted);' : 'color: var(--text-primary);');
                                titleP.textContent = title;
                                textBlock.appendChild(titleP);

                                var descP = document.createElement('p');
                                descP.className = 'cnm-label-small';
                                descP.style.cssText = 'font-size: 11px; margin-top: 3px; text-transform: none; letter-spacing: 0; color: var(--text-secondary);';
                                descP.textContent = subjName + desc;
                                textBlock.appendChild(descP);

                                leftCol.appendChild(textBlock);
                                itemCard.appendChild(leftCol);

                                var rightCol = document.createElement('div');
                                rightCol.style.cssText = 'text-align: right;';

                                var statusSpan = document.createElement('span');
                                statusSpan.className = 'cnm-label-small';
                                statusSpan.style.cssText = 'color: ' + statusColor + '; font-weight: 800; background: ' + statusBg + '; padding: 5px 14px; border-radius: 99px; display: inline-block; font-size: 11px;';
                                statusSpan.textContent = statusLabel;
                                rightCol.appendChild(statusSpan);

                                itemCard.appendChild(rightCol);
                                list.appendChild(itemCard);
                            });
                        }
                    }
                }

                function refreshMentorCard() {
                    fetch('/wp-json/cnm-dashboard/v1/dashboard/recommendation', {
                        headers: {
                            'X-WP-Nonce': (typeof wpApiSettings !== 'undefined') ? wpApiSettings.nonce : '<?php echo esc_js(wp_create_nonce("wp_rest")); ?>'
                        }
                    })
                    .then(function(res) { return res.ok ? res.json() : null; })
                    .then(function(data) {
                        if (data && data.success && data.next_best_action) {
                            updateCnmMentorCard(data.next_best_action);
                        }
                    })
                    .catch(function(err) {
                        console.warn('[Mentor Refresh Error]', err);
                    });
                }

                // Dynamically sync Section D (Today's Actions) & CNM Mentor Card when planner updates
                window.addEventListener('cnm:planner-updated', function(e) {
                    var planner = (e.detail && e.detail.planner) ? e.detail.planner : null;
                    if (planner) {
                        lastPlannerMap = planner;
                        renderTodaysActionsFromPlanner(planner);
                    }

                    // Authoritative Mentor Card refresh: use payload recommendation or fetch authoritative endpoint
                    if (e.detail && e.detail.next_best_action) {
                        updateCnmMentorCard(e.detail.next_best_action);
                    } else {
                        refreshMentorCard();
                    }
                });

                // Listen to SPA tab changes to ensure fresh UI when Dashboard tab is activated
                window.addEventListener('cnm:page:changed', function(e) {
                    if (e.detail && e.detail.targetId === 'dashboard') {
                        if (lastPlannerMap) {
                            renderTodaysActionsFromPlanner(lastPlannerMap);
                        }
                    }
                });
            });
            </script>
                    <!-- Edit Brain Dump Modal -->
                    <div id="editBrainDumpModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 480px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit Reflection Log</h3>
                            <input type="hidden" id="edit-dump-id">
                            
                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Stress Level</label>
                                <select id="edit-dump-stress" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Low">Low Stress</option>
                                    <option value="Medium">Medium Stress</option>
                                    <option value="High">High Stress</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Reflection Text</label>
                                <textarea id="edit-dump-text" rows="4" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 10px; font-size: 13px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditBrainDumpModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditBrainDump()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>

                    <!-- Edit Rewire Modal -->
                    <div id="editRewireModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 10000; justify-content: center; align-items: center; padding: 16px;">
                        <div class="cnm-card cnm-glass-card" style="width: 100%; max-width: 540px; padding: 24px; box-sizing: border-box; background: #1e293b; border: 1px solid var(--border-color); border-radius: 12px; overflow-y: auto; max-height: 90vh;">
                            <h3 style="color: #fff; font-size: 16px; font-weight: 800; margin: 0 0 16px 0;">Edit REWIRE Workout</h3>
                            <input type="hidden" id="edit-rewire-id">
                            
                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Category</label>
                                <select id="edit-rewire-category" class="cnm-input" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); color: #fff; border-radius: var(--input-radius);">
                                    <option value="Academics">Academics & Subject Gaps</option>
                                    <option value="Time Management">Time Management & Procrastination</option>
                                    <option value="Motivation">Motivation & Burnout</option>
                                    <option value="Exam Prep">Exam Preparation & Mock Tests</option>
                                    <option value="Focus Sessions">Distractions during Focus Sessions</option>
                                    <option value="Other">Other Obstacle</option>
                                </select>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Challenge Description</label>
                                <textarea id="edit-rewire-challenge" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Fixed Mindset Thought</label>
                                <textarea id="edit-rewire-fixed" rows="2" style="width: 100%; background: rgba(255, 77, 79, 0.03); border: 1px solid rgba(255, 77, 79, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 12px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Growth Mindset Reframe</label>
                                <textarea id="edit-rewire-growth" rows="2" style="width: 100%; background: rgba(16, 185, 129, 0.03); border: 1px solid rgba(16, 185, 129, 0.2); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="margin-bottom: 16px;">
                                <label style="display: block; font-size: 12px; color: var(--text-secondary); margin-bottom: 6px; font-weight: 600;">Direct Action Step</label>
                                <textarea id="edit-rewire-action" rows="2" style="width: 100%; background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: 6px; color: #fff; padding: 8px; font-size: 12.5px; resize: vertical; box-sizing: border-box; font-family: inherit; outline: none;"></textarea>
                            </div>

                            <div style="display: flex; justify-content: flex-end; gap: 12px;">
                                <button onclick="closeEditRewireModal()" style="background: rgba(255,255,255,0.05); color: #fff; border: 1px solid var(--border-color); padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Cancel</button>
                                <button onclick="submitEditRewire()" style="background: var(--primary-gold); color: #000; border: none; padding: 8px 16px; font-size: 13px; cursor: pointer; border-radius: 6px; font-weight: 600;">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </main>
            
        <?php
$courseRepoInst = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Database\CourseRepository::class) : null;
$accCourses = ($courseRepoInst && !empty($dto->studentId)) ? $courseRepoInst->getAccessibleCourses((int)$dto->studentId) : [];
$coursesWithLessonsData = [];
if ($courseRepoInst && !empty($accCourses)) {
    foreach ($accCourses as $ac) {
        $outline = $courseRepoInst->getCourseForStudent((int)$ac['id'], (int)$dto->studentId);
        $lesList = [];
        if (!empty($outline['sections'])) {
            foreach ($outline['sections'] as $sec) {
                if (!empty($sec['lessons'])) {
                    foreach ($sec['lessons'] as $les) {
                        $lesList[] = ['id' => (int)$les['id'], 'title' => $les['title']];
                    }
                }
            }
        }
        if (!empty($outline['unsectioned_lessons'])) {
            foreach ($outline['unsectioned_lessons'] as $les) {
                $lesList[] = ['id' => (int)$les['id'], 'title' => $les['title']];
            }
        }
        if (!empty($lesList)) {
            $coursesWithLessonsData[] = [
                'id' => (int)$ac['id'],
                'title' => $ac['title'],
                'lessons' => $lesList,
            ];
        }
    }
}
?>
<script>
window.cnmCoursesWithLessons = <?php echo json_encode($coursesWithLessonsData); ?>;
</script>

        <!-- Reusable Modal Dialog -->
        <dialog id="dialog"></dialog>

        <!-- Live Feedback Toast Notification -->
        <div id="toast" role="status" aria-live="polite"></div>

        <!-- Student Workspace Footer -->
        <footer>
            <span>CNM SYSTEM LABS</span>
            <span>A little clearer. A step forward.</span>
            <span>Student OS · Connected Active Workspace</span>
        </footer>
</div>
        </div>

<!-- Beta Student Feedback Modal -->
<?php echo cnm_view('components/feedback-modal', ['dto' => $dto]); ?>
