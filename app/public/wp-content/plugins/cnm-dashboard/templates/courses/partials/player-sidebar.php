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
                    <small style="color: var(--gold); text-transform: uppercase; font-size: 10px; letter-spacing: 1px; font-weight: 700; display: block; margin-bottom: 6px;">
                        Next Learning Action
                    </small>
                    <?php if (!$isReinforce):
                        $nextStepSummary = $lesson['next_step_summary'] ?? [
                            'viewing' => ['status_label' => 'Not watched yet', 'state' => 'not_started'],
                            'first_attempt_check' => ['status_label' => 'No concept check on this lesson', 'state' => 'no_checkpoint'],
                            'later_practice' => ['status_label' => 'No practice after feedback or linked practice recorded yet', 'practice_retries_count' => 0],
                        ];
                    ?>
                        <div id="cnm-next-step-evidence-summary" style="margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid var(--line);">
                            <div style="font-size: 11px; color: var(--gold); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px; font-weight: 700;">
                                Your learning progress on this concept
                            </div>
                            <div id="cnm-next-step-viewing-row" data-viewing-state="<?php echo esc_attr($nextStepSummary['viewing']['state'] ?? 'not_started'); ?>" style="font-size: 12.5px; color: var(--text); margin-bottom: 6px; display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">1. Concept viewing:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['viewing']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-first-attempt-row" data-first-attempt-state="<?php echo esc_attr($nextStepSummary['first_attempt_check']['state'] ?? 'no_checkpoint'); ?>" style="font-size: 12.5px; color: var(--text); margin-bottom: 6px; display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">2. First-attempt check (recorded):</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['first_attempt_check']['status_label'] ?? ''); ?></span>
                            </div>
                            <div id="cnm-next-step-later-practice-row" data-later-practice-retries="<?php echo esc_attr((string) ($nextStepSummary['later_practice']['practice_retries_count'] ?? 0)); ?>" style="font-size: 12.5px; color: var(--text); display: flex; align-items: flex-start; gap: 6px;">
                                <span style="color: var(--muted); font-weight: 600; flex-shrink: 0;">3. Later practice & retries:</span>
                                <span class="cnm-evidence-text"><?php echo esc_html($nextStepSummary['later_practice']['status_label'] ?? ''); ?></span>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($chk && !$isChkCompleted): ?>
                        <div style="font-size: 15px; font-weight: 600; color: var(--text); margin-bottom: 8px;">
                            Check understanding: <?php echo esc_html($chk['title']); ?>
                        </div>
                        <p class="mini" style="margin: 0 0 12px 0;">
                            Validate your conceptual understanding before moving to the next concept.
                        </p>
                        <button type="button" id="cnm-btn-next-check-understanding" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; margin-bottom: 8px; min-height: 44px;">
                            Check understanding &rarr;
                        </button>
                    <?php endif; ?>
                    <div style="font-size: 15px; font-weight: 600; color: var(--text); margin-bottom: 8px;">
                        <?php echo esc_html($nextAction['title']); ?>
                    </div>
                    <p class="mini" style="margin: 0 0 14px 0;">
                        <?php echo ($nextAction['type'] === 'next_lesson') ? 'Progress sequentially to solidify this chapter\'s concepts.' : 'You have completed all published lessons in this chapter.'; ?>
                    </p>
                    <a href="<?php echo esc_url($nextActionHref); ?>" class="btn <?php echo (!$chk || $isChkCompleted) ? 'primary' : ''; ?>" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px;">
                        <?php echo esc_html($nextAction['label'] ?? 'Continue →'); ?>
                    </a>
                </div>
            <?php endif; ?>

            <?php if (!$isReinforce && empty($lesson['linked_practice_lesson'])): 
                $handoffStatus = $lesson['practice_handoff']['status'] ?? 'not_published';
                $isUnentitled = ($handoffStatus === 'unentitled');
            ?>
                <!-- Honest Practice Availability State (Matches Approved Board 4) -->
                <div class="card" id="cnm-practice-not-published-card" data-handoff-status="<?php echo esc_attr($handoffStatus); ?>" style="padding: 16px; margin-top: 14px; background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid var(--line); border-radius: 14px;">
                    <div class="eyebrow" style="font-size: 11px; color: var(--cnm-lp-muted, #BBC7D8); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; font-weight: 700;">REINFORCE Practice Link</div>
                    <strong style="display: block; color: var(--text, #F4F7FC); font-size: 14px; margin-bottom: 6px;">Related practice is not published yet.</strong>
                    <p class="mini" style="margin: 0 0 12px 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 12.5px; line-height: 1.5;">
                        <?php if ($isUnentitled): ?>
                            Related practice is not published yet for your current plan (REINFORCE access required). Continue with available concept lessons or return to your chapter or plan.
                        <?php else: ?>
                            No published REINFORCE problem set is canonically linked to this concept yet. Continue with available concept resources, revisit the explanation, or return to your chapter or plan.
                        <?php endif; ?>
                    </p>
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <button type="button" id="cnm-btn-unavailable-revisit-explanation" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                            Revisit explanation
                        </button>
                        <a href="<?php echo esc_url($chapterReturnUrl); ?>" id="cnm-btn-unavailable-return-chapter" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                            Return to chapter
                        </a>
                        <?php if ($primaryReturnKey !== 'chapter_map'): ?>
                            <a href="<?php echo esc_url($primaryReturnUrl); ?>" id="cnm-btn-unavailable-return-origin" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px;">
                                &larr; <?php echo esc_html($primaryReturnLabel); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php elseif ($hasLinkedPractice): ?>
                <div class="card cnm-rcx-lock-in-card" id="cnm-practice-handoff-card" data-handoff-status="available" data-link-source="<?php echo esc_attr($lesson['practice_handoff']['link_source'] ?? 'linked_practice_lesson_id'); ?>" style="padding: 16px; margin-top: 14px; margin-bottom: 0;">
                    <div class="eyebrow" style="font-size: 11px; color: var(--gold); text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 4px; font-weight: 800;">⚡ LOCK IT IN · REINFORCE HANDOFF</div>
                    <strong id="cnm-handoff-practice-title" style="display: block; color: var(--text, #F4F7FC); font-size: 14px; margin-bottom: 8px;"><?php echo esc_html($lesson['linked_practice_lesson']['title']); ?></strong>
                    <div style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;">
                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-handoff-attempt-problem" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px; font-weight: 700;">⚡ Attempt problem in REINFORCE &rarr;</a>
                        <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-handoff-solution-lesson" class="btn" style="width: 100%; box-sizing: border-box; justify-content: center; min-height: 44px; border-radius: 8px; font-weight: 600;">View worked solution lesson &rarr;</a>
                    </div>
                    <p class="mini" style="margin: 0; color: var(--cnm-lp-muted, #BBC7D8); font-size: 12px; line-height: 1.5;">
                        Attempt problem opens independent problem-solving first. Viewing a worked solution is recorded separately and never overwrites an earlier independent attempt.
                    </p>
                </div>
            <?php endif; ?>

            <!-- Desktop Chapter Syllabus Navigation -->
            <div class="card cnm-desktop-chapter-nav">
                <div class="section-head" style="margin-bottom: 12px;">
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
                                <?php if ($isLessonDone): ?><span style="color: var(--green);">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                                <?php echo esc_html($cLesson['title']); ?>
                            </span>
                            <?php if ($cDuration > 0): ?>
                                <small style="color: var(--muted);"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Contextual Timestamped Doubt Creation -->
            <div class="card" id="cnm-doubt-card">
                <div class="section-head" style="margin-bottom: 8px;">
                    <h3>Something unclear?</h3>
                </div>
                <p class="mini" style="margin: 0 0 14px 0;">Your question is linked to this exact moment so your faculty has full context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text" style="font-weight: 600; padding: 0;">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line);">
                    <!-- Stable Context Pill -->
                    <div id="cnm-doubt-context-indicator" class="cnm-doubt-context-pill">
                        <span>Linking doubt to: <?php echo esc_html($lesson['title']); ?> @ <span id="cnm-doubt-locked-time">00:00</span></span>
                    </div>

                    <div id="cnm-doubt-form-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 8px; margin-bottom: 10px;"></div>
                    <div id="cnm-doubt-form-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 8px; margin-bottom: 10px;"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question...">

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or concept where you are stuck..." rows="3"></textarea>

                    <!-- Explicit Share Preview Box before Faculty Submission -->
                    <div id="cnm-doubt-share-preview-box" style="display: none; background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid rgba(242,184,75,0.4); border-radius: 8px; padding: 10px 12px; margin-bottom: 10px;">
                        <div style="color: var(--gold, #F2B84B); font-weight: 700; margin-bottom: 4px;">Share Preview (Visible to Faculty upon submission):</div>
                        <div style="color: var(--cnm-lp-muted, #BBC7D8); margin-bottom: 4px;">Lesson: <strong style="color: var(--text, #F4F7FC);"><?php echo esc_html($lesson['title']); ?></strong> · Timestamp: <strong id="cnm-doubt-preview-time" style="color: var(--gold, #F2B84B);">00:00</strong></div>
                        <div id="cnm-doubt-preview-title" style="font-weight: 600; color: var(--text, #F4F7FC);"></div>
                        <div id="cnm-doubt-preview-body" style="color: var(--cnm-lp-muted, #BBC7D8); margin-top: 2px;"></div>
                    </div>

                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <span id="cnm-doubt-local-draft-badge" class="mini" style="color: var(--cnm-lp-muted, #BBC7D8);">Private draft until submitted</span>
                        <div style="display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                            <button type="button" id="cnm-btn-preview-doubt" class="btn">Preview Share</button>
                            <button type="button" id="cnm-btn-discard-doubt" class="btn" style="display: none; color: #f87171;" title="Discard local pending request. Does not delete any records that may have already been saved on the server.">Discard Pending Request</button>
                            <button type="button" id="cnm-btn-cancel-doubt" class="btn">Cancel</button>
                            <button type="button" id="cnm-btn-submit-doubt" class="btn primary">Submit Doubt</button>
                        </div>
                    </div>
                </div>

                <!-- Existing Doubts List -->
                <div id="cnm-doubts-list-container" data-no-i18n="1" style="margin-top: 16px; display: flex; flex-direction: column; gap: 10px;">
                    <?php if (!empty($doubts)): ?>
                        <?php foreach ($doubts as $d):
                            $dId = (int) ($d['id'] ?? 0);
                            $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                            $dReplies = !empty($d['replies']) && is_array($d['replies']) ? $d['replies'] : [];
                        ?>
                            <div id="student-doubt-<?php echo esc_attr($dId); ?>" class="cnm-student-doubt-card cnm-doubt-row" data-doubt-id="<?php echo esc_attr($dId); ?>" style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--line); border-radius: 6px; padding: 10px 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;">
                                    <strong style="color: var(--text);"><?php echo esc_html($d['title']); ?></strong>
                                    <span class="tag <?php echo $dStatus === 'answered' ? 'gold' : ''; ?> cnm-doubt-status-pill"><?php echo esc_html(strtoupper($dStatus)); ?></span>
                                </div>
                                <p class="mini" style="margin: 0 0 8px 0;"><?php echo esc_html(wp_strip_all_tags(mb_strimwidth((string) ($d['content'] ?? ''), 0, 110, '...'))); ?></p>
                                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;">
                                    <button type="button" class="btn sm cnm-btn-toggle-student-thread" data-doubt-id="<?php echo esc_attr($dId); ?>">View Thread (<?php echo count($dReplies); ?>)</button>
                                    <button type="button" class="btn sm cnm-btn-open-doubt-in-drawer" data-doubt-id="<?php echo esc_attr($dId); ?>">Open in Drawer</button>
                                </div>
                                <div id="student-thread-<?php echo esc_attr($dId); ?>" class="cnm-student-thread-box" style="display: none; margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--cnm-lp-border, #2B3B52);">
                                    <div class="mini" style="color: var(--text, #F4F7FC); margin-bottom: 8px; white-space: pre-wrap;"><?php echo esc_html($d['content'] ?? ''); ?></div>
                                    <div class="cnm-student-thread-replies" style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;">
                                        <?php if (empty($dReplies)): ?>
                                            <div class="mini" style="color: var(--muted, #9FB0C7);">Submitted &middot; Awaiting faculty reply.</div>
                                        <?php else: ?>
                                            <?php foreach ($dReplies as $rep):
                                                $isInstr = !empty($rep['is_instructor_reply']);
                                            ?>
                                                <div style="background: <?php echo $isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B'; ?>; border: 1px solid <?php echo $isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52'; ?>; border-radius: 6px; padding: 8px 10px;">
                                                    <div class="mini" style="font-weight: 700; color: <?php echo $isInstr ? '#F2B84B' : '#BBC7D8'; ?>; margin-bottom: 2px;">
                                                        <?php echo $isInstr ? 'Faculty / Support Reply' : 'Your Follow-up'; ?>
                                                    </div>
                                                    <div class="mini" style="color: var(--text, #F4F7FC); white-space: pre-wrap;"><?php echo esc_html($rep['content'] ?? ''); ?></div>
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
