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
                    <small class="cnm-u-x3c372a cnm-u-x4342a5 cnm-u-xcdc34a cnm-u-x2ecb57 cnm-u-font-bold cnm-u-block cnm-u-x4feedf">
                        Next Learning Action
                    </small>
                    <?php if (!$isReinforce):
                        $nextStepSummary = $lesson['next_step_summary'] ?? [
                            'viewing' => ['status_label' => 'Not watched yet', 'state' => 'not_started'],
                            'first_attempt_check' => ['status_label' => 'No concept check on this lesson', 'state' => 'no_checkpoint'],
                            'later_practice' => ['status_label' => 'No practice after feedback or linked practice recorded yet', 'practice_retries_count' => 0],
                        ];
                    ?>
                        <div id="cnm-next-step-evidence-summary" class="cnm-u-x390758 cnm-u-x9800b6 cnm-u-x9d2155">
                            <div class="cnm-u-xe9e0e4 cnm-u-x3c372a cnm-u-x4342a5 cnm-u-xbd092b cnm-u-mb-2 cnm-u-font-bold">
                                Your learning progress on this concept
                            </div>
                            <div id="cnm-next-step-viewing-row" data-viewing-state="<?php echo esc_attr($nextStepSummary['viewing']['state'] ?? 'not_started'); ?>" class="cnm-u-xad2a2a cnm-u-x3e06b3 cnm-u-x4feedf cnm-u-flex cnm-u-items-start cnm-u-x63af93">
                                <span class="cnm-u-x3b2ea3 cnm-u-font-semi cnm-u-xc2bafe">1. Concept viewing:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['viewing']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-first-attempt-row" data-first-attempt-state="<?php echo esc_attr($nextStepSummary['first_attempt_check']['state'] ?? 'no_checkpoint'); ?>" class="cnm-u-xad2a2a cnm-u-x3e06b3 cnm-u-x4feedf cnm-u-flex cnm-u-items-start cnm-u-x63af93">
                                <span class="cnm-u-x3b2ea3 cnm-u-font-semi cnm-u-xc2bafe">2. First-attempt check (recorded):</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['first_attempt_check']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-later-practice-row" data-later-practice-retries="<?php echo esc_attr((string) ($nextStepSummary['later_practice']['practice_retries_count'] ?? 0)); ?>" class="cnm-u-xad2a2a cnm-u-x3e06b3 cnm-u-flex cnm-u-items-start cnm-u-x63af93">
                                <span class="cnm-u-x3b2ea3 cnm-u-font-semi cnm-u-xc2bafe">3. Later practice & retries:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['later_practice']['status_label'] ?? ''); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($chk && !$isChkCompleted): ?>
                        <div class="cnm-u-xf11276 cnm-u-font-semi cnm-u-x3e06b3 cnm-u-mb-2">
                            Check understanding: <?php echo esc_html($chk['title']); ?>
                        </div>
                        <p class="mini cnm-u-xf31d78">
                            Validate your conceptual understanding before moving to the next concept.
                        </p>
                        <button type="button" id="cnm-btn-next-check-understanding" class="btn primary cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-mb-2 cnm-u-minh-44">
                            Check understanding &rarr;
                        </button>
                    <?php endif; ?>
                    <div class="cnm-u-xf11276 cnm-u-font-semi cnm-u-x3e06b3 cnm-u-mb-2">
                        <?php echo esc_html($nextAction['title']); ?>
                    </div>
                    <p class="mini cnm-u-xf9c077">
                        <?php echo ($nextAction['type'] === 'next_lesson') ? 'Progress sequentially to solidify this chapter\'s concepts.' : 'You have completed all published lessons in this chapter.'; ?>
                    </p>
                    <a href="<?php echo esc_url($nextActionHref); ?>" class="btn <?php echo (!$chk || $isChkCompleted) ? 'primary' : ''; ?> cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44">
                        <?php echo esc_html($nextAction['label'] ?? 'Continue →'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if (!$isReinforce && empty($lesson['linked_practice_lesson'])): 
                $handoffStatus = $lesson['practice_handoff']['status'] ?? 'not_published';
                $isUnentitled = ($handoffStatus === 'unentitled');
            ?>
                <!-- Honest Practice Availability State (Matches Approved Board 4) -->
                <div class="card cnm-u-x872b66 cnm-u-xb26aec cnm-u-x1d1c39 cnm-u-xbc7412 cnm-u-x41655f" id="cnm-practice-not-published-card" data-handoff-status="<?php echo esc_attr($handoffStatus); ?>">
                    <div class="eyebrow cnm-u-xe9e0e4 cnm-u-x614935 cnm-u-x4342a5 cnm-u-xbd092b cnm-u-mb-1 cnm-u-font-bold">REINFORCE Practice Link</div>
                    <strong class="cnm-u-block cnm-u-x2f0799 cnm-u-xdf6710 cnm-u-x4feedf">Related practice is not published yet.</strong>
                    <p class="mini cnm-u-xf31d78 cnm-u-x614935 cnm-u-xad2a2a cnm-u-xc09af2">
                        <?php if ($isUnentitled): ?>
                            Related practice is not published yet for your current plan (REINFORCE access required). Continue with available concept lessons or return to your chapter or plan.
                        <?php else: ?>
                            No published REINFORCE problem set is canonically linked to this concept yet. Continue with available concept resources, revisit the explanation, or return to your chapter or plan.
                        <?php endif; ?>
                    </p>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                        <button type="button" id="cnm-btn-unavailable-revisit-explanation" class="btn cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44 cnm-u-x76ed9a">
                            Revisit explanation
                        </button>
                        <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-unavailable-return-chapter" class="btn cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44 cnm-u-x76ed9a">
                            Return to chapter
                        </a>
                        <?php if ($primaryReturnKey !== 'chapter_map'): ?>
                            <a href="<?php echo esc_url($primaryReturnUrl); ?>" id="cnm-btn-unavailable-return-origin" class="btn primary cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44 cnm-u-x76ed9a">
                                &larr; <?php echo esc_html($primaryReturnLabel); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($hasLinkedPractice): ?>
                <div class="card cnm-rcx-lock-in-card cnm-u-x872b66 cnm-u-xb26aec cnm-u-mb-0" id="cnm-practice-handoff-card" data-handoff-status="available" data-link-source="<?php echo esc_attr($lesson['practice_handoff']['link_source'] ?? 'linked_practice_lesson_id'); ?>">
                    <div class="eyebrow cnm-u-xe9e0e4 cnm-u-x3c372a cnm-u-x4342a5 cnm-u-xcedb2e cnm-u-mb-1 cnm-u-x6b1af0">⚡ LOCK IT IN · REINFORCE HANDOFF</div>
                    <strong id="cnm-handoff-practice-title" class="cnm-u-block cnm-u-x2f0799 cnm-u-xdf6710 cnm-u-mb-2"><?php echo esc_html($lesson['linked_practice_lesson']['title']); ?></strong>
                    <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-x2d98ad">
                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-handoff-attempt-problem" class="btn primary cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44 cnm-u-x76ed9a cnm-u-font-bold">⚡ Attempt problem in REINFORCE &rarr;</a>
                        <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-handoff-solution-lesson" class="btn cnm-u-w-full cnm-u-x9da40e cnm-u-justify-center cnm-u-minh-44 cnm-u-x76ed9a cnm-u-font-semi">View worked solution lesson &rarr;</a>
                    </div>
                    <p class="mini cnm-u-m-0 cnm-u-x614935 cnm-u-x7a4594 cnm-u-xc09af2">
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
                                <?php if ($isLessonDone): ?><span class="cnm-u-x3cc0ca">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                                <?php echo esc_html($cLesson['title']); ?>
                            </span>
                            <?php if ($cDuration > 0): ?>
                                <small class="cnm-u-x3b2ea3"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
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
                <p class="mini cnm-u-xf9c077">Your question is linked to this exact moment so your faculty has full context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text cnm-u-font-semi cnm-u-xbcb0a0">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" class="cnm-u-hidden cnm-u-xb26aec cnm-u-xcd6488 cnm-u-xda0a5f">
                    <!-- Stable Context Pill -->
                    <div id="cnm-doubt-context-indicator" class="cnm-doubt-context-pill">
                        <span>Linking doubt to: <?php echo esc_html($lesson['title']); ?> @ <span id="cnm-doubt-locked-time">00:00</span></span>
                    </div>

                    <div id="cnm-doubt-form-error" class="cnm-u-hidden cnm-u-x155aa5 cnm-u-x52457a cnm-u-xdafa35 cnm-u-xb08f71 cnm-u-xcb92ec cnm-u-x2d98ad"></div>
                    <div id="cnm-doubt-form-success" class="cnm-u-hidden cnm-u-x83b80b cnm-u-x53abad cnm-u-x254d0c cnm-u-xb08f71 cnm-u-xcb92ec cnm-u-x2d98ad"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question...">

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or concept where you are stuck..." rows="3"></textarea>

                    <!-- Explicit Share Preview Box before Faculty Submission -->
                    <div id="cnm-doubt-share-preview-box" class="cnm-u-hidden cnm-u-x19ab41 cnm-u-x7ffe05 cnm-u-x76ed9a cnm-u-x96bfe9 cnm-u-x2d98ad">
                        <div class="cnm-u-xce94de cnm-u-font-bold cnm-u-mb-1">Share Preview (Visible to Faculty upon submission):</div>
                        <div class="cnm-u-x614935 cnm-u-mb-1">Lesson: <strong class="cnm-u-x2f0799"><?php echo esc_html($lesson['title']); ?></strong> · Timestamp: <strong id="cnm-doubt-preview-time" class="cnm-u-xce94de">00:00</strong></div>
                        <div id="cnm-doubt-preview-title" class="cnm-u-font-semi cnm-u-x2f0799"></div>
                        <div id="cnm-doubt-preview-body" class="cnm-u-x614935 cnm-u-xaeb83f"></div>
                    </div>

                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                        <span id="cnm-doubt-local-draft-badge" class="mini cnm-u-x614935">Private draft until submitted</span>
                        <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-2 cnm-u-flex-wrap">
                            <button type="button" id="cnm-btn-preview-doubt" class="btn">Preview Share</button>
                            <button type="button" id="cnm-btn-discard-doubt" class="btn cnm-u-hidden cnm-u-xdafa35" title="Discard local pending request. Does not delete any records that may have already been saved on the server.">Discard Pending Request</button>
                            <button type="button" id="cnm-btn-cancel-doubt" class="btn">Cancel</button>
                            <button type="button" id="cnm-btn-submit-doubt" class="btn primary">Submit Doubt</button>
                        </div>
                    </div>
                </div>

                <!-- Existing Doubts List -->
                <div id="cnm-doubts-list-container" data-no-i18n="1" class="cnm-u-mt-4 cnm-u-flex cnm-u-flex-col cnm-u-xa6798b">
                    <?php if (!empty($doubts)): ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];
                        ?>
                            <div id="student-doubt-<?php echo esc_attr($dId); ?>" class="cnm-student-doubt-card cnm-doubt-row cnm-u-x19ab41 cnm-u-xbc7412 cnm-u-xb08f71 cnm-u-x96bfe9" data-doubt-id="<?php echo esc_attr($dId); ?>">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">
                                    <strong class="cnm-u-x3e06b3"><?php echo esc_html($d['title']); ?></strong>
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-doubt-status-pill"><?php echo esc_html(strtoupper($dStatus)); ?></span>
                                </div>
                                <p class="mini cnm-u-xee3d77"><?php echo esc_html(wp_strip_all_tags(mb_strimwidth((string) ($d['content'] ?? ''), 0, 110, '...'))); ?></p>
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                    <button type="button" class="btn sm cnm-btn-toggle-student-thread" data-doubt-id="<?php echo esc_attr($dId); ?>">View Thread (<?php echo count($dReplies); ?>)</button>
                                    <button type="button" class="btn sm cnm-btn-open-doubt-in-drawer" data-doubt-id="<?php echo esc_attr($dId); ?>">Open in Drawer</button>
                                </div>
                                <div id="student-thread-<?php echo esc_attr($dId); ?>" class="cnm-student-thread-box cnm-u-hidden cnm-u-x54d32d cnm-u-x885f72 cnm-u-xe82e48">
                                    <div class="mini cnm-u-x2f0799 cnm-u-mb-2 cnm-u-x17d8c5"><?php echo esc_html($d['content'] ?? ''); ?></div>
                                    <div class="cnm-student-thread-replies cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-u-x2d98ad">
                                        <?php if (empty($dReplies)): ?>
                                            <div class="mini cnm-u-xbf045a">Submitted &middot; Awaiting faculty reply.</div>
                                        <?php else: ?>
                                            <?php foreach ($dReplies as $rep):
                                                $isInstr = !empty($rep['is_instructor_reply']);
                                            ?>
                                                <div style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                    <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; margin-bottom: 2px;">
                                                        <?php echo $isInstr ? 'Faculty / Support Reply' : 'Your Follow-up'; ?>
                                                    </div>
                                                    <div class="mini cnm-u-x2f0799 cnm-u-x17d8c5"><?php echo esc_html($rep['content'] ?? ''); ?></div>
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
