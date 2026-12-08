<?php
/**
 * Lesson Player Partial — Right Sidebar (Next Learning Action, Chapter Outline & Contextual Doubts)
 */
?>
        <!-- Right Column: Next Learning Action, Chapter Navigation & Contextual Doubts -->
        <div class="stack">
            <!-- Next Learning Action Card (One relevant next action: Check understanding OR Continue) -->
            <?php if (!empty($nextAction)):
                $nextActionHref = (string) ($nextAction['url'] ?? '');
                if (($nextAction['type'] ?? '') === 'next_lesson' && !empty($returnQueryArgs)) {
                    $nextActionHref = add_query_arg($returnQueryArgs, $nextActionHref);
                } elseif (($nextAction['type'] ?? '') === 'course_outline') {
                    $nextActionHref = $chapterReturnUrl;
                }
            ?>
                <div class="cnm-next-action-card" id="cnm-choose-next-step-card">
                    <small class="cnm-s-c-gold cnm-s-tt-uppercase cnm-u-text-10 cnm-s-ls-1px-2 cnm-u-font-bold cnm-u-block cnm-s-mb-6px">
                        Next Learning Action
                    </small>
                    <?php if (!$isReinforce):
                        $nextStepSummary = $lesson['next_step_summary'] ?? [
                            'viewing' => ['status_label' => 'Not watched yet', 'state' => 'not_started'],
                            'first_attempt_check' => ['status_label' => 'No concept check on this lesson', 'state' => 'no_checkpoint'],
                            'later_practice' => ['status_label' => 'No practice after feedback or linked practice recorded yet', 'practice_retries_count' => 0],
                        ];
                    ?>
                        <div id="cnm-next-step-evidence-summary" class="cnm-s-mb-14px cnm-s-pb-12px cnm-s-bb-1px-solid-line">
                            <div class="cnm-s-fs-11px cnm-s-c-gold cnm-s-tt-uppercase cnm-s-ls-0p05em cnm-u-mb-2 cnm-u-font-bold">
                                Your learning progress on this concept
                            </div>
                            <div id="cnm-next-step-viewing-row" data-viewing-state="<?php echo esc_attr($nextStepSummary['viewing']['state'] ?? 'not_started'); ?>" class="cnm-s-fs-12p5px cnm-s-c-text cnm-s-mb-6px cnm-u-flex cnm-u-items-start cnm-s-g-6px">
                                <span class="cnm-s-c-muted cnm-u-font-semi cnm-u-shrink-0">1. Concept viewing:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['viewing']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-first-attempt-row" data-first-attempt-state="<?php echo esc_attr($nextStepSummary['first_attempt_check']['state'] ?? 'no_checkpoint'); ?>" class="cnm-s-fs-12p5px cnm-s-c-text cnm-s-mb-6px cnm-u-flex cnm-u-items-start cnm-s-g-6px">
                                <span class="cnm-s-c-muted cnm-u-font-semi cnm-u-shrink-0">2. First-attempt check (recorded):</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['first_attempt_check']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-later-practice-row" data-later-practice-retries="<?php echo esc_attr((string) ($nextStepSummary['later_practice']['practice_retries_count'] ?? 0)); ?>" class="cnm-s-fs-12p5px cnm-s-c-text cnm-u-flex cnm-u-items-start cnm-s-g-6px">
                                <span class="cnm-s-c-muted cnm-u-font-semi cnm-u-shrink-0">3. Later practice & retries:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['later_practice']['status_label'] ?? ''); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($chk && !$isChkCompleted): ?>
                        <div class="cnm-s-fs-15px cnm-u-font-semi cnm-s-c-text cnm-u-mb-2">
                            Check understanding: <?php echo esc_html($chk['title']); ?>
                        </div>
                        <p class="mini cnm-s-m-0-0-12px-0">
                            Validate your conceptual understanding before moving to the next concept.
                        </p>
                        <button type="button" id="cnm-btn-next-check-understanding" class="btn primary cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-mb-2 cnm-u-minh-44">
                            Check understanding &rarr;
                        </button>
                    <?php endif; ?>
                    <div class="cnm-s-fs-15px cnm-u-font-semi cnm-s-c-text cnm-u-mb-2">
                        <?php echo esc_html($nextAction['title']); ?>
                    </div>
                    <p class="mini cnm-s-m-0-0-14px-0">
                        <?php echo ($nextAction['type'] === 'next_lesson') ? 'Progress sequentially to solidify this chapter\'s concepts.' : 'You have completed all published lessons in this chapter.'; ?>
                    </p>
                    <a href="<?php echo esc_url($nextActionHref); ?>" class="btn <?php echo (!$chk || $isChkCompleted) ? 'primary' : ''; ?> cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44">
                        <?php echo esc_html($nextAction['label'] ?? 'Continue →'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if (!$isReinforce && empty($lesson['linked_practice_lesson'])): 
                $handoffStatus = $lesson['practice_handoff']['status'] ?? 'not_published';
                $isUnentitled = ($handoffStatus === 'unentitled');
            ?>
                <!-- Honest Practice Availability State (Matches Approved Board 4) -->
                <div class="card cnm-s-p-16px cnm-s-mt-14px cnm-s-bg-lp-card-bg-surface-card cnm-s-b-1px-solid-line cnm-s-rad-14px" id="cnm-practice-not-published-card" data-handoff-status="<?php echo esc_attr($handoffStatus); ?>">
                    <div class="eyebrow cnm-s-fs-11px cnm-s-c-lp-muted-ink-soft cnm-s-tt-uppercase cnm-s-ls-0p05em cnm-u-mb-1 cnm-u-font-bold">REINFORCE Practice Link</div>
                    <strong class="cnm-u-block cnm-s-c-text-ink-primary cnm-s-fs-14px cnm-s-mb-6px">Related practice is not published yet.</strong>
                    <p class="mini cnm-s-m-0-0-12px-0 cnm-s-c-lp-muted-ink-soft cnm-s-fs-12p5px cnm-s-lh-1p5">
                        <?php if ($isUnentitled): ?>
                            Related practice is not published yet for your current plan (REINFORCE access required). Continue with available concept lessons or return to your chapter or plan.
                        <?php else: ?>
                            No published REINFORCE problem set is canonically linked to this concept yet. Continue with available concept resources, revisit the explanation, or return to your chapter or plan.
                        <?php endif; ?>
                    </p>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <button type="button" id="cnm-btn-unavailable-revisit-explanation" class="btn cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44 cnm-s-rad-8px">
                            Revisit explanation
                        </button>
                        <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-unavailable-return-chapter" class="btn cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44 cnm-s-rad-8px">
                            Return to chapter
                        </a>
                        <?php if ($primaryReturnKey !== 'chapter_map'): ?>
                            <a href="<?php echo esc_url($primaryReturnUrl); ?>" id="cnm-btn-unavailable-return-origin" class="btn primary cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44 cnm-s-rad-8px">
                                &larr; <?php echo esc_html($primaryReturnLabel); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($hasLinkedPractice): ?>
                <div class="card cnm-rcx-lock-in-card cnm-s-p-16px cnm-s-mt-14px cnm-u-mb-0" id="cnm-practice-handoff-card" data-handoff-status="available" data-link-source="<?php echo esc_attr($lesson['practice_handoff']['link_source'] ?? 'linked_practice_lesson_id'); ?>">
                    <div class="eyebrow cnm-s-fs-11px cnm-s-c-gold cnm-s-tt-uppercase cnm-s-ls-0p06em cnm-u-mb-1 cnm-s-fw-800">⚡ LOCK IT IN · REINFORCE HANDOFF</div>
                    <strong id="cnm-handoff-practice-title" class="cnm-u-block cnm-s-c-text-ink-primary cnm-s-fs-14px cnm-u-mb-2"><?php echo esc_html($lesson['linked_practice_lesson']['title']); ?></strong>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-s-mb-10px">
                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-handoff-attempt-problem" class="btn primary cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44 cnm-s-rad-8px cnm-u-font-bold">⚡ Attempt problem in REINFORCE &rarr;</a>
                        <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-handoff-solution-lesson" class="btn cnm-u-w-full cnm-s-bs-border-box cnm-u-justify-center cnm-u-minh-44 cnm-s-rad-8px cnm-u-font-semi">View worked solution lesson &rarr;</a>
                    </div>
                    <p class="mini cnm-u-m-0 cnm-s-c-lp-muted-ink-soft cnm-s-fs-12px cnm-s-lh-1p5">
                        Attempt problem opens independent problem-solving first. Viewing a worked solution is recorded separately and never overwrites an earlier independent attempt.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Desktop Chapter Syllabus Navigation -->
            <div class="card cnm-desktop-chapter-nav">
                <div class="section-head cnm-u-mb-3">
                    <h3>In this chapter</h3>
                </div>
                <div class="lesson-nav">
                    <?php foreach ($allCourseLessons as $idx => $cLesson): 
                        $cId = (int) $cLesson['id'];
                        $isSelected = ($cId === (int) $lesson['id']);
                        $isLessonDone = !empty($cLesson['is_completed']);
                        $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
                        $cDesktopHref = !empty($returnQueryArgs)
                            ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $cId))
                            : site_url('/dashboard/courses/lesson/' . $cId . $previewSuffix);
                    ?>
                        <a href="<?php echo esc_url($cDesktopHref); ?>" class="btn text <?php echo $isSelected ? 'selected' : ''; ?>" style="display: flex; justify-content: space-between; align-items: center; width: 100%; text-align: left; padding: 14px 10px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? 'rgba(242, 184, 75, 0.12)' : 'transparent'; ?>; text-decoration: none;">
                            <span>
                                <?php if ($isLessonDone): ?><span class="cnm-s-c-green-2">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                                <?php echo esc_html($cLesson['title']); ?>
                            </span>
                            <?php if ($cDuration > 0): ?>
                                <small class="cnm-s-c-muted"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Contextual Timestamped Doubt Creation -->
            <div class="card" id="cnm-doubt-card">
                <div class="section-head cnm-u-mb-2">
                    <h3>Something unclear?</h3>
                </div>
                <p class="mini cnm-s-m-0-0-14px-0">Your question is linked to this exact moment so your faculty has full context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text cnm-u-font-semi cnm-s-p-0">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" class="cnm-u-hidden cnm-s-mt-14px cnm-s-pt-14px cnm-s-bt-1px-solid-line">
                    <!-- Stable Context Pill -->
                    <div id="cnm-doubt-context-indicator" class="cnm-doubt-context-pill">
                        <span>Linking doubt to: <?php echo esc_html($lesson['title']); ?> @ <span id="cnm-doubt-locked-time">00:00</span></span>
                    </div>

                    <div id="cnm-doubt-form-error" class="cnm-u-hidden cnm-s-bg-rgba-239-68-68-0p15 cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-u-text-error cnm-s-rad-6px cnm-s-p-8px cnm-s-mb-10px"></div>
                    <div id="cnm-doubt-form-success" class="cnm-u-hidden cnm-s-bg-rgba-16-185-129-0p15 cnm-s-b-1px-solid-rgba-16-185-129-0p3 cnm-u-text-success cnm-s-rad-6px cnm-s-p-8px cnm-s-mb-10px"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question...">

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or concept where you are stuck..." rows="3"></textarea>

                    <!-- Explicit Share Preview Box before Faculty Submission -->
                    <div id="cnm-doubt-share-preview-box" class="cnm-u-hidden cnm-s-bg-lp-inset-bg-surface-page cnm-s-b-1px-solid-rgba-242-184-75-0p4 cnm-s-rad-8px cnm-s-p-10px-12px cnm-s-mb-10px">
                        <div class="cnm-s-c-gold-gold-text cnm-u-font-bold cnm-u-mb-1">Share Preview (Visible to Faculty upon submission):</div>
                        <div class="cnm-s-c-lp-muted-ink-soft cnm-u-mb-1">Lesson: <strong class="cnm-s-c-text-ink-primary"><?php echo esc_html($lesson['title']); ?></strong> · Timestamp: <strong id="cnm-doubt-preview-time" class="cnm-s-c-gold-gold-text">00:00</strong></div>
                        <div id="cnm-doubt-preview-title" class="cnm-u-font-semi cnm-s-c-text-ink-primary"></div>
                        <div id="cnm-doubt-preview-body" class="cnm-s-c-lp-muted-ink-soft cnm-s-mt-2px"></div>
                    </div>

                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                        <span id="cnm-doubt-local-draft-badge" class="mini cnm-s-c-lp-muted-ink-soft">Private draft until submitted</span>
                        <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-preview-doubt" class="btn">Preview Share</button>
                            <button type="button" id="cnm-btn-discard-doubt" class="btn cnm-u-hidden cnm-u-text-error" title="Discard local pending request. Does not delete any records that may have already been saved on the server.">Discard Pending Request</button>
                            <button type="button" id="cnm-btn-cancel-doubt" class="btn">Cancel</button>
                            <button type="button" id="cnm-btn-submit-doubt" class="btn primary">Submit Doubt</button>
                        </div>
                    </div>
                </div>

                <!-- Existing Doubts List -->
                <div id="cnm-doubts-list-container" data-no-i18n="1" class="cnm-u-mt-4 cnm-u-flex cnm-u-flex-col cnm-s-g-10px">
                    <?php if (!empty($doubts)): ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];
                        ?>
                            <div id="student-doubt-<?php echo esc_attr($dId); ?>" class="cnm-student-doubt-card cnm-doubt-row cnm-s-bg-lp-inset-bg-surface-page cnm-s-b-1px-solid-line cnm-s-rad-6px cnm-s-p-10px-12px" data-doubt-id="<?php echo esc_attr($dId); ?>">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">
                                    <strong class="cnm-s-c-text"><?php echo esc_html($d['title']); ?></strong>
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-doubt-status-pill"><?php echo esc_html(strtoupper($dStatus)); ?></span>
                                </div>
                                <p class="mini cnm-s-m-0-0-8px-0"><?php echo esc_html(wp_strip_all_tags(mb_strimwidth((string) ($d['content'] ?? ''), 0, 110, '...'))); ?></p>
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                    <button type="button" class="btn sm cnm-btn-toggle-student-thread" data-doubt-id="<?php echo esc_attr($dId); ?>">View Thread (<?php echo count($dReplies); ?>)</button>
                                    <button type="button" class="btn sm cnm-btn-open-doubt-in-drawer" data-doubt-id="<?php echo esc_attr($dId); ?>">Open in Drawer</button>
                                </div>
                                <div id="student-thread-<?php echo esc_attr($dId); ?>" class="cnm-student-thread-box cnm-u-hidden cnm-s-mt-10px cnm-s-pt-10px cnm-s-bt-1px-solid-lp-border-surface-border-mid">
                                    <div class="mini cnm-s-c-text-ink-primary cnm-u-mb-2 cnm-s-ws-pre-wrap"><?php echo esc_html($d['content'] ?? ''); ?></div>
                                    <div class="cnm-student-thread-replies cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-s-mb-10px">
                                        <?php if (empty($dReplies)): ?>
                                            <div class="mini cnm-s-c-muted-ink-subtle">Submitted &middot; Awaiting faculty reply.</div>
                                        <?php else: ?>
                                            <?php foreach ($dReplies as $rep):
                                                $isInstr = !empty($rep['is_instructor_reply']);
                                            ?>
                                                <div style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                    <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; margin-bottom: 2px;">
                                                        <?php echo $isInstr ? 'Faculty / Support Reply' : 'Your Follow-up'; ?>
                                                    </div>
                                                    <div class="mini cnm-s-c-text-ink-primary cnm-s-ws-pre-wrap"><?php echo esc_html($rep['content'] ?? ''); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($dStatus !== 'resolved'): ?>
                                        <button type="button" class="btn sm primary cnm-btn-student-resolve" data-doubt-id="<?php echo esc_attr($dId); ?>">Mark Resolved</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
