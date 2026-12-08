<?php
/**
 * Lesson Player Partial — Checkpoint / Practice & Reassessment Tab Pane
 */
if (!defined('ABSPATH')) {
    return;
}
?>
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-checkpoint" role="tabpanel" aria-labelledby="tab-checkpoint">
                    <?php if (!$chk): ?>
                        <div class="cnm-u-text-center cnm-pad-card-lg">
                            <h3>No Checkpoint Available</h3>
                            <p class="mini">This lesson does not currently have an assigned checkpoint diagnostic.</p>
                        </div>
                    <?php else: ?>
                        <!-- Checkpoint Header -->
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3 cnm-mb-4 cnm-u-flex-wrap cnm-gap-2">
                            <div>
                                <h3 id="cnm-checkpoint-title" class="cnm-u-m-0"><?php echo esc_html($chk['title']); ?></h3>
                                <p class="mini cnm-mt-1"><?php echo $isReinforce ? 'Independent practice &middot; attempt first, then hint, then worked solution' : ((($chk['scope'] ?? 'lesson') === 'chapter') ? 'Chapter Understanding Check &middot; Conceptual &amp; Formula Mastery' : 'Topic Diagnostic &amp; Conceptual Validation Checkpoint'); ?></p>
                                <?php if ($firstAttemptSum && !empty($firstAttemptSum['attempted'])): ?>
                                    <div id="cnm-first-attempt-record-banner" class="mini cnm-mt-2 cnm-text-gold cnm-u-font-semi">
                                        First-attempt check: <?php echo (int) $firstAttemptSum['correct_count']; ?> of <?php echo (int) $firstAttemptSum['total_questions']; ?> correct · Practice after feedback is recorded separately<?php if (!empty($firstAttemptSum['practice_attempts_count'])): ?> (<?php echo (int) $firstAttemptSum['practice_attempts_count']; ?> practice retry)<?php endif; ?>.
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                                <span class="tag">Passing: <?php echo esc_html($chk['passing_percentage']); ?>%</span>
                                <span class="tag">Questions: <?php echo esc_html($chk['total_questions']); ?></span>
                                <span id="cnm-checkpoint-status-badge" class="tag <?php echo $isChkCompleted ? 'gold' : ''; ?>">
                                    <?php echo $isChkCompleted ? 'Completed' : (!empty($savedAnswers) ? 'Resumed' : 'Ready'); ?>
                                </span>
                            </div>
                        </div>
                        <?php if ($isReinforce && !$isParentReadOnly):
                            $paceTargetSec = (strtoupper((string) ($dto->targetExam ?? "JEE")) === "NEET") ? 48 : 90;
                            $paceExamTag   = ($paceTargetSec === 48) ? "NEET" : "JEE";
                        ?>
                            <div class="cnm-pace-pacer-bar" id="cnmPracticePacePacer" data-target-sec="<?php echo (int) $paceTargetSec; ?>" role="region" aria-label="Optional exam-pace pacer">
                                <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                    <span id="cnmPracticePaceReadout">Pace: <strong id="cnmPracticeElapsedSec">0s</strong> &middot; Target &le; <?php echo (int) $paceTargetSec; ?>s/Q (<?php echo esc_html($paceExamTag); ?>)</span>
                                    <span class="tag gold" id="cnmPracticeComboBadge">🔥 Independent Combo: <span id="cnmPracticeComboCount">0</span></span>
                                </div>
                                <button type="button" class="btn cnm-u-minh-44 cnm-nowrap" id="cnmToggleCalmPaceBtn" aria-pressed="false">Calm Untimed Mode</button>
                            </div>
                        <?php endif; ?>

                        <div id="cnm-checkpoint-error-box" role="alert" class="cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-u-text-error cnm-radius-sm cnm-pad-input cnm-fs-md cnm-u-mb-4"></div>
                        <div id="cnm-checkpoint-success-box" role="status" aria-live="polite" class="cnm-u-hidden cnm-bg-success-soft cnm-border-success cnm-u-text-success cnm-radius-sm cnm-pad-input cnm-fs-md cnm-u-mb-4"></div>

                        <!-- Results Panel (Visible if completed or after submit) -->
                        <div id="cnm-checkpoint-results-panel" style="<?php echo $isChkCompleted ? 'display: block;' : 'display: none;'; ?> margin-bottom: 24px;">
                            <div class="card cnm-bg-inset cnm-border cnm-u-mb-5">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-3">
                                    <div>
                                        <small>Earned Score</small>
                                        <div class="metric cnm-my-1">
                                            <span id="cnm-result-score-percent"><?php echo esc_html($chkAttempt['score_percentage'] ?? 0); ?></span>%
                                            <span class="cnm-fs-base cnm-text-muted">(<span id="cnm-result-correct-count"><?php echo esc_html($chkAttempt['correct_count'] ?? 0); ?></span> / <span id="cnm-result-total-count"><?php echo esc_html($chkAttempt['total_questions'] ?? 0); ?></span> correct)</span>
                                        </div>
                                    </div>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                        <?php
                                        $passed = !empty($chkAttempt) && ((float)($chkAttempt['score_percentage'] ?? 0) >= (float)($chk['passing_percentage'] ?? 80));
                                        $completedAttemptId = !empty($isChkCompleted) ? (int) ($chkAttempt['id'] ?? 0) : 0;
                                        $mockAutopsyAttemptUrl = $completedAttemptId > 0
                                            ? add_query_arg('attempt_id', $completedAttemptId, site_url('/dashboard/refocus/mock-autopsy'))
                                            : site_url('/dashboard/refocus/mock-autopsy');
                                        ?>
                                        <span id="cnm-result-outcome-badge" class="tag <?php echo $passed ? 'gold' : ''; ?> cnm-fs-md cnm-pad-btn-sm cnm-u-font-bold">
                                            <?php echo $passed ? '✓ PASSED' : '✕ NEEDS REVIEW'; ?>
                                        </span>
                                        <button type="button" id="cnm-btn-practice-again-checkpoint" class="btn sm cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn-sm">
                                            ↻ Practice again (recorded separately)
                                        </button>
                                        <a id="cnm-checkpoint-mock-autopsy-link"
                                           class="btn sm"
                                           href="<?php echo esc_url($mockAutopsyAttemptUrl); ?>"
                                           data-base-url="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>"
                                           style="<?php echo $completedAttemptId > 0 ? 'display: inline-flex;' : 'display: none;'; ?> min-height: 44px; min-width: 44px; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 8px 14px; background: rgba(242, 184, 75, 0.14); border: 1px solid rgba(242, 184, 75, 0.45); color: var(--gold, #F2B84B); text-decoration: none; border-radius: 6px;">
                                            Analyse in Mock Autopsy &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <?php if (!$isParentReadOnly): ?>
                                <div id="cnmConceptCheckDecompressionHost" data-reset-url="<?php echo esc_url(site_url("/dashboard/rewire/reset")); ?>"></div>
                            <?php endif; ?>

                            <?php if (!$isReinforce): ?>
                                <!-- Independent Checkpoint Mastery Micro-Celebration -->
                                <div id="cnm-checkpoint-mastery-celebration"
                                     class="cnm-rcx-mastery-celebration"
                                     role="status"
                                     aria-live="polite"
                                     style="<?php echo $passed ? 'display: flex;' : 'display: none;'; ?>">
                                    <span class="cnm-w-icon-lg cnm-h-icon-lg cnm-radius-full cnm-bg-success-strong cnm-border-success cnm-u-text-success cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fs-xl cnm-fw-extrabold cnm-u-shrink-0">✦</span>
                                    <div class="cnm-min-w-0 cnm-flex-1">
                                        <strong id="cnm-checkpoint-celebration-heading" class="cnm-u-block cnm-fs-base cnm-text-primary">
                                            Concept Checkpoint Mastered — Ready to Lock It In!
                                        </strong>
                                        <span id="cnm-checkpoint-celebration-sub" class="mini cnm-text-muted cnm-fs-sm">
                                            Convert fresh conceptual clarity into exam-speed problem solving while neural recall is hot.
                                        </span>
                                    </div>
                                </div>

                                <?php if ($hasLinkedPractice && !$isParentReadOnly): ?>
                                    <section class="cnm-relay-card" id="cnmReconnectMomentumRelay" aria-label="RECONNECT to REINFORCE Momentum Relay">
                                        <div class="cnm-relay-card__copy">
                                            <span class="cnm-relay-card__eyebrow">CLOSED-LOOP MOMENTUM RELAY</span>
                                            <h3 class="cnm-relay-card__title">Momentum Relay: Lock In With Guided Practice &rarr;</h3>
                                        </div>
                                        <a href="<?php echo esc_url($attemptHandoffHref); ?>" class="btn primary cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-nowrap">Start Guided Practice &rarr;</a>
                                    </section>
                                <?php endif; ?>

                                <!-- Closed-Loop "⚡ Lock It In: Drill in REINFORCE" Handoff Card -->
                                <div id="cnm-checkpoint-lock-it-in-card" class="cnm-rcx-lock-in-card">
                                    <div class="eyebrow cnm-fs-xs cnm-text-gold cnm-uppercase cnm-tracking-wider cnm-fw-extrabold cnm-u-mb-1">
                                        ⚡ LOCK IT IN: DRILL IN REINFORCE
                                    </div>
                                    <?php if ($hasLinkedPractice): ?>
                                        <strong class="cnm-u-block cnm-fs-body cnm-text-primary cnm-mb-2">
                                            <?php echo esc_html((string) ($lesson['linked_practice_lesson']['title'] ?? 'Canonical REINFORCE Problem Set')); ?>
                                        </strong>
                                        <p class="mini cnm-mb-3 cnm-text-muted cnm-fs-sm cnm-leading-normal">
                                            Bridge RECONNECT theory directly into independent problem-solving. Worked solutions remain separated so your first-attempt accuracy stays truthful.
                                        </p>
                                        <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                            <a href="<?php echo esc_url($attemptHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-attempt" class="btn primary cnm-u-minh-44 cnm-pad-btn cnm-radius-ctrl cnm-fw-extrabold cnm-fs-md cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                                ⚡ Lock It In: Drill in REINFORCE &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($solutionHandoffHref); ?>" id="cnm-btn-checkpoint-lock-in-solution" class="btn cnm-u-minh-44 cnm-pad-btn cnm-radius-ctrl cnm-u-font-semi cnm-fs-md cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                                View worked solution &rarr;
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <strong class="cnm-u-block cnm-fs-body cnm-text-primary cnm-mb-2">
                                            Keep the closed loop rolling in REINFORCE Speed-Lab
                                        </strong>
                                        <p class="mini cnm-mb-3 cnm-text-muted cnm-fs-sm cnm-leading-normal">
                                            A direct problem set for this specific lecture is not published yet — open REINFORCE Practice Workspace or continue to your next chapter concept.
                                        </p>
                                        <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="btn primary cnm-u-minh-44 cnm-pad-btn cnm-radius-ctrl cnm-fw-extrabold cnm-fs-md cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                                ⚡ Open REINFORCE Workspace &rarr;
                                            </a>
                                            <a href="<?php echo esc_url($nextActionHref); ?>" class="btn cnm-u-minh-44 cnm-pad-btn cnm-radius-ctrl cnm-u-font-semi cnm-fs-md cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                                <?php echo esc_html($nextAction['label'] ?? 'Next concept →'); ?>
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>

                            <!-- REINFORCE evidence summary: independent / assisted / solution-viewed are reported separately -->
                            <?php if ($isReinforce): ?>
                                <div id="cnm-practice-summary" class="card cnm-bg-inset cnm-border cnm-u-mb-5 cnm-u-hidden" role="status" aria-live="polite"></div>
                                <div id="cnm-practice-capture-status" class="mini cnm-mb-3 cnm-u-hidden" role="status" aria-live="polite">
                                    <span id="cnm-practice-capture-text"></span>
                                    <button type="button" id="cnm-practice-capture-retry" class="btn sm cnm-u-hidden cnm-ml-2">Retry saving mistakes to Revision</button>
                                </div>
                            <?php endif; ?>

                            <!-- Detailed Review Breakdown -->
                            <div id="cnm-checkpoint-results-list" class="cnm-u-flex cnm-u-flex-col cnm-gap-3">
                                <?php if (!empty($detailedResults)): ?>
                                    <?php foreach ($detailedResults as $qResult):
                                        $qId = (int) $qResult['question_id'];
                                        $isQCorrect = !empty($qResult['is_correct']);
                                        $userAns = $qResult['student_answer'] ?? $qResult['user_choice'] ?? '—';
                                        $correctAns = $qResult['correct_answer'] ?? $qResult['correct_choice'] ?? '';
                                    ?>
                                        <div class="card" id="checkpoint-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>" style="background: var(--cnm-lp-card-bg, #111A2B); border-left: 3px solid <?php echo $isQCorrect ? 'var(--green)' : 'var(--gold)'; ?>;">
                                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-start cnm-u-mb-2">
                                                <strong>Question #<?php echo esc_html($qResult['order_index'] ?? $qId); ?></strong>
                                                <span class="tag <?php echo $isQCorrect ? '' : 'gold'; ?>"><?php echo $isQCorrect ? 'Correct' : 'Incorrect'; ?></span>
                                            </div>
                                            <div class="cnm-fs-md cnm-u-mb-2"><?php echo esc_html($qResult['question_text'] ?? $qResult['prompt'] ?? ''); ?></div>
                                            <div class="mini">
                                                Your answer: <strong class="cnm-text-primary"><?php echo esc_html($userAns); ?></strong> ·
                                                Correct: <strong class="cnm-text-gold"><?php echo esc_html($correctAns); ?></strong>
                                            </div>
                                            <?php if (!empty($qResult['explanation'])): ?>
                                                <div class="feedback cnm-mt-2 cnm-fs-sm">
                                                    <?php echo esc_html($qResult['explanation']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php
                                            $expTs = !empty($qResult['explanation_timestamp_seconds']) ? (int) $qResult['explanation_timestamp_seconds'] : (!empty($qResult['video_timestamp_seconds']) ? (int) $qResult['video_timestamp_seconds'] : null);
                                            if ($expTs === null && !empty($qResult['explanation'])) {
                                                if (preg_match('/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i', $qResult['explanation'], $tm)) {
                                                    $expTs = ((int) $tm[1]) * 60 + ((int) $tm[2]);
                                                }
                                            }
                                            if ($expTs !== null && $expTs >= 0):
                                                $m = floor($expTs / 60);
                                                $s = $expTs % 60;
                                                $timeStr = sprintf('%02d:%02d', $m, $s);
                                            ?>
                                                <div class="cnm-u-mt-2">
                                                    <button type="button" class="btn sm cnm-btn-return-explanation cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm cnm-pad-btn-sm cnm-bg-info-soft cnm-border-info cnm-text-blue cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-gap-2" data-timestamp="<?php echo esc_attr($expTs); ?>">
                                                        <span>▶</span> Return to explanation (<?php echo esc_html($timeStr); ?>) &rarr;
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!$isQCorrect): ?>
                                                <div class="cnm-u-mt-3">
                                                    <button type="button" class="btn sm cnm-btn-add-revision cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm cnm-pad-btn-sm cnm-bg-gold-soft cnm-border-gold cnm-text-gold" data-question-id="<?php echo esc_attr($qId); ?>" data-attempt-id="<?php echo esc_attr($chkAttempt['id'] ?? 0); ?>" data-checkpoint-id="<?php echo esc_attr($chk['id'] ?? 0); ?>">
                                                        Add to Revision Queue →
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Interactive Form (Visible if not completed) -->
                        <div id="cnm-checkpoint-interactive-panel" style="<?php echo $isChkCompleted ? 'display: none;' : 'display: block;'; ?>">
                            <form id="cnm-checkpoint-quiz-form">
                                <input type="hidden" id="cnm-chk-quiz-checkpoint-id" value="<?php echo esc_attr($chk['id'] ?? $chk['checkpoint_id']); ?>">
                                <input type="hidden" id="cnm-chk-quiz-attempt-number" value="<?php echo esc_attr($chkAttempt['attempt_number'] ?? 1); ?>">
                                <input type="hidden" id="cnm-chk-completed-action-id" value="<?php echo esc_attr($isChkCompleted ? ($chkAttempt['action_id'] ?? '') : ''); ?>">

                                <div id="cnm-quiz-questions-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-5 cnm-u-mb-6">
                                    <?php foreach ($chk['questions'] as $qIdx => $q):
                                        $qId = (int) $q['id'];
                                        $selectedChoice = $savedAnswers[$qId] ?? null;
                                    ?>
                                        <div class="cnm-quiz-question-box" id="checkpoint-active-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>">
                                            <div class="cnm-u-font-semi cnm-mb-2 cnm-text-primary">
                                                <?php echo esc_html($qIdx + 1); ?>. <span data-no-i18n="1"><?php echo esc_html($q['question_text'] ?? $q['prompt'] ?? ''); ?></span>
                                            </div>
                                            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2">
                                                <?php foreach ($q['choices'] as $ch):
                                                    $isSel = ($selectedChoice === $ch['id']);
                                                ?>
                                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?> cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-minh-44 cnm-pad-input cnm-u-cursor-pointer">
                                                        <input type="radio" name="checkpoint_q_<?php echo esc_attr($qId); ?>" value="<?php echo esc_attr($ch['id']); ?>" <?php echo $isSel ? 'checked' : ''; ?> class="cnm-quiz-choice-input cnm-accent-gold cnm-u-cursor-pointer">
                                                        <strong class="cnm-text-gold"><?php echo esc_html($ch['id']); ?>.</strong>
                                                        <span data-no-i18n="1"><?php echo esc_html($ch['text']); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($isReinforce):
                                                $eng = $practiceEngagement[$qId] ?? [];
                                                $rv = $practiceRevealed[$qId] ?? [];
                                                $hintSeen = !empty($eng['hint_viewed']);
                                                $solSeen  = !empty($eng['solution_viewed']);
                                                $hasHint  = !empty($q['has_hint']);
                                            ?>
                                                <div class="cnm-practice-controls cnm-u-mt-3 cnm-pt-2 cnm-border-t-dashed" data-question-id="<?php echo esc_attr($qId); ?>" data-locked="<?php echo !empty($eng['answer_locked']) ? '1' : '0'; ?>" data-hint-seen="<?php echo $hintSeen ? '1' : '0'; ?>" data-solution-seen="<?php echo $solSeen ? '1' : '0'; ?>">
                                                    <div class="cnm-practice-status mini cnm-u-mb-2" role="status" aria-live="polite"></div>
                                                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                                                        <?php if ($hasHint): ?>
                                                            <button type="button" class="btn sm cnm-practice-reveal cnm-u-minh-44 cnm-min-w-touch" data-kind="hint">Show hint</button>
                                                        <?php endif; ?>
                                                        <button type="button" class="btn sm cnm-practice-reveal cnm-u-minh-44 cnm-min-w-touch" data-kind="solution">Show worked solution</button>
                                                    </div>
                                                    <div class="cnm-practice-gate mini cnm-u-hidden cnm-u-mt-2 cnm-u-text-gold">
                                                        <span>Try this one yourself first &mdash; pick your answer and hints unlock. If you reveal now it is recorded as assisted.</span>
                                                        <button type="button" class="btn sm cnm-practice-skip cnm-ml-2 cnm-u-minh-44">Reveal anyway (assisted)</button>
                                                    </div>
                                                    <div class="cnm-practice-error mini cnm-u-hidden cnm-u-mt-2 cnm-u-text-error">
                                                        <span class="cnm-practice-error-text"></span>
                                                        <button type="button" class="btn sm cnm-practice-retry cnm-ml-2 cnm-u-minh-44">Retry</button>
                                                    </div>
                                                    <div class="feedback cnm-practice-hint" style="margin-top: 10px; font-size: 12px; <?php echo $hintSeen ? '' : 'display: none;'; ?>"><strong>Hint (assisted):</strong> <span class="cnm-practice-hint-text" data-no-i18n="1"><?php echo esc_html($rv['hint'] ?? ''); ?></span></div>
                                                    <div class="feedback cnm-practice-solution" style="margin-top: 10px; font-size: 12px; <?php echo $solSeen ? '' : 'display: none;'; ?>"><strong>Worked solution (viewed &mdash; not counted as independent):</strong> <span class="cnm-practice-solution-text" data-no-i18n="1"><?php echo esc_html($rv['solution'] ?? ''); ?></span></div>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-t cnm-pt-4 cnm-u-flex-wrap cnm-u-gap-3">
                                    <div id="cnm-checkpoint-save-status" class="mini">
                                        <?php echo !empty($savedAnswers) ? 'Answers restored from previous save.' : 'Select your choices above.'; ?>
                                    </div>
                                    <div class="cnm-u-flex cnm-gap-2 cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-save-checkpoint-progress" class="btn cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn">
                                            Save Progress
                                        </button>
                                        <button type="button" id="cnm-btn-retry-checkpoint-submit" class="btn cnm-u-hidden cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-bg-card cnm-text-gold-ink cnm-u-font-semi">
                                            ↻ Retry Submission
                                        </button>
                                        <button type="submit" id="cnm-btn-submit-checkpoint" class="btn primary cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn">
                                            Submit Checkpoint →
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($isReinforce): ?>
                        <!-- Reassessment of captured mistakes (rendered from server state; answers are checked on the server) -->
                        <div id="cnm-reassess-card" class="card cnm-u-mt-5 cnm-bg-inset cnm-border cnm-u-hidden">
                            <h4 class="cnm-mb-2">Reassess your earlier mistakes</h4>
                            <p class="mini cnm-mb-3">Each missed question comes back once for an independent attempt, after your revision. No hints are offered here.</p>
                            <div id="cnm-reassess-list" class="cnm-u-flex cnm-u-flex-col cnm-gap-3"></div>
                        </div>
                    <?php endif; ?>
                </div>
